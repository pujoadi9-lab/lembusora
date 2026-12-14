<?php
/**
 * MassKenshi V5.02B - B5.3C.3B.1
 * Pratinjau Verifikasi Peserta (READ ONLY)
 *
 * Membaca database STAGING saja.
 * Tidak mengubah data, status, atau Drawing.
 */

require_once __DIR__ . '/auth_event.php';

header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store');

function mkv_h($value): string {
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

if (!isset($pdo) || !($pdo instanceof PDO)) {
    http_response_code(500);
    exit('Koneksi database tidak tersedia.');
}

if (!isset($mkEventId) || (int)$mkEventId <= 0) {
    http_response_code(403);
    exit('Sesi Event Admin tidak valid.');
}

$eventId = (int)$mkEventId;
$staging = 'perkemij_masskenshi_staging';

$errors = [];
$rows = [];
$members = [];
$total = 0;
$eventName = '';
$stats = [
    'draft' => 0,
    'menunggu' => 0,
    'terverifikasi' => 0,
    'ditolak' => 0
];

try {
    // Verifikasi semua tabel di staging.
    $needed = [
        'mk_events',
        'mk_event_kelas',
        'mk_event_kontingen',
        'mk_event_atlet',
        'mk_event_pendaftaran',
        'mk_event_pendaftaran_anggota',
        'mk_event_pendaftaran_pemeriksaan'
    ];

    $check = $pdo->prepare(
        "SELECT COUNT(*)
         FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = ?
           AND TABLE_NAME = ?"
    );

    foreach ($needed as $table) {
        $check->execute([$staging, $table]);

        if ((int)$check->fetchColumn() !== 1) {
            throw new RuntimeException(
                'Tabel staging belum lengkap: ' . $table
            );
        }
    }

    // Tidak menggunakan identitas event dari database
    // produksi sebagai pengganti data staging.
    $eventStmt = $pdo->prepare(
        "SELECT nama FROM
         perkemij_masskenshi_staging.mk_events
         WHERE id = ? LIMIT 1"
    );
    $eventStmt->execute([$eventId]);
    $eventName = (string)($eventStmt->fetchColumn() ?: '');

    if ($eventName === '') {
        throw new RuntimeException(
            'Event login tidak tersedia di staging. ' .
            'Pratinjau tidak dapat dilanjutkan.'
        );
    }

    // Hitung pendaftaran menurut status.
    $statStmt = $pdo->prepare(
        "SELECT status_verifikasi, COUNT(*) AS jumlah
         FROM perkemij_masskenshi_staging.mk_event_pendaftaran
         WHERE event_id = ? AND is_active = 1
         GROUP BY status_verifikasi"
    );
    $statStmt->execute([$eventId]);

    foreach ($statStmt->fetchAll(PDO::FETCH_ASSOC) as $s) {
        $key = (string)$s['status_verifikasi'];
        if (array_key_exists($key, $stats)) {
            $stats[$key] = (int)$s['jumlah'];
        }
    }
    $total = array_sum($stats);

    // Pendaftaran dari event aktif saja.
    $stmt = $pdo->prepare(
        "SELECT
            p.id,
            p.nomor_peserta,
            p.nama_tim,
            p.status_verifikasi,
            p.created_at,
            k.nama_kelas,
            k.jenis,
            c.nama_kontingen,
            x.status_dokumen,
            x.status_usia,
            x.status_kategori,
            x.status_berat,
            x.keputusan,
            x.catatan,
            x.diperiksa_pada
         FROM perkemij_masskenshi_staging.mk_event_pendaftaran p
         INNER JOIN perkemij_masskenshi_staging.mk_event_kelas k
            ON k.id = p.kelas_id
           AND k.event_id = p.event_id
         INNER JOIN perkemij_masskenshi_staging.mk_event_kontingen c
            ON c.id = p.kontingen_id
           AND c.event_id = p.event_id
         LEFT JOIN
            perkemij_masskenshi_staging.mk_event_pendaftaran_pemeriksaan x
            ON x.pendaftaran_id = p.id
         WHERE p.event_id = ?
           AND p.is_active = 1
         ORDER BY p.id DESC
         LIMIT 200"
    );

    $stmt->execute([$eventId]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Daftar atlet setiap entri.
    if ($rows) {
        $ids = array_map(
            static fn($r) => (int)$r['id'],
            $rows
        );
        $marks = implode(',', array_fill(0, count($ids), '?'));

        $sql =
            "SELECT
                a.pendaftaran_id,
                t.nama_lengkap,
                t.jenis_kelamin,
                t.tanggal_lahir
             FROM perkemij_masskenshi_staging.mk_event_pendaftaran_anggota a
             JOIN perkemij_masskenshi_staging.mk_event_pendaftaran p
               ON p.id = a.pendaftaran_id
              AND p.event_id = ?
             JOIN perkemij_masskenshi_staging.mk_event_atlet t
               ON t.id = a.atlet_id
              AND t.event_id = p.event_id
              AND t.kontingen_id = p.kontingen_id
             WHERE a.pendaftaran_id IN ($marks)
             ORDER BY a.pendaftaran_id, a.urutan";

        $mstmt = $pdo->prepare($sql);
        $mstmt->execute(array_merge([$eventId], $ids));

        foreach ($mstmt->fetchAll(PDO::FETCH_ASSOC) as $m) {
            $pid = (int)$m['pendaftaran_id'];
            $members[$pid][] = $m['nama_lengkap'];
        }
    }

} catch (Throwable $e) {
    error_log('[MassKenshi B53C3B1] ' . $e->getMessage());
    $errors[] =
        'Pembacaan staging gagal. Periksa kelengkapan tabel, ' .
        'event simulasi, dan izin baca database.';
}

function mkv_status($value): string {
    if ($value === null || $value === '') {
        return 'Belum diperiksa';
    }
    return str_replace('_', ' ', (string)$value);
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>MassKenshi - Verifikasi Peserta</title>
<style>
* {box-sizing:border-box}
body {
    margin:0;
    padding:30px 16px;
    background:#09101d;
    color:#edf3ff;
    font-family:Arial,sans-serif;
}
main {max-width:1200px;margin:auto}
h1 {font-size:30px;margin-bottom:8px}
h2 {font-size:21px}
p {line-height:1.65}
.muted {color:#abc1df}
.card {
    background:#18243a;
    border:1px solid #34465f;
    border-radius:15px;
    padding:22px;
    margin:18px 0;
}
.stats {
    display:grid;
    grid-template-columns:repeat(4,1fr);
    gap:12px;
}
.stat {
    background:#162238;
    border:1px solid #34465f;
    padding:19px;
    border-radius:12px;
}
.stat strong {
    display:block;
    font-size:27px;
    margin-top:8px;
}
.green {color:#35e0a1}
.yellow {color:#ffd36f}
.red {color:#ff8585}
table {
    border-collapse:collapse;
    width:100%;
    font-size:13px;
}
th,td {
    text-align:left;
    padding:12px;
    border-bottom:1px solid #34465f;
    vertical-align:top;
}
th {color:#acc6e8}
a {color:#3edcc9}
.tag {
    display:inline-block;
    background:#26364d;
    padding:5px 9px;
    border-radius:20px;
    text-transform:capitalize;
    font-size:12px;
}
.tablewrap {overflow-x:auto}
@media(max-width:750px) {
    .stats {grid-template-columns:repeat(2,1fr)}
}
@media print {
    body {background:white;color:black}
    .card,.stat {background:white;color:black}
    .tag {color:black}
    a {display:none}
}
</style>
</head>
<body>
<main>
    <p><a href="manajemen_admin_event.php?portal=1&dashboard=1">
       &larr; Dashboard Event
    </a></p>

    <h1>Verifikasi Kelayakan Peserta</h1>
    <p class="muted">
        MassKenshi V5.02B — B5.3C.3B.1 · READ ONLY
    </p>

    <section class="card">
        <h2><?= mkv_h($eventName ?: 'Event belum terbaca') ?></h2>
        <p>Event ID: <?= (int)$eventId ?></p>
        <p>Database pemeriksaan:
            <strong><?= mkv_h($staging) ?></strong>
        </p>
        <p class="yellow">
            Halaman ini hanya menampilkan catatan pemeriksaan.
            Tidak menyetujui peserta dan tidak mengaktifkan Drawing.
        </p>
    </section>

    <?php foreach ($errors as $error): ?>
    <section class="card">
        <p class="red"><?= mkv_h($error) ?></p>
    </section>
    <?php endforeach; ?>

    <?php if (!$errors): ?>
    <section class="stats">
        <?php foreach ($stats as $key => $count): ?>
        <div class="stat">
            <span><?= mkv_h(ucfirst($key)) ?></span>
            <strong><?= (int)$count ?></strong>
        </div>
        <?php endforeach; ?>
    </section>

    <section class="card">
        <h2>Daftar Peserta dan Pemeriksaan</h2>
        <p class="muted">
            Total peserta aktif:
            <?= (int)$total ?>.
            Menampilkan maksimal 200 entri terbaru.
        </p>

        <div class="tablewrap">
        <table>
            <thead>
            <tr>
                <th>ID</th>
                <th>Kelas / Kontingen</th>
                <th>Anggota</th>
                <th>Status Pendaftaran</th>
                <th>Dokumen</th>
                <th>Usia</th>
                <th>Kategori</th>
                <th>Berat</th>
                <th>Keputusan</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $r): ?>
            <tr>
                <td><?= (int)$r['id'] ?></td>
                <td>
                    <strong><?= mkv_h($r['nama_kelas']) ?></strong>
                    <p class="muted">
                        <?= mkv_h($r['nama_kontingen']) ?>
                    </p>
                    <?php if (!empty($r['nama_tim'])): ?>
                        <?= mkv_h($r['nama_tim']) ?>
                    <?php endif; ?>
                </td>
                <td>
                <?php
                    $names = $members[(int)$r['id']] ?? [];
                    echo mkv_h(
                        $names
                            ? implode(', ', $names)
                            : 'Belum ada anggota terbaca'
                    );
                ?>
                </td>
                <td>
                    <span class="tag">
                        <?= mkv_h($r['status_verifikasi']) ?>
                    </span>
                </td>
                <td><?= mkv_h(mkv_status($r['status_dokumen'])) ?></td>
                <td><?= mkv_h(mkv_status($r['status_usia'])) ?></td>
                <td><?= mkv_h(mkv_status($r['status_kategori'])) ?></td>
                <td><?= mkv_h(mkv_status($r['status_berat'])) ?></td>
                <td>
                    <?= mkv_h(mkv_status($r['keputusan'])) ?>
                </td>
            </tr>
            <?php endforeach; ?>

            <?php if (!$rows): ?>
            <tr>
                <td colspan="9">
                    Belum terdapat pendaftaran peserta
                    pada event ini di database staging.
                </td>
            </tr>
            <?php endif; ?>
            </tbody>
        </table>
        </div>
    </section>

    <section class="card">
        <h2>Kesimpulan</h2>
        <p class="yellow">
            Pemeriksaan kelayakan belum sama dengan
            pengesahan resmi peserta.
        </p>
        <p>
            Berikutnya: formulir pencatatan hasil pemeriksaan
            per atlet, petugas pemeriksa, dan riwayat keputusan.
        </p>
    </section>
    <?php endif; ?>
</main>
</body>
</html>
