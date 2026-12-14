<?php
session_start();
require_once 'config.php';
require_once __DIR__ . '/pendaftaran_rules.php';
if (!isset($_SESSION['kontingen_logged_in']) || $_SESSION['kontingen_logged_in'] !== true) { header('Location: index.php'); exit; }
if (function_exists('cekStatusPendaftaran') && !cekStatusPendaftaran($pdo,'by_name')) { $_SESSION['notif_pesan']='Pendaftaran Tahap 2 (By Name) ditutup oleh Panitia.'; $_SESSION['notif_tipe']='gagal'; header('Location: dashboard_kontingen.php'); exit; }
if(empty($_SESSION['csrf_token']))$_SESSION['csrf_token']=bin2hex(random_bytes(32));
$kontingenId=(int)$_SESSION['kontingen_id']; $namaKontingen=(string)$_SESSION['nama_kontingen']; $rules=mkRegConfig($pdo);
$kategori=[];$atlet=[];$existing=[];
try{
 $st=$pdo->prepare("SELECT pbn.kategori_tanding,COALESCE(mk.jumlah_atlet,1) jumlah_atlet,COALESCE(mk.jenis_lomba,'Embu') jenis_lomba,COALESCE(mk.kelompok_tanding,'') kelompok_tanding FROM pendaftaran_by_number pbn LEFT JOIN master_kelas mk ON LOWER(TRIM(pbn.kategori_tanding))=LOWER(TRIM(mk.nama_kategori)) WHERE pbn.kontingen_id=? AND COALESCE(pbn.is_active,1)=1 ORDER BY pbn.kategori_tanding");$st->execute([$kontingenId]);$kategori=$st->fetchAll(PDO::FETCH_ASSOC)?:[];
 try{
 $st=$pdo->prepare("SELECT a.id,a.nama_lengkap,a.jenis_kelamin,a.tingkatan_sabuk,a.tanggal_lahir,ep.jenjang_pendidikan,ep.kelas_sekolah,ep.nama_sekolah,ep.nisn,ep.status_verifikasi AS status_edu FROM atlet a LEFT JOIN atlet_education_profile ep ON ep.atlet_id=a.id WHERE a.kontingen_id=? ORDER BY a.nama_lengkap");$st->execute([$kontingenId]);$atlet=$st->fetchAll(PDO::FETCH_ASSOC)?:[];
 }catch(Throwable $e){
 $st=$pdo->prepare("SELECT id,nama_lengkap,jenis_kelamin,tingkatan_sabuk,tanggal_lahir FROM atlet WHERE kontingen_id=? ORDER BY nama_lengkap");$st->execute([$kontingenId]);$atlet=$st->fetchAll(PDO::FETCH_ASSOC)?:[];
 }
 $st=$pdo->prepare("SELECT * FROM pemetaan_by_name WHERE kontingen_id=? ORDER BY kategori_tanding,id");$st->execute([$kontingenId]);$rows=$st->fetchAll(PDO::FETCH_ASSOC)?:[];
 foreach($rows as $r){$kat=trim((string)$r['kategori_tanding']);$key=trim((string)($r['nama_komposisi']??''));if($key==='')$key='__legacy__';$existing[$kat][$key][]=$r;}
}catch(Throwable $e){$dbError=$e->getMessage();}
function h($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function jkOk(array $a,bool $putra,bool $putri):bool{$jk=strtolower(trim((string)($a['jenis_kelamin']??'')));$pria=in_array($jk,['putra','l','pria','laki-laki'],true);$wanita=in_array($jk,['putri','p','wanita','perempuan'],true);if($putra&&!$pria)return false;if($putri&&!$wanita)return false;return true;}
?><!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>By Name - <?=h($namaKontingen)?></title><script src="https://cdn.tailwindcss.com"></script></head>
<body class="bg-slate-950 text-slate-300 min-h-screen p-5 sm:p-8"><main class="max-w-6xl mx-auto space-y-6">
<div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 border-b border-slate-800 pb-5"><div><span class="text-xs font-black text-red-400 uppercase tracking-widest">Tahap 2 · Pemetaan Atlet</span><h1 class="text-2xl font-black text-white mt-1">By Name — <?=h($namaKontingen)?></h1></div><div class="flex gap-2"><a href="finalisasi_pendaftaran.php" class="rounded-xl bg-emerald-700 hover:bg-emerald-600 text-white text-xs font-black px-4 py-3">✓ Finalisasi Pendaftaran</a><a href="dashboard_kontingen.php" class="rounded-xl border border-slate-700 bg-slate-900 text-xs font-bold px-4 py-3">← Dashboard</a></div></div>
<?php if(isset($_SESSION['notif_pesan'])):?><div class="rounded-xl border p-4 text-sm <?=(($_SESSION['notif_tipe']??'')==='sukses'?'border-emerald-800 bg-emerald-950/40 text-emerald-300':'border-red-800 bg-red-950/40 text-red-300')?>"><?=h($_SESSION['notif_pesan'])?></div><?php unset($_SESSION['notif_pesan'],$_SESSION['notif_tipe']);endif;?>
<section class="rounded-2xl border border-cyan-900/60 bg-cyan-950/20 p-5"><h2 class="font-black text-cyan-300">Aturan Pendaftaran Aktif</h2><div class="grid sm:grid-cols-2 lg:grid-cols-5 gap-3 mt-3 text-xs"><div class="rounded-lg bg-slate-950/60 p-3">Maks nomor / atlet<br><b class="text-white text-lg"><?=$rules['max_nomor_per_atlet']?></b></div><div class="rounded-lg bg-slate-950/60 p-3">Randori / kelas<br><b class="text-white text-lg"><?=$rules['max_randori_per_kontingen_kelas']?:'Bebas'?></b></div><div class="rounded-lg bg-slate-950/60 p-3">Berpasangan / kelas<br><b class="text-white text-lg"><?=$rules['max_berpasangan_per_kontingen_kelas']?:'Bebas'?></b></div><div class="rounded-lg bg-slate-950/60 p-3">Tandoku / kelas<br><b class="text-white text-lg"><?=$rules['max_tandoku_per_kontingen_kelas']?:'Bebas'?></b></div><div class="rounded-lg bg-slate-950/60 p-3">Randori wajib Embu<br><b class="text-white text-lg"><?=$rules['randori_wajib_embu']?'WAJIB':'TIDAK'?></b></div></div><p class="text-[11px] text-slate-500 mt-3">Jika Randori wajib Embu, jenis Embu bebas. Pemeriksaan dilakukan saat Finalisasi.</p></section>
<?php
$eligCfg=function_exists('mkEligibilityConfig')?mkEligibilityConfig($pdo):['enabled'=>false,'mode_klasifikasi'=>'-'];
$eligDate=function_exists('mkEligibilityTanggalAcuan')?mkEligibilityTanggalAcuan($pdo,null):null;
?>
<section class="rounded-2xl border <?=!empty($eligCfg['enabled'])?'border-emerald-900/60 bg-emerald-950/20':'border-slate-800 bg-slate-900/60'?> p-5">
<div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
<div><h2 class="font-black <?=!empty($eligCfg['enabled'])?'text-emerald-300':'text-slate-400'?>">Eligibility V73 Usia / EDU: <?=!empty($eligCfg['enabled'])?'AKTIF':'OFF'?></h2>
<p class="text-[11px] text-slate-500 mt-1">✓ sesuai · ↗ naik kategori · ⚠ perlu verifikasi (menahan Finalisasi) · ✕ tidak memenuhi (tidak dapat dipilih/disimpan). Data usia dan sekolah dilengkapi di Database Kenshi.</p></div>
<?php if(!empty($eligCfg['enabled'])):?><div class="text-[10px] rounded-lg bg-slate-950 border border-slate-700 px-3 py-2">Mode: <b class="text-white"><?=h($eligCfg['mode_klasifikasi']??'-')?></b><br>Acuan: <b class="text-white"><?=h($eligDate?:'Belum diatur')?></b></div><?php endif;?>
</div></section>
<?php if(empty($kategori)):?><section class="rounded-2xl border border-amber-900 bg-amber-950/20 p-8 text-center"><b class="text-amber-300">Belum ada kategori dari Tahap 1.</b><div class="mt-4"><a href="pendaftaran_by_number.php" class="underline">Buka By Number</a></div></section><?php else:?>
<?php foreach($kategori as $item):
 $kat=trim((string)$item['kategori_tanding']);$j=mkRegJenisKategori($pdo,$kat);$size=max(1,(int)$j['size']);$lim=mkRegLimitUntukKategori($pdo,$kat,$rules);
 $kl=strtolower($kat);$putra=strpos($kl,'putra')!==false&&strpos($kl,'putri')===false;$putri=strpos($kl,'putri')!==false&&strpos($kl,'putra')===false;
 $eligible=array_values(array_filter($atlet,fn($a)=>jkOk($a,$putra,$putri)));
 foreach($eligible as &$ea){
   $ev=function_exists('mkRegEligibilityStatusKategori')?mkRegEligibilityStatusKategori($pdo,$kat,$ea):['preview'=>['status'=>'BELUM_DINILAI','messages'=>[]]];
   $ea['_elig_status']=(string)($ev['preview']['status']??'BELUM_DINILAI');
   $ea['_elig_msg']=implode(' ',(array)($ev['preview']['messages']??[]));
   $ea['_elig_usia']=$ev['preview']['usia']??null;
 } unset($ea);
 $selectable=array_values(array_filter($eligible,fn($a)=>($a['_elig_status']??'')!=='TIDAK_MEMENUHI'));
 $possible=max(1,intdiv(count($selectable),$size));$slotEntries=$lim>0?$lim:$possible;
 $groups=[];$legacy=[];foreach(($existing[$kat]??[]) as $gk=>$rr){if($gk==='__legacy__'){$legacy=array_merge($legacy,$rr);}else{$groups[]=$rr;}}
 if($legacy){for($i=0;$i<count($legacy);$i+=$size)$groups[]=array_slice($legacy,$i,$size);} while(count($groups)<$slotEntries)$groups[]=[];
 $label=$j['isPair']?'Pasangan':($j['isBeregu']?'Regu':'Peserta');
?>
<form action="proses_by_name_single.php" method="post" class="kategori-row rounded-2xl border border-slate-800 bg-slate-900/80 p-5 sm:p-6 space-y-5" data-randori="<?=$j['isRandori']?'1':'0'?>">
<input type="hidden" name="csrf_token" value="<?=h($_SESSION['csrf_token'])?>"><input type="hidden" name="kategori_tanding" value="<?=h($kat)?>">
<div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3 border-b border-slate-800 pb-4"><div><h2 class="font-black text-white uppercase"><?=h($kat)?></h2><p class="text-xs text-slate-500 mt-1"><?=$label?> · <?=$size?> atlet per entri · batas: <?=$lim?:'Bebas'?></p></div><span class="text-[10px] rounded-full border border-slate-700 bg-slate-950 px-3 py-1.5"><?=h((string)$item['jenis_lomba'])?></span></div>
<div class="space-y-5">
<?php for($g=0;$g<$slotEntries;$g++): $gr=$groups[$g]??[];$first=$gr[0]??[]; ?>
<div class="entry-card rounded-xl border border-slate-700 bg-slate-950/50 p-4" data-entry="<?=$g?>"><div class="font-black text-sm text-cyan-300 mb-3"><?=$label?> <?=$g+1?></div><div class="grid md:grid-cols-2 gap-3">
<?php for($s=0;$s<$size;$s++):$cur=(int)($gr[$s]['atlet_id']??0);?><div><label class="block text-[10px] uppercase font-black text-slate-500 mb-1">Atlet <?=$s+1?></label><select name="entries[<?=$g?>][athletes][]" class="atlet-dropdown w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2.5 text-sm" onchange="updateDropdownOptions()"><option value="">-- Kosong --</option><?php foreach($eligible as $a):
$es=(string)($a['_elig_status']??'BELUM_DINILAI');
$prefix=$es==='SESUAI'?'✓ ':($es==='NAIK_KATEGORI'?'↗ ':($es==='PERLU_VERIFIKASI'?'⚠ ':($es==='TIDAK_MEMENUHI'?'✕ ':'· ')));
$statusLabel=$es==='PERLU_VERIFIKASI'?' [PERLU VERIFIKASI]':($es==='TIDAK_MEMENUHI'?' [TIDAK MEMENUHI]':($es==='NAIK_KATEGORI'?' [NAIK KATEGORI]':''));
$isCurrent=$cur===(int)$a['id'];$blocked=$es==='TIDAK_MEMENUHI'&&!$isCurrent;
$meta=[];if(($a['_elig_usia']??null)!==null)$meta[]=(int)$a['_elig_usia'].' th';if(!empty($a['kelas_sekolah']))$meta[]='Kelas '.(int)$a['kelas_sekolah'];
?><option value="<?=(int)$a['id']?>" <?=$isCurrent?'selected':''?> <?=$blocked?'disabled':''?> data-eligibility-blocked="<?=$blocked?'1':'0'?>" title="<?=h($a['_elig_msg']??'')?>"><?=$prefix?><?=h($a['nama_lengkap'])?><?=h($statusLabel)?> · <?=h($a['tingkatan_sabuk'])?><?=!empty($meta)?' · '.h(implode(' · ',$meta)):''?></option><?php endforeach;?></select></div><?php endfor;?>
</div>
<?php if($j['isEmbu']):?><details class="mt-4" <?=!empty($gr)?'open':''?>><summary class="cursor-pointer text-xs font-black text-amber-400">🥋 Komposisi Waza <?=$label?> <?=$g+1?></summary><div class="grid md:grid-cols-2 gap-2 mt-3"><?php for($w=1;$w<=6;$w++):?><label class="text-[10px] uppercase text-slate-500">Waza <?=$w?><input type="text" name="entries[<?=$g?>][waza][<?=$w?>]" value="<?=h($first['waza_'.$w]??'')?>" class="mt-1 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white" placeholder="Jurus ke-<?=$w?>"></label><?php endfor;?></div></details><?php endif;?>
</div><?php endfor;?>
</div><div class="flex justify-end border-t border-slate-800 pt-4"><button class="rounded-xl bg-red-700 hover:bg-red-600 text-white text-xs font-black px-6 py-3" type="submit">💾 Simpan Kelas Ini</button></div></form>
<?php endforeach;?><?php endif;?>
</main><script>
function updateDropdownOptions(){const rows=[...document.querySelectorAll('.kategori-row')];const randoriSelected=[];rows.forEach(r=>{if(r.dataset.randori==='1')r.querySelectorAll('.atlet-dropdown').forEach(s=>{if(s.value)randoriSelected.push(s.value);});});rows.forEach(r=>{const sels=[...r.querySelectorAll('.atlet-dropdown')];const local=sels.map(s=>s.value).filter(Boolean);sels.forEach(s=>{[...s.options].forEach(o=>{if(!o.value)return;const dupLocal=local.includes(o.value)&&o.value!==s.value;const dupRand=r.dataset.randori==='1'&&randoriSelected.includes(o.value)&&o.value!==s.value;const eligBlocked=o.dataset.eligibilityBlocked==='1';o.disabled=eligBlocked||dupLocal||dupRand;});});});}
document.addEventListener('DOMContentLoaded',updateDropdownOptions);
</script><!-- MASSKENSHI V73 BY NAME ELIGIBILITY ENFORCEMENT -->
</body></html>