<?php
// V70 - identitas finalis dari Drawing Pool terkunci, READ ONLY untuk identitas.
require_once __DIR__.'/auth_check.php';
if(session_status()===PHP_SESSION_NONE) session_start();
require_once __DIR__.'/config.php';
require_once __DIR__.'/v69_final_drawing_core.php';
if(empty($_SESSION['admin_logged_in'])){header('Location: login_admin.php');exit;}
if(empty($_SESSION['csrf_token'])) $_SESSION['csrf_token']=bin2hex(random_bytes(32));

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
            $map[$pid]=['nama'=>$pair?$n.' & '.$n2:$n,'kontingen'=>$k,'pool'=>$pool,'no'=>$no];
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
function mkV70FinalDisplayResolve(array $row,array $map,bool $round=false): array {
    $id=(int)($row['peserta_id']??0);$pool=mkV70FinalDisplayPool($row[$round?'asal_pool':'pool_label']??'');
    $p=$map[$id]??null;
    if(!$p||$pool===''||$pool!==$p['pool'])return $row;
    // Hanya menambah properti display; identitas tersimpan, rank, dan skor tetap utuh.
    $row['display_nama_v70']=$p['nama'];$row['display_kontingen_v70']=$p['kontingen'];
    return $row;
}
function mkV70FinalDisplayH($s): string {return htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}

mkV69EnsureSchema($pdo);
$kelasId=(int)($_GET['kelas_id']??$_POST['kelas_id']??0);
$msg='';$err='';
if($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['action']??'')==='draw_round'){
    if(!hash_equals((string)$_SESSION['csrf_token'],(string)($_POST['csrf_token']??''))) $err='Token keamanan tidak valid.';
    else {
        try {
            $adminId=isset($_SESSION['admin_id'])?(int)$_SESSION['admin_id']:null;
            $adminNama=(string)($_SESSION['admin_nama']??$_SESSION['username']??'ADMIN');
            $r=mkV69RunFinalDrawingRound($pdo,$kelasId,$adminId,$adminNama);
            $msg=(string)($r['message']??'Drawing tersimpan.');
        } catch(Throwable $e){$err=$e->getMessage();}
    }
}
$ready=mkV69ReadyFinalDrawingClasses($pdo);
$locked=[];
try{$locked=$pdo->query("SELECT ds.kelas_id,mk.nama_kategori,0 jumlah_pool,ds.final_count jumlah_finalis,ds.updated_at,ds.final_count finalis_count,ds.status drawing_status,ds.current_round FROM embu_final_drawing_state ds JOIN master_kelas mk ON mk.id=ds.kelas_id WHERE ds.status='LOCKED' ORDER BY ds.updated_at DESC")->fetchAll(PDO::FETCH_ASSOC)?:[];}catch(Throwable $e){}
$classes=[];$seen=[];foreach(array_merge($ready,$locked) as $c){$id=(int)$c['kelas_id'];if(isset($seen[$id]))continue;$seen[$id]=1;$classes[]=$c;}
if($kelasId<=0 && $classes)$kelasId=(int)$classes[0]['kelas_id'];
$name='';foreach($classes as $c)if((int)$c['kelas_id']===$kelasId)$name=(string)$c['nama_kategori'];
$state=$kelasId>0?mkV69DrawingState($pdo,$kelasId):[];
$latest=$kelasId>0?mkV69LatestRound($pdo,$kelasId):[];
$finalists=$kelasId>0?mkV69Finalists($pdo,$kelasId):[];
$status=strtoupper((string)($state['status']??'READY'));$round=(int)($state['current_round']??0);
$identityWarning='';$identityCount=0;
if($kelasId>0&&($finalists||!empty($latest['hasil']))){
    try{
        $identityMap=mkV70FinalDisplayLoad($pdo,$kelasId);
        $unverified=0;
        foreach($finalists as &$f){$f=mkV70FinalDisplayResolve($f,$identityMap);if(isset($f['display_nama_v70']))$identityCount++;else $unverified++;}unset($f);
        // Snapshot putaran hanya diubah pada salinan untuk tampilan. Hash asli tetap ditampilkan.
        if(!empty($latest['hasil'])){
            $raw=(string)($latest['hasil_json']??'');$hash=(string)($latest['hasil_hash']??'');
            if($raw!==''&&$hash!==''&&hash_equals($hash,hash('sha256',$raw))){
                foreach($latest['hasil'] as &$x){$x=mkV70FinalDisplayResolve($x,$identityMap,true);if(!isset($x['display_nama_v70']))$unverified++;}unset($x);
            }else{$identityWarning='Hash snapshot Drawing Final tidak dapat diverifikasi. Nama putaran asli dipertahankan.';}
        }
        if($unverified)$identityWarning.=($identityWarning?' ':'').$unverified.' identitas belum cocok dengan Drawing resmi. Data asli tetap dipertahankan; periksa sebelum memanggil peserta.';
    }catch(Throwable $e){$identityWarning='Identitas resmi belum dapat diverifikasi: '.$e->getMessage().' Data asli tetap dipertahankan.';}
}
?>
<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Drawing Final Embu - MassKenshi</title><script src="https://cdn.tailwindcss.com"></script></head>
<body class="bg-slate-950 text-slate-200 min-h-screen"><main class="max-w-7xl mx-auto p-5 sm:p-8">
<div class="flex flex-col lg:flex-row gap-4 justify-between border-b border-slate-800 pb-5 mb-6"><div><h1 class="text-2xl font-black text-white">🎯 DRAWING FINAL EMBU</h1><p class="text-sm text-slate-400 mt-1">Finalis Pool terkunci → Drawing Final tepat 3 putaran → putaran ke-3 menjadi urutan tampil resmi.</p></div><div class="flex gap-2"><a href="embu_pool_finalis.php<?= $kelasId?('?kelas_id='.$kelasId):'' ?>" class="px-4 py-2 rounded-xl bg-slate-800 text-xs font-bold">Lihat Finalis</a><a href="drawing_bagan.php" class="px-4 py-2 rounded-xl bg-cyan-700 text-xs font-bold text-white">Drawing Utama</a></div></div>
<?php if($msg):?><div class="mb-5 rounded-xl border border-emerald-700 bg-emerald-950/30 p-4 text-sm text-emerald-200"><?=htmlspecialchars($msg)?></div><?php endif;?>
<?php if($err):?><div class="mb-5 rounded-xl border border-red-700 bg-red-950/30 p-4 text-sm text-red-200"><?=htmlspecialchars($err)?></div><?php endif;?>
<?php if($identityWarning):?><div class="mb-5 rounded-xl border border-amber-700 bg-amber-950/30 p-4 text-sm text-amber-200"><?=mkV70FinalDisplayH($identityWarning)?></div><?php endif;?>
<div class="grid lg:grid-cols-[360px_1fr] gap-6">
<section class="rounded-2xl border border-slate-800 bg-slate-900/60 p-4 h-fit"><div class="text-xs font-black tracking-widest text-amber-300 mb-3">KELAS SIAP / RIWAYAT FINAL</div><?php if(!$classes):?><div class="text-sm text-slate-400">Belum ada kelas yang siap Drawing Final.</div><?php else:?><div class="space-y-2"><?php foreach($classes as $c):$id=(int)$c['kelas_id'];$lockedRow=strtoupper((string)($c['drawing_status']??''))==='LOCKED';?><a href="?kelas_id=<?=$id?>" class="block rounded-xl border px-3 py-3 <?= $id===$kelasId?'border-amber-500 bg-amber-950/25':'border-slate-700 bg-slate-950/40 hover:border-slate-600' ?>"><div class="font-bold text-sm text-white"><?=htmlspecialchars((string)$c['nama_kategori'])?></div><div class="mt-1 flex items-center justify-between text-[10px]"><span class="<?= $lockedRow?'text-emerald-300':'text-amber-300' ?>"><?= $lockedRow?'DRAWING FINAL TERKUNCI':'MENUNGGU DRAWING FINAL' ?></span><span class="text-slate-500"><?= (int)($c['finalis_count']??$c['jumlah_finalis']??0) ?> finalis</span></div></a><?php endforeach;?></div><?php endif;?></section>
<section>
<?php if($kelasId<=0):?><div class="rounded-2xl border border-slate-800 bg-slate-900/50 p-8 text-center text-slate-400">Pilih kelas.</div><?php else:?>
<div class="rounded-2xl border border-slate-800 bg-slate-900/60 p-5 mb-5"><div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3"><div><div class="text-xs font-black tracking-wider text-cyan-300">KELAS</div><h2 class="text-xl font-black text-white mt-1"><?=htmlspecialchars($name)?></h2></div><div class="rounded-xl border <?= $status==='LOCKED'?'border-emerald-700 bg-emerald-950/25':'border-amber-700 bg-amber-950/25' ?> px-4 py-3 text-center"><div class="text-[10px] font-black <?= $status==='LOCKED'?'text-emerald-300':'text-amber-300' ?>"><?=htmlspecialchars($status)?></div><div class="text-2xl font-black text-white"><?=min(3,$round)?>/3</div></div></div>
<?php if($status!=='LOCKED'):?><form method="post" class="mt-5"><input type="hidden" name="csrf_token" value="<?=htmlspecialchars((string)$_SESSION['csrf_token'])?>"><input type="hidden" name="kelas_id" value="<?=$kelasId?>"><input type="hidden" name="action" value="draw_round"><button class="w-full rounded-xl bg-amber-500 hover:bg-amber-400 text-slate-950 py-3 font-black text-sm" onclick="return confirm('Lakukan Drawing Final putaran <?=min(3,$round+1)?>/3 untuk kelas ini?')">🎲 <?= $round===0?'MULAI DRAWING FINAL':'DRAWING PUTARAN '.min(3,$round+1) ?> (<?=min(3,$round+1)?>/3)</button></form><?php else:?><div class="mt-5 rounded-xl border border-emerald-700 bg-emerald-950/30 p-4 text-sm text-emerald-200">🔒 Hasil putaran ke-3 sudah resmi dan dikunci. Baris FINAL telah dibuat di hasil_drawing dan siap dimasukkan ke jadwal.</div><a href="manajemen_jadwal.php" class="mt-3 block text-center rounded-xl bg-cyan-700 hover:bg-cyan-600 text-white py-3 font-black text-sm">📅 BUKA MANAJEMEN JADWAL</a><?php endif;?></div>
<div class="grid md:grid-cols-2 gap-5"><div class="rounded-2xl border border-slate-800 bg-slate-900/60 overflow-hidden"><div class="px-4 py-3 border-b border-slate-800 font-black text-xs text-slate-300">FINALIS TERKUNCI <?php if($identityCount):?><span class="text-emerald-300 ml-2"><?= $identityCount ?>/<?=count($finalists)?> IDENTITAS DRAWING</span><?php endif;?></div><div class="divide-y divide-slate-800"><?php foreach($finalists as $f):?><div class="px-4 py-3"><div class="font-bold text-sm text-white"><?=mkV70FinalDisplayH($f['display_nama_v70']??$f['nama_peserta'])?></div><?php if(isset($f['display_kontingen_v70'])):?><div class="text-xs font-semibold text-cyan-300 mt-1"><?=mkV70FinalDisplayH($f['display_kontingen_v70'])?></div><?php endif;?><div class="text-[10px] text-slate-500 mt-1"><?=htmlspecialchars(str_replace('_',' ',(string)$f['pool_label']))?> · Rank <?= (int)$f['pool_rank']?> · <?=htmlspecialchars(str_replace('_',' ',(string)$f['qualification_type']))?></div></div><?php endforeach;?></div></div>
<div class="rounded-2xl border border-slate-800 bg-slate-900/60 overflow-hidden"><div class="px-4 py-3 border-b border-slate-800 font-black text-xs text-amber-300">HASIL PUTARAN TERAKHIR<?=isset($latest['round_no'])?' · '.$latest['round_no'].'/3':''?></div><?php if(empty($latest['hasil'])):?><div class="p-5 text-sm text-slate-500">Belum ada putaran Drawing Final.</div><?php else:?><div class="divide-y divide-slate-800"><?php foreach($latest['hasil'] as $x):?><div class="px-4 py-3 flex gap-3"><div class="w-8 text-center font-black text-amber-300">#<?= (int)($x['no_tampil']??0)?></div><div><div class="font-bold text-sm text-white"><?=mkV70FinalDisplayH($x['display_nama_v70']??$x['nama']??'-')?></div><?php if(isset($x['display_kontingen_v70'])):?><div class="text-xs font-semibold text-cyan-300 mt-1"><?=mkV70FinalDisplayH($x['display_kontingen_v70'])?></div><?php endif;?><div class="text-[10px] text-slate-500"><?=htmlspecialchars(str_replace('_',' ',(string)($x['asal_pool']??'')))?></div></div></div><?php endforeach;?></div><div class="p-3 text-[10px] text-slate-500 break-all">Hash: <?=htmlspecialchars((string)($latest['hasil_hash']??''))?></div><?php endif;?></div></div>
<?php endif;?>
</section></div></main></body></html>
