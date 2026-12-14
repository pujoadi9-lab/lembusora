<?php
// stop_impersonate.php
session_start();

// Hapus hanya variabel sesi yang berhubungan dengan Kontingen
unset($_SESSION['kontingen_logged_in']);
unset($_SESSION['kontingen_id']);
unset($_SESSION['nama_kontingen']);
unset($_SESSION['is_impersonating']);

// Pastikan Admin masih memiliki sesi aktif
if (isset($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true) {
    $_SESSION['notif_pesan'] = "Mode Super Admin dihentikan. Anda kembali ke Panel Admin.";
    $_SESSION['notif_tipe'] = "sukses";
    header("Location: manajemen_kontingen.php");
} else {
    // Failsafe jika sesi admin ternyata hilang
    header("Location: index.php");
}
exit;
?>