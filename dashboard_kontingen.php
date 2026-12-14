<?php
// dashboard_kontingen.php
// V8 - Tambah menu INPUT OFFICIAL + direct bridge ke portal_official.php

// Pastikan session hanya dimulai sekali.
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Gunakan path absolut agar tetap aman walau file dipanggil dari working directory berbeda.
require_once __DIR__ . '/config.php';

// Helper escape output HTML. Gunakan nama khusus agar tidak bentrok dengan helper lain di config.php.
function dashboardKontingenEscape($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// Validasi apakah sesi kontingen aktif.
if (($_SESSION['kontingen_logged_in'] ?? false) !== true) {
    header('Location: index.php');
    exit;
}

// Ambil data sesi dengan fallback agar tidak menimbulkan Undefined array key.
$kontingen_id   = (int)($_SESSION['kontingen_id'] ?? 0);
$nama_kontingen = trim((string)($_SESSION['nama_kontingen'] ?? ''));

// Jika sesi login ada tetapi identitas kontingen tidak lengkap, kembalikan ke halaman awal.
if ($kontingen_id <= 0 || $nama_kontingen === '') {
    header('Location: index.php');
    exit;
}

// CEK APAKAH INI ADMIN YANG SEDANG MENYAMAR (IMPERSONATE)
$is_impersonating = (($_SESSION['is_impersonating'] ?? false) === true);

// Default tetap sama seperti fungsi lama: bila konfigurasi tidak tersedia, menu dianggap terbuka.
$status_pendaftaran = [
    'database_atlet' => 1,
    'by_number'      => 1,
    'by_name'        => 1,
];

// Ambil status buka/tutup pendaftaran dari database.
try {
    if (isset($pdo) && $pdo instanceof PDO) {
        $stmt = $pdo->query("SELECT tahap_key, status_buka FROM pengaturan_pendaftaran");
        if ($stmt) {
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $key = trim((string)($row['tahap_key'] ?? ''));
                if ($key !== '') {
                    $status_pendaftaran[$key] = (int)($row['status_buka'] ?? 0);
                }
            }
        }
    }
} catch (\Throwable $e) {
    // Pertahankan fallback lama agar fungsi dashboard tetap berjalan.
}

$buka_db_atlet  = (($status_pendaftaran['database_atlet'] ?? 1) === 1);
$buka_by_number = (($status_pendaftaran['by_number'] ?? 1) === 1);
$buka_by_name   = (($status_pendaftaran['by_name'] ?? 1) === 1);

// Metadata kejuaraan dengan fallback aman.
$nama_kejuaraan = 'Kejuaraan Shorinji Kempo';
$logo_kejuaraan = 'assets/img/logo_default.png';

try {
    if (function_exists('getNamaKejuaraan')) {
        $nama = trim((string)getNamaKejuaraan($pdo));
        if ($nama !== '') {
            $nama_kejuaraan = $nama;
        }
    }

    if (function_exists('getLogoPath')) {
        $logo = trim((string)getLogoPath($pdo, 'logo_kejuaraan'));
        if ($logo !== '') {
            $logo_kejuaraan = $logo;
        }
    }
} catch (\Throwable $e) {
    // Gunakan fallback di atas jika helper konfigurasi gagal.
}

// Cache-busting tetap dipertahankan tanpa memaksa browser mengunduh ulang setiap request.
$logo_version = '1';
if (!preg_match('~^https?://~i', $logo_kejuaraan)) {
    $logo_file = __DIR__ . '/' . ltrim($logo_kejuaraan, '/\\');
    if (is_file($logo_file)) {
        $logo_version = (string)filemtime($logo_file);
    }
}

// Ambil notifikasi sekali lalu hapus dari session (flash message sederhana).
$notif_pesan = isset($_SESSION['notif_pesan']) ? (string)$_SESSION['notif_pesan'] : '';
$notif_tipe  = isset($_SESSION['notif_tipe']) ? (string)$_SESSION['notif_tipe'] : '';
if ($notif_pesan !== '') {
    unset($_SESSION['notif_pesan'], $_SESSION['notif_tipe']);
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Kontingen - <?= dashboardKontingenEscape($nama_kontingen); ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: { sans: ['Inter', 'sans-serif'] },
                    colors: {
                        pagebg: '#121212', cardbg: '#1a1a1a', inputbg: '#0a0a0a',
                        bordergray: '#2a2a2a', kempo_red: '#dc2626', kempo_red_hover: '#b91c1c'
                    }
                }
            }
        }
    </script>
</head>
<body class="bg-pagebg font-sans text-gray-300 min-h-screen">

    <!-- BANNER PERINGATAN KECIL KHUSUS SUPER ADMIN -->
    <?php if ($is_impersonating): ?>
    <div class="bg-emerald-900 border-b border-emerald-700 text-emerald-100 text-xs font-bold text-center py-2.5 px-4 shadow-lg sticky top-0 z-50 flex items-center justify-center gap-2">
        <span>⚠️ MODE SUPER ADMIN: Anda sedang mengakses panel kontingen <strong><?= dashboardKontingenEscape($nama_kontingen); ?></strong> atas hak akses panitia.</span>
        <a href="stop_impersonate.php" class="bg-emerald-950 hover:bg-black text-white px-3 py-1 rounded-lg border border-emerald-600 transition underline">
            Kembali ke Panel Admin
        </a>
    </div>
    <?php endif; ?>

    <div class="max-w-6xl mx-auto p-6 sm:p-10 space-y-8">
        
        <!-- HEADER DASHBOARD -->
        <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center border-b border-bordergray pb-6 gap-4">
            <div class="flex items-center gap-4">
                <img src="<?= dashboardKontingenEscape($logo_kejuaraan); ?>?v=<?= dashboardKontingenEscape($logo_version); ?>" alt="Logo <?= dashboardKontingenEscape($nama_kejuaraan); ?>" class="h-14 w-14 object-contain bg-cardbg p-1.5 rounded-xl border border-bordergray shadow-inner">
                <div>
                    <span class="text-xs font-bold text-red-500 uppercase tracking-widest bg-red-950/40 border border-red-900 px-3 py-1 rounded-full">
                        Portal Kontingen
                    </span>
                    <h1 class="text-2xl font-extrabold text-white tracking-wide mt-1.5"><?= dashboardKontingenEscape($nama_kontingen); ?></h1>
                </div>
            </div>

            <!-- TOMBOL KELUAR BERDASARKAN SIAPA YANG MASUK -->
            <?php if ($is_impersonating): ?>
                <a href="stop_impersonate.php" class="bg-emerald-950/60 border border-emerald-800 hover:bg-emerald-900 text-emerald-300 text-xs font-bold py-2.5 px-5 rounded-xl transition-colors">
                    &larr; Tutup Panel & Kembali ke Admin
                </a>
            <?php else: ?>
                <a href="logout_kontingen.php" class="bg-red-950/50 border border-red-900 hover:bg-red-900 text-red-300 text-xs font-bold py-2.5 px-4 rounded-xl transition-colors">
                    Keluar (Log Out)
                </a>
            <?php endif; ?>
        </div>

        <!-- Notifikasi Sistem -->
        <?php if ($notif_pesan !== ''): ?>
            <div class="p-4 rounded-xl text-sm font-medium border <?= $notif_tipe === 'sukses' ? 'bg-green-900/30 border-green-800 text-green-400' : 'bg-red-900/30 border-red-800 text-red-400' ?>" role="alert">
                <?= dashboardKontingenEscape($notif_pesan); ?>
            </div>
        <?php endif; ?>

        <!-- GRID MENU UTAMA KONTINGEN -->
        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-6">
            
            <!-- 1. Database Atlet -->
            <?php if ($buka_db_atlet): ?>
                <a href="database_atlet.php" class="bg-cardbg border border-bordergray rounded-2xl p-6 text-center shadow-xl hover:border-red-500 transition-all group block">
                    <span class="text-[11px] font-bold text-green-400 uppercase tracking-widest block mb-1">🟢 AKTIF</span>
                    <div class="text-xl font-black italic text-white group-hover:text-red-500 transition-colors">Database Atlet</div>
                    <p class="text-xs text-gray-400 mt-2">Kelola data kenshi dan upload dokumen.</p>
                </a>
            <?php else: ?>
                <div class="bg-cardbg border border-bordergray rounded-2xl p-6 text-center shadow-xl opacity-60 cursor-not-allowed">
                    <span class="text-[11px] font-bold text-red-500 uppercase tracking-widest block mb-1">🔴 DITUTUP</span>
                    <div class="text-xl font-black italic text-gray-500">Database Atlet</div>
                    <p class="text-xs text-gray-600 mt-2">Akses ditutup oleh Panitia/Admin.</p>
                </div>
            <?php endif; ?>

            <!-- 2. Tahap 1: By Number -->
            <?php if ($buka_by_number): ?>
                <a href="pendaftaran_by_number.php" class="bg-cardbg border border-bordergray rounded-2xl p-6 text-center shadow-xl hover:border-red-500 transition-all group block">
                    <span class="text-[11px] font-bold text-green-400 uppercase tracking-widest block mb-1">🟢 AKTIF</span>
                    <div class="text-xl font-black italic text-white group-hover:text-red-500 transition-colors">Tahap 1: By Number</div>
                    <p class="text-xs text-gray-400 mt-2">Tentukan kuota kelas tanding dojo.</p>
                </a>
            <?php else: ?>
                <div class="bg-cardbg border border-bordergray rounded-2xl p-6 text-center shadow-xl opacity-60 cursor-not-allowed">
                    <span class="text-[11px] font-bold text-red-500 uppercase tracking-widest block mb-1">🔴 DITUTUP</span>
                    <div class="text-xl font-black italic text-gray-500">Tahap 1: By Number</div>
                    <p class="text-xs text-gray-600 mt-2">Akses ditutup oleh Panitia/Admin.</p>
                </div>
            <?php endif; ?>

            <!-- 3. Tahap 2: By Name (DIARAHKAN KE CEK AKSES GERBANG) -->
            <?php if ($buka_by_name): ?>
                <a href="cek_akses_by_name.php" class="bg-cardbg border border-bordergray rounded-2xl p-6 text-center shadow-xl hover:border-red-500 transition-all group block">
                    <span class="text-[11px] font-bold text-green-400 uppercase tracking-widest block mb-1">🟢 AKTIF</span>
                    <div class="text-xl font-black italic text-white group-hover:text-red-500 transition-colors">Tahap 2: By Name</div>
                    <p class="text-xs text-gray-400 mt-2">Petakan nama kenshi ke kelas tanding.</p>
                </a>
            <?php else: ?>
                <div class="bg-cardbg border border-bordergray rounded-2xl p-6 text-center shadow-xl opacity-60 cursor-not-allowed">
                    <span class="text-[11px] font-bold text-red-500 uppercase tracking-widest block mb-1">🔴 DITUTUP</span>
                    <div class="text-xl font-black italic text-gray-500">Tahap 2: By Name</div>
                    <p class="text-xs text-gray-600 mt-2">Akses ditutup oleh Panitia/Admin.</p>
                </div>
            <?php endif; ?>

            <!-- 4. Input Official -->
            <a href="portal_official.php?from=dashboard"
               class="bg-cardbg border border-bordergray rounded-2xl p-6 text-center shadow-xl hover:border-sky-500 transition-all group block">
                <span class="text-[11px] font-bold text-sky-400 uppercase tracking-widest block mb-1">👥 DATA OFFICIAL</span>
                <div class="text-xl font-black italic text-white group-hover:text-sky-400 transition-colors">Input Official</div>
                <p class="text-xs text-gray-400 mt-2">Daftarkan Manajer, Pelatih, dan Official kontingen.</p>
            </a>

        </div>

    </div>

</body>
</html>