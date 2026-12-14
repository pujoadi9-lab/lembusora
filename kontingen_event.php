<?php
/*
 * MASSKENSHI V5.02B - B2.3
 * MANAJEMEN KONTINGEN MULTI-EVENT
 *
 * Fitur:
 * - Tambah Kontingen
 * - Edit Kontingen
 * - Nonaktifkan / Aktifkan
 * - Pencarian
 * - Isolasi data berdasarkan event_id
 *
 * Tidak mengakses tabel kontingen legacy.
 * Tidak menggunakan DELETE.
 */

require_once __DIR__ . '/auth_event.php';

function mkb23_h($value) {
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

function mkb23_redirect() {
    header('Location: kontingen_event.php');
    exit;
}

function mkb23_flash($type, $message) {
    $_SESSION['mkb23_flash'] = [
        'type' => $type,
        'message' => $message
    ];
}

$eventId = (int)$mkEventId;
$eventName = (string)$mkEventUser['event_name'];
$eventCode = (string)$mkEventUser['event_code'];
$eventStatus = (string)$mkEventUser['event_status'];
$adminName = (string)$mkEventUser['nama_lengkap'];

$isAdmin = ($mkEventUser['role'] === 'admin_event');
$canEdit = $isAdmin && $eventStatus === 'persiapan';

if (empty($_SESSION['mkb23_csrf'])) {
    $_SESSION['mkb23_csrf'] = bin2hex(random_bytes(32));
}

$csrf = $_SESSION['mkb23_csrf'];
$error = '';
$rows = [];
$tableReady = false;

try {
    $check = $pdo->prepare("
        SELECT COUNT(DISTINCT column_name)
        FROM information_schema.columns
        WHERE table_schema = DATABASE()
          AND table_name = 'mk_event_kontingen'
          AND column_name IN (
              'id',
              'event_id',
              'nama_kontingen',
              'is_active'
          )
    ");

    $check->execute();
    $tableReady = ((int)$check->fetchColumn() === 4);

} catch (Throwable $e) {
    error_log('[MK B2.3] Schema check failed');
    $error = 'Struktur tabel belum dapat diperiksa.';
}

/*
 * PROSES TAMBAH / EDIT / STATUS
 */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    try {
        if (!$tableReady) {
            throw new RuntimeException(
                'Tabel kontingen event belum siap.'
            );
        }

        if (!$canEdit) {
            throw new RuntimeException(
                'Perubahan hanya diizinkan untuk Admin Event ' .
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

        if ($action === 'create' || $action === 'update') {

            $name = trim(
                (string)($_POST['nama_kontingen'] ?? '')
            );

            $name = preg_replace(
                '/\s+/u',
                ' ',
                $name
            );

            if ($name === null) {
                throw new RuntimeException(
                    'Nama kontingen tidak valid.'
                );
            }

            $length = function_exists('mb_strlen')
                ? mb_strlen($name, 'UTF-8')
                : strlen($name);

            if ($length < 2 || $length > 200) {
                throw new RuntimeException(
                    'Nama kontingen harus 2 sampai 200 karakter.'
                );
            }

            if (preg_match('/[\x00-\x1F\x7F]/', $name)) {
                throw new RuntimeException(
                    'Nama kontingen mengandung karakter tidak valid.'
                );
            }

            if ($action === 'create') {

                $stmt = $pdo->prepare("
                    INSERT INTO mk_event_kontingen
                        (event_id, nama_kontingen, is_active)
                    VALUES (?, ?, 1)
                ");

                $stmt->execute([
                    $eventId,
                    $name
                ]);

                mkb23_flash(
                    'success',
                    'Kontingen berhasil ditambahkan.'
                );

            } else {

                $id = filter_var(
                    $_POST['id'] ?? null,
                    FILTER_VALIDATE_INT
                );

                if ($id === false || $id === null || $id < 1) {
                    throw new RuntimeException(
                        'ID kontingen tidak valid.'
                    );
                }

                $stmt = $pdo->prepare("
                    UPDATE mk_event_kontingen
                    SET nama_kontingen = ?
                    WHERE id = ?
                      AND event_id = ?
                ");

                $stmt->execute([
                    $name,
                    $id,
                    $eventId
                ]);

                $verify = $pdo->prepare("
                    SELECT COUNT(*)
                    FROM mk_event_kontingen
                    WHERE id = ? AND event_id = ?
                ");

                $verify->execute([$id, $eventId]);

                if (!(int)$verify->fetchColumn()) {
                    throw new RuntimeException(
                        'Kontingen tidak ditemukan pada kejuaraan ini.'
                    );
                }

                mkb23_flash(
                    'success',
                    'Data kontingen berhasil disimpan.'
                );
            }

        } elseif (
            $action === 'disable' ||
            $action === 'enable'
        ) {

            $id = filter_var(
                $_POST['id'] ?? null,
                FILTER_VALIDATE_INT
            );

            if ($id === false || $id === null || $id < 1) {
                throw new RuntimeException(
                    'ID kontingen tidak valid.'
                );
            }

            $active = ($action === 'enable') ? 1 : 0;

            $stmt = $pdo->prepare("
                UPDATE mk_event_kontingen
                SET is_active = ?
                WHERE id = ?
                  AND event_id = ?
            ");

            $stmt->execute([
                $active,
                $id,
                $eventId
            ]);

            $verify = $pdo->prepare("
                SELECT COUNT(*)
                FROM mk_event_kontingen
                WHERE id = ? AND event_id = ?
            ");

            $verify->execute([$id, $eventId]);

            if (!(int)$verify->fetchColumn()) {
                throw new RuntimeException(
                    'Kontingen tidak ditemukan pada kejuaraan ini.'
                );
            }

            mkb23_flash(
                'success',
                $active
                    ? 'Kontingen berhasil diaktifkan kembali.'
                    : 'Kontingen berhasil dinonaktifkan.'
            );

        } else {
            throw new RuntimeException(
                'Aksi tidak dikenal.'
            );
        }

    } catch (PDOException $e) {

        error_log('[MK B2.3] Database operation failed');

        if ($e->getCode() === '23000') {
            mkb23_flash(
                'error',
                'Nama kontingen sudah digunakan pada kejuaraan ini.'
            );
        } else {
            mkb23_flash(
                'error',
                'Operasi database gagal. Periksa log server.'
            );
        }

    } catch (Throwable $e) {

        mkb23_flash('error', $e->getMessage());
    }

    mkb23_redirect();
}

/*
 * BACA DATA HANYA UNTUK EVENT AKTIF
 */
if ($tableReady) {
    try {
        $stmt = $pdo->prepare("
            SELECT id, nama_kontingen, is_active
            FROM mk_event_kontingen
            WHERE event_id = ?
            ORDER BY is_active DESC,
                     nama_kontingen ASC,
                     id ASC
        ");

        $stmt->execute([$eventId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    } catch (Throwable $e) {
        error_log('[MK B2.3] Read failed');
        $error = 'Daftar kontingen gagal dibaca.';
    }
}

$total = count($rows);
$activeCount = 0;

foreach ($rows as $row) {
    if ((int)$row['is_active'] === 1) {
        $activeCount++;
    }
}

$flash = $_SESSION['mkb23_flash'] ?? null;
unset($_SESSION['mkb23_flash']);

?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport"
      content="width=device-width, initial-scale=1">

<title>Manajemen Kontingen - MassKenshi</title>

<style>
* { box-sizing: border-box; }

body {
    margin: 0;
    padding: 24px;
    background: #0b1220;
    color: #e2e8f0;
    font-family: Arial, sans-serif;
}

.container {
    max-width: 1120px;
    margin: auto;
}

h1 { margin-bottom: 6px; }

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
    margin: 16px 0;
}

.grid {
    display: grid;
    grid-template-columns: repeat(
        auto-fit, minmax(180px, 1fr)
    );
    gap: 14px;
}

.stat {
    font-weight: bold;
    font-size: 28px;
    margin-top: 8px;
}

label {
    display: block;
    margin: 10px 0 6px;
    font-size: 13px;
    font-weight: bold;
}

input {
    background: #0b1220;
    border: 1px solid #475569;
    border-radius: 8px;
    color: white;
    padding: 12px;
    width: 100%;
    font-size: 14px;
}

input:focus {
    outline: none;
    border-color: #14b8a6;
}

button {
    border: 0;
    border-radius: 8px;
    padding: 10px 15px;
    font-weight: bold;
    cursor: pointer;
    background: #0d9488;
    color: white;
}

button:hover { filter: brightness(1.13); }

button.secondary { background: #334155; }
button.danger { background: #991b1b; }

form { margin: 0; }

.form-create {
    display: flex;
    align-items: end;
    gap: 12px;
    flex-wrap: wrap;
}

.form-create > div {
    flex: 1;
    min-width: 230px;
}

.table-scroll { overflow-x: auto; }

table {
    width: 100%;
    border-collapse: collapse;
    margin-top: 15px;
}

th, td {
    text-align: left;
    padding: 14px 12px;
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
    padding: 6px 10px;
    border-radius: 20px;
    background: #334155;
    font-size: 12px;
}

.good { color: #34d399; }
.warn { color: #fbbf24; }

.notice {
    background: #101a2b;
    border: 1px solid #475569;
    border-radius: 8px;
    padding: 14px;
    margin: 15px 0;
    line-height: 1.6;
}

.success {
    border-color: #047857;
    color: #6ee7b7;
}

.error {
    border-color: #b91c1c;
    color: #fca5a5;
}

.actions {
    display: flex;
    gap: 7px;
    flex-wrap: wrap;
    align-items: center;
}

details summary {
    cursor: pointer;
    color: #5eead4;
    font-weight: bold;
}

.edit-panel {
    padding: 13px;
    margin-top: 10px;
    background: #0b1220;
    border: 1px solid #334155;
    border-radius: 9px;
    min-width: 220px;
}

.edit-panel button { margin-top: 10px; }

@media(max-width:650px) {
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

<h1>Manajemen Kontingen</h1>

<p class="muted">
    MassKenshi V5.02B — B2.3
    <br>
    Pengelolaan Kontingen Multi-Event
</p>

<?php if ($flash): ?>
<div class="notice <?= $flash['type'] === 'success'
    ? 'success' : 'error' ?>">
    <?= mkb23_h($flash['message']) ?>
</div>
<?php endif; ?>

<?php if ($error): ?>
<div class="notice error">
    <?= mkb23_h($error) ?>
</div>
<?php endif; ?>

<section class="card">
    <h2><?= mkb23_h($eventName) ?></h2>

    <p>
        Kode: <b><?= mkb23_h($eventCode) ?></b>
        &nbsp; | &nbsp;
        Event ID: <b><?= $eventId ?></b>
    </p>

    <p>
        Status:
        <span class="badge">
            <?= mkb23_h($eventStatus) ?>
        </span>
    </p>

    <p class="muted">
        Admin: <?= mkb23_h($adminName) ?>
        &nbsp; | &nbsp;
        Role: <?= mkb23_h($mkEventUser['role']) ?>
    </p>
</section>

<div class="grid">

    <section class="card">
        <div class="muted">Total Kontingen</div>
        <div class="stat"><?= $total ?></div>
    </section>

    <section class="card">
        <div class="muted">Kontingen Aktif</div>
        <div class="stat good"><?= $activeCount ?></div>
    </section>

    <section class="card">
        <div class="muted">Kontingen Nonaktif</div>
        <div class="stat"><?= $total - $activeCount ?></div>
    </section>

</div>

<?php if ($tableReady && !$error && $canEdit): ?>

<section class="card">
    <h2>Tambah Kontingen</h2>

    <p class="muted">
        Kontingen baru otomatis terdaftar
        pada kejuaraan ini saja.
    </p>

    <form method="post" class="form-create">

        <input type="hidden" name="csrf"
               value="<?= mkb23_h($csrf) ?>">

        <input type="hidden"
               name="action" value="create">

        <div>
            <label>Nama Kontingen</label>

            <input type="text"
                   name="nama_kontingen"
                   maxlength="200"
                   minlength="2"
                   placeholder="Contoh: Kota Semarang"
                   required>
        </div>

        <button type="submit">
            + Tambah Kontingen
        </button>

    </form>
</section>

<?php elseif (!$canEdit): ?>

<div class="notice">
    <b class="warn">Mode Baca Saja</b>
    <p>
        Pengubahan kontingen hanya tersedia
        untuk Admin Event ketika kejuaraan
        berstatus persiapan.
    </p>
</div>

<?php endif; ?>

<section class="card">

<h2>Daftar Kontingen</h2>

<?php if (!$tableReady): ?>

<div class="notice warn">
    Tabel mk_event_kontingen belum siap.
</div>

<?php elseif (!$rows): ?>

<div class="notice">
    Belum ada kontingen pada kejuaraan ini.
</div>

<?php else: ?>

<label for="search">Cari Kontingen</label>

<input id="search"
       type="search"
       placeholder="Ketik nama kontingen..."
       oninput="filterKontingen(this.value)">

<div class="table-scroll">

<table id="tableKontingen">

<thead>
<tr>
    <th>No</th>
    <th>Nama Kontingen</th>
    <th>Status</th>
    <th>Aksi</th>
</tr>
</thead>

<tbody>

<?php foreach ($rows as $index => $row): ?>

<tr class="kontingen-row">

<td><?= $index + 1 ?></td>

<td>
    <strong>
        <?= mkb23_h($row['nama_kontingen']) ?>
    </strong>
</td>

<td>
    <?php if ((int)$row['is_active'] === 1): ?>
        <span class="badge good">Aktif</span>
    <?php else: ?>
        <span class="badge warn">Nonaktif</span>
    <?php endif; ?>
</td>

<td>

<?php if ($canEdit): ?>

<div class="actions">

    <details>
        <summary>Edit</summary>

        <div class="edit-panel">

            <form method="post">

                <input type="hidden" name="csrf"
                    value="<?= mkb23_h($csrf) ?>">

                <input type="hidden" name="action"
                    value="update">

                <input type="hidden" name="id"
                    value="<?= (int)$row['id'] ?>">

                <label>Nama Kontingen</label>

                <input type="text"
                    name="nama_kontingen"
                    value="<?= mkb23_h($row['nama_kontingen']) ?>"
                    maxlength="200"
                    minlength="2"
                    required>

                <button type="submit">
                    Simpan Perubahan
                </button>

            </form>

        </div>
    </details>

    <form method="post"
          onsubmit="return confirm('Ubah status kontingen ini?')">

        <input type="hidden" name="csrf"
            value="<?= mkb23_h($csrf) ?>">

        <input type="hidden" name="id"
            value="<?= (int)$row['id'] ?>">

        <?php if ((int)$row['is_active'] === 1): ?>

            <input type="hidden"
                   name="action" value="disable">

            <button type="submit" class="danger">
                Nonaktifkan
            </button>

        <?php else: ?>

            <input type="hidden"
                   name="action" value="enable">

            <button type="submit" class="secondary">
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

<h3>Perlindungan Data</h3>

<p class="muted">
    Seluruh data pada halaman ini dibatasi
    menggunakan event_id dari sesi Admin Event.
</p>

<p class="muted">
    Kontingen tidak dihapus permanen.
    Penghapusan operasional dilakukan melalui
    perubahan status menjadi Nonaktif.
</p>

<p class="good">
    Tabel kontingen PORPROV 2026 tidak
    dibaca maupun diubah oleh modul ini.
</p>

</section>

</div>

<script>
function filterKontingen(value) {
    const query = String(value || '').toLowerCase();

    document.querySelectorAll(
        '.kontingen-row'
    ).forEach(function(row) {
        const name = row.cells[1]
            ? row.cells[1].textContent.toLowerCase()
            : '';

        row.style.display =
            name.includes(query) ? '' : 'none';
    });
}
</script>

</body>
</html>
