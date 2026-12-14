<?php
/*
 * MASSKENSHI V5.02B - B3.4C.1
 * PREFLIGHT MIGRASI FOREIGN KEY
 *
 * READ ONLY.
 * Tidak menjalankan ALTER TABLE.
 * Khusus Super Admin terverifikasi.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/config.php';

header('Cache-Control: private, no-store');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');

function b34c_h($s) {
    return htmlspecialchars(
        (string)$s,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

function b34c_indexes(PDO $pdo, string $table): array {
    $q = $pdo->prepare("
        SELECT INDEX_NAME, NON_UNIQUE,
               GROUP_CONCAT(
                   COLUMN_NAME
                   ORDER BY SEQ_IN_INDEX
                   SEPARATOR ','
               ) AS cols
        FROM information_schema.statistics
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = ?
        GROUP BY INDEX_NAME, NON_UNIQUE
    ");
    $q->execute([$table]);
    return $q->fetchAll(PDO::FETCH_ASSOC);
}

function b34c_has_fk(PDO $pdo): bool {
    $q = $pdo->query("
        SELECT CONSTRAINT_NAME,
               GROUP_CONCAT(
                   COLUMN_NAME
                   ORDER BY ORDINAL_POSITION
                   SEPARATOR ','
               ) AS cols,
               GROUP_CONCAT(
                   REFERENCED_COLUMN_NAME
                   ORDER BY ORDINAL_POSITION
                   SEPARATOR ','
               ) AS refs
        FROM information_schema.KEY_COLUMN_USAGE
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'mk_event_atlet'
          AND REFERENCED_TABLE_NAME =
              'mk_event_kontingen'
        GROUP BY CONSTRAINT_NAME
    ");

    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $fk) {
        if (
            $fk['cols'] === 'event_id,kontingen_id'
            && $fk['refs'] === 'event_id,id'
        ) {
            return true;
        }
    }
    return false;
}

/* AUTORISASI SUPER ADMIN */

$username = (string)(
    $_SESSION['admin_username'] ?? ''
);

if (
    ($_SESSION['admin_logged_in'] ?? false) !== true
    || $username === ''
) {
    http_response_code(403);
    exit('Login Super Admin diperlukan.');
}

try {
    if (!isset($pdo) || !($pdo instanceof PDO)) {
        throw new RuntimeException('PDO tidak tersedia.');
    }

    $q = $pdo->prepare(
        'SELECT id FROM admin WHERE username = ? LIMIT 1'
    );
    $q->execute([$username]);
    $accountId = $q->fetchColumn();

    $q = $pdo->prepare(
        'SELECT id, role FROM admins
         WHERE username = ? LIMIT 1'
    );
    $q->execute([$username]);
    $profile = $q->fetch(PDO::FETCH_ASSOC);

    $role = trim((string)($profile['role'] ?? ''));

    $allowed = $accountId !== false && $profile
        && (
            $role === 'superadmin'
            || (
                $role === ''
                && (int)$profile['id'] === 1
                && $username === 'masskenshi'
            )
        );

    $ticket = $_SESSION['mk501_verified_v4'] ?? [];

    $verified = $allowed
        && is_array($ticket)
        && (int)($ticket['id'] ?? 0)
            === (int)$accountId
        && hash_equals(
            $username,
            (string)($ticket['username'] ?? '')
        )
        && (int)($ticket['expires'] ?? 0) > time();

    if (!$verified) {
        http_response_code(403);
        exit(
            'Verifikasi Super Admin diperlukan. ' .
            '<a href="manajemen_event.php">' .
            'Kembali ke Manajemen Kejuaraan</a>'
        );
    }

} catch (Throwable $e) {
    http_response_code(503);
    exit('Otorisasi tidak dapat diperiksa.');
}

/* PEMERIKSAAN GLOBAL */

$problems = [];
$parentUnique = false;
$childIndex = false;
$fkInstalled = false;
$orphan = 0;
$mismatch = 0;
$total = 0;
$ready = false;

try {
    $q = $pdo->query("
        SELECT COUNT(*) AS total,
               COALESCE(SUM(
                   CASE WHEN k.id IS NULL
                   THEN 1 ELSE 0 END
               ), 0) AS orphan_count,
               COALESCE(SUM(
                   CASE
                   WHEN k.id IS NOT NULL
                    AND k.event_id <> a.event_id
                   THEN 1 ELSE 0 END
               ), 0) AS mismatch_count
        FROM mk_event_atlet a
        LEFT JOIN mk_event_kontingen k
            ON k.id = a.kontingen_id
    ");

    $data = $q->fetch(PDO::FETCH_ASSOC);

    $total = (int)$data['total'];
    $orphan = (int)$data['orphan_count'];
    $mismatch = (int)$data['mismatch_count'];

    if ($orphan || $mismatch) {
        $problems[] =
            'Masih ada relasi yang tidak konsisten.';
    }

    foreach (
        b34c_indexes($pdo, 'mk_event_kontingen')
        as $index
    ) {
        if (
            (int)$index['NON_UNIQUE'] === 0
            && $index['cols'] === 'event_id,id'
        ) {
            $parentUnique = true;
        }
    }

    foreach (
        b34c_indexes($pdo, 'mk_event_atlet')
        as $index
    ) {
        $cols = (string)$index['cols'];

        if (
            $cols === 'event_id,kontingen_id'
            || strpos(
                $cols,
                'event_id,kontingen_id,'
            ) === 0
        ) {
            $childIndex = true;
        }
    }

    $fkInstalled = b34c_has_fk($pdo);

    if (!$childIndex) {
        $problems[] =
            'Indeks gabungan atlet belum tersedia.';
    }

    $ready = !$problems;

} catch (Throwable $e) {
    error_log('[MK B3.4C] Preflight failed');
    $problems[] =
        'Pemeriksaan database tidak berhasil.';
}

/*
 * SQL DITAMPILKAN, TIDAK DIEKSEKUSI.
 */

$sql = [];

if ($ready && !$parentUnique) {
    $sql[] =
        "ALTER TABLE mk_event_kontingen\n" .
        "ADD UNIQUE KEY uq_event_kontingen_pair " .
        "(event_id, id);";
}

if ($ready && !$fkInstalled) {
    $sql[] =
        "ALTER TABLE mk_event_atlet\n" .
        "ADD CONSTRAINT fk_atlet_kontingen_same_event\n" .
        "FOREIGN KEY (event_id, kontingen_id)\n" .
        "REFERENCES mk_event_kontingen " .
        "(event_id, id)\n" .
        "ON UPDATE RESTRICT ON DELETE RESTRICT;";
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>MassKenshi B3.4C</title>
<style>
*{box-sizing:border-box}
body{
    margin:0;padding:22px;
    background:#0b1220;color:#e2e8f0;
    font-family:Arial,sans-serif
}
main{max-width:850px;margin:30px auto}
section{
    background:#172338;
    border:1px solid #334155;
    border-radius:13px;
    padding:22px;margin:15px 0
}
h1{margin-bottom:5px}
a{color:#5eead4}
p{line-height:1.6}
.good{color:#34d399}
.warn{color:#fbbf24}
.bad{color:#fca5a5}
.small{font-size:13px;color:#94a3b8}
code,pre{
    font-family:Consolas,monospace
}
pre{
    padding:16px;
    white-space:pre-wrap;
    background:#0b1220;
    border-radius:9px;
    border:1px solid #475569;
    overflow-wrap:anywhere
}
.row{
    padding:12px 0;
    border-bottom:1px solid #334155
}
.row span{float:right;font-weight:bold}
@media(max-width:600px){
    body{padding:12px}
    section{padding:15px}
}
</style>
</head>
<body>
<main>
<p>
<a href="manajemen_event.php">
    ← Manajemen Kejuaraan
</a>
</p>

<h1>MassKenshi V5.02B — B3.4C</h1>
<p class="small">
    Pemeriksaan Persiapan Migrasi · READ ONLY
</p>

<section>
<h2>Hasil Pemeriksaan</h2>

<div class="row">
    Total Atlet Event
    <span><?= $total ?></span>
</div>

<div class="row">
    Kontingen Hilang
    <span><?= $orphan ?></span>
</div>

<div class="row">
    Relasi Beda Event
    <span><?= $mismatch ?></span>
</div>

<div class="row">
    Indeks Gabungan Atlet
    <span><?= $childIndex ? 'ADA' : 'BELUM' ?></span>
</div>

<div class="row">
    Indeks Unik Kontingen
    <span><?= $parentUnique ? 'ADA' : 'BELUM' ?></span>
</div>

<div class="row">
    Foreign Key Gabungan
    <span><?= $fkInstalled ? 'ADA' : 'BELUM' ?></span>
</div>

<h3 class="<?= $ready ? 'good' : 'bad' ?>">
    <?= $ready
        ? 'PREFLIGHT LULUS'
        : 'PREFLIGHT BELUM LULUS' ?>
</h3>

<?php foreach ($problems as $p): ?>
<p class="bad"><?= b34c_h($p) ?></p>
<?php endforeach; ?>

</section>

<section>
<h2>Rencana Perubahan Database</h2>

<?php if (!$ready): ?>

<p class="bad">
    SQL migrasi tidak ditampilkan
    karena pemeriksaan belum lulus.
</p>

<?php elseif (!$sql): ?>

<p class="good">
    Indeks dan foreign key gabungan
    yang diperiksa sudah tersedia.
</p>

<?php else: ?>

<p class="warn">
    SQL berikut hanya untuk pengujian
    pada SALINAN database.
    Jangan jalankan langsung di produksi.
</p>

<pre><?= b34c_h(implode("\n\n", $sql)) ?></pre>

<?php endif; ?>

</section>

<section>
<h2>Kesimpulan</h2>
<p>
    Halaman ini tidak menjalankan
    CREATE, ALTER, INSERT, UPDATE,
    atau DELETE.
</p>
<p class="small">
    Perubahan struktur membutuhkan
    backup, pengujian pada salinan database,
    dan verifikasi hasil setelah migrasi.
</p>
</section>
</main>
</body>
</html>
