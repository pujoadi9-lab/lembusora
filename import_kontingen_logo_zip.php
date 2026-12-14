<?php
/**
 * MASSKENSHI KONTINGEN LOGO V2 - MATCH NAMA AUTHORITATIVE
 * MASSKENSHI_SAFEZIP_FIX1_CHUNK
 * Import Kontingen + Logo ZIP - chunk upload aman terhadap post_max_size kecil.
 * - Non-destruktif: PIN/logo lama tidak ditimpa.
 * - Preview sebelum commit.
 * - Upload ZIP dipecah browser menjadi chunk kecil (256 KB).
 */
require_once __DIR__ . '/auth_check.php';
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/config.php';
if (empty($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) { header('Location: login_admin.php'); exit; }
if (empty($_SESSION['mk_zip_csrf'])) $_SESSION['mk_zip_csrf'] = bin2hex(random_bytes(32));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function compactName($s) { return trim(preg_replace('/\s+/u', ' ', (string)$s)); }
function matchKey($s) { return mb_strtolower(compactName($s), 'UTF-8'); }

/**
 * V2: kunci pencocokan kontingen yang lebih toleran.
 * Mengabaikan kapital, spasi, titik, koma, strip, slash, kurung, apostrof,
 * dan karakter non-huruf/angka lain. Nama asli di DB TIDAK diubah.
 */
function canonicalTeamKey($s) {
    $v = mb_strtolower(compactName($s), 'UTF-8');
    $v = preg_replace('/[^\p{L}\p{N}]+/u', '', $v);
    return $v;
}

function existingTeams($pdo) {
    $list = [];
    $rows = $pdo->query('SELECT id,nama_kontingen,logo_kontingen FROM kontingen')->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as $r) {
        $exact = matchKey($r['nama_kontingen']);
        $canon = canonicalTeamKey($r['nama_kontingen']);
        $list['exact'][$exact] = $r;
        if ($canon !== '' && !isset($list['canon'][$canon])) {
            $list['canon'][$canon] = $r;
        }
    }
    return $list;
}

function findExistingTeamFromMap(array $map, string $team): ?array {
    $exact = matchKey($team);
    if (isset($map['exact'][$exact])) return $map['exact'][$exact];

    $canon = canonicalTeamKey($team);
    if ($canon !== '' && isset($map['canon'][$canon])) return $map['canon'][$canon];

    return null;
}
function iniBytesSafe($value) {
    $v = trim((string)$value); if ($v === '') return 0;
    $last = strtolower(substr($v,-1)); $n = (float)$v;
    if ($last === 'g') $n *= 1024*1024*1024;
    elseif ($last === 'm') $n *= 1024*1024;
    elseif ($last === 'k') $n *= 1024;
    return (int)$n;
}
function extForImage($bytes) {
    $m = (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
    return ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'][$m] ?? null;
}
function getImportRows($path) {
    if (!class_exists('ZipArchive')) throw new RuntimeException('Ekstensi PHP ZipArchive belum aktif di server.');
    $zip = new ZipArchive();
    if ($zip->open($path) !== true) throw new RuntimeException('ZIP tidak dapat dibaca.');
    try {
        if ($zip->numFiles > 250) throw new RuntimeException('Terlalu banyak file dalam ZIP (maksimal 250).');
        $csvIndex = $zip->locateName('Data_Kontingen.csv', ZipArchive::FL_NOCASE);
        if ($csvIndex === false) throw new RuntimeException('Data_Kontingen.csv tidak ditemukan pada akar ZIP.');
        $info = $zip->statIndex($csvIndex);
        if (($info['size'] ?? 0) > 1024*1024) throw new RuntimeException('CSV terlalu besar.');
        $raw = $zip->getFromIndex($csvIndex);
        if ($raw === false) throw new RuntimeException('Gagal membaca CSV.');
        $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw);
        $f = fopen('php://temp', 'w+'); fwrite($f, $raw); rewind($f);
        $headers = fgetcsv($f);
        if (!$headers) throw new RuntimeException('CSV kosong.');
        $headers = array_map('trim', $headers);
        foreach (['Team / Contingent','Official / Manager','Logo'] as $required) {
            if (!in_array($required, $headers, true)) throw new RuntimeException('Kolom wajib tidak ada: '.$required);
        }
        $indices = array_flip($headers);
        $rows = []; $keys = []; $count = 0; $totalBytes = 0;
        while (($fields = fgetcsv($f)) !== false) {
            if (count($fields) === 1 && trim($fields[0]) === '') continue;
            if (++$count > 200) throw new RuntimeException('Maksimal 200 kontingen per ZIP.');
            $team = compactName($fields[$indices['Team / Contingent']] ?? '');
            $official = compactName($fields[$indices['Official / Manager']] ?? '');
            $logo = trim($fields[$indices['Logo']] ?? '');
            if ($team === '' || mb_strlen($team) > 255) throw new RuntimeException('Nama kontingen kosong/terlalu panjang di baris '.($count+1));
            if (mb_strlen($official) > 255) throw new RuntimeException('Nama official terlalu panjang di baris '.($count+1));
            $key = canonicalTeamKey($team);
            if ($key === '') throw new RuntimeException('Nama kontingen tidak valid di baris '.($count+1));
            if (isset($keys[$key])) throw new RuntimeException('Kontingen duplikat/variasi nama ganda dalam CSV: '.$team);
            $keys[$key] = true;
            if ($logo !== '') {
                if (!preg_match('~^logo/[a-zA-Z0-9_.-]+\.(png|jpg|jpeg|webp)$~i', $logo) || str_contains($logo, '..')) throw new RuntimeException('Lokasi logo tidak valid: '.$team);
                $idx = $zip->locateName($logo);
                if ($idx === false) throw new RuntimeException('File logo tidak ditemukan: '.$logo);
                $entry = $zip->statIndex($idx);
                if (($entry['size'] ?? 0) > 3*1024*1024 || ($entry['size'] ?? 0) < 16) throw new RuntimeException('Ukuran logo tidak valid: '.$team);
                $totalBytes += $entry['size'];
                if ($totalBytes > 60*1024*1024) throw new RuntimeException('Total gambar terlalu besar.');
                $bytes = $zip->getFromIndex($idx);
                if ($bytes === false || !extForImage($bytes) || !@getimagesizefromstring($bytes)) throw new RuntimeException('Logo bukan gambar PNG/JPEG/WebP valid: '.$team);
            }
            $rows[] = ['team'=>$team,'official'=>$official,'logo'=>$logo];
        }
        fclose($f);
        if (!$rows) throw new RuntimeException('Tidak ada kontingen di CSV.');
        return $rows;
    } finally { $zip->close(); }
}
function pinNew($pdo) {
    $q = $pdo->prepare('SELECT COUNT(*) FROM kontingen WHERE pin_akses = ?');
    for ($i=0;$i<40;$i++) { $pin='KMP'.random_int(100000,999999); $q->execute([$pin]); if (!(int)$q->fetchColumn()) return $pin; }
    throw new RuntimeException('Gagal membuat PIN yang unik.');
}
function csrfOk() {
    $a=(string)($_SESSION['mk_zip_csrf']??''); $b=(string)($_POST['csrf_token']??'');
    return $a!=='' && $b!=='' && hash_equals($a,$b);
}
function jsonOut($data, $status=200) {
    http_response_code($status); header('Content-Type: application/json; charset=UTF-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES); exit;
}
function cleanupChunkState() {
    $c=$_SESSION['mk_zip_chunk']??null;
    if (is_array($c) && !empty($c['path']) && is_file($c['path'])) @unlink($c['path']);
    unset($_SESSION['mk_zip_chunk']);
}

// AJAX chunk upload. Setiap request kecil sehingga tidak bergantung pada upload ZIP 30 MB satu POST.
if ($_SERVER['REQUEST_METHOD']==='POST' && in_array((string)($_POST['action']??''), ['chunk_start','chunk_piece','chunk_finish'], true)) {
    try {
        if (!csrfOk()) throw new RuntimeException('Token keamanan tidak valid. Muat ulang halaman.');
        $act=(string)$_POST['action'];
        if ($act==='chunk_start') {
            cleanupChunkState();
            $name=basename((string)($_POST['file_name']??'upload.zip'));
            $size=(int)($_POST['file_size']??0); $total=(int)($_POST['total_chunks']??0);
            if ($size<1 || $size>30*1024*1024) throw new RuntimeException('ZIP maksimal 30 MB.');
            if ($total<1 || $total>256) throw new RuntimeException('Jumlah potongan upload tidak valid.');
            if (!preg_match('/\.zip$/i',$name)) throw new RuntimeException('File harus berformat ZIP.');
            $path=tempnam(sys_get_temp_dir(),'mkzip_chunk_');
            if (!$path) throw new RuntimeException('Gagal membuat file upload sementara.');
            @chmod($path,0600);
            $id=bin2hex(random_bytes(16));
            $_SESSION['mk_zip_chunk']=['id'=>$id,'path'=>$path,'name'=>$name,'size'=>$size,'total'=>$total,'next'=>0,'written'=>0,'time'=>time()];
            jsonOut(['ok'=>true,'upload_id'=>$id]);
        }
        $c=$_SESSION['mk_zip_chunk']??null;
        $id=(string)($_POST['upload_id']??'');
        if (!is_array($c) || $id==='' || !hash_equals((string)$c['id'],$id) || time()-(int)$c['time']>1800) throw new RuntimeException('Sesi upload chunk tidak berlaku. Mulai ulang upload.');
        if ($act==='chunk_piece') {
            $idx=(int)($_POST['chunk_index']??-1);
            if ($idx!==(int)$c['next']) throw new RuntimeException('Urutan potongan upload tidak sesuai.');
            if (!isset($_FILES['chunk']) || ($_FILES['chunk']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK || !is_uploaded_file($_FILES['chunk']['tmp_name'])) throw new RuntimeException('Potongan file gagal diterima server.');
            $partSize=(int)($_FILES['chunk']['size']??0);
            if ($partSize<1 || $partSize>384*1024) throw new RuntimeException('Ukuran potongan upload tidak valid.');
            $bytes=file_get_contents($_FILES['chunk']['tmp_name']);
            if ($bytes===false || strlen($bytes)!==$partSize) throw new RuntimeException('Potongan file tidak dapat dibaca.');
            if ((int)$c['written']+$partSize>30*1024*1024) throw new RuntimeException('ZIP melebihi 30 MB.');
            if (file_put_contents($c['path'],$bytes,FILE_APPEND|LOCK_EX)!==$partSize) throw new RuntimeException('Gagal menulis potongan file.');
            $c['next']++; $c['written']+=$partSize; $c['time']=time(); $_SESSION['mk_zip_chunk']=$c;
            jsonOut(['ok'=>true,'next'=>$c['next'],'written'=>$c['written']]);
        }
        if ($act==='chunk_finish') {
            if ((int)$c['next']!==(int)$c['total']) throw new RuntimeException('Upload belum lengkap.');
            if ((int)$c['written']!==(int)$c['size']) throw new RuntimeException('Ukuran hasil upload tidak sesuai.');
            $rowsTest=getImportRows($c['path']);
            $old=$_SESSION['mk_zip_import']??null;
            if (is_array($old) && !empty($old['path']) && is_file($old['path']) && $old['path']!==$c['path']) @unlink($old['path']);
            $_SESSION['mk_zip_import']=['path'=>$c['path'],'time'=>time(),'token'=>bin2hex(random_bytes(16))];
            unset($_SESSION['mk_zip_chunk']);
            jsonOut(['ok'=>true,'rows'=>count($rowsTest),'redirect'=>'import_kontingen_logo_zip.php']);
        }
    } catch (Throwable $e) { jsonOut(['ok'=>false,'message'=>$e->getMessage()],400); }
}

$error=''; $message=''; $rows=[]; $stage=$_SESSION['mk_zip_import']??null; $action=(string)($_POST['action']??'');
if ($_SERVER['REQUEST_METHOD']==='POST') {
    try {
        // Bila POST melebihi post_max_size, PHP mengosongkan $_POST dan $_FILES. Beri pesan yang benar.
        $contentLength=(int)($_SERVER['CONTENT_LENGTH']??0); $postMax=iniBytesSafe(ini_get('post_max_size'));
        if ($action==='' && $contentLength>0 && $postMax>0 && $contentLength>$postMax) throw new RuntimeException('Ukuran POST melebihi batas server post_max_size ('.ini_get('post_max_size').'). Gunakan upload chunk otomatis pada halaman ini.');
        if (!csrfOk()) throw new RuntimeException('Token keamanan tidak valid. Muat ulang halaman.');
        if ($action==='preview') {
            if (!isset($_FILES['zipfile']) || ($_FILES['zipfile']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK) throw new RuntimeException('Upload ZIP gagal. Gunakan upload chunk otomatis atau periksa batas upload server.');
            if ((int)$_FILES['zipfile']['size']>30*1024*1024) throw new RuntimeException('ZIP maksimal 30 MB.');
            $rows=getImportRows($_FILES['zipfile']['tmp_name']);
            if ($stage && is_file($stage['path']??'')) @unlink($stage['path']);
            $path=tempnam(sys_get_temp_dir(),'mkcont_');
            if (!$path || !move_uploaded_file($_FILES['zipfile']['tmp_name'],$path)) throw new RuntimeException('Gagal menyimpan ZIP sementara.');
            @chmod($path,0600); $stage=['path'=>$path,'time'=>time(),'token'=>bin2hex(random_bytes(16))]; $_SESSION['mk_zip_import']=$stage;
        } elseif ($action==='commit') {
            if (!$stage || !is_file($stage['path']) || time()-(int)$stage['time']>1800 || !hash_equals((string)$stage['token'],(string)($_POST['stage_token']??''))) throw new RuntimeException('Sesi preview sudah tidak berlaku. Unggah ulang ZIP.');
            $rows=getImportRows($stage['path']); $map=existingTeams($pdo);
            $zip=new ZipArchive(); if ($zip->open($stage['path'])!==true) throw new RuntimeException('ZIP gagal dibuka kembali.');
            $uploadDir=__DIR__.'/uploads/logo_kontingen'; if (!is_dir($uploadDir) && !mkdir($uploadDir,0755,true)) throw new RuntimeException('Folder uploads/logo_kontingen tidak dapat dibuat.');
            $saved=[]; $new=0; $updated=0; $officialAdded=0; $skipped=0;
            try {
                $pdo->beginTransaction();
                $insertTeam=$pdo->prepare('INSERT INTO kontingen (nama_kontingen,pin_akses,logo_kontingen) VALUES (?,?,?)');
                $updateLogo=$pdo->prepare("UPDATE kontingen SET logo_kontingen=? WHERE id=? AND (logo_kontingen IS NULL OR logo_kontingen = '')");
                $insertOfficial=$pdo->prepare('INSERT INTO manajer_official (kontingen_id,nama,jabatan) VALUES (?,?,?)');
                $findOfficial=$pdo->prepare('SELECT nama FROM manajer_official WHERE kontingen_id=?');
                foreach ($rows as $r) {
                    $old=findExistingTeamFromMap($map,$r['team']);
                    $id=$old?(int)$old['id']:null;
                    $hasLogo=$old&&!empty($old['logo_kontingen']);
                    $filePath='';
                    if (!$hasLogo && $r['logo']!=='') {
                        $bytes=$zip->getFromName($r['logo']); $ext=$bytes!==false?extForImage($bytes):null;
                        if (!$ext || !@getimagesizefromstring($bytes)) throw new RuntimeException('File logo tidak valid: '.$r['team']);
                        $filePath='uploads/logo_kontingen/kl_'.bin2hex(random_bytes(12)).'.'.$ext; $absolute=__DIR__.'/'.$filePath;
                        if (file_put_contents($absolute,$bytes,LOCK_EX)!==strlen($bytes)) throw new RuntimeException('Gagal menyimpan logo.'); $saved[]=$absolute;
                    }
                    if (!$old) { $insertTeam->execute([$r['team'],pinNew($pdo),$filePath]); $id=(int)$pdo->lastInsertId(); $new++;
                        $newRow=['id'=>$id,'nama_kontingen'=>$r['team'],'logo_kontingen'=>$filePath];
                        $map['exact'][matchKey($r['team'])]=$newRow;
                        $map['canon'][canonicalTeamKey($r['team'])]=$newRow; }
                    else { if ($filePath!=='') { $updateLogo->execute([$filePath,$id]); $updated++; } else $skipped++; }
                    if ($r['official']!=='') {
                        $findOfficial->execute([$id]); $found=false;
                        foreach ($findOfficial->fetchAll(PDO::FETCH_COLUMN) as $name) if (matchKey($name)===matchKey($r['official'])) {$found=true;break;}
                        if (!$found) {$insertOfficial->execute([$id,$r['official'],'Manajer']);$officialAdded++;}
                    }
                }
                $pdo->commit();
            } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); foreach($saved as $p) @unlink($p); throw $e; }
            finally { $zip->close(); }
            @unlink($stage['path']); unset($_SESSION['mk_zip_import']); $stage=null; $rows=[];
            $message="Impor selesai: $new kontingen baru, $updated logo dilengkapi sesuai nama kontingen, $officialAdded official ditambahkan, $skipped kontingen tanpa perubahan logo. Nama existing, PIN, dan logo lama tidak ditimpa.";
        }
    } catch (Throwable $e) { $error=$e->getMessage(); }
}
if ($stage && !$rows && is_file($stage['path']??'') && time()-(int)$stage['time']<=1800) { try{$rows=getImportRows($stage['path']);}catch(Throwable $e){$error=$e->getMessage();} }
$existing=isset($pdo)&&$pdo instanceof PDO?existingTeams($pdo):[];
$postMaxLabel=(string)ini_get('post_max_size'); $uploadMaxLabel=(string)ini_get('upload_max_filesize');
?>
<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Impor ZIP Kontingen | MassKenshi</title>
<style>body{font-family:Arial,sans-serif;background:#0f172a;color:#e2e8f0;margin:0;padding:25px}main{max-width:1100px;margin:auto}.card{background:#1e293b;border:1px solid #334155;padding:22px;border-radius:16px;margin:18px 0}h1{margin:10px 0}a{color:#7dd3fc}button{background:#0d9488;border:0;color:white;padding:12px 18px;border-radius:9px;font-weight:bold;cursor:pointer}button:disabled{opacity:.55;cursor:not-allowed}button.danger{background:#2563eb}input{padding:10px}table{width:100%;border-collapse:collapse;font-size:13px}td,th{border-bottom:1px solid #475569;padding:10px;text-align:left}th{background:#334155}.scroll{overflow-x:auto}.error{background:#7f1d1d;padding:12px;border-radius:8px}.ok{background:#065f46;padding:12px;border-radius:8px}.info{background:#164e63;padding:12px;border-radius:8px}.muted{color:#cbd5e1;font-size:13px}.tag{font-weight:bold;color:#67e8f9}.progress{height:12px;background:#334155;border-radius:20px;overflow:hidden;margin-top:12px}.bar{height:100%;width:0;background:#14b8a6;transition:width .15s}.hidden{display:none}</style></head><body><main>
<p><a href="manajemen_kontingen.php">← Kembali ke Manajemen Kontingen</a></p><h1>Impor Kontingen + Logo (ZIP)</h1>
<p class="muted">Impor non-destruktif: kontingen lama tidak digandakan, PIN lama dipertahankan, logo lama tidak ditimpa, dan official yang sama tidak diduplikasi.</p>
<?php if($error):?><div class="error"><?=h($error)?></div><?php endif;?><?php if($message):?><div class="ok"><?=h($message)?></div><?php endif;?>
<div class="card"><h2>1. Unggah ZIP untuk pratinjau</h2>
<form id="zipForm" method="post" enctype="multipart/form-data"><input type="hidden" name="csrf_token" value="<?=h($_SESSION['mk_zip_csrf'])?>"><input type="hidden" name="action" value="preview"><input id="zipFile" type="file" name="zipfile" accept=".zip,application/zip" required> <button id="uploadBtn" type="submit">Periksa Data</button></form>
<div id="uploadInfo" class="info hidden" style="margin-top:14px"><div id="uploadText">Menyiapkan upload...</div><div class="progress"><div id="uploadBar" class="bar"></div></div></div>
<p class="muted">Format: <b>Data_Kontingen.csv</b> di akar ZIP serta gambar dalam <b>logo/</b>. Maksimal ZIP 30 MB, 200 kontingen, 3 MB per gambar.</p>
<p class="muted">Batas server saat ini: <b>post_max_size <?=h($postMaxLabel)?></b>, <b>upload_max_filesize <?=h($uploadMaxLabel)?></b>. FIX1 mengunggah ZIP per potongan 256 KB agar file besar tidak dianggap sebagai token kedaluwarsa.</p></div>
<?php if($rows&&$stage):?><div class="card"><h2>2. Pratinjau <?=count($rows)?> Kontingen</h2><p class="muted">Pencocokan nama bersifat toleran: kapital, spasi, titik, koma, strip, slash, dan tanda kurung diabaikan. Nama kontingen yang sudah ada tidak diubah; logo kosong akan diisi dari ZIP.</p><div class="scroll"><table><thead><tr><th>No</th><th>Nama Kontingen</th><th>Official/Manajer</th><th>Logo arsip</th><th>Rencana</th></tr></thead><tbody>
<?php foreach($rows as $i=>$r):$old=findExistingTeamFromMap($existing,$r['team']);?><tr><td><?=$i+1?></td><td><?=h($r['team'])?></td><td><?=h($r['official'])?></td><td><?=h($r['logo']?:'Tidak tersedia')?></td><td class="tag"><?php
if($old){
    $dbName=trim((string)($old['nama_kontingen']??''));
    echo empty($old['logo_kontingen'])
        ? 'MATCH: '.h($dbName).' — isi logo kosong'
        : 'MATCH: '.h($dbName).' — logo sudah ada, pertahankan';
}else{
    echo 'Kontingen baru — gunakan nama CSV';
}
?></td></tr><?php endforeach;?>
</tbody></table></div><form method="post" onsubmit="return confirm('Yakin impor data yang telah diperiksa?');" style="margin-top:22px"><input type="hidden" name="csrf_token" value="<?=h($_SESSION['mk_zip_csrf'])?>"><input type="hidden" name="stage_token" value="<?=h($stage['token'])?>"><input type="hidden" name="action" value="commit"><button class="danger" type="submit">Konfirmasi & Simpan ke MassKenshi</button></form></div><?php endif;?>
<script>
(function(){
 const form=document.getElementById('zipForm'), fileInput=document.getElementById('zipFile'), btn=document.getElementById('uploadBtn'), info=document.getElementById('uploadInfo'), txt=document.getElementById('uploadText'), bar=document.getElementById('uploadBar');
 if(!form||!window.fetch||!window.FormData||!window.Blob) return;
 const csrf=<?=json_encode($_SESSION['mk_zip_csrf'])?>; const chunkSize=256*1024;
 async function post(fd){ const r=await fetch('import_kontingen_logo_zip.php',{method:'POST',body:fd,credentials:'same-origin',cache:'no-store'}); let d; try{d=await r.json();}catch(e){throw new Error('Respons server bukan JSON. Coba login ulang lalu muat ulang halaman.');} if(!r.ok||!d.ok) throw new Error(d.message||'Upload gagal.'); return d; }
 form.addEventListener('submit',async function(ev){
   const file=fileInput.files&&fileInput.files[0]; if(!file) return;
   ev.preventDefault(); if(file.size>30*1024*1024){alert('ZIP maksimal 30 MB.');return;}
   btn.disabled=true; info.classList.remove('hidden'); bar.style.width='0%'; txt.textContent='Menyiapkan upload aman...';
   try{
     const total=Math.ceil(file.size/chunkSize); let fd=new FormData(); fd.append('action','chunk_start'); fd.append('csrf_token',csrf); fd.append('file_name',file.name); fd.append('file_size',String(file.size)); fd.append('total_chunks',String(total));
     const start=await post(fd); const id=start.upload_id;
     for(let i=0;i<total;i++){
       const blob=file.slice(i*chunkSize,Math.min(file.size,(i+1)*chunkSize)); fd=new FormData(); fd.append('action','chunk_piece'); fd.append('csrf_token',csrf); fd.append('upload_id',id); fd.append('chunk_index',String(i)); fd.append('chunk',blob,'chunk.bin'); await post(fd);
       const pct=Math.round(((i+1)/total)*100); bar.style.width=pct+'%'; txt.textContent='Mengunggah ZIP... '+pct+'% ('+(i+1)+'/'+total+')';
     }
     fd=new FormData(); fd.append('action','chunk_finish'); fd.append('csrf_token',csrf); fd.append('upload_id',id); txt.textContent='Memeriksa isi ZIP...'; const fin=await post(fd); bar.style.width='100%'; txt.textContent='Upload selesai. Membuka pratinjau '+fin.rows+' kontingen...'; window.location.href=fin.redirect||'import_kontingen_logo_zip.php';
   }catch(e){ txt.textContent=e.message; bar.style.width='0%'; btn.disabled=false; }
 });
})();
</script>
</main></body></html>
