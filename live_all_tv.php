<?php
// MASS KENSHI - LIVE ALL TV V4 PANITERA AUTHORITATIVE QUEUE (READ ONLY)
// Status actual ACTIVE + bukti SAHKAN Embu; urutan hari, partai berikutnya, satu baris selesai.
// PUBLIC V1 - dapat dibuka tanpa login admin; tetap READ ONLY.
// - 3 Layar TV tetap memakai layar_tv.php existing.
// - Panel TV dinaikkan/dirapatkan ke atas.
// - Ruang bawah dipakai Urutan Main Court 1-3 secara compact.
// - Header menampilkan Nama Kejuaraan, Tempat/Tanggal, dan Waktu Pelaksanaan.
// - READ ONLY: tidak INSERT/UPDATE/DELETE dan tidak mengubah fungsi layar_tv.php.
// PUBLIC V1:
// Halaman ini sengaja dapat diakses tanpa login.
// Tetap READ ONLY: hanya membaca data untuk tampilan Live All TV.
require_once __DIR__ . '/config.php';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('X-Frame-Options: SAMEORIGIN');

function liveAllIsBye($m, $p, $jenis = '', $kategori = ''): bool {
    $m = strtoupper(trim((string)$m));
    $p = strtoupper(trim((string)$p));
    $jenis = strtolower(trim((string)$jenis));
    $kategori = strtolower(trim((string)$kategori));
    if (strpos($m, 'BYE') !== false || strpos($p, 'BYE') !== false) return true;
    $isEmbu = (strpos($jenis, 'embu') !== false || strpos($kategori, 'embu') !== false);
    if ($isEmbu) return ($m === '' || $m === '-');
    return ($m === '' || $m === '-' || $p === '' || $p === '-');
}

// V4: read-only replica of the Panitera dependency predicates (V50.35).
function liveAllV4DeCrossExtractGameId(string $text): int {
    if (preg_match('/\\bG-?\\s*(\\d+)\\b/i', $text, $m)) return (int)$m[1];
    return 0;
}

function liveAllV4DeCrossIsPlaceholder($name): bool {
    $name = trim((string)$name);
    return (bool)preg_match('/^(?:Pemenang|Kalah)\\s+G-?\\s*\\d+$/i', $name);
}

function liveAllV4DeCrossIsBye($name): bool {
    $name = trim((string)$name);
    if ($name === '' || $name === '-') return true;
    return stripos($name, 'BYE') !== false;
}

// ============================================================================
// C1 - GAME DEPENDENCY LOCK
// Mencegah game turunan dimainkan sebelum sumbernya benar-benar menghasilkan
// pemenang/kalah. BYE dianggap selesai otomatis dan tidak perlu dimainkan.
// ============================================================================
function liveAllV4GameGateCrossDependencies(): array {
    return [
        5 => [1, 3],
        6 => [2, 4],
        7 => [1, 2],
        8 => [3, 4],
        9 => [7, 5],
        10 => [6, 8],
        11 => [7, 8],
        12 => [9, 10],
        13 => [12, 11],
        14 => [11, 13],
        15 => [14],
    ];
}

function liveAllV4GameGatePlaceholderRefs(string $value): array {
    $refs = [];
    if (preg_match_all('/(?:Pemenang|Kalah)\\s+G-?\\s*(\\d+)/i', $value, $m)) {
        foreach ($m[1] as $n) $refs[] = (int)$n;
    }
    return array_values(array_unique(array_filter($refs, fn($n) => $n > 0)));
}

function liveAllV4GameGatePairResolved(array $pair, ?array $score): bool {
    $r = trim((string)($pair['r'] ?? ''));
    $b = trim((string)($pair['b'] ?? ''));
    if ($r === '' || $b === '' || liveAllV4DeCrossIsPlaceholder($r) || liveAllV4DeCrossIsPlaceholder($b)) return false;

    $rBye = liveAllV4DeCrossIsBye($r);
    $bBye = liveAllV4DeCrossIsBye($b);
    if ($rBye xor $bBye) return true;     // BYE = lolos otomatis
    if ($rBye && $bBye) return false;

    if (!$score || $score['r'] === null || $score['b'] === null) return false;
    return (float)$score['r'] !== (float)$score['b']; // hasil harus punya pemenang
}

function liveAllV4GameGateEvaluateRow(array $row, array $pairMap, array $scoreMap, bool $isDouble): array {
    $g = liveAllV4DeCrossExtractGameId((string)($row['keterangan_partai'] ?? ''));
    $label = $g > 0 ? ('G-' . $g) : ('Partai #' . (int)($row['urutan'] ?? 0));
    $base = [
        'ready' => true,
        'game_id' => $g,
        'label' => $label,
        'waiting_games' => [],
        'reason' => '',
        'auto' => false,
        'not_required' => false,
    ];
    if ($g <= 0) return $base;

    $r = trim((string)($row['atlet_merah'] ?? ''));
    $b = trim((string)($row['atlet_putih'] ?? ''));

    if ($isDouble) {
        $depsMap = liveAllV4GameGateCrossDependencies();
        $waiting = [];
        foreach (($depsMap[$g] ?? []) as $dep) {
            if (!liveAllV4GameGatePairResolved($pairMap[$dep] ?? [], $scoreMap[$dep] ?? null)) $waiting[] = $dep;
        }
        if ($waiting) {
            $games = implode(', ', array_map(fn($n) => 'G-' . $n, $waiting));
            return array_merge($base, [
                'ready' => false,
                'waiting_games' => $waiting,
                'reason' => $label . ' belum dapat dimainkan. Selesaikan ' . $games . ' terlebih dahulu.'
            ]);
        }

        // Reset final G-15 hanya dimainkan jika sisi Loser Bracket (PUTIH) menang G-14.
        if ($g === 15) {
            $g14Score = $scoreMap[14] ?? null;
            if (!$g14Score || $g14Score['r'] === null || $g14Score['b'] === null || (float)$g14Score['r'] === (float)$g14Score['b']) {
                return array_merge($base, [
                    'ready' => false,
                    'waiting_games' => [14],
                    'reason' => 'G-15 belum dapat dimainkan. Selesaikan G-14 terlebih dahulu.'
                ]);
            }
            if ((float)$g14Score['r'] > (float)$g14Score['b']) {
                return array_merge($base, [
                    'ready' => false,
                    'not_required' => true,
                    'reason' => 'G-15 tidak perlu dimainkan karena juara Winner Bracket memenangkan G-14. Final selesai di G-14.'
                ]);
            }
        }
    }

    $placeholderRefs = array_values(array_unique(array_merge(
        liveAllV4GameGatePlaceholderRefs($r),
        liveAllV4GameGatePlaceholderRefs($b)
    )));
    if ($placeholderRefs) {
        $games = implode(', ', array_map(fn($n) => 'G-' . $n, $placeholderRefs));
        return array_merge($base, [
            'ready' => false,
            'waiting_games' => $placeholderRefs,
            'reason' => $label . ' belum dapat dimainkan karena peserta masih menunggu hasil ' . $games . '.'
        ]);
    }

    $rBye = liveAllV4DeCrossIsBye($r);
    $bBye = liveAllV4DeCrossIsBye($b);
    if ($rBye xor $bBye) {
        return array_merge($base, [
            'ready' => false,
            'auto' => true,
            'reason' => $label . ' adalah BYE dan tidak perlu dimainkan. Peserta lolos otomatis ke game berikutnya.'
        ]);
    }
    if ($rBye && $bBye) {
        return array_merge($base, [
            'ready' => false,
            'auto' => true,
            'reason' => $label . ' belum memiliki pasangan pertandingan yang valid.'
        ]);
    }

    return $base;
}


// No writes and no inclusion of input_penilaian.php (which has side effects).
function liveAllV4GateMap(PDO $pdo, array $rows): array {
    $ids=[];
    foreach ($rows as $r) {
        if (liveAllV4DeCrossExtractGameId((string)($r['keterangan_partai']??''))>0) {
            $kid=(int)($r['master_kelas_id']??0);
            if ($kid>0) $ids[$kid]=$kid;
        }
    }
    if (!$ids) return [];
    $ids=array_values($ids); $ph=implode(',',array_fill(0,count($ids),'?'));
    $st=$pdo->prepare("SELECT rd.id,rd.master_kelas_id,rd.keterangan_partai,rd.atlet_merah,rd.atlet_putih,mk.sistem_pertandingan
        FROM rundown_detail rd LEFT JOIN master_kelas mk ON mk.id=rd.master_kelas_id
        WHERE rd.master_kelas_id IN ($ph) ORDER BY rd.master_kelas_id,rd.hari,rd.urutan,rd.id");
    $st->execute($ids); $global=$st->fetchAll(PDO::FETCH_ASSOC)?:[];
    $pairs=[]; $double=[]; $scores=[];
    foreach ($global as $r) {
        $kid=(int)$r['master_kelas_id'];
        $sys=strtolower(trim((string)($r['sistem_pertandingan']??'')));
        if (strpos($sys,'double')!==false || strpos($sys,'ganda')!==false) $double[$kid]=true;
        $g=liveAllV4DeCrossExtractGameId((string)$r['keterangan_partai']);
        if ($g>0 && !isset($pairs[$kid][$g])) $pairs[$kid][$g]=['r'=>trim((string)$r['atlet_merah']),'b'=>trim((string)$r['atlet_putih'])];
    }
    $st=$pdo->prepare("SELECT DISTINCT kelas_id FROM hasil_drawing WHERE kelas_id IN ($ph) AND UPPER(COALESCE(babak,''))='DOUBLE_ELIM'");
    $st->execute($ids);
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $kid) $double[(int)$kid]=true;
    $st=$pdo->prepare("SELECT kelas_id,match_id,skor_merah,skor_putih FROM log_skor_bagan WHERE kelas_id IN ($ph)");
    $st->execute($ids);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $g=liveAllV4DeCrossExtractGameId((string)$r['match_id']);
        if ($g<=0) continue;
        $scores[(int)$r['kelas_id']][$g]=[
            'r'=>($r['skor_merah']===null||$r['skor_merah']==='')?null:(float)$r['skor_merah'],
            'b'=>($r['skor_putih']===null||$r['skor_putih']==='')?null:(float)$r['skor_putih']];
    }
    $out=[];
    foreach ($rows as $r) {
        $kid=(int)$r['master_kelas_id'];
        $out[(int)$r['id']]=liveAllV4GameGateEvaluateRow($r,$pairs[$kid]??[],$scores[$kid]??[],!empty($double[$kid]));
    }
    return $out;
}

function liveAllV4IsEmbu(array $r): bool {
    $jenis=strtolower(trim((string)($r['jenis_lomba']??'')));
    $kat=strtolower(trim((string)($r['nama_kategori']??'')));
    return strpos($jenis,'embu')!==false || strpos($kat,'embu')!==false;
}

function liveAllV4IsComplete(array $r): bool {
    if (strtolower(trim((string)($r['assignment_status']??'')))==='done') return true;
    if (!liveAllV4IsEmbu($r)) return false;
    $sys=strtolower(trim((string)($r['sistem_pertandingan']??'')));
    $white=trim((string)($r['atlet_putih']??''));
    // Exact same two-corner definition as save_embu_score V34.
    $two=(strpos($sys,'double')!==false || strpos($sys,'eliminasi ganda')!==false) && $white!=='' && $white!=='-';
    return $two ? (!empty($r['sah_merah']) && !empty($r['sah_putih'])) : !empty($r['sah_merah']);
}

// Pure display selection. Rows ordered by day, order and stable unique rundown ID.
function liveAllV4SelectQueue(array $rows,array $gates): array {
    $pending=[]; $completed=[]; $active=[];
    foreach ($rows as $i=>$r) {
        $status=strtolower(trim((string)($r['assignment_status']??'queued')));
        if ($status==='skipped' || (int)($r['master_kelas_id']??0)<=0 || liveAllIsBye($r['atlet_merah']??'', $r['atlet_putih']??'', $r['jenis_lomba']??'', $r['nama_kategori']??'')) continue;
        if (liveAllV4IsComplete($r)) {
            $r['_live_status']='SELESAI'; $completed[$i]=$r; continue;
        }
        $gate=$gates[(int)$r['id']]??['ready'=>true];
        if ($status!=='active' && (!empty($gate['not_required']) || !empty($gate['auto']))) continue;
        $pending[$i]=$r;
        if ($status==='active') $active[$i]=$r;
    }
    $activeIndex=null;
    // Never promote QUEUED to BERTANDING. The session pointer is used to select
    // the genuinely called row if multiple ACTIVE records exist.
    foreach ($active as $i=>$r) if (!empty($r['session_match'])) { $activeIndex=$i; break; }
    if ($activeIndex===null && count($active)===1) $activeIndex=array_key_first($active);
    // Keep the most recently completed row visible, rather than silently hiding it.
    $doneIndex=null; $doneTime='';
    foreach ($completed as $i=>$r) {
        $time=max((string)($r['finished_at']??''),(string)($r['sah_at']??''));
        if (!empty($r['session_match']) && $activeIndex===null) { $doneIndex=$i; break; }
        if ($doneIndex===null || $time>=$doneTime) { $doneIndex=$i; $doneTime=$time; }
    }
    $out=[];
    if ($doneIndex!==null) $out[]=$completed[$doneIndex];
    if ($activeIndex!==null) {
        $r=$pending[$activeIndex]; $r['_live_status']='BERTANDING'; $out[]=$r; unset($pending[$activeIndex]);
    }
    $anchor=$activeIndex??$doneIndex;
    if ($anchor!==null) {
        // Same forward-then-wrap order as finish_assignment in Panitera.
        $after=[];$before=[];
        foreach ($pending as $i=>$r) { if ($i>$anchor) $after[$i]=$r; else $before[$i]=$r; }
        $pending=$after+$before;
    }
    $next=null;
    foreach ($pending as $i=>$r) {
        if (strtolower(trim((string)($r['assignment_status']??'')))==='active') continue;
        if (!empty(($gates[(int)$r['id']]??['ready'=>true])['ready'])) { $next=$i; break; }
    }
    if ($next!==null) {
        $r=$pending[$next];$r['_live_status']='BERIKUTNYA';$out[]=$r;unset($pending[$next]);
    }
    foreach ($pending as $r) { $r['_live_status']='MENUNGGU';$out[]=$r; }
    $out=array_slice($out,0,5);
    // Keep the original public queue fields only; no internal approval timestamps.
    $fields=array_flip(['id','court','hari','urutan','master_kelas_id','nama_kategori','jenis_lomba','keterangan_partai','atlet_merah','atlet_putih','kontingen_merah','kontingen_putih','assignment_status','_live_status']);
    return array_map(static fn($r)=>array_intersect_key($r,$fields),$out);
}

function liveAllQueue(PDO $pdo, int $court): array {
    // One read-only query ties scores and assignments to the exact Court + rundown + class.
    // Do not silently invent queued/active status when the authoritative tables are unavailable.
    $st=$pdo->prepare("SELECT rd.id,rd.court,rd.hari,rd.urutan,rd.master_kelas_id,
        COALESCE(mk.nama_kategori,'') nama_kategori,COALESCE(mk.jenis_lomba,'') jenis_lomba,
        COALESCE(mk.sistem_pertandingan,'') sistem_pertandingan,
        COALESCE(rd.keterangan_partai,'') keterangan_partai,
        COALESCE(rd.atlet_merah,'') atlet_merah,COALESCE(rd.atlet_putih,'') atlet_putih,
        COALESCE(rd.kontingen_merah,'') kontingen_merah,COALESCE(rd.kontingen_putih,'') kontingen_putih,
        COALESCE(ps.status,'queued') assignment_status,ps.finished_at,
        COALESCE(sa.sah_merah,0) sah_merah,COALESCE(sa.sah_putih,0) sah_putih,sa.sah_at,
        CASE WHEN sm.peserta_id=rd.id THEN 1 ELSE 0 END session_match
        FROM rundown_detail rd LEFT JOIN master_kelas mk ON mk.id=rd.master_kelas_id
        LEFT JOIN panitera_assignment_state ps ON ps.court_id=rd.court AND ps.rundown_id=rd.id
        LEFT JOIN session_matras sm ON sm.court_id=rd.court AND sm.peserta_id=rd.id
        LEFT JOIN (SELECT court_id,peserta_id,kelas_id,
            MAX(CASE WHEN sudut='merah' THEN 1 ELSE 0 END) sah_merah,
            MAX(CASE WHEN sudut='putih' THEN 1 ELSE 0 END) sah_putih,MAX(disahkan_at) sah_at
            FROM penilaian_embu_disahkan WHERE court_id=? GROUP BY court_id,peserta_id,kelas_id) sa
          ON sa.court_id=rd.court AND sa.peserta_id=rd.id AND sa.kelas_id=rd.master_kelas_id
        WHERE rd.court=? AND rd.master_kelas_id>0 ORDER BY rd.hari ASC,rd.urutan ASC,rd.id ASC");
    $st->execute([$court,$court]);
    $rows=$st->fetchAll(PDO::FETCH_ASSOC)?:[];
    // Dependency queries only for unfinished, playable candidates. No per-row query.
    $candidates=array_values(array_filter($rows,static function($r){
        return ($r['assignment_status']??'')!=='skipped' && !liveAllV4IsComplete($r) && !liveAllIsBye($r['atlet_merah'],$r['atlet_putih'],$r['jenis_lomba'],$r['nama_kategori']);
    }));
    return liveAllV4SelectQueue($rows,liveAllV4GateMap($pdo,$candidates));
}

// ============================================================================
// V3 IDENTITAS KEJUARAAN — READ ONLY
// ============================================================================
// Mengambil identitas dari sumber existing MassKenshi.
// Tidak melakukan perubahan database.
$liveAllNamaKejuaraan = 'KEJUARAAN SHORINJI KEMPO';
$liveAllLokasiTanggal = '';
$liveAllJamMulai = '';
$liveAllJamSelesai = '';

try {
    $stIdentity = $pdo->query("
        SELECT setting_key, setting_value
        FROM pengaturan_sistem
        WHERE setting_key IN (
            'nama_kejuaraan',
            'lokasi_tanggal',
            'lokasi_kejuaraan',
            'tempat_kejuaraan',
            'tanggal_kejuaraan'
        )
    ");

    $identityMap = [];
    if ($stIdentity) {
        while ($rIdentity = $stIdentity->fetch(PDO::FETCH_ASSOC)) {
            $identityMap[(string)($rIdentity['setting_key'] ?? '')] =
                trim((string)($rIdentity['setting_value'] ?? ''));
        }
    }

    if (!empty($identityMap['nama_kejuaraan'])) {
        $liveAllNamaKejuaraan = $identityMap['nama_kejuaraan'];
    }

    if (!empty($identityMap['lokasi_tanggal'])) {
        $liveAllLokasiTanggal = $identityMap['lokasi_tanggal'];
    } else {
        $lokasiParts = [];
        $tempat = $identityMap['lokasi_kejuaraan']
            ?? ($identityMap['tempat_kejuaraan'] ?? '');
        $tanggal = $identityMap['tanggal_kejuaraan'] ?? '';

        if (trim((string)$tempat) !== '') $lokasiParts[] = trim((string)$tempat);
        if (trim((string)$tanggal) !== '') $lokasiParts[] = trim((string)$tanggal);

        $liveAllLokasiTanggal = implode(' · ', $lokasiParts);
    }
} catch (Throwable $e) {
    // Fallback tetap aman: gunakan nilai default.
}

try {
    $stJam = $pdo->query("
        SELECT jam_mulai, jam_selesai
        FROM config_jadwal
        WHERE id = 1
        LIMIT 1
    ");
    if ($stJam && ($rJam = $stJam->fetch(PDO::FETCH_ASSOC))) {
        $liveAllJamMulai = trim((string)($rJam['jam_mulai'] ?? ''));
        $liveAllJamSelesai = trim((string)($rJam['jam_selesai'] ?? ''));
    }
} catch (Throwable $e) {
    // Fallback kosong bila struktur config_jadwal berbeda.
}

$liveAllWaktuPelaksanaan = '';
if ($liveAllJamMulai !== '' || $liveAllJamSelesai !== '') {
    if ($liveAllJamMulai !== '' && $liveAllJamSelesai !== '') {
        $liveAllWaktuPelaksanaan = $liveAllJamMulai . ' - ' . $liveAllJamSelesai . ' WIB';
    } else {
        $liveAllWaktuPelaksanaan = ($liveAllJamMulai ?: $liveAllJamSelesai) . ' WIB';
    }
}

if (($_GET['action'] ?? '') === 'queue') {
    header('Content-Type: application/json; charset=UTF-8');
    $court = max(1, min(3, (int)($_GET['court'] ?? 1)));
    try {
        echo json_encode(['status'=>'success','court'=>$court,'rows'=>liveAllQueue($pdo,$court)], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(['status'=>'error','message'=>'Status Panitera sementara tidak dapat dibaca.','rows'=>[]]);
    }
    exit;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>LIVE ALL TV - MASS KENSHI</title>
<style>
:root{--bg:#020617;--panel:#0b1120;--line:#1e293b;--cyan:#22d3ee;--muted:#64748b;--gold:#fbbf24}
*{box-sizing:border-box}
html,body{margin:0;width:100%;height:100%;background:var(--bg);color:#fff;font-family:Inter,Segoe UI,Arial,sans-serif;overflow:hidden}
body{display:flex;flex-direction:column}
.topbar{min-height:66px;flex:0 0 66px;display:grid;grid-template-columns:auto minmax(320px,1fr) auto;align-items:center;gap:10px;padding:7px 12px;border-bottom:1px solid var(--line);background:linear-gradient(180deg,#0f172a,#07101e)}
.brand{display:flex;align-items:center;gap:9px;min-width:0}.dot{width:8px;height:8px;border-radius:50%;background:#10b981;box-shadow:0 0 0 4px rgba(16,185,129,.10);flex:0 0 8px}
.title{font-size:12px;font-weight:950;letter-spacing:.13em;white-space:nowrap}.event-center{min-width:0;display:flex;justify-content:center}.event-box{width:min(100%,880px);border:1px solid #243244;border-radius:10px;background:linear-gradient(180deg,rgba(11,17,32,.96),rgba(2,6,23,.96));box-shadow:inset 0 1px 0 rgba(255,255,255,.03);padding:7px 14px;text-align:center}.event-name{font-size:14px;line-height:1.15;font-weight:950;letter-spacing:.055em;text-transform:uppercase;white-space:pre-line;overflow:hidden}.event-meta{margin-top:3px;display:flex;align-items:center;justify-content:center;gap:12px;flex-wrap:wrap;font-size:8px;color:#94a3b8;font-weight:800;letter-spacing:.035em}.event-meta b{color:#e2e8f0}.live-label{font-size:8px;color:#22d3ee;font-weight:950;letter-spacing:.12em;white-space:nowrap}.sub{display:none}
.actions{display:flex;gap:6px;align-items:center}.btn{border:1px solid #334155;background:#111827;color:#cbd5e1;border-radius:8px;padding:5px 9px;font-size:9px;font-weight:900;cursor:pointer}.btn:hover{border-color:#0891b2;color:#67e8f9}
.dashboard{flex:1;min-height:0;display:grid;grid-template-rows:minmax(0,61fr) minmax(0,39fr);gap:5px;padding:4px 6px 6px;background:#020617}
.tv-grid,.queue-grid{min-height:0;display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:6px}
.tv-card,.queue-card{min-width:0;min-height:0;display:flex;flex-direction:column;border:1px solid #243244;border-radius:10px;overflow:hidden;background:#07101e;box-shadow:0 8px 22px rgba(0,0,0,.25)}
.tv-head,.queue-head{height:28px;flex:0 0 28px;display:flex;align-items:center;justify-content:center;gap:6px;border-bottom:1px solid #243244;background:#0f172a;color:#e2e8f0;font-size:9px;font-weight:950;letter-spacing:.12em}.court-no{color:#67e8f9}
.viewport{position:relative;flex:1;min-height:0;overflow:hidden;background:#020617}.stage{position:absolute;left:50%;top:50%;width:1600px;height:900px;transform-origin:center center}.stage iframe{display:block;width:1600px;height:900px;border:0;background:#020617}
.queue-head{justify-content:space-between;padding:0 9px}.queue-title{display:flex;align-items:center;gap:6px}.queue-live{font-size:8px;color:#34d399;letter-spacing:.08em}.queue-body{flex:1;min-height:0;overflow:hidden;padding:4px 6px 6px;display:flex;flex-direction:column;gap:3px}
.queue-row{display:grid;grid-template-columns:38px minmax(0,1fr) 88px;align-items:center;gap:6px;min-height:0;flex:1;border:1px solid #1e293b;border-radius:7px;background:rgba(15,23,42,.74);padding:4px 6px}
.queue-row.selesai{background:rgba(6,78,59,.24);border-color:rgba(52,211,153,.35);box-shadow:inset 3px 0 0 #10b981}.qstatus.selesai{color:#a7f3d0;border-color:#10b981;background:rgba(16,185,129,.12)}.queue-row.bertanding{background:rgba(127,29,29,.28);border-color:rgba(248,113,113,.32);box-shadow:inset 3px 0 0 #ef4444}.queue-row.berikutnya{background:rgba(30,64,175,.22);border-color:rgba(96,165,250,.28);box-shadow:inset 3px 0 0 #3b82f6}
.qno{font-size:11px;font-weight:950;color:#93c5fd;text-align:center}.qmain{min-width:0}.qcat{font-size:9px;font-weight:950;color:#f8fafc;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.qpartai{margin-top:1px;font-size:8px;font-weight:700;color:#64748b;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.qstatus{justify-self:end;min-width:80px;text-align:center;border-radius:999px;padding:4px 6px;font-size:7px;font-weight:950;letter-spacing:.06em;border:1px solid #475569;color:#cbd5e1}.qstatus.bertanding{color:#fecaca;border-color:#ef4444;background:rgba(239,68,68,.14)}.qstatus.berikutnya{color:#dbeafe;border-color:#3b82f6;background:rgba(59,130,246,.14)}.empty{height:100%;display:grid;place-items:center;color:#64748b;font-size:10px;font-weight:900;letter-spacing:.08em;text-transform:uppercase}
@media(max-width:950px){html,body{overflow:auto}.dashboard{display:block;padding:5px}.tv-grid,.queue-grid{grid-template-columns:1fr}.tv-card{height:56vw;min-height:320px;margin-bottom:6px}.queue-card{min-height:260px;margin-bottom:6px}.stage{top:0;transform-origin:top center}.topbar{position:sticky;top:0;z-index:10;min-height:78px;flex-basis:78px;padding:8px}.event-name{font-size:11px;max-height:30px}.event-meta{font-size:7px;gap:6px}.actions{flex-direction:column;gap:3px}.btn{padding:4px 6px;font-size:8px}.sub{display:none}.live-label{display:none}}
</style>
</head>
<body>
<header class="topbar">
  <div class="brand">
    <span class="dot"></span>
    <div class="title">LIVE ALL TV</div>
  </div>

  <div class="event-center">
    <div class="event-box">
      <div class="event-name"><?= htmlspecialchars($liveAllNamaKejuaraan, ENT_QUOTES, 'UTF-8') ?></div>
      <div class="event-meta">
        <span>📍  <?= htmlspecialchars($liveAllLokasiTanggal !== '' ? $liveAllLokasiTanggal : '-', ENT_QUOTES, 'UTF-8') ?></span>
        <span>🕘  <?= htmlspecialchars($liveAllWaktuPelaksanaan !== '' ? $liveAllWaktuPelaksanaan : '-', ENT_QUOTES, 'UTF-8') ?></span>
      </div>
    </div>
  </div>

  <div class="actions"><button class="btn" onclick="reloadAll()">↻ REFRESH ALL</button><button class="btn" onclick="toggleFullScreen()">⛶ FULLSCREEN</button></div>
</header>
<main class="dashboard">
  <section class="tv-grid">
    <?php for($court=1;$court<=3;$court++): ?>
    <article class="tv-card">
      <div class="tv-head">SCORE BOARD <span class="court-no">COURT <?= $court ?></span></div>
      <div class="viewport"><div class="stage"><iframe src="layar_tv.php?court_id=<?= $court ?>" title="Layar TV Court <?= $court ?>" allow="autoplay; fullscreen" loading="eager"></iframe></div></div>
    </article>
    <?php endfor; ?>
  </section>
  <section class="queue-grid">
    <?php for($court=1;$court<=3;$court++): ?>
    <article class="queue-card" data-queue-court="<?= $court ?>">
      <div class="queue-head"><span class="queue-title">URUTAN MAIN <span class="court-no">COURT <?= $court ?></span></span><span class="queue-live">● LIVE</span></div>
      <div class="queue-body"><div class="empty">Memuat urutan main...</div></div>
    </article>
    <?php endfor; ?>
  </section>
</main>
<script>
function fitStages(){document.querySelectorAll('.viewport').forEach(v=>{const s=v.querySelector('.stage');if(!s)return;const scale=Math.min(v.clientWidth/1600,v.clientHeight/900);s.style.transform='translate(-50%,-50%) scale('+scale+')';});}
function esc(v){return String(v??'').replace(/[&<>"']/g,m=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[m]));}
function renderQueue(court,rows){const card=document.querySelector('[data-queue-court="'+court+'"]');if(!card)return;const body=card.querySelector('.queue-body');if(!Array.isArray(rows)||!rows.length){body.innerHTML='<div class="empty">Semua penugasan selesai</div>';return;}body.innerHTML=rows.map(r=>{const st=String(r._live_status||'MENUNGGU').toUpperCase();const cls=st==='BERTANDING'?'bertanding':(st==='BERIKUTNYA'?'berikutnya':(st==='SELESAI'?'selesai':''));const partai=String(r.keterangan_partai||'').trim()||((r.atlet_merah||'')+(r.atlet_putih?' vs '+r.atlet_putih:''));return '<div class="queue-row '+cls+'"><div class="qno">#'+esc(r.urutan)+'</div><div class="qmain"><div class="qcat">'+esc(r.nama_kategori||'-')+'</div><div class="qpartai">'+esc(partai||'-')+'</div></div><div class="qstatus '+cls+'">'+esc(st)+'</div></div>';}).join('');}
const queueBusyV4=new Set();
async function pollQueue(court){if(queueBusyV4.has(court))return;queueBusyV4.add(court);const badge=document.querySelector('[data-queue-court="'+court+'"] .queue-live');try{const u='live_all_tv.php?action=queue&court='+encodeURIComponent(court)+'&_='+Date.now();const res=await fetch(u,{cache:'no-store',credentials:'same-origin'});const data=await res.json();if(!res.ok||!data||data.status!=='success')throw new Error('Queue unavailable');renderQueue(court,data.rows||[]);if(badge){badge.textContent='● LIVE';badge.style.color='';}}catch(e){if(badge){badge.textContent='● DATA TERTUNDA';badge.style.color='#fbbf24';}}finally{queueBusyV4.delete(court);}}
function pollAllQueues(){[1,2,3].forEach(pollQueue);}
function reloadAll(){document.querySelectorAll('iframe').forEach(f=>{try{f.contentWindow.location.reload();}catch(e){f.src=f.src;}});pollAllQueues();}
async function toggleFullScreen(){try{if(!document.fullscreenElement)await document.documentElement.requestFullscreen();else await document.exitFullscreen();}catch(e){}}
window.addEventListener('resize',fitStages);document.addEventListener('fullscreenchange',()=>setTimeout(fitStages,60));document.addEventListener('DOMContentLoaded',()=>{fitStages();pollAllQueues();setTimeout(fitStages,250);setTimeout(fitStages,1000);setInterval(pollAllQueues,5000);});
</script>
</body>
</html>
