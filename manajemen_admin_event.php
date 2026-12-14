<?php
/*
 * MASSKENSHI V5.02A - FIX DASHBOARD EVENT
 * Portal dan Dashboard memakai satu file PHP.
 * Mempertahankan fitur Manajemen Admin Event.
 * Tidak mengubah tabel pertandingan PORPROV 2026.
 */

$isPortal = isset($_GET['portal']);

if ($isPortal) {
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


} else {
    // Sesi Super Admin: mulai sebelum memuat config.php,
    // sama dengan manajemen_event.php yang telah berhasil.
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    require_once __DIR__ . '/config.php';
}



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

function mke52_exists(PDO $db, $name) {
    $q = $db->prepare(
        "SELECT COUNT(*) FROM information_schema.tables
         WHERE table_schema = DATABASE()
         AND table_name = ?"
    );
    $q->execute([$name]);
    return (int)$q->fetchColumn() > 0;
}

function mke52_role($role) {
    $names = [
        'admin_event' => 'Admin Event',
        'panitia_registrasi' => 'Panitia Registrasi',
        'panitia_pertandingan' => 'Panitia Pertandingan'
    ];

    return $names[$role] ?? 'Tidak dikenal';
}

function mke52_date($value) {
    if (!$value) {
        return '-';
    }

    try {
        return (new DateTimeImmutable($value))
            ->format('d-m-Y');
    } catch (Throwable $e) {
        return '-';
    }
}

function mke52_log(PDO $db, $actor, $action, $id, $event) {
    $q = $db->prepare(
        "INSERT INTO mk_event_admin_logs
         (actor_username, action_name,
          target_user_id, event_id)
         VALUES (?, ?, ?, ?)"
    );
    $q->execute([$actor, $action, $id, $event]);
}

function mke52_valid_role($role) {
    return in_array($role, [
        'admin_event',
        'panitia_registrasi',
        'panitia_pertandingan'
    ], true);
}

if (!isset($pdo) || !($pdo instanceof PDO)) {
    http_response_code(503);
    exit('Koneksi database MassKenshi tidak tersedia.');
}

$csrfKey = $isPortal
    ? 'mke_portal_csrf'
    : 'mke_manage_csrf';

if (empty($_SESSION[$csrfKey])) {
    $_SESSION[$csrfKey] = bin2hex(random_bytes(32));
}

$csrf = $_SESSION[$csrfKey];
$error = '';
$success = '';
$eventUser = null;
$events = [];
$users = [];
$logs = [];
$installed = false;

$portalUrl = 'manajemen_admin_event.php?portal=1';
$dashboardUrl =
    'manajemen_admin_event.php?portal=1&dashboard=1';

$viewDashboard = $isPortal
    && ($_GET['dashboard'] ?? '') === '1';

/* =====================================================
   PORTAL ADMIN EVENT
   ===================================================== */

if ($isPortal) {
    try {
        $installed = mke52_exists(
            $pdo,
            'mk_event_users'
        );

        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
            if (!hash_equals(
                $csrf,
                (string)($_POST['csrf'] ?? '')
            )) {
                throw new RuntimeException(
                    'Token keamanan tidak sesuai.'
                );
            }

            $action = (string)($_POST['action'] ?? '');

            if ($action === 'logout') {
                unset(
                    $_SESSION['mke_user_id'],
                    $_SESSION['mke_auth_tag']
                );

                session_regenerate_id(true);
                $success = 'Anda berhasil keluar.';

            } elseif ($action === 'login') {
                if (!$installed) {
                    throw new RuntimeException(
                        'Fondasi Admin Event belum tersedia.'
                    );
                }

                $attempts = (int)(
                    $_SESSION['mke_attempts'] ?? 0
                );

                $until = (int)(
                    $_SESSION['mke_attempt_until'] ?? 0
                );

                if (time() > $until) {
                    $attempts = 0;
                }

                if ($attempts >= 5 && time() <= $until) {
                    throw new RuntimeException(
                        'Terlalu banyak percobaan login. ' .
                        'Coba kembali setelah 15 menit.'
                    );
                }

                $username = trim(
                    (string)($_POST['username'] ?? '')
                );

                $password = (string)(
                    $_POST['password'] ?? ''
                );

                $q = $pdo->prepare(
                    "SELECT u.id, u.password_hash,
                            u.is_active, u.role,
                            e.status AS event_status
                     FROM mk_event_users u
                     INNER JOIN mk_events e
                         ON e.id = u.event_id
                     WHERE u.username = ?
                     LIMIT 1"
                );

                $q->execute([$username]);
                $found = $q->fetch(PDO::FETCH_ASSOC);

                $valid = $found
                    && (int)$found['is_active'] === 1
                    && $found['event_status'] !== 'arsip'
                    && mke52_valid_role($found['role'])
                    && password_verify(
                        $password,
                        (string)$found['password_hash']
                    );

                if (!$valid) {
                    $_SESSION['mke_attempts'] =
                        $attempts + 1;
                    $_SESSION['mke_attempt_until'] =
                        time() + 900;

                    throw new RuntimeException(
                        'Username atau password tidak valid.'
                    );
                }

                session_regenerate_id(true);

                $_SESSION['mke_user_id'] =
                    (int)$found['id'];

                // Membatalkan sesi lama jika password direset.
                $_SESSION['mke_auth_tag'] = hash(
                    'sha256',
                    (string)$found['password_hash']
                );

                unset(
                    $_SESSION['mke_attempts'],
                    $_SESSION['mke_attempt_until']
                );

                $success = 'Login Admin Event berhasil.';

            } else {
                throw new RuntimeException(
                    'Aksi Portal tidak dikenal.'
                );
            }
        }

        if (
            $installed
            && !empty($_SESSION['mke_user_id'])
        ) {
            $q = $pdo->prepare(
                "SELECT
                    u.id,
                    u.username,
                    u.nama_lengkap,
                    u.password_hash,
                    u.role,
                    u.is_active,
                    e.id AS event_id,
                    e.nama AS event_name,
                    e.kode AS event_code,
                    e.lokasi,
                    e.tanggal_mulai,
                    e.tanggal_selesai,
                    e.status AS event_status
                 FROM mk_event_users u
                 INNER JOIN mk_events e
                    ON e.id = u.event_id
                 WHERE u.id = ?
                 LIMIT 1"
            );

            $q->execute([
                (int)$_SESSION['mke_user_id']
            ]);

            $eventUser = $q->fetch(PDO::FETCH_ASSOC);

            $tagValid = $eventUser
                && !empty($_SESSION['mke_auth_tag'])
                && hash_equals(
                    (string)$_SESSION['mke_auth_tag'],
                    hash(
                        'sha256',
                        (string)$eventUser['password_hash']
                    )
                );

            if (
                !$eventUser
                || (int)$eventUser['is_active'] !== 1
                || $eventUser['event_status'] === 'arsip'
                || !mke52_valid_role($eventUser['role'])
                || !$tagValid
            ) {
                unset(
                    $_SESSION['mke_user_id'],
                    $_SESSION['mke_auth_tag']
                );

                $eventUser = null;
            }
        }

    } catch (Throwable $e) {
        if ($e instanceof PDOException) {
            error_log(
                '[MK V5.02A Portal] ' . $e->getCode()
            );
            $error = 'Operasi database gagal.';
        } else {
            $error = $e->getMessage();
        }
    }

/* =====================================================
   PANEL SUPER ADMIN
   ===================================================== */

} else {
    $username = (string)(
        $_SESSION['admin_username'] ?? ''
    );

    if (
        ($_SESSION['admin_logged_in'] ?? false) !== true
        || $username === ''
    ) {
        // Diagnostik aman: tidak menulis ID sesi, cookie, atau password.
        error_log('[MK V5.02A] Super Admin session missing; session_name=' . session_name() .
            '; login_flag=' . ((($_SESSION['admin_logged_in'] ?? false) === true) ? '1' : '0') .
            '; username_set=' . ($username !== '' ? '1' : '0'));
        http_response_code(403);
        exit(
            'Sesi administrator utama tidak terbaca oleh modul V5.02A. ' .
            '<a href="manajemen_event.php">Buka Manajemen Kejuaraan</a>. ' .
            'Jika sudah terverifikasi, periksa error_log bertanda [MK V5.02A].'
        );
    }

    try {
        $q = $pdo->prepare(
            "SELECT id, username
             FROM admin
             WHERE username = ?
             LIMIT 1"
        );
        $q->execute([$username]);
        $account = $q->fetch(PDO::FETCH_ASSOC);

        $q = $pdo->prepare(
            "SELECT id, role
             FROM admins
             WHERE username = ?
             LIMIT 1"
        );
        $q->execute([$username]);
        $profile = $q->fetch(PDO::FETCH_ASSOC);

        $role = trim((string)(
            $profile['role'] ?? ''
        ));

        $allowed = $account && $profile && (
            $role === 'superadmin'
            || (
                $role === ''
                && (int)$profile['id'] === 1
                && $username === 'masskenshi'
            )
        );

        $ticket = $_SESSION[
            'mk501_verified_v4'
        ] ?? [];

        $verified = $allowed
            && is_array($ticket)
            && (int)($ticket['id'] ?? 0)
                === (int)$account['id']
            && hash_equals(
                $username,
                (string)($ticket['username'] ?? '')
            )
            && (int)($ticket['expires'] ?? 0)
                > time();

        if (!$verified) {
            http_response_code(403);
            exit(
                '<h3>Verifikasi Super Admin diperlukan.</h3>' .
                '<p>Buka Manajemen Kejuaraan dan ' .
                'lakukan verifikasi password kembali.</p>' .
                '<a href="manajemen_event.php">' .
                'Kembali ke Manajemen Event</a>'
            );
        }

        $installed =
            mke52_exists($pdo, 'mk_event_users')
            && mke52_exists(
                $pdo,
                'mk_event_admin_logs'
            );

        if (!$installed) {
            throw new RuntimeException(
                'Fondasi Admin Event belum lengkap. ' .
                'Gunakan backup modul sebelumnya ' .
                'untuk pemeriksaan instalasi.'
            );
        }

        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
            if (!hash_equals(
                $csrf,
                (string)($_POST['csrf'] ?? '')
            )) {
                throw new RuntimeException(
                    'Token keamanan tidak valid.'
                );
            }

            $action = (string)(
                $_POST['action'] ?? ''
            );

            $targetId = filter_var(
                $_POST['id'] ?? null,
                FILTER_VALIDATE_INT
            );

            if (
                $action === 'create'
                || $action === 'update'
            ) {
                $name = trim(
                    (string)($_POST['nama'] ?? '')
                );

                $eventId = filter_var(
                    $_POST['event_id'] ?? null,
                    FILTER_VALIDATE_INT
                );

                $eventRole = (string)(
                    $_POST['role'] ?? ''
                );

                if (
                    $name === ''
                    || strlen($name) > 120
                    || !$eventId
                    || !mke52_valid_role($eventRole)
                ) {
                    throw new RuntimeException(
                        'Nama, event, atau peran tidak valid.'
                    );
                }

                $q = $pdo->prepare(
                    "SELECT status FROM mk_events
                     WHERE id = ? LIMIT 1"
                );
                $q->execute([$eventId]);
                $eventStatus = $q->fetchColumn();

                if ($eventStatus !== 'persiapan') {
                    throw new RuntimeException(
                        'Akun baru hanya boleh ditugaskan ' .
                        'ke event berstatus persiapan.'
                    );
                }

                if ($action === 'create') {
                    $newUsername = strtolower(trim(
                        (string)($_POST['username'] ?? '')
                    ));
                    $password = (string)(
                        $_POST['password'] ?? ''
                    );

                    if (!preg_match(
                        '/^[a-z0-9._-]{4,50}$/',
                        $newUsername
                    )) {
                        throw new RuntimeException(
                            'Format username tidak valid.'
                        );
                    }

                    if (
                        strlen($password) < 12
                        || strlen($password) > 128
                    ) {
                        throw new RuntimeException(
                            'Password harus 12-128 karakter.'
                        );
                    }

                    $hash = password_hash(
                        $password,
                        PASSWORD_DEFAULT
                    );

                    $pdo->beginTransaction();

                    $q = $pdo->prepare(
                        "INSERT INTO mk_event_users
                         (event_id, username,
                          nama_lengkap, password_hash,
                          role, is_active)
                         VALUES (?, ?, ?, ?, ?, 1)"
                    );

                    $q->execute([
                        $eventId,
                        $newUsername,
                        $name,
                        $hash,
                        $eventRole
                    ]);

                    $newId = (int)$pdo->lastInsertId();

                    mke52_log(
                        $pdo,
                        $username,
                        'create',
                        $newId,
                        $eventId
                    );

                    $pdo->commit();

                    $success =
                        'Akun Admin Event berhasil dibuat.';

                } else {
                    if (!$targetId || $targetId < 1) {
                        throw new RuntimeException(
                            'ID akun tidak valid.'
                        );
                    }

                    $active = filter_var(
                        $_POST['active'] ?? null,
                        FILTER_VALIDATE_INT
                    );

                    if (
                        $active === false
                        || !in_array($active, [0, 1], true)
                    ) {
                        throw new RuntimeException(
                            'Status akun tidak valid.'
                        );
                    }

                    $pdo->beginTransaction();

                    $q = $pdo->prepare(
                        "SELECT id FROM mk_event_users
                         WHERE id = ? FOR UPDATE"
                    );
                    $q->execute([$targetId]);

                    if (!$q->fetchColumn()) {
                        throw new RuntimeException(
                            'Akun tidak ditemukan.'
                        );
                    }

                    $q = $pdo->prepare(
                        "UPDATE mk_event_users
                         SET event_id = ?,
                             nama_lengkap = ?,
                             role = ?,
                             is_active = ?
                         WHERE id = ?"
                    );

                    $q->execute([
                        $eventId,
                        $name,
                        $eventRole,
                        $active,
                        $targetId
                    ]);

                    mke52_log(
                        $pdo,
                        $username,
                        'update',
                        $targetId,
                        $eventId
                    );

                    $pdo->commit();

                    $success =
                        'Perubahan akun berhasil disimpan.';
                }

            } elseif (
                $action === 'reset'
                || $action === 'disable'
            ) {
                if (!$targetId || $targetId < 1) {
                    throw new RuntimeException(
                        'ID akun tidak valid.'
                    );
                }

                $pdo->beginTransaction();

                $q = $pdo->prepare(
                    "SELECT event_id
                     FROM mk_event_users
                     WHERE id = ?
                     FOR UPDATE"
                );
                $q->execute([$targetId]);

                $eventId = $q->fetchColumn();

                if ($eventId === false) {
                    throw new RuntimeException(
                        'Akun tidak ditemukan.'
                    );
                }

                if ($action === 'reset') {
                    $password = (string)(
                        $_POST['password'] ?? ''
                    );

                    if (
                        strlen($password) < 12
                        || strlen($password) > 128
                    ) {
                        throw new RuntimeException(
                            'Password harus 12-128 karakter.'
                        );
                    }

                    $hash = password_hash(
                        $password,
                        PASSWORD_DEFAULT
                    );

                    $q = $pdo->prepare(
                        "UPDATE mk_event_users
                         SET password_hash = ?
                         WHERE id = ?"
                    );
                    $q->execute([$hash, $targetId]);

                    mke52_log(
                        $pdo,
                        $username,
                        'reset_password',
                        $targetId,
                        (int)$eventId
                    );

                    $success =
                        'Password berhasil diperbarui.';

                } else {
                    $q = $pdo->prepare(
                        "UPDATE mk_event_users
                         SET is_active = 0
                         WHERE id = ?"
                    );
                    $q->execute([$targetId]);

                    mke52_log(
                        $pdo,
                        $username,
                        'disable',
                        $targetId,
                        (int)$eventId
                    );

                    $success =
                        'Akun berhasil dinonaktifkan.';
                }

                $pdo->commit();

            } else {
                throw new RuntimeException(
                    'Aksi tidak dikenal.'
                );
            }
        }

        $events = $pdo->query(
            "SELECT id, nama, kode, status
             FROM mk_events
             ORDER BY id DESC"
        )->fetchAll(PDO::FETCH_ASSOC);

        $availableEvents = array_values(
            array_filter(
                $events,
                function ($event) {
                    return $event['status'] === 'persiapan';
                }
            )
        );

        $users = $pdo->query(
            "SELECT u.id, u.username,
                    u.nama_lengkap, u.event_id,
                    u.role, u.is_active,
                    e.nama AS event_name,
                    e.status AS event_status
             FROM mk_event_users u
             LEFT JOIN mk_events e
                ON e.id = u.event_id
             ORDER BY u.id DESC"
        )->fetchAll(PDO::FETCH_ASSOC);

        $logs = $pdo->query(
            "SELECT actor_username, action_name,
                    target_user_id, created_at
             FROM mk_event_admin_logs
             ORDER BY id DESC LIMIT 20"
        )->fetchAll(PDO::FETCH_ASSOC);

    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        if ($e instanceof PDOException) {
            error_log(
                '[MK V5.02A Admin] ' . $e->getCode()
            );
            $error = 'Operasi database gagal.';
        } else {
            $error = $e->getMessage();
        }
    }
}

?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport"
      content="width=device-width,initial-scale=1">

<title>
<?= $isPortal
    ? 'Portal Admin Event'
    : 'Manajemen Admin Event' ?>
- MassKenshi
</title>

<style>
*{box-sizing:border-box}
body{
    margin:0;
    background:#0d1424;
    color:#e8edf5;
    font:14px Arial,sans-serif;
}
main{
    max-width:1120px;
    margin:28px auto;
    padding:16px;
}
body.portal main{
    max-width:850px;
}
h1{margin:8px 0}
h2{font-size:18px}
h3{font-size:15px}
p{line-height:1.6}
a{color:#80ded4}
.muted{color:#aab8cc}
section,.card{
    background:#182338;
    border:1px solid #34435b;
    border-radius:13px;
    padding:21px;
    margin:15px 0;
}
.notice{
    background:#194038;
    border-radius:9px;
    padding:13px;
    margin:12px 0;
    line-height:1.6;
}
.warning{background:#493927}
.error{background:#542d36}
.grid{
    display:grid;
    grid-template-columns:repeat(2,minmax(0,1fr));
    gap:12px;
}
.cards{
    display:grid;
    grid-template-columns:repeat(3,minmax(0,1fr));
    gap:12px;
}
label{
    display:block;
    margin:12px 0;
}
input,select{
    display:block;
    width:100%;
    padding:11px;
    margin-top:6px;
    border:1px solid #50627a;
    border-radius:8px;
    background:#10192a;
    color:#fff;
}
button,.btn{
    display:inline-block;
    background:#0d9488;
    border:0;
    border-radius:8px;
    padding:11px 17px;
    color:white;
    text-decoration:none;
    cursor:pointer;
    font:inherit;
}
button.secondary,.btn.secondary{
    background:#43546b;
}
button.danger{
    background:#873b45;
}
.scroll{overflow-x:auto}
table{
    width:100%;
    border-collapse:collapse;
}
th,td{
    text-align:left;
    padding:11px;
    border-bottom:1px solid #34435b;
    vertical-align:top;
}
th{color:#9fddd5}
.badge{
    display:inline-block;
    background:#34465d;
    border-radius:20px;
    padding:6px 10px;
}
.locked{
    display:inline-block;
    color:#cbd4e3;
    background:#354255;
    padding:5px 10px;
    border-radius:20px;
    font-size:12px;
}
.modules{
    display:grid;
    grid-template-columns:repeat(3,minmax(0,1fr));
    gap:12px;
}
.modules .card{
    margin:0;
    background:#111e30;
}
details{margin:10px 0}
summary{
    color:#80ded4;
    cursor:pointer;
}
.hero{
    background:linear-gradient(
        120deg,#123c45,#18243a 65%
    );
    border:1px solid #326572;
    border-radius:15px;
    padding:25px;
    margin:15px 0;
}
.actions{
    display:flex;
    gap:10px;
    flex-wrap:wrap;
    align-items:center;
}
@media(max-width:720px){
    .grid,.cards,.modules{
        grid-template-columns:1fr;
    }
}
</style>
</head>

<body class="<?= $isPortal ? 'portal' : '' ?>">
<main>

<?php if ($isPortal): ?>

<!-- PORTAL DAN DASHBOARD ADMIN EVENT -->

<h1>MassKenshi</h1>
<p class="muted">
Portal Admin Event Shorinji Kempo
</p>

<?php if ($error): ?>
<div class="notice error">
<?= mke52_h($error) ?>
</div>
<?php endif; ?>

<?php if ($success): ?>
<div class="notice">
<?= mke52_h($success) ?>
</div>
<?php endif; ?>

<?php if (!$eventUser): ?>

<section>
<h2>Login Admin Event</h2>
<p class="muted">
Gunakan akun khusus yang dibuat oleh Super Admin.
</p>

<form method="post"
      action="<?= mke52_h($portalUrl) ?>">

<input type="hidden" name="csrf"
       value="<?= mke52_h($csrf) ?>">
<input type="hidden" name="action"
       value="login">

<label>Username
<input name="username"
       maxlength="50"
       autocomplete="username"
       required>
</label>

<label>Password
<input type="password"
       name="password"
       autocomplete="current-password"
       required>
</label>

<button type="submit">Masuk ke Event</button>
</form>
</section>

<?php elseif ($viewDashboard): ?>

<!-- DASHBOARD - MEMAKAI SESI PORTAL YANG SAMA -->

<div class="actions">
    <a href="<?= mke52_h($portalUrl) ?>">
        ← Portal Akun
    </a>
</div>

<div class="hero">
    <div class="muted">
        DASHBOARD KEJUARAAN
    </div>

    <h1><?= mke52_h($eventUser['event_name']) ?></h1>

    <p>
        Selamat datang,
        <strong>
        <?= mke52_h($eventUser['nama_lengkap']) ?>
        </strong>
    </p>

    <span class="badge">
        <?= mke52_h(
            mke52_role($eventUser['role'])
        ) ?>
    </span>

    <span class="badge">
        <?= mke52_h($eventUser['event_status']) ?>
    </span>
</div>

<div class="cards">

<div class="card">
<div class="muted">Kode Kejuaraan</div>
<h3><?= mke52_h($eventUser['event_code']) ?></h3>
</div>

<div class="card">
<div class="muted">Lokasi</div>
<h3><?= mke52_h($eventUser['lokasi'] ?: '-') ?></h3>
</div>

<div class="card">
<div class="muted">Tanggal Pelaksanaan</div>
<h3>
<?= mke52_h(
    mke52_date($eventUser['tanggal_mulai'])
) ?>
s.d.
<?= mke52_h(
    mke52_date($eventUser['tanggal_selesai'])
) ?>
</h3>
</div>

</div>

<section>
<h2>Modul Kejuaraan</h2>

<p class="muted">
Seluruh modul pertandingan masih terkunci
sampai isolasi data antar-kejuaraan selesai.
</p>

<div class="modules">

<div class="card">
<h3>Kontingen & Atlet</h3>
<p class="muted">Pendaftaran dan verifikasi peserta.</p>
<span class="locked">Terkunci</span>
</div>

<div class="card">
<h3>Manajemen Kelas</h3>
<p class="muted">Kategori Embu dan Randori.</p>
<span class="locked">Terkunci</span>
</div>

<div class="card">
<h3>Drawing</h3>
<p class="muted">Bagan dan sistem pertandingan.</p>
<span class="locked">Terkunci</span>
</div>

<div class="card">
<h3>Jadwal Pertandingan</h3>
<p class="muted">Court dan jadwal pertandingan.</p>
<span class="locked">Terkunci</span>
</div>

<div class="card">
<h3>Penilaian & Pengesahan</h3>
<p class="muted">Input nilai dan pengesahan wasit.</p>
<span class="locked">Terkunci</span>
</div>

<div class="card">
<h3>Laporan & Medali</h3>
<p class="muted">Rekap hasil dan laporan akhir.</p>
<span class="locked">Terkunci</span>
</div>

</div>
</section>

<section>
<h2>Keamanan Data</h2>

<div class="notice">
Dashboard ini membaca kejuaraan berdasarkan
akun Admin Event yang sedang login.

Data pertandingan PORPROV 2026 tidak
ditampilkan atau diubah melalui halaman ini.
</div>

<p class="muted">
Ini merupakan Dashboard V5.02A yang masih
bersifat read-only.
</p>
</section>

<form method="post"
      action="<?= mke52_h($portalUrl) ?>">
<input type="hidden" name="csrf"
       value="<?= mke52_h($csrf) ?>">
<input type="hidden" name="action" value="logout">
<button class="secondary" type="submit">
Keluar
</button>
</form>

<?php else: ?>

<!-- BERANDA PORTAL ADMIN EVENT -->

<section>
<h2>Selamat Datang</h2>

<p>
<strong>
<?= mke52_h($eventUser['nama_lengkap']) ?>
</strong>
</p>

<span class="badge">
<?= mke52_h(mke52_role($eventUser['role'])) ?>
</span>

<h3>Kejuaraan yang Ditugaskan</h3>

<p>
<strong>
<?= mke52_h($eventUser['event_name']) ?>
</strong>
</p>

<p class="muted">
Kode: <?= mke52_h($eventUser['event_code']) ?>
</p>

<p class="muted">
Status: <?= mke52_h($eventUser['event_status']) ?>
</p>

<div class="notice">
Login Admin Event telah berhasil.
Silakan masuk ke Dashboard Kejuaraan.
</div>

<div class="actions">

<a class="btn"
   href="<?= mke52_h($dashboardUrl) ?>">
    Buka Dashboard Kejuaraan
</a>

<form method="post"
      action="<?= mke52_h($portalUrl) ?>"
      style="margin:0">

<input type="hidden" name="csrf"
       value="<?= mke52_h($csrf) ?>">
<input type="hidden" name="action"
       value="logout">

<button class="secondary" type="submit">
Keluar
</button>
</form>

</div>
</section>

<?php endif; ?>

<?php else: ?>

<!-- PANEL MANAJEMEN SUPER ADMIN -->

<a href="manajemen_event.php">
← Manajemen Kejuaraan
</a>

<h1>MassKenshi V5.02A</h1>
<p class="muted">Manajemen Akun Admin Event</p>

<?php if ($error): ?>
<div class="notice error">
<?= mke52_h($error) ?>
</div>
<?php endif; ?>

<?php if ($success): ?>
<div class="notice">
<?= mke52_h($success) ?>
</div>
<?php endif; ?>

<div class="notice warning">
Akun Admin Event tidak masuk ke tabel
login administrator lama.

Modul pertandingan PORPROV 2026
tetap berada di luar akses akun Event.
</div>

<?php if ($installed): ?>

<div class="cards">

<div class="card">
<div class="muted">Kejuaraan Terdaftar</div>
<h2><?= count($events) ?></h2>
</div>

<div class="card">
<div class="muted">Akun Admin Event</div>
<h2><?= count($users) ?></h2>
</div>

<div class="card">
<div class="muted">Akun Aktif</div>
<h2>
<?= count(array_filter(
    $users,
    function ($u) {
        return (int)$u['is_active'] === 1;
    }
)) ?>
</h2>
</div>

</div>

<section>
<h2>Tambah Akun Admin Event</h2>

<?php if (empty($availableEvents)): ?>

<div class="notice warning">
Belum ada kejuaraan berstatus persiapan.
Buat kejuaraan baru pada Manajemen Kejuaraan.
</div>

<?php else: ?>

<form method="post">

<input type="hidden" name="csrf"
       value="<?= mke52_h($csrf) ?>">
<input type="hidden" name="action"
       value="create">

<div class="grid">

<label>Nama Lengkap
<input name="nama" maxlength="120" required>
</label>

<label>Username Baru
<input name="username"
       minlength="4" maxlength="50"
       pattern="[a-z0-9._-]+"
       required>
</label>

<label>Kejuaraan
<select name="event_id" required>
<option value="">Pilih kejuaraan</option>

<?php foreach ($availableEvents as $e): ?>
<option value="<?= (int)$e['id'] ?>">
<?= mke52_h($e['nama']) ?>
</option>
<?php endforeach; ?>

</select>
</label>

<label>Peran
<select name="role">
<option value="admin_event">Admin Event</option>
<option value="panitia_registrasi">
Panitia Registrasi
</option>
<option value="panitia_pertandingan">
Panitia Pertandingan
</option>
</select>
</label>

</div>

<label>Password Awal
<input type="password"
       name="password"
       minlength="12" maxlength="128"
       autocomplete="new-password"
       required>
</label>

<button type="submit">
Buat Akun Admin Event
</button>
</form>

<?php endif; ?>
</section>

<section>
<h2>Daftar Akun dan Penugasan</h2>

<div class="scroll">
<table>
<thead>
<tr>
<th>Akun</th>
<th>Kejuaraan</th>
<th>Peran</th>
<th>Status</th>
<th>Aksi</th>
</tr>
</thead>
<tbody>

<?php foreach ($users as $u): ?>

<tr>
<td>
<strong><?= mke52_h($u['nama_lengkap']) ?></strong>
<div class="muted">
<?= mke52_h($u['username']) ?>
</div>
</td>

<td><?= mke52_h($u['event_name'] ?? '-') ?></td>

<td>
<?= mke52_h(mke52_role($u['role'])) ?>
</td>

<td>
<span class="badge">
<?= (int)$u['is_active'] === 1
    ? 'Aktif' : 'Nonaktif' ?>
</span>
</td>

<td>
<details>
<summary>Edit / Kelola</summary>

<form method="post">

<input type="hidden" name="csrf"
       value="<?= mke52_h($csrf) ?>">
<input type="hidden" name="action"
       value="update">
<input type="hidden" name="id"
       value="<?= (int)$u['id'] ?>">

<label>Nama Lengkap
<input name="nama"
       maxlength="120"
       value="<?= mke52_h($u['nama_lengkap']) ?>"
       required>
</label>

<label>Kejuaraan
<select name="event_id" required>

<?php foreach ($availableEvents as $e): ?>
<option value="<?= (int)$e['id'] ?>"
<?= (int)$e['id'] === (int)$u['event_id']
    ? 'selected' : '' ?>>
<?= mke52_h($e['nama']) ?>
</option>
<?php endforeach; ?>

</select>
</label>

<label>Peran
<select name="role">

<?php foreach ([
    'admin_event',
    'panitia_registrasi',
    'panitia_pertandingan'
] as $r): ?>

<option value="<?= mke52_h($r) ?>"
<?= $r === $u['role'] ? 'selected' : '' ?>>
<?= mke52_h(mke52_role($r)) ?>
</option>

<?php endforeach; ?>

</select>
</label>

<label>Status
<select name="active">
<option value="1"
<?= (int)$u['is_active'] === 1
    ? 'selected' : '' ?>>
Aktif
</option>
<option value="0"
<?= (int)$u['is_active'] === 0
    ? 'selected' : '' ?>>
Nonaktif
</option>
</select>
</label>

<button type="submit">
Simpan Perubahan
</button>
</form>

<hr>

<form method="post">

<input type="hidden" name="csrf"
       value="<?= mke52_h($csrf) ?>">
<input type="hidden" name="action"
       value="reset">
<input type="hidden" name="id"
       value="<?= (int)$u['id'] ?>">

<label>Password Baru
<input type="password"
       name="password"
       minlength="12" maxlength="128"
       autocomplete="new-password"
       required>
</label>

<button class="secondary" type="submit">
Reset Password
</button>
</form>

<hr>

<?php if ((int)$u['is_active'] === 1): ?>

<form method="post"
      onsubmit="return confirm('Nonaktifkan akun?')">

<input type="hidden" name="csrf"
       value="<?= mke52_h($csrf) ?>">
<input type="hidden" name="action"
       value="disable">
<input type="hidden" name="id"
       value="<?= (int)$u['id'] ?>">

<button class="danger" type="submit">
Nonaktifkan Akun
</button>
</form>

<?php endif; ?>

</details>
</td>
</tr>

<?php endforeach; ?>

<?php if (!$users): ?>
<tr>
<td colspan="5">
Belum ada akun Admin Event.
</td>
</tr>
<?php endif; ?>

</tbody>
</table>
</div>
</section>

<section>
<h2>Riwayat Perubahan Akun</h2>

<div class="scroll">
<table>
<thead>
<tr>
<th>Waktu</th>
<th>Administrator</th>
<th>Tindakan</th>
<th>ID Akun</th>
</tr>
</thead>
<tbody>

<?php foreach ($logs as $log): ?>
<tr>
<td><?= mke52_h($log['created_at']) ?></td>
<td><?= mke52_h($log['actor_username']) ?></td>
<td><?= mke52_h($log['action_name']) ?></td>
<td><?= (int)$log['target_user_id'] ?></td>
</tr>
<?php endforeach; ?>

</tbody>
</table>
</div>
</section>

<?php endif; ?>

<section>
<h2>Portal Admin Event</h2>

<p>
Akun Event menggunakan sesi login terpisah
dari Super Admin.
</p>

<a class="btn"
   href="<?= mke52_h($portalUrl) ?>"
   target="_blank" rel="noopener">
Buka Portal Admin Event
</a>

<div class="notice warning">
Dashboard Event masih read-only.
Modul pertandingan belum diaktifkan
hingga pemisahan data antar-kejuaraan selesai.
</div>
</section>

<?php endif; ?>

</main>
</body>
</html>
