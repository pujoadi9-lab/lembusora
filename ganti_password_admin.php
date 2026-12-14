<?php
// ganti_password_admin.php
session_start();
require_once 'config.php';

// Validasi akses Admin/Panitia
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header("Location: login_admin.php");
    exit;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$admin_id = $_SESSION['admin_id'] ?? 0;

// Ambil data username admin saat ini dari database
try {
    $stmt_curr = $pdo->prepare("SELECT username FROM admins WHERE id = ?");
    $stmt_curr->execute([$admin_id]);
    $current_admin = $stmt_curr->fetch(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $current_admin = ['username' => ''];
}

// Proses form saat disubmit
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $_SESSION['notif_pesan'] = "Validasi token keamanan gagal.";
        $_SESSION['notif_tipe'] = 'error';
        header("Location: ganti_password_admin.php");
        exit;
    }

    $username_baru     = trim($_POST['username_baru'] ?? '');
    $password_lama     = $_POST['password_lama'] ?? '';
    $password_baru     = $_POST['password_baru'] ?? '';
    $konfirmasi_baru   = $_POST['konfirmasi_baru'] ?? '';

    if (empty($username_baru) || empty($password_lama)) {
        $_SESSION['notif_pesan'] = "Username baru dan password lama wajib diisi.";
        $_SESSION['notif_tipe'] = 'error';
        header("Location: ganti_password_admin.php");
        exit;
    }

    try {
        // 1. Ambil password_hash saat ini dari database untuk verifikasi
        $stmt = $pdo->prepare("SELECT password_hash FROM admins WHERE id = ?");
        $stmt->execute([$admin_id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row || !password_verify($password_lama, $row['password_hash'])) {
            throw new Exception("Password lama yang Anda masukkan salah.");
        }

        // 2. Cek apakah username baru sudah digunakan oleh akun lain
        $stmt_check = $pdo->prepare("SELECT id FROM admins WHERE username = ? AND id != ?");
        $stmt_check->execute([$username_baru, $admin_id]);
        if ($stmt_check->rowCount() > 0) {
            throw new Exception("Username tersebut sudah digunakan oleh akun lain.");
        }

        // 3. Update username dan password (jika diisi password baru)
        if (!empty($password_baru)) {
            if ($password_baru !== $konfirmasi_baru) {
                throw new Exception("Konfirmasi password baru tidak cocok.");
            }
            if (strlen($password_baru) < 6) {
                throw new Exception("Password baru minimal harus 6 karakter.");
            }

            $new_hash = password_hash($password_baru, PASSWORD_DEFAULT);
            $stmt_update = $pdo->prepare("UPDATE admins SET username = ?, password_hash = ? WHERE id = ?");
            $stmt_update->execute([$username_baru, $new_hash, $admin_id]);
        } else {
            // Jika kolom password baru kosong, hanya update username saja
            $stmt_update = $pdo->prepare("UPDATE admins SET username = ? WHERE id = ?");
            $stmt_update->execute([$username_baru, $admin_id]);
        }

        $_SESSION['notif_pesan'] = "Kredensial akun admin berhasil diperbarui!";
        $_SESSION['notif_tipe'] = 'sukses';
    } catch (Exception $e) {
        $_SESSION['notif_pesan'] = "Gagal memperbarui kredensial: " . $e->getMessage();
        $_SESSION['notif_tipe'] = 'error';
    }

    header("Location: ganti_password_admin.php");
    exit;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pengaturan Akun Admin - Panitia Portal</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: { sans: ['Inter', 'sans-serif'] },
                    colors: {
                        adminbg: '#0f172a', cardbg: '#1e293b', inputbg: '#0f172a',
                        bordergray: '#334155', kempo_red: '#b91c1c', kempo_red_hover: '#991b1b'
                    }
                }
            }
        }
    </script>
</head>
<body class="bg-adminbg font-sans text-gray-300 min-h-screen flex flex-col md:flex-row overflow-x-hidden">

    <!-- MOBILE HEADER NAVBAR -->
    <header class="md:hidden bg-cardbg border-b border-bordergray px-4 py-3 flex items-center justify-between sticky top-0 z-40">
        <div class="flex items-center gap-3">
            <button id="mobile-menu-btn" class="text-gray-300 hover:text-white focus:outline-none p-1.5 rounded-xl bg-adminbg border border-bordergray cursor-pointer">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                </svg>
            </button>
            <span class="font-bold text-white text-sm tracking-wide">PENGATURAN AKUN</span>
        </div>
        <div class="bg-red-950/40 text-red-400 border border-red-900/50 text-[10px] font-bold px-2.5 py-1 rounded-full">
            PANITIA
        </div>
    </header>

    <!-- SIDEBAR WRAPPER (Responsive Drawer) -->
    <div id="sidebar-container" class="fixed inset-y-0 left-0 z-50 transform -translate-x-full md:translate-x-0 transition-transform duration-300 ease-in-out md:static">
        <?php include 'sidebar.php'; ?>
    </div>

    <!-- BACKDROP OVERLAY -->
    <div id="sidebar-backdrop" class="fixed inset-0 bg-black/60 z-40 hidden md:hidden backdrop-blur-sm transition-opacity"></div>

    <main class="flex-1 p-4 sm:p-6 md:p-8 overflow-y-auto space-y-6 w-full max-w-full">

        <div class="border-b border-bordergray pb-6">
            <h1 class="text-xl sm:text-2xl font-black text-white tracking-wide flex items-center gap-2">
                <span>🔐</span> PENGATURAN AKUN ADMIN & KREDENSIAL
            </h1>
            <p class="text-gray-400 text-xs mt-1">Ubah username dan password login panitia secara aman langsung dari panel admin.</p>
        </div>

        <?php if(isset($_SESSION['notif_pesan'])): ?>
            <div class="p-4 rounded-xl text-xs sm:text-sm font-medium border <?= $_SESSION['notif_tipe'] == 'sukses' ? 'bg-green-900/30 border-green-800 text-green-400' : 'bg-red-900/30 border-red-800 text-red-400' ?>">
                <?= htmlspecialchars($_SESSION['notif_pesan']); ?>
            </div>
            <?php unset($_SESSION['notif_pesan'], $_SESSION['notif_tipe']); ?>
        <?php endif; ?>

        <!-- FORM GANTI USERNAME & PASSWORD -->
        <div class="max-w-xl bg-cardbg border border-bordergray rounded-2xl p-5 sm:p-6 shadow-xl space-y-6">
            <h2 class="text-xs font-bold text-gray-400 uppercase tracking-widest border-b border-bordergray pb-3">Formulir Ganti Kredensial</h2>

            <form action="ganti_password_admin.php" method="POST" class="space-y-4">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token']; ?>">

                <div>
                    <label class="block text-xs font-bold text-gray-400 uppercase tracking-wider mb-2">Username Baru</label>
                    <input type="text" name="username_baru" value="<?= htmlspecialchars($current_admin['username'] ?? ''); ?>" required class="w-full bg-inputbg border border-bordergray rounded-xl px-4 py-3 text-xs sm:text-sm text-white focus:outline-none focus:border-red-500 font-semibold">
                </div>

                <hr class="border-bordergray my-4">

                <div>
                    <label class="block text-xs font-bold text-gray-400 uppercase tracking-wider mb-2">Password Lama (Wajib untuk Verifikasi)</label>
                    <input type="password" name="password_lama" required placeholder="Masukkan password saat ini..." class="w-full bg-inputbg border border-bordergray rounded-xl px-4 py-3 text-xs sm:text-sm text-white focus:outline-none focus:border-red-500">
                </div>

                <div>
                    <label class="block text-xs font-bold text-gray-400 uppercase tracking-wider mb-2">Password Baru (Kosongkan jika tidak ingin mengubah password)</label>
                    <input type="password" name="password_baru" placeholder="Minimal 6 karakter..." class="w-full bg-inputbg border border-bordergray rounded-xl px-4 py-3 text-xs sm:text-sm text-white focus:outline-none focus:border-red-500">
                </div>

                <div>
                    <label class="block text-xs font-bold text-gray-400 uppercase tracking-wider mb-2">Konfirmasi Password Baru</label>
                    <input type="password" name="konfirmasi_baru" placeholder="Ulangi password baru..." class="w-full bg-inputbg border border-bordergray rounded-xl px-4 py-3 text-xs sm:text-sm text-white focus:outline-none focus:border-red-500">
                </div>

                <div class="pt-4">
                    <button type="submit" class="w-full bg-kempo_red hover:bg-kempo_red_hover text-white text-xs font-extrabold py-3.5 px-6 rounded-xl transition uppercase tracking-wider shadow-lg shadow-red-900/30 cursor-pointer">
                        Simpan Perubahan Kredensial
                    </button>
                </div>
            </form>
        </div>

    </main>

    <!-- Script Mobile Drawer Toggle -->
    <script>
        const menuBtn = document.getElementById('mobile-menu-btn');
        const sidebarContainer = document.getElementById('sidebar-container');
        const backdrop = document.getElementById('sidebar-backdrop');
        function toggleSidebar() {
            sidebarContainer.classList.toggle('-translate-x-full');
            backdrop.classList.toggle('hidden');
        }
        if(menuBtn) menuBtn.addEventListener('click', toggleSidebar);
        if(backdrop) backdrop.addEventListener('click', toggleSidebar);
    </script>
</body>
</html>