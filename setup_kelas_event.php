<?php
/*
 * MASSKENSHI V5.02B - B4.2
 * INSTALLER TABEL KELAS MULTI-EVENT
 *
 * Super Admin terverifikasi.
 * Tidak mengubah tabel master_kelas lama.
 * Tidak memindahkan data PORPROV 2026.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/config.php';

header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');

function b42_h($value) {
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

if (!isset($pdo) || !($pdo instanceof PDO)) {
    http_response_code(503);
    exit('Koneksi database tidak tersedia.');
}

/*
 * OTORISASI SUPER ADMIN
 */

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
    $q = $pdo->prepare(
        'SELECT id FROM admin
         WHERE username = ? LIMIT 1'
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

    $allowed = $accountId !== false
        && $profile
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
            'Buka Manajemen Kejuaraan</a>'
        );
    }

} catch (Throwable $e) {
    error_log('[MK B4.2] Authorization failure');
    http_response_code(503);
    exit('Pemeriksaan hak akses gagal.');
}

if (empty($_SESSION['b42_csrf'])) {
    $_SESSION['b42_csrf'] = bin2hex(random_bytes(32));
}

$csrf = $_SESSION['b42_csrf'];
$installed = false;
$schemaReady = false;
$message = '';
$error = '';

function b42_check(PDO $db): array {
    $q = $db->prepare("
        SELECT LOWER(column_name)
        FROM information_schema.columns
        WHERE table_schema = DATABASE()
          AND table_name = ?
    ");

    $q->execute(['mk_event_kelas']);
    $columns = $q->fetchAll(PDO::FETCH_COLUMN);

    if (!$columns) {
        return [false, false];
    }

    $required = [
        'id',
        'event_id',
        'kode_kelas',
        'nama_kelas',
        'jenis',
        'kategori',
        'kelompok',
        'jenis_kelamin',
        'sistem_pertandingan',
        'status',
        'is_active',
        'created_at',
        'updated_at'
    ];

    $ready =
        count(array_diff($required, $columns)) === 0;

    return [true, $ready];
}

try {
    [$installed, $schemaReady] = b42_check($pdo);

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {

        $token = (string)($_POST['csrf'] ?? '');

        if (
            $token === ''
            || !hash_equals($csrf, $token)
        ) {
            throw new RuntimeException(
                'Token keamanan tidak valid.'
            );
        }

        if (($_POST['action'] ?? '') !== 'install') {
            throw new RuntimeException(
                'Aksi tidak dikenal.'
            );
        }

        if ($installed) {
            $message =
                'Tabel sudah tersedia. Tidak dibuat ulang.';

        } else {
            $pdo->exec("
                CREATE TABLE mk_event_kelas (
                    id BIGINT UNSIGNED
                        NOT NULL AUTO_INCREMENT,

                    event_id BIGINT UNSIGNED NOT NULL,

                    kode_kelas VARCHAR(50) NOT NULL,

                    nama_kelas VARCHAR(200) NOT NULL,

                    jenis ENUM(
                        'embu',
                        'randori',
                        'festival'
                    ) NOT NULL,

                    kategori VARCHAR(100) DEFAULT NULL,

                    kelompok VARCHAR(100) DEFAULT NULL,

                    jenis_kelamin VARCHAR(30) DEFAULT NULL,

                    sistem_pertandingan
                        VARCHAR(100) DEFAULT NULL,

                    status ENUM(
                        'draft',
                        'dibuka',
                        'ditutup'
                    ) NOT NULL DEFAULT 'draft',

                    is_active TINYINT(1)
                        NOT NULL DEFAULT 1,

                    created_at TIMESTAMP
                        NOT NULL
                        DEFAULT CURRENT_TIMESTAMP,

                    updated_at TIMESTAMP
                        NOT NULL
                        DEFAULT CURRENT_TIMESTAMP
                        ON UPDATE CURRENT_TIMESTAMP,

                    PRIMARY KEY (id),

                    UNIQUE KEY uq_mke_kelas_code
                        (event_id, kode_kelas),

                    KEY idx_mke_kelas_event
                        (event_id),

                    KEY idx_mke_kelas_jenis
                        (event_id, jenis),

                    CONSTRAINT fk_mke_kelas_event
                        FOREIGN KEY (event_id)
                        REFERENCES mk_events(id)
                        ON UPDATE RESTRICT
                        ON DELETE RESTRICT

                ) ENGINE=InnoDB
                  DEFAULT CHARSET=utf8mb4
                  COLLATE=utf8mb4_unicode_ci
            ");

            $message =
                'Tabel mk_event_kelas berhasil dibuat.';
        }

        [$installed, $schemaReady] = b42_check($pdo);
    }

} catch (Throwable $e) {
    error_log(
        '[MassKenshi B4.2] ' .
        get_class($e) . ': ' . $e->getMessage()
    );

    $error =
        'Pemeriksaan atau instalasi gagal. ' .
        'Periksa error log PHP.';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport"
      content="width=device-width, initial-scale=1">

<title>MassKenshi B4.2</title>

<style>
* { box-sizing: border-box; }

body {
    background: #0b1220;
    color: #e2e8f0;
    font-family: Arial, sans-serif;
    margin: 0;
    padding: 25px;
}

.card {
    max-width: 760px;
    margin: 45px auto;
    padding: 28px;
    background: #172338;
    border: 1px solid #334155;
    border-radius: 14px;
}

h1 { margin-top: 0; }

p { line-height: 1.7; }

.box {
    padding: 15px;
    background: #0f172a;
    border: 1px solid #475569;
    border-radius: 9px;
    margin: 20px 0;
}

.good { color: #34d399; }
.warn { color: #fbbf24; }
.bad { color: #fca5a5; }

.muted {
    color: #94a3b8;
    font-size: 13px;
}

button {
    background: #0d9488;
    color: white;
    border: 0;
    border-radius: 8px;
    padding: 13px 18px;
    font-weight: bold;
    cursor: pointer;
}

a { color: #5eead4; }

hr {
    border: 0;
    border-top: 1px solid #334155;
    margin: 24px 0;
}

@media(max-width:600px) {
    body { padding: 12px; }
    .card { padding: 18px; }
}
</style>
</head>

<body>

<div class="card">

<h1>MassKenshi V5.02B — B4.2</h1>

<p>Setup Struktur Kelas Pertandingan Multi-Event</p>

<div class="box">
    <p><b>Akses:</b> Super Admin Terverifikasi</p>
    <p><b>Database:</b>
        <?= b42_h(
            (string)$pdo->query(
                'SELECT DATABASE()'
            )->fetchColumn()
        ) ?>
    </p>
    <p class="muted">
        Instalasi hanya membuat tabel kelas
        multi-event yang terpisah dari tabel
        kelas pertandingan historis.
    </p>
</div>

<?php if ($message): ?>

<p class="good">
    <?= b42_h($message) ?>
</p>

<?php endif; ?>

<?php if ($error): ?>

<p class="bad">
    <?= b42_h($error) ?>
</p>

<?php endif; ?>

<?php if ($installed && $schemaReady): ?>

<h2 class="good">
    TABEL KELAS EVENT TERSEDIA
</h2>

<p>
    Struktur kolom dasar kelas multi-event
    sudah tersedia.
</p>

<p>
    Tidak ada kelas pertandingan lama
    yang dipindahkan.
</p>

<?php elseif ($installed): ?>

<h2 class="bad">
    STRUKTUR MEMERLUKAN PEMERIKSAAN
</h2>

<p>
    Tabel mk_event_kelas sudah ada,
    tetapi sebagian kolom wajib
    belum sesuai rancangan.
</p>

<p>
    Installer tidak akan mengubah
    tabel tersebut secara otomatis.
</p>

<?php else: ?>

<h2 class="warn">MENUNGGU INSTALASI</h2>

<p>
    Installer akan membuat satu tabel:
    <b>mk_event_kelas</b>.
</p>

<p>
    Tabel master_kelas, drawing,
    jadwal, penilaian, dan hasil
    PORPROV 2026 tidak diubah.
</p>

<form method="post"
      onsubmit="return confirm('Pastikan backup database tersedia. Buat tabel kelas multi-event?');">

    <input type="hidden"
           name="csrf"
           value="<?= b42_h($csrf) ?>">

    <input type="hidden"
           name="action"
           value="install">

    <button type="submit">
        Instal Tabel Kelas Event
    </button>

</form>

<?php endif; ?>

<hr>

<p>
<a href="manajemen_event.php">
    Kembali ke Manajemen Kejuaraan
</a>
</p>

</div>

</body>
</html>
