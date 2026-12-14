<?php
// V74: Sinkronisasi identitas slot FINAL yang sudah dicadangkan. Tidak menulis nilai.
require_once __DIR__.'/auth_check.php';
if(session_status()===PHP_SESSION_NONE) session_start();
require_once __DIR__.'/config.php';
if(empty($_SESSION['admin_logged_in'])){header('Location: login_admin.php');exit;}
$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
header('Cache-Control: no-store');
if(empty($_SESSION['final_sync_v74']))$_SESSION['final_sync_v74']=bin2hex(random_bytes(32));
function mkV70FinalDisplayPool($value): string {
    $v=strtoupper(trim((string)$value));
    return preg_match('/^POOL[ _-]*([A-I])$/D',$v,$m)?'POOL_'.$m[1]:'';
}
function mkV70FinalDisplayNameKey($value): string {
    $s=trim((string)$value);$s=preg_replace('/\s+/u',' ',$s)??$s;
    return function_exists('mb_strtolower')?mb_strtolower($s,'UTF-8'):strtolower($s);
}
function mkV70FinalDisplayIdentityMap(array $audit,array $drawing,bool $pair): array {
    $raw=(string)($audit['hasil_json']??'');$hash=(string)($audit['hasil_hash']??'');
    $payload=json_decode($raw,true);
    if(!is_array($payload)||!is_array($payload['pools']??null))throw new RuntimeException('Snapshot Drawing Pool tidak valid.');
    $canonical=json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    if($hash===''||(!hash_equals($hash,hash('sha256',$raw))&&!hash_equals($hash,hash('sha256',(string)$canonical))))throw new RuntimeException('Hash Drawing Pool tidak cocok.');
    $slots=[];$map=[];$ids=[];
    foreach($drawing as $d){
        $pool=mkV70FinalDisplayPool($d['babak']??'');if($pool==='')continue;
        $no=(int)($d['nomor_undian']??0);$id=(int)($d['peserta_id']??0);$key=$pool.':'.$no;
        if($no<1||$id<1||isset($slots[$key])||isset($ids[$id]))throw new RuntimeException('Slot/ID Drawing Pool tidak unik.');
        $slots[$key]=$id;$ids[$id]=true;
    }
    foreach($payload['pools'] as $poolRaw=>$items){
        $pool=mkV70FinalDisplayPool($poolRaw);
        if($pool===''||!is_array($items))throw new RuntimeException('Pool snapshot tidak valid.');
        foreach($items as $item){
            if(!is_array($item))throw new RuntimeException('Identitas snapshot tidak valid.');
            $pid=(int)($item['id']??0);$no=(int)($item['nomor_undian']??0);$key=$pool.':'.$no;
            if($pid<1||$no<1||($slots[$key]??0)!==$pid||isset($map[$pid]))throw new RuntimeException('Snapshot dan Drawing berbeda di '.$key.'.');
            $n=trim((string)($item['nama']??''));$n2=trim((string)($item['nama_atlet_2']??''));$k=trim((string)($item['kontingen']??''));
            if($n===''||$n==='-'||$k===''||$k==='-'||preg_match('/#\s*\d+$/',$n))throw new RuntimeException('Nama/kontingen Drawing belum lengkap di '.$key.'.');
            if($pair&&($n2===''||$n2==='-'||stripos($n2,'belum lengkap')!==false||preg_match('/#\s*\d+$/',$n2)||mkV70FinalDisplayNameKey($n)===mkV70FinalDisplayNameKey($n2)))throw new RuntimeException('Pasangan Drawing belum lengkap di '.$key.'.');
            $map[$pid]=['nama'=>$pair?$n.' & '.$n2:$n,'kontingen'=>$k,'pool'=>$pool,'no'=>$no,'pair'=>$pair];
        }
    }
    if(!$map||count($map)!==count($slots))throw new RuntimeException('Jumlah slot Drawing dan snapshot tidak sesuai.');
    return $map;
}
function mkV70FinalDisplayLoad(PDO $pdo,int $kelasId): array {
    $q=$pdo->prepare("SELECT a.hasil_json,a.hasil_hash,k.nama_kategori FROM drawing_audit_log_v2 a JOIN drawing_protocol_state s ON s.kelas_id=a.kelas_id AND s.run_id=a.run_id JOIN master_kelas k ON k.id=a.kelas_id WHERE a.kelas_id=? AND a.drawing_key='pool' AND a.round_no=3 AND UPPER(TRIM(s.status))='SAVED' AND LOWER(TRIM(k.status_drawing))='sudah diundi'");
    $q->execute([$kelasId]);$a=$q->fetchAll(PDO::FETCH_ASSOC)?:[];
    if(count($a)!==1)throw new RuntimeException('Snapshot resmi Drawing Pool putaran 3 tidak tersedia atau tidak unik.');
    $q=$pdo->prepare('SELECT peserta_id,nomor_undian,babak FROM hasil_drawing WHERE kelas_id=?');$q->execute([$kelasId]);
    $pair=stripos((string)$a[0]['nama_kategori'],'berpasangan')!==false;
    return mkV70FinalDisplayIdentityMap($a[0],$q->fetchAll(PDO::FETCH_ASSOC)?:[],$pair);
}
function fsq(PDO $pdo,string $sql,array $params=[]):array{$q=$pdo->prepare($sql);$q->execute($params);return $q->fetchAll(PDO::FETCH_ASSOC)?:[];}
function fsh($v):string{return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function fsblank($v):bool{return in_array(trim((string)$v),['','-','—','–'],true);}
function fsSlot($v):int{return preg_match('/^\s*FINAL\s*(?:[•·:\-]\s*)?TAMPIL\s+NO\.?\s*(\d+)\s*$/iu',(string)$v,$m)?(int)$m[1]:0;}
function fsPlaceholder($v,int $no):bool{return (bool)preg_match('/^FINALIS\s+'.preg_quote((string)$no,'/').'\s*(?:[·•:\-]\s*)?(?:MENUNGGU HASIL POOL)?\s*$/iu',trim((string)$v));}
function fsNameKey($v):string{return mkV70FinalDisplayNameKey($v);}
function fsMatches($raw,array $p):bool{
    $raw=trim((string)$raw);if(preg_match('/^(.*?)\s*\(([^()]*)\)\s*$/u',$raw,$m)&&fsNameKey($m[2])===fsNameKey($p['kontingen']))$raw=$m[1];
    if(empty($p['pair']))return fsNameKey($raw)===fsNameKey($p['nama']);
    $a=array_map('fsNameKey',preg_split('/\s*(?:&|\bdan\b)\s*/iu',$raw,-1,PREG_SPLIT_NO_EMPTY)?:[]);
    $b=array_map('fsNameKey',preg_split('/\s*&\s*/u',$p['nama'],-1,PREG_SPLIT_NO_EMPTY)?:[]);sort($a);sort($b);return $a===$b;
}
function fsIds($raw):?array{
    if($raw===null||trim((string)$raw)==='')return [];$a=json_decode((string)$raw,true);if(!is_array($a))return null;
    $ids=[];foreach($a as $i){if(!is_scalar($i)||!ctype_digit((string)$i)||(int)$i<=0)return null;$ids[]=(int)$i;}
    $ids=array_values(array_unique($ids));sort($ids);return $ids;
}
// Final audit and locked state must agree with every persisted final slot and finalist.
function fsFinalMap(array $state,array $audit,array $draw,array $finalists,array $pool):array{
    if(strtoupper((string)($state['status']??''))!=='LOCKED'||(int)($state['current_round']??0)!==3||(int)($audit['round_no']??0)!==3)throw new RuntimeException('Drawing Final belum terkunci putaran 3.');
    $raw=(string)($audit['hasil_json']??'');$hash=(string)($audit['hasil_hash']??'');$snap=json_decode($raw,true);
    if(!is_array($snap)||!$snap||$hash===''||!hash_equals($hash,hash('sha256',$raw))||!hash_equals($hash,(string)($state['final_hash']??'')))throw new RuntimeException('Hash Drawing Final tidak cocok.');
    $n=(int)$state['final_count'];if($n<1||count($snap)!==$n||count($draw)!==$n||count($finalists)!==$n)throw new RuntimeException('Jumlah finalis berbeda dari Drawing terkunci.');
    $dmap=[];$fmap=[];$out=[];$used=[];
    foreach($draw as $d){$no=(int)$d['nomor_undian'];$pid=(int)$d['peserta_id'];if($no<1||$pid<1||isset($dmap[$no]))throw new RuntimeException('Slot FINAL duplikat.');$dmap[$no]=$pid;}
    foreach($finalists as $f){$pid=(int)$f['peserta_id'];if($pid<1||isset($fmap[$pid]))throw new RuntimeException('Finalis duplikat.');$fmap[$pid]=$f;}
    foreach($snap as $x){$no=(int)($x['no_tampil']??0);$pid=(int)($x['peserta_id']??0);$p=$pool[$pid]??null;$f=$fmap[$pid]??null;
        if($no<1||$no>$n||isset($out[$no])||isset($used[$pid])||($dmap[$no]??0)!==$pid||!$p||!$f||(int)$f['selection_order']!==$no)throw new RuntimeException('Identitas/nomor tampil FINAL tidak konsisten: '.$no);
        if(mkV70FinalDisplayPool($x['asal_pool']??'')!==$p['pool']||mkV70FinalDisplayPool($f['pool_label']??'')!==$p['pool']||(int)($x['pool_rank']??0)!==(int)$f['pool_rank'])throw new RuntimeException('Asal kelolosan tidak cocok: '.$no);
        $out[$no]=$p+['pid'=>$pid,'rank'=>(int)$f['pool_rank'],'source_rundown_id'=>(int)$f['source_rundown_id']];$used[$pid]=true;
    }ksort($out);return $out;
}
function fsSupported(array $c):bool{
    $n=(string)($c['nama_kategori']??'');$sys=(string)($c['sistem_pertandingan']??'');
    return strcasecmp(trim((string)($c['jenis_lomba']??'')),'embu')===0 && (stripos($n,'tandoku')!==false || stripos($n,'berpasangan')!==false) && stripos($sys,'double')===false && stripos($sys,'ganda')===false;
}
function fsLoad(PDO $pdo,int $kid,bool $lock):array{
    $suffix=$lock?' FOR UPDATE':'';
    $c=fsq($pdo,'SELECT * FROM master_kelas WHERE id=?'.$suffix,[$kid]);if(count($c)!==1||!fsSupported($c[0]))throw new RuntimeException('Patch ini khusus Final Pool Embu Tandoku dan Berpasangan.');
    $st=fsq($pdo,'SELECT * FROM embu_final_drawing_state WHERE kelas_id=?'.$suffix,[$kid]);$a=fsq($pdo,'SELECT * FROM embu_final_drawing_audit WHERE kelas_id=? AND round_no=3'.$suffix,[$kid]);
    if(count($st)!==1||count($a)!==1)throw new RuntimeException('Drawing Final resmi belum tersedia.');
    $draw=fsq($pdo,"SELECT * FROM hasil_drawing WHERE kelas_id=? AND UPPER(TRIM(babak))='FINAL'".$suffix,[$kid]);
    $f=fsq($pdo,'SELECT * FROM embu_pool_finalis WHERE kelas_id=?'.$suffix,[$kid]);
    $pool=mkV70FinalDisplayLoad($pdo,$kid);return fsFinalMap($st[0],$a[0],$draw,$f,$pool);
}
function fsTable(PDO $pdo,string $t):bool{return (bool)fsq($pdo,'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$t]);}
function fsHistory(PDO $pdo,int $rid,bool $lock):array{
    $s=$lock?' FOR UPDATE':'';$blocked=[];
    foreach(fsq($pdo,'SELECT * FROM panitera_assignment_state WHERE rundown_id=?'.$s,[$rid]) as $a){if(strtolower(trim((string)$a['status']))!=='queued'||!empty($a['started_at'])||!empty($a['finished_at']))$blocked[]='Penugasan sudah aktif/selesai';}
    foreach(['session_matras','penilaian_sementara','penilaian_embu_disahkan','hasil_embu','pengesahan_pertandingan'] as $t){if(fsq($pdo,"SELECT 1 FROM `$t` WHERE peserta_id=? LIMIT 1".$s,[$rid]))$blocked[]=$t;}
    foreach(['audit_juri_snapshot','tv_presensi_state','var_recordings','randori_warning_log','tv_embu_ranking_publish'] as $t){if(fsTable($pdo,$t)&&fsq($pdo,"SELECT 1 FROM `$t` WHERE peserta_id=? LIMIT 1".$s,[$rid]))$blocked[]=$t;}
    if(fsTable($pdo,'embu_denda_state'))foreach(fsq($pdo,'SELECT * FROM embu_denda_state WHERE peserta_id=?'.$s,[$rid]) as $d){foreach(['denda_manual','denda_waktu','waktu_terpakai_detik'] as $k){if(!array_key_exists($k,$d)||($d[$k]!==null&&(!is_numeric($d[$k])||(float)$d[$k]!==0.0))){$blocked[]='Denda/timer sudah tercatat';break;}}}
    return array_values(array_unique($blocked));
}
function fsIdentity(PDO $pdo,array $p):array{
    $pair=!empty($p['pair']);$names=$pair?preg_split('/\s*&\s*/u',$p['nama'],-1,PREG_SPLIT_NO_EMPTY):[trim($p['nama'])];if(count($names)!==($pair?2:1)||in_array('', $names,true))throw new RuntimeException('Identitas atlet belum lengkap.');$ids=[];$photos=[];$logo='';
    foreach($names as $n){$q=fsq($pdo,'SELECT a.id,a.foto_atlet,k.logo_kontingen FROM atlet a JOIN kontingen k ON k.id=a.kontingen_id WHERE LOWER(TRIM(a.nama_lengkap))=LOWER(TRIM(?)) AND LOWER(TRIM(k.nama_kontingen))=LOWER(TRIM(?))',[$n,$p['kontingen']]);if(count($q)!==1||(int)$q[0]['id']<1)throw new RuntimeException('Master atlet tidak unik: '.$n);$ids[]=(int)$q[0]['id'];$photos[]=(string)($q[0]['foto_atlet']??'');$logo=(string)($q[0]['logo_kontingen']??'');}
    if(count(array_unique($ids))!==($pair?2:1))throw new RuntimeException('ID atlet duplikat.');if(!$pair)$photos[]='';return ['ids'=>$ids,'photos'=>$photos,'logo'=>$logo];
}
function fsIdentityNote(array $r,array $p,array $ids,int $no):string {
    $raw=trim((string)($r['atlet_merah']??''));
    if(preg_match('/^PASANGAN\s*#\s*(\d+)$/i',$raw,$m)) {
        $note=(int)$m[1]===(int)$p['pid']?'ID pasangan sesuai Drawing; lengkapi nama.':'ID pasangan lama berbeda; koreksi sesuai Drawing.';
    } elseif(fsPlaceholder($raw,$no)||fsblank($raw)) $note='Slot cadangan; isi identitas resmi.';
    elseif(!fsMatches($raw,$p)) $note='Nama lama salah; ganti dengan peserta resmi hanya jika belum tampil/dinilai.';
    else $note='Nama sesuai; lengkapi metadata bila perlu.';
    if(fsIds($r['athlete_ids_merah']??null)!==$ids) $note.=' ID atlet akan diselaraskan.';
    return $note;
}
function fsPlan(PDO $pdo,int $kid,bool $lock=false):array{
    $map=fsLoad($pdo,$kid,$lock);$rows=fsq($pdo,'SELECT * FROM rundown_detail WHERE master_kelas_id=? ORDER BY id'.($lock?' FOR UPDATE':''),[$kid]);$slots=[];$byId=[];$out=[];
    foreach($rows as $r){$byId[(int)$r['id']]=$r;$no=fsSlot($r['keterangan_partai']);if(!$no)continue;if(!isset($map[$no])||isset($slots[$no]))throw new RuntimeException('Slot FINAL rundown tidak unik/cocok: '.$no);$slots[$no]=$r;}
    if(count($slots)!==count($map))throw new RuntimeException('Jumlah slot FINAL jadwal tidak cocok. Tidak ada perubahan.');
    foreach($map as $no=>$p){$r=$slots[$no];$source=$byId[$p['source_rundown_id']]??null;
        if(!$source||!preg_match('/^POOL\s+([A-I])\s*.*?Tampil\s+No\.?\s*(\d+)/iu',(string)$source['keterangan_partai'],$m)||'POOL_'.strtoupper($m[1])!==$p['pool']||(int)$m[2]!==$p['no'])throw new RuntimeException('Slot sumber penyisihan tidak cocok: FINAL '.$no);
        $raw=trim((string)$source['atlet_merah']);if(!fsMatches($raw,$p)&&!( !empty($p['pair']) && preg_match('/^PASANGAN\s*#\s*'.preg_quote((string)$p['pid'],'/').'$/i',$raw)))throw new RuntimeException('Identitas penyisihan bertentangan: FINAL '.$no);
        if(empty($p['pair'])&&!fsblank($source['kontingen_merah']??'')&&fsNameKey($source['kontingen_merah'])!==fsNameKey($p['kontingen']))throw new RuntimeException('Kontingen sumber penyisihan berbeda: FINAL '.$no);
        $i=fsIdentity($pdo,$p);$ids=$i['ids'];sort($ids);$blocked=[];$same=fsMatches($r['atlet_merah'],$p)&&fsNameKey($r['kontingen_merah']??'')===fsNameKey($p['kontingen'])&&fsIds($r['athlete_ids_merah']??null)===$ids&&fsIds($r['potential_athlete_ids']??null)===$ids;
        if(!fsblank($r['atlet_putih'])||!fsblank($r['kontingen_putih']??'')||fsIds($r['athlete_ids_putih']??null)!==[])$blocked[]='Sudut putih tidak kosong';
        if(!$same){
            // V74: a wrong name or ID in an unused FINAL slot is precisely what this tool corrects.
            // Authoritative identity was verified against locked round 3, finalis and Pool slot above.
            // Never relax evidence-of-play protection (even a real zero score blocks correction).
            $blocked=array_merge($blocked,fsHistory($pdo,(int)$r['id'],$lock));
        }
        $data=['atlet_merah'=>$p['nama'],'kontingen_merah'=>$p['kontingen'],'athlete_ids_merah'=>json_encode($i['ids']),'potential_athlete_ids'=>json_encode($i['ids'])];
        foreach(['foto_1'=>0,'foto_2'=>1,'foto_merah_1'=>0,'foto_merah_2'=>1] as $c=>$j)if(array_key_exists($c,$r))$data[$c]=$i['photos'][$j];if(array_key_exists('logo_kontingen',$r))$data['logo_kontingen']=$i['logo'];
        foreach($data as $c=>$v)if(!array_key_exists($c,$r))$blocked[]='Kolom tidak tersedia: '.$c;
        $note=fsIdentityNote($r,$p,$ids,$no);
        $out[$no]=['r'=>$r,'p'=>$p,'data'=>$data,'same'=>$same,'blocked'=>$blocked,'note'=>$note];
    }return $out;
}
function fsStorage(PDO $pdo):void{
    $e=fsq($pdo,"SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='rundown_detail'");if(strtoupper((string)($e[0]['ENGINE']??''))!=='INNODB')throw new RuntimeException('rundown_detail bukan InnoDB.');
    if(fsq($pdo,"SELECT TRIGGER_NAME FROM information_schema.TRIGGERS WHERE EVENT_OBJECT_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE='rundown_detail' AND EVENT_MANIPULATION='UPDATE'"))throw new RuntimeException('Ada trigger UPDATE rundown; koreksi dibatalkan.');
}
function fsApply(PDO $pdo,int $kid,array $plan):int{
    foreach($plan as $v)if($v['blocked'])throw new RuntimeException('Ada slot terlindungi. Tidak ada perubahan: #'.$v['r']['urutan'].' '.implode(', ',$v['blocked']));
    $n=0;foreach($plan as $v){if($v['same'])continue;$r=$v['r'];$data=$v['data'];$set=[];foreach(array_keys($data) as $c)$set[]='`'.$c.'`=?';
        $q=$pdo->prepare('UPDATE rundown_detail SET '.implode(',',$set).' WHERE id=? AND master_kelas_id=?');$q->execute(array_merge(array_values($data),[(int)$r['id'],$kid]));
        $new=fsq($pdo,'SELECT * FROM rundown_detail WHERE id=?',[(int)$r['id']]);if(count($new)!==1)throw new RuntimeException('Verifikasi UPDATE gagal.');
        foreach($r as $c=>$old)if(!array_key_exists($c,$data)&&$c!=='updated_at'&&$new[0][$c]!==$old)throw new RuntimeException('Kolom lain berubah: '.$c);
        foreach($data as $c=>$val){if(in_array($c,['athlete_ids_merah','potential_athlete_ids'],true)){if(fsIds($new[0][$c])!==fsIds($val))throw new RuntimeException('ID atlet tidak cocok.');}elseif((string)$new[0][$c]!==$val)throw new RuntimeException('Identitas tidak cocok: '.$c);}
        if(fsHistory($pdo,(int)$r['id'],true))throw new RuntimeException('Bukti aktivitas muncul selama koreksi.');$n++;
    }return $n;
}
function fsFingerprint(array $plan):string{return hash('sha256',serialize($plan));}
$kid=(int)($_POST['kelas_id']??$_GET['kelas_id']??0);$err='';$msg='';$plan=[];$classes=[];
try{
    $classes=fsq($pdo,"SELECT k.id,k.nama_kategori FROM master_kelas k JOIN embu_final_drawing_state s ON s.kelas_id=k.id WHERE s.status='LOCKED' AND s.current_round=3 AND LOWER(TRIM(k.jenis_lomba))='embu' AND (LOWER(k.nama_kategori) LIKE '%berpasangan%' OR LOWER(k.nama_kategori) LIKE '%tandoku%') ORDER BY k.nama_kategori");
    if($kid<=0){foreach($classes as $c){if(fsNameKey($c['nama_kategori'])===fsNameKey('EMBU TANDOKU KYU 2/KYU 1 PUTRA')){$kid=(int)$c['id'];break;}}if($kid<=0&&$classes)$kid=(int)$classes[0]['id'];}
    if($_SERVER['REQUEST_METHOD']==='POST'){
        if(!hash_equals($_SESSION['final_sync_v74'],(string)($_POST['csrf']??''))||($_POST['confirm']??'')!=='yes')throw new RuntimeException('Konfirmasi keamanan tidak valid.');
        fsStorage($pdo);$pdo->beginTransaction();$p=fsPlan($pdo,$kid,true);if(!hash_equals(fsFingerprint($p),(string)($_POST['fp']??'')))throw new RuntimeException('Data berubah sejak audit; periksa kembali.');
        $chosen=$_POST['slots']??[];if(!is_array($chosen)||!$chosen||count($chosen)>count($p))throw new RuntimeException('Pilih slot aman.');
        $selected=[];foreach(array_unique(array_map('intval',$chosen)) as $no){if(!isset($p[$no])||$p[$no]['blocked']||$p[$no]['same'])throw new RuntimeException('Slot tidak layak: '.$no);$selected[$no]=$p[$no];}
        $n=fsApply($pdo,$kid,$selected);$pdo->commit();$msg=$n.' slot FINAL berhasil disinkronkan. Nilai dan jadwal tidak disentuh.';
    }
    if($kid>0)$plan=fsPlan($pdo,$kid);
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();$err=$e->getMessage();}
$can=false;$changed=0;foreach($plan as $v){if(!$v['blocked']&&!$v['same']){$can=true;$changed++;}}
?>
<!doctype html><html lang="id"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Sinkron Final Embu V74</title><style>body{font:15px system-ui;background:#0b1220;color:#e2e8f0;margin:20px}main{max-width:1200px;margin:auto}table{border-collapse:collapse;width:100%}td,th{padding:10px;border:1px solid #334155;text-align:left}th{background:#1e293b}a{color:#7dd3fc}button{background:#047857;color:white;border:0;border-radius:8px;padding:13px;font-weight:bold}select{padding:8px;max-width:100%}.ok{color:#86efac}.err{color:#fca5a5}.warn{color:#fde68a}section{overflow:auto}</style><main><h1>Sinkronisasi Slot FINAL Embu V74</h1><p>Drawing Final putaran ke-3 terkunci → slot FINAL yang sudah dicadangkan. Hanya identitas rundown yang belum dimainkan. Tandoku (1 atlet) dan Berpasangan (2 atlet). V74 mengisi identitas sesuai Drawing resmi setelah pemeriksaan riwayat dan konfirmasi Panitera. Tidak mengubah nilai penyisihan maupun Final.</p><p><a href="embu_final_drawing.php?kelas_id=<?= $kid ?>">Drawing Final</a> · <a href="input_penilaian.php">Input Penilaian</a></p><form method="get"><select name="kelas_id"><?php foreach($classes as $c):?><option value="<?= (int)$c['id'] ?>" <?= (int)$c['id']===$kid?'selected':'' ?>><?= fsh($c['nama_kategori']) ?></option><?php endforeach;?></select> <button>Periksa</button></form>
<?php if($msg):?><p class="ok"><?=fsh($msg)?></p><?php endif;if($err):?><p class="err">TIDAK DIUBAH: <?=fsh($err)?></p><?php endif;?>
<?php if($plan):?><form method="post"><section><table><thead><tr><th>Pilih</th><th>Final</th><th>Slot / Court / ID</th><th>Rundown sekarang</th><th>Drawing resmi</th><th>Status</th></tr></thead><tbody><?php foreach($plan as $no=>$v):?><tr><td><?php if(!$v['blocked']&&!$v['same']):?><input type="checkbox" name="slots[]" value="<?=$no?>" aria-label="Final <?=$no?>"><?php else:?>—<?php endif;?></td><td>#<?=$no?></td><td>#<?=fsh($v['r']['urutan'])?> / Court <?=fsh($v['r']['court'])?><br>ID <?=fsh($v['r']['id'])?></td><td><?=fsh($v['r']['atlet_merah'])?></td><td><b><?=fsh($v['p']['nama'])?></b><br><?=fsh($v['p']['kontingen'])?><br><?=fsh($v['p']['pool'])?> · Rank <?=fsh($v['p']['rank'])?></td><td><?php if($v['blocked']):?><span class="err">DILINDUNGI: <?=fsh(implode('; ',$v['blocked']))?></span><?php elseif($v['same']):?><span class="ok">SESUAI</span><?php else:?><span class="ok">SIAP SINKRON</span><br><?=fsh($v['note'])?><?php endif;?></td></tr><?php endforeach;?></tbody></table></section>
<?php if($can&&$changed):?><p><button type="button" onclick="this.form.querySelectorAll('input[name=&quot;slots[]&quot;]').forEach(function(c){c.checked=true;})">PILIH SEMUA SLOT AMAN</button></p><input type="hidden" name="kelas_id" value="<?=$kid?>"><input type="hidden" name="csrf" value="<?=fsh($_SESSION['final_sync_v74'])?>"><input type="hidden" name="fp" value="<?=fsh(fsFingerprint($plan))?>"><p class="warn"><label><input type="checkbox" required name="confirm" value="yes"> Backup sudah dibuat; perangkat penilaian FINAL kelas ini ditutup; Panitera memastikan SEMUA slot yang dipilih belum tampil, belum dinilai (termasuk di kertas), dan belum disahkan. Nama/ID lama yang salah akan diganti sesuai Drawing terkunci.</label></p><button>SINKRONKAN SLOT FINAL TERPILIH (<?= $changed ?> layak)</button><?php elseif(!$can):?><p class="err">Tidak ada slot aman untuk dikoreksi. Slot dengan riwayat tetap dilindungi.</p><?php else:?><p class="ok">Semua slot sudah sesuai.</p><?php endif;?></form><?php endif;?></main></html>
