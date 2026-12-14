<?php
/**
 * MassKenshi B5.2C - staging structure sync (STRUCTURE ONLY)
 * Sumber: perkemij_masskenshi (READ ONLY)
 * Target: perkemij_masskenshi_staging (CREATE TABLE ONLY)
 * Tidak menyalin data / mengubah tabel yang sudah ada.
 * Hapus file ini dari hosting setelah digunakan.
 */
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once __DIR__ . '/config.php';
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
function eh($x): string { return htmlspecialchars((string)$x, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
$verified = $_SESSION['mk501_verified_v4'] ?? null;
if (empty($_SESSION['admin_logged_in']) || !is_array($verified)
    || empty($verified['id']) || empty($verified['username'])
    || !isset($verified['expires']) || (int)$verified['expires'] <= time()) {
    http_response_code(403);
    exit('Akses ditolak. Login Super Admin dan lakukan verifikasi ulang di manajemen_event.php.');
}
if (!isset($pdo) || !($pdo instanceof PDO)) { http_response_code(500); exit('PDO tidak tersedia.'); }
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$source = 'perkemij_masskenshi';
$target = 'perkemij_masskenshi_staging';
$parents = ['mk_events'=>['id'], 'mk_event_kontingen'=>['id','event_id'], 'mk_event_atlet'=>['id','event_id','kontingen_id']];
$toCreate = ['mk_event_kelas','mk_event_kelas_config','mk_event_pendaftaran','mk_event_pendaftaran_anggota'];
function tableExists(PDO $pdo, string $db, string $name): bool {
    $s=$pdo->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=? AND TABLE_NAME=? AND TABLE_TYPE=\'BASE TABLE\'');
    $s->execute([$db,$name]); return (int)$s->fetchColumn() === 1;
}
function columnType(PDO $pdo,string $db,string $table,string $column): ?string {
    $s=$pdo->prepare('SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=? AND TABLE_NAME=? AND COLUMN_NAME=?');
    $s->execute([$db,$table,$column]); $v=$s->fetchColumn(); return $v === false ? null : strtolower((string)$v);
}
function hasIndexPrefix(PDO $pdo,string $db,string $table,array $cols,bool $unique=false): bool {
    $s=$pdo->prepare('SELECT INDEX_NAME, NON_UNIQUE, SEQ_IN_INDEX, COLUMN_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=? AND TABLE_NAME=? ORDER BY INDEX_NAME,SEQ_IN_INDEX');
    $s->execute([$db,$table]); $idx=[];
    foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $name=(string)$r['INDEX_NAME'];
        $idx[$name]['non_unique']=(int)$r['NON_UNIQUE'];
        $idx[$name]['cols'][]=(string)$r['COLUMN_NAME'];
    }
    foreach ($idx as $v) {
        if ((!$unique || $v['non_unique']===0) && array_slice($v['cols'],0,count($cols))===$cols) return true;
    }
    return false;
}
if (empty($_SESSION['b52c_staging_token'])) $_SESSION['b52c_staging_token']=bin2hex(random_bytes(32));
$issues=[]; $log=[]; $success='';
try {
    foreach ([$source,$target] as $db) {
        $s=$pdo->prepare('SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME=?');
        $s->execute([$db]); if ((int)$s->fetchColumn()!==1) $issues[]="Database $db tidak ditemukan.";
    }
    if (!$issues) {
        foreach ($parents as $table=>$columns) {
            if (!tableExists($pdo,$source,$table) || !tableExists($pdo,$target,$table)) {
                $issues[]="Tabel induk $table tidak tersedia pada sumber/staging."; continue;
            }
            foreach ($columns as $column) {
                $a=columnType($pdo,$source,$table,$column);
                $b=columnType($pdo,$target,$table,$column);
                if ($a===null || $a!==$b) $issues[]="Kolom induk $table.$column berbeda: sumber=".($a??'-').", staging=".($b??'-');
            }
            if (!hasIndexPrefix($pdo,$target,$table,['id'],true)) $issues[]="Indeks unik ID pada staging $table tidak ditemukan.";
        }
        if (!hasIndexPrefix($pdo,$target,'mk_event_kontingen',['event_id','id'],true)) {
            $issues[]='Indeks unik (event_id,id) pada mk_event_kontingen staging belum tersedia.';
        }
        if (!hasIndexPrefix($pdo,$target,'mk_event_atlet',['event_id','kontingen_id'])) {
            $issues[]='Indeks (event_id,kontingen_id) pada mk_event_atlet staging belum tersedia.';
        }
        foreach ($toCreate as $t) {
            if (!tableExists($pdo,$source,$t)) $issues[]="Tabel $t tidak ditemukan pada sumber.";
        }
        $present=array_values(array_filter($toCreate,fn($t)=>tableExists($pdo,$target,$t)));
        if (count($present)>0 && count($present)<count($toCreate)) {
            $issues[]='Staging memiliki sebagian tabel target: '.implode(', ',$present).'. Pemeriksaan manual diperlukan, tidak menimpa tabel.';
        }
        if (count($present)===count($toCreate)) $success='Keempat tabel sudah tersedia di staging. Periksa definisi constraint sebelum menganggap selesai.';
    }
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        if (!hash_equals((string)$_SESSION['b52c_staging_token'], (string)($_POST['csrf']??''))) throw new RuntimeException('CSRF tidak valid.');
        if (($_POST['backup_confirm']??'')!=='yes') throw new RuntimeException('Konfirmasi backup staging belum dicentang.');
        if ($issues || $success) throw new RuntimeException('Pemeriksaan prasyarat gagal atau tabel sudah tersedia. Tidak ada perubahan.');
        // Simpan SQL CREATE sumber ke memori lebih dahulu. Tidak menjalankan DDL apa pun di sumber.
        $ddl=[];
        foreach ($toCreate as $t) {
            $r=$pdo->query('SHOW CREATE TABLE `'.$source.'`.`'.$t.'`')->fetch(PDO::FETCH_NUM);
            if (!$r || empty($r[1]) || !preg_match('/^CREATE TABLE `'.preg_quote($t,'/').'` /', (string)$r[1])) {
                throw new RuntimeException('SHOW CREATE tidak cocok untuk '.$t.'.');
            }
            if (stripos((string)$r[1], '`'.$source.'`') !== false) {
                throw new RuntimeException('DDL sumber berisi referensi schema eksplisit. Pemasangan dihentikan untuk mencegah FK mengarah ke produksi.');
            }
            $ddl[$t]=(string)$r[1];
        }
        // CREATE berjalan dalam DB target, sehingga referensi FK tanpa nama schema mengarah ke target.
        $pdo->exec('USE `'.$target.'`');
        foreach ($toCreate as $t) {
            $pdo->exec($ddl[$t]);
            $log[]='Tabel staging dibuat: '.$t;
        }
        $success='Empat tabel telah dibuat di staging (struktur saja, tanpa data).';
    }
} catch(Throwable $e) { $issues[]='Proses berhenti: '.$e->getMessage(); }
$state=[];
foreach ($toCreate as $t) {
    try { $state[$t]=tableExists($pdo,$target,$t); }
    catch(Throwable $e) { $state[$t]=false; }
}
$canInstall=!$issues && !$success && array_sum(array_map(fn($v)=>$v?1:0,$state))===0;
?>
<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>B5.2C Staging Sync - MassKenshi</title>
<style>*{box-sizing:border-box}body{margin:0;background:#0b1020;color:#f1f5ff;font-family:system-ui,Arial,sans-serif;padding:26px 14px}main{max-width:960px;margin:auto}.card{background:#1a253b;border:1px solid #354763;border-radius:15px;padding:20px;margin:16px 0}h1{font-size:29px}.muted{color:#b5c9e7}.ok{color:#35dfa2}.bad{color:#ff9a9a}.warn{color:#ffd575}table{border-collapse:collapse;width:100%}td,th{border-bottom:1px solid #33435d;padding:10px;text-align:left}button{padding:13px 18px;border:0;border-radius:8px;background:#d63757;color:#fff;font-weight:700;cursor:pointer}button:disabled{opacity:.5}code{color:#9fe3d5}label{display:block;padding:10px 0}a{color:#5de6d2}</style></head><body><main>
<h1>MassKenshi B5.2C — Sinkron Struktur Staging</h1><p class="muted">Mempercepat uji pengamanan relasi. Tidak mengubah database produksi dan tidak menyalin data.</p>
<section class="card"><h2>Arah Sinkronisasi</h2><p>Sumber (baca saja): <code><?=eh($source)?></code></p><p>Target (buat tabel baru): <code><?=eh($target)?></code></p><p class="warn">Operasi CREATE TABLE memiliki dampak permanen pada staging. Pastikan backup staging sudah dibuat.</p></section>
<section class="card"><h2>Daftar Tabel Target</h2><table><tr><th>Tabel</th><th>Status staging</th></tr><?php foreach($state as $t=>$exists): ?><tr><td><code><?=eh($t)?></code></td><td class="<?= $exists?'ok':'warn' ?>"><?= $exists?'TERSEDIA':'BELUM ADA' ?></td></tr><?php endforeach; ?></table></section>
<section class="card"><h2>Hasil Pemeriksaan</h2><?php foreach($issues as $i): ?><p class="bad">✕ <?=eh($i)?></p><?php endforeach; ?><?php foreach($log as $i): ?><p class="ok">✓ <?=eh($i)?></p><?php endforeach; ?><?php if($success): ?><p class="ok"><strong><?=eh($success)?></strong></p><?php endif; ?><?php if(!$issues && !$success): ?><p class="ok">✓ Prasyarat struktur induk terdeteksi cocok untuk uji awal.</p><?php endif; ?>
<?php if($canInstall): ?><form method="post"><input type="hidden" name="csrf" value="<?=eh($_SESSION['b52c_staging_token'])?>"><label><input type="checkbox" name="backup_confirm" value="yes" required> Saya telah membackup database staging dan memahami bahwa hanya struktur tabel baru yang akan dibuat.</label><button type="submit">Salin Struktur ke Staging</button></form><?php endif; ?></section>
<section class="card"><h2>Perhatian</h2><p>Jika satu CREATE TABLE berhasil lalu berikutnya gagal, instalasi dapat berhenti dalam kondisi parsial. Jangan ulangi dengan memaksa atau menghapus tabel. Kirim hasil pesan kesalahan untuk diperiksa.</p><p>Struktur yang berhasil dibuat <strong>belum berisi kelas atau peserta</strong>. Verifikasi FK dan buat data simulasi sebelum uji B5.2C.2.</p><p class="warn">Hapus file installer dari hosting setelah pengujian, agar halaman administrasi migrasi tidak terekspos.</p><p><a href="manajemen_event.php">← Manajemen Event</a></p></section>
</main></body></html>
