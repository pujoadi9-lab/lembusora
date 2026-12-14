<?php
/*
 * MASSKENSHI V5.02B - B4.3
 * MANAJEMEN KELAS MULTI-EVENT
 *
 * - Tambah dan Edit kelas
 * - Nonaktifkan / Aktifkan kembali
 * - Pencarian dan ringkasan
 * - Isolasi event dari auth_event.php
 * - Tidak mengubah master_kelas lama
 */

require_once __DIR__ . '/auth_event.php';

function b43_h($v) {
    return htmlspecialchars(
        (string)$v,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

function b43_flash($type, $message) {
    $_SESSION['b43_flash'] = [
        'type' => $type,
        'message' => $message
    ];
}

function b43_redirect() {
    header('Location: kelas_event.php');
    exit;
}

function b43_id($v) {
    $id = filter_var($v, FILTER_VALIDATE_INT);
    return $id !== false && $id !== null && $id > 0
        ? (int)$id : 0;
}

function b43_text($v, $label, $max, $required = false) {
    $s = trim((string)$v);
    $s = preg_replace('/\s+/u', ' ', $s);

    if ($s === null) {
        throw new RuntimeException($label . ' tidak valid.');
    }

    $length = function_exists('mb_strlen')
        ? mb_strlen($s, 'UTF-8')
        : strlen($s);

    if (
        ($required && $length < 2) ||
        $length > $max ||
        preg_match('/[\x00-\x1F\x7F]/', $s)
    ) {
        throw new RuntimeException(
            $label . ' tidak memenuhi ketentuan.'
        );
    }

    return $s;
}

$eventId = (int)$mkEventId;
$event = $mkEventUser;
$canEdit =
    $event['role'] === 'admin_event'
    && $event['event_status'] === 'persiapan';

$jenisOptions = [
    'embu' => 'Embu',
    'randori' => 'Randori',
    'festival' => 'Festival'
];

$genderOptions = [
    '' => 'Belum ditentukan',
    'putra' => 'Putra',
    'putri' => 'Putri',
    'campuran' => 'Campuran',
    'terbuka' => 'Terbuka'
];

$statusOptions = [
    'draft' => 'Draft',
    'dibuka' => 'Dibuka',
    'ditutup' => 'Ditutup'
];

if (empty($_SESSION['b43_csrf'])) {
    $_SESSION['b43_csrf'] = bin2hex(random_bytes(32));
}

$csrf = $_SESSION['b43_csrf'];
$error = '';
$rows = [];
$ready = false;

try {
    $q = $pdo->prepare("
        SELECT LOWER(column_name)
        FROM information_schema.columns
        WHERE table_schema = DATABASE()
          AND table_name = ?
    ");

    $q->execute(['mk_event_kelas']);
    $cols = $q->fetchAll(PDO::FETCH_COLUMN);

    $required = [
        'id', 'event_id', 'kode_kelas',
        'nama_kelas', 'jenis', 'kategori',
        'kelompok', 'jenis_kelamin',
        'sistem_pertandingan', 'status',
        'is_active'
    ];

    $ready = count(array_diff($required, $cols)) === 0;

    if (!$ready) {
        $error = 'Struktur tabel mk_event_kelas belum siap.';
    }

} catch (Throwable $e) {
    error_log('[MK B4.3] Schema check failed');
    $error = 'Pemeriksaan struktur tabel gagal.';
}

/*
 * PROSES PERUBAHAN
 */
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    try {
        if (!$ready) {
            throw new RuntimeException(
                'Tabel kelas event belum siap.'
            );
        }

        if (!$canEdit) {
            throw new RuntimeException(
                'Hanya Admin Event pada status persiapan ' .
                'yang dapat mengubah kelas.'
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

            $code = strtoupper(
                trim((string)($_POST['kode_kelas'] ?? ''))
            );

            if (!preg_match(
                '/^[A-Z0-9_-]{2,50}$/D',
                $code
            )) {
                throw new RuntimeException(
                    'Kode kelas harus 2-50 karakter, ' .
                    'menggunakan huruf, angka, - atau _.'
                );
            }

            $name = b43_text(
                $_POST['nama_kelas'] ?? '',
                'Nama kelas', 200, true
            );

            $jenis = (string)($_POST['jenis'] ?? '');

            if (!isset($jenisOptions[$jenis])) {
                throw new RuntimeException(
                    'Jenis pertandingan tidak valid.'
                );
            }

            $kategori = b43_text(
                $_POST['kategori'] ?? '',
                'Kategori', 100
            );

            $kelompok = b43_text(
                $_POST['kelompok'] ?? '',
                'Kelompok peserta', 100
            );

            $gender = (string)(
                $_POST['jenis_kelamin'] ?? ''
            );

            if (!array_key_exists($gender, $genderOptions)) {
                throw new RuntimeException(
                    'Kelompok jenis kelamin tidak valid.'
                );
            }

            $sistem = b43_text(
                $_POST['sistem_pertandingan'] ?? '',
                'Sistem pertandingan', 100
            );

            $status = (string)($_POST['status'] ?? 'draft');

            if (!isset($statusOptions[$status])) {
                throw new RuntimeException(
                    'Status kelas tidak valid.'
                );
            }

            if ($action === 'create') {
                $q = $pdo->prepare("
                    INSERT INTO mk_event_kelas
                    (
                        event_id, kode_kelas, nama_kelas,
                        jenis, kategori, kelompok,
                        jenis_kelamin, sistem_pertandingan,
                        status, is_active
                    )
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1)
                ");

                $q->execute([
                    $eventId, $code, $name, $jenis,
                    $kategori ?: null,
                    $kelompok ?: null,
                    $gender ?: null,
                    $sistem ?: null, $status
                ]);

                b43_flash(
                    'success',
                    'Kelas pertandingan berhasil ditambahkan.'
                );

            } else {
                $id = b43_id($_POST['id'] ?? null);

                if (!$id) {
                    throw new RuntimeException(
                        'ID kelas tidak valid.'
                    );
                }

                $q = $pdo->prepare("
                    SELECT id FROM mk_event_kelas
                    WHERE id = ? AND event_id = ?
                ");
                $q->execute([$id, $eventId]);

                if (!$q->fetchColumn()) {
                    throw new RuntimeException(
                        'Kelas tidak ditemukan pada event ini.'
                    );
                }

                $q = $pdo->prepare("
                    UPDATE mk_event_kelas
                    SET kode_kelas = ?,
                        nama_kelas = ?,
                        jenis = ?,
                        kategori = ?,
                        kelompok = ?,
                        jenis_kelamin = ?,
                        sistem_pertandingan = ?,
                        status = ?
                    WHERE id = ? AND event_id = ?
                ");

                $q->execute([
                    $code, $name, $jenis,
                    $kategori ?: null,
                    $kelompok ?: null,
                    $gender ?: null,
                    $sistem ?: null, $status,
                    $id, $eventId
                ]);

                b43_flash(
                    'success',
                    'Perubahan kelas berhasil disimpan.'
                );
            }

        } elseif (
            $action === 'disable' ||
            $action === 'enable'
        ) {
            $id = b43_id($_POST['id'] ?? null);

            if (!$id) {
                throw new RuntimeException('ID kelas tidak valid.');
            }

            $q = $pdo->prepare("
                SELECT id
                FROM mk_event_kelas
                WHERE id = ? AND event_id = ?
            ");
            $q->execute([$id, $eventId]);

            if (!$q->fetchColumn()) {
                throw new RuntimeException(
                    'Kelas tidak ditemukan pada event ini.'
                );
            }

            $active = $action === 'enable' ? 1 : 0;

            $q = $pdo->prepare("
                UPDATE mk_event_kelas
                SET is_active = ?
                WHERE id = ? AND event_id = ?
            ");

            $q->execute([$active, $id, $eventId]);

            b43_flash(
                'success',
                $active
                    ? 'Kelas berhasil diaktifkan kembali.'
                    : 'Kelas berhasil dinonaktifkan.'
            );

        } else {
            throw new RuntimeException('Aksi tidak dikenal.');
        }

    } catch (PDOException $e) {
        error_log(
            '[MK B4.3 PDO] ' . $e->getCode()
        );

        b43_flash(
            'error',
            $e->getCode() === '23000'
                ? 'Kode kelas sudah digunakan pada event ini.'
                : 'Operasi database gagal.'
        );

    } catch (Throwable $e) {
        b43_flash('error', $e->getMessage());
    }

    b43_redirect();
}

/*
 * BACA KELAS MILIK EVENT LOGIN
 */
if ($ready) {
    try {
        $q = $pdo->prepare("
            SELECT *
            FROM mk_event_kelas
            WHERE event_id = ?
            ORDER BY is_active DESC,
                     jenis ASC,
                     nama_kelas ASC,
                     id ASC
        ");

        $q->execute([$eventId]);
        $rows = $q->fetchAll(PDO::FETCH_ASSOC);

    } catch (Throwable $e) {
        error_log('[MK B4.3] Read failed');
        $error = 'Daftar kelas gagal dibaca.';
    }
}

$total = count($rows);
$aktif = 0;

$jenisCount = [
    'embu' => 0,
    'randori' => 0,
    'festival' => 0
];

foreach ($rows as $r) {
    if ((int)$r['is_active'] === 1) {
        $aktif++;
    }

    if (isset($jenisCount[$r['jenis']])) {
        $jenisCount[$r['jenis']]++;
    }
}

$flash = $_SESSION['b43_flash'] ?? null;
unset($_SESSION['b43_flash']);
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Manajemen Kelas Event - MassKenshi</title>
<style>
*{box-sizing:border-box}
body{
 margin:0;padding:22px;background:#0b1220;
 color:#e2e8f0;font-family:Arial,sans-serif
}
.wrap{max-width:1200px;margin:auto}
.card{
 background:#172338;border:1px solid #334155;
 border-radius:12px;padding:22px;margin:16px 0
}
h1{margin-bottom:5px}
h2{margin-top:0}
a{color:#5eead4}
.muted{color:#94a3b8;font-size:13px;line-height:1.6}
.good{color:#34d399}
.bad{color:#fca5a5}
.warn{color:#fbbf24}
.grid{
 display:grid;grid-template-columns:
 repeat(auto-fit,minmax(160px,1fr));gap:12px
}
.number{font-size:27px;font-weight:bold;margin-top:8px}
.notice{
 padding:14px;border:1px solid #475569;
 background:#101a2b;border-radius:8px;margin:13px 0
}
.success{border-color:#047857}
.error{border-color:#b91c1c;color:#fca5a5}
label{
 display:block;font-size:13px;font-weight:bold;
 margin:12px 0 6px
}
input,select{
 display:block;width:100%;padding:11px;
 background:#0b1220;color:#fff;
 border:1px solid #475569;border-radius:7px
}
.form-grid{
 display:grid;grid-template-columns:
 repeat(auto-fit,minmax(210px,1fr));gap:12px
}
button{
 background:#0d9488;color:white;border:0;
 border-radius:7px;padding:10px 14px;
 font-weight:bold;cursor:pointer
}
button.danger{background:#991b1b}
button.secondary{background:#334155}
.actions{display:flex;flex-wrap:wrap;gap:8px}
.form-actions{margin-top:15px}
.scroll{overflow-x:auto}
table{width:100%;border-collapse:collapse}
th,td{
 padding:12px;text-align:left;
 border-bottom:1px solid #334155;
 font-size:13px;vertical-align:top
}
th{background:#101a2b;color:#94a3b8}
.badge{
 display:inline-block;background:#334155;
 border-radius:20px;padding:5px 9px;font-size:12px
}
details summary{cursor:pointer;color:#5eead4;font-weight:bold}
.edit{
 background:#0b1220;border:1px solid #334155;
 border-radius:8px;padding:15px;margin-top:10px;
 width:min(480px,78vw)
}
@media(max-width:650px){
 body{padding:12px}.card{padding:15px}
}
</style>
</head>
<body>
<div class="wrap">

<p>
<a href="manajemen_admin_event.php?portal=1&dashboard=1">
← Dashboard Kejuaraan
</a>
</p>

<h1>Manajemen Kelas Pertandingan</h1>
<p class="muted">MassKenshi V5.02B — B4.3</p>

<?php if ($flash): ?>
<div class="notice <?= $flash['type'] === 'success'
 ? 'success' : 'error' ?>">
<?= b43_h($flash['message']) ?>
</div>
<?php endif; ?>

<?php if ($error): ?>
<div class="notice error"><?= b43_h($error) ?></div>
<?php endif; ?>

<section class="card">
<h2><?= b43_h($event['event_name']) ?></h2>
<p>
Kode: <b><?= b43_h($event['event_code']) ?></b>
&nbsp; | &nbsp;
Event ID: <b><?= $eventId ?></b>
</p>
<p class="muted">
Admin: <?= b43_h($event['nama_lengkap']) ?>
&nbsp; | &nbsp;
Status Event: <?= b43_h($event['event_status']) ?>
</p>
</section>

<div class="grid">
<?php
$cards = [
 'Total Kelas' => $total,
 'Kelas Aktif' => $aktif,
 'Embu' => $jenisCount['embu'],
 'Randori' => $jenisCount['randori'],
 'Festival' => $jenisCount['festival']
];
foreach ($cards as $label => $value):
?>
<div class="card">
<div class="muted"><?= b43_h($label) ?></div>
<div class="number"><?= (int)$value ?></div>
</div>
<?php endforeach; ?>
</div>

<?php if ($ready && !$error && $canEdit): ?>
<section class="card">
<h2>Tambah Kelas Pertandingan</h2>
<p class="muted">
Kelas otomatis tercatat pada kejuaraan yang sedang login.
Konfigurasi teknis pertandingan belum diaktifkan.
</p>

<form method="post">
<input type="hidden" name="csrf" value="<?= b43_h($csrf) ?>">
<input type="hidden" name="action" value="create">

<div class="form-grid">
<div>
<label>Kode Kelas *</label>
<input name="kode_kelas"
 placeholder="Contoh: EMBU-PUTRA-01"
 maxlength="50" required>
</div>

<div>
<label>Nama Kelas *</label>
<input name="nama_kelas"
 placeholder="Contoh: Embu Berpasangan Putra"
 maxlength="200" required>
</div>

<div>
<label>Jenis Pertandingan *</label>
<select name="jenis" required>
<?php foreach ($jenisOptions as $v => $n): ?>
<option value="<?= b43_h($v) ?>"><?= b43_h($n) ?></option>
<?php endforeach; ?>
</select>
</div>

<div>
<label>Kategori</label>
<input name="kategori" maxlength="100"
 placeholder="Contoh: Kyukenshi">
</div>

<div>
<label>Kelompok Peserta</label>
<input name="kelompok" maxlength="100"
 placeholder="Contoh: Dewasa">
</div>

<div>
<label>Jenis Kelamin</label>
<select name="jenis_kelamin">
<?php foreach ($genderOptions as $v => $n): ?>
<option value="<?= b43_h($v) ?>"><?= b43_h($n) ?></option>
<?php endforeach; ?>
</select>
</div>

<div>
<label>Sistem Pertandingan</label>
<input name="sistem_pertandingan" maxlength="100"
 placeholder="Belum ditentukan">
</div>

<div>
<label>Status Pendaftaran</label>
<select name="status">
<?php foreach ($statusOptions as $v => $n): ?>
<option value="<?= b43_h($v) ?>"><?= b43_h($n) ?></option>
<?php endforeach; ?>
</select>
</div>
</div>

<div class="form-actions">
<button type="submit">+ Tambah Kelas</button>
</div>
</form>
</section>
<?php elseif (!$canEdit): ?>
<div class="notice">
Mode baca saja. Pengubahan kelas hanya tersedia bagi
Admin Event ketika kejuaraan berstatus persiapan.
</div>
<?php endif; ?>

<section class="card">
<h2>Daftar Kelas Pertandingan</h2>

<?php if (!$rows): ?>
<p class="muted">Belum ada kelas pertandingan untuk event ini.</p>
<?php else: ?>

<label for="searchKelas">Cari Kelas</label>
<input id="searchKelas" type="search"
 placeholder="Cari nama, kode, jenis, atau kategori...">

<div class="scroll">
<table>
<thead>
<tr>
<th>No</th>
<th>Kode / Nama Kelas</th>
<th>Jenis</th>
<th>Kategori / Kelompok</th>
<th>Status</th>
<th>Aksi</th>
</tr>
</thead>
<tbody>

<?php foreach ($rows as $i => $r): ?>
<tr class="kelas-row">
<td><?= $i + 1 ?></td>
<td>
<strong><?= b43_h($r['nama_kelas']) ?></strong>
<div class="muted"><?= b43_h($r['kode_kelas']) ?></div>
</td>
<td><?= b43_h($jenisOptions[$r['jenis']] ?? $r['jenis']) ?></td>
<td>
<?= b43_h($r['kategori'] ?: '-') ?>
<div class="muted">
<?= b43_h($r['kelompok'] ?: '-') ?>
</div>
</td>
<td>
<span class="badge">
<?= b43_h($statusOptions[$r['status']] ?? $r['status']) ?>
</span>
<div class="muted">
<?= (int)$r['is_active'] === 1 ? 'Aktif' : 'Nonaktif' ?>
</div>
</td>
<td>
<?php if ($canEdit): ?>
<div class="actions">

<details>
<summary>✎ Edit</summary>
<div class="edit">
<form method="post">
<input type="hidden" name="csrf" value="<?= b43_h($csrf) ?>">
<input type="hidden" name="action" value="update">
<input type="hidden" name="id" value="<?= (int)$r['id'] ?>">

<label>Kode Kelas</label>
<input name="kode_kelas" maxlength="50"
 value="<?= b43_h($r['kode_kelas']) ?>" required>

<label>Nama Kelas</label>
<input name="nama_kelas" maxlength="200"
 value="<?= b43_h($r['nama_kelas']) ?>" required>

<label>Jenis</label>
<select name="jenis">
<?php foreach ($jenisOptions as $v => $n): ?>
<option value="<?= b43_h($v) ?>"
 <?= $r['jenis'] === $v ? 'selected' : '' ?>>
<?= b43_h($n) ?>
</option>
<?php endforeach; ?>
</select>

<label>Kategori</label>
<input name="kategori" maxlength="100"
 value="<?= b43_h($r['kategori'] ?? '') ?>">

<label>Kelompok Peserta</label>
<input name="kelompok" maxlength="100"
 value="<?= b43_h($r['kelompok'] ?? '') ?>">

<label>Jenis Kelamin</label>
<select name="jenis_kelamin">
<?php foreach ($genderOptions as $v => $n): ?>
<option value="<?= b43_h($v) ?>"
 <?= ($r['jenis_kelamin'] ?? '') === $v
 ? 'selected' : '' ?>>
<?= b43_h($n) ?>
</option>
<?php endforeach; ?>
</select>

<label>Sistem Pertandingan</label>
<input name="sistem_pertandingan" maxlength="100"
 value="<?= b43_h($r['sistem_pertandingan'] ?? '') ?>">

<label>Status</label>
<select name="status">
<?php foreach ($statusOptions as $v => $n): ?>
<option value="<?= b43_h($v) ?>"
 <?= $r['status'] === $v ? 'selected' : '' ?>>
<?= b43_h($n) ?>
</option>
<?php endforeach; ?>
</select>

<div class="form-actions">
<button type="submit">Simpan Perubahan</button>
</div>
</form>
</div>
</details>

<form method="post"
 onsubmit="return confirm('Ubah status kelas pertandingan ini?')">
<input type="hidden" name="csrf" value="<?= b43_h($csrf) ?>">
<input type="hidden" name="id" value="<?= (int)$r['id'] ?>">

<?php if ((int)$r['is_active'] === 1): ?>
<input type="hidden" name="action" value="disable">
<button class="danger" type="submit">Nonaktifkan</button>
<?php else: ?>
<input type="hidden" name="action" value="enable">
<button class="secondary" type="submit">Aktifkan</button>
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
Seluruh kelas dibatasi oleh Event ID dari sesi.
Tidak ada penghapusan permanen.
</p>
<p class="good">
Tabel master_kelas dan hasil pertandingan PORPROV 2026
tidak diubah oleh modul ini.
</p>
<p class="warn">
Belum terhubung dengan pendaftaran peserta, Drawing,
Jadwal, atau Penilaian. Jangan digunakan untuk pertandingan resmi.
</p>
</section>
</div>

<script>
document.getElementById('searchKelas')?.addEventListener(
 'input',
 function () {
  const q = this.value.toLowerCase();
  document.querySelectorAll('.kelas-row').forEach(
   function (r) {
    r.style.display =
     r.textContent.toLowerCase().includes(q) ? '' : 'none';
   }
  );
 }
);
</script>
</body>
</html>
