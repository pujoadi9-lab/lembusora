<?php
/*
 * MASSKENSHI V5.02B - B4.4A
 * AUDIT KONFIGURASI KELAS MULTI-EVENT
 *
 * READ ONLY
 * Tidak mengubah tabel, kelas, drawing,
 * hasil pertandingan, atau nilai wasit.
 */

require_once __DIR__ . '/auth_event.php';

function b44_h($v) {
    return htmlspecialchars(
        (string)$v,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

$eventId = (int)$mkEventId;
$event = $mkEventUser;
$rows = [];
$error = '';
$summary = [
    'total' => 0,
    'aktif' => 0,
    'lulus' => 0,
    'telaah' => 0
];

try {
    // Pastikan struktur tabel tersedia.
    $q = $pdo->prepare("
        SELECT LOWER(column_name)
        FROM information_schema.columns
        WHERE table_schema = DATABASE()
          AND table_name = ?
    ");
    $q->execute(['mk_event_kelas']);
    $columns = $q->fetchAll(PDO::FETCH_COLUMN);

    $required = [
        'id', 'event_id', 'kode_kelas',
        'nama_kelas', 'jenis', 'kategori',
        'kelompok', 'jenis_kelamin',
        'sistem_pertandingan', 'status',
        'is_active'
    ];

    if (array_diff($required, $columns)) {
        throw new RuntimeException(
            'Struktur tabel kelas belum lengkap.'
        );
    }

    // Semua data harus berasal dari event sesi.
    $q = $pdo->prepare("
        SELECT id, kode_kelas, nama_kelas,
               jenis, kategori, kelompok,
               jenis_kelamin,
               sistem_pertandingan,
               status, is_active
        FROM mk_event_kelas
        WHERE event_id = ?
        ORDER BY jenis, nama_kelas, id
    ");
    $q->execute([$eventId]);

    $data = $q->fetchAll(PDO::FETCH_ASSOC);

    foreach ($data as $kelas) {
        $issues = [];

        $jenis = strtolower(
            trim((string)$kelas['jenis'])
        );

        $nama = trim(
            (string)$kelas['nama_kelas']
        );

        $kode = trim(
            (string)$kelas['kode_kelas']
        );

        if ($kode === '' || $nama === '') {
            $issues[] =
                'Kode atau nama kelas belum lengkap.';
        }

        if (!in_array(
            $jenis,
            ['embu', 'randori', 'festival'],
            true
        )) {
            $issues[] =
                'Jenis pertandingan tidak dikenal.';
        }

        if (trim(
            (string)($kelas['kategori'] ?? '')
        ) === '') {
            $issues[] =
                'Kategori belum diisi.';
        }

        if (trim(
            (string)($kelas['kelompok'] ?? '')
        ) === '') {
            $issues[] =
                'Kelompok peserta belum diisi.';
        }

        if (trim(
            (string)($kelas['jenis_kelamin'] ?? '')
        ) === '') {
            $issues[] =
                'Kelompok jenis kelamin belum ditentukan.';
        }

        if ($jenis === 'embu') {
            // Bukan validasi aturan resmi.
            $issues[] =
                'Bentuk Embu, komposisi peserta, ' .
                'dan sistem penilaian belum ' .
                'tersimpan sebagai konfigurasi terstruktur.';

        } elseif ($jenis === 'randori') {
            $issues[] =
                'Batas usia, kelas berat, dan ' .
                'format bagan Randori belum ' .
                'tersimpan sebagai konfigurasi terstruktur.';

        } elseif ($jenis === 'festival') {
            $issues[] =
                'Format penilaian dan penghargaan ' .
                'Festival belum tersimpan ' .
                'sebagai konfigurasi terstruktur.';
        }

        $sistem = trim(
            (string)($kelas['sistem_pertandingan'] ?? '')
        );

        if ($sistem === '') {
            $issues[] =
                'Keterangan sistem pertandingan kosong.';
        }

        // Status draft tidak berarti siap drawing.
        if ($kelas['status'] === 'dibuka'
            && $issues) {
            $issues[] =
                'Pendaftaran dibuka, tetapi konfigurasi ' .
                'teknis belum lengkap.';
        }

        if ((int)$kelas['is_active'] !== 1) {
            $issues[] = 'Kelas sedang nonaktif.';
        }

        $hasCoreIssue = (
            $kode === '' ||
            $nama === '' ||
            !in_array(
                $jenis,
                ['embu', 'randori', 'festival'],
                true
            ) ||
            trim((string)$kelas['kategori']) === '' ||
            trim((string)$kelas['kelompok']) === '' ||
            trim((string)$kelas['jenis_kelamin']) === ''
        );

        $kelas['issues'] = $issues;
        $kelas['basic_status'] = $hasCoreIssue
            ? 'PERLU TELAAH'
            : 'LULUS DATA DASAR';

        $rows[] = $kelas;

        $summary['total']++;

        if ((int)$kelas['is_active'] === 1) {
            $summary['aktif']++;
        }

        if ($hasCoreIssue) {
            $summary['telaah']++;
        } else {
            $summary['lulus']++;
        }
    }

} catch (Throwable $e) {
    error_log(
        '[MK B4.4A] ' . get_class($e)
    );
    $error = 'Audit gagal. Periksa log PHP.';
}

?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport"
      content="width=device-width, initial-scale=1">
<title>Audit Kelas - MassKenshi B4.4A</title>
<style>
*{box-sizing:border-box}
body{
 margin:0;padding:24px;background:#0b1220;
 color:#e2e8f0;font-family:Arial,sans-serif
}
.wrap{max-width:1150px;margin:auto}
.card{
 background:#172338;border:1px solid #334155;
 border-radius:12px;padding:22px;margin:15px 0
}
h1{margin-bottom:6px}
a{color:#5eead4}
p,li{line-height:1.6}
.muted{color:#94a3b8;font-size:13px}
.good{color:#34d399}
.warn{color:#fbbf24}
.bad{color:#fca5a5}
.grid{
 display:grid;
 grid-template-columns:repeat(auto-fit,minmax(150px,1fr));
 gap:12px
}
.number{font-size:28px;font-weight:bold;margin-top:8px}
.scroll{overflow-x:auto}
table{width:100%;border-collapse:collapse}
th,td{
 padding:13px 11px;text-align:left;
 border-bottom:1px solid #334155;
 font-size:13px;vertical-align:top
}
th{background:#101a2b;color:#94a3b8}
ul{padding-left:18px;margin:0}
li{margin:4px 0}
.note{
 padding:14px;background:#0f172a;
 border:1px solid #475569;border-radius:8px
}
@media(max-width:650px){
 body{padding:12px}
 .card{padding:14px}
}
@media print{
 body,.card{background:white;color:black}
 .card{border-color:#aaa}
 th,td{color:black}
 .good,.warn,.bad,.muted{color:#333}
 .no-print{display:none}
}
</style>
</head>
<body>
<div class="wrap">

<p class="no-print">
<a href="kelas_event.php">
    ← Manajemen Kelas
</a>
</p>

<h1>Audit Konfigurasi Kelas</h1>
<p class="muted">
 MassKenshi V5.02B — B4.4A · READ ONLY
</p>

<section class="card">
<h2><?= b44_h($event['event_name']) ?></h2>
<p>
 Kode: <b><?= b44_h($event['event_code']) ?></b>
 &nbsp; | &nbsp;
 Event ID: <b><?= $eventId ?></b>
</p>
<p class="muted">
 Admin: <?= b44_h($event['nama_lengkap']) ?>
</p>
</section>

<?php if ($error): ?>
<section class="card">
<p class="bad"><?= b44_h($error) ?></p>
</section>
<?php endif; ?>

<div class="grid">

<?php
$cards = [
 'Total Kelas' => $summary['total'],
 'Kelas Aktif' => $summary['aktif'],
 'Lulus Data Dasar' => $summary['lulus'],
 'Perlu Telaah Data Dasar' => $summary['telaah']
];

foreach ($cards as $label => $count):
?>
<div class="card">
 <div class="muted"><?= b44_h($label) ?></div>
 <div class="number"><?= (int)$count ?></div>
</div>
<?php endforeach; ?>

</div>

<section class="card">

<h2>Hasil Pemeriksaan per Kelas</h2>

<div class="note">
 <strong class="warn">Konfigurasi teknis belum final.</strong>
 <p>
 Lulus Data Dasar hanya menunjukkan bahwa
 informasi identitas dan klasifikasi kelas
 sudah terisi. Tidak berarti siap Drawing.
 </p>
</div>

<div class="scroll">
<table>
<thead>
<tr>
 <th>No</th>
 <th>Kelas</th>
 <th>Jenis</th>
 <th>Data Dasar</th>
 <th>Catatan Pemeriksaan</th>
</tr>
</thead>
<tbody>

<?php foreach ($rows as $i => $r): ?>

<tr>
<td><?= $i + 1 ?></td>

<td>
 <strong><?= b44_h($r['nama_kelas']) ?></strong>
 <div class="muted">
 <?= b44_h($r['kode_kelas']) ?>
 </div>
</td>

<td><?= b44_h(ucfirst($r['jenis'])) ?></td>

<td class="<?= $r['basic_status'] === 'LULUS DATA DASAR'
 ? 'good' : 'warn' ?>">
 <strong><?= b44_h($r['basic_status']) ?></strong>
</td>

<td>
 <?php if (!$r['issues']): ?>
 <span class="good">Tidak ada catatan.</span>
 <?php else: ?>
 <ul>
 <?php foreach ($r['issues'] as $issue): ?>
 <li><?= b44_h($issue) ?></li>
 <?php endforeach; ?>
 </ul>
 <?php endif; ?>
</td>
</tr>

<?php endforeach; ?>

<?php if (!$rows): ?>
<tr>
<td colspan="5">Belum ada kelas untuk event ini.</td>
</tr>
<?php endif; ?>

</tbody>
</table>
</div>

</section>

<section class="card">
<h2>Kesimpulan</h2>

<p>
 Audit ini tidak mengubah kelas pertandingan.
 Seluruh pemeriksaan dibatasi pada Event ID
 yang berasal dari sesi Admin Event.
</p>

<p class="warn">
 Drawing, jadwal, dan penilaian tetap
 tidak diaktifkan melalui audit ini.
</p>

<p class="muted">
 Tahap B4.4B akan menyiapkan konfigurasi
 terstruktur untuk setiap jenis pertandingan
 berdasarkan kebutuhan dan aturan kejuaraan.
</p>

<div class="no-print">
 <button type="button" onclick="window.print()">
 Cetak / Simpan PDF
 </button>
</div>
</section>

</div>
</body>
</html>
