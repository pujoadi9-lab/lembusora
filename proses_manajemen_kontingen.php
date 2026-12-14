<?php
// proses_manajemen_kontingen.php
session_start();
require_once 'config.php';

// Validasi akses khusus admin
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header("Location: login_admin.php");
    exit;
}

$action = $_POST['action'] ?? $_GET['action'] ?? '';

try {
    $token_sistem = $_SESSION['csrf_token'] ?? '';
    $token_input  = $_POST['csrf_token'] ?? $_GET['csrf_token'] ?? '';

    if (empty($token_sistem) || $token_sistem !== $token_input) {
        throw new Exception("Token keamanan tidak valid atau kadaluarsa.");
    }

    if ($action === 'tambah') {
        $nama = strtoupper(trim($_POST['nama_kontingen'] ?? ''));
        $pin  = strtoupper(trim($_POST['pin_akses'] ?? ''));

        if (empty($nama) || empty($pin)) {
            throw new Exception("Nama kontingen dan PIN akses wajib diisi.");
        }

        $stmt_cek = $pdo->prepare("SELECT COUNT(*) FROM kontingen WHERE UPPER(TRIM(pin_akses)) = UPPER(TRIM(:pin))");
        $stmt_cek->execute([':pin' => $pin]);
        if ($stmt_cek->fetchColumn() > 0) {
            throw new Exception("PIN Akses '$pin' sudah digunakan. Gunakan PIN yang unik.");
        }

        $stmt = $pdo->prepare("INSERT INTO kontingen (nama_kontingen, pin_akses) VALUES (:nama, :pin)");
        $stmt->execute([':nama' => $nama, ':pin' => $pin]);

        $_SESSION['notif_pesan'] = "Kontingen *$nama* berhasil ditambahkan.";
        $_SESSION['notif_tipe'] = "sukses";

    } elseif ($action === 'edit') {
        $id   = intval($_POST['id'] ?? 0);
        $nama = strtoupper(trim($_POST['nama_kontingen'] ?? ''));
        $pin  = strtoupper(trim($_POST['pin_akses'] ?? ''));

        if ($id <= 0 || empty($nama) || empty($pin)) {
            throw new Exception("Data tidak lengkap untuk melakukan pembaruan.");
        }

        // Cek duplikasi PIN pada kontingen lain
        $stmt_cek = $pdo->prepare("SELECT COUNT(*) FROM kontingen WHERE UPPER(TRIM(pin_akses)) = UPPER(TRIM(:pin)) AND id != :id");
        $stmt_cek->execute([':pin' => $pin, ':id' => $id]);
        if ($stmt_cek->fetchColumn() > 0) {
            throw new Exception("PIN Akses '$pin' sudah digunakan oleh kontingen lain.");
        }

        $stmt = $pdo->prepare("UPDATE kontingen SET nama_kontingen = :nama, pin_akses = :pin WHERE id = :id");
        $stmt->execute([':nama' => $nama, ':pin' => $pin, ':id' => $id]);

        $_SESSION['notif_pesan'] = "Data kontingen *$nama* berhasil diperbarui.";
        $_SESSION['notif_tipe'] = "sukses";

    } elseif ($action === 'hapus') {
        $id = intval($_GET['id'] ?? 0);
        if ($id <= 0) throw new Exception("ID Kontingen tidak valid.");

        // Menggunakan transaksi untuk keamanan relasi tabel atlet dan kontingen
        $pdo->beginTransaction();

        // Hapus data atlet terkait terlebih dahulu agar terhindar dari foreign key constraint error
        $stmt_atlet = $pdo->prepare("DELETE FROM atlet WHERE kontingen_id = :id");
        $stmt_atlet->execute([':id' => $id]);

        $stmt = $pdo->prepare("DELETE FROM kontingen WHERE id = :id");
        $stmt->execute([':id' => $id]);

        $pdo->commit();

        $_SESSION['notif_pesan'] = "Kontingen beserta atlet terkait berhasil dihapus dari sistem.";
        $_SESSION['notif_tipe'] = "sukses";

    } elseif ($action === 'reset_semua') {
        // Menggunakan transaksi database (ACID) untuk pengosongan data secara aman
        $pdo->beginTransaction();

        // Kosongkan tabel atlet terlebih dahulu, lalu tabel kontingen
        $pdo->exec("DELETE FROM atlet");
        $pdo->exec("DELETE FROM kontingen");

        $pdo->commit();

        $_SESSION['notif_pesan'] = "Seluruh data kontingen dan atlet berhasil direset (dikosongkan).";
        $_SESSION['notif_tipe'] = "sukses";

    } elseif ($action === 'import_csv') {
        if (!isset($_FILES['file_csv']) || $_FILES['file_csv']['error'] !== UPLOAD_ERR_OK) {
            throw new Exception("Silakan pilih file CSV yang valid untuk diunggah.");
        }

        $file_tmp = $_FILES['file_csv']['tmp_name'];
        $handle = fopen($file_tmp, "r");
        
        if ($handle !== FALSE) {
            fgetcsv($handle, 1000, ","); // Lewati header
            
            $berhasil = 0;
            $gagal = 0;
            $pesan_gagal = "";

            $pdo->beginTransaction();

            while (($data = fgetcsv($handle, 1000, ",")) !== FALSE) {
                if (empty($data[0])) continue;

                $nama = strtoupper(trim($data[0]));
                $pin  = isset($data[1]) ? strtoupper(trim($data[1])) : '';

                if (empty($pin)) {
                    $pin = "KMP" . rand(1000, 9999);
                }

                $stmt_cek = $pdo->prepare("SELECT id FROM kontingen WHERE UPPER(TRIM(pin_akses)) = UPPER(TRIM(:pin)) LIMIT 1");
                $stmt_cek->execute([':pin' => $pin]);
                
                if ($stmt_cek->fetch()) {
                    $gagal++;
                    $pesan_gagal .= "$nama (PIN Duplikat); ";
                    continue;
                }

                $stmt_insert = $pdo->prepare("INSERT INTO kontingen (nama_kontingen, pin_akses) VALUES (:nama, :pin)");
                $stmt_insert->execute([':nama' => $nama, ':pin' => $pin]);
                $berhasil++;
            }
            fclose($handle);
            $pdo->commit();

            $_SESSION['notif_pesan'] = "Import selesai! Berhasil: $berhasil kontingen. Gagal dilewati: $gagal.";
            if ($gagal > 0) $_SESSION['notif_pesan'] .= " Info gagal: " . rtrim($pesan_gagal, '; ');
            $_SESSION['notif_tipe'] = ($berhasil > 0) ? "sukses" : "gagal";
        } else {
            throw new Exception("Gagal membaca file CSV.");
        }
    }

} catch (Exception $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $_SESSION['notif_pesan'] = "Gagal memproses data: " . $e->getMessage();
    $_SESSION['notif_tipe'] = "gagal";
}

header("Location: manajemen_kontingen.php");
exit;
?>