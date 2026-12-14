<?php
/**
 * MASS KENSHI - API Snapshot Layar TV
 * SAHKAN + PUBLISH WINNER WATCH FIX V4
 * SAFE V40: fallback detail tie-break TV tanpa mengubah fungsi existing.
 * V43: TV CALL GATE - peserta hanya boleh tampil setelah PANGGIL KE MATRAS.
 *
 * Satu endpoint ringan untuk state TV + nilai Embu yang SUDAH DISAHKAN.
 * Tidak CREATE/ALTER TABLE dan tidak memuat input_penilaian.php.
 */

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');
header('X-Content-Type-Options: nosniff');

$startedAt = microtime(true);


/* =========================================================
 * TV TIE-BREAK AUTHORITATIVE V42
 * Sumber utama alasan = hasil_embu (hasil resmi SAHKAN NILAI).
 * Hanya membaca dan menyimpulkan; TIDAK UPDATE/INSERT/DELETE.
 * ========================================================= */
function tv42Bool($value): bool {
    if (is_bool($value)) return $value;
    if (is_int($value) || is_float($value)) return ((int)$value) === 1;
    return in_array(strtolower(trim((string)$value)), ['1','true','yes','on'], true);
}
function tv42T(array $row): float {
    if (array_key_exists('t_teknik', $row)) return (float)$row['t_teknik'];
    if (array_key_exists('teknik', $row)) return (float)$row['teknik'];
    // Histori sangat lama: "komposisi" pernah dipakai untuk T/6 Waza.
    return (float)($row['komposisi'] ?? 0);
}
function tv42K(array $row): float {
    if (array_key_exists('k_total', $row)) return (float)$row['k_total'];
    if (array_key_exists('subtotal', $row)) return (float)$row['subtotal'];
    return (float)($row['komposisi'] ?? 0);
}
function tv42DecodeDetail($json): array {
    if (is_array($json)) return array_values($json);
    if (!is_string($json) || trim($json) === '') return [];
    $d = json_decode($json, true);
    return is_array($d) ? array_values($d) : [];
}
function tv42TieSide(array $detail): ?array {
    $detail = array_values(array_filter($detail, 'is_array'));
    if (count($detail) < 1) return null;

    $active = array_values(array_filter($detail, static fn($r) => !tv42Bool($r['dianulir'] ?? false)));
    if (count($detail) === 5 && count($active) !== 3) {
        $sorted = [];
        foreach ($detail as $idx => $row) $sorted[] = ['row'=>$row,'idx'=>$idx,'k'=>tv42K($row)];
        usort($sorted, static function($a,$b) {
            if (abs($a['k']-$b['k']) > 0.000001) return $a['k'] <=> $b['k'];
            return $a['idx'] <=> $b['idx'];
        });
        $active = array_map(static fn($x) => $x['row'], array_slice($sorted, 1, 3));
    }

    $activeT = 0.0;
    foreach ($active as $r) $activeT += tv42T($r);

    $j1T = 0.0;
    foreach ($detail as $idx => $r) {
        $pos = (int)($r['juri'] ?? $r['posisi'] ?? ($idx+1));
        if ($pos === 1) { $j1T = tv42T($r); break; }
    }
    $allT = 0.0;
    foreach ($detail as $r) $allT += tv42T($r);

    return ['active_t'=>$activeT,'j1_t'=>$j1T,'all_t'=>$allT,'active_count'=>count($active),'judge_count'=>count($detail)];
}
function tv42BuildTieBreak(string $winner, float $tm, float $tp, array $detailM, array $detailP): ?array {
    $winner = strtolower(trim($winner));
    if (!in_array($winner, ['merah','putih'], true)) return null;
    $eps = 0.0001;
    if (abs($tm-$tp) > $eps) return null;

    $m = tv42TieSide($detailM);
    $p = tv42TieSide($detailP);
    if (!$m || !$p || $m['active_count'] !== 3 || $p['active_count'] !== 3) return null;
    $fmt = static fn($v) => number_format((float)$v, 1, '.', '');
    $label = strtoupper($winner);

    $d3 = $m['active_t']-$p['active_t'];
    if (abs($d3) > $eps) {
        $resolved = $d3 > 0 ? 'merah' : 'putih';
        if ($resolved !== $winner) return null;
        return ['visible'=>true,'stage'=>'teknik_3_juri','winner'=>$winner,
            'text'=>'Nilai akhir sama. Pemenang ditentukan berdasarkan jumlah Nilai Teknik (T) dari 3 Juri yang tidak dicoret.',
            'metric'=>'MERAH '.$fmt($m['active_t']).' · PUTIH '.$fmt($p['active_t']).' → '.$label.' MENANG'];
    }

    $d1 = $m['j1_t']-$p['j1_t'];
    if (abs($d1) > $eps) {
        $resolved = $d1 > 0 ? 'merah' : 'putih';
        if ($resolved !== $winner) return null;
        return ['visible'=>true,'stage'=>'teknik_juri_1','winner'=>$winner,
            'text'=>'Nilai akhir dan jumlah Nilai Teknik (T) 3 Juri yang tidak dicoret sama. Pemenang ditentukan berdasarkan Nilai Teknik (T) Juri 1.',
            'metric'=>'JURI 1 · MERAH '.$fmt($m['j1_t']).' · PUTIH '.$fmt($p['j1_t']).' → '.$label.' MENANG'];
    }

    $d5 = $m['all_t']-$p['all_t'];
    if ($m['judge_count'] === 5 && $p['judge_count'] === 5 && abs($d5) > $eps) {
        $resolved = $d5 > 0 ? 'merah' : 'putih';
        if ($resolved !== $winner) return null;
        return ['visible'=>true,'stage'=>'teknik_5_juri','winner'=>$winner,
            'text'=>'Nilai akhir, jumlah Nilai Teknik (T) 3 Juri yang tidak dicoret, dan Nilai Teknik (T) Juri 1 sama. Pemenang ditentukan berdasarkan jumlah Nilai Teknik (T) seluruh 5 Juri.',
            'metric'=>'5 JURI · MERAH '.$fmt($m['all_t']).' · PUTIH '.$fmt($p['all_t']).' → '.$label.' MENANG'];
    }
    return null;
}

try {
    require_once __DIR__ . '/config.php';

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    $courtId = max(1, (int)($_GET['court_id'] ?? $_GET['court'] ?? 1));

    // PUBLISH WINNER WATCH FIX V4
    // Endpoint super-ringan khusus mendeteksi Publish Pemenang.
    // Dipakai hanya sesudah nilai final tersedia, jadi tidak membebani seluruh pertandingan.
    if ((int)($_GET['winner_only'] ?? 0) === 1) {
        $stWinner = $pdo->prepare(
            'SELECT court_id, peserta_id, pemenang, is_published,
                    total_nilai_merah, total_nilai_putih, active_corner, updated_at
             FROM session_matras
             WHERE court_id = ? LIMIT 1'
        );
        $stWinner->execute([$courtId]);
        $w = $stWinner->fetch(PDO::FETCH_ASSOC) ?: [];

        echo json_encode([
            'status' => 'success',
            'winner_state' => [
                'court_id' => (int)($w['court_id'] ?? $courtId),
                'peserta_id' => (int)($w['peserta_id'] ?? 0),
                'pemenang' => $w['pemenang'] ?? null,
                'is_published' => (int)($w['is_published'] ?? 0),
                'total_nilai_merah' => (float)($w['total_nilai_merah'] ?? 0),
                'total_nilai_putih' => (float)($w['total_nilai_putih'] ?? 0),
                'active_corner' => $w['active_corner'] ?? 'merah',
                'updated_at' => $w['updated_at'] ?? null,
            ],
            'server_ms' => round((microtime(true) - $startedAt) * 1000, 2),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    // 1) State utama matras.
    $stSession = $pdo->prepare('SELECT * FROM session_matras WHERE court_id = ? LIMIT 1');
    $stSession->execute([$courtId]);
    $session = $stSession->fetch(PDO::FETCH_ASSOC) ?: [
        'court_id' => $courtId,
        'peserta_id' => 0,
        'kategori' => '',
        'nama' => '',
        'kontingen' => '',
        'nama_merah' => '',
        'kontingen_merah' => '',
        'nama_putih' => '',
        'kontingen_putih' => '',
        'total_nilai_merah' => 0,
        'total_nilai_putih' => 0,
        'pemenang' => null,
        'is_randori' => 0,
        'is_beregu' => 0,
        'is_berpasangan' => 0,
        'active_corner' => 'merah',
        'is_published' => 0,
        'updated_at' => null,
    ];

    $pesertaId = max(0, (int)($session['peserta_id'] ?? 0));

    foreach (['court_id','peserta_id','is_randori','is_beregu','is_berpasangan','is_published'] as $key) {
        if (array_key_exists($key, $session)) $session[$key] = (int)$session[$key];
    }
    foreach (['total_nilai_merah','total_nilai_putih'] as $key) {
        if (array_key_exists($key, $session)) $session[$key] = (float)$session[$key];
    }

    // V43 TV CALL GATE
    // session_matras boleh sudah berisi peserta saat operator hanya memilih partai.
    // Layar TV baru boleh menampilkan peserta bila Panitera benar-benar menekan
    // PANGGIL KE MATRAS dan state partai aktif tercatat di panitera_assignment_state.
    $callActive = false;
    if ($pesertaId > 0) {
        try {
            $stCall = $pdo->prepare(
                'SELECT status
                 FROM panitera_assignment_state
                 WHERE court_id = ? AND rundown_id = ?
                 LIMIT 1'
            );
            $stCall->execute([$courtId, $pesertaId]);
            $callActive = strtolower(trim((string)$stCall->fetchColumn())) === 'active';
        } catch (Throwable $e) {
            // Fail-safe: bila state panggil tidak dapat dibaca, jangan bocorkan peserta ke TV.
            $callActive = false;
        }
    }
    $session['call_active'] = $callActive ? 1 : 0;

    // 2) State presentasi Beregu.
    $presentation = [
        'peserta_id' => $pesertaId,
        'mode' => 'team',
        'nama_atlet' => '',
        'foto_atlet' => '',
        'urutan_atlet' => 0,
        'total_atlet' => 0,
        'updated_at' => null,
    ];

    try {
        $stPres = $pdo->prepare('SELECT peserta_id, mode, nama_atlet, foto_atlet, urutan_atlet, total_atlet, updated_at
                                 FROM tv_presensi_state WHERE court_id = ? LIMIT 1');
        $stPres->execute([$courtId]);
        $rowPres = $stPres->fetch(PDO::FETCH_ASSOC);
        if ($rowPres && (int)($rowPres['peserta_id'] ?? 0) === $pesertaId) {
            $presentation = $rowPres;
            $presentation['peserta_id'] = (int)($presentation['peserta_id'] ?? 0);
            $presentation['urutan_atlet'] = (int)($presentation['urutan_atlet'] ?? 0);
            $presentation['total_atlet'] = (int)($presentation['total_atlet'] ?? 0);
        }
    } catch (Throwable $e) {
        // Fallback team; endpoint realtime tidak melakukan migrasi.
    }

    // 3) HANYA nilai Embu yang sudah disahkan.
    $scores = [
        'merah' => [
            'detail' => [], 'nilai_murni' => 0.0, 'denda' => 0.0,
            'total' => 0.0, 'disahkan' => false, 'disahkan_at' => null,
            'waktu_terpakai_detik' => null,
        ],
        'putih' => [
            'detail' => [], 'nilai_murni' => 0.0, 'denda' => 0.0,
            'total' => 0.0, 'disahkan' => false, 'disahkan_at' => null,
            'waktu_terpakai_detik' => null,
        ],
    ];

    if ($pesertaId > 0 && (int)($session['is_randori'] ?? 0) !== 1) {
        try {
            // SAFE V40: sumber utama TETAP Court aktif seperti sebelumnya.
            // Hanya bila salah satu sudut tidak ditemukan, cari histori peserta yang sama
            // dari Court lain sebagai fallback READ-ONLY untuk kebutuhan alasan tie-break TV.
            // Tidak mengubah session_matras, nilai, pemenang, timer, atau database.
            $stScore = $pdo->prepare(
                'SELECT court_id, sudut, nilai_murni, denda, total_nilai, detail_juri, disahkan_at
                 FROM penilaian_embu_disahkan
                 WHERE peserta_id = ?
                 ORDER BY CASE WHEN court_id = ? THEN 0 ELSE 1 END ASC,
                          disahkan_at DESC'
            );
            $stScore->execute([$pesertaId, $courtId]);

            $seenSides = [];
            foreach ($stScore->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $side = strtolower(trim((string)($row['sudut'] ?? '')));
                if (!isset($scores[$side]) || isset($seenSides[$side])) continue;

                $detail = [];
                if (!empty($row['detail_juri'])) {
                    $decoded = json_decode((string)$row['detail_juri'], true);
                    if (is_array($decoded)) $detail = $decoded;
                }

                // Untuk alasan tie-break diperlukan detail juri. Record kosong tidak boleh
                // mengalahkan record final valid yang mungkin berada pada histori berikutnya.
                if (!$detail) continue;

                $scores[$side] = [
                    'detail' => $detail,
                    'nilai_murni' => (float)($row['nilai_murni'] ?? 0),
                    'denda' => (float)($row['denda'] ?? 0),
                    'total' => (float)($row['total_nilai'] ?? 0),
                    'disahkan' => true,
                    'disahkan_at' => $row['disahkan_at'] ?? null,
                    'waktu_terpakai_detik' => null,
                ];
                $seenSides[$side] = true;

                if (isset($seenSides['merah'], $seenSides['putih'])) break;
            }
        } catch (Throwable $e) {
            // Jangan matikan TV bila instalasi lama belum punya tabel final.
        }

        // EMBU TIMER KONTINGEN V5
        // Timer sudah disimpan oleh Input Penilaian di embu_denda_state.
        // Snapshot TV hanya MEMBACA nilai finalnya; tidak membuat tabel/query migrasi.
        try {
            $stTimer = $pdo->prepare(
                'SELECT sudut, waktu_terpakai_detik
                 FROM embu_denda_state
                 WHERE court_id = ? AND peserta_id = ?'
            );
            $stTimer->execute([$courtId, $pesertaId]);
            foreach ($stTimer->fetchAll(PDO::FETCH_ASSOC) as $timerRow) {
                $timerSide = strtolower(trim((string)($timerRow['sudut'] ?? '')));
                if (!isset($scores[$timerSide])) continue;
                $timerValue = $timerRow['waktu_terpakai_detik'] ?? null;
                $scores[$timerSide]['waktu_terpakai_detik'] =
                    ($timerValue === null || $timerValue === '')
                    ? null
                    : max(0, (int)$timerValue);
            }
        } catch (Throwable $e) {
            // Instalasi lama tanpa embu_denda_state tetap aman.
        }
    }

    // V42: alasan tie-break resmi. Utamakan hasil_embu karena ini adalah
    // record hasil yang dipakai Input Penilaian saat menetapkan pemenang.
    $tieBreakDecision = null;
    if ($pesertaId > 0 && (int)($session['is_randori'] ?? 0) !== 1) {
        $winnerForReason = strtolower(trim((string)($session['pemenang'] ?? '')));
        $tmForReason = (float)($session['total_nilai_merah'] ?? 0);
        $tpForReason = (float)($session['total_nilai_putih'] ?? 0);
        $detailMReason = (array)($scores['merah']['detail'] ?? []);
        $detailPReason = (array)($scores['putih']['detail'] ?? []);

        try {
            $stHasil = $pdo->prepare(
                'SELECT total_nilai_merah,total_nilai_putih,pemenang,
                        detail_juri,detail_juri_merah,detail_juri_putih
                 FROM hasil_embu
                 WHERE peserta_id = ?
                 ORDER BY id DESC LIMIT 1'
            );
            $stHasil->execute([$pesertaId]);
            $hr = $stHasil->fetch(PDO::FETCH_ASSOC) ?: null;
            if ($hr) {
                $hw = strtolower(trim((string)($hr['pemenang'] ?? '')));
                if (in_array($hw, ['merah','putih'], true)) $winnerForReason = $hw;

                // Total yang tampil di TV/session tetap menjadi syarat "nilai sama".
                // hasil_embu hanya menjadi fallback bila session belum terisi.
                if ($tmForReason == 0.0 && isset($hr['total_nilai_merah'])) $tmForReason = (float)$hr['total_nilai_merah'];
                if ($tpForReason == 0.0 && isset($hr['total_nilai_putih'])) $tpForReason = (float)$hr['total_nilai_putih'];

                $hm = tv42DecodeDetail($hr['detail_juri_merah'] ?? '');
                if (!$hm) $hm = tv42DecodeDetail($hr['detail_juri'] ?? '');
                $hp = tv42DecodeDetail($hr['detail_juri_putih'] ?? '');
                if ($hm) $detailMReason = $hm;
                if ($hp) $detailPReason = $hp;
            }
        } catch (Throwable $e) {
            // Instalasi lama/kolom berbeda: fallback ke penilaian_embu_disahkan di atas.
        }

        $tieBreakDecision = tv42BuildTieBreak(
            $winnerForReason,
            $tmForReason,
            $tpForReason,
            $detailMReason,
            $detailPReason
        );
    }

    // V2: version memasukkan isi skor final, bukan hanya timestamp.
    // Ini mencegah TV menganggap snapshot "sama" ketika perubahan terjadi
    // pada detik yang sama.
    $scoreVersion = [
        'merah' => [
            'ok' => $scores['merah']['disahkan'],
            'total' => $scores['merah']['total'],
            'denda' => $scores['merah']['denda'],
            'detail' => $scores['merah']['detail'],
            'waktu' => $scores['merah']['waktu_terpakai_detik'],
            'at' => $scores['merah']['disahkan_at'],
        ],
        'putih' => [
            'ok' => $scores['putih']['disahkan'],
            'total' => $scores['putih']['total'],
            'denda' => $scores['putih']['denda'],
            'detail' => $scores['putih']['detail'],
            'waktu' => $scores['putih']['waktu_terpakai_detik'],
            'at' => $scores['putih']['disahkan_at'],
        ],
    ];

    $versionPayload = [
        'court' => $courtId,
        'peserta' => $pesertaId,
        'session_updated' => $session['updated_at'] ?? null,
        'presentation_updated' => $presentation['updated_at'] ?? null,
        'presentation_mode' => $presentation['mode'] ?? 'team',
        'presentation_order' => $presentation['urutan_atlet'] ?? 0,
        'scores' => $scoreVersion,
        'winner' => $session['pemenang'] ?? null,
        'total_merah' => (float)($session['total_nilai_merah'] ?? 0),
        'total_putih' => (float)($session['total_nilai_putih'] ?? 0),
        'published' => (int)($session['is_published'] ?? 0),
        'corner' => $session['active_corner'] ?? 'merah',
        'tie_break' => $tieBreakDecision,
        // V43: perubahan tombol PANGGIL harus mengubah snapshot_version.
        'call_active' => $callActive ? 1 : 0,
    ];

    $snapshotVersion = sha1(json_encode($versionPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

    echo json_encode([
        'status' => 'success',
        'data' => $session,
        'presentation' => $presentation,
        'scores' => $scores,
        'tie_break' => $tieBreakDecision,
        'call_active' => $callActive ? 1 : 0,
        'snapshot_version' => $snapshotVersion,
        'server_ms' => round((microtime(true) - $startedAt) * 1000, 2),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'status' => 'error',
        'message' => 'Gagal membaca snapshot Layar TV.',
        'server_ms' => round((microtime(true) - $startedAt) * 1000, 2),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}
