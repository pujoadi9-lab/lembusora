<?php
session_start();
require_once __DIR__.'/auth_check.php';
require_once __DIR__.'/config.php';
require_once __DIR__.'/klasifikasi_medali_v70.php';
if (empty($_SESSION['admin_logged_in'])) { header('Location: login_admin.php'); exit; }
v70EnsureSchema($pdo);
if(empty($_SESSION['v70_csrf']))$_SESSION['v70_csrf']=bin2hex(random_bytes(24));
$msg='';$ok=true;
if($_SERVER['REQUEST_METHOD']==='POST'){
    if(!hash_equals((string)$_SESSION['v70_csrf'],(string)($_POST['csrf']??''))){$msg='Token keamanan tidak valid.';$ok=false;}
    else try{
        $act=(string)($_POST['action']??'');
        if($act==='save_config'){
            v70SaveConfig($pdo,['auto_eksibisi'=>!empty($_POST['auto_eksibisi']),'min_resmi'=>[
                'randori'=>(int)($_POST['min_randori']??5),'embu_tandoku'=>(int)($_POST['min_tandoku']??1),
                'embu_berpasangan'=>(int)($_POST['min_berpasangan']??5),'embu_beregu'=>(int)($_POST['min_beregu']??5),'embu_lainnya'=>(int)($_POST['min_lainnya']??1),
            ]]);$msg='Pengaturan kuota minimum berhasil disimpan.';
        }elseif($act==='override'){
            $kelasId=(int)($_POST['kelas_id']??0);$status=(string)($_POST['status']??'AUTO');$alasan=trim((string)($_POST['alasan']??''));
            v70SetOverride($pdo,$kelasId,$status,$alasan,'ADMIN');$msg='Status kelas berhasil diperbarui.';
        }
    }catch(Throwable $e){$msg=$e->getMessage();$ok=false;}
}
$reclass=v70ReclassifyExisting($pdo);$cfg=v70LoadConfig($pdo);$counts=v70SidebarCounts($pdo);
$rows=$pdo->query("SELECT id,nama_kategori,jenis_lomba,COALESCE(kelompok_tanding,'') kelompok_tanding,status_drawing,status_medali,status_medali_source,status_medali_reason,status_medali_locked,status_medali_override,status_medali_peserta_count,status_medali_minimum FROM master_kelas ORDER BY CASE status_medali WHEN 'EKSHIBISI' THEN 0 WHEN 'FESTIVAL' THEN 1 ELSE 2 END,jenis_lomba,nama_kategori")->fetchAll(PDO::FETCH_ASSOC);
?>
<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Status Medali & Ekshibisi - MassKenshi</title><script src="https://cdn.tailwindcss.com"></script></head>
<body class="bg-slate-950 text-slate-200 min-h-screen flex"><div class="hidden md:block"><?php include __DIR__.'/sidebar.php'; ?></div><main class="flex-1 p-6 max-w-7xl mx-auto w-full">
<div class="flex items-center justify-between gap-3 mb-6"><div><h1 class="text-2xl font-black text-white">Status Medali & Ekshibisi</h1><p class="text-sm text-slate-400 mt-1">Ekshibisi/Festival tetap bertanding dan memperoleh podium, tetapi tidak dihitung dalam Juara Umum.</p></div><div class="flex gap-2"><span class="px-3 py-2 rounded-xl bg-amber-950/50 border border-amber-800 text-amber-300 font-black text-xs">EKSHIBISI <?=$counts['eksibisi']?></span><span class="px-3 py-2 rounded-xl bg-cyan-950/50 border border-cyan-800 text-cyan-300 font-black text-xs">FESTIVAL <?=$counts['festival']?></span></div></div>
<?php if($msg):?><div class="mb-5 p-4 rounded-xl border <?=$ok?'border-emerald-800 bg-emerald-950/30 text-emerald-300':'border-red-800 bg-red-950/30 text-red-300'?>"><?=htmlspecialchars($msg)?></div><?php endif;?>
<form method="post" class="mb-6 rounded-2xl border border-slate-800 bg-slate-900/70 p-5"><input type="hidden" name="csrf" value="<?=htmlspecialchars($_SESSION['v70_csrf'])?>"><input type="hidden" name="action" value="save_config"><div class="flex items-center justify-between mb-4"><div><h2 class="font-black text-white">Kuota Minimum Kelas Resmi</h2><p class="text-xs text-slate-500">Peserta sah di bawah batas akan otomatis menjadi EKSHIBISI. Tandoku default 1 karena aturan sumber tidak menetapkan batas ekshibisi 5.</p></div><label class="text-xs font-bold"><input type="checkbox" name="auto_eksibisi" value="1" <?=!empty($cfg['auto_eksibisi'])?'checked':''?>> Auto</label></div><div class="grid md:grid-cols-5 gap-3"><?php $fields=['randori'=>'Randori','embu_tandoku'=>'Embu Tandoku','embu_berpasangan'=>'Embu Berpasangan','embu_beregu'=>'Embu Beregu','embu_lainnya'=>'Embu Lainnya'];foreach($fields as $k=>$lab):?><label class="text-xs text-slate-400"><b class="block text-slate-300 mb-1"><?=$lab?></b><input type="number" min="1" max="999" name="min_<?=str_replace('embu_','',$k)?>" value="<?=(int)$cfg['min_resmi'][$k]?>" class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3 py-2 text-white"></label><?php endforeach;?></div><button class="mt-4 px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 font-black text-sm">Simpan Pengaturan</button></form>
<div class="overflow-x-auto rounded-2xl border border-slate-800 bg-slate-900/50"><table class="w-full text-sm min-w-[1000px]"><thead class="bg-slate-900 text-slate-500 uppercase text-[10px]"><tr><th class="p-3 text-left">Kelas</th><th class="p-3">Peserta</th><th class="p-3">Min</th><th class="p-3">Status</th><th class="p-3 text-left">Alasan</th><th class="p-3">Lock</th><th class="p-3">Override Admin</th></tr></thead><tbody class="divide-y divide-slate-800">
<?php foreach($rows as $r):?><tr><td class="p-3"><b class="text-white"><?=htmlspecialchars($r['nama_kategori'])?></b><div class="text-[10px] text-slate-500"><?=htmlspecialchars($r['jenis_lomba'].' · '.$r['kelompok_tanding'])?></div></td><td class="p-3 text-center font-black"><?=(int)$r['status_medali_peserta_count']?></td><td class="p-3 text-center"><?=(int)$r['status_medali_minimum']?></td><td class="p-3 text-center"><?=v70Badge((string)$r['status_medali'])?><div class="text-[9px] text-slate-600 mt-1"><?=htmlspecialchars((string)$r['status_medali_source'])?></div></td><td class="p-3 text-xs text-slate-400"><?=htmlspecialchars((string)$r['status_medali_reason'])?></td><td class="p-3 text-center"><?=!empty($r['status_medali_locked'])?'🔒':'—'?></td><td class="p-3"><form method="post" class="flex gap-2 items-center"><input type="hidden" name="csrf" value="<?=htmlspecialchars($_SESSION['v70_csrf'])?>"><input type="hidden" name="action" value="override"><input type="hidden" name="kelas_id" value="<?=(int)$r['id']?>"><select name="status" class="rounded-lg border border-slate-700 bg-slate-950 px-2 py-1.5 text-xs"><option>AUTO</option><option>MEDALI</option><option>EKSHIBISI</option><option>FESTIVAL</option></select><input name="alasan" placeholder="alasan" class="w-36 rounded-lg border border-slate-700 bg-slate-950 px-2 py-1.5 text-xs"><button class="rounded-lg bg-indigo-600 px-3 py-1.5 text-xs font-bold">Simpan</button></form></td></tr><?php endforeach;?></tbody></table></div>
</main></body></html>
