<?php
/**
 * MassKenshi B5.2C.3R1 — UJI NEGATIF RELASI ANGGOTA-ATLET (STAGING SAJA).
 * Seluruh INSERT dilakukan di satu transaksi InnoDB dan SELALU ROLLBACK.
 * Tidak mengeksekusi DDL, COMMIT, atau mengubah database produksi.
 * Hapus file dari hosting setelah pengujian.
 */
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/config.php';
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
function b523h($v): string {return htmlspecialchars((string)$v, ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8');}
$verified = $_SESSION['mk501_verified_v4'] ?? null;
if (empty($_SESSION['admin_logged_in']) || !is_array($verified) || empty($verified['id']) || empty($verified['username']) || !isset($verified['expires']) || (int)$verified['expires'] <= time()) {
    http_response_code(403);exit('Akses ditolak. Verifikasi Super Admin melalui manajemen_event.php diperlukan.');
}
if (!isset($pdo) || !($pdo instanceof PDO)) {http_response_code(500);exit('PDO tidak tersedia.');}
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
const B523_DB = 'perkemij_masskenshi_staging';
const B523_TABLES = ['mk_events','mk_event_kontingen','mk_event_atlet','mk_event_kelas','mk_event_pendaftaran','mk_event_pendaftaran_anggota'];
if (!isset($_SESSION['b523_csrf'])) $_SESSION['b523_csrf'] = bin2hex(random_bytes(32));
$results=[];$errors=[];$tested=false;$rolledBack=false;$preflightOK=false;
function b523_fk(PDO $pdo, string $name): string {
    $q=$pdo->prepare("SELECT CONCAT(GROUP_CONCAT(COLUMN_NAME ORDER BY ORDINAL_POSITION SEPARATOR ','),' -> ',GROUP_CONCAT(CONCAT(REFERENCED_TABLE_NAME,'.',REFERENCED_COLUMN_NAME) ORDER BY ORDINAL_POSITION SEPARATOR ',')) FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=? AND TABLE_NAME='mk_event_pendaftaran_anggota' AND CONSTRAINT_NAME=? AND REFERENCED_TABLE_NAME IS NOT NULL");
    $q->execute([B523_DB,$name]);return (string)($q->fetchColumn() ?: '');
}
function b523_count(PDO $pdo): int {return (int)$pdo->query('SELECT COUNT(*) FROM `'.B523_DB.'`.`mk_event_pendaftaran_anggota`')->fetchColumn();}
function b523_insert(PDO $pdo,string $sql,array $values): int {
    $stmt=$pdo->prepare($sql);$stmt->execute($values);return (int)$pdo->lastInsertId();
}
function b523_attempt(PDO $pdo, string $label, string $sql, array $params, bool $shouldReject): array {
    try {
        $pdo->prepare($sql)->execute($params);
        return ['label'=>$label,'pass'=>!$shouldReject,'detail'=>$shouldReject?'DITERIMA: relasi salah tidak ditolak!':'DITERIMA: data yang benar berhasil masuk sementara.'];
    } catch (PDOException $ex) {
        $driverCode=(int)($ex->errorInfo[1] ?? 0);
        $isFK=($ex->getCode()==='23000' && $driverCode===1452);
        return ['label'=>$label,'pass'=>$shouldReject && $isFK,'detail'=>$isFK?'DITOLAK oleh foreign key (1452).':'ERROR '.b523h($ex->getCode()).'/'. $driverCode .'; bukan penolakan FK yang diharapkan.'];
    }
}
try {
    foreach (B523_TABLES as $tbl) {
        $s=$pdo->prepare("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=? AND TABLE_NAME=? AND TABLE_TYPE='BASE TABLE'");
        $s->execute([B523_DB,$tbl]);$engine=$s->fetchColumn();
        if (strtoupper((string)$engine)!=='INNODB') $errors[]='Tabel '.$tbl.' tidak ditemukan atau bukan InnoDB.';
    }
    $expectedParent='pendaftaran_id,event_id,kontingen_id -> mk_event_pendaftaran.id,mk_event_pendaftaran.event_id,mk_event_pendaftaran.kontingen_id';
    $expectedAtlet='atlet_id,event_id,kontingen_id -> mk_event_atlet.id,mk_event_atlet.event_id,mk_event_atlet.kontingen_id';
    if (b523_fk($pdo,'fk_b52c2_anggota_parent')!==$expectedParent) $errors[]='Definisi foreign key anggota–pendaftaran belum sesuai.';
    if (b523_fk($pdo,'fk_b52c2_anggota_atlet')!==$expectedAtlet) $errors[]='Definisi foreign key anggota–atlet belum sesuai.';
    $preflightOK=!$errors;
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        if (!hash_equals((string)$_SESSION['b523_csrf'],(string)($_POST['csrf']??''))) throw new RuntimeException('Token keamanan tidak cocok.');
        if (($_POST['confirm']??'')!=='YES_STAGING') throw new RuntimeException('Konfirmasi staging belum diberikan.');
        if (!$preflightOK) throw new RuntimeException('Prasyarat database staging belum terpenuhi.');
        if ($pdo->inTransaction()) throw new RuntimeException('Koneksi sudah dalam transaksi. Pengujian dihentikan.');
        $before=b523_count($pdo);
        $pdo->beginTransaction();
        try {
            $tag=substr(bin2hex(random_bytes(8)),0,12);
            $prefix='B523-'.$tag;
            // Data uji baru dibuat secara transaksional, tidak memakai data event asli.
            $evSql='INSERT INTO `'.B523_DB.'`.`mk_events` (nama,kode,status) VALUES (?,?,?)';
            $eventA=b523_insert($pdo,$evSql,['UJI B523 EVENT A',$prefix.'-A','persiapan']);
            $eventB=b523_insert($pdo,$evSql,['UJI B523 EVENT B',$prefix.'-B','persiapan']);
            $kontSql='INSERT INTO `'.B523_DB.'`.`mk_event_kontingen` (event_id,nama_kontingen) VALUES (?,?)';
            $kontA=b523_insert($pdo,$kontSql,[$eventA,'UJI B523 KONT A']);
            $kontA2=b523_insert($pdo,$kontSql,[$eventA,'UJI B523 KONT A2']);
            $kontB=b523_insert($pdo,$kontSql,[$eventB,'UJI B523 KONT B']);
            $atSql='INSERT INTO `'.B523_DB.'`.`mk_event_atlet` (event_id,kontingen_id,nama_lengkap,jenis_kelamin) VALUES (?,?,?,?)';
            $atA=b523_insert($pdo,$atSql,[$eventA,$kontA,'UJI B523 ATLET VALID','L']);
            $atA2=b523_insert($pdo,$atSql,[$eventA,$kontA2,'UJI B523 ATLET KONT LAIN','L']);
            // Atlet valid kedua khusus skenario 4; hindari UNIQUE (pendaftaran_id, atlet_id) dari skenario 1.
            $atA3=b523_insert($pdo,$atSql,[$eventA,$kontA,'UJI B523 ATLET VALID KEDUA','L']);
            $atB=b523_insert($pdo,$atSql,[$eventB,$kontB,'UJI B523 ATLET EVENT LAIN','L']);
            $kelasA=b523_insert($pdo,'INSERT INTO `'.B523_DB.'`.`mk_event_kelas` (event_id,kode_kelas,nama_kelas,jenis) VALUES (?,?,?,?)',[$eventA,$prefix.'-K','UJI B523 RANDORI','randori']);
            $pendA=b523_insert($pdo,'INSERT INTO `'.B523_DB.'`.`mk_event_pendaftaran` (event_id,kelas_id,kontingen_id,status_verifikasi) VALUES (?,?,?,?)',[$eventA,$kelasA,$kontA,'draft']);
            $angSql='INSERT INTO `'.B523_DB.'`.`mk_event_pendaftaran_anggota` (pendaftaran_id,event_id,kontingen_id,atlet_id,urutan) VALUES (?,?,?,?,?)';
            $results[]=b523_attempt($pdo,'1. Atlet benar, satu event dan kontingen',$angSql,[$pendA,$eventA,$kontA,$atA,1],false);
            $results[]=b523_attempt($pdo,'2. Atlet dari event berbeda ditolak',$angSql,[$pendA,$eventA,$kontA,$atB,2],true);
            $results[]=b523_attempt($pdo,'3. Atlet dari kontingen berbeda ditolak',$angSql,[$pendA,$eventA,$kontA,$atA2,3],true);
            $results[]=b523_attempt($pdo,'4. Kolom event anggota berbeda dari pendaftaran ditolak',$angSql,[$pendA,$eventB,$kontA,$atA3,4],true);
            $results[]=b523_attempt($pdo,'5. Kolom kontingen anggota berbeda dari pendaftaran ditolak',$angSql,[$pendA,$eventA,$kontA2,$atA2,5],true);
            $tested=true;
        } finally {
            if ($pdo->inTransaction()) {$pdo->rollBack();$rolledBack=true;}
        }
        if ($before!==b523_count($pdo)) $errors[]='Jumlah anggota setelah ROLLBACK berbeda dengan sebelum tes. Periksa staging.';
        if (!$rolledBack) $errors[]='Rollback tidak terkonfirmasi.';
    }
} catch (Throwable $ex) {
    if ($pdo->inTransaction()) {try {$pdo->rollBack();$rolledBack=true;}catch(Throwable $ignore){}}
    $errors[]='Pengujian dihentikan: '.$ex->getMessage();
}
$passed=0;foreach($results as $r){if($r['pass'])$passed++;}
$success=$tested && $rolledBack && !$errors && count($results)===5 && $passed===5;
?>
<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>MassKenshi — Audit B5.2C.3</title>
<style>*{box-sizing:border-box}body{background:#0b1220;color:#f1f5fc;font:16px/1.6 system-ui,Arial;margin:0;padding:24px}main{max-width:980px;margin:auto}.card{background:#18253b;border:1px solid #3b4b66;border-radius:15px;padding:23px;margin:17px 0}h1{margin:0 0 8px}.muted{color:#b3c6df}.good{color:#35e6ad}.bad{color:#ff8593}.warn{color:#ffd37e}table{border-collapse:collapse;width:100%}td,th{border-bottom:1px solid #354660;padding:11px;text-align:left}button{background:#db3c59;color:white;border:0;border-radius:9px;padding:13px 19px;font-weight:700;cursor:pointer}code{color:#a0efde}a{color:#53e3d0}@media(max-width:650px){table{font-size:13px}.card{padding:14px}}</style></head><body><main>
<h1>MassKenshi — B5.2C.3R1</h1><p class="muted">Perbaikan skenario 4 (hindari duplikasi peserta) · hanya database staging · transaksi selalu di-ROLLBACK.</p>
<section class="card"><h2>Target pengujian</h2><p><code><?=b523h(B523_DB)?></code></p><p class="warn">Tidak ada perubahan ke database produksi. Pengujian menambahkan data sementara dalam satu transaksi, lalu membatalkannya kembali. Nilai AUTO_INCREMENT dapat tetap bertambah walaupun transaksi dibatalkan.</p></section>
<section class="card"><h2>Prasyarat</h2><?php if($preflightOK): ?><p class="good">✓ Keenam tabel InnoDB dan definisi dua FK gabungan cocok.</p><?php endif; ?><?php foreach($errors as $error): ?><p class="bad">✗ <?=b523h($error)?></p><?php endforeach; ?>
<?php if(!$tested && $preflightOK && !$errors): ?><form method="post"><input type="hidden" name="csrf" value="<?=b523h($_SESSION['b523_csrf'])?>"><label><input type="checkbox" name="confirm" value="YES_STAGING" required> Saya memahami uji hanya pada staging dan semua baris uji akan di-ROLLBACK.</label><p><button type="submit">Jalankan Uji Relasi</button></p></form><?php endif; ?></section>
<?php if($tested): ?><section class="card"><h2>Hasil Pengujian</h2><p>Berhasil: <strong><?= $passed ?>/5</strong> skenario · Rollback: <strong class="<?= $rolledBack?'good':'bad' ?>"><?= $rolledBack?'YA':'TIDAK' ?></strong></p><table><thead><tr><th>Skenario</th><th>Hasil</th><th>Keterangan</th></tr></thead><tbody><?php foreach($results as $r): ?><tr><td><?=b523h($r['label'])?></td><td class="<?=$r['pass']?'good':'bad'?>"><?=$r['pass']?'LULUS':'GAGAL'?></td><td><?=b523h($r['detail'])?></td></tr><?php endforeach; ?></tbody></table><h2 class="<?=$success?'good':'bad'?>"><?=$success?'LULUS UJI RELASI STAGING':'BELUM LULUS — JANGAN TERAPKAN KE PRODUKSI'?></h2></section><?php endif; ?>
<section class="card"><p class="warn">Hasil uji ini hanya membuktikan lima skenario relasi anggota yang diuji, bukan semua keamanan MassKenshi. Drawing tetap terkunci.</p><a href="manajemen_event.php">← Manajemen Kejuaraan</a></section></main></body></html>
