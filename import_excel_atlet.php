<?php
// import_excel_atlet.php
session_start();
require_once 'config.php';

// Memaksa PHP mengenali berbagai jenis line endings (\r, \n, \r\n) dari file CSV Excel
ini_set('auto_detect_line_endings', true);

// 1. Validasi Keamanan Otorisasi Kontingen
if (!isset($_SESSION['kontingen_logged_in']) || $_SESSION['kontingen_logged_in'] !== true) {
    header("Location: index.php");
    exit;
}

$kontingen_id = $_SESSION['kontingen_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['file_excel'])) {
    $file = $_FILES['file_excel'];
    
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $_SESSION['notif_pesan'] = "Gagal mengunggah file. Kode Error: " . $file['error'];
        $_SESSION['notif_tipe']  = "gagal";
        header("Location: database_atlet.php");
        exit;
    }

    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if ($ext !== 'csv') {
        $_SESSION['notif_pesan'] = "Format file tidak valid. Harap gunakan file berformat .csv";
        $_SESSION['notif_tipe']  = "gagal";
        header("Location: database_atlet.php");
        exit;
    }

    $handle = fopen($file['tmp_name'], "r");
    
    if ($handle !== FALSE) {
        // Hilangkan BOM UTF-8 jika ada
        $first_bytes = fread($handle, 3);
        if ($first_bytes !== "\xEF\xBB\xBF") {
            rewind($handle);
        }

        // Auto-detect pemisah kolom (koma atau titik koma)
        $pointer_pos = ftell($handle);
        $first_line = fgets($handle);
        $delimiter = (strpos($first_line, ';') !== false) ? ';' : ',';
        fseek($handle, $pointer_pos);

        $row_count = 0;
        $sukses = 0;
        $gagal = 0;
        $error_detail = "";

        // Menggunakan kolom 'tingkatan_sabuk' sesuai struktur database Anda
        $sql = "INSERT INTO atlet (kontingen_id, nama_lengkap, jenis_kelamin, tempat_lahir, tanggal_lahir, tingkatan_sabuk, berat_badan, tinggi_badan, asal_dojo, status_berkas) 
                VALUES (:kontingen_id, :nama, :jk, :tempat, :tanggal, :tingkatan, :bb, :tb, :dojo, 0)";
        $stmt = $pdo->prepare($sql);

        while (($data = fgetcsv($handle, 10000, $delimiter)) !== FALSE) {
            $row_count++;

            // Lewati baris pertama (Header Judul Kolom)
            if ($row_count === 1) continue;

            // Lewati baris instruksi Excel khusus seperti "sep=;" jika terbaca sebagai baris data
            if (isset($data[0]) && stripos($data[0], 'sep=') === 0) continue;

            $nama = trim(htmlspecialchars($data[0] ?? ''));
            
            // Lewati baris kosong atau baris contoh panduan (Budi & Siti)
            if (empty($nama) || $nama === 'Budi Santoso' || $nama === 'Siti Aminah') {
                continue;
            }

            $jk_mentah = trim($data[1] ?? '');
            $tempat    = trim(htmlspecialchars($data[2] ?? ''));
            $tanggal_raw = trim($data[3] ?? '');
            $tingkatan = trim(htmlspecialchars($data[4] ?? ''));
            
            $bb = floatval(str_replace(',', '.', trim($data[5] ?? '0')));
            $tb = floatval(str_replace(',', '.', trim($data[6] ?? '0')));
            $dojo = trim(htmlspecialchars($data[7] ?? ''));

            // Normalisasi Jenis Kelamin
            $jk = (strtoupper($jk_mentah) === 'L' || strtoupper($jk_mentah) === 'PUTRA') ? 'Putra' : 'Putri';

            // Validasi & Format Tanggal Lahir
            $tanggal = null;
            if (!empty($tanggal_raw)) {
                $time = strtotime($tanggal_raw);
                if ($time !== false) {
                    $tanggal = date('Y-m-d', $time);
                }
            }
            if (empty($tanggal)) {
                $tanggal = '2000-01-01'; // Default aman jika kosong
            }

            try {
                $stmt->execute([
                    ':kontingen_id' => $kontingen_id,
                    ':nama'         => $nama,
                    ':jk'           => $jk,
                    ':tempat'       => empty($tempat) ? '-' : $tempat,
                    ':tanggal'      => $tanggal,
                    ':tingkatan'    => empty($tingkatan) ? 'Kyu Dasar' : $tingkatan,
                    ':bb'           => $bb,
                    ':tb'           => $tb,
                    ':dojo'         => empty($dojo) ? 'INDUK' : $dojo
                ]);
                $sukses++;
            } catch (PDOException $e) {
                $gagal++;
                if (empty($error_detail)) {
                    $error_detail = $e->getMessage();
                }
            }
        }
        
        fclose($handle);

        if ($sukses > 0) {
            $pesan = "Import Berhasil! $sukses kenshi ditambahkan ke database.";
            if ($gagal > 0) $pesan .= " ($gagal data gagal diproses)";
            $_SESSION['notif_pesan'] = $pesan;
            $_SESSION['notif_tipe']  = "sukses";
        } else {
            if ($gagal > 0) {
                $_SESSION['notif_pesan'] = "Gagal Database: " . $error_detail;
            } else {
                $_SESSION['notif_pesan'] = "Tidak ada data baru yang terbaca. Pastikan Anda mengisi data di bawah baris contoh.";
            }
            $_SESSION['notif_tipe']  = "gagal";
        }

    } else {
        $_SESSION['notif_pesan'] = "Gagal memproses file di server.";
        $_SESSION['notif_tipe']  = "gagal";
    }
} else {
    $_SESSION['notif_pesan'] = "Akses tidak sah.";
    $_SESSION['notif_tipe']  = "gagal";
}

header("Location: database_atlet.php");
exit;
?>