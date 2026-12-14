<?php
if(session_status()===PHP_SESSION_NONE)session_start();
require_once __DIR__.'/auth_check.php';
require_once __DIR__.'/config.php';
require_once __DIR__.'/v75_zip_router.php';
if(empty($_SESSION['admin_logged_in'])){header('Location: login_admin.php');exit;}
if(empty($_SESSION['csrf_token']))$_SESSION['csrf_token']=bin2hex(random_bytes(32));

function h75($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function mk75_json($data,$status=200){http_response_code($status);header('Content-Type: application/json; charset=UTF-8');header('Cache-Control: no-store');echo json_encode($data,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);exit;}
function mk75_valid_csrf(){
    $tok=(string)($_POST['csrf_token']??'');
    return $tok!=='' && !empty($_SESSION['csrf_token']) && hash_equals((string)$_SESSION['csrf_token'],$tok);
}
function mk75_tmp_upload_dir($uploadId){
    if(!preg_match('/^[a-zA-Z0-9_-]{12,80}$/',$uploadId)) throw new RuntimeException('ID upload tidak valid.');
    $base=__DIR__.DIRECTORY_SEPARATOR.'uploads'.DIRECTORY_SEPARATOR.'tmp_import_zip';
    if(!is_dir($base) && !@mkdir($base,0775,true) && !is_dir($base)) throw new RuntimeException('Folder uploads/tmp_import_zip tidak dapat dibuat.');
    $dir=$base.DIRECTORY_SEPARATOR.$uploadId;
    if(!is_dir($dir) && !@mkdir($dir,0775,true) && !is_dir($dir)) throw new RuntimeException('Folder sementara upload tidak dapat dibuat.');
    return $dir;
}
function mk75_cleanup_upload_dir($dir){
    if(!$dir || !is_dir($dir)) return;
    foreach(glob($dir.DIRECTORY_SEPARATOR.'*')?:[] as $f){ if(is_file($f)) @unlink($f); }
    @rmdir($dir);
}
function mk75_ini_bytes($v){
    $v=trim((string)$v); if($v==='')return 0; $n=(float)$v; $u=strtolower(substr($v,-1));
    if($u==='g')$n*=1024; if($u==='m')$n*=1024; if($u==='k')$n*=1024; return (int)$n;
}

// AJAX CHUNK API. File dipecah kecil agar tidak mentok upload_max_filesize/post_max_size hosting.
if($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['ajax_action'])){
    try{
        if(!mk75_valid_csrf()) throw new RuntimeException('Sesi/token halaman berubah. Muat ulang halaman import lalu coba lagi.');
        $action=(string)$_POST['ajax_action'];
        $uploadId=(string)($_POST['upload_id']??'');
        $dir=mk75_tmp_upload_dir($uploadId);

        if($action==='status'){
            $total=(int)($_POST['chunk_total']??0);
            if($total<1 || $total>10000) throw new RuntimeException('Jumlah potongan tidak valid.');
            $received=[];
            for($i=0;$i<$total;$i++){
                $part=$dir.DIRECTORY_SEPARATOR.sprintf('part_%06d',$i);
                if(is_file($part) && filesize($part)>0)$received[]=$i;
            }
            mk75_json(['ok'=>true,'received'=>$received,'count'=>count($received)]);
        }

        if($action==='chunk'){
            $idx=(int)($_POST['chunk_index']??-1); $total=(int)($_POST['chunk_total']??0);
            if($idx<0 || $total<1 || $idx>=$total || $total>10000) throw new RuntimeException('Nomor potongan upload tidak valid.');
            $part=$dir.DIRECTORY_SEPARATOR.sprintf('part_%06d',$idx);

            // V75.5: utamakan Base64 agar WAF/ModSecurity tidak salah membaca isi biner ZIP sebagai request berbahaya.
            $b64=(string)($_POST['chunk_b64']??'');
            if($b64!==''){
                $bin=base64_decode($b64,true);
                if($bin===false || $bin==='') throw new RuntimeException('Potongan Base64 ke-'.($idx+1).' tidak valid.');
                if(strlen($bin)>2*1024*1024) throw new RuntimeException('Potongan ke-'.($idx+1).' terlalu besar.');
                if(file_put_contents($part,$bin,LOCK_EX)===false) throw new RuntimeException('Gagal menyimpan potongan ke-'.($idx+1).' ke server.');
            } else {
                // kompatibilitas V75.5/V75.5
                if(empty($_FILES['chunk']['tmp_name']) || !is_uploaded_file($_FILES['chunk']['tmp_name'])){
                    $code=(int)($_FILES['chunk']['error']??UPLOAD_ERR_NO_FILE);
                    throw new RuntimeException('Potongan file gagal diterima (upload error '.$code.').');
                }
                if(!@move_uploaded_file($_FILES['chunk']['tmp_name'],$part)) throw new RuntimeException('Gagal menyimpan potongan file ke server.');
            }
            file_put_contents($dir.DIRECTORY_SEPARATOR.'meta.json',json_encode(['total'=>$total,'name'=>(string)($_POST['file_name']??'data.zip'),'updated'=>time()]));
            mk75_json(['ok'=>true,'index'=>$idx,'bytes'=>filesize($part)]);
        }

        if($action==='finalize'){
            $total=(int)($_POST['chunk_total']??0); $name=(string)($_POST['file_name']??'data.zip');
            if($total<1 || $total>10000) throw new RuntimeException('Jumlah potongan tidak valid.');
            if(strtolower(pathinfo($name,PATHINFO_EXTENSION))!=='zip') throw new RuntimeException('File harus berformat .zip');
            $assembled=$dir.DIRECTORY_SEPARATOR.'assembled.zip';
            $out=@fopen($assembled,'wb'); if(!$out) throw new RuntimeException('Gagal membuat ZIP gabungan di server.');
            try{
                for($i=0;$i<$total;$i++){
                    $part=$dir.DIRECTORY_SEPARATOR.sprintf('part_%06d',$i);
                    if(!is_file($part)){fclose($out);@unlink($assembled);throw new RuntimeException('Potongan ZIP ke-'.($i+1).' belum diterima.');}
                    $in=@fopen($part,'rb'); if(!$in){fclose($out);throw new RuntimeException('Potongan ZIP ke-'.($i+1).' tidak dapat dibaca.');}
                    stream_copy_to_stream($in,$out); fclose($in);
                }
                fclose($out);
                if(!is_file($assembled) || filesize($assembled)<100) throw new RuntimeException('ZIP gabungan kosong/tidak valid.');
                $res=mk75_import_zip($pdo,$assembled,__DIR__);
                mk75_cleanup_upload_dir($dir);
                mk75_json(['ok'=>true,'result'=>$res]);
            } catch(Throwable $e){ if(is_resource($out))@fclose($out); throw $e; }
        }

        throw new RuntimeException('Aksi upload tidak dikenal.');
    }catch(Throwable $e){mk75_json(['ok'=>false,'message'=>$e->getMessage()],422);}
}

$err='';$res=null;
// Fallback upload biasa untuk file kecil. Untuk file besar UI memakai chunk upload.
if($_SERVER['REQUEST_METHOD']==='POST' && !isset($_POST['ajax_action'])){
    try{
        $contentLength=(int)($_SERVER['CONTENT_LENGTH']??0);
        $postMax=mk75_ini_bytes(ini_get('post_max_size'));
        if($contentLength>0 && $postMax>0 && $contentLength>$postMax && empty($_POST)){
            throw new RuntimeException('Ukuran request melebihi post_max_size server ('.ini_get('post_max_size').'). Gunakan tombol upload otomatis pada halaman ini.');
        }
        if(!mk75_valid_csrf()) throw new RuntimeException('Token keamanan tidak valid. Muat ulang halaman import lalu coba lagi.');
        if(empty($_FILES['zip_file']['tmp_name'])||!is_uploaded_file($_FILES['zip_file']['tmp_name']))throw new RuntimeException('Pilih file ZIP terlebih dahulu.');
        $name=(string)($_FILES['zip_file']['name']??''); if(strtolower(pathinfo($name,PATHINFO_EXTENSION))!=='zip')throw new RuntimeException('File harus berformat .zip');
        $res=mk75_import_zip($pdo,$_FILES['zip_file']['tmp_name'],__DIR__);
    }catch(Throwable $e){$err=$e->getMessage();}
}
?><!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Import ZIP Full Router - MassKenshi V75.5</title><script src="https://cdn.tailwindcss.com"></script></head>
<body class="bg-slate-950 text-slate-200 min-h-screen p-5"><main class="max-w-6xl mx-auto space-y-5">
<div class="flex flex-wrap justify-between gap-3 border-b border-slate-800 pb-5"><div><div class="text-xs font-black tracking-widest text-emerald-400">MASSKENSHI V75.5</div><h1 class="text-2xl font-black text-white">Import ZIP Full Router</h1><p class="text-xs text-slate-400 mt-1">Upload chunked: ZIP besar dipecah otomatis agar tidak mentok batas upload hosting.</p></div><a href="javascript:history.back()" class="rounded-xl border border-slate-700 px-4 py-2 text-xs font-bold h-fit">← Kembali</a></div>
<?php if($err):?><div class="rounded-xl border border-red-800 bg-red-950/30 p-4 text-red-300 text-sm"><b>IMPORT GAGAL</b><br><?=h75($err)?><br><span class="text-xs">Seluruh transaksi database dibatalkan otomatis.</span></div><?php endif;?>
<?php if($res):?><div class="rounded-xl border border-emerald-800 bg-emerald-950/30 p-4 text-emerald-200"><div class="font-black text-lg">✓ IMPORT ZIP SELESAI</div></div><?php endif;?>

<div id="resultBox" class="hidden"></div>
<section class="rounded-2xl border border-emerald-900/60 bg-slate-900 p-5">
<form id="chunkForm" onsubmit="return false;">
<input type="hidden" id="csrfToken" value="<?=h75($_SESSION['csrf_token'])?>">
<label class="text-[10px] uppercase font-black text-slate-500">File ZIP Kontingen Lengkap</label>
<input type="file" id="zipFile" accept=".zip,application/zip" required class="mt-2 w-full rounded-xl border border-slate-700 bg-slate-950 p-3 text-sm">
<div class="mt-4 flex flex-wrap items-center gap-3"><button id="btnUpload" type="button" class="rounded-xl bg-emerald-700 hover:bg-emerald-600 px-6 py-3 text-sm font-black">📦 IMPORT & ROUTING OTOMATIS</button><span id="statusText" class="text-xs text-slate-400"></span></div>
<div id="progressWrap" class="hidden mt-4"><div class="h-3 overflow-hidden rounded-full bg-slate-800"><div id="progressBar" class="h-full bg-emerald-500" style="width:0%"></div></div><div id="progressLabel" class="mt-2 text-xs text-slate-400">0%</div></div>
</form>
<div class="mt-5 grid sm:grid-cols-2 lg:grid-cols-4 gap-2 text-[11px]"><div class="rounded-lg bg-slate-950 border border-slate-800 p-3"><b class="text-cyan-300">Peserta/Atlet</b><br>→ tabel atlet + foto</div><div class="rounded-lg bg-slate-950 border border-slate-800 p-3"><b class="text-sky-300">Official</b><br>→ manajer_official + foto</div><div class="rounded-lg bg-slate-950 border border-slate-800 p-3"><b class="text-violet-300">Pertandingan</b><br>→ master kelas + By Number/Name</div><div class="rounded-lg bg-slate-950 border border-slate-800 p-3"><b class="text-amber-300">Komposisi</b><br>→ waza_1 s.d. waza_6</div></div>
</section>
<section class="rounded-xl border border-slate-800 bg-slate-900/70 p-4 text-xs text-slate-400"><b class="text-white">Mode V75.5:</b> browser memecah ZIP menjadi potongan 512 KB, mengubahnya ke Base64, retry otomatis hingga 5 kali, dan dapat resume potongan yang sudah berhasil. Setelah lengkap, server menyatukan ZIP lalu menjalankan transaksi import. Mode ini lebih tahan terhadap batas hosting dan ModSecurity/WAF.</section>
</main>
<script>
(function(){
 const btn=document.getElementById('btnUpload'), input=document.getElementById('zipFile'), token=document.getElementById('csrfToken').value;
 const wrap=document.getElementById('progressWrap'), bar=document.getElementById('progressBar'), label=document.getElementById('progressLabel'), status=document.getElementById('statusText'), box=document.getElementById('resultBox');
 const chunkSize=512*1024; // V75.5: 512 KB, dikirim Base64 agar lebih tahan WAF/ModSecurity.
 function esc(s){return String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[c]));}
 function show(type,html){box.className='rounded-xl border p-4 text-sm '+(type==='ok'?'border-emerald-800 bg-emerald-950/30 text-emerald-200':'border-red-800 bg-red-950/30 text-red-300');box.innerHTML=html;box.classList.remove('hidden');}
 function sleep(ms){return new Promise(r=>setTimeout(r,ms));}
 function abToBase64(buf){
   const bytes=new Uint8Array(buf); let out=''; const step=0x8000;
   for(let i=0;i<bytes.length;i+=step) out+=String.fromCharCode.apply(null,bytes.subarray(i,Math.min(i+step,bytes.length)));
   return btoa(out);
 }
 async function post(fd,tries=1){
   let last='';
   for(let attempt=1;attempt<=tries;attempt++){
     try{
       const r=await fetch(location.href,{method:'POST',body:fd,credentials:'same-origin',headers:{'X-Requested-With':'XMLHttpRequest'},cache:'no-store'});
       const raw=await r.text(); let j=null;
       try{j=JSON.parse(raw);}catch(e){throw new Error('HTTP '+r.status+' · respons bukan JSON: '+raw.slice(0,350).replace(/\s+/g,' '));}
       if(!r.ok||!j.ok)throw new Error(j.message||('HTTP '+r.status));
       return j;
     }catch(e){last=e.message||String(e); if(attempt<tries)await sleep(700*attempt);}
   }
   throw new Error(last||'Request gagal.');
 }
 async function fileFingerprint(file){return [file.name,file.size,file.lastModified].join('|').replace(/[^a-zA-Z0-9_.|-]/g,'_');}
 btn.addEventListener('click',async()=>{
   const file=input.files&&input.files[0]; if(!file){show('err','Pilih file ZIP terlebih dahulu.');return;}
   if(!/\.zip$/i.test(file.name)){show('err','File harus berformat .zip');return;}
   if(!confirm('Import ZIP dan masukkan/update data otomatis ke modul MassKenshi? Data existing tidak diduplikasi.'))return;
   btn.disabled=true; input.disabled=true; wrap.classList.remove('hidden'); box.classList.add('hidden');
   const total=Math.ceil(file.size/chunkSize); const fp=await fileFingerprint(file); const key='mk75_upload_'+fp;
   let uploadId=localStorage.getItem(key);
   if(!uploadId){uploadId='u'+Date.now().toString(36)+'_'+Math.random().toString(36).slice(2,14);localStorage.setItem(key,uploadId);}
   try{
     // Tanyakan potongan yang sudah ada di server agar retry bisa melanjutkan, bukan mulai dari nol.
     let fdStatus=new FormData();fdStatus.append('ajax_action','status');fdStatus.append('csrf_token',token);fdStatus.append('upload_id',uploadId);fdStatus.append('chunk_total',String(total));
     let received=new Set();
     try{const st=await post(fdStatus,2);(st.received||[]).forEach(i=>received.add(Number(i)));}catch(e){received=new Set();}
     for(let i=0;i<total;i++){
       if(received.has(i)){
         const pct=Math.round(((i+1)/total)*90);bar.style.width=pct+'%';label.textContent=pct+'% · '+(i+1)+'/'+total+' potongan (resume)';continue;
       }
       status.textContent='Mengunggah potongan '+(i+1)+' / '+total+'…';
       const blob=file.slice(i*chunkSize,Math.min(file.size,(i+1)*chunkSize));
       const b64=abToBase64(await blob.arrayBuffer());
       const fd=new FormData();fd.append('ajax_action','chunk');fd.append('csrf_token',token);fd.append('upload_id',uploadId);fd.append('chunk_index',String(i));fd.append('chunk_total',String(total));fd.append('file_name',file.name);fd.append('chunk_b64',b64);
       await post(fd,5);
       const pct=Math.round(((i+1)/total)*90);bar.style.width=pct+'%';label.textContent=pct+'% · '+(i+1)+'/'+total+' potongan';
     }
     status.textContent='Menyatukan ZIP dan memasukkan/update data ke MassKenshi…';bar.style.width='95%';label.textContent='95% · memproses database';
     const fd=new FormData();fd.append('ajax_action','finalize');fd.append('csrf_token',token);fd.append('upload_id',uploadId);fd.append('chunk_total',String(total));fd.append('file_name',file.name);
     const j=await post(fd,2);bar.style.width='100%';label.textContent='100% · selesai';status.textContent='Import selesai.';localStorage.removeItem(key);
     const r=j.result||{};show('ok','<div class="font-black text-lg">✓ IMPORT ZIP SELESAI</div><div class="mt-3 grid grid-cols-2 md:grid-cols-4 gap-2 text-xs">'+
       '<div>Kontingen baru: <b>'+esc(r.kontingen_baru||0)+'</b></div><div>Kontingen diperbarui/ditemukan: <b>'+esc(r.kontingen_existing||0)+'</b></div><div>Atlet baru: <b>'+esc(r.atlet_baru||0)+'</b></div><div>Atlet diperbarui: <b>'+esc(r.atlet_existing||0)+'</b></div><div>Official baru: <b>'+esc(r.official_baru||0)+'</b></div><div>Official diperbarui: <b>'+esc(r.official_existing||0)+'</b></div><div>Kelas baru: <b>'+esc(r.kelas_baru||0)+'</b></div><div>Kelas ditemukan: <b>'+esc(r.kelas_existing||0)+'</b></div><div>By Number baru: <b>'+esc(r.by_number_baru||0)+'</b></div><div>By Number update: <b>'+esc(r.by_number_update||0)+'</b></div><div>By Name baru: <b>'+esc(r.by_name_baru||0)+'</b></div><div>By Name update: <b>'+esc(r.by_name_update||0)+'</b></div><div>Pendaftaran baru: <b>'+esc(r.pendaftaran_baru||0)+'</b></div><div>Pendaftaran existing: <b>'+esc(r.pendaftaran_existing||0)+'</b></div><div>Foto atlet: <b>'+esc(r.foto_atlet||0)+'</b></div><div>Foto official: <b>'+esc(r.foto_official||0)+'</b></div></div>'+(r.warning&&r.warning.length?'<div class="mt-3 text-amber-300">Peringatan: '+esc(r.warning.slice(0,10).join(' | '))+'</div>':''));
   }catch(e){status.textContent='Import terhenti — dapat dilanjutkan.';show('err','<b>IMPORT TERHENTI</b><br>'+esc(e.message)+'<br><span class="text-xs">Potongan yang sudah berhasil tetap disimpan sementara. Klik tombol import lagi dengan file ZIP yang sama untuk melanjutkan.</span>');}
   finally{btn.disabled=false;input.disabled=false;}
 });
})();
</script></body></html>
