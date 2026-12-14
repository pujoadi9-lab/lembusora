<?php
// penimbangan_randori.php
// V84 OFFICIAL/TEST SAFE GUARD
// - kelas_id/master_kelas menjadi otoritas utama;
// - nama kategori hanya fallback data legacy;
// - tombol "Loloskan Semua Randori" tetap tersedia untuk UJI COBA;
// - halaman tidak melakukan UPDATE langsung; semua write melalui backend ber-CSRF.

session_start();
require_once 'auth_check.php';
require_once 'config.php';

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: login_admin.php');
    exit;
}

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: same-origin');

if (empty($_SESSION['penimbangan_admin_csrf'])) {
    $_SESSION['penimbangan_admin_csrf'] = bin2hex(random_bytes(32));
}

function timbangNorm(string $s): string {
    $s = strtoupper(trim($s));
    $s = str_replace(
        ['≤','≥','–','—','−','_','/','\\','(',')','[',']','{','}',',','.',':',';'],
        [' <= ',' >= ','-','-','-',' ',' ',' ',' ',' ',' ',' ',' ',' ',' ',' '],
        $s
    );
    $s = preg_replace('/\s+/u', ' ', $s) ?? $s;
    return trim($s);
}

function timbangTableHasColumn(PDO $pdo, string $table, string $column): bool {
    static $cache = [];
    $key = $table . '.' . $column;
    if (array_key_exists($key, $cache)) return $cache[$key];
    if (!preg_match('/^[A-Za-z0-9_]+$/', $table) || !preg_match('/^[A-Za-z0-9_]+$/', $column)) {
        return $cache[$key] = false;
    }
    try {
        $st = $pdo->query("SHOW COLUMNS FROM `{$table}` LIKE " . $pdo->quote($column));
        return $cache[$key] = (bool)$st->fetch(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        error_log('MassKenshi V84 column check: ' . $e->getMessage());
        return $cache[$key] = false;
    }
}

function timbangClassHasOfficialEvidence(PDO $pdo, int $kelasId): bool {
    if ($kelasId <= 0) return false;
    foreach (['hasil_drawing','pertandingan','rundown_detail','jadwal_pertandingan'] as $table) {
        if (!timbangTableHasColumn($pdo, $table, 'kelas_id')) continue;
        try {
            $st = $pdo->prepare("SELECT 1 FROM `{$table}` WHERE kelas_id=? LIMIT 1");
            $st->execute([$kelasId]);
            if ($st->fetchColumn()) return true;
        } catch (Throwable $e) {
            error_log('MassKenshi V84 evidence check ' . $table . ': ' . $e->getMessage());
        }
    }
    return false;
}

// Master kelas dimuat satu kali agar kelas_id dan fallback legacy konsisten.
$kelasById = [];
$kelasByNorm = [];
$dataWarnings = [];
try {
    $st = $pdo->query("SELECT id,nama_kategori,jenis_lomba,status_aktif FROM master_kelas");
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $mk) {
        $id = (int)$mk['id'];
        $kelasById[$id] = $mk;
        $n = timbangNorm((string)$mk['nama_kategori']);
        if ($n !== '') $kelasByNorm[$n][] = $mk;
    }
} catch (Throwable $e) {
    error_log('MassKenshi V84 master_kelas: ' . $e->getMessage());
    $dataWarnings[] = 'Master kelas tidak dapat dibaca. Penimbangan dikunci sampai koneksi data normal.';
}

$raw_atlet = [];
$atlet_per_kelas = [];
$officialLockByClass = [];
$legacyCount = 0;
$invalidClassCount = 0;

try {
    $sql = "
        SELECT
            a.id AS atlet_id,
            a.nama_lengkap,
            a.berat_badan_aktual,
            COALESCE(NULLIF(a.status_timbang,''),'Belum Timbang') AS status_timbang,
            k.nama_kontingen,
            pa.id AS pendaftaran_id,
            COALESCE(pa.kelas_id,0) AS kelas_id,
            pa.nama_kategori
        FROM pendaftaran_atlet pa
        JOIN atlet a ON a.id = pa.atlet_id
        JOIN kontingen k ON k.id = a.kontingen_id
        ORDER BY pa.nama_kategori ASC, a.nama_lengkap ASC
    ";
    $rows = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    $seen = [];

    foreach ($rows as $row) {
        $kelasId = (int)($row['kelas_id'] ?? 0);
        $resolved = null;
        $legacy = false;

        if ($kelasId > 0) {
            if (!isset($kelasById[$kelasId])) {
                $invalidClassCount++;
                continue; // kelas_id valid secara nilai tetapi referensi master hilang: jangan fallback diam-diam.
            }
            $resolved = $kelasById[$kelasId];
            if (strtolower(trim((string)$resolved['jenis_lomba'])) !== 'randori') {
                continue; // kelas_id adalah otoritas final bila tersedia.
            }
        } else {
            $legacy = true;
            $legacyCount++;
            $norm = timbangNorm((string)($row['nama_kategori'] ?? ''));
            $candidates = $kelasByNorm[$norm] ?? [];
            $randoriCandidates = array_values(array_filter($candidates, static function($mk) {
                return strtolower(trim((string)($mk['jenis_lomba'] ?? ''))) === 'randori';
            }));
            if (count($randoriCandidates) === 1) {
                $resolved = $randoriCandidates[0];
                $kelasId = (int)$resolved['id'];
            } elseif (strpos($norm, 'RANDORI') === false) {
                continue;
            }
        }

        $namaKelas = $resolved ? trim((string)$resolved['nama_kategori']) : trim((string)($row['nama_kategori'] ?? ''));
        if ($namaKelas === '') $namaKelas = 'RANDORI - KATEGORI BELUM TERBACA';

        $row['_resolved_kelas_id'] = $kelasId;
        $row['_resolved_kategori'] = $namaKelas;
        $row['_legacy'] = $legacy ? 1 : 0;

        $dedupe = $kelasId > 0
            ? ('K' . $kelasId . '|A' . (int)$row['atlet_id'])
            : ('L' . timbangNorm($namaKelas) . '|A' . (int)$row['atlet_id']);
        if (isset($seen[$dedupe])) continue;
        $seen[$dedupe] = true;

        if ($kelasId > 0 && !array_key_exists($kelasId, $officialLockByClass)) {
            $officialLockByClass[$kelasId] = timbangClassHasOfficialEvidence($pdo, $kelasId);
        }
        $row['_official_locked'] = ($kelasId > 0 && !empty($officialLockByClass[$kelasId])) ? 1 : 0;

        $raw_atlet[] = $row;
        $groupKey = $kelasId > 0 ? ('K:' . $kelasId) : ('L:' . timbangNorm($namaKelas));
        if (!isset($atlet_per_kelas[$groupKey])) {
            $atlet_per_kelas[$groupKey] = ['nama' => $namaKelas, 'kelas_id' => $kelasId, 'rows' => []];
        }
        $atlet_per_kelas[$groupKey]['rows'][] = $row;
    }
} catch (Throwable $e) {
    error_log('MassKenshi V84 list peserta: ' . $e->getMessage());
    $raw_atlet = [];
    $atlet_per_kelas = [];
    $dataWarnings[] = 'Daftar peserta Randori tidak dapat dibaca. Coba muat ulang atau periksa koneksi database.';
}

if ($legacyCount > 0) {
    $dataWarnings[] = $legacyCount . ' pendaftaran masih menggunakan kelas_id 0/legacy. Nama kategori hanya dipakai sebagai fallback kompatibilitas.';
}
if ($invalidClassCount > 0) {
    $dataWarnings[] = $invalidClassCount . ' pendaftaran memiliki kelas_id yang tidak ditemukan di master_kelas dan tidak ditampilkan demi keamanan data.';
}

$hasOfficialRandoriEvidence = in_array(true, $officialLockByClass, true);
/**
 * ==========================================================
 * V58 AUTO STATUS TIMBANG
 * ==========================================================
 */
function timbangParseRangeV58(string $kategori): array {
    $raw = strtoupper(trim($kategori));
    $raw = str_replace(
        [',', '≤', '≥', '–', '—', '−'],
        ['.', '<=', '>=', '-', '-', '-'],
        $raw
    );

    $candidate = $raw;
    if (preg_match('/\(([^)]*)\)/u', $raw, $m)) {
        $candidate = trim((string)$m[1]);
    }

    $out = [
        'min' => null,
        'max' => null,
        'min_inclusive' => true,
        'max_inclusive' => true
    ];

    if (preg_match('/(>=|>)\s*(\d+(?:\.\d+)?)\s*(?:KG)?\s*-\s*(\d+(?:\.\d+)?)/u', $candidate, $m)) {
        $out['min'] = (float)$m[2];
        $out['max'] = (float)$m[3];
        $out['min_inclusive'] = ($m[1] === '>=');
        return $out;
    }

    if (preg_match('/(\d+(?:\.\d+)?)\s*(?:KG)?\s*-\s*(\d+(?:\.\d+)?)/u', $candidate, $m)) {
        $out['min'] = (float)$m[1];
        $out['max'] = (float)$m[2];
        return $out;
    }

    if (preg_match('/(<=|<)\s*(\d+(?:\.\d+)?)/u', $candidate, $m)) {
        $out['max'] = (float)$m[2];
        $out['max_inclusive'] = ($m[1] === '<=');
        return $out;
    }

    if (preg_match('/(>=|>)\s*(\d+(?:\.\d+)?)/u', $candidate, $m)) {
        $out['min'] = (float)$m[2];
        $out['min_inclusive'] = ($m[1] === '>=');
        return $out;
    }

    if (preg_match('/(\d+(?:\.\d+)?)\s*KG/u', $candidate, $m)) {
        $out['max'] = (float)$m[1];
        return $out;
    }

    return $out;
}

function timbangAutoStatusV58(float $berat, string $kategori): array {
    $range = timbangParseRangeV58($kategori);

    if ($berat <= 0) {
        return [
            'status' => 'Belum Timbang',
            'range' => $range,
            'message' => 'Masukkan berat aktual.'
        ];
    }

    $min = $range['min'];
    $max = $range['max'];

    if ($min === null && $max === null) {
        return [
            'status' => 'Belum Timbang',
            'range' => $range,
            'message' => 'Rentang berat tidak terbaca otomatis. Pilih status manual.'
        ];
    }

    if ($min !== null) {
        $below = $range['min_inclusive'] ? ($berat < $min) : ($berat <= $min);
        if ($below) {
            return [
                'status' => 'Turun Kelas',
                'range' => $range,
                'message' => 'Berat di bawah batas kelas. Saran: TURUN KELAS.'
            ];
        }
    }

    if ($max !== null) {
        $above = $range['max_inclusive'] ? ($berat > $max) : ($berat >= $max);
        if ($above) {
            return [
                'status' => 'Naik Kelas',
                'range' => $range,
                'message' => 'Berat di atas batas kelas. Saran: NAIK KELAS.'
            ];
        }
    }

    return [
        'status' => 'Lulus',
        'range' => $range,
        'message' => 'Berat memenuhi rentang kelas. Status otomatis: LULUS.'
    ];
}

function timbangFormatRangeV58(array $r): string {
    $fmt = static function($n): string {
        return rtrim(rtrim(number_format((float)$n, 2, '.', ''), '0'), '.');
    };

    if ($r['min'] !== null && $r['max'] !== null) {
        return
            ($r['min_inclusive'] ? '≥ ' : '> ')
            . $fmt($r['min'])
            . ' s.d. '
            . $fmt($r['max'])
            . ' kg';
    }

    if ($r['max'] !== null) {
        return
            ($r['max_inclusive'] ? '≤ ' : '< ')
            . $fmt($r['max'])
            . ' kg';
    }

    if ($r['min'] !== null) {
        return
            ($r['min_inclusive'] ? '≥ ' : '> ')
            . $fmt($r['min'])
            . ' kg';
    }

    return 'Tidak terbaca';
}

?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Penimbangan Randori - Portal Panitia</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: { sans: ['Inter', 'sans-serif'] },
                    colors: {
                        pagebg: '#0f172a',
                        cardbg: '#1e293b',
                        inputbg: '#0f172a',
                        bordergray: '#334155',
                        kempo_red: '#dc2626',
                        kempo_red_hover: '#b91c1c'
                    }
                }
            }
        }
    </script>
</head>
<body class="bg-pagebg font-sans text-gray-300 h-screen h-[100dvh] flex flex-col md:flex-row overflow-hidden">

    <header class="md:hidden bg-cardbg border-b border-bordergray px-4 py-3 flex shrink-0 items-center justify-between z-40">
        <div class="flex items-center gap-3">
            <button id="mobile-menu-btn" class="text-gray-300 hover:text-white focus:outline-none p-1.5 rounded-xl bg-[#0f172a] border border-bordergray">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                </svg>
            </button>
            <span class="font-bold text-white text-sm tracking-wide">WEIGH-IN RANDORI</span>
        </div>
        <div class="bg-red-950/40 text-red-400 border border-red-900/50 text-[10px] font-bold px-2.5 py-1 rounded-full">
            PANITIA
        </div>
    </header>

    <div id="sidebar-container" class="fixed inset-y-0 left-0 z-50 transform -translate-x-full md:translate-x-0 transition-transform duration-300 ease-in-out md:relative md:shrink-0 md:h-full">
        <?php include 'sidebar.php'; ?>
    </div>

    <div id="sidebar-backdrop" class="fixed inset-0 bg-black/60 z-40 hidden md:hidden backdrop-blur-sm transition-opacity"></div>

    <main class="flex-1 p-4 sm:p-6 md:p-10 overflow-y-auto w-full relative">
        <div class="max-w-7xl mx-auto space-y-6 md:space-y-8">

            <div class="border-b border-bordergray/60 pb-5 flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
                <div>
                    <span class="text-[10px] sm:text-xs font-bold text-red-500 uppercase tracking-widest bg-red-950/40 border border-red-900 px-3 py-1 rounded-full">Modul Panitia</span>
                    <h1 class="text-xl sm:text-3xl font-black text-white tracking-wide mt-2">Penimbangan Berat Badan Randori</h1>
                    <p class="text-xs text-gray-400 mt-0.5">Input berat badan aktual dan validasi status timbang atlet kategori Randori.</p>
                </div>

                <div class="text-xs text-gray-300 bg-cardbg border border-bordergray px-4 py-2.5 rounded-xl shadow-inner w-full sm:w-auto text-center sm:text-left">
                    Total Kenshi Randori:
                    <strong class="text-white"><?= count($raw_atlet); ?> Atlet</strong>
                </div>
            </div>


            <?php if (!empty($dataWarnings)): ?>
                <div class="bg-red-950/20 border border-red-800/60 rounded-2xl p-4 shadow-lg">
                    <div class="text-[10px] font-black uppercase tracking-widest text-red-400 mb-2">Peringatan Integritas Data</div>
                    <?php foreach ($dataWarnings as $dw): ?>
                        <div class="text-[11px] text-red-200 leading-relaxed">• <?= htmlspecialchars((string)$dw) ?></div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <div class="bg-amber-950/20 border border-amber-800/60 rounded-2xl p-4 sm:p-5 shadow-lg">
                <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">

                    <div>
                        <div class="text-[10px] font-black uppercase tracking-widest text-amber-400">
                            Mode Uji Coba
                        </div>

                        <h3 class="mt-1 text-sm font-black text-white">
                            Loloskan Semua Atlet Randori
                        </h3>

                        <p class="mt-1 text-[11px] text-gray-400 leading-relaxed max-w-3xl">
                            Khusus untuk mempercepat <b>UJI COBA</b> Drawing, Jadwal, Penilaian, dan modul pertandingan.
                            Hanya mengubah <b>status timbang menjadi Lulus</b>; berat badan, kelas, dan peserta Embu tidak diubah.
                            Jangan digunakan sebagai pengganti penimbangan resmi.
                        </p>
                    </div>

                    <form
                        action="proses_loloskan_semua_randori.php"
                        method="POST"
                        onsubmit="return konfirmasiLoloskanSemuaRandori(this)"
                        class="shrink-0"
                    >
                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= htmlspecialchars($_SESSION['penimbangan_admin_csrf']); ?>"
                        >

                        <input type="hidden" name="source" value="admin">
                        <input type="hidden" name="mode" value="test">

                        <input
                            type="hidden"
                            name="konfirmasi"
                            value=""
                            class="konfirmasi-lolos-semua"
                        >

                        <?php if ($hasOfficialRandoriEvidence): ?>
                            <div class="mb-2 max-w-sm text-[10px] leading-relaxed text-red-300">
                                Terkunci: sistem menemukan Drawing/Jadwal/Pertandingan Randori. Bersihkan/reset data ujicoba terlebih dahulu sebelum memakai mass-pass.
                            </div>
                        <?php endif; ?>
                        <button
                            type="submit"
                            <?= $hasOfficialRandoriEvidence ? 'disabled' : '' ?>
                            class="w-full lg:w-auto bg-amber-500 hover:bg-amber-400 disabled:bg-slate-600 disabled:text-slate-300 disabled:cursor-not-allowed text-slate-950 text-[11px] font-black py-3 px-5 rounded-xl uppercase tracking-wider shadow-lg"
                        >
                            ✓ Loloskan Semua Randori (UJI COBA)
                        </button>
                    </form>

                </div>
            </div>

            <?php if(isset($_SESSION['notif_pesan'])): ?>
                <div class="p-4 rounded-xl border flex items-center gap-3 <?= ($_SESSION['notif_tipe'] ?? '') == 'sukses' ? 'bg-green-900/30 border-green-800 text-green-400' : 'bg-red-900/30 border-red-800 text-red-400' ?>">
                    <span class="font-bold text-xs sm:text-sm"><?= htmlspecialchars((string)$_SESSION['notif_pesan']); ?></span>
                </div>
                <?php unset($_SESSION['notif_pesan'], $_SESSION['notif_tipe']); ?>
            <?php endif; ?>

            <?php if (empty($atlet_per_kelas)): ?>

                <div class="bg-cardbg border border-bordergray rounded-2xl p-12 text-center space-y-3 shadow-xl">
                    <div class="text-4xl opacity-40">⚖️</div>
                    <h3 class="text-white font-bold text-base">Belum Ada Atlet Randori Terdaftar</h3>
                    <p class="text-xs text-gray-500">
                        Halaman ini membaca langsung data <b>pendaftaran_atlet</b>.
                        Jika Manajemen Kenshi menampilkan Randori, peserta seharusnya muncul di sini.
                    </p>
                </div>

            <?php else: ?>

                <div class="space-y-6 md:space-y-8 pb-10">

                    <?php foreach ($atlet_per_kelas as $kelas_group): ?>
                        <?php $nama_kategori = (string)$kelas_group['nama']; $atlet_list = $kelas_group['rows']; $group_kelas_id = (int)$kelas_group['kelas_id']; $group_locked = ($group_kelas_id > 0 && !empty($officialLockByClass[$group_kelas_id])); ?>

                        <div class="bg-cardbg border border-bordergray rounded-2xl shadow-xl overflow-hidden">

                            <div class="bg-slate-800/80 border-b border-bordergray px-4 sm:px-6 py-3.5 sm:py-4 flex flex-col sm:flex-row justify-between items-start sm:items-center gap-2">
                                <div class="flex items-center gap-2.5">
                                    <span class="w-2.5 h-2.5 rounded-full bg-amber-500 shadow-[0_0_8px_#f59e0b]"></span>
                                    <h2 class="text-sm sm:text-base font-extrabold text-white uppercase tracking-wider">
                                        <?= htmlspecialchars($nama_kategori); ?>
                                    </h2>
                                </div>

                                <span class="text-[11px] sm:text-xs font-bold text-gray-300 bg-inputbg border border-bordergray px-3 py-1 rounded-xl">
                                    <?= count($atlet_list); ?> Orang
                                </span>
                            </div>

                            <div class="overflow-x-auto w-full">
                                <table class="w-full text-left text-xs sm:text-sm border-collapse whitespace-nowrap">

                                    <thead>
                                        <tr class="border-b border-bordergray bg-inputbg/50 text-gray-400 text-[10px] sm:text-xs font-bold uppercase tracking-wider">
                                            <th class="py-3 px-4 sm:px-6 w-12 text-center">No</th>
                                            <th class="py-3 px-4 sm:px-6">Nama Kenshi</th>
                                            <th class="py-3 px-4 sm:px-6">Kontingen / Dojo</th>
                                            <th class="py-3 px-4 sm:px-6 text-center">Berat (Kg)</th>
                                            <th class="py-3 px-4 sm:px-6 text-center">Status Timbang</th>
                                            <th class="py-3 px-4 sm:px-6 text-center">Aksi</th>
                                        </tr>
                                    </thead>

                                    <tbody class="divide-y divide-bordergray/50">

                                    <?php
                                    $no = 1;
                                    foreach ($atlet_list as $row):
                                        $status = trim((string)($row['status_timbang'] ?? 'Belum Timbang'));
                                        if ($status === '') $status = 'Belum Timbang';
                                        $is_gagal = ($status === 'Gagal');

                                        $form_id =
                                            'form-admin-timbang-' .
                                            (int)$row['atlet_id'] .
                                            '-' .
                                            (int)($row['pendaftaran_id'] ?? 0);
                                        $range_berat = timbangParseRangeV58((string)$nama_kategori);
                                        $range_label = timbangFormatRangeV58($range_berat);
                                        $auto_awal = timbangAutoStatusV58((float)($row['berat_badan_aktual'] ?? 0), (string)$nama_kategori);

                                    ?>

                                        <tr class="transition-colors <?= $is_gagal ? 'bg-red-950/20 opacity-60' : 'hover:bg-inputbg/30'; ?>">

                                            <td class="py-3.5 px-4 sm:px-6 text-center text-gray-500 font-semibold">

                                                <form id="<?= htmlspecialchars($form_id) ?>" action="proses_penimbangan.php" method="POST" data-auto-timbang="1">

                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['penimbangan_admin_csrf']); ?>">

                                                    <input type="hidden" name="atlet_id" value="<?= (int)$row['atlet_id']; ?>">

                                                    <input type="hidden" name="pendaftaran_id" value="<?= (int)($row['pendaftaran_id'] ?? 0); ?>">
                                                    <input type="hidden" name="kelas_id_display" value="<?= (int)($row['_resolved_kelas_id'] ?? 0); ?>">

                                                    <input type="hidden" name="current_kategori" value="<?= htmlspecialchars($nama_kategori); ?>">
                                                    <input type="hidden" name="status_manual_override" value="0" class="status-manual-override">
                                                    <input type="hidden" name="range_min" value="<?= $range_berat['min'] === null ? '' : htmlspecialchars((string)$range_berat['min']); ?>">
                                                    <input type="hidden" name="range_max" value="<?= $range_berat['max'] === null ? '' : htmlspecialchars((string)$range_berat['max']); ?>">
                                                    <input type="hidden" name="range_min_inclusive" value="<?= !empty($range_berat['min_inclusive']) ? '1' : '0'; ?>">
                                                    <input type="hidden" name="range_max_inclusive" value="<?= !empty($range_berat['max_inclusive']) ? '1' : '0'; ?>">

                                                </form>

                                                <?= $no++; ?>

                                            </td>

                                            <td class="py-3.5 px-4 sm:px-6 font-extrabold text-white uppercase tracking-wide">

                                                <span class="<?= $is_gagal ? 'line-through text-red-400' : ''; ?>">
                                                    <?= htmlspecialchars((string)$row['nama_lengkap']); ?>
                                                </span>

                                                <?php if($is_gagal): ?>
                                                    <span class="block text-[9px] text-red-500 font-bold uppercase tracking-wider mt-0.5">
                                                        *(Didiskualifikasi)
                                                    </span>
                                                <?php endif; ?>

                                            </td>

                                            <td class="py-3.5 px-4 sm:px-6 text-gray-300 font-medium">
                                                <?= htmlspecialchars((string)$row['nama_kontingen']); ?>
                                            </td>

                                            <td class="py-3.5 px-4 sm:px-6 text-center">

                                                <input
                                                    form="<?= htmlspecialchars($form_id) ?>"
                                                    type="number"
                                                    step="0.1"
                                                    min="0"
                                                    max="300"
                                                    required
                                                    <?= !empty($row['_official_locked']) ? 'disabled' : '' ?>
                                                    name="berat_badan_aktual"
                                                    value="<?= htmlspecialchars((string)($row['berat_badan_aktual'] ?? '')); ?>"
                                                    placeholder="0.0"
                                                    class="auto-weight-input w-20 sm:w-24 bg-inputbg border border-bordergray rounded-xl p-2 text-center text-xs sm:text-sm font-bold text-white focus:outline-none focus:border-kempo_red shadow-inner"
                                                >

                                            </td>

                                            <td class="py-3.5 px-4 sm:px-6 text-center">

                                                <select
                                                    form="<?= htmlspecialchars($form_id) ?>"
                                                    name="status_timbang"
                                                    <?= !empty($row['_official_locked']) ? 'disabled' : '' ?>
                                                    class="auto-status-select bg-inputbg border border-bordergray rounded-xl p-2 text-[11px] sm:text-xs font-bold text-gray-200 focus:outline-none focus:border-kempo_red cursor-pointer"
                                                >

                                                    <option value="Belum Timbang" <?= $status === 'Belum Timbang' ? 'selected' : ''; ?>>Belum Timbang</option>
                                                    <option value="Lulus" <?= $status === 'Lulus' ? 'selected' : ''; ?>>Lulus</option>
                                                    <option value="Gagal" <?= $status === 'Gagal' ? 'selected' : ''; ?>>Gagal (Coret)</option>
                                                    <option value="Naik Kelas" <?= $status === 'Naik Kelas' ? 'selected' : ''; ?>>Naik Kelas</option>
                                                    <option value="Turun Kelas" <?= $status === 'Turun Kelas' ? 'selected' : ''; ?>>Turun Kelas</option>

                                                </select>
                                                <div
                                                    class="auto-status-info mt-2 text-[10px] leading-relaxed text-gray-500 whitespace-normal max-w-[220px] mx-auto"
                                                    data-form-id="<?= htmlspecialchars($form_id); ?>"
                                                >
                                                    Rentang: <b><?= htmlspecialchars($range_label); ?></b><br>
                                                    <span class="auto-status-message"><?= htmlspecialchars((string)$auto_awal['message']); ?></span>
                                                    <?php if (!empty($row['_official_locked'])): ?>
                                                        <br><span class="text-red-400 font-bold">TERKUNCI: kelas sudah memiliki data Drawing/Jadwal/Pertandingan.</span>
                                                    <?php elseif (!empty($row['_legacy'])): ?>
                                                        <br><span class="text-amber-400">Legacy: kelas_id pendaftaran belum tersimpan.</span>
                                                    <?php endif; ?>
                                                </div>

                                            </td>

                                            <td class="py-3.5 px-4 sm:px-6 text-center">

                                                <button
                                                    form="<?= htmlspecialchars($form_id) ?>"
                                                    type="submit"
                                                    <?= !empty($row['_official_locked']) ? 'disabled' : '' ?>
                                                    class="bg-kempo_red disabled:bg-slate-600 disabled:cursor-not-allowed hover:bg-kempo_red_hover active:scale-95 text-white text-[11px] font-extrabold py-2 px-4 rounded-xl shadow-md shadow-red-900/35 transition-all uppercase tracking-wider cursor-pointer"
                                                >
                                                    Simpan
                                                </button>

                                            </td>

                                        </tr>

                                    <?php endforeach; ?>

                                    </tbody>

                                </table>
                            </div>

                        </div>

                    <?php endforeach; ?>

                </div>

            <?php endif; ?>

        </div>
    </main>

    <script>
        const menuBtn = document.getElementById('mobile-menu-btn');
        const sidebarContainer = document.getElementById('sidebar-container');
        const backdrop = document.getElementById('sidebar-backdrop');

        function toggleSidebar() {
            sidebarContainer.classList.toggle('-translate-x-full');
            backdrop.classList.toggle('hidden');
        }

        if (menuBtn) {
            menuBtn.addEventListener('click', toggleSidebar);
        }

        if (backdrop) {
            backdrop.addEventListener('click', toggleSidebar);
        }
    </script>


<script>
(function () {
    function parseNum(v) {
        if (v === null || v === undefined || v === '') return null;
        const n = parseFloat(String(v).replace(',', '.'));
        return Number.isFinite(n) ? n : null;
    }

    function evaluate(form, resetManual) {
        const weight = form.querySelector('.auto-weight-input');
        const select = form.querySelector('.auto-status-select');
        const manual = form.querySelector('.status-manual-override');
        const minEl = form.querySelector('input[name="range_min"]');
        const maxEl = form.querySelector('input[name="range_max"]');
        const minIncEl = form.querySelector('input[name="range_min_inclusive"]');
        const maxIncEl = form.querySelector('input[name="range_max_inclusive"]');

        if (!weight || !select || !manual) return;

        const w = parseNum(weight.value);
        const min = parseNum(minEl ? minEl.value : '');
        const max = parseNum(maxEl ? maxEl.value : '');
        const minInclusive = minIncEl ? minIncEl.value === '1' : true;
        const maxInclusive = maxIncEl ? maxIncEl.value === '1' : true;

        let status = 'Belum Timbang';
        let message = 'Masukkan berat aktual.';

        if (w !== null && w > 0) {
            if (min === null && max === null) {
                message = 'Rentang berat tidak terbaca otomatis. Pilih status manual.';
            } else {
                const below = min !== null && (minInclusive ? w < min : w <= min);
                const above = max !== null && (maxInclusive ? w > max : w >= max);

                if (below) {
                    status = 'Turun Kelas';
                    message = 'Berat di bawah batas kelas. Saran sistem: TURUN KELAS.';
                } else if (above) {
                    status = 'Naik Kelas';
                    message = 'Berat di atas batas kelas. Saran sistem: NAIK KELAS.';
                } else {
                    status = 'Lulus';
                    message = 'Berat memenuhi rentang kelas. Status otomatis: LULUS.';
                }
            }
        }

        if (resetManual) {
            manual.value = '0';
        }

        if (manual.value !== '1') {
            select.value = status;
        }

        const info = document.querySelector(
            '.auto-status-info[data-form-id="' + CSS.escape(form.id) + '"] .auto-status-message'
        );

        if (info) {
            info.textContent = manual.value === '1'
                ? 'Status dipilih manual: ' + select.value + '.'
                : message;
        }
    }

    document.querySelectorAll('form[data-auto-timbang="1"]').forEach(function (form) {
        const weight = form.querySelector('.auto-weight-input');
        const select = form.querySelector('.auto-status-select');
        const manual = form.querySelector('.status-manual-override');

        if (!weight || !select || !manual) return;

        weight.addEventListener('input', function () {
            evaluate(form, true);
        });

        weight.addEventListener('change', function () {
            evaluate(form, true);
        });

        select.addEventListener('change', function () {
            manual.value = '1';
            evaluate(form, false);
        });

        evaluate(form, false);
    });
})();
</script>


<script>
function konfirmasiLoloskanSemuaRandori(form) {

    if (!confirm(
        'MODE UJI COBA\n\n' +
        'MODE UJI COBA SAJA. Semua atlet RANDORI akan diberi status LULUS.\n\n' +
        'Berat badan dan kelas tidak akan diubah.\n\n' +
        'Lanjutkan?'
    )) {
        return false;
    }

    const ketik = prompt(
        'Untuk mencegah salah klik, ketik persis:\n\nLOLOSKAN SEMUA RANDORI'
    );

    if (ketik !== 'LOLOSKAN SEMUA RANDORI') {
        alert('Konfirmasi tidak sesuai. Proses dibatalkan.');
        return false;
    }

    const hidden = form.querySelector('.konfirmasi-lolos-semua');

    if (hidden) {
        hidden.value = 'LOLOSKAN SEMUA RANDORI';
    }

    const btn = form.querySelector('button[type="submit"]');

    if (btn) {
        btn.disabled = true;
        btn.classList.add('opacity-60', 'cursor-wait');
        btn.textContent = 'MEMPROSES...';
    }

    return true;
}
</script>

</body>
</html>
