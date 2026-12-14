<?php
/**
 * MassKenshi V5.02B - B5.3C.3B.2C
 * Audit pemeriksaan dan riwayat perubahan.
 *
 * STAGING ONLY / READ ONLY
 * Tidak mengubah database atau mengaktifkan Drawing.
 */

require_once __DIR__ . '/auth_event.php';

header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function ah($v): string {
    return htmlspecialchars(
        (string)($v ?? ''),
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

if (!isset($pdo) || !($pdo instanceof PDO)) {
    http_response_code(500);
    exit('Koneksi database tidak tersedia.');
}

if (
    (int)($mkEventId ?? 0) !== 2 ||
    ($mkEventUser['role'] ?? '') !== 'admin_event'
) {
    http_response_code(403);
    exit('Akses khusus Admin Event simulasi.');
}

$pdo->setAttribute(
    PDO::ATTR_ERRMODE,
    PDO::ERRMODE_EXCEPTION
);

$errors = [];
$members = [];
$history = [];
$groups = [];
$stats = [
    'total' => 0,
    'belum' => 0,
    'perbaikan' => 0,
    'telaah' => 0
];

function auditStatus(array $r): array {
    $statuses = [
        $r['status_dokumen'],
        $r['status_usia'],
        $r['status_kategori']
    ];

    if (
        in_array(null, $statuses, true) ||
        in_array('belum', $statuses, true)
    ) {
        return ['Belum lengkap', 'yellow'];
    }

    if (in_array('tidak_sesuai', $statuses, true)) {
        return ['Perlu perbaikan', 'red'];
    }

    $berat = $r['status_berat'];

    if ($berat === 'tidak_sesuai') {
        return ['Perlu perbaikan', 'red'];
    }

    if ($r['jenis'] === 'randori') {
        if (
            $berat !== 'sesuai' ||
            $r['berat_terukur'] === null
        ) {
            return ['Belum lengkap', 'yellow'];
        }

        $nilai = (float)$r['berat_terukur'];

        if (
            ($r['berat_min'] !== null &&
                $nilai < (float)$r['berat_min']) ||
            ($r['berat_max'] !== null &&
                $nilai > (float)$r['berat_max'])
        ) {
            return ['Perlu perbaikan', 'red'];
        }

        return ['Siap ditelaah', 'green'];
    }

    if ($berat === 'belum' || $berat === null) {
        return ['Belum lengkap', 'yellow'];
    }

    if (
        $berat === 'sesuai' &&
        $r['berat_terukur'] === null
    ) {
        return ['Belum lengkap', 'yellow'];
    }

    return ['Siap ditelaah', 'green'];
}

try {
    $tables = [
        'mk_events',
        'mk_event_kelas',
        'mk_event_kelas_config',
        'mk_event_pendaftaran',
        'mk_event_pendaftaran_anggota',
        'mk_event_atlet',
        'mk_event_pemeriksaan_atlet',
        'mk_event_riwayat_pemeriksaan_atlet'
    ];

    $check = $pdo->prepare(
        "SELECT COUNT(*)
         FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = ?
           AND TABLE_NAME = ?"
    );

    foreach ($tables as $table) {
        $check->execute([
            'perkemij_masskenshi_staging',
            $table
        ]);

        if ((int)$check->fetchColumn() !== 1) {
            throw new RuntimeException(
                'Tabel belum tersedia: ' . $table
            );
        }
    }

    $event = $pdo->prepare(
        "SELECT nama
         FROM perkemij_masskenshi_staging.mk_events
         WHERE id = 2
           AND status = 'persiapan'"
    );

    $event->execute();

    if (
        $event->fetchColumn() !==
        'SIMULASI MASSKENSHI 2027'
    ) {
        throw new RuntimeException(
            'Event simulasi tidak sesuai.'
        );
    }

    $sql = "
        SELECT
            p.id AS pendaftaran_id,
            p.status_verifikasi,
            p.nama_tim,
            k.nama_kelas,
            k.jenis,
            k.jenis_kelamin AS kelamin_kelas,
            cfg.jumlah_peserta AS kebutuhan_atlet,
            cfg.berat_min,
            cfg.berat_max,
            t.nama_lengkap,
            t.jenis_kelamin,
            a.id AS anggota_id,
            x.status_dokumen,
            x.status_usia,
            x.status_kategori,
            x.status_berat,
            x.berat_terukur,
            x.catatan,
            x.petugas_id,
            x.diperiksa_pada
        FROM perkemij_masskenshi_staging.mk_event_pendaftaran p

        JOIN perkemij_masskenshi_staging.mk_event_kelas k
          ON k.id = p.kelas_id
         AND k.event_id = p.event_id

        LEFT JOIN perkemij_masskenshi_staging.mk_event_kelas_config cfg
          ON cfg.kelas_id = k.id

        JOIN perkemij_masskenshi_staging.mk_event_pendaftaran_anggota a
          ON a.pendaftaran_id = p.id
         AND a.event_id = p.event_id
         AND a.kontingen_id = p.kontingen_id

        JOIN perkemij_masskenshi_staging.mk_event_atlet t
          ON t.id = a.atlet_id
         AND t.event_id = p.event_id
         AND t.kontingen_id = p.kontingen_id

        LEFT JOIN perkemij_masskenshi_staging.mk_event_pemeriksaan_atlet x
          ON x.anggota_id = a.id

        WHERE p.event_id = ?
          AND p.is_active = 1

        ORDER BY p.id, a.urutan
        LIMIT 500
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([2]);
    $members = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($members as &$r) {
        $status = auditStatus($r);
        $r['audit_label'] = $status[0];
        $r['audit_color'] = $status[1];

        $stats['total']++;

        if ($status[1] === 'green') {
            $stats['telaah']++;
        } elseif ($status[1] === 'red') {
            $stats['perbaikan']++;
        } else {
            $stats['belum']++;
        }

        $id = (int)$r['pendaftaran_id'];

        if (!isset($groups[$id])) {
            $groups[$id] = [
                'kelas' => $r['nama_kelas'],
                'kebutuhan' => $r['kebutuhan_atlet'],
                'anggota' => 0,
                'siap' => 0,
                'bermasalah' => 0
            ];
        }

        $groups[$id]['anggota']++;

        if ($status[1] === 'green') {
            $groups[$id]['siap']++;
        }

        if ($status[1] === 'red') {
            $groups[$id]['bermasalah']++;
        }
    }
    unset($r);

    $sqlHistory = "
        SELECT
            h.id,
            h.pendaftaran_id,
            h.anggota_id,
            h.petugas_id,
            h.aksi,
            h.sebelum_json,
            h.sesudah_json,
            h.created_at,
            t.nama_lengkap
        FROM perkemij_masskenshi_staging.mk_event_riwayat_pemeriksaan_atlet h

        JOIN perkemij_masskenshi_staging.mk_event_pendaftaran p
          ON p.id = h.pendaftaran_id
         AND p.event_id = h.event_id

        JOIN perkemij_masskenshi_staging.mk_event_pendaftaran_anggota a
          ON a.id = h.anggota_id
         AND a.pendaftaran_id = p.id

        JOIN perkemij_masskenshi_staging.mk_event_atlet t
          ON t.id = a.atlet_id
         AND t.event_id = p.event_id
         AND t.kontingen_id = p.kontingen_id

        WHERE h.event_id = ?
        ORDER BY h.id DESC
        LIMIT 100
    ";

    $stmt = $pdo->prepare($sqlHistory);
    $stmt->execute([2]);
    $history = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $e) {
    error_log(
        '[MassKenshi Audit B53C] ' . $e->getMessage()
    );

    $errors[] =
        'Audit gagal dijalankan. Periksa struktur staging, ' .
        'relasi data, atau log error PHP.';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport"
      content="width=device-width,initial-scale=1">
<title>MassKenshi - Audit Pemeriksaan</title>
<style>
*{box-sizing:border-box}
body{
    margin:0;padding:26px 15px;
    background:#09101d;color:#edf3ff;
    font-family:Arial,sans-serif
}
main{max-width:1200px;margin:auto}
h1{font-size:29px}
h2{font-size:21px}
p{line-height:1.65}
a{color:#37dfcb}
.card{
    background:#19253a;
    border:1px solid #354760;
    border-radius:15px;
    padding:22px;margin:16px 0
}
.stats{
    display:grid;
    grid-template-columns:repeat(4,1fr);
    gap:12px
}
.stat{
    background:#142137;
    padding:17px;
    border:1px solid #34465d;
    border-radius:12px
}
.stat strong{
    display:block;
    font-size:27px;margin-top:8px
}
.tablewrap{overflow-x:auto}
table{
    border-collapse:collapse;
    width:100%;font-size:13px
}
th,td{
    text-align:left;vertical-align:top;
    border-bottom:1px solid #35445c;
    padding:12px
}
th{color:#b7cce9}
.muted{color:#a9c0df}
.green{color:#39e0a4}
.yellow{color:#ffd16e}
.red{color:#ff8585}
.tag{
    display:inline-block;
    padding:5px 9px;
    border:1px solid currentColor;
    border-radius:20px
}
pre{
    white-space:pre-wrap;
    overflow-wrap:anywhere;
    background:#0d1829;
    border-radius:8px;
    padding:12px;
    font-size:12px
}
details{margin:8px 0}
summary{cursor:pointer;color:#46e0d0}
@media(max-width:750px){
    .stats{grid-template-columns:repeat(2,1fr)}
}
@media print{
    body{background:white;color:black}
    .card,.stat{background:white;color:black}
    .muted,th{color:#333}
    a{display:none}
}
</style>
</head>
<body>
<main>
    <p>
        <a href="verifikasi_peserta_b53c3b1.php">
            &larr; Verifikasi Peserta
        </a>
    </p>

    <h1>Audit Pemeriksaan dan Riwayat</h1>
    <p class="muted">
        MassKenshi V5.02B — B5.3C.3B.2C
    </p>

    <section class="card">
        <h2>SIMULASI MASSKENSHI 2027</h2>
        <p>
            Database:
            <strong>perkemij_masskenshi_staging</strong>
        </p>
        <p class="yellow">
            READ ONLY. Tidak memberikan persetujuan,
            menolak peserta, atau mengaktifkan Drawing.
        </p>
    </section>

    <?php foreach ($errors as $error): ?>
        <section class="card red">
            <?= ah($error) ?>
        </section>
    <?php endforeach; ?>

    <?php if (!$errors): ?>
    <section class="stats">
        <?php
        $labels = [
            'total' => 'Total Anggota',
            'belum' => 'Belum Lengkap',
            'perbaikan' => 'Perlu Perbaikan',
            'telaah' => 'Siap Ditelaah'
        ];

        foreach ($labels as $key => $label):
        ?>
            <div class="stat">
                <?= ah($label) ?>
                <strong><?= (int)$stats[$key] ?></strong>
            </div>
        <?php endforeach; ?>
    </section>

    <section class="card">
        <h2>Kesiapan per Entri</h2>

        <div class="tablewrap">
        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Kelas</th>
                    <th>Anggota</th>
                    <th>Hasil Sementara</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($groups as $id => $g): ?>
                <?php
                $complete = (
                    $g['kebutuhan'] !== null &&
                    (int)$g['kebutuhan'] > 0 &&
                    $g['anggota'] === (int)$g['kebutuhan'] &&
                    $g['siap'] === $g['anggota']
                );

                $label = $complete
                    ? 'Siap ditelaah petugas'
                    : 'Belum lengkap / perlu telaah';

                $color = $complete ? 'green' : 'yellow';
                ?>
                <tr>
                    <td><?= (int)$id ?></td>
                    <td><?= ah($g['kelas']) ?></td>
                    <td>
                        <?= (int)$g['anggota'] ?>
                        /
                        <?= ah($g['kebutuhan'] ?? '?') ?>
                    </td>
                    <td class="<?= $color ?>">
                        <?= ah($label) ?>
                    </td>
                </tr>
            <?php endforeach; ?>

            <?php if (!$groups): ?>
                <tr>
                    <td colspan="4">
                        Belum ada anggota pendaftaran.
                    </td>
                </tr>
            <?php endif; ?>
            </tbody>
        </table>
        </div>
    </section>

    <section class="card">
        <h2>Pemeriksaan Setiap Atlet</h2>

        <div class="tablewrap">
        <table>
            <thead>
                <tr>
                    <th>Atlet</th>
                    <th>Kelas</th>
                    <th>Dokumen</th>
                    <th>Usia</th>
                    <th>Kategori</th>
                    <th>Berat</th>
                    <th>Petugas</th>
                    <th>Status Audit</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($members as $r): ?>
                <tr>
                    <td>
                        <strong>
                            <?= ah($r['nama_lengkap']) ?>
                        </strong>
                        <div class="muted">
                            Anggota #<?= (int)$r['anggota_id'] ?>
                        </div>
                    </td>
                    <td><?= ah($r['nama_kelas']) ?></td>
                    <td><?= ah($r['status_dokumen'] ?? 'belum') ?></td>
                    <td><?= ah($r['status_usia'] ?? 'belum') ?></td>
                    <td><?= ah($r['status_kategori'] ?? 'belum') ?></td>
                    <td>
                        <?= ah($r['status_berat'] ?? 'belum') ?>

                        <?php if ($r['berat_terukur'] !== null): ?>
                            <div class="muted">
                                <?= ah($r['berat_terukur']) ?> kg
                            </div>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?= $r['petugas_id'] === null
                            ? 'Belum ada'
                            : '#' . (int)$r['petugas_id'] ?>

                        <div class="muted">
                            <?= ah($r['diperiksa_pada'] ?? '') ?>
                        </div>
                    </td>
                    <td>
                        <span class="tag <?= ah($r['audit_color']) ?>">
                            <?= ah($r['audit_label']) ?>
                        </span>
                    </td>
                </tr>
            <?php endforeach; ?>

            <?php if (!$members): ?>
                <tr>
                    <td colspan="8">
                        Belum ada atlet untuk diperiksa.
                    </td>
                </tr>
            <?php endif; ?>
            </tbody>
        </table>
        </div>
    </section>

    <section class="card">
        <h2>Riwayat Perubahan Pemeriksaan</h2>
        <p class="muted">
            Menampilkan maksimal 100 perubahan terbaru.
            ID petugas merupakan identitas akun,
            bukan pengganti verifikasi hak akses.
        </p>

        <div class="tablewrap">
        <table>
            <thead>
                <tr>
                    <th>Waktu</th>
                    <th>Atlet</th>
                    <th>Petugas</th>
                    <th>Aksi</th>
                    <th>Perubahan</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($history as $h): ?>
                <tr>
                    <td><?= ah($h['created_at']) ?></td>
                    <td><?= ah($h['nama_lengkap']) ?></td>
                    <td>#<?= (int)$h['petugas_id'] ?></td>
                    <td><?= ah($h['aksi']) ?></td>
                    <td>
                        <details>
                            <summary>Lihat perubahan</summary>

                            <strong>Sebelum</strong>
                            <pre><?= ah(
                                $h['sebelum_json'] ?? 'Belum ada'
                            ) ?></pre>

                            <strong>Sesudah</strong>
                            <pre><?= ah($h['sesudah_json']) ?></pre>
                        </details>
                    </td>
                </tr>
            <?php endforeach; ?>

            <?php if (!$history): ?>
                <tr>
                    <td colspan="5">
                        Belum ada riwayat pemeriksaan.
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
            Audit ini hanya memberikan indikator
            kelengkapan awal, bukan keputusan
            kelayakan resmi.
        </p>
        <p>
            Pemeriksaan dokumen, usia, kategori,
            hasil timbang, dan otorisasi petugas
            masih perlu divalidasi sebelum pengesahan.
        </p>
        <p>
            Drawing tetap terkunci.
            Data produksi tidak diubah.
        </p>
    </section>
    <?php endif; ?>
</main>
</body>
</html>
