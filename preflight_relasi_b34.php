<?php
/*
 * MASSKENSHI V5.02B - B3.4A
 * PREFLIGHT RELASI ATLET-KONTINGEN
 *
 * READ ONLY - TIDAK ADA ALTER/CREATE/DML
 */
require_once __DIR__ . '/auth_event.php';

if (($mkEventUser['role'] ?? '') !== 'admin_event') {
    http_response_code(403);
    exit('Akses khusus Admin Event.');
}

function b34_h($v) {
    return htmlspecialchars(
        (string)$v,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

function b34_cols(PDO $db, $table) {
    $q = $db->prepare("
        SELECT column_name, column_type
        FROM information_schema.columns
        WHERE table_schema = DATABASE()
          AND table_name = ?
    ");
    $q->execute([$table]);
    return $q->fetchAll(PDO::FETCH_KEY_PAIR);
}

function b34_indexes(PDO $db, $table) {
    $q = $db->prepare("
        SELECT
            index_name,
            non_unique,
            GROUP_CONCAT(
                column_name
                ORDER BY seq_in_index
                SEPARATOR ','
            ) AS columns_list
        FROM information_schema.statistics
        WHERE table_schema = DATABASE()
          AND table_name = ?
        GROUP BY index_name, non_unique
    ");
    $q->execute([$table]);
    return $q->fetchAll(PDO::FETCH_ASSOC);
}

function b34_fks(PDO $db) {
    $q = $db->query("
        SELECT
            table_name,
            constraint_name,
            referenced_table_name,
            GROUP_CONCAT(
                column_name
                ORDER BY ordinal_position
                SEPARATOR ','
            ) AS local_cols,
            GROUP_CONCAT(
                referenced_column_name
                ORDER BY ordinal_position
                SEPARATOR ','
            ) AS remote_cols
        FROM information_schema.key_column_usage
        WHERE table_schema = DATABASE()
          AND table_name = 'mk_event_atlet'
          AND referenced_table_name IS NOT NULL
        GROUP BY
            table_name,
            constraint_name,
            referenced_table_name
    ");
    return $q->fetchAll(PDO::FETCH_ASSOC);
}

$eventId = (int)$mkEventId;
$errors = [];
$warnings = [];
$data = [];
$ready = false;

try {
    $parentCols = b34_cols(
        $pdo, 'mk_event_kontingen'
    );
    $childCols = b34_cols(
        $pdo, 'mk_event_atlet'
    );

    $requiredParent = ['id', 'event_id'];
    $requiredChild = [
        'id', 'event_id', 'kontingen_id'
    ];

    foreach ($requiredParent as $col) {
        if (!isset($parentCols[$col])) {
            $errors[] = 'Kolom kontingen.' .
                $col . ' tidak ditemukan.';
        }
    }

    foreach ($requiredChild as $col) {
        if (!isset($childCols[$col])) {
            $errors[] = 'Kolom atlet.' .
                $col . ' tidak ditemukan.';
        }
    }

    if (!$errors) {
        foreach ([
            ['kontingen.id', $parentCols['id']],
            ['kontingen.event_id',
                $parentCols['event_id']],
            ['atlet.kontingen_id',
                $childCols['kontingen_id']],
            ['atlet.event_id',
                $childCols['event_id']]
        ] as $entry) {
            $data['types'][$entry[0]] = $entry[1];
        }

        if (
            strtolower($childCols['kontingen_id'])
                !== strtolower($parentCols['id'])
            ||
            strtolower($childCols['event_id'])
                !== strtolower($parentCols['event_id'])
        ) {
            $errors[] =
                'Tipe kolom relasi belum cocok.';
        }

        $q = $pdo->prepare("
            SELECT
                COUNT(*) AS total,
                COALESCE(SUM(
                    CASE WHEN k.id IS NULL
                    THEN 1 ELSE 0 END
                ),0) AS orphan_count,
                COALESCE(SUM(
                    CASE WHEN k.id IS NOT NULL
                     AND k.event_id <> a.event_id
                    THEN 1 ELSE 0 END
                ),0) AS mismatch_count
            FROM mk_event_atlet a
            LEFT JOIN mk_event_kontingen k
                ON k.id = a.kontingen_id
            WHERE a.event_id = ?
        ");

        $q->execute([$eventId]);
        $data['audit'] = $q->fetch(PDO::FETCH_ASSOC);

        if ((int)$data['audit']['orphan_count'] > 0) {
            $errors[] =
                'Ada atlet tanpa kontingen valid.';
        }

        if ((int)$data['audit']['mismatch_count'] > 0) {
            $errors[] =
                'Ada atlet terhubung ke event lain.';
        }
    }

    $data['parent_indexes'] =
        b34_indexes($pdo, 'mk_event_kontingen');

    $data['child_indexes'] =
        b34_indexes($pdo, 'mk_event_atlet');

    $data['foreign_keys'] = b34_fks($pdo);

    $hasUniqueParent = false;
    $hasChildIndex = false;
    $hasCompositeFK = false;

    foreach ($data['parent_indexes'] as $idx) {
        if (
            (int)$idx['non_unique'] === 0 &&
            in_array(
                $idx['columns_list'],
                ['event_id,id', 'id,event_id'],
                true
            )
        ) {
            $hasUniqueParent = true;
        }
    }

    foreach ($data['child_indexes'] as $idx) {
        if (
            strpos(
                $idx['columns_list'],
                'event_id,kontingen_id'
            ) === 0
        ) {
            $hasChildIndex = true;
        }
    }

    foreach ($data['foreign_keys'] as $fk) {
        if (
            $fk['referenced_table_name']
                === 'mk_event_kontingen'
            &&
            $fk['local_cols']
                === 'event_id,kontingen_id'
            &&
            $fk['remote_cols']
                === 'event_id,id'
        ) {
            $hasCompositeFK = true;
        }
    }

    if (!$hasUniqueParent) {
        $warnings[] =
            'Indeks UNIQUE gabungan pada kontingen ' .
            'belum ditemukan.';
    }

    if (!$hasChildIndex) {
        $warnings[] =
            'Indeks gabungan atlet perlu disiapkan.';
    }

    if (!$hasCompositeFK) {
        $warnings[] =
            'Foreign key gabungan belum ditemukan.';
    }

    $ready = !$errors;

} catch (Throwable $e) {
    error_log(
        '[MassKenshi B3.4A] ' .
        get_class($e) . ': ' . $e->getMessage()
    );
    $errors[] =
        'Pemeriksaan gagal. Lihat error log PHP.';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport"
      content="width=device-width, initial-scale=1">
<title>MassKenshi B3.4A</title>
<style>
*{box-sizing:border-box}
body{
    margin:0;padding:22px;
    background:#0b1220;color:#e2e8f0;
    font-family:Arial,sans-serif;
}
.wrap{max-width:1000px;margin:auto}
.card{
    background:#172338;
    border:1px solid #334155;
    border-radius:12px;
    padding:22px;margin:15px 0;
}
h1{margin-bottom:6px}
a{color:#5eead4}
.good{color:#34d399}
.warn{color:#fbbf24}
.bad{color:#fca5a5}
.muted{color:#94a3b8;font-size:13px}
table{width:100%;border-collapse:collapse}
td,th{
    text-align:left;padding:11px;
    border-bottom:1px solid #334155;
    font-size:13px;
}
th{background:#101a2b;color:#94a3b8}
.scroll{overflow-x:auto}
li{margin:9px 0}
@media print{
    body,.card{background:white;color:black}
    .card{border-color:#bbb}
    .good,.warn,.bad{color:black}
    .no-print{display:none}
}
</style>
</head>
<body>
<div class="wrap">

<p class="no-print">
<a href="atlet_event.php">
    ← Manajemen Atlet
</a>
</p>

<h1>MassKenshi V5.02B — B3.4A</h1>
<p class="muted">
    Pra-Migrasi Foreign Key Antar-Event
</p>

<section class="card">
<h2><?= b34_h($mkEventUser['event_name']) ?></h2>
<p>Event ID: <b><?= $eventId ?></b></p>
<p>Mode: <b>READ ONLY</b></p>

<h3 class="<?= $ready ? 'good' : 'bad' ?>">
<?= $ready
    ? 'Pemeriksaan dasar lulus'
    : 'Perlu pemeriksaan sebelum migrasi' ?>
</h3>

<p class="muted">
Pemeriksaan ini hanya mengaudit isi atlet
dari event login. Migrasi database masih
memerlukan audit global seluruh event
dan otorisasi Super Admin.
</p>
</section>

<?php if ($errors): ?>
<section class="card">
<h2 class="bad">Masalah Ditemukan</h2>
<ul>
<?php foreach ($errors as $e): ?>
<li><?= b34_h($e) ?></li>
<?php endforeach; ?>
</ul>
</section>
<?php endif; ?>

<?php if ($warnings): ?>
<section class="card">
<h2 class="warn">Penguatan Diperlukan</h2>
<ul>
<?php foreach ($warnings as $w): ?>
<li><?= b34_h($w) ?></li>
<?php endforeach; ?>
</ul>
</section>
<?php endif; ?>

<section class="card">
<h2>Hasil Pemeriksaan Data Event</h2>

<?php if (!empty($data['audit'])): ?>
<table>
<?php foreach ($data['audit'] as $k => $v): ?>
<tr>
<td><?= b34_h($k) ?></td>
<td><?= (int)$v ?></td>
</tr>
<?php endforeach; ?>
</table>
<?php else: ?>
<p>Belum ada hasil pemeriksaan data.</p>
<?php endif; ?>
</section>

<section class="card">
<h2>Struktur Kolom Relasi</h2>
<table>
<tr><th>Kolom</th><th>Tipe Data</th></tr>
<?php foreach (($data['types'] ?? []) as $k => $v): ?>
<tr>
<td><?= b34_h($k) ?></td>
<td><?= b34_h($v) ?></td>
</tr>
<?php endforeach; ?>
</table>
</section>

<section class="card">
<h2>Indeks Tabel Kontingen</h2>
<div class="scroll"><table>
<tr><th>Indeks</th><th>Kolom</th><th>Unik</th></tr>
<?php foreach (($data['parent_indexes'] ?? []) as $i): ?>
<tr>
<td><?= b34_h($i['index_name']) ?></td>
<td><?= b34_h($i['columns_list']) ?></td>
<td><?= (int)$i['non_unique'] === 0 ? 'Ya':'Tidak' ?></td>
</tr>
<?php endforeach; ?>
</table></div>
</section>

<section class="card">
<h2>Indeks Tabel Atlet</h2>
<div class="scroll"><table>
<tr><th>Indeks</th><th>Kolom</th></tr>
<?php foreach (($data['child_indexes'] ?? []) as $i): ?>
<tr>
<td><?= b34_h($i['index_name']) ?></td>
<td><?= b34_h($i['columns_list']) ?></td>
</tr>
<?php endforeach; ?>
</table></div>
</section>

<section class="card">
<h2>Foreign Key Atlet</h2>
<div class="scroll"><table>
<tr>
<th>Constraint</th>
<th>Kolom Atlet</th>
<th>Tabel Tujuan</th>
<th>Kolom Tujuan</th>
</tr>
<?php foreach (($data['foreign_keys'] ?? []) as $fk): ?>
<tr>
<td><?= b34_h($fk['constraint_name']) ?></td>
<td><?= b34_h($fk['local_cols']) ?></td>
<td><?= b34_h($fk['referenced_table_name']) ?></td>
<td><?= b34_h($fk['remote_cols']) ?></td>
</tr>
<?php endforeach; ?>
</table></div>
</section>

<section class="card">
<h2>Kesimpulan</h2>
<p>
Belum ada perubahan struktur maupun data.
Jangan menjalankan SQL migrasi sebelum
audit seluruh event dan pemeriksaan
constraint selesai.
</p>

<button class="no-print"
    onclick="window.print()">
    Cetak / Simpan PDF
</button>
</section>

</div>
</body>
</html>
