<?php
/**
 * MASSKENSHI V73 FIX1 - ADMIN ELIGIBILITY QUEUE
 * Read-only monitor for eligibility data/actions.
 */
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/eligibility_engine.php';

if (empty($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: login_admin.php');
    exit;
}

function v73f1_h($v): string { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function v73f1_status_class(string $s): string {
    return match ($s) {
        'TIDAK_MEMENUHI' => 'bg-red-950/40 text-red-300 border-red-800',
        'PERLU_VERIFIKASI' => 'bg-amber-950/40 text-amber-300 border-amber-800',
        'NAIK_KATEGORI' => 'bg-sky-950/40 text-sky-300 border-sky-800',
        'SESUAI' => 'bg-emerald-950/40 text-emerald-300 border-emerald-800',
        default => 'bg-slate-900 text-slate-300 border-slate-700',
    };
}

$dateInfo = function_exists('mkEligibilityTanggalAcuanInfo')
    ? mkEligibilityTanggalAcuanInfo($pdo, null)
    : ['tanggal'=>mkEligibilityTanggalAcuan($pdo,null),'source'=>'LEGACY','message'=>''];
$config = mkEligibilityConfig($pdo);
$byNameIssues = [];
$dataIssues = [];
$dbError = '';

try {
    $sql = "SELECT DISTINCT
                p.atlet_id,
                p.kategori_tanding,
                p.kelas_id,
                a.nama_lengkap,
                a.jenis_kelamin,
                a.tanggal_lahir,
                a.tingkatan_sabuk,
                k.nama_kontingen,
                ep.jenjang_pendidikan,
                ep.kelas_sekolah,
                ep.nama_sekolah,
                ep.nisn,
                ep.status_verifikasi AS status_edu
            FROM pemetaan_by_name p
            JOIN atlet a ON a.id=p.atlet_id
            LEFT JOIN kontingen k ON k.id=a.kontingen_id
            LEFT JOIN atlet_education_profile ep ON ep.atlet_id=a.id
            WHERE p.atlet_id IS NOT NULL
            ORDER BY k.nama_kontingen,a.nama_lengkap,p.kategori_tanding";
    $rows = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC) ?: [];

    foreach ($rows as $r) {
        $kelasId = (int)($r['kelas_id'] ?? 0);
        $kelas = $kelasId > 0 ? ['id'=>$kelasId] : mkEligibilityResolveKelasByKategori($pdo,(string)$r['kategori_tanding']);
        if (!$kelas || (int)($kelas['id'] ?? 0) <= 0) continue;
        $pv = mkEligibilityPreview($pdo,$r,(int)$kelas['id'],null);
        $status = strtoupper((string)($pv['status'] ?? 'BELUM_DINILAI'));
        if (!in_array($status,['PERLU_VERIFIKASI','TIDAK_MEMENUHI'],true)) continue;
        $byNameIssues[] = [
            'atlet'=>$r,
            'kelas'=>(string)$r['kategori_tanding'],
            'status'=>$status,
            'messages'=>(array)($pv['messages'] ?? []),
            'usia'=>$pv['usia'] ?? null,
        ];
    }

    $all = $pdo->query("SELECT a.id,a.nama_lengkap,a.jenis_kelamin,a.tanggal_lahir,a.tingkatan_sabuk,k.nama_kontingen,
                               ep.jenjang_pendidikan,ep.kelas_sekolah,ep.nama_sekolah,ep.nisn,ep.status_verifikasi AS status_edu
                        FROM atlet a
                        LEFT JOIN kontingen k ON k.id=a.kontingen_id
                        LEFT JOIN atlet_education_profile ep ON ep.atlet_id=a.id
                        ORDER BY k.nama_kontingen,a.nama_lengkap")
               ->fetchAll(PDO::FETCH_ASSOC) ?: [];
    foreach ($all as $a) {
        $ready = mkEligibilityDataReadiness($pdo,$a);
        if (($ready['status'] ?? '') !== 'INCOMPLETE') continue;
        $dataIssues[] = ['atlet'=>$a,'ready'=>$ready];
    }
} catch (Throwable $e) {
    $dbError = $e->getMessage();
}

$activeRules = 0;
try { $activeRules=(int)$pdo->query("SELECT COUNT(*) FROM kelas_eligibility_rule WHERE enabled=1 AND status_rule='AKTIF'")->fetchColumn(); } catch(Throwable $e) {}
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Atlet Perlu Lengkapi Eligibility - MassKenshi</title>
<script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-slate-950 text-slate-200 min-h-screen flex">
<div class="hidden md:block"><?php include __DIR__ . '/sidebar.php'; ?></div>
<main class="flex-1 p-4 sm:p-6 lg:p-8 min-w-0">
<div class="max-w-7xl mx-auto space-y-6">
    <div class="flex flex-col lg:flex-row lg:items-end lg:justify-between gap-4 border-b border-slate-800 pb-5">
        <div>
            <div class="text-[10px] font-black uppercase tracking-[.18em] text-violet-400">MASSKENSHI V73 FIX1</div>
            <h1 class="text-2xl md:text-3xl font-black text-white mt-1">Atlet Perlu Lengkapi Eligibility</h1>
            <p class="text-sm text-slate-400 mt-2">Monitor read-only untuk peserta By Name yang tertahan dan Database Kenshi yang belum siap dinilai.</p>
        </div>
        <div class="flex gap-2 flex-wrap">
            <a href="pengaturan_eligibility.php" class="px-4 py-2 rounded-xl bg-cyan-800 hover:bg-cyan-700 text-white text-xs font-black">PENGATURAN ELIGIBILITY</a>
            <a href="manajemen_atlet.php" class="px-4 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-white text-xs font-black">MANAJEMEN ATLET</a>
        </div>
    </div>

    <?php if($dbError): ?><div class="p-4 rounded-xl border border-red-800 bg-red-950/30 text-red-300 text-sm"><?= v73f1_h($dbError) ?></div><?php endif; ?>

    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="rounded-2xl border border-slate-800 bg-slate-900 p-4"><div class="text-[10px] font-black uppercase text-slate-500">Tanggal Efektif</div><div class="text-xl font-black text-white mt-1"><?= v73f1_h($dateInfo['tanggal'] ?? 'BELUM ADA') ?></div><div class="text-[10px] text-slate-500 mt-1"><?= v73f1_h($dateInfo['source'] ?? '-') ?></div></div>
        <div class="rounded-2xl border border-cyan-900 bg-cyan-950/20 p-4"><div class="text-[10px] font-black uppercase text-cyan-400">Rule Aktif</div><div class="text-3xl font-black text-white mt-1"><?= $activeRules ?></div></div>
        <div class="rounded-2xl border border-amber-900 bg-amber-950/20 p-4"><div class="text-[10px] font-black uppercase text-amber-400">By Name Perlu Tindakan</div><div class="text-3xl font-black text-white mt-1"><?= count($byNameIssues) ?></div></div>
        <div class="rounded-2xl border border-violet-900 bg-violet-950/20 p-4"><div class="text-[10px] font-black uppercase text-violet-400">Data Kenshi Belum Siap</div><div class="text-3xl font-black text-white mt-1"><?= count($dataIssues) ?></div></div>
    </div>

    <?php if($activeRules===0): ?>
    <div class="rounded-2xl border border-amber-800 bg-amber-950/20 p-4 text-sm text-amber-200">Belum ada rule eligibility per kelas yang aktif. Aktifkan rule pada <a class="underline font-bold" href="pengaturan_eligibility.php">Pengaturan Eligibility</a> agar By Name dapat dinilai per kelas.</div>
    <?php endif; ?>

    <section class="rounded-2xl border border-slate-800 bg-slate-900 overflow-hidden">
        <div class="p-5 border-b border-slate-800"><h2 class="font-black text-white">Peserta By Name yang Perlu Tindakan</h2><p class="text-xs text-slate-500 mt-1">PERLU VERIFIKASI menahan finalisasi. TIDAK MEMENUHI harus diperbaiki atau dipindahkan dari kelas yang tidak sesuai.</p></div>
        <div class="overflow-x-auto">
        <table class="w-full text-sm min-w-[1000px]"><thead class="bg-slate-950 text-slate-500 text-[10px] uppercase"><tr><th class="p-3 text-left">Kontingen</th><th class="p-3 text-left">Atlet</th><th class="p-3 text-left">Kelas</th><th class="p-3 text-left">Status</th><th class="p-3 text-left">Usia</th><th class="p-3 text-left">Pendidikan</th><th class="p-3 text-left">Keterangan</th></tr></thead><tbody>
        <?php if(!$byNameIssues): ?><tr><td colspan="7" class="p-6 text-center text-slate-500">Tidak ada peserta By Name yang sedang tertahan oleh eligibility.</td></tr><?php endif; ?>
        <?php foreach($byNameIssues as $x): $a=$x['atlet']; ?><tr class="border-t border-slate-800 align-top"><td class="p-3 font-bold text-slate-300"><?= v73f1_h($a['nama_kontingen'] ?? '-') ?></td><td class="p-3"><div class="font-black text-white"><?= v73f1_h($a['nama_lengkap'] ?? '-') ?></div><div class="text-[10px] text-slate-500"><?= v73f1_h($a['tingkatan_sabuk'] ?? '-') ?> · <?= v73f1_h($a['jenis_kelamin'] ?? '-') ?></div></td><td class="p-3 text-sky-300 font-bold"><?= v73f1_h($x['kelas']) ?></td><td class="p-3"><span class="inline-block px-2 py-1 rounded-lg border text-[10px] font-black <?= v73f1_status_class($x['status']) ?>"><?= v73f1_h($x['status']) ?></span></td><td class="p-3"><?= $x['usia']!==null ? (int)$x['usia'].' th' : '-' ?></td><td class="p-3"><div><?= v73f1_h($a['jenjang_pendidikan'] ?? '-') ?><?= !empty($a['kelas_sekolah']) ? ' / Kelas '.(int)$a['kelas_sekolah'] : '' ?></div><div class="text-[10px] text-slate-500"><?= v73f1_h($a['nama_sekolah'] ?? '-') ?></div></td><td class="p-3 text-xs text-slate-400"><?= v73f1_h(implode(' ', $x['messages'])) ?></td></tr><?php endforeach; ?>
        </tbody></table></div>
    </section>

    <section class="rounded-2xl border border-slate-800 bg-slate-900 overflow-hidden">
        <div class="p-5 border-b border-slate-800"><h2 class="font-black text-white">Database Kenshi Belum Siap</h2><p class="text-xs text-slate-500 mt-1">Daftar ini membantu panitia menemukan biodata dasar yang belum cukup untuk mode eligibility global saat ini.</p></div>
        <div class="overflow-x-auto"><table class="w-full text-sm min-w-[850px]"><thead class="bg-slate-950 text-slate-500 text-[10px] uppercase"><tr><th class="p-3 text-left">Kontingen</th><th class="p-3 text-left">Atlet</th><th class="p-3 text-left">Tanggal Lahir</th><th class="p-3 text-left">Pendidikan</th><th class="p-3 text-left">Yang Harus Dilengkapi</th></tr></thead><tbody>
        <?php if(!$dataIssues): ?><tr><td colspan="5" class="p-6 text-center text-slate-500">Semua data dasar Kenshi siap untuk mode eligibility global saat ini.</td></tr><?php endif; ?>
        <?php foreach($dataIssues as $x): $a=$x['atlet']; $r=$x['ready']; ?><tr class="border-t border-slate-800 align-top"><td class="p-3 font-bold text-slate-300"><?= v73f1_h($a['nama_kontingen'] ?? '-') ?></td><td class="p-3 font-black text-white"><?= v73f1_h($a['nama_lengkap'] ?? '-') ?></td><td class="p-3"><?= v73f1_h($a['tanggal_lahir'] ?? '-') ?></td><td class="p-3"><?= v73f1_h($a['jenjang_pendidikan'] ?? '-') ?><?= !empty($a['kelas_sekolah']) ? ' / Kelas '.(int)$a['kelas_sekolah'] : '' ?></td><td class="p-3 text-xs text-amber-300"><?= v73f1_h(implode(' ',(array)($r['messages'] ?? []))) ?></td></tr><?php endforeach; ?>
        </tbody></table></div>
    </section>
</div>
</main>
</body>
</html>
<!-- MASSKENSHI V73 FIX1 ELIGIBILITY ADMIN QUEUE -->
