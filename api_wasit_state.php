<?php
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
if(session_status()===PHP_SESSION_NONE)session_start();
$auth=$_SESSION['wasit_auth']??null;
if(!$auth||empty($auth['is_logged_in'])){http_response_code(401);echo json_encode(['status'=>'error','message'=>'Sesi Wasit/Juri tidak valid.']);exit;}
$courtId=max(1,(int)($auth['court_id']??1)); $wasitId=max(0,(int)($auth['wasit_id']??0));
if(session_status()===PHP_SESSION_ACTIVE)session_write_close();
require_once __DIR__.'/config.php';
require_once __DIR__.'/wasit_panel_lib.php';
require_once __DIR__.'/aturan_label_pita.php';
try{
    if($wasitId<=0)throw new RuntimeException('Identitas master Wasit/Juri tidak tersedia. Silakan login ulang.');
    if(!mwPanelTablesReady($pdo))throw new RuntimeException('Panel Wasit belum diinstal.');
    $st=$pdo->prepare("SELECT * FROM session_matras WHERE court_id=? LIMIT 1");$st->execute([$courtId]);$data=$st->fetch(PDO::FETCH_ASSOC)?:null;
    $pid=(int)($data['peserta_id']??0);
    if($pid>0){try{$p=$pdo->prepare("UPDATE wasit_panel_assignment SET wasit_id=pending_wasit_id,assignment_version=assignment_version+1,assigned_at=NOW(),assigned_by=COALESCE(pending_requested_by,assigned_by,'AUTO_CALL'),pending_wasit_id=NULL,pending_after_peserta_id=NULL,pending_requested_at=NULL,pending_requested_by=NULL WHERE court_id=? AND pending_wasit_id IS NOT NULL AND COALESCE(pending_after_peserta_id,0)<>?");$p->execute([$courtId,$pid]);}catch(Throwable $e){}}
    $assignment=mwPanelGetAssignmentForWasit($pdo,$courtId,$wasitId,true);
    $call=false;
    if($pid>0){try{$s=$pdo->prepare("SELECT status FROM panitera_assignment_state WHERE court_id=? AND rundown_id=? LIMIT 1");$s->execute([$courtId,$pid]);$call=strtolower(trim((string)$s->fetchColumn()))==='active';}catch(Throwable $e){}}
    if($data){
        $jenis=!empty($data['is_randori'])?'Randori':'Embu';
        $kelas=mkPitaResolveKelasIdByRundown($pdo,$pid);
        $data['show_pita']=mkShouldShowPita($pdo,$jenis,$kelas,$pid)?1:0;
        $data['is_double_elim']=mkPitaKelasIsDoubleElim($pdo,$kelas)?1:0;
        $data['kelas_id']=$kelas;
    }
    echo json_encode(['status'=>'success','call_active'=>$call&&!empty($assignment['active']),'data'=>$data,'assignment'=>[
        'active'=>!empty($assignment['active']),'pending'=>!empty($assignment['pending']),'role'=>(string)($assignment['role']??'cadangan'),
        'posisi_juri'=>(int)($assignment['posisi_juri']??0),'pending_posisi_juri'=>(int)($assignment['pending_posisi_juri']??0),
        'assignment_version'=>(int)($assignment['assignment_version']??0),'pending_after_peserta_id'=>(int)($assignment['pending_after_peserta_id']??0)
    ]],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
}catch(Throwable $e){echo json_encode(['status'=>'error','message'=>$e->getMessage()],JSON_UNESCAPED_UNICODE);}
