<?php
if(session_status()===PHP_SESSION_NONE)session_start();
require_once __DIR__.'/auth_check.php';
require_once __DIR__.'/config.php';
require_once __DIR__.'/v71_import_engine.php';
if(empty($_SESSION['admin_logged_in'])){header('Location: login_admin.php');exit;}
if(empty($_SESSION['csrf_token']))$_SESSION['csrf_token']=bin2hex(random_bytes(32));
v71EnsureSchema($pdo);
$flash='';$flashType='ok';$batch=(int)($_GET['batch']??$_POST['batch_id']??0);
try{
 if($_SERVER['REQUEST_METHOD']==='POST'){
  $tok=(string)($_POST['csrf_token']??'');if(!$tok||!hash_equals((string)$_SESSION['csrf_token'],$tok))throw new RuntimeException('Token keamanan tidak valid.');
  $action=(string)($_POST['action']??'');
  if($action==='upload'){
   if(empty($_FILES['file_csv']['tmp_name'])||!is_uploaded_file($_FILES['file_csv']['tmp_name']))throw new RuntimeException('Pilih file CSV terlebih dahulu.');
   $batch=v71StageCsv($pdo,$_FILES['file_csv']['tmp_name'],(string)($_FILES['file_csv']['name']??'import.csv'));$flash='CSV berhasil dianalisis. Periksa mapping sebelum Konfirmasi Import.';
  } elseif($action==='save_alias'){
   $src=trim((string)($_POST['source_name']??''));$kid=(int)($_POST['master_kelas_id']??0);if($src===''||$kid<=0)throw new RuntimeException('Mapping kelas belum dipilih.');
   $st=$pdo->prepare("INSERT INTO v71_class_alias(source_name,master_kelas_id) VALUES(?,?) ON DUPLICATE KEY UPDATE master_kelas_id=VALUES(master_kelas_id),updated_at=CURRENT_TIMESTAMP");$st->execute([$src,$kid]);v71RefreshBatch($pdo,$batch);$flash='Mapping kelas disimpan.';
  } elseif($action==='confirm'){
   $res=v71ConfirmBatch($pdo,$batch);
   $flash='Import selesai: '.(int)$res['imported'].' baris berhasil.'
       .(!empty($res['errors'])?' Ada '.count($res['errors']).' baris perlu ditelaah.':'');
   if(!empty($res['top_errors'])){
       $ringkas=[];
       foreach($res['top_errors'] as $e){
           $ringkas[]=(int)$e['count'].'× '.$e['message'];
       }
       $flash.=' Penyebab dominan: '.implode(' | ',$ringkas);
   }
   $flashType=!empty($res['errors'])?'warn':'ok';
  }
 }
}catch(Throwable $e){$flash=$e->getMessage();$flashType='err';}
if(isset($_GET['download_issues'])&&$batch>0){
 $st=$pdo->prepare("SELECT nomor_pertandingan,source_no,kontingen,nama_atlet_raw,tingkatan_raw,waza_raw,status_source,jenis_kelamin_raw,mapping_status,import_status,message FROM v71_import_row WHERE batch_id=? AND import_status<>'IMPORTED' ORDER BY row_no");$st->execute([$batch]);
 header('Content-Type:text/csv; charset=UTF-8');header('Content-Disposition:attachment; filename="V71_Data_Perlu_Dilengkapi_B'.$batch.'.csv"');$o=fopen('php://output','w');fwrite($o,"\xEF\xBB\xBF");fputcsv($o,['Nomor Pertandingan','No','Kontingen','Nama Atlet','Tingkatan','Waza','Status','Jenis Kelamin','Mapping Status','Import Status','Catatan']);foreach($st as $r)fputcsv($o,array_values($r));fclose($o);exit;
}
$batches=$pdo->query("SELECT * FROM v71_import_batch ORDER BY id DESC LIMIT 20")->fetchAll(PDO::FETCH_ASSOC);
$batchInfo=null;$rows=[];$classes=[];
if($batch>0){$st=$pdo->prepare("SELECT * FROM v71_import_batch WHERE id=?");$st->execute([$batch]);$batchInfo=$st->fetch(PDO::FETCH_ASSOC)?:null;if($batchInfo){v71RefreshBatch($pdo,$batch);$st=$pdo->prepare("SELECT r.*,mk.nama_kategori AS mapped_name FROM v71_import_row r LEFT JOIN master_kelas mk ON mk.id=r.kelas_id WHERE batch_id=? ORDER BY row_no");$st->execute([$batch]);$rows=$st->fetchAll(PDO::FETCH_ASSOC);}}
$classes=$pdo->query("SELECT id,nama_kategori,jenis_lomba FROM master_kelas WHERE COALESCE(status_aktif,1)=1 ORDER BY jenis_lomba,nama_kategori")->fetchAll(PDO::FETCH_ASSOC);
$uniq=[];foreach($rows as $r)$uniq[(string)$r['nomor_pertandingan']]=(int)($r['kelas_id']??0);
function h($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
?><!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Import Data Terintegrasi V74</title><script src="https://cdn.tailwindcss.com"></script></head><body class="bg-slate-950 text-slate-200 min-h-screen p-5"><main class="max-w-7xl mx-auto space-y-6">
<div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-800 pb-5"><div><div class="text-xs font-black tracking-widest text-violet-400">MASSKENSHI V74</div><h1 class="text-2xl font-black text-white">Import Data Pertandingan Terintegrasi</h1><p class="text-xs text-slate-400 mt-1">Staging → validasi → mapping → konfirmasi. Upload tidak langsung mengubah data resmi.</p></div><div class="flex flex-wrap gap-2"><a href="download_template_data_pertandingan.php?type=empty" class="rounded-xl bg-cyan-700 px-4 py-2 text-xs font-black">⬇ Template Kosong</a><a href="download_template_data_pertandingan.php?type=example" class="rounded-xl bg-sky-700 px-4 py-2 text-xs font-black">⬇ Template Contoh</a><a href="manajemen_kontingen.php" class="rounded-xl border border-slate-700 px-4 py-2 text-xs font-bold">← Manajemen Kontingen</a></div></div>
<?php if($flash):?><div class="rounded-xl border p-4 text-sm <?= $flashType==='err'?'border-red-800 bg-red-950/30 text-red-300':($flashType==='warn'?'border-amber-800 bg-amber-950/30 text-amber-300':'border-emerald-800 bg-emerald-950/30 text-emerald-300') ?>"><?=h($flash)?></div><?php endif;?>
<section class="rounded-2xl border border-emerald-800/70 bg-emerald-950/20 p-5">
  <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
    <div>
      <div class="text-[10px] font-black tracking-[0.22em] text-emerald-400 uppercase">Import ZIP Terpadu</div>
      <h2 class="mt-1 text-xl font-black text-white">Peserta + Official + Foto + Kontingen + By Number + By Name</h2>
      <p class="mt-2 text-xs text-slate-400 max-w-3xl">
        Untuk paket ZIP seperti <b>Import_Peserta_Official_MassKenshi</b>.
        Sistem otomatis membagi Participant ke Database Atlet, Official/Manager/Pelatih ke Portal Official,
        membentuk Kontingen, menyalin foto, serta membaca Data Nomor Pertandingan untuk By Number, By Name, Tingkatan, dan Waza.
      </p>
    </div>
    <a href="import_zip_peserta_official.php"
       class="shrink-0 rounded-xl bg-emerald-700 hover:bg-emerald-600 px-5 py-3 text-xs font-black text-white">
       📦 IMPORT ZIP FULL ROUTER
    </a>
  </div>
  <div class="mt-4 grid sm:grid-cols-2 lg:grid-cols-5 gap-2 text-[11px]">
    <div class="rounded-lg border border-slate-800 bg-slate-950 p-3"><b class="text-cyan-300">Participant</b><br>→ Database Atlet</div>
    <div class="rounded-lg border border-slate-800 bg-slate-950 p-3"><b class="text-sky-300">Official/Manager</b><br>→ Portal Official</div>
    <div class="rounded-lg border border-slate-800 bg-slate-950 p-3"><b class="text-violet-300">Kontingen</b><br>→ Manajemen Kontingen</div>
    <div class="rounded-lg border border-slate-800 bg-slate-950 p-3"><b class="text-amber-300">Foto</b><br>→ Folder Atlet/Official</div>
    <div class="rounded-lg border border-slate-800 bg-slate-950 p-3"><b class="text-rose-300">By Number/Name</b><br>→ otomatis dari CSV Nomor Pertandingan</div>
  </div>
</section>

<section class="rounded-2xl border border-sky-900/60 bg-sky-950/20 p-4 text-xs text-sky-200">
<b>Import CSV Pertandingan:</b> jalur lama tetap tersedia untuk data kelas pertandingan.
Jika konfirmasi gagal, banner menampilkan STEP kegagalan
(KONTINGEN / ATLET / BY NUMBER / BY NAME / COMMIT) dan 5 penyebab paling sering.
</section>
<section class="rounded-2xl border border-violet-900/60 bg-slate-900 p-5"><form method="post" enctype="multipart/form-data" class="flex flex-col md:flex-row gap-3 md:items-end"><input type="hidden" name="csrf_token" value="<?=h($_SESSION['csrf_token'])?>"><input type="hidden" name="action" value="upload"><div class="flex-1"><label class="text-[10px] font-black uppercase text-slate-500">File CSV</label><input type="file" name="file_csv" accept=".csv,text/csv" required class="mt-2 w-full rounded-xl border border-slate-700 bg-slate-950 p-3 text-sm"></div><button class="rounded-xl bg-violet-700 hover:bg-violet-600 px-6 py-3 text-sm font-black">Analisis CSV</button></form><p class="mt-3 text-[11px] text-slate-500">Kolom wajib: Nomor Pertandingan, Kontingen, Nama Atlet, Tingkatan, Waza, Status. Kolom Jenis Kelamin opsional tetapi diperlukan untuk membuat atlet baru pada kelas Campuran.</p></section>
<?php if($batches):?><section class="rounded-2xl border border-slate-800 bg-slate-900/60 p-4"><div class="text-xs font-black text-slate-400 mb-3">RIWAYAT STAGING</div><div class="flex flex-wrap gap-2"><?php foreach($batches as $b):?><a href="?batch=<?=(int)$b['id']?>" class="rounded-lg border <?= $batch===(int)$b['id']?'border-violet-500 bg-violet-950/40':'border-slate-700 bg-slate-950'?> px-3 py-2 text-xs">#<?=(int)$b['id']?> · <?=h($b['file_name'])?> · <?=(int)$b['total_rows']?> baris</a><?php endforeach;?></div></section><?php endif;?>
<?php if($batchInfo): $cnt=['ready'=>0,'incomplete'=>0,'review'=>0,'imported'=>0];foreach($rows as $r){if($r['import_status']==='IMPORTED')$cnt['imported']++;elseif($r['mapping_status']==='READY')$cnt['ready']++;elseif($r['import_status']==='INCOMPLETE')$cnt['incomplete']++;else$cnt['review']++;} ?>
<div class="grid grid-cols-2 md:grid-cols-4 gap-3"><div class="rounded-xl bg-emerald-950/30 border border-emerald-900 p-4"><div class="text-2xl font-black text-emerald-300"><?=$cnt['ready']?></div><div class="text-[10px] uppercase">Siap Import</div></div><div class="rounded-xl bg-amber-950/30 border border-amber-900 p-4"><div class="text-2xl font-black text-amber-300"><?=$cnt['incomplete']?></div><div class="text-[10px] uppercase">Not Completed</div></div><div class="rounded-xl bg-rose-950/30 border border-rose-900 p-4"><div class="text-2xl font-black text-rose-300"><?=$cnt['review']?></div><div class="text-[10px] uppercase">Perlu Mapping/Review</div></div><div class="rounded-xl bg-cyan-950/30 border border-cyan-900 p-4"><div class="text-2xl font-black text-cyan-300"><?=$cnt['imported']?></div><div class="text-[10px] uppercase">Sudah Diimpor</div></div></div>
<section class="rounded-2xl border border-slate-800 bg-slate-900 p-5"><div class="flex items-center justify-between gap-3 mb-4"><div><h2 class="font-black text-white">Mapping Kelas</h2><p class="text-xs text-slate-500">Mapping disimpan sebagai alias dan dipakai otomatis pada upload berikutnya.</p></div></div><div class="space-y-2"><?php foreach($uniq as $src=>$mapped):?><form method="post" class="grid md:grid-cols-[1fr_1fr_auto] gap-2 items-center rounded-xl bg-slate-950 border border-slate-800 p-3"><input type="hidden" name="csrf_token" value="<?=h($_SESSION['csrf_token'])?>"><input type="hidden" name="action" value="save_alias"><input type="hidden" name="batch_id" value="<?=$batch?>"><input type="hidden" name="source_name" value="<?=h($src)?>"><div class="text-xs font-bold text-white"><?=h($src)?></div><select name="master_kelas_id" class="rounded-lg border border-slate-700 bg-slate-900 px-3 py-2 text-xs"><option value="">-- pilih master kelas --</option><?php foreach($classes as $c):?><option value="<?=(int)$c['id']?>" <?=$mapped===(int)$c['id']?'selected':''?>><?=h($c['nama_kategori'])?> · <?=h($c['jenis_lomba'])?></option><?php endforeach;?></select><button class="rounded-lg bg-indigo-700 px-3 py-2 text-xs font-black">Simpan</button></form><?php endforeach;?></div></section>
<div class="flex flex-wrap gap-2"><form method="post" onsubmit="return confirm('Impor seluruh baris READY ke data resmi MassKenshi?');"><input type="hidden" name="csrf_token" value="<?=h($_SESSION['csrf_token'])?>"><input type="hidden" name="action" value="confirm"><input type="hidden" name="batch_id" value="<?=$batch?>"><button class="rounded-xl bg-emerald-700 px-5 py-3 text-xs font-black">✓ KONFIRMASI IMPORT DATA READY</button></form><a href="?batch=<?=$batch?>&download_issues=1" class="rounded-xl bg-amber-700 px-5 py-3 text-xs font-black">⬇ Download Data Bermasalah</a></div>
<section class="rounded-2xl border border-slate-800 bg-slate-900 overflow-hidden"><div class="overflow-x-auto"><table class="w-full min-w-[1150px] text-xs"><thead class="bg-slate-950 text-slate-500 uppercase"><tr><th class="p-3 text-left">#</th><th class="p-3 text-left">Kelas</th><th class="p-3 text-left">Kontingen</th><th class="p-3 text-left">Atlet</th><th class="p-3 text-left">Status Sumber</th><th class="p-3 text-left">Mapping</th><th class="p-3 text-left">Import</th><th class="p-3 text-left">Catatan</th></tr></thead><tbody class="divide-y divide-slate-800"><?php foreach($rows as $r):?><tr><td class="p-3"><?=(int)$r['row_no']?></td><td class="p-3"><b class="text-white"><?=h($r['nomor_pertandingan'])?></b><div class="text-[10px] text-cyan-400"><?=h($r['mapped_name']?:'BELUM MAPPING')?></div></td><td class="p-3"><?=h($r['kontingen'])?></td><td class="p-3 max-w-[280px] whitespace-normal"><?=h($r['nama_atlet_raw'])?></td><td class="p-3"><span class="font-black <?=strtolower($r['status_source'])==='completed'?'text-emerald-400':'text-amber-400'?>"><?=h($r['status_source'])?></span></td><td class="p-3"><?=h($r['mapping_status'])?></td><td class="p-3"><?=h($r['import_status'])?></td><td class="p-3 max-w-[320px] whitespace-normal text-slate-400"><?=h($r['message'])?></td></tr><?php endforeach;?></tbody></table></div></section>
<?php endif;?></main></body></html>
