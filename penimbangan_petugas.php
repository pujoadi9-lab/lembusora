<?php
// PATCH V12: selector PUTRA/PUTRI + rekap timbang + auto LULUS + tombol hijau SUDAH TIMBANG.
if (session_status() === PHP_SESSION_NONE) { session_start(); }
if (empty($_SESSION['petugas_timbang_logged_in']) || $_SESSION['petugas_timbang_logged_in'] !== true) { header('Location: penimbangan_access.php'); exit; }
require_once __DIR__ . '/config.php';
if (empty($_SESSION['petugas_timbang_csrf'])) { $_SESSION['petugas_timbang_csrf'] = bin2hex(random_bytes(32)); }
$sql = "SELECT a.id as atlet_id, a.nama_lengkap, a.berat_badan_aktual, a.status_timbang, k.nama_kontingen, mk.id as kelas_id, mk.nama_kategori FROM atlet a JOIN kontingen k ON a.kontingen_id = k.id JOIN pemetaan_by_name pbn ON a.id = pbn.atlet_id JOIN master_kelas mk ON pbn.kategori_tanding = mk.nama_kategori WHERE LOWER(TRIM(mk.jenis_lomba)) = 'randori' ORDER BY mk.nama_kategori ASC, a.nama_lengkap ASC";
$stmt=$pdo->query($sql); $raw_atlet=$stmt->fetchAll(PDO::FETCH_ASSOC); $atlet_per_kelas=[]; foreach($raw_atlet as $row){ $atlet_per_kelas[(string)$row['nama_kategori']][]=$row; }

function genderKategoriRandori(string $kategori): string {
    $k = strtoupper($kategori);
    if (strpos($k, 'PUTRI') !== false) return 'putri';
    if (strpos($k, 'PUTRA') !== false) return 'putra';
    return 'lain';
}

$jumlah_putra = 0;
$jumlah_putri = 0;
foreach ($atlet_per_kelas as $nama_kategori => $list) {
    $gender_kategori = genderKategoriRandori((string)$nama_kategori);
    if ($gender_kategori === 'putra') $jumlah_putra += count($list);
    elseif ($gender_kategori === 'putri') $jumlah_putri += count($list);
}


/**
 * Tampilan input berat:
 * NULL / kosong / nol => kosong.
 * Nilai yang sudah tersimpan ditampilkan memakai koma desimal.
 */
function formatBeratUntukInput($value): string {
    if ($value === null || $value === '') {
        return '';
    }

    $number = (float)$value;
    if (abs($number) < 0.000001) {
        return '';
    }

    $formatted = number_format($number, 2, ',', '');
    $formatted = rtrim($formatted, '0');
    $formatted = rtrim($formatted, ',');

    return $formatted;
}


/**
 * Membaca range berat langsung dari nama kategori.
 * Contoh yang didukung:
 * - RANDORI PUTRA ≤ 55KG
 * - RANDORI PUTRA > 55KG - 60KG
 * - RANDORI PUTRA > 70KG
 * - RANDORI PUTRI 55-60 KG
 * - RANDORI PUTRA 50KG (dianggap <= 50KG)
 */
function parseRangeBeratKategori(string $kategori): array {
    $k = strtoupper(str_replace(',', '.', trim($kategori)));

    if (preg_match('/(?:≤|<=)\s*(\d+(?:\.\d+)?)/u', $k, $m)) {
        return ['min'=>null, 'max'=>(float)$m[1], 'min_exclusive'=>false, 'max_inclusive'=>true];
    }

    if (preg_match('/>\s*(\d+(?:\.\d+)?)\s*(?:KG)?\s*[-–]\s*(\d+(?:\.\d+)?)/u', $k, $m)) {
        return ['min'=>(float)$m[1], 'max'=>(float)$m[2], 'min_exclusive'=>true, 'max_inclusive'=>true];
    }

    if (preg_match('/>\s*(\d+(?:\.\d+)?)\s*(?:KG)?/u', $k, $m)) {
        return ['min'=>(float)$m[1], 'max'=>null, 'min_exclusive'=>true, 'max_inclusive'=>true];
    }

    if (preg_match('/(\d+(?:\.\d+)?)\s*(?:KG)?\s*[-–]\s*(\d+(?:\.\d+)?)/u', $k, $m)) {
        return ['min'=>(float)$m[1], 'max'=>(float)$m[2], 'min_exclusive'=>false, 'max_inclusive'=>true];
    }

    if (preg_match('/(\d+(?:\.\d+)?)\s*KG/u', $k, $m)) {
        return ['min'=>null, 'max'=>(float)$m[1], 'min_exclusive'=>false, 'max_inclusive'=>true];
    }

    return ['min'=>null, 'max'=>null, 'min_exclusive'=>false, 'max_inclusive'=>true];
}

function beratSesuaiRange(float $berat, array $range): bool {
    if ($berat <= 0) return false;

    if ($range['min'] !== null) {
        $min = (float)$range['min'];
        if (!empty($range['min_exclusive'])) {
            if (!($berat > $min)) return false;
        } else {
            if (!($berat >= $min)) return false;
        }
    }

    if ($range['max'] !== null) {
        if (!($berat <= (float)$range['max'])) return false;
    }

    return $range['min'] !== null || $range['max'] !== null;
}

?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Penimbangan Randori - Petugas</title>

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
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

    <style>
        html, body, input, select, button {
            font-family: 'Inter', ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
        }

        body {
            font-size: 13px;
            line-height: 1.45;
        }

        .weigh-table {
            width: 100%;
            table-layout: fixed;
        }

        .weigh-table th {
            font-size: 10px;
            line-height: 1.25;
            font-weight: 800;
            letter-spacing: .055em;
            text-transform: uppercase;
        }

        .weigh-table td {
            font-size: 12px;
            line-height: 1.4;
            font-weight: 500;
        }

        .weigh-table th,
        .weigh-table td {
            white-space: normal;
            overflow-wrap: anywhere;
        }

        .kenshi-name {
            font-size: 12px;
            font-weight: 800;
            letter-spacing: .025em;
        }

        .kontingen-name {
            font-size: 12px;
            font-weight: 500;
        }

        .weight-input,
        .status-select,
        .save-button {
            font-family: inherit;
            font-size: 11px;
            line-height: 1.25;
        }

        .weight-input,
        .status-select {
            font-weight: 700;
        }

        .save-button {
            font-weight: 800;
            letter-spacing: .04em;
        }

        @media (min-width: 768px) {
            .weigh-table th {
                font-size: 11px;
            }

            .weigh-table td,
            .kenshi-name,
            .kontingen-name {
                font-size: 12px;
            }

            .weight-input,
            .status-select,
            .save-button {
                font-size: 11px;
            }
        }

        @media (min-width: 768px) and (max-width: 1199px) {
            main {
                padding-left: 1rem !important;
                padding-right: 1rem !important;
            }

            .weigh-table th,
            .weigh-table td {
                padding-left: .45rem !important;
                padding-right: .45rem !important;
            }

            .weight-input,
            .status-select,
            .save-button {
                width: 100% !important;
                min-width: 0 !important;
                max-width: 100%;
                padding-left: .4rem !important;
                padding-right: .4rem !important;
            }

            .status-select {
                font-size: 10px !important;
            }
        }

        /* HP: menjadi card, tanpa scroll horizontal */
        @media (max-width: 767px) {
            body {
                overflow-x: hidden;
            }

            main {
                padding-left: .75rem !important;
                padding-right: .75rem !important;
            }

            .weigh-table-wrap {
                overflow-x: hidden !important;
                padding: .65rem;
                background: rgba(15, 23, 42, .35);
            }

            .weigh-table,
            .weigh-table tbody,
            .weigh-table tr,
            .weigh-table td {
                display: block;
                width: 100%;
            }

            .weigh-table {
                table-layout: auto;
            }

            .weigh-table thead {
                display: none;
            }

            .weigh-table tbody {
                display: flex;
                flex-direction: column;
                gap: .75rem;
            }

            .weigh-table tbody tr {
                border: 1px solid #334155;
                border-radius: 1rem;
                padding: .7rem .8rem;
                background: rgba(15, 23, 42, .78);
                box-shadow: 0 8px 24px rgba(0, 0, 0, .18);
            }

            .weigh-table tbody td {
                display: grid;
                grid-template-columns: 104px minmax(0, 1fr);
                gap: .65rem;
                align-items: center;
                padding: .42rem 0 !important;
                border: 0 !important;
                text-align: left !important;
                white-space: normal !important;
                min-width: 0;
                font-size: 12px;
            }

            .weigh-table tbody td::before {
                content: attr(data-label);
                color: #94a3b8;
                font-size: 9px;
                line-height: 1.2;
                font-weight: 800;
                text-transform: uppercase;
                letter-spacing: .06em;
            }

            .weigh-table tbody td:first-child {
                border-bottom: 1px solid rgba(51, 65, 85, .65) !important;
                margin-bottom: .2rem;
                padding-bottom: .55rem !important;
                font-weight: 800;
            }

            .weight-input,
            .status-select,
            .save-button {
                width: 100% !important;
                min-width: 0 !important;
                max-width: 100%;
                font-size: 11px !important;
            }

            .save-button {
                padding-top: .7rem !important;
                padding-bottom: .7rem !important;
            }
        }

        /* PATCH V11: selector kelompok PUTRA / PUTRI */
        .gender-picker {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 1rem;
        }
        .gender-card {
            position: relative;
            overflow: hidden;
            min-height: 138px;
            border: 1px solid #334155;
            border-radius: 1.25rem;
            padding: 1.1rem 1.2rem;
            text-align: left;
            transition: .18s ease;
            background: linear-gradient(145deg, rgba(30,41,59,.98), rgba(15,23,42,.98));
            box-shadow: 0 12px 30px rgba(0,0,0,.18);
        }
        .gender-card:hover { transform: translateY(-2px); border-color: #64748b; }
        .gender-card.active { transform: translateY(-2px); box-shadow: 0 0 0 2px rgba(255,255,255,.08), 0 14px 36px rgba(0,0,0,.3); }
        .gender-card-putra.active { border-color: #38bdf8; background: linear-gradient(145deg, rgba(3,105,161,.36), rgba(15,23,42,.98)); }
        .gender-card-putri.active { border-color: #fb7185; background: linear-gradient(145deg, rgba(190,24,93,.32), rgba(15,23,42,.98)); }
        .gender-card-icon { font-size: 2rem; line-height: 1; }
        .gender-card-title { margin-top: .75rem; font-size: 1.05rem; font-weight: 900; color: #fff; letter-spacing: .08em; }
        .gender-card-meta { margin-top: .3rem; font-size: .72rem; color: #94a3b8; font-weight: 700; }
        .gender-card-putra .gender-card-accent { background: #0ea5e9; }
        .gender-card-putri .gender-card-accent { background: #f43f5e; }
        .gender-card-accent { position:absolute; inset:0 auto 0 0; width:4px; }
        .gender-empty-hint { border:1px dashed #334155; border-radius:1rem; padding:1.2rem; text-align:center; color:#94a3b8; background:rgba(15,23,42,.45); }

        /* PATCH V12: rekap timbang kelompok aktif */
        .timbang-rekap {
            display:grid;
            grid-template-columns:repeat(4,minmax(0,1fr));
            gap:.75rem;
            margin-top:.85rem;
        }
        .timbang-rekap-card {
            border:1px solid #334155;
            border-radius:1rem;
            padding:.9rem 1rem;
            background:rgba(15,23,42,.82);
            box-shadow:0 8px 22px rgba(0,0,0,.14);
        }
        .timbang-rekap-card .label {
            display:block;
            font-size:.62rem;
            line-height:1.2;
            font-weight:900;
            letter-spacing:.08em;
            text-transform:uppercase;
            color:#94a3b8;
        }
        .timbang-rekap-card .value {
            display:block;
            margin-top:.35rem;
            font-size:1.65rem;
            line-height:1;
            font-weight:900;
            color:#fff;
        }
        .rekap-sudah{border-color:rgba(16,185,129,.38)}
        .rekap-sudah .value{color:#34d399}
        .rekap-belum{border-color:rgba(245,158,11,.38)}
        .rekap-belum .value{color:#fbbf24}
        .rekap-lulus{border-color:rgba(14,165,233,.38)}
        .rekap-lulus .value{color:#38bdf8}
        .rekap-tidak{border-color:rgba(239,68,68,.38)}
        .rekap-tidak .value{color:#f87171}
        @media (max-width: 720px){.timbang-rekap{grid-template-columns:repeat(2,minmax(0,1fr))}}
        @media (max-width: 360px){.timbang-rekap{grid-template-columns:1fr 1fr}.timbang-rekap-card{padding:.75rem}.timbang-rekap-card .value{font-size:1.35rem}}

        @media (max-width: 520px) {
            .gender-picker { gap:.65rem; }
            .gender-card { min-height:120px; padding:.85rem; }
            .gender-card-title { font-size:.9rem; }
            .gender-card-meta { font-size:.65rem; }
        }

        @media (max-width: 380px) {
            .weigh-table tbody td {
                grid-template-columns: 88px minmax(0, 1fr);
                gap: .5rem;
            }

            .weigh-table tbody td::before {
                font-size: 8px;
            }
        }
    </style>
</head>

<body class="bg-pagebg font-sans text-gray-300 min-h-screen antialiased">
    <header class="sticky top-0 z-40 bg-cardbg/95 backdrop-blur border-b border-bordergray px-4 sm:px-6 py-3.5 shadow-lg">
        <div class="max-w-7xl mx-auto flex items-center justify-between gap-4">
            <div class="flex items-center gap-3 min-w-0">
                <div class="w-10 h-10 rounded-xl bg-red-600/15 border border-red-500/30 flex items-center justify-center text-xl shrink-0">⚖️</div>
                <div class="min-w-0">
                    <div class="text-[9px] sm:text-[10px] font-extrabold text-red-400 uppercase tracking-[.18em]">
                        MASS KENSHI · PETUGAS
                    </div>
                    <h1 class="text-sm sm:text-base font-extrabold text-white leading-tight">
                        Penimbangan Randori
                    </h1>
                </div>
            </div>

            <a href="penimbangan_access.php?logout=1"
               class="bg-slate-800 hover:bg-slate-700 border border-slate-700 text-slate-300 text-[11px] font-bold px-3 py-2 rounded-xl shrink-0">
                Keluar
            </a>
        </div>
    </header>

    <main class="p-4 sm:p-6 md:p-10">
        <div class="max-w-7xl mx-auto space-y-6">

            <div class="border-b border-bordergray/60 pb-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <span class="inline-flex text-[10px] font-bold text-red-500 uppercase tracking-widest bg-red-950/40 border border-red-900 px-3 py-1 rounded-full">
                        Petugas Penimbangan
                    </span>
                    <h2 class="text-xl sm:text-2xl lg:text-3xl font-extrabold text-white tracking-tight mt-2 leading-tight">
                        Penimbangan Berat Badan Randori
                    </h2>
                    <p class="text-[11px] sm:text-xs text-gray-400 mt-1">
                        Input berat badan aktual dan validasi status timbang atlet kategori tanding.
                    </p>
                </div>

                <div class="text-[11px] sm:text-xs text-gray-300 bg-cardbg border border-bordergray px-4 py-2.5 rounded-xl w-full sm:w-auto text-center sm:text-left">
                    Total Kenshi Randori:
                    <strong class="text-white font-extrabold"><?= count($raw_atlet) ?> Atlet</strong>
                </div>
            </div>

            <?php if(isset($_SESSION['notif_pesan'])): ?>
                <div class="p-4 rounded-xl border <?= (($_SESSION['notif_tipe']??'')==='sukses') ? 'bg-green-900/30 border-green-800 text-green-400' : 'bg-red-900/30 border-red-800 text-red-400' ?>">
                    <span class="font-bold text-xs sm:text-sm">
                        <?= htmlspecialchars((string)$_SESSION['notif_pesan']) ?>
                    </span>
                </div>
                <?php unset($_SESSION['notif_pesan'], $_SESSION['notif_tipe']); ?>
            <?php endif; ?>

            <?php if(!empty($atlet_per_kelas)): ?>
                <section class="space-y-3" id="genderSelector">
                    <div>
                        <div class="text-[10px] font-extrabold uppercase tracking-[.18em] text-slate-500">Pilih Kelompok</div>
                        <h3 class="text-sm sm:text-base font-extrabold text-white mt-1">Penimbangan Randori Putra / Putri</h3>
                        <p class="text-[11px] text-slate-400 mt-1">Klik salah satu kotak untuk menampilkan data penimbangan.</p>
                    </div>
                    <div class="gender-picker">
                        <button type="button" id="genderPutra" class="gender-card gender-card-putra" onclick="showGender('putra')" <?= $jumlah_putra <= 0 ? 'disabled' : '' ?>>
                            <span class="gender-card-accent"></span>
                            <div class="gender-card-icon">🥋</div>
                            <div class="gender-card-title">PUTRA</div>
                            <div class="gender-card-meta"><?= $jumlah_putra ?> Kenshi Randori</div>
                        </button>
                        <button type="button" id="genderPutri" class="gender-card gender-card-putri" onclick="showGender('putri')" <?= $jumlah_putri <= 0 ? 'disabled' : '' ?>>
                            <span class="gender-card-accent"></span>
                            <div class="gender-card-icon">🥋</div>
                            <div class="gender-card-title">PUTRI</div>
                            <div class="gender-card-meta"><?= $jumlah_putri ?> Kenshi Randori</div>
                        </button>
                    </div>
                    <div id="genderHint" class="gender-empty-hint">Pilih <strong>PUTRA</strong> atau <strong>PUTRI</strong> untuk mulai penimbangan.</div>

                    <div id="timbangRekap" class="hidden">
                        <div class="flex items-center justify-between gap-3 mt-4">
                            <div>
                                <div class="text-[10px] font-extrabold uppercase tracking-[.18em] text-slate-500">Rekap Penimbangan</div>
                                <div id="timbangRekapTitle" class="text-xs sm:text-sm font-extrabold text-white mt-1">-</div>
                            </div>
                        </div>
                        <div class="timbang-rekap">
                            <div class="timbang-rekap-card rekap-sudah"><span class="label">Sudah Timbang</span><span class="value" id="rekapSudah">0</span></div>
                            <div class="timbang-rekap-card rekap-belum"><span class="label">Belum Timbang</span><span class="value" id="rekapBelum">0</span></div>
                            <div class="timbang-rekap-card rekap-lulus"><span class="label">Lulus</span><span class="value" id="rekapLulus">0</span></div>
                            <div class="timbang-rekap-card rekap-tidak"><span class="label">Tidak Lulus</span><span class="value" id="rekapTidak">0</span></div>
                        </div>
                        <div class="text-[10px] text-slate-500 mt-2">Berat sesuai range = LULUS. Berat di luar range = TIDAK LULUS. Status Gagal / Naik Kelas / Turun Kelas tetap dapat dipilih manual.</div>
                    </div>
                </section>
            <?php endif; ?>

            <?php if(empty($atlet_per_kelas)): ?>

                <div class="bg-cardbg border border-bordergray rounded-2xl p-12 text-center">
                    <div class="text-4xl opacity-40">⚖️</div>
                    <h3 class="text-white font-extrabold text-sm mt-3">Belum Ada Atlet Randori Terdaftar</h3>
                </div>

            <?php else: ?>

                <div class="space-y-6 pb-10">
                    <?php foreach($atlet_per_kelas as $nama_kategori => $atlet_list): ?>

                        <?php $gender_kategori = genderKategoriRandori((string)$nama_kategori); ?>
                        <section data-gender-section="<?= htmlspecialchars($gender_kategori) ?>" class="gender-section hidden bg-cardbg border border-bordergray rounded-2xl shadow-xl overflow-hidden">
                            <div class="bg-slate-800/80 border-b border-bordergray px-4 sm:px-6 py-3.5 sm:py-4 flex items-center justify-between gap-3">
                                <div class="flex items-center gap-2.5 min-w-0">
                                    <span class="w-2.5 h-2.5 rounded-full bg-amber-500 shrink-0"></span>
                                    <h3 class="text-xs sm:text-sm font-extrabold text-white uppercase tracking-wide break-words">
                                        <?= htmlspecialchars($nama_kategori) ?>
                                    </h3>
                                </div>

                                <span class="text-[10px] sm:text-[11px] font-bold text-gray-300 bg-inputbg border border-bordergray px-3 py-1 rounded-xl shrink-0">
                                    <?= count($atlet_list) ?> Orang
                                </span>
                            </div>

                            <div class="weigh-table-wrap w-full overflow-hidden">
                                <table class="weigh-table text-left border-collapse">
                                    <colgroup>
                                        <col style="width:6%">
                                        <col style="width:27%">
                                        <col style="width:22%">
                                        <col style="width:13%">
                                        <col style="width:19%">
                                        <col style="width:13%">
                                    </colgroup>

                                    <thead>
                                        <tr class="border-b border-bordergray bg-inputbg/50 text-gray-400">
                                            <th class="py-3 px-4 text-center">No</th>
                                            <th class="py-3 px-4">Nama Kenshi</th>
                                            <th class="py-3 px-4">Kontingen / Dojo</th>
                                            <th class="py-3 px-4 text-center">Berat (Kg)</th>
                                            <th class="py-3 px-4 text-center">Status Timbang</th>
                                            <th class="py-3 px-4 text-center">Aksi</th>
                                        </tr>
                                    </thead>

                                    <tbody class="divide-y divide-bordergray/50">
                                        <?php
                                        $no = 1;
                                        foreach($atlet_list as $row):
                                            $is_gagal = (($row['status_timbang'] ?? '') === 'Gagal');
                                            $form_id = 'form-petugas-timbang-' . (int)$row['atlet_id'] . '-' . md5((string)$nama_kategori);
                                            $range_berat = parseRangeBeratKategori((string)$nama_kategori);
                                            $berat_tersimpan = (float)($row['berat_badan_aktual'] ?? 0);
                                            $status_tersimpan = (string)($row['status_timbang'] ?? 'Belum Timbang');
                                            $sudah_timbang = $berat_tersimpan > 0 && in_array($status_tersimpan, ['Lulus','Tidak Lulus','Gagal','Naik Kelas','Turun Kelas'], true);
                                        ?>
                                            <tr data-gender-row="<?= htmlspecialchars($gender_kategori) ?>" class="transition-colors <?= $is_gagal ? 'bg-red-950/20 opacity-60' : 'hover:bg-inputbg/30' ?>">
                                                <td data-label="No" class="py-3.5 px-4 text-center text-gray-500 font-semibold">
                                                    <form id="<?= htmlspecialchars($form_id) ?>" action="proses_penimbangan_petugas.php" method="POST">
                                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['petugas_timbang_csrf']) ?>">
                                                        <input type="hidden" name="atlet_id" value="<?= (int)$row['atlet_id'] ?>">
                                                        <input type="hidden" name="current_kategori" value="<?= htmlspecialchars($nama_kategori) ?>">
                                                    </form>
                                                    <?= $no++ ?>
                                                </td>

                                                <td data-label="Nama Kenshi" class="py-3.5 px-4 text-white">
                                                    <span class="kenshi-name uppercase <?= $is_gagal ? 'line-through text-red-400' : '' ?>">
                                                        <?= htmlspecialchars((string)$row['nama_lengkap']) ?>
                                                    </span>
                                                </td>

                                                <td data-label="Kontingen / Dojo" class="py-3.5 px-4 text-gray-300">
                                                    <span class="kontingen-name">
                                                        <?= htmlspecialchars((string)$row['nama_kontingen']) ?>
                                                    </span>
                                                </td>

                                                <td data-label="Berat (Kg)" class="py-3.5 px-4 text-center">
                                                    <input
                                                        form="<?= htmlspecialchars($form_id) ?>"
                                                        type="text"
                                                        inputmode="decimal"
                                                        autocomplete="off"
                                                        required
                                                        name="berat_badan_aktual"
                                                        value="<?= htmlspecialchars(formatBeratUntukInput($row['berat_badan_aktual'] ?? null)) ?>"
                                                        placeholder=""
                                                        aria-label="Berat badan aktual dalam kilogram"
                                                        data-form-id="<?= htmlspecialchars($form_id) ?>"
                                                        data-range-min="<?= $range_berat['min'] === null ? '' : htmlspecialchars((string)$range_berat['min']) ?>"
                                                        data-range-max="<?= $range_berat['max'] === null ? '' : htmlspecialchars((string)$range_berat['max']) ?>"
                                                        data-min-exclusive="<?= !empty($range_berat['min_exclusive']) ? '1' : '0' ?>"
                                                        class="weight-input w-24 bg-inputbg border border-bordergray rounded-xl p-2 text-center text-white focus:outline-none focus:border-kempo_red shadow-inner"
                                                    >
                                                </td>

                                                <td data-label="Status Timbang" class="py-3.5 px-4 text-center">
                                                    <select
                                                        form="<?= htmlspecialchars($form_id) ?>"
                                                        name="status_timbang"
                                                        data-form-id="<?= htmlspecialchars($form_id) ?>"
                                                        class="status-select bg-inputbg border border-bordergray rounded-xl p-2 text-gray-200 focus:outline-none focus:border-kempo_red cursor-pointer"
                                                    >
                                                        <?php foreach(['Belum Timbang','Lulus','Tidak Lulus','Gagal','Naik Kelas','Turun Kelas'] as $opsi): ?>
                                                            <option value="<?= htmlspecialchars($opsi) ?>" <?= (($row['status_timbang'] ?? '') === $opsi) ? 'selected' : '' ?>>
                                                                <?= htmlspecialchars($opsi === 'Gagal' ? 'Gagal (Coret)' : $opsi) ?>
                                                            </option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                </td>

                                                <td data-label="Aksi" class="py-3.5 px-4 text-center">
                                                    <button
                                                        form="<?= htmlspecialchars($form_id) ?>"
                                                        type="submit"
                                                        data-form-id="<?= htmlspecialchars($form_id) ?>"
                                                        data-saved="<?= $sudah_timbang ? '1' : '0' ?>"
                                                        class="save-button <?= $sudah_timbang ? 'bg-emerald-600 hover:bg-emerald-500' : 'bg-kempo_red hover:bg-kempo_red_hover' ?> active:scale-95 text-white py-2 px-4 rounded-xl uppercase transition"
                                                    >
                                                        <?= $sudah_timbang ? 'SUDAH TIMBANG' : 'SIMPAN' ?>
                                                    </button>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </section>

                    <?php endforeach; ?>
                </div>

            <?php endif; ?>

        </div>
    </main>

<script>
function updateTimbangRekap(gender) {
    if (gender !== 'putra' && gender !== 'putri') return;

    const rows = Array.from(document.querySelectorAll('tr[data-gender-row="' + gender + '"]'));
    let sudah = 0, belum = 0, lulus = 0, tidak = 0;

    rows.forEach(function (row) {
        const button = row.querySelector('.save-button');
        const status = row.querySelector('.status-select');
        const tersimpan = button && button.dataset.saved === '1';

        if (tersimpan) {
            sudah++;
            if (status && status.value === 'Lulus') lulus++;
            else tidak++;
        } else {
            belum++;
        }
    });

    const wrap = document.getElementById('timbangRekap');
    const title = document.getElementById('timbangRekapTitle');
    if (wrap) wrap.classList.remove('hidden');
    if (title) title.textContent = gender === 'putra' ? 'RANDORI PUTRA' : 'RANDORI PUTRI';

    const map = {rekapSudah:sudah, rekapBelum:belum, rekapLulus:lulus, rekapTidak:tidak};
    Object.keys(map).forEach(function (id) {
        const el = document.getElementById(id);
        if (el) el.textContent = String(map[id]);
    });
}

function showGender(gender) {
    const valid = gender === 'putra' || gender === 'putri';
    if (!valid) return;

    document.querySelectorAll('[data-gender-section]').forEach(function (section) {
        section.classList.toggle('hidden', section.dataset.genderSection !== gender);
    });

    const hint = document.getElementById('genderHint');
    if (hint) hint.classList.add('hidden');

    const putra = document.getElementById('genderPutra');
    const putri = document.getElementById('genderPutri');
    if (putra) putra.classList.toggle('active', gender === 'putra');
    if (putri) putri.classList.toggle('active', gender === 'putri');

    try { localStorage.setItem('masskenshi_timbang_gender', gender); } catch (e) {}
    updateTimbangRekap(gender);
}

(function () {
    function normalizeWeightInput(input) {
        let value = String(input.value || '');

        // Titik dan koma sama-sama diterima, lalu tampilan dinormalisasi ke koma.
        value = value.replace(/\s+/g, '').replace(/\./g, ',');
        value = value.replace(/[^\d,]/g, '');

        const firstComma = value.indexOf(',');
        if (firstComma !== -1) {
            const integerPart = value.slice(0, firstComma).replace(/,/g, '').slice(0, 3);
            const decimalPart = value.slice(firstComma + 1).replace(/,/g, '').slice(0, 2);
            value = integerPart + ',' + decimalPart;
        } else {
            value = value.replace(/,/g, '').slice(0, 3);
        }

        input.value = value;
    }

    function numericWeight(input) {
        const raw = String(input.value || '').trim().replace(',', '.');
        const n = Number(raw);
        return Number.isFinite(n) ? n : 0;
    }

    function isInClassRange(input, weight) {
        if (!(weight > 0)) return false;

        const minRaw = String(input.dataset.rangeMin || '').trim();
        const maxRaw = String(input.dataset.rangeMax || '').trim();
        const min = minRaw === '' ? null : Number(minRaw);
        const max = maxRaw === '' ? null : Number(maxRaw);
        const minExclusive = input.dataset.minExclusive === '1';

        // Kalau nama kelas tidak mengandung range yang bisa dibaca, jangan auto-ubah status.
        if (min === null && max === null) return false;

        if (min !== null) {
            if (minExclusive ? !(weight > min) : !(weight >= min)) return false;
        }
        if (max !== null && !(weight <= max)) return false;

        return true;
    }

    function getFormParts(formId) {
        return {
            status: document.querySelector('.status-select[data-form-id="' + CSS.escape(formId) + '"]'),
            button: document.querySelector('.save-button[data-form-id="' + CSS.escape(formId) + '"]')
        };
    }

    function markDirty(formId) {
        const parts = getFormParts(formId);
        if (!parts.button) return;
        parts.button.textContent = 'SIMPAN';
        parts.button.dataset.saved = '0';
        parts.button.classList.remove('bg-emerald-600', 'hover:bg-emerald-500');
        parts.button.classList.add('bg-kempo_red', 'hover:bg-kempo_red_hover');
        const row = parts.button.closest('tr[data-gender-row]');
        if (row) updateTimbangRekap(row.dataset.genderRow || '');
    }

    function autoStatusFromWeight(input) {
        const formId = input.dataset.formId || '';
        const parts = getFormParts(formId);
        if (!parts.status) return;

        const weight = numericWeight(input);
        const autoStatuses = ['Belum Timbang', 'Lulus', 'Tidak Lulus'];

        // Status manual Gagal / Naik Kelas / Turun Kelas tidak ditimpa otomatis.
        if (!autoStatuses.includes(parts.status.value)) return;

        if (!(weight > 0)) {
            parts.status.value = 'Belum Timbang';
            parts.status.dataset.autoLulus = '0';
            return;
        }

        if (isInClassRange(input, weight)) {
            parts.status.value = 'Lulus';
            parts.status.dataset.autoLulus = '1';
        } else {
            parts.status.value = 'Tidak Lulus';
            parts.status.dataset.autoLulus = '0';
        }
    }

    document.querySelectorAll('.weight-input').forEach(function (input) {
        input.addEventListener('input', function () {
            normalizeWeightInput(input);
            autoStatusFromWeight(input);
            markDirty(input.dataset.formId || '');
        });

        input.addEventListener('paste', function () {
            setTimeout(function () {
                normalizeWeightInput(input);
                autoStatusFromWeight(input);
                markDirty(input.dataset.formId || '');
            }, 0);
        });

        input.addEventListener('blur', function () {
            normalizeWeightInput(input);
            autoStatusFromWeight(input);
        });
    });

    document.querySelectorAll('.status-select').forEach(function (select) {
        select.addEventListener('change', function () {
            markDirty(select.dataset.formId || '');
        });
    });

    // Setelah SIMPAN/reload, kembali ke kelompok yang terakhir dipilih.
    try {
        const remembered = localStorage.getItem('masskenshi_timbang_gender');
        if (remembered === 'putra' || remembered === 'putri') {
            showGender(remembered);
        }
    } catch (e) {}
})();
</script>

</body>
</html>
