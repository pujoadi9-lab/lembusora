<?php
/**
 * MASSKENSHI V5.02B - B5.3D.2D.1
 * Audit Kesiapan Verifikasi Bukti Timbang
 *
 * STAGING ONLY - READ ONLY
 * Tidak mengubah status bukti, peserta, atau Drawing.
 */

require_once __DIR__ . '/auth_event.php';

header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function bt_h($v): string {
    return htmlspecialchars(
        (string)($v ?? ''),
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

if (
    !isset($pdo) ||
    !($pdo instanceof PDO) ||
    (int)($mkEventId ?? 0) !== 2 ||
    ($mkEventUser['role'] ?? '') !== 'admin_event'
) {
    http_response_code(403);
    exit('Akses Admin Event simulasi diperlukan.');
}

$pdo->setAttribute(
    PDO::ATTR_ERRMODE,
    PDO::ERRMODE_EXCEPTION
);

$error = '';
$records = [];

try {
    $eventStmt = $pdo->prepare(
        "SELECT nama
         FROM perkemij_masskenshi_staging.mk_events
         WHERE id = ?
           AND status = 'persiapan'"
    );
    $eventStmt->execute([2]);

    if (
        $eventStmt->fetchColumn() !==
        'SIMULASI MASSKENSHI 2027'
    ) {
        throw new RuntimeException(
            'Identitas event staging tidak sesuai.'
        );
    }

    $sql = "
        SELECT
            b.id AS bukti_id,
            b.anggota_id,
            b.berat_terukur,
            b.waktu_timbang,
            b.referensi_bukti,
            b.status_bukti,
            b.petugas_id,
            b.created_at,
            p.id AS pendaftaran_id,
            p.status_verifikasi,
            p.is_active AS pendaftaran_aktif,
            t.nama_lengkap,
            t.is_active AS atlet_aktif,
            k.id AS kelas_id,
            k.nama_kelas,
            cfg.berat_min,
            cfg.berat_max,
            r.batas_min_inklusif,
            r.batas_max_inklusif,
            r.dasar_aturan,
            r.ditetapkan_oleh,
            r.ditetapkan_pada,
            e.tanggal_mulai,
            e.tanggal_selesai,
            x.berat_terukur AS berat_pemeriksaan,
            x.status_berat AS status_pemeriksaan
        FROM perkemij_masskenshi_staging.mk_event_bukti_timbang b

        JOIN perkemij_masskenshi_staging.mk_event_pendaftaran_anggota a
          ON a.id = b.anggota_id

        JOIN perkemij_masskenshi_staging.mk_event_pendaftaran p
          ON p.id = a.pendaftaran_id
         AND p.event_id = a.event_id
         AND p.kontingen_id = a.kontingen_id

        JOIN perkemij_masskenshi_staging.mk_events e
          ON e.id = p.event_id

        JOIN perkemij_masskenshi_staging.mk_event_atlet t
          ON t.id = a.atlet_id
         AND t.event_id = p.event_id
         AND t.kontingen_id = p.kontingen_id

        JOIN perkemij_masskenshi_staging.mk_event_kelas k
          ON k.id = p.kelas_id
         AND k.event_id = p.event_id
         AND k.jenis = 'randori'

        LEFT JOIN perkemij_masskenshi_staging.mk_event_kelas_config cfg
          ON cfg.kelas_id = k.id

        LEFT JOIN perkemij_masskenshi_staging.mk_event_aturan_berat r
          ON r.kelas_id = k.id

        LEFT JOIN perkemij_masskenshi_staging.mk_event_pemeriksaan_atlet x
          ON x.anggota_id = a.id

        WHERE p.event_id = ?
        ORDER BY b.id DESC
        LIMIT 100
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([2]);

    $records = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($records as &$r) {
        $issues = [];
        $reviews = [];

        $weight = (float)$r['berat_terukur'];

        if (
            (int)$r['pendaftaran_aktif'] !== 1 ||
            (int)$r['atlet_aktif'] !== 1
        ) {
            $issues[] =
                'Pendaftaran atau atlet tidak aktif.';
        }

        if (!in_array(
            $r['status_verifikasi'],
            ['draft', 'menunggu'],
            true
        )) {
            $issues[] =
                'Status pendaftaran sudah diputuskan.';
        }

        if ($r['status_bukti'] !== 'dicatat') {
            $reviews[] =
                'Bukti sudah memiliki status ' .
                $r['status_bukti'] . '.';
        }

        if (
            $r['berat_min'] === null ||
            $r['berat_max'] === null ||
            (float)$r['berat_min'] >=
                (float)$r['berat_max']
        ) {
            $issues[] =
                'Konfigurasi batas berat belum valid.';
        } else {
            $min = (float)$r['berat_min'];
            $max = (float)$r['berat_max'];

            if (
                !in_array(
                    $r['batas_min_inklusif'],
                    ['ya', 'tidak'],
                    true
                ) ||
                !in_array(
                    $r['batas_max_inklusif'],
                    ['ya', 'tidak'],
                    true
                ) ||
                !$r['dasar_aturan'] ||
                !$r['ditetapkan_oleh'] ||
                !$r['ditetapkan_pada']
            ) {
                $issues[] =
                    'Ketentuan inklusif/eksklusif ' .
                    'belum ditetapkan lengkap.';
            } else {
                $minValid =
                    $weight > $min ||
                    (
                        $weight == $min &&
                        $r['batas_min_inklusif'] === 'ya'
                    );

                $maxValid =
                    $weight < $max ||
                    (
                        $weight == $max &&
                        $r['batas_max_inklusif'] === 'ya'
                    );

                if (!$minValid || !$maxValid) {
                    $issues[] =
                        'Berat tidak memenuhi ' .
                        'ketentuan batas kelas.';
                }
            }
        }

        if (
            $r['status_pemeriksaan'] !== 'sesuai' ||
            $r['berat_pemeriksaan'] === null
        ) {
            $issues[] =
                'Pemeriksaan berat atlet belum lengkap.';
        } elseif (
            abs(
                $weight -
                (float)$r['berat_pemeriksaan']
            ) > 0.001
        ) {
            $reviews[] =
                'Berat bukti berbeda dari nilai ' .
                'pada formulir pemeriksaan atlet.';
        }

        if (
            trim((string)$r['referensi_bukti']) === ''
        ) {
            $issues[] =
                'Referensi bukti timbang kosong.';
        }

        // Tidak menetapkan sendiri berapa hari
        // sebelum event penimbangan boleh dilakukan.
        try {
            $weighed = new DateTimeImmutable(
                $r['waktu_timbang']
            );

            $start = new DateTimeImmutable(
                $r['tanggal_mulai'] . ' 00:00:00'
            );

            $end = new DateTimeImmutable(
                $r['tanggal_selesai'] . ' 23:59:59'
            );

            if ($weighed > $end) {
                $reviews[] =
                    'Waktu timbang melewati tanggal event.';
            }

            if ($weighed < $start) {
                $days = (int)$weighed
                    ->diff($start)
                    ->format('%a');

                $reviews[] =
                    'Penimbangan dilakukan ' .
                    $days .
                    ' hari sebelum event. ' .
                    'Periksa ketentuan waktu timbang.';
            }
        } catch (Throwable $dateError) {
            $issues[] =
                'Tanggal event atau waktu timbang ' .
                'tidak dapat diverifikasi.';
        }

        // Sampai kebijakan waktu timbang dan
        // bukti fisik diperiksa, tidak ada
        // status siap disetujui secara otomatis.
        $reviews[] =
            'Bukti fisik, identitas petugas, ' .
            'alat timbang, dan ketentuan waktu ' .
            'harus dikonfirmasi secara manual.';

        $r['issues'] = $issues;
        $r['reviews'] = $reviews;

        $r['audit_status'] = $issues
            ? 'BELUM MEMENUHI SYARAT'
            : 'PERLU TELAAH PETUGAS';
    }
    unset($r);

} catch (Throwable $e) {
    error_log(
        '[MassKenshi B53D2D1] ' . $e->getMessage()
    );

    $error =
        'Audit gagal. Periksa struktur staging ' .
        'dan log error PHP.';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport"
      content="width=device-width,initial-scale=1">

<title>MassKenshi - Audit Bukti Timbang</title>

<style>
*{box-sizing:border-box}
body{
    margin:0;
    padding:28px 15px;
    background:#09101d;
    color:#edf4ff;
    font-family:Arial,sans-serif
}
main{max-width:1100px;margin:auto}
h1{font-size:29px}
h2{font-size:21px}
p{line-height:1.65}
.card{
    background:#19253b;
    border:1px solid #354760;
    border-radius:15px;
    padding:23px;
    margin:17px 0
}
.muted{color:#adc2df}
.green{color:#35e0a3}
.yellow{color:#ffd16e}
.red{color:#ff8585}
a{color:#40dfca}
.tag{
    display:inline-block;
    padding:7px 11px;
    border:1px solid currentColor;
    border-radius:20px
}
.note{
    padding:11px 13px;
    margin:9px 0;
    background:#111d30;
    border-radius:9px
}
</style>
</head>
<body>
<main>

<p>
<a href="kelola_telaah_akhir_b53d2c.php">
&larr; Manajemen Bukti Timbang
</a>
</p>

<h1>Audit Kesiapan Verifikasi Bukti Timbang</h1>

<p class="muted">
MassKenshi B5.3D.2D.1 · STAGING · READ ONLY
</p>

<section class="card">
<h2>SIMULASI MASSKENSHI 2027</h2>

<p>
Database:
<strong>perkemij_masskenshi_staging</strong>
</p>

<p class="yellow">
Halaman ini tidak memverifikasi bukti,
tidak menyetujui peserta dan tidak
mengaktifkan Drawing.
</p>
</section>

<?php if ($error): ?>
<section class="card red">
<?= bt_h($error) ?>
</section>
<?php endif; ?>

<?php if (!$error): ?>

<?php foreach ($records as $r): ?>

<section class="card">

<h2><?= bt_h($r['nama_lengkap']) ?></h2>

<p>
<?= bt_h($r['nama_kelas']) ?>
· Bukti #<?= (int)$r['bukti_id'] ?>
</p>

<p>
<strong>
<?= bt_h($r['berat_terukur']) ?> kg
</strong>
</p>

<p class="muted">
Waktu timbang:
<?= bt_h($r['waktu_timbang']) ?>
</p>

<p class="muted">
Referensi:
<?= bt_h($r['referensi_bukti']) ?>
</p>

<p class="muted">
Petugas pencatat:
#<?= (int)$r['petugas_id'] ?>
· Status bukti:
<?= bt_h($r['status_bukti']) ?>
</p>

<p>
<span class="tag <?= $r['issues'] ? 'red' : 'yellow' ?>">
<?= bt_h($r['audit_status']) ?>
</span>
</p>

<?php foreach ($r['issues'] as $issue): ?>
<div class="note red">
<?= bt_h($issue) ?>
</div>
<?php endforeach; ?>

<?php foreach ($r['reviews'] as $review): ?>
<div class="note yellow">
<?= bt_h($review) ?>
</div>
<?php endforeach; ?>

</section>

<?php endforeach; ?>

<?php if (!$records): ?>
<section class="card">
Belum ada bukti timbang pada event simulasi.
</section>
<?php endif; ?>

<?php endif; ?>

<section class="card">
<h2>Kesimpulan</h2>

<p class="yellow">
PERLU TELAAH PETUGAS bukan berarti bukti
sudah terverifikasi atau peserta sudah sah.
</p>

<p>
Berikutnya adalah pencatatan keputusan
verifikasi bukti dengan petugas,
alasan dan riwayat yang tidak dihapus.
</p>

<p>
Data produksi dan Drawing
tidak diubah.
</p>
</section>

</main>
</body>
</html>
