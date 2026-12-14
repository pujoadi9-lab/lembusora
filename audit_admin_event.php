<?php
/*
 * MASSKENSHI V5.01B - AUDIT ADMIN EVENT
 * READ ONLY - TIDAK MENGUBAH DATABASE
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/config.php';

if (
    ($_SESSION['admin_logged_in'] ?? false) !== true ||
    empty($_SESSION['admin_username'])
) {
    header('Location: login_admin.php');
    exit;
}

function mka_h($v) {
    return htmlspecialchars(
        (string)$v,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

if (!isset($pdo) || !($pdo instanceof PDO)) {
    http_response_code(503);
    exit('Koneksi database tidak tersedia.');
}

$username = (string)$_SESSION['admin_username'];

try {
    $q = $pdo->prepare("
        SELECT a.id, a.username,
               p.id AS profile_id,
               p.role
        FROM admin a
        INNER JOIN admins p
            ON p.username COLLATE utf8mb4_unicode_ci = a.username
        WHERE a.username = ?
        LIMIT 1
    ");
    $q->execute([$username]);
    $owner = $q->fetch(PDO::FETCH_ASSOC);

    $allowed = $owner && (
        $owner['role'] === 'superadmin' ||
        (
            (int)$owner['profile_id'] === 1 &&
            $username === 'masskenshi' &&
            trim((string)$owner['role']) === ''
        )
    );

    if (!$allowed) {
        http_response_code(403);
        exit('Akses khusus Super Admin.');
    }

    $ticket = $_SESSION['mk501_verified_v4'] ?? [];

    $verified = is_array($ticket)
        && (int)($ticket['id'] ?? 0)
            === (int)$owner['id']
        && hash_equals(
            $username,
            (string)($ticket['username'] ?? '')
        )
        && (int)($ticket['expires'] ?? 0) > time();

    if (!$verified) {
        http_response_code(403);
        exit(
            'Verifikasi Super Admin diperlukan. ' .
            'Buka manajemen_event.php, ' .
            'kemudian lakukan verifikasi kembali.'
        );
    }

    $events = $pdo->query("
        SELECT id, nama, kode, status
        FROM mk_events
        ORDER BY id DESC
    ")->fetchAll(PDO::FETCH_ASSOC);

    $accounts = $pdo->query("
        SELECT a.id, a.username,
               p.nama_lengkap, p.role
        FROM admin a
        LEFT JOIN admins p
            ON p.username COLLATE utf8mb4_unicode_ci = a.username
        ORDER BY a.username
    ")->fetchAll(PDO::FETCH_ASSOC);

    $withoutLogin = $pdo->query("
        SELECT p.username, p.nama_lengkap, p.role
        FROM admins p
        LEFT JOIN admin a
            ON a.username = p.username COLLATE utf8mb4_unicode_ci
        WHERE a.id IS NULL
        ORDER BY p.username
    ")->fetchAll(PDO::FETCH_ASSOC);

    $assignments = $pdo->query("
        SELECT ea.id, e.nama AS event_name,
               a.username, ea.admin_id,
               ea.role, ea.created_at
        FROM mk_event_admins ea
        INNER JOIN mk_events e
            ON e.id = ea.event_id
        LEFT JOIN admin a
            ON a.id = ea.admin_id
        ORDER BY e.id DESC, ea.id DESC
    ")->fetchAll(PDO::FETCH_ASSOC);

    $error = '';

} catch (Throwable $e) {
    error_log(
        '[MK V5.01B Audit] ' .
        get_class($e) . ': ' . $e->getMessage()
    );

    $error = 'Pemeriksaan database gagal. Periksa error_log.';
    $events = [];
    $accounts = [];
    $withoutLogin = [];
    $assignments = [];
}

?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport"
      content="width=device-width, initial-scale=1">
<title>MassKenshi V5.01B - Audit Admin Event</title>
<style>
*{box-sizing:border-box}
body{
    margin:0;
    background:#0d1424;
    color:#e8edf5;
    font:14px Arial,sans-serif;
}
main{
    max-width:1100px;
    margin:28px auto;
    padding:16px;
}
h1{margin-bottom:5px}
h2{font-size:18px}
p{line-height:1.6}
small,.muted{color:#aab8cc}
section{
    background:#182338;
    border:1px solid #34435b;
    border-radius:13px;
    padding:20px;
    margin:15px 0;
}
a{color:#80ded4}
.notice{
    background:#173b38;
    padding:13px;
    border-radius:8px;
    margin:12px 0;
}
.warning{background:#483924}
.error{background:#532b34}
.cards{
    display:grid;
    grid-template-columns:repeat(4,minmax(0,1fr));
    gap:10px;
}
.number{
    font-size:25px;
    font-weight:bold;
    margin-top:8px;
}
.scroll{overflow-x:auto}
table{
    width:100%;
    border-collapse:collapse;
    min-width:580px;
}
th,td{
    padding:11px;
    border-bottom:1px solid #34435b;
    text-align:left;
}
th{color:#9fded8}
@media(max-width:650px){
    .cards{grid-template-columns:1fr 1fr}
}
</style>
</head>
<body>
<main>

<a href="manajemen_event.php">
    ← Kembali ke Manajemen Event
</a>

<h1>MassKenshi V5.01B</h1>
<p class="muted">
    Audit Kesiapan Admin Multi-Kejuaraan
</p>

<div class="notice">
    Mode pemeriksaan saja.
    Halaman ini tidak mengubah database,
    akun, maupun hasil pertandingan.
</div>

<?php if ($error !== ''): ?>
<div class="notice error">
    <?= mka_h($error) ?>
</div>
<?php endif; ?>

<div class="cards">
    <section>
        <small>Kejuaraan</small>
        <div class="number"><?= count($events) ?></div>
    </section>
    <section>
        <small>Akun Login Admin</small>
        <div class="number"><?= count($accounts) ?></div>
    </section>
    <section>
        <small>Profil Tanpa Login Admin</small>
        <div class="number"><?= count($withoutLogin) ?></div>
    </section>
    <section>
        <small>Penugasan Event</small>
        <div class="number"><?= count($assignments) ?></div>
    </section>
</div>

<section>
<h2>1. Daftar Kejuaraan</h2>
<div class="scroll">
<table>
<thead>
<tr>
    <th>ID</th>
    <th>Nama Kejuaraan</th>
    <th>Kode</th>
    <th>Status</th>
</tr>
</thead>
<tbody>
<?php foreach ($events as $e): ?>
<tr>
    <td><?= (int)$e['id'] ?></td>
    <td><?= mka_h($e['nama']) ?></td>
    <td><?= mka_h($e['kode']) ?></td>
    <td><?= mka_h($e['status']) ?></td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div>
</section>

<section>
<h2>2. Akun yang Bisa Login Admin</h2>
<p class="muted">
    Data dari tabel admin, dicocokkan
    dengan profil pada tabel admins.
</p>
<div class="scroll">
<table>
<thead>
<tr>
    <th>ID Login</th>
    <th>Username</th>
    <th>Nama Profil</th>
    <th>Peran Profil</th>
</tr>
</thead>
<tbody>
<?php foreach ($accounts as $a): ?>
<tr>
    <td><?= (int)$a['id'] ?></td>
    <td><?= mka_h($a['username']) ?></td>
    <td><?= mka_h($a['nama_lengkap'] ?? '-') ?></td>
    <td><?= mka_h($a['role'] ?? 'Tidak ada profil') ?></td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div>
</section>

<section>
<h2>3. Profil Panitia Tanpa Akun Login Admin</h2>
<p class="muted">
    Akun di bawah tersedia pada tabel admins,
    tetapi tidak memiliki pasangan username
    pada tabel admin.
</p>
<div class="scroll">
<table>
<thead>
<tr>
    <th>Username</th>
    <th>Nama</th>
    <th>Peran</th>
</tr>
</thead>
<tbody>
<?php foreach ($withoutLogin as $a): ?>
<tr>
    <td><?= mka_h($a['username']) ?></td>
    <td><?= mka_h($a['nama_lengkap']) ?></td>
    <td><?= mka_h($a['role']) ?></td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div>

<?php if (!$withoutLogin): ?>
<div class="notice">
    Tidak ada profil tanpa pasangan akun login.
</div>
<?php endif; ?>
</section>

<section>
<h2>4. Penugasan Admin Event Saat Ini</h2>
<div class="scroll">
<table>
<thead>
<tr>
    <th>Kejuaraan</th>
    <th>Admin Login</th>
    <th>Peran</th>
    <th>Waktu Penugasan</th>
</tr>
</thead>
<tbody>
<?php foreach ($assignments as $a): ?>
<tr>
    <td><?= mka_h($a['event_name']) ?></td>
    <td>
        <?= mka_h(
            $a['username'] ?? 'Akun tidak ditemukan'
        ) ?>
        (ID <?= (int)$a['admin_id'] ?>)
    </td>
    <td><?= mka_h($a['role']) ?></td>
    <td><?= mka_h($a['created_at']) ?></td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div>

<?php if (!$assignments): ?>
<div class="notice">
    Belum ada penugasan Admin Event.
</div>
<?php endif; ?>
</section>

<section>
<h2>Langkah Berikutnya</h2>
<div class="notice warning">
    Sebelum membuat akun Admin Event baru,
    sistem login dan pemeriksaan hak akses
    pada modul lama perlu diperkuat.
    Akun event tidak boleh otomatis memperoleh
    akses Super Admin atau mengelola
    kejuaraan lain.
</div>
<p>
    Tahap lanjutan adalah manajemen akun,
    penugasan per kejuaraan, dan pengamanan
    akses sesuai identitas event.
</p>
</section>

</main>
</body>
</html>
