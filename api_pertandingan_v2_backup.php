<?php
session_start();
require_once 'config.php';
header('Content-Type: application/json; charset=utf-8');

function json_out($data, $code=200) { http_response_code($code); echo json_encode($data, JSON_UNESCAPED_UNICODE); exit; }
function admin_only() { if (empty($_SESSION['admin_logged_in'])) json_out(['status'=>'error','message'=>'Akses admin diperlukan.'],401); }
function log_event($pdo,$matchId,$courtId,$type,$payload=[]) {
    $s=$pdo->prepare("INSERT INTO pertandingan_log (pertandingan_id,court_id,event_type,payload) VALUES (?,?,?,?)");
    $s->execute([$matchId ?: null,$courtId ?: null,$type,json_encode($payload,JSON_UNESCAPED_UNICODE)]);
}
function advance_winner($pdo,$matchId,$winnerId) {
    $s=$pdo->prepare("SELECT * FROM pertandingan WHERE id=? FOR UPDATE"); $s->execute([$matchId]); $m=$s->fetch();
    if (!$m) return;
    if (!$winnerId) return;
    $nextRound=(int)$m['round_no']+1; $nextNo=(int)ceil($m['match_no']/2);
    $s=$pdo->prepare("SELECT * FROM pertandingan WHERE kelas_id=? AND round_no=? AND match_no=? FOR UPDATE");
    $s->execute([$m['kelas_id'],$nextRound,$nextNo]); $next=$s->fetch();
    if (!$next) return;
    if ((int)$m['match_no'] % 2 === 1) $u=$pdo->prepare("UPDATE pertandingan SET red_atlet_id=?, status=CASE WHEN white_atlet_id IS NULL THEN 'queued' ELSE status END WHERE id=?");
    else $u=$pdo->prepare("UPDATE pertandingan SET white_atlet_id=?, status=CASE WHEN red_atlet_id IS NULL THEN 'queued' ELSE status END WHERE id=?");
    $u->execute([$winnerId,$next['id']]);
    // Jika lawan belum ada, pertandingan menunggu. Jika keduanya sudah ada, tetap queued.
}
function complete_bye_chain($pdo,$matchId) {
    $s=$pdo->prepare("SELECT * FROM pertandingan WHERE id=? FOR UPDATE"); $s->execute([$matchId]); $m=$s->fetch();
    if (!$m || !$m['red_atlet_id'] || $m['white_atlet_id']) return;
    $winner=(int)$m['red_atlet_id'];
    $u=$pdo->prepare("UPDATE pertandingan SET winner_id=?, status='bye', finished_at=NOW() WHERE id=? AND status IN ('queued','called')"); $u->execute([$winner,$matchId]);
    advance_winner($pdo,$matchId,$winner);
    log_event($pdo,$matchId,$m['court_id'],'BYE',['winner_id'=>$winner]);
}

$method=$_SERVER['REQUEST_METHOD'];
$input=$method==='POST' ? json_decode(file_get_contents('php://input'),true) : $_GET;
$action=$input['action'] ?? 'list';

try {
    if ($action==='list') {
        $kelas=(int)($input['kelas_id'] ?? 0); $court=(int)($input['court_id'] ?? 0);
        $sql="SELECT p.*, mk.nama_kategori, ar.nama_lengkap red_nama, aw.nama_lengkap white_nama,
                     kr.nama_kontingen red_kontingen, kw.nama_kontingen white_kontingen, c.nama court_nama
              FROM pertandingan p JOIN master_kelas mk ON mk.id=p.kelas_id
              LEFT JOIN atlet ar ON ar.id=p.red_atlet_id LEFT JOIN kontingen kr ON kr.id=ar.kontingen_id
              LEFT JOIN atlet aw ON aw.id=p.white_atlet_id LEFT JOIN kontingen kw ON kw.id=aw.kontingen_id
              LEFT JOIN courts c ON c.id=p.court_id WHERE 1=1";
        $params=[]; if($kelas){$sql.=' AND p.kelas_id=?';$params[]=$kelas;} if($court){$sql.=' AND p.court_id=?';$params[]=$court;}
        $sql.=' ORDER BY p.kelas_id,p.round_no,p.match_no'; $s=$pdo->prepare($sql);$s->execute($params);
        json_out(['status'=>'success','server_time'=>date('c'),'data'=>$s->fetchAll()]);
    }

    admin_only();
    if ($action==='generate') {
        $kelas=(int)($input['kelas_id']??0); if(!$kelas) json_out(['status'=>'error','message'=>'kelas_id wajib'],422);
        $s=$pdo->prepare("SELECT * FROM master_kelas WHERE id=? AND status_aktif=1");$s->execute([$kelas]);$mk=$s->fetch();if(!$mk)json_out(['status'=>'error','message'=>'Kelas tidak ditemukan'],404);
        if (strcasecmp($mk['jenis_lomba'],'Randori')!==0) json_out(['status'=>'error','message'=>'Generator bracket v2 difokuskan untuk Randori. Embu tetap menggunakan sistem penilaian yang ada.'],422);
        $s=$pdo->prepare("SELECT DISTINCT a.id,a.nama_lengkap,a.kontingen_id,COALESCE(NULLIF(pbn.nomor_undian,0),999999) undi
                          FROM pemetaan_by_name pbn JOIN atlet a ON a.id=pbn.atlet_id
                          WHERE LOWER(TRIM(pbn.kategori_tanding))=LOWER(TRIM(?)) AND COALESCE(a.status_timbang,'')<>'Gagal'
                          ORDER BY undi,a.id");$s->execute([$mk['nama_kategori']]);$participants=$s->fetchAll();
        if(count($participants)<2) json_out(['status'=>'error','message'=>'Minimal 2 peserta valid untuk membuat bracket.'],422);
        $pdo->beginTransaction();
        $pdo->prepare("DELETE FROM pertandingan WHERE kelas_id=?")->execute([$kelas]);
        $n=count($participants);$size=1;while($size<$n)$size*=2;$rounds=(int)log($size,2);$ins=$pdo->prepare("INSERT INTO pertandingan(kelas_id,round_no,match_no,stage,red_atlet_id,white_atlet_id,status) VALUES(?,?,?,?,?,?,?)");
        $idx=0;$firstIds=[];
        for($m=1;$m<=$size/2;$m++){
            $red=$participants[$idx]['id']??null;$idx++;$white=$participants[$idx]['id']??null;$idx++;
            $ins->execute([$kelas,1,$m,'ROUND_1',$red,$white,$white?'queued':'bye']);$firstIds[]=$pdo->lastInsertId();
        }
        for($r=2;$r<=$rounds;$r++) for($m=1;$m<=($size/(2**$r));$m++) $ins->execute([$kelas,$r,$m,'ROUND_'.$r,null,null,'queued']);
        foreach($firstIds as $id) complete_bye_chain($pdo,$id);
        $pdo->commit();
        json_out(['status'=>'success','message'=>"Bracket $n peserta ($size slot) berhasil dibuat.",'jumlah_peserta'=>$n,'ukuran_bracket'=>$size]);
    }
    if ($action==='assign_court') {
        $match=(int)($input['match_id']??0);$court=(int)($input['court_id']??0);if(!$match||!$court)json_out(['status'=>'error','message'=>'Parameter tidak lengkap'],422);
        $pdo->beginTransaction();$pdo->prepare("UPDATE pertandingan SET court_id=? WHERE id=?")->execute([$court,$match]);$pdo->prepare("UPDATE courts SET current_match_id=?,status='ready' WHERE id=?")->execute([$match,$court]);log_event($pdo,$match,$court,'ASSIGN',['match_id'=>$match]);$pdo->commit();json_out(['status'=>'success']);
    }
    if ($action==='call') {
        $match=(int)($input['match_id']??0);$s=$pdo->prepare("SELECT * FROM pertandingan WHERE id=?");$s->execute([$match]);$m=$s->fetch();if(!$m)json_out(['status'=>'error','message'=>'Match tidak ditemukan'],404);if(!$m['red_atlet_id']||!$m['white_atlet_id'])json_out(['status'=>'error','message'=>'Peserta belum lengkap'],422);
        $pdo->beginTransaction();$pdo->prepare("UPDATE pertandingan SET status='called' WHERE id=? AND status='queued'")->execute([$match]);if($m['court_id'])$pdo->prepare("UPDATE courts SET status='ready',current_match_id=? WHERE id=?")->execute([$match,$m['court_id']]);log_event($pdo,$match,$m['court_id'],'CALL');$pdo->commit();json_out(['status'=>'success']);
    }
    if ($action==='start') {
        $match=(int)($input['match_id']??0);$s=$pdo->prepare("SELECT * FROM pertandingan WHERE id=?");$s->execute([$match]);$m=$s->fetch();if(!$m)json_out(['status'=>'error','message'=>'Match tidak ditemukan'],404);
        $pdo->beginTransaction();$pdo->prepare("UPDATE pertandingan SET status='running',started_at=COALESCE(started_at,NOW()) WHERE id=? AND status IN ('queued','called')")->execute([$match]);log_event($pdo,$match,$m['court_id'],'START');$pdo->commit();json_out(['status'=>'success']);
    }
    if ($action==='result') {
        $match=(int)($input['match_id']??0);$winner=(int)($input['winner_id']??0);$sr=(int)($input['score_red']??0);$sw=(int)($input['score_white']??0);
        $s=$pdo->prepare("SELECT * FROM pertandingan WHERE id=?");$s->execute([$match]);$m=$s->fetch();if(!$m)json_out(['status'=>'error','message'=>'Match tidak ditemukan'],404);
        if(!in_array($winner,[(int)$m['red_atlet_id'],(int)$m['white_atlet_id']],true))json_out(['status'=>'error','message'=>'Pemenang bukan peserta pertandingan'],422);
        $pdo->beginTransaction();$pdo->prepare("UPDATE pertandingan SET winner_id=?,score_red=?,score_white=?,status='completed',finished_at=NOW() WHERE id=?")->execute([$winner,$sr,$sw,$match]);advance_winner($pdo,$match,$winner);if($m['court_id'])$pdo->prepare("UPDATE courts SET status='idle',current_match_id=NULL WHERE id=?")->execute([$m['court_id']]);log_event($pdo,$match,$m['court_id'],'RESULT',['winner_id'=>$winner,'score_red'=>$sr,'score_white'=>$sw]);$pdo->commit();json_out(['status'=>'success','message'=>'Hasil disimpan dan pemenang diteruskan ke babak berikutnya.']);
    }
    if ($action==='reset') {
        $kelas=(int)($input['kelas_id']??0);$pdo->beginTransaction();$pdo->prepare("DELETE FROM pertandingan WHERE kelas_id=?")->execute([$kelas]);$pdo->commit();json_out(['status'=>'success','message'=>'Bracket direset.']);
    }
    json_out(['status'=>'error','message'=>'Action tidak dikenal'],400);
} catch(Throwable $e) { if($pdo->inTransaction())$pdo->rollBack(); json_out(['status'=>'error','message'=>$e->getMessage()],500); }
