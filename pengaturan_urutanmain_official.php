<?php
// pengaturan_urutanmain_official.php
// Admin control untuk menentukan Hari Aktif / Preview yang tampil di portal Manager Official.

if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/config.php';

if (empty($_SESSION['admin_logged_in'])) {
    header('Location: login_admin.php');
    exit;
}

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$success = '';
$error = '';

try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS official_schedule_display (
        court_id INT NOT NULL PRIMARY KEY,
        hari_aktif INT NOT NULL DEFAULT 1,
        hari_preview INT NOT NULL DEFAULT 0,
        preview_enabled TINYINT(1) NOT NULL DEFAULT 0,
        hide_selesai TINYINT(1) NOT NULL DEFAULT 0,
        max_antrian INT NOT NULL DEFAULT 0,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        KEY idx_osd_hari_aktif (hari_aktif)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
} catch (Throwable $e) {
    $error = 'Tabel pengaturan Official tidak dapat disiapkan: ' . $e->getMessage();
}

$jumlahCourt = 1;
$jumlahHari = 1;
try {
    $cfg = $pdo->query("SELECT jumlah_court,jumlah_hari FROM config_jadwal WHERE id=1 LIMIT 1")->fetch(PDO::FETCH_ASSOC) ?: [];
    $jumlahCourt = max(1, (int)($cfg['jumlah_court'] ?? 1));
    $jumlahHari = max(1, (int)($cfg['jumlah_hari'] ?? 1));
} catch (Throwable $e) {
    if ($error === '') $error = 'Konfigurasi jumlah Court/Hari tidak dapat dibaca: ' . $e->getMessage();
}

// Hari resmi Official dikendalikan oleh proses Generate Jadwal, bukan halaman ini.
$officialPublishedDay = 1;
try {
    $stPublished = $pdo->prepare("SELECT setting_value FROM pengaturan_sistem WHERE setting_key='official_generated_day' LIMIT 1");
    $stPublished->execute();
    $rawPublished = $stPublished->fetchColumn();
    if ($rawPublished !== false && (int)$rawPublished > 0) $officialPublishedDay = max(1, (int)$rawPublished);
} catch (Throwable $e) {
    $officialPublishedDay = 1;
}

// Pastikan setiap Court punya baris konfigurasi. Hanya admin page yang melakukan ini.
try {
    $ins = $pdo->prepare("INSERT IGNORE INTO official_schedule_display
        (court_id,hari_aktif,hari_preview,preview_enabled,hide_selesai,max_antrian)
        VALUES (?,1,0,0,0,0)");
    for ($c=1; $c<=$jumlahCourt; $c++) $ins->execute([$c]);
} catch (Throwable $e) {
    if ($error === '') $error = 'Konfigurasi Court Official tidak dapat diinisialisasi: ' . $e->getMessage();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $error === '') {
    $token = (string)($_POST['csrf_token'] ?? '');
    if ($token === '' || !hash_equals((string)$_SESSION['csrf_token'], $token)) {
        $error = 'Token keamanan tidak valid. Muat ulang halaman.';
    } else {
        $action = (string)($_POST['action'] ?? '');
        try {
            if ($action === 'save_all') {
                $hideSelesai = $_POST['hide_selesai'] ?? [];
                $maxAntrian = $_POST['max_antrian'] ?? [];

                $pdo->beginTransaction();
                $st = $pdo->prepare("UPDATE official_schedule_display
                                     SET hide_selesai=?, max_antrian=?
                                     WHERE court_id=?");
                for ($c=1; $c<=$jumlahCourt; $c++) {
                    $hs = !empty($hideSelesai[$c]) ? 1 : 0;
                    $ma = max(0, min(200, (int)($maxAntrian[$c] ?? 0)));
                    $st->execute([$hs,$ma,$c]);
                }
                $pdo->commit();
                $success = 'Pengaturan tampilan Official berhasil disimpan. Hari resmi tetap mengikuti Generate Jadwal.';
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $error = 'Gagal menyimpan pengaturan: ' . $e->getMessage();
        }
    }
}

$settings = [];
try {
    $rows = $pdo->query("SELECT * FROM official_schedule_display ORDER BY court_id ASC")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    foreach ($rows as $r) $settings[(int)$r['court_id']] = $r;
} catch (Throwable $e) {}

function courtCodeAdminOfficial(int $id): string {
    return chr(64 + max(1, min(26, $id)));
}
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Pengaturan Urutan Main Official - MASS KENSHI</title>
<script src="https://cdn.tailwindcss.com"></script>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700;800;900&display=swap" rel="stylesheet">
<script>
tailwind.config={theme:{extend:{fontFamily:{sans:['Inter','sans-serif']},colors:{pagebg:'#070b14',sidebarbg:'#0f172a',cardbg:'#131d2c',inputbg:'#090e18',bordergray:'#263448'}}}}
</script>
</head>
<body class="bg-pagebg text-slate-200 font-sans min-h-screen flex">
<div class="hidden md:block shrink-0">
<?php if (file_exists(__DIR__.'/sidebar.php')) include __DIR__.'/sidebar.php'; ?>
</div>
<main class="flex-1 p-4 md:p-8 overflow-x-hidden">
<div class="max-w-7xl mx-auto space-y-6">
    <div class="flex flex-col lg:flex-row lg:items-end justify-between gap-4 border-b border-bordergray pb-5">
        <div>
            <div class="text-[10px] font-black tracking-[.2em] uppercase text-cyan-300">Manager Official Display Control</div>
            <h1 class="text-2xl font-black text-white mt-1">Pengaturan Urutan Main Official</h1>
            <p class="text-xs text-slate-400 mt-2 max-w-3xl">Mengatur opsi tampilan per Court. <strong>Hari resmi mengikuti proses Generate Jadwal</strong> dan tidak dapat dioverride dari halaman ini. Pengaturan tidak mengubah rundown_detail, drawing, nilai, atau status pertandingan.</p>
        </div>
        <a href="urutanmain_official.php" target="_blank" class="rounded-xl border border-cyan-500/30 bg-cyan-500/10 px-4 py-3 text-xs font-black text-cyan-200 hover:bg-cyan-500/20">Buka Tampilan Official ↗</a>
    </div>

    <?php if ($success): ?><div class="rounded-xl border border-emerald-600/50 bg-emerald-950/40 px-4 py-3 text-sm font-bold text-emerald-300">✅ <?= htmlspecialchars($success) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="rounded-xl border border-red-600/50 bg-red-950/40 px-4 py-3 text-sm font-bold text-red-300">❌ <?= htmlspecialchars($error) ?></div><?php endif; ?>

    <div class="grid grid-cols-1 xl:grid-cols-[1fr_auto] gap-4">
        <div class="rounded-2xl border border-bordergray bg-cardbg p-5">
            <div class="text-xs font-black uppercase tracking-widest text-white">Hari Resmi Official</div>
            <div class="mt-3 flex items-center gap-3 flex-wrap">
                <div class="rounded-xl border border-blue-500/40 bg-blue-500/10 px-5 py-4">
                    <div class="text-[10px] uppercase font-black tracking-widest text-blue-300">Sedang Dipublikasikan</div>
                    <div class="text-2xl font-black text-white mt-1">Hari ke-<?= (int)$officialPublishedDay ?></div>
                </div>
                <div class="text-[11px] text-slate-400 max-w-2xl leading-relaxed">
                    Hari ini bersumber dari <code class="text-cyan-300">official_generated_day</code> dan berubah hanya setelah proses Generate Hari berikutnya berhasil. Dengan demikian halaman Official dan API selalu membaca hari yang sama.
                </div>
            </div>
        </div>
        <div class="rounded-2xl border border-emerald-500/30 bg-emerald-500/10 p-5 min-w-[260px]">
            <div class="text-xs font-black uppercase tracking-widest text-emerald-200">Mode Aman</div>
            <p class="text-[11px] text-emerald-100/70 mt-2 leading-relaxed">Halaman ini hanya mengatur penyaringan visual. Tidak tersedia tombol pergantian hari manual atau preview hari yang belum dipublikasikan.</p>
        </div>
    </div>

    <form method="post" class="space-y-5">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
        <input type="hidden" name="action" value="save_all">
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
        <?php for ($c=1;$c<=$jumlahCourt;$c++): $s=$settings[$c] ?? []; ?>
            <section class="rounded-2xl border border-bordergray bg-cardbg overflow-hidden shadow-xl">
                <div class="flex items-center justify-between px-5 py-4 border-b border-bordergray bg-slate-950/30">
                    <div>
                        <div class="text-[10px] uppercase tracking-widest font-black text-cyan-300">Court <?= $c ?> · Matras <?= htmlspecialchars(courtCodeAdminOfficial($c)) ?></div>
                        <div class="text-sm font-black text-white mt-1">Mengikuti Hari Resmi <?= (int)$officialPublishedDay ?></div>
                    </div>
                    <span class="rounded-full border border-emerald-500/30 bg-emerald-500/10 px-3 py-1 text-[9px] font-black text-emerald-300">LIVE CONTROL</span>
                </div>
                <div class="p-5 grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div class="sm:col-span-2 rounded-xl border border-blue-500/20 bg-blue-500/5 p-3">
                        <div class="text-[10px] uppercase tracking-wider font-black text-blue-300">Hari Jadwal</div>
                        <div class="text-sm font-black text-white mt-1">Hari ke-<?= (int)$officialPublishedDay ?> · mengikuti Generate Jadwal</div>
                    </div>
                    <label class="flex items-start gap-3 rounded-xl border border-bordergray bg-inputbg p-3 cursor-pointer">
                        <input type="checkbox" name="hide_selesai[<?= $c ?>]" value="1" class="mt-0.5" <?= !empty($s['hide_selesai'])?'checked':'' ?>>
                        <span><span class="block text-xs font-black text-white">Sembunyikan Selesai</span><span class="block text-[10px] text-slate-500 mt-1">Partai selesai tidak memenuhi layar Official.</span></span>
                    </label>
                    <div class="sm:col-span-2">
                        <label class="block text-[10px] uppercase tracking-wider font-black text-slate-500 mb-2">Maksimum Antrian Ditampilkan</label>
                        <div class="flex gap-3 items-center">
                            <input type="number" name="max_antrian[<?= $c ?>]" min="0" max="200" value="<?= (int)($s['max_antrian']??0) ?>" class="w-32 rounded-xl border border-bordergray bg-inputbg px-3 py-3 text-sm font-black text-white">
                            <span class="text-[10px] text-slate-500">0 = tampilkan semua partai pada hari tersebut.</span>
                        </div>
                    </div>
                </div>
            </section>
        <?php endfor; ?>
        </div>
        <div class="sticky bottom-4 flex justify-end">
            <button class="rounded-xl bg-emerald-600 hover:bg-emerald-500 px-6 py-3.5 text-xs font-black text-white shadow-2xl shadow-emerald-950/50">💾 Simpan Pengaturan Official</button>
        </div>
    </form>
</div>
</main>
</body>
</html>
