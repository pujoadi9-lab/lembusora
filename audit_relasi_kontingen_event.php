<?php
/*
 * MASSKENSHI V5.02B - B2.4
 * AUDIT RELASI KONTINGEN - ATLET
 *
 * READ ONLY
 * Tidak melakukan CREATE, ALTER, UPDATE,
 * INSERT, maupun DELETE.
 */

require_once __DIR__ . '/auth_event.php';

function b24_h($value) {
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

function b24_columns(PDO $pdo, string $table): array {
    $st = $pdo->prepare("
        SELECT column_name
        FROM information_schema.columns
        WHERE table_schema = DATABASE()
          AND table_name = ?
    ");
    $st->execute([$table]);

    return array_map(
        'strtolower',
        $st->fetchAll(PDO::FETCH_COLUMN)
    );
}

function b24_has(array $columns, array $required): bool {
    return count(array_diff($required, $columns)) === 0;
}

$eventId = (int)$mkEventId;
$eventName = (string)$mkEventUser['event_name'];

$checks = [];
$stats = [
    'kontingen' => 0,
    'aktif' => 0,
    'duplikat' => 0,
    'atlet' => 0,
    'orphan' => 0,
    'beda_event' => 0
];

function b24_add(
    array &$checks,
    string $name,
    string $status,
    string $description
): void {
    $checks[] = [
        'name' => $name,
        'status' => $status,
        'description' => $description
    ];
}

try {
    $kontingenColumns = b24_columns(
        $pdo,
        'mk_event_kontingen'
    );

    $kontingenReady = b24_has(
        $kontingenColumns,
        ['id', 'event_id', 'nama_kontingen', 'is_active']
    );

    if (!$kontingenReady) {
        b24_add(
            $checks,
            'Struktur Kontingen',
            'GAGAL',
            'Kolom wajib kontingen belum lengkap.'
        );
    } else {
        b24_add(
            $checks,
            'Struktur Kontingen',
            'LULUS',
            'Kolom wajib kontingen tersedia.'
        );

        $st = $pdo->prepare("
            SELECT
                COUNT(*) AS total,
                COALESCE(
                    SUM(CASE WHEN is_active = 1
                        THEN 1 ELSE 0 END), 0
                ) AS aktif
            FROM mk_event_kontingen
            WHERE event_id = ?
        ");

        $st->execute([$eventId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);

        $stats['kontingen'] = (int)$row['total'];
        $stats['aktif'] = (int)$row['aktif'];

        $st = $pdo->prepare("
            SELECT COUNT(*)
            FROM (
                SELECT nama_kontingen
                FROM mk_event_kontingen
                WHERE event_id = ?
                GROUP BY nama_kontingen
                HAVING COUNT(*) > 1
            ) AS duplicate_names
        ");

        $st->execute([$eventId]);

        $stats['duplikat'] = (int)$st->fetchColumn();

        b24_add(
            $checks,
            'Duplikasi Kontingen',
            $stats['duplikat'] === 0 ? 'LULUS' : 'GAGAL',
            $stats['duplikat'] === 0
                ? 'Tidak ditemukan duplikasi nama.'
                : 'Ditemukan nama kontingen ganda.'
        );

        b24_add(
            $checks,
            'Isolasi Kontingen',
            'LULUS',
            'Pemeriksaan dibatasi ke Event ID ' .
            $eventId . '.'
        );
    }

    /*
     * Tabel atlet khusus event belum dibuat
     * pada B2.1 - B2.3.
     */
    $atletColumns = b24_columns(
        $pdo,
        'mk_event_atlet'
    );

    if (!$atletColumns) {
        b24_add(
            $checks,
            'Tabel Atlet Event',
            'BELUM TERSEDIA',
            'Tabel atlet event akan dibuat pada tahap B3.'
        );

    } elseif (!b24_has(
        $atletColumns,
        ['id', 'event_id', 'kontingen_id']
    )) {
        b24_add(
            $checks,
            'Struktur Atlet Event',
            'GAGAL',
            'Kolom relasi atlet belum lengkap.'
        );

    } elseif (!$kontingenReady) {
        b24_add(
            $checks,
            'Relasi Atlet',
            'BELUM DIPERIKSA',
            'Tabel kontingen belum siap.'
        );

    } else {
        $st = $pdo->prepare("
            SELECT
                COUNT(*) AS total,
                COALESCE(SUM(
                    CASE WHEN k.id IS NULL
                    THEN 1 ELSE 0 END
                ), 0) AS orphan_count,
                COALESCE(SUM(
                    CASE
                    WHEN k.id IS NOT NULL
                     AND k.event_id <> a.event_id
                    THEN 1 ELSE 0
                    END
                ), 0) AS mismatch_count
            FROM mk_event_atlet a
            LEFT JOIN mk_event_kontingen k
                ON k.id = a.kontingen_id
            WHERE a.event_id = ?
        ");

        $st->execute([$eventId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);

        $stats['atlet'] = (int)$row['total'];
        $stats['orphan'] = (int)$row['orphan_count'];
        $stats['beda_event'] =
            (int)$row['mismatch_count'];

        b24_add(
            $checks,
            'Relasi Atlet - Kontingen',
            ($stats['orphan'] === 0 &&
             $stats['beda_event'] === 0)
                ? 'LULUS' : 'GAGAL',
            'Relasi hilang: ' . $stats['orphan'] .
            '. Beda event: ' . $stats['beda_event'] . '.'
        );
    }

} catch (Throwable $e) {
    error_log(
        '[MassKenshi B2.4] ' . get_class($e)
    );

    b24_add(
        $checks,
        'Pemeriksaan Database',
        'GAGAL DIPERIKSA',
        'Terjadi kesalahan pemeriksaan. Lihat log PHP.'
    );
}

?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport"
      content="width=device-width, initial-scale=1">

<title>Audit Kontingen Atlet - MassKenshi</title>

<style>
* { box-sizing: border-box; }
body {
    margin: 0;
    padding: 25px;
    background: #0b1220;
    color: #e2e8f0;
    font-family: Arial, sans-serif;
}
.container {
    max-width: 1000px;
    margin: auto;
}
.card {
    background: #172338;
    border: 1px solid #334155;
    border-radius: 12px;
    padding: 22px;
    margin: 16px 0;
}
h1 { margin-bottom: 5px; }
a { color: #5eead4; }
.muted {
    color: #94a3b8;
    font-size: 13px;
    line-height: 1.6;
}
.grid {
    display: grid;
    grid-template-columns:
        repeat(auto-fit, minmax(150px, 1fr));
    gap: 13px;
}
.number {
    font-size: 27px;
    font-weight: bold;
    margin-top: 8px;
}
table {
    width: 100%;
    border-collapse: collapse;
}
th, td {
    padding: 13px;
    text-align: left;
    border-bottom: 1px solid #334155;
    font-size: 13px;
}
th {
    background: #101a2b;
    color: #94a3b8;
}
.good { color: #34d399; }
.warn { color: #fbbf24; }
.bad { color: #fca5a5; }
.scroll { overflow-x: auto; }
@media(max-width:600px) {
    body { padding: 12px; }
    .card { padding: 14px; }
}
</style>
</head>

<body>
<div class="container">

<p>
<a href="kontingen_event.php">
    ← Kembali ke Manajemen Kontingen
</a>
</p>

<h1>Audit Relasi Kontingen–Atlet</h1>

<p class="muted">
    MassKenshi V5.02B — B2.4
    <br>
    Pemeriksaan integritas data multi-kejuaraan
</p>

<section class="card">
    <h2><?= b24_h($eventName) ?></h2>

    <p>
        Event ID: <b><?= $eventId ?></b>
    </p>

    <p class="muted">
        Mode pemeriksaan: READ ONLY
    </p>
</section>

<div class="grid">

<?php
$cards = [
    'Total Kontingen' => $stats['kontingen'],
    'Kontingen Aktif' => $stats['aktif'],
    'Nama Duplikat' => $stats['duplikat'],
    'Atlet Event' => $stats['atlet'],
    'Relasi Hilang' => $stats['orphan'],
    'Beda Event' => $stats['beda_event']
];

foreach ($cards as $name => $value):
?>
<section class="card">
    <div class="muted"><?= b24_h($name) ?></div>
    <div class="number"><?= (int)$value ?></div>
</section>
<?php endforeach; ?>

</div>

<section class="card">

<h2>Hasil Pemeriksaan</h2>

<div class="scroll">
<table>
<thead>
<tr>
    <th>Pemeriksaan</th>
    <th>Status</th>
    <th>Keterangan</th>
</tr>
</thead>
<tbody>

<?php foreach ($checks as $check): ?>

<?php
$status = $check['status'];
$color = $status === 'LULUS'
    ? 'good'
    : ($status === 'BELUM TERSEDIA' ||
       $status === 'BELUM DIPERIKSA'
        ? 'warn' : 'bad');
?>

<tr>
    <td><?= b24_h($check['name']) ?></td>
    <td class="<?= $color ?>">
        <b><?= b24_h($status) ?></b>
    </td>
    <td><?= b24_h($check['description']) ?></td>
</tr>

<?php endforeach; ?>

</tbody>
</table>
</div>

</section>

<section class="card">
<h3>Kesimpulan Tahap B2.4</h3>

<p class="muted">
    Pemeriksaan ini tidak mengubah data.
    Hasil LULUS berarti kondisi yang diuji
    sesuai, bukan jaminan semua relasi
    database telah divalidasi.
</p>

<p class="muted">
    Jika tabel atlet event belum tersedia,
    tahap berikutnya adalah B3:
    menyiapkan struktur atlet khusus
    kejuaraan beserta pengamanan relasinya.
</p>

<p class="good">
    Modul ini tidak membaca atau mengubah
    data pertandingan PORPROV 2026.
</p>
</section>

</div>
</body>
</html>
