<?php
/**
 * MassKenshi V5.02B - B5.2B
 * Audit Integritas Pendaftaran Multi-Event.
 * READ ONLY - tidak melakukan perubahan database.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/config.php';

header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store');

function b52b_h($value): string {
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

$verified = $_SESSION['mk501_verified_v4'] ?? null;

$authorized =
    !empty($_SESSION['admin_logged_in']) &&
    is_array($verified) &&
    !empty($verified['id']) &&
    !empty($verified['username']) &&
    isset($verified['expires']) &&
    is_numeric($verified['expires']) &&
    (int)$verified['expires'] > time();

if (!$authorized) {
    http_response_code(403);
    exit(
        'Akses ditolak. Login dan verifikasi ulang ' .
        'sebagai Super Admin melalui manajemen_event.php.'
    );
}

if (!isset($pdo) || !($pdo instanceof PDO)) {
    http_response_code(500);
    exit('Koneksi database PDO tidak tersedia.');
}

$pdo->setAttribute(
    PDO::ATTR_ERRMODE,
    PDO::ERRMODE_EXCEPTION
);

$checks = [];
$errors = [];
$summary = [];
$foreignKeys = [];
$dbName = '';

function b52b_check(
    string $name,
    int $count,
    string $description
): array {
    return [
        'name' => $name,
        'count' => $count,
        'description' => $description,
        'status' => $count === 0 ? 'LULUS' : 'PERLU TELAAH'
    ];
}

try {
    $dbName = (string)$pdo->query(
        'SELECT DATABASE()'
    )->fetchColumn();

    $tables = [
        'mk_events',
        'mk_event_kelas',
        'mk_event_kontingen',
        'mk_event_atlet',
        'mk_event_pendaftaran',
        'mk_event_pendaftaran_anggota'
    ];

    $tableStmt = $pdo->prepare(
        'SELECT COUNT(*)
         FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = ?'
    );

    foreach ($tables as $tableName) {
        $tableStmt->execute([$tableName]);

        if ((int)$tableStmt->fetchColumn() !== 1) {
            $errors[] = 'Tabel tidak tersedia: ' . $tableName;
        }
    }

    if (!$errors) {
        // Semua query berikut hanya SELECT.
        $queries = [
            'Jumlah event' =>
                'SELECT COUNT(*) FROM mk_events',

            'Entri pendaftaran' =>
                'SELECT COUNT(*) FROM mk_event_pendaftaran',

            'Anggota pendaftaran' =>
                'SELECT COUNT(*)
                 FROM mk_event_pendaftaran_anggota'
        ];

        foreach ($queries as $name => $sql) {
            $summary[$name] = (int)$pdo
                ->query($sql)
                ->fetchColumn();
        }

        $auditQueries = [
            [
                'Event pendaftaran tidak tersedia',
                'SELECT COUNT(*)
                 FROM mk_event_pendaftaran p
                 LEFT JOIN mk_events e
                    ON e.id = p.event_id
                 WHERE e.id IS NULL',
                'Setiap pendaftaran harus mempunyai event valid.'
            ],
            [
                'Kelas berasal dari event lain',
                'SELECT COUNT(*)
                 FROM mk_event_pendaftaran p
                 LEFT JOIN mk_event_kelas k
                    ON k.id = p.kelas_id
                 WHERE k.id IS NULL
                    OR k.event_id <> p.event_id',
                'Kelas wajib berasal dari event pendaftaran.'
            ],
            [
                'Kontingen berasal dari event lain',
                'SELECT COUNT(*)
                 FROM mk_event_pendaftaran p
                 LEFT JOIN mk_event_kontingen k
                    ON k.id = p.kontingen_id
                 WHERE k.id IS NULL
                    OR k.event_id <> p.event_id',
                'Kontingen wajib berasal dari event pendaftaran.'
            ],
            [
                'Anggota tanpa pendaftaran valid',
                'SELECT COUNT(*)
                 FROM mk_event_pendaftaran_anggota a
                 LEFT JOIN mk_event_pendaftaran p
                    ON p.id = a.pendaftaran_id
                 WHERE p.id IS NULL',
                'Setiap anggota harus memiliki entri pendaftaran.'
            ],
            [
                'Atlet berasal dari event atau kontingen lain',
                'SELECT COUNT(*)
                 FROM mk_event_pendaftaran_anggota a
                 JOIN mk_event_pendaftaran p
                    ON p.id = a.pendaftaran_id
                 LEFT JOIN mk_event_atlet t
                    ON t.id = a.atlet_id
                 WHERE t.id IS NULL
                    OR t.event_id <> p.event_id
                    OR t.kontingen_id <> p.kontingen_id',
                'Atlet harus satu event dan satu kontingen.'
            ],
            [
                'Atlet tercatat lebih dari sekali dalam satu kelas',
                'SELECT COUNT(*)
                 FROM (
                    SELECT
                        p.event_id,
                        p.kelas_id,
                        a.atlet_id
                    FROM mk_event_pendaftaran p
                    JOIN mk_event_pendaftaran_anggota a
                        ON a.pendaftaran_id = p.id
                    WHERE p.is_active = 1
                    GROUP BY
                        p.event_id,
                        p.kelas_id,
                        a.atlet_id
                    HAVING COUNT(DISTINCT p.id) > 1
                 ) AS duplikat',
                'Potensi pendaftaran ganda perlu ditinjau.'
            ],
            [
                'Nomor peserta duplikat dalam event',
                "SELECT COUNT(*)
                 FROM (
                    SELECT event_id, nomor_peserta
                    FROM mk_event_pendaftaran
                    WHERE nomor_peserta IS NOT NULL
                      AND nomor_peserta <> ''
                      AND is_active = 1
                    GROUP BY event_id, nomor_peserta
                    HAVING COUNT(*) > 1
                 ) AS duplikat",
                'Nomor peserta aktif seharusnya unik per event.'
            ]
        ];

        foreach ($auditQueries as $item) {
            try {
                $count = (int)$pdo
                    ->query($item[1])
                    ->fetchColumn();

                $checks[] = b52b_check(
                    $item[0],
                    $count,
                    $item[2]
                );
            } catch (Throwable $e) {
                $errors[] =
                    'Gagal memeriksa ' . $item[0] .
                    ': ' . $e->getMessage();
            }
        }

        // Pemeriksaan metadata foreign key.
        $fkStmt = $pdo->query(
            "SELECT
                TABLE_NAME,
                CONSTRAINT_NAME,
                COLUMN_NAME,
                REFERENCED_TABLE_NAME,
                REFERENCED_COLUMN_NAME
             FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME IN (
                   'mk_event_pendaftaran',
                   'mk_event_pendaftaran_anggota'
               )
               AND REFERENCED_TABLE_NAME IS NOT NULL
             ORDER BY TABLE_NAME, CONSTRAINT_NAME,
                      ORDINAL_POSITION"
        );

        $foreignKeys = $fkStmt->fetchAll(
            PDO::FETCH_ASSOC
        );
    }
} catch (Throwable $e) {
    $errors[] = $e->getMessage();
}

$warningCount = 0;

foreach ($checks as $check) {
    if ($check['count'] > 0) {
        $warningCount++;
    }
}

$compositeProtectionVerified = false;

// Tahap ini hanya menginventarisasi FK.
// Belum menyatakan proteksi gabungan event sudah lengkap.
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport"
      content="width=device-width, initial-scale=1">
<title>MassKenshi - Audit B5.2B</title>
<style>
* {box-sizing:border-box}
body {
    margin:0;
    padding:30px 15px;
    background:#090f1d;
    color:#ecf3ff;
    font-family:Arial,sans-serif;
}
main {max-width:1100px;margin:auto}
.card {
    background:#18243a;
    border:1px solid #35455e;
    border-radius:15px;
    padding:22px;
    margin:17px 0;
}
h1 {font-size:30px;margin-bottom:8px}
h2 {font-size:21px}
.sub {color:#acc4e9}
.green {color:#35e4a3}
.yellow {color:#ffd06b}
.red {color:#ff8585}
table {
    width:100%;
    border-collapse:collapse;
    font-size:14px;
}
th,td {
    padding:12px;
    border-bottom:1px solid #34435a;
    text-align:left;
    vertical-align:top;
}
th {color:#b8d0f0}
.stats {
    display:grid;
    grid-template-columns:repeat(3,1fr);
    gap:12px;
}
.stat {
    padding:16px;
    border:1px solid #35455e;
    border-radius:12px;
    background:#121d30;
}
.stat strong {
    display:block;
    font-size:25px;
    margin-top:9px;
}
a {color:#3adcca}
code {color:#9ee9d8}
@media(max-width:650px) {
    .stats {grid-template-columns:1fr}
    .card {overflow-x:auto}
}
@media print {
    body {background:white;color:black}
    .card,.stat {
        background:white;
        color:black;
        border-color:#aaa;
    }
    th,td {color:black}
    .no-print {display:none}
}
</style>
</head>
<body>
<main>
    <h1>Audit Integritas Pendaftaran</h1>
    <p class="sub">
        MassKenshi V5.02B — B5.2B · READ ONLY
    </p>

    <section class="card">
        <h2>Database Pemeriksaan</h2>
        <p>
            Database:
            <strong><?= b52b_h($dbName) ?></strong>
        </p>
        <p class="yellow">
            Audit tidak mengubah database dan
            tidak mengaktifkan Drawing.
        </p>
    </section>

    <?php if ($errors): ?>
        <section class="card">
            <h2 class="red">Kesalahan Pemeriksaan</h2>

            <?php foreach ($errors as $error): ?>
                <p class="red">
                    <?= b52b_h($error) ?>
                </p>
            <?php endforeach; ?>
        </section>
    <?php endif; ?>

    <section class="stats">
        <?php foreach ($summary as $name => $count): ?>
            <div class="stat">
                <span><?= b52b_h($name) ?></span>
                <strong><?= number_format($count, 0, ',', '.') ?></strong>
            </div>
        <?php endforeach; ?>
    </section>

    <section class="card">
        <h2>Hasil Pemeriksaan Relasi</h2>

        <table>
            <thead>
                <tr>
                    <th>Pemeriksaan</th>
                    <th>Temuan</th>
                    <th>Status</th>
                    <th>Keterangan</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($checks as $check): ?>
                <tr>
                    <td><?= b52b_h($check['name']) ?></td>
                    <td><?= (int)$check['count'] ?></td>
                    <td class="<?=
                        $check['count'] === 0
                            ? 'green'
                            : 'yellow'
                    ?>">
                        <?= b52b_h($check['status']) ?>
                    </td>
                    <td>
                        <?= b52b_h($check['description']) ?>
                    </td>
                </tr>
            <?php endforeach; ?>

            <?php if (!$checks): ?>
                <tr>
                    <td colspan="4">
                        Pemeriksaan belum dapat dijalankan.
                    </td>
                </tr>
            <?php endif; ?>
            </tbody>
        </table>
    </section>

    <section class="card">
        <h2>Inventaris Foreign Key</h2>
        <p class="sub">
            Menampilkan constraint yang terdeteksi.
            Daftar ini bukan bukti bahwa isolasi
            antar-event sudah sempurna.
        </p>

        <table>
            <thead>
                <tr>
                    <th>Tabel</th>
                    <th>Constraint</th>
                    <th>Kolom</th>
                    <th>Referensi</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($foreignKeys as $fk): ?>
                <tr>
                    <td><?= b52b_h($fk['TABLE_NAME']) ?></td>
                    <td><?= b52b_h($fk['CONSTRAINT_NAME']) ?></td>
                    <td><?= b52b_h($fk['COLUMN_NAME']) ?></td>
                    <td>
                        <?= b52b_h(
                            $fk['REFERENCED_TABLE_NAME']
                        ) ?>.
                        <?= b52b_h(
                            $fk['REFERENCED_COLUMN_NAME']
                        ) ?>
                    </td>
                </tr>
            <?php endforeach; ?>

            <?php if (!$foreignKeys): ?>
                <tr>
                    <td colspan="4">
                        Tidak ada foreign key yang terdeteksi.
                    </td>
                </tr>
            <?php endif; ?>
            </tbody>
        </table>
    </section>

    <section class="card">
        <h2>Kesimpulan</h2>

        <?php if (!$errors && $warningCount === 0 && $checks): ?>
            <p class="green">
                Tidak ditemukan pelanggaran pada
                data yang diperiksa.
            </p>
        <?php else: ?>
            <p class="yellow">
                Masih ada pemeriksaan yang perlu ditelaah
                atau belum dapat diselesaikan.
            </p>
        <?php endif; ?>

        <p class="yellow">
            Pendaftaran belum boleh diaktifkan.
            Pemeriksaan data yang lulus tidak otomatis
            membuktikan constraint database sudah aman
            terhadap relasi lintas-event.
        </p>

        <p>
            Berikutnya: B5.2C —
            penguatan foreign key gabungan
            dan pengujian isolasi event.
        </p>

        <p class="no-print">
            <a href="manajemen_event.php">
                ← Manajemen Kejuaraan
            </a>
        </p>
    </section>
</main>
</body>
</html>
