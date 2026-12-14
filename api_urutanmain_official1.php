<?php
// api_urutanmain_official.php
// HEMAT SERVER V4 - endpoint polling read-only Manager Official.
// Cache 4 detik per Court agar banyak HP tidak menembak MySQL bersamaan.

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

function officialApiIsBye(array $row): bool {
    $m = strtoupper(trim((string)($row['atlet_merah'] ?? '')));
    $p = strtoupper(trim((string)($row['atlet_putih'] ?? '')));
    $jenis = strtolower(trim((string)($row['jenis_lomba'] ?? '')));
    $kategori = strtolower(trim((string)($row['nama_kategori'] ?? '')));
    if (strpos($m, 'BYE') !== false || strpos($p, 'BYE') !== false) return true;
    $isEmbu = (strpos($jenis, 'embu') !== false || strpos($kategori, 'embu') !== false);
    if ($isEmbu) return ($m === '' || $m === '-');
    return ($m === '' || $m === '-' || $p === '' || $p === '-');
}
function officialApiDisplayName(string $name, string $kontingen): string {
    $name = trim($name); $kontingen = trim($kontingen);
    if ($name === '') $name = '-';
    if ($kontingen !== '' && $kontingen !== '-'
        && strpos($name, '(' . $kontingen . ')') === false
        && stripos($name, 'Pemenang G-') === false
        && stripos($name, 'Kalah G-') === false
        && stripos($name, 'Loser G-') === false
        && stripos($name, 'BYE') === false) {
        $name .= ' (' . $kontingen . ')';
    }
    return $name;
}
function officialApiCacheFile(int $court): string {
    $base = rtrim((string)sys_get_temp_dir(), DIRECTORY_SEPARATOR);
    return $base . DIRECTORY_SEPARATOR . 'masskenshi_' . substr(sha1(__DIR__), 0, 10) . '_official_schedule_v4_c' . $court . '.json';
}
function officialApiReadCache(string $file, float $ttlSeconds): ?string {
    if (!is_file($file)) return null;
    clearstatcache(true, $file);
    $mtime = @filemtime($file);
    if (!$mtime || (microtime(true) - (float)$mtime) > $ttlSeconds) return null;
    $raw = @file_get_contents($file);
    if (!is_string($raw) || $raw === '') return null;
    $decoded = json_decode($raw, true);
    if (!is_array($decoded) || ($decoded['status'] ?? '') !== 'success') return null;
    $decoded['cache'] = 'hit';
    $decoded['server_ms'] = (int)round(microtime(true) * 1000);
    return json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}
function officialApiWriteCache(string $file, string $json): void {
    $dir = dirname($file);
    if (is_dir($dir) && is_writable($dir)) @file_put_contents($file, $json, LOCK_EX);
}

try {
    $court = max(1, min(26, (int)($_GET['court'] ?? 1)));
    $cacheFile = officialApiCacheFile($court);
    $cached = officialApiReadCache($cacheFile, 4.0);
    if ($cached !== null) { echo $cached; exit; }

    $display = [
        'managed'=>false,'active_day'=>0,'preview_day'=>0,'preview_enabled'=>false,
        'hide_done'=>false,'max_queue'=>0,'updated_at'=>null,
    ];
    try {
        $stDisp = $pdo->prepare("SELECT hari_aktif,hari_preview,preview_enabled,hide_selesai,max_antrian,updated_at FROM official_schedule_display WHERE court_id=? LIMIT 1");
        $stDisp->execute([$court]);
        if ($d = $stDisp->fetch(PDO::FETCH_ASSOC)) {
            $display = [
                'managed'=>true,
                'active_day'=>max(1,(int)($d['hari_aktif'] ?? 1)),
                'preview_day'=>max(0,(int)($d['hari_preview'] ?? 0)),
                'preview_enabled'=>!empty($d['preview_enabled']) && (int)($d['hari_preview'] ?? 0)>0,
                'hide_done'=>!empty($d['hide_selesai']),
                'max_queue'=>max(0,(int)($d['max_antrian'] ?? 0)),
                'updated_at'=>(string)($d['updated_at'] ?? ''),
            ];
        }
    } catch (Throwable $e) {}

    $activeDay = (int)$display['active_day'];
    $dayParams = $activeDay > 0 ? [$court,$activeDay] : [$court];

    $stateRows=[];
    try {
        $sql="SELECT ps.rundown_id,ps.status
              FROM panitera_assignment_state ps
              INNER JOIN rundown_detail rd ON rd.id=ps.rundown_id AND rd.court=ps.court_id
              WHERE ps.court_id=?" . ($activeDay>0 ? " AND rd.hari=?" : "") . "
                AND ps.status IN ('active','done','skipped')";
        $st=$pdo->prepare($sql); $st->execute($dayParams);
        $stateRows=$st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {}

    $doneIds=[]; $skippedIds=[]; $activeIds=[];
    foreach ($stateRows as $s) {
        $rid=(int)($s['rundown_id']??0); if($rid<=0) continue;
        $status=strtolower(trim((string)($s['status']??'')));
        if($status==='done') $doneIds[]=$rid;
        elseif($status==='skipped') $skippedIds[]=$rid;
        elseif($status==='active') $activeIds[]=$rid;
    }

    $frontRows=[];
    $limit=$display['max_queue']>0 ? min(160,max(30,(int)$display['max_queue']+8)) : 60;
    try {
        $sql="SELECT rd.id,rd.hari,rd.urutan,rd.nama_kategori,rd.jenis_lomba,
                    rd.keterangan_partai,rd.atlet_merah,rd.atlet_putih,
                    rd.kontingen_merah,rd.kontingen_putih,rd.durasi_menit,
                    COALESCE(ps.status,'queued') AS assignment_status
              FROM rundown_detail rd
              LEFT JOIN panitera_assignment_state ps ON ps.court_id=rd.court AND ps.rundown_id=rd.id
              WHERE rd.court=?" . ($activeDay>0 ? " AND rd.hari=?" : "") . "
                AND COALESCE(ps.status,'queued') NOT IN ('done','skipped')
              ORDER BY rd.hari ASC,rd.urutan ASC,rd.id ASC
              LIMIT " . (int)$limit;
        $st=$pdo->prepare($sql); $st->execute($dayParams);
        $frontRows=$st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        $sql="SELECT rd.id,rd.hari,rd.urutan,rd.nama_kategori,rd.jenis_lomba,
                    rd.keterangan_partai,rd.atlet_merah,rd.atlet_putih,
                    rd.kontingen_merah,rd.kontingen_putih,rd.durasi_menit,
                    'queued' AS assignment_status
              FROM rundown_detail rd
              WHERE rd.court=?" . ($activeDay>0 ? " AND rd.hari=?" : "") . "
              ORDER BY rd.hari ASC,rd.urutan ASC,rd.id ASC
              LIMIT " . (int)$limit;
        $st=$pdo->prepare($sql); $st->execute($dayParams);
        $frontRows=$st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    $playable=[];
    foreach($frontRows as $row){
        if(officialApiIsBye($row)) continue;
        $playable[]=$row;
        if(count($playable)>=2) break;
    }
    $current=$playable[0]??null; $next=$playable[1]??null;

    $formatRow=static function(?array $row): ?array {
        if(!$row) return null;
        return [
            'id'=>(int)$row['id'],'hari'=>max(1,(int)($row['hari']??1)),'urutan'=>(int)($row['urutan']??0),
            'nama_kategori'=>(string)($row['nama_kategori']??''),'jenis_lomba'=>(string)($row['jenis_lomba']??''),
            'keterangan_partai'=>(string)($row['keterangan_partai']??''),'durasi_menit'=>(int)($row['durasi_menit']??0),
            'merah'=>officialApiDisplayName((string)($row['atlet_merah']??'-'),(string)($row['kontingen_merah']??'')),
            'putih'=>officialApiDisplayName((string)($row['atlet_putih']??'-'),(string)($row['kontingen_putih']??'')),
        ];
    };

    $totalPartai=0;
    try {
        $sql="SELECT COUNT(*) FROM rundown_detail rd WHERE rd.court=?" . ($activeDay>0 ? " AND rd.hari=?" : "");
        $st=$pdo->prepare($sql); $st->execute($dayParams); $totalPartai=(int)$st->fetchColumn();
    } catch(Throwable $e) {}

    $payload=[
        'status'=>'success','court'=>$court,'server_ms'=>(int)round(microtime(true)*1000),'cache'=>'miss',
        'display'=>$display,'total_partai'=>$totalPartai,'total_selesai'=>count(array_unique($doneIds)),
        'done_ids'=>array_values(array_unique($doneIds)),'skipped_ids'=>array_values(array_unique($skippedIds)),
        'active_ids'=>array_values(array_unique($activeIds)),'current'=>$formatRow($current),'next'=>$formatRow($next),
    ];
    $json=json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    if($json===false) throw new RuntimeException('Gagal membentuk response.');
    officialApiWriteCache($cacheFile,$json);
    echo $json;
} catch(Throwable $e) {
    http_response_code(500);
    echo json_encode(['status'=>'error','message'=>'Status jadwal belum dapat dibaca.'],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
}
