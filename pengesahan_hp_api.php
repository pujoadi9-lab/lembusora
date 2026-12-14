<?php
// MASSKENSHI PENGESAHAN HP COURT V1.11 SAFE JSON RESPONSE - API (basis V1.8)

declare(strict_types=1);
// V1.11: isolate unexpected output and preserve machine-readable API responses.
$ph111BufferBase = ob_get_level();
ob_start();
$ph111Sent = false;
$ph111ScanSaved = false;
$ph111Ref = substr(hash('sha256', uniqid('ph', true)), 0, 12);
ini_set('display_errors', '0');

function ph111CleanOutput(): void {
    global $ph111BufferBase, $ph111Ref;
    $noise = 0;
    while (ob_get_level() > $ph111BufferBase) {
        $len = ob_get_length();
        if ($len !== false) $noise += $len;
        if (!ob_end_clean()) break;
    }
    if ($noise > 0) error_log('[PENGESAHAN HP V1.11 '.$ph111Ref.'] unexpected output bytes='.$noise);
}
function phOut(array $data,int $http=200): never {
    global $ph111Sent, $ph111Ref, $ph111ScanSaved;
    if (($data['status']??'') !== 'success') $data['ref'] = $ph111Ref;
    $json = json_encode($data, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_INVALID_UTF8_SUBSTITUTE);
    if ($json === false) {
        error_log('[PENGESAHAN HP V1.11 '.$ph111Ref.'] JSON: '.json_last_error_msg());
        $http = $ph111ScanSaved ? 200 : 500;
        $json = json_encode($ph111ScanSaved
            ? ['status'=>'success','message'=>'Pengesahan tersimpan. Daftar pengesahan perlu dimuat ulang.','summary_stale'=>true,'ref'=>$ph111Ref]
            : ['status'=>'error','code'=>'RESPONSE_ENCODING','message'=>'Respons server gagal dibentuk. Periksa daftar pengesahan sebelum mengulang scan.','ref'=>$ph111Ref]);
    }
    ph111CleanOutput();
    if (!headers_sent()) {
        http_response_code($http);
        header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    }
    $ph111Sent = true;
    echo $json;
    exit;
}
register_shutdown_function(static function(): void {
    global $ph111Sent, $ph111Ref, $ph111ScanSaved;
    if ($ph111Sent) return;
    $err = error_get_last();
    error_log('[PENGESAHAN HP V1.11 '.$ph111Ref.'] unexpected termination: '.($err ? basename($err['file']).':'.$err['line'].' type='.$err['type'] : 'no response'));
    phOut($ph111ScanSaved
        ? ['status'=>'success','message'=>'Pengesahan tersimpan. Daftar pengesahan perlu dimuat ulang.','summary_stale'=>true,'ref'=>$ph111Ref]
        : ['status'=>'error','code'=>'SERVER_ABORTED','message'=>'Server berhenti sebelum konfirmasi scan. Periksa daftar pengesahan sebelum mengulang scan.'], $ph111ScanSaved ? 200 : 500);
});

function phLaptopAuth(): bool {
    return !empty($_SESSION['admin_logged_in']) || !empty($_SESSION['panitera_logged_in']);
}

function phCurrentPayload(array $row): array {
    return [
        'rundown_id'=>(int)($row['id']??0),
        'court_id'=>(int)($row['court']??0),
        'hari'=>(int)($row['hari']??1),
        'urutan'=>(int)($row['urutan']??0),
        'kelas_id'=>(int)($row['master_kelas_id']??0),
        'kategori'=>(string)($row['nama_kategori']??''),
        'jenis_lomba'=>(string)($row['jenis_lomba']??''),
        'keterangan_partai'=>(string)($row['keterangan_partai']??''),
        'merah'=>(string)($row['atlet_merah']??''),
        'kontingen_merah'=>(string)($row['kontingen_merah']??''),
        'putih'=>(string)($row['atlet_putih']??''),
        'kontingen_putih'=>(string)($row['kontingen_putih']??''),
        'source'=>(string)($row['context_source']??''),
    ];
}

// V1.8: display-only snapshot enrichment. Original API contract and scan row unchanged.
// No drawing lookup, no roster inference, no additional writes.
function ph18DisplayPayload(PDO $pdo,array $row): array {
    $payload=phCurrentPayload($row);
    try {
        $rid=(int)$payload['rundown_id']; $court=(int)$payload['court_id'];
        if($rid<=0 || $court<=0) return $payload;
        $valid=static function(string $s): bool {
            $s=trim($s);
            return $s!=='' && $s!=='-' && preg_match('/^(?:(?:PASANGAN|ATLET|PESERTA|REGU|KONTINGEN)\s*#\s*\d+|BYE\b|PEMENANG\b|KALAH\b|LOSER\b|FINALIS\b|JUARA POOL\b|RUNNER[ -]?UP\b|MENUNGGU\b)/iu',$s)===0;
        };
        $isPair=stripos((string)$payload['kategori'],'pasangan')!==false;
        $isFullPair=static function(string $s): bool {return preg_match('/\S\s*(?:&|\bdan\b|\/|\n)\s*\S/iu',$s)===1;};
        $sides=[];
        foreach(['merah','putih'] as $side) {
            $name=trim((string)$payload[$side]); $team=trim((string)$payload['kontingen_'.$side]);
            // Leave unused corners and unresolved bracket dependencies alone.
            if($name==='' || $name==='-' || preg_match('/^(?:BYE|PEMENANG|KALAH|LOSER|FINALIS|JUARA POOL|RUNNER[ -]?UP|MENUNGGU)\b/iu',$name)===1) continue;
            if(!$valid($name) || !$valid($team) || ($isPair && !$isFullPair($name))) $sides[]=$side;
        }
        if(!$sides) return $payload;
        $st=$pdo->prepare('SELECT nama_merah,kontingen_merah,nama_putih,kontingen_putih FROM session_matras WHERE court_id=? AND peserta_id=? LIMIT 1');
        if(!$st || !$st->execute([$court,$rid])) return $payload;
        $snap=$st->fetch(PDO::FETCH_ASSOC);
        if(!is_array($snap)) return $payload;
        $display=$payload;
        foreach($sides as $side) {
            $tk='kontingen_'.$side;
            $old=trim((string)$payload[$side]); $oldTeam=trim((string)$payload[$tk]);
            $name=trim((string)($snap['nama_'.$side]??'')); $team=trim((string)($snap[$tk]??''));
            if(!$valid($name) || !$valid($team) || ($isPair && !$isFullPair($name))) continue;
            if($valid($oldTeam) && strcasecmp($oldTeam,$team)!==0) continue;
            if(!$valid($old) || ($isPair && !$isFullPair($old) && preg_match('/^'.preg_quote($old,'/').'\s*(?:&|\bdan\b|\/|\n)/iu',$name)===1)) {
                $display[$side]=$name; $display[$tk]=$team;
            } elseif(strcasecmp($old,$name)===0 && !$valid($oldTeam)) {
                $display[$tk]=$team;
            }
        }
        return $display;
    } catch (Throwable $ignored) {
        // Enrichment failure must never interrupt pairing, status or a saved scan.
        return $payload;
    }
}

function phSummaryFromCurrent(PDO $pdo,array $pair,array $row): array {
    $rid=(int)($row['id']??0);
    $court=(int)($row['court']??0);
    $items=($rid>0&&$court>0)?mkPhPengesahanItems($pdo,$rid,$court):[];
    $fresh=mkPhDeviceIsFresh($pair['active_seen_at']??null);
    return [
        'current'=>ph18DisplayPayload($pdo,$row),
        'items'=>$items,
        'counts'=>mkPhCategoryCounts($items),
        'device'=>[
            'connected'=>!empty($pair['active_device_hash']) && $fresh,
            'label'=>(string)($pair['active_device_label']??''),
            'last_seen'=>(string)($pair['active_seen_at']??''),
            'fresh'=>$fresh,
        ]
    ];
}

function phSummary(PDO $pdo,array $pair): array {
    $row=mkPhCurrentRundown($pdo,$pair);
    $current=null;$items=[];$counts=['merah'=>0,'putih'=>0,'wasit'=>0];
    if($row){
        $rid=(int)$row['id'];$court=(int)$row['court'];
        $items=mkPhPengesahanItems($pdo,$rid,$court);
        $counts=mkPhCategoryCounts($items);
        $current=ph18DisplayPayload($pdo,$row);
    }
    $fresh=mkPhDeviceIsFresh($pair['active_seen_at']??null);
    return [
        'current'=>$current,
        'items'=>$items,
        'counts'=>$counts,
        'device'=>[
            'connected'=>!empty($pair['active_device_hash']) && $fresh,
            'label'=>(string)($pair['active_device_label']??''),
            'last_seen'=>(string)($pair['active_seen_at']??''),
            'fresh'=>$fresh,
        ]
    ];
}

$action=(string)($_GET['action']??$_POST['action']??'');

try{
    if(session_status()===PHP_SESSION_NONE) session_start();
    require_once __DIR__.'/config.php';
    require_once __DIR__.'/pengesahan_hp_core.php';
    if($action==='laptop_pair'){
        if(!phLaptopAuth()) phOut(['status'=>'error','message'=>'Sesi Admin/Panitera tidak valid.'],403);
        $court=max(1,(int)($_POST['court_id']??0));
        $seed=max(0,(int)($_POST['peserta_id']??0));
        if($seed>0){
            $st=$pdo->prepare("SELECT 1 FROM rundown_detail WHERE id=? AND court=? LIMIT 1");
            $st->execute([$seed,$court]);
            if(!$st->fetchColumn()) throw new RuntimeException('Partai tidak sesuai Court aktif.');
        }
        $pair=mkPhPairByCourt($pdo,$court);
        $needsNew=!$pair || strtotime((string)($pair['expires_at']??''))<=time();
        if($needsNew){
            $token=bin2hex(random_bytes(32));
            $exp=date('Y-m-d H:i:s',time()+MK_PH_PAIR_HOURS*3600);
            $st=$pdo->prepare("INSERT INTO pengesahan_hp_court_session(court_id,pair_token,seed_rundown_id,expires_at)
                               VALUES(?,?,?,?)
                               ON DUPLICATE KEY UPDATE pair_token=VALUES(pair_token),seed_rundown_id=VALUES(seed_rundown_id),
                                   active_device_hash=NULL,active_device_label=NULL,active_seen_at=NULL,
                                   created_at=NOW(),expires_at=VALUES(expires_at)");
            $st->execute([$court,$token,$seed,$exp]);
            $pair=mkPhPairByCourt($pdo,$court);
        }else{
            $st=$pdo->prepare("UPDATE pengesahan_hp_court_session SET seed_rundown_id=?,expires_at=DATE_ADD(NOW(),INTERVAL 16 HOUR) WHERE id=?");
            $st->execute([$seed,(int)$pair['id']]);
            $pair=mkPhPairByCourt($pdo,$court);
        }
        if(!$pair) throw new RuntimeException('Pairing Court gagal dibuat.');
        $url=mkPhPublicBaseUrl().'/pengesahan_hp.php?pair='.rawurlencode((string)$pair['pair_token']);
        phOut(array_merge(['status'=>'success','pair_url'=>$url,'court_id'=>$court,'expires_at'=>$pair['expires_at']],phSummary($pdo,$pair)));
    }

    if($action==='laptop_status'){
        if(!phLaptopAuth()) phOut(['status'=>'error','message'=>'Sesi Admin/Panitera tidak valid.'],403);
        $court=max(1,(int)($_GET['court_id']??0));
        $pair=mkPhPairByCourt($pdo,$court);
        if(!$pair || strtotime((string)$pair['expires_at'])<=time()) phOut(['status'=>'error','message'=>'Pairing belum dibuat.'],404);
        phOut(array_merge(['status'=>'success','court_id'=>$court],phSummary($pdo,$pair)));
    }

    $token=strtolower(trim((string)($_GET['pair']??$_POST['pair']??'')));
    $pair=mkPhPairByToken($pdo,$token);
    if(!$pair) phOut(['status'=>'error','code'=>'PAIR_EXPIRED','message'=>'QR pairing tidak valid atau sudah kedaluwarsa.'],410);
    $deviceHash=mkPhDeviceHash();

    if($action==='takeover'){
        $claim=mkPhClaimDevice($pdo,$token,$deviceHash,mkPhDeviceLabel(),true);
        phOut(['status'=>'success','message'=>'HP ini sekarang menjadi perangkat aktif Court.','court_id'=>(int)$pair['court_id']]);
    }

    // Semua aksi phone selain takeover wajib menjadi perangkat aktif.
    // V1.2 FAST SCAN: last_seen hanya ditulis oleh heartbeat; status/scan cukup verifikasi hash.
    // Ini menghilangkan UPDATE database tiap polling 2-3 detik dan tiap scan.
    try{
        $pair=mkPhVerifyActiveDevice($pdo,$pair,$deviceHash,$action==='heartbeat');
    }catch(RuntimeException $e){
        if($e->getMessage()==='DEVICE_REPLACED') phOut(['status'=>'error','code'=>'DEVICE_REPLACED','message'=>'Sesi Court sudah dipindahkan ke HP lain.'],409);
        throw $e;
    }

    if($action==='heartbeat'){
        phOut(['status'=>'success','court_id'=>(int)$pair['court_id'],'server_time'=>time()]);
    }

    if($action==='status'){
        phOut(array_merge(['status'=>'success','court_id'=>(int)$pair['court_id']],phSummary($pdo,$pair)));
    }

    if($action==='scan'){
        if(($_SERVER['REQUEST_METHOD']??'GET')!=='POST') phOut(['status'=>'error','message'=>'Method tidak diizinkan.'],405);
        $barcode=trim((string)($_POST['barcode']??''));
        $row=mkPhCurrentRundown($pdo,$pair);
        if(!$row) throw new RuntimeException('Belum ada partai aktif pada Court ini.');
        // Context lock: rundown wajib tetap berada pada Court pairing.
        if((int)($row['court']??0)!==(int)$pair['court_id']) throw new RuntimeException('Konteks Court berubah. Scan dibatalkan.');
        $result=mkPhProcessBarcode($pdo,$row,$barcode);
        // V1.2 FAST SCAN: gunakan row current yang sudah tervalidasi; jangan query current dua kali.
        $ph111ScanSaved = true; // Core has returned success, do not treat summary failure as rejection.
        try {
            $summary=phSummaryFromCurrent($pdo,$pair,$row);
        } catch(Throwable $e) {
            error_log('[PENGESAHAN HP V1.11 '.$ph111Ref.'] summary after scan: '.get_class($e).' '.basename($e->getFile()).':'.$e->getLine());
            phOut(['status'=>'success','message'=>$result['message'].' Daftar pengesahan perlu dimuat ulang.','scan'=>$result,'summary_stale'=>true,'ref'=>$ph111Ref]);
        }
        phOut(array_merge(['status'=>'success','message'=>$result['message'],'scan'=>$result],$summary));
    }

    phOut(['status'=>'error','message'=>'Aksi tidak dikenal.'],400);
}catch(Throwable $e){
    error_log('[PENGESAHAN HP V1.11 '.$ph111Ref.'] '.get_class($e).' '.basename($e->getFile()).':'.$e->getLine().' '.$e->getMessage());
    if ($e instanceof RuntimeException && !($e instanceof PDOException)) {
        phOut(['status'=>'error','code'=>'VALIDATION_REJECTED','message'=>$e->getMessage()],400);
    }
    phOut(['status'=>'error','code'=>'SERVER_ERROR','message'=>'Server gagal memproses permintaan. Periksa daftar pengesahan sebelum mengulang scan.'],500);
}