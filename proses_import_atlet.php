<?php
/**
 * proses_import_atlet.php
 * Backend Import Masal Data Atlet Shorinji Kempo (Unik Kenshi & Multi-Kategori Terelasi)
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
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $_SESSION['notif_pesan'] = 'Token keamanan CSRF tidak valid.';
        $_SESSION['notif_tipe'] = 'error';
        header("Location: manajemen_atlet.php");
        exit;
    }

    if (isset($_FILES['file_csv']) && $_FILES['file_csv']['error'] === UPLOAD_ERR_OK) {
        $fileTmpPath = $_FILES['file_csv']['tmp_name'];
        $fileName = $_FILES['file_csv']['name'];
        $fileExtension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

        if (!in_array($fileExtension, ['csv', 'txt'])) {
            $_SESSION['notif_pesan'] = 'Format file harus berupa CSV atau TXT.';
            $_SESSION['notif_tipe'] = 'error';
            header("Location: manajemen_atlet.php");
            exit;
        }

        // Pastikan tabel relasi pendaftaran kelas/kategori tersedia
        try {
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS pendaftaran_atlet (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    atlet_id INT NOT NULL,
                    kelas_id INT DEFAULT 0,
                    nama_kategori VARCHAR(150) NOT NULL,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
            ");
        } catch (\Exception $e) {}

        $handle = fopen($fileTmpPath, 'r');
        if ($handle !== FALSE) {
            $successCounter = 0;
            $errorCounter = 0;

            while (($row = fgetcsv($handle, 3000, "|")) !== FALSE) {
                $row = array_map('trim', $row);

                if (empty($row) || count($row) < 2) {
                    continue;
                }

                $col0 = strtoupper($row[0] ?? '');
                $col1 = strtoupper($row[1] ?? '');

                if (
                    strpos($col0, 'NAMA') !== false || 
                    strpos($col0, '<?') !== false || 
                    strpos($col1, 'KONTINGEN') !== false ||
                    empty($col0)
                ) {
                    continue;
                }

                $mentah_nama    = $row[0] ?? '';
                $nama_kontingen = $row[1] ?? '';
                $kategori       = $row[2] ?? 'UMUM';

                if (empty($mentah_nama) || empty($nama_kontingen)) {
                    $errorCounter++;
                    continue;
                }

                try {
                    // Cek atau buat kontingen otomatis
                    $stmtK = $pdo->prepare("SELECT id FROM kontingen WHERE LOWER(nama_kontingen) = LOWER(?)");
                    $stmtK->execute([$nama_kontingen]);
                    $kontingen = $stmtK->fetch(PDO::FETCH_ASSOC);

                    if ($kontingen) {
                        $kontingen_id = $kontingen['id'];
                    } else {
                        $pin_baru = 'KMP' . rand(1000, 9999);
                        $stmtInsK = $pdo->prepare("INSERT INTO kontingen (nama_kontingen, pin_akses) VALUES (?, ?)");
                        $stmtInsK->execute([strtoupper($nama_kontingen), $pin_baru]);
                        $kontingen_id = $pdo->lastInsertId();
                    }

                    $jenis_kelamin = (stripos($kategori, 'PUTRI') !== false) ? 'Putri' : 'Putra';

                    // Pecah jika ada beberapa atlet dalam satu baris (Embu Berpasangan/Beregu)
                    $mentah_nama_bersih = str_replace(',', '&', $mentah_nama);
                    $daftar_nama_atlet = explode('&', $mentah_nama_bersih);

                    foreach ($daftar_nama_atlet as $nama_atlet) {
                        $nama_atlet = trim($nama_atlet);
                        if (empty($nama_atlet)) continue;

                        // Cek apakah kenshi sudah terdaftar di kontingen ini
                        $stmtCekA = $pdo->prepare("SELECT id FROM atlet WHERE kontingen_id = ? AND TRIM(UPPER(nama_lengkap)) = ?");
                        $stmtCekA->execute([$kontingen_id, strtoupper($nama_atlet)]);
                        $existing_atlet = $stmtCekA->fetch(PDO::FETCH_ASSOC);

                        if ($existing_atlet) {
                            $atlet_id = $existing_atlet['id'];
                        } else {
                            // Masukkan ke master atlet jika belum ada (UNIK per orang)
                            $stmtA = $pdo->prepare("
                                INSERT INTO atlet (
                                    nama_lengkap, kontingen_id, tingkatan_sabuk, 
                                    jenis_kelamin, status_timbang
                                ) VALUES (?, ?, 'KYU 1', ?, 'Belum Timbang')
                            ");
                            $stmtA->execute([strtoupper($nama_atlet), $kontingen_id, $jenis_kelamin]);
                            $atlet_id = $pdo->lastInsertId();
                            $successCounter++;
                        }

                        // Catat kategori tanding ke tabel pendaftaran/relasi agar kenshi bisa merangkap kategori
                        if (!empty($kategori)) {
                            $stmtCekReg = $pdo->prepare("SELECT id FROM pendaftaran_atlet WHERE atlet_id = ? AND TRIM(UPPER(nama_kategori)) = ?");
                            $stmtCekReg->execute([$atlet_id, strtoupper($kategori)]);
                            if (!$stmtCekReg->fetch()) {
                                $stmtReg = $pdo->prepare("INSERT INTO pendaftaran_atlet (atlet_id, nama_kategori) VALUES (?, ?)");
                                $stmtReg->execute([$atlet_id, strtoupper($kategori)]);
                            }
                        }
                    }

                } catch (PDOException $e) {
                    $errorCounter++;
                }
            }
            fclose($handle);

            $_SESSION['notif_pesan'] = "Import selesai! Berhasil mencatat data unik kenshi dan kategorinya.";
            $_SESSION['notif_tipe'] = 'sukses';
        } else {
            $_SESSION['notif_pesan'] = 'Gagal membaca file CSV.';
            $_SESSION['notif_tipe'] = 'error';
        }
    } else {
        $_SESSION['notif_pesan'] = 'Tidak ada file yang diunggah.';
        $_SESSION['notif_tipe'] = 'error';
    }

    header("Location: manajemen_atlet.php");
    exit;
} else {
    header("Location: manajemen_atlet.php");
    exit;
}