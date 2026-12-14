<?php
// reset_admin.php
require_once 'config.php'; // Memanggil koneksi database PDO

echo "<h2>Script Reset Kredensial Admin Kejuaraan</h2>";

$username_target = 'admin_tugumuda';
$password_baru   = 'admin123'; // Password yang mudah diingat untuk testing
$nama_admin      = 'Administrator Utama';
$role_admin      = 'superadmin';

// Mengenkripsi password dengan algoritma Bcrypt (Best Practice Keamanan)
$password_hash_baru = password_hash($password_baru, PASSWORD_DEFAULT);

try {
    // Mengecek apakah user sudah ada
    $stmt_check = $pdo->prepare("SELECT id FROM admins WHERE username = :username");
    $stmt_check->execute([':username' => $username_target]);
    
    if ($stmt_check->rowCount() > 0) {
        // Jika user sudah ada, lakukan UPDATE password
        $stmt_update = $pdo->prepare("UPDATE admins SET password_hash = :hash WHERE username = :username");
        $stmt_update->execute([
            ':hash' => $password_hash_baru,
            ':username' => $username_target
        ]);
        echo "<p style='color: green;'>Berhasil! Password untuk <b>{$username_target}</b> telah di-reset menjadi: <b>{$password_baru}</b></p>";
    } else {
        // Jika user belum ada (misal tabel masih kosong), lakukan INSERT
        $stmt_insert = $pdo->prepare("INSERT INTO admins (username, password_hash, nama_lengkap, role) VALUES (:username, :hash, :nama, :role)");
        $stmt_insert->execute([
            ':username' => $username_target,
            ':hash' => $password_hash_baru,
            ':nama' => $nama_admin,
            ':role' => $role_admin
        ]);
        echo "<p style='color: blue;'>Berhasil! Akun <b>{$username_target}</b> berhasil ditambahkan dengan password: <b>{$password_baru}</b></p>";
    }
    
    echo "<p><a href='login_admin.php'>Klik di sini untuk kembali ke halaman Login</a></p>";
    echo "<p style='color: red; font-size: 12px;'>PERINGATAN: Segera hapus file <b>reset_admin.php</b> ini setelah Anda berhasil login demi keamanan sistem!</p>";

} catch (PDOException $e) {
    echo "<p style='color: red;'>Terjadi kesalahan Database: " . $e->getMessage() . "</p>";
}
?>