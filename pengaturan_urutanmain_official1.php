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
} catch (Throwable $e) {}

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
                $hariAktif = $_POST['hari_aktif'] ?? [];
                $hariPreview = $_POST['hari_preview'] ?? [];
                $previewEnabled = $_POST['preview_enabled'] ?? [];
                $hideSelesai = $_POST['hide_selesai'] ?? [];
                $maxAntrian = $_POST['max_antrian'] ?? [];

                $pdo->beginTransaction();
                $st = $pdo->prepare("INSERT INTO official_schedule_display
                    (court_id,hari_aktif,hari_preview,preview_enabled,hide_selesai,max_antrian)
                    VALUES (?,?,?,?,?,?)
                    ON DUPLICATE KEY UPDATE
                        hari_aktif=VALUES(hari_aktif),
                        hari_preview=VALUES(hari_preview),
                        preview_enabled=VALUES(preview_enabled),
                        hide_selesai=VALUES(hide_selesai),
                        max_antrian=VALUES(max_antrian)");

                for ($c=1; $c<=$jumlahCourt; $c++) {
                    $ha = max(1, min($jumlahHari, (int)($hariAktif[$c] ?? 1)));
                    $hp = max(0, min($jumlahHari, (int)($hariPreview[$c] ?? 0)));
                    if ($hp === $ha) $hp = 0;
                    $pe = !empty($previewEnabled[$c]) && $hp > 0 ? 1 : 0;
                    $hs = !empty($hideSelesai[$c]) ? 1 : 0;
                    $ma = max(0, min(200, (int)($maxAntrian[$c] ?? 0)));
                    $st->execute([$c,$ha,$hp,$pe,$hs,$ma]);
                }
                $pdo->commit();
                $success = 'Pengaturan tampilan Official berhasil disimpan.';
            } elseif ($action === 'set_global_day') {
                $targetDay = max(1, min($jumlahHari, (int)($_POST['global_day'] ?? 1)));
                $nextDay = $targetDay < $jumlahHari ? $targetDay + 1 : 0;
                $pdo->beginTransaction();
                $st = $pdo->prepare("UPDATE official_schedule_display
                                     SET hari_aktif=?, hari_preview=?, preview_enabled=?
                                     WHERE court_id=?");
                for ($c=1; $c<=$jumlahCourt; $c++) {
                    $st->execute([$targetDay,$nextDay,$nextDay>0?1:0,$c]);
                }
                $pdo->commit();
                $success = 'Semua Court sekarang menampilkan Hari ke-' . $targetDay . ' sebagai Hari Aktif.';
            } elseif ($action === 'next_day_all') {
                $pdo->beginTransaction();
                $rows = $pdo->query("SELECT court_id,hari_aktif FROM official_schedule_display ORDER BY court_id")->fetchAll(PDO::FETCH_ASSOC) ?: [];
                $st = $pdo->prepare("UPDATE official_schedule_display
                                     SET hari_aktif=?, hari_preview=?, preview_enabled=?
                                     WHERE court_id=?");
                foreach ($rows as $r) {
                    $current = max(1, (int)$r['hari_aktif']);
                    $next = min($jumlahHari, $current + 1);
                    $preview = $next < $jumlahHari ? $next + 1 : 0;
                    $st->execute([$next,$preview,$preview>0?1:0,(int)$r['court_id']]);
                }
                $pdo->commit();
                $success = 'Semua Court digeser ke Hari Aktif berikutnya.';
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
            <p class="text-xs text-slate-400 mt-2 max-w-3xl">Mengatur Hari Aktif dan Hari Preview yang boleh dilihat Official. Pengaturan ini <strong>tidak mengubah rundown_detail</strong>, urutan pertandingan, hasil drawing, atau status pertandingan.</p>
        </div>
        <a href="urutanmain_official.php" target="_blank" class="rounded-xl border border-cyan-500/30 bg-cyan-500/10 px-4 py-3 text-xs font-black text-cyan-200 hover:bg-cyan-500/20">Buka Tampilan Official ↗</a>
    </div>

    <?php if ($success): ?><div class="rounded-xl border border-emerald-600/50 bg-emerald-950/40 px-4 py-3 text-sm font-bold text-emerald-300">✅ <?= htmlspecialchars($success) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="rounded-xl border border-red-600/50 bg-red-950/40 px-4 py-3 text-sm font-bold text-red-300">❌ <?= htmlspecialchars($error) ?></div><?php endif; ?>

    <div class="grid grid-cols-1 xl:grid-cols-[1fr_auto] gap-4">
        <div class="rounded-2xl border border-bordergray bg-cardbg p-5">
            <div class="text-xs font-black uppercase tracking-widest text-white">Kontrol Global</div>
            <p class="text-[11px] text-slate-500 mt-1">Gunakan saat pergantian hari agar semua Court mengikuti hari yang sama.</p>
            <form method="post" class="mt-4 flex flex-col sm:flex-row gap-3 items-stretch sm:items-end">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                <input type="hidden" name="action" value="set_global_day">
                <div class="flex-1">
                    <label class="block text-[10px] uppercase font-black text-slate-500 mb-2">Hari Aktif Semua Court</label>
                    <select name="global_day" class="w-full rounded-xl border border-bordergray bg-inputbg px-4 py-3 text-sm font-black text-white">
                    <?php for ($d=1;$d<=$jumlahHari;$d++): ?><option value="<?= $d ?>">Hari ke-<?= $d ?></option><?php endfor; ?>
                    </select>
                </div>
                <button class="rounded-xl bg-blue-600 hover:bg-blue-500 px-5 py-3 text-xs font-black text-white" onclick="return confirm('Aktifkan hari ini untuk SEMUA Court?')">Aktifkan untuk Semua Court</button>
            </form>
        </div>
        <form method="post" class="rounded-2xl border border-amber-500/30 bg-amber-500/10 p-5 flex flex-col justify-between min-w-[260px]">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
            <input type="hidden" name="action" value="next_day_all">
            <div>
                <div class="text-xs font-black uppercase tracking-widest text-amber-200">Pergantian Hari</div>
                <p class="text-[11px] text-amber-200/70 mt-1">Naikkan Hari Aktif setiap Court satu tingkat.</p>
            </div>
            <button class="mt-4 rounded-xl bg-amber-500 hover:bg-amber-400 px-5 py-3 text-xs font-black text-slate-950" onclick="return confirm('Geser semua Court ke Hari Aktif berikutnya?')">Hari Berikutnya →</button>
        </form>
    </div>

    <form method="post" class="space-y-5">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
        <input type="hidden" name="action" value="save_all">
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
        <?php for ($c=1;$c<=$jumlahCourt;$c++): $s=$settings[$c] ?? []; $ha=max(1,(int)($s['hari_aktif']??1)); $hp=max(0,(int)($s['hari_preview']??0)); ?>
            <section class="rounded-2xl border border-bordergray bg-cardbg overflow-hidden shadow-xl">
                <div class="flex items-center justify-between px-5 py-4 border-b border-bordergray bg-slate-950/30">
                    <div>
                        <div class="text-[10px] uppercase tracking-widest font-black text-cyan-300">Court <?= $c ?> · Matras <?= htmlspecialchars(courtCodeAdminOfficial($c)) ?></div>
                        <div class="text-sm font-black text-white mt-1">Hari <?= $ha ?> sedang AKTIF</div>
                    </div>
                    <span class="rounded-full border border-emerald-500/30 bg-emerald-500/10 px-3 py-1 text-[9px] font-black text-emerald-300">LIVE CONTROL</span>
                </div>
                <div class="p-5 grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-[10px] uppercase tracking-wider font-black text-slate-500 mb-2">Hari Aktif</label>
                        <select name="hari_aktif[<?= $c ?>]" class="w-full rounded-xl border border-bordergray bg-inputbg px-3 py-3 text-sm font-black text-white">
                        <?php for ($d=1;$d<=$jumlahHari;$d++): ?><option value="<?= $d ?>" <?= $ha===$d?'selected':'' ?>>Hari ke-<?= $d ?></option><?php endfor; ?>
                        </select>
                    </div>
                    <div>
                        <label class="block text-[10px] uppercase tracking-wider font-black text-slate-500 mb-2">Hari Preview</label>
                        <select name="hari_preview[<?= $c ?>]" class="w-full rounded-xl border border-bordergray bg-inputbg px-3 py-3 text-sm font-black text-white">
                            <option value="0">Tidak ada preview</option>
                            <?php for ($d=1;$d<=$jumlahHari;$d++): ?><option value="<?= $d ?>" <?= $hp===$d?'selected':'' ?>>Hari ke-<?= $d ?></option><?php endfor; ?>
                        </select>
                    </div>
                    <label class="flex items-start gap-3 rounded-xl border border-bordergray bg-inputbg p-3 cursor-pointer">
                        <input type="checkbox" name="preview_enabled[<?= $c ?>]" value="1" class="mt-0.5" <?= !empty($s['preview_enabled'])?'checked':'' ?>>
                        <span><span class="block text-xs font-black text-white">Izinkan Preview</span><span class="block text-[10px] text-slate-500 mt-1">Official dapat membuka tab Hari Preview.</span></span>
                    </label>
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
