<?php
// proses_backup_restore.php
session_start();
require_once 'config.php';

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header("Location: login_admin.php");
    exit;
}

$action = $_GET['action'] ?? $_POST['action'] ?? '';
$token_sistem = $_SESSION['csrf_token'] ?? '';
$token_input = $_GET['csrf_token'] ?? $_POST['csrf_token'] ?? '';

if (empty($token_sistem) || $token_sistem !== $token_input) {
    $_SESSION['notif_pesan'] = "Token keamanan CSRF tidak valid.";
    $_SESSION['notif_tipe'] = "gagal";
    header("Location: manajemen_logo.php");
    exit;
}

try {
    if ($action === 'backup') {
        // Ambil data dari tabel-tabel utama kejuaraan
        $tables = ['kontingen', 'atlet', 'master_kelas', 'pengaturan_logo', 'pengaturan_sistem'];
        $backup_data = [
            'app' => 'Sistem Manajemen Kejuaraan Shorinji Kempo',
            'version' => '1.0',
            'timestamp' => date('Y-m-d H:i:s'),
            'data' => []
        ];

        foreach ($tables as $table) {
            $stmt = $pdo->query("SELECT * FROM `$table`");
            $backup_data['data'][$table] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }

        $filename = 'backup_kejuaraan_kempo_' . date('Y-m-d_H-i-s') . '.json';

        // Kirim header untuk download file JSON
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        echo json_encode($backup_data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        exit;

    } elseif ($action === 'restore') {
        if (!isset($_FILES['file_backup']) || $_FILES['file_backup']['error'] !== UPLOAD_ERR_OK) {
            throw new Exception("Berkas cadangan tidak valid atau gagal diunggah.");
        }

        $file_tmp = $_FILES['file_backup']['tmp_name'];
        $json_content = file_get_contents($file_tmp);
        $decoded = json_decode($json_content, true);

        if (!$decoded || !isset($decoded['data'])) {
            throw new Exception("Format berkas JSON backup tidak valid atau rusak.");
        }

        $pdo->beginTransaction();

        // Urutan restore (perhatikan relasi foreign key jika ada)
        $tables = ['pengaturan_sistem', 'pengaturan_logo', 'kontingen', 'atlet', 'master_kelas'];

        // Disable foreign key checks sementara untuk kelancaran reset data
        $pdo->exec("SET FOREIGN_KEY_CHECKS = 0");

        foreach ($tables as $table) {
            if (isset($decoded['data'][$table])) {
                // Kosongkan tabel terlebih dahulu
                $pdo->exec("TRUNCATE TABLE `$table`");

                $rows = $decoded['data'][$table];
                if (!empty($rows)) {
                    foreach ($rows as $row) {
                        $columns = array_keys($row);
                        $fields = implode('`, `', $columns);
                        $placeholders = implode(', ', array_fill(0, count($columns), '?'));

                        $sql = "INSERT INTO `$table` (`$fields`) VALUES ($placeholders)";
                        $stmt = $pdo->prepare($sql);
                        $stmt->execute(array_values($row));
                    }
                }
            }
        }

        $pdo->exec("SET FOREIGN_KEY_CHECKS = 1");
        $pdo->commit();

        $_SESSION['notif_pesan'] = "Pemulihan data (Restore) berhasil dilakukan!";
        $_SESSION['notif_tipe'] = "sukses";
    }
} catch (Exception $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    // Pastikan foreign key checks aktif kembali jika terjadi error
    try { $pdo->exec("SET FOREIGN_KEY_CHECKS = 1"); } catch(Exception $ex) {}

    $_SESSION['notif_pesan'] = "Gagal memproses backup/restore: " . $e->getMessage();
    $_SESSION['notif_tipe'] = "gagal";
}

header("Location: manajemen_logo.php");
exit;
?>