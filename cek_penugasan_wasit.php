<?php
/**
 * MassKenshi - CEK PENUGASAN WASIT V1
 * READ ONLY.
 */
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/wasit_panel_lib.php';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

$wa = $_SESSION['wasit_auth'] ?? null;
if (!$wa || empty($wa['is_logged_in'])) {
    header('Location: wasit_auth.php');
    exit;
}

$court = max(1, (int)($wa['court_id'] ?? 1));
$wasitId = max(0, (int)($wa['wasit_id'] ?? 0));
$nama = trim((string)($wa['nama_wasit'] ?? '-'));

$out = ['panel'=>null,'session_matras'=>null,'rundown'=>null,'assignment_state'=>null,'issues'=>[]];

try {
    $panel = $wasitId > 0 ? mwPanelGetAssignmentForWasit($pdo, $court, $wasitId, true) : [];
    $out['panel'] = $panel ?: null;
    if (empty($panel['active'])) $out['issues'][] = 'Wasit belum memegang slot aktif W1-W5 pada Panel Wasit Court ini.';
} catch (Throwable $e) {
    $out['issues'][] = 'Panel Wasit gagal dibaca: '.$e->getMessage();
}

try {
    $st=$pdo->prepare("SELECT * FROM session_matras WHERE court_id=? LIMIT 1");
    $st->execute([$court]);
    $out['session_matras']=$st->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$out['session_matras'] || (int)($out['session_matras']['peserta_id'] ?? 0)<=0)
        $out['issues'][]='session_matras kosong.';
} catch(Throwable $e){ $out['issues'][]='session_matras gagal dibaca: '.$e->getMessage(); }

$pid=(int)($out['session_matras']['peserta_id'] ?? 0);

if($pid>0){
    try{
        $st=$pdo->prepare("SELECT rd.id,rd.court,rd.status,rd.master_kelas_id,rd.atlet_merah,rd.kontingen_merah,rd.atlet_putih,rd.kontingen_putih,mk.nama_kategori,mk.jenis_lomba
                           FROM rundown_detail rd LEFT JOIN master_kelas mk ON mk.id=rd.master_kelas_id
                           WHERE rd.id=? LIMIT 1");
        $st->execute([$pid]);
        $out['rundown']=$st->fetch(PDO::FETCH_ASSOC) ?: null;
        if(!$out['rundown']) $out['issues'][]='Rundown peserta aktif tidak ditemukan.';
        elseif((int)($out['rundown']['court']??0)!==$court) $out['issues'][]='Court rundown berbeda dengan Court login Wasit.';
    }catch(Throwable $e){$out['issues'][]='Rundown gagal dibaca: '.$e->getMessage();}

    try{
        $st=$pdo->prepare("SELECT court_id,rundown_id,status,finished_at FROM panitera_assignment_state WHERE court_id=? AND rundown_id=? LIMIT 1");
        $st->execute([$court,$pid]);
        $out['assignment_state']=$st->fetch(PDO::FETCH_ASSOC) ?: null;
        if(!$out['assignment_state']) $out['issues'][]='panitera_assignment_state belum punya row.';
        elseif(strtolower(trim((string)($out['assignment_state']['status']??'')))!=='active')
            $out['issues'][]='Status assignment belum ACTIVE.';
    }catch(Throwable $e){$out['issues'][]='Status assignment gagal dibaca: '.$e->getMessage();}
}

$ready = !$out['issues'];
function h($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
?><!doctype html>
<html lang="id">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Cek Penugasan Wasit</title>
<style>
body{font-family:Arial;background:#020617;color:#e2e8f0;margin:0;padding:24px}.wrap{max-width:900px;margin:auto}
.card{background:#0f172a;border:1px solid #334155;border-radius:18px;padding:18px;margin-bottom:16px}
.ok{color:#34d399}.bad{color:#f87171}pre{white-space:pre-wrap;word-break:break-word;background:#020617;padding:12px;border-radius:12px}
a{color:#60a5fa}
</style>
</head><body><div class="wrap">
<h1>Cek Penugasan Wasit</h1>
<div class="card"><b><?=h($nama)?></b> · Court <?=$court?>
<h2 class="<?=$ready?'ok':'bad'?>"><?=$ready?'✓ KONTEKS SIAP — BACKEND SUDAH BENAR':'⚠ ADA KONTEKS YANG BELUM SESUAI'?></h2></div>
<?php if($out['issues']):?><div class="card"><h3>Temuan</h3><ul><?php foreach($out['issues'] as $i):?><li class="bad"><?=h($i)?></li><?php endforeach;?></ul></div><?php endif;?>
<div class="card"><h3>Panel Wasit</h3><pre><?=h(json_encode($out['panel'],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE))?></pre></div>
<div class="card"><h3>Session Matras</h3><pre><?=h(json_encode($out['session_matras'],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE))?></pre></div>
<div class="card"><h3>Rundown</h3><pre><?=h(json_encode($out['rundown'],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE))?></pre></div>
<div class="card"><h3>Status Assignment</h3><pre><?=h(json_encode($out['assignment_state'],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE))?></pre></div>
<p><a href="dashboard_wasit.php">← Dashboard Wasit</a></p>
</div></body></html>