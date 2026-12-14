<?php
// urutanmain_official.php
// Portal publik/read-only untuk Manager Official memantau urutan main per Court.
// TIDAK memakai login/password dan TIDAK melakukan INSERT/UPDATE/DELETE.
// PANTAU JADWAL V4 + STATUS SYNC V5 + G15 STATUS V6 + BEREGU DETAIL V7: AJAX ringan; status DONE selalu dipertahankan sebagai SELESAI.

require_once __DIR__ . '/config.php';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

$system_errors = [];

function courtCodeOfficial(int $id): string {
    return chr(64 + max(1, min(26, $id)));
}

function getNamaAtletOfficial($teks): string {
    return trim((string)($teks ?? ''));
}

// ============================================================================
// BEREGU DETAIL V7 (READ ONLY)
// Menampilkan daftar anggota regu berdasarkan kategori + kontingen.
// Sumber sama dengan data peserta: pemetaan_by_name -> atlet -> kontingen.
// ============================================================================
function officialNormKey(string $value): string {
    $value = preg_replace('/\s+/u', ' ', trim($value));
    return function_exists('mb_strtoupper')
        ? mb_strtoupper((string)$value, 'UTF-8')
        : strtoupper((string)$value);
}

function isBereguCategoryOfficial(string $namaKategori): bool {
    $k = function_exists('mb_strtolower')
        ? mb_strtolower(trim($namaKategori), 'UTF-8')
        : strtolower(trim($namaKategori));
    return strpos($k, 'beregu') !== false || strpos($k, 'team') !== false || strpos($k, 'group') !== false;
}

function officialBereguDetailKey(string $kategori, string $kontingen): string {
    return officialNormKey($kategori) . '||' . officialNormKey($kontingen);
}

function loadBereguMemberMapOfficial(PDO $pdo, array $rows): array {
    $kategoriMap = [];
    foreach ($rows as $row) {
        $kategori = trim((string)($row['nama_kategori'] ?? ''));
        if ($kategori === '' || !isBereguCategoryOfficial($kategori)) continue;
        $kategoriMap[officialNormKey($kategori)] = $kategori;
    }
    if (!$kategoriMap) return [];

    $out = [];
    try {
        // Query per kategori sengaja sederhana dan read-only. Jumlah kelas beregu pada satu Court kecil,
        // sehingga lebih kompatibel dengan instalasi MySQL lama daripada membangun dynamic IN yang kompleks.
        $st = $pdo->prepare("SELECT DISTINCT a.nama_lengkap, k.nama_kontingen
                              FROM pemetaan_by_name pbn
                              INNER JOIN atlet a ON a.id = pbn.atlet_id
                              INNER JOIN kontingen k ON k.id = a.kontingen_id
                              WHERE LOWER(TRIM(pbn.kategori_tanding)) = LOWER(TRIM(?))
                              ORDER BY k.nama_kontingen ASC, a.nama_lengkap ASC");

        foreach ($kategoriMap as $kategori) {
            $st->execute([$kategori]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $nama = trim((string)($r['nama_lengkap'] ?? ''));
                $kontingen = trim((string)($r['nama_kontingen'] ?? ''));
                if ($nama === '' || $kontingen === '') continue;
                $key = officialBereguDetailKey($kategori, $kontingen);
                if (!isset($out[$key])) $out[$key] = [];
                if (!in_array($nama, $out[$key], true)) $out[$key][] = $nama;
            }
        }
    } catch (Throwable $e) {
        // Detail anggota bersifat tambahan; kegagalan query tidak boleh menggagalkan portal Official.
        return [];
    }
    return $out;
}

function officialBereguDetailHtml(string $kategori, string $kontingen, array $detailMap): string {
    $kontingen = trim($kontingen);
    if ($kontingen === '' || $kontingen === '-' || !isBereguCategoryOfficial($kategori)) return '';
    $key = officialBereguDetailKey($kategori, $kontingen);
    $names = $detailMap[$key] ?? [];
    if (!$names) return '';

    $html = '<details class="mt-1.5 group">';
    $html .= '<summary class="inline-flex cursor-pointer list-none items-center gap-1 rounded-md border border-emerald-500/30 bg-emerald-500/10 px-2 py-1 text-[9px] font-black uppercase tracking-wide text-emerald-300 hover:bg-emerald-500/20">👥 Detail Atlet</summary>';
    $html .= '<div class="mt-1.5 max-w-sm rounded-lg border border-slate-700 bg-slate-950/80 p-2 shadow-lg">';
    $html .= '<div class="mb-1.5 text-[9px] font-black uppercase tracking-widest text-emerald-300">Anggota Regu · '.htmlspecialchars($kontingen, ENT_QUOTES, 'UTF-8').'</div>';
    $html .= '<ol class="list-decimal space-y-1 pl-4 text-[10px] text-slate-200">';
    foreach ($names as $name) {
        $html .= '<li>'.htmlspecialchars((string)$name, ENT_QUOTES, 'UTF-8').'</li>';
    }
    $html .= '</ol></div></details>';
    return $html;
}

function isByeMatchOfficial($atlet_merah, $atlet_putih, $jenis_lomba = '', $nama_kategori = ''): bool {
    $m = strtoupper(trim((string)$atlet_merah));
    $p = strtoupper(trim((string)$atlet_putih));
    $jenis = strtolower(trim((string)$jenis_lomba));
    $kategori = strtolower(trim((string)$nama_kategori));

    // BYE eksplisit selalu dilewati.
    if (strpos($m, 'BYE') !== false || strpos($p, 'BYE') !== false) {
        return true;
    }

    // Untuk Embu/Tandoku, sisi putih kosong bukan otomatis BYE.
    $is_embu = (strpos($jenis, 'embu') !== false || strpos($kategori, 'embu') !== false);
    if ($is_embu) {
        return ($m === '' || $m === '-');
    }

    // Randori/head-to-head memerlukan dua sisi.
    return ($m === '' || $m === '-' || $p === '' || $p === '-');
}


// Official tidak menampilkan partai BYE sama sekali.
// Cek juga kolom kontingen karena pada sebagian hasil drawing label BYE dapat tersimpan di sana.
function isByeRowOfficial(array $row): bool {
    if (isByeMatchOfficial(
        $row['atlet_merah'] ?? '',
        $row['atlet_putih'] ?? '',
        $row['jenis_lomba'] ?? '',
        $row['nama_kategori'] ?? ''
    )) {
        return true;
    }

    $km = strtoupper(trim((string)($row['kontingen_merah'] ?? '')));
    $kp = strtoupper(trim((string)($row['kontingen_putih'] ?? '')));
    return strpos($km, 'BYE') !== false || strpos($kp, 'BYE') !== false;
}


// ============================================================================
// G-15 STATUS V6 (READ ONLY)
// G-15 hanya dimainkan bila pihak Loser Bracket (PUTIH) menang G-14.
// Sisi MERAH G-14 adalah Juara Winner Bracket. Bila MERAH menang, final selesai
// di G-14 dan G-15 ditampilkan sebagai TIDAK PERLU MAIN.
// ============================================================================
function buildG15NotRequiredMapOfficial(PDO $pdo, array $rows): array {
    $kelas=[]; $jenis=[];
    foreach ($rows as $r) {
        $kid=(int)($r['master_kelas_id']??0);
        if ($kid<=0) continue;
        $jenis[$kid]=strtolower(trim((string)($r['jenis_lomba']??'')));
        if (preg_match('/\\bG-?\\s*15\\b/i',(string)($r['keterangan_partai']??''))) $kelas[$kid]=true;
    }
    $out=[];
    foreach (array_keys($kelas) as $kid) {
        $g14Id=0;
        try {
            $st=$pdo->prepare("SELECT id,keterangan_partai FROM rundown_detail WHERE master_kelas_id=? ORDER BY id ASC");
            $st->execute([$kid]);
            while ($r=$st->fetch(PDO::FETCH_ASSOC)) {
                if (preg_match('/\\bG-?\\s*14\\b/i',(string)($r['keterangan_partai']??''))) { $g14Id=(int)$r['id']; break; }
            }
        } catch (Throwable $e) {}
        if ($g14Id<=0) continue;

        $winner='';
        try {
            $st=$pdo->prepare("SELECT pemenang FROM hasil_embu WHERE peserta_id=? ORDER BY id DESC LIMIT 1");
            $st->execute([$g14Id]);
            $w=strtolower(trim((string)$st->fetchColumn()));
            if ($w==='merah'||$w==='putih') $winner=$w;
        } catch (Throwable $e) {}

        if ($winner==='') {
            try {
                $st=$pdo->prepare("SELECT skor_merah,skor_putih FROM log_skor_bagan WHERE kelas_id=? AND match_id='G-14' LIMIT 1");
                $st->execute([$kid]);
                if ($sc=$st->fetch(PDO::FETCH_ASSOC)) {
                    $m=(float)($sc['skor_merah']??0); $p=(float)($sc['skor_putih']??0);
                    if ($m!==$p) $winner=($m>$p)?'merah':'putih';
                }
            } catch (Throwable $e) {}
        }

        $isRandori=(strpos((string)($jenis[$kid]??''),'randori')!==false);
        if ($winner==='' && $isRandori) {
            try {
                $st=$pdo->prepare("SELECT skor_merah,skor_putih,status FROM hasil_drawing WHERE kelas_id=? ORDER BY id ASC LIMIT 1 OFFSET 13");
                $st->execute([$kid]);
                if ($sc=$st->fetch(PDO::FETCH_ASSOC)) {
                    $m=(float)($sc['skor_merah']??0); $p=(float)($sc['skor_putih']??0);
                    $status=strtolower(trim((string)($sc['status']??'')));
                    if (($status==='selesai'||$m!=0.0||$p!=0.0) && $m!==$p) $winner=($m>$p)?'merah':'putih';
                }
            } catch (Throwable $e) {}
        }
        if ($winner==='merah') $out[$kid]=true;
    }
    return $out;
}

// Jumlah Court mengikuti konfigurasi aktif.
$jumlah_court = 4;
try {
    $stmtCourt = $pdo->query("SELECT jumlah_court FROM config_jadwal WHERE id = 1 LIMIT 1");
    $jumlah_court = max(1, (int)($stmtCourt->fetchColumn() ?: 4));
} catch (Throwable $e) {
    $system_errors[] = 'Konfigurasi Court tidak dapat dibaca.';
}

// Court dipilih lewat URL dan selalu dibatasi sesuai jumlah Court aktif.
$court_id_terpilih = isset($_GET['court']) ? (int)$_GET['court'] : 1;
if ($court_id_terpilih < 1) $court_id_terpilih = 1;
if ($court_id_terpilih > $jumlah_court) $court_id_terpilih = $jumlah_court;
$court_code = courtCodeOfficial($court_id_terpilih);

// ============================================================================
// ISHOMA / ISTIRAHAT - TAMPILAN OFFICIAL (READ ONLY)
// Tidak mengubah rundown_detail / jadwal_pertandingan. Hanya menyisipkan baris visual
// pada urutan main agar Manager/Official mengetahui jeda resmi pertandingan.
// ============================================================================
$ishoma_mulai = '12:00';
$ishoma_selesai = '13:00';
$ishoma_label = 'ISHOMA / ISTIRAHAT';

// ============================================================================
// PANTAU JADWAL OFFICIAL V4 - HANYA HARI TERAKHIR YANG SUDAH DI-GENERATE
// ---------------------------------------------------------------------------
// Generate Awal memang membentuk seluruh rundown Hari 1..N untuk kebutuhan mesin,
// tetapi Official hanya boleh melihat hari yang sudah benar-benar dipublikasikan:
//   Generate Awal berhasil  -> Hari 1
//   Generate Hari 2 berhasil -> Hari 2
//   Generate Hari 3 berhasil -> Hari 3
// Nilai disimpan oleh manajemen_jadwal.php pada pengaturan_sistem.
// Halaman ini tetap 100% READ ONLY.
// ============================================================================
$official_published_day = 1;
try {
    $stPublished = $pdo->prepare("SELECT setting_value FROM pengaturan_sistem WHERE setting_key='official_generated_day' LIMIT 1");
    $stPublished->execute();
    $publishedRaw = $stPublished->fetchColumn();
    if ($publishedRaw !== false && (int)$publishedRaw > 0) {
        $official_published_day = max(1, (int)$publishedRaw);
    }
} catch (Throwable $e) {
    // Instalasi lama / sebelum patch: aman default ke Hari 1.
    $official_published_day = 1;
}

// Opsi visual lama tetap boleh dipakai, tetapi HARI tidak lagi boleh dioverride manual.
$official_display = [
    'managed' => true,
    'active_day' => $official_published_day,
    'preview_day' => 0,
    'preview_enabled' => false,
    'hide_done' => false,
    'max_queue' => 0,
];
try {
    $stDisp = $pdo->prepare("SELECT hide_selesai,max_antrian FROM official_schedule_display WHERE court_id=? LIMIT 1");
    $stDisp->execute([$court_id_terpilih]);
    if ($dDisp = $stDisp->fetch(PDO::FETCH_ASSOC)) {
        $official_display['hide_done'] = !empty($dDisp['hide_selesai']);
        $official_display['max_queue'] = max(0,(int)($dDisp['max_antrian'] ?? 0));
    }
} catch (Throwable $e) {
    // Tabel opsional tidak tersedia: tampilkan seluruh jadwal Hari resmi.
}

$penugasan_paniteras = [];
$penugasan_aktif = null;

try {
    // READ ONLY: tidak membuat assignment baru dan tidak menyentuh session_matras.
    $stmt = $pdo->prepare("SELECT rd.id, rd.court, rd.hari, rd.urutan, rd.master_kelas_id,
                                 COALESCE(mk.nama_kategori, '') AS nama_kategori,
                                 COALESCE(mk.jenis_lomba, '') AS jenis_lomba,
                                 rd.keterangan_partai, rd.atlet_merah, rd.atlet_putih,
                                 rd.kontingen_merah, rd.kontingen_putih,
                                 COALESCE(rd.durasi_menit, 2) AS durasi_menit,
                                 rd.waktu_mulai_rencana, rd.waktu_selesai_rencana,
                                 COALESCE(ps.status,'queued') AS assignment_status
                          FROM rundown_detail rd
                          LEFT JOIN master_kelas mk ON mk.id = rd.master_kelas_id
                          LEFT JOIN panitera_assignment_state ps
                            ON ps.court_id = rd.court AND ps.rundown_id = rd.id
                          WHERE rd.court = ? AND rd.hari = ?
                          ORDER BY rd.urutan ASC, rd.id ASC");
    $stmt->execute([$court_id_terpilih, $official_published_day]);
    $penugasan_paniteras = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    // Fallback tetap READ ONLY jika tabel panitera_assignment_state belum tersedia.
    try {
        $stmt = $pdo->prepare("SELECT rd.id, rd.court, rd.hari, rd.urutan, rd.master_kelas_id,
                                     COALESCE(mk.nama_kategori, '') AS nama_kategori,
                                     COALESCE(mk.jenis_lomba, '') AS jenis_lomba,
                                     rd.keterangan_partai, rd.atlet_merah, rd.atlet_putih,
                                     rd.kontingen_merah, rd.kontingen_putih,
                                     COALESCE(rd.durasi_menit, 2) AS durasi_menit,
                                     rd.waktu_mulai_rencana, rd.waktu_selesai_rencana,
                                     'queued' AS assignment_status
                              FROM rundown_detail rd
                              LEFT JOIN master_kelas mk ON mk.id = rd.master_kelas_id
                              WHERE rd.court = ? AND rd.hari = ?
                              ORDER BY rd.urutan ASC, rd.id ASC");
        $stmt->execute([$court_id_terpilih, $official_published_day]);
        $penugasan_paniteras = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $fallbackError) {
        $system_errors[] = 'Jadwal Court tidak dapat dibaca.';
        $penugasan_paniteras = [];
    }
}

// Preload anggota regu hanya untuk kelas beregu yang tampil pada Court/Hari ini.
$official_beregu_details = loadBereguMemberMapOfficial($pdo, $penugasan_paniteras);

$g15_not_required_map = buildG15NotRequiredMapOfficial($pdo, $penugasan_paniteras);

$penugasan_bertanding = null;
$penugasan_berikutnya = null;
$pending_ke = 0;

// Final logic:
// pending pertama yang bukan DONE/SKIPPED = BERTANDING
// pending kedua = BERIKUTNYA
// sisanya = MENUNGGU
foreach ($penugasan_paniteras as $row) {
    if (!empty($official_display['managed']) && (int)$official_display['active_day'] > 0
        && (int)($row['hari'] ?? 1) !== (int)$official_display['active_day']) {
        continue;
    }
    $status = strtolower(trim((string)($row['assignment_status'] ?? 'queued')));
    $is_bye = isByeRowOfficial($row);
    $is_g15_not_required = preg_match('/\bG-?\s*15\b/i',(string)($row['keterangan_partai']??''))
        && !empty($g15_not_required_map[(int)($row['master_kelas_id']??0)]);

    // BYE tidak boleh menghabiskan slot BERTANDING/BERIKUTNYA,
    // walaupun status database-nya masih queued.
    if ($status === 'done' || $status === 'skipped' || $is_bye || $is_g15_not_required) {
        continue;
    }

    if ($pending_ke === 0) {
        $penugasan_bertanding = $row;
    } elseif ($pending_ke === 1) {
        $penugasan_berikutnya = $row;
        break;
    }

    $pending_ke++;
}

$penugasan_aktif = $penugasan_bertanding;

// PANTAU BAGAN V4: kelas default mengikuti partai yang sedang bertanding,
// lalu partai berikutnya, lalu baris rundown pertama sebagai fallback.
$bagan_kelas_aktif = (int)(
    $penugasan_bertanding['master_kelas_id']
    ?? $penugasan_berikutnya['master_kelas_id']
    ?? ($penugasan_paniteras[0]['master_kelas_id'] ?? 0)
);

$total_selesai = 0;
$total_partai = 0;
foreach ($penugasan_paniteras as $row) {
    if (!empty($official_display['managed']) && (int)$official_display['active_day'] > 0
        && (int)($row['hari'] ?? 1) !== (int)$official_display['active_day']) {
        continue;
    }
    // BYE tidak tampil di portal Official dan tidak dihitung sebagai partai yang harus dimainkan.
    if (isByeRowOfficial($row)) continue;

    $total_partai++;
    $isG15NR = preg_match('/\bG-?\s*15\b/i',(string)($row['keterangan_partai']??''))
        && !empty($g15_not_required_map[(int)($row['master_kelas_id']??0)]);
    if (strtolower((string)($row['assignment_status'] ?? '')) === 'done' || $isG15NR) $total_selesai++;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Urutan Main Official - Court <?= (int)$court_id_terpilih ?> - MASS KENSHI</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;800;900&display=swap" rel="stylesheet">
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: { sans: ['Inter', 'sans-serif'] },
                    colors: { bg_dark: '#0f172a', bg_panel: '#1e293b', border_dark: '#334155', accent_blue: '#2563eb' }
                }
            }
        }
    </script>

    <style>
    .status-badge{
        display:inline-flex;align-items:center;justify-content:center;gap:7px;
        min-width:108px;padding:7px 12px;border-radius:10px;border:1px solid;
        font-size:10px;font-weight:900;letter-spacing:.04em;text-transform:uppercase;
        box-shadow:0 4px 12px rgba(0,0,0,.18)
    }
    .status-dot{width:8px;height:8px;border-radius:999px;flex:0 0 auto}

    .row-bertanding{background:rgba(127,29,29,.34)!important;box-shadow:inset 5px 0 0 #ef4444}
    .badge-bertanding{background:rgba(239,68,68,.20);color:#fecaca;border-color:rgba(248,113,113,.78);box-shadow:0 0 18px rgba(239,68,68,.18)}
    .badge-bertanding .status-dot{background:#f87171;box-shadow:0 0 0 4px rgba(248,113,113,.12)}

    .row-berikutnya{background:rgba(30,64,175,.24)!important;box-shadow:inset 5px 0 0 #3b82f6}
    .badge-berikutnya{background:rgba(59,130,246,.20);color:#dbeafe;border-color:rgba(96,165,250,.70)}
    .badge-berikutnya .status-dot{background:#60a5fa}

    .row-menunggu{background:rgba(30,41,59,.15)}
    .badge-menunggu{background:rgba(71,85,105,.35);color:#cbd5e1;border-color:rgba(100,116,139,.62)}
    .badge-menunggu .status-dot{background:#94a3b8}

    .badge-selesai{background:rgba(16,185,129,.14);color:#a7f3d0;border-color:rgba(52,211,153,.48)}
    .badge-selesai .status-dot{background:#34d399}

    .badge-dilewati{background:rgba(245,158,11,.15);color:#fde68a;border-color:rgba(251,191,36,.52)}
    .badge-dilewati .status-dot{background:#fbbf24}

    .badge-tidak-perlu{background:rgba(127,29,29,.72);color:#fee2e2;border-color:rgba(248,113,113,.88);box-shadow:0 0 14px rgba(127,29,29,.28)}
    .badge-tidak-perlu .status-dot{background:#ef4444;box-shadow:0 0 0 4px rgba(239,68,68,.14)}
    .official-row-hidden{display:none!important}
    .official-day-tab-active{background:rgba(37,99,235,.30);border-color:rgba(96,165,250,.75);color:#dbeafe}
    .official-day-tab-preview{background:rgba(245,158,11,.15);border-color:rgba(251,191,36,.50);color:#fde68a}
    .row-ishoma{background:linear-gradient(90deg,rgba(180,83,9,.30),rgba(120,53,15,.16))!important;box-shadow:inset 5px 0 0 #f59e0b}
    .ishoma-time{color:#fde68a;font-weight:900;letter-spacing:.04em}
    .ishoma-title{color:#fbbf24;font-weight:1000;letter-spacing:.08em;text-transform:uppercase}
    .ishoma-note{color:#d6d3d1;font-size:10px;margin-top:2px}
    .badge-ishoma{background:rgba(245,158,11,.16);color:#fde68a;border-color:rgba(251,191,36,.55)}
    .badge-ishoma .status-dot{background:#f59e0b;box-shadow:0 0 0 4px rgba(245,158,11,.12)}
    .participant-side{min-width:0}
    .participant-vs{display:inline-flex;align-items:center;justify-content:center;margin:.25rem .35rem;color:#64748b;font-weight:900}
    details > summary::-webkit-details-marker{display:none}

    @media(max-width:768px){
        .status-badge{min-width:94px;padding:6px 9px;font-size:9px}
    }
    </style>

</head>
<body class="p-4 md:p-6 min-h-screen flex flex-col bg-bg_dark text-slate-100 font-sans">
    <header class="max-w-[1400px] mx-auto w-full bg-bg_panel border border-border_dark rounded-2xl p-4 mb-6 shadow-xl">
        <div class="flex flex-col xl:flex-row xl:items-center xl:justify-between gap-4">
            <div class="flex flex-col sm:flex-row sm:items-center gap-4 flex-wrap">
                <div>
                    <div class="flex items-center gap-2 mb-1">
                        <span class="text-[9px] font-black uppercase tracking-widest text-emerald-300 bg-emerald-500/10 border border-emerald-500/30 rounded-full px-2 py-1">Tanpa Login · Read Only</span>
                        <span class="text-[9px] font-black uppercase tracking-widest text-cyan-300 bg-cyan-500/10 border border-cyan-500/30 rounded-full px-2 py-1">📅 Jadwal Resmi Hari <?= (int)$official_published_day ?></span>
                    </div>
                    <h1 class="text-lg sm:text-xl font-black text-white uppercase tracking-wider">Urutan Main / Manager Official</h1>
                    <p class="text-xs text-slate-400 mt-1">Pantau urutan main dan jadwal resmi Hari <?= (int)$official_published_day ?> tanpa mengubah data pertandingan.</p>
                </div>
            </div>

            <div class="flex flex-wrap items-end gap-2">
                <div class="flex flex-col">
                    <label for="courtSelector" class="block text-[9px] font-bold text-slate-400 uppercase tracking-widest mb-1">Gelanggang Aktif</label>
                    <select id="courtSelector" onchange="gantiCourt(this.value)" class="bg-slate-950 text-white border border-blue-500/60 rounded-xl px-3 py-2.5 text-xs font-black outline-none min-w-[210px]">
                        <?php for ($i = 1; $i <= $jumlah_court; $i++): $label = courtCodeOfficial($i); ?>
                            <option value="<?= $i ?>" <?= $i === $court_id_terpilih ? 'selected' : '' ?>>COURT <?= $i ?> · MATRAS <?= htmlspecialchars($label) ?></option>
                        <?php endfor; ?>
                    </select>
                </div>
                <a id="official-bracket-main" href="pantau_bagan_official.php<?= $bagan_kelas_aktif > 0 ? '?kelas_id='.(int)$bagan_kelas_aktif.'&court='.(int)$court_id_terpilih : '?court='.(int)$court_id_terpilih ?>" class="bg-indigo-600 hover:bg-indigo-500 border border-indigo-500/70 text-white text-xs font-black px-4 py-2.5 rounded-xl transition shadow-lg shadow-indigo-950/30">🏆 Pantau Bagan</a>
                <a href="download_jadwal_official_pdf.php" class="bg-rose-600 hover:bg-rose-500 border border-rose-500/70 text-white text-xs font-black px-4 py-2.5 rounded-xl transition shadow-lg shadow-rose-950/30" title="Download satu PDF berisi seluruh Court pada Hari resmi yang sedang dipublikasikan">📄 PDF Semua Court</a>
                <button type="button" onclick="window.location.reload()" class="bg-slate-800 hover:bg-slate-700 border border-slate-700 text-slate-200 text-xs font-black px-4 py-2.5 rounded-xl transition">↻ Refresh</button>
                <a href="dashboard_pantau_jadwal.php" class="bg-slate-800 hover:bg-slate-700 border border-slate-700 text-slate-300 text-xs font-bold px-4 py-2.5 rounded-xl transition">Pilih Court</a>
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 mt-5">
            <div class="rounded-xl border border-blue-500/30 bg-blue-500/10 p-3">
                <div class="text-[9px] uppercase tracking-widest font-black text-blue-300">Gelanggang</div>
                <div class="text-lg font-black text-white mt-1">COURT <?= (int)$court_id_terpilih ?> · MATRAS <?= htmlspecialchars($court_code) ?></div>
            </div>
            <div class="rounded-xl border border-slate-700 bg-slate-900/70 p-3">
                <div class="text-[9px] uppercase tracking-widest font-black text-slate-500">Progress Jadwal</div>
                <div id="official-progress" class="text-lg font-black text-white mt-1"><?= (int)$total_selesai ?> / <?= (int)$total_partai ?> selesai</div>
            </div>
            <div class="rounded-xl border border-emerald-500/30 bg-emerald-500/10 p-3">
                <div class="text-[9px] uppercase tracking-widest font-black text-emerald-300">Bertanding</div>
                <div id="official-current-summary" class="text-sm font-black text-white mt-1">
                    <?= $penugasan_bertanding ? '#'.(int)$penugasan_bertanding['urutan'].' · '.htmlspecialchars($penugasan_bertanding['nama_kategori']) : 'Semua penugasan selesai' ?>
                </div>
                <div id="official-next-summary" class="text-[9px] text-blue-300 mt-1.5 <?= $penugasan_berikutnya ? '' : 'hidden' ?>">
                    <?= $penugasan_berikutnya ? 'Berikutnya: #'.(int)$penugasan_berikutnya['urutan'].' · '.htmlspecialchars($penugasan_berikutnya['nama_kategori']) : '' ?>
                </div>
            </div>
        </div>
    </header>

    <?php if (!empty($system_errors)): ?>
    <div class="max-w-[1400px] mx-auto w-full mb-4 rounded-xl border border-amber-500/30 bg-amber-500/10 p-3 text-xs text-amber-200">
        <?= htmlspecialchars(implode(' | ', $system_errors)) ?>
    </div>
    <?php endif; ?>

    <main class="max-w-[1400px] mx-auto w-full flex-1">
        <section class="bg-bg_panel border border-border_dark rounded-2xl p-4 sm:p-5 shadow-xl">
            <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                <div>
                    <h2 class="text-sm font-black text-white uppercase tracking-widest">Pantau Jadwal Resmi Hari <?= (int)$official_published_day ?> · Court <?= (int)$court_id_terpilih ?> · Matras <?= htmlspecialchars($court_code) ?></h2>
                    <p id="official-display-caption" class="text-[10px] text-slate-500 mt-1">Hanya Hari <?= (int)$official_published_day ?> yang ditampilkan karena merupakan hari terakhir yang sudah berhasil di-generate. Hari berikutnya baru terbuka setelah Generate Hari berikutnya berhasil.</p>
                    <div id="official-day-tabs" class="mt-3 flex flex-wrap gap-2">
                        <span id="official-tab-active" class="rounded-lg border px-3 py-1.5 text-[10px] font-black official-day-tab-active">✓ HARI <?= (int)$official_published_day ?> · SIAP DIPANTAU</span>
                        <span class="rounded-lg border border-slate-700 bg-slate-950/70 px-3 py-1.5 text-[10px] font-bold text-slate-400">READ ONLY · HARI LAIN DIKUNCI</span>
                    </div>
                </div>
                <div class="flex items-center gap-2 flex-wrap"><span class="px-2 py-1 rounded-full bg-emerald-500/10 border border-emerald-500/30 text-emerald-300 text-[9px] font-black uppercase">D2.4C</span><span class="px-3 py-1.5 rounded-full bg-cyan-500/10 border border-cyan-500/30 text-cyan-300 text-[10px] font-black uppercase">Jumlah Court aktif: <?= (int)$jumlah_court ?></span><span id="official-active-day-badge" class="<?= !empty($official_display['managed']) ? '' : 'hidden' ?> px-3 py-1.5 rounded-full bg-blue-500/10 border border-blue-500/30 text-blue-300 text-[9px] font-black uppercase">Jadwal Hari <?= (int)$official_published_day ?></span><span id="official-live-state" class="px-3 py-1.5 rounded-full bg-emerald-500/10 border border-emerald-500/30 text-emerald-300 text-[9px] font-black uppercase">● LIVE</span></div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs min-w-[820px]">
                    <thead class="text-[9px] uppercase tracking-widest text-slate-500">
                        <tr>
                            <th class="p-2 w-16">Urut</th>
                            <th class="p-2 w-28">Jam Rencana</th>
                            <th class="p-2">Kategori</th>
                            <th class="p-2">Partai</th>
                            <th class="p-2">Peserta</th>
                            <th class="p-2 w-28">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($penugasan_paniteras)): ?>
                        <tr class="border-t border-slate-700/50">
                            <td colspan="6" class="p-8 text-center text-slate-500 italic">Belum ada partai terjadwal untuk Hari <?= (int)$official_published_day ?> pada Court ini.</td>
                        </tr>
                    <?php else: ?>
                        <?php
                        $ishomaSudahDitampilkan = false;
                        $adaPartaiTampil = false;
                        foreach ($penugasan_paniteras as $row):
                            $status = strtolower(trim((string)($row['assignment_status'] ?? 'queued')));
                            $is_bye = isByeRowOfficial($row);

                            // Jangan tampilkan Kontingen/Atlet VS BYE, BYE VS Kontingen/Atlet, maupun BYE VS BYE.
                            if ($is_bye) continue;
                            $adaPartaiTampil = true;

                            $jamMulaiRow = trim((string)($row['waktu_mulai_rencana'] ?? ''));
                            $jamMulaiNorm = $jamMulaiRow !== '' ? substr($jamMulaiRow, 0, 5) : '';

                            // Sisipkan ISHOMA sebelum partai pertama yang dimulai pukul 13.00 atau sesudahnya.
                            // Jika seluruh partai selesai sebelum 13.00, fallback baris ISHOMA ditambahkan setelah loop.
                            if (!$ishomaSudahDitampilkan && $jamMulaiNorm !== '' && $jamMulaiNorm >= $ishoma_selesai):
                                $ishomaSudahDitampilkan = true;
                        ?>
                        <tr class="border-t border-amber-500/30 row-ishoma" data-ishoma-row="1">
                            <td class="p-3 font-black text-amber-300">☕</td>
                            <td class="p-3 whitespace-nowrap">
                                <div class="ishoma-time"><?= htmlspecialchars($ishoma_mulai) ?> - <?= htmlspecialchars($ishoma_selesai) ?></div>
                                <div class="text-[9px] text-amber-200/60">Jeda resmi</div>
                            </td>
                            <td class="p-3" colspan="3">
                                <div class="ishoma-title">🍽️ <?= htmlspecialchars($ishoma_label) ?></div>
                                <div class="ishoma-note">Pertandingan dilanjutkan kembali setelah waktu istirahat selesai.</div>
                            </td>
                            <td class="p-3">
                                <span class="status-badge badge-ishoma"><span class="status-dot"></span><span>ISTIRAHAT</span></span>
                            </td>
                        </tr>
                        <?php endif; ?>
                        <?php
                            $is_g15_not_required = preg_match('/\bG-?\s*15\b/i',(string)($row['keterangan_partai']??''))
                                && !empty($g15_not_required_map[(int)($row['master_kelas_id']??0)]);
                            $is_bertanding = ($penugasan_bertanding && (int)$row['id'] === (int)$penugasan_bertanding['id']);
                            $is_berikutnya = ($penugasan_berikutnya && (int)$row['id'] === (int)$penugasan_berikutnya['id']);
                            $merah_tampil = getNamaAtletOfficial($row['atlet_merah'] ?? '-');
                            $putih_tampil = getNamaAtletOfficial($row['atlet_putih'] ?? '-');
                            $km = trim((string)($row['kontingen_merah'] ?? ''));
                            $kp = trim((string)($row['kontingen_putih'] ?? ''));
                            $is_beregu_row = isBereguCategoryOfficial((string)($row['nama_kategori'] ?? ''));
                            // Fallback untuk data legacy: pada kelas beregu nama kontingen kadang tersimpan di kolom atlet.
                            $km_detail = $km !== '' && $km !== '-' ? $km : ($is_beregu_row ? trim((string)($row['atlet_merah'] ?? '')) : '');
                            $kp_detail = $kp !== '' && $kp !== '-' ? $kp : ($is_beregu_row ? trim((string)($row['atlet_putih'] ?? '')) : '');

                            if ($km !== '' && $km !== '-' && strpos($merah_tampil, '(' . $km . ')') === false
                                && officialNormKey($merah_tampil) !== officialNormKey($km)
                                && stripos($merah_tampil, 'Pemenang G-') === false && stripos($merah_tampil, 'Kalah G-') === false
                                && stripos($merah_tampil, 'BYE') === false) {
                                $merah_tampil .= ' (' . $km . ')';
                            }
                            if ($kp !== '' && $kp !== '-' && strpos($putih_tampil, '(' . $kp . ')') === false
                                && officialNormKey($putih_tampil) !== officialNormKey($kp)
                                && stripos($putih_tampil, 'Pemenang G-') === false && stripos($putih_tampil, 'Kalah G-') === false
                                && stripos($putih_tampil, 'BYE') === false) {
                                $putih_tampil .= ' (' . $kp . ')';
                            }

                            $statusLabel = 'MENUNGGU';
                            $statusClass = 'badge-menunggu';
                            $rowClass = 'row-menunggu';

                            if ($is_g15_not_required) {
                                $statusLabel = 'TIDAK PERLU MAIN';
                                $statusClass = 'badge-tidak-perlu';
                                $rowClass = '';
                            } elseif ($status === 'done') {
                                $statusLabel = 'SELESAI';
                                $statusClass = 'badge-selesai';
                                $rowClass = '';
                            } elseif ($status === 'skipped') {
                                $statusLabel = 'DILEWATI';
                                $statusClass = 'badge-dilewati';
                                $rowClass = '';
                            } elseif ($is_bertanding) {
                                $statusLabel = 'BERTANDING';
                                $statusClass = 'badge-bertanding';
                                $rowClass = 'row-bertanding';
                            } elseif ($is_berikutnya) {
                                $statusLabel = 'BERIKUTNYA';
                                $statusClass = 'badge-berikutnya';
                                $rowClass = 'row-berikutnya';
                            }
                        ?>
                        <tr id="official-row-<?= (int)$row['id'] ?>" data-rundown-id="<?= (int)$row['id'] ?>" data-day="<?= max(1,(int)($row['hari'] ?? 1)) ?>" data-is-bye="0" data-g15-not-required="<?= $is_g15_not_required ? '1' : '0' ?>" data-db-status="<?= htmlspecialchars($status, ENT_QUOTES, 'UTF-8') ?>" data-urutan="<?= (int)$row['urutan'] ?>" data-category="<?= htmlspecialchars($row['nama_kategori'], ENT_QUOTES, 'UTF-8') ?>" data-is-beregu="<?= $is_beregu_row ? '1' : '0' ?>" data-km="<?= htmlspecialchars($km_detail, ENT_QUOTES, 'UTF-8') ?>" data-kp="<?= htmlspecialchars($kp_detail, ENT_QUOTES, 'UTF-8') ?>" class="border-t border-slate-700/50 <?= $rowClass ?>">
                            <td class="p-2 font-black text-white">#<?= (int)$row['urutan'] ?></td>
                            <td class="p-2">
                                <?php $jamMulai = trim((string)($row['waktu_mulai_rencana'] ?? '')); $jamSelesai = trim((string)($row['waktu_selesai_rencana'] ?? '')); ?>
                                <div class="font-black text-cyan-300"><?= htmlspecialchars($jamMulai !== '' ? $jamMulai : '--:--') ?></div>
                                <div class="text-[9px] text-slate-500"><?= htmlspecialchars($jamSelesai !== '' ? 's.d. '.$jamSelesai : 'estimasi') ?></div>
                            </td>
                            <td class="p-2">
                                <div class="font-bold text-slate-200"><?= htmlspecialchars($row['nama_kategori']) ?></div>
                                <div class="text-[10px] text-slate-500"><?= htmlspecialchars($row['jenis_lomba']) ?> · <?= (int)$row['durasi_menit'] ?> menit</div>
                                <?php if ((int)($row['master_kelas_id'] ?? 0) > 0): ?>
                                    <a href="pantau_bagan_official.php?kelas_id=<?= (int)$row['master_kelas_id'] ?>&court=<?= (int)$court_id_terpilih ?>" class="mt-1.5 inline-flex items-center gap-1 rounded-md border border-indigo-500/30 bg-indigo-500/10 px-2 py-1 text-[9px] font-black uppercase tracking-wide text-indigo-300 hover:bg-indigo-500/20">🏆 Pantau Bagan</a>
                                <?php endif; ?>
                            </td>
                            <td class="p-2 text-slate-300"><?= htmlspecialchars($row['keterangan_partai']) ?></td>
                            <td id="official-participant-<?= (int)$row['id'] ?>" class="p-2 text-slate-300">
                                <div class="participant-side">
                                    <div><?= htmlspecialchars($merah_tampil) ?></div>
                                    <?php if ($is_beregu_row): ?>
                                        <?= officialBereguDetailHtml((string)$row['nama_kategori'], $km_detail, $official_beregu_details) ?>
                                    <?php endif; ?>
                                </div>
                                <?php if ($putih_tampil && $putih_tampil !== '-'): ?>
                                    <span class="participant-vs">VS</span>
                                    <div class="participant-side">
                                        <div><?= htmlspecialchars($putih_tampil) ?></div>
                                        <?php if ($is_beregu_row): ?>
                                            <?= officialBereguDetailHtml((string)$row['nama_kategori'], $kp_detail, $official_beregu_details) ?>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="p-2">
                                <span id="official-status-<?= (int)$row['id'] ?>" class="status-badge <?= $statusClass ?>">
                                    <span class="status-dot"></span>
                                    <span class="official-status-label"><?= $statusLabel ?></span>
                                </span>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if ($adaPartaiTampil && !$ishomaSudahDitampilkan): ?>
                        <tr class="border-t border-amber-500/30 row-ishoma" data-ishoma-row="1">
                            <td class="p-3 font-black text-amber-300">☕</td>
                            <td class="p-3 whitespace-nowrap">
                                <div class="ishoma-time"><?= htmlspecialchars($ishoma_mulai) ?> - <?= htmlspecialchars($ishoma_selesai) ?></div>
                                <div class="text-[9px] text-amber-200/60">Jeda resmi</div>
                            </td>
                            <td class="p-3" colspan="3">
                                <div class="ishoma-title">🍽️ <?= htmlspecialchars($ishoma_label) ?></div>
                                <div class="ishoma-note">Pertandingan dilanjutkan kembali setelah waktu istirahat selesai.</div>
                            </td>
                            <td class="p-3">
                                <span class="status-badge badge-ishoma"><span class="status-dot"></span><span>ISTIRAHAT</span></span>
                            </td>
                        </tr>
                        <?php endif; ?>
                        <?php if (!$adaPartaiTampil): ?>
                        <tr class="border-t border-slate-700/50">
                            <td colspan="6" class="p-8 text-center text-slate-500 italic">Tidak ada partai yang perlu dimainkan pada Court ini. Partai BYE tidak ditampilkan.</td>
                        </tr>
                        <?php endif; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <div class="mt-4 rounded-xl border border-emerald-500/20 bg-emerald-500/5 p-3 text-[10px] sm:text-xs text-emerald-200/80">
            🔒 <strong>Mode Manager Official:</strong> halaman ini tidak memiliki fungsi ubah status, simpan nilai, panggil matras, atau perubahan database.
        </div>
    </main>

<script>
function gantiCourt(court) {
    const n = parseInt(court || '1', 10);
    const url = new URL(window.location.href);
    url.searchParams.set('court', Number.isFinite(n) && n > 0 ? n : 1);
    window.location.href = url.toString();
}

// ============================================================
// OPTIMASI OFFICIAL V2 - AJAX POLLING RINGAN, TANPA FULL RELOAD
// ============================================================
const OFFICIAL_COURT = <?= (int)$court_id_terpilih ?>;
const OFFICIAL_PUBLISHED_DAY = <?= (int)$official_published_day ?>;
const OFFICIAL_BEREGU_DETAILS = <?= json_encode($official_beregu_details, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) ?>;
let officialDisplay = <?= json_encode($official_display, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) ?>;
let officialViewMode = 'active';
const officialRowState = new Map();
const OFFICIAL_BASE_MS = 12000;
const OFFICIAL_MAX_BACKOFF_MS = 60000;
let officialPollTimer = null;
let officialAbort = null;
let officialFailCount = 0;

function officialEsc(v) {
    return String(v ?? '').replace(/[&<>'"]/g, ch => ({'&':'&amp;','<':'&lt;','>':'&gt;',"'":'&#039;','"':'&quot;'}[ch]));
}

function officialSetLiveState(mode, text) {
    const el = document.getElementById('official-live-state');
    if (!el) return;
    el.textContent = text;
    el.className = 'px-3 py-1.5 rounded-full text-[9px] font-black uppercase border ' + (
        mode === 'ok'
            ? 'bg-emerald-500/10 border-emerald-500/30 text-emerald-300'
            : mode === 'wait'
                ? 'bg-amber-500/10 border-amber-500/30 text-amber-300'
                : 'bg-red-500/10 border-red-500/30 text-red-300'
    );
}

function officialApplyRowStatus(id, state) {
    officialRowState.set(Number(id), state);
    const row = document.getElementById('official-row-' + id);
    const badge = document.getElementById('official-status-' + id);
    if (!row || !badge) return;

    row.classList.remove('row-bertanding','row-berikutnya','row-menunggu');
    badge.classList.remove('badge-bertanding','badge-berikutnya','badge-menunggu','badge-selesai','badge-dilewati','badge-tidak-perlu');

    let label = 'MENUNGGU';
    let badgeClass = 'badge-menunggu';
    let rowClass = 'row-menunggu';
    if (state === 'not_required') { label = 'TIDAK PERLU MAIN'; badgeClass = 'badge-tidak-perlu'; rowClass = ''; }
    else if (state === 'done') { label = 'SELESAI'; badgeClass = 'badge-selesai'; rowClass = ''; }
    else if (state === 'skipped') { label = 'DILEWATI'; badgeClass = 'badge-dilewati'; rowClass = ''; }
    else if (state === 'current') { label = 'BERTANDING'; badgeClass = 'badge-bertanding'; rowClass = 'row-bertanding'; }
    else if (state === 'next') { label = 'BERIKUTNYA'; badgeClass = 'badge-berikutnya'; rowClass = 'row-berikutnya'; }

    badge.classList.add(badgeClass);
    if (rowClass) row.classList.add(rowClass);
    const labelEl = badge.querySelector('.official-status-label');
    if (labelEl) labelEl.textContent = label;
}

function officialNormBereguKey(v) {
    return String(v || '').trim().replace(/\s+/g, ' ').toUpperCase();
}

function officialBereguKeyJs(kategori, kontingen) {
    return officialNormBereguKey(kategori) + '||' + officialNormBereguKey(kontingen);
}

function officialBereguDetailHtmlJs(kategori, kontingen) {
    kontingen = String(kontingen || '').trim();
    if (!kontingen || kontingen === '-') return '';
    const names = OFFICIAL_BEREGU_DETAILS[officialBereguKeyJs(kategori, kontingen)] || [];
    if (!Array.isArray(names) || names.length === 0) return '';
    return `<details class="mt-1.5 group">
        <summary class="inline-flex cursor-pointer list-none items-center gap-1 rounded-md border border-emerald-500/30 bg-emerald-500/10 px-2 py-1 text-[9px] font-black uppercase tracking-wide text-emerald-300 hover:bg-emerald-500/20">👥 Detail Atlet</summary>
        <div class="mt-1.5 max-w-sm rounded-lg border border-slate-700 bg-slate-950/80 p-2 shadow-lg">
            <div class="mb-1.5 text-[9px] font-black uppercase tracking-widest text-emerald-300">Anggota Regu · ${officialEsc(kontingen)}</div>
            <ol class="list-decimal space-y-1 pl-4 text-[10px] text-slate-200">${names.map(n => `<li>${officialEsc(n)}</li>`).join('')}</ol>
        </div>
    </details>`;
}

function officialParticipantSideHtml(text, kategori, kontingen, isBeregu) {
    const detail = isBeregu ? officialBereguDetailHtmlJs(kategori, kontingen) : '';
    return `<div class="participant-side"><div>${officialEsc(text || '-')}</div>${detail}</div>`;
}

function officialUpdateParticipant(item) {
    if (!item || !item.id) return;
    const el = document.getElementById('official-participant-' + item.id);
    const row = document.getElementById('official-row-' + item.id);
    if (!el || !row) return;
    const merah = String(item.merah || '-');
    const putih = String(item.putih || '-');
    const kategori = row.getAttribute('data-category') || '';
    const isBeregu = row.getAttribute('data-is-beregu') === '1';
    const km = row.getAttribute('data-km') || '';
    const kp = row.getAttribute('data-kp') || '';
    el.innerHTML = officialParticipantSideHtml(merah, kategori, km, isBeregu)
        + ((putih && putih !== '-') ? '<span class="participant-vs">VS</span>' + officialParticipantSideHtml(putih, kategori, kp, isBeregu) : '');
}

function officialUpdateDayControls() {
    const managed = !!officialDisplay?.managed;
    const activeDay = OFFICIAL_PUBLISHED_DAY;
    const previewDay = 0;
    const previewEnabled = false;

    const tabs = document.getElementById('official-day-tabs');
    if (tabs) tabs.classList.toggle('hidden', !managed);
    const activeBtn = document.getElementById('official-tab-active');
    if (activeBtn) activeBtn.textContent = `✓ HARI ${activeDay || 1} · SIAP DIPANTAU`;
    const previewBtn = document.getElementById('official-tab-preview');
    if (previewBtn) {
        previewBtn.textContent = `HARI ${previewDay || 0} · PREVIEW`;
        previewBtn.classList.toggle('hidden', !previewEnabled);
    }
    const badge = document.getElementById('official-active-day-badge');
    if (badge) {
        badge.textContent = `Jadwal Hari ${activeDay || 1}`;
        badge.classList.toggle('hidden', !managed);
    }
    if (officialViewMode === 'preview' && !previewEnabled) officialViewMode = 'active';
}

function officialSetViewMode(mode) {
    officialViewMode = 'active';
    officialApplyDisplayFilter();
}

function officialApplyDisplayFilter() {
    officialUpdateDayControls();
    const managed = !!officialDisplay?.managed;
    const targetDay = OFFICIAL_PUBLISHED_DAY;
    const hideDone = managed && !!officialDisplay?.hide_done && officialViewMode === 'active';
    const maxQueue = managed ? Math.max(0, Number(officialDisplay?.max_queue || 0)) : 0;
    let shownPlayable = 0;

    document.querySelectorAll('tr[data-rundown-id]').forEach(row => {
        const id = Number(row.getAttribute('data-rundown-id') || 0);
        const day = Number(row.getAttribute('data-day') || 1);
        const isBye = row.getAttribute('data-is-bye') === '1';
        const state = officialRowState.get(id) || (isBye ? 'skipped' : 'waiting');

        let visible = targetDay <= 0 || day === targetDay;
        if (visible && hideDone && (state === 'done' || state === 'skipped' || state === 'not_required')) visible = false;

        if (visible && maxQueue > 0 && !isBye && state !== 'done' && state !== 'skipped' && state !== 'not_required') {
            shownPlayable++;
            if (shownPlayable > maxQueue) visible = false;
        }
        row.classList.toggle('official-row-hidden', !visible);
    });

    const activeBtn = document.getElementById('official-tab-active');
    const previewBtn = document.getElementById('official-tab-preview');
    if (activeBtn) activeBtn.style.opacity = officialViewMode === 'active' ? '1' : '.55';
    if (previewBtn) previewBtn.style.opacity = officialViewMode === 'preview' ? '1' : '.55';
    const caption = document.getElementById('official-display-caption');
    if (caption) {
        caption.textContent = `Jadwal resmi Hari ke-${targetDay}. Hari lain dikunci sampai proses Generate Hari berikutnya berhasil.`;
    }
}

function officialRowIsPublished(id) {
    const row = document.getElementById('official-row-' + Number(id || 0));
    return !!row && Number(row.getAttribute('data-day') || 0) === OFFICIAL_PUBLISHED_DAY;
}

function officialQueueFromRows(doneSet, skippedSet) {
    const pending = [];
    document.querySelectorAll('tr[data-rundown-id]').forEach(row => {
        const id = Number(row.getAttribute('data-rundown-id') || 0);
        if (!id || Number(row.getAttribute('data-day') || 0) !== OFFICIAL_PUBLISHED_DAY) return;
        const dbStatus = String(row.getAttribute('data-db-status') || '').toLowerCase();
        const isNotRequired = row.getAttribute('data-g15-not-required') === '1';
        if (row.getAttribute('data-is-bye') === '1' || isNotRequired || dbStatus === 'done' || dbStatus === 'skipped' || doneSet.has(id) || skippedSet.has(id)) return;
        pending.push(id);
    });
    return pending;
}

function officialLocalMeta(id) {
    const row = document.getElementById('official-row-' + Number(id || 0));
    if (!row) return null;
    return {
        id: Number(id || 0),
        urutan: Number(row.getAttribute('data-urutan') || 0),
        nama_kategori: row.getAttribute('data-category') || ''
    };
}

function officialRefreshLocalSummary(currentId, nextId) {
    let total = 0, selesai = 0;
    document.querySelectorAll('tr[data-rundown-id]').forEach(row => {
        if (Number(row.getAttribute('data-day') || 0) !== OFFICIAL_PUBLISHED_DAY) return;
        total++;
        const id = Number(row.getAttribute('data-rundown-id') || 0);
        if (officialRowState.get(id) === 'done' || officialRowState.get(id) === 'not_required') selesai++;
    });
    const progress = document.getElementById('official-progress');
    if (progress) progress.textContent = `${selesai} / ${total} selesai`;

    const cur = officialLocalMeta(currentId);
    const nxt = officialLocalMeta(nextId);
    const currentSummary = document.getElementById('official-current-summary');
    if (currentSummary) currentSummary.textContent = cur ? `#${cur.urutan} · ${cur.nama_kategori}` : 'Semua penugasan Hari ' + OFFICIAL_PUBLISHED_DAY + ' selesai';
    const nextSummary = document.getElementById('official-next-summary');
    if (nextSummary) {
        if (nxt) {
            nextSummary.textContent = `Berikutnya: #${nxt.urutan} · ${nxt.nama_kategori}`;
            nextSummary.classList.remove('hidden');
        } else {
            nextSummary.textContent = '';
            nextSummary.classList.add('hidden');
        }
    }
}

function officialApplyPayload(data) {
    if (!data || data.status !== 'success') throw new Error(data?.message || 'Status tidak valid');
    // Hari Official dikunci oleh Generate Jadwal; response API tidak boleh mengubahnya.
    officialDisplay = { ...officialDisplay, managed: true, active_day: OFFICIAL_PUBLISHED_DAY, preview_day: 0, preview_enabled: false };

    const done = new Set((data.done_ids || []).map(Number));
    const skipped = new Set((data.skipped_ids || []).map(Number));

    // STATUS SYNC V5: status final dari panitera_assignment_state tidak boleh
    // diturunkan lagi menjadi MAIN/BERIKUTNYA hanya karena payload API terlambat.
    document.querySelectorAll('tr[data-rundown-id]').forEach(row => {
        const id = Number(row.getAttribute('data-rundown-id') || 0);
        const dbStatus = String(row.getAttribute('data-db-status') || '').toLowerCase();
        if (!id) return;
        if (dbStatus === 'done') done.add(id);
        if (dbStatus === 'skipped') skipped.add(id);
    });

    const apiCurrentId = Number(data.current?.id || 0);
    const apiNextId = Number(data.next?.id || 0);
    const isNotRequiredId = (id) => {
        const r = document.getElementById('official-row-' + Number(id || 0));
        return !!r && r.getAttribute('data-g15-not-required') === '1';
    };
    const pendingLocal = officialQueueFromRows(done, skipped);

    const dbActiveRow = Array.from(document.querySelectorAll('tr[data-rundown-id]')).find(row => {
        const id = Number(row.getAttribute('data-rundown-id') || 0);
        const day = Number(row.getAttribute('data-day') || 0);
        const dbStatus = String(row.getAttribute('data-db-status') || '').toLowerCase();
        const isNotRequired = row.getAttribute('data-g15-not-required') === '1';
        return id > 0 && day === OFFICIAL_PUBLISHED_DAY && !isNotRequired && dbStatus === 'active' && !done.has(id) && !skipped.has(id);
    });
    const dbActiveId = Number(dbActiveRow?.getAttribute('data-rundown-id') || 0);

    let currentId = (officialRowIsPublished(apiCurrentId) && !isNotRequiredId(apiCurrentId) && !done.has(apiCurrentId) && !skipped.has(apiCurrentId))
        ? apiCurrentId
        : (dbActiveId || Number(pendingLocal[0] || 0));
    let nextId = (officialRowIsPublished(apiNextId) && !isNotRequiredId(apiNextId) && apiNextId !== currentId && !done.has(apiNextId) && !skipped.has(apiNextId))
        ? apiNextId : 0;
    if (!nextId) nextId = Number(pendingLocal.find(id => id !== currentId) || 0);

    document.querySelectorAll('tr[data-rundown-id]').forEach(row => {
        const id = Number(row.getAttribute('data-rundown-id') || 0);
        if (!id) return;
        const isBye = row.getAttribute('data-is-bye') === '1';
        const isNotRequired = row.getAttribute('data-g15-not-required') === '1';
        if (isNotRequired) {
            officialApplyRowStatus(id, 'not_required');
        } else if (isBye) {
            row.setAttribute('data-db-status','skipped');
            officialApplyRowStatus(id, 'skipped');
        } else if (done.has(id)) {
            row.setAttribute('data-db-status','done');
            officialApplyRowStatus(id, 'done');
        } else if (skipped.has(id)) {
            row.setAttribute('data-db-status','skipped');
            officialApplyRowStatus(id, 'skipped');
        } else if (id === currentId) {
            officialApplyRowStatus(id, 'current');
        } else if (id === nextId) {
            officialApplyRowStatus(id, 'next');
        } else {
            officialApplyRowStatus(id, 'waiting');
        }
    });

    officialApplyDisplayFilter();
    if (apiCurrentId === currentId) officialUpdateParticipant(data.current);
    if (apiNextId === nextId) officialUpdateParticipant(data.next);
    officialRefreshLocalSummary(currentId, nextId);

    officialSetLiveState('ok', '● LIVE');
}

async function officialPollNow() {
    if (document.hidden) return;
    if (officialAbort) officialAbort.abort();
    officialAbort = new AbortController();
    const timeout = setTimeout(() => officialAbort.abort(), 6000);

    try {
        const res = await fetch(`api_urutanmain_official.php?court=${encodeURIComponent(OFFICIAL_COURT)}&_=${Date.now()}`, {
            method: 'GET',
            cache: 'no-store',
            signal: officialAbort.signal,
            headers: { 'Accept': 'application/json' }
        });
        if (!res.ok) throw new Error('HTTP ' + res.status);
        const data = await res.json();
        officialApplyPayload(data);
        officialFailCount = 0;
    } catch (err) {
        if (err?.name !== 'AbortError') officialFailCount++;
        officialSetLiveState(officialFailCount >= 2 ? 'error' : 'wait', officialFailCount >= 2 ? '● KONEKSI TERGANGGU' : '● MENYAMBUNG');
    } finally {
        clearTimeout(timeout);
        officialAbort = null;
        officialScheduleNext();
    }
}

function officialScheduleNext(immediate = false) {
    if (officialPollTimer) clearTimeout(officialPollTimer);
    if (document.hidden) return;
    const backoff = Math.min(OFFICIAL_MAX_BACKOFF_MS, OFFICIAL_BASE_MS * Math.max(1, officialFailCount + 1));
    // Jitter mencegah ratusan HP menembak server pada milidetik yang sama.
    const jitter = Math.floor(Math.random() * 2500);
    officialPollTimer = setTimeout(officialPollNow, immediate ? 500 : backoff + jitter);
}

document.addEventListener('visibilitychange', () => {
    if (document.hidden) {
        if (officialPollTimer) clearTimeout(officialPollTimer);
        if (officialAbort) officialAbort.abort();
    } else {
        officialScheduleNext(true);
    }
});

document.querySelectorAll('tr[data-rundown-id]').forEach(row => {
    const id = Number(row.getAttribute('data-rundown-id') || 0);
    const isBye = row.getAttribute('data-is-bye') === '1';
    const isNotRequired = row.getAttribute('data-g15-not-required') === '1';
    const dbStatus = String(row.getAttribute('data-db-status') || '').toLowerCase();
    if (!id || officialRowState.has(id)) return;
    if (isNotRequired) officialRowState.set(id, 'not_required');
    else if (isBye || dbStatus === 'skipped') officialRowState.set(id, 'skipped');
    else if (dbStatus === 'done') officialRowState.set(id, 'done');
    else officialRowState.set(id, 'waiting');
});
officialApplyDisplayFilter();
officialScheduleNext(false);
</script>
</body>
</html>
