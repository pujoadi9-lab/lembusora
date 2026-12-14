<?php
// api_bagan_official_version.php
// HEMAT SERVER V1 - fingerprint ringan perubahan skor bagan Official.

declare(strict_types=1);
require_once __DIR__ . '/config.php';
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    http_response_code(405);
    echo json_encode(['status'=>'error','message'=>'Method tidak diizinkan.']);
    exit;
}
if (session_status() === PHP_SESSION_ACTIVE) @session_write_close();

function baganOfficialCacheFile(int $kelasId): string {
    return rtrim((string)sys_get_temp_dir(), DIRECTORY_SEPARATOR)
        . DIRECTORY_SEPARATOR . 'masskenshi_' . substr(sha1(__DIR__),0,10) . '_bagan_version_v1_k' . $kelasId . '.json';
}
function baganOfficialReadCache(string $file,float $ttl): ?string {
    if(!is_file($file)) return null;
    clearstatcache(true,$file);
    $mtime=@filemtime($file);
    if(!$mtime || (microtime(true)-(float)$mtime)>$ttl) return null;
    $raw=@file_get_contents($file);
    if(!is_string($raw)||$raw==='') return null;
    $d=json_decode($raw,true);
    if(!is_array($d)||($d['status']??'')!=='success') return null;
    $d['cache']='hit'; $d['server_time']=time();
    return json_encode($d,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
}
function baganOfficialWriteCache(string $file,string $json): void {
    $dir=dirname($file);
    if(is_dir($dir)&&is_writable($dir)) @file_put_contents($file,$json,LOCK_EX);
}
function baganOfficialAggregate(PDO $pdo,string $sql,int $kelasId): string {
    $st=$pdo->prepare($sql); $st->execute([$kelasId]);
    $r=$st->fetch(PDO::FETCH_ASSOC) ?: []; ksort($r);
    return json_encode($r,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) ?: '{}';
}

try {
    $kelasId=max(0,(int)($_GET['kelas_id']??0));
    if($kelasId<=0){
        echo json_encode(['status'=>'success','kelas_id'=>0,'signature'=>hash('sha256','kelas:0'),'server_time'=>time()]);
        exit;
    }
    $cacheFile=baganOfficialCacheFile($kelasId);
    $cached=baganOfficialReadCache($cacheFile,4.0);
    if($cached!==null){ echo $cached; exit; }

    $parts=[];
    try { $parts[]=baganOfficialAggregate($pdo,
        "SELECT COUNT(*) AS c, COALESCE(SUM(CRC32(CONCAT_WS('|',match_id,COALESCE(skor_merah,''),COALESCE(skor_putih,'')))),0) AS s FROM log_skor_bagan WHERE kelas_id=?",$kelasId);
    } catch(Throwable $e){ $parts[]='bagan:0'; }
    try { $parts[]=baganOfficialAggregate($pdo,
        "SELECT COUNT(*) AS c, COALESCE(SUM(CRC32(CONCAT_WS('|',peserta_id,sudut,COALESCE(nilai_murni,''),COALESCE(denda,''),COALESCE(total_nilai,''),COALESCE(disahkan_at,'')))),0) AS s FROM penilaian_embu_disahkan WHERE kelas_id=?",$kelasId);
    } catch(Throwable $e){ $parts[]='embu_final:0'; }
    try { $parts[]=baganOfficialAggregate($pdo,
        "SELECT COUNT(*) AS c, COALESCE(SUM(CRC32(CONCAT_WS('|',id,peserta_id,COALESCE(total_nilai_merah,''),COALESCE(total_nilai_putih,''),COALESCE(pemenang,'')))),0) AS s FROM hasil_embu WHERE kelas_id=?",$kelasId);
    } catch(Throwable $e){ $parts[]='embu_outcome:0'; }

    $payload=['status'=>'success','kelas_id'=>$kelasId,'signature'=>hash('sha256',implode('#',$parts)),'server_time'=>time(),'cache'=>'miss'];
    $json=json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    if($json===false) throw new RuntimeException('Gagal membentuk response.');
    baganOfficialWriteCache($cacheFile,$json);
    echo $json;
} catch(Throwable $e){
    http_response_code(500);
    echo json_encode(['status'=>'error','message'=>'Versi bagan belum dapat dibaca.'],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
}
