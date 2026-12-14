<?php
// proses_edit_atlet.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once 'config.php';

// 1. VALIDASI OTORISASI & KEAMANAN
if (!isset($_SESSION['kontingen_logged_in']) || $_SESSION['kontingen_logged_in'] !== true) {
    header("Location: index.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: database_atlet.php");
    exit;
}

// Validasi Token CSRF
if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== ($_SESSION['csrf_token'] ?? '')) {
    $_SESSION['notif_pesan'] = "Sesi tidak valid atau kadaluarsa (CSRF Error).";
    $_SESSION['notif_tipe'] = "gagal";
    header("Location: database_atlet.php");
    exit;
}

$kontingen_id = $_SESSION['kontingen_id'];
$atlet_id     = intval($_POST['id'] ?? 0);

if ($atlet_id <= 0) {
    $_SESSION['notif_pesan'] = "ID Atlet tidak valid.";
    $_SESSION['notif_tipe'] = "gagal";
    header("Location: database_atlet.php");
    exit;
}

// 2. AUTO-MIGRASI TABEL ATLET (Mencegah Error Kolom Tidak Ditemukan)
try {
    $cols = [
        "foto_atlet TEXT",
        "surat_pembebasan TEXT",
        "surat_ket_sehat TEXT",
        "scan_bpjs TEXT",
        "simperkemi TEXT",
        "berkas_ktp TEXT",
        "tingkatan_sabuk VARCHAR(50) DEFAULT 'Minarai'",
        "status_berkas INT DEFAULT 0"
    ];
    foreach ($cols as $colDef) {
        try { $pdo->exec("ALTER TABLE atlet ADD COLUMN $colDef"); } catch (Throwable $e) {}
    }
} catch (Throwable $e) {}

// 3. CEK KEPEMILIKAN ATLET DI AWAL (Keamanan & Validasi)
try {
    $stmtCek = $pdo->prepare("SELECT * FROM atlet WHERE id = :id AND kontingen_id = :kontingen_id LIMIT 1");
    $stmtCek->execute([':id' => $atlet_id, ':kontingen_id' => $kontingen_id]);
    $old_atlet = $stmtCek->fetch(PDO::FETCH_ASSOC);

    if (!$old_atlet) {
        $_SESSION['notif_pesan'] = "Data atlet tidak ditemukan atau bukan milik kontingen Anda.";
        $_SESSION['notif_tipe'] = "gagal";
        header("Location: database_atlet.php");
        exit;
    }
} catch (PDOException $e) {
    $_SESSION['notif_pesan'] = "Kesalahan database: " . $e->getMessage();
    $_SESSION['notif_tipe'] = "gagal";
    header("Location: database_atlet.php");
    exit;
}

// 4. TANGKAP DATA TEKS (BIODATA)
$nama_lengkap    = trim($_POST['nama_lengkap'] ?? '');
$jenis_kelamin   = trim($_POST['jenis_kelamin'] ?? '');
$tingkatan_sabuk = trim($_POST['tingkatan_sabuk'] ?? '');

// Pastikan data wajib terisi
if (empty($nama_lengkap) || empty($jenis_kelamin) || empty($tingkatan_sabuk)) {
    $_SESSION['notif_pesan'] = "Biodata dasar wajib diisi lengkap.";
    $_SESSION['notif_tipe'] = "gagal";
    header("Location: edit_atlet.php?id=" . $atlet_id);
    exit;
}

// Pastikan folder uploads tersedia
if (!is_dir('uploads')) {
    mkdir('uploads', 0755, true);
}

// 5. FUNGSI HELPER UPLOAD BERKAS SELEKTIF (PARTIAL UPLOAD)
function prosesUploadBerkas($inputName, $prefix_nama, $atlet_id, $allowed_extensions) {
    if (isset($_FILES[$inputName]) && $_FILES[$inputName]['error'] === UPLOAD_ERR_OK) {
        $tmpName  = $_FILES[$inputName]['tmp_name'];
        $fileName = $_FILES[$inputName]['name'];
        $fileSize = $_FILES[$inputName]['size'];
        $fileExt  = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

        // Validasi Ekstensi
        if (!in_array($fileExt, $allowed_extensions)) {
            return ['status' => false, 'pesan' => "Ekstensi file tidak diizinkan"];
        }

        // Validasi Ukuran (Maksimal 2MB)
        $maxSize = 2 * 1024 * 1024; 
        if ($fileSize > $maxSize) {
            return ['status' => false, 'pesan' => "Melebihi kapasitas maksimal 2MB"];
        }

        // Proses Rename Otomatis (Unik)
        $newName = $prefix_nama . "_id" . $atlet_id . "_" . time() . "_" . rand(100, 999) . "." . $fileExt;
        $destination = "uploads/" . $newName;

        if (move_uploaded_file($tmpName, $destination)) {
            return ['status' => true, 'nama_file' => $newName];
        } else {
            return ['status' => false, 'pesan' => "Gagal memindahkan file ke server"];
        }
    }
    
    return ['status' => 'skip']; // Tidak ada file baru yang diunggah
}

// 6. DAFTAR BERKAS YANG DIPROSES
$daftar_berkas = [
    'foto_atlet'       => ['label' => 'Pas Foto', 'prefix' => 'pasfoto', 'ext' => ['jpg', 'jpeg', 'png']],
    'surat_pembebasan' => ['label' => 'Surat Pembebasan', 'prefix' => 'spembeb', 'ext' => ['jpg', 'jpeg', 'png', 'pdf']],
    'surat_ket_sehat'  => ['label' => 'Surat Sehat', 'prefix' => 'ssehat',  'ext' => ['jpg', 'jpeg', 'png', 'pdf']],
    'scan_bpjs'        => ['label' => 'BPJS', 'prefix' => 'bpjs',    'ext' => ['jpg', 'jpeg', 'png', 'pdf']],
    'simperkemi'       => ['label' => 'SIMPERKEMI', 'prefix' => 'simper',  'ext' => ['jpg', 'jpeg', 'png', 'pdf']],
    'berkas_ktp'       => ['label' => 'KTP/KK/Akte', 'prefix' => 'ktp',     'ext' => ['jpg', 'jpeg', 'png', 'pdf']]
];

$file_berhasil_diupload = [];
$jumlah_sukses_upload = 0;
$jumlah_gagal_upload = 0;
$detail_kegagalan = [];

foreach ($daftar_berkas as $inputName => $config) {
    $hasil_upload = prosesUploadBerkas($inputName, $config['prefix'], $atlet_id, $config['ext']);
    
    if ($hasil_upload['status'] === true) {
        $file_berhasil_diupload[$inputName] = $hasil_upload['nama_file'];
        $jumlah_sukses_upload++;

        // Hapus file fisik lama jika ada file pengganti baru yang sukses di-upload
        if (!empty($old_atlet[$inputName]) && file_exists("uploads/" . $old_atlet[$inputName])) {
            @unlink("uploads/" . $old_atlet[$inputName]);
        }
    } elseif ($hasil_upload['status'] === false) {
        $jumlah_gagal_upload++;
        $detail_kegagalan[] = "{$config['label']} ({$hasil_upload['pesan']})";
    }
}

// 7. UPDATE DATABASE (PDO PREPARED STATEMENT)
try {
    $query = "UPDATE atlet SET nama_lengkap = :nama, jenis_kelamin = :jk, tingkatan_sabuk = :sabuk";
    $params = [
        ':nama'         => $nama_lengkap,
        ':jk'           => $jenis_kelamin,
        ':sabuk'        => $tingkatan_sabuk,
        ':id'           => $atlet_id,
        ':kontingen_id' => $kontingen_id
    ];

    // Tambahkan query update HANYA untuk file yang BERHASIL diupload
    foreach ($file_berhasil_diupload as $kolom_db => $nama_file_baru) {
        $query .= ", $kolom_db = :$kolom_db";
        $params[":$kolom_db"] = $nama_file_baru;
    }

    $query .= " WHERE id = :id AND kontingen_id = :kontingen_id";

    // Eksekusi Query Update Utama
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);

    // 8. HITUNG ULANG KELENGKAPAN BERKAS (Status Berkas)
    $stmtCekUpdate = $pdo->prepare("SELECT foto_atlet, surat_pembebasan, surat_ket_sehat, scan_bpjs, simperkemi, berkas_ktp FROM atlet WHERE id = :id AND kontingen_id = :kontingen_id");
    $stmtCekUpdate->execute([':id' => $atlet_id, ':kontingen_id' => $kontingen_id]);
    $data_terbaru = $stmtCekUpdate->fetch(PDO::FETCH_ASSOC);

    $jumlah_berkas_wajib = 0;
    if (!empty($data_terbaru['foto_atlet'])) $jumlah_berkas_wajib++;
    if (!empty($data_terbaru['surat_pembebasan'])) $jumlah_berkas_wajib++;
    if (!empty($data_terbaru['surat_ket_sehat'])) $jumlah_berkas_wajib++;
    if (!empty($data_terbaru['scan_bpjs'])) $jumlah_berkas_wajib++;
    if (!empty($data_terbaru['simperkemi'])) $jumlah_berkas_wajib++;
    if (!empty($data_terbaru['berkas_ktp'])) $jumlah_berkas_wajib++;

    try {
        $stmtStatus = $pdo->prepare("UPDATE atlet SET status_berkas = :jml WHERE id = :id");
        $stmtStatus->execute([':jml' => $jumlah_berkas_wajib, ':id' => $atlet_id]);
    } catch (Throwable $e) {}

    // 9. MENYUSUN PESAN NOTIFIKASI YANG INFORMATIF
    $total_diproses = $jumlah_sukses_upload + $jumlah_gagal_upload;

    if ($total_diproses === 0) {
        $_SESSION['notif_pesan'] = "Biodata Kenshi berhasil diperbarui!";
        $_SESSION['notif_tipe'] = "sukses";
    } else {
        if ($jumlah_gagal_upload === 0) {
            $_SESSION['notif_pesan'] = "Biodata berhasil disimpan. Semua ($jumlah_sukses_upload file) berkas berhasil diunggah!";
            $_SESSION['notif_tipe'] = "sukses";
        } else {
            $pesan_gagal_str = implode(", ", $detail_kegagalan);
            $_SESSION['notif_pesan'] = "Biodata tersimpan. Berhasil unggah: $jumlah_sukses_upload file. Gagal unggah: $jumlah_gagal_upload file ($pesan_gagal_str).";
            $_SESSION['notif_tipe'] = "gagal";
        }
    }

    header("Location: database_atlet.php");
    exit;

} catch (PDOException $e) {
    $_SESSION['notif_pesan'] = "Gagal memperbarui database: " . $e->getMessage();
    $_SESSION['notif_tipe'] = "gagal";
    header("Location: edit_atlet.php?id=" . $atlet_id);
    exit;
}
?>