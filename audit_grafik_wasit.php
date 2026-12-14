<?php
// audit_grafik_wasit.php
// MASSKENSHI V4 - EMBU DISPLAY SEMANTIC FIX
// MASSKENSHI V3 - 3/5 JURI AUTHORITATIVE
session_start();
require_once 'config.php';

// ============================================================
// V3 AUTHORITATIVE JUMLAH JURI EMBU
// Sumber utama: pengaturan_sistem.jumlah_juri_embu
// Fallback aman: 5
// ============================================================
$jumlah_juri_embu_aktif = 5;
try {
    $stJuri = $pdo->query("SELECT jumlah_juri_embu FROM pengaturan_sistem LIMIT 1");
    $jv = (int)$stJuri->fetchColumn();
    if (in_array($jv, [3,5], true)) $jumlah_juri_embu_aktif = $jv;
} catch (Throwable $e) {
    $jumlah_juri_embu_aktif = 5;
}

// Akses audit:
// - Admin: dapat melihat seluruh Court.
// - Koordinator Wasit: read-only dan terkunci pada Court yang dipilih saat login.
$is_admin_audit = !empty($_SESSION['admin_logged_in']);
$koordinator_auth = $_SESSION['koordinator_wasit_auth'] ?? null;
$is_special_audit = is_array($koordinator_auth) && !empty($koordinator_auth['is_logged_in']);
$audit_role = $is_special_audit ? strtolower(trim((string)($koordinator_auth['role'] ?? 'koordinator'))) : '';
$is_abritase_audit = $is_special_audit && $audit_role === 'abritase';
$is_koordinator_audit = $is_special_audit && !$is_abritase_audit;

if (!$is_admin_audit && !$is_special_audit) {
    header('Location: koordinator_wasit_auth.php');
    exit;
}

$audit_court_scope = 0;
$audit_matras_label = '';
$audit_access_label = 'ADMIN · SEMUA COURT';

// Mode akses eksplisit selalu diprioritaskan daripada session Admin lama pada browser.
// - Abritase  : semua Court, read-only.
// - Koordinator: hanya Court yang dipilih saat login.
// - Admin      : semua Court.
if ($is_abritase_audit) {
    $audit_court_scope = 0;
    $audit_matras_label = 'SEMUA';
    $audit_access_label = 'ABRITASE · SEMUA COURT';
} elseif ($is_koordinator_audit) {
    $audit_court_scope = max(1, (int)($koordinator_auth['court_id'] ?? 1));
    $audit_matras_label = (string)($koordinator_auth['matras_label'] ?? chr(64 + min(26, $audit_court_scope)));
    $audit_access_label = 'KOORDINATOR WASIT · COURT ' . $audit_court_scope . ' / MATRAS ' . $audit_matras_label;
}

$kelas_id_terpilih = isset($_GET['kelas_id']) ? (int)$_GET['kelas_id'] : 0;
$peserta_id_terpilih = isset($_GET['peserta_id']) ? (int)$_GET['peserta_id'] : 0;

// -----------------------------------------------------------------------------
// KOMPATIBILITAS LOG IDENTITAS WASIT
// -----------------------------------------------------------------------------
// V2.1 LIVE LITE:
// Halaman audit tidak lagi menjalankan CREATE/ALTER TABLE saat dibuka.
// DDL pada halaman monitoring dapat mengambil metadata lock dan tidak diperlukan
// selama pertandingan. Schema dipasang melalui installer / modul autentikasi.
// Seluruh pembacaan di bawah tetap memiliki fallback bila tabel/kolom lama belum ada.

function auditHasColumn(PDO $pdo, string $table, string $column): bool {
    try {
        $st = $pdo->prepare("SHOW COLUMNS FROM `$table` LIKE ?");
        $st->execute([$column]);
        return (bool)$st->fetch(PDO::FETCH_ASSOC);
    } catch (\Throwable $e) {
        return false;
    }
}


function auditHasTable(PDO $pdo, string $table): bool {
    try {
        $st = $pdo->prepare("SHOW TABLES LIKE ?");
        $st->execute([$table]);
        return (bool)$st->fetchColumn();
    } catch (Throwable $e) {
        return false;
    }
}

function auditSnapshotIdentities(PDO $pdo, int $courtId, int $pesertaId, string $sudut): array {
    $out = [];
    if ($courtId <= 0 || $pesertaId <= 0 || !in_array($sudut, ['merah','putih'], true)) return $out;
    try {
        $st = $pdo->prepare("SELECT posisi_juri, wasit_id, nama_wasit, login_at, captured_at
                             FROM audit_juri_snapshot
                             WHERE court_id = ? AND peserta_id = ? AND sudut = ?
                             ORDER BY posisi_juri ASC");
        $st->execute([$courtId, $pesertaId, $sudut]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $pos = (int)($r['posisi_juri'] ?? 0);
            if ($pos < 1 || $pos > 5) continue;
            $out[$pos] = [
                'nama' => trim((string)($r['nama_wasit'] ?? '')) ?: ('Juri ' . $pos),
                'source' => 'snapshot',
                'waktu_login' => $r['login_at'] ?? null,
                'captured_at' => $r['captured_at'] ?? null,
                'wasit_id' => isset($r['wasit_id']) ? (int)$r['wasit_id'] : null,
            ];
        }
    } catch (Throwable $e) {}
    return $out;
}

function auditResolveCornerIdentities(PDO $pdo, int $courtId, int $pesertaId, string $sudut, ?string $referenceTime, string $timeExpr, bool $hasPosisiJuri, bool $hasSnapshot, int $judgeCount = 5): array {
    $ids = $hasSnapshot ? auditSnapshotIdentities($pdo, $courtId, $pesertaId, $sudut) : [];
    $judgeCount = in_array($judgeCount, [3,5], true) ? $judgeCount : 5;
    for ($i = 1; $i <= $judgeCount; $i++) {
        if (!isset($ids[$i])) {
            $ids[$i] = auditResolveJudgeIdentity($pdo, $courtId, $i, $referenceTime, $timeExpr, $hasPosisiJuri);
        }
    }
    ksort($ids);
    return $ids;
}

function auditAppendTrend(array $scores, string $corner, array $identities, array &$trends, array $meta): void {
    if (count($scores) < 3) return;
    foreach ($scores as $pos => $value) {
        $others = $scores;
        unset($others[$pos]);
        if (count($others) < 2) continue;
        $peerMedian = auditMedian($others);
        $signed = (float)$value - $peerMedian;
        $identity = $identities[$pos] ?? ['nama' => 'Juri '.$pos, 'source' => 'missing'];
        $key = auditIdentityKey((string)$identity['nama'], (int)$pos);
        if (!isset($trends[$key])) {
            $trends[$key] = [
                'nama' => (string)$identity['nama'],
                'posisi' => (int)$pos,
                'points' => [],
                'snapshot_points' => 0,
            ];
        }
        $trends[$key]['points'][] = [
            'label' => '#' . (int)($meta['urutan'] ?? 0) . ' ' . strtoupper(substr($corner,0,1)),
            'value' => round($signed, 2),
            'abs' => round(abs($signed), 2),
            'court' => (int)($meta['court'] ?? 0),
            'kelas' => (string)($meta['kelas'] ?? ''),
            'peserta_id' => (int)($meta['peserta_id'] ?? 0),
        ];
        if (($identity['source'] ?? '') === 'snapshot') $trends[$key]['snapshot_points']++;
    }
}

function auditMedian(array $values): float {
    $values = array_values(array_map('floatval', $values));
    if (!$values) return 0.0;
    sort($values, SORT_NUMERIC);
    $n = count($values);
    $mid = intdiv($n, 2);
    return ($n % 2 === 1) ? $values[$mid] : (($values[$mid - 1] + $values[$mid]) / 2);
}

function auditParseScores(?string $json, int $judgeCount = 5): array {
    if (!$json) return [];
    $rows = json_decode($json, true);
    if (!is_array($rows)) return [];
    $scores = [];
    $judgeCount = in_array($judgeCount, [3,5], true) ? $judgeCount : 5;
    foreach ($rows as $row) {
        $pos = (int)($row['juri'] ?? $row['posisi'] ?? 0);
        if ($pos < 1 || $pos > $judgeCount) continue;
        // EMBU K/T FIX V1:
        // - format baru (kt_version=2): K sudah merupakan total 10 komponen.
        // - format lama: subtotal adalah total 10 komponen; bila subtotal tidak ada,
        //   baru gunakan komposisi + teknik sebagai fallback historis.
        $isKtV2 = (int)($row['kt_version'] ?? 0) >= 2
            || array_key_exists('k_total', $row)
            || array_key_exists('t_teknik', $row);
        if ($isKtV2) {
            $value = (float)($row['k_total'] ?? $row['komposisi'] ?? $row['subtotal'] ?? 0);
        } elseif (array_key_exists('subtotal', $row)) {
            $value = (float)$row['subtotal'];
        } else {
            $value = (float)($row['komposisi'] ?? 0) + (float)($row['teknik'] ?? 0);
        }
        if ($value > 0) $scores[$pos] = $value;
    }
    ksort($scores);
    return $scores;
}

function auditResolveJudgeIdentity(PDO $pdo, int $courtId, int $posisi, ?string $referenceTime, string $timeExpr, bool $hasPosisiJuri): array {
    $courtKode = 'COURT-' . max(1, $courtId);
    $likePos = 'JURI ' . $posisi . '%';
    $selectTime = $timeExpr !== '' ? "$timeExpr AS waktu_login" : "NULL AS waktu_login";
    $posWhere = $hasPosisiJuri ? "(posisi_juri = ? OR posisi_wasit LIKE ?)" : "posisi_wasit LIKE ?";

    if ($referenceTime && $timeExpr !== '') {
        try {
            $sql = "SELECT nama_wasit, posisi_wasit, $selectTime FROM wasit_sessions_log
                    WHERE court_kode = ? AND $posWhere AND $timeExpr IS NOT NULL AND $timeExpr <= ?
                    ORDER BY $timeExpr DESC, id DESC LIMIT 1";
            $st = $pdo->prepare($sql);
            $params = $hasPosisiJuri
                ? [$courtKode, $posisi, $likePos, $referenceTime]
                : [$courtKode, $likePos, $referenceTime];
            $st->execute($params);
            $row = $st->fetch(PDO::FETCH_ASSOC);
            if ($row && trim((string)$row['nama_wasit']) !== '') {
                return [
                    'nama' => trim($row['nama_wasit']),
                    'source' => 'time_match',
                    'waktu_login' => $row['waktu_login'] ?? null
                ];
            }
        } catch (\Throwable $e) {}
    }

    // Fallback hanya untuk data historis yang belum memiliki timestamp login yang memadai.
    // Hasil tetap diberi penanda agar panitia tahu tingkat kepastian identitasnya lebih rendah.
    try {
        $sql = "SELECT nama_wasit, posisi_wasit, $selectTime FROM wasit_sessions_log
                WHERE court_kode = ? AND $posWhere ORDER BY id DESC LIMIT 1";
        $st = $pdo->prepare($sql);
        $params = $hasPosisiJuri ? [$courtKode, $posisi, $likePos] : [$courtKode, $likePos];
        $st->execute($params);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if ($row && trim((string)$row['nama_wasit']) !== '') {
            return [
                'nama' => trim($row['nama_wasit']),
                'source' => 'fallback_latest',
                'waktu_login' => $row['waktu_login'] ?? null
            ];
        }
    } catch (\Throwable $e) {}

    return ['nama' => 'Juri ' . $posisi . ' - identitas belum ditemukan', 'source' => 'missing', 'waktu_login' => null];
}


function auditIdentityKey(string $name, int $posisi): string {
    $normalized = function_exists('mb_strtolower') ? mb_strtolower(trim($name), 'UTF-8') : strtolower(trim($name));
    return $normalized . '|j' . $posisi;
}

function auditInitMetric(string $nama, int $posisi): array {
    return [
        'nama' => $nama,
        'posisi' => $posisi,
        'observasi' => 0,
        'max_count' => 0,
        'min_count' => 0,
        'abs_dev_total' => 0.0,
        'signed_dev_total' => 0.0,
        'red_signed_total' => 0.0,
        'red_n' => 0,
        'white_signed_total' => 0.0,
        'white_n' => 0,
        'verified_count' => 0,
        'fallback_count' => 0,
    ];
}

function auditApplyCorner(array $scores, string $corner, array $identities, array &$metrics): void {
    if (count($scores) < 3) return;
    $maxVal = max($scores);
    $minVal = min($scores);
    $range = $maxVal - $minVal;

    foreach ($scores as $pos => $value) {
        $others = $scores;
        unset($others[$pos]);
        if (count($others) < 2) continue;
        $peerMedian = auditMedian($others);
        $signed = $value - $peerMedian;
        $absDev = abs($signed);
        $identity = $identities[$pos] ?? ['nama' => 'Juri ' . $pos, 'source' => 'missing'];
        $key = auditIdentityKey($identity['nama'], (int)$pos);
        if (!isset($metrics[$key])) $metrics[$key] = auditInitMetric($identity['nama'], (int)$pos);

        $metrics[$key]['observasi']++;
        $metrics[$key]['abs_dev_total'] += $absDev;
        $metrics[$key]['signed_dev_total'] += $signed;
        if ($range > 0.0001 && abs($value - $maxVal) < 0.0001) $metrics[$key]['max_count']++;
        if ($range > 0.0001 && abs($value - $minVal) < 0.0001) $metrics[$key]['min_count']++;
        if ($corner === 'merah') {
            $metrics[$key]['red_signed_total'] += $signed;
            $metrics[$key]['red_n']++;
        } else {
            $metrics[$key]['white_signed_total'] += $signed;
            $metrics[$key]['white_n']++;
        }
        if (in_array(($identity['source'] ?? ''), ['snapshot','time_match'], true)) $metrics[$key]['verified_count']++;
        elseif (($identity['source'] ?? '') === 'fallback_latest') $metrics[$key]['fallback_count']++;
    }
}

function auditFinalizeMetric(array $m): array {
    $n = max(1, (int)$m['observasi']);
    $m['avg_abs_dev'] = $m['abs_dev_total'] / $n;
    $m['avg_signed_dev'] = $m['signed_dev_total'] / $n;
    $m['extreme_rate'] = (($m['max_count'] + $m['min_count']) / $n) * 100;
    $m['avg_red_dev'] = $m['red_n'] > 0 ? $m['red_signed_total'] / $m['red_n'] : null;
    $m['avg_white_dev'] = $m['white_n'] > 0 ? $m['white_signed_total'] / $m['white_n'] : null;
    $m['bias_gap'] = ($m['avg_red_dev'] !== null && $m['avg_white_dev'] !== null)
        ? $m['avg_red_dev'] - $m['avg_white_dev'] : null;

    // Ambang ini adalah indikator screening internal, bukan vonis kecurangan.
    if ($m['observasi'] < 4) {
        $m['status'] = 'DATA TERBATAS';
        $m['status_class'] = 'slate';
    } elseif ($m['avg_abs_dev'] >= 2.0 || ($m['bias_gap'] !== null && abs($m['bias_gap']) >= 2.0) || $m['extreme_rate'] >= 75) {
        $m['status'] = 'PERLU REVIU';
        $m['status_class'] = 'red';
    } elseif ($m['avg_abs_dev'] >= 1.0 || ($m['bias_gap'] !== null && abs($m['bias_gap']) >= 1.0) || $m['extreme_rate'] >= 50) {
        $m['status'] = 'PERLU PERHATIAN';
        $m['status_class'] = 'amber';
    } else {
        $m['status'] = 'DALAM BATAS WAJAR';
        $m['status_class'] = 'emerald';
    }

    if ($m['bias_gap'] === null || abs($m['bias_gap']) < 0.75) {
        $m['arah_bias'] = 'Tidak tampak kecenderungan pita yang kuat';
    } elseif ($m['bias_gap'] > 0) {
        $m['arah_bias'] = 'Relatif lebih tinggi ke MERAH dibanding pola panel';
    } else {
        $m['arah_bias'] = 'Relatif lebih tinggi ke PUTIH dibanding pola panel';
    }
    return $m;
}

$hasLoginAt = auditHasColumn($pdo, 'wasit_sessions_log', 'login_at');
$hasCreatedAt = auditHasColumn($pdo, 'wasit_sessions_log', 'created_at');
$hasPosisiJuri = auditHasColumn($pdo, 'wasit_sessions_log', 'posisi_juri');
$timeExpr = $hasLoginAt && $hasCreatedAt ? 'COALESCE(login_at, created_at)' : ($hasLoginAt ? 'login_at' : ($hasCreatedAt ? 'created_at' : ''));
$hasAuditSnapshot = auditHasTable($pdo, 'audit_juri_snapshot');

// Daftar kelas Embu
try {
    if ($audit_court_scope > 0) {
        $stmt_kelas = $pdo->prepare("
            SELECT DISTINCT mk.id, mk.nama_kategori
            FROM master_kelas mk
            INNER JOIN rundown_detail rd ON rd.master_kelas_id = mk.id
            WHERE (LOWER(mk.jenis_lomba) = 'embu' OR LOWER(mk.nama_kategori) LIKE '%embu%')
              AND rd.court = ?
            ORDER BY mk.nama_kategori ASC
        ");
        $stmt_kelas->execute([$audit_court_scope]);
    } else {
        $stmt_kelas = $pdo->query("SELECT id, nama_kategori FROM master_kelas WHERE LOWER(jenis_lomba) = 'embu' OR LOWER(nama_kategori) LIKE '%embu%' ORDER BY nama_kategori ASC");
    }
    $list_kelas = $stmt_kelas->fetchAll(PDO::FETCH_ASSOC);
} catch (\Throwable $e) {
    $list_kelas = [];
}

$nama_kelas_terpilih = '';
foreach ($list_kelas as $klsAudit) {
    if ((int)$klsAudit['id'] === $kelas_id_terpilih) {
        $nama_kelas_terpilih = (string)$klsAudit['nama_kategori'];
        break;
    }
}

// Daftar partai kelas terpilih
$list_partai = [];
if ($kelas_id_terpilih > 0) {
    try {
        if ($audit_court_scope > 0) {
            $stmt_partai = $pdo->prepare("SELECT id, urutan, keterangan_partai, atlet_merah, atlet_putih FROM rundown_detail WHERE master_kelas_id = ? AND court = ? ORDER BY urutan ASC");
            $stmt_partai->execute([$kelas_id_terpilih, $audit_court_scope]);
        } else {
            $stmt_partai = $pdo->prepare("SELECT id, urutan, keterangan_partai, atlet_merah, atlet_putih FROM rundown_detail WHERE master_kelas_id = ? ORDER BY urutan ASC");
            $stmt_partai->execute([$kelas_id_terpilih]);
        }
        $list_partai = $stmt_partai->fetchAll(PDO::FETCH_ASSOC);
    } catch (\Throwable $e) {}
}

// -----------------------------------------------------------------------------
// ANALISIS TINGKAT KELAS: pola antar-partai lebih layak untuk screening objektivitas
// -----------------------------------------------------------------------------
$class_metrics = [];
$class_results_count = 0;
$class_observation_count = 0;
if ($kelas_id_terpilih > 0) {
    try {
        $sqlClass = "SELECT he.*, rd.court, rd.atlet_merah, rd.atlet_putih
                     FROM hasil_embu he
                     INNER JOIN rundown_detail rd ON rd.id = he.peserta_id
                     WHERE he.kelas_id = ?";
        $paramsClass = [$kelas_id_terpilih];
        if ($audit_court_scope > 0) {
            $sqlClass .= " AND rd.court = ?";
            $paramsClass[] = $audit_court_scope;
        }
        $sqlClass .= " ORDER BY he.id ASC";
        $stClass = $pdo->prepare($sqlClass);
        $stClass->execute($paramsClass);
        $classRows = $stClass->fetchAll(PDO::FETCH_ASSOC);
        $class_results_count = count($classRows);

        foreach ($classRows as $rowClass) {
            $court = max(1, (int)($rowClass['court'] ?? 1));
            $refTime = !empty($rowClass['created_at']) ? (string)$rowClass['created_at'] : null;
            $pesertaClass = (int)($rowClass['peserta_id'] ?? 0);
            $idsRedClass = auditResolveCornerIdentities($pdo, $court, $pesertaClass, 'merah', $refTime, $timeExpr, $hasPosisiJuri, $hasAuditSnapshot, $jumlah_juri_embu_aktif);
            $idsWhiteClass = auditResolveCornerIdentities($pdo, $court, $pesertaClass, 'putih', $refTime, $timeExpr, $hasPosisiJuri, $hasAuditSnapshot, $jumlah_juri_embu_aktif);
            $scrRed = auditParseScores($rowClass['detail_juri_merah'] ?? null, $jumlah_juri_embu_aktif);
            $scrWhite = auditParseScores($rowClass['detail_juri_putih'] ?? null, $jumlah_juri_embu_aktif);
            auditApplyCorner($scrRed, 'merah', $idsRedClass, $class_metrics);
            auditApplyCorner($scrWhite, 'putih', $idsWhiteClass, $class_metrics);
        }
    } catch (\Throwable $e) {}
}

$class_stats = [];
foreach ($class_metrics as $metric) {
    $final = auditFinalizeMetric($metric);
    $class_observation_count += $final['observasi'];
    $class_stats[] = $final;
}
usort($class_stats, function ($a, $b) {
    $rank = ['PERLU REVIU' => 1, 'PERLU PERHATIAN' => 2, 'DATA TERBATAS' => 3, 'DALAM BATAS WAJAR' => 4];
    $ra = $rank[$a['status']] ?? 9;
    $rb = $rank[$b['status']] ?? 9;
    if ($ra !== $rb) return $ra <=> $rb;
    return $b['avg_abs_dev'] <=> $a['avg_abs_dev'];
});

// -----------------------------------------------------------------------------
// CATATAN KESELURUHAN PARTAI EMBU + SCREENING POLA TERHADAP KONTINGEN
// -----------------------------------------------------------------------------
$overall_match_rows = [];
$judge_baseline = [];
$judge_kontingen_metrics = [];
$kontingen_flags = [];
$overall_results_count = 0;
$kontingen_reviu_count = 0;
$kontingen_monitor_count = 0;
$kontingen_top_flag = null;
$judge_trends = [];
$identity_source_counts = ['snapshot'=>0,'time_match'=>0,'fallback_latest'=>0,'missing'=>0];
$monitor_courts = [];
$overall_scope_label = $kelas_id_terpilih > 0
    ? ($nama_kelas_terpilih ?: 'Kelas Embu terpilih')
    : 'Semua kelas EMBU';
if ($audit_court_scope > 0) {
    $overall_scope_label .= ' · Court ' . $audit_court_scope . ' / Matras ' . $audit_matras_label;
}

function auditKontingenName($value): string {
    $v = trim((string)$value);
    return ($v === '' || $v === '-') ? 'Kontingen belum tercatat' : $v;
}

function auditApplyKontingenCorner(
    array $scores,
    string $kontingen,
    array $identities,
    array &$judgeBaseline,
    array &$judgeKontingen,
    array &$partaiObservations,
    array $matchMeta
): void {
    if (count($scores) < 3) return;
    $kontingen = auditKontingenName($kontingen);
    foreach ($scores as $pos => $value) {
        $others = $scores;
        unset($others[$pos]);
        if (count($others) < 2) continue;

        $peerMedian = auditMedian($others);
        $signed = (float)$value - $peerMedian;
        $absDev = abs($signed);
        $identity = $identities[$pos] ?? ['nama' => 'Juri '.$pos, 'source' => 'missing'];
        $judgeKey = auditIdentityKey((string)$identity['nama'], (int)$pos);

        if (!isset($judgeBaseline[$judgeKey])) {
            $judgeBaseline[$judgeKey] = [
                'nama' => (string)$identity['nama'],
                'posisi' => (int)$pos,
                'signed_total' => 0.0,
                'abs_total' => 0.0,
                'n' => 0,
            ];
        }
        $judgeBaseline[$judgeKey]['signed_total'] += $signed;
        $judgeBaseline[$judgeKey]['abs_total'] += $absDev;
        $judgeBaseline[$judgeKey]['n']++;

        // Kontingen yang tidak tercatat tetap masuk baseline perilaku juri,
        // tetapi tidak dipakai untuk menyimpulkan pola keberpihakan ke kontingen.
        if ($kontingen === 'Kontingen belum tercatat') continue;

        $kontKeyRaw = function_exists('mb_strtolower') ? mb_strtolower($kontingen, 'UTF-8') : strtolower($kontingen);
        $kontKey = preg_replace('/\s+/', ' ', trim($kontKeyRaw));
        if (!isset($judgeKontingen[$judgeKey])) $judgeKontingen[$judgeKey] = [];
        if (!isset($judgeKontingen[$judgeKey][$kontKey])) {
            $judgeKontingen[$judgeKey][$kontKey] = [
                'kontingen' => $kontingen,
                'signed_total' => 0.0,
                'abs_total' => 0.0,
                'n' => 0,
                'match_ids' => [],
                'kelas' => [],
            ];
        }
        $judgeKontingen[$judgeKey][$kontKey]['signed_total'] += $signed;
        $judgeKontingen[$judgeKey][$kontKey]['abs_total'] += $absDev;
        $judgeKontingen[$judgeKey][$kontKey]['n']++;
        $judgeKontingen[$judgeKey][$kontKey]['match_ids'][(int)($matchMeta['peserta_id'] ?? 0)] = true;
        $judgeKontingen[$judgeKey][$kontKey]['kelas'][(string)($matchMeta['kelas'] ?? '')] = true;

        $partaiObservations[] = [
            'nama' => (string)$identity['nama'],
            'posisi' => (int)$pos,
            'kontingen' => $kontingen,
            'signed' => $signed,
            'abs' => $absDev,
        ];
    }
}

try {
    $sqlOverall = "SELECT he.*, rd.urutan, rd.court, rd.atlet_merah, rd.atlet_putih,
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
    $paramsOverall = [];
    if ($audit_court_scope > 0) {
        $sqlOverall .= " AND rd.court = ?";
        $paramsOverall[] = $audit_court_scope;
    }
    if ($kelas_id_terpilih > 0) {
        $sqlOverall .= " AND rd.master_kelas_id = ?";
        $paramsOverall[] = $kelas_id_terpilih;
    }
    $sqlOverall .= " ORDER BY mk.nama_kategori ASC, rd.urutan ASC, he.id ASC";

    $stOverall = $pdo->prepare($sqlOverall);
    $stOverall->execute($paramsOverall);
    $overallRows = $stOverall->fetchAll(PDO::FETCH_ASSOC);

    foreach ($overallRows as $rowAll) {
        $scrRed = auditParseScores($rowAll['detail_juri_merah'] ?? null, $jumlah_juri_embu_aktif);
        $scrWhite = auditParseScores($rowAll['detail_juri_putih'] ?? null, $jumlah_juri_embu_aktif);
        if (count($scrRed) < 3 && count($scrWhite) < 3) continue;

        $overall_results_count++;
        $courtAll = max(1, (int)($rowAll['court'] ?? 1));
        $monitor_courts[$courtAll] = true;
        $refTimeAll = !empty($rowAll['created_at']) ? (string)$rowAll['created_at'] : null;
        $pesertaAll = (int)($rowAll['peserta_id'] ?? 0);
        $idsRedAll = auditResolveCornerIdentities($pdo, $courtAll, $pesertaAll, 'merah', $refTimeAll, $timeExpr, $hasPosisiJuri, $hasAuditSnapshot, $jumlah_juri_embu_aktif);
        $idsWhiteAll = auditResolveCornerIdentities($pdo, $courtAll, $pesertaAll, 'putih', $refTimeAll, $timeExpr, $hasPosisiJuri, $hasAuditSnapshot, $jumlah_juri_embu_aktif);
        $judgeNames = [];
        for ($ji = 1; $ji <= $jumlah_juri_embu_aktif; $ji++) {
            $idDisplay = $idsRedAll[$ji] ?? $idsWhiteAll[$ji] ?? ['nama'=>'Juri '.$ji,'source'=>'missing'];
            $judgeNames[] = $idDisplay['nama'] . ' (J' . $ji . ')';
        }
        $identitySetsForCoverage = [];
        if (count($scrRed) >= 3) $identitySetsForCoverage[] = $idsRedAll;
        if (count($scrWhite) >= 3) $identitySetsForCoverage[] = $idsWhiteAll;
        foreach ($identitySetsForCoverage as $idSet) {
            foreach ($idSet as $ident) {
                $src = (string)($ident['source'] ?? 'missing');
                if (!isset($identity_source_counts[$src])) $identity_source_counts[$src] = 0;
                $identity_source_counts[$src]++;
            }
        }

        $partaiObs = [];
        $metaAll = [
            'peserta_id' => $pesertaAll,
            'kelas' => (string)($rowAll['nama_kategori'] ?? 'Kelas Embu'),
            'court' => $courtAll,
            'urutan' => (int)($rowAll['urutan'] ?? 0),
        ];
        auditApplyKontingenCorner($scrRed, $rowAll['kontingen_merah'] ?? '', $idsRedAll, $judge_baseline, $judge_kontingen_metrics, $partaiObs, $metaAll);
        auditApplyKontingenCorner($scrWhite, $rowAll['kontingen_putih'] ?? '', $idsWhiteAll, $judge_baseline, $judge_kontingen_metrics, $partaiObs, $metaAll);
        auditAppendTrend($scrRed, 'merah', $idsRedAll, $judge_trends, $metaAll);
        auditAppendTrend($scrWhite, 'putih', $idsWhiteAll, $judge_trends, $metaAll);

        usort($partaiObs, fn($a, $b) => $b['abs'] <=> $a['abs']);
        $top = $partaiObs[0] ?? null;
        $statusPartai = 'WAJAR';
        $catatanPartai = 'Nilai para juri pada partai ini relatif berdekatan.';
        if ($top) {
            $arah = $top['signed'] >= 0 ? 'lebih tinggi' : 'lebih rendah';
            if ($top['abs'] >= 2.0) {
                $statusPartai = 'PERLU REVIU';
                $catatanPartai = $top['nama'].' (Juri '.$top['posisi'].') memberi nilai '.$arah.' sekitar '.number_format($top['abs'], 2).' poin dari median juri lain kepada '.$top['kontingen'].'. Sebaiknya cek video/catatan pertandingan.';
            } elseif ($top['abs'] >= 1.0) {
                $statusPartai = 'PERLU DIPANTAU';
                $catatanPartai = 'Perbedaan terbesar ada pada '.$top['nama'].' (Juri '.$top['posisi'].') terhadap '.$top['kontingen'].', sekitar '.number_format($top['abs'], 2).' poin dari median juri lain.';
            }
        }

        $overall_match_rows[] = [
            'kelas' => (string)($rowAll['nama_kategori'] ?? 'Kelas Embu'),
            'urutan' => (int)($rowAll['urutan'] ?? 0),
            'peserta_id' => (int)($rowAll['peserta_id'] ?? 0),
            'kontingen_merah' => auditKontingenName($rowAll['kontingen_merah'] ?? ''),
            'kontingen_putih' => auditKontingenName($rowAll['kontingen_putih'] ?? ''),
            'juri' => $judgeNames,
            'catatan' => $catatanPartai,
            'status' => $statusPartai,
        ];
    }

    foreach ($judge_kontingen_metrics as $judgeKey => $byKontingen) {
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
            $matchCount = count($km['match_ids']);

            if ($n < 2 || $otherN < 2 || $gap === null) {
                $status = 'DATA TERBATAS';
            } elseif ($n >= 4 && abs($gap) >= 1.5) {
                $status = 'PERLU REVIU';
            } elseif ($n >= 3 && abs($gap) >= 0.75) {
                $status = 'PERLU DIPANTAU';
            } else {
                $status = 'DALAM BATAS WAJAR';
            }

            if ($gap === null) {
                $note = 'Belum cukup pembanding terhadap kontingen lain.';
            } elseif (abs($gap) < 0.50) {
                $note = 'Pola nilai ke kontingen ini masih dekat dengan pola umum juri terhadap kontingen lain.';
            } elseif ($gap > 0) {
                $note = 'Nilai ke kontingen ini cenderung sekitar '.number_format(abs($gap), 2).' poin lebih tinggi dibanding pola juri yang sama terhadap kontingen lain.';
            } else {
                $note = 'Nilai ke kontingen ini cenderung sekitar '.number_format(abs($gap), 2).' poin lebih rendah dibanding pola juri yang sama terhadap kontingen lain.';
            }

            $kontingen_flags[] = [
                'nama' => $base['nama'],
                'posisi' => $base['posisi'],
                'kontingen' => $km['kontingen'],
                'observasi' => $n,
                'partai' => $matchCount,
                'avg_dev' => $avgThis,
                'avg_abs' => $avgAbs,
                'gap_vs_other' => $gap,
                'status' => $status,
                'catatan' => $note,
            ];
        }
    }

    usort($kontingen_flags, function($a, $b) {
        $rank = ['PERLU REVIU'=>1, 'PERLU DIPANTAU'=>2, 'DATA TERBATAS'=>3, 'DALAM BATAS WAJAR'=>4];
        $ra = $rank[$a['status']] ?? 9; $rb = $rank[$b['status']] ?? 9;
        if ($ra !== $rb) return $ra <=> $rb;
        return abs((float)($b['gap_vs_other'] ?? 0)) <=> abs((float)($a['gap_vs_other'] ?? 0));
    });

    $kontingen_reviu_count = count(array_filter($kontingen_flags, fn($x) => $x['status'] === 'PERLU REVIU'));
    $kontingen_monitor_count = count(array_filter($kontingen_flags, fn($x) => $x['status'] === 'PERLU DIPANTAU'));
    $kontingen_top_flag = $kontingen_flags[0] ?? null;
} catch (\Throwable $e) {
    // Audit detail tetap dapat dipakai bila rekap keseluruhan tidak tersedia pada data historis.
}


// -----------------------------------------------------------------------------
// MONITOR COURT + TREN JURI
// -----------------------------------------------------------------------------
$monitor_total = count($overall_match_rows);
$monitor_wajar = count(array_filter($overall_match_rows, fn($x) => ($x['status'] ?? '') === 'WAJAR'));
$monitor_attention = count(array_filter($overall_match_rows, fn($x) => ($x['status'] ?? '') === 'PERLU DIPANTAU'));
$monitor_review = count(array_filter($overall_match_rows, fn($x) => ($x['status'] ?? '') === 'PERLU REVIU'));
$monitor_court_count = count($monitor_courts);
$identity_total = array_sum($identity_source_counts);
$identity_snapshot_pct = $identity_total > 0 ? ($identity_source_counts['snapshot'] / $identity_total) * 100 : 0;

$trend_cards = [];
foreach ($judge_trends as $key => $jt) {
    $pts = $jt['points'] ?? [];
    if (!$pts) continue;
    if (count($pts) > 8) $pts = array_slice($pts, -8);
    $n = count($pts);
    $avgAbs = $n ? array_sum(array_column($pts, 'abs')) / $n : 0;
    if ($n < 4) { $status = 'DATA TERBATAS'; $statusClass = 'slate'; }
    elseif ($avgAbs >= 2.0) { $status = 'PERLU REVIU'; $statusClass = 'red'; }
    elseif ($avgAbs >= 1.0) { $status = 'PERLU PERHATIAN'; $statusClass = 'amber'; }
    else { $status = 'DALAM BATAS WAJAR'; $statusClass = 'emerald'; }
    $trend_cards[] = [
        'key' => $key,
        'nama' => $jt['nama'],
        'posisi' => $jt['posisi'],
        'points' => $pts,
        'avg_abs' => $avgAbs,
        'status' => $status,
        'status_class' => $statusClass,
        'snapshot_points' => (int)($jt['snapshot_points'] ?? 0),
    ];
}
usort($trend_cards, function($a,$b){
    $rank=['PERLU REVIU'=>1,'PERLU PERHATIAN'=>2,'DATA TERBATAS'=>3,'DALAM BATAS WAJAR'=>4];
    $ra=$rank[$a['status']]??9; $rb=$rank[$b['status']]??9;
    if ($ra!==$rb) return $ra<=>$rb;
    return $b['avg_abs']<=>$a['avg_abs'];
});
if (count($trend_cards) > 12) $trend_cards = array_slice($trend_cards, 0, 12);

// -----------------------------------------------------------------------------
// DETAIL PARTAI TERPILIH
// -----------------------------------------------------------------------------
$grafik_labels = [];
$dataset_merah = ['label' => 'Peserta / Tim 1', 'data' => array_fill(0, $jumlah_juri_embu_aktif, null)];
$dataset_putih = ['label' => 'Peserta / Tim 2', 'data' => array_fill(0, $jumlah_juri_embu_aktif, null)];
$has_putih = false;
$ada_data = false;
$scores_merah = [];
$scores_putih = [];
$nama_wasit_map = [];
$identity_meta = [];
$analisa_mutu = [];
$wasit_max = $wasit_min = $wasit_anomali = $wasit_bias = '';
$max_terbanyak = $min_terbanyak = 0;
$deviasi_tertinggi = 0.0;
$bias_tertinggi = 0.0;
$rd = null;
$embu = null;

if ($peserta_id_terpilih > 0) {
    try {
        if ($audit_court_scope > 0) {
            $stmt_rd = $pdo->prepare("SELECT * FROM rundown_detail WHERE id = ? AND court = ?");
            $stmt_rd->execute([$peserta_id_terpilih, $audit_court_scope]);
        } else {
            $stmt_rd = $pdo->prepare("SELECT * FROM rundown_detail WHERE id = ?");
            $stmt_rd->execute([$peserta_id_terpilih]);
        }
        $rd = $stmt_rd->fetch(PDO::FETCH_ASSOC);

        $embu = null;
        if ($rd) {
            $stmt_embu = $pdo->prepare("SELECT * FROM hasil_embu WHERE peserta_id = ? ORDER BY id DESC LIMIT 1");
            $stmt_embu->execute([$peserta_id_terpilih]);
            $embu = $stmt_embu->fetch(PDO::FETCH_ASSOC);
        }

        if ($rd) {
            $court_id = max(1, (int)($rd['court'] ?? 1));
            $atlet_m = trim($rd['atlet_merah'] ?? $rd['atlet_m'] ?? $rd['merah'] ?? $rd['nama_merah'] ?? '');
            if ($atlet_m === '') $atlet_m = trim($rd['keterangan_partai'] ?? 'Atlet Merah');
            $kontingen_m = trim($rd['kontingen_merah'] ?? $rd['kontingen_m'] ?? $rd['kontingen'] ?? '');
            $nama_atlet_merah = $atlet_m;
            $nama_atlet_putih = trim($rd['atlet_putih'] ?? '');
            $kontingen_p = trim($rd['kontingen_putih'] ?? '');
                        if ($nama_atlet_putih !== '' && $nama_atlet_putih !== '-') {
                $dataset_merah['label'] = 'PESERTA / TIM 1: ' . $nama_atlet_merah . (!empty($kontingen_m) ? ' (' . $kontingen_m . ')' : '');
                $dataset_putih['label'] = 'PESERTA / TIM 2: ' . $nama_atlet_putih . (!empty($kontingen_p) ? ' (' . $kontingen_p . ')' : '');
                $has_putih = true;
            } else {
                $dataset_merah['label'] = 'PESERTA / TIM: ' . $nama_atlet_merah . (!empty($kontingen_m) ? ' (' . $kontingen_m . ')' : '');
            }

            $refTime = ($embu && !empty($embu['created_at'])) ? (string)$embu['created_at'] : null;
            $detail_ids_red = auditResolveCornerIdentities($pdo, $court_id, $peserta_id_terpilih, 'merah', $refTime, $timeExpr, $hasPosisiJuri, $hasAuditSnapshot, $jumlah_juri_embu_aktif);
            $detail_ids_white = auditResolveCornerIdentities($pdo, $court_id, $peserta_id_terpilih, 'putih', $refTime, $timeExpr, $hasPosisiJuri, $hasAuditSnapshot, $jumlah_juri_embu_aktif);
            for ($i = 1; $i <= 5; $i++) {
                $identity = $detail_ids_red[$i] ?? $detail_ids_white[$i] ?? ['nama'=>'Juri '.$i,'source'=>'missing','waktu_login'=>null];
                $nama_wasit_map[$i] = $identity['nama'];
                $identity_meta[$i] = $identity;
                $grafik_labels[] = $identity['nama'] . " (Juri $i)";
                $analisa_mutu[$i] = auditInitMetric($identity['nama'], $i);
            }
        }

        if ($embu) {
            $scores_merah = auditParseScores($embu['detail_juri_merah'] ?? null, $jumlah_juri_embu_aktif);
            $scores_putih = $has_putih ? auditParseScores($embu['detail_juri_putih'] ?? null, $jumlah_juri_embu_aktif) : [];
            foreach ($scores_merah as $pos => $val) $dataset_merah['data'][$pos - 1] = $val;
            foreach ($scores_putih as $pos => $val) $dataset_putih['data'][$pos - 1] = $val;
            $ada_data = !empty($scores_merah) || !empty($scores_putih);

            $tmpMetrics = [];
            $idsRedDetail = $detail_ids_red ?? [];
            $idsWhiteDetail = $detail_ids_white ?? [];
            auditApplyCorner($scores_merah, 'merah', $idsRedDetail, $tmpMetrics);
            auditApplyCorner($scores_putih, 'putih', $idsWhiteDetail, $tmpMetrics);

            foreach ($analisa_mutu as $pos => $emptyMetric) {
                $identityName = $nama_wasit_map[$pos] ?? ('Juri ' . $pos);
                $key = auditIdentityKey($identityName, (int)$pos);
                if (isset($tmpMetrics[$key])) $analisa_mutu[$pos] = auditFinalizeMetric($tmpMetrics[$key]);
                else $analisa_mutu[$pos] = auditFinalizeMetric($emptyMetric);
            }

            foreach ($analisa_mutu as $pos => $data) {
                if ($data['max_count'] > $max_terbanyak) {
                    $max_terbanyak = $data['max_count'];
                    $wasit_max = $data['nama'] . " (Juri $pos)";
                }
                if ($data['min_count'] > $min_terbanyak) {
                    $min_terbanyak = $data['min_count'];
                    $wasit_min = $data['nama'] . " (Juri $pos)";
                }
                if ($data['avg_abs_dev'] > $deviasi_tertinggi) {
                    $deviasi_tertinggi = $data['avg_abs_dev'];
                    $wasit_anomali = $data['nama'] . " (Juri $pos)";
                }
                if ($data['bias_gap'] !== null && abs($data['bias_gap']) > abs($bias_tertinggi)) {
                    $bias_tertinggi = $data['bias_gap'];
                    $wasit_bias = $data['nama'] . " (Juri $pos)";
                }
            }
        }
    } catch (\Throwable $e) {
        // Halaman audit tetap ditampilkan walaupun ada sebagian data historis yang tidak lengkap.
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Grafik Analisis Wasit - Portal Panitia</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: { sans: ['Inter', 'sans-serif'] },
                    colors: {
                        adminbg: '#0f172a', cardbg: '#1e293b', inputbg: '#0f172a', bordergray: '#334155'
                    }
                }
            }
        }
    </script>
</head>
<body class="bg-adminbg font-sans text-gray-300 min-h-screen overflow-x-hidden">

    <!-- HEADER AUDIT TERPROTEKSI -->
    <header class="sticky top-0 z-40 border-b border-bordergray bg-[#0f172a]/95 backdrop-blur">
        <div class="max-w-[1600px] mx-auto px-4 sm:px-6 lg:px-8 py-3 sm:py-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div class="min-w-0">
                <div class="flex items-center gap-2 flex-wrap">
                    <span class="inline-flex items-center rounded-full border border-blue-800/60 bg-blue-950/40 px-2.5 py-1 text-[10px] font-black tracking-widest text-blue-300">
                        <?= htmlspecialchars($audit_access_label, ENT_QUOTES, 'UTF-8') ?>
                    </span>
                    <span class="text-[10px] sm:text-xs text-slate-500">EMBU · READ ONLY</span>
                    <span class="text-[10px] sm:text-xs text-emerald-300">JURI AKTIF: <?= (int)$jumlah_juri_embu_aktif ?></span>
                </div>
                <h1 class="mt-1 text-lg sm:text-2xl font-black text-white tracking-wide">Audit & Mutu Juri Embu</h1>
                <p class="text-[11px] sm:text-xs text-gray-400 mt-1">Identitas juri memakai snapshot saat SAHKAN bila tersedia; data lama tetap memakai log login. Hasil analisis digunakan sebagai bahan reviu mutu penilaian.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <a href="panel_wasit.php<?= $audit_court_scope > 0 ? '?court_id='.(int)$audit_court_scope : '' ?>" class="inline-flex shrink-0 items-center justify-center gap-2 rounded-xl border border-blue-800/60 bg-blue-950/30 px-4 py-2.5 text-xs font-black text-blue-200 transition hover:bg-blue-900/40">
                    👥 PANEL WASIT
                </a>
                <?php if ($is_special_audit): ?>
                    <a href="logout_koordinator_wasit.php" class="inline-flex shrink-0 items-center justify-center gap-2 rounded-xl border border-red-900/60 bg-red-950/30 px-4 py-2.5 text-xs font-black text-red-200 transition hover:bg-red-900/40">
                        KELUAR
                    </a>
                <?php else: ?>
                    <a href="dashboard_audit_wasit.php" class="inline-flex shrink-0 items-center justify-center gap-2 rounded-xl border border-slate-600 bg-slate-800 px-4 py-2.5 text-xs font-black text-white transition hover:bg-slate-700">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path></svg>
                        KEMBALI KE DASHBOARD
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </header>

    <main class="max-w-[1600px] mx-auto p-4 sm:p-6 lg:p-8 space-y-6 w-full">

        <!-- MONITOR COURT / RINGKASAN OPERASIONAL -->
        <section class="rounded-2xl border border-slate-700 bg-slate-900/75 shadow-xl overflow-hidden">
            <div class="p-5 border-b border-slate-800 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
                <div>
                    <div class="text-[10px] uppercase tracking-[0.18em] font-black text-blue-400">Monitor Court</div>
                    <h2 class="text-base sm:text-lg font-black text-white mt-1"><?= $audit_court_scope > 0 ? 'COURT '.(int)$audit_court_scope.' / MATRAS '.htmlspecialchars($audit_matras_label) : 'SEMUA COURT' ?> · JURI EMBU</h2>
                    <p class="text-[11px] text-slate-400 mt-1">Ringkasan cepat untuk Koordinator Wasit/Abritase. Indikator bersifat screening, bukan vonis.</p>
                </div>
                <div class="rounded-xl border <?= $hasAuditSnapshot ? 'border-emerald-500/30 bg-emerald-500/10 text-emerald-200' : 'border-amber-500/30 bg-amber-500/10 text-amber-200' ?> px-3 py-2 text-[10px] font-bold">
                    <?= $hasAuditSnapshot ? '✓ SNAPSHOT IDENTITAS AKTIF · '.number_format($identity_snapshot_pct,0).'%' : '⚠ SNAPSHOT BELUM DIINSTAL · FALLBACK LOG' ?>
                </div>
            </div>
            <div class="grid grid-cols-2 lg:grid-cols-5 gap-px bg-slate-800">
                <div class="bg-slate-950/85 p-4"><div class="text-[9px] uppercase tracking-wider text-slate-500 font-black">Hasil Dianalisis</div><div class="text-2xl font-black text-white mt-1"><?= (int)$monitor_total ?></div></div>
                <div class="bg-slate-950/85 p-4"><div class="text-[9px] uppercase tracking-wider text-slate-500 font-black"><?= $audit_court_scope > 0 ? 'Scope Court' : 'Court Dianalisis' ?></div><div class="text-2xl font-black text-blue-300 mt-1"><?= $audit_court_scope > 0 ? '1' : (int)$monitor_court_count ?></div></div>
                <div class="bg-slate-950/85 p-4"><div class="text-[9px] uppercase tracking-wider text-slate-500 font-black">Dalam Batas Wajar</div><div class="text-2xl font-black text-emerald-300 mt-1"><?= (int)$monitor_wajar ?></div></div>
                <div class="bg-slate-950/85 p-4"><div class="text-[9px] uppercase tracking-wider text-slate-500 font-black">Perlu Dipantau</div><div class="text-2xl font-black text-amber-300 mt-1"><?= (int)$monitor_attention ?></div></div>
                <div class="bg-slate-950/85 p-4 col-span-2 lg:col-span-1"><div class="text-[9px] uppercase tracking-wider text-slate-500 font-black">Perlu Reviu</div><div class="text-2xl font-black text-red-300 mt-1"><?= (int)$monitor_review ?></div></div>
            </div>
        </section>

        <!-- LIVE COURT MONITOR LITE
             Read-only, polling 15 detik, pause saat tab hidden.
             Endpoint terpisah agar halaman scoring tidak ikut terbebani. -->
        <section class="rounded-2xl border border-slate-700 bg-slate-900/70 shadow-xl overflow-hidden">
            <div class="p-5 border-b border-slate-800 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    <div class="text-[10px] uppercase tracking-[0.18em] font-black text-emerald-400">Live Operasional · Lite</div>
                    <h2 class="text-sm sm:text-base font-black text-white mt-1">Partai di Matras & Panel Juri Tercatat</h2>
                    <p class="text-[10px] sm:text-[11px] text-slate-500 mt-1">Refresh 15 detik · otomatis berhenti saat tab tidak terlihat · tidak menyentuh scoring/SAHKAN.</p>
                </div>
                <div class="flex items-center gap-2 text-[10px]">
                    <span id="live-monitor-dot" class="inline-block w-2.5 h-2.5 rounded-full bg-slate-600"></span>
                    <span id="live-monitor-status" class="font-bold text-slate-400">Menunggu data…</span>
                </div>
            </div>
            <div id="live-monitor-courts" class="grid grid-cols-1 xl:grid-cols-2 gap-px bg-slate-800">
                <div class="bg-slate-950/80 p-5 text-xs text-slate-500">Memuat Monitor Court…</div>
            </div>
            <div class="px-5 py-3 border-t border-slate-800 bg-slate-950/40 text-[9px] sm:text-[10px] text-slate-500 leading-relaxed">
                <b class="text-slate-300">Catatan:</b> nama Juri berasal dari login terakhir yang tercatat pada Court/posisi tersebut. Ini bukan heartbeat perangkat, sehingga sistem tidak menyebut status “online”.
            </div>
        </section>

        <!-- FORM FILTER KELAS & PARTAI -->
        <div class="bg-cardbg border border-bordergray rounded-2xl p-4 shadow-lg">
            <form method="GET" class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-widest mb-1.5">1. Pilih Kelas Embu</label>
                    <select name="kelas_id" onchange="this.form.peserta_id.value='0'; this.form.submit()" class="w-full bg-inputbg text-white border border-bordergray rounded-xl p-3 text-sm outline-none focus:border-blue-500 cursor-pointer">
                        <option value="0">-- Pilih Kelas Pertandingan --</option>
                        <?php foreach ($list_kelas as $kls): ?>
                            <option value="<?= $kls['id'] ?>" <?= $kelas_id_terpilih == $kls['id'] ? 'selected' : '' ?>><?= htmlspecialchars($kls['nama_kategori']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-widest mb-1.5">2. Pilih Partai / Pertandingan</label>
                    <select name="peserta_id" onchange="this.form.submit()" class="w-full bg-inputbg text-white border border-bordergray rounded-xl p-3 text-sm outline-none focus:border-blue-500 cursor-pointer" <?= $kelas_id_terpilih == 0 ? 'disabled' : '' ?>>
                        <option value="0">-- Pilih Partai --</option>
                        <?php foreach ($list_partai as $pt): 
                            $lawan = (!empty($pt['atlet_putih']) && trim($pt['atlet_putih']) !== '-') ? " vs " . $pt['atlet_putih'] : "";
                        ?>
                            <option value="<?= $pt['id'] ?>" <?= $peserta_id_terpilih == $pt['id'] ? 'selected' : '' ?>>Partai #<?= $pt['urutan'] ?> - <?= htmlspecialchars($pt['atlet_merah']) . htmlspecialchars($lawan) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </form>
        </div>

        <!-- CATATAN KESELURUHAN PARTAI EMBU YANG SUDAH BERJALAN -->
        <div class="bg-cardbg border border-bordergray rounded-2xl shadow-xl overflow-hidden">
            <div class="p-5 border-b border-bordergray flex flex-col xl:flex-row xl:items-start xl:justify-between gap-3">
                <div>
                    <h2 class="text-sm font-black text-white uppercase tracking-wider">Catatan Keseluruhan Wasit & Pola terhadap Kontingen</h2>
                    <p class="text-xs text-slate-400 mt-1">
                        <?= htmlspecialchars($overall_scope_label, ENT_QUOTES, 'UTF-8') ?> ·
                        <?= (int)$overall_results_count ?> nomor pertandingan EMBU yang sudah memiliki nilai.
                    </p>
                </div>
                <div class="text-[10px] leading-relaxed text-slate-400 bg-slate-950/60 border border-slate-700 rounded-xl px-3 py-2 max-w-3xl">
                    Sistem membandingkan nilai tiap juri dengan <b class="text-slate-200">median juri lain pada penampilan yang sama</b>, lalu membandingkan pola juri tersebut antar-kontingen. Ini hanya indikator untuk membantu panitia menemukan pola yang perlu dicek, <b class="text-slate-200">bukan bukti kecurangan atau keberpihakan</b>.
                </div>
            </div>

            <?php if (empty($overall_match_rows)): ?>
                <div class="p-6 text-sm text-slate-500">Belum ada hasil pertandingan EMBU yang cukup lengkap untuk dibuat catatan keseluruhan.</div>
            <?php else: ?>
                <div class="p-5 border-b border-bordergray">
                    <h3 class="text-xs font-black text-white uppercase tracking-wider mb-3">Ringkasan per Nomor Pertandingan</h3>
                    <div class="overflow-x-auto rounded-xl border border-slate-800">
                        <table class="w-full min-w-[1150px] text-xs">
                            <thead class="bg-slate-950/80 text-slate-400 uppercase tracking-wider">
                                <tr>
                                    <th class="px-3 py-3 text-center">No.</th>
                                    <th class="px-4 py-3 text-left">Kelas</th>
                                    <th class="px-4 py-3 text-left">Kontingen</th>
                                    <th class="px-4 py-3 text-left">Panel Juri Tercatat</th>
                                    <th class="px-4 py-3 text-left">Catatan</th>
                                    <th class="px-3 py-3 text-center">Status</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-800">
                            <?php foreach ($overall_match_rows as $om): ?>
                                <?php
                                    $ps = $om['status'];
                                    $pb = $ps === 'PERLU REVIU' ? 'bg-red-500/15 text-red-300 border-red-500/40' : ($ps === 'PERLU DIPANTAU' ? 'bg-amber-500/15 text-amber-300 border-amber-500/40' : 'bg-emerald-500/15 text-emerald-300 border-emerald-500/40');
                                ?>
                                <tr class="hover:bg-slate-800/30 align-top">
                                    <td class="px-3 py-3 text-center font-black text-white">#<?= (int)$om['urutan'] ?></td>
                                    <td class="px-4 py-3 text-white font-bold"><?= htmlspecialchars($om['kelas'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td class="px-4 py-3">
                                        <div class="text-red-300"><b>Merah:</b> <?= htmlspecialchars($om['kontingen_merah'], ENT_QUOTES, 'UTF-8') ?></div>
                                        <div class="text-slate-200 mt-1"><b>Putih:</b> <?= htmlspecialchars($om['kontingen_putih'], ENT_QUOTES, 'UTF-8') ?></div>
                                    </td>
                                    <td class="px-4 py-3 text-slate-400 leading-relaxed"><?= htmlspecialchars(implode(' · ', $om['juri']), ENT_QUOTES, 'UTF-8') ?></td>
                                    <td class="px-4 py-3 text-slate-300 leading-relaxed"><?= htmlspecialchars($om['catatan'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td class="px-3 py-3 text-center"><span class="inline-flex px-2.5 py-1 rounded-full border text-[10px] font-black <?= $pb ?>"><?= htmlspecialchars($ps, ENT_QUOTES, 'UTF-8') ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="px-5 pt-5">
                    <?php
                        $overallNoteClass = $kontingen_reviu_count > 0
                            ? 'border-red-900/60 bg-red-950/20'
                            : ($kontingen_monitor_count > 0 ? 'border-amber-900/60 bg-amber-950/20' : 'border-emerald-900/60 bg-emerald-950/20');
                    ?>
                    <div class="rounded-xl border <?= $overallNoteClass ?> p-4">
                        <h3 class="text-xs font-black text-white uppercase tracking-wider mb-2">Catatan Keseluruhan</h3>
                        <p class="text-sm text-slate-300 leading-relaxed">
                            <?php if ($kontingen_reviu_count > 0): ?>
                                Dari <?= (int)$overall_results_count ?> pertandingan EMBU yang dianalisis, terdapat <b><?= (int)$kontingen_reviu_count ?> pola juri–kontingen yang perlu direviu</b><?= $kontingen_monitor_count > 0 ? ' dan '.(int)$kontingen_monitor_count.' pola yang perlu dipantau' : '' ?>.
                                <?php if ($kontingen_top_flag): ?>
                                    Pola yang paling menonjol saat ini ada pada <b><?= htmlspecialchars($kontingen_top_flag['nama'], ENT_QUOTES, 'UTF-8') ?> (Juri <?= (int)$kontingen_top_flag['posisi'] ?>)</b> terhadap <b><?= htmlspecialchars($kontingen_top_flag['kontingen'], ENT_QUOTES, 'UTF-8') ?></b>.
                                    <?= htmlspecialchars($kontingen_top_flag['catatan'], ENT_QUOTES, 'UTF-8') ?>
                                <?php endif; ?>
                                Sebaiknya panitia melihat beberapa pertandingan terkait dan video penampilan sebelum mengambil kesimpulan.
                            <?php elseif ($kontingen_monitor_count > 0): ?>
                                Secara umum belum terlihat pola yang kuat, tetapi ada <b><?= (int)$kontingen_monitor_count ?> pola juri–kontingen yang sebaiknya dipantau</b> pada pertandingan berikutnya.
                                <?php if ($kontingen_top_flag): ?>
                                    Yang paling menonjol saat ini: <b><?= htmlspecialchars($kontingen_top_flag['nama'], ENT_QUOTES, 'UTF-8') ?> (Juri <?= (int)$kontingen_top_flag['posisi'] ?>)</b> terhadap <b><?= htmlspecialchars($kontingen_top_flag['kontingen'], ENT_QUOTES, 'UTF-8') ?></b>. <?= htmlspecialchars($kontingen_top_flag['catatan'], ENT_QUOTES, 'UTF-8') ?>
                                <?php endif; ?>
                            <?php else: ?>
                                Dari <?= (int)$overall_results_count ?> pertandingan EMBU yang sudah memiliki nilai, <b>belum terlihat pola keterpihakan terhadap kontingen yang cukup kuat secara statistik</b>. Perbedaan yang ada masih dalam batas wajar atau jumlah sampelnya belum cukup.
                            <?php endif; ?>
                        </p>
                        <p class="text-[10px] text-slate-500 mt-2">Catatan ini adalah alat screening internal. Perbedaan nilai dapat dipengaruhi kualitas penampilan, sudut pandang juri, kesalahan teknik, atau kondisi pertandingan; karena itu tidak boleh dipakai sendiri untuk menyatakan kecurangan.</p>
                    </div>
                </div>

                <div class="p-5">
                    <div class="flex flex-col lg:flex-row lg:items-end lg:justify-between gap-2 mb-3">
                        <div>
                            <h3 class="text-xs font-black text-white uppercase tracking-wider">Analisis Pola Juri terhadap Kontingen</h3>
                            <p class="text-[11px] text-slate-400 mt-1">Gap dibanding kontingen lain mengurangi pengaruh juri yang memang secara umum lebih murah atau lebih ketat dalam memberi nilai.</p>
                        </div>
                    </div>
                    <div class="overflow-x-auto rounded-xl border border-slate-800">
                        <table class="w-full min-w-[1100px] text-xs">
                            <thead class="bg-slate-950/80 text-slate-400 uppercase tracking-wider">
                                <tr>
                                    <th class="px-4 py-3 text-left">Wasit / Juri</th>
                                    <th class="px-4 py-3 text-left">Kontingen</th>
                                    <th class="px-3 py-3 text-center">Sampel</th>
                                    <th class="px-3 py-3 text-center">Partai</th>
                                    <th class="px-3 py-3 text-center">Deviasi ke Kontingen</th>
                                    <th class="px-3 py-3 text-center">Gap vs Kontingen Lain</th>
                                    <th class="px-4 py-3 text-left">Catatan</th>
                                    <th class="px-3 py-3 text-center">Indikator</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-800">
                            <?php foreach ($kontingen_flags as $kf): ?>
                                <?php
                                    $ks = $kf['status'];
                                    if ($ks === 'PERLU REVIU') $kb = 'bg-red-500/15 text-red-300 border-red-500/40';
                                    elseif ($ks === 'PERLU DIPANTAU') $kb = 'bg-amber-500/15 text-amber-300 border-amber-500/40';
                                    elseif ($ks === 'DALAM BATAS WAJAR') $kb = 'bg-emerald-500/15 text-emerald-300 border-emerald-500/40';
                                    else $kb = 'bg-slate-500/15 text-slate-300 border-slate-500/40';
                                    $g = $kf['gap_vs_other'];
                                ?>
                                <tr class="hover:bg-slate-800/30 align-top">
                                    <td class="px-4 py-3"><div class="font-bold text-white"><?= htmlspecialchars($kf['nama'], ENT_QUOTES, 'UTF-8') ?></div><div class="text-[10px] text-slate-500">Juri <?= (int)$kf['posisi'] ?></div></td>
                                    <td class="px-4 py-3 font-bold text-white"><?= htmlspecialchars($kf['kontingen'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td class="px-3 py-3 text-center text-white"><?= (int)$kf['observasi'] ?></td>
                                    <td class="px-3 py-3 text-center text-white"><?= (int)$kf['partai'] ?></td>
                                    <td class="px-3 py-3 text-center text-white"><?= ($kf['avg_dev'] > 0 ? '+' : '') . number_format($kf['avg_dev'], 2) ?></td>
                                    <td class="px-3 py-3 text-center font-bold <?= ($g !== null && abs($g) >= .75) ? 'text-amber-300' : 'text-slate-200' ?>"><?= $g === null ? '-' : (($g > 0 ? '+' : '') . number_format($g, 2)) ?></td>
                                    <td class="px-4 py-3 text-slate-300 leading-relaxed"><?= htmlspecialchars($kf['catatan'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td class="px-3 py-3 text-center"><span class="inline-flex px-2.5 py-1 rounded-full border text-[10px] font-black <?= $kb ?>"><?= htmlspecialchars($ks, ENT_QUOTES, 'UTF-8') ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="mt-4 rounded-xl border border-blue-900/50 bg-blue-950/20 px-4 py-3 text-[11px] text-slate-300 leading-relaxed">
                        <b class="text-blue-300">Cara membaca:</b> angka positif berarti juri memberi nilai relatif lebih tinggi daripada median juri lain; angka negatif berarti relatif lebih rendah. Kolom <b>Gap vs Kontingen Lain</b> adalah indikator utama: sistem membandingkan pola juri kepada satu kontingen dengan pola juri yang sama kepada kontingen lain. Sampel kecil tetap diberi status <b>DATA TERBATAS</b> agar tidak dibuat kesimpulan terlalu cepat.
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <!-- TREN DEViasi PER JURI -->
        <section class="rounded-2xl border border-slate-700 bg-cardbg shadow-xl overflow-hidden">
            <div class="p-5 border-b border-slate-700 flex flex-col lg:flex-row lg:items-start lg:justify-between gap-3">
                <div>
                    <h2 class="text-sm font-black text-white uppercase tracking-wider">Tren Deviasi Juri · 8 Observasi Terakhir</h2>
                    <p class="text-[11px] text-slate-400 mt-1">Nilai 0 berarti sama dengan median juri lain. Positif = relatif lebih tinggi; negatif = relatif lebih rendah.</p>
                </div>
                <div class="text-[10px] text-slate-500 max-w-xl">Gunakan tren untuk melihat pola berulang. Satu titik ekstrem tidak cukup untuk menyimpulkan kualitas atau objektivitas juri.</div>
            </div>
            <?php if (empty($trend_cards)): ?>
                <div class="p-6 text-sm text-slate-500">Belum cukup data untuk membentuk tren juri.</div>
            <?php else: ?>
                <div class="grid grid-cols-1 lg:grid-cols-2 xl:grid-cols-3 gap-4 p-5">
                    <?php foreach ($trend_cards as $ti => $tc):
                        $tcClass = $tc['status_class'] === 'red' ? 'border-red-900/60 bg-red-950/10' : ($tc['status_class'] === 'amber' ? 'border-amber-900/60 bg-amber-950/10' : ($tc['status_class'] === 'emerald' ? 'border-emerald-900/60 bg-emerald-950/10' : 'border-slate-700 bg-slate-950/30'));
                    ?>
                    <div class="rounded-xl border <?= $tcClass ?> p-4">
                        <div class="flex items-start justify-between gap-3 mb-3">
                            <div class="min-w-0"><div class="text-sm font-black text-white truncate"><?= htmlspecialchars($tc['nama'], ENT_QUOTES, 'UTF-8') ?></div><div class="text-[10px] text-slate-500">Juri <?= (int)$tc['posisi'] ?> · <?= count($tc['points']) ?> observasi terakhir</div></div>
                            <span class="text-[9px] font-black rounded-full border border-slate-600 px-2 py-1 text-slate-300 whitespace-nowrap"><?= htmlspecialchars($tc['status'], ENT_QUOTES, 'UTF-8') ?></span>
                        </div>
                        <div class="h-28"><canvas id="judgeTrend<?= (int)$ti ?>"></canvas></div>
                        <div class="mt-3 flex items-center justify-between text-[10px] text-slate-500"><span>Deviasi absolut rata-rata</span><span class="font-black text-white"><?= number_format($tc['avg_abs'],2) ?> poin</span></div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <?php if ($kelas_id_terpilih > 0): ?>
        <!-- ANALISIS OBJEKTIVITAS TINGKAT KELAS -->
        <div class="bg-cardbg border border-bordergray rounded-2xl shadow-xl overflow-hidden">
            <div class="p-5 border-b border-bordergray flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
                <div>
                    <h2 class="text-sm font-black text-white uppercase tracking-wider">Analisis Objektivitas Tingkat Kelas</h2>
                    <p class="text-xs text-slate-400 mt-1">
                        <?= htmlspecialchars($nama_kelas_terpilih ?: 'Kelas Embu', ENT_QUOTES, 'UTF-8') ?> ·
                        <?= (int)$class_results_count ?> hasil pertandingan · <?= (int)$class_observation_count ?> observasi skor juri.
                    </p>
                </div>
                <div class="text-[10px] leading-relaxed text-slate-400 bg-slate-950/60 border border-slate-700 rounded-xl px-3 py-2 max-w-2xl">
                    Indikator ini adalah <b class="text-slate-200">screening statistik</b>, bukan bukti kecurangan. Status perlu dikonfirmasi dengan video pertandingan, kesesuaian teknik, aturan penilaian, pergantian panel, dan potensi konflik kepentingan.
                </div>
            </div>

            <?php if (empty($class_stats)): ?>
                <div class="p-6 text-sm text-slate-500">Belum cukup data nilai pada kelas ini untuk membentuk analisis objektivitas.</div>
            <?php else: ?>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[1050px] text-xs">
                        <thead class="bg-slate-950/70 text-slate-400 uppercase tracking-wider">
                            <tr>
                                <th class="px-4 py-3 text-left">Wasit / Posisi</th>
                                <th class="px-3 py-3 text-center">Sampel</th>
                                <th class="px-3 py-3 text-center">Deviasi rata-rata</th>
                                <th class="px-3 py-3 text-center">Kecenderungan skor</th>
                                <th class="px-3 py-3 text-center">Merah vs Putih</th>
                                <th class="px-3 py-3 text-center">Ekstrem</th>
                                <th class="px-3 py-3 text-center">Verifikasi identitas</th>
                                <th class="px-4 py-3 text-left">Indikator</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-800">
                        <?php foreach ($class_stats as $stAudit): ?>
                            <?php
                                $status = $stAudit['status'];
                                if ($status === 'PERLU REVIU') $badge = 'bg-red-500/15 text-red-300 border-red-500/40';
                                elseif ($status === 'PERLU PERHATIAN') $badge = 'bg-amber-500/15 text-amber-300 border-amber-500/40';
                                elseif ($status === 'DALAM BATAS WAJAR') $badge = 'bg-emerald-500/15 text-emerald-300 border-emerald-500/40';
                                else $badge = 'bg-slate-500/15 text-slate-300 border-slate-500/40';
                                $signed = (float)$stAudit['avg_signed_dev'];
                                $signedText = ($signed > 0 ? '+' : '') . number_format($signed, 2);
                                $biasText = $stAudit['bias_gap'] === null ? '-' : (($stAudit['bias_gap'] > 0 ? '+' : '') . number_format($stAudit['bias_gap'], 2));
                                $verifiedPct = $stAudit['observasi'] > 0 ? ($stAudit['verified_count'] / $stAudit['observasi']) * 100 : 0;
                            ?>
                            <tr class="hover:bg-slate-800/40">
                                <td class="px-4 py-3">
                                    <div class="font-bold text-white"><?= htmlspecialchars($stAudit['nama'], ENT_QUOTES, 'UTF-8') ?></div>
                                    <div class="text-[10px] text-slate-500">Juri <?= (int)$stAudit['posisi'] ?></div>
                                </td>
                                <td class="px-3 py-3 text-center font-bold text-white"><?= (int)$stAudit['observasi'] ?></td>
                                <td class="px-3 py-3 text-center text-white"><?= number_format($stAudit['avg_abs_dev'], 2) ?> poin</td>
                                <td class="px-3 py-3 text-center">
                                    <div class="font-bold <?= abs($signed) >= 1 ? 'text-amber-300' : 'text-slate-200' ?>"><?= $signedText ?></div>
                                    <div class="text-[10px] text-slate-500"><?= $signed > 0.25 ? 'relatif lebih tinggi' : ($signed < -0.25 ? 'relatif lebih rendah' : 'mendekati panel') ?></div>
                                </td>
                                <td class="px-3 py-3 text-center">
                                    <div class="font-bold text-white"><?= $biasText ?></div>
                                    <div class="text-[10px] text-slate-500"><?= htmlspecialchars($stAudit['arah_bias'], ENT_QUOTES, 'UTF-8') ?></div>
                                </td>
                                <td class="px-3 py-3 text-center text-white"><?= number_format($stAudit['extreme_rate'], 0) ?>%</td>
                                <td class="px-3 py-3 text-center">
                                    <div class="font-bold <?= $verifiedPct >= 80 ? 'text-emerald-300' : 'text-amber-300' ?>"><?= number_format($verifiedPct, 0) ?>%</div>
                                    <?php if ($stAudit['fallback_count'] > 0): ?><div class="text-[10px] text-amber-500">ada fallback log</div><?php endif; ?>
                                </td>
                                <td class="px-4 py-3">
                                    <span class="inline-flex px-2.5 py-1 rounded-full border text-[10px] font-black tracking-wider <?= $badge ?>"><?= htmlspecialchars($status, ENT_QUOTES, 'UTF-8') ?></span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div class="px-5 py-4 border-t border-bordergray text-[11px] text-slate-400 leading-relaxed">
                    <b class="text-white">Cara baca:</b> deviasi = jarak nilai juri terhadap median nilai juri lain pada penampilan yang sama. Nilai positif berarti relatif lebih tinggi dari panel; negatif berarti relatif lebih rendah. Kolom Merah vs Putih membandingkan pola deviasi pada kedua pita, sehingga lebih berguna untuk mendeteksi kecenderungan yang konsisten daripada sekadar melihat siapa memberi skor tertinggi.
                </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <?php if ($peserta_id_terpilih == 0): ?>
            <div class="flex flex-col items-center justify-center py-10 text-slate-500 bg-cardbg border border-bordergray rounded-2xl p-4">
                <svg class="w-12 h-12 mb-3 opacity-50" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"></path></svg>
                <p class="text-sm font-bold"><?= $kelas_id_terpilih > 0 ? 'Ringkasan kelas sudah tampil. Pilih partai untuk melihat audit detail per pertandingan.' : 'Silakan pilih kelas pertandingan terlebih dahulu.' ?></p>
            </div>
        <?php elseif (!$ada_data): ?>
            <div class="flex flex-col items-center justify-center py-16 text-slate-500 bg-cardbg border border-bordergray rounded-2xl p-4">
                <p class="text-sm font-bold text-red-400">Belum ada nilai yang tersimpan/disahkan untuk partai ini.</p>
            </div>
        <?php else: ?>
            <!-- DASHBOARD ANALISIS MUTU WASIT -->
            <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4">
                <!-- Max Card -->
                <div class="bg-slate-900 border border-blue-900/50 rounded-2xl p-5 shadow-lg relative overflow-hidden">
                    <div class="absolute top-0 right-0 p-3 opacity-20"><svg class="w-12 h-12 text-blue-500" fill="currentColor" viewBox="0 0 20 20"><path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z"></path></svg></div>
                    <h3 class="text-[10px] font-black text-blue-400 uppercase tracking-widest mb-1">Skor Relatif Tertinggi</h3>
                    <div class="text-lg font-black text-white"><?= $max_terbanyak > 0 ? $wasit_max : '-' ?></div>
                    <p class="text-xs text-slate-400 mt-2 font-medium">Juri yang paling sering berada di nilai tertinggi panel pada pita yang dinilai (<?= $max_terbanyak ?> observasi).</p>
                </div>
                
                <!-- Min Card -->
                <div class="bg-slate-900 border border-amber-900/50 rounded-2xl p-5 shadow-lg relative overflow-hidden">
                    <div class="absolute top-0 right-0 p-3 opacity-20"><svg class="w-12 h-12 text-amber-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 17h8m0 0V9m0 8l-8-8-4 4-6-6"></path></svg></div>
                    <h3 class="text-[10px] font-black text-amber-500 uppercase tracking-widest mb-1">Skor Relatif Terendah</h3>
                    <div class="text-lg font-black text-white"><?= $min_terbanyak > 0 ? $wasit_min : '-' ?></div>
                    <p class="text-xs text-slate-400 mt-2 font-medium">Juri yang paling sering berada di nilai terendah panel pada pita yang dinilai (<?= $min_terbanyak ?> observasi).</p>
                </div>

                <!-- Anomali Card -->
                <div class="bg-slate-900 border border-red-900/50 rounded-2xl p-5 shadow-lg relative overflow-hidden">
                    <div class="absolute top-0 right-0 p-3 opacity-20"><svg class="w-12 h-12 text-red-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg></div>
                    <h3 class="text-[10px] font-black text-red-500 uppercase tracking-widest mb-1">Indikasi Anomali & Deviasi</h3>
                    <div class="text-lg font-black text-white"><?= $deviasi_tertinggi > 0 ? $wasit_anomali : '-' ?></div>
                    <p class="text-xs text-slate-400 mt-2 font-medium">Deviasi absolut rata-rata terbesar terhadap median juri lain: <?= number_format($deviasi_tertinggi, 2) ?> poin.</p>
                </div>

                <!-- Bias pita -->
                <div class="bg-slate-900 border border-purple-900/50 rounded-2xl p-5 shadow-lg relative overflow-hidden">
                    <h3 class="text-[10px] font-black text-purple-400 uppercase tracking-widest mb-1">Kecenderungan Merah vs Putih</h3>
                    <div class="text-lg font-black text-white"><?= $wasit_bias !== '' ? htmlspecialchars($wasit_bias, ENT_QUOTES, 'UTF-8') : '-' ?></div>
                    <p class="text-xs text-slate-400 mt-2 font-medium">
                        <?php if ($wasit_bias !== ''): ?>
                            Gap deviasi relatif: <?= ($bias_tertinggi > 0 ? '+' : '') . number_format($bias_tertinggi, 2) ?> poin. Positif = relatif lebih tinggi ke Merah; negatif = relatif lebih tinggi ke Putih. Satu partai hanya indikator awal.
                        <?php else: ?>
                            Belum ada pasangan nilai Merah–Putih yang cukup untuk dibandingkan.
                        <?php endif; ?>
                    </p>
                </div>
            </div>

            <!-- IDENTITAS PANEL -->
            <div class="bg-cardbg border border-bordergray rounded-2xl p-5 shadow-lg">
                <div class="flex items-center justify-between gap-3 mb-4">
                    <div>
                        <h3 class="text-sm font-black text-white uppercase tracking-wider">Panel Juri yang Tercatat Login</h3>
                        <p class="text-[11px] text-slate-400 mt-1">Nama dipetakan dari Court + posisi juri terhadap waktu hasil pertandingan.</p>
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-5 gap-3">
                    <?php for ($ji = 1; $ji <= $jumlah_juri_embu_aktif; $ji++): ?>
                        <?php $im = $identity_meta[$ji] ?? ['nama' => 'Juri '.$ji.' - identitas belum ditemukan', 'source' => 'missing', 'waktu_login' => null]; ?>
                        <div class="rounded-xl border border-slate-700 bg-slate-950/60 p-3">
                            <div class="text-[10px] font-black text-blue-400 uppercase tracking-widest">Juri <?= $ji ?></div>
                            <div class="text-sm font-bold text-white mt-1 break-words"><?= htmlspecialchars($im['nama'], ENT_QUOTES, 'UTF-8') ?></div>
                            <div class="mt-2 text-[10px]">
                                <?php if ($im['source'] === 'snapshot'): ?>
                                    <span class="text-emerald-300">✓ Snapshot saat SAHKAN<?= !empty($im['captured_at']) ? ' · '.htmlspecialchars($im['captured_at']) : '' ?></span>
                                <?php elseif ($im['source'] === 'time_match'): ?>
                                    <span class="text-emerald-300">✓ Sesuai waktu login<?= !empty($im['waktu_login']) ? ' · '.htmlspecialchars($im['waktu_login']) : '' ?></span>
                                <?php elseif ($im['source'] === 'fallback_latest'): ?>
                                    <span class="text-amber-300">⚠ Fallback log terakhir; data historis perlu verifikasi</span>
                                <?php else: ?>
                                    <span class="text-red-300">Identitas login belum ditemukan</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endfor; ?>
                </div>
            </div>

            <!-- CATATAN MUTU WASIT -->
            <div class="bg-gradient-to-r from-blue-900/40 to-slate-900 border-l-4 border-l-blue-500 border border-bordergray rounded-xl p-5 shadow-lg flex gap-4 items-start">
                <div class="bg-blue-500/20 p-2 rounded-lg"><svg class="w-6 h-6 text-blue-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg></div>
                <div>
                    <h3 class="text-sm font-black text-white uppercase tracking-wider mb-1">Catatan Mutu Wasit</h3>
                    <p class="text-sm text-slate-300 leading-relaxed font-medium">
                        <?php if ($deviasi_tertinggi >= 2.0): ?>
                            Nilai dari <b><?= htmlspecialchars($wasit_anomali, ENT_QUOTES, 'UTF-8') ?></b> terlihat paling berbeda dibanding juri lainnya, dengan selisih rata-rata <?= number_format($deviasi_tertinggi, 2) ?> poin. Sebaiknya hasil ini <b>dicek kembali</b> bersama video atau catatan pertandingan. Data ini hanya sebagai tanda untuk diperhatikan, bukan langsung berarti wasit tidak objektif.
                        <?php elseif ($deviasi_tertinggi >= 1.0): ?>
                            Ada sedikit perbedaan pola nilai pada partai ini. <b><?= htmlspecialchars($wasit_anomali, ENT_QUOTES, 'UTF-8') ?></b> memiliki selisih rata-rata paling besar, yaitu <?= number_format($deviasi_tertinggi, 2) ?> poin dibanding nilai juri lainnya. Sebaiknya tetap dipantau pada partai berikutnya.
                        <?php elseif ($deviasi_tertinggi > 0): ?>
                            Secara umum nilai para juri masih cukup berdekatan. Perbedaan terbesar ada pada <b><?= htmlspecialchars($wasit_anomali, ENT_QUOTES, 'UTF-8') ?></b>, sekitar <?= number_format($deviasi_tertinggi, 2) ?> poin dari pola nilai juri lainnya.
                        <?php else: ?>
                            Nilai para juri masih sama atau belum cukup berbeda untuk dianalisis.
                        <?php endif; ?>
                        <?php if ($wasit_bias !== '' && abs($bias_tertinggi) >= 1.0): ?>
                            Selain itu, nilai <b><?= htmlspecialchars($wasit_bias, ENT_QUOTES, 'UTF-8') ?></b> untuk pita Merah dan Putih terlihat memiliki pola yang berbeda sekitar <?= number_format(abs($bias_tertinggi), 2) ?> poin. Pola ini sebaiknya dibandingkan dengan beberapa partai lain sebelum dibuat kesimpulan.
                        <?php endif; ?>
                    </p>
                </div>
            </div>

            <!-- RINCIAN INDIKATOR PER JURI PADA PARTAI -->
            <div class="bg-cardbg border border-bordergray rounded-2xl shadow-xl overflow-hidden">
                <div class="p-5 border-b border-bordergray">
                    <h3 class="text-sm font-black text-white uppercase tracking-wider">Rincian Analisis Per Juri · Partai Terpilih</h3>
                    <p class="text-[11px] text-slate-400 mt-1">Deviasi dihitung terhadap median nilai juri lain pada pita yang sama.</p>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[900px] text-xs">
                        <thead class="bg-slate-950/70 text-slate-400 uppercase tracking-wider">
                            <tr><th class="px-4 py-3 text-left">Juri</th><th class="px-3 py-3 text-center">Merah</th><th class="px-3 py-3 text-center">Putih</th><th class="px-3 py-3 text-center">Deviasi rata-rata</th><th class="px-3 py-3 text-center">Arah deviasi</th><th class="px-3 py-3 text-center">Gap Merah-Putih</th><th class="px-4 py-3 text-left">Interpretasi</th></tr>
                        </thead>
                        <tbody class="divide-y divide-slate-800">
                        <?php for ($ji = 1; $ji <= $jumlah_juri_embu_aktif; $ji++): ?>
                            <?php
                                $am = $analisa_mutu[$ji] ?? auditFinalizeMetric(auditInitMetric($nama_wasit_map[$ji] ?? ('Juri '.$ji), $ji));
                                $smj = $scores_merah[$ji] ?? null; $spj = $scores_putih[$ji] ?? null;
                                $sgn = (float)$am['avg_signed_dev'];
                                $gap = $am['bias_gap'];
                            ?>
                            <tr class="hover:bg-slate-800/40">
                                <td class="px-4 py-3"><div class="font-bold text-white"><?= htmlspecialchars($am['nama'], ENT_QUOTES, 'UTF-8') ?></div><div class="text-[10px] text-slate-500">Juri <?= $ji ?></div></td>
                                <td class="px-3 py-3 text-center font-bold text-red-300"><?= $smj !== null ? number_format($smj, 2) : '-' ?></td>
                                <td class="px-3 py-3 text-center font-bold text-slate-200"><?= $spj !== null ? number_format($spj, 2) : '-' ?></td>
                                <td class="px-3 py-3 text-center text-white"><?= number_format($am['avg_abs_dev'], 2) ?></td>
                                <td class="px-3 py-3 text-center <?= abs($sgn) >= 1 ? 'text-amber-300' : 'text-slate-300' ?>"><?= ($sgn > 0 ? '+' : '') . number_format($sgn, 2) ?></td>
                                <td class="px-3 py-3 text-center text-white"><?= $gap === null ? '-' : (($gap > 0 ? '+' : '') . number_format($gap, 2)) ?></td>
                                <td class="px-4 py-3 text-slate-400"><?= htmlspecialchars($am['arah_bias'], ENT_QUOTES, 'UTF-8') ?></td>
                            </tr>
                        <?php endfor; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- AREA GRAFIK -->
            <div class="bg-cardbg border border-bordergray rounded-2xl p-4 sm:p-6 shadow-xl">
                <h2 class="text-xs sm:text-sm font-bold text-white uppercase tracking-wider mb-4">
                    Grafik Sebaran Nilai Juri per Nama
                </h2>

                <!--
                    LEGEND ATLET DIBUAT MANUAL.
                    Sebelumnya Chart.js hanya menampilkan kotak merah pada beberapa
                    kondisi sehingga nama atlet merah tidak terlihat. Dengan legend
                    HTML ini, nama atlet MERAH dan PUTIH selalu tampil.
                -->
                <div class="mb-5 grid grid-cols-1 md:grid-cols-2 gap-3">
                    <div class="flex items-start gap-3 rounded-xl border border-red-900/60 bg-red-950/20 px-4 py-3">
                        <span class="mt-1.5 block w-4 h-4 shrink-0 rounded-sm bg-red-500 border border-red-300/60"></span>
                        <div class="min-w-0">
                            <div class="text-[10px] font-black uppercase tracking-widest text-blue-300">Peserta / Tim<?= $has_putih ? " 1" : "" ?></div>
                            <div class="text-sm font-bold text-white leading-snug break-words">
                                <?= htmlspecialchars($nama_atlet_merah ?? $atlet_m ?? 'Atlet Merah', ENT_QUOTES, 'UTF-8') ?>
                            </div>
                            <?php if (!empty($kontingen_m)): ?>
                                <div class="text-[11px] text-slate-400 mt-0.5">
                                    <?= htmlspecialchars($kontingen_m, ENT_QUOTES, 'UTF-8') ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <?php if ($has_putih): ?>
                    <div class="flex items-start gap-3 rounded-xl border border-slate-500/60 bg-slate-100/10 px-4 py-3">
                        <span class="mt-1.5 block w-4 h-4 shrink-0 rounded-sm bg-slate-300 border border-white/70"></span>
                        <div class="min-w-0">
                            <div class="text-[10px] font-black uppercase tracking-widest text-slate-300">Peserta / Tim 2</div>
                            <div class="text-sm font-bold text-white leading-snug break-words">
                                <?= htmlspecialchars($nama_atlet_putih ?? ($rd['atlet_putih'] ?? 'Atlet Putih'), ENT_QUOTES, 'UTF-8') ?>
                            </div>
                            <?php if (!empty($kontingen_p)): ?>
                                <div class="text-[11px] text-slate-400 mt-0.5">
                                    <?= htmlspecialchars($kontingen_p, ENT_QUOTES, 'UTF-8') ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>

                <div class="relative h-[350px] sm:h-[450px] w-full">
                    <canvas id="grafikDetailWasit"></canvas>
                </div>
            </div>
        <?php endif; ?>
    </main>

    <script>
    (() => {
        const root = document.getElementById('live-monitor-courts');
        const statusEl = document.getElementById('live-monitor-status');
        const dotEl = document.getElementById('live-monitor-dot');
        if (!root || !statusEl || !dotEl) return;

        const POLL_MS = 15000;
        let timer = null;
        let busy = false;

        const esc = (value) => String(value ?? '')
            .replaceAll('&', '&amp;')
            .replaceAll('<', '&lt;')
            .replaceAll('>', '&gt;')
            .replaceAll('"', '&quot;')
            .replaceAll("'", '&#039;');

        function judgeCard(j) {
            const recorded = !!j?.tercatat;
            return `<div class="rounded-lg border ${recorded ? 'border-slate-700 bg-slate-900/70' : 'border-slate-800 bg-slate-950/60'} px-2.5 py-2 min-w-0">
                <div class="text-[9px] font-black uppercase tracking-wider ${recorded ? 'text-blue-400' : 'text-slate-600'}">Juri ${Number(j?.posisi || 0)}</div>
                <div class="mt-1 text-[11px] font-bold ${recorded ? 'text-white' : 'text-slate-600'} truncate" title="${esc(j?.nama || '')}">${recorded ? esc(j?.nama) : 'Belum tercatat'}</div>
                <div class="text-[8px] text-slate-600 mt-1 truncate">${recorded && j?.login_at ? esc(j.login_at) : '—'}</div>
            </div>`;
        }

        function renderCourt(court) {
            const sm = court?.session || {};
            const hasMatch = Number(sm.peserta_id || 0) > 0;
            const isRandori = Number(sm.is_randori || 0) === 1;
            const typeLabel = isRandori ? 'RANDORI' : 'EMBU';
            const typeClass = isRandori
                ? 'border-red-500/30 bg-red-500/10 text-red-300'
                : 'border-blue-500/30 bg-blue-500/10 text-blue-300';
            const merah = String(sm.nama_merah || '').trim() || '—';
            const putih = String(sm.nama_putih || '').trim();
            const kontM = String(sm.kontingen_merah || '').trim();
            const kontP = String(sm.kontingen_putih || '').trim();
            const judges = Array.isArray(court?.judges) ? court.judges : [];

            let matchup = `<div class="text-sm font-black text-slate-500">STANDBY</div>
                           <div class="text-[10px] text-slate-600 mt-1">Belum ada partai dipanggil ke matras.</div>`;
            if (hasMatch) {
                if (isRandori) {
                    matchup = `<div class="text-xs sm:text-sm font-black text-white leading-snug">${esc(sm.kategori || 'Partai aktif')}</div>
                        <div class="mt-2 grid grid-cols-[1fr_auto_1fr] items-center gap-2">
                            <div class="min-w-0">
                                <div class="text-[9px] font-black text-red-400 uppercase">Merah</div>
                                <div class="text-[11px] sm:text-xs font-bold text-white truncate" title="${esc(merah)}">${esc(merah)}</div>
                                <div class="text-[9px] text-slate-500 truncate">${esc(kontM)}</div>
                            </div>
                            <div class="text-[9px] font-black text-slate-600">VS</div>
                            <div class="min-w-0 text-right">
                                <div class="text-[9px] font-black text-slate-300 uppercase">Putih</div>
                                <div class="text-[11px] sm:text-xs font-bold text-white truncate" title="${esc(putih || '—')}">${esc(putih || '—')}</div>
                                <div class="text-[9px] text-slate-500 truncate">${esc(kontP)}</div>
                            </div>
                        </div>`;
                } else {
                    const adaPesertaKedua = putih && putih !== '-';
                    matchup = `<div class="text-xs sm:text-sm font-black text-white leading-snug">${esc(sm.kategori || 'Penampilan Embu')}</div>
                        <div class="mt-3 ${adaPesertaKedua ? 'grid grid-cols-1 sm:grid-cols-2 gap-3' : ''}">
                            <div class="min-w-0 rounded-lg border border-blue-500/20 bg-blue-500/5 px-3 py-2">
                                <div class="text-[9px] font-black text-blue-300 uppercase">${adaPesertaKedua ? 'Peserta / Tim 1' : 'Peserta / Tim'}</div>
                                <div class="text-[11px] sm:text-xs font-bold text-white truncate" title="${esc(merah)}">${esc(merah)}</div>
                                <div class="text-[9px] text-slate-500 truncate">${esc(kontM)}</div>
                            </div>
                            ${adaPesertaKedua ? `<div class="min-w-0 rounded-lg border border-slate-500/20 bg-slate-500/5 px-3 py-2">
                                <div class="text-[9px] font-black text-slate-300 uppercase">Peserta / Tim 2</div>
                                <div class="text-[11px] sm:text-xs font-bold text-white truncate" title="${esc(putih)}">${esc(putih)}</div>
                                <div class="text-[9px] text-slate-500 truncate">${esc(kontP)}</div>
                            </div>` : ''}
                        </div>`;
                }
            }

            return `<article class="bg-slate-950/85 p-4 sm:p-5">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <div class="text-[9px] uppercase tracking-[0.18em] text-slate-500 font-black">Court ${Number(court?.court_id || 0)} · Matras ${esc(court?.matras_label || '')}</div>
                        <div class="mt-1 flex items-center gap-2 flex-wrap">
                            <span class="inline-flex px-2 py-0.5 rounded-full border text-[8px] font-black ${typeClass}">${hasMatch ? typeLabel : 'STANDBY'}</span>
                            <span class="text-[9px] text-slate-500">Panel login tercatat: <b class="text-slate-300">${Number(court?.judge_count || 0)}/<?= (int)$jumlah_juri_embu_aktif ?></b></span>
                        </div>
                    </div>
                    <div class="text-[8px] text-slate-600">${sm.updated_at ? esc(sm.updated_at) : ''}</div>
                </div>
                <div class="mt-4 rounded-xl border border-slate-800 bg-slate-900/40 p-3">${matchup}</div>
                <div class="mt-3 grid grid-cols-2 sm:grid-cols-5 gap-2">${judges.map(judgeCard).join('')}</div>
            </article>`;
        }

        async function loadMonitor() {
            if (busy || document.hidden) return;
            busy = true;
            try {
                const res = await fetch('api_audit_monitor.php?_=' + Date.now(), {
                    cache: 'no-store',
                    credentials: 'same-origin'
                });
                if (!res.ok) throw new Error('HTTP ' + res.status);
                const data = await res.json();
                if (data.status !== 'success') throw new Error(data.message || 'Gagal membaca monitor');
                const courts = Array.isArray(data.courts) ? data.courts : [];
                root.innerHTML = courts.length
                    ? courts.map(renderCourt).join('')
                    : '<div class="bg-slate-950/80 p-5 text-xs text-slate-500">Belum ada Court aktif.</div>';
                statusEl.textContent = 'Aktif · ' + (data.generated_at || 'baru diperbarui');
                statusEl.className = 'font-bold text-emerald-300';
                dotEl.className = 'inline-block w-2.5 h-2.5 rounded-full bg-emerald-400';
            } catch (err) {
                statusEl.textContent = 'Monitor sementara tidak tersambung';
                statusEl.className = 'font-bold text-amber-300';
                dotEl.className = 'inline-block w-2.5 h-2.5 rounded-full bg-amber-400';
            } finally {
                busy = false;
            }
        }

        function schedule() {
            if (timer) clearInterval(timer);
            timer = setInterval(loadMonitor, POLL_MS);
        }

        document.addEventListener('visibilitychange', () => {
            if (!document.hidden) loadMonitor();
        });

        loadMonitor();
        schedule();
    })();
    </script>

    <?php if (!empty($trend_cards)): ?>
    <script>
    const auditTrendCards = <?= json_encode($trend_cards, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    auditTrendCards.forEach((card, idx) => {
        const canvas = document.getElementById('judgeTrend' + idx);
        if (!canvas) return;
        const pts = Array.isArray(card.points) ? card.points : [];
        new Chart(canvas.getContext('2d'), {
            type: 'line',
            data: {
                labels: pts.map(p => p.label),
                datasets: [{
                    data: pts.map(p => p.value),
                    borderColor: '#60a5fa',
                    backgroundColor: 'rgba(96,165,250,.12)',
                    borderWidth: 2,
                    pointRadius: 2.5,
                    pointHoverRadius: 4,
                    tension: .28,
                    fill: true
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                animation: false,
                plugins: { legend: { display: false }, tooltip: { callbacks: { label: c => 'Deviasi: ' + Number(c.parsed.y || 0).toFixed(2) + ' poin' } } },
                scales: {
                    x: { grid: { display: false }, ticks: { color: '#64748b', font: { size: 9 }, maxRotation: 0 } },
                    y: { grid: { color: 'rgba(51,65,85,.5)' }, ticks: { color: '#64748b', font: { size: 9 } } }
                }
            }
        });
    });
    </script>
    <?php endif; ?>

    <?php if ($ada_data): ?>
    <script>
        const ctx = document.getElementById('grafikDetailWasit').getContext('2d');
        const datasetsArray = [];

        datasetsArray.push({
            label: <?= json_encode($dataset_merah['label'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
            data: <?= json_encode($dataset_merah['data']) ?>,
            backgroundColor: 'rgba(239, 68, 68, 0.8)',
            borderColor: '#b91c1c',
            borderWidth: 2,
            borderRadius: 6
        });

        <?php if ($has_putih): ?>
        datasetsArray.push({
            label: <?= json_encode($dataset_putih['label'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
            data: <?= json_encode($dataset_putih['data']) ?>,
            backgroundColor: 'rgba(203, 213, 225, 0.8)',
            borderColor: '#64748b',
            borderWidth: 2,
            borderRadius: 6
        });
        <?php endif; ?>

        new Chart(ctx, {
            type: 'bar',
            data: {
                labels: <?= json_encode($grafik_labels) ?>,
                datasets: datasetsArray
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    y: { beginAtZero: false, min: 60, max: 100, grid: { color: '#334155' } },
                    x: { grid: { display: false }, ticks: { font: { weight: 'bold' } } }
                },
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                let label = context.dataset.label || '';
                                if (label) { label += ': '; }
                                if (context.parsed.y !== null) { label += context.parsed.y.toFixed(2); } 
                                else { label += 'Belum Menilai'; }
                                return label;
                            }
                        }
                    }
                }
            }
        });
    </script>
    <?php endif; ?>

</body>
</html>