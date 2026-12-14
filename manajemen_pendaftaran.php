<?php
// manajemen_pendaftaran.php
    // Panggil pengecekan autentikasi
require_once 'auth_check.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once 'config.php';

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header("Location: login_admin.php");
    exit;
}

// Inisialisasi token CSRF jika belum ada
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Ambil status pengaturan dari database
try {
    $stmt = $pdo->query("SELECT tahap_key, status_buka FROM pengaturan_pendaftaran");
    $pengaturan = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $pengaturan[$row['tahap_key']] = $row['status_buka'];
    }
} catch (PDOException $e) {
    $pengaturan = [];
}

// Nilai default jika database kosong
$kontingen_baru = $pengaturan['kontingen_baru'] ?? 0;
$db_atlet  = $pengaturan['database_atlet'] ?? 0;
$by_number = $pengaturan['by_number'] ?? 0;
$by_name   = $pengaturan['by_name'] ?? 0;
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manajemen Pendaftaran - Panitia Portal</title>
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
            <button id="mobile-menu-btn" class="text-gray-300 hover:text-white focus:outline-none p-1.5 rounded-xl bg-adminbg border border-bordergray">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                </svg>
            </button>
            <span class="font-bold text-white text-sm tracking-wide">PENDAFTARAN</span>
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
        <div class="border-b border-bordergray pb-4">
            <h1 class="text-xl sm:text-2xl font-black text-white tracking-wide">Manajemen Pendaftaran</h1>
            <p class="text-gray-400 text-xs mt-1">Buka atau tutup akses tahapan pendaftaran bagi seluruh kontingen secara real-time.</p>
        </div>

        <!-- Notifikasi -->
        <?php if(isset($_SESSION['notif_pesan'])): ?>
            <div class="p-4 rounded-xl border text-xs sm:text-sm font-medium <?= $_SESSION['notif_tipe'] == 'sukses' ? 'bg-green-900/35 border-green-700 text-green-400' : 'bg-red-900/35 border-red-700 text-red-400' ?>">
                <span><?= htmlspecialchars($_SESSION['notif_pesan']); ?></span>
            </div>
            <?php unset($_SESSION['notif_pesan']); unset($_SESSION['notif_tipe']); ?>
        <?php endif; ?>

        <form action="proses_manajemen_pendaftaran.php" method="POST">
            <!-- Token CSRF Wajib Disematkan -->
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)$_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">

            <div class="bg-cardbg border border-bordergray p-5 sm:p-6 rounded-2xl shadow-xl max-w-3xl space-y-6">
                <h2 class="text-white font-bold text-xs sm:text-sm uppercase tracking-wider border-b border-bordergray pb-3">Kontrol Status Tahapan Pendaftaran</h2>

                <!-- Opsi 0: Pendaftaran Kontingen Baru -->
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 p-4 bg-inputbg rounded-xl border border-emerald-900/70">
                    <div>
                        <h3 class="text-white font-bold text-sm sm:text-base">Pendaftaran Kontingen Baru</h3>
                        <p class="text-gray-400 text-[11px] sm:text-xs mt-0.5">Menampilkan tombol Daftar Kontingen Baru pada halaman utama.</p>
                        <p class="text-gray-500 text-[10px] mt-1">Kunci Sistem: <span class="text-emerald-400 font-mono">kontingen_baru</span></p>
                    </div>
                    <div class="flex items-center justify-between sm:justify-end gap-3 pt-2 sm:pt-0 border-t sm:border-0 border-bordergray/50">
                        <span class="text-xs font-bold px-2.5 py-1 rounded-lg <?= ($kontingen_baru == 1) ? 'bg-green-950/60 border border-green-900 text-green-400' : 'bg-red-950/60 border border-red-900 text-red-400'; ?>">
                            <?= ($kontingen_baru == 1) ? 'DIBUKA' : 'DITUTUP'; ?>
                        </span>
                        <input type="checkbox" name="kontingen_baru" value="1" <?= ($kontingen_baru == 1) ? 'checked' : ''; ?> class="w-6 h-6 accent-emerald-600 cursor-pointer">
                    </div>
                </div>

                <!-- Opsi 1: Database Atlet -->
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 p-4 bg-inputbg rounded-xl border border-bordergray">
                    <div>
                        <h3 class="text-white font-bold text-sm sm:text-base">Database Atlet (KTP Digital)</h3>
                        <p class="text-gray-400 text-[11px] sm:text-xs mt-0.5">Kunci Sistem (Key): <span class="text-red-400 font-mono">database_atlet</span></p>
                    </div>
                    <div class="flex items-center justify-between sm:justify-end gap-3 pt-2 sm:pt-0 border-t sm:border-0 border-bordergray/50">
                        <span class="text-xs font-bold px-2.5 py-1 rounded-lg <?= ($db_atlet == 1) ? 'bg-green-950/60 border border-green-900 text-green-400' : 'bg-red-950/60 border border-red-900 text-red-400'; ?>">
                            <?= ($db_atlet == 1) ? 'DIBUKA' : 'DITUTUP'; ?>
                        </span>
                        <input type="checkbox" name="database_atlet" value="1" <?= ($db_atlet == 1) ? 'checked' : ''; ?> class="w-6 h-6 accent-red-600 cursor-pointer">
                    </div>
                </div>

                <!-- Opsi 2: By Number -->
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 p-4 bg-inputbg rounded-xl border border-bordergray">
                    <div>
                        <h3 class="text-white font-bold text-sm sm:text-base">Pendaftaran Tahap 1 (By Number)</h3>
                        <p class="text-gray-400 text-[11px] sm:text-xs mt-0.5">Kunci Sistem (Key): <span class="text-red-400 font-mono">by_number</span></p>
                    </div>
                    <div class="flex items-center justify-between sm:justify-end gap-3 pt-2 sm:pt-0 border-t sm:border-0 border-bordergray/50">
                        <span class="text-xs font-bold px-2.5 py-1 rounded-lg <?= ($by_number == 1) ? 'bg-green-950/60 border border-green-900 text-green-400' : 'bg-red-950/60 border border-red-900 text-red-400'; ?>">
                            <?= ($by_number == 1) ? 'DIBUKA' : 'DITUTUP'; ?>
                        </span>
                        <input type="checkbox" name="by_number" value="1" <?= ($by_number == 1) ? 'checked' : ''; ?> class="w-6 h-6 accent-red-600 cursor-pointer">
                    </div>
                </div>

                <!-- Opsi 3: By Name -->
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 p-4 bg-inputbg rounded-xl border border-bordergray">
                    <div>
                        <h3 class="text-white font-bold text-sm sm:text-base">Pendaftaran Tahap 2 (By Name)</h3>
                        <p class="text-gray-400 text-[11px] sm:text-xs mt-0.5">Kunci Sistem (Key): <span class="text-red-400 font-mono">by_name</span></p>
                    </div>
                    <div class="flex items-center justify-between sm:justify-end gap-3 pt-2 sm:pt-0 border-t sm:border-0 border-bordergray/50">
                        <span class="text-xs font-bold px-2.5 py-1 rounded-lg <?= ($by_name == 1) ? 'bg-green-950/60 border border-green-900 text-green-400' : 'bg-red-950/60 border border-red-900 text-red-400'; ?>">
                            <?= ($by_name == 1) ? 'DIBUKA' : 'DITUTUP'; ?>
                        </span>
                        <input type="checkbox" name="by_name" value="1" <?= ($by_name == 1) ? 'checked' : ''; ?> class="w-6 h-6 accent-red-600 cursor-pointer">
                    </div>
                </div>

                <!-- Tombol Simpan -->
                <button type="submit" class="w-full bg-red-700 hover:bg-red-800 active:scale-95 text-white font-bold py-3 px-6 rounded-xl shadow-lg transition uppercase tracking-wider text-xs cursor-pointer">
                    Simpan Perubahan Status Pendaftaran
                </button>
            </div>
        </form>
    </main>

    <!-- SCRIPT MOBILE DRAWER TOGGLE -->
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