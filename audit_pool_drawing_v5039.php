<?php
// V50.39 standalone Admin audit; no replacement of scoring or drawing.
if(session_status()===PHP_SESSION_NONE)session_start();
if(empty($_SESSION['admin_logged_in'])){http_response_code(403);exit('Login Admin MassKenshi terlebih dahulu.');}
require_once __DIR__.'/config.php';
require_once __DIR__.'/pool_drawing_guard_v5039.php';
$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
header('Cache-Control: no-store');
if(empty($_SESSION['mk5039_csrf']))$_SESSION['mk5039_csrf']=bin2hex(random_bytes(32));
$csrf=$_SESSION['mk5039_csrf'];session_write_close();
function h39($v){return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function emptySession39(array $s): bool {
    foreach(['total_nilai_merah','total_nilai_putih'] as $c){if(!array_key_exists($c,$s)||($s[$c]!==null&&$s[$c]!==''&&(!is_numeric($s[$c])||(float)$s[$c]!=0.0)))return false;}
    return array_key_exists('pemenang',$s)&&trim((string)$s['pemenang'])===''&&array_key_exists('is_published',$s)&&(int)$s['is_published']===0&&(int)($s['is_randori']??1)===0&&(int)($s['is_berpasangan']??0)===1&&(int)($s['is_beregu']??1)===0&&strtolower((string)($s['active_corner']??''))==='merah';
}
function mk5038State(PDO $pdo,int $id): array {
    $lock=$pdo->inTransaction()?' FOR UPDATE':'';$blocks=[];$notes=[];
    $states=mk5037Query($pdo,'SELECT court_id,status,started_at,finished_at FROM panitera_assignment_state WHERE rundown_id=? ORDER BY court_id'.$lock,[$id]);
    foreach($states as $r){$status=strtolower(trim((string)$r['status']));$notes[]='Court '.$r['court_id'].' / '.$status.' / mulai '.($r['started_at']??'-');if(!in_array($status,['queued','active'],true)||!empty($r['finished_at']))$blocks[]='Status '.$status.' / selesai';}
    if(count($states)>1)$blocks[]='Penugasan ganda';
    $ss=mk5037Query($pdo,'SELECT * FROM session_matras WHERE peserta_id=?'.$lock,[$id]);$session=$ss[0]??null;
    if(count($ss)>1)$blocks[]='Sesi ganda';
    if($session&&(!in_array(trim((string)($session['nama_putih']??'')),['','-'],true)||!in_array(trim((string)($session['kontingen_putih']??'')),['','-'],true)))$blocks[]='Sesi memiliki identitas sudut putih';
    if($session&&!emptySession39($session))$blocks[]='Sesi berisi nilai, pemenang, publish, atau konteks tidak cocok';
    if($session&&(!$states||strtolower((string)$states[0]['status'])!=='active'||(int)$states[0]['court_id']!==(int)$session['court_id']))$blocks[]='Sesi tidak konsisten dengan status MAIN';
    // A row with zero score in any real score table still blocks correction.
    foreach(['penilaian_sementara','penilaian_embu_disahkan','hasil_embu','pengesahan_pertandingan','embu_denda_state','audit_juri_snapshot'] as $t){if(mk5037Query($pdo,"SELECT 1 FROM `$t` WHERE peserta_id=? LIMIT 1".$lock,[$id]))$blocks[]=$t;}
    $tv=mk5037Query($pdo,'SELECT * FROM tv_presensi_state WHERE peserta_id=?'.$lock,[$id]);
    foreach($tv as $t){if(!$session||(int)$t['court_id']!==(int)$session['court_id']||strtolower((string)$t['mode'])!=='team'||trim((string)($t['nama_atlet']??''))!==''||trim((string)($t['foto_atlet']??''))!==''||(int)($t['urutan_atlet']??0)!==0||(int)($t['total_atlet']??0)!==0)$blocks[]='Presensi TV bukan state awal';}
    foreach(['var_recordings','randori_warning_log','tv_embu_ranking_publish'] as $t){$exists=mk5037Query($pdo,'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$t]);if($exists&&mk5037Query($pdo,"SELECT 1 FROM `$t` WHERE peserta_id=? LIMIT 1".$lock,[$id]))$blocks[]=$t;}
    return ['blocks'=>$blocks,'notes'=>$notes,'states'=>$states,'session'=>$session,'tv'=>$tv];
}
function mk5037Plan(PDO $pdo,int $kid,bool $lock=false): array {
    $official=mk5037Load($pdo,$kid);
    $rows=mk5037Query($pdo,'SELECT rd.*,mk.nama_kategori,mk.jenis_lomba FROM rundown_detail rd JOIN master_kelas mk ON mk.id=rd.master_kelas_id WHERE rd.master_kelas_id=? ORDER BY rd.hari,rd.court,rd.urutan,rd.id'.($lock?' FOR UPDATE':''),[$kid]);
    $seen=[];$out=[];
    foreach($rows as $r){
        $slot=mk5037Slot($r);if($slot===null)continue;
        if(!isset($official[$slot])||isset($seen[$slot]))throw new RuntimeException('Slot rundown tidak cocok/duplikat: '.$slot);
        $seen[$slot]=true;$p=$official[$slot];$identity=mk5037Identity($pdo,$p);$diff=mk5037Diff($r,$p,$identity);
        // Names may be correct even if blank metadata: do not rename historical participants.
        $state=mk5038State($pdo,(int)$r['id']);
        if($state['session'] && (!mk5037NameMatches((string)($state['session']['nama_merah']??''),$p)||mk5037Norm($state['session']['kontingen_merah']??'')!==mk5037Norm($p['kontingen'])||!mk5037NameMatches((string)($state['session']['nama']??''),$p)||mk5037Norm($state['session']['kontingen']??'')!==mk5037Norm($p['kontingen']))) $diff=trim($diff.' Identitas sesi aktif berbeda.');
        $protected=implode('; ',$state['blocks']);
        if ($state['session'] && (int)$state['session']['court_id'] !== (int)$r['court']) $protected.='; Court sesi berbeda';
        foreach($state['states'] as $as) if((int)$as['court_id'] !== (int)$r['court']) $protected.='; Court penugasan berbeda';
        $legacyIds=[(int)$p['pid']];
        if(preg_match('/^PASANGAN\s*#\s*(\d+)$/i',trim((string)$r['atlet_merah']),$old))$legacyIds[]=(int)$old[1];
        foreach(array_unique($legacyIds) as $legacyId){
            if(mk5037Query($pdo,'SELECT 1 FROM hasil_embu WHERE kelas_id=? AND peserta_id=? LIMIT 1'.($lock?' FOR UPDATE':''),[$kid,$legacyId]))$protected.='; hasil_embu ID peserta legacy';
        }
        if(preg_match('/\bG-?\s*(\d+)\b/i',(string)$r['keterangan_partai'],$g)){
            if(mk5037Query($pdo,'SELECT 1 FROM log_skor_bagan WHERE kelas_id=? AND match_id=? LIMIT 1'.($lock?' FOR UPDATE':''),[$kid,'G-'.(int)$g[1]]))$protected.='; log_skor_bagan';
        }
        if(!in_array(trim((string)($r['atlet_putih']??'')),['','-'],true)||mk5037Ids($r['athlete_ids_putih']??''))$protected.='; Sudut putih tidak kosong; perlu telaah manual';
        $out[]=['row'=>$r,'p'=>$p,'identity'=>$identity,'slot'=>$slot,'diff'=>$diff,'protected'=>$protected,'state'=>$state];
    }
    if(count($seen)!==count($official))throw new RuntimeException('Jumlah slot rundown dan Drawing tidak sama. Tidak boleh memperbaiki otomatis.');
    return $out;
}

function media39($v):string{$v=trim((string)$v);return $v===''||$v==='-'?'':(preg_match('~^(https?://|data:image/|/|\./|uploads/|assets/)~i',$v)?$v:'uploads/'.ltrim($v,'/'));}
function fingerprint39(array $v):string{return hash('sha256',serialize($v));}
function write39(PDO $pdo,string $table,array $data,string $where,array $args):void{
    if(!in_array($table,['rundown_detail','session_matras'],true))throw new RuntimeException('Tabel tidak diizinkan');
    $set=[];foreach(array_keys($data) as $c)$set[]='`'.$c.'`=?';$q=$pdo->prepare('UPDATE '.$table.' SET '.implode(',',$set).' WHERE '.$where);$q->execute(array_merge(array_values($data),$args));
}
function apply39(PDO $pdo,array $v):void{
    if($v['protected']!==''||$v['diff']==='')throw new RuntimeException('Slot tidak layak dikoreksi.');
    $r=$v['row'];$p=$v['p'];$i=$v['identity'];$rid=(int)$r['id'];$kid=(int)$r['master_kelas_id'];$state=mk5038State($pdo,$rid);
    if($state['blocks']||$state!==$v['state'])throw new RuntimeException('Bukti aktivitas berubah; ulang audit.');
    $logoRows=mk5037Query($pdo,'SELECT logo_kontingen FROM kontingen WHERE LOWER(TRIM(nama_kontingen))=LOWER(TRIM(?))',[$p['kontingen']]);if(count($logoRows)!==1)throw new RuntimeException('Kontingen tidak unik.');$logo=media39($logoRows[0]['logo_kontingen']);
    $data=['atlet_merah'=>$p['name'],'kontingen_merah'=>$p['kontingen']];
    foreach(['athlete_ids_merah','potential_athlete_ids'] as $c)if(array_key_exists($c,$r))$data[$c]=json_encode($i['ids']);
    foreach(['foto_1'=>0,'foto_2'=>1,'foto_merah_1'=>0,'foto_merah_2'=>1] as $c=>$j)if(array_key_exists($c,$r))$data[$c]=$i['photos'][$j];
    if(array_key_exists('logo_kontingen',$r))$data['logo_kontingen']=$logo;
    write39($pdo,'rundown_detail',$data,'id=? AND master_kelas_id=?',[$rid,$kid]);
    $new=mk5037Query($pdo,'SELECT * FROM rundown_detail WHERE id=?',[$rid]);if(count($new)!==1||mk5037Diff($new[0],$p,$i)!=='')throw new RuntimeException('Verifikasi rundown gagal.');
    foreach($r as $c=>$old)if(array_key_exists($c,$new[0])&&!array_key_exists($c,$data)&&$c!=='updated_at'&&$new[0][$c]!==$old)throw new RuntimeException('Kolom rundown lain berubah: '.$c);
    if($state['session']){
        $s=$state['session'];$dataS=['nama'=>$p['name'],'kontingen'=>$p['kontingen'],'nama_merah'=>$p['name'],'kontingen_merah'=>$p['kontingen'],'foto_1'=>media39($i['photos'][0]),'foto_2'=>media39($i['photos'][1]),'foto_merah_1'=>media39($i['photos'][0]),'foto_merah_2'=>media39($i['photos'][1]),'logo_kontingen'=>$logo];
        foreach(array_keys($dataS) as $c)if(!array_key_exists($c,$s))throw new RuntimeException('Skema sesi tidak cocok: '.$c);
        write39($pdo,'session_matras',$dataS,'court_id=? AND peserta_id=?',[(int)$r['court'],$rid]);
        $now=mk5037Query($pdo,'SELECT * FROM session_matras WHERE court_id=? AND peserta_id=?',[(int)$r['court'],$rid]);if(count($now)!==1||!emptySession39($now[0]))throw new RuntimeException('Verifikasi sesi gagal.');
        foreach($s as $c=>$old)if(!array_key_exists($c,$dataS)&&$c!=='updated_at'&&$now[0][$c]!==$old)throw new RuntimeException('Kolom sesi lain berubah: '.$c);
        foreach($dataS as $c=>$val)if((string)$now[0][$c]!==$val)throw new RuntimeException('Identitas sesi tidak sesuai: '.$c);
    }
    $after=mk5038State($pdo,$rid);if($after['blocks']||$after['states']!==$state['states']||$after['tv']!==$state['tv'])throw new RuntimeException('Status/bukti aktivitas berubah.');
}
function supported39(array $c):bool{return stripos($c['nama_kategori'],'embu')!==false&&stripos($c['nama_kategori'],'berpasangan')!==false&&strtolower(trim($c['status_drawing']))==='sudah diundi'&&(int)$c['pool_count']>0;}
// Read-only audit for other Embu ordered appearances. Never compare bracket G-x
// to seed number; such slots require bracket topology and winner propagation.
function inspectOther39(PDO $pdo,array $c):array {
    $kid=(int)$c['id'];$name=(string)$c['nama_kategori'];
    if(strtolower(trim((string)$c['status_drawing']))!=='sudah diundi')return ['BELUM TERKUNCI','Tidak ada drawing resmi yang dapat dibandingkan.'];
    if(stripos($name,'embu')===false)return ['PERLU AUDIT BAGAN','Randori/bracket tidak boleh dibandingkan dengan nomor seed. Inventaris saja.'];
    $rows=mk5037Query($pdo,'SELECT peserta_id,nomor_undian,babak FROM hasil_drawing WHERE kelas_id=?',[$kid]);
    $db=[];$stageCount=[];foreach($rows as $d){$b=strtoupper(trim((string)$d['babak']));if(!preg_match('/^(POOL_[A-I]|GAME_[12])$/',$b))continue;$key=$b.':'.(int)$d['nomor_undian'];if(isset($db[$key]))throw new RuntimeException('Slot drawing duplikat '.$key);$db[$key]=(int)$d['peserta_id'];$stageCount[$b]=($stageCount[$b]??0)+1;}
    if(!$db)return ['PERLU AUDIT BAGAN/FINAL','Tidak ada slot Pool atau Game 1/2 yang dapat dibandingkan dengan metode ini.'];
    $audit=mk5037Query($pdo,"SELECT a.drawing_key,a.hasil_json,a.hasil_hash FROM drawing_audit_log_v2 a JOIN drawing_protocol_state s ON s.kelas_id=a.kelas_id AND s.run_id=a.run_id WHERE a.kelas_id=? AND a.round_no=3 AND UPPER(TRIM(s.status))='SAVED' AND a.drawing_key IN ('pool','game1','game2')",[$kid]);
    $map=[];$isPair=stripos($name,'berpasangan')!==false;$isTeam=stripos($name,'beregu')!==false;
    foreach($audit as $a){$raw=(string)$a['hasil_json'];$v=json_decode($raw,true);if(!is_array($v))throw new RuntimeException('Snapshot tidak valid.');$h=(string)$a['hasil_hash'];if($h===''||(!hash_equals($h,hash('sha256',$raw))&&!hash_equals($h,hash('sha256',(string)json_encode($v,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)))))throw new RuntimeException('Hash audit berbeda.');
        $groups=$a['drawing_key']==='pool'?($v['pools']??[]):[($a['drawing_key']==='game1'?'GAME_1':'GAME_2')=>$v];
        foreach($groups as $b=>$list)foreach($list as $x){$key=$b.':'.(int)($x['nomor_undian']??0);if(!isset($db[$key])||$db[$key]!== (int)($x['id']??0)||isset($map[$key]))throw new RuntimeException('Snapshot berbeda dari hasil_drawing di '.$key);$map[$key]=['pid'=>(int)$x['id'],'n1'=>(string)($x['nama']??''),'n2'=>(string)($x['nama_atlet_2']??''),'kontingen'=>(string)($x['kontingen']??'')];}
    }
    if(count($map)!==count($db))throw new RuntimeException('Snapshot terkunci belum lengkap.');
    $rd=mk5037Query($pdo,'SELECT id,keterangan_partai,atlet_merah,kontingen_merah,atlet_putih FROM rundown_detail WHERE master_kelas_id=? ORDER BY hari,court,urutan,id',[$kid]);
    $seen=[];$ok=0;$issues=[];
    foreach($rd as $r){$k=(string)$r['keterangan_partai'];if(preg_match('/\bFINAL\b/i',$k))continue;$b='';if(preg_match('/\bPOOL[\s_-]*([A-I])\b/i',$k,$m))$b='POOL_'.strtoupper($m[1]);elseif(preg_match('/\bGAME[\s_-]*([12])\b/i',$k,$m))$b='GAME_'.$m[1];else continue;
        if(!preg_match('/\bTAMPIL\s*(?:NO\.?\s*)?(\d+)\b/i',$k,$n)&&!($b[0]==='P'&&preg_match('/\bGAME[\s_-]*(\d+)\b/i',$k,$n))){$issues[]='ID '.$r['id'].': nomor tampil tidak eksplisit';continue;}
        $key=$b.':'.(int)$n[1];if(!isset($map[$key])||isset($seen[$key])){$issues[]=$key.' tidak ditemukan/duplikat';continue;}$seen[$key]=true;$p=$map[$key];$raw=trim((string)$r['atlet_merah']);$kont=mk5037Norm($r['kontingen_merah']);$nameOk=false;
        if($isPair)$nameOk=mk5037NameMatches($raw,$p);else{$parts=preg_replace('/\s*\([^()]*\)\s*$/u','',$raw);$nameOk=mk5037Norm($parts)===mk5037Norm($p['n1']);}
        if($nameOk&&$kont===mk5037Norm($p['kontingen'])&&in_array(trim((string)$r['atlet_putih']),['','-'],true))$ok++;else $issues[]=$key.' ID '.$r['id'].': '.$raw.' ¡ú '.$p['n1'].($isPair?' & '.$p['n2']:'').' / '.$p['kontingen'];
    }
    foreach($map as $key=>$p)if(!isset($seen[$key]))$issues[]='Slot rundown belum ditemukan '.$key;
    return [$issues?'PERLU TELAAH (READ ONLY)':'SESUAI SLOT YANG DAPAT DIPERIKSA',"Sesuai $ok / ".count($map)." ¡¤ ".count($issues)." catatan. ".implode(' | ',$issues).($isTeam?' ¡¤ Beregu: identitas kontingen saja, bukan anggota.':'').' ¡¤ Final/bracket tidak termasuk.'];
}

$kid=max(0,(int)($_POST['kelas_id']??$_GET['kelas_id']??0));$plan=[];$err='';$msg='';$summary=[];$classes=[];
try{
    $classes=mk5037Query($pdo,"SELECT mk.id,mk.nama_kategori,mk.status_drawing,(SELECT COUNT(*) FROM hasil_drawing hd WHERE hd.kelas_id=mk.id AND UPPER(TRIM(hd.babak)) REGEXP '^POOL_[A-I]$') pool_count,(SELECT COUNT(*) FROM rundown_detail rd WHERE rd.master_kelas_id=mk.id) rundown_count FROM master_kelas mk ORDER BY mk.nama_kategori");
    if($_SERVER['REQUEST_METHOD']==='POST'){
        if(!hash_equals($csrf,(string)($_POST['csrf']??''))||($_POST['confirm']??'')!=='yes'||trim((string)($_POST['attest']??''))!=='BELUM TAMPIL')throw new RuntimeException('Konfirmasi tidak lengkap.');
        $class=null;foreach($classes as $c)if((int)$c['id']===$kid)$class=$c;if(!$class||!supported39($class))throw new RuntimeException('Kelas di luar cakupan koreksi.');
        foreach(['rundown_detail','session_matras'] as $t){$e=mk5037Query($pdo,'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$t]);if(strtoupper((string)($e[0]['ENGINE']??''))!=='INNODB')throw new RuntimeException('Tabel bukan InnoDB: '.$t);$tr=mk5037Query($pdo,"SELECT TRIGGER_NAME FROM information_schema.TRIGGERS WHERE EVENT_OBJECT_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE=? AND EVENT_MANIPULATION='UPDATE'",[$t]);if($tr)throw new RuntimeException('Trigger UPDATE ditemukan: '.$t);}
        $pdo->beginTransaction();mk5037Query($pdo,'SELECT id FROM master_kelas WHERE id=? FOR UPDATE',[$kid]);$locked=mk5037Plan($pdo,$kid,true);$target=null;foreach($locked as $v)if((int)$v['row']['id']===(int)($_POST['rid']??0))$target=$v;
        if(!$target||!hash_equals(fingerprint39($target),(string)($_POST['fingerprint']??'')))throw new RuntimeException('Data berubah sejak preview. Ulang audit.');
        apply39($pdo,$target);$pdo->commit();$msg='Slot '.$target['slot'].' ID '.$target['row']['id'].' disinkronkan. Tidak ada tabel penilaian yang ditulis.';
    }
    foreach($classes as $c){$id=(int)$c['id'];$status='DI LUAR CAKUPAN AUDIT IDENTITAS (inventaris saja)';$detail='';if(supported39($c)){try{$p=mk5037Plan($pdo,$id);$ok=$eligible=$blocked=0;foreach($p as $v){if($v['diff']==='')$ok++;elseif($v['protected']==='')$eligible++;else $blocked++;}$status=$eligible+$blocked===0?'SESUAI':'PERLU TELAAH';$detail="Sesuai $ok ¡¤ Layak $eligible ¡¤ Terlindungi $blocked";if($id===$kid)$plan=$p;}catch(Throwable $e){$status='GAGAL DIPERIKSA';$detail=$e->getMessage();}}else {try {[$status,$detail]=inspectOther39($pdo,$c);}catch(Throwable $e){$status='GAGAL DIPERIKSA (READ ONLY)';$detail=$e->getMessage();}}$summary[]=['c'=>$c,'status'=>$status,'detail'=>$detail];}
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();$err=$e->getMessage();}
?><!doctype html><html lang="id"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>MassKenshi Audit V50.39</title><style>body{font:15px system-ui;background:#0b1220;color:#e2e8f0;margin:20px}main{max-width:1500px;margin:auto}table{width:100%;border-collapse:collapse}td,th{padding:10px;border:1px solid #334155;text-align:left;vertical-align:top}th{background:#1e293b}section{background:#111827;border:1px solid #334155;border-radius:12px;padding:16px;margin:16px 0}button{background:#047857;color:white;border:0;border-radius:6px;padding:10px;cursor:pointer}a{color:#67e8f9}input{padding:7px;max-width:95%}.warn{color:#fbbf24}.err{color:#fca5a5}.ok{color:#6ee7b7}</style><main><h1>Audit Penugasan Drawing V50.39</h1><p>Seluruh kelas diinventaris. Audit otomatis membandingkan slot Pool / Game 1¨C2 Embu yang memiliki snapshot terkunci. Koreksi hanya Embu Berpasangan Pool. Final dan bracket memerlukan audit tersendiri. Tidak menulis nilai.</p><p class="warn">Hentikan penilaian kelas, tutup seluruh perangkat terkait, backup database. Status MAIN tidak membuktikan sudah tampil atau belum. Koreksi hanya setelah Panitera memastikan peserta belum tampil/dinilai, termasuk di kertas.</p><?php if($err):?><p class="err"><?=h39($err)?></p><?php endif?><?php if($msg):?><p class="ok"><?=h39($msg)?></p><?php endif?><?php if($plan):?><section><h2>Detail slot kelas <?= $kid ?></h2><div style="overflow:auto"><table><tr><th>ID / Court / Urut</th><th>Slot</th><th>Rundown</th><th>Drawing resmi</th><th>Audit dan tindakan</th></tr><?php foreach($plan as $v):$r=$v['row'];?><tr><td><?=h39($r['id'].' / '.$r['court'].' / #'.$r['urutan'])?></td><td><?=h39($v['slot'])?></td><td><?=h39($r['atlet_merah'])?><br><?=h39($r['kontingen_merah'])?></td><td><?=h39($v['p']['name'])?><br><?=h39($v['p']['kontingen'])?></td><td><?=h39($v['diff']?:'SESUAI')?><?php foreach($v['state']['notes'] as $n):?><br><?=h39($n)?><?php endforeach?><?php if($v['state']['session']):?><br>Sesi MAIN terdeteksi.<?php endif?><?php if($v['protected']):?><br><span class="err">TERLINDUNGI: <?=h39($v['protected'])?></span><?php elseif($v['diff']!==''):?><form method="post"><input type="hidden" name="csrf" value="<?=h39($csrf)?>"><input type="hidden" name="kelas_id" value="<?=$kid?>"><input type="hidden" name="rid" value="<?= (int)$r['id']?>"><input type="hidden" name="fingerprint" value="<?=h39(fingerprint39($v))?>"><p><label><input type="checkbox" name="confirm" value="yes" required> Backup sudah dibuat, perangkat penilaian terkait ditutup, Panitera memastikan belum tampil/dinilai.</label></p><input name="attest" placeholder="Ketik BELUM TAMPIL" required pattern="BELUM TAMPIL"><p><button>KOREKSI SLOT INI</button></p></form><?php endif?></td></tr><?php endforeach?></table></div></section><?php endif?><section><h2>Inventaris semua kelas</h2><table><tr><th>Kelas</th><th>Slot Pool / Rundown</th><th>Hasil pemeriksaan</th><th>Detail</th></tr><?php foreach($summary as $v):$c=$v['c'];?><tr><td><?=h39($c['nama_kategori'])?></td><td><?=h39($c['pool_count'].' / '.$c['rundown_count'])?></td><td><?=h39($v['status'])?><br><?=h39($v['detail'])?></td><td><?php if(supported39($c)):?><a href="?kelas_id=<?=(int)$c['id']?>">Periksa slot</a><?php else:?>Read-only / tanpa koreksi<?php endif?></td></tr><?php endforeach?></table></section></main></html>
