<?php
/**
 * RESET_MASTER_KELAS_UJI_V1.php
 * KHUSUS lingkungan persiapan/uji coba sebelum pertandingan resmi.
 *
 * Tujuan:
 * - Menganalisa seluruh tabel yang masih mereferensikan master_kelas melalui
 *   kelas_id / master_kelas_id / foreign key langsung ke master_kelas.id.
 * - Menghapus data turunan kelas uji secara transaksional.
 * - Mengosongkan master_kelas agar pengujian import dapat dimulai dari kondisi nol.
 *
 * TIDAK untuk dipakai setelah pertandingan resmi dimulai.
 */

if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/config.php';

if (empty($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: login_admin.php');
    exit;
}

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

function h($v){ return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function qi($name){ return '`'.str_replace('`','``',(string)$name).'`'; }

function tableExists(PDO $pdo, string $table): bool {
    try {
        $st=$pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?");
        $st->execute([$table]);
        return (int)$st->fetchColumn()>0;
    } catch(Throwable $e){ return false; }
}

function columnExists(PDO $pdo, string $table, string $col): bool {
    try {
        $st=$pdo->prepare("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=?");
        $st->execute([$table,$col]);
        return (int)$st->fetchColumn()>0;
    } catch(Throwable $e){ return false; }
}

function safeCount(PDO $pdo, string $table): int {
    if (!tableExists($pdo,$table)) return 0;
    try { return (int)$pdo->query("SELECT COUNT(*) FROM ".qi($table))->fetchColumn(); }
    catch(Throwable $e){ return -1; }
}

function loadClassIds(PDO $pdo): array {
    try {
        return array_map('intval',$pdo->query("SELECT id FROM master_kelas ORDER BY id")->fetchAll(PDO::FETCH_COLUMN) ?: []);
    } catch(Throwable $e){ return []; }
}

function findDependencies(PDO $pdo, array $classIds): array {
    if (!$classIds) return [];
    $deps=[];

    // 1. Foreign key yang benar-benar mengarah ke master_kelas.id
    try {
        $st=$pdo->query("
            SELECT TABLE_NAME,COLUMN_NAME,CONSTRAINT_NAME
            FROM information_schema.KEY_COLUMN_USAGE
            WHERE TABLE_SCHEMA=DATABASE()
              AND REFERENCED_TABLE_NAME='master_kelas'
              AND REFERENCED_COLUMN_NAME='id'
        ");
        foreach($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r){
            $t=(string)$r['TABLE_NAME']; $c=(string)$r['COLUMN_NAME'];
            if($t==='master_kelas') continue;
            $deps[$t.'|'.$c]=['table'=>$t,'column'=>$c,'source'=>'FOREIGN KEY'];
        }
    } catch(Throwable $e){}

    // 2. Legacy tables MassKenshi yang tidak selalu punya FK tetapi memakai kelas_id/master_kelas_id
    try {
        $st=$pdo->query("
            SELECT TABLE_NAME,COLUMN_NAME
            FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA=DATABASE()
              AND COLUMN_NAME IN ('kelas_id','master_kelas_id')
              AND TABLE_NAME <> 'master_kelas'
        ");
        foreach($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r){
            $t=(string)$r['TABLE_NAME']; $c=(string)$r['COLUMN_NAME'];
            $key=$t.'|'.$c;
            if(!isset($deps[$key])) $deps[$key]=['table'=>$t,'column'=>$c,'source'=>'KOLOM KELAS'];
        }
    } catch(Throwable $e){}

    $ph=implode(',',array_fill(0,count($classIds),'?'));
    foreach($deps as &$d){
        try{
            $sql="SELECT COUNT(*) FROM ".qi($d['table'])." WHERE ".qi($d['column'])." IN ($ph)";
            $st=$pdo->prepare($sql); $st->execute($classIds);
            $d['count']=(int)$st->fetchColumn();
        }catch(Throwable $e){
            $d['count']=-1;
            $d['error']=$e->getMessage();
        }
    }
    unset($d);

    uasort($deps,function($a,$b){
        $ca=(int)($a['count']??0); $cb=(int)($b['count']??0);
        if($ca!==$cb) return $cb<=>$ca;
        return strcmp($a['table'],$b['table']);
    });
    return array_values($deps);
}

$kelasIds=loadClassIds($pdo);
$kelasCount=count($kelasIds);
$kontingenCount=safeCount($pdo,'kontingen');
$atletCount=safeCount($pdo,'atlet');
$deps=findDependencies($pdo,$kelasIds);
$mode='analisa';
$message='';
$error='';
$deleted=[];

if($_SERVER['REQUEST_METHOD']==='POST'){
    $action=(string)($_POST['action']??'');
    if($action==='reset'){
        $confirm=strtoupper(trim((string)($_POST['confirm']??'')));

        if($confirm!=='HAPUS MASTER KELAS UJI'){
            $error='Konfirmasi tidak sesuai. Ketik tepat: HAPUS MASTER KELAS UJI';
        } elseif($kontingenCount!==0 || $atletCount!==0){
            $error='RESET DIBLOKIR: kontingen dan atlet harus sudah kosong. Saat ini kontingen='.$kontingenCount.', atlet='.$atletCount.'.';
        } elseif($kelasCount===0){
            $message='master_kelas sudah kosong. Tidak ada yang perlu direset.';
        } else {
            try{
                $pdo->beginTransaction();

                // Muat ulang dan lock master_kelas.
                $locked=$pdo->query("SELECT id FROM master_kelas ORDER BY id FOR UPDATE")->fetchAll(PDO::FETCH_COLUMN) ?: [];
                $locked=array_map('intval',$locked);
                if(!$locked) throw new RuntimeException('master_kelas sudah kosong.');

                $depsNow=findDependencies($pdo,$locked);
                $ph=implode(',',array_fill(0,count($locked),'?'));

                // Hapus child rows terlebih dahulu.
                foreach($depsNow as $d){
                    if(($d['count']??0)<=0) continue;
                    $t=(string)$d['table']; $c=(string)$d['column'];

                    // Safety: jangan pernah sentuh tabel master/config global ini.
                    if(in_array($t,[
                        'master_kelas','kontingen','atlet','admin','users','daftar_wasit',
                        'config_sistem_kejuaraan','pengaturan_sistem'
                    ],true)) continue;

                    $sql="DELETE FROM ".qi($t)." WHERE ".qi($c)." IN ($ph)";
                    $st=$pdo->prepare($sql);
                    $st->execute($locked);
                    $deleted[]=['table'=>$t,'column'=>$c,'rows'=>$st->rowCount()];
                }

                // Bersihkan mapping kategori legacy yang tidak punya kelas_id.
                // Karena kontingen+atlet sudah nol, tabel ini seharusnya kosong; DELETE aman untuk reset uji.
                foreach(['pendaftaran_by_number','pemetaan_by_name','pendaftaran_atlet'] as $legacy){
                    if(!tableExists($pdo,$legacy)) continue;
                    try{
                        $n=(int)$pdo->exec("DELETE FROM ".qi($legacy));
                        if($n>0) $deleted[]=['table'=>$legacy,'column'=>'(semua)','rows'=>$n];
                    }catch(Throwable $e){}
                }

                // Lepas lock/snapshot embedded pada master sebelum DELETE (membantu bila ada trigger).
                $sets=[];
                if(columnExists($pdo,'master_kelas','status_drawing')) $sets[]="status_drawing='Belum Diundi'";
                if(columnExists($pdo,'master_kelas','aturan_snapshot_locked')) $sets[]="aturan_snapshot_locked=0";
                if(columnExists($pdo,'master_kelas','aturan_snapshot_json')) $sets[]="aturan_snapshot_json=NULL";
                if(columnExists($pdo,'master_kelas','sistem_pertandingan_snapshot')) $sets[]="sistem_pertandingan_snapshot=NULL";
                if($sets){
                    $pdo->exec("UPDATE master_kelas SET ".implode(',',$sets));
                }

                $removed=(int)$pdo->exec("DELETE FROM master_kelas");
                $pdo->commit();

                $mode='reset';
                $message='RESET MASTER KELAS UJI berhasil. '.$removed.' kelas dihapus. Database siap diuji import dari kondisi master_kelas kosong.';
                $kelasIds=[]; $kelasCount=0; $deps=[];
            }catch(Throwable $e){
                if($pdo->inTransaction()) $pdo->rollBack();
                $error='RESET GAGAL dan seluruh transaksi dibatalkan: '.$e->getMessage();
            }
        }
    }
}
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Reset Master Kelas Uji</title>
<style>
body{margin:0;background:#08111f;color:#eaf1fb;font-family:Arial,sans-serif;padding:24px}
.wrap{max-width:1300px;margin:auto}.card{background:#111c2e;border:1px solid #2b3c58;border-radius:16px;padding:20px;margin-bottom:18px}
h1,h2{margin-top:0}.ok{color:#50efa2}.bad{color:#ff7d7d}.warn{color:#ffd166}.muted{color:#93a5bd}
.grid{display:grid;grid-template-columns:repeat(3,1fr);gap:12px}.stat{background:#091422;border:1px solid #2b3c58;border-radius:12px;padding:16px}.big{font-size:30px;font-weight:800}
table{width:100%;border-collapse:collapse;font-size:13px}th,td{padding:10px;border-bottom:1px solid #293950;text-align:left}th{background:#1b2a40}
input{background:#091422;color:#fff;border:1px solid #40536f;border-radius:9px;padding:10px;width:300px}
button{border:0;border-radius:9px;padding:11px 18px;background:#dc2626;color:#fff;font-weight:800;cursor:pointer}
@media(max-width:800px){.grid{grid-template-columns:1fr}.wrap{padding:0}body{padding:12px}}
</style>
</head>
<body><div class="wrap">
<div class="card">
<h1>RESET MASTER KELAS — MODE UJI</h1>
<p class="warn"><b>Khusus sebelum pertandingan resmi.</b> Tool ini menghapus master kelas dan data turunan kelas uji agar import dapat diuji dari kondisi nol.</p>
<p class="muted">Master konfigurasi sistem, admin, wasit, dan pengaturan global tidak dihapus.</p>
</div>

<?php if($message): ?><div class="card ok"><b><?=h($message)?></b></div><?php endif; ?>
<?php if($error): ?><div class="card bad"><b><?=h($error)?></b></div><?php endif; ?>

<div class="card">
<h2>Status Saat Ini</h2>
<div class="grid">
<div class="stat"><div class="muted">Master Kelas</div><div class="big"><?=h($kelasCount)?></div></div>
<div class="stat"><div class="muted">Kontingen</div><div class="big <?=$kontingenCount===0?'ok':'bad'?>"><?=h($kontingenCount)?></div></div>
<div class="stat"><div class="muted">Atlet</div><div class="big <?=$atletCount===0?'ok':'bad'?>"><?=h($atletCount)?></div></div>
</div>
</div>

<div class="card">
<h2>Analisa Data Turunan yang Menahan Kelas</h2>
<?php if(!$deps): ?>
<p class="ok">Tidak ada referensi kelas yang ditemukan / master kelas sudah kosong.</p>
<?php else: ?>
<table><thead><tr><th>Tabel</th><th>Kolom</th><th>Sumber</th><th>Baris Terkait</th></tr></thead><tbody>
<?php foreach($deps as $d): ?>
<tr>
<td><?=h($d['table'])?></td><td><?=h($d['column'])?></td><td><?=h($d['source'])?></td>
<td class="<?=($d['count']??0)>0?'warn':'muted'?>"><?=h($d['count']??0)?></td>
</tr>
<?php endforeach; ?>
</tbody></table>
<?php endif; ?>
</div>

<?php if($deleted): ?>
<div class="card"><h2>Yang Dihapus</h2><table><thead><tr><th>Tabel</th><th>Kolom</th><th>Baris</th></tr></thead><tbody>
<?php foreach($deleted as $d): ?><tr><td><?=h($d['table'])?></td><td><?=h($d['column'])?></td><td><?=h($d['rows'])?></td></tr><?php endforeach; ?>
</tbody></table></div>
<?php endif; ?>

<div class="card">
<h2>Eksekusi Reset</h2>
<?php if($kontingenCount===0 && $atletCount===0 && $kelasCount>0): ?>
<p class="ok">Syarat aman terpenuhi: kontingen dan atlet sudah kosong.</p>
<form method="post" onsubmit="return confirm('Ini akan menghapus SELURUH master kelas dan data turunan kelas uji. Lanjutkan?')">
<input type="hidden" name="action" value="reset">
<label class="muted">Ketik tepat <b>HAPUS MASTER KELAS UJI</b></label><br><br>
<input name="confirm" autocomplete="off" placeholder="HAPUS MASTER KELAS UJI" required>
<button type="submit">RESET MASTER KELAS UJI</button>
</form>
<?php elseif($kelasCount===0): ?>
<p class="ok"><b>Master kelas sudah kosong.</b> Siap lanjut pengujian upload dari nol.</p>
<?php else: ?>
<p class="bad"><b>Reset belum diizinkan.</b> Kontingen dan atlet harus kosong terlebih dahulu.</p>
<?php endif; ?>
</div>
</div></body></html>
