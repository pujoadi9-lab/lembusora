<?php
// MassKenshi By Name V9.8 SAFE INTENTIONAL DELETE
// - Hapus nomor tetap memakai proses simpan existing.
// - Jika seluruh kelas menjadi kosong, kirim marker penghapusan disengaja.
// - SAFE GUARD backend tetap aktif untuk form kosong yang tidak disengaja.
// MassKenshi By Name V9.7 HAPUS NOMOR VISIBLE FIX
// - Tombol Hapus Nomor dibuat selalu terlihat di bagian bawah tiap entri/pasangan/regu.
// - Penghapusan hanya mengosongkan entri pada form; penyimpanan tetap melalui backend existing.
// - Struktur entries[], eligibility, Waza, dan proses_by_name_single.php tidak diubah.
// MassKenshi By Name V9.4 SAFE RESTORE VIEW + NO HIDDEN EXISTING DATA
// - Khusus Embu Beregu Campuran: dropdown Campuran / Sejenis.
// - Jika Sejenis: pilih Putra atau Putri, lalu atlet dalam regu difilter sesuai gender.
// - V8 Tambah Atlet Tandoku tetap dipertahankan.
// MassKenshi By Name V8 TANDOKU ADD ATHLETE BUTTON
// - Tombol Tambah Atlet khusus Embu Tandoku.
// - Slot kosong Tandoku disembunyikan dan dibuka satu per satu.
// - Struktur entries[], eligibility, waza, dan backend simpan tidak diubah.
// MassKenshi By Name V7 GENDER GUARD
// Putra: Putra/L/M/Male/Pria/Laki-laki
// Putri: Putri/P/F/Female/Wanita/Perempuan
// Atlet boleh mengikuti Randori kelas lain selama batas total nomor & eligibility memenuhi.
// Duplikasi atlet dalam kelas yang sama tetap dicegah.
session_start();
require_once 'config.php';
require_once __DIR__ . '/pendaftaran_rules.php';
if (!isset($_SESSION['kontingen_logged_in']) || $_SESSION['kontingen_logged_in'] !== true) { header('Location: index.php'); exit; }
if (function_exists('cekStatusPendaftaran') && !cekStatusPendaftaran($pdo,'by_name')) { $_SESSION['notif_pesan']='Pendaftaran Tahap 2 (By Name) ditutup oleh Panitia.'; $_SESSION['notif_tipe']='gagal'; header('Location: dashboard_kontingen.php'); exit; }
if(empty($_SESSION['csrf_token']))$_SESSION['csrf_token']=bin2hex(random_bytes(32));
$kontingenId=(int)$_SESSION['kontingen_id']; $namaKontingen=(string)$_SESSION['nama_kontingen']; $rules=mkRegConfig($pdo);
$kategori=[];$atlet=[];$existing=[];
try{
 // V9.4 SAFE: tampilkan SEMUA kategori By Number milik kontingen.
 // Jangan menyembunyikan data lama hanya karena is_active=0 / struktur legacy.
 try{
     $st=$pdo->prepare("SELECT pbn.kategori_tanding,COALESCE(mk.jumlah_atlet,1) jumlah_atlet,COALESCE(mk.jenis_lomba,'Embu') jenis_lomba,COALESCE(mk.kelompok_tanding,'') kelompok_tanding FROM pendaftaran_by_number pbn LEFT JOIN master_kelas mk ON LOWER(TRIM(pbn.kategori_tanding))=LOWER(TRIM(mk.nama_kategori)) WHERE pbn.kontingen_id=? ORDER BY pbn.kategori_tanding");
     $st->execute([$kontingenId]);
     $kategori=$st->fetchAll(PDO::FETCH_ASSOC)?:[];
 }catch(Throwable $e){
     $kategori=[];
 }
 try{
 $st=$pdo->prepare("SELECT a.id,a.nama_lengkap,a.jenis_kelamin,a.tingkatan_sabuk,a.tanggal_lahir,ep.jenjang_pendidikan,ep.kelas_sekolah,ep.nama_sekolah,ep.nisn,ep.status_verifikasi AS status_edu FROM atlet a LEFT JOIN atlet_education_profile ep ON ep.atlet_id=a.id WHERE a.kontingen_id=? ORDER BY a.nama_lengkap");$st->execute([$kontingenId]);$atlet=$st->fetchAll(PDO::FETCH_ASSOC)?:[];
 }catch(Throwable $e){
 $st=$pdo->prepare("SELECT id,nama_lengkap,jenis_kelamin,tingkatan_sabuk,tanggal_lahir FROM atlet WHERE kontingen_id=? ORDER BY nama_lengkap");$st->execute([$kontingenId]);$atlet=$st->fetchAll(PDO::FETCH_ASSOC)?:[];
 }
 $st=$pdo->prepare("SELECT * FROM pemetaan_by_name WHERE kontingen_id=? ORDER BY kategori_tanding,id");$st->execute([$kontingenId]);$rows=$st->fetchAll(PDO::FETCH_ASSOC)?:[];
 $existingLabelV95=[];
 foreach($rows as $r){
     $kat=trim((string)$r['kategori_tanding']);
     $katKeyV95=mkByNameKatKeyV95($kat);
     if($katKeyV95==='') continue;
     if(!isset($existingLabelV95[$katKeyV95])) $existingLabelV95[$katKeyV95]=$kat;
     $key=trim((string)($r['nama_komposisi']??''));
     if($key==='')$key='__legacy__';
     $existing[$katKeyV95][$key][]=$r;
 }

 // V9.4 SAFE RESTORE VIEW + V9.5 NORMALIZED CATEGORY BRIDGE:
 // Jika mapping lama masih ada tetapi kategori tidak lagi muncul di By Number,
 // tetap tampilkan kategorinya agar data kontingen tidak "menghilang" dari UI.
 $knownKatV94=[];
 foreach($kategori as $krV94){
     $knownKatV94[mkByNameKatKeyV95((string)($krV94['kategori_tanding']??''))] = true;
 }
 foreach(array_keys($existing) as $katKeyV94){
     if($katKeyV94==='' || isset($knownKatV94[$katKeyV94])) continue;
     $katV94=(string)($existingLabelV95[$katKeyV94]??$katKeyV94);
     $metaV94=['kategori_tanding'=>$katV94,'jumlah_atlet'=>1,'jenis_lomba'=>'Embu','kelompok_tanding'=>''];
     try{
         $stMetaV94=$pdo->prepare("SELECT nama_kategori,jumlah_atlet,jenis_lomba,kelompok_tanding FROM master_kelas WHERE LOWER(TRIM(nama_kategori))=LOWER(TRIM(?)) LIMIT 1");
         $stMetaV94->execute([$katV94]);
         if($mV94=$stMetaV94->fetch(PDO::FETCH_ASSOC)){
             $metaV94=[
                 'kategori_tanding'=>(string)($mV94['nama_kategori']??$katV94),
                 'jumlah_atlet'=>(int)($mV94['jumlah_atlet']??1),
                 'jenis_lomba'=>(string)($mV94['jenis_lomba']??'Embu'),
                 'kelompok_tanding'=>(string)($mV94['kelompok_tanding']??''),
             ];
         }
     }catch(Throwable $e){}
     $kategori[]=$metaV94;
 }
}catch(Throwable $e){$dbError=$e->getMessage();}
function h($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
// V9.5 DISPLAY BRIDGE:
// Samakan key kategori antar pendaftaran_by_number / master_kelas / pemetaan_by_name.
// Recovery final memakai label resmi master_kelas, sementara data Tahap 1 lama bisa berbeda
// kapital, spasi, slash/dash, atau tanda baca. Jangan sampai mapping yang ada jadi tidak terlihat.
function mkByNameKatKeyV95($v): string {
    $s=trim((string)$v);
    if(function_exists('mb_strtolower')) $s=mb_strtolower($s,'UTF-8'); else $s=strtolower($s);
    $s=preg_replace('/[\x{2010}-\x{2015}]/u','-',$s);
    $s=preg_replace('/[^a-z0-9]+/u',' ',$s);
    return preg_replace('/\s+/u',' ',trim($s));
}
function jkOk(array $a,bool $putra,bool $putri):bool{
    $jk=strtolower(trim((string)($a['jenis_kelamin']??'')));
    $pria=in_array($jk,['putra','l','m','male','pria','laki-laki','laki laki'],true);
    $wanita=in_array($jk,['putri','p','f','female','wanita','perempuan'],true);
    if($putra&&!$pria)return false;
    if($putri&&!$wanita)return false;
    return true;
}
function jkCode(array $a): string {
    $jk=strtolower(trim((string)($a['jenis_kelamin']??'')));
    if(in_array($jk,['putra','l','m','male','pria','laki-laki','laki laki'],true)) return 'putra';
    if(in_array($jk,['putri','p','f','female','wanita','perempuan'],true)) return 'putri';
    return '';
}
?><!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>By Name - <?=h($namaKontingen)?></title><script src="https://cdn.tailwindcss.com"></script></head>
<body class="bg-slate-950 text-slate-300 min-h-screen p-5 sm:p-8"><main class="max-w-6xl mx-auto space-y-6">
<div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 border-b border-slate-800 pb-5"><div><span class="text-xs font-black text-red-400 uppercase tracking-widest">Tahap 2 · Pemetaan Atlet</span><h1 class="text-2xl font-black text-white mt-1">By Name — <?=h($namaKontingen)?></h1></div><div class="flex gap-2"><a href="finalisasi_pendaftaran.php" class="rounded-xl bg-emerald-700 hover:bg-emerald-600 text-white text-xs font-black px-4 py-3">✓ Finalisasi Pendaftaran</a><a href="dashboard_kontingen.php" class="rounded-xl border border-slate-700 bg-slate-900 text-xs font-bold px-4 py-3">← Dashboard</a></div></div>
<?php if(isset($_SESSION['notif_pesan'])):?><div class="rounded-xl border p-4 text-sm <?=(($_SESSION['notif_tipe']??'')==='sukses'?'border-emerald-800 bg-emerald-950/40 text-emerald-300':'border-red-800 bg-red-950/40 text-red-300')?>"><?=h($_SESSION['notif_pesan'])?></div><?php unset($_SESSION['notif_pesan'],$_SESSION['notif_tipe']);endif;?>
<section class="rounded-2xl border border-emerald-800/70 bg-emerald-950/25 p-4">
<div class="font-black text-emerald-300">🛡️ MODE SAFE DATA BY NAME</div>
<div class="mt-1 text-[11px] text-emerald-100/70">
Kategori/mapping lama tetap ditampilkan. Sistem tidak melakukan pembersihan otomatis mapping kelas lain.
</div>
</section>
<section class="rounded-2xl border border-cyan-900/60 bg-cyan-950/20 p-5"><h2 class="font-black text-cyan-300">Aturan Pendaftaran Aktif</h2><div class="grid sm:grid-cols-2 lg:grid-cols-5 gap-3 mt-3 text-xs"><div class="rounded-lg bg-slate-950/60 p-3">Maks nomor / atlet<br><b class="text-white text-lg"><?=$rules['max_nomor_per_atlet']?></b></div><div class="rounded-lg bg-slate-950/60 p-3">Randori / kelas<br><b class="text-white text-lg"><?=$rules['max_randori_per_kontingen_kelas']?:'Bebas'?></b></div><div class="rounded-lg bg-slate-950/60 p-3">Berpasangan / kelas<br><b class="text-white text-lg"><?=$rules['max_berpasangan_per_kontingen_kelas']?:'Bebas'?></b></div><div class="rounded-lg bg-slate-950/60 p-3">Tandoku / kelas<br><b class="text-white text-lg"><?=$rules['max_tandoku_per_kontingen_kelas']?:'Bebas'?></b></div><div class="rounded-lg bg-slate-950/60 p-3">Randori wajib Embu<br><b class="text-white text-lg"><?=$rules['randori_wajib_embu']?'WAJIB':'TIDAK'?></b></div></div><p class="text-[11px] text-slate-500 mt-3">
Jika Randori wajib Embu, jenis Embu bebas. Pemeriksaan dilakukan saat Finalisasi.
Atlet dapat mengikuti kelas Randori lain selama total nomor tidak melebihi batas aktif dan eligibility kelas memenuhi.
</p></section>
<?php
$eligCfg=function_exists('mkEligibilityConfig')?mkEligibilityConfig($pdo):['enabled'=>false,'mode_klasifikasi'=>'-'];
$eligDate=function_exists('mkEligibilityTanggalAcuan')?mkEligibilityTanggalAcuan($pdo,null):null;
?>
<section class="rounded-2xl border <?=!empty($eligCfg['enabled'])?'border-emerald-900/60 bg-emerald-950/20':'border-slate-800 bg-slate-900/60'?> p-5">
<div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
<div><h2 class="font-black <?=!empty($eligCfg['enabled'])?'text-emerald-300':'text-slate-400'?>">Eligibility Usia / EDU: <?=!empty($eligCfg['enabled'])?'AKTIF':'OFF'?></h2>
<p class="text-[11px] text-slate-500 mt-1">✓ sesuai · ↗ naik kategori · ⚠ perlu verifikasi · ✕ tidak memenuhi. Data sekolah dapat dilengkapi di Database Kenshi.</p></div>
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
 $katKeyV95=mkByNameKatKeyV95($kat);
 $groups=[];$legacy=[];foreach(($existing[$katKeyV95]??[]) as $gk=>$rr){if($gk==='__legacy__'){$legacy=array_merge($legacy,$rr);}else{$groups[]=$rr;}}
 if($legacy){for($i=0;$i<count($legacy);$i+=$size)$groups[]=array_slice($legacy,$i,$size);}
 // V9.5: grup yang SUDAH ADA wajib tetap dirender walaupun melebihi limit/possible
 // hasil konfigurasi saat ini. Ini hanya display safety, tidak mengubah database.
 $slotEntries=max($slotEntries,count($groups));

 // V8: Tandoku memakai tombol Tambah Atlet. Data existing tetap langsung terlihat,
 // sedangkan slot kosong berikutnya disembunyikan sampai tombol ditekan.
 $isTandoku=!empty($j['isEmbu']) && empty($j['isPair']) && empty($j['isBeregu']) && empty($j['isRandori'])
     && (strpos($kl,'tandoku')!==false || $size===1);
 // V9: kelas Embu Beregu yang nama kategorinya mengandung CAMPURAN boleh memilih
 // komposisi Campuran atau Sejenis (semua Putra / semua Putri).
 $isBereguCampuran=!empty($j['isEmbu']) && !empty($j['isBeregu']) && strpos($kl,'campuran')!==false;
 $atletGenderMap=[]; foreach($atlet as $aa){ $atletGenderMap[(int)$aa['id']]=jkCode($aa); }
 $existingEntryCount=count($groups);
 $initialVisibleEntries=$isTandoku?max(1,$existingEntryCount):$slotEntries;
 while(count($groups)<$slotEntries)$groups[]=[];
 $label=$j['isPair']?'Pasangan':($j['isBeregu']?'Regu':'Peserta');
?>
<form action="proses_by_name_single.php" method="post" class="kategori-row rounded-2xl border border-slate-800 bg-slate-900/80 p-5 sm:p-6 space-y-5" data-randori="<?=$j['isRandori']?'1':'0'?>" data-tandoku="<?=$isTandoku?'1':'0'?>" data-beregu-campuran="<?=$isBereguCampuran?'1':'0'?>" data-max-entries="<?=$slotEntries?>">
<input type="hidden" name="csrf_token" value="<?=h($_SESSION['csrf_token'])?>"><input type="hidden" name="kategori_tanding" value="<?=h($kat)?>"><input type="hidden" name="intentional_delete_v98" value="0" class="intentional-delete-v98">
<div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3 border-b border-slate-800 pb-4"><div><h2 class="font-black text-white uppercase"><?=h($kat)?></h2><p class="text-xs text-slate-500 mt-1"><?=$label?> · <?=$size?> atlet per entri · batas: <?=$lim?:'Bebas'?></p></div><span class="text-[10px] rounded-full border border-slate-700 bg-slate-950 px-3 py-1.5"><?=h((string)$item['jenis_lomba'])?></span></div>
<div class="entries-container space-y-5">
<?php for($g=0;$g<$slotEntries;$g++):
$gr=$groups[$g]??[];$first=$gr[0]??[];$hideTandoku=$isTandoku&&$g>=$initialVisibleEntries;
$reguMode='campuran'; $reguGender='putra';
if($isBereguCampuran && !empty($gr)){
    $genderSet=[];
    foreach($gr as $memberRow){
        $gid=(int)($memberRow['atlet_id']??0); $gc=$atletGenderMap[$gid]??'';
        if($gc!=='')$genderSet[$gc]=true;
    }
    if(count($genderSet)===1){$reguMode='sejenis';$reguGender=(string)array_key_first($genderSet);}
}
?>
<div class="entry-card rounded-xl border border-slate-700 bg-slate-950/50 p-4 <?=$hideTandoku?'hidden':''?>" data-entry="<?=$g?>" data-existing="<?=!empty($gr)?'1':'0'?>">
<div class="flex flex-col lg:flex-row lg:items-start lg:justify-between gap-3 mb-3">
    <div class="font-black text-sm text-cyan-300"><?=$label?> <?=$g+1?></div>
    <?php if($isBereguCampuran): ?>
    <div class="grid sm:grid-cols-2 gap-2 w-full lg:w-auto lg:min-w-[430px]">
        <label class="text-[9px] uppercase font-black text-slate-500">Jenis Regu
            <select name="entries[<?=$g?>][regu_mode]" class="regu-mode mt-1 w-full rounded-lg border border-cyan-800/70 bg-slate-950 px-3 py-2 text-xs font-bold text-cyan-200" onchange="onReguModeChange(this)">
                <option value="campuran" <?=$reguMode==='campuran'?'selected':''?>>Campuran</option>
                <option value="sejenis" <?=$reguMode==='sejenis'?'selected':''?>>Sejenis</option>
            </select>
        </label>
        <label class="regu-gender-wrap text-[9px] uppercase font-black text-slate-500 <?=$reguMode==='sejenis'?'':'hidden'?>">Gender Sejenis
            <select name="entries[<?=$g?>][regu_gender]" class="regu-gender mt-1 w-full rounded-lg border border-emerald-800/70 bg-slate-950 px-3 py-2 text-xs font-bold text-emerald-200" onchange="onReguGenderChange(this)">
                <option value="putra" <?=$reguGender==='putra'?'selected':''?>>Putra Semua</option>
                <option value="putri" <?=$reguGender==='putri'?'selected':''?>>Putri Semua</option>
            </select>
        </label>
    </div>
    <?php endif; ?>
</div>
<?php if($isBereguCampuran): ?><div class="mb-3 rounded-lg border border-slate-800 bg-slate-900/60 px-3 py-2 text-[10px] text-slate-400"><b class="text-cyan-300">Campuran</b>: pilihan atlet Putra/Putri tersedia. <b class="text-emerald-300">Sejenis</b>: seluruh anggota regu harus Putra semua atau Putri semua.</div><?php endif; ?>
<div class="grid md:grid-cols-2 gap-3">
<?php for($s=0;$s<$size;$s++):$cur=(int)($gr[$s]['atlet_id']??0);?><div><label class="block text-[10px] uppercase font-black text-slate-500 mb-1">Atlet <?=$s+1?></label><select name="entries[<?=$g?>][athletes][]" class="atlet-dropdown w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2.5 text-sm" onchange="updateDropdownOptions()"><option value="">-- Kosong --</option><?php foreach($eligible as $a):
$es=(string)($a['_elig_status']??'BELUM_DINILAI');
$prefix=$es==='SESUAI'?'✓ ':($es==='NAIK_KATEGORI'?'↗ ':($es==='PERLU_VERIFIKASI'?'⚠ ':($es==='TIDAK_MEMENUHI'?'✕ ':'· ')));
$isCurrent=$cur===(int)$a['id'];$blocked=$es==='TIDAK_MEMENUHI'&&!$isCurrent;
$meta=[];if(($a['_elig_usia']??null)!==null)$meta[]=(int)$a['_elig_usia'].' th';if(!empty($a['kelas_sekolah']))$meta[]='Kelas '.(int)$a['kelas_sekolah'];
?><option value="<?=(int)$a['id']?>" <?=$isCurrent?'selected':''?> <?=$blocked?'disabled':''?> data-eligibility-blocked="<?=$blocked?'1':'0'?>" data-gender="<?=h(jkCode($a))?>" title="<?=h($a['_elig_msg']??'')?>"><?=$prefix?><?=h($a['nama_lengkap'])?> · <?=h($a['tingkatan_sabuk'])?><?=!empty($meta)?' · '.h(implode(' · ',$meta)):''?></option><?php endforeach;?></select></div><?php endfor;?>
</div>
<?php if($j['isEmbu']):?>
<div class="mt-4 rounded-xl border border-amber-900/40 bg-amber-950/10 p-4">
    <div class="mb-3 text-xs font-black text-amber-400">🥋 Komposisi Waza <?=$label?> <?=$g+1?></div>
    <div class="grid md:grid-cols-2 gap-2">
    <?php for($w=1;$w<=6;$w++):?>
        <label class="text-[10px] uppercase text-slate-500">Waza <?=$w?>
            <input type="text" name="entries[<?=$g?>][waza][<?=$w?>]" value="<?=h($first['waza_'.$w]??'')?>" class="mt-1 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white" placeholder="Jurus ke-<?=$w?>">
        </label>
    <?php endfor;?>
    </div>
</div>
<?php endif;?>
<div style="margin-top:14px;padding-top:12px;border-top:1px solid #334155;display:flex;justify-content:flex-end;align-items:center;gap:10px;flex-wrap:wrap;">
    <span class="hapus-entry-info hidden" style="font-size:10px;font-weight:700;color:#fbbf24;">Nomor dikosongkan · tekan Simpan Kelas Ini</span>
    <button type="button"
            class="btn-hapus-entry"
            onclick="hapusNomorEntry(this)"
            style="display:inline-flex;align-items:center;gap:6px;background:#991b1b;color:#fff;border:1px solid #ef4444;border-radius:10px;padding:9px 14px;font-size:11px;font-weight:900;cursor:pointer;box-shadow:0 4px 10px rgba(0,0,0,.25);"
            title="Hapus / kosongkan nomor ini">
        🗑️ HAPUS NOMOR <?=$g+1?>
    </button>
</div>
</div><?php endfor;?>
</div>
<div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 border-t border-slate-800 pt-4">
    <div>
    <?php if($isTandoku): ?>
        <button type="button" class="btn-tambah-tandoku inline-flex items-center gap-2 rounded-xl border border-cyan-700/70 bg-cyan-950/50 hover:bg-cyan-900/60 text-cyan-300 text-xs font-black px-5 py-3 transition disabled:opacity-40 disabled:cursor-not-allowed" onclick="tambahAtletTandoku(this)">
            ➕ Tambah Atlet
        </button>
        <div class="text-[10px] text-slate-500 mt-2">Tambahkan peserta Tandoku satu per satu hingga batas kelas.</div>
    <?php endif; ?>
    </div>
    <button class="rounded-xl bg-red-700 hover:bg-red-600 text-white text-xs font-black px-6 py-3" type="submit">💾 Simpan Kelas Ini</button>
</div></form>
<?php endforeach;?><?php endif;?>
</main><script>
function refreshTambahAtletButton(form){
    if(!form || form.dataset.tandoku!=='1') return;
    const btn=form.querySelector('.btn-tambah-tandoku');
    if(!btn) return;
    const hidden=[...form.querySelectorAll('.entry-card.hidden')];
    if(hidden.length===0){
        btn.disabled=true;
        btn.textContent='✓ Batas Atlet Tercapai';
    }else{
        btn.disabled=false;
        btn.textContent='➕ Tambah Atlet';
    }
}

function tambahAtletTandoku(button){
    const form=button.closest('.kategori-row');
    if(!form || form.dataset.tandoku!=='1') return;
    const next=form.querySelector('.entry-card.hidden');
    if(!next){ refreshTambahAtletButton(form); return; }

    next.classList.remove('hidden');
    const select=next.querySelector('.atlet-dropdown');
    if(select){
        select.value='';
        setTimeout(()=>select.focus(),50);
    }
    updateDropdownOptions();
    refreshTambahAtletButton(form);
    next.scrollIntoView({behavior:'smooth',block:'nearest'});
}

function syncReguModeCard(card, clearInvalid=false){
    if(!card) return;
    const mode=card.querySelector('.regu-mode');
    const gender=card.querySelector('.regu-gender');
    const wrap=card.querySelector('.regu-gender-wrap');
    if(!mode || !gender) return;

    const isSejenis=mode.value==='sejenis';
    if(wrap) wrap.classList.toggle('hidden',!isSejenis);

    if(clearInvalid && isSejenis){
        const wanted=gender.value;
        card.querySelectorAll('.atlet-dropdown').forEach(sel=>{
            const opt=sel.options[sel.selectedIndex];
            if(sel.value && opt && opt.dataset.gender!==wanted) sel.value='';
        });
    }
}

function onReguModeChange(select){
    const card=select.closest('.entry-card');
    syncReguModeCard(card,true);
    updateDropdownOptions();
}

function onReguGenderChange(select){
    const card=select.closest('.entry-card');
    syncReguModeCard(card,true);
    updateDropdownOptions();
}


function hapusNomorEntry(button){
    const card=button?.closest('.entry-card');
    const form=button?.closest('.kategori-row');
    if(!card || !form) return;

    const entryNo=(parseInt(card.dataset.entry||'0',10)||0)+1;
    const isTandoku=form.dataset.tandoku==='1';
    const wasExisting=card.dataset.existing==='1';

    if(!window.confirm('Hapus / kosongkan nomor '+entryNo+' ini?\n\nPerubahan akan tersimpan setelah tombol "Simpan Kelas Ini" ditekan.')) return;

    // V9.8: marker hanya diaktifkan bila nomor yang dihapus memang berasal
    // dari data tersimpan. Marker ini TIDAK langsung menghapus database.
    if(wasExisting){
        const marker=form.querySelector('.intentional-delete-v98');
        if(marker) marker.value='1';
    }

    // Kosongkan atlet pada nomor ini.
    card.querySelectorAll('.atlet-dropdown').forEach(sel=>{
        sel.value='';
    });

    // Kosongkan seluruh Waza pada nomor ini.
    card.querySelectorAll('input[type="text"]').forEach(inp=>{
        if((inp.name||'').includes('[waza]')) inp.value='';
    });

    // Reset pilihan khusus Embu Beregu Campuran ke default,
    // tanpa mengubah struktur field/backend existing.
    const mode=card.querySelector('.regu-mode');
    const gender=card.querySelector('.regu-gender');
    if(mode) mode.value='campuran';
    if(gender) gender.value='putra';
    syncReguModeCard(card,false);

    // Setelah dikosongkan di UI, nomor ini dianggap tidak lagi berisi data
    // untuk interaksi berikutnya. Database baru berubah saat form disimpan.
    card.dataset.existing='0';

    // Tandoku: slot tambahan yang dihapus kembali disembunyikan.
    // Slot pertama tetap terlihat agar pengguna selalu punya tempat input.
    if(isTandoku && entryNo>1){
        card.classList.add('hidden');
    }else{
        const info=card.querySelector('.hapus-entry-info');
        if(info){
            info.classList.remove('hidden');
            window.setTimeout(()=>info.classList.add('hidden'),5000);
        }
    }

    updateDropdownOptions();
    refreshTambahAtletButton(form);
}

function updateDropdownOptions(){
    const rows=[...document.querySelectorAll('.kategori-row')];

    rows.forEach(row=>{
        const selects=[...row.querySelectorAll('.atlet-dropdown')];
        const selectedLocal=selects.map(s=>s.value).filter(Boolean);

        selects.forEach(select=>{
            const card=select.closest('.entry-card');
            const mode=card?.querySelector('.regu-mode')?.value || 'campuran';
            const wantedGender=card?.querySelector('.regu-gender')?.value || '';

            [...select.options].forEach(option=>{
                if(!option.value)return;

                // Atlet yang sama tetap tidak boleh dipakai dua kali
                // dalam kategori/kelas yang SAMA.
                const duplicateInSameClass =
                    selectedLocal.includes(option.value) &&
                    option.value !== select.value;

                const eligibilityBlocked =
                    option.dataset.eligibilityBlocked === '1';

                // V9: pada Regu Sejenis hanya gender yang dipilih yang tersedia.
                const genderBlocked =
                    row.dataset.bereguCampuran==='1' &&
                    mode==='sejenis' &&
                    wantedGender!=='' &&
                    option.dataset.gender!==wantedGender &&
                    option.value!==select.value;

                option.disabled =
                    eligibilityBlocked ||
                    duplicateInSameClass ||
                    genderBlocked;
            });
        });
    });
}
document.addEventListener('DOMContentLoaded',()=>{
    document.querySelectorAll('.kategori-row[data-beregu-campuran="1"] .entry-card').forEach(card=>syncReguModeCard(card,false));
    updateDropdownOptions();
    document.querySelectorAll('.kategori-row[data-tandoku="1"]').forEach(refreshTambahAtletButton);
});
</script></body></html>