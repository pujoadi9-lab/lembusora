<?php
declare(strict_types=1);

session_start();
require_once __DIR__ . '/config.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

function jsonResponse(array $data, int $code = 200): never {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function requireAdmin(): void {
    if (empty($_SESSION['admin_logged_in'])) {
        jsonResponse(['status' => 'error', 'message' => 'Akses admin diperlukan'], 401);
    }
}

function inputData(): array {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $raw = file_get_contents('php://input');
        $data = json_decode($raw ?: '', true);
        if (!is_array($data)) {
            $data = $_POST;
        }
        return $data;
    }
    return $_GET;
}

function matchRow(PDO $pdo, int $id, bool $forUpdate = false): ?array {
    $sql = 'SELECT * FROM pertandingan WHERE id = ?';
    if ($forUpdate) $sql .= ' FOR UPDATE';
    $st = $pdo->prepare($sql);
    $st->execute([$id]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

function writeLog(PDO $pdo, ?int $matchId, ?int $courtId, string $event, array $payload = []): void {
    $st = $pdo->prepare(
        'INSERT INTO pertandingan_log (pertandingan_id, court_id, event_type, payload)
         VALUES (?, ?, ?, ?)'
    );
    $st->execute([
        $matchId ?: null,
        $courtId ?: null,
        $event,
        json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
    ]);
}

function nextMatch(PDO $pdo, array $match, bool $forUpdate = false): ?array {
    $round = (int)$match['round_no'] + 1;
    $matchNo = (int)ceil((int)$match['match_no'] / 2);
    $sql = 'SELECT * FROM pertandingan WHERE kelas_id=? AND round_no=? AND match_no=? AND is_third_place=0';
    if ($forUpdate) $sql .= ' FOR UPDATE';
    $st = $pdo->prepare($sql);
    $st->execute([(int)$match['kelas_id'], $round, $matchNo]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

/**
 * V5 keeps the existing V4 single-elimination data model stable.
 * It does NOT pretend to implement a true losers bracket.
 * A future DE engine can use the same match graph fields (next_match_id/loser_id)
 * without changing the API contract.
 */
function advanceWinner(PDO $pdo, array $match, int $winnerId): ?int {
    $next = nextMatch($pdo, $match, true);
    if (!$next) return null;

    $slot = ((int)$match['match_no'] % 2 === 1) ? 'red_atlet_id' : 'white_atlet_id';
    $sql = "UPDATE pertandingan
            SET {$slot}=?, status=CASE
                WHEN red_atlet_id IS NOT NULL AND white_atlet_id IS NOT NULL THEN 'queued'
                ELSE status END
            WHERE id=?";
    $pdo->prepare($sql)->execute([$winnerId, (int)$next['id']]);
    $pdo->prepare('UPDATE pertandingan SET next_match_id=? WHERE id=?')
        ->execute([(int)$next['id'], (int)$match['id']]);

    return (int)$next['id'];
}

function validatePositiveInt($value, string $name): int {
    $n = filter_var($value, FILTER_VALIDATE_INT);
    if ($n === false || $n <= 0) {
        jsonResponse(['status'=>'error','message'=>"$name tidak valid"], 422);
    }
    return (int)$n;
}

$in = inputData();
$action = strtolower(trim((string)($in['action'] ?? 'list')));

try {
    /* Public read-only endpoints */
    if ($action === 'live') {
        $courtId = (int)($in['court_id'] ?? 0);
        $st = $pdo->prepare('SELECT * FROM v_live_court WHERE court_id=?');
        $st->execute([$courtId]);
        jsonResponse(['status'=>'success','data'=>$st->fetch(PDO::FETCH_ASSOC) ?: null]);
    }

    if ($action === 'public') {
        $st = $pdo->query('SELECT * FROM v_live_court ORDER BY court_id');
        jsonResponse(['status'=>'success','data'=>$st->fetchAll(PDO::FETCH_ASSOC),'server_time'=>date('c')]);
    }

    requireAdmin();

    if ($action === 'list') {
        $kid = validatePositiveInt($in['kelas_id'] ?? 0, 'kelas_id');
        $sql = "SELECT p.*, mk.nama_kategori,
                       ar.nama_lengkap AS red_nama,
                       aw.nama_lengkap AS white_nama,
                       kr.nama_kontingen AS red_kontingen,
                       kw.nama_kontingen AS white_kontingen,
                       c.nama AS court_nama,
                       CASE WHEN p.timer_running=1 AND p.timer_started_at IS NOT NULL
                            THEN GREATEST(0, p.timer_seconds - TIMESTAMPDIFF(SECOND,p.timer_started_at,NOW()))
                            ELSE p.timer_seconds END AS timer_display_seconds
                FROM pertandingan p
                JOIN master_kelas mk ON mk.id=p.kelas_id
                LEFT JOIN atlet ar ON ar.id=p.red_atlet_id
                LEFT JOIN kontingen kr ON kr.id=ar.kontingen_id
                LEFT JOIN atlet aw ON aw.id=p.white_atlet_id
                LEFT JOIN kontingen kw ON kw.id=aw.kontingen_id
                LEFT JOIN courts c ON c.id=p.court_id
                WHERE p.kelas_id=?
                ORDER BY p.round_no,p.match_no";
        $st = $pdo->prepare($sql);
        $st->execute([$kid]);
        jsonResponse(['status'=>'success','data'=>$st->fetchAll(PDO::FETCH_ASSOC)]);
    }

    if ($action === 'generate') {
        $kid = validatePositiveInt($in['kelas_id'] ?? 0, 'kelas_id');

        $st = $pdo->prepare('SELECT * FROM master_kelas WHERE id=? AND status_aktif=1');
        $st->execute([$kid]);
        $mk = $st->fetch(PDO::FETCH_ASSOC);
        if (!$mk || strcasecmp((string)$mk['jenis_lomba'], 'Randori') !== 0) {
            jsonResponse(['status'=>'error','message'=>'Kelas Randori tidak ditemukan'],404);
        }

        $st = $pdo->prepare(
            "SELECT DISTINCT a.id,a.nama_lengkap
             FROM atlet a
             WHERE COALESCE(a.status_timbang,'Belum Timbang') NOT IN ('Gagal','Batal')
               AND (
                 EXISTS (
                   SELECT 1 FROM pemetaan_by_name p
                   WHERE p.atlet_id=a.id
                     AND LOWER(TRIM(p.kategori_tanding))=LOWER(TRIM(?))
                 )
                 OR EXISTS (
                   SELECT 1 FROM pendaftaran_atlet pa
                   WHERE pa.atlet_id=a.id AND pa.kelas_id=?
                 )
               )
             ORDER BY a.id"
        );
        $st->execute([(string)$mk['nama_kategori'],$kid]);
        $participants = $st->fetchAll(PDO::FETCH_ASSOC);

        if (count($participants) < 2) {
            jsonResponse(['status'=>'error','message'=>'Minimal 2 peserta valid'],422);
        }

        $pdo->beginTransaction();

        /* Do not leave orphan court pointers. */
        $pdo->prepare(
            'UPDATE courts c LEFT JOIN pertandingan p ON p.id=c.current_match_id
             SET c.current_match_id=NULL, c.status=IF(c.status="maintenance","maintenance","idle")
             WHERE p.kelas_id=?'
        )->execute([$kid]);

        $pdo->prepare('DELETE FROM pertandingan_log WHERE pertandingan_id IN
                       (SELECT id FROM (SELECT id FROM pertandingan WHERE kelas_id=?) x)')->execute([$kid]);
        $pdo->prepare('DELETE FROM pertandingan WHERE kelas_id=?')->execute([$kid]);
        $pdo->prepare('DELETE FROM klasemen_juara WHERE kelas_id=?')->execute([$kid]);

        $n = count($participants);
        $size = 1;
        while ($size < $n) $size *= 2;
        $rounds = (int)round(log($size, 2));

        $insert = $pdo->prepare(
            "INSERT INTO pertandingan
             (kelas_id,round_no,match_no,stage,red_atlet_id,white_atlet_id,status,
              duration_seconds,timer_seconds,timer_running,winner_color)
             VALUES (?,?,?,?,?,?,?,?,?,?,NULL)"
        );

        $created = [];
        for ($m=1,$i=0; $m <= $size/2; $m++,$i+=2) {
            $red = isset($participants[$i]) ? (int)$participants[$i]['id'] : null;
            $white = isset($participants[$i+1]) ? (int)$participants[$i+1]['id'] : null;
            $status = $white ? 'queued' : 'bye';

            $insert->execute([$kid,1,$m,'ROUND_1',$red,$white,$status,180,180,0]);
            $id = (int)$pdo->lastInsertId();
            $created[] = $id;

            if (!$white) {
                $pdo->prepare(
                    "UPDATE pertandingan
                     SET winner_id=?,winner_color='red',loser_id=NULL,status='bye',
                         finished_at=NOW(),timer_running=0
                     WHERE id=?"
                )->execute([$red,$id]);
            }
        }

        for ($r=2; $r <= $rounds; $r++) {
            $count = (int)($size / (2 ** $r));
            for ($m=1; $m <= $count; $m++) {
                $insert->execute([$kid,$r,$m,"ROUND_{$r}",null,null,'queued',180,180,0]);
            }
        }

        /* Third-place match: only created when the class has at least 4 participants. */
        if ($n >= 4) {
            $insert->execute([$kid,$rounds+1,1,'THIRD_PLACE',null,null,'queued',180,180,0]);
            $thirdId = (int)$pdo->lastInsertId();
            $semiRound = max(1,$rounds-1);
            $st = $pdo->prepare(
                'SELECT id FROM pertandingan WHERE kelas_id=? AND round_no=? AND is_third_place=0 ORDER BY match_no'
            );
            $st->execute([$kid,$semiRound]);
            foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $mid) {
                $pdo->prepare('UPDATE pertandingan SET third_match_id=? WHERE id=?')
                    ->execute([$thirdId,(int)$mid]);
            }
        }

        /* Propagate first-round BYEs forward safely. */
        $st = $pdo->prepare("SELECT * FROM pertandingan WHERE kelas_id=? AND status='bye' ORDER BY round_no,match_no");
        $st->execute([$kid]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $bye) {
            $next = nextMatch($pdo,$bye,true);
            if ($next) {
                $slot = ((int)$bye['match_no'] % 2 === 1) ? 'red_atlet_id' : 'white_atlet_id';
                $pdo->prepare("UPDATE pertandingan SET {$slot}=? WHERE id=?")
                    ->execute([(int)$bye['winner_id'],(int)$next['id']]);
            }
        }

        $pdo->prepare("UPDATE master_kelas SET status_drawing='Sudah Diundi' WHERE id=?")->execute([$kid]);
        $pdo->commit();

        jsonResponse([
            'status'=>'success',
            'message'=>"Bracket $n peserta / $size slot berhasil dibuat.",
            'jumlah_peserta'=>$n,
            'jumlah_slot'=>$size,
            'jumlah_babak'=>$rounds
        ]);
    }

    if ($action === 'set_timer') {
        $mid = validatePositiveInt($in['match_id'] ?? 0, 'match_id');
        $seconds = max(0,min(3600,(int)($in['seconds'] ?? 180)));
        if (!matchRow($pdo,$mid)) jsonResponse(['status'=>'error','message'=>'Match tidak ditemukan'],404);

        $pdo->prepare(
            'UPDATE pertandingan
             SET timer_seconds=?, timer_running=0, timer_started_at=NULL
             WHERE id=?'
        )->execute([$seconds,$mid]);
        writeLog($pdo,$mid,null,'TIMER_SET',['seconds'=>$seconds]);
        jsonResponse(['status'=>'success','seconds'=>$seconds]);
    }

    if ($action === 'timer') {
        $mid = validatePositiveInt($in['match_id'] ?? 0, 'match_id');
        $op = strtolower((string)($in['op'] ?? 'pause'));
        if (!in_array($op,['start','pause','reset'],true)) {
            jsonResponse(['status'=>'error','message'=>'Operasi timer tidak valid'],422);
        }

        $pdo->beginTransaction();
        $m = matchRow($pdo,$mid,true);
        if (!$m) {
            $pdo->rollBack();
            jsonResponse(['status'=>'error','message'=>'Match tidak ditemukan'],404);
        }

        if ($op === 'start') {
            if ((int)$m['timer_seconds'] <= 0) {
                $pdo->rollBack();
                jsonResponse(['status'=>'error','message'=>'Waktu timer sudah 00:00. Reset atau set waktu terlebih dahulu.'],422);
            }
            $pdo->prepare(
                "UPDATE pertandingan
                 SET timer_running=1,timer_started_at=NOW(),
                     status=IF(status='called','running',status),
                     started_at=COALESCE(started_at,NOW())
                 WHERE id=?"
            )->execute([$mid]);
        } elseif ($op === 'pause') {
            if ((int)$m['timer_running'] === 1 && !empty($m['timer_started_at'])) {
                $left = max(0,(int)$m['timer_seconds'] -
                    (time() - strtotime((string)$m['timer_started_at'])));
                $pdo->prepare(
                    'UPDATE pertandingan SET timer_seconds=?,timer_running=0,timer_started_at=NULL WHERE id=?'
                )->execute([$left,$mid]);
            } else {
                $pdo->prepare('UPDATE pertandingan SET timer_running=0,timer_started_at=NULL WHERE id=?')
                    ->execute([$mid]);
            }
        } else {
            $pdo->prepare(
                'UPDATE pertandingan
                 SET timer_seconds=duration_seconds,timer_running=0,timer_started_at=NULL
                 WHERE id=?'
            )->execute([$mid]);
        }

        writeLog($pdo,$mid,(int)$m['court_id'],'TIMER_'.$op);
        $pdo->commit();

        $fresh = matchRow($pdo,$mid);
        $display = $fresh ? ((int)$fresh['timer_running'] && $fresh['timer_started_at']
            ? max(0,(int)$fresh['timer_seconds']-(time()-strtotime((string)$fresh['timer_started_at'])))
            : (int)$fresh['timer_seconds']) : 0;

        jsonResponse(['status'=>'success','op'=>$op,'timer_seconds'=>$display]);
    }

    if ($action === 'score') {
        $mid = validatePositiveInt($in['match_id'] ?? 0, 'match_id');
        $red = max(0,(int)($in['score_red'] ?? 0));
        $white = max(0,(int)($in['score_white'] ?? 0));

        $m = matchRow($pdo,$mid);
        if (!$m) jsonResponse(['status'=>'error','message'=>'Match tidak ditemukan'],404);
        if (in_array($m['status'],['completed','cancelled','bye'],true)) {
            jsonResponse(['status'=>'error','message'=>'Match sudah tidak dapat diubah'],409);
        }

        $pdo->prepare(
            "UPDATE pertandingan SET score_red=?,score_white=?,
             status=IF(status='called','running',status) WHERE id=?"
        )->execute([$red,$white,$mid]);
        writeLog($pdo,$mid,(int)$m['court_id'],'SCORE',['red'=>$red,'white'=>$white]);
        jsonResponse(['status'=>'success']);
    }

    if ($action === 'assign') {
        $mid = validatePositiveInt($in['match_id'] ?? 0, 'match_id');
        $cid = validatePositiveInt($in['court_id'] ?? 0, 'court_id');

        $pdo->beginTransaction();
        $m = matchRow($pdo,$mid,true);
        if (!$m) {
            $pdo->rollBack();
            jsonResponse(['status'=>'error','message'=>'Match tidak ditemukan'],404);
        }
        $cst = $pdo->prepare('SELECT * FROM courts WHERE id=? FOR UPDATE');
        $cst->execute([$cid]);
        $court = $cst->fetch(PDO::FETCH_ASSOC);
        if (!$court) {
            $pdo->rollBack();
            jsonResponse(['status'=>'error','message'=>'Court tidak ditemukan'],404);
        }
        if ((string)$court['status'] === 'maintenance') {
            $pdo->rollBack();
            jsonResponse(['status'=>'error','message'=>'Court sedang maintenance'],409);
        }
        if (!empty($court['current_match_id']) && (int)$court['current_match_id'] !== $mid) {
            $pdo->rollBack();
            jsonResponse(['status'=>'error','message'=>'Court sedang dipakai pertandingan lain'],409);
        }

        if (!empty($m['court_id']) && (int)$m['court_id'] !== $cid) {
            $pdo->prepare('UPDATE courts SET current_match_id=NULL,status=IF(status="maintenance","maintenance","idle") WHERE id=?')
                ->execute([(int)$m['court_id']]);
        }

        $pdo->prepare('UPDATE pertandingan SET court_id=? WHERE id=?')->execute([$cid,$mid]);
        $pdo->prepare("UPDATE courts SET current_match_id=?,status='ready' WHERE id=?")->execute([$mid,$cid]);
        writeLog($pdo,$mid,$cid,'ASSIGN');
        $pdo->commit();
        jsonResponse(['status'=>'success']);
    }

    if ($action === 'call') {
        $mid = validatePositiveInt($in['match_id'] ?? 0, 'match_id');

        $pdo->beginTransaction();
        $m = matchRow($pdo,$mid,true);
        if (!$m) {
            $pdo->rollBack();
            jsonResponse(['status'=>'error','message'=>'Match tidak ditemukan'],404);
        }
        if (empty($m['red_atlet_id']) || empty($m['white_atlet_id'])) {
            $pdo->rollBack();
            jsonResponse(['status'=>'error','message'=>'Peserta belum lengkap'],422);
        }
        if (!empty($m['court_id'])) {
            $cst = $pdo->prepare('SELECT * FROM courts WHERE id=? FOR UPDATE');
            $cst->execute([(int)$m['court_id']]);
            $court = $cst->fetch(PDO::FETCH_ASSOC);
            if (!$court || (string)$court['status']==='maintenance') {
                $pdo->rollBack();
                jsonResponse(['status'=>'error','message'=>'Court tidak tersedia'],409);
            }
            if (!empty($court['current_match_id']) && (int)$court['current_match_id'] !== $mid) {
                $pdo->rollBack();
                jsonResponse(['status'=>'error','message'=>'Court sedang dipakai pertandingan lain'],409);
            }
        }
        if ($m['status'] === 'completed') {
            $pdo->rollBack();
            jsonResponse(['status'=>'error','message'=>'Match sudah selesai'],409);
        }

        $pdo->prepare("UPDATE pertandingan SET status='called' WHERE id=? AND status IN ('queued','called')")
            ->execute([$mid]);

        if (!empty($m['court_id'])) {
            $pdo->prepare("UPDATE courts SET current_match_id=?,status='ready' WHERE id=?")
                ->execute([$mid,(int)$m['court_id']]);
        }

        $pdo->prepare(
            "INSERT INTO pertandingan_panggilan(pertandingan_id,court_id,jenis)
             VALUES(?,?, 'panggilan_1')"
        )->execute([$mid,$m['court_id'] ?: null]);

        writeLog($pdo,$mid,(int)$m['court_id'],'CALL');
        $pdo->commit();
        jsonResponse(['status'=>'success']);
    }

    if ($action === 'result') {
        $mid = validatePositiveInt($in['match_id'] ?? 0, 'match_id');

        $pdo->beginTransaction();
        $m = matchRow($pdo,$mid,true);
        if (!$m) {
            $pdo->rollBack();
            jsonResponse(['status'=>'error','message'=>'Match tidak ditemukan'],404);
        }
        if (in_array($m['status'],['completed','cancelled','bye'],true)) {
            $pdo->rollBack();
            jsonResponse(['status'=>'error','message'=>'Match sudah selesai atau tidak aktif'],409);
        }

        $winner = validatePositiveInt($in['winner_id'] ?? 0, 'winner_id');
        $redId = (int)$m['red_atlet_id'];
        $whiteId = (int)$m['white_atlet_id'];
        if (!in_array($winner,[$redId,$whiteId],true)) {
            $pdo->rollBack();
            jsonResponse(['status'=>'error','message'=>'Pemenang bukan peserta pada match ini'],422);
        }

        $loser = ($winner === $redId) ? $whiteId : $redId;
        $sr = max(0,(int)($in['score_red'] ?? $m['score_red']));
        $sw = max(0,(int)($in['score_white'] ?? $m['score_white']));
        $color = ($winner === $redId) ? 'red' : 'white';

        $pdo->prepare(
            "UPDATE pertandingan
             SET winner_id=?,loser_id=?,winner_color=?,score_red=?,score_white=?,
                 status='completed',timer_running=0,timer_started_at=NULL,
                 finished_at=NOW(),result_note=?
             WHERE id=?"
        )->execute([
            $winner,$loser,$color,$sr,$sw,
            isset($in['note']) ? trim((string)$in['note']) : null,
            $mid
        ]);

        $nextId = null;
        if ((int)$m['is_third_place'] === 0) {
            $nextId = advanceWinner($pdo,$m,$winner);
        }

        if ((int)$m['is_third_place'] === 1) {
            $pdo->prepare(
                "INSERT INTO klasemen_juara(kelas_id,atlet_id,peringkat,pertandingan_id)
                 VALUES(?,?,3,?)
                 ON DUPLICATE KEY UPDATE atlet_id=VALUES(atlet_id),pertandingan_id=VALUES(pertandingan_id)"
            )->execute([(int)$m['kelas_id'],$winner,$mid]);
        } else {
            $st = $pdo->prepare(
                'SELECT MAX(round_no) FROM pertandingan WHERE kelas_id=? AND is_third_place=0'
            );
            $st->execute([(int)$m['kelas_id']]);
            $finalRound = (int)$st->fetchColumn();

            if ((int)$m['round_no'] === $finalRound) {
                $pdo->prepare(
                    "INSERT INTO klasemen_juara(kelas_id,atlet_id,peringkat,pertandingan_id)
                     VALUES(?,?,1,?)
                     ON DUPLICATE KEY UPDATE atlet_id=VALUES(atlet_id),pertandingan_id=VALUES(pertandingan_id)"
                )->execute([(int)$m['kelas_id'],$winner,$mid]);

                $pdo->prepare(
                    "INSERT INTO klasemen_juara(kelas_id,atlet_id,peringkat,pertandingan_id)
                     VALUES(?,?,2,?)
                     ON DUPLICATE KEY UPDATE atlet_id=VALUES(atlet_id),pertandingan_id=VALUES(pertandingan_id)"
                )->execute([(int)$m['kelas_id'],$loser,$mid]);
            }
        }

        if (!empty($m['court_id'])) {
            $pdo->prepare(
                "UPDATE courts SET current_match_id=NULL,status=IF(status='maintenance','maintenance','idle')
                 WHERE id=? AND current_match_id=?"
            )->execute([(int)$m['court_id'],$mid]);
        }

        writeLog($pdo,$mid,(int)$m['court_id'],'RESULT',[
            'winner_id'=>$winner,'loser_id'=>$loser,
            'score_red'=>$sr,'score_white'=>$sw,'next_match_id'=>$nextId
        ]);

        $pdo->commit();
        jsonResponse(['status'=>'success','next_match_id'=>$nextId]);
    }

    if ($action === 'podium') {
        $kid = validatePositiveInt($in['kelas_id'] ?? 0,'kelas_id');
        $rows = [];
        $st = $pdo->prepare('SELECT atlet_id FROM klasemen_juara WHERE kelas_id=? AND peringkat=?');
        foreach ([1,2,3] as $rank) {
            $st->execute([$kid,$rank]);
            $rows[$rank] = $st->fetchColumn() ?: null;
        }
        jsonResponse(['status'=>'success','data'=>$rows]);
    }

    if ($action === 'set_podium') {
        $kid = validatePositiveInt($in['kelas_id'] ?? 0,'kelas_id');
        $aid = validatePositiveInt($in['atlet_id'] ?? 0,'atlet_id');
        $rank = (int)($in['peringkat'] ?? 0);
        if (!in_array($rank,[1,2,3],true)) {
            jsonResponse(['status'=>'error','message'=>'Peringkat harus 1-3'],422);
        }

        $pdo->prepare(
            "INSERT INTO klasemen_juara(kelas_id,atlet_id,peringkat)
             VALUES(?,?,?)
             ON DUPLICATE KEY UPDATE atlet_id=VALUES(atlet_id)"
        )->execute([$kid,$aid,$rank]);

        jsonResponse(['status'=>'success']);
    }

    jsonResponse(['status'=>'error','message'=>'Action tidak dikenal'],400);

} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('[api_v4 V5] '.$e->getMessage().' @ '.$e->getFile().':'.$e->getLine());
    jsonResponse([
        'status'=>'error',
        'message'=>'Terjadi kesalahan server.',
        'error_code'=>'KEMPO_API_V5'
    ],500);
}
