<?php
/**
 * MASSKENSHI SAFE IMPORT FOTO PESERTA ZIP V1 FIX1
 * - Chunk upload 256 KB, aman terhadap post_max_size kecil.
 * - Preview dulu, commit hanya untuk baris yang dicentang.
 * - Cocokkan peserta berdasarkan Nama + Kontingen (bukan ID sumber eksternal).
 * - Foto lama tidak ditimpa otomatis.
 * - Tidak membuat/menghapus atlet, kontingen, drawing, jadwal, atau hasil pertandingan.
 */
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/config.php';

if (!isset($pdo) || !($pdo instanceof PDO)) {
    http_response_code(503); exit('Koneksi database MassKenshi tidak tersedia.');
}
if (empty($_SESSION['import_foto_csrf'])) {
    $_SESSION['import_foto_csrf'] = bin2hex(random_bytes(32));
}
$csrf = (string)$_SESSION['import_foto_csrf'];

const MKFOTO_MARKER = 'SAFE_IMPORT_FOTO_PESERTA_V1_FIX1';
const MKFOTO_CHUNK_SIZE = 262144; // 256 KB
const MKFOTO_MAX_ZIP = 125829120; // 120 MB
const MKFOTO_MAX_IMAGE = 5242880; // 5 MB per image
const MKFOTO_MAX_ROWS = 600;
const MKFOTO_TOKEN_TTL = 7200;

function mkfoto_h($v): string { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function mkfoto_json(array $data, int $status = 200): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
function mkfoto_tmp_dir(): string {
    $dir = __DIR__ . '/uploads/import_foto_tmp';
    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) throw new RuntimeException('Folder sementara import foto tidak dapat dibuat.');
    return $dir;
}
function mkfoto_photo_dir(): string {
    $dir = __DIR__ . '/uploads/foto_atlet';
    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) throw new RuntimeException('Folder foto atlet tidak dapat dibuat.');
    return $dir;
}
function mkfoto_token_ok(string $token): bool {
    return (bool)preg_match('/^[a-f0-9]{32}$/', $token);
}
function mkfoto_cleanup(): void {
    try {
        $dir = mkfoto_tmp_dir();
        $now = time();
        foreach (glob($dir . '/*') ?: [] as $f) {
            if (is_file($f) && $now - (int)@filemtime($f) > MKFOTO_TOKEN_TTL) @unlink($f);
        }
    } catch (Throwable $e) {}
}
function mkfoto_norm(string $s): string {
    $s = trim($s);
    if (function_exists('mb_strtoupper')) $s = mb_strtoupper($s, 'UTF-8'); else $s = strtoupper($s);
    $s = preg_replace('/[^\pL\pN]+/u', ' ', $s) ?? $s;
    $s = preg_replace('/\s+/u', ' ', $s) ?? $s;
    return trim($s);
}
function mkfoto_header_key(string $s): string {
    $s = preg_replace('/^\xEF\xBB\xBF/', '', $s) ?? $s;
    return mkfoto_norm($s);
}
function mkfoto_detect_delimiter(string $line): string {
    $cand = [","=>substr_count($line, ','), ";"=>substr_count($line, ';'), "\t"=>substr_count($line, "\t")];
    arsort($cand); return (string)array_key_first($cand);
}
function mkfoto_find_csv(ZipArchive $zip): ?string {
    for ($i=0; $i<$zip->numFiles; $i++) {
        $name = (string)$zip->getNameIndex($i);
        if (strtolower(basename($name)) === 'data_peserta.csv') return $name;
    }
    return null;
}
function mkfoto_safe_zip_path(string $p): bool {
    $p = str_replace('\\','/',$p);
    return $p !== '' && $p[0] !== '/' && strpos($p, '../') === false && strpos($p, '/..') === false && !preg_match('/^[A-Za-z]:\//', $p);
}
function mkfoto_photo_column(PDO $pdo): ?string {
    foreach (['foto_atlet','foto'] as $c) {
        $st = $pdo->query("SHOW COLUMNS FROM atlet LIKE " . $pdo->quote($c));
        if ($st && $st->fetch(PDO::FETCH_ASSOC)) return $c;
    }
    return null;
}
function mkfoto_build_manifest(PDO $pdo, string $zipPath, string $token): array {
    if (!class_exists('ZipArchive')) throw new RuntimeException('Ekstensi PHP zip belum aktif.');
    $zip = new ZipArchive();
    if ($zip->open($zipPath) !== true) throw new RuntimeException('ZIP tidak dapat dibuka.');
    try {
        if ($zip->numFiles > 1200) throw new RuntimeException('Isi ZIP terlalu banyak.');
        $csvName = mkfoto_find_csv($zip);
        if (!$csvName) throw new RuntimeException('Data_Peserta.csv tidak ditemukan di dalam ZIP.');
        $csv = $zip->getFromName($csvName);
        if ($csv === false || strlen($csv) > 2*1024*1024) throw new RuntimeException('Data_Peserta.csv tidak dapat dibaca atau terlalu besar.');
        $lines = preg_split('/\r\n|\n|\r/', $csv) ?: [];
        if (!$lines) throw new RuntimeException('CSV kosong.');
        $delim = mkfoto_detect_delimiter((string)$lines[0]);
        $head = str_getcsv((string)array_shift($lines), $delim);
        $map = [];
        foreach ($head as $i=>$h) $map[mkfoto_header_key((string)$h)] = $i;
        $aliases = [
            'id'=>['ID SUMBER','ID'],
            'name'=>['NAMA PESERTA','NAMA ATLET','NAMA KENSHI'],
            'cont'=>['KONTINGEN','NAMA KONTINGEN'],
            'photo'=>['FOTO','FOTO PESERTA','PAS FOTO'],
            'status'=>['STATUS FOTO','STATUS']
        ];
        $idx=[];
        foreach ($aliases as $k=>$arr) { $idx[$k]=null; foreach($arr as $a){ if(array_key_exists($a,$map)){ $idx[$k]=$map[$a]; break; } } }
        if ($idx['name']===null || $idx['cont']===null || $idx['photo']===null) throw new RuntimeException('Kolom wajib CSV tidak lengkap: Nama Peserta, Kontingen, Foto.');

        $photoCol = mkfoto_photo_column($pdo);
        if (!$photoCol) throw new RuntimeException('Kolom foto atlet (foto_atlet/foto) tidak ditemukan pada tabel atlet.');
        $rowsDb = $pdo->query("SELECT a.id,a.nama_lengkap,a.`$photoCol` AS foto_existing,k.nama_kontingen FROM atlet a JOIN kontingen k ON k.id=a.kontingen_id")->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $exact=[]; $byName=[];
        foreach ($rowsDb as $r) {
            $nk = mkfoto_norm((string)$r['nama_lengkap']);
            $ck = mkfoto_norm((string)$r['nama_kontingen']);
            $exact[$nk.'|'.$ck][]=$r; $byName[$nk][]=$r;
        }

        $manifest=[]; $summary=['total_csv'=>0,'exact'=>0,'ready'=>0,'existing'=>0,'no_photo'=>0,'not_found'=>0,'ambiguous'=>0,'review'=>0,'invalid_photo_ref'=>0];
        foreach ($lines as $lineNo=>$line) {
            if (trim((string)$line)==='') continue;
            if (count($manifest) >= MKFOTO_MAX_ROWS) throw new RuntimeException('Jumlah baris CSV melebihi batas '.MKFOTO_MAX_ROWS.'.');
            $c = str_getcsv((string)$line, $delim);
            $get = static fn($i) => ($i===null || !array_key_exists($i,$c)) ? '' : trim((string)$c[$i]);
            $name=$get($idx['name']); $cont=$get($idx['cont']); $photo=str_replace('\\','/',$get($idx['photo']));
            if ($name==='' && $cont==='') continue;
            $summary['total_csv']++;
            $entry=[
                'row_no'=>$lineNo+2,'source_id'=>$get($idx['id']),'name'=>$name,'contingent'=>$cont,'photo'=>$photo,'source_status'=>$get($idx['status']),
                'match_status'=>'','athlete_id'=>null,'athlete_name'=>'','athlete_contingent'=>'','existing_photo'=>'','zip_photo_ok'=>false,'zip_size'=>0,'default_selected'=>false,'message'=>''
            ];
            if ($photo==='') {
                $entry['match_status']='NO_PHOTO'; $entry['message']='Sumber tidak menyediakan foto.'; $summary['no_photo']++; $manifest[]=$entry; continue;
            }
            if (!mkfoto_safe_zip_path($photo)) {
                $entry['match_status']='INVALID_PHOTO_REF'; $entry['message']='Path foto pada CSV tidak aman.'; $summary['invalid_photo_ref']++; $manifest[]=$entry; continue;
            }
            $stat=$zip->statName($photo);
            if (!$stat || ($stat['size'] ?? 0) < 1 || ($stat['size'] ?? 0) > MKFOTO_MAX_IMAGE) {
                $entry['match_status']='INVALID_PHOTO_REF'; $entry['message']='File foto tidak ditemukan/ukuran tidak valid di ZIP.'; $summary['invalid_photo_ref']++; $manifest[]=$entry; continue;
            }
            $entry['zip_photo_ok']=true; $entry['zip_size']=(int)$stat['size'];
            $nk=mkfoto_norm($name); $ck=mkfoto_norm($cont); $cand=$exact[$nk.'|'.$ck] ?? [];
            if (count($cand)===1) {
                $r=$cand[0]; $entry['match_status']='EXACT'; $entry['athlete_id']=(int)$r['id']; $entry['athlete_name']=(string)$r['nama_lengkap']; $entry['athlete_contingent']=(string)$r['nama_kontingen']; $entry['existing_photo']=trim((string)($r['foto_existing']??''));
                $summary['exact']++;
                if ($entry['existing_photo']==='') { $entry['default_selected']=true; $entry['message']='Cocok tepat. Siap diimpor.'; $summary['ready']++; }
                else { $entry['message']='Cocok tepat, tetapi foto lama sudah ada. Tidak ditimpa otomatis.'; $summary['existing']++; }
            } elseif (count($cand)>1) {
                $entry['match_status']='AMBIGUOUS'; $entry['message']='Lebih dari satu atlet cocok untuk nama + kontingen ini.'; $summary['ambiguous']++;
            } else {
                $nameCand=$byName[$nk] ?? [];
                if (count($nameCand)===1) {
                    $r=$nameCand[0]; $entry['match_status']='REVIEW'; $entry['athlete_id']=(int)$r['id']; $entry['athlete_name']=(string)$r['nama_lengkap']; $entry['athlete_contingent']=(string)$r['nama_kontingen']; $entry['existing_photo']=trim((string)($r['foto_existing']??'')); $entry['message']='Nama unik ditemukan, tetapi kontingen berbeda. Tidak diimpor otomatis.'; $summary['review']++;
                } else {
                    $entry['match_status']='NOT_FOUND'; $entry['message']='Atlet tidak ditemukan dengan Nama + Kontingen yang sama.'; $summary['not_found']++;
                }
            }
            $manifest[]=$entry;
        }
        return ['version'=>1,'token'=>$token,'created_at'=>time(),'photo_column'=>$photoCol,'summary'=>$summary,'rows'=>$manifest];
    } finally { $zip->close(); }
}

mkfoto_cleanup();
$action = (string)($_GET['action'] ?? $_POST['action'] ?? '');

if (in_array($action,['chunk_init','chunk_put','chunk_finalize'],true)) {
    try {
        if (!hash_equals($csrf,(string)($_POST['csrf']??''))) throw new RuntimeException('Token keamanan tidak valid.');
        $dir=mkfoto_tmp_dir();
        if ($action==='chunk_init') {
            unset($_SESSION['import_foto_last_result']);
            $name=(string)($_POST['filename']??''); $size=(int)($_POST['size']??0);
            if ($size<1 || $size>MKFOTO_MAX_ZIP) throw new RuntimeException('Ukuran ZIP harus 1 byte s.d. 120 MB.');
            if (strtolower(pathinfo($name,PATHINFO_EXTENSION))!=='zip') throw new RuntimeException('File harus berformat ZIP.');
            $token=bin2hex(random_bytes(16));
            file_put_contents($dir.'/'.$token.'.meta.json',json_encode(['name'=>basename($name),'size'=>$size,'next'=>0,'created'=>time()]));
            file_put_contents($dir.'/'.$token.'.part','');
            $_SESSION['import_foto_tokens'][$token]=time();
            mkfoto_json(['ok'=>true,'token'=>$token,'chunk_size'=>MKFOTO_CHUNK_SIZE]);
        }
        $token=(string)($_POST['token']??'');
        if (!mkfoto_token_ok($token) || empty($_SESSION['import_foto_tokens'][$token])) throw new RuntimeException('Token upload tidak valid.');
        $metaPath=$dir.'/'.$token.'.meta.json'; $part=$dir.'/'.$token.'.part';
        $meta=json_decode((string)@file_get_contents($metaPath),true);
        if (!is_array($meta)) throw new RuntimeException('Metadata upload tidak ditemukan.');
        if ($action==='chunk_put') {
            $idx=(int)($_POST['index']??-1); if ($idx !== (int)$meta['next']) throw new RuntimeException('Urutan chunk tidak sesuai.');
            if (!isset($_FILES['chunk']) || $_FILES['chunk']['error']!==UPLOAD_ERR_OK || !is_uploaded_file($_FILES['chunk']['tmp_name'])) throw new RuntimeException('Chunk upload gagal.');
            $bytes=(int)$_FILES['chunk']['size']; if ($bytes<1 || $bytes>MKFOTO_CHUNK_SIZE+4096) throw new RuntimeException('Ukuran chunk tidak valid.');
            $in=fopen($_FILES['chunk']['tmp_name'],'rb'); $out=fopen($part,'ab'); if(!$in||!$out) throw new RuntimeException('Gagal membuka file chunk.');
            stream_copy_to_stream($in,$out); fclose($in); fclose($out);
            $meta['next']=$idx+1; file_put_contents($metaPath,json_encode($meta));
            mkfoto_json(['ok'=>true,'next'=>$meta['next'],'received'=>filesize($part)]);
        }
        if ($action==='chunk_finalize') {
            clearstatcache(true,$part); $got=(int)@filesize($part); if ($got !== (int)$meta['size']) throw new RuntimeException('Ukuran file akhir tidak sesuai. Diterima '.$got.' byte dari '.$meta['size'].'.');
            $zipPath=$dir.'/'.$token.'.zip'; if (!@rename($part,$zipPath)) throw new RuntimeException('Gagal menyelesaikan file ZIP.');
            $manifest=mkfoto_build_manifest($pdo,$zipPath,$token);
            file_put_contents($dir.'/'.$token.'.manifest.json',json_encode($manifest,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
            mkfoto_json(['ok'=>true,'redirect'=>'import_foto_peserta_zip.php?stage=preview&token='.$token]);
        }
    } catch (Throwable $e) { mkfoto_json(['ok'=>false,'message'=>$e->getMessage()],400); }
}

$result=null; $error='';
if ($action==='confirm' && ($_SERVER['REQUEST_METHOD']??'')==='POST') {
    try {
        if (!hash_equals($csrf,(string)($_POST['csrf']??''))) throw new RuntimeException('Token keamanan tidak valid. Muat ulang halaman.');
        $token=(string)($_POST['token']??''); if(!mkfoto_token_ok($token) || empty($_SESSION['import_foto_tokens'][$token])) throw new RuntimeException('Token pratinjau tidak valid/kedaluwarsa.');
        $dir=mkfoto_tmp_dir(); $mf=$dir.'/'.$token.'.manifest.json'; $zp=$dir.'/'.$token.'.zip';
        $manifest=json_decode((string)@file_get_contents($mf),true); if(!is_array($manifest)||!is_file($zp)) throw new RuntimeException('Data pratinjau tidak ditemukan.');
        $selected=array_values(array_unique(array_map('intval',(array)($_POST['selected']??[]))));
        if (!$selected) throw new RuntimeException('Belum ada peserta yang dipilih untuk diimpor.');
        $selectedMap=array_fill_keys($selected,true);
        $photoCol=(string)$manifest['photo_column']; if(!in_array($photoCol,['foto_atlet','foto'],true)) throw new RuntimeException('Kolom foto target tidak valid.');
        $zip=new ZipArchive(); if($zip->open($zp)!==true) throw new RuntimeException('ZIP pratinjau tidak dapat dibuka lagi.');
        $created=[]; $updated=0; $skipped=0; $updatedIndexes=[];
        mkfoto_photo_dir();
        $pdo->beginTransaction();
        try {
            foreach($selected as $i){
                $row=$manifest['rows'][$i]??null; if(!is_array($row) || ($row['match_status']??'')!=='EXACT' || empty($row['zip_photo_ok'])){$skipped++;continue;}
                $aid=(int)$row['athlete_id']; if($aid<1){$skipped++;continue;}
                $photo=(string)$row['photo']; if(!mkfoto_safe_zip_path($photo)){$skipped++;continue;}
                $stat=$zip->statName($photo); if(!$stat || ($stat['size']??0)<1 || ($stat['size']??0)>MKFOTO_MAX_IMAGE){$skipped++;continue;}
                $bytes=$zip->getFromName($photo); if($bytes===false || strlen($bytes)>MKFOTO_MAX_IMAGE){$skipped++;continue;}
                $fi=new finfo(FILEINFO_MIME_TYPE); $mime=(string)$fi->buffer($bytes);
                $ext=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'][$mime]??null; if(!$ext){$skipped++;continue;}
                $info=@getimagesizefromstring($bytes); if(!$info || empty($info[0]) || empty($info[1]) || ((int)$info[0]*(int)$info[1])>40000000){$skipped++;continue;}
                $st=$pdo->prepare("SELECT `$photoCol` FROM atlet WHERE id=? LIMIT 1"); $st->execute([$aid]); $current=$st->fetchColumn(); if($current===false){$skipped++;continue;}
                // Selecting an existing-photo row is explicit approval to replace the DB pointer. Old file is never deleted.
                $fn='atlet_'.$aid.'_'.date('Ymd_His').'_'.bin2hex(random_bytes(3)).'.'.$ext; /* SAFE_FOTO_PATH_RELATIVE_V2 */ $rel='foto_atlet/'.$fn; $abs=__DIR__.'/uploads/'.$rel; $tmp=$abs.'.tmp';
                if(file_put_contents($tmp,$bytes,LOCK_EX)===false || !@rename($tmp,$abs)){@unlink($tmp);throw new RuntimeException('Gagal menyimpan foto atlet #'.$aid.'.');}
                $created[]=$abs;
                $up=$pdo->prepare("UPDATE atlet SET `$photoCol`=? WHERE id=?"); $up->execute([$rel,$aid]); $updated++; $updatedIndexes[$i]=true;
            }
            $pdo->commit();
        } catch(Throwable $e){ if($pdo->inTransaction())$pdo->rollBack(); foreach($created as $f)@unlink($f); throw $e; }
        $zip->close();

        $sourceSummary=(array)($manifest['summary']??[]);
        $sourceWithPhoto=0; $alreadyPresent=0; $followup=[];
        foreach ((array)($manifest['rows']??[]) as $ri=>$rr) {
            if (!is_array($rr)) continue;
            $hasZipPhoto=!empty($rr['zip_photo_ok']);
            if ($hasZipPhoto) $sourceWithPhoto++;
            if (isset($updatedIndexes[$ri])) continue;
            $status=(string)($rr['match_status']??'');
            $existing=trim((string)($rr['existing_photo']??''));
            if ($status==='EXACT' && $existing!=='' && $hasZipPhoto) {
                $alreadyPresent++;
                continue;
            }
            if (!$hasZipPhoto && $status==='NO_PHOTO') continue;
            $reason=(string)($rr['message']??$status);
            if ($status==='EXACT' && $hasZipPhoto && isset($selectedMap[$ri]) && !isset($updatedIndexes[$ri])) {
                $reason='Dipilih tetapi tidak berhasil diperbarui pada proses commit.';
            } elseif ($status==='EXACT' && $hasZipPhoto && !isset($selectedMap[$ri])) {
                $reason='Cocok tepat tetapi tidak dipilih saat konfirmasi.';
            }
            $followup[]=[
                'row_no'=>(int)($rr['row_no']??0),
                'source_id'=>(string)($rr['source_id']??''),
                'name'=>(string)($rr['name']??''),
                'contingent'=>(string)($rr['contingent']??''),
                'status'=>$status,
                'reason'=>$reason,
                'athlete_id'=>(int)($rr['athlete_id']??0),
                'athlete_name'=>(string)($rr['athlete_name']??''),
                'athlete_contingent'=>(string)($rr['athlete_contingent']??'')
            ];
        }
        $result=[
            'created_at'=>time(),
            'total_csv'=>(int)($sourceSummary['total_csv']??count((array)($manifest['rows']??[]))),
            'source_with_photo'=>$sourceWithPhoto,
            'no_photo'=>(int)($sourceSummary['no_photo']??0),
            'updated'=>$updated,
            'skipped'=>$skipped,
            'already_present'=>$alreadyPresent,
            'followup_count'=>count($followup),
            'followup_rows'=>$followup,
            'invalid_photo_ref'=>(int)($sourceSummary['invalid_photo_ref']??0)
        ];
        $_SESSION['import_foto_last_result']=$result;

        @unlink($zp); @unlink($mf); @unlink($dir.'/'.$token.'.meta.json'); unset($_SESSION['import_foto_tokens'][$token]);
        header('Location: import_foto_peserta_zip.php?stage=result');
        exit;
    } catch(Throwable $e){ $error=$e->getMessage(); }
}

$stage=(string)($_GET['stage']??''); $token=(string)($_GET['token']??''); $manifest=null;
if ($stage==='result') {
    $saved=$_SESSION['import_foto_last_result']??null;
    if (is_array($saved) && (time()-(int)($saved['created_at']??0)) <= MKFOTO_TOKEN_TTL) $result=$saved;
}
if($stage==='preview' && !$result){
    try{
        if(!mkfoto_token_ok($token)||empty($_SESSION['import_foto_tokens'][$token]))throw new RuntimeException('Token pratinjau tidak valid/kedaluwarsa.');
        $manifest=json_decode((string)@file_get_contents(mkfoto_tmp_dir().'/'.$token.'.manifest.json'),true);
        if(!is_array($manifest))throw new RuntimeException('Manifest pratinjau tidak ditemukan.');
    }catch(Throwable $e){$error=$e->getMessage();$manifest=null;}
}
?>
<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Import Foto Peserta - MassKenshi</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#0f172a;color:#e5e7eb;font:14px Arial,sans-serif}main{max-width:1450px;margin:30px auto;padding:20px}.top{display:flex;justify-content:space-between;gap:16px;align-items:flex-start;flex-wrap:wrap}.card{background:#1e293b;border:1px solid #334155;border-radius:16px;padding:20px;margin-top:18px}.btn{display:inline-flex;align-items:center;justify-content:center;border:0;border-radius:10px;padding:11px 16px;font-weight:700;cursor:pointer;text-decoration:none}.primary{background:#0d9488;color:white}.secondary{background:#334155;color:white}.danger{background:#991b1b;color:white}.muted{color:#94a3b8}.ok{color:#6ee7b7}.warn{color:#fbbf24}.bad{color:#fca5a5}.notice{padding:13px 15px;border-radius:10px;margin:14px 0;background:#3f1d24;border:1px solid #7f1d1d}.success{background:#123c34;border-color:#047857}.progress{height:14px;background:#0f172a;border-radius:999px;overflow:hidden;margin-top:12px}.bar{height:100%;width:0;background:#14b8a6;transition:width .15s}table{width:100%;border-collapse:collapse;min-width:1100px}th,td{padding:10px 9px;border-bottom:1px solid #334155;vertical-align:top;text-align:left}th{font-size:11px;color:#94a3b8;text-transform:uppercase;position:sticky;top:0;background:#1e293b}.scroll{overflow:auto;max-height:64vh}.badge{display:inline-block;padding:4px 8px;border-radius:999px;font-size:11px;font-weight:bold}.b-ok{background:#064e3b;color:#a7f3d0}.b-warn{background:#78350f;color:#fde68a}.b-bad{background:#7f1d1d;color:#fecaca}.b-gray{background:#334155;color:#cbd5e1}.stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:10px}.stat{background:#0f172a;border:1px solid #334155;padding:12px;border-radius:12px}.stat b{font-size:20px;display:block;margin-top:4px}input[type=file]{padding:10px;background:#0f172a;border:1px solid #475569;border-radius:10px;color:#e5e7eb;max-width:100%}@media(max-width:700px){main{padding:12px;margin-top:10px}}
</style></head><body><main>
<div class="top"><div><a class="muted" href="manajemen_atlet.php">← Kembali ke Manajemen Atlet</a><h1>📷 Import Foto Peserta (ZIP)</h1><div class="muted">Cocokkan berdasarkan <b>Nama Peserta + Kontingen</b>. ID Sumber eksternal tidak dipakai sebagai ID atlet MassKenshi.</div></div></div>
<?php if($error):?><div class="notice"><?=mkfoto_h($error)?></div><?php endif;?>
<?php if($result):?>
<div class="notice success"><b>Import selesai.</b> <?= (int)$result['updated']?> foto diperbarui. Foto lama tidak dihapus dari server.</div>
<div class="card"><h2>Ringkasan Hasil Import</h2><div class="stats">
<div class="stat">Baris Peserta<b><?= (int)$result['total_csv']?></b></div>
<div class="stat">Foto di ZIP<b><?= (int)$result['source_with_photo']?></b></div>
<div class="stat">Berhasil Diperbarui<b class="ok"><?= (int)$result['updated']?></b></div>
<div class="stat">Sudah Punya Foto<b class="warn"><?= (int)$result['already_present']?></b></div>
<div class="stat">Perlu Tindak Lanjut<b class="bad"><?= (int)$result['followup_count']?></b></div>
<div class="stat">Tanpa Foto Sumber<b><?= (int)$result['no_photo']?></b></div>
</div><p class="muted">“Perlu Tindak Lanjut” berisi peserta yang memiliki referensi foto tetapi belum dapat dipasang otomatis, misalnya nama/kontingen tidak cocok, ambigu, atau tidak dipilih. Foto lama tetap dipertahankan.</p></div>
<?php if(!empty($result['followup_rows'])):?><div class="card"><h2>Peserta yang Perlu Ditindaklanjuti</h2><div class="scroll"><table><thead><tr><th>No</th><th>Peserta Sumber</th><th>Kontingen</th><th>Status</th><th>Kandidat MassKenshi</th><th>Alasan</th></tr></thead><tbody>
<?php foreach($result['followup_rows'] as $r): $st=(string)$r['status']; $cls=in_array($st,['REVIEW','AMBIGUOUS'],true)?'b-warn':($st==='NOT_FOUND'||$st==='INVALID_PHOTO_REF'?'b-bad':'b-gray'); ?>
<tr><td><?= (int)$r['row_no']?></td><td><b><?=mkfoto_h($r['name'])?></b><br><span class="muted">ID sumber: <?=mkfoto_h($r['source_id'])?></span></td><td><?=mkfoto_h($r['contingent'])?></td><td><span class="badge <?=$cls?>"><?=mkfoto_h($st)?></span></td><td><?php if(!empty($r['athlete_id'])):?><b><?=mkfoto_h($r['athlete_name'])?></b><br><span class="muted">#<?= (int)$r['athlete_id']?> · <?=mkfoto_h($r['athlete_contingent'])?></span><?php else:?>—<?php endif;?></td><td><?=mkfoto_h($r['reason'])?></td></tr>
<?php endforeach;?></tbody></table></div></div><?php endif;?>
<div class="card" style="display:flex;gap:10px;flex-wrap:wrap"><a class="btn primary" href="manajemen_atlet.php">Kembali ke Manajemen Atlet</a><a class="btn secondary" href="import_foto_peserta_zip.php">Periksa ZIP Lagi</a></div>
<?php elseif($manifest): $s=$manifest['summary'];?>
<div class="card"><h2>Pratinjau Pencocokan</h2><div class="stats">
<div class="stat">Baris CSV<b><?= (int)$s['total_csv']?></b></div><div class="stat">Cocok Tepat<b class="ok"><?= (int)$s['exact']?></b></div><div class="stat">Siap Import<b class="ok"><?= (int)$s['ready']?></b></div><div class="stat">Foto Sudah Ada<b class="warn"><?= (int)$s['existing']?></b></div><div class="stat">Tidak Ada Foto<b><?= (int)$s['no_photo']?></b></div><div class="stat">Tidak Ditemukan<b class="bad"><?= (int)$s['not_found']?></b></div><div class="stat">Perlu Telaah<b class="warn"><?= (int)$s['review']?></b></div>
</div><p class="muted">Centang default hanya diberikan untuk atlet yang cocok tepat dan belum memiliki foto. Baris “Foto Sudah Ada” tidak dicentang; centang manual hanya jika memang ingin mengganti pointer foto lama.</p></div>
<form method="post" class="card"><input type="hidden" name="action" value="confirm"><input type="hidden" name="csrf" value="<?=mkfoto_h($csrf)?>"><input type="hidden" name="token" value="<?=mkfoto_h($token)?>">
<div class="scroll"><table><thead><tr><th>Impor</th><th>No</th><th>Peserta Sumber</th><th>Kontingen Sumber</th><th>Foto</th><th>Status</th><th>Cocok ke MassKenshi</th><th>Catatan</th></tr></thead><tbody>
<?php foreach($manifest['rows'] as $i=>$r): $st=$r['match_status']; $cls=$st==='EXACT'?'b-ok':(in_array($st,['REVIEW','AMBIGUOUS'],true)?'b-warn':($st==='NOT_FOUND'||$st==='INVALID_PHOTO_REF'?'b-bad':'b-gray')); ?>
<tr><td><?php if($st==='EXACT' && !empty($r['zip_photo_ok'])):?><input type="checkbox" name="selected[]" value="<?=$i?>" <?=!empty($r['default_selected'])?'checked':''?>><?php else:?>—<?php endif;?></td><td><?= (int)$r['row_no']?></td><td><b><?=mkfoto_h($r['name'])?></b><br><span class="muted">ID sumber: <?=mkfoto_h($r['source_id'])?></span></td><td><?=mkfoto_h($r['contingent'])?></td><td><?=mkfoto_h($r['photo']?:'-')?></td><td><span class="badge <?=$cls?>"><?=mkfoto_h($st)?></span></td><td><?php if(!empty($r['athlete_id'])):?><b><?=mkfoto_h($r['athlete_name'])?></b><br><span class="muted">#<?= (int)$r['athlete_id']?> · <?=mkfoto_h($r['athlete_contingent'])?></span><?php else:?>—<?php endif;?></td><td><?=mkfoto_h($r['message'])?><?php if(!empty($r['existing_photo'])):?><br><span class="warn">Foto lama: <?=mkfoto_h($r['existing_photo'])?></span><?php endif;?></td></tr>
<?php endforeach;?></tbody></table></div><div style="margin-top:16px;display:flex;gap:10px;flex-wrap:wrap"><button class="btn primary" type="submit" onclick="return confirm('Simpan foto untuk peserta yang dicentang?')">Konfirmasi & Simpan Foto</button><a class="btn secondary" href="import_foto_peserta_zip.php">Batal / Upload Ulang</a></div></form>
<?php else:?>
<div class="card"><h2>1. Unggah ZIP untuk Pratinjau</h2><p class="muted">Format yang didukung: <b>Data_Peserta.csv</b> + folder foto di dalam ZIP. Maksimal ZIP 120 MB, maksimal 600 peserta, maksimal 5 MB per foto. Upload dilakukan per potongan 256 KB.</p><input id="zipFile" type="file" accept=".zip,application/zip"><button id="uploadBtn" class="btn primary" type="button" style="margin-left:8px">Periksa Data</button><div id="msg" class="muted" style="margin-top:12px"></div><div class="progress"><div class="bar" id="bar"></div></div></div>
<script>
const csrf=<?=json_encode($csrf)?>,chunkSize=<?=MKFOTO_CHUNK_SIZE?>;const f=document.getElementById('zipFile'),b=document.getElementById('uploadBtn'),m=document.getElementById('msg'),bar=document.getElementById('bar');
async function post(data){const r=await fetch('import_foto_peserta_zip.php',{method:'POST',body:data,credentials:'same-origin'});const j=await r.json().catch(()=>({ok:false,message:'Respons server tidak valid.'}));if(!r.ok||!j.ok)throw new Error(j.message||'Proses gagal.');return j;}
b.addEventListener('click',async()=>{try{const file=f.files[0];if(!file)throw new Error('Pilih file ZIP terlebih dahulu.');b.disabled=true;m.textContent='Menyiapkan upload...';let fd=new FormData();fd.append('action','chunk_init');fd.append('csrf',csrf);fd.append('filename',file.name);fd.append('size',String(file.size));let j=await post(fd),token=j.token;let total=Math.ceil(file.size/chunkSize);for(let i=0;i<total;i++){let chunk=file.slice(i*chunkSize,Math.min(file.size,(i+1)*chunkSize));fd=new FormData();fd.append('action','chunk_put');fd.append('csrf',csrf);fd.append('token',token);fd.append('index',String(i));fd.append('chunk',chunk,'chunk.bin');await post(fd);let pct=Math.round(((i+1)/total)*100);bar.style.width=pct+'%';m.textContent='Mengunggah ZIP... '+pct+'%';}fd=new FormData();fd.append('action','chunk_finalize');fd.append('csrf',csrf);fd.append('token',token);m.textContent='Menganalisis peserta dan foto...';j=await post(fd);location.href=j.redirect;}catch(e){m.textContent=e.message;b.disabled=false;}});
</script>
<?php endif;?>
</main></body></html>
