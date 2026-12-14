<?php
// V10.37 Randori-only timer presentation bridge. URL retained for compatibility. No database writes.
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');
function tv1036Reply(int $code, array $data): void {
    http_response_code($code); echo json_encode($data, JSON_UNESCAPED_UNICODE); exit;
}
function tv1036Int($v,int $min,int $max): ?int {
    if (!is_string($v) && !is_int($v)) return null;
    $v=filter_var($v,FILTER_VALIDATE_INT,['options'=>['min_range'=>$min,'max_range'=>$max]]);
    return $v===false?null:$v;
}
function tv1036Path(int $court,bool $create): ?string {
    $tmp=realpath(sys_get_temp_dir()); if(!$tmp)return null;
    $dir=$tmp.DIRECTORY_SEPARATOR.'masskenshi-tv-timer-'.hash('sha256',__DIR__);
    if($create&&!is_dir($dir)) @mkdir($dir,0700);
    if(!is_dir($dir)||is_link($dir)||realpath($dir)!==$dir||((fileperms($dir)&0077)!==0))return null;
    $doc=realpath($_SERVER['DOCUMENT_ROOT']??'');
    if($doc&&($dir===$doc||strpos($dir,$doc.DIRECTORY_SEPARATOR)===0))return null;
    if(function_exists('posix_geteuid')&&fileowner($dir)!==posix_geteuid())return null;
    $path=$dir.DIRECTORY_SEPARATOR.'court-'.$court.'.json';
    if(is_link($path)||(file_exists($path)&&!is_file($path)))return null;
    return $path;
}
function tv1036Read($fp): array {
    rewind($fp); $raw=stream_get_contents($fp,4096); $s=json_decode((string)$raw,true);
    return is_array($s)?$s:[];
}
$method=$_SERVER['REQUEST_METHOD']??'';
if($method==='GET'){
    $court=tv1036Int($_GET['court_id']??null,1,100);
    $pid=tv1036Int($_GET['peserta_id']??null,1,2147483647);
    $side=$_GET['side']??'';
    if(!$court||!$pid||$side!=='randori')tv1036Reply(400,['status'=>'error']);
    $path=tv1036Path($court,false);$s=[];
    if($path&&is_file($path)){
        $fp=@fopen($path,'rb'); if($fp){if(flock($fp,LOCK_SH)){$s=tv1036Read($fp);flock($fp,LOCK_UN);}fclose($fp);}
    }
    if((int)($s['pid']??0)!==$pid||($s['side']??'')!==$side||microtime(true)-(float)($s['at']??0)>7)
        tv1036Reply(200,['status'=>'success','available'=>false]);
    tv1036Reply(200,['status'=>'success','available'=>true,'court_id'=>$court,'peserta_id'=>$pid,'side'=>$side,'seconds'=>(int)$s['seconds'],'running'=>(bool)$s['running']]);
}
if($method!=='POST'){header('Allow: GET, POST');tv1036Reply(405,['status'=>'error']);}
try{
    if(session_status()===PHP_SESSION_NONE)session_start();
    $admin=!empty($_SESSION['admin_logged_in']);$panitera=!empty($_SESSION['panitera_logged_in']);
    $court=tv1036Int($_POST['court_id']??null,1,100);
    $pid=tv1036Int($_POST['peserta_id']??null,1,2147483647);
    $seconds=tv1036Int($_POST['seconds']??null,0,86400);
    $seq=tv1036Int($_POST['seq']??null,1,2147483647);
    $owner=$_POST['owner']??'';$side=$_POST['side']??'';$op=$_POST['op']??'';$running=$_POST['running']??'';
    $csrf=$_POST['csrf']??'';$expected=$_SESSION['mk5043_finish_csrf']??'';
    $allowed=($admin||($panitera&&$court&&(int)($_SESSION['court']??0)===$court))&&is_string($csrf)&&is_string($expected)&&$expected!==''&&hash_equals($expected,$csrf);
    if(session_status()===PHP_SESSION_ACTIVE)session_write_close();
    if(!$allowed)tv1036Reply(403,['status'=>'error']);
    if(!$court||!$pid||$seconds===null||!$seq||!is_string($owner)||!preg_match('/^[a-f0-9]{32}$/D',$owner)||$side!=='randori'||!in_array($op,['init','claim','tick'],true)||!in_array($running,['0','1'],true))tv1036Reply(400,['status'=>'error']);
    require __DIR__.'/config.php';
    // Verify the actual called match, not just the ID sent by the browser.
    $q=$pdo->prepare("SELECT sm.peserta_id,sm.is_randori,mk.jenis_lomba,mk.nama_kategori FROM session_matras sm JOIN rundown_detail rd ON rd.id=sm.peserta_id AND rd.court=sm.court_id JOIN master_kelas mk ON mk.id=rd.master_kelas_id JOIN panitera_assignment_state ps ON ps.rundown_id=sm.peserta_id AND ps.court_id=sm.court_id AND ps.status='active' WHERE sm.court_id=? AND sm.peserta_id=? LIMIT 1");
    $q->execute([$court,$pid]);$ctx=$q->fetch(PDO::FETCH_ASSOC);
    if(!$ctx)tv1036Reply(409,['status'=>'error','reason'=>'context']);
    $kind=strtolower(trim((string)($ctx['jenis_lomba']??'')));
    $category=strtolower(trim((string)($ctx['nama_kategori']??'')));
    if((int)$ctx['is_randori']!==1||$kind==='embu'||strpos($category,'embu')!==false||($kind!=='randori'&&strpos($category,'randori')===false))tv1036Reply(409,['status'=>'error','reason'=>'context']);
    $path=tv1036Path($court,true);if(!$path)throw new RuntimeException('Timer storage unavailable');
    $fp=@fopen($path,'c+b');if(!$fp)throw new RuntimeException('Timer storage unavailable');
    @chmod($path,0600);
    if(!flock($fp,LOCK_EX)){fclose($fp);throw new RuntimeException('Timer lock unavailable');}
    $old=tv1036Read($fp);$sameContext=(int)($old['pid']??0)===$pid&&($old['side']??'')===$side;
    $sameOwner=$sameContext&&($old['owner']??'')===$owner;
    $fresh=$sameContext&&microtime(true)-(float)($old['at']??0)<=7;
    if(($op==='tick'&&!$sameOwner)||($op==='init'&&$fresh&&!$sameOwner)||($sameOwner&&(int)($old['seq']??0)>=$seq)){
        flock($fp,LOCK_UN);fclose($fp);tv1036Reply(409,['status'=>'error','reason'=>'owner']);
    }
    $s=['pid'=>$pid,'side'=>$side,'seconds'=>$seconds,'running'=>$running==='1','owner'=>$owner,'seq'=>$seq,'at'=>microtime(true)];
    $json=json_encode($s);rewind($fp);$ok=ftruncate($fp,0)&&fwrite($fp,$json)===strlen($json)&&fflush($fp);
    flock($fp,LOCK_UN);fclose($fp);if(!$ok)throw new RuntimeException('Timer storage write failed');
    tv1036Reply(200,['status'=>'success']);
}catch(Throwable $e){error_log('[TV timer V10.36] '.$e->getMessage());tv1036Reply(503,['status'=>'error']);}
