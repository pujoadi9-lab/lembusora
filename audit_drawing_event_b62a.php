<?php
/**
 * MASSKENSHI V6 - B6.2A
 * Audit Struktur Drawing Multi-Event
 * READ ONLY - TIDAK MENGUBAH DATA
 */

require_once __DIR__ . '/auth_event.php';

header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function b62h($v): string {
    return htmlspecialchars(
        (string)($v ?? ''),
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

if (
    !isset($pdo) ||
    !($pdo instanceof PDO) ||
    (int)($mkEventId ?? 0) <= 0 ||
    ($mkEventUser['role'] ?? '') !== 'admin_event'
) {
    http_response_code(403);
    exit('Akses Admin Event diperlukan.');
}

$pdo->setAttribute(
    PDO::ATTR_ERRMODE,
    PDO::ERRMODE_EXCEPTION
);

$eventId = (int)$mkEventId;
$event = null;
$classes = [];
$legacy = [];
$error = '';

try {
    $s = $pdo->prepare(
        "SELECT id, nama, kode, status
         FROM mk_events
         WHERE id = ?
         LIMIT 1"
    );
    $s->execute([$eventId]);
    $event = $s->fetch(PDO::FETCH_ASSOC);

    if (!$event) {
        throw new RuntimeException(
            'Event tidak tersedia.'
        );
    }

    // Struktur legacy: hanya metadata tabel.
    $s = $pdo->query(
        "SELECT
            TABLE_NAME,
            COLUMN_NAME,
            DATA_TYPE
         FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE()
           AND (
               TABLE_NAME LIKE '%drawing%'
               OR TABLE_NAME LIKE '%bagan%'
               OR TABLE_NAME LIKE '%pertandingan%'
               OR TABLE_NAME LIKE '%skor%'
               OR TABLE_NAME LIKE '%jadwal%'
           )
         ORDER BY TABLE_NAME, ORDINAL_POSITION"
    );

    foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $legacy[$r['TABLE_NAME']][] = [
            'name' => $r['COLUMN_NAME'],
            'type' => $r['DATA_TYPE']
        ];
    }

    // Daftar kelas event dari akun login.
    $s = $pdo->prepare(
        "SELECT
            k.id,
            k.kode_kelas,
            k.nama_kelas,
            k.jenis,
            k.status,
            k.is_active,
            c.jumlah_peserta,
            c.format_bagan,
            (
                SELECT COUNT(*)
                FROM mk_event_pendaftaran p
                WHERE p.event_id = k.event_id
                  AND p.kelas_id = k.id
                  AND p.is_active = 1
            ) AS total_pendaftar
         FROM mk_event_kelas k
         LEFT JOIN mk_event_kelas_config c
           ON c.kelas_id = k.id
         WHERE k.event_id = ?
         ORDER BY k.id"
    );

    $s->execute([$eventId]);
    $classes = $s->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $e) {
    error_log('[MassKenshi B62A] ' . $e->getMessage());
    $error =
        'Pemeriksaan gagal. Periksa tabel dan log PHP.';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport"
      content="width=device-width,initial-scale=1">
<title>MassKenshi - Audit Drawing V6</title>
<style>
*{box-sizing:border-box}
body{
    margin:0;padding:28px 16px;
    background:#090f1d;color:#edf4ff;
    font-family:Arial,sans-serif
}
main{max-width:1150px;margin:auto}
h1{font-size:30px}
h2{font-size:21px}
p{line-height:1.65}
.card{
    background:#19253a;
    border:1px solid #354760;
    border-radius:15px;
    padding:23px;margin:17px 0
}
a{color:#40dfca}
.green{color:#36e0a4}
.yellow{color:#ffd16e}
.red{color:#ff8585}
.muted{color:#abc1df}
table{width:100%;border-collapse:collapse}
th,td{
    padding:12px;
    text-align:left;
    border-bottom:1px solid #354760;
    vertical-align:top;
    font-size:13px
}
th{color:#afc7e7}
.scroll{overflow-x:auto}
summary{
    cursor:pointer;
    color:#45dfcb;
    padding:10px 0
}
.tag{
    display:inline-block;
    padding:5px 9px;
    border:1px solid #667b96;
    border-radius:20px
}
</style>
</head>
<body>
<main>

<p>
<a href="dashboard_event_v6.php">
    &larr; Dashboard Admin Event
</a>
</p>

<h1>Audit Drawing Multi-Event</h1>

<p class="muted">
MassKenshi V6 — B6.2A · READ ONLY
</p>

<section class="card">
<h2><?= b62h($event['nama'] ?? 'Event') ?></h2>

<p>
Event ID: <?= $eventId ?>
· Kode: <?= b62h($event['kode'] ?? '-') ?>
</p>

<p class="yellow">
Tahap ini hanya memeriksa kesiapan.
Tidak menjalankan undian,
tidak membuat bagan, dan tidak mengubah
hasil pertandingan PORPROV 2026.
</p>
</section>

<?php if ($error): ?>
<section class="card red"><?= b62h($error) ?></section>
<?php else: ?>

<section class="card">
<h2>1. Kelas dan Peserta Event</h2>

<div class="scroll">
<table>
<thead>
<tr>
<th>Kelas</th>
<th>Jenis</th>
<th>Format Bagan</th>
<th>Atlet per Entri</th>
<th>Terdaftar</th>
<th>Status</th>
</tr>
</thead>
<tbody>

<?php foreach ($classes as $c): ?>
<tr>
<td>
<strong><?= b62h($c['nama_kelas']) ?></strong>
<div class="muted">
<?= b62h($c['kode_kelas']) ?>
</div>
</td>

<td><?= b62h($c['jenis']) ?></td>

<td>
<?= b62h($c['format_bagan'] ?? 'Belum diatur') ?>
</td>

<td>
<?= b62h($c['jumlah_peserta'] ?? '-') ?>
</td>

<td>
<strong><?= (int)$c['total_pendaftar'] ?></strong>
</td>

<td>
<span class="tag">
<?= b62h(
    (int)$c['is_active'] === 1
        ? $c['status']
        : 'nonaktif'
) ?>
</span>
</td>
</tr>
<?php endforeach; ?>

<?php if (!$classes): ?>
<tr>
<td colspan="6">Belum ada kelas event.</td>
</tr>
<?php endif; ?>

</tbody>
</table>
</div>
</section>

<section class="card">
<h2>2. Inventaris Struktur Pertandingan Lama</h2>

<p class="muted">
Daftar ini hanya menunjukkan tabel dan kolom
yang terdeteksi. Belum membuktikan bahwa
semuanya aman untuk multi-event.
</p>

<?php foreach ($legacy as $table => $columns): ?>
<details>
<summary>
<?= b62h($table) ?>
— <?= count($columns) ?> kolom
</summary>

<div class="scroll">
<table>
<tr><th>Kolom</th><th>Tipe</th></tr>
<?php foreach ($columns as $col): ?>
<tr>
<td><?= b62h($col['name']) ?></td>
<td><?= b62h($col['type']) ?></td>
</tr>
<?php endforeach; ?>
</table>
</div>
</details>
<?php endforeach; ?>

<?php if (!$legacy): ?>
<p>Belum ditemukan tabel berdasarkan pola nama.</p>
<?php endif; ?>
</section>

<section class="card">
<h2>3. Kesimpulan Pengamanan</h2>

<p class="yellow">
Drawing multi-event belum diaktifkan.
</p>

<p>
Modul Drawing baru harus mengambil peserta
berdasarkan event_id sesi login, menyimpan
bagan pada struktur terpisah, dan tidak
menggunakan data pertandingan legacy.
</p>

<p>
Fitur drawing lama seperti BYE, Embu,
Randori, dan format pertandingan akan
diadaptasi setelah relasi datanya dipastikan.
</p>
</section>

<?php endif; ?>

</main>
</body>
</html>
