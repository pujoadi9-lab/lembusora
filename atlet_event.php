<?php
/*
 * MASSKENSHI V5.02B - B3.2
 * MANAJEMEN ATLET MULTI-EVENT
 *
 * Tambah, Edit, Nonaktifkan, Aktifkan.
 * Isolasi event melalui auth_event.php.
 * Tidak membaca atau mengubah tabel atlet legacy.
 */

require_once __DIR__ . '/auth_event.php';

function b32_h($v) {
    return htmlspecialchars(
        (string)$v,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

function b32_flash($type, $message) {
    $_SESSION['b32_flash'] = [
        'type' => $type,
        'message' => $message
    ];
}

function b32_redirect() {
    header('Location: atlet_event.php');
    exit;
}

function b32_id($value) {
    $id = filter_var($value, FILTER_VALIDATE_INT);
    return ($id !== false && $id > 0) ? $id : 0;
}

function b32_date($value) {
    if ($value === '') return true;

    $d = DateTimeImmutable::createFromFormat(
        '!Y-m-d',
        $value
    );

    return $d !== false
        && $d->format('Y-m-d') === $value
        && $d <= new DateTimeImmutable('today');
}

function b32_name($value) {
    $name = trim((string)$value);
    $name = preg_replace('/\s+/u', ' ', $name);

    if ($name === null) {
        throw new RuntimeException(
            'Nama atlet tidak valid.'
        );
    }

    $length = function_exists('mb_strlen')
        ? mb_strlen($name, 'UTF-8')
        : strlen($name);

    if (
        $length < 2 ||
        $length > 200 ||
        preg_match('/[\x00-\x1F\x7F]/', $name)
    ) {
        throw new RuntimeException(
            'Nama atlet harus 2-200 karakter.'
        );
    }

    return $name;
}

$eventId = (int)$mkEventId;
$eventName = $mkEventUser['event_name'];
$eventCode = $mkEventUser['event_code'];
$eventStatus = $mkEventUser['event_status'];

$canEdit =
    $mkEventUser['role'] === 'admin_event'
    && $eventStatus === 'persiapan';

if (empty($_SESSION['b32_csrf'])) {
    $_SESSION['b32_csrf'] = bin2hex(random_bytes(32));
}

$csrf = $_SESSION['b32_csrf'];
$error = '';
$kontingen = [];
$atlet = [];

try {
    /*
     * Hanya kontingen aktif dari event
     * yang berasal dari sesi autentikasi.
     */
    $stmt = $pdo->prepare("
        SELECT id, nama_kontingen
        FROM mk_event_kontingen
        WHERE event_id = ?
          AND is_active = 1
        ORDER BY nama_kontingen ASC, id ASC
    ");

    $stmt->execute([$eventId]);
    $kontingen = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $e) {
    error_log('[MK B3.2] Failed loading kontingen');
    http_response_code(503);
    exit('Daftar kontingen belum dapat dibaca.');
}

/*
 * SELURUH AKSI PERUBAHAN DATA
 */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    try {
        if (!$canEdit) {
            throw new RuntimeException(
                'Perubahan hanya tersedia untuk Admin Event ' .
                'pada kejuaraan berstatus persiapan.'
            );
        }

        $token = (string)($_POST['csrf'] ?? '');

        if (
            $token === '' ||
            !hash_equals($csrf, $token)
        ) {
            throw new RuntimeException(
                'Token keamanan tidak valid.'
            );
        }

        $action = (string)($_POST['action'] ?? '');

        if (
            $action === 'create' ||
            $action === 'update'
        ) {
            $name = b32_name(
                $_POST['nama_lengkap'] ?? ''
            );

            $gender = (string)(
                $_POST['jenis_kelamin'] ?? ''
            );

            if (!in_array(
                $gender,
                ['L', 'P'],
                true
            )) {
                throw new RuntimeException(
                    'Jenis kelamin tidak valid.'
                );
            }

            $birth = trim(
                (string)($_POST['tanggal_lahir'] ?? '')
            );

            if (!b32_date($birth)) {
                throw new RuntimeException(
                    'Tanggal lahir tidak valid.'
                );
            }

            $kontingenId = b32_id(
                $_POST['kontingen_id'] ?? null
            );

            if (!$kontingenId) {
                throw new RuntimeException(
                    'Pilih kontingen yang valid.'
                );
            }

            $id = 0;

            if ($action === 'update') {
                $id = b32_id($_POST['id'] ?? null);

                if (!$id) {
                    throw new RuntimeException(
                        'ID atlet tidak valid.'
                    );
                }
            }

            /*
             * LOCK dan validasi dilakukan dalam
             * transaksi yang sama dengan perubahan.
             */
            $pdo->beginTransaction();

            $check = $pdo->prepare("
                SELECT id
                FROM mk_event_kontingen
                WHERE id = ?
                  AND event_id = ?
                  AND is_active = 1
                LIMIT 1
                FOR UPDATE
            ");

            $check->execute([
                $kontingenId,
                $eventId
            ]);

            if (!$check->fetchColumn()) {
                throw new RuntimeException(
                    'Kontingen tidak ditemukan, nonaktif, ' .
                    'atau bukan milik kejuaraan ini.'
                );
            }

            if ($action === 'create') {

                $stmt = $pdo->prepare("
                    INSERT INTO mk_event_atlet
                    (
                        event_id,
                        kontingen_id,
                        nama_lengkap,
                        jenis_kelamin,
                        tanggal_lahir,
                        is_active
                    )
                    VALUES (?, ?, ?, ?, ?, 1)
                ");

                $stmt->execute([
                    $eventId,
                    $kontingenId,
                    $name,
                    $gender,
                    $birth !== '' ? $birth : null
                ]);

                $message =
                    'Atlet berhasil ditambahkan.';

            } else {

                $checkAtlet = $pdo->prepare("
                    SELECT id
                    FROM mk_event_atlet
                    WHERE id = ?
                      AND event_id = ?
                    LIMIT 1
                    FOR UPDATE
                ");

                $checkAtlet->execute([
                    $id,
                    $eventId
                ]);

                if (!$checkAtlet->fetchColumn()) {
                    throw new RuntimeException(
                        'Atlet bukan milik event ini.'
                    );
                }

                $stmt = $pdo->prepare("
                    UPDATE mk_event_atlet
                    SET kontingen_id = ?,
                        nama_lengkap = ?,
                        jenis_kelamin = ?,
                        tanggal_lahir = ?
                    WHERE id = ?
                      AND event_id = ?
                ");

                $stmt->execute([
                    $kontingenId,
                    $name,
                    $gender,
                    $birth !== '' ? $birth : null,
                    $id,
                    $eventId
                ]);

                $message =
                    'Informasi atlet berhasil diperbarui.';
            }

            $pdo->commit();

            b32_flash('success', $message);

        } elseif (
            $action === 'disable' ||
            $action === 'enable'
        ) {
            $id = b32_id($_POST['id'] ?? null);

            if (!$id) {
                throw new RuntimeException(
                    'ID atlet tidak valid.'
                );
            }

            $pdo->beginTransaction();

            $checkAtlet = $pdo->prepare("
                SELECT id, kontingen_id
                FROM mk_event_atlet
                WHERE id = ?
                  AND event_id = ?
                LIMIT 1
                FOR UPDATE
            ");

            $checkAtlet->execute([$id, $eventId]);

            $row = $checkAtlet->fetch(
                PDO::FETCH_ASSOC
            );

            if (!$row) {
                throw new RuntimeException(
                    'Atlet tidak ditemukan pada event ini.'
                );
            }

            $active = $action === 'enable' ? 1 : 0;

            if ($active === 1) {
                $check = $pdo->prepare("
                    SELECT id
                    FROM mk_event_kontingen
                    WHERE id = ?
                      AND event_id = ?
                      AND is_active = 1
                    LIMIT 1
                    FOR UPDATE
                ");

                $check->execute([
                    (int)$row['kontingen_id'],
                    $eventId
                ]);

                if (!$check->fetchColumn()) {
                    throw new RuntimeException(
                        'Kontingen atlet sedang nonaktif.'
                    );
                }
            }

            $stmt = $pdo->prepare("
                UPDATE mk_event_atlet
                SET is_active = ?
                WHERE id = ?
                  AND event_id = ?
            ");

            $stmt->execute([
                $active,
                $id,
                $eventId
            ]);

            $pdo->commit();

            b32_flash(
                'success',
                $active
                    ? 'Atlet berhasil diaktifkan.'
                    : 'Atlet berhasil dinonaktifkan.'
            );

        } else {
            throw new RuntimeException(
                'Aksi tidak dikenal.'
            );
        }

    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        if ($e instanceof PDOException) {
            error_log(
                '[MK B3.2 Database] ' . $e->getCode()
            );

            b32_flash(
                'error',
                'Operasi database gagal. ' .
                'Periksa log server.'
            );
        } else {
            b32_flash(
                'error',
                $e->getMessage()
            );
        }
    }

    b32_redirect();
}

/*
 * DAFTAR ATLET
 * Menggunakan event_id dari sesi.
 */
try {
    $stmt = $pdo->prepare("
        SELECT
            a.id,
            a.nama_lengkap,
            a.jenis_kelamin,
            a.tanggal_lahir,
            a.kontingen_id,
            a.is_active,
            k.nama_kontingen,
            k.is_active AS kontingen_active
        FROM mk_event_atlet a
        INNER JOIN mk_event_kontingen k
            ON k.id = a.kontingen_id
           AND k.event_id = a.event_id
        WHERE a.event_id = ?
        ORDER BY
            a.is_active DESC,
            a.nama_lengkap ASC,
            a.id ASC
    ");

    $stmt->execute([$eventId]);

    $atlet = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $e) {
    error_log('[MK B3.2] Failed loading athletes');
    $error = 'Daftar atlet tidak dapat dibaca.';
}

$total = count($atlet);
$activeCount = 0;
$maleCount = 0;
$femaleCount = 0;

foreach ($atlet as $row) {
    if ((int)$row['is_active'] === 1) {
        $activeCount++;
    }

    if ($row['jenis_kelamin'] === 'L') {
        $maleCount++;
    } elseif ($row['jenis_kelamin'] === 'P') {
        $femaleCount++;
    }
}

$flash = $_SESSION['b32_flash'] ?? null;
unset($_SESSION['b32_flash']);

?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport"
      content="width=device-width, initial-scale=1">

<title>Manajemen Atlet Event - MassKenshi</title>

<style>
* { box-sizing: border-box; }

body {
    background: #0b1220;
    color: #e2e8f0;
    font-family: Arial, sans-serif;
    margin: 0;
    padding: 22px;
}

.container {
    max-width: 1180px;
    margin: auto;
}

h1 { margin-bottom: 4px; }
h2 { margin-top: 0; }

a { color: #5eead4; }

.muted {
    color: #94a3b8;
    font-size: 13px;
    line-height: 1.6;
}

.card {
    background: #172338;
    border: 1px solid #334155;
    border-radius: 13px;
    padding: 22px;
    margin: 15px 0;
}

.grid {
    display: grid;
    grid-template-columns:
        repeat(auto-fit, minmax(155px,1fr));
    gap: 12px;
}

.number {
    font-size: 28px;
    font-weight: bold;
    margin-top: 8px;
}

.good { color: #34d399; }
.warn { color: #fbbf24; }

.notice {
    padding: 14px;
    background: #101a2b;
    border: 1px solid #475569;
    border-radius: 9px;
    margin: 14px 0;
    line-height: 1.6;
}

.success { border-color: #047857; }
.error { border-color: #b91c1c; color: #fca5a5; }

form { margin: 0; }

label {
    display: block;
    font-size: 13px;
    font-weight: bold;
    margin-bottom: 6px;
}

input, select {
    display: block;
    width: 100%;
    border: 1px solid #475569;
    background: #0b1220;
    border-radius: 8px;
    padding: 11px;
    color: white;
    font-size: 14px;
}

input:focus, select:focus {
    border-color: #14b8a6;
    outline: none;
}

.form-grid {
    display: grid;
    grid-template-columns:
        repeat(auto-fit, minmax(200px, 1fr));
    gap: 14px;
}

button {
    border: none;
    border-radius: 8px;
    padding: 10px 15px;
    color: white;
    background: #0d9488;
    font-weight: bold;
    cursor: pointer;
}

button.secondary { background: #334155; }
button.danger { background: #991b1b; }
button:disabled { opacity: .5; cursor: not-allowed; }

.form-actions { margin-top: 16px; }

.scroll { overflow-x: auto; }

table {
    width: 100%;
    border-collapse: collapse;
    margin-top: 14px;
}

th, td {
    text-align: left;
    padding: 13px 12px;
    border-bottom: 1px solid #334155;
    font-size: 13px;
    vertical-align: middle;
}

th {
    background: #101a2b;
    color: #94a3b8;
}

.badge {
    display: inline-block;
    padding: 6px 9px;
    background: #334155;
    border-radius: 20px;
    font-size: 12px;
}

.actions {
    display: flex;
    align-items: start;
    flex-wrap: wrap;
    gap: 8px;
}

details summary {
    color: #5eead4;
    cursor: pointer;
    font-weight: bold;
}

.edit {
    padding: 15px;
    margin-top: 10px;
    background: #0b1220;
    border: 1px solid #334155;
    border-radius: 9px;
    width: min(460px, 78vw);
}

.edit label { margin-top: 12px; }

@media(max-width:600px) {
    body { padding: 12px; }
    .card { padding: 15px; }
}
</style>
</head>

<body>
<div class="container">

<p>
<a href="manajemen_admin_event.php?portal=1&dashboard=1">
    ← Dashboard Kejuaraan
</a>
</p>

<h1>Manajemen Atlet</h1>

<p class="muted">
    MassKenshi V5.02B — B3.2
    <br>
    Pengelolaan Atlet Multi-Event
</p>

<?php if ($flash): ?>
<div class="notice <?= $flash['type'] === 'success'
    ? 'success' : 'error' ?>">
    <?= b32_h($flash['message']) ?>
</div>
<?php endif; ?>

<?php if ($error): ?>
<div class="notice error">
    <?= b32_h($error) ?>
</div>
<?php endif; ?>

<section class="card">

<h2><?= b32_h($eventName) ?></h2>

<p>
    Kode Event: <b><?= b32_h($eventCode) ?></b>
    &nbsp;|&nbsp;
    Event ID: <b><?= $eventId ?></b>
</p>

<p>
    Status:
    <span class="badge">
        <?= b32_h($eventStatus) ?>
    </span>
</p>

<p class="muted">
    Admin:
    <?= b32_h($mkEventUser['nama_lengkap']) ?>
    &nbsp;|&nbsp;
    Role:
    <?= b32_h($mkEventUser['role']) ?>
</p>

</section>

<div class="grid">

<section class="card">
    <div class="muted">Total Atlet</div>
    <div class="number"><?= $total ?></div>
</section>

<section class="card">
    <div class="muted">Atlet Aktif</div>
    <div class="number good">
        <?= $activeCount ?>
    </div>
</section>

<section class="card">
    <div class="muted">Putra</div>
    <div class="number"><?= $maleCount ?></div>
</section>

<section class="card">
    <div class="muted">Putri</div>
    <div class="number"><?= $femaleCount ?></div>
</section>

</div>

<?php if ($canEdit): ?>

<section class="card">

<h2>Tambah Atlet</h2>

<?php if (!$kontingen): ?>

<div class="notice">
    Belum ada kontingen aktif pada event ini.
    Tambahkan atau aktifkan kontingen terlebih dahulu.
</div>

<?php else: ?>

<form method="post">

<input type="hidden"
       name="csrf"
       value="<?= b32_h($csrf) ?>">

<input type="hidden"
       name="action"
       value="create">

<div class="form-grid">

<div>
<label>Nama Lengkap Atlet</label>
<input type="text"
       name="nama_lengkap"
       maxlength="200"
       minlength="2"
       required>
</div>

<div>
<label>Jenis Kelamin</label>
<select name="jenis_kelamin" required>
<option value="">-- Pilih --</option>
<option value="L">Putra</option>
<option value="P">Putri</option>
</select>
</div>

<div>
<label>Tanggal Lahir</label>
<input type="date"
       name="tanggal_lahir">
</div>

<div>
<label>Kontingen</label>
<select name="kontingen_id" required>
<option value="">-- Pilih Kontingen --</option>

<?php foreach ($kontingen as $k): ?>
<option value="<?= (int)$k['id'] ?>">
    <?= b32_h($k['nama_kontingen']) ?>
</option>
<?php endforeach; ?>

</select>
</div>

</div>

<div class="form-actions">
<button type="submit">
    + Tambah Atlet
</button>
</div>

</form>

<?php endif; ?>

</section>

<?php else: ?>

<div class="notice">
    <b class="warn">Mode Baca Saja.</b>
    Perubahan hanya tersedia untuk Admin Event
    ketika kejuaraan masih berstatus persiapan.
</div>

<?php endif; ?>

<section class="card">

<h2>Daftar Atlet Kejuaraan</h2>

<?php if (!$atlet): ?>

<div class="notice">
    Belum ada atlet pada kejuaraan ini.
</div>

<?php else: ?>

<label for="searchAtlet">Cari Atlet atau Kontingen</label>

<input type="search"
       id="searchAtlet"
       placeholder="Ketik nama atlet atau kontingen..."
       oninput="filterAtlet(this.value)">

<div class="scroll">

<table>
<thead>
<tr>
<th>No</th>
<th>Nama Atlet</th>
<th>Jenis Kelamin</th>
<th>Tanggal Lahir</th>
<th>Kontingen</th>
<th>Status</th>
<th>Aksi</th>
</tr>
</thead>

<tbody>

<?php foreach ($atlet as $i => $a): ?>

<tr class="athlete-row">

<td><?= $i + 1 ?></td>

<td><strong>
    <?= b32_h($a['nama_lengkap']) ?>
</strong></td>

<td>
    <?= $a['jenis_kelamin'] === 'L'
        ? 'Putra'
        : ($a['jenis_kelamin'] === 'P'
            ? 'Putri' : '-') ?>
</td>

<td><?= b32_h($a['tanggal_lahir'] ?: '-') ?></td>

<td>
    <?= b32_h($a['nama_kontingen']) ?>

    <?php if ((int)$a['kontingen_active'] !== 1): ?>
        <span class="warn">(Nonaktif)</span>
    <?php endif; ?>
</td>

<td>
    <span class="badge">
        <?= (int)$a['is_active'] === 1
            ? 'Aktif' : 'Nonaktif' ?>
    </span>
</td>

<td>

<?php if ($canEdit): ?>

<div class="actions">

<details>
<summary>Edit</summary>

<div class="edit">

<form method="post">

<input type="hidden"
       name="csrf"
       value="<?= b32_h($csrf) ?>">

<input type="hidden"
       name="action"
       value="update">

<input type="hidden"
       name="id"
       value="<?= (int)$a['id'] ?>">

<label>Nama Lengkap</label>
<input type="text"
       name="nama_lengkap"
       maxlength="200"
       value="<?= b32_h($a['nama_lengkap']) ?>"
       required>

<label>Jenis Kelamin</label>
<select name="jenis_kelamin" required>
<option value="L"
    <?= $a['jenis_kelamin'] === 'L'
        ? 'selected' : '' ?>>Putra</option>
<option value="P"
    <?= $a['jenis_kelamin'] === 'P'
        ? 'selected' : '' ?>>Putri</option>
</select>

<label>Tanggal Lahir</label>
<input type="date"
       name="tanggal_lahir"
       value="<?= b32_h(
           $a['tanggal_lahir'] ?? ''
       ) ?>">

<label>Kontingen</label>
<select name="kontingen_id" required>

<?php foreach ($kontingen as $k): ?>

<option value="<?= (int)$k['id'] ?>"
    <?= (int)$a['kontingen_id'] === (int)$k['id']
        ? 'selected' : '' ?>>

    <?= b32_h($k['nama_kontingen']) ?>

</option>

<?php endforeach; ?>

</select>

<div class="form-actions">
<button type="submit">
    Simpan Perubahan
</button>
</div>

</form>

</div>
</details>

<form method="post"
      onsubmit="return confirm('Ubah status atlet ini?')">

<input type="hidden"
       name="csrf"
       value="<?= b32_h($csrf) ?>">

<input type="hidden"
       name="id"
       value="<?= (int)$a['id'] ?>">

<?php if ((int)$a['is_active'] === 1): ?>

<input type="hidden"
       name="action"
       value="disable">

<button class="danger" type="submit">
    Nonaktifkan
</button>

<?php else: ?>

<input type="hidden"
       name="action"
       value="enable">

<button class="secondary" type="submit">
    Aktifkan
</button>

<?php endif; ?>

</form>

</div>

<?php else: ?>
<span class="muted">Baca saja</span>
<?php endif; ?>

</td>

</tr>

<?php endforeach; ?>

</tbody>
</table>

</div>

<?php endif; ?>

</section>

<section class="card">

<h3>Perlindungan Data Multi-Event</h3>

<p class="muted">
    Seluruh atlet dibatasi pada Event ID
    yang berasal dari sesi Admin Event.
</p>

<p class="muted">
    Pemilihan kontingen diperiksa kembali
    di server pada saat menyimpan.
</p>

<p class="muted">
    Perubahan status menggunakan soft delete
    melalui kolom is_active.
</p>

<p class="good">
    Modul ini tidak membaca atau mengubah
    data atlet PORPROV 2026.
</p>

</section>

</div>

<script>
function filterAtlet(value) {
    const q = String(value || '').toLowerCase();

    document.querySelectorAll('.athlete-row')
        .forEach(function(row) {
            row.style.display =
                row.textContent.toLowerCase().includes(q)
                ? ''
                : 'none';
        });
}
</script>

</body>
</html>
