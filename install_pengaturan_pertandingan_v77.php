<?php
// MassKenshi V77 - One-time installer Pengaturan Pertandingan
require_once __DIR__ . '/auth_check.php';
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/aturan_pool.php';

if (($_SESSION['admin_logged_in'] ?? false) !== true) {
    header('Location: login_admin.php'); exit;
}
if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

function v77TableExists(PDO $pdo,string $t):bool{
    $st=$pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?");
    $st->execute([$t]); return (int)$st->fetchColumn()>0;
}
function v77ColumnExists(PDO $pdo,string $t,string $c):bool{
    $st=$pdo->prepare("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=?");
    $st->execute([$t,$c]); return (int)$st->fetchColumn()>0;
}
function v77Status(PDO $pdo):array{
    $issues=[];
    foreach(['config_aturan_pertandingan_aktif','drawing_rule_snapshot'] as $t) if(!v77TableExists($pdo,$t))$issues[]='Tabel '.$t;
    foreach(['juara_3_override','status_medali','durasi_override_detik'] as $c) if(!v77ColumnExists($pdo,'master_kelas',$c))$issues[]='Kolom master_kelas.'.$c;
    return $issues;
}
$msg='';$ok=false;
if($_SERVER['REQUEST_METHOD']==='POST'){
    $tok=(string)($_POST['csrf_token']??'');
    if($tok===''||!hash_equals((string)$_SESSION['csrf_token'],$tok)){
        $msg='Token keamanan tidak valid.';
    } else {
        try{
            $pdo->exec("CREATE TABLE IF NOT EXISTS config_aturan_pertandingan_aktif (id TINYINT UNSIGNED NOT NULL PRIMARY KEY,config_json LONGTEXT NOT NULL,updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            if(!v77ColumnExists($pdo,'master_kelas','juara_3_override'))$pdo->exec("ALTER TABLE master_kelas ADD COLUMN juara_3_override TINYINT NULL DEFAULT NULL");
            if(!v77ColumnExists($pdo,'master_kelas','status_medali'))$pdo->exec("ALTER TABLE master_kelas ADD COLUMN status_medali VARCHAR(20) NOT NULL DEFAULT 'MEDALI'");
            if(!v77ColumnExists($pdo,'master_kelas','durasi_override_detik'))$pdo->exec("ALTER TABLE master_kelas ADD COLUMN durasi_override_detik INT NULL DEFAULT NULL AFTER durasi_menit");
            $pdo->exec("CREATE TABLE IF NOT EXISTS drawing_rule_snapshot (kelas_id INT NOT NULL PRIMARY KEY,jenis_lomba VARCHAR(50) NOT NULL,jumlah_peserta INT NOT NULL DEFAULT 0,config_json LONGTEXT NOT NULL,resolved_rule_json LONGTEXT NOT NULL,captured_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,INDEX idx_snapshot_jenis (jenis_lomba)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            $pdo->exec("CREATE TABLE IF NOT EXISTS pendaftaran_rule_finalisasi (kontingen_id INT NOT NULL PRIMARY KEY,status VARCHAR(20) NOT NULL DEFAULT 'DRAFT',config_hash CHAR(64) NULL,finalized_at DATETIME NULL,updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,INDEX idx_prf_status(status)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            $cek=(int)$pdo->query("SELECT COUNT(*) FROM config_aturan_pertandingan_aktif WHERE id=1")->fetchColumn();
            if($cek===0){$default=mkConfigAturanDefault();$st=$pdo->prepare("INSERT INTO config_aturan_pertandingan_aktif(id,config_json) VALUES(1,?)");$st->execute([json_encode($default,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)]);}
            $_SESSION['csrf_token']=bin2hex(random_bytes(32));
            $ok=true;$msg='Struktur Pengaturan Pertandingan V77 berhasil disiapkan.';
        }catch(Throwable $e){error_log('[installer V77] '.$e->getMessage());$msg='Installer gagal. Periksa error log server.';}
    }
}
$issues=v77Status($pdo);
function h77($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
?><!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Installer V77</title><script src="https://cdn.tailwindcss.com"></script></head><body class="bg-slate-950 text-slate-300 min-h-screen p-6"><main class="max-w-2xl mx-auto space-y-5"><a href="pengaturan_pertandingan.php" class="text-cyan-400">← Pengaturan Pertandingan</a><section class="rounded-2xl border border-slate-800 bg-slate-900 p-6"><h1 class="text-xl font-black text-white">Installer Pengaturan Pertandingan V77</h1><p class="mt-2 text-sm text-slate-400">Installer hanya menyiapkan tabel/kolom konfigurasi yang diperlukan. Tidak mengubah nilai, pemenang, drawing, jadwal, medali, atau pengesahan.</p></section><?php if($msg):?><div class="rounded-xl border p-4 <?= $ok?'border-emerald-800 text-emerald-300':'border-red-800 text-red-300'?>"><?=h77($msg)?></div><?php endif;?><section class="rounded-2xl border border-slate-800 bg-slate-900 p-6"><b class="text-white">Status:</b><?php if(!$issues):?><p class="mt-2 text-emerald-300 font-bold">✓ Struktur V77 sudah siap.</p><?php else:?><ul class="list-disc pl-5 mt-2 text-amber-300"><?php foreach($issues as $i):?><li><?=h77($i)?> belum tersedia</li><?php endforeach;?></ul><form method="post" class="mt-5"><input type="hidden" name="csrf_token" value="<?=h77($_SESSION['csrf_token'])?>"><button class="rounded-xl bg-emerald-700 hover:bg-emerald-600 px-5 py-3 font-black text-white">SIAPKAN STRUKTUR V77</button></form><?php endif;?></section></main></body></html>
