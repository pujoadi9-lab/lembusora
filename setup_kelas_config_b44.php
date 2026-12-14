<?php
/*
 * MASSKENSHI V5.02B - B4.4B.1
 * INSTALLER KONFIGURASI TEKNIS KELAS
 *
 * Tidak mengubah mk_event_kelas.
 * Tidak mengubah master_kelas lama.
 * Tidak mengubah hasil PORPROV 2026.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/config.php';

header('Cache-Control: no-store');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');

function b44b_h($value) {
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

/* VERIFIKASI SUPER ADMIN */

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

    $role = trim(
        (string)($profile['role'] ?? '')
    );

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

    $ticket =
        $_SESSION['mk501_verified_v4'] ?? [];

    $verified = $allowed
        && is_array($ticket)
        && (int)($ticket['id'] ?? 0)
            === (int)$accountId
        && hash_equals(
            $username,
            (string)($ticket['username'] ?? '')
        )
        && (int)($ticket['expires'] ?? 0)
            > time();

    if (!$verified) {
        http_response_code(403);
        exit(
            'Verifikasi Super Admin diperlukan. ' .
            '<a href="manajemen_event.php">' .
            'Manajemen Kejuaraan</a>'
        );
    }

} catch (Throwable $e) {
    error_log('[MK B4.4B] Auth check failed');
    http_response_code(503);
    exit('Pemeriksaan akses gagal.');
}

if (empty($_SESSION['b44b_csrf'])) {
    $_SESSION['b44b_csrf'] =
        bin2hex(random_bytes(32));
}

$csrf = $_SESSION['b44b_csrf'];
$error = '';
$message = '';
$installed = false;
$schemaOk = false;
$parentReady = false;

function b44b_columns(PDO $db, string $table) {
    $q = $db->prepare("
        SELECT LOWER(column_name)
        FROM information_schema.columns
        WHERE table_schema = DATABASE()
          AND table_name = ?
    ");
    $q->execute([$table]);

    return $q->fetchAll(PDO::FETCH_COLUMN);
}

function b44b_check(PDO $db): array {
    $cols = b44b_columns(
        $db,
        'mk_event_kelas_config'
    );

    if (!$cols) {
        return [false, false];
    }

    $required = [
        'id', 'kelas_id', 'bentuk_embu',
        'jumlah_peserta', 'usia_min',
        'usia_max', 'berat_min',
        'berat_max', 'format_bagan',
        'durasi_detik', 'metode_penilaian',
        'catatan', 'created_at', 'updated_at'
    ];

    return [
        true,
        count(array_diff($required, $cols)) === 0
    ];
}

try {
    $parentCols = b44b_columns(
        $pdo,
        'mk_event_kelas'
    );

    $parentReady = count(array_diff(
        ['id', 'event_id', 'jenis'],
        $parentCols
    )) === 0;

    [$installed, $schemaOk] = b44b_check($pdo);

    if (
        ($_SERVER['REQUEST_METHOD'] ?? 'GET')
        === 'POST'
    ) {
        $token = (string)(
            $_POST['csrf'] ?? ''
        );

        if (
            $token === ''
            || !hash_equals($csrf, $token)
        ) {
            throw new RuntimeException(
                'Token keamanan tidak valid.'
            );
        }

        if (
            ($_POST['action'] ?? '') !== 'install'
        ) {
            throw new RuntimeException(
                'Aksi tidak dikenal.'
            );
        }

        if (!$parentReady) {
            throw new RuntimeException(
                'Tabel kelas utama belum siap.'
            );
        }

        if ($installed) {
            $message =
                'Tabel sudah tersedia. ' .
                'Tidak dibuat ulang.';
        } else {
            $pdo->exec("
                CREATE TABLE mk_event_kelas_config (
                    id BIGINT UNSIGNED
                        NOT NULL AUTO_INCREMENT,

                    kelas_id BIGINT UNSIGNED
                        NOT NULL,

                    bentuk_embu VARCHAR(50)
                        DEFAULT NULL,

                    jumlah_peserta SMALLINT UNSIGNED
                        DEFAULT NULL,

                    usia_min SMALLINT UNSIGNED
                        DEFAULT NULL,

                    usia_max SMALLINT UNSIGNED
                        DEFAULT NULL,

                    berat_min DECIMAL(7,2)
                        DEFAULT NULL,

                    berat_max DECIMAL(7,2)
                        DEFAULT NULL,

                    format_bagan VARCHAR(100)
                        DEFAULT NULL,

                    durasi_detik INT UNSIGNED
                        DEFAULT NULL,

                    metode_penilaian VARCHAR(100)
                        DEFAULT NULL,

                    catatan TEXT DEFAULT NULL,

                    created_at TIMESTAMP
                        NOT NULL
                        DEFAULT CURRENT_TIMESTAMP,

                    updated_at TIMESTAMP
                        NOT NULL
                        DEFAULT CURRENT_TIMESTAMP
                        ON UPDATE CURRENT_TIMESTAMP,

                    PRIMARY KEY (id),

                    UNIQUE KEY uq_mke_config_kelas
                        (kelas_id),

                    CONSTRAINT fk_mke_config_kelas
                        FOREIGN KEY (kelas_id)
                        REFERENCES mk_event_kelas(id)
                        ON UPDATE RESTRICT
                        ON DELETE RESTRICT

                ) ENGINE=InnoDB
                  DEFAULT CHARSET=utf8mb4
                  COLLATE=utf8mb4_unicode_ci
            ");

            $message =
                'Tabel konfigurasi kelas berhasil dibuat.';
        }

        [$installed, $schemaOk] =
            b44b_check($pdo);
    }

} catch (Throwable $e) {
    error_log(
        '[MK B4.4B] ' .
        get_class($e) . ': ' .
        $e->getMessage()
    );

    $error =
        'Pemeriksaan atau instalasi gagal. ' .
        'Periksa error log PHP.';
}

$database = '';

try {
    $database = (string)$pdo
        ->query('SELECT DATABASE()')
        ->fetchColumn();
} catch (Throwable $e) {
    $error = 'Identitas database gagal dibaca.';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport"
      content="width=device-width, initial-scale=1">
<title>MassKenshi B4.4B</title>

<style>
* { box-sizing:border-box; }

body {
    margin:0;
    padding:22px;
    background:#0b1220;
    color:#e2e8f0;
    font-family:Arial,sans-serif;
}

.card {
    max-width:750px;
    margin:40px auto;
    padding:26px;
    background:#172338;
    border:1px solid #334155;
    border-radius:13px;
}

.info {
    padding:15px;
    background:#0f172a;
    border:1px solid #475569;
    border-radius:8px;
    margin:18px 0;
}

h1 { margin-top:0; }

p { line-height:1.7; }

.good { color:#34d399; }
.warn { color:#fbbf24; }
.bad { color:#fca5a5; }

.muted {
    color:#94a3b8;
    font-size:13px;
}

button {
    background:#0d9488;
    border:0;
    border-radius:8px;
    padding:13px 18px;
    color:white;
    font-weight:bold;
    cursor:pointer;
}

a { color:#5eead4; }

hr {
    border:0;
    border-top:1px solid #334155;
    margin:24px 0;
}
</style>
</head>

<body>
<div class="card">

<h1>MassKenshi V5.02B — B4.4B</h1>

<p>Fondasi Konfigurasi Teknis Kelas</p>

<div class="info">
    <p>
        <b>Akses:</b>
        Super Admin Terverifikasi
    </p>

    <p>
        <b>Database:</b>
        <?= b44b_h($database) ?>
    </p>

    <p>
        <b>Tabel Utama:</b>
        <?= $parentReady
            ? 'mk_event_kelas tersedia'
            : 'mk_event_kelas belum siap' ?>
    </p>

    <p class="muted">
        Installer tidak mengubah
        konfigurasi pertandingan lama.
    </p>
</div>

<?php if ($message): ?>
<p class="good">
    <?= b44b_h($message) ?>
</p>
<?php endif; ?>

<?php if ($error): ?>
<p class="bad">
    <?= b44b_h($error) ?>
</p>
<?php endif; ?>

<?php if ($installed && $schemaOk): ?>

<h2 class="good">
    TABEL KONFIGURASI TERSEDIA
</h2>

<p>
    Struktur dasar konfigurasi kelas
    berhasil diperiksa.
</p>

<p>
    Belum ada konfigurasi otomatis
    yang diterapkan pada pertandingan.
</p>

<?php elseif ($installed): ?>

<h2 class="bad">
    STRUKTUR PERLU PEMERIKSAAN
</h2>

<p>
    Tabel ditemukan tetapi kolom wajib
    belum lengkap.
</p>

<?php elseif ($parentReady && !$error): ?>

<h2 class="warn">
    MENUNGGU INSTALASI
</h2>

<p>
    Installer akan membuat satu tabel baru:
    <b>mk_event_kelas_config</b>.
</p>

<form method="post"
 onsubmit="return confirm('Pastikan backup database tersedia. Instal tabel konfigurasi kelas?');">

<input type="hidden"
       name="csrf"
       value="<?= b44b_h($csrf) ?>">

<input type="hidden"
       name="action"
       value="install">

<button type="submit">
    Instal Konfigurasi Kelas
</button>
</form>

<?else: ?>

<p class="warn">
    Instalasi belum dapat dilakukan.
</p>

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
