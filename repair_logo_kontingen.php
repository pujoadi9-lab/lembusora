<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/config.php';

if (empty($_SESSION['admin_logged_in'])) {
    header('Location: login_admin.php');
    exit;
}
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function mk758_h($v){ return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function mk758_json($data, $status=200){
    http_response_code($status);
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    echo json_encode($data, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    exit;
}
function mk758_csrf_ok(){
    $tok=(string)($_POST['csrf_token']??'');
    return $tok!=='' && !empty($_SESSION['csrf_token']) && hash_equals((string)$_SESSION['csrf_token'],$tok);
}
function mk758_upload_dir($uploadId){
    if(!preg_match('/^[a-zA-Z0-9_-]{12,80}$/',$uploadId)) throw new RuntimeException('ID upload tidak valid.');
    $base=__DIR__.DIRECTORY_SEPARATOR.'uploads'.DIRECTORY_SEPARATOR.'tmp_logo_repair';
    if(!is_dir($base) && !@mkdir($base,0775,true) && !is_dir($base)) throw new RuntimeException('Folder uploads/tmp_logo_repair tidak dapat dibuat.');
    $dir=$base.DIRECTORY_SEPARATOR.$uploadId;
    if(!is_dir($dir) && !@mkdir($dir,0775,true) && !is_dir($dir)) throw new RuntimeException('Folder sementara upload tidak dapat dibuat.');
    return $dir;
}
function mk758_cleanup($dir){
    if(!$dir || !is_dir($dir)) return;
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach($it as $f){ $f->isDir()?@rmdir($f->getPathname()):@unlink($f->getPathname()); }
    @rmdir($dir);
}
function mk758_norm($s){
    $s=mb_strtolower(trim((string)$s),'UTF-8');
    $s=str_replace(['&','+'],[' dan ',' dan '],$s);
    $s=preg_replace('/\b(univ)\b/u','universitas',$s);
    $s=preg_replace('/[^\p{L}\p{N}]+/u','',$s);
    return $s;
}
function mk758_filename_to_name($filename){
    $base=pathinfo((string)$filename,PATHINFO_FILENAME);
    $base=preg_replace('/^\d{1,5}[\s_-]+/u','',$base);
    $base=str_replace(['_','-'], ' ', $base);
    $base=preg_replace('/\s+/u',' ',trim($base));
    return $base;
}
function mk758_safe_extract_logo_zip($zipPath,$target){
    if(!class_exists('ZipArchive')) throw new RuntimeException('Ekstensi ZIP PHP tidak tersedia.');
    $zip=new ZipArchive();
    if($zip->open($zipPath)!==true) throw new RuntimeException('ZIP tidak dapat dibuka.');
    if(!is_dir($target) && !@mkdir($target,0700,true) && !is_dir($target)) { $zip->close(); throw new RuntimeException('Folder ekstrak sementara gagal dibuat.'); }
    $count=0;
    for($i=0;$i<$zip->numFiles;$i++){
        $name=$zip->getNameIndex($i);
        if(!is_string($name)||$name==='') continue;
        $name=str_replace('\\','/',$name);
        if(strpos($name,'../')!==false || str_starts_with($name,'/')) continue;
        if(str_ends_with($name,'/')) continue;
        $ext=strtolower(pathinfo($name,PATHINFO_EXTENSION));
        if(!in_array($ext,['png','jpg','jpeg','webp'],true)) continue;
        $stream=$zip->getStream($zip->getNameIndex($i));
        if(!$stream) continue;
        $dest=$target.DIRECTORY_SEPARATOR.basename($name);
        $out=@fopen($dest,'wb');
        if(!$out){ fclose($stream); continue; }
        stream_copy_to_stream($stream,$out);
        fclose($stream); fclose($out);
        if(is_file($dest) && filesize($dest)>0) $count++;
    }
    $zip->close();
    if($count===0) throw new RuntimeException('ZIP tidak berisi file logo PNG/JPG/JPEG/WEBP.');
    return $count;
}
function mk758_install_logos(PDO $pdo,$zipPath){
    $col=$pdo->query("SHOW COLUMNS FROM kontingen LIKE 'logo_kontingen'")->fetch(PDO::FETCH_ASSOC);
    if(!$col) throw new RuntimeException('Kolom kontingen.logo_kontingen tidak ditemukan.');

    $tmp=sys_get_temp_dir().DIRECTORY_SEPARATOR.'mk758_logo_'.bin2hex(random_bytes(6));
    if(!@mkdir($tmp,0700,true) && !is_dir($tmp)) throw new RuntimeException('Folder sementara gagal dibuat.');
    try{
        $extracted=mk758_safe_extract_logo_zip($zipPath,$tmp);
        $files=[];
        foreach(scandir($tmp)?:[] as $f){
            if($f==='.'||$f==='..') continue;
            $p=$tmp.DIRECTORY_SEPARATOR.$f;
            if(!is_file($p)) continue;
            $ext=strtolower(pathinfo($f,PATHINFO_EXTENSION));
            if(!in_array($ext,['png','jpg','jpeg','webp'],true)) continue;
            $name=mk758_filename_to_name($f);
            $files[]=['file'=>$f,'path'=>$p,'name'=>$name,'norm'=>mk758_norm($name)];
        }

        $rows=$pdo->query("SELECT id,nama_kontingen,logo_kontingen FROM kontingen ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC)?:[];
        $byNorm=[];
        foreach($rows as $r){
            $n=mk758_norm($r['nama_kontingen']??'');
            if($n!=='') $byNorm[$n][]=$r;
        }

        $destDir=__DIR__.DIRECTORY_SEPARATOR.'uploads'.DIRECTORY_SEPARATOR.'logo_kontingen';
        if(!is_dir($destDir) && !@mkdir($destDir,0775,true) && !is_dir($destDir)) throw new RuntimeException('Folder uploads/logo_kontingen tidak dapat dibuat.');

        $matched=0; $unmatched=[]; $ambiguous=[]; $copied=[];
        $pdo->beginTransaction();
        try{
            $up=$pdo->prepare("UPDATE kontingen SET logo_kontingen=? WHERE id=?");
            foreach($files as $lf){
                $cands=$byNorm[$lf['norm']]??[];
                if(count($cands)!==1){
                    if(count($cands)>1) $ambiguous[]=$lf['file']; else $unmatched[]=$lf['file'];
                    continue;
                }
                $r=$cands[0];
                $id=(int)$r['id'];
                $ext=strtolower(pathinfo($lf['file'],PATHINFO_EXTENSION));
                $safeBase='kontingen_'.$id.'.'.$ext;
                $dest=$destDir.DIRECTORY_SEPARATOR.$safeBase;
                if(!@copy($lf['path'],$dest)) throw new RuntimeException('Gagal menyalin logo untuk '.$r['nama_kontingen']);
                @chmod($dest,0644);
                $dbPath='uploads/logo_kontingen/'.$safeBase;
                $up->execute([$dbPath,$id]);
                $matched++;
                $copied[]=['kontingen'=>$r['nama_kontingen'],'file'=>$lf['file'],'path'=>$dbPath];
            }
            $pdo->commit();
        }catch(Throwable $e){
            if($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
        return ['extracted'=>$extracted,'matched'=>$matched,'unmatched'=>$unmatched,'ambiguous'=>$ambiguous,'copied'=>$copied];
    } finally {
        mk758_cleanup($tmp);
    }
}

if($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['ajax_action'])){
    try{
        if(!mk758_csrf_ok()) throw new RuntimeException('Sesi/token berubah. Muat ulang halaman repair lalu coba lagi.');
        $action=(string)$_POST['ajax_action'];
        $uploadId=(string)($_POST['upload_id']??'');
        $dir=mk758_upload_dir($uploadId);

        if($action==='status'){
            $total=(int)($_POST['chunk_total']??0);
            if($total<1||$total>10000) throw new RuntimeException('Jumlah potongan tidak valid.');
            $received=[];
            for($i=0;$i<$total;$i++){
                $part=$dir.DIRECTORY_SEPARATOR.sprintf('part_%06d',$i);
                if(is_file($part)&&filesize($part)>0) $received[]=$i;
            }
            mk758_json(['ok'=>true,'received'=>$received]);
        }
        if($action==='chunk'){
            $idx=(int)($_POST['chunk_index']??-1); $total=(int)($_POST['chunk_total']??0);
            if($idx<0||$total<1||$idx>=$total||$total>10000) throw new RuntimeException('Nomor potongan tidak valid.');
            $b64=(string)($_POST['chunk_b64']??'');
            $bin=base64_decode($b64,true);
            if($bin===false||$bin==='') throw new RuntimeException('Potongan upload tidak valid.');
            if(strlen($bin)>2*1024*1024) throw new RuntimeException('Potongan upload terlalu besar.');
            $part=$dir.DIRECTORY_SEPARATOR.sprintf('part_%06d',$idx);
            if(file_put_contents($part,$bin,LOCK_EX)===false) throw new RuntimeException('Gagal menyimpan potongan '.($idx+1).'.');
            mk758_json(['ok'=>true,'index'=>$idx]);
        }
        if($action==='finalize'){
            $total=(int)($_POST['chunk_total']??0);
            $name=(string)($_POST['file_name']??'logo.zip');
            if($total<1||$total>10000) throw new RuntimeException('Jumlah potongan tidak valid.');
            if(strtolower(pathinfo($name,PATHINFO_EXTENSION))!=='zip') throw new RuntimeException('File harus ZIP.');
            $assembled=$dir.DIRECTORY_SEPARATOR.'logo_assembled.zip';
            $out=@fopen($assembled,'wb');
            if(!$out) throw new RuntimeException('Gagal membuat ZIP gabungan.');
            for($i=0;$i<$total;$i++){
                $part=$dir.DIRECTORY_SEPARATOR.sprintf('part_%06d',$i);
                if(!is_file($part)){ fclose($out); throw new RuntimeException('Potongan ke-'.($i+1).' belum lengkap.'); }
                $in=@fopen($part,'rb');
                if(!$in){ fclose($out); throw new RuntimeException('Potongan ke-'.($i+1).' tidak dapat dibaca.'); }
                stream_copy_to_stream($in,$out); fclose($in);
            }
            fclose($out);
            if(!is_file($assembled)||filesize($assembled)<100) throw new RuntimeException('ZIP gabungan tidak valid.');
            $result=mk758_install_logos($pdo,$assembled);
            mk758_cleanup($dir);
            mk758_json(['ok'=>true,'result'=>$result]);
        }
        throw new RuntimeException('Aksi tidak dikenal.');
    }catch(Throwable $e){ mk758_json(['ok'=>false,'message'=>$e->getMessage()],422); }
}
?><!doctype html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Repair Logo Kontingen V75.8</title>
<style>
body{font-family:Arial,sans-serif;background:#0f172a;color:#e2e8f0;padding:28px}.box{max-width:900px;margin:auto;background:#111827;border:1px solid #334155;border-radius:18px;padding:24px}.ok{background:#052e16;border:1px solid #166534;padding:14px;border-radius:12px}.err{background:#450a0a;border:1px solid #991b1b;padding:14px;border-radius:12px}input,button{padding:12px;margin-top:10px}button{background:#059669;color:white;border:0;border-radius:10px;font-weight:800;cursor:pointer}.note{color:#94a3b8;font-size:13px;line-height:1.55}.bar{height:12px;background:#1e293b;border-radius:999px;overflow:hidden;margin-top:14px}.fill{height:100%;width:0;background:#10b981}.small{font-size:12px;color:#94a3b8;margin-top:8px}.hidden{display:none}.list{max-height:200px;overflow:auto;font-size:12px;margin-top:10px}
</style></head><body><div class="box">
<h2>Repair Logo Kontingen V75.8 — Logo ZIP Only</h2>
<p class="note">Upload <b>logo.zip</b> saja. Tool membaca nama file logo, mencocokkan ke <b>kontingen.nama_kontingen</b>, menyalin file ke <b>uploads/logo_kontingen/</b>, lalu hanya meng-update <b>kontingen.logo_kontingen</b>. Tidak menyentuh atlet, kelas, rundown, nilai, hasil pertandingan, atau status DONE.</p>
<div id="msg" class="hidden"></div>
<input type="file" id="zipFile" accept=".zip,application/zip"><br>
<button type="button" id="btn">PERBAIKI LOGO KONTINGEN SAJA</button>
<div id="progress" class="hidden"><div class="bar"><div class="fill" id="fill"></div></div><div class="small" id="status"></div></div>
<input type="hidden" id="csrf" value="<?=mk758_h($_SESSION['csrf_token'])?>">
</div>
<script>
(function(){
const btn=document.getElementById('btn'), input=document.getElementById('zipFile'), csrf=document.getElementById('csrf').value;
const progress=document.getElementById('progress'), fill=document.getElementById('fill'), status=document.getElementById('status'), msg=document.getElementById('msg');
const chunkSize=512*1024;
function esc(s){return String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[c]));}
function show(ok,html){msg.className=(ok?'ok':'err');msg.innerHTML=html;msg.classList.remove('hidden');}
function b64(buf){const bytes=new Uint8Array(buf);let out='';const step=0x8000;for(let i=0;i<bytes.length;i+=step)out+=String.fromCharCode.apply(null,bytes.subarray(i,Math.min(i+step,bytes.length)));return btoa(out);}
async function post(fd){const r=await fetch(location.href,{method:'POST',body:fd,credentials:'same-origin',cache:'no-store',headers:{'X-Requested-With':'XMLHttpRequest'}});const raw=await r.text();let j;try{j=JSON.parse(raw)}catch(e){throw new Error('Respons server bukan JSON: '+raw.slice(0,250))}if(!r.ok||!j.ok)throw new Error(j.message||('HTTP '+r.status));return j;}
btn.addEventListener('click',async()=>{
 const file=input.files&&input.files[0]; if(!file){show(false,'Pilih logo.zip terlebih dahulu.');return;} if(!/\.zip$/i.test(file.name)){show(false,'File harus ZIP.');return;}
 btn.disabled=true;input.disabled=true;progress.classList.remove('hidden');msg.classList.add('hidden');
 const total=Math.ceil(file.size/chunkSize); const uploadId='lr'+Date.now().toString(36)+'_'+Math.random().toString(36).slice(2,14);
 try{
  for(let i=0;i<total;i++){
   status.textContent='Upload potongan '+(i+1)+' / '+total;
   const blob=file.slice(i*chunkSize,Math.min(file.size,(i+1)*chunkSize));
   const fd=new FormData();fd.append('ajax_action','chunk');fd.append('csrf_token',csrf);fd.append('upload_id',uploadId);fd.append('chunk_index',String(i));fd.append('chunk_total',String(total));fd.append('chunk_b64',b64(await blob.arrayBuffer()));
   await post(fd); const pct=Math.round(((i+1)/total)*90);fill.style.width=pct+'%';
  }
  status.textContent='Memasang logo ke data kontingen…';fill.style.width='95%';
  const fd=new FormData();fd.append('ajax_action','finalize');fd.append('csrf_token',csrf);fd.append('upload_id',uploadId);fd.append('chunk_total',String(total));fd.append('file_name',file.name);
  const j=await post(fd);fill.style.width='100%';status.textContent='Selesai.';
  const r=j.result||{}; let detail='';
  if((r.unmatched||[]).length) detail+='<div class="list"><b>Belum cocok:</b><br>'+r.unmatched.map(esc).join('<br>')+'</div>';
  show(true,'<b>Repair selesai.</b><br>Logo di ZIP: '+esc(r.extracted||0)+'<br>Logo berhasil dipasang: <b>'+esc(r.matched||0)+'</b><br>Belum cocok: '+esc((r.unmatched||[]).length)+'<br>Ambigu: '+esc((r.ambiguous||[]).length)+detail);
 }catch(e){show(false,'<b>Gagal:</b> '+esc(e.message));status.textContent='Terhenti.';}finally{btn.disabled=false;input.disabled=false;}
});
})();
</script></body></html>
