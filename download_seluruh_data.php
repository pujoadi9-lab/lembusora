<?php
// MASS KENSHI FULL ARCHIVE V1 - download_seluruh_data.php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/archive_full_lib.php';

if (empty($_SESSION['admin_logged_in'])) {
    header('Location: login_admin.php');
    exit;
}

if (isset($_GET['action']) && $_GET['action'] === 'download_full_archive') {
    $built = null;
    try {
        @set_time_limit(0);
        $built = mkArchiveBuildFullZip($pdo, __DIR__);

        // Penanda server-side bahwa admin pada session ini sudah membuat arsip valid.
        $_SESSION['full_archive_verified_at'] = time();
        $_SESSION['full_archive_filename'] = $built['filename'];
        $_SESSION['full_archive_sha256'] = $built['sha256'];
        $_SESSION['full_archive_table_count'] = (int)($built['manifest']['database']['table_count'] ?? 0);
        $_SESSION['full_archive_total_rows'] = (int)($built['manifest']['database']['total_rows'] ?? 0);
        $_SESSION['full_archive_media_count'] = (int)($built['manifest']['media']['file_count'] ?? 0);
        session_write_close();

        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . basename($built['filename']) . '"');
        header('Content-Length: ' . $built['size']);
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('Pragma: no-cache');
        $fh = fopen($built['zip_path'], 'rb');
        if (!$fh) throw new RuntimeException('Arsip sudah dibuat tetapi tidak dapat dibaca untuk download.');
        while (!feof($fh)) {
            echo fread($fh, 1024 * 1024);
            @ob_flush();
            flush();
        }
        fclose($fh);
        mkArchiveRemoveTree($built['temp_dir']);
        exit;
    } catch (Throwable $e) {
        if ($built && !empty($built['temp_dir'])) mkArchiveRemoveTree($built['temp_dir']);
        if (session_status() !== PHP_SESSION_ACTIVE) session_start();
        $_SESSION['notif_pesan'] = 'Gagal membuat Full Archive: ' . $e->getMessage();
        $_SESSION['notif_tipe'] = 'error';
        header('Location: download_seluruh_data.php');
        exit;
    }
}

// Legacy JSON tetap disediakan hanya untuk kompatibilitas lama, bukan arsip final.
if (isset($_GET['action']) && $_GET['action'] === 'download_json_legacy') {
    try {
        $tables = mkArchiveListTables($pdo);
        $backup = [
            'app_name' => 'MASS KENSHI - LEGACY JSON',
            'exported_at' => date('Y-m-d H:i:s'),
            'warning' => 'Legacy JSON tidak menyertakan file media. Gunakan FULL ARCHIVE ZIP untuk arsip final.',
            'tables' => [],
        ];
        foreach ($tables as $table) {
            $backup['tables'][$table] = $pdo->query("SELECT * FROM `{$table}`")->fetchAll(PDO::FETCH_ASSOC);
        }
        $filename = 'backup_legacy_kempo_' . date('Ymd_His') . '.json';
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        echo json_encode($backup, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    } catch (Throwable $e) {
        $_SESSION['notif_pesan'] = 'Gagal membuat Legacy JSON: ' . $e->getMessage();
        $_SESSION['notif_tipe'] = 'error';
        header('Location: download_seluruh_data.php');
        exit;
    }
}

$tournamentName = mkArchiveTournamentName($pdo);
$tables = [];
try { $tables = mkArchiveListTables($pdo); } catch (Throwable $e) {}
$keyTables = [
    'kontingen' => 'Kontingen',
    'atlet' => 'Atlet / Kenshi',
    'master_kelas' => 'Master Kelas',
    'hasil_drawing' => 'Hasil Drawing',
    'rundown_detail' => 'Rundown',
    'hasil_embu' => 'Hasil Embu',
    'penilaian_embu_disahkan' => 'Nilai Embu Disahkan',
    'log_skor_bagan' => 'Skor Randori / Bagan',
    'perolehan_medali' => 'Perolehan Medali',
    'audit_trail_nilai' => 'Audit Nilai',
    'audit_juri_snapshot' => 'Snapshot Juri',
    'wasit_sessions_log' => 'Log Login Juri',
    'pengesahan_pertandingan' => 'Pengesahan Pertandingan',
    'manajer_official' => 'Manager / Official',
    'daftar_wasit' => 'Master Wasit',
    'var_recordings' => 'Rekaman VAR',
];
$keyStats = [];
foreach ($keyTables as $table => $label) {
    $exists = in_array($table, $tables, true);
    $count = null;
    if ($exists) {
        try { $count = (int)$pdo->query("SELECT COUNT(*) FROM `{$table}`")->fetchColumn(); } catch (Throwable $e) { $count = null; }
    }
    $keyStats[$table] = ['label'=>$label,'exists'=>$exists,'count'=>$count];
}
$mediaCount = 0;
$mediaBytes = 0;
try {
    $mediaSummary = mkArchiveMediaSummary(__DIR__);
    $mediaCount = (int)$mediaSummary['count'];
    $mediaBytes = (int)$mediaSummary['bytes'];
} catch (Throwable $e) {}
$zipReady = class_exists('ZipArchive');
$lastArchiveAt = (int)($_SESSION['full_archive_verified_at'] ?? 0);
$lastArchiveFresh = $lastArchiveAt > 0 && (time() - $lastArchiveAt) <= 43200;
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>Full Archive Kejuaraan - MASS KENSHI</title>
<script src="https://cdn.tailwindcss.com"></script>
<style>body{font-family:Inter,ui-sans-serif,system-ui,sans-serif}</style>
</head>
<body class="bg-slate-950 text-slate-200 min-h-screen flex flex-col md:flex-row overflow-x-hidden">
<header class="md:hidden bg-slate-900 border-b border-slate-800 px-4 py-3 flex items-center justify-between sticky top-0 z-40">
    <button id="mobile-menu-btn" class="rounded-xl bg-slate-950 border border-slate-700 px-3 py-2">☰</button>
    <span class="font-black text-white text-sm">FULL ARCHIVE</span>
    <span class="text-[10px] px-2 py-1 rounded-full border border-emerald-500/30 bg-emerald-500/10 text-emerald-300">ADMIN</span>
</header>
<div id="sidebar-container" class="fixed inset-y-0 left-0 z-50 transform -translate-x-full md:translate-x-0 transition md:static">
    <?php include __DIR__ . '/sidebar.php'; ?>
</div>
<div id="sidebar-backdrop" class="fixed inset-0 bg-black/70 z-40 hidden md:hidden"></div>
<main class="flex-1 p-4 sm:p-6 lg:p-8 overflow-y-auto">
    <div class="max-w-6xl mx-auto space-y-6">
        <div class="border-b border-slate-800 pb-5">
            <div class="text-[10px] uppercase tracking-[.2em] text-emerald-400 font-black">MASS KENSHI · FULL ARCHIVE V1</div>
            <h1 class="mt-1 text-xl sm:text-3xl font-black text-white">📦 Arsip Lengkap Kejuaraan</h1>
            <p class="mt-2 text-xs sm:text-sm text-slate-400">Database seluruh tabel turnamen + schema + seluruh media pada folder uploads + manifest + checksum SHA-256.</p>
        </div>

        <?php if(isset($_SESSION['notif_pesan'])): ?>
        <div class="rounded-xl border p-4 text-sm <?= ($_SESSION['notif_tipe'] ?? '') === 'error' ? 'border-red-800 bg-red-950/30 text-red-300' : 'border-emerald-800 bg-emerald-950/30 text-emerald-300' ?>">
            <?= htmlspecialchars($_SESSION['notif_pesan']) ?>
        </div>
        <?php unset($_SESSION['notif_pesan'], $_SESSION['notif_tipe']); endif; ?>

        <section class="grid grid-cols-1 lg:grid-cols-3 gap-4">
            <div class="lg:col-span-2 rounded-2xl border border-slate-800 bg-slate-900/70 p-5 sm:p-6 shadow-xl">
                <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-4">
                    <div>
                        <div class="text-[10px] uppercase tracking-widest text-slate-500 font-black">Kejuaraan terdeteksi</div>
                        <h2 class="mt-1 text-lg font-black text-white"><?= htmlspecialchars($tournamentName, ENT_QUOTES, 'UTF-8') ?></h2>
                        <p class="mt-2 text-xs text-slate-400 leading-relaxed">Arsip ZIP ini adalah backup utama sebelum Factory Reset. Akun Admin tidak disertakan agar restore tidak mengganti kredensial administrator instalasi aktif.</p>
                    </div>
                    <span class="inline-flex shrink-0 rounded-full border px-3 py-1.5 text-[10px] font-black <?= $zipReady ? 'border-emerald-500/30 bg-emerald-500/10 text-emerald-300' : 'border-red-500/30 bg-red-500/10 text-red-300' ?>">
                        <?= $zipReady ? 'ZIP READY' : 'ZIP EXTENSION TIDAK AKTIF' ?>
                    </span>
                </div>

                <div class="mt-5 grid grid-cols-2 sm:grid-cols-4 gap-3">
                    <div class="rounded-xl border border-slate-800 bg-slate-950/70 p-3"><div class="text-[9px] text-slate-500 uppercase font-black">Tabel</div><div class="text-xl font-black text-white mt-1"><?= count($tables) ?></div></div>
                    <div class="rounded-xl border border-slate-800 bg-slate-950/70 p-3"><div class="text-[9px] text-slate-500 uppercase font-black">Media</div><div class="text-xl font-black text-white mt-1"><?= number_format($mediaCount) ?></div></div>
                    <div class="rounded-xl border border-slate-800 bg-slate-950/70 p-3"><div class="text-[9px] text-slate-500 uppercase font-black">Ukuran Media</div><div class="text-xl font-black text-white mt-1"><?= number_format($mediaBytes / 1048576, 1) ?> MB</div></div>
                    <div class="rounded-xl border border-slate-800 bg-slate-950/70 p-3"><div class="text-[9px] text-slate-500 uppercase font-black">Verifikasi</div><div class="text-xl font-black mt-1 <?= $lastArchiveFresh ? 'text-emerald-300' : 'text-amber-300' ?>"><?= $lastArchiveFresh ? 'AKTIF' : 'BELUM' ?></div></div>
                </div>

                <div class="mt-5 rounded-xl border border-amber-500/20 bg-amber-500/5 p-4 text-xs leading-relaxed text-amber-200/90">
                    <b>Catatan:</b> proses pembuatan arsip dapat memerlukan waktu jika rekaman VAR atau media sangat besar. Proses ini tidak mengubah nilai maupun data pertandingan; hanya membaca database dan file.
                </div>

                <a <?= $zipReady ? 'href="download_seluruh_data.php?action=download_full_archive"' : '' ?> class="mt-5 w-full inline-flex items-center justify-center gap-3 rounded-xl px-5 py-4 text-sm font-black uppercase tracking-wider <?= $zipReady ? 'bg-emerald-600 hover:bg-emerald-500 text-white cursor-pointer' : 'bg-slate-800 text-slate-500 cursor-not-allowed' ?>">
                    📦 Buat & Unduh Full Archive ZIP
                </a>

                <?php if ($lastArchiveFresh): ?>
                <div class="mt-4 rounded-xl border border-emerald-500/30 bg-emerald-500/10 p-4 text-xs text-emerald-200">
                    <div class="font-black">✓ Arsip terakhir terverifikasi pada session ini</div>
                    <div class="mt-1 break-all"><?= htmlspecialchars((string)($_SESSION['full_archive_filename'] ?? '')) ?></div>
                    <div class="mt-1 text-emerald-300/80">SHA-256: <span class="font-mono break-all"><?= htmlspecialchars((string)($_SESSION['full_archive_sha256'] ?? '')) ?></span></div>
                    <div class="mt-1">Berlaku sebagai syarat Factory Reset selama 12 jam.</div>
                </div>
                <?php endif; ?>
            </div>

            <div class="rounded-2xl border border-slate-800 bg-slate-900/70 p-5 shadow-xl">
                <h3 class="text-xs font-black uppercase tracking-wider text-white">Cakupan Data Penting</h3>
                <div class="mt-4 space-y-2 max-h-[520px] overflow-y-auto pr-1">
                    <?php foreach ($keyStats as $s): ?>
                    <div class="flex items-center justify-between gap-3 rounded-lg border border-slate-800 bg-slate-950/60 px-3 py-2">
                        <span class="text-[11px] text-slate-300"><?= htmlspecialchars($s['label']) ?></span>
                        <?php if ($s['exists']): ?>
                            <span class="text-[10px] font-black text-emerald-300"><?= $s['count'] === null ? 'ADA' : number_format($s['count']) ?></span>
                        <?php else: ?>
                            <span class="text-[9px] font-black text-slate-600">BELUM ADA</span>
                        <?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>

        <section class="rounded-2xl border border-slate-800 bg-slate-900/60 p-5">
            <h3 class="text-xs font-black uppercase tracking-wider text-slate-300">Format Lama</h3>
            <p class="mt-2 text-xs text-slate-500">Legacy JSON masih tersedia untuk kompatibilitas, tetapi <b class="text-amber-300">tidak membawa file media</b> dan tidak direkomendasikan sebagai arsip final sebelum reset.</p>
            <a href="download_seluruh_data.php?action=download_json_legacy" class="mt-3 inline-flex rounded-lg border border-slate-700 bg-slate-800 px-3 py-2 text-[10px] font-black text-slate-300 hover:bg-slate-700">Unduh Legacy JSON</a>
        </section>
    </div>
</main>
<script>
const btn=document.getElementById('mobile-menu-btn'), side=document.getElementById('sidebar-container'), back=document.getElementById('sidebar-backdrop');
if(btn&&side&&back){btn.addEventListener('click',()=>{side.classList.remove('-translate-x-full');back.classList.remove('hidden')});back.addEventListener('click',()=>{side.classList.add('-translate-x-full');back.classList.add('hidden')})}
</script>
</body>
</html>
