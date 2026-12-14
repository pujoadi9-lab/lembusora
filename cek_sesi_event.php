
<?php
/*
 * MASSKENSHI - DIAGNOSTIK SESI EVENT
 * Read-only. Tidak menampilkan nilai session ID.
 */

header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

$defaultName = session_name();

function mk_cek_sesi($name) {
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    session_id('');
    session_name($name);

    $cookieAda = isset($_COOKIE[$name]);

    // Jangan membuat sesi baru jika cookie belum ada.
    if (!$cookieAda) {
        return array(
            'cookie' => 'Tidak',
            'login_event' => 'Tidak',
            'login_admin' => 'Tidak'
        );
    }

    $ok = session_start(array('read_and_close' => true));

    $hasil = array(
        'cookie' => 'Ya',
        'login_event' => (
            $ok && !empty($_SESSION['mke_user_id'])
        ) ? 'Ya' : 'Tidak',
        'login_admin' => (
            $ok && !empty($_SESSION['admin_logged_in'])
        ) ? 'Ya' : 'Tidak'
    );

    $_SESSION = array();
    return $hasil;
}

$event = mk_cek_sesi('MK_EVENT_PORTAL');

$legacy = $defaultName !== 'MK_EVENT_PORTAL'
    ? mk_cek_sesi($defaultName)
    : $event;

function mk_tampil($s) {
    return htmlspecialchars(
        (string)$s,
        ENT_QUOTES,
        'UTF-8'
    );
}
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Diagnostik Sesi MassKenshi</title>
<style>
body{
    background:#0d1424;
    color:#e8edf5;
    font:15px Arial,sans-serif;
    padding:30px;
}
main{max-width:760px;margin:auto}
section{
    background:#182338;
    border:1px solid #34435b;
    border-radius:12px;
    padding:22px;
    margin:18px 0;
}
table{width:100%;border-collapse:collapse}
th,td{
    text-align:left;
    padding:12px;
    border-bottom:1px solid #34435b;
}
th{color:#83dfd3}
p{line-height:1.6}
</style>
</head>
<body>
<main>
<h1>MassKenshi — Pemeriksaan Sesi</h1>
<p>Diagnostik sementara V5.02A</p>

<section>
<table>
<tr>
<th>Pemeriksaan</th>
<th>Sesi Event</th>
<th>Sesi Default</th>
</tr>
<tr>
<td>Cookie tersedia</td>
<td><?= mk_tampil($event['cookie']) ?></td>
<td><?= mk_tampil($legacy['cookie']) ?></td>
</tr>
<tr>
<td>Login Admin Event terbaca</td>
<td><?= mk_tampil($event['login_event']) ?></td>
<td><?= mk_tampil($legacy['login_event']) ?></td>
</tr>
<tr>
<td>Login Admin Utama terbaca</td>
<td><?= mk_tampil($event['login_admin']) ?></td>
<td><?= mk_tampil($legacy['login_admin']) ?></td>
</tr>
</table>
</section>

<section>
<p>
Pemeriksaan ini tidak menampilkan isi cookie,
password, token keamanan, maupun session ID.
</p>
<p>
Setelah pemeriksaan selesai, hapus file
cek_sesi_event.php dari hosting.
</p>
</section>
</main>
</body>
</html>
