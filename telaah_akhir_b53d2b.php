<?php
/**
 * MassKenshi V5.02B
 * B5.3D.2B - Telaah Akhir
 * STAGING ONLY / READ ONLY
 */

require_once __DIR__ . '/auth_event.php';

header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function th($value): string {
    return htmlspecialchars(
        (string)($value ?? ''),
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

$classes = [];
$athletes = [];
$error = '';

try {
    // Pastikan event simulasi tersedia di staging.
    $stmt = $pdo->prepare(
        "SELECT nama
         FROM perkemij_masskenshi_staging.mk_events
         WHERE id = ?
           AND status = 'persiapan'"
    );
    $stmt->execute([2]);

    if (
        $stmt->fetchColumn() !==
        'SIMULASI MASSKENSHI 2027'
    ) {
        throw new RuntimeException(
            'Event staging tidak sesuai.'
        );
    }

    // Ketentuan batas berat per kelas Randori.
    $stmt = $pdo->prepare(
        "SELECT
            k.id,
            k.nama_kelas,
            c.berat_min,
            c.berat_max,
            b.batas_min_inklusif,
            b.batas_max_inklusif,
            b.dasar_aturan,
            b.ditetapkan_oleh,
            b.ditetapkan_pada
         FROM perkemij_masskenshi_staging.mk_event_kelas k
         LEFT JOIN
            perkemij_masskenshi_staging.mk_event_kelas_config c
            ON c.kelas_id = k.id
         LEFT JOIN
            perkemij_masskenshi_staging.mk_event_aturan_berat b
            ON b.kelas_id = k.id
         WHERE k.event_id = ?
           AND k.jenis = 'randori'
           AND k.is_active = 1
         ORDER BY k.id"
    );
    $stmt->execute([2]);
    $classes = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Daftar atlet Randori dan bukti timbang terbaru.
    $stmt = $pdo->prepare(
        "SELECT
            p.id AS pendaftaran_id,
            k.nama_kelas,
            t.nama_lengkap,
            a.id AS anggota_id,
            x.berat_terukur,
            x.waktu_timbang,
            x.status_bukti,
            x.referensi_bukti,
            x.petugas_id,
            x.diverifikasi_oleh
         FROM perkemij_masskenshi_staging.mk_event_pendaftaran p
         JOIN perkemij_masskenshi_staging.mk_event_kelas k
           ON k.id = p.kelas_id
          AND k.event_id = p.event_id
          AND k.jenis = 'randori'
         JOIN
            perkemij_masskenshi_staging.mk_event_pendaftaran_anggota a
           ON a.pendaftaran_id = p.id
          AND a.event_id = p.event_id
          AND a.kontingen_id = p.kontingen_id
         JOIN perkemij_masskenshi_staging.mk_event_atlet t
           ON t.id = a.atlet_id
          AND t.event_id = p.event_id
          AND t.kontingen_id = p.kontingen_id
         LEFT JOIN
            perkemij_masskenshi_staging.mk_event_bukti_timbang x
           ON x.id = (
               SELECT MAX(b2.id)
               FROM perkemij_masskenshi_staging.mk_event_bukti_timbang b2
               WHERE b2.anggota_id = a.id
           )
         WHERE p.event_id = ?
           AND p.is_active = 1
         ORDER BY p.id, a.urutan"
    );
    $stmt->execute([2]);
    $athletes = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $e) {
    error_log(
        '[MassKenshi B53D2B] ' . $e->getMessage()
    );

    $error =
        'Pemeriksaan gagal. Periksa tabel staging, ' .
        'relasi database, dan log error PHP.';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport"
      content="width=device-width, initial-scale=1">

<title>MassKenshi - Manajemen Telaah Akhir</title>

<style>
* { box-sizing: border-box; }

body {
    margin: 0;
    padding: 28px 16px;
    background: #090f1d;
    color: #edf3ff;
    font-family: Arial, sans-serif;
}

main {
    max-width: 1150px;
    margin: auto;
}

h1 { font-size: 29px; }
h2 { font-size: 21px; }

p { line-height: 1.65; }

.card {
    background: #19253b;
    border: 1px solid #354760;
    border-radius: 15px;
    padding: 23px;
    margin: 17px 0;
}

.muted { color: #acc3e0; }
.green { color: #39e0a5; }
.yellow { color: #ffd16e; }
.red { color: #ff8585; }

a { color: #40dfca; }

table {
    width: 100%;
    border-collapse: collapse;
    font-size: 14px;
}

th, td {
    padding: 13px 10px;
    border-bottom: 1px solid #34465d;
    text-align: left;
    vertical-align: top;
}

th { color: #b6cbea; }

.tablewrap { overflow-x: auto; }

.tag {
    display: inline-block;
    padding: 6px 10px;
    border-radius: 20px;
    border: 1px solid currentColor;
}
</style>
</head>
<body>
<main>

<p>
    <a href="gate_verifikasi_b53d1.php">
        &larr; Gerbang Verifikasi
    </a>
</p>

<h1>Manajemen Telaah Akhir</h1>

<p class="muted">
    MassKenshi V5.02B — B5.3D.2B
    · STAGING · READ ONLY
</p>

<section class="card">
    <h2>SIMULASI MASSKENSHI 2027</h2>

    <p>
        Database:
        <strong>perkemij_masskenshi_staging</strong>
    </p>

    <p class="yellow">
        Halaman ini memeriksa kesiapan ketentuan
        berat dan bukti timbang. Tidak ada tombol
        persetujuan atau perubahan data.
    </p>
</section>

<?php if ($error): ?>
    <section class="card red">
        <?= th($error) ?>
    </section>
<?php else: ?>

<section class="card">
    <h2>Ketentuan Berat Kelas Randori</h2>

    <div class="tablewrap">
    <table>
        <thead>
        <tr>
            <th>Kelas</th>
            <th>Rentang Berat</th>
            <th>Batas Minimum</th>
            <th>Batas Maksimum</th>
            <th>Dasar Aturan</th>
            <th>Status</th>
        </tr>
        </thead>
        <tbody>

        <?php foreach ($classes as $c): ?>
        <?php
            $complete =
                $c['berat_min'] !== null &&
                $c['berat_max'] !== null &&
                (float)$c['berat_min'] <
                    (float)$c['berat_max'] &&
                in_array(
                    $c['batas_min_inklusif'],
                    ['ya', 'tidak'],
                    true
                ) &&
                in_array(
                    $c['batas_max_inklusif'],
                    ['ya', 'tidak'],
                    true
                ) &&
                trim((string)$c['dasar_aturan']) !== '' &&
                $c['ditetapkan_oleh'] !== null &&
                $c['ditetapkan_pada'] !== null;
        ?>
        <tr>
            <td>
                <strong><?= th($c['nama_kelas']) ?></strong>
            </td>

            <td>
                <?= th($c['berat_min'] ?? '-') ?>
                –
                <?= th($c['berat_max'] ?? '-') ?>
                kg
            </td>

            <td>
                <?= th(
                    $c['batas_min_inklusif']
                    ?? 'Belum ditetapkan'
                ) ?>
            </td>

            <td>
                <?= th(
                    $c['batas_max_inklusif']
                    ?? 'Belum ditetapkan'
                ) ?>
            </td>

            <td>
                <?= th($c['dasar_aturan'] ?? '-') ?>
            </td>

            <td class="<?= $complete ? 'green' : 'yellow' ?>">
                <?= $complete
                    ? 'Tercatat lengkap'
                    : 'Belum lengkap' ?>
            </td>
        </tr>
        <?php endforeach; ?>

        <?php if (!$classes): ?>
        <tr>
            <td colspan="6">
                Tidak ada kelas Randori aktif.
            </td>
        </tr>
        <?php endif; ?>

        </tbody>
    </table>
    </div>
</section>

<section class="card">
    <h2>Bukti Penimbangan Atlet</h2>

    <div class="tablewrap">
    <table>
        <thead>
        <tr>
            <th>Atlet</th>
            <th>Kelas</th>
            <th>Berat Terakhir</th>
            <th>Waktu Timbang</th>
            <th>Referensi</th>
            <th>Status Bukti</th>
        </tr>
        </thead>
        <tbody>

        <?php foreach ($athletes as $a): ?>
        <tr>
            <td>
                <strong><?= th($a['nama_lengkap']) ?></strong>
                <div class="muted">
                    Anggota #<?= (int)$a['anggota_id'] ?>
                </div>
            </td>

            <td><?= th($a['nama_kelas']) ?></td>

            <td>
                <?= $a['berat_terukur'] === null
                    ? 'Belum ditimbang'
                    : th($a['berat_terukur']) . ' kg' ?>
            </td>

            <td>
                <?= th($a['waktu_timbang'] ?? '-') ?>
            </td>

            <td>
                <?= th($a['referensi_bukti'] ?? '-') ?>
            </td>

            <td>
                <?php if ($a['status_bukti'] === 'terverifikasi'): ?>
                    <span class="tag green">
                        Bukti terverifikasi
                    </span>
                <?php elseif ($a['status_bukti'] === 'ditolak'): ?>
                    <span class="tag red">
                        Bukti ditolak
                    </span>
                <?php else: ?>
                    <span class="tag yellow">
                        Belum terverifikasi
                    </span>
                <?php endif; ?>
            </td>
        </tr>
        <?php endforeach; ?>

        <?php if (!$athletes): ?>
        <tr>
            <td colspan="6">
                Belum ada atlet Randori terdaftar.
            </td>
        </tr>
        <?php endif; ?>

        </tbody>
    </table>
    </div>
</section>

<?php endif; ?>

<section class="card">
    <h2>Kesimpulan</h2>

    <p class="yellow">
        Kelengkapan data tidak otomatis berarti
        bukti sudah sah atau peserta layak bertanding.
    </p>

    <p>
        Tahap berikutnya adalah formulir pencatatan
        dasar aturan berat, bukti timbang, dan
        verifikasi bukti oleh petugas berwenang.
    </p>

    <p>
        Database produksi dan Drawing
        tidak diubah oleh halaman ini.
    </p>
</section>

</main>
</body>
</html>
