<?php
/**
 * MassKenshi B5.2D.2 - Production registration-member integrity installer.
 * Scoped exclusively to mk_event_* tables. Does not insert/delete participants.
 * Delete this installer after verification. Back up the production database before use.
 */
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/config.php';
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
function b52d2_h($v): string { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
$verified = $_SESSION['mk501_verified_v4'] ?? null;
if (empty($_SESSION['admin_logged_in']) || !is_array($verified) || empty($verified['id']) || empty($verified['username']) || !isset($verified['expires']) || !is_numeric($verified['expires']) || (int)$verified['expires'] <= time()) {
    http_response_code(403); exit('Akses ditolak: verifikasi ulang Super Admin diperlukan.');
}
if (!isset($pdo) || !($pdo instanceof PDO)) { http_response_code(500); exit('PDO tidak tersedia.'); }
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
const B52D2_DB = 'perkemij_masskenshi';
const B52D2_REQUIRED = ['mk_events','mk_event_kontingen','mk_event_atlet','mk_event_kelas','mk_event_pendaftaran','mk_event_pendaftaran_anggota'];
if (empty($_SESSION['b52d2_csrf'])) $_SESSION['b52d2_csrf'] = bin2hex(random_bytes(32));

function b52d2_cnt(PDO $db, string $sql): int { return (int)$db->query($sql)->fetchColumn(); }
function b52d2_table(PDO $db, string $table): bool {
    $s=$db->prepare("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=? AND TABLE_NAME=? AND TABLE_TYPE='BASE TABLE'");
    $s->execute([B52D2_DB,$table]); return (int)$s->fetchColumn()===1;
}
function b52d2_column(PDO $db, string $table, string $column): ?array {
    $s=$db->prepare('SELECT COLUMN_TYPE,IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=? AND TABLE_NAME=? AND COLUMN_NAME=?');
    $s->execute([B52D2_DB,$table,$column]); $r=$s->fetch(PDO::FETCH_ASSOC); return $r ?: null;
}
function b52d2_index(PDO $db,string $table,string $name): ?array {
    $s=$db->prepare("SELECT GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',') AS cols, MIN(NON_UNIQUE) AS non_unique FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=? AND TABLE_NAME=? AND INDEX_NAME=?");
    $s->execute([B52D2_DB,$table,$name]); $r=$s->fetch(PDO::FETCH_ASSOC);
    return ($r && $r['cols'] !== null) ? $r : null;
}
function b52d2_fk(PDO $db,string $table,string $name): string {
    $s=$db->prepare("SELECT CONCAT(GROUP_CONCAT(COLUMN_NAME ORDER BY ORDINAL_POSITION SEPARATOR ','),' -> ', GROUP_CONCAT(CONCAT(REFERENCED_TABLE_NAME,'.',REFERENCED_COLUMN_NAME) ORDER BY ORDINAL_POSITION SEPARATOR ',')) FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=? AND TABLE_NAME=? AND CONSTRAINT_NAME=? AND REFERENCED_TABLE_NAME IS NOT NULL");
    $s->execute([B52D2_DB,$table,$name]); return (string)($s->fetchColumn() ?: '');
}
function b52d2_ensure_index(PDO $db,string $table,string $name,string $columns,array &$log): void {
    $found=b52d2_index($db,$table,$name);
    if ($found !== null) {
        if ($found['cols']!==$columns || (int)$found['non_unique']!==0) throw new RuntimeException('Indeks '.$name.' sudah ada dengan definisi tidak cocok; hentikan.');
        $log[]='Indeks '.$name.' sudah sesuai.';
        return;
    }
    $sql='ALTER TABLE `'.B52D2_DB.'`.`'.$table.'` ADD UNIQUE KEY `'.$name.'` (`'.str_replace(',','`,`',$columns).'`)';
    $db->exec($sql);
    $log[]='Indeks '.$name.' berhasil ditambahkan.';
}
function b52d2_ensure_fk(PDO $db,string $table,string $name,string $cols,string $parent,string $parentCols,array &$log): void {
    $expected=$cols.' -> '.implode(',',array_map(static fn($x)=>$parent.'.'.$x,explode(',',$parentCols)));
    $found=b52d2_fk($db,$table,$name);
    if ($found !== '') {
        if ($found !== $expected) throw new RuntimeException('Foreign key '.$name.' tidak cocok: '.$found);
        $log[]='Foreign key '.$name.' sudah sesuai.';
        return;
    }
    $db->exec('ALTER TABLE `'.B52D2_DB.'`.`'.$table.'` ADD CONSTRAINT `'.$name.'` FOREIGN KEY (`'.str_replace(',','`,`',$cols).'`) REFERENCES `'.B52D2_DB.'`.`'.$parent.'` (`'.str_replace(',','`,`',$parentCols).'`)');
    $log[]='Foreign key '.$name.' berhasil ditambahkan.';
}
$issues=[];$log=[];$counts=[];$ready=false;$dbName='';$preflight=false;$status='BELUM DIPASANG';
try {
    $dbName=(string)$pdo->query('SELECT DATABASE()')->fetchColumn();
    if ($dbName !== B52D2_DB) $issues[]='Database aktif tidak sesuai target produksi. Konfigurasi PDO harus menunjuk perkemij_masskenshi.';
    foreach (B52D2_REQUIRED as $t) if (!b52d2_table($pdo,$t)) $issues[]='Tabel yang diperlukan tidak ada: '.$t;
    if (!$issues) {
        // Exact column definitions validated rather than assuming compatibility with staging.
        foreach ([
            ['mk_event_pendaftaran','id'],['mk_event_pendaftaran','event_id'],['mk_event_pendaftaran','kontingen_id'],
            ['mk_event_atlet','id'],['mk_event_atlet','event_id'],['mk_event_atlet','kontingen_id'],
            ['mk_event_pendaftaran_anggota','pendaftaran_id'],['mk_event_pendaftaran_anggota','atlet_id']
        ] as [$table,$col]) {
            $row=b52d2_column($pdo,$table,$col);
            if (!$row || strtolower($row['COLUMN_TYPE'])!=='bigint(20) unsigned' && strtolower($row['COLUMN_TYPE'])!=='bigint unsigned') {
                $issues[]='Tipe kolom tidak sesuai BIGINT UNSIGNED: '.$table.'.'.$col;
            }
        }
        foreach (['event_id','kontingen_id'] as $col) {
            $r=b52d2_column($pdo,'mk_event_pendaftaran_anggota',$col);
            if ($r && !in_array(strtolower($r['COLUMN_TYPE']),['bigint(20) unsigned','bigint unsigned'],true)) $issues[]='Tipe kolom anggota tidak cocok: '.$col;
        }
    }
    if (!$issues) {
        $counts['Pendaftaran']=b52d2_cnt($pdo,'SELECT COUNT(*) FROM `'.B52D2_DB.'`.`mk_event_pendaftaran`');
        $counts['Anggota']=b52d2_cnt($pdo,'SELECT COUNT(*) FROM `'.B52D2_DB.'`.`mk_event_pendaftaran_anggota`');
        $counts['Pendaftaran salah event-kelas']=b52d2_cnt($pdo,'SELECT COUNT(*) FROM `'.B52D2_DB.'`.`mk_event_pendaftaran` p LEFT JOIN `'.B52D2_DB.'`.`mk_event_kelas` c ON c.id=p.kelas_id WHERE c.id IS NULL OR c.event_id<>p.event_id');
        $counts['Pendaftaran salah event-kontingen']=b52d2_cnt($pdo,'SELECT COUNT(*) FROM `'.B52D2_DB.'`.`mk_event_pendaftaran` p LEFT JOIN `'.B52D2_DB.'`.`mk_event_kontingen` k ON k.id=p.kontingen_id WHERE k.id IS NULL OR k.event_id<>p.event_id');
        $counts['Anggota tanpa pendaftaran']=b52d2_cnt($pdo,'SELECT COUNT(*) FROM `'.B52D2_DB.'`.`mk_event_pendaftaran_anggota` a LEFT JOIN `'.B52D2_DB.'`.`mk_event_pendaftaran` p ON p.id=a.pendaftaran_id WHERE p.id IS NULL');
        $counts['Anggota tanpa atlet atau beda event/kontingen']=b52d2_cnt($pdo,'SELECT COUNT(*) FROM `'.B52D2_DB.'`.`mk_event_pendaftaran_anggota` a JOIN `'.B52D2_DB.'`.`mk_event_pendaftaran` p ON p.id=a.pendaftaran_id LEFT JOIN `'.B52D2_DB.'`.`mk_event_atlet` t ON t.id=a.atlet_id WHERE t.id IS NULL OR t.event_id<>p.event_id OR t.kontingen_id<>p.kontingen_id');
        foreach ($counts as $name=>$count) if (!in_array($name,['Pendaftaran','Anggota'],true) && $count!==0) $issues[]=$name.': '.$count;
        if ($counts['Anggota']!==0) $issues[]='Installer produksi hanya diizinkan saat tabel anggota kosong; jumlah sekarang '.$counts['Anggota'].'. Perlu jalur migrasi terpisah.';
    }
    $preflight=(!$issues);
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        if (!hash_equals($_SESSION['b52d2_csrf'],(string)($_POST['csrf']??''))) throw new RuntimeException('Token CSRF tidak valid.');
        if (($_POST['confirm']??'') !== 'BACKUP_PRODUKSI') throw new RuntimeException('Konfirmasi backup produksi belum diberikan.');
        if (!$preflight) throw new RuntimeException('Pra-pemeriksaan gagal. Instalasi tidak dijalankan.');
        foreach (['event_id','kontingen_id'] as $col) {
            if (!b52d2_column($pdo,'mk_event_pendaftaran_anggota',$col)) {
                $after=$col==='event_id'?'pendaftaran_id':'event_id';
                $pdo->exec('ALTER TABLE `'.B52D2_DB.'`.`mk_event_pendaftaran_anggota` ADD COLUMN `'.$col.'` BIGINT UNSIGNED NULL AFTER `'.$after.'`');
                $log[]='Kolom anggota '.$col.' ditambahkan.';
            }
        }
        // No member rows allowed, so no data backfill or UPDATE is needed.
        $pdo->exec('ALTER TABLE `'.B52D2_DB.'`.`mk_event_pendaftaran_anggota` MODIFY COLUMN `event_id` BIGINT UNSIGNED NOT NULL, MODIFY COLUMN `kontingen_id` BIGINT UNSIGNED NOT NULL');
        $log[]='Kolom penghubung anggota ditetapkan NOT NULL.';
        b52d2_ensure_index($pdo,'mk_event_pendaftaran','uq_b52c2_parent','id,event_id,kontingen_id',$log);
        b52d2_ensure_index($pdo,'mk_event_atlet','uq_b52c2_atlet','id,event_id,kontingen_id',$log);
        b52d2_ensure_fk($pdo,'mk_event_pendaftaran_anggota','fk_b52c2_anggota_parent','pendaftaran_id,event_id,kontingen_id','mk_event_pendaftaran','id,event_id,kontingen_id',$log);
        b52d2_ensure_fk($pdo,'mk_event_pendaftaran_anggota','fk_b52c2_anggota_atlet','atlet_id,event_id,kontingen_id','mk_event_atlet','id,event_id,kontingen_id',$log);
    }
    $f1=b52d2_fk($pdo,'mk_event_pendaftaran_anggota','fk_b52c2_anggota_parent');
    $f2=b52d2_fk($pdo,'mk_event_pendaftaran_anggota','fk_b52c2_anggota_atlet');
    $ready=($f1==='pendaftaran_id,event_id,kontingen_id -> mk_event_pendaftaran.id,mk_event_pendaftaran.event_id,mk_event_pendaftaran.kontingen_id' && $f2==='atlet_id,event_id,kontingen_id -> mk_event_atlet.id,mk_event_atlet.event_id,mk_event_atlet.kontingen_id');
    $status=$ready?'FOREIGN KEY GABUNGAN TERPASANG':'BELUM DIPASANG';
} catch (Throwable $e) {$issues[]=$e->getMessage(); $status='PERLU TELAAH';}
?>
<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>MassKenshi B5.2D.2 Produksi</title><style>
*{box-sizing:border-box}body{margin:0;background:#09101d;color:#edf5ff;font:15px/1.55 system-ui,Arial;padding:24px 12px}main{max-width:950px;margin:auto}.panel{background:#18253b;border:1px solid #364861;border-radius:14px;padding:22px;margin:15px 0}h1{font-size:28px}.muted{color:#afc2dd}.ok{color:#34e5a9}.warn{color:#ffcd75}.err{color:#ff8493}table{border-collapse:collapse;width:100%}td,th{text-align:left;border-bottom:1px solid #35465d;padding:9px}button{background:#d83d5b;color:white;border:0;border-radius:8px;padding:13px 18px;font-weight:700;cursor:pointer}label{display:block;margin:12px 0}code{color:#9debd9}a{color:#55dfca}
</style></head><body><main><h1>MassKenshi — B5.2D.2</h1><p class="muted">Pemasangan pengamanan relasi anggota–atlet pada PRODUKSI. Drawing tidak diaktifkan.</p>
<section class="panel"><h2>Database target</h2><p><code><?=b52d2_h($dbName)?></code></p><p class="warn">Hanya tabel mk_event_pendaftaran, mk_event_atlet, dan mk_event_pendaftaran_anggota yang dapat menerima DDL. Tidak ada migrasi data historis.</p></section>
<section class="panel"><h2>Hasil pemeriksaan</h2><table><tr><th>Pengujian</th><th>Jumlah</th></tr><?php foreach($counts as $k=>$n): ?><tr><td><?=b52d2_h($k)?></td><td><?=number_format($n,0,',','.')?></td></tr><?php endforeach; ?></table><?php foreach($issues as $e): ?><p class="err">✕ <?=b52d2_h($e)?></p><?php endforeach; ?><?php foreach($log as $msg): ?><p class="ok">✓ <?=b52d2_h($msg)?></p><?php endforeach; ?><h2 class="<?= $ready?'ok':'warn' ?>"><?=b52d2_h($status)?></h2>
<?php if (!$ready && $preflight && !$issues): ?><form method="post"><input type="hidden" name="csrf" value="<?=b52d2_h($_SESSION['b52d2_csrf'])?>"><label><input type="checkbox" name="confirm" value="BACKUP_PRODUKSI" required> Saya telah membuat dan memverifikasi backup database produksi serta memahami bahwa ALTER TABLE tidak otomatis rollback.</label><button type="submit">Pasang Pengamanan Produksi</button></form><?php endif; ?>
</section><section class="panel"><h2>Batas Pengamanan</h2><p>File ini hanya memasang relasi anggota dengan pendaftaran dan atlet. Validasi login event, status kelas, kuota, aturan peserta, dan integrasi Drawing tetap pekerjaan terpisah.</p><p class="warn">Hapus installer ini dari hosting setelah selesai. Jika gagal sebagian, jangan hapus indeks atau constraint yang terlanjur terpasang.</p><p><a href="manajemen_event.php">← Manajemen Kejuaraan</a></p></section></main></body></html>
