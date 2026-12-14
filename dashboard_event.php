
<?php
/*
 * MASSKENSHI V5.02A
 * DASHBOARD PER KEJUARAAN
 * READ ONLY - TANPA PERUBAHAN DATABASE
 */

// Gunakan namespace sesi yang sama dengan Portal Admin Event.
if (session_status() === PHP_SESSION_NONE) {
    session_name('MK_EVENT_PORTAL');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/masskenshi/',
        'secure' => !empty($_SERVER['HTTPS'])
            && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
    session_start();
}

require_once __DIR__ . '/config.php';

header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');

function mke52_h($value) {
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

function mke52_date($value) {
    if (empty($value)) {
        return '-';
    }

    try {
        return (new DateTimeImmutable($value))
            ->format('d-m-Y');
    } catch (Throwable $e) {
        return '-';
    }
}

function mke52_role($value) {
    $roles = [
        'admin_event' => 'Admin Event',
        'panitia_registrasi' => 'Panitia Registrasi',
        'panitia_pertandingan' => 'Panitia Pertandingan'
    ];

    return $roles[$value] ?? 'Tidak dikenal';
}

$portalUrl = 'manajemen_admin_event.php?portal=1';
$userId = filter_var(
    $_SESSION['mke_user_id'] ?? null,
    FILTER_VALIDATE_INT
);

if (!$userId || $userId < 1) {
    http_response_code(403);
    exit(
        '<!doctype html><html lang="id"><meta charset="utf-8">' .
        '<title>Akses Ditolak</title>' .
        '<body style="font:16px Arial;padding:35px;' .
        'background:#0d1424;color:#fff">' .
        '<h2>Sesi Admin Event belum tersedia.</h2>' .
        '<p>Silakan login melalui Portal Admin Event.</p>' .
        '<a style="color:#80ded4" href="' .
        mke52_h($portalUrl) .
        '">Buka Portal Admin Event</a></body></html>'
    );
}

if (!isset($pdo) || !($pdo instanceof PDO)) {
    http_response_code(503);
    exit('Koneksi database tidak tersedia.');
}

try {
    /*
     * PENTING:
     * Ambil satu event berdasarkan akun sesi.
     * Jangan memakai event_id dari URL/GET.
     */
    $stmt = $pdo->prepare("
        SELECT
            u.id,
            u.username,
            u.nama_lengkap,
            u.role,
            u.is_active,
            u.event_id,
            e.nama AS nama_event,
            e.kode AS kode_event,
            e.lokasi,
            e.tanggal_mulai,
            e.tanggal_selesai,
            e.status AS status_event
        FROM mk_event_users u
        INNER JOIN mk_events e
            ON e.id = u.event_id
        WHERE u.id = ?
        LIMIT 1
    ");

    $stmt->execute([$userId]);
    $data = $stmt->fetch(PDO::FETCH_ASSOC);

    $allowedRoles = [
        'admin_event',
        'panitia_registrasi',
        'panitia_pertandingan'
    ];

    if (
        !$data ||
        (int)$data['is_active'] !== 1 ||
        $data['status_event'] === 'arsip' ||
        !in_array($data['role'], $allowedRoles, true)
    ) {
        unset($_SESSION['mke_user_id']);
        http_response_code(403);
        exit(
            'Akses kejuaraan tidak tersedia. ' .
            '<a href="' . mke52_h($portalUrl) .
            '">Kembali ke Portal</a>'
        );
    }

} catch (Throwable $e) {
    error_log(
        '[MK V5.02A] ' .
        get_class($e) . ': ' . $e->getCode()
    );

    http_response_code(503);
    exit(
        'Gagal membaca informasi kejuaraan. ' .
        'Periksa error_log pada hosting.'
    );
}

// Gunakan token CSRF yang sudah dibuat saat login portal.
$logoutCsrf = $_SESSION['mke_portal_csrf'] ?? '';

?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport"
      content="width=device-width,initial-scale=1">
<title>
<?= mke52_h($data['nama_event']) ?> - MassKenshi
</title>

<style>
:root {
    --bg:#0c1424;
    --panel:#18243a;
    --panel2:#101d30;
    --border:#344761;
    --text:#e7edf8;
    --muted:#aab8ca;
    --teal:#0d9488;
}
*{box-sizing:border-box}
body{
    margin:0;
    background:var(--bg);
    color:var(--text);
    font:14px Arial,sans-serif;
}
header{
    background:#132138;
    border-bottom:1px solid var(--border);
    padding:15px 0;
}
.wrap{
    max-width:1150px;
    margin:auto;
    padding:0 20px;
}
.head{
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:15px;
    flex-wrap:wrap;
}
.brand{
    font-size:21px;
    font-weight:700;
    letter-spacing:.3px;
}
.brand small{
    display:block;
    font-size:11px;
    color:var(--muted);
    margin-top:5px;
    font-weight:normal;
}
main{
    max-width:1150px;
    margin:28px auto;
    padding:0 20px 35px;
}
h1{
    font-size:26px;
    margin:0 0 10px;
}
h2{
    font-size:17px;
    margin:0 0 15px;
}
h3{
    font-size:15px;
    margin:0 0 9px;
}
p{line-height:1.6}
.muted{color:var(--muted)}
.hero{
    background:linear-gradient(
        120deg,#123c45,#18243a 65%
    );
    border:1px solid #326572;
    border-radius:15px;
    padding:28px;
    margin-bottom:18px;
}
.eyebrow{
    text-transform:uppercase;
    letter-spacing:1px;
    font-size:11px;
    color:#95dbd3;
    font-weight:bold;
    margin-bottom:11px;
}
.tag{
    display:inline-block;
    padding:7px 12px;
    border-radius:30px;
    background:#28485a;
    font-size:12px;
}
.grid{
    display:grid;
    grid-template-columns:repeat(4,minmax(0,1fr));
    gap:13px;
}
.card{
    background:var(--panel);
    border:1px solid var(--border);
    border-radius:13px;
    padding:19px;
    min-width:0;
}
.card .label{
    font-size:12px;
    color:var(--muted);
    margin-bottom:10px;
}
.card .value{
    font-size:15px;
    font-weight:700;
    overflow-wrap:anywhere;
}
.section{
    margin-top:19px;
    background:var(--panel);
    border:1px solid var(--border);
    border-radius:13px;
    padding:22px;
}
.modules{
    display:grid;
    grid-template-columns:repeat(3,minmax(0,1fr));
    gap:12px;
}
.module{
    border:1px solid #39495f;
    background:var(--panel2);
    border-radius:11px;
    padding:17px;
}
.module p{
    font-size:12px;
    color:var(--muted);
    margin:0 0 12px;
}
.locked{
    color:#cbd4e3;
    background:#354255;
    display:inline-block;
    border-radius:20px;
    padding:5px 10px;
    font-size:11px;
}
.notice{
    padding:14px;
    background:#213e39;
    border:1px solid #3c7163;
    border-radius:9px;
    line-height:1.6;
}
.actions{
    display:flex;
    align-items:center;
    flex-wrap:wrap;
    gap:10px;
}
a{color:#83dfd3}
button,.linkbtn{
    background:var(--teal);
    color:#fff;
    border:0;
    text-decoration:none;
    border-radius:8px;
    padding:10px 15px;
    font-size:13px;
    cursor:pointer;
}
button.secondary{
    background:#445771;
}
footer{
    padding:24px 0;
    text-align:center;
    color:var(--muted);
    font-size:12px;
}
@media(max-width:850px){
    .grid{grid-template-columns:repeat(2,minmax(0,1fr))}
    .modules{grid-template-columns:repeat(2,minmax(0,1fr))}
}
@media(max-width:560px){
    .grid,.modules{grid-template-columns:1fr}
    h1{font-size:22px}
    .hero{padding:20px}
}
</style>
</head>

<body>

<header>
<div class="wrap head">
    <div class="brand">
        MassKenshi
        <small>Event Management Dashboard</small>
    </div>

    <div class="actions">
        <span class="tag">
            <?= mke52_h(mke52_role($data['role'])) ?>
        </span>
        <a href="<?= mke52_h($portalUrl) ?>">
            Portal Akun
        </a>

        <?php if ($logoutCsrf !== ''): ?>
        <form method="post"
              action="<?= mke52_h($portalUrl) ?>"
              style="margin:0">
            <input type="hidden"
                   name="csrf"
                   value="<?= mke52_h($logoutCsrf) ?>">
            <input type="hidden"
                   name="action" value="logout">
            <button class="secondary" type="submit">
                Keluar
            </button>
        </form>
        <?php endif; ?>
    </div>
</div>
</header>

<main>

<div class="hero">
    <div class="eyebrow">
        Dashboard Kejuaraan
    </div>

    <h1><?= mke52_h($data['nama_event']) ?></h1>

    <p class="muted">
        Selamat datang,
        <strong>
            <?= mke52_h($data['nama_lengkap']) ?>
        </strong>.
        Anda sedang berada di ruang kerja
        kejuaraan yang ditugaskan.
    </p>

    <span class="tag">
        Status:
        <?= mke52_h(ucfirst($data['status_event'])) ?>
    </span>
</div>

<div class="grid">

<div class="card">
    <div class="label">Kode Kejuaraan</div>
    <div class="value">
        <?= mke52_h($data['kode_event']) ?>
    </div>
</div>

<div class="card">
    <div class="label">Lokasi</div>
    <div class="value">
        <?= mke52_h($data['lokasi'] ?: '-') ?>
    </div>
</div>

<div class="card">
    <div class="label">Tanggal Mulai</div>
    <div class="value">
        <?= mke52_h(
            mke52_date($data['tanggal_mulai'])
        ) ?>
    </div>
</div>

<div class="card">
    <div class="label">Tanggal Selesai</div>
    <div class="value">
        <?= mke52_h(
            mke52_date($data['tanggal_selesai'])
        ) ?>
    </div>
</div>

</div>

<div class="section">
<h2>Modul Kejuaraan</h2>
<p class="muted">
    Seluruh modul di bawah masih dalam tahap
    pengembangan dan belum diaktifkan.
</p>

<div class="modules">

<div class="module">
    <h3>Kontingen & Atlet</h3>
    <p>
        Pendaftaran kontingen, atlet,
        dan verifikasi peserta.
    </p>
    <span class="locked">Terkunci</span>
</div>

<div class="module">
    <h3>Manajemen Kelas</h3>
    <p>
        Pengaturan kelas Embu, Randori,
        kategori, dan sistem pertandingan.
    </p>
    <span class="locked">Terkunci</span>
</div>

<div class="module">
    <h3>Drawing</h3>
    <p>
        Undian, bagan pertandingan,
        dan pengaturan BYE.
    </p>
    <span class="locked">Terkunci</span>
</div>

<div class="module">
    <h3>Jadwal Pertandingan</h3>
    <p>
        Court, waktu pertandingan,
        dan pemeriksaan benturan atlet.
    </p>
    <span class="locked">Terkunci</span>
</div>

<div class="module">
    <h3>Penilaian & Pengesahan</h3>
    <p>
        Input nilai wasit, hasil,
        dan pengesahan pertandingan.
    </p>
    <span class="locked">Terkunci</span>
</div>

<div class="module">
    <h3>Laporan & Medali</h3>
    <p>
        Rekap hasil, perolehan medali,
        dan laporan akhir kejuaraan.
    </p>
    <span class="locked">Terkunci</span>
</div>

</div>
</div>

<div class="section">
<h2>Keamanan Ruang Kerja</h2>

<div class="notice">
    Dashboard ini hanya membaca identitas
    kejuaraan berdasarkan akun yang sedang login.

    Data atlet, kontingen, drawing, jadwal,
    nilai wasit, dan hasil pertandingan
    PORPROV Jawa Tengah 2026 tidak ditampilkan
    maupun diubah melalui halaman ini.
</div>

<p class="muted">
    Dashboard bersifat read-only.
    Akses operasional hanya akan dibuka
    setelah pemeriksaan isolasi data dan
    hak akses antar-kejuaraan selesai.
</p>
</div>

</main>

<footer>
MassKenshi V5.02A — Dashboard Admin Event
</footer>

</body>
</html>
