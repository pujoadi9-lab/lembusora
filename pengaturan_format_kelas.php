<?php
// pengaturan_format_kelas.php
// MASSKENSHI V78 SAFE GUARD: pengaturan format kelas dengan proteksi histori pertandingan.
require_once 'auth_check.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once 'config.php';

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: login_admin.php');
    exit;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function tableExists(PDO $pdo, string $name): bool {
    $allowed = [
        'kelas_format_config', 'drawing_rule_snapshot', 'kelas_rule_snapshot',
        'hasil_drawing', 'pertandingan', 'jadwal_pertandingan', 'rundown_detail',
        'hasil_embu', 'penilaian_embu_disahkan', 'log_skor_bagan',
        'perolehan_medali', 'klasemen_juara', 'festival_pool_peserta'
    ];
    if (!in_array($name, $allowed, true)) return false;
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?');
    $stmt->execute([$name]);
    return (int)$stmt->fetchColumn() > 0;
}

function columnExists(PDO $pdo, string $table, string $column): bool {
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
    $stmt->execute([$table, $column]);
    return (int)$stmt->fetchColumn() > 0;
}

function formatClassLockReason(PDO $pdo, array $kelas): ?string {
    $kelasId = (int)($kelas['id'] ?? 0);
    if ($kelasId <= 0) return 'kelas tidak valid';
    if (strcasecmp(trim((string)($kelas['status_drawing'] ?? '')), 'Sudah Diundi') === 0) return 'sudah diundi';
    if (isset($kelas['aturan_snapshot_locked']) && (int)$kelas['aturan_snapshot_locked'] === 1) return 'snapshot aturan sudah dikunci';

    $checks = [
        ['drawing_rule_snapshot','kelas_id','snapshot drawing'],
        ['kelas_rule_snapshot','kelas_id','snapshot aturan'],
        ['hasil_drawing','kelas_id','hasil drawing'],
        ['pertandingan','kelas_id','pertandingan'],
        ['jadwal_pertandingan','kelas_id','jadwal pertandingan'],
        ['rundown_detail','master_kelas_id','rundown pertandingan'],
        ['hasil_embu','kelas_id','hasil Embu'],
        ['penilaian_embu_disahkan','kelas_id','nilai yang disahkan'],
        ['log_skor_bagan','kelas_id','skor bagan'],
        ['perolehan_medali','kelas_id','medali'],
        ['klasemen_juara','kelas_id','klasemen juara'],
        ['festival_pool_peserta','kelas_id','drawing Festival'],
    ];
    foreach ($checks as [$table,$column,$label]) {
        if (!tableExists($pdo,$table) || !columnExists($pdo,$table,$column)) continue;
        $sql = "SELECT 1 FROM `{$table}` WHERE `{$column}`=? LIMIT 1";
        $st = $pdo->prepare($sql);
        $st->execute([$kelasId]);
        if ($st->fetchColumn()) return $label . ' sudah tersedia';
    }
    return null;
}

function detectDetail(array $kelas): string {
    if (strcasecmp((string)($kelas['jenis_lomba'] ?? ''), 'Randori') === 0) {
        return 'RANDORI';
    }
    $text = strtoupper(trim((string)($kelas['kelompok_tanding'] ?? '') . ' ' . (string)($kelas['nama_kategori'] ?? '')));
    if (strpos($text, 'TANDOKU') !== false) return 'EMBU_TANDOKU';
    if (strpos($text, 'BERPASANGAN') !== false || strpos($text, 'PAIR') !== false) return 'EMBU_BERPASANGAN';
    if (strpos($text, 'BEREGU') !== false || strpos($text, 'TEAM') !== false) return 'EMBU_BEREGU';
    return 'EMBU_LAIN';
}

function labelFormat(string $format): string {
    $map = [
        'NORMAL' => 'Prestasi Normal',
        'HYBRID_POOL_FINAL' => 'Hybrid Pool → Championship',
        'FESTIVAL_POOL' => 'Festival Tandoku',
        'EXHIBITION' => 'Eksibisi',
    ];
    return $map[$format] ?? $format;
}


/**
 * Menghitung jumlah peserta dalam satuan pertandingan, bukan sekadar jumlah baris atlet.
 * Sumber utama mengikuti drawing saat ini: pemetaan_by_name berdasarkan nama kategori.
 * - Randori / Tandoku: 1 atlet = 1 peserta.
 * - Berpasangan: jumlah atlet dibagi jumlah_atlet master (umumnya 2) dan dibulatkan ke atas.
 * - Beregu: 1 kontingen = 1 peserta/regu.
 * Fallback memakai pendaftaran_atlet bila pemetaan_by_name belum berisi data.
 */
function hitungPesertaTerdaftar(PDO $pdo, array $kelas, string $detail): int {
    $kategori = trim((string)($kelas['nama_kategori'] ?? ''));
    if ($kategori === '') return 0;

    $rawAtlet = 0;
    $rawKontingen = 0;

    try {
        $st = $pdo->prepare("SELECT COUNT(DISTINCT atlet_id) AS jml_atlet, COUNT(DISTINCT kontingen_id) AS jml_kontingen FROM pemetaan_by_name WHERE LOWER(TRIM(kategori_tanding)) = LOWER(TRIM(?))");
        $st->execute([$kategori]);
        $r = $st->fetch(PDO::FETCH_ASSOC) ?: [];
        $rawAtlet = (int)($r['jml_atlet'] ?? 0);
        $rawKontingen = (int)($r['jml_kontingen'] ?? 0);
    } catch (Throwable $e) {
        $rawAtlet = 0;
        $rawKontingen = 0;
    }

    if ($rawAtlet <= 0) {
        try {
            $st = $pdo->prepare("SELECT COUNT(DISTINCT pa.atlet_id) AS jml_atlet, COUNT(DISTINCT a.kontingen_id) AS jml_kontingen FROM pendaftaran_atlet pa JOIN atlet a ON a.id = pa.atlet_id WHERE LOWER(TRIM(pa.nama_kategori)) = LOWER(TRIM(?))");
            $st->execute([$kategori]);
            $r = $st->fetch(PDO::FETCH_ASSOC) ?: [];
            $rawAtlet = (int)($r['jml_atlet'] ?? 0);
            $rawKontingen = (int)($r['jml_kontingen'] ?? 0);
        } catch (Throwable $e) {
            return 0;
        }
    }

    if ($detail === 'EMBU_BEREGU') {
        return max(0, $rawKontingen);
    }

    if ($detail === 'EMBU_BERPASANGAN') {
        $anggotaPerPeserta = max(2, (int)($kelas['jumlah_atlet'] ?? 2));
        return (int)ceil($rawAtlet / $anggotaPerPeserta);
    }

    if ($detail === 'EMBU_LAIN' && (int)($kelas['jumlah_atlet'] ?? 1) > 1) {
        return (int)ceil($rawAtlet / max(1, (int)$kelas['jumlah_atlet']));
    }

    return max(0, $rawAtlet);
}

function rekomendasiPeserta(int $jumlah, int $minimal, int $maksLangsung): string {
    if ($jumlah < $minimal) return 'Eksibisi';
    if ($jumlah <= $maksLangsung) return 'Prestasi Normal';
    return 'Hybrid Pool → Championship';
}

$tabelSiap = false;
try {
    $tabelSiap = tableExists($pdo, 'kelas_format_config');
} catch (Throwable $e) {
    $tabelSiap = false;
}

$daftarKelas = [];
try {
    $hasSnapshotLock = columnExists($pdo, 'master_kelas', 'aturan_snapshot_locked');
    $sqlKelas = "SELECT id, nama_kategori, kelompok_tanding, jumlah_atlet, sistem_pertandingan, max_peserta_pool, jenis_lomba, status_aktif, status_drawing, juara_3_bersama, durasi_menit" .
        ($hasSnapshotLock ? ", aturan_snapshot_locked" : "") .
        " FROM master_kelas ORDER BY jenis_lomba ASC, kelompok_tanding ASC, nama_kategori ASC";
    $stmt = $pdo->query($sqlKelas);
    $daftarKelas = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $daftarKelas = [];
}

$configMap = [];
if ($tabelSiap) {
    try {
        $stmt = $pdo->query('SELECT * FROM kelas_format_config');
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $configMap[(int)$row['kelas_id']] = $row;
        }
    } catch (Throwable $e) {
        $configMap = [];
    }
}

$total = count($daftarKelas);
$aktifBaru = 0; $festival = 0; $eksibisi = 0; $hybrid = 0;
foreach ($configMap as $cfg) {
    if ((int)($cfg['aktifkan_format_baru'] ?? 0) === 1) $aktifBaru++;
    if (($cfg['status_kelas'] ?? '') === 'FESTIVAL') $festival++;
    if (($cfg['status_kelas'] ?? '') === 'EKSIBISI') $eksibisi++;
    if (($cfg['format_pertandingan'] ?? '') === 'HYBRID_POOL_FINAL') $hybrid++;
}

$kelasId = (int)($_GET['kelas_id'] ?? 0);
$selected = null;
foreach ($daftarKelas as $k) {
    if ((int)$k['id'] === $kelasId) {
        $selected = $k;
        break;
    }
}

$cfg = null;
if ($selected) {
    $cfg = $configMap[$kelasId] ?? null;
}

$detailDefault = $selected ? detectDetail($selected) : 'AUTO';
$detail = $cfg['jenis_pertandingan_detail'] ?? $detailDefault;
$statusKelas = $cfg['status_kelas'] ?? 'PRESTASI';
$formatAktif = $cfg['format_pertandingan'] ?? 'NORMAL';
$formatPrestasi = $formatAktif === 'HYBRID_POOL_FINAL' ? 'HYBRID_POOL_FINAL' : 'NORMAL';
$aktif = (int)($cfg['aktifkan_format_baru'] ?? 0);
$minPrestasi = (int)($cfg['min_peserta_prestasi'] ?? 5);
$maxLangsung = (int)($cfg['max_peserta_langsung'] ?? 8);
$maxPool = (int)($cfg['max_peserta_pool'] ?? (($statusKelas === 'FESTIVAL') ? 4 : 8));
$lolosPool = (int)($cfg['jumlah_lolos_pool'] ?? 1);
$metode = $cfg['metode_pembagian'] ?? 'SEIMBANG';
$putaran = (int)($cfg['jumlah_putaran_drawing'] ?? 3);
$lockReason = $selected ? formatClassLockReason($pdo, $selected) : null;
$kelasTerkunci = $lockReason !== null;
$sudahDiundi = $kelasTerkunci; // kompatibilitas template lama: seluruh histori dianggap terkunci.
$jumlahPesertaTerdaftar = $selected ? hitungPesertaTerdaftar($pdo, $selected, $detail) : 0;
$rekomendasiSistem = rekomendasiPeserta($jumlahPesertaTerdaftar, $minPrestasi, $maxLangsung);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pengaturan Format Kelas - MASS KENSHI</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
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
        };
    </script>
</head>
<body class="bg-adminbg font-sans text-gray-300 min-h-screen flex flex-col md:flex-row overflow-x-hidden">

<header class="md:hidden bg-cardbg border-b border-bordergray px-4 py-3 flex items-center justify-between sticky top-0 z-40">
    <div class="flex items-center gap-3">
        <button id="mobile-menu-btn" class="text-gray-300 hover:text-white p-1.5 rounded-xl bg-adminbg border border-bordergray">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
        </button>
        <span class="font-bold text-white text-sm tracking-wide">FORMAT PERTANDINGAN</span>
    </div>
    <div class="bg-amber-950/40 text-amber-400 border border-amber-900/50 text-[10px] font-bold px-2.5 py-1 rounded-full">TAHAP 1</div>
</header>

<div id="sidebar-container" class="fixed inset-y-0 left-0 z-50 transform -translate-x-full md:translate-x-0 transition-transform duration-300 ease-in-out md:static">
    <?php include 'sidebar.php'; ?>
</div>
<div id="sidebar-backdrop" class="fixed inset-0 bg-black/60 z-40 hidden md:hidden backdrop-blur-sm"></div>

<main class="flex-1 p-4 sm:p-6 md:p-8 overflow-y-auto space-y-6 w-full max-w-full">
    <div class="border-b border-bordergray pb-6">
        <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
            <div>
                <h1 class="text-xl sm:text-2xl font-black text-white tracking-wide">Pengaturan Format Kelas</h1>
                <p class="text-gray-400 text-xs mt-1">Atur kedudukan kelas dan format pertandingan tanpa mengubah engine pertandingan lama yang sudah stabil.</p>
            </div>
            <a href="manajemen_kelas.php" class="inline-flex items-center justify-center px-4 py-2.5 rounded-xl bg-slate-800 border border-slate-700 text-xs font-bold text-slate-200 hover:bg-slate-700">← Manajemen Kelas</a>
        </div>
    </div>

    <?php if (isset($_SESSION['notif_format_pesan'])): ?>
        <div class="p-4 rounded-xl text-xs sm:text-sm font-semibold border <?= ($_SESSION['notif_format_tipe'] ?? '') === 'sukses' ? 'bg-emerald-950/40 border-emerald-800 text-emerald-300' : 'bg-red-950/40 border-red-800 text-red-300' ?>">
            <?= htmlspecialchars($_SESSION['notif_format_pesan']); ?>
        </div>
        <?php unset($_SESSION['notif_format_pesan'], $_SESSION['notif_format_tipe']); ?>
    <?php endif; ?>

    <div class="bg-blue-950/35 border border-blue-800/60 rounded-2xl p-5 shadow-xl">
        <div class="flex gap-3 items-start">
            <div class="text-xl">🛡️</div>
            <div>
                <h2 class="text-sm font-black text-blue-300 uppercase tracking-wide">Mode Aman — Sistem Lama Tetap Menjadi Dasar</h2>
                <p class="text-xs text-blue-200/80 mt-1 leading-relaxed">Pengaturan disimpan pada tabel <code>kelas_format_config</code> dan tidak menulis langsung ke drawing, skor, rundown, hasil, medali, atau pengesahan. <strong>Namun status PRESTASI/FESTIVAL/EKSIBISI dari tabel ini sudah dapat dibaca resolver medali/Juara Umum.</strong> Karena itu kelas yang sudah masuk proses atau histori pertandingan otomatis dikunci.</p>
            </div>
        </div>
    </div>

    <?php if (!$tabelSiap): ?>
        <div class="bg-red-950/40 border border-red-800 rounded-2xl p-5">
            <h2 class="font-black text-red-300 text-sm">Tabel konfigurasi belum terpasang</h2>
            <p class="text-xs text-red-200/80 mt-2">Import file <code class="bg-black/30 px-1.5 py-0.5 rounded">install_format_pertandingan_tahap1.sql</code> melalui phpMyAdmin. Halaman ini sengaja tidak membuat/ALTER tabel otomatis agar database pertandingan lebih aman.</p>
        </div>
    <?php endif; ?>

    <div class="grid grid-cols-2 lg:grid-cols-5 gap-3">
        <div class="bg-cardbg border border-bordergray rounded-2xl p-4"><div class="text-[10px] uppercase font-bold text-gray-500">Total Kelas</div><div class="text-2xl font-black text-white mt-1"><?= $total ?></div></div>
        <div class="bg-cardbg border border-bordergray rounded-2xl p-4"><div class="text-[10px] uppercase font-bold text-gray-500">Format Baru Aktif</div><div class="text-2xl font-black text-cyan-400 mt-1"><?= $aktifBaru ?></div></div>
        <div class="bg-cardbg border border-bordergray rounded-2xl p-4"><div class="text-[10px] uppercase font-bold text-gray-500">Festival</div><div class="text-2xl font-black text-purple-400 mt-1"><?= $festival ?></div></div>
        <div class="bg-cardbg border border-bordergray rounded-2xl p-4"><div class="text-[10px] uppercase font-bold text-gray-500">Eksibisi</div><div class="text-2xl font-black text-amber-400 mt-1"><?= $eksibisi ?></div></div>
        <div class="bg-cardbg border border-bordergray rounded-2xl p-4 col-span-2 lg:col-span-1"><div class="text-[10px] uppercase font-bold text-gray-500">Hybrid</div><div class="text-2xl font-black text-emerald-400 mt-1"><?= $hybrid ?></div></div>
    </div>

    <?php if ($selected): ?>
    <section class="bg-cardbg border border-bordergray rounded-2xl p-5 sm:p-6 shadow-xl">
        <div class="flex flex-col xl:flex-row xl:items-start xl:justify-between gap-4 border-b border-bordergray pb-5 mb-5">
            <div>
                <div class="flex flex-wrap items-center gap-2 mb-2">
                    <span class="text-[10px] font-black uppercase px-2 py-1 rounded bg-slate-800 border border-slate-700 text-slate-300">Kelas #<?= (int)$selected['id'] ?></span>
                    <span class="text-[10px] font-black uppercase px-2 py-1 rounded <?= strcasecmp($selected['jenis_lomba'], 'Randori') === 0 ? 'bg-blue-950 text-blue-300 border border-blue-800' : 'bg-purple-950 text-purple-300 border border-purple-800' ?>"><?= htmlspecialchars($selected['jenis_lomba']) ?></span>
                    <span class="text-[10px] font-black uppercase px-2 py-1 rounded <?= $sudahDiundi ? 'bg-red-950 text-red-300 border border-red-800' : 'bg-emerald-950 text-emerald-300 border border-emerald-800' ?>"><?= htmlspecialchars($selected['status_drawing']) ?></span>
                </div>
                <h2 class="text-lg font-black text-white uppercase"><?= htmlspecialchars($selected['nama_kategori']) ?></h2>
                <p class="text-xs text-gray-400 mt-1">Sistem saat ini: <strong class="text-gray-300"><?= htmlspecialchars($selected['sistem_pertandingan']) ?></strong> · Batas pool saat ini: <strong class="text-gray-300"><?= (int)$selected['max_peserta_pool'] ?> peserta</strong></p>
            </div>
            <div class="text-left xl:text-right">
                <div class="text-[10px] text-gray-500 uppercase font-bold">Mode Kelas Saat Ini</div>
                <?php if ($aktif === 1): ?>
                    <div class="text-sm font-black text-cyan-300 mt-1">FORMAT BARU AKTIF · <?= htmlspecialchars(labelFormat($formatAktif)) ?></div>
                <?php else: ?>
                    <div class="text-sm font-black text-emerald-300 mt-1">SISTEM LAMA / STABIL</div>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($sudahDiundi): ?>
            <div class="mb-5 p-4 rounded-xl bg-red-950/30 border border-red-800 text-xs text-red-300 font-semibold">Kelas dikunci karena sudah memiliki proses/histori pertandingan<?= $lockReason ? ': ' . htmlspecialchars($lockReason) : '' ?>. Pengaturan format hanya dapat dibaca untuk menjaga konsistensi drawing, jadwal, hasil, dan perolehan medali.</div>
        <?php endif; ?>

        <form action="proses_pengaturan_format_kelas.php" method="POST" id="formFormat" class="space-y-6">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="kelas_id" value="<?= (int)$selected['id'] ?>">

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
                <div>
                    <label class="block text-[11px] uppercase font-black text-gray-400 mb-2">Mode Pengaturan Kelas</label>
                    <select name="aktifkan_format_baru" id="aktifFormat" <?= (!$tabelSiap || $sudahDiundi) ? 'disabled' : '' ?> class="w-full bg-inputbg border border-bordergray rounded-xl px-4 py-3 text-sm text-white font-bold">
                        <option value="0" <?= $aktif === 0 ? 'selected' : '' ?>>Gunakan Sistem Lama / Legacy</option>
                        <option value="1" <?= $aktif === 1 ? 'selected' : '' ?>>Gunakan Format Pertandingan Baru</option>
                    </select>
                    <p class="text-[10px] text-gray-500 mt-2 leading-relaxed">Sistem Lama mempertahankan perilaku aplikasi saat ini. Format Baru hanya mengaktifkan konfigurasi tambahan untuk kelas ini.</p>
                </div>

                <div>
                    <label class="block text-[11px] uppercase font-black text-gray-400 mb-2">Jenis Pertandingan</label>
                    <?php if (strcasecmp($selected['jenis_lomba'], 'Randori') === 0): ?>
                        <input type="hidden" name="jenis_pertandingan_detail" value="RANDORI">
                        <div class="w-full bg-inputbg/60 border border-bordergray rounded-xl px-4 py-3 text-sm text-blue-300 font-bold">Randori</div>
                    <?php else: ?>
                        <select name="jenis_pertandingan_detail" id="jenisDetail" <?= (!$tabelSiap || $sudahDiundi) ? 'disabled' : '' ?> class="w-full bg-inputbg border border-bordergray rounded-xl px-4 py-3 text-sm text-white font-bold">
                            <option value="EMBU_TANDOKU" <?= $detail === 'EMBU_TANDOKU' ? 'selected' : '' ?>>Embu Tandoku</option>
                            <option value="EMBU_BERPASANGAN" <?= $detail === 'EMBU_BERPASANGAN' ? 'selected' : '' ?>>Embu Berpasangan</option>
                            <option value="EMBU_BEREGU" <?= $detail === 'EMBU_BEREGU' ? 'selected' : '' ?>>Embu Beregu</option>
                            <option value="EMBU_LAIN" <?= $detail === 'EMBU_LAIN' ? 'selected' : '' ?>>Embu Lainnya</option>
                        </select>
                    <?php endif; ?>
                    <p class="text-[10px] text-gray-500 mt-2 leading-relaxed">Memperjelas cabang pertandingan: Randori, Embu Tandoku, Embu Berpasangan, atau Embu Beregu.</p>
                </div>

                <div>
                    <label class="block text-[11px] uppercase font-black text-gray-400 mb-2">Status Kelas</label>
                    <select name="status_kelas" id="statusKelas" <?= (!$tabelSiap || $sudahDiundi) ? 'disabled' : '' ?> class="w-full bg-inputbg border border-bordergray rounded-xl px-4 py-3 text-sm text-white font-bold">
                        <option value="PRESTASI" <?= $statusKelas === 'PRESTASI' ? 'selected' : '' ?>>Umum / Prestasi</option>
                        <?php if (strcasecmp($selected['jenis_lomba'], 'Embu') === 0): ?>
                            <option id="festivalStatusOption" value="FESTIVAL" <?= $statusKelas === 'FESTIVAL' ? 'selected' : '' ?>>Festival (khusus Embu Tandoku)</option>
                        <?php endif; ?>
                        <option value="EKSIBISI" <?= $statusKelas === 'EKSIBISI' ? 'selected' : '' ?>>Eksibisi</option>
                    </select>
                    <p class="text-[10px] text-gray-500 mt-2 leading-relaxed">Prestasi dihitung untuk juara umum. Festival dan Eksibisi tetap mencatat hasil tetapi tidak masuk perolehan juara umum.</p>
                </div>
            </div>

            <div id="modeInfo" class="rounded-xl border p-4 text-[11px] leading-relaxed"></div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3" id="pesertaRecommendationBox">
                <div class="rounded-xl border border-slate-700 bg-slate-950/20 p-4">
                    <div class="text-[10px] uppercase font-black tracking-wide text-gray-500">Peserta Terdaftar</div>
                    <div class="mt-1 flex items-end gap-2">
                        <span class="text-2xl font-black text-white" id="jumlahPesertaTerdaftar"><?= (int)$jumlahPesertaTerdaftar ?></span>
                        <span class="text-[10px] text-gray-500 mb-1">peserta pertandingan</span>
                    </div>
                    <p class="text-[10px] text-gray-500 mt-1">Dihitung dalam satuan pertandingan: atlet untuk Randori/Tandoku, pasangan untuk Embu Berpasangan, dan regu untuk Embu Beregu.</p>
                </div>
                <div class="rounded-xl border border-cyan-900/70 bg-cyan-950/15 p-4">
                    <div class="text-[10px] uppercase font-black tracking-wide text-cyan-500">Rekomendasi Sistem</div>
                    <div class="text-lg font-black text-cyan-300 mt-1" id="rekomendasiSistemText"><?= htmlspecialchars($rekomendasiSistem) ?></div>
                    <p class="text-[10px] text-cyan-200/60 mt-1">Rekomendasi mengikuti jumlah peserta dan batas minimal/maksimal di bawah. Tidak mengubah status kelas secara otomatis.</p>
                </div>
            </div>

            <div id="festivalWarning" class="hidden p-4 rounded-xl bg-amber-950/30 border border-amber-800 text-xs text-amber-300 font-semibold">Status Festival hanya dapat digunakan untuk <strong>Embu Tandoku</strong>. Ubah Jenis Pertandingan menjadi Embu Tandoku sebelum menyimpan.</div>

            <div id="prestasiPanel" class="space-y-5 border border-slate-700 rounded-2xl p-5 bg-slate-950/20">
                <div class="flex items-center justify-between gap-3">
                    <div><h3 class="text-sm font-black text-white uppercase">Pengaturan Kelas Prestasi</h3><p class="text-[11px] text-gray-500 mt-1">Tentukan kapan kelas memakai sistem normal dan kapan peserta perlu dibagi ke beberapa pool.</p></div>
                    <span class="text-[10px] px-2 py-1 rounded bg-emerald-950 text-emerald-300 border border-emerald-800 font-black">MASUK JUARA UMUM</span>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-[11px] uppercase font-black text-gray-400 mb-2">Format Pertandingan Prestasi</label>
                        <select name="format_prestasi" id="formatPrestasi" <?= (!$tabelSiap || $sudahDiundi) ? 'disabled' : '' ?> class="w-full bg-inputbg border border-bordergray rounded-xl px-4 py-3 text-sm text-white font-bold">
                            <option value="NORMAL" <?= $formatPrestasi === 'NORMAL' ? 'selected' : '' ?>>Normal — Sistem Kelas Saat Ini</option>
                            <option value="HYBRID_POOL_FINAL" <?= $formatPrestasi === 'HYBRID_POOL_FINAL' ? 'selected' : '' ?>>Hybrid Pool → Championship</option>
                        </select>
                        <p class="text-[10px] text-gray-500 mt-2 leading-relaxed">Normal = sistem pertandingan kelas yang sudah ada. Hybrid = peserta dibagi ke pool lalu juara/lolos pool masuk Championship.</p>
                    </div>
                    <div>
                        <label class="block text-[11px] uppercase font-black text-gray-400 mb-2">Minimal Peserta untuk Kelas Prestasi</label>
                        <input id="minPrestasiInput" type="number" name="min_peserta_prestasi" value="<?= $minPrestasi ?>" min="2" max="64" <?= (!$tabelSiap || $sudahDiundi) ? 'disabled' : '' ?> class="w-full bg-inputbg border border-bordergray rounded-xl px-4 py-3 text-sm text-white font-mono font-bold">
                        <p class="text-[10px] text-gray-500 mt-2 leading-relaxed">Default kejuaraan: <strong>5 peserta</strong>. Jika peserta kurang dari angka ini, sistem akan menyarankan status <strong>Eksibisi</strong> dan tidak masuk perhitungan juara umum. Nilai tetap dapat diubah sesuai keputusan Technical Meeting; keputusan akhir tetap Admin.</p>
                    </div>
                    <div>
                        <label class="block text-[11px] uppercase font-black text-gray-400 mb-2">Maksimal Peserta Tanpa Pembagian Pool</label>
                        <input id="maxLangsungInput" type="number" name="max_peserta_langsung" value="<?= $maxLangsung ?>" min="2" max="64" <?= (!$tabelSiap || $sudahDiundi) ? 'disabled' : '' ?> class="w-full bg-inputbg border border-bordergray rounded-xl px-4 py-3 text-sm text-white font-mono font-bold">
                        <p class="text-[10px] text-gray-500 mt-2 leading-relaxed">Jika peserta melebihi angka ini, sistem nantinya akan menyarankan <strong>Hybrid Pool → Championship</strong>.</p>
                    </div>
                </div>

                <div id="batasPesertaInfo" class="rounded-xl border border-sky-900/60 bg-sky-950/15 p-4 text-[11px] text-sky-200/85 leading-relaxed"></div>

                <div id="hybridPanel" class="grid grid-cols-1 md:grid-cols-4 gap-4 p-4 rounded-xl border border-emerald-900/60 bg-emerald-950/10">
                    <div>
                        <label class="block text-[10px] uppercase font-black text-gray-500 mb-2">Maksimal Peserta per Pool</label>
                        <input type="number" name="max_peserta_pool" value="<?= $maxPool ?>" min="2" max="32" <?= (!$tabelSiap || $sudahDiundi) ? 'disabled' : '' ?> class="w-full bg-inputbg border border-bordergray rounded-xl px-3 py-2.5 text-sm text-white font-mono font-bold">
                    </div>
                    <div>
                        <label class="block text-[10px] uppercase font-black text-gray-500 mb-2">Jumlah Lolos dari Tiap Pool</label>
                        <input type="number" name="jumlah_lolos_pool" value="<?= max(1, $lolosPool) ?>" min="1" max="4" <?= (!$tabelSiap || $sudahDiundi) ? 'disabled' : '' ?> class="w-full bg-inputbg border border-bordergray rounded-xl px-3 py-2.5 text-sm text-white font-mono font-bold">
                    </div>
                    <div>
                        <label class="block text-[10px] uppercase font-black text-gray-500 mb-2">Metode Pembagian Pool</label>
                        <select name="metode_pembagian" <?= (!$tabelSiap || $sudahDiundi) ? 'disabled' : '' ?> class="w-full bg-inputbg border border-bordergray rounded-xl px-3 py-2.5 text-sm text-white font-bold">
                            <option value="SEIMBANG" <?= $metode === 'SEIMBANG' ? 'selected' : '' ?>>Seimbang</option>
                            <option value="MANUAL" <?= $metode === 'MANUAL' ? 'selected' : '' ?>>Manual</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-[10px] uppercase font-black text-gray-500 mb-2">Jumlah Putaran Drawing</label>
                        <select name="jumlah_putaran_drawing" <?= (!$tabelSiap || $sudahDiundi) ? 'disabled' : '' ?> class="w-full bg-inputbg border border-bordergray rounded-xl px-3 py-2.5 text-sm text-white font-bold">
                            <option value="3" <?= $putaran === 3 ? 'selected' : '' ?>>3 Putaran Resmi</option>
                            <option value="1" <?= $putaran === 1 ? 'selected' : '' ?>>1 Putaran</option>
                        </select>
                    </div>
                    <div class="md:col-span-4 text-[11px] text-emerald-300/80">Rencana engine Hybrid: <strong>setiap pool menggunakan Double Elimination</strong>, lalu peserta yang lolos masuk <strong>Championship Single Elimination</strong>. Tahap 1 belum menghubungkan pengaturan ini ke drawing.</div>
                </div>
            </div>

            <div id="festivalPanel" class="hidden border border-purple-800/60 rounded-2xl p-5 bg-purple-950/15">
                <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-3">
                    <div><h3 class="text-sm font-black text-purple-300 uppercase">Festival Embu Tandoku</h3><p class="text-xs text-purple-200/70 mt-1">Peserta dibagi ke beberapa pool maksimal 4 orang. Setiap peserta tampil 1 kali dan setiap pool menghasilkan Juara 1, 2, serta dua Juara 3. Tidak ada Championship antar-pool.</p></div>
                    <span class="text-[10px] px-2 py-1 rounded bg-slate-900 text-slate-300 border border-slate-700 font-black">TIDAK MASUK JUARA UMUM</span>
                </div>
                <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mt-4 text-xs">
                    <div class="bg-inputbg/60 rounded-xl p-3 border border-bordergray"><div class="text-gray-500 text-[10px] uppercase font-bold">Maks / Pool</div><div class="text-white font-black mt-1">4 peserta</div></div>
                    <div class="bg-inputbg/60 rounded-xl p-3 border border-bordergray"><div class="text-gray-500 text-[10px] uppercase font-bold">Penampilan</div><div class="text-white font-black mt-1">1 kali</div></div>
                    <div class="bg-inputbg/60 rounded-xl p-3 border border-bordergray"><div class="text-gray-500 text-[10px] uppercase font-bold">Juara / Pool</div><div class="text-white font-black mt-1">1, 2, 3, 3</div></div>
                    <div class="bg-inputbg/60 rounded-xl p-3 border border-bordergray"><div class="text-gray-500 text-[10px] uppercase font-bold">Pembagian</div><div class="text-white font-black mt-1">Seimbang</div></div>
                </div>
                <?php if ($aktif === 1 && $statusKelas === 'FESTIVAL' && $detail === 'EMBU_TANDOKU' && !$sudahDiundi): ?>
                    <div class="mt-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 rounded-xl border border-purple-800/60 bg-purple-950/20 p-4">
                        <div><div class="text-xs font-black text-purple-200">Konfigurasi Festival sudah aktif.</div><div class="text-[10px] text-purple-200/60 mt-1">Lanjutkan ke modul Tahap 2 untuk drawing pembagian pool Festival.</div></div>
                        <a href="festival_tandoku.php?kelas_id=<?= (int)$selected['id'] ?>" class="shrink-0 px-4 py-2.5 rounded-xl bg-purple-700 hover:bg-purple-600 text-white text-xs font-black uppercase">Buka Festival Tandoku →</a>
                    </div>
                <?php else: ?>
                    <p class="mt-4 text-[10px] text-purple-200/60">Aktifkan <strong>Format Pertandingan Baru</strong>, pilih <strong>Embu Tandoku</strong> dan <strong>Festival</strong>, lalu simpan. Setelah itu tombol menuju modul Festival akan tersedia.</p>
                <?php endif; ?>
            </div>

            <div id="eksibisiPanel" class="hidden border border-amber-800/60 rounded-2xl p-5 bg-amber-950/15">
                <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-3">
                    <div><h3 class="text-sm font-black text-amber-300 uppercase">Kelas Eksibisi</h3><p class="text-xs text-amber-200/70 mt-1">Digunakan bila jumlah peserta tidak memenuhi batas minimal kelas prestasi atau ditetapkan panitia sebagai eksibisi. Pertandingan/penampilan dilakukan 1 kali, hasil tetap dicatat, tetapi tidak dihitung untuk juara umum.</p></div>
                    <span class="text-[10px] px-2 py-1 rounded bg-slate-900 text-slate-300 border border-slate-700 font-black">TIDAK MASUK JUARA UMUM</span>
                </div>
            </div>

            <div class="flex flex-col sm:flex-row justify-between gap-3 pt-2 border-t border-bordergray">
                <div class="text-[11px] text-gray-500 max-w-2xl">Pengaturan format tetap tidak menulis langsung ke engine scoring. <strong>Status PRESTASI/FESTIVAL/EKSIBISI dapat memengaruhi kelayakan medali/Juara Umum.</strong> Kelas yang sudah memiliki drawing, jadwal/rundown, nilai/hasil, atau medali tidak dapat diubah dari halaman ini.</div>
                <div class="flex gap-2 shrink-0">
                    <?php if ($tabelSiap && !$sudahDiundi): ?>
                        <?php if ($aktif === 1): ?>
                            <button type="submit" form="formLegacy" onclick="return confirm('Format baru untuk kelas ini akan dinonaktifkan. Sistem pertandingan lama tetap digunakan. Lanjutkan?')" class="px-4 py-3 rounded-xl bg-slate-800 hover:bg-slate-700 border border-slate-700 text-xs font-black text-slate-200 uppercase">Gunakan Kembali Sistem Lama</button>
                        <?php endif; ?>
                        <button type="submit" class="px-5 py-3 rounded-xl bg-kempo_red hover:bg-kempo_red_hover text-xs font-black text-white uppercase shadow-lg">Simpan Pengaturan Kelas</button>
                    <?php endif; ?>
                </div>
            </div>
        </form>

        <form action="proses_pengaturan_format_kelas.php" method="POST" id="formLegacy" class="hidden">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
            <input type="hidden" name="action" value="legacy">
            <input type="hidden" name="kelas_id" value="<?= (int)$selected['id'] ?>">
        </form>
    </section>
    <?php endif; ?>

    <section class="bg-cardbg border border-bordergray rounded-2xl p-5 sm:p-6 shadow-xl space-y-4">
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-3 border-b border-bordergray pb-4">
            <div><h2 class="text-sm font-black text-white uppercase">Daftar Kelas</h2><p class="text-[11px] text-gray-500 mt-1">Pilih kelas yang akan diatur. Kelas tanpa format baru tetap memakai sistem lama.</p></div>
            <input id="searchKelas" type="text" placeholder="Cari nama/kelompok kelas..." class="w-full md:w-80 bg-inputbg border border-bordergray rounded-xl px-4 py-2.5 text-xs text-white focus:outline-none focus:border-red-500">
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs whitespace-nowrap">
                <thead><tr class="text-[10px] uppercase tracking-wide text-gray-500 border-b border-bordergray">
                    <th class="py-3 px-3">Kelas</th><th class="py-3 px-3">Jenis</th><th class="py-3 px-3">Sistem Saat Ini</th><th class="py-3 px-3">Mode / Format</th><th class="py-3 px-3">Drawing</th><th class="py-3 px-3 text-center">Aksi</th>
                </tr></thead>
                <tbody id="kelasTableBody" class="divide-y divide-bordergray/50">
                <?php foreach ($daftarKelas as $k):
                    $id = (int)$k['id'];
                    $kc = $configMap[$id] ?? null;
                    $newOn = (int)($kc['aktifkan_format_baru'] ?? 0) === 1;
                    $fmt = $kc['format_pertandingan'] ?? 'NORMAL';
                    $status = $kc['status_kelas'] ?? 'PRESTASI';
                ?>
                    <tr class="kelas-row hover:bg-inputbg/50" data-search="<?= htmlspecialchars(strtoupper($k['nama_kategori'].' '.$k['kelompok_tanding'].' '.$k['jenis_lomba'])) ?>">
                        <td class="py-3 px-3"><div class="font-bold text-white uppercase"><?= htmlspecialchars($k['nama_kategori']) ?></div><div class="text-[10px] text-gray-500 uppercase mt-0.5"><?= htmlspecialchars($k['kelompok_tanding']) ?></div></td>
                        <td class="py-3 px-3"><span class="px-2 py-1 rounded text-[10px] font-black <?= strcasecmp($k['jenis_lomba'], 'Randori') === 0 ? 'bg-blue-950 text-blue-300 border border-blue-900' : 'bg-purple-950 text-purple-300 border border-purple-900' ?>"><?= htmlspecialchars(strtoupper($k['jenis_lomba'])) ?></span></td>
                        <td class="py-3 px-3 text-gray-300"><div class="font-semibold"><?= htmlspecialchars($k['sistem_pertandingan']) ?></div><div class="text-[10px] text-gray-500">Max pool <?= (int)$k['max_peserta_pool'] ?></div></td>
                        <td class="py-3 px-3">
                            <?php if ($newOn): ?>
                                <span class="px-2 py-1 rounded text-[10px] font-black bg-cyan-950 text-cyan-300 border border-cyan-800"><?= htmlspecialchars($status) ?> · <?= htmlspecialchars(labelFormat($fmt)) ?></span>
                            <?php else: ?>
                                <span class="px-2 py-1 rounded text-[10px] font-black bg-emerald-950 text-emerald-300 border border-emerald-800">SISTEM LAMA</span>
                            <?php endif; ?>
                        </td>
                        <td class="py-3 px-3"><span class="text-[10px] font-bold <?= strcasecmp($k['status_drawing'], 'Sudah Diundi') === 0 ? 'text-red-300' : 'text-gray-400' ?>"><?= htmlspecialchars($k['status_drawing']) ?></span></td>
                        <td class="py-3 px-3 text-center"><a href="pengaturan_format_kelas.php?kelas_id=<?= $id ?>" class="inline-flex px-3 py-1.5 rounded-lg bg-blue-950/60 border border-blue-900 text-blue-300 hover:bg-blue-900 font-bold">Atur</a></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$daftarKelas): ?><tr><td colspan="6" class="py-8 text-center text-gray-500 italic">Master kelas belum tersedia.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</main>

<script>
(function(){
    const menuBtn = document.getElementById('mobile-menu-btn');
    const sidebar = document.getElementById('sidebar-container');
    const backdrop = document.getElementById('sidebar-backdrop');
    function toggleSidebar(){ if(sidebar) sidebar.classList.toggle('-translate-x-full'); if(backdrop) backdrop.classList.toggle('hidden'); }
    if(menuBtn) menuBtn.addEventListener('click', toggleSidebar);
    if(backdrop) backdrop.addEventListener('click', toggleSidebar);

    const search = document.getElementById('searchKelas');
    if(search){
        search.addEventListener('input', function(){
            const q = this.value.trim().toUpperCase();
            document.querySelectorAll('.kelas-row').forEach(row => {
                row.style.display = !q || (row.dataset.search || '').includes(q) ? '' : 'none';
            });
        });
    }

    const aktifFormat = document.getElementById('aktifFormat');
    const modeInfo = document.getElementById('modeInfo');
    const status = document.getElementById('statusKelas');
    const detail = document.getElementById('jenisDetail');
    const prestasi = document.getElementById('prestasiPanel');
    const festival = document.getElementById('festivalPanel');
    const eksibisi = document.getElementById('eksibisiPanel');
    const warning = document.getElementById('festivalWarning');
    const formatPrestasi = document.getElementById('formatPrestasi');
    const hybrid = document.getElementById('hybridPanel');
    const minPrestasiInput = document.getElementById('minPrestasiInput');
    const maxLangsungInput = document.getElementById('maxLangsungInput');
    const batasPesertaInfo = document.getElementById('batasPesertaInfo');
    const festivalStatusOption = document.getElementById('festivalStatusOption');
    const rekomendasiSistemText = document.getElementById('rekomendasiSistemText');
    const jumlahPesertaTerdaftar = <?= (int)$jumlahPesertaTerdaftar ?>;

    function refreshRekomendasi(){
        if(!rekomendasiSistemText || !minPrestasiInput || !maxLangsungInput) return;
        const min = parseInt(minPrestasiInput.value || '0', 10);
        const max = parseInt(maxLangsungInput.value || '0', 10);
        let label = 'Periksa Batas Peserta';
        if(min >= 2 && max >= min){
            if(jumlahPesertaTerdaftar < min) label = 'Eksibisi';
            else if(jumlahPesertaTerdaftar <= max) label = 'Prestasi Normal';
            else label = 'Hybrid Pool → Championship';
        }
        rekomendasiSistemText.textContent = label;
    }

    function refreshBatasInfo(){
        if(!batasPesertaInfo || !minPrestasiInput || !maxLangsungInput) return;
        const min = parseInt(minPrestasiInput.value || '0', 10);
        const max = parseInt(maxLangsungInput.value || '0', 10);
        if(min < 2 || max < 2 || max < min){
            batasPesertaInfo.innerHTML = '<strong>Periksa batas peserta.</strong> Nilai maksimal peserta tanpa pembagian pool harus sama atau lebih besar dari minimal peserta kelas prestasi.';
            batasPesertaInfo.classList.remove('border-sky-900/60','bg-sky-950/15','text-sky-200/85');
            batasPesertaInfo.classList.add('border-red-800','bg-red-950/20','text-red-300');
            refreshRekomendasi();
            return;
        }
        batasPesertaInfo.classList.remove('border-red-800','bg-red-950/20','text-red-300');
        batasPesertaInfo.classList.add('border-sky-900/60','bg-sky-950/15','text-sky-200/85');
        const normalStart = min;
        const normalEnd = max;
        batasPesertaInfo.innerHTML = '<strong>Cara membaca batas peserta:</strong> kurang dari <strong>' + min + '</strong> peserta → rekomendasi <strong>Eksibisi</strong>; <strong>' + normalStart + '–' + normalEnd + '</strong> peserta → <strong>Prestasi Normal</strong>; lebih dari <strong>' + max + '</strong> peserta → rekomendasi <strong>Hybrid Pool → Championship</strong>. Rekomendasi tidak mengubah kelas otomatis; Admin tetap menentukan keputusan akhir.';
        refreshRekomendasi();
    }

    function refreshModeInfo(){
        if(!modeInfo || !aktifFormat) return;
        const aktif = aktifFormat.value === '1';
        modeInfo.className = 'rounded-xl border p-4 text-[11px] leading-relaxed ' + (aktif
            ? 'border-cyan-800/70 bg-cyan-950/20 text-cyan-200'
            : 'border-emerald-800/70 bg-emerald-950/20 text-emerald-200');
        modeInfo.innerHTML = aktif
            ? '<strong>Format Pertandingan Baru AKTIF untuk kelas ini.</strong> Konfigurasi ini tidak menulis langsung ke drawing/scoring, tetapi status kelas dapat dipakai oleh resolver medali/Juara Umum. Setelah kelas masuk proses pertandingan, konfigurasi otomatis dikunci.'
            : '<strong>Sistem Lama / Legacy tetap menjadi acuan pertandingan.</strong> Pengaturan di bawah boleh disiapkan dan disimpan, tetapi tidak akan digunakan sebagai format aktif selama mode ini tetap dipilih.';
    }

    function refreshPanels(){
        if(!status) return;
        const tandokuAktif = !detail || detail.value === 'EMBU_TANDOKU';
        if(festivalStatusOption){
            festivalStatusOption.disabled = !tandokuAktif;
            if(!tandokuAktif && status.value === 'FESTIVAL'){
                status.value = 'PRESTASI';
            }
        }
        const v = status.value;
        if(prestasi) prestasi.classList.toggle('hidden', v !== 'PRESTASI');
        if(festival) festival.classList.toggle('hidden', v !== 'FESTIVAL');
        if(eksibisi) eksibisi.classList.toggle('hidden', v !== 'EKSIBISI');
        if(warning){
            const badFestival = v === 'FESTIVAL' && detail && detail.value !== 'EMBU_TANDOKU';
            warning.classList.toggle('hidden', !badFestival);
        }
        refreshHybrid();
    }
    function refreshHybrid(){
        if(!hybrid || !formatPrestasi) return;
        const show = status && status.value === 'PRESTASI' && formatPrestasi.value === 'HYBRID_POOL_FINAL';
        hybrid.classList.toggle('hidden', !show);
    }
    if(aktifFormat) aktifFormat.addEventListener('change', refreshModeInfo);
    if(status) status.addEventListener('change', refreshPanels);
    if(detail) detail.addEventListener('change', refreshPanels);
    if(formatPrestasi) formatPrestasi.addEventListener('change', refreshHybrid);
    if(minPrestasiInput) minPrestasiInput.addEventListener('input', refreshBatasInfo);
    if(maxLangsungInput) maxLangsungInput.addEventListener('input', refreshBatasInfo);
    refreshModeInfo();
    refreshPanels();
    refreshBatasInfo();
})();
</script>
</body>
</html>
