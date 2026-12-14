<?php
require_once 'config.php'; // Memanggil koneksi database

// Proses jika form dikirimkan (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = trim($_POST['password'] ?? '');
    $csrf_token = $_POST['csrf_token'] ?? '';

    // Validasi CSRF Token
    if (!empty($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $csrf_token)) {
        try {
            // Sesuaikan nama tabel database Anda (misal: 'admin' atau 'panitia')
            $stmt = $pdo->prepare("SELECT * FROM admin WHERE username = ? LIMIT 1");
            $stmt->execute([$username]);
            $admin = $stmt->fetch();

            // Cek apakah user ditemukan dan password cocok
            // Catatan: Jika password di database Anda masih teks biasa (belum di-hash), 
            // ganti kondisi di bawah menjadi: if ($admin && $password === $admin['password'])
            // Mendukung password teks biasa ('password123') maupun yang ter-hash
if ($admin && ($password === $admin['password'] || password_verify($password, $admin['password']))) {
                // Set sesi login berhasil
                $_SESSION['admin_logged_in'] = true;
                $_SESSION['admin_username'] = $admin['username'];
                
                // Redirect ke halaman dashboard admin (sesuaikan nama file dashboard Anda)
                header("Location: dashboard_admin.php"); 
                exit;
            } else {
                $_SESSION['login_error'] = "Username atau password yang Anda masukkan salah.";
            }
        } catch (PDOException $e) {
            $_SESSION['login_error'] = "Kesalahan database: " . $e->getMessage();
        }
    } else {
        $_SESSION['login_error'] = "Sesi keamanan kedaluwarsa. Silakan muat ulang halaman.";
    }

    // Jika gagal, kembalikan ke halaman login
    header("Location: login_admin.php");
    exit;
}

// Generate CSRF Token untuk keamanan form jika belum ada
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login Panitia</title>
    
    <!-- Import Font Inter -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    
    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['Inter', 'sans-serif'],
                    },
                    colors: {
                        pagebg: '#1a202c',
                        cardbg: '#1e293b',
                        kempo_red: '#b91c1c',
                        inputbg: '#0f172a',
                        error_bg: '#3f1616',
                        error_border: '#ef4444',
                        error_text: '#fca5a5'
                    }
                }
            }
        }
    </script>
</head>
<body class="bg-pagebg min-h-screen flex items-center justify-center p-4 selection:bg-kempo_red selection:text-white">

    <!-- Kontainer Utama (Card) -->
    <div class="w-full max-w-[420px] bg-cardbg rounded-xl shadow-2xl overflow-hidden border border-gray-800">
        
        <!-- Header -->
        <div class="bg-kempo_red py-5 text-center">
            <h2 class="text-[22px] font-bold text-white tracking-wide">KOMITE PERTANDINGAN</h2>
            <p class="text-red-100 text-[13px] mt-1 font-medium">Sistem Informasi Kejuaraan Resmi</p>
        </div>
        
        <div class="p-6 sm:p-8">
            
            <!-- Blok Pesan Error -->
            <?php if(isset($_SESSION['login_error'])): ?>
                <div class="bg-error_bg border border-error_border text-error_text px-4 py-4 rounded-md mb-6 text-[14px] font-medium shadow-sm">
                    <?= htmlspecialchars($_SESSION['login_error']); ?>
                </div>
                <?php unset($_SESSION['login_error']); ?>
            <?php endif; ?>

            <!-- Form Autentikasi (Mengarah ke file ini sendiri) -->
            <form action="login_admin.php" method="POST" class="space-y-5">
                <!-- Proteksi CSRF -->
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? ''; ?>">

                <div>
                    <label for="username" class="block text-[14px] font-medium text-gray-300 mb-2">Username Panitia</label>
                    <input 
                        type="text" 
                        id="username" 
                        name="username" 
                        required
                        class="w-full bg-inputbg border border-gray-600 rounded-md px-4 py-3 text-white focus:outline-none focus:border-red-500 focus:ring-1 focus:ring-red-500 transition-colors placeholder-gray-500 text-[15px]"
                        placeholder="Masukkan username"
                    >
                </div>

                <div>
                    <label for="password" class="block text-[14px] font-medium text-gray-300 mb-2">Password</label>
                    <input 
                        type="password" 
                        id="password" 
                        name="password" 
                        required
                        class="w-full bg-inputbg border border-gray-600 rounded-md px-4 py-3 text-white focus:outline-none focus:border-red-500 focus:ring-1 focus:ring-red-500 transition-colors text-[15px]"
                        placeholder="********"
                    >
                </div>

                <div class="pt-2">
                    <button type="submit" class="w-full bg-kempo_red hover:bg-red-700 text-white font-bold py-3 px-4 rounded-md transition duration-200 text-[15px] shadow-lg shadow-red-900/20">
                        Masuk ke Dashboard
                    </button>
                </div>
            </form>
            
            <div class="mt-6 text-center">
                <a href="index.php" class="text-[14px] text-gray-500 hover:text-gray-300 transition-colors">
                    &larr; Kembali ke Portal Kontingen
                </a>
            </div>
        </div>
    </div>

</body>
</html>