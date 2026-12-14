<?php
// proses_kontingen.php
session_start();
require_once 'config.php';

// Validasi Autentikasi dan Request
if (!isset($_SESSION['admin_logged_in']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: login_admin.php");
    exit;
}

// Validasi Keamanan CSRF (Mencegah eksekusi form palsu)
if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
    $_SESSION['notif_pesan'] = "Token keamanan tidak valid.";
    $_SESSION['notif_tipe']  = "gagal";
    header("Location: manajemen_kontingen.php");
    exit;
}

$action = $_POST['action'] ?? '';

/**
 * Fungsi Helper untuk Generate PIN Otomatis
 */
function generateSecurePIN($pdo) {
    $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    while (true) {
        $rand = '';
        for ($i = 0; $i < 5; $i++) {
            $rand .= $chars[random_int(0, strlen($chars) - 1)];
        }
        $pin = "KEMPO-" . $rand; // Format prefix sesuai gambar referensi Anda
        
        $stmt = $pdo->prepare("SELECT id FROM kontingen WHERE pin_kontingen = :pin");
        $stmt->execute([':pin' => $pin]);
        if ($stmt->rowCount() == 0) return $pin;
    }
}

try {
    $pdo->beginTransaction();

    if ($action === 'satuan') {
        // --- LOGIKA TAMBAH SATUAN ---
        $nama_dojo = trim($_POST['nama_dojo']);
        $asal_pengkab = trim($_POST['asal_pengkab']) ?: null;
        $pin_unik = trim($_POST['pin_unik']) ?: generateSecurePIN($pdo);

        // Pastikan nama dojo tidak kosong
        if (empty($nama_dojo)) throw new Exception("Nama Dojo wajib diisi.");

        // Cek duplikasi PIN jika diinput manual
        if (!empty($_POST['pin_unik'])) {
            $stmt_cek = $pdo->prepare("SELECT id FROM kontingen WHERE pin_kontingen = :pin");
            $stmt_cek->execute([':pin' => $pin_unik]);
            if ($stmt_cek->rowCount() > 0) throw new Exception("PIN '$pin_unik' sudah digunakan oleh kontingen lain.");
        }

        $stmt = $pdo->prepare("INSERT INTO kontingen (nama_kontingen, asal_pengkab, pin_kontingen, status_verifikasi) VALUES (:nama, :asal, :pin, 'terverifikasi')");
        $stmt->execute([
            ':nama' => $nama_dojo,
            ':asal' => $asal_pengkab,
            ':pin'  => $pin_unik
        ]);

        $_SESSION['notif_pesan'] = "Kontingen '$nama_dojo' berhasil ditambahkan secara satuan.";
        $_SESSION['notif_tipe']  = "sukses";

    } elseif ($action === 'masal') {
        // --- LOGIKA TAMBAH MASAL ---
        $asal_pengkab_masal = trim($_POST['asal_pengkab_masal']) ?: null;
        $daftar_dojo_raw = $_POST['daftar_dojo'];
        
        // Memecah teks dari textarea berdasarkan baris baru (enter)
        $baris_dojo = explode("\n", str_replace("\r", "", $daftar_dojo_raw));
        $jumlah_sukses = 0;

        $stmt_insert = $pdo->prepare("INSERT INTO kontingen (nama_kontingen, asal_pengkab, pin_kontingen, status_verifikasi) VALUES (:nama, :asal, :pin, 'terverifikasi')");

        foreach ($baris_dojo as $nama) {
            $nama = trim($nama);
            if (!empty($nama)) {
                $pin_baru = generateSecurePIN($pdo);
                $stmt_insert->execute([
                    ':nama' => $nama,
                    ':asal' => $asal_pengkab_masal,
                    ':pin'  => $pin_baru
                ]);
                $jumlah_sukses++;
            }
        }

        if ($jumlah_sukses == 0) throw new Exception("Tidak ada nama dojo valid yang ditemukan di kolom masal.");

        $_SESSION['notif_pesan'] = "$jumlah_sukses Kontingen berhasil ditambahkan dan PIN digenerate secara masal.";
        $_SESSION['notif_tipe']  = "sukses";
    }

    $pdo->commit();

} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    $_SESSION['notif_pesan'] = $e->getMessage();
    $_SESSION['notif_tipe']  = "gagal";
} catch (PDOException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    $_SESSION['notif_pesan'] = "Terjadi kesalahan pada sistem database.";
    $_SESSION['notif_tipe']  = "gagal";
}

// Kembali ke halaman manajemen
header("Location: manajemen_kontingen.php");
exit;
?>