<?php
// proses_login_admin.php
session_start();
require_once 'config.php'; // Memuat koneksi $pdo

// Pastikan request adalah POST
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    
    // 1. Validasi CSRF Token
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $_SESSION['login_error'] = "Validasi token keamanan gagal. Silakan coba lagi.";
        header("Location: login_admin.php");
        exit;
    }

    // 2. Tangkap Input
    $username = trim($_POST['username']);
    $password = $_POST['password'];

    if (empty($username) || empty($password)) {
        $_SESSION['login_error'] = "Username dan password tidak boleh kosong.";
        header("Location: login_admin.php");
        exit;
    }

    try {
        // 3. Cek Username menggunakan PDO (Mencegah SQL Injection)
        $stmt = $pdo->prepare("SELECT id, username, password_hash, nama_lengkap, role FROM admins WHERE username = :username LIMIT 1");
        $stmt->bindParam(':username', $username);
        $stmt->execute();
        $admin = $stmt->fetch();

        // 4. Verifikasi Password Hash
        if ($admin && password_verify($password, $admin['password_hash'])) {
            
            // 5. Regenerasi Session ID untuk mencegah Session Fixation
            session_regenerate_id(true);

            // 6. Set Variable Session
            $_SESSION['admin_logged_in'] = true;
            $_SESSION['admin_id']        = $admin['id'];
            $_SESSION['admin_nama']      = $admin['nama_lengkap'];
            $_SESSION['admin_role']      = $admin['role']; // Variabel ini penting untuk hak akses
            $_SESSION['user_agent']      = $_SERVER['HTTP_USER_AGENT']; // Tambahan keamanan
            
            // Update waktu login terakhir
            $updateStmt = $pdo->prepare("UPDATE admins SET last_login = CURRENT_TIMESTAMP WHERE id = :id");
            $updateStmt->bindParam(':id', $admin['id']);
            $updateStmt->execute();

            // 7. REDIRECT BERDASARKAN ROLE
            if ($admin['role'] === 'penimbangan') {
                // Jika role-nya penimbangan, arahkan ke halaman timbang
                header("Location: penimbangan_randori.php");
            } else {
                // Jika role-nya super_admin atau lainnya, arahkan ke dashboard utama
                header("Location: dashboard_admin.php");
            }
            exit;
            
        } else {
            // Logika error sengaja disamarkan
            $_SESSION['login_error'] = "Username atau password yang Anda masukkan salah.";
            header("Location: login_admin.php");
            exit;
        }

    } catch (PDOException $e) {
        // Jangan tampilkan detail error PDO di production
        $_SESSION['login_error'] = "Terjadi gangguan pada server database.";
        header("Location: login_admin.php");
        exit;
    }
} else {
    header("Location: login_admin.php");
    exit;
}
?>