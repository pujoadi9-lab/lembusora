<?php
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
require_once __DIR__.'/config.php';
require_once __DIR__.'/aturan_label_pita.php';
try{
    $rid=max(0,(int)($_GET['peserta_id']??$_GET['rundown_id']??0));
    $isRandori=(int)($_GET['is_randori']??0)===1;
    $kelasId=$rid>0?mkPitaResolveKelasIdByRundown($pdo,$rid):0;
    $double=$kelasId>0?mkPitaKelasIsDoubleElim($pdo,$kelasId):false;
    echo json_encode([
        'status'=>'success','peserta_id'=>$rid,'kelas_id'=>$kelasId,
        'is_double_elim'=>$double?1:0,'show_pita'=>($isRandori||$double)?1:0
    ],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
}catch(Throwable $e){
    echo json_encode(['status'=>'error','show_pita'=>0],JSON_UNESCAPED_UNICODE);
}
