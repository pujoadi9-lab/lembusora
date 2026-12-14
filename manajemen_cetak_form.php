<?php
// MASSKENSHI CETAK FORM V7 - JUDGE COUNT FROM PENGATURAN PERTANDINGAN
// manajemen_cetak_form.php
error_reporting(E_ALL);
ini_set('display_errors', 1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (file_exists('auth_check.php')) {
    require_once 'auth_check.php';
}

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header("Location: login_admin.php");
    exit;
}

if (!file_exists('config.php')) {
    die("<div style='background:#7f1d1d;color:#fff;padding:20px;margin:20px;font-family:sans-serif;'>File <strong>config.php</strong> tidak ditemukan!</div>");
}

require_once 'config.php';

if (!isset($pdo) || !$pdo instanceof PDO) {
    die("<div style='background:#7f1d1d;color:#fff;padding:20px;margin:20px;font-family:sans-serif;'>Koneksi database (\$pdo) gagal dimuat.</div>");
}

try {
    $pdo->exec("SET NAMES utf8mb4");
} catch (Exception $e) {}

// AUTO-DETECT KOLOM NAMA ATLET
$col_nama_atlet = 'nama';
try {
    $col_stmt = $pdo->query("SHOW COLUMNS FROM atlet");
    if ($col_stmt) {
        $columns = $col_stmt->fetchAll(PDO::FETCH_COLUMN);
        if (in_array('nama_atlet', $columns)) {
            $col_nama_atlet = 'nama_atlet';
        } elseif (in_array('nama_lengkap', $columns)) {
            $col_nama_atlet = 'nama_lengkap';
        } elseif (in_array('nama_peserta', $columns)) {
            $col_nama_atlet = 'nama_peserta';
        } elseif (in_array('nama', $columns)) {
            $col_nama_atlet = 'nama';
        }
    }
} catch (Exception $e) {}

$config = ['jumlah_court' => 2];
try {
    $stmt_cfg = $pdo->query("SELECT jumlah_court FROM config_jadwal WHERE id = 1");
    if ($stmt_cfg) {
        $res = $stmt_cfg->fetch(PDO::FETCH_ASSOC);
        if ($res && !empty($res['jumlah_court'])) {
            $config['jumlah_court'] = (int)$res['jumlah_court'];
        }
    }
} catch (Exception $e) {}

$available_days = [1];
try {
    $stmt_days = $pdo->query("SELECT DISTINCT hari FROM rundown_detail ORDER BY hari ASC");
    if ($stmt_days) {
        $fetched_days = $stmt_days->fetchAll(PDO::FETCH_COLUMN);
        if (!empty($fetched_days)) {
            $available_days = array_map('intval', $fetched_days);
        }
    }
} catch (Exception $e) {}

$selected_court = isset($_GET['court']) ? (int)$_GET['court'] : 1;
$selected_hari = isset($_GET['hari']) ? (int)$_GET['hari'] : (isset($available_days[0]) ? $available_days[0] : 1);

$rundown_items = [];
$nama_kejuaraan = 'KEJUARAAN SHORINJI KEMPO';
$lokasi_tanggal = 'Surakarta, 24 - 26 Juli 2026';
$logo_kejuaraan = '';
$logo_penyelenggara = '';

try {
    $stmt_sys = $pdo->query("SELECT setting_key, setting_value FROM pengaturan_sistem WHERE setting_key IN ('nama_kejuaraan', 'lokasi_tanggal')");
    while ($row = $stmt_sys->fetch(PDO::FETCH_ASSOC)) {
        if ($row['setting_key'] === 'nama_kejuaraan' && !empty($row['setting_value'])) {
            $nama_kejuaraan = $row['setting_value'];
        }
        if ($row['setting_key'] === 'lokasi_tanggal' && !empty($row['setting_value'])) {
            $lokasi_tanggal = $row['setting_value'];
        }
    }

    $stmt_logo = $pdo->query("SELECT logo_key, file_path FROM pengaturan_logo");
    if ($stmt_logo) {
        $logos = [];
        while ($row = $stmt_logo->fetch(PDO::FETCH_ASSOC)) {
            $logos[$row['logo_key']] = $row['file_path'];
        }
        $logo_kejuaraan = $logos['logo_kejuaraan'] ?? '';
        $logo_penyelenggara = $logos['logo_penyelenggara'] ?? '';
    }

    $stmt_rd = $pdo->prepare("
        SELECT rd.*, 
               COALESCE(mk.nama_kategori, rd.nama_kategori) AS nama_kategori, 
               COALESCE(mk.jenis_lomba, rd.jenis_lomba) AS jenis_lomba,
               COALESCE(mk.sistem_pertandingan, '') AS sistem_kategori
        FROM rundown_detail rd 
        LEFT JOIN master_kelas mk ON rd.master_kelas_id = mk.id 
        WHERE rd.court = ? AND rd.hari = ?
        ORDER BY rd.urutan ASC
    ");
    $stmt_rd->execute([$selected_court, $selected_hari]);
    $rundown_items = $stmt_rd->fetchAll(PDO::FETCH_ASSOC);

} catch (Exception $e) {
    $rundown_items = [];
}

function parseAtletKontingen($str) {
    $nama_atlet = trim($str);
    $nama_kontingen = '';
    if (preg_match('/^(.+?)\s*\(([^)]+)\)\s*$/', $str, $matches)) {
        $nama_atlet = trim($matches[1]);
        $nama_kontingen = trim($matches[2]);
    }
    return ['atlet' => $nama_atlet, 'kontingen' => $nama_kontingen];
}

// ============================================================================
// CETAK FORM AUTO PENGESAHAN + NO BYE V2
// ============================================================================
function cfIsByeValue($value): bool {
    $value = strtoupper(trim((string)$value));
    if ($value === '') return false;
    return preg_match('/(^|[^A-Z0-9])BYE([^A-Z0-9]|$)/i', $value) === 1;
}

function cfIsByeMatch(array $row): bool {
    foreach (['atlet_merah','atlet_putih','kontingen_merah','kontingen_putih'] as $key) {
        if (cfIsByeValue($row[$key] ?? '')) return true;
    }
    return false;
}

/**
 * Mengambil hasil scan pengesahan TERBARU per kategori.
 * role disimpan dalam format:
 * merah|Jabatan, putih|Jabatan, wasit|Wasit Pertandingan
 */
function cfLoadPengesahan(PDO $pdo, int $pesertaId): array {
    $out = ['wasit' => null, 'merah' => null, 'putih' => null];
    if ($pesertaId <= 0) return $out;

    try {
        $st = $pdo->prepare("
            SELECT role, identifier, created_at
            FROM pengesahan_pertandingan
            WHERE peserta_id = ?
              AND COALESCE(status_setuju,1) = 1
            ORDER BY created_at DESC
        ");
        $st->execute([$pesertaId]);

        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $parts = explode('|', strtolower(trim((string)($row['role'] ?? ''))), 2);
            $kategori = $parts[0] ?? '';
            if (!array_key_exists($kategori, $out)) continue;

            // Query DESC: cukup ambil scan terbaru untuk tiap kategori.
            if ($out[$kategori] === null) {
                $out[$kategori] = trim((string)($row['identifier'] ?? ''));
            }
        }
    } catch (Throwable $e) {}

    return $out;
}

/**
 * Denda resmi + keterangan manual per sudut.
 * - angka denda: penilaian_embu_disahkan (per sudut)
 * - teks: embu_keterangan_denda (per Court + peserta + sudut)
 *
 * Fail-safe: bila tabel tambahan belum tersedia, cetak form tetap jalan.
 */
function cfLoadEmbuDenda(PDO $pdo, int $courtId, int $pesertaId, string $sudut, float $fallbackDenda = 0.0): array {
    $sudut = strtolower(trim($sudut));
    if (!in_array($sudut, ['merah','putih'], true)) $sudut = 'merah';

    $out = [
        'denda' => max(0.0, $fallbackDenda),
        'keterangan' => ''
    ];

    if ($courtId <= 0 || $pesertaId <= 0) return $out;

    try {
        $st = $pdo->prepare("
            SELECT denda
            FROM penilaian_embu_disahkan
            WHERE court_id = ? AND peserta_id = ? AND sudut = ?
            ORDER BY disahkan_at DESC
            LIMIT 1
        ");
        $st->execute([$courtId, $pesertaId, $sudut]);
        $v = $st->fetchColumn();
        if ($v !== false && $v !== null && $v !== '') {
            $out['denda'] = max(0.0, (float)$v);
        }
    } catch (Throwable $e) {}

    try {
        $st = $pdo->prepare("
            SELECT keterangan_denda
            FROM embu_keterangan_denda
            WHERE court_id = ? AND peserta_id = ? AND sudut = ?
            LIMIT 1
        ");
        $st->execute([$courtId, $pesertaId, $sudut]);
        $v = $st->fetchColumn();
        if ($v !== false && $v !== null) {
            $out['keterangan'] = trim((string)$v);
        }
    } catch (Throwable $e) {}

    return $out;
}

// ============================================================================
// NAMA WASIT PADA CETAK FORM V1 - BATCH / TANPA QUERY PER KOTAK
// Prioritas nama:
// 1) audit_juri_snapshot = identitas Juri yang benar-benar terkunci saat SAHKAN NILAI;
// 2) wasit_panel_assignment = fallback untuk pertandingan yang belum memiliki snapshot.
// Seluruh nama untuk satu halaman dimuat di awal (maks. 2 query), bukan di dalam loop form.
// ============================================================================
$cf_panel_wasit_aktif = [];
for ($i = 1; $i <= 5; $i++) $cf_panel_wasit_aktif[$i] = '';
try {
    $stPanelCetak = $pdo->prepare("SELECT a.posisi_juri, w.nama AS nama_wasit
                                   FROM wasit_panel_assignment a
                                   LEFT JOIN daftar_wasit w ON w.id = a.wasit_id
                                   WHERE a.court_id = ?
                                     AND a.posisi_juri BETWEEN 1 AND 5
                                   ORDER BY a.posisi_juri ASC");
    $stPanelCetak->execute([$selected_court]);
    foreach ($stPanelCetak->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $pos = (int)($row['posisi_juri'] ?? 0);
        if ($pos >= 1 && $pos <= 5) {
            $cf_panel_wasit_aktif[$pos] = trim((string)($row['nama_wasit'] ?? ''));
        }
    }
} catch (Throwable $e) {}

$cf_jumlah_juri_embu = cfResolveEmbuJudgeCount($pdo, (int)$selected_court, $cf_panel_wasit_aktif);

$cf_snapshot_wasit = [];
$cf_rundown_ids = [];
foreach ($rundown_items as $ri) {
    $rid = (int)($ri['id'] ?? 0);
    if ($rid > 0) $cf_rundown_ids[$rid] = $rid;
}
if ($cf_rundown_ids) {
    try {
        $ids = array_values($cf_rundown_ids);
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $stSnapCetak = $pdo->prepare("SELECT peserta_id, sudut, posisi_juri, nama_wasit, captured_at
                                      FROM audit_juri_snapshot
                                      WHERE court_id = ?
                                        AND peserta_id IN ($ph)
                                      ORDER BY captured_at DESC");
        $stSnapCetak->execute(array_merge([$selected_court], $ids));
        foreach ($stSnapCetak->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $pid = (int)($row['peserta_id'] ?? 0);
            $sudut = strtolower(trim((string)($row['sudut'] ?? 'merah')));
            $pos = (int)($row['posisi_juri'] ?? 0);
            $nama = trim((string)($row['nama_wasit'] ?? ''));
            if ($pid <= 0 || !in_array($sudut, ['merah','putih'], true) || $pos < 1 || $pos > 5 || $nama === '') continue;
            // ORDER BY terbaru: cukup ambil snapshot terbaru per peserta+sudut+posisi.
            if (!isset($cf_snapshot_wasit[$pid][$sudut][$pos])) {
                $cf_snapshot_wasit[$pid][$sudut][$pos] = $nama;
            }
        }
    } catch (Throwable $e) {
        // Instalasi lama tanpa audit_juri_snapshot tetap memakai panel aktif sebagai fallback.
    }
}

function cfJudgeNamesForCorner(int $pesertaId, string $sudut, array $snapshotMap, array $fallbackPanel): array {
    $sudut = strtolower(trim($sudut));
    if (!in_array($sudut, ['merah','putih'], true)) $sudut = 'merah';
    $out = [];
    for ($i = 1; $i <= 5; $i++) {
        $out[$i] = trim((string)($snapshotMap[$pesertaId][$sudut][$i] ?? $fallbackPanel[$i] ?? ''));
    }
    return $out;
}


function cfResolveEmbuJudgeCount(PDO $pdo, int $courtId, array $judgeNames): int {
    // V7 authoritative: setting dari Pengaturan Pertandingan.
    try {
        $st = $pdo->prepare("
            SELECT setting_value
            FROM pengaturan_sistem
            WHERE setting_key='jumlah_juri_embu'
            LIMIT 1
        ");
        $st->execute();
        $v = (int)($st->fetchColumn() ?: 0);
        if (in_array($v, [3,5], true)) return $v;
    } catch (Throwable $e) {}

    // Kompatibilitas sebelum V78.
    $maxAssigned = 0;
    try {
        $st = $pdo->prepare("
            SELECT MAX(posisi_juri)
            FROM wasit_panel_assignment
            WHERE court_id = ?
              AND posisi_juri BETWEEN 1 AND 5
        ");
        $st->execute([$courtId]);
        $maxAssigned = (int)($st->fetchColumn() ?: 0);
    } catch (Throwable $e) {}

    if ($maxAssigned >= 5) return 5;
    if ($maxAssigned >= 3) return 3;
    return 5;
}

function cfActiveJudges(array $judgeNames, int $judgeCount): array {
    $judgeCount = in_array($judgeCount, [3,5], true) ? $judgeCount : 5;

    $out = [];
    for ($i=1; $i<=$judgeCount; $i++) {
        $out[] = [
            'posisi' => $i,
            // Nama boleh kosong; lembar tetap WAJIB ada.
            'nama'   => trim((string)($judgeNames[$i] ?? ''))
        ];
    }
    return $out;
}

?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cetak Formulir Pertandingan - Shorinji Kempo</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Arial:wght@400;700&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: { sans: ['Inter', 'sans-serif'], print: ['Arial', 'sans-serif'] },
                    colors: {
                        pagebg: '#0f172a', sidebarbg: '#1e293b', cardbg: '#1e293b', 
                        inputbg: '#0f172a', bordergray: '#334155', kempo_red: '#dc2626', kempo_green: '#16a34a'
                    }
                }
            }
        }
    </script>
    <style>
        @page { size: A4 portrait; margin: 8mm 10mm; }
        @media print {
            body { background: white !important; color: black !important; font-family: Arial, sans-serif !important; -webkit-print-color-adjust: exact; }
            aside, header.no-print, .no-print { display: none !important; }
            main { padding: 0 !important; margin: 0 !important; width: 100% !important; max-width: 100% !important; }
            .print-sheet { background: white !important; border: none !important; box-shadow: none !important; width: 100% !important; padding: 0 !important; margin-bottom: 0 !important; page-break-after: always; page-break-inside: avoid; }
        }
        .print-sheet { width: 210mm; min-height: 297mm; margin: 0 auto 2rem auto; background: white; color: black; box-shadow: 0 10px 25px rgba(0,0,0,0.2); padding: 8mm 10mm; box-sizing: border-box; font-family: Arial, sans-serif; }
        .tbl-print { border-collapse: collapse; width: 100%; }
        .tbl-print th, .tbl-print td { border: 1.5px solid black; padding: 4px; font-size: 9.5pt; color: black; }
        .no-border-l { border-left: none !important; }
        .no-border-r { border-right: none !important; }
        .no-border-t { border-top: none !important; }
        .no-border-b { border-bottom: none !important; }
        .text-vertical { writing-mode: vertical-rl; transform: rotate(180deg); text-align: center; white-space: nowrap; }
    </style>
</head>
<body class="bg-pagebg font-sans text-gray-300 min-h-screen flex flex-col md:flex-row overflow-x-hidden">

    <header class="md:hidden bg-cardbg border-b border-bordergray px-4 py-3 flex items-center justify-between sticky top-0 z-40 no-print">
        <div class="flex items-center gap-3">
            <button id="mobile-menu-btn" class="text-gray-300 hover:text-white p-1.5 rounded-xl bg-inputbg border border-bordergray">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path></svg>
            </button>
            <span class="font-bold text-white text-sm">FORM PERTANDINGAN</span>
        </div>
    </header>

    <div id="sidebar-container" class="fixed inset-y-0 left-0 z-50 transform -translate-x-full md:translate-x-0 transition-transform duration-300 ease-in-out md:static no-print">
        <?php if (file_exists('sidebar.php')) { include 'sidebar.php'; } ?>
    </div>
    <div id="sidebar-backdrop" class="fixed inset-0 bg-black/60 z-40 hidden md:hidden backdrop-blur-sm no-print"></div>

    <main class="flex-1 p-4 sm:p-6 md:p-10 overflow-y-auto w-full max-w-full">
        <div class="max-w-[950px] mx-auto space-y-6">
            
            <div class="no-print bg-cardbg border border-bordergray rounded-2xl p-4 sm:p-6 shadow-xl flex flex-col md:flex-row justify-between items-center gap-4">
                <div>
                    <h1 class="text-lg sm:text-xl font-extrabold text-white">Cetak Formulir Pertandingan</h1>
                    <p class="text-xs text-gray-400 mt-1">Court <strong><?= $selected_court; ?></strong>, <strong>Hari ke-<?= $selected_hari; ?></strong>.</p>
                    <p class="text-[10px] text-emerald-400 mt-1">Embu 2x/pool: setiap peserta otomatis dicetak <?= (int)$cf_jumlah_juri_embu ?> lembar (Juri 1 s.d. Juri <?= (int)$cf_jumlah_juri_embu ?>). Jumlah mengikuti Pengaturan Pertandingan; nama boleh kosong bila assignment Koordinator Wasit belum lengkap.</p>
                </div>
                <button onclick="window.print()" class="bg-kempo_red text-white text-xs sm:text-sm font-bold py-3 px-6 rounded-xl shadow-lg flex items-center gap-2 cursor-pointer">🖨 Cetak Formulir</button>
            </div>

            <form method="GET" action="manajemen_cetak_form.php" class="no-print bg-cardbg border border-bordergray rounded-2xl p-4 sm:p-6 shadow-xl flex flex-col md:flex-row gap-4 items-end">
                <div class="flex-1 w-full grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-[10px] sm:text-xs font-bold text-gray-400 uppercase mb-2">Court</label>
                        <select name="court" class="w-full bg-inputbg border border-bordergray rounded-xl px-4 py-3 text-xs sm:text-sm text-white">
                            <?php for($i=1; $i <= $config['jumlah_court']; $i++): ?>
                                <option value="<?= $i; ?>" <?= ($selected_court == $i) ? 'selected' : ''; ?>>Court <?= $i; ?></option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    <div>
                        <label class="block text-[10px] sm:text-xs font-bold text-gray-400 uppercase mb-2">Hari</label>
                        <select name="hari" class="w-full bg-inputbg border border-bordergray rounded-xl px-4 py-3 text-xs sm:text-sm text-white">
                            <?php foreach ($available_days as $d): ?>
                                <option value="<?= $d; ?>" <?= ($selected_hari == $d) ? 'selected' : ''; ?>>Hari ke-<?= $d; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <button type="submit" class="bg-blue-600 text-white text-xs sm:text-sm font-bold py-3 px-6 rounded-xl cursor-pointer">Muat Data Form</button>
            </form>

            <div class="overflow-x-auto w-full pb-4">
            <?php 
            if (empty($rundown_items)):
            ?>
                <div class="no-print bg-amber-950/40 border border-amber-600/60 text-amber-300 p-8 rounded-2xl text-center">
                    <div class="text-sm font-bold">Tidak ada jadwal pertandingan pada filter ini.</div>
                </div>
            <?php
            else:
                foreach ($rundown_items as $r_item):
                    // Partai yang bertemu BYE tidak perlu menghasilkan lembar cetak.
                    if (cfIsByeMatch($r_item)) {
                        continue;
                    }

                    $nama_kategori = $r_item['nama_kategori'] ?? 'KATEGORI UMUM';
                    $jenis_lomba = strtolower(trim($r_item['jenis_lomba'] ?? 'embu'));
                    $sistem_kategori = strtolower(trim($r_item['sistem_kategori'] ?? ''));
                    $keterangan_partai = $r_item['keterangan_partai'] ?? '';
                    $partai_urutan = $r_item['urutan'] ?? '-';
                    $hari_ke = $r_item['hari'] ?? 1;
                    $atlet_merah = trim($r_item['atlet_merah'] ?? '-');
                    $atlet_putih = trim($r_item['atlet_putih'] ?? '-');
                    $peserta_id = $r_item['id'] ?? 0;
                    $master_kelas_id = $r_item['master_kelas_id'] ?? 0;
                    // Nama Juri untuk cetak: snapshot saat SAHKAN, fallback panel aktif Court.
                    $cf_wasit_merah = cfJudgeNamesForCorner((int)$peserta_id, 'merah', $cf_snapshot_wasit, $cf_panel_wasit_aktif);
                    $cf_wasit_putih = cfJudgeNamesForCorner((int)$peserta_id, 'putih', $cf_snapshot_wasit, $cf_panel_wasit_aktif);

                    // ==========================================
                    // KONDISI 1: FORMULIR RANDORI
                    // ==========================================
                    if ($jenis_lomba === 'randori'):
                        $merah_parsed = parseAtletKontingen($atlet_merah);
                        $putih_parsed = parseAtletKontingen($atlet_putih);
                        
                        $skor_m = 0;
                        $skor_p = 0;
                        try {
                            $st_dr = $pdo->prepare("SELECT skor_merah, skor_putih FROM hasil_drawing WHERE kelas_id = ? AND (nomor_undian = ? OR id = ?) LIMIT 1");
                            $st_dr->execute([$master_kelas_id, $partai_urutan, $peserta_id]);
                            $dr = $st_dr->fetch(PDO::FETCH_ASSOC);
                            if ($dr) {
                                $skor_m = (int)$dr['skor_merah'];
                                $skor_p = (int)$dr['skor_putih'];
                            }
                        } catch (Exception $e) {}

                        // Nama hasil scan HP/laptop otomatis ditarik ke form cetak.
                        $pengesahan = cfLoadPengesahan($pdo, (int)$peserta_id);
            ?>
                <div class="print-sheet flex flex-col justify-between" style="height: 281mm;">
                    <div>
                        <div class="grid grid-cols-12 items-center mb-3">
                            <div class="col-span-2 flex items-center justify-start h-14">
                                <?php if (!empty($logo_penyelenggara) && file_exists($logo_penyelenggara)): ?>
                                    <img src="<?= htmlspecialchars($logo_penyelenggara); ?>" class="max-h-full max-w-[65px] object-contain">
                                <?php else: ?>
                                    <div class="border-[1.5px] border-black w-[55px] h-[55px] flex items-center justify-center text-[7px] font-bold text-gray-500">PERKEMI</div>
                                <?php endif; ?>
                            </div>
                            <div class="col-span-8 text-center leading-tight">
                                <div class="text-[10px] font-bold text-black uppercase">PANITIA PELAKSANA</div>
                                <div class="text-[11px] font-bold uppercase text-black"><?= htmlspecialchars($nama_kejuaraan); ?></div>
                            </div>
                            <div class="col-span-2 flex items-center justify-end h-14">
                                <?php if (!empty($logo_kejuaraan) && file_exists($logo_kejuaraan)): ?>
                                    <img src="<?= htmlspecialchars($logo_kejuaraan); ?>" class="max-h-full max-w-[65px] object-contain">
                                <?php else: ?>
                                    <div class="border-[1.5px] border-black w-[55px] h-[55px] flex items-center justify-center text-[7px] font-bold text-gray-500">Logo</div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="text-center font-bold text-black text-xs uppercase underline mb-2">FORMULIR PERTANDINGAN RANDORI</div>

                        <div class="text-xs font-bold text-black mb-2 flex justify-between items-center px-1">
                            <div>NOMOR RANDORI : <span class="font-normal uppercase underline"><?= htmlspecialchars($nama_kategori); ?></span></div>
                        </div>

                        <table class="tbl-print mb-2 font-bold text-[10px]" style="width: 100%;">
                            <tr>
                                <td class="py-1 text-black">Hari ke: <?= $hari_ke; ?></td>
                                <td colspan="2" class="py-1 text-black">Pelaksanaan: <?= htmlspecialchars($lokasi_tanggal); ?></td>
                                <td class="py-1 text-black">Court: <strong><?= $selected_court; ?></strong> (Partai #<?= $partai_urutan; ?>)</td>
                            </tr>
                            <tr>
                                <td colspan="2" class="py-1.5 text-black">Pita Merah : <span class="font-normal uppercase"><?= htmlspecialchars($merah_parsed['atlet']); ?></span></td>
                                <td colspan="2" class="py-1.5 text-black">Pita Putih : <span class="font-normal uppercase"><?= htmlspecialchars($putih_parsed['atlet']); ?></span></td>
                            </tr>
                            <tr>
                                <td colspan="2" class="py-1.5 text-black">Kontingen : <span class="font-normal uppercase"><?= htmlspecialchars($merah_parsed['kontingen'] !== '' ? $merah_parsed['kontingen'] : '-'); ?></span></td>
                                <td colspan="2" class="py-1.5 text-black">Kontingen : <span class="font-normal uppercase"><?= htmlspecialchars($putih_parsed['kontingen'] !== '' ? $putih_parsed['kontingen'] : '-'); ?></span></td>
                            </tr>
                        </table>

                        <table class="tbl-print mb-4 text-center font-bold text-[10px]">
                            <thead>
                                <tr>
                                    <th class="py-1.5 w-[25%] text-black">KEPUTUSAN WASIT</th>
                                    <th class="py-1.5 w-[15%] text-black">KETERANGAN</th>
                                    <th class="py-1.5 w-[10%] text-black">NILAI</th>
                                    <th class="py-1.5 w-[25%] text-black">KEPUTUSAN WASIT</th>
                                    <th class="py-1.5 w-[15%] text-black">KETERANGAN</th>
                                    <th class="py-1.5 w-[10%] text-black">NILAI</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr style="height: 65px;">
                                    <td class="text-center align-middle uppercase text-xs"><?= $skor_m > 0 ? 'SKOR OTOMATIS' : '' ?></td>
                                    <td class="text-center align-middle"><?= $skor_m > 0 ? 'Poin Masuk' : '' ?></td>
                                    <td class="text-center align-middle text-sm font-black"><?= $skor_m > 0 ? $skor_m : '' ?></td>
                                    <td class="text-center align-middle uppercase text-xs"><?= $skor_p > 0 ? 'SKOR OTOMATIS' : '' ?></td>
                                    <td class="text-center align-middle"><?= $skor_p > 0 ? 'Poin Masuk' : '' ?></td>
                                    <td class="text-center align-middle text-sm font-black"><?= $skor_p > 0 ? $skor_p : '' ?></td>
                                </tr>
                            </tbody>
                        </table>

                        <div class="text-[10px] font-bold text-black space-y-3 pb-2 mt-6">
                            <div class="grid grid-cols-3 gap-2 text-center">
                                <div class="flex flex-col items-center justify-end min-h-[70px]">
                                    <div class="mb-auto">Wasit Utama</div>
                                    <?php if (!empty($pengesahan['wasit'])): ?>
                                        <img src="https://api.qrserver.com/v1/create-qr-code/?size=50x50&data=<?= urlencode($pengesahan['wasit']) ?>" class="w-12 h-12 mt-2 mb-1">
                                        <span class="text-[8px] text-green-700 font-extrabold uppercase">✅ Disahkan Digital</span>
                                        <div class="underline uppercase mt-1 text-[11px]"><?= htmlspecialchars($pengesahan['wasit']) ?></div>
                                    <?php else: ?>
                                        <div class="mt-10">Nama: .......................................</div>
                                    <?php endif; ?>
                                </div>
                                <div class="flex flex-col items-center justify-end min-h-[70px]">
                                    <div class="mb-auto text-red-700">Official Kontingen (Merah)</div>
                                    <?php if (!empty($pengesahan['merah'])): ?>
                                        <img src="https://api.qrserver.com/v1/create-qr-code/?size=50x50&data=<?= urlencode($pengesahan['merah']) ?>" class="w-12 h-12 mt-2 mb-1">
                                        <span class="text-[8px] text-green-700 font-extrabold uppercase">✅ Disahkan Digital</span>
                                        <div class="underline uppercase mt-1 text-[11px]"><?= htmlspecialchars($pengesahan['merah']) ?></div>
                                    <?php else: ?>
                                        <div class="mt-10">Nama: .......................................</div>
                                    <?php endif; ?>
                                </div>
                                <div class="flex flex-col items-center justify-end min-h-[70px]">
                                    <div class="mb-auto text-red-700">Official Kontingen (Putih)</div>
                                    <?php if (!empty($pengesahan['putih'])): ?>
                                        <img src="https://api.qrserver.com/v1/create-qr-code/?size=50x50&data=<?= urlencode($pengesahan['putih']) ?>" class="w-12 h-12 mt-2 mb-1">
                                        <span class="text-[8px] text-green-700 font-extrabold uppercase">✅ Disahkan Digital</span>
                                        <div class="underline uppercase mt-1 text-[11px]"><?= htmlspecialchars($pengesahan['putih']) ?></div>
                                    <?php else: ?>
                                        <div class="mt-10">Nama: .......................................</div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

            <?php 
                    else:
                        $is_double_elim = (strpos($sistem_kategori, 'double eliminasi') !== false || strpos($sistem_kategori, 'gugur ganda') !== false);

                        $data_embu = null;
                        try {
                            $st_em = $pdo->prepare("SELECT * FROM hasil_embu WHERE peserta_id = ? ORDER BY id DESC LIMIT 1");
                            $st_em->execute([$peserta_id]);
                            $data_embu = $st_em->fetch(PDO::FETCH_ASSOC);
                        } catch (Exception $e) {}

                        // Denda disimpan per sudut pada penilaian_embu_disahkan,
                        // sedangkan teks pelanggaran disimpan pada embu_keterangan_denda.
                        $fallbackDenda = $data_embu ? (float)($data_embu['denda'] ?? 0) : 0.0;
                        $denda_merah_form = cfLoadEmbuDenda($pdo, (int)$selected_court, (int)$peserta_id, 'merah', $fallbackDenda);
                        $denda_putih_form = cfLoadEmbuDenda($pdo, (int)$selected_court, (int)$peserta_id, 'putih', $fallbackDenda);

                        if ($is_double_elim):
                            $merah_parsed = parseAtletKontingen($atlet_merah);
                            $putih_parsed = parseAtletKontingen($atlet_putih);
                            
                            // Nama hasil scan HP/laptop otomatis ditarik ke form cetak.
                            $pengesahan = cfLoadPengesahan($pdo, (int)$peserta_id);

                            $juri_merah_arr = [];
                            $juri_putih_arr = [];
                            if ($data_embu) {
                                if (!empty($data_embu['detail_juri_merah'])) {
                                    $juri_merah_arr = json_decode($data_embu['detail_juri_merah'], true) ?? [];
                                } elseif (!empty($data_embu['detail_juri'])) {
                                    $juri_merah_arr = json_decode($data_embu['detail_juri'], true) ?? [];
                                }
                                if (!empty($data_embu['detail_juri_putih'])) {
                                    $juri_putih_arr = json_decode($data_embu['detail_juri_putih'], true) ?? [];
                                }
                            }
            ?>
                <div class="print-sheet flex flex-col justify-between" style="height: 281mm;">
                    <div>
                        <div class="grid grid-cols-12 items-center mb-3">
                            <div class="col-span-2 flex items-center justify-start h-14">
                                <?php if (!empty($logo_penyelenggara) && file_exists($logo_penyelenggara)): ?>
                                    <img src="<?= htmlspecialchars($logo_penyelenggara); ?>" class="max-h-full max-w-[65px] object-contain">
                                <?php else: ?>
                                    <div class="border-[1.5px] border-black w-[55px] h-[55px] flex items-center justify-center text-[7px] font-bold text-gray-500">PERKEMI</div>
                                <?php endif; ?>
                            </div>
                            <div class="col-span-8 text-center leading-tight">
                                <div class="text-[10px] font-bold text-black uppercase"><?= htmlspecialchars($nama_kejuaraan); ?></div>
                                <div class="text-sm font-bold uppercase underline text-black mt-0.5">DAFTAR PENILAIAN WASIT</div>
                            </div>
                            <div class="col-span-2 flex items-center justify-end h-14">
                                <?php if (!empty($logo_kejuaraan) && file_exists($logo_kejuaraan)): ?>
                                    <img src="<?= htmlspecialchars($logo_kejuaraan); ?>" class="max-h-full max-w-[65px] object-contain">
                                <?php else: ?>
                                    <div class="border-[1.5px] border-black w-[55px] h-[55px] flex items-center justify-center text-[7px] font-bold text-gray-500">Logo</div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="text-center mb-1">
                            <span class="inline-block bg-red-600 text-white font-extrabold text-[10px] px-3 py-0.5 rounded uppercase">SUDUT MERAH (PITA MERAH)</span>
                        </div>
                        <table class="tbl-print mb-1 font-bold text-[9.5pt]">
                            <tr>
                                <td class="w-[12%] py-1 text-black">NOMOR :</td>
                                <td class="w-[50%] py-1 font-normal uppercase text-black" colspan="3"><?= htmlspecialchars($nama_kategori); ?></td>
                                <td class="w-[12%] py-1 text-black">BABAK :</td>
                                <td class="w-[26%] py-1 text-center font-normal uppercase text-black"><?= htmlspecialchars($keterangan_partai); ?></td>
                            </tr>
                            <tr>
                                <td class="py-1 text-black">NAMA :</td>
                                <td class="py-1 font-normal uppercase text-black" colspan="5"><?= htmlspecialchars($merah_parsed['atlet']); ?></td>
                            </tr>
                            <tr>
                                <td class="py-1 text-black">KONTINGEN :</td>
                                <td class="py-1 font-normal uppercase text-black" colspan="5"><?= htmlspecialchars($merah_parsed['kontingen']); ?> (Court <?= $selected_court; ?> - Partai #<?= $partai_urutan; ?>)</td>
                            </tr>
                        </table>

                        <table class="tbl-print mb-3 text-center font-bold text-[9.5pt]">
                            <thead>
                                <tr>
                                    <?php for($jw=1; $jw<=5; $jw++):
                                        $namaWj = trim((string)($cf_wasit_merah[$jw] ?? ''));
                                    ?>
                                        <th class="py-1 text-black w-[20%]">
                                            <div>NILAI WASIT <?= $jw ?></div>
                                            <div class="mt-0.5 text-[6.8pt] font-normal uppercase leading-tight"><?= htmlspecialchars($namaWj !== '' ? $namaWj : '-', ENT_QUOTES, 'UTF-8') ?></div>
                                        </th>
                                    <?php endfor; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <tr style="height: 28px;">
                                    <?php for($jw=1; $jw<=5; $jw++): 
                                        $jval = $juri_merah_arr[$jw-1] ?? null;
                                    ?>
                                        <td class="text-left px-1 text-[7.5pt] text-gray-600 font-normal align-top">
                                            Komposisi: <strong><?= $jval ? $jval['komposisi'] : '' ?></strong>
                                        </td>
                                    <?php endfor; ?>
                                </tr>
                                <tr style="height: 32px;">
                                    <?php for($jw=1; $jw<=5; $jw++): 
                                        $jval = $juri_merah_arr[$jw-1] ?? null;
                                    ?>
                                        <td class="text-left px-1 text-[7.5pt] text-gray-600 font-normal align-top">
                                            Teknik: <strong><?= $jval ? $jval['teknik'] : '' ?></strong>
                                        </td>
                                    <?php endfor; ?>
                                </tr>
                                <tr>
                                    <td colspan="2" class="text-left px-2 py-0.5 text-[9pt]">
                                        DENDA : <?= rtrim(rtrim(number_format((float)$denda_merah_form['denda'], 2, '.', ''), '0'), '.') ?>
                                    </td>
                                    <td colspan="3" class="text-right px-2 py-0.5 font-bold text-[9pt]">TOTAL NILAI : <?= $data_embu ? number_format($data_embu['total_nilai_merah'], 2) : '0.00' ?></td>
                                </tr>
                                <?php if (!empty($denda_merah_form['keterangan'])): ?>
                                <tr>
                                    <td colspan="5" class="text-left px-2 py-1 text-[8.5pt] font-normal">
                                        <strong>KETERANGAN DENDA :</strong>
                                        <?= nl2br(htmlspecialchars($denda_merah_form['keterangan'], ENT_QUOTES, 'UTF-8')) ?>
                                    </td>
                                </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>

                        <div class="text-center mb-1">
                            <span class="inline-block bg-gray-200 text-black border border-black font-extrabold text-[10px] px-3 py-0.5 rounded uppercase">SUDUT PUTIH (PITA PUTIH)</span>
                        </div>
                        <table class="tbl-print mb-1 font-bold text-[9.5pt]">
                            <tr>
                                <td class="w-[12%] py-1 text-black">NOMOR :</td>
                                <td class="w-[50%] py-1 font-normal uppercase text-black" colspan="3"><?= htmlspecialchars($nama_kategori); ?></td>
                                <td class="w-[12%] py-1 text-black">BABAK :</td>
                                <td class="w-[26%] py-1 text-center font-normal uppercase text-black"><?= htmlspecialchars($keterangan_partai); ?></td>
                            </tr>
                            <tr>
                                <td class="py-1 text-black">NAMA :</td>
                                <td class="py-1 font-normal uppercase text-black" colspan="5"><?= htmlspecialchars($putih_parsed['atlet']); ?></td>
                            </tr>
                            <tr>
                                <td class="py-1 text-black">KONTINGEN :</td>
                                <td class="py-1 font-normal uppercase text-black" colspan="5"><?= htmlspecialchars($putih_parsed['kontingen']); ?> (Court <?= $selected_court; ?> - Partai #<?= $partai_urutan; ?>)</td>
                            </tr>
                        </table>

                        <table class="tbl-print mb-2 text-center font-bold text-[9.5pt]">
                            <thead>
                                <tr>
                                    <?php for($jw=1; $jw<=5; $jw++):
                                        $namaWj = trim((string)($cf_wasit_putih[$jw] ?? ''));
                                    ?>
                                        <th class="py-1 text-black w-[20%]">
                                            <div>NILAI WASIT <?= $jw ?></div>
                                            <div class="mt-0.5 text-[6.8pt] font-normal uppercase leading-tight"><?= htmlspecialchars($namaWj !== '' ? $namaWj : '-', ENT_QUOTES, 'UTF-8') ?></div>
                                        </th>
                                    <?php endfor; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <tr style="height: 28px;">
                                    <?php for($jw=1; $jw<=5; $jw++): 
                                        $jval = $juri_putih_arr[$jw-1] ?? null;
                                    ?>
                                        <td class="text-left px-1 text-[7.5pt] text-gray-600 font-normal align-top">
                                            Komposisi: <strong><?= $jval ? $jval['komposisi'] : '' ?></strong>
                                        </td>
                                    <?php endfor; ?>
                                </tr>
                                <tr style="height: 32px;">
                                    <?php for($jw=1; $jw<=5; $jw++): 
                                        $jval = $juri_putih_arr[$jw-1] ?? null;
                                    ?>
                                        <td class="text-left px-1 text-[7.5pt] text-gray-600 font-normal align-top">
                                            Teknik: <strong><?= $jval ? $jval['teknik'] : '' ?></strong>
                                        </td>
                                    <?php endfor; ?>
                                </tr>
                                <tr>
                                    <td colspan="2" class="text-left px-2 py-0.5 text-[9pt]">
                                        DENDA : <?= rtrim(rtrim(number_format((float)$denda_putih_form['denda'], 2, '.', ''), '0'), '.') ?>
                                    </td>
                                    <td colspan="3" class="text-right px-2 py-0.5 font-bold text-[9pt]">TOTAL NILAI : <?= $data_embu ? number_format($data_embu['total_nilai_putih'], 2) : '0.00' ?></td>
                                </tr>
                                <?php if (!empty($denda_putih_form['keterangan'])): ?>
                                <tr>
                                    <td colspan="5" class="text-left px-2 py-1 text-[8.5pt] font-normal">
                                        <strong>KETERANGAN DENDA :</strong>
                                        <?= nl2br(htmlspecialchars($denda_putih_form['keterangan'], ENT_QUOTES, 'UTF-8')) ?>
                                    </td>
                                </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>

                        <div class="text-[10px] font-bold text-black space-y-3 pb-2 mt-2">
                            <div class="grid grid-cols-3 gap-2 text-center">
                                <div class="flex flex-col items-center justify-end min-h-[70px]">
                                    <div class="mb-auto">Wasit Utama</div>
                                    <?php if (!empty($pengesahan['wasit'])): ?>
                                        <img src="https://api.qrserver.com/v1/create-qr-code/?size=50x50&data=<?= urlencode($pengesahan['wasit']) ?>" class="w-12 h-12 mt-1 mb-0.5">
                                        <span class="text-[7.5px] text-green-700 font-extrabold uppercase">✅ Disahkan Digital</span>
                                        <div class="underline uppercase mt-0.5 text-[10px]"><?= htmlspecialchars($pengesahan['wasit']) ?></div>
                                    <?php else: ?>
                                        <div class="mt-10">Nama: .......................................</div>
                                    <?php endif; ?>
                                </div>
                                <div class="flex flex-col items-center justify-end min-h-[70px]">
                                    <div class="mb-auto text-red-700">Official Kontingen (Merah)</div>
                                    <?php if (!empty($pengesahan['merah'])): ?>
                                        <img src="https://api.qrserver.com/v1/create-qr-code/?size=50x50&data=<?= urlencode($pengesahan['merah']) ?>" class="w-12 h-12 mt-1 mb-0.5">
                                        <span class="text-[7.5px] text-green-700 font-extrabold uppercase">✅ Disahkan Digital</span>
                                        <div class="underline uppercase mt-0.5 text-[10px]"><?= htmlspecialchars($pengesahan['merah']) ?></div>
                                    <?php else: ?>
                                        <div class="mt-10">Nama: .......................................</div>
                                    <?php endif; ?>
                                </div>
                                <div class="flex flex-col items-center justify-end min-h-[70px]">
                                    <div class="mb-auto text-red-700">Official Kontingen (Putih)</div>
                                    <?php if (!empty($pengesahan['putih'])): ?>
                                        <img src="https://api.qrserver.com/v1/create-qr-code/?size=50x50&data=<?= urlencode($pengesahan['putih']) ?>" class="w-12 h-12 mt-1 mb-0.5">
                                        <span class="text-[7.5px] text-green-700 font-extrabold uppercase">✅ Disahkan Digital</span>
                                        <div class="underline uppercase mt-0.5 text-[10px]"><?= htmlspecialchars($pengesahan['putih']) ?></div>
                                    <?php else: ?>
                                        <div class="mt-10">Nama: .......................................</div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

            <?php 
                        else:
                            $is_tandoku = (strpos(strtolower($nama_kategori), 'tandoku') !== false || strpos(strtolower($nama_kategori), 'solo') !== false || strpos(strtolower($nama_kategori), 'perorangan') !== false);
                            $is_berpasangan = (!$is_tandoku && (strpos(strtolower($nama_kategori), 'berpasangan') !== false || strpos(strtolower($nama_kategori), 'pairs') !== false));
                            $is_beregu = (strpos(strtolower($nama_kategori), 'beregu') !== false || strpos(strtolower($nama_kategori), 'team') !== false || strpos(strtolower($nama_kategori), 'group') !== false);

                            // V3 CETAK EMBU 2X/POOL:
                            // Satu lembar = satu peserta + satu wasit penilai.
                            // Tidak ada konsep sudut merah/putih pada form ini.
                            $participants = [];
                            if ($atlet_merah !== '-' && $atlet_merah !== '') {
                                $participants[] = ['val'=>$atlet_merah, 'corner'=>'merah'];
                            }
                            if ($atlet_putih !== '-' && $atlet_putih !== '') {
                                $participants[] = ['val'=>$atlet_putih, 'corner'=>'putih'];
                            }
                            if (empty($participants)) {
                                $participants[] = ['val'=>'BELUM ADA ATLET', 'corner'=>'merah'];
                            }

                            foreach ($participants as $participant):
                                $participant_str = $participant['val'];
                                $corner_type = strtolower((string)$participant['corner']);
                                $cf_wasit_corner = ($corner_type === 'putih') ? $cf_wasit_putih : $cf_wasit_merah;
                                // V5: cetak otomatis seluruh wasit aktif pada Court.
                                // Satu peserta akan menghasilkan N lembar, N = jumlah juri aktif.
                                $active_judges_for_form = cfActiveJudges($cf_wasit_corner, $cf_jumlah_juri_embu);

                                $denda_corner_form = ($corner_type === 'putih')
                                    ? $denda_putih_form
                                    : $denda_merah_form;

                                $nama_kontingen = '-';
                                $list_atlet = [];
                                $komposisi = ['', '', '', '', '', ''];
                                $babak = $keterangan_partai;

                                $parsed = parseAtletKontingen($participant_str);
                                $search_atlet = trim($parsed['atlet']);
                                $search_kontingen = trim($parsed['kontingen']);
                                if ($search_kontingen === '') { $search_kontingen = $search_atlet; }

                                try {
                                    $stmt_pbn = $pdo->prepare("
                                        SELECT pbn.* FROM pemetaan_by_name pbn
                                        LEFT JOIN kontingen k ON k.id = pbn.kontingen_id
                                        WHERE (LOWER(TRIM(pbn.kategori_tanding)) = LOWER(TRIM(?)))
                                          AND (UPPER(k.nama_kontingen) = UPPER(?) OR UPPER(k.nama_kontingen) LIKE CONCAT('%', UPPER(?), '%'))
                                        LIMIT 1
                                    ");
                                    $stmt_pbn->execute([$nama_kategori, $search_kontingen, $search_kontingen]);
                                    $found_pbn = $stmt_pbn->fetch(PDO::FETCH_ASSOC);
                                    if ($found_pbn) {
                                        for ($w = 1; $w <= 6; $w++) {
                                            $komposisi[$w-1] = $found_pbn["komposisi_$w"] ?? $found_pbn["waza_$w"] ?? $found_pbn["teknik_$w"] ?? '';
                                        }
                                    }
                                } catch (Exception $e) {}

                                try {
                                    $stmt_get_atlet = $pdo->prepare("
                                        SELECT a.{$col_nama_atlet}, k.nama_kontingen FROM pendaftaran_atlet p
                                        JOIN atlet a ON p.atlet_id = a.id
                                        JOIN kontingen k ON a.kontingen_id = k.id
                                        WHERE (LOWER(TRIM(p.nama_kategori)) = LOWER(TRIM(?)))
                                          AND (UPPER(k.nama_kontingen) = UPPER(?) OR UPPER(k.nama_kontingen) LIKE CONCAT('%', UPPER(?), '%'))
                                        ORDER BY a.{$col_nama_atlet} ASC
                                    ");
                                    $stmt_get_atlet->execute([$nama_kategori, $search_kontingen, $search_kontingen]);
                                    $atlet_rows = $stmt_get_atlet->fetchAll(PDO::FETCH_ASSOC);

                                    if (!empty($atlet_rows)) {
                                        $nama_kontingen = strtoupper($atlet_rows[0]['nama_kontingen']);
                                        if ($is_beregu) {
                                            foreach (array_slice($atlet_rows, 0, 6) as $ar) { $list_atlet[] = strtoupper($ar[$col_nama_atlet]); }
                                        } else {
                                            foreach ($atlet_rows as $ar) {
                                                $nama_upper = strtoupper($ar[$col_nama_atlet]);
                                                if (strpos(strtoupper($search_atlet), $nama_upper) !== false || count($atlet_rows) <= ($is_berpasangan ? 2 : 1)) {
                                                    $list_atlet[] = $nama_upper;
                                                }
                                            }
                                            if (empty($list_atlet)) {
                                                foreach (array_slice($atlet_rows, 0, ($is_berpasangan ? 2 : 1)) as $ar) {
                                                    $list_atlet[] = strtoupper($ar[$col_nama_atlet]);
                                                }
                                            }
                                        }
                                    } else {
                                        $nama_kontingen = strtoupper($search_kontingen !== $search_atlet ? $search_kontingen : '-');
                                        $list_atlet[] = strtoupper($search_atlet);
                                    }
                                } catch (Exception $e) {
                                    $nama_kontingen = strtoupper($search_kontingen !== $search_atlet ? $search_kontingen : '-');
                                    $list_atlet[] = strtoupper($search_atlet);
                                }

                                if (empty($list_atlet)) { $list_atlet[] = strtoupper($search_atlet); }
                                $name_slots = ['', '', '', '', '', ''];
                                for ($s = 0; $s < min(count($list_atlet), 6); $s++) { $name_slots[$s] = $list_atlet[$s]; }
            ?>
                            <?php foreach ($active_judges_for_form as $judge_sheet):
                                $selected_judge_pos = (int)($judge_sheet['posisi'] ?? 1);
                                $selected_judge_name = trim((string)($judge_sheet['nama'] ?? ''));
                            ?>
                <div class="print-sheet">
                    <div class="grid grid-cols-12 items-center mb-3">
                        <div class="col-span-2 flex items-center justify-start h-14">
                            <?php if (!empty($logo_penyelenggara) && file_exists($logo_penyelenggara)): ?>
                                <img src="<?= htmlspecialchars($logo_penyelenggara); ?>" class="max-h-full max-w-[65px] object-contain">
                            <?php else: ?>
                                <div class="border-[1.5px] border-black w-[55px] h-[55px] flex items-center justify-center text-[7px] font-bold text-gray-500">Logo</div>
                            <?php endif; ?>
                        </div>
                        <div class="col-span-8 text-center leading-tight">
                            <div class="text-[11px] font-bold uppercase text-black"><?= htmlspecialchars($nama_kejuaraan); ?></div>
                            <div class="text-sm font-bold uppercase underline mt-1 text-black">DAFTAR PENILAIAN WASIT</div>
                            <div class="text-[9px] font-bold uppercase mt-0.5 text-black">
                                Lembar Juri <?= (int)$selected_judge_pos ?> dari <?= (int)$cf_jumlah_juri_embu ?>
                            </div>
                        </div>
                        <div class="col-span-2 flex items-center justify-end h-14">
                            <?php if (!empty($logo_kejuaraan) && file_exists($logo_kejuaraan)): ?>
                                <img src="<?= htmlspecialchars($logo_kejuaraan); ?>" class="max-h-full max-w-[65px] object-contain">
                            <?php else: ?>
                                <div class="border-[1.5px] border-black w-[55px] h-[55px] flex items-center justify-center text-[7px] font-bold text-gray-500">Logo</div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <table class="tbl-print mb-1 font-bold w-full">
                        <tr>
                            <td class="w-[12%] py-1.5 text-black">NOMOR :</td>
                            <td class="w-[50%] py-1.5 font-normal uppercase text-black" colspan="4"><?= htmlspecialchars($nama_kategori); ?></td>
                            <td class="w-[12%] py-1.5 text-black">BABAK :</td>
                            <td class="w-[26%] py-1.5 text-center font-normal uppercase text-black"><?= htmlspecialchars($babak); ?></td>
                        </tr>
                        <tr>
                            <td rowspan="3" class="align-top py-1.5 text-black">NAMA :</td>
                            <td class="px-1 text-[10.5px] font-normal text-black" colspan="2"><?= htmlspecialchars($name_slots[0]); ?></td>
                            <td class="text-center text-black"><?= !empty($name_slots[1]) ? '+' : ''; ?></td>
                            <td class="px-1 text-[10.5px] font-normal text-black" colspan="3"><?= htmlspecialchars($name_slots[1]); ?></td>
                        </tr>
                        <tr>
                            <td class="px-1 text-[10.5px] font-normal text-black" colspan="2"><?= htmlspecialchars($name_slots[2]); ?></td>
                            <td class="text-center text-black"><?= !empty($name_slots[3]) ? '+' : ''; ?></td>
                            <td class="px-1 text-[10.5px] font-normal text-black" colspan="3"><?= htmlspecialchars($name_slots[3]); ?></td>
                        </tr>
                        <tr>
                            <td class="px-1 text-[10.5px] font-normal text-black" colspan="2"><?= htmlspecialchars($name_slots[4]); ?></td>
                            <td class="text-center text-black"><?= !empty($name_slots[5]) ? '+' : ''; ?></td>
                            <td class="px-1 text-[10.5px] font-normal text-black" colspan="3"><?= htmlspecialchars($name_slots[5]); ?></td>
                        </tr>
                        <tr>
                            <td class="py-1.5 text-black">KONTINGEN :</td>
                            <td colspan="6" class="py-1.5 font-normal uppercase text-black"><?= htmlspecialchars($nama_kontingen); ?> (Court <?= $selected_court; ?> - Partai #<?= $partai_urutan; ?>)</td>
                        </tr>
                    </table>

                    <table class="tbl-print mb-2 text-center font-bold">
                        <tr><td class="w-[12%] py-1 text-black">No. Urut</td><td class="w-[88%] py-1 text-black">Urutan Komposisi</td></tr>
                        <?php for($k=1; $k<=6; $k++): ?>
                        <tr>
                            <td class="py-1 text-black"><?= $k; ?></td>
                            <td class="py-1 text-left px-3 font-normal uppercase italic text-[10px] text-black"><?= htmlspecialchars($komposisi[$k-1] ?? ''); ?></td>
                        </tr>
                        <?php endfor; ?>
                    </table>

                    <!-- V3: tabel referensi Mutu Teknis 60 + Ekspresi 40.
                         Kolom Standard dan Nilai Wasit dibuat sama besar. -->
                    <table class="tbl-print">
                        <thead>
                            <tr>
                                <th colspan="4" class="py-1"></th>
                                <th class="text-center font-bold py-1 text-black w-[11%]">Standard</th>
                                <th class="text-center font-bold py-1 text-black w-[11%]">Nilai Wasit</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td class="text-vertical font-bold text-black w-[9%]" rowspan="6">Mutu Teknis (60)</td>
                                <td class="align-top py-2 text-black w-[52%]" rowspan="6">
                                    <strong>GOHO / JUHO</strong><br><br>
                                    <span class="font-normal">
                                        Goho: Serangan Waza, Pembalasan Waza, Serangan Balik, Atemi, No Go Yosho, dll.<br><br>
                                        Juho: Shuho, Nuki Waza, Gyaku Waza, Nage Waza, Katame Waza, beragam prinsip, dll.<br><br>
                                        Pergerakan Tubuh dan Kaki<br><br>
                                        Menilai inti setiap teknik yang dimainkan untuk memeriksa apakah sesuai dengan ketentuan atau prinsip pengajaran teknik.
                                    </span>
                                </td>
                                <td class="text-center font-bold text-black w-[8%]" rowspan="6">60<br><span class="font-normal text-[8pt]">Masing-masing 10</span></td>
                                <td class="text-center font-bold py-1.5 text-black w-[9%]">1</td>
                                <td class="text-center font-bold text-black">8</td>
                                <td class="text-center font-bold text-black">&nbsp;</td>
                            </tr>
                            <?php for($i=2; $i<=6; $i++): ?>
                            <tr>
                                <td class="text-center font-bold py-1.5 text-black"><?= $i; ?></td>
                                <td class="text-center font-bold text-black">8</td>
                                <td class="text-center font-bold text-black">&nbsp;</td>
                            </tr>
                            <?php endfor; ?>
                            <tr class="font-bold">
                                <td colspan="4" class="text-right pr-4 py-1 text-black">Sub Total-1</td>
                                <td class="text-center text-black">48</td>
                                <td></td>
                            </tr>

                            <tr>
                                <td class="text-vertical font-bold text-black" rowspan="4">Ekspresi (40)</td>
                                <td class="align-middle py-1 text-black">Rangkaian, Irama, Harmoni, dll</td>
                                <td class="text-center font-bold text-black" rowspan="4">40</td>
                                <td class="text-center font-bold text-black">1</td>
                                <td class="text-center font-bold text-black">8</td>
                                <td class="text-center font-bold text-black">&nbsp;</td>
                            </tr>
                            <tr><td class="align-middle py-1 text-black">Tai gamae, Kuda-kuda, Keindahan</td><td class="text-center font-bold text-black">2</td><td class="text-center font-bold text-black">8</td><td></td></tr>
                            <tr><td class="align-middle py-1 text-black">Energi, kiai, keterampilan</td><td class="text-center font-bold text-black">3</td><td class="text-center font-bold text-black">8</td><td></td></tr>
                            <tr><td class="align-middle py-1 text-black">Nafas, pandangan mata, zanshin</td><td class="text-center font-bold text-black">4</td><td class="text-center font-bold text-black">8</td><td></td></tr>
                            <tr class="font-bold">
                                <td colspan="4" class="text-right pr-4 py-1 text-black">Sub Total-2</td>
                                <td class="text-center text-black">32</td>
                                <td></td>
                            </tr>

                            <tr class="font-bold">
                                <td colspan="4" class="text-right pr-4 text-base py-1.5 text-black">
                                    Total (Denda: <?= rtrim(rtrim(number_format((float)$denda_corner_form['denda'], 2, '.', ''), '0'), '.') ?>)
                                </td>
                                <td class="text-center text-base py-1.5 text-black">80</td>
                                <td class="text-center text-base py-1.5 text-black">&nbsp;</td>
                            </tr>
                        </tbody>
                    </table>

                    <?php if (!empty($denda_corner_form['keterangan'])): ?>
                    <div class="mt-2 text-[9pt] text-black">
                        <strong>KETERANGAN DENDA :</strong>
                        <?= nl2br(htmlspecialchars($denda_corner_form['keterangan'], ENT_QUOTES, 'UTF-8')) ?>
                    </div>
                    <?php endif; ?>

                    <div class="mt-5 grid grid-cols-2 gap-5 text-[10px] text-black">
                        <div>
                            <div class="font-bold mb-2">Catatan Wasit :</div>
                            <div>1. ....................................................................................</div>
                            <div class="mt-2">2. ....................................................................................</div>
                        </div>
                        <div class="flex flex-col justify-end">
                            <div class="font-bold mb-6 text-center">WASIT PENILAI</div>
                            <div class="text-center">
                                Nama:
                                <span class="inline-block min-w-[220px] border-b border-black uppercase px-1">
                                    <?= htmlspecialchars($selected_judge_name, ENT_QUOTES, 'UTF-8') ?>
                                </span>
                            </div>
                            <div class="text-center mt-4">
                                Tingkat:
                                <span class="inline-block min-w-[190px] border-b border-black">&nbsp;</span>
                            </div>
                            <div class="text-center mt-4 font-bold">
                                Penugasan:
                                <span class="inline-block min-w-[150px] border-b border-black px-2">
                                    Juri <?= (int)$selected_judge_pos ?>
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
                            <?php endforeach; // active judges ?>
            <?php
                            endforeach; // participants
                        endif; 
                    endif; 
                endforeach; 
            endif; 
            ?>
            </div>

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
        if(menuBtn) menuBtn.addEventListener('click', toggleSidebar);
        if(backdrop) backdrop.addEventListener('click', toggleSidebar);
    </script>
</body>
</html>