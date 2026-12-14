<?php
session_start();
require_once 'config.php';
header('Content-Type: application/json; charset=utf-8');

function out($d,$c=200){http_response_code($c);echo json_encode($d,JSON_UNESCAPED_UNICODE);exit;}
function admin(){if(empty($_SESSION['admin_logged_in'])) out(['status'=>'error','message'=>'Akses admin diperlukan.'],401);}
function logx($pdo,$mid,$cid,$type,$payload=[]){
 $s=$pdo->prepare("INSERT INTO pertandingan_log(pertandingan_id,court_id,event_type,payload) VALUES(?,?,?,?)");
 $s->execute([$mid?:null,$cid?:null,$type,json_encode($payload,JSON_UNESCAPED_UNICODE)]);
}
function matchRow($pdo,$id,$lock=false){
 $q="SELECT * FROM pertandingan WHERE id=?".($lock?' FOR UPDATE':'');$s=$pdo->prepare($q);$s->execute([$id]);return $s->fetch();
}
function advance($pdo,$m,$winner){
 $nextR=(int)$m['round_no']+1;$nextNo=(int)ceil($m['match_no']/2);
 $s=$pdo->prepare("SELECT * FROM pertandingan WHERE kelas_id=? AND round_no=? AND match_no=? FOR UPDATE");
 $s->execute([$m['kelas_id'],$nextR,$nextNo]);$n=$s->fetch();if(!$n)return;
 $field=((int)$m['match_no']%2)?'red_atlet_id':'white_atlet_id';
 $pdo->prepare("UPDATE pertandingan SET $field=?, status=IF(red_atlet_id IS NOT NULL AND white_atlet_id IS NOT NULL,'queued','queued') WHERE id=?")
     ->execute([$winner,$n['id']]);
 if($n['red_atlet_id'] && $n['white_atlet_id']) logx($pdo,$n['id'],$n['court_id'],'READY_NEXT',['source_match'=>$m['id']]);
}
function byeChain($pdo,$id){
 $m=matchRow($pdo,$id,true);if(!$m||!$m['red_atlet_id']||$m['white_atlet_id']||$m['winner_id'])return;
 $pdo->prepare("UPDATE pertandingan SET winner_id=?,status='bye',finished_at=NOW() WHERE id=?")->execute([$m['red_atlet_id'],$id]);
 advance($pdo,$m,$m['red_atlet_id']);logx($pdo,$id,$m['court_id'],'BYE',['winner_id'=>$m['red_atlet_id']]);
}
function participants($pdo,$kelas){
 /* Tahap 2 (pemetaan_by_name) menjadi sumber utama; fallback ke pendaftaran_atlet
    agar peserta lama tetap dapat masuk bracket. */
 $sql="SELECT DISTINCT a.id,a.nama_lengkap,a.kontingen_id,
        COALESCE(NULLIF(p.nomor_undian,0),999999) undi
       FROM atlet a
       LEFT JOIN pemetaan_by_name p ON p.atlet_id=a.id AND LOWER(TRIM(p.kategori_tanding))=LOWER(TRIM(?))
       WHERE (
          p.id IS NOT NULL OR EXISTS(SELECT 1 FROM pendaftaran_atlet pa WHERE pa.atlet_id=a.id AND pa.kelas_id=?)
       )
       AND COALESCE(a.status_timbang,'Belum Timbang') NOT IN ('Gagal')
       ORDER BY undi,a.id";
 $s=$pdo->prepare($sql);$s->execute([$kelas['nama_kategori'],$kelas['id']]);return $s->fetchAll();
}
$input=$_SERVER['REQUEST_METHOD']==='POST'?json_decode(file_get_contents('php://input'),true):$_GET;
$action=$input['action']??'list';
try{
 if($action==='list'){
  $kelas=(int)($input['kelas_id']??0);$court=(int)($input['court_id']??0);
  $sql="SELECT p.*,mk.nama_kategori,
    ar.nama_lengkap red_nama,aw.nama_lengkap white_nama,
    kr.nama_kontingen red_kontingen,kw.nama_kontingen white_kontingen,c.nama court_nama
    FROM pertandingan p JOIN master_kelas mk ON mk.id=p.kelas_id
    LEFT JOIN atlet ar ON ar.id=p.red_atlet_id LEFT JOIN kontingen kr ON kr.id=ar.kontingen_id
    LEFT JOIN atlet aw ON aw.id=p.white_atlet_id LEFT JOIN kontingen kw ON kw.id=aw.kontingen_id
    LEFT JOIN courts c ON c.id=p.court_id WHERE 1=1";
  $pa=[];if($kelas){$sql.=" AND p.kelas_id=?";$pa[]=$kelas;}if($court){$sql.=" AND p.court_id=?";$pa[]=$court;}
  $sql.=" ORDER BY p.kelas_id,p.round_no,p.match_no";$s=$pdo->prepare($sql);$s->execute($pa);
  out(['status'=>'success','server_time'=>date('c'),'data'=>$s->fetchAll()]);
 }
 if($action==='summary'){
  $s=$pdo->query("SELECT c.id,c.nama,c.status,c.current_match_id,p.round_no,p.match_no,p.status match_status,
      mk.nama_kategori,ar.nama_lengkap red_nama,aw.nama_lengkap white_nama,p.score_red,p.score_white
      FROM courts c LEFT JOIN pertandingan p ON p.id=c.current_match_id LEFT JOIN master_kelas mk ON mk.id=p.kelas_id
      LEFT JOIN atlet ar ON ar.id=p.red_atlet_id LEFT JOIN atlet aw ON aw.id=p.white_atlet_id ORDER BY c.id");
  out(['status'=>'success','data'=>$s->fetchAll()]);
 }
 admin();
 // Semua aksi penulisan wajib POST + token dari halaman kontrol admin.
 if($_SERVER['REQUEST_METHOD'] !== 'POST') out(['status'=>'error','message'=>'Metode harus POST'],405);
 $csrf=(string)($input['csrf_token']??'');
 if(empty($_SESSION['masskenshi_api_csrf']) || !hash_equals($_SESSION['masskenshi_api_csrf'],$csrf))
     out(['status'=>'error','message'=>'Token keamanan tidak valid. Muat ulang halaman.'],403);
 if($action==='generate'){
  $kelasId=(int)($input['kelas_id']??0);$s=$pdo->prepare("SELECT * FROM master_kelas WHERE id=? AND status_aktif=1");$s->execute([$kelasId]);$mk=$s->fetch();
  if(!$mk)out(['status'=>'error','message'=>'Kelas tidak ditemukan'],404);
  if(strtolower($mk['jenis_lomba'])!=='randori')out(['status'=>'error','message'=>'Bracket otomatis v3 untuk Randori. Embu tetap memakai modul penilaian.'],422);
  $ps=participants($pdo,$mk);if(count($ps)<2)out(['status'=>'error','message'=>'Minimal 2 peserta valid. Pastikan Tahap 2/pendaftaran kelas sudah benar.'],422);
  // Tolak generate ulang ketika kelas sudah mempunyai progres pertandingan.
  $ck=$pdo->prepare("SELECT COUNT(*) FROM pertandingan WHERE kelas_id=? AND (status IN ('called','running','completed') OR winner_id IS NOT NULL OR score_red<>0 OR score_white<>0)");
  $ck->execute([$kelasId]);
  if((int)$ck->fetchColumn()>0)out(['status'=>'error','message'=>'Generate ditolak: kelas sudah memiliki proses/nilai/pemenang. Arsipkan dan audit lebih dahulu.'],409);
  $pdo->beginTransaction();
  $pdo->prepare("DELETE FROM pertandingan WHERE kelas_id=?")->execute([$kelasId]);
  $n=count($ps);$size=1;while($size<$n)$size*=2;$rounds=(int)round(log($size,2));
  $ins=$pdo->prepare("INSERT INTO pertandingan(kelas_id,round_no,match_no,stage,red_atlet_id,white_atlet_id,status) VALUES(?,?,?,?,?,?,?)");
  $ids=[];
  for($m=1,$i=0;$m<=$size/2;$m++,$i+=2){
    $red=$ps[$i]['id']??null;$white=$ps[$i+1]['id']??null;
    $ins->execute([$kelasId,1,$m,'ROUND_1',$red,$white,$white?'queued':'bye']);$ids[]=$pdo->lastInsertId();
  }
  for($r=2;$r<=$rounds;$r++)for($m=1;$m<=($size/(2**$r));$m++)
    $ins->execute([$kelasId,$r,$m,'ROUND_'.$r,null,null,'queued']);
  foreach($ids as $id)byeChain($pdo,$id);
  $pdo->prepare("UPDATE master_kelas SET status_drawing='Sudah Diundi' WHERE id=?")->execute([$kelasId]);
  $pdo->commit();out(['status'=>'success','message'=>"Bracket $n peserta / $size slot berhasil dibuat.",'jumlah_peserta'=>$n,'ukuran_bracket'=>$size]);
 }
 if($action==='assign_court'){
  $mid=(int)($input['match_id']??0);$cid=(int)($input['court_id']??0);
  if(!$mid||!$cid)out(['status'=>'error','message'=>'Parameter tidak lengkap'],422);
  $pdo->beginTransaction();
  $m=matchRow($pdo,$mid,true);if(!$m)out(['status'=>'error','message'=>'Match tidak ditemukan'],404);
  $pdo->prepare("UPDATE pertandingan SET court_id=? WHERE id=?")->execute([$cid,$mid]);
  $pdo->prepare("UPDATE courts SET current_match_id=?,status='ready' WHERE id=?")->execute([$mid,$cid]);
  logx($pdo,$mid,$cid,'ASSIGN',['match_id'=>$mid]);$pdo->commit();out(['status'=>'success']);
 }
 if(in_array($action,['call','start','score','result'],true)){
  $mid=(int)($input['match_id']??0);if(!$mid)out(['status'=>'error','message'=>'match_id wajib'],422);
  $pdo->beginTransaction();$m=matchRow($pdo,$mid,true);if(!$m)out(['status'=>'error','message'=>'Match tidak ditemukan'],404);
  if($action==='call'){
   if($m['status']!=='queued')out(['status'=>'error','message'=>'Hanya pertandingan menunggu yang dapat dipanggil'],409);
   if(!$m['red_atlet_id']||!$m['white_atlet_id'])out(['status'=>'error','message'=>'Peserta belum lengkap'],422);
   $pdo->prepare("UPDATE pertandingan SET status='called' WHERE id=? AND status='queued'")->execute([$mid]);
   if($m['court_id'])$pdo->prepare("UPDATE courts SET status='ready',current_match_id=? WHERE id=?")->execute([$mid,$m['court_id']]);
   logx($pdo,$mid,$m['court_id'],'CALL');
  }elseif($action==='start'){
   if(!in_array($m['status'],['queued','called'],true) || !$m['red_atlet_id'] || !$m['white_atlet_id'])
       out(['status'=>'error','message'=>'Pertandingan tidak siap dimulai'],409);
   $pdo->prepare("UPDATE pertandingan SET status='running',started_at=COALESCE(started_at,NOW()) WHERE id=? AND status IN('queued','called')")->execute([$mid]);
   if($m['court_id'])$pdo->prepare("UPDATE courts SET status='running',current_match_id=? WHERE id=?")->execute([$mid,$m['court_id']]);
   logx($pdo,$mid,$m['court_id'],'START');
  }elseif($action==='score'){
   if($m['status']!=='running')out(['status'=>'error','message'=>'Skor hanya boleh diubah saat pertandingan berlangsung'],409);
   $sr=max(0,(int)($input['score_red']??0));$sw=max(0,(int)($input['score_white']??0));
   if($sr>$sw+99||$sw>$sr+99)out(['status'=>'error','message'=>'Skor tidak valid'],422);
   $pdo->prepare("UPDATE pertandingan SET score_red=?,score_white=?,status=IF(status='called','running',status) WHERE id=?")->execute([$sr,$sw,$mid]);
   logx($pdo,$mid,$m['court_id'],'SCORE',['red'=>$sr,'white'=>$sw]);
  }else{
   if($m['status']!=='running' || empty($m['started_at']))
       out(['status'=>'error','message'=>'Hasil ditolak: pertandingan belum dimulai atau sudah selesai'],409);
   if(!$m['red_atlet_id'] || !$m['white_atlet_id'])
       out(['status'=>'error','message'=>'Dua peserta wajib terisi'],422);
   $winner=(int)($input['winner_id']??0);$sr=max(0,(int)($input['score_red']??$m['score_red']));$sw=max(0,(int)($input['score_white']??$m['score_white']));
   if($sr>99 || $sw>99)out(['status'=>'error','message'=>'Skor tidak valid'],422);
   if(!in_array($winner,[(int)$m['red_atlet_id'],(int)$m['white_atlet_id']],true))out(['status'=>'error','message'=>'Pemenang bukan peserta pertandingan'],422);
   $pdo->prepare("UPDATE pertandingan SET winner_id=?,score_red=?,score_white=?,status='completed',finished_at=NOW() WHERE id=?")->execute([$winner,$sr,$sw,$mid]);
   advance($pdo,$m,$winner);
   if($m['court_id'])$pdo->prepare("UPDATE courts SET status='idle',current_match_id=NULL WHERE id=?")->execute([$m['court_id']]);
   logx($pdo,$mid,$m['court_id'],'RESULT',['winner_id'=>$winner,'score_red'=>$sr,'score_white'=>$sw]);
  }
  $pdo->commit();out(['status'=>'success']);
 }
 if($action==='reset'){
  $kid=(int)($input['kelas_id']??0);
  if($kid<=0)out(['status'=>'error','message'=>'kelas_id wajib'],422);
  $ck=$pdo->prepare("SELECT COUNT(*) FROM pertandingan WHERE kelas_id=? AND (status IN ('called','running','completed') OR winner_id IS NOT NULL OR score_red<>0 OR score_white<>0)");
  $ck->execute([$kid]);
  if((int)$ck->fetchColumn()>0)out(['status'=>'error','message'=>'Reset ditolak: sudah ada proses/nilai/pemenang. Hubungi administrator untuk prosedur pembatalan resmi.'],409);
  $pdo->beginTransaction();$pdo->prepare("DELETE FROM pertandingan WHERE kelas_id=?")->execute([$kid]);$pdo->prepare("UPDATE master_kelas SET status_drawing='Belum Diundi' WHERE id=?")->execute([$kid]);$pdo->commit();out(['status'=>'success']);
 }
 if($action==='cancel'){
  $mid=(int)($input['match_id']??0);
  if($mid<=0)out(['status'=>'error','message'=>'match_id wajib'],422);
  $m=matchRow($pdo,$mid);
  if(!$m)out(['status'=>'error','message'=>'Pertandingan tidak ditemukan'],404);
  if(!in_array($m['status'],['queued','called'],true) || $m['winner_id']!==null)
      out(['status'=>'error','message'=>'Pembatalan hanya untuk pertandingan yang belum dimulai dan belum memiliki pemenang'],409);
  $pdo->beginTransaction();
  $pdo->prepare("UPDATE pertandingan SET status='cancelled' WHERE id=? AND status IN ('queued','called')")->execute([$mid]);
  logx($pdo,$mid,$m['court_id'],'CANCEL',['actor'=>$_SESSION['admin_id']??null]);
  $pdo->commit();out(['status'=>'success']);
 }
 out(['status'=>'error','message'=>'Action tidak dikenal'],400);
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();out(['status'=>'error','message'=>$e->getMessage()],500);}
?>