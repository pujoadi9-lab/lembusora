<?php
/*
 * MASSKENSHI V5.01A FIX 4
 * Autentikasi mengikuti login_admin.php.
 * Tidak mengubah tabel pertandingan lama.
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

if (!isset($pdo) || !($pdo instanceof PDO)) {
    http_response_code(503);
    exit('Koneksi database tidak tersedia.');
}

function mk501_h($v) {
    return htmlspecialchars(
        (string)$v,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

function mk501_table(PDO $db, $name) {
    $q = $db->prepare(
        'SELECT COUNT(*) FROM information_schema.tables
         WHERE table_schema = DATABASE() AND table_name = ?'
    );
    $q->execute([$name]);
    return (int)$q->fetchColumn() > 0;
}

function mk501_date($value) {
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $d !== false && $d->format('Y-m-d') === $value;
}

if (empty($_SESSION['mk501_csrf_v4'])) {
    $_SESSION['mk501_csrf_v4'] = bin2hex(random_bytes(32));
}

$csrf = $_SESSION['mk501_csrf_v4'];
$username = (string)$_SESSION['admin_username'];
$error = '';
$success = '';
$authorized = false;
$verified = false;
$ready = false;
$hasEvents = false;
$hasAssignments = false;
$events = [];

try {
    /*
     * Identitas login utama berasal dari tabel admin.
     */
    $q = $pdo->prepare(
        'SELECT id, username, password
         FROM admin WHERE username = ? LIMIT 1'
    );
    $q->execute([$username]);
    $account = $q->fetch(PDO::FETCH_ASSOC);

    /*
     * Peran administratif berasal dari tabel admins.
     */
    $q = $pdo->prepare(
        'SELECT role FROM admins
         WHERE username = ? LIMIT 1'
    );
    $q->execute([$username]);
    $profile = $q->fetch(PDO::FETCH_ASSOC);

    $role = trim((string)($profile['role'] ?? ''));

    /*
     * Kompatibilitas sementara:
     * akun utama lama memiliki role kosong.
     * Pengecualian hanya untuk akun utama yang
     * telah dikenal pada database historis.
     */
    $authorized = (bool)$account && (bool)$profile && (
        $role === 'superadmin' ||
        ($role === '' && $username === 'masskenshi')
    );

    if (!$authorized) {
        http_response_code(403);
        throw new RuntimeException(
            'Akses ditolak. Akun ini tidak memiliki kewenangan Super Admin.'
        );
    }

    $ticket = $_SESSION['mk501_verified_v4'] ?? [];

    $verified = is_array($ticket)
        && (int)($ticket['id'] ?? 0) === (int)$account['id']
        && hash_equals(
            $username,
            (string)($ticket['username'] ?? '')
        )
        && (int)($ticket['expires'] ?? 0) > time();

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        if (!hash_equals(
            $csrf,
            (string)($_POST['csrf'] ?? '')
        )) {
            throw new RuntimeException(
                'Token keamanan tidak valid. Muat ulang halaman.'
            );
        }

        $action = (string)($_POST['action'] ?? '');

        if ($action === 'verify') {
            $attempt = $_SESSION['mk501_attempt_v4'] ?? [
                'count' => 0,
                'until' => time() + 900
            ];

            if (time() > (int)$attempt['until']) {
                $attempt = [
                    'count' => 0,
                    'until' => time() + 900
                ];
            }

            if ((int)$attempt['count'] >= 5) {
                throw new RuntimeException(
                    'Terlalu banyak percobaan. Coba lagi setelah 15 menit.'
                );
            }

            $input = (string)($_POST['password'] ?? '');
            $stored = (string)$account['password'];
            $info = password_get_info($stored);

            if (($info['algoName'] ?? 'unknown') !== 'unknown') {
                $valid = password_verify($input, $stored);
            } else {
                // Kompatibilitas password lama.
                $valid = hash_equals($stored, $input);
            }

            if (!$valid) {
                $attempt['count']++;
                $_SESSION['mk501_attempt_v4'] = $attempt;

                throw new RuntimeException(
                    'Password verifikasi administrator salah.'
                );
            }

            session_regenerate_id(true);

            unset($_SESSION['mk501_attempt_v4']);

            $_SESSION['mk501_verified_v4'] = [
                'id' => (int)$account['id'],
                'username' => $username,
                'expires' => time() + 900
            ];

            $_SESSION['mk501_csrf_v4'] =
                bin2hex(random_bytes(32));

            $csrf = $_SESSION['mk501_csrf_v4'];
            $verified = true;
            $success = 'Verifikasi Super Admin berhasil.';

        } elseif ($action === 'lock') {
            unset($_SESSION['mk501_verified_v4']);
            $verified = false;
            $success = 'Modul telah dikunci.';

        } else {
            if (!$verified) {
                throw new RuntimeException(
                    'Verifikasi Super Admin diperlukan.'
                );
            }

            if ($action === 'install') {
                if (($_POST['backup_confirm'] ?? '') !== '1') {
                    throw new RuntimeException(
                        'Konfirmasi backup diperlukan.'
                    );
                }

                $pdo->exec("
                    CREATE TABLE IF NOT EXISTS mk_events (
                        id BIGINT UNSIGNED AUTO_INCREMENT
                            PRIMARY KEY,
                        nama VARCHAR(200) NOT NULL,
                        kode VARCHAR(40) NOT NULL UNIQUE,
                        lokasi VARCHAR(200) DEFAULT NULL,
                        tanggal_mulai DATE DEFAULT NULL,
                        tanggal_selesai DATE DEFAULT NULL,
                        status ENUM(
                            'persiapan','selesai','arsip'
                        ) NOT NULL DEFAULT 'persiapan',
                        legacy_key VARCHAR(60)
                            DEFAULT NULL UNIQUE,
                        created_at TIMESTAMP
                            DEFAULT CURRENT_TIMESTAMP,
                        updated_at TIMESTAMP
                            DEFAULT CURRENT_TIMESTAMP
                            ON UPDATE CURRENT_TIMESTAMP
                    ) ENGINE=InnoDB
                    DEFAULT CHARSET=utf8mb4
                    COLLATE=utf8mb4_unicode_ci
                ");

                $pdo->exec("
                    CREATE TABLE IF NOT EXISTS mk_event_admins (
                        id BIGINT UNSIGNED AUTO_INCREMENT
                            PRIMARY KEY,
                        event_id BIGINT UNSIGNED NOT NULL,
                        admin_id INT NOT NULL,
                        role VARCHAR(40) NOT NULL
                            DEFAULT 'admin_event',
                        created_at TIMESTAMP
                            DEFAULT CURRENT_TIMESTAMP,
                        UNIQUE KEY uq_event_admin
                            (event_id, admin_id),
                        KEY idx_event (event_id)
                    ) ENGINE=InnoDB
                    DEFAULT CHARSET=utf8mb4
                    COLLATE=utf8mb4_unicode_ci
                ");

                $q = $pdo->prepare("
                    INSERT INTO mk_events
                    (nama, kode, lokasi, status, legacy_key)
                    VALUES (?, ?, ?, 'arsip', ?)
                    ON DUPLICATE KEY UPDATE id = id
                ");

                $q->execute([
                    'PORPROV Jawa Tengah 2026 - Shorinji Kempo',
                    'PORPROV-JATENG-2026',
                    'Salatiga',
                    'legacy_porprov_2026'
                ]);

                $success =
                    'Fondasi event berhasil dipasang. ' .
                    'Data pertandingan lama tidak dimigrasikan.';

            } elseif ($action === 'create') {
                if (
                    !mk501_table($pdo, 'mk_events') ||
                    !mk501_table($pdo, 'mk_event_admins')
                ) {
                    throw new RuntimeException(
                        'Fondasi event belum lengkap.'
                    );
                }

                $nama = trim((string)($_POST['nama'] ?? ''));
                $kode = strtoupper(
                    trim((string)($_POST['kode'] ?? ''))
                );
                $lokasi = trim(
                    (string)($_POST['lokasi'] ?? '')
                );
                $mulai = (string)($_POST['mulai'] ?? '');
                $selesai = (string)($_POST['selesai'] ?? '');

                if (
                    $nama === '' ||
                    strlen($nama) > 200 ||
                    strlen($lokasi) > 200 ||
                    !preg_match(
                        '/^[A-Z0-9_-]{3,40}$/',
                        $kode
                    )
                ) {
                    throw new RuntimeException(
                        'Nama, lokasi, atau kode event tidak valid.'
                    );
                }

                if (
                    !mk501_date($mulai) ||
                    !mk501_date($selesai) ||
                    $selesai < $mulai
                ) {
                    throw new RuntimeException(
                        'Rentang tanggal event tidak valid.'
                    );
                }

                $q = $pdo->prepare("
                    INSERT INTO mk_events
                    (nama, kode, lokasi,
                     tanggal_mulai, tanggal_selesai)
                    VALUES (?, ?, ?, ?, ?)
                ");

                $q->execute([
                    $nama, $kode, $lokasi, $mulai, $selesai
                ]);

                $success =
                    'Event baru berhasil disimpan ' .
                    'dengan status persiapan.';

            } else {
                throw new RuntimeException(
                    'Tindakan tidak dikenal.'
                );
            }
        }
    }

    $hasEvents = mk501_table($pdo, 'mk_events');
    $hasAssignments = mk501_table(
        $pdo,
        'mk_event_admins'
    );
    $ready = $hasEvents && $hasAssignments;

    if ($ready && $verified) {
        $events = $pdo->query(
            'SELECT id, nama, kode, lokasi,
                    tanggal_mulai, tanggal_selesai,
                    status
             FROM mk_events ORDER BY id DESC'
        )->fetchAll(PDO::FETCH_ASSOC);
    }

} catch (Throwable $e) {
    if ($e instanceof PDOException) {
        error_log(
            '[MassKenshi V5.01A] Database error: ' .
            $e->getCode()
        );
        $error =
            'Operasi database gagal. Periksa error_log.';
    } else {
        $error = $e->getMessage();
    }
}
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport"
      content="width=device-width,initial-scale=1">
<title>MassKenshi V5.01A - Manajemen Event</title>
<style>
*{box-sizing:border-box}
body{
 margin:0;background:#0d1424;color:#e8edf5;
 font:15px Arial,sans-serif
}
main{max-width:1030px;margin:30px auto;padding:16px}
section{
 background:#182338;border:1px solid #34435b;
 border-radius:14px;padding:23px;margin:18px 0
}
h1{margin-bottom:6px}
h2{font-size:19px}
p{line-height:1.6}
.muted{color:#aab8cc}
a{color:#80ded4}
label{display:block;margin:12px 0}
input{
 display:block;width:100%;padding:12px;
 margin-top:7px;border:1px solid #50627a;
 border-radius:8px;background:#10192a;color:white
}
input[type=checkbox]{width:auto;display:inline}
button{
 background:#0d9488;color:white;border:0;
 border-radius:8px;padding:11px 18px;cursor:pointer
}
button.secondary{background:#43546b}
.grid{
 display:grid;grid-template-columns:1fr 1fr;
 gap:12px
}
.notice{
 padding:14px;border-radius:9px;
 background:#183b37;margin:12px 0
}
.error{background:#532b34}
.warning{background:#493927}
table{width:100%;border-collapse:collapse}
td,th{
 text-align:left;padding:12px;
 border-bottom:1px solid #34435b
}
.scroll{overflow-x:auto}
@media(max-width:650px){
 .grid{grid-template-columns:1fr}
}
</style>
</head>
<body>
<main>
<a href="dashboard_admin.php">← Dashboard Admin</a>

<h1>MassKenshi V5.01A</h1>
<p class="muted">
Manajemen Multi-Kejuaraan Shorinji Kempo
</p>

<?php if ($error !== ''): ?>
<div class="notice error">
<?= mk501_h($error) ?>
</div>
<?php endif; ?>

<?php if ($success !== ''): ?>
<div class="notice">
<?= mk501_h($success) ?>
</div>
<?php endif; ?>

<section>
<h2>Perlindungan Data Pertandingan</h2>
<p>
Modul ini tidak mengubah pendaftaran, drawing,
jadwal, penilaian, pengesahan, maupun hasil
pertandingan PORPROV 2026.
</p>
<div class="notice warning">
<strong>Multi-event operasional belum aktif.</strong>
Fondasi hanya digunakan untuk mencatat identitas
kejuaraan dan penugasan admin pada tahap berikutnya.
</div>
</section>

<?php if (!$authorized): ?>
<section>
<h2>Akses Tidak Diizinkan</h2>
<p>
Gunakan akun Super Admin yang telah ditetapkan
pada sistem MassKenshi.
</p>
</section>

<?php elseif (!$verified): ?>
<section>
<h2>Verifikasi Super Admin</h2>
<p>
Akun login: <strong><?= mk501_h($username) ?></strong>
</p>
<p class="muted">
Masukkan password akun yang digunakan pada
halaman login administrator.
</p>
<form method="post">
<input type="hidden" name="csrf"
       value="<?= mk501_h($csrf) ?>">
<input type="hidden" name="action"
       value="verify">

<label>Password Administrator
<input type="password" name="password"
       autocomplete="current-password" required>
</label>

<button type="submit">Verifikasi</button>
</form>
</section>

<?php else: ?>
<section>
<h2>Akses Super Admin Aktif</h2>
<p class="muted">
Verifikasi berlaku selama 15 menit.
</p>
<form method="post">
<input type="hidden" name="csrf"
       value="<?= mk501_h($csrf) ?>">
<input type="hidden" name="action" value="lock">
<button type="submit" class="secondary">
Kunci Modul
</button>
</form>
</section>

<?php if (!$ready): ?>
<section>
<h2>Fondasi Database</h2>

<p>
Tabel Event:
<strong>
<?= $hasEvents ? 'Sudah tersedia' : 'Belum tersedia' ?>
</strong>
</p>

<p>
Tabel Admin Event:
<strong>
<?= $hasAssignments ? 'Sudah tersedia' : 'Belum tersedia' ?>
</strong>
</p>

<p class="muted">
Instalasi hanya menambah tabel mk_events dan
mk_event_admins, serta mencatat referensi
arsip PORPROV 2026.
</p>

<div class="notice warning">
Jangan menjalankan pemasangan pada database
produksi sebelum backup dan pengujian tersedia.
</div>

<form method="post"
 onsubmit="return confirm('Lanjutkan pemasangan fondasi?')">
<input type="hidden" name="csrf"
       value="<?= mk501_h($csrf) ?>">
<input type="hidden" name="action"
       value="install">

<label>
<input type="checkbox"
       name="backup_confirm" value="1" required>
Saya sudah membuat backup dan menguji pada
salinan aplikasi.
</label>

<button type="submit">Pasang Fondasi Event</button>
</form>
</section>

<?php else: ?>
<section>
<h2>Tambah Kejuaraan Baru</h2>
<p class="muted">
Kejuaraan baru hanya berstatus persiapan.
Belum dapat digunakan untuk drawing atau penilaian.
</p>

<form method="post">
<input type="hidden" name="csrf"
       value="<?= mk501_h($csrf) ?>">
<input type="hidden" name="action"
       value="create">

<label>Nama Kejuaraan
<input name="nama" maxlength="200" required>
</label>

<div class="grid">
<label>Kode Event
<input name="kode" maxlength="40"
       pattern="[A-Za-z0-9_-]{3,40}" required>
</label>

<label>Lokasi
<input name="lokasi" maxlength="200">
</label>

<label>Tanggal Mulai
<input type="date" name="mulai" required>
</label>

<label>Tanggal Selesai
<input type="date" name="selesai" required>
</label>
</div>

<button type="submit">Simpan Event Baru</button>
</form>
</section>

<section>
<h2>Daftar Kejuaraan</h2>
<div class="scroll">
<table>
<thead>
<tr>
<th>Kejuaraan</th>
<th>Kode</th>
<th>Tanggal</th>
<th>Status</th>
</tr>
</thead>
<tbody>
<?php foreach ($events as $ev): ?>
<tr>
<td><?= mk501_h($ev['nama']) ?></td>
<td><?= mk501_h($ev['kode']) ?></td>
<td>
<?= mk501_h($ev['tanggal_mulai'] ?: '-') ?>
s.d.
<?= mk501_h($ev['tanggal_selesai'] ?: '-') ?>
</td>
<td><?= mk501_h($ev['status']) ?></td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div>
</section>
<?php endif; ?>
<?php endif; ?>

<section>
<h2>Tahap Pengembangan Berikutnya</h2>
<p>
V5.01B akan mengatur penugasan Admin Event,
pembatasan hak akses per kejuaraan, dan
pemisahan data pertandingan antar-event.
</p>
</section>
</main>
</body>
</html>
