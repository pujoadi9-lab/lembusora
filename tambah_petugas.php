<?php
// tambah_petugas.php
require_once 'config.php';

$username = 'timbang';
$password = 'randori';
$nama_lengkap = 'Petugas Penimbangan';
$role = 'penimbangan'; // Role ini yang akan dibaca oleh proses_login_admin.php

// Mengenkripsi password menjadi Hash
$password_hash = password_hash($password, PASSWORD_DEFAULT);

try {
    $stmt = $pdo->prepare("INSERT INTO admins (username, password_hash, nama_lengkap, role) VALUES (:username, :password_hash, :nama_lengkap, :role)");
    $stmt->execute([
        ':username' => $username,
        ':password_hash' => $password_hash,
        ':nama_lengkap' => $nama_lengkap,
        ':role' => $role
    ]);
    
    echo "BERHASIL! Akun 'timbang' dengan password 'randori' berhasil ditambahkan ke database. <br>";
    echo "Silakan hapus file tambah_petugas.php ini demi keamanan.";
    
} catch (PDOException $e) {
    echo "Gagal menambahkan data: " . $e->getMessage();
}
?>