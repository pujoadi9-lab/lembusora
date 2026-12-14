<?php
// proses_login_kontingen.php
session_start();
require_once 'config.php';

// Proteksi metode HTTP
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: index.php");
    exit;
}

// Tangkap dan bersihkan input (menghilangkan spasi yang tidak disengaja di awal/akhir)
$pin_input = trim($_POST['pin_akses'] ?? '');

try {
    // Query cerdas: UPPER(TRIM()) memastikan huruf besar/kecil dan spasi tidak menyebabkan gagal login
    $stmt = $pdo->prepare("SELECT id, nama_kontingen FROM kontingen WHERE UPPER(TRIM(pin_akses)) = UPPER(TRIM(:pin)) LIMIT 1");
    $stmt->execute([':pin' => $pin_input]);
    $kontingen = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($kontingen) {
        // Keamanan: Regenerasi Session ID untuk mencegah Session Fixation Attack
        session_regenerate_id(true);
        
        // Daftarkan kredensial kontingen ke dalam sesi
        $_SESSION['kontingen_logged_in'] = true;
        $_SESSION['kontingen_id']        = $kontingen['id'];
        $_SESSION['nama_kontingen']      = $kontingen['nama_kontingen'];

        // Arahkan ke dashboard
        header("Location: dashboard_kontingen.php");
        exit;
    } else {
        // Jika PIN tidak valid
        $_SESSION['notif_pesan'] = "PIN Akses tidak dikenali. Pastikan Anda memasukkan PIN yang diberikan oleh Panitia Pusat.";
        $_SESSION['notif_tipe'] = "gagal";
        header("Location: index.php");
        exit;
    }
} catch (PDOException $e) {
    // Tangkap error database (seperti yang baru saja Anda alami)
    $_SESSION['notif_pesan'] = "Terjadi kesalahan sistem: " . $e->getMessage();
    $_SESSION['notif_tipe'] = "gagal";
    header("Location: index.php");
    exit;
}
?>