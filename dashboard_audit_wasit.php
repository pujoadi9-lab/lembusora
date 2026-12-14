<?php
/**
 * dashboard_audit_wasit.php
 * Dashboard ringkas Audit & Mutu Juri EMBU
 * Sumber analisis mengikuti logika audit_grafik_wasit.php:
 * - identitas juri berdasarkan login pada wasit_auth.php
 * - deviasi nilai dibanding median juri lain pada penampilan yang sama
 * - screening pola juri terhadap kontingen
 */
session_start();
require_once 'config.php';

// Dashboard ini sengaja dibuat dapat diakses langsung tanpa login admin.
// Proteksi login pada halaman admin lain tetap tidak berubah.

$kelas_id_terpilih = isset($_GET['kelas_id']) ? (int)$_GET['kelas_id'] : 0;
$court_id_terpilih = isset($_GET['court_id']) ? max(0, (int)$_GET['court_id']) : 0;

// -----------------------------------------------------------------------------
// DAFTAR COURT / MATRAS AKTIF
// Mengikuti konfigurasi yang sama dengan portal wasit, dengan fallback aman.
// -----------------------------------------------------------------------------
$jumlah_court = 0;
try {
    $stCourtCfg = $pdo->query("SELECT jumlah_court FROM config_jadwal WHERE id = 1 LIMIT 1");
    $jumlah_court = (int)($stCourtCfg ? $stCourtCfg->fetchColumn() : 0);
} catch (\Throwable $e) {}

if ($jumlah_court < 1) {
    try {
        $stCourtMax = $pdo->query("SELECT MAX(court) FROM rundown_detail");
        $jumlah_court = (int)($stCourtMax ? $stCourtMax->fetchColumn() : 0);
    } catch (\Throwable $e) {}
}
if ($jumlah_court < 1) $jumlah_court = 2;

$list_court = [];
for ($i = 1; $i <= $jumlah_court; $i++) {
    $list_court[] = [
        'id' => $i,
        'matras' => chr(64 + $i),
        'label' => 'COURT ' . $i . ' / MATRAS ' . chr(64 + $i),
    ];
}

// Bila parameter court di URL tidak lagi tersedia pada konfigurasi, kembalikan ke semua court.
if ($court_id_terpilih > $jumlah_court) $court_id_terpilih = 0;

// -----------------------------------------------------------------------------
// KOMPATIBILITAS LOG IDENTITAS JURI
// -----------------------------------------------------------------------------
try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS wasit_sessions_log (
        id INT AUTO_INCREMENT PRIMARY KEY,
        court_kode VARCHAR(50) NOT NULL,
        posisi_wasit VARCHAR(50) NOT NULL,
        nama_wasit VARCHAR(255) NOT NULL,
        posisi_juri INT NULL,
        session_token VARCHAR(128) NULL,
        login_at DATETIME NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        KEY idx_wasit_audit (court_kode, posisi_juri, login_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    try { $pdo->exec("ALTER TABLE wasit_sessions_log ADD COLUMN posisi_juri INT NULL"); } catch (\Throwable $e) {}
    try { $pdo->exec("ALTER TABLE wasit_sessions_log ADD COLUMN session_token VARCHAR(128) NULL"); } catch (\Throwable $e) {}
    try { $pdo->exec("ALTER TABLE wasit_sessions_log ADD COLUMN login_at DATETIME NULL"); } catch (\Throwable $e) {}
} catch (\Throwable $e) {}

function dashHasColumn(PDO $pdo, string $table, string $column): bool {
    try {
        $st = $pdo->prepare("SHOW COLUMNS FROM `$table` LIKE ?");
        $st->execute([$column]);
        return (bool)$st->fetch(PDO::FETCH_ASSOC);
    } catch (\Throwable $e) {
        return false;
    }
}

function dashMedian(array $values): float {
    $values = array_values(array_map('floatval', $values));
    if (!$values) return 0.0;
    sort($values, SORT_NUMERIC);
    $n = count($values);
    $mid = intdiv($n, 2);
    return ($n % 2 === 1) ? $values[$mid] : (($values[$mid - 1] + $values[$mid]) / 2);
}

function dashParseScores(?string $json): array {
    if (!$json) return [];
    $rows = json_decode($json, true);
    if (!is_array($rows)) return [];
    $scores = [];
    foreach ($rows as $row) {
        $pos = (int)($row['juri'] ?? $row['posisi'] ?? 0);
        if ($pos < 1 || $pos > 5) continue;
        $value = array_key_exists('subtotal', $row)
            ? (float)$row['subtotal']
            : ((float)($row['komposisi'] ?? 0) + (float)($row['teknik'] ?? 0));
        if ($value > 0) $scores[$pos] = $value;
    }
    ksort($scores);
    return $scores;
}

function dashIdentityKey(string $name, int $pos): string {
    $name = function_exists('mb_strtolower') ? mb_strtolower(trim($name), 'UTF-8') : strtolower(trim($name));
    return $name . '|j' . $pos;
}

function dashResolveJudge(PDO $pdo, int $court, int $pos, ?string $refTime, string $timeExpr, bool $hasPos): array {
    $courtKode = 'COURT-' . max(1, $court);
    $likePos = 'JURI ' . $pos . '%';
    $selectTime = $timeExpr !== '' ? "$timeExpr AS waktu_login" : 'NULL AS waktu_login';
    $posWhere = $hasPos ? '(posisi_juri = ? OR posisi_wasit LIKE ?)' : 'posisi_wasit LIKE ?';

    if ($refTime && $timeExpr !== '') {
        try {
            $sql = "SELECT nama_wasit, $selectTime FROM wasit_sessions_log
                    WHERE court_kode = ? AND $posWhere AND $timeExpr IS NOT NULL AND $timeExpr <= ?
                    ORDER BY $timeExpr DESC, id DESC LIMIT 1";
            $st = $pdo->prepare($sql);
            $params = $hasPos ? [$courtKode, $pos, $likePos, $refTime] : [$courtKode, $likePos, $refTime];
            $st->execute($params);
            $r = $st->fetch(PDO::FETCH_ASSOC);
            if ($r && trim((string)$r['nama_wasit']) !== '') {
                return ['nama' => trim($r['nama_wasit']), 'source' => 'time_match', 'waktu_login' => $r['waktu_login'] ?? null];
            }
        } catch (\Throwable $e) {}
    }

    try {
        $sql = "SELECT nama_wasit, $selectTime FROM wasit_sessions_log
                WHERE court_kode = ? AND $posWhere ORDER BY id DESC LIMIT 1";
        $st = $pdo->prepare($sql);
        $params = $hasPos ? [$courtKode, $pos, $likePos] : [$courtKode, $likePos];
        $st->execute($params);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        if ($r && trim((string)$r['nama_wasit']) !== '') {
            return ['nama' => trim($r['nama_wasit']), 'source' => 'fallback_latest', 'waktu_login' => $r['waktu_login'] ?? null];
        }
    } catch (\Throwable $e) {}

    return ['nama' => 'Juri ' . $pos, 'source' => 'missing', 'waktu_login' => null];
}

function dashKontingenName($name): string {
    $name = trim((string)$name);
    return ($name === '' || $name === '-') ? 'Belum tercatat' : $name;
}

function dashStatusBadge(string $status): string {
    return match ($status) {
        'PERLU REVIU' => 'bg-red-500/15 text-red-300 border-red-500/40',
        'PERLU DIPANTAU', 'PERLU PERHATIAN' => 'bg-amber-500/15 text-amber-300 border-amber-500/40',
        'DATA TERBATAS' => 'bg-slate-500/15 text-slate-300 border-slate-500/40',
        default => 'bg-emerald-500/15 text-emerald-300 border-emerald-500/40',
    };
}

$hasLoginAt = dashHasColumn($pdo, 'wasit_sessions_log', 'login_at');
$hasCreatedAt = dashHasColumn($pdo, 'wasit_sessions_log', 'created_at');
$hasPosisiJuri = dashHasColumn($pdo, 'wasit_sessions_log', 'posisi_juri');
$timeExpr = $hasLoginAt && $hasCreatedAt ? 'COALESCE(login_at, created_at)' : ($hasLoginAt ? 'login_at' : ($hasCreatedAt ? 'created_at' : ''));

// -----------------------------------------------------------------------------
// FILTER KELAS
// -----------------------------------------------------------------------------
try {
    $st = $pdo->query("SELECT id, nama_kategori
                       FROM master_kelas
                       WHERE LOWER(COALESCE(jenis_lomba,'')) = 'embu'
                          OR LOWER(COALESCE(nama_kategori,'')) LIKE '%embu%'
                       ORDER BY nama_kategori ASC");
    $list_kelas = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (\Throwable $e) {
    $list_kelas = [];
}

$scope_label = 'Semua Kelas EMBU';
foreach ($list_kelas as $kls) {
    if ((int)$kls['id'] === $kelas_id_terpilih) {
        $scope_label = $kls['nama_kategori'];
        break;
    }
}

$court_scope_label = $court_id_terpilih > 0
    ? ('Court ' . $court_id_terpilih . ' / Matras ' . chr(64 + $court_id_terpilih))
    : 'Semua Court / Matras';
$combined_scope_label = $scope_label . ' · ' . $court_scope_label;

// -----------------------------------------------------------------------------
// AMBIL HASIL TERAKHIR PER PARTAI EMBU
// -----------------------------------------------------------------------------
$match_rows = [];
$judge_metrics = [];
$judge_baseline = [];
$judge_kontingen = [];
$kontingen_flags = [];
$total_observasi = 0;
$total_identitas_verified = 0;
$total_identitas = 0;

try {
    $sql = "SELECT he.*, rd.urutan, rd.court, rd.atlet_merah, rd.atlet_putih,
                   rd.kontingen_merah, rd.kontingen_putih, rd.master_kelas_id,
                   mk.nama_kategori
            FROM hasil_embu he
            INNER JOIN (
                SELECT peserta_id, MAX(id) AS max_id
                FROM hasil_embu
                GROUP BY peserta_id
            ) hx ON hx.max_id = he.id
            INNER JOIN rundown_detail rd ON rd.id = he.peserta_id
            LEFT JOIN master_kelas mk ON mk.id = rd.master_kelas_id
            WHERE (LOWER(COALESCE(mk.jenis_lomba,'')) = 'embu'
                   OR LOWER(COALESCE(mk.nama_kategori,'')) LIKE '%embu%')";
    $params = [];
    if ($kelas_id_terpilih > 0) {
        $sql .= ' AND rd.master_kelas_id = ?';
        $params[] = $kelas_id_terpilih;
    }
    if ($court_id_terpilih > 0) {
        $sql .= ' AND rd.court = ?';
        $params[] = $court_id_terpilih;
    }
    $sql .= ' ORDER BY rd.court ASC, mk.nama_kategori ASC, rd.urutan ASC, he.id ASC';

    $st = $pdo->prepare($sql);
    $st->execute($params);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);

    foreach ($rows as $row) {
        $scoresMerah = dashParseScores($row['detail_juri_merah'] ?? null);
        $scoresPutih = dashParseScores($row['detail_juri_putih'] ?? null);
        if (count($scoresMerah) < 3 && count($scoresPutih) < 3) continue;

        $court = max(1, (int)($row['court'] ?? 1));
        $refTime = !empty($row['created_at']) ? (string)$row['created_at'] : null;
        $identities = [];
        $judgeNames = [];
        for ($i = 1; $i <= 5; $i++) {
            $identities[$i] = dashResolveJudge($pdo, $court, $i, $refTime, $timeExpr, $hasPosisiJuri);
            $judgeNames[] = $identities[$i]['nama'] . ' (J' . $i . ')';
            $total_identitas++;
            if (($identities[$i]['source'] ?? '') === 'time_match') $total_identitas_verified++;
        }

        $partaiObs = [];
        foreach ([
            ['corner' => 'merah', 'scores' => $scoresMerah, 'kontingen' => dashKontingenName($row['kontingen_merah'] ?? '')],
            ['corner' => 'putih', 'scores' => $scoresPutih, 'kontingen' => dashKontingenName($row['kontingen_putih'] ?? '')]
        ] as $block) {
            $scores = $block['scores'];
            if (count($scores) < 3) continue;

            $maxV = max($scores);
            $minV = min($scores);
            $range = $maxV - $minV;

            foreach ($scores as $pos => $value) {
                $others = $scores;
                unset($others[$pos]);
                if (count($others) < 2) continue;

                $median = dashMedian($others);
                $signed = (float)$value - $median;
                $abs = abs($signed);
                $ident = $identities[$pos] ?? ['nama' => 'Juri '.$pos, 'source' => 'missing'];
                $key = dashIdentityKey($ident['nama'], (int)$pos);

                if (!isset($judge_metrics[$key])) {
                    $judge_metrics[$key] = [
                        'nama' => $ident['nama'], 'posisi' => (int)$pos, 'n' => 0,
                        'abs_total' => 0.0, 'signed_total' => 0.0,
                        'max_count' => 0, 'min_count' => 0,
                        'red_total' => 0.0, 'red_n' => 0,
                        'white_total' => 0.0, 'white_n' => 0,
                    ];
                }
                $jm = &$judge_metrics[$key];
                $jm['n']++;
                $jm['abs_total'] += $abs;
                $jm['signed_total'] += $signed;
                if ($range > 0.0001 && abs($value - $maxV) < 0.0001) $jm['max_count']++;
                if ($range > 0.0001 && abs($value - $minV) < 0.0001) $jm['min_count']++;
                if ($block['corner'] === 'merah') { $jm['red_total'] += $signed; $jm['red_n']++; }
                else { $jm['white_total'] += $signed; $jm['white_n']++; }
                unset($jm);
                $total_observasi++;

                if (!isset($judge_baseline[$key])) {
                    $judge_baseline[$key] = ['nama'=>$ident['nama'], 'posisi'=>(int)$pos, 'signed_total'=>0.0, 'n'=>0];
                }
                $judge_baseline[$key]['signed_total'] += $signed;
                $judge_baseline[$key]['n']++;

                $kontingen = $block['kontingen'];
                if ($kontingen !== 'Belum tercatat') {
                    $kontKey = function_exists('mb_strtolower') ? mb_strtolower($kontingen, 'UTF-8') : strtolower($kontingen);
                    $kontKey = preg_replace('/\s+/', ' ', trim($kontKey));
                    if (!isset($judge_kontingen[$key])) $judge_kontingen[$key] = [];
                    if (!isset($judge_kontingen[$key][$kontKey])) {
                        $judge_kontingen[$key][$kontKey] = [
                            'kontingen'=>$kontingen, 'signed_total'=>0.0, 'abs_total'=>0.0, 'n'=>0, 'matches'=>[]
                        ];
                    }
                    $jk = &$judge_kontingen[$key][$kontKey];
                    $jk['signed_total'] += $signed;
                    $jk['abs_total'] += $abs;
                    $jk['n']++;
                    $jk['matches'][(int)$row['peserta_id']] = true;
                    unset($jk);
                }

                $partaiObs[] = [
                    'nama'=>$ident['nama'], 'posisi'=>(int)$pos, 'kontingen'=>$kontingen,
                    'signed'=>$signed, 'abs'=>$abs
                ];
            }
        }

        usort($partaiObs, fn($a,$b) => $b['abs'] <=> $a['abs']);
        $top = $partaiObs[0] ?? null;
        $status = 'WAJAR';
        $catatan = 'Nilai para juri pada pertandingan ini relatif berdekatan.';
        if ($top) {
            $arah = $top['signed'] >= 0 ? 'lebih tinggi' : 'lebih rendah';
            if ($top['abs'] >= 2.0) {
                $status = 'PERLU REVIU';
                $catatan = $top['nama'].' (Juri '.$top['posisi'].') memberi nilai '.$arah.' sekitar '.number_format($top['abs'],2).' poin dari median juri lain kepada '.$top['kontingen'].'. Sebaiknya cek kembali video/catatan pertandingan.';
            } elseif ($top['abs'] >= 1.0) {
                $status = 'PERLU DIPANTAU';
                $catatan = 'Perbedaan terbesar ada pada '.$top['nama'].' (Juri '.$top['posisi'].') terhadap '.$top['kontingen'].', sekitar '.number_format($top['abs'],2).' poin dari median juri lain.';
            }
        }

        $match_rows[] = [
            'kelas_id'=>(int)$row['master_kelas_id'],
            'kelas'=>(string)($row['nama_kategori'] ?? 'Kelas EMBU'),
            'urutan'=>(int)($row['urutan'] ?? 0),
            'peserta_id'=>(int)$row['peserta_id'],
            'court'=>$court,
            'atlet_merah'=>(string)($row['atlet_merah'] ?? '-'),
            'atlet_putih'=>(string)($row['atlet_putih'] ?? '-'),
            'kontingen_merah'=>dashKontingenName($row['kontingen_merah'] ?? ''),
            'kontingen_putih'=>dashKontingenName($row['kontingen_putih'] ?? ''),
            'juri'=>$judgeNames,
            'status'=>$status,
            'catatan'=>$catatan,
        ];
    }
} catch (\Throwable $e) {
    $dashboard_error = $e->getMessage();
}

// -----------------------------------------------------------------------------
// FINALISASI METRIK JURI
// -----------------------------------------------------------------------------
$judge_stats = [];
foreach ($judge_metrics as $m) {
    $n = max(1, (int)$m['n']);
    $avgAbs = $m['abs_total'] / $n;
    $avgSigned = $m['signed_total'] / $n;
    $extremeRate = (($m['max_count'] + $m['min_count']) / $n) * 100;
    $avgRed = $m['red_n'] > 0 ? $m['red_total'] / $m['red_n'] : null;
    $avgWhite = $m['white_n'] > 0 ? $m['white_total'] / $m['white_n'] : null;
    $biasGap = ($avgRed !== null && $avgWhite !== null) ? $avgRed - $avgWhite : null;

    if ($m['n'] < 4) $status = 'DATA TERBATAS';
    elseif ($avgAbs >= 2.0 || ($biasGap !== null && abs($biasGap) >= 2.0) || $extremeRate >= 75) $status = 'PERLU REVIU';
    elseif ($avgAbs >= 1.0 || ($biasGap !== null && abs($biasGap) >= 1.0) || $extremeRate >= 50) $status = 'PERLU PERHATIAN';
    else $status = 'DALAM BATAS WAJAR';

    $judge_stats[] = $m + [
        'avg_abs_dev'=>$avgAbs,
        'avg_signed_dev'=>$avgSigned,
        'extreme_rate'=>$extremeRate,
        'avg_red_dev'=>$avgRed,
        'avg_white_dev'=>$avgWhite,
        'bias_gap'=>$biasGap,
        'status'=>$status,
    ];
}
usort($judge_stats, function($a,$b){
    $rank=['PERLU REVIU'=>1,'PERLU PERHATIAN'=>2,'DATA TERBATAS'=>3,'DALAM BATAS WAJAR'=>4];
    $ra=$rank[$a['status']]??9; $rb=$rank[$b['status']]??9;
    return $ra === $rb ? ($b['avg_abs_dev'] <=> $a['avg_abs_dev']) : ($ra <=> $rb);
});

// -----------------------------------------------------------------------------
// FINALISASI POLA JURI-KONTINGEN
// -----------------------------------------------------------------------------
foreach ($judge_kontingen as $judgeKey => $byKontingen) {
    $base = $judge_baseline[$judgeKey] ?? null;
    if (!$base || (int)$base['n'] <= 0) continue;

    foreach ($byKontingen as $km) {
        $n = (int)$km['n'];
        if ($n <= 0) continue;
        $avgThis = $km['signed_total'] / $n;
        $otherN = (int)$base['n'] - $n;
        $otherTotal = (float)$base['signed_total'] - (float)$km['signed_total'];
        $avgOther = $otherN > 0 ? $otherTotal / $otherN : null;
        $gap = $avgOther !== null ? $avgThis - $avgOther : null;
        $avgAbs = $km['abs_total'] / $n;

        if ($n < 2 || $otherN < 2 || $gap === null) $status = 'DATA TERBATAS';
        elseif ($n >= 4 && abs($gap) >= 1.5) $status = 'PERLU REVIU';
        elseif ($n >= 3 && abs($gap) >= 0.75) $status = 'PERLU DIPANTAU';
        else $status = 'DALAM BATAS WAJAR';

        if ($gap === null) $catatan = 'Belum cukup pembanding dengan kontingen lain.';
        elseif (abs($gap) < 0.50) $catatan = 'Pola nilai masih dekat dengan kebiasaan juri terhadap kontingen lain.';
        elseif ($gap > 0) $catatan = 'Nilai kepada kontingen ini cenderung '.number_format(abs($gap),2).' poin lebih tinggi dibanding pola juri yang sama terhadap kontingen lain.';
        else $catatan = 'Nilai kepada kontingen ini cenderung '.number_format(abs($gap),2).' poin lebih rendah dibanding pola juri yang sama terhadap kontingen lain.';

        $kontingen_flags[] = [
            'nama'=>$base['nama'], 'posisi'=>$base['posisi'], 'kontingen'=>$km['kontingen'],
            'observasi'=>$n, 'partai'=>count($km['matches']), 'avg_dev'=>$avgThis,
            'avg_abs'=>$avgAbs, 'gap_vs_other'=>$gap, 'status'=>$status, 'catatan'=>$catatan
        ];
    }
}
usort($kontingen_flags, function($a,$b){
    $rank=['PERLU REVIU'=>1,'PERLU DIPANTAU'=>2,'DATA TERBATAS'=>3,'DALAM BATAS WAJAR'=>4];
    $ra=$rank[$a['status']]??9; $rb=$rank[$b['status']]??9;
    return $ra === $rb ? (abs((float)($b['gap_vs_other']??0)) <=> abs((float)($a['gap_vs_other']??0))) : ($ra <=> $rb);
});

// KPI
$total_partai = count($match_rows);
$total_juri = count($judge_stats);
$partai_reviu = count(array_filter($match_rows, fn($x)=>$x['status']==='PERLU REVIU'));
$partai_monitor = count(array_filter($match_rows, fn($x)=>$x['status']==='PERLU DIPANTAU'));
$partai_wajar = max(0, $total_partai - $partai_reviu - $partai_monitor);
$pola_reviu = count(array_filter($kontingen_flags, fn($x)=>$x['status']==='PERLU REVIU'));
$pola_monitor = count(array_filter($kontingen_flags, fn($x)=>$x['status']==='PERLU DIPANTAU'));
$identity_rate = $total_identitas > 0 ? ($total_identitas_verified / $total_identitas * 100) : 0;
$top_kontingen = $kontingen_flags[0] ?? null;

// Chart data
$chart_judge = array_slice($judge_stats, 0, 8);
$chart_kontingen = array_slice(array_values(array_filter($kontingen_flags, fn($x)=>$x['gap_vs_other'] !== null)), 0, 8);

// Kesimpulan ringan
if ($total_partai === 0) {
    $overall_title = 'Belum ada data yang cukup';
    $overall_note = 'Belum ada pertandingan EMBU dengan data penilaian yang cukup untuk ditampilkan.';
    $overall_tone = 'slate';
} elseif ($pola_reviu > 0 || $partai_reviu > 0) {
    $overall_title = 'Ada data yang sebaiknya direviu';
    $overall_note = 'Sebagian pola nilai terlihat cukup berbeda dari panel atau dari kebiasaan juri terhadap kontingen lain. Gunakan dashboard ini sebagai petunjuk awal, lalu cek video dan catatan pertandingan sebelum membuat kesimpulan.';
    $overall_tone = 'red';
} elseif ($pola_monitor > 0 || $partai_monitor > 0) {
    $overall_title = 'Secara umum baik, ada beberapa pola yang perlu dipantau';
    $overall_note = 'Belum terlihat pola yang kuat, tetapi ada beberapa perbedaan nilai yang sebaiknya dipantau pada pertandingan berikutnya.';
    $overall_tone = 'amber';
} else {
    $overall_title = 'Secara umum nilai juri masih berdekatan';
    $overall_note = 'Pada data yang tersedia, belum terlihat pola perbedaan yang cukup kuat. Tetap gunakan audit bersama video dan catatan pertandingan.';
    $overall_tone = 'emerald';
}

$toneClass = [
    'red'=>'border-red-500/40 bg-red-500/10 text-red-200',
    'amber'=>'border-amber-500/40 bg-amber-500/10 text-amber-100',
    'emerald'=>'border-emerald-500/40 bg-emerald-500/10 text-emerald-100',
    'slate'=>'border-slate-600 bg-slate-800/60 text-slate-200'
][$overall_tone];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Audit & Mutu Juri EMBU</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: { sans: ['Inter','ui-sans-serif','system-ui'] },
                    colors: { appbg:'#08111f', card:'#101b2d', line:'#24344c' }
                }
            }
        }
    </script>
    <style>
        html { scroll-behavior: smooth; }
        body { background: radial-gradient(circle at top right, rgba(30,64,175,.18), transparent 28%), #08111f; }
        .glass { background: rgba(16,27,45,.92); backdrop-filter: blur(8px); }
        .scrollbar-thin::-webkit-scrollbar { height: 8px; width: 8px; }
        .scrollbar-thin::-webkit-scrollbar-thumb { background: #334155; border-radius: 999px; }
    </style>
</head>
<body class="text-slate-200 min-h-screen font-sans">

<!-- HEADER MANDIRI TANPA SIDEBAR -->
<header class="sticky top-0 z-40 border-b border-line bg-[#0b1628]/95 backdrop-blur">
    <div class="max-w-[1600px] mx-auto px-4 sm:px-5 lg:px-8 py-3 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div class="min-w-0">
            <div class="text-xs font-black text-white tracking-wide">AUDIT JURI EMBU</div>
            <div class="text-[10px] sm:text-xs text-slate-500 truncate"><?= htmlspecialchars($combined_scope_label) ?></div>
        </div>
        <div class="flex items-center gap-2">
            <a href="audit_grafik_wasit.php" class="inline-flex items-center justify-center rounded-xl border border-slate-700 bg-slate-900 px-3 py-2 text-xs font-bold text-slate-300 hover:text-white hover:border-slate-500 transition">Audit Detail</a>
        </div>
    </div>
</header>

<div class="min-h-screen">
    <main class="max-w-[1600px] mx-auto min-w-0 p-4 sm:p-5 lg:p-8 xl:p-10">
        <!-- HEADER -->
        <section class="mb-6">
            <div class="flex flex-col xl:flex-row xl:items-end justify-between gap-4">
                <div>
                    <div class="inline-flex items-center gap-2 text-[11px] font-bold uppercase tracking-[.2em] text-blue-400 mb-2">
                        <span class="w-2 h-2 rounded-full bg-blue-500 animate-pulse"></span> Monitoring Mutu Penilaian
                    </div>
                    <h1 class="text-2xl sm:text-3xl lg:text-4xl font-black text-white tracking-tight">Dashboard Audit & Mutu Juri EMBU</h1>
                    <p class="text-sm text-slate-400 mt-2 max-w-3xl">Ringkasan pertandingan, konsistensi panel juri, dan pola nilai terhadap kontingen. Indikator digunakan untuk membantu reviu panitia, bukan sebagai bukti kecurangan.</p>
                </div>

                <form method="GET" class="glass border border-line rounded-2xl p-3 w-full xl:w-[620px]">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-[10px] font-black text-slate-500 uppercase tracking-widest mb-1.5">Pilih Court / Matras</label>
                            <select name="court_id" onchange="this.form.submit()" class="w-full bg-[#08111f] border border-slate-700 rounded-xl px-3 py-2.5 text-sm text-white outline-none focus:border-blue-500">
                                <option value="0">Semua Court / Matras</option>
                                <?php foreach ($list_court as $courtOpt): ?>
                                    <option value="<?= (int)$courtOpt['id'] ?>" <?= $court_id_terpilih === (int)$courtOpt['id'] ? 'selected' : '' ?>><?= htmlspecialchars($courtOpt['label']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="block text-[10px] font-black text-slate-500 uppercase tracking-widest mb-1.5">Pilih Kelas EMBU</label>
                            <select name="kelas_id" onchange="this.form.submit()" class="w-full bg-[#08111f] border border-slate-700 rounded-xl px-3 py-2.5 text-sm text-white outline-none focus:border-blue-500">
                                <option value="0">Semua Kelas EMBU</option>
                                <?php foreach ($list_kelas as $kls): ?>
                                    <option value="<?= (int)$kls['id'] ?>" <?= $kelas_id_terpilih === (int)$kls['id'] ? 'selected' : '' ?>><?= htmlspecialchars($kls['nama_kategori']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="mt-2 flex flex-wrap items-center justify-between gap-2 text-[10px] text-slate-500">
                        <span><?= htmlspecialchars($combined_scope_label) ?></span>
                        <?php if ($kelas_id_terpilih > 0 || $court_id_terpilih > 0): ?>
                            <a href="dashboard_audit_wasit.php" class="font-bold text-blue-400 hover:text-blue-300">Reset filter</a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </section>

        <?php if (!empty($dashboard_error)): ?>
        <div class="mb-6 rounded-2xl border border-red-500/40 bg-red-500/10 p-4 text-sm text-red-200">Dashboard mengalami kendala membaca sebagian data: <?= htmlspecialchars($dashboard_error) ?></div>
        <?php endif; ?>

        <!-- KPI -->
        <section class="grid grid-cols-2 lg:grid-cols-4 xl:grid-cols-6 gap-3 sm:gap-4 mb-6">
            <div class="glass border border-line rounded-2xl p-4 sm:p-5 col-span-2 lg:col-span-1">
                <div class="text-[10px] font-black uppercase tracking-widest text-slate-500">Partai dianalisis</div>
                <div class="mt-2 text-3xl font-black text-white"><?= $total_partai ?></div>
                <div class="text-xs text-slate-500 mt-1"><?= htmlspecialchars($combined_scope_label) ?></div>
            </div>
            <div class="glass border border-line rounded-2xl p-4 sm:p-5">
                <div class="text-[10px] font-black uppercase tracking-widest text-emerald-400">Wajar</div>
                <div class="mt-2 text-3xl font-black text-emerald-300"><?= $partai_wajar ?></div>
                <div class="text-xs text-slate-500 mt-1">partai</div>
            </div>
            <div class="glass border border-line rounded-2xl p-4 sm:p-5">
                <div class="text-[10px] font-black uppercase tracking-widest text-amber-400">Dipantau</div>
                <div class="mt-2 text-3xl font-black text-amber-300"><?= $partai_monitor ?></div>
                <div class="text-xs text-slate-500 mt-1">partai</div>
            </div>
            <div class="glass border border-line rounded-2xl p-4 sm:p-5">
                <div class="text-[10px] font-black uppercase tracking-widest text-red-400">Perlu reviu</div>
                <div class="mt-2 text-3xl font-black text-red-300"><?= $partai_reviu ?></div>
                <div class="text-xs text-slate-500 mt-1">partai</div>
            </div>
            <div class="glass border border-line rounded-2xl p-4 sm:p-5">
                <div class="text-[10px] font-black uppercase tracking-widest text-violet-400">Juri terpantau</div>
                <div class="mt-2 text-3xl font-black text-violet-300"><?= $total_juri ?></div>
                <div class="text-xs text-slate-500 mt-1"><?= number_format($total_observasi) ?> observasi nilai</div>
            </div>
            <div class="glass border border-line rounded-2xl p-4 sm:p-5">
                <div class="text-[10px] font-black uppercase tracking-widest text-cyan-400">Identitas cocok waktu</div>
                <div class="mt-2 text-3xl font-black text-cyan-300"><?= number_format($identity_rate,0) ?>%</div>
                <div class="text-xs text-slate-500 mt-1">log login juri</div>
            </div>
        </section>

        <!-- CATATAN UTAMA -->
        <section class="rounded-2xl border p-5 sm:p-6 mb-6 <?= $toneClass ?>">
            <div class="flex flex-col lg:flex-row lg:items-center gap-4 justify-between">
                <div class="max-w-4xl">
                    <div class="text-[10px] font-black uppercase tracking-[.2em] opacity-70 mb-1">Catatan keseluruhan</div>
                    <h2 class="text-lg sm:text-xl font-black text-white"><?= htmlspecialchars($overall_title) ?></h2>
                    <p class="text-sm mt-2 leading-relaxed opacity-90"><?= htmlspecialchars($overall_note) ?></p>
                </div>
                <div class="grid grid-cols-2 gap-2 min-w-[230px]">
                    <div class="rounded-xl bg-black/15 px-3 py-3 text-center">
                        <div class="text-2xl font-black"><?= $pola_reviu ?></div>
                        <div class="text-[10px] uppercase font-bold opacity-70">Pola kontingen direviu</div>
                    </div>
                    <div class="rounded-xl bg-black/15 px-3 py-3 text-center">
                        <div class="text-2xl font-black"><?= $pola_monitor ?></div>
                        <div class="text-[10px] uppercase font-bold opacity-70">Pola dipantau</div>
                    </div>
                </div>
            </div>
        </section>

        <!-- CHARTS -->
        <section class="grid grid-cols-1 xl:grid-cols-3 gap-5 mb-6">
            <div class="glass border border-line rounded-2xl p-4 sm:p-5">
                <div class="mb-4">
                    <h3 class="font-black text-white">Status Pertandingan</h3>
                    <p class="text-xs text-slate-500 mt-1">Ringkasan hasil screening per nomor pertandingan.</p>
                </div>
                <div class="relative h-[260px]"><canvas id="chartStatus"></canvas></div>
            </div>

            <div class="glass border border-line rounded-2xl p-4 sm:p-5 xl:col-span-2">
                <div class="mb-4">
                    <h3 class="font-black text-white">Deviasi Rata-rata Juri</h3>
                    <p class="text-xs text-slate-500 mt-1">Rata-rata selisih absolut terhadap median juri lain. Makin tinggi, makin perlu dilihat konteksnya.</p>
                </div>
                <div class="relative h-[260px]"><canvas id="chartJudge"></canvas></div>
            </div>
        </section>

        <section class="grid grid-cols-1 xl:grid-cols-2 gap-5 mb-6">
            <!-- JURI -->
            <div class="glass border border-line rounded-2xl overflow-hidden">
                <div class="px-5 py-4 border-b border-line flex items-center justify-between gap-3">
                    <div>
                        <h3 class="font-black text-white">Ringkasan Mutu Juri</h3>
                        <p class="text-xs text-slate-500 mt-1">Prioritas tampilan berdasarkan indikator yang paling perlu diperhatikan.</p>
                    </div>
                    <span class="text-[10px] px-2 py-1 rounded-full bg-slate-800 text-slate-400 border border-slate-700"><?= count($judge_stats) ?> juri</span>
                </div>
                <div class="max-h-[430px] overflow-auto scrollbar-thin">
                    <?php if (!$judge_stats): ?>
                        <div class="p-8 text-center text-sm text-slate-500">Belum ada data juri yang cukup.</div>
                    <?php else: ?>
                        <?php foreach ($judge_stats as $js): ?>
                        <div class="p-4 border-b border-line/70 last:border-0 hover:bg-white/[.02]">
                            <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <div class="font-black text-white truncate"><?= htmlspecialchars($js['nama']) ?> <span class="text-slate-500 font-bold">· Juri <?= (int)$js['posisi'] ?></span></div>
                                    <div class="text-xs text-slate-500 mt-1"><?= (int)$js['n'] ?> observasi · ekstrem <?= number_format($js['extreme_rate'],0) ?>%</div>
                                </div>
                                <span class="shrink-0 inline-flex px-2.5 py-1 rounded-full border text-[10px] font-black <?= dashStatusBadge($js['status']) ?>"><?= htmlspecialchars($js['status']) ?></span>
                            </div>
                            <div class="mt-3 grid grid-cols-3 gap-2 text-center">
                                <div class="rounded-lg bg-slate-950/60 p-2"><div class="text-[9px] uppercase text-slate-500">Deviasi</div><div class="text-sm font-black text-white"><?= number_format($js['avg_abs_dev'],2) ?></div></div>
                                <div class="rounded-lg bg-slate-950/60 p-2"><div class="text-[9px] uppercase text-slate-500">Merah</div><div class="text-sm font-black <?= ($js['avg_red_dev'] ?? 0) >= 0 ? 'text-red-300':'text-slate-300' ?>"><?= $js['avg_red_dev']===null?'-':(($js['avg_red_dev']>=0?'+':'').number_format($js['avg_red_dev'],2)) ?></div></div>
                                <div class="rounded-lg bg-slate-950/60 p-2"><div class="text-[9px] uppercase text-slate-500">Putih</div><div class="text-sm font-black text-slate-200"><?= $js['avg_white_dev']===null?'-':(($js['avg_white_dev']>=0?'+':'').number_format($js['avg_white_dev'],2)) ?></div></div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- KONTINGEN -->
            <div class="glass border border-line rounded-2xl overflow-hidden">
                <div class="px-5 py-4 border-b border-line">
                    <h3 class="font-black text-white">Pola Juri terhadap Kontingen</h3>
                    <p class="text-xs text-slate-500 mt-1">Membandingkan pola nilai juri kepada satu kontingen dengan pola juri yang sama kepada kontingen lain.</p>
                </div>
                <div class="p-4">
                    <div class="relative h-[220px]"><canvas id="chartKontingen"></canvas></div>
                </div>
                <div class="max-h-[210px] overflow-auto scrollbar-thin border-t border-line">
                    <?php if (!$kontingen_flags): ?>
                        <div class="p-6 text-center text-sm text-slate-500">Belum cukup data pembanding antar-kontingen.</div>
                    <?php else: ?>
                        <?php foreach (array_slice($kontingen_flags,0,12) as $kf): ?>
                        <div class="px-4 py-3 border-b border-line/70 last:border-0">
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <div class="text-sm font-bold text-white truncate"><?= htmlspecialchars($kf['nama']) ?> <span class="text-slate-500">· J<?= (int)$kf['posisi'] ?></span></div>
                                    <div class="text-xs text-blue-300 mt-0.5 truncate"><?= htmlspecialchars($kf['kontingen']) ?></div>
                                    <div class="text-[11px] text-slate-500 mt-1"><?= htmlspecialchars($kf['catatan']) ?></div>
                                </div>
                                <span class="shrink-0 inline-flex px-2 py-1 rounded-full border text-[9px] font-black <?= dashStatusBadge($kf['status']) ?>"><?= htmlspecialchars($kf['status']) ?></span>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </section>

        <!-- DAFTAR PARTAI -->
        <section class="glass border border-line rounded-2xl overflow-hidden mb-6">
            <div class="px-5 py-4 border-b border-line flex flex-col md:flex-row md:items-center justify-between gap-3">
                <div>
                    <h3 class="font-black text-white">Pertandingan EMBU yang Sudah Dinilai</h3>
                    <p class="text-xs text-slate-500 mt-1">Klik “Lihat Audit” untuk membuka grafik detail dan catatan juri per pertandingan.</p>
                </div>
                <div class="relative w-full md:w-72">
                    <input id="searchMatch" type="search" placeholder="Cari kelas / kontingen / atlet..." class="w-full bg-[#08111f] border border-slate-700 rounded-xl pl-10 pr-3 py-2.5 text-sm text-white outline-none focus:border-blue-500">
                    <svg class="absolute left-3 top-3 w-4 h-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m21 21-4.35-4.35m1.35-5.65a7 7 0 1 1-14 0 7 7 0 0 1 14 0Z"/></svg>
                </div>
            </div>

            <!-- DESKTOP TABLE -->
            <div class="hidden lg:block overflow-x-auto scrollbar-thin">
                <table class="w-full text-sm" id="matchTable">
                    <thead class="bg-slate-950/60 text-[10px] uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="text-left px-4 py-3">Pertandingan</th>
                            <th class="text-left px-4 py-3">Kontingen</th>
                            <th class="text-left px-4 py-3">Panel Juri</th>
                            <th class="text-left px-4 py-3">Status</th>
                            <th class="text-left px-4 py-3">Catatan</th>
                            <th class="text-right px-4 py-3">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($match_rows as $mr): ?>
                        <tr class="match-row border-t border-line/70 hover:bg-white/[.02]" data-search="<?= htmlspecialchars(strtolower($mr['kelas'].' '.$mr['atlet_merah'].' '.$mr['atlet_putih'].' '.$mr['kontingen_merah'].' '.$mr['kontingen_putih'].' '.implode(' ',$mr['juri'])), ENT_QUOTES, 'UTF-8') ?>">
                            <td class="px-4 py-4 align-top min-w-[220px]">
                                <div class="font-black text-white"><?= htmlspecialchars($mr['kelas']) ?></div>
                                <div class="text-xs text-slate-500 mt-1">Partai #<?= (int)$mr['urutan'] ?> · Court <?= (int)$mr['court'] ?></div>
                                <div class="text-xs text-slate-300 mt-2"><?= htmlspecialchars($mr['atlet_merah']) ?><?= ($mr['atlet_putih'] && $mr['atlet_putih']!=='-') ? ' vs '.htmlspecialchars($mr['atlet_putih']) : '' ?></div>
                            </td>
                            <td class="px-4 py-4 align-top min-w-[180px]">
                                <div class="text-red-300 font-bold">M: <?= htmlspecialchars($mr['kontingen_merah']) ?></div>
                                <div class="text-slate-200 font-bold mt-1">P: <?= htmlspecialchars($mr['kontingen_putih']) ?></div>
                            </td>
                            <td class="px-4 py-4 align-top min-w-[220px]"><div class="text-xs text-slate-400 leading-5"><?= htmlspecialchars(implode(' · ', $mr['juri'])) ?></div></td>
                            <td class="px-4 py-4 align-top"><span class="inline-flex px-2.5 py-1 rounded-full border text-[10px] font-black <?= dashStatusBadge($mr['status']) ?>"><?= htmlspecialchars($mr['status']) ?></span></td>
                            <td class="px-4 py-4 align-top min-w-[300px]"><div class="text-xs text-slate-400 leading-relaxed"><?= htmlspecialchars($mr['catatan']) ?></div></td>
                            <td class="px-4 py-4 align-top text-right">
                                <a href="audit_grafik_wasit.php?kelas_id=<?= (int)$mr['kelas_id'] ?>&peserta_id=<?= (int)$mr['peserta_id'] ?>" class="inline-flex items-center gap-1.5 whitespace-nowrap bg-blue-600 hover:bg-blue-500 text-white text-xs font-black px-3 py-2 rounded-lg transition">Lihat Audit</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <?php if (!$match_rows): ?><div class="p-10 text-center text-slate-500">Belum ada pertandingan EMBU yang sudah memiliki penilaian lengkap.</div><?php endif; ?>
            </div>

            <!-- MOBILE CARDS -->
            <div class="lg:hidden divide-y divide-line" id="matchCards">
                <?php if (!$match_rows): ?>
                    <div class="p-10 text-center text-sm text-slate-500">Belum ada pertandingan EMBU yang sudah memiliki penilaian lengkap.</div>
                <?php endif; ?>
                <?php foreach ($match_rows as $mr): ?>
                <article class="match-card p-4" data-search="<?= htmlspecialchars(strtolower($mr['kelas'].' '.$mr['atlet_merah'].' '.$mr['atlet_putih'].' '.$mr['kontingen_merah'].' '.$mr['kontingen_putih'].' '.implode(' ',$mr['juri'])), ENT_QUOTES, 'UTF-8') ?>">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <div class="font-black text-white text-sm"><?= htmlspecialchars($mr['kelas']) ?></div>
                            <div class="text-[11px] text-slate-500 mt-1">Partai #<?= (int)$mr['urutan'] ?> · Court <?= (int)$mr['court'] ?></div>
                        </div>
                        <span class="shrink-0 inline-flex px-2 py-1 rounded-full border text-[9px] font-black <?= dashStatusBadge($mr['status']) ?>"><?= htmlspecialchars($mr['status']) ?></span>
                    </div>
                    <div class="mt-3 rounded-xl bg-slate-950/50 p-3 text-xs">
                        <div class="text-red-300"><b>Merah:</b> <?= htmlspecialchars($mr['atlet_merah']) ?> · <?= htmlspecialchars($mr['kontingen_merah']) ?></div>
                        <?php if ($mr['atlet_putih'] && $mr['atlet_putih'] !== '-'): ?><div class="text-slate-200 mt-1"><b>Putih:</b> <?= htmlspecialchars($mr['atlet_putih']) ?> · <?= htmlspecialchars($mr['kontingen_putih']) ?></div><?php endif; ?>
                    </div>
                    <p class="text-xs text-slate-400 mt-3 leading-relaxed"><?= htmlspecialchars($mr['catatan']) ?></p>
                    <details class="mt-3 text-xs text-slate-500">
                        <summary class="cursor-pointer font-bold text-slate-400">Lihat panel juri</summary>
                        <div class="mt-2 leading-5"><?= htmlspecialchars(implode(' · ', $mr['juri'])) ?></div>
                    </details>
                    <a href="audit_grafik_wasit.php?kelas_id=<?= (int)$mr['kelas_id'] ?>&peserta_id=<?= (int)$mr['peserta_id'] ?>" class="mt-4 w-full inline-flex justify-center items-center bg-blue-600 hover:bg-blue-500 text-white text-xs font-black px-3 py-2.5 rounded-xl transition">Buka Audit Detail</a>
                </article>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="rounded-2xl border border-blue-900/40 bg-blue-950/20 p-4 sm:p-5 text-xs sm:text-sm text-slate-400 leading-relaxed">
            <b class="text-blue-300">Cara membaca dashboard:</b> perbedaan nilai dibandingkan dengan median juri lain pada penampilan yang sama. Analisis kontingen kemudian membandingkan pola juri terhadap satu kontingen dengan pola juri yang sama terhadap kontingen lain. Status “Perlu Reviu” atau “Perlu Dipantau” adalah tanda untuk melakukan pemeriksaan lebih lanjut, bukan kesimpulan bahwa juri melakukan kecurangan atau berpihak.
        </section>
    </main>
</div>

<script>
const statusData = {
    wajar: <?= (int)$partai_wajar ?>,
    monitor: <?= (int)$partai_monitor ?>,
    reviu: <?= (int)$partai_reviu ?>
};

const judgeLabels = <?= json_encode(array_map(fn($x)=>$x['nama'].' · J'.$x['posisi'], $chart_judge), JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) ?>;
const judgeDev = <?= json_encode(array_map(fn($x)=>round((float)$x['avg_abs_dev'],2), $chart_judge)) ?>;

const kontLabels = <?= json_encode(array_map(fn($x)=>$x['nama'].' → '.$x['kontingen'], $chart_kontingen), JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) ?>;
const kontGap = <?= json_encode(array_map(fn($x)=>round((float)($x['gap_vs_other']??0),2), $chart_kontingen)) ?>;

Chart.defaults.color = '#94a3b8';
Chart.defaults.borderColor = '#24344c';

new Chart(document.getElementById('chartStatus'), {
    type: 'doughnut',
    data: {
        labels: ['Wajar','Dipantau','Perlu Reviu'],
        datasets: [{ data: [statusData.wajar,statusData.monitor,statusData.reviu], backgroundColor:['#10b981','#f59e0b','#ef4444'], borderWidth:0 }]
    },
    options: {
        responsive:true, maintainAspectRatio:false, cutout:'68%',
        plugins:{ legend:{ position:'bottom', labels:{ boxWidth:10, usePointStyle:true, pointStyle:'circle' } } }
    }
});

new Chart(document.getElementById('chartJudge'), {
    type:'bar',
    data:{ labels:judgeLabels, datasets:[{ label:'Deviasi rata-rata', data:judgeDev, backgroundColor:'#3b82f6', borderRadius:7, maxBarThickness:34 }] },
    options:{
        indexAxis:'y', responsive:true, maintainAspectRatio:false,
        scales:{ x:{ beginAtZero:true, grid:{ color:'#1e293b' }, ticks:{ callback:v=>Number(v).toFixed(1) } }, y:{ grid:{ display:false } } },
        plugins:{ legend:{ display:false }, tooltip:{ callbacks:{ label:c=>' Deviasi: '+Number(c.raw).toFixed(2)+' poin' } } }
    }
});

new Chart(document.getElementById('chartKontingen'), {
    type:'bar',
    data:{ labels:kontLabels, datasets:[{ label:'Gap vs kontingen lain', data:kontGap, backgroundColor:kontGap.map(v=>v>=0?'#8b5cf6':'#64748b'), borderRadius:6, maxBarThickness:28 }] },
    options:{
        indexAxis:'y', responsive:true, maintainAspectRatio:false,
        scales:{ x:{ grid:{ color:'#1e293b' }, ticks:{ callback:v=>(v>0?'+':'')+Number(v).toFixed(1) } }, y:{ grid:{ display:false } } },
        plugins:{ legend:{ display:false }, tooltip:{ callbacks:{ label:c=>' Gap: '+(c.raw>=0?'+':'')+Number(c.raw).toFixed(2)+' poin' } } }
    }
});

const search = document.getElementById('searchMatch');
if (search) {
    search.addEventListener('input', function(){
        const q = this.value.trim().toLowerCase();
        document.querySelectorAll('.match-row,.match-card').forEach(el => {
            el.style.display = (el.dataset.search || '').includes(q) ? '' : 'none';
        });
    });
}

</script>
</body>
</html>
