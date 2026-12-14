<?php
/**
 * proses_import_kelas.php
 * Backend Import Masal Master Kelas dari Berkas CSV
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once 'config.php';

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header("Location: login_admin.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validasi CSRF Token
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $_SESSION['notif_pesan'] = 'Token keamanan CSRF tidak valid.';
        $_SESSION['notif_tipe'] = 'error';
        header("Location: manajemen_kelas.php");
        exit;
    }

    if (isset($_FILES['file_csv']) && $_FILES['file_csv']['error'] === UPLOAD_ERR_OK) {
        $fileTmpPath   = $_FILES['file_csv']['tmp_name'];
        $fileName      = $_FILES['file_csv']['name'];
        $fileExtension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

        if (!in_array($fileExtension, ['csv', 'txt'])) {
            $_SESSION['notif_pesan'] = 'Format file harus berupa CSV atau TXT.';
            $_SESSION['notif_tipe']  = 'error';
            header("Location: manajemen_kelas.php");
            exit;
        }

        $handle = fopen($fileTmpPath, 'r');
        if ($handle !== FALSE) {
            $successCounter = 0;
            $errorCounter   = 0;

            while (($row = fgetcsv($handle, 3000, "|")) !== FALSE) {
                $row = array_map('trim', $row);

                if (empty($row) || count($row) < 5) {
                    $errorCounter++;
                    continue;
                }

                $col0 = strtoupper($row[0] ?? '');
                if (strpos($col0, 'NAMA') !== false || strpos($col0, '<?') !== false || empty($col0)) {
                    continue;
                }

                $nama_kategori       = strtoupper($row[0] ?? '');
                $jenis_lomba         = ucfirst(strtolower($row[1] ?? 'Randori'));
                $kelompok_tanding    = strtoupper($row[2] ?? '');
                $sistem_pertandingan = strtoupper($row[3] ?? 'SISTEM GUGUR (SINGLE ELIMINATION)');
                $max_peserta_pool    = intval($row[4] ?? 8);
                $jumlah_atlet        = ($jenis_lomba === 'Embu') ? 2 : 1;

                if (empty($nama_kategori) || empty($kelompok_tanding)) {
                    $errorCounter++;
                    continue;
                }

                try {
                    $stmtCek = $pdo->prepare("SELECT id FROM master_kelas WHERE TRIM(UPPER(nama_kategori)) = ?");
                    $stmtCek->execute([$nama_kategori]);

                    if (!$stmtCek->fetch()) {
                        $stmtIns = $pdo->prepare("
                            INSERT INTO master_kelas (
                                nama_kategori, jenis_lomba, kelompok_tanding, 
                                sistem_pertandingan, max_peserta_pool, jumlah_atlet
                            ) VALUES (?, ?, ?, ?, ?, ?)
                        ");
                        $stmtIns->execute([
                            $nama_kategori,
                            $jenis_lomba,
                            $kelompok_tanding,
                            $sistem_pertandingan,
                            $max_peserta_pool,
                            $jumlah_atlet
                        ]);
                        $successCounter++;
                    } else {
                        $errorCounter++;
                    }
                } catch (PDOException $e) {
                    $errorCounter++;
                }
            }
            fclose($handle);

            $_SESSION['notif_pesan'] = "Import masal kelas selesai! Berhasil menambahkan $successCounter kelas ($errorCounter baris dilewati/gagal).";
            $_SESSION['notif_tipe']  = ($successCounter > 0) ? 'sukses' : 'error';
        } else {
            $_SESSION['notif_pesan'] = 'Gagal membaca berkas CSV yang diunggah.';
            $_SESSION['notif_tipe']  = 'error';
        }
    } else {
        $_SESSION['notif_pesan'] = 'Tidak ada berkas yang dipilih.';
        $_SESSION['notif_tipe']  = 'error';
    }

    header("Location: manajemen_kelas.php");
    exit;
} else {
    header("Location: manajemen_kelas.php");
    exit;
}