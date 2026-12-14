<?php
// proses_daftar.php
require_once 'config.php';

// Pastikan request datang dari form POST
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    
    // 1. Tangkap dan bersihkan input (Sanitasi XSS)
    $nama_kontingen   = htmlspecialchars(trim($_POST['nama_kontingen']));
    $penanggung_jawab = htmlspecialchars(trim($_POST['penanggung_jawab']));
    $no_whatsapp      = htmlspecialchars(trim($_POST['no_whatsapp']));
    $email            = filter_var(trim($_POST['email']), FILTER_SANITIZE_EMAIL);

    // 2. Validasi dasar
    if (empty($nama_kontingen) || empty($penanggung_jawab) || empty($no_whatsapp) || empty($email)) {
        header("Location: pendaftaran.php?status=gagal");
        exit;
    }

    try {
        // 3. Siapkan query dengan Prepared Statement PDO
        $sql = "INSERT INTO kontingen (nama_kontingen, penanggung_jawab, no_whatsapp, email) 
                VALUES (:nama_kontingen, :penanggung_jawab, :no_whatsapp, :email)";
        
        $stmt = $pdo->prepare($sql);
        
        // 4. Bind data ke query
        $stmt->bindParam(':nama_kontingen', $nama_kontingen);
        $stmt->bindParam(':penanggung_jawab', $penanggung_jawab);
        $stmt->bindParam(':no_whatsapp', $no_whatsapp);
        $stmt->bindParam(':email', $email);
        
        // 5. Eksekusi query
        $stmt->execute();
        
        // Redirect kembali dengan pesan sukses
        header("Location: pendaftaran.php?status=sukses");
        exit;
        
    } catch (PDOException $e) {
        // Logika error logging bisa diletakkan di sini
        header("Location: pendaftaran.php?status=gagal");
        exit;
    }
} else {
    // Jika ada yang mencoba mengakses file ini secara langsung tanpa form
    header("Location: index.php");
    exit;
}
?>