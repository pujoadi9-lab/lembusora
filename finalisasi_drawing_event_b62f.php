<?php
/**
 * MASSKENSHI V6 - B6.2F
 * FINALISASI DRAWING MULTI-EVENT
 *
 * STAGING ONLY - EVENT 2
 *
 * Admin Event dapat mengunci Drawing draft
 * setelah pemeriksaan integritas.
 *
 * Tidak membuat jadwal, nilai, atau pemenang.
 * Tidak mengubah database produksi.
 */

require_once __DIR__ . '/auth_event.php';

header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

const B62F_DB = 'perkemij_masskenshi_staging';
const B62F_EVENT = 2;

function f62h($v): string {
    return htmlspecialchars(
        (string)($v ?? ''),
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

function f62power(int $n): bool {
    return $n >= 2 &&
        $n <= 64 &&
        ($n & ($n - 1)) === 0;
}

if (
    !isset($pdo) ||
    !($pdo instanceof PDO) ||
    (int)($mkEventId ?? 0) !== B62F_EVENT ||
    ($mkEventUser['role'] ?? '') !== 'admin_event' ||
    (int)($_SESSION['mke_user_id'] ?? 0) <= 0
) {
    http_response_code(403);
    exit('Akses Admin Event simulasi diperlukan.');
}

$pdo->setAttribute(
    PDO::ATTR_ERRMODE,
    PDO::ERRMODE_EXCEPTION
);

$adminId = (int)$_SESSION['mke_user_id'];

if (empty($_SESSION['b62f_csrf'])) {
    $_SESSION['b62f_csrf'] =
        bin2hex(random_bytes(32));
}

$error = '';
$notice = '';
$runs = [];

/**
 * Periksa integritas satu Drawing Run.
 *
 * Harus dipanggil di dalam transaksi
 * dengan event dan run terkunci.
 */
function f62validate(
    PDO $pdo,
    array $run
): array {
    $issues = [];

    $runId = (int)$run['id'];
    $eventId = (int)$run['event_id'];
    $classId = (int)$run['kelas_id'];
    $count = (int)$run['jumlah_peserta'];
    $slotCount = (int)$run['jumlah_slot'];
    $required = (int)$run['jumlah_per_entri'];

    if ($eventId !== B62F_EVENT) {
        $issues[] = 'Event tidak sesuai.';
    }

    if ($run['format_bagan'] !== 'single_elimination') {
        $issues[] = 'Format belum didukung.';
    }

    if (
        $run['format_kelas'] !==
        'single_elimination'
    ) {
        $issues[] = 'Format kelas telah berubah.';
    }

    if ((int)$run['kelas_aktif'] !== 1) {
        $issues[] = 'Kelas sudah nonaktif.';
    }

    if ($run['status_kelas'] !== 'dibuka') {
        $issues[] = 'Kelas tidak berstatus dibuka.';
    }

    if (
        $required < 1 ||
        $required > 20
    ) {
        $issues[] =
            'Jumlah atlet per entri tidak valid.';
    }

    if (
        !f62power($slotCount) ||
        $count < 2 ||
        $count > $slotCount ||
        $slotCount !== (
            1 << (int)ceil(log($count, 2))
        )
    ) {
        $issues[] =
            'Jumlah slot dan peserta tidak konsisten.';
    }

    // Kunci dan baca seluruh slot.
    $stmt = $pdo->prepare(
        "SELECT
            d.id,
            d.nomor_slot,
            d.pendaftaran_id,
            d.is_bye,
            p.event_id AS peserta_event,
            p.kelas_id AS peserta_kelas,
            p.is_active AS peserta_aktif,
            p.status_verifikasi,
            c.is_active AS kontingen_aktif,
            (
                SELECT COUNT(*)
                FROM perkemij_masskenshi_staging.mk_event_pendaftaran_anggota a
                JOIN perkemij_masskenshi_staging.mk_event_atlet t
                  ON t.id = a.atlet_id
                 AND t.event_id = a.event_id
                 AND t.kontingen_id = a.kontingen_id
                WHERE a.pendaftaran_id = p.id
                  AND a.event_id = p.event_id
                  AND a.kontingen_id = p.kontingen_id
                  AND t.is_active = 1
            ) AS anggota_aktif
         FROM perkemij_masskenshi_staging.mk_event_drawing_slots d
         LEFT JOIN perkemij_masskenshi_staging.mk_event_pendaftaran p
           ON p.id = d.pendaftaran_id
         LEFT JOIN perkemij_masskenshi_staging.mk_event_kontingen c
           ON c.id = p.kontingen_id
          AND c.event_id = p.event_id
         WHERE d.drawing_run_id = ?
         ORDER BY d.nomor_slot
         FOR UPDATE"
    );

    $stmt->execute([$runId]);
    $slots = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (count($slots) !== $slotCount) {
        $issues[] =
            'Jumlah slot tersimpan tidak sesuai.';
    }

    $seen = [];
    $participantCount = 0;
    $slotIds = [];

    foreach ($slots as $index => $slot) {
        $number = $index + 1;
        $slotId = (int)$slot['id'];

        $slotIds[$slotId] = true;

        if ((int)$slot['nomor_slot'] !== $number) {
            $issues[] =
                'Urutan nomor slot tidak lengkap.';
        }

        $bye = (int)$slot['is_bye'] === 1;
        $pid = $slot['pendaftaran_id'];

        if ($bye) {
            if ($pid !== null) {
                $issues[] =
                    'Slot BYE mempunyai peserta.';
            }
            continue;
        }

        if ($pid === null) {
            $issues[] =
                'Slot peserta tidak mempunyai pendaftaran.';
            continue;
        }

        $pid = (int)$pid;

        if (isset($seen[$pid])) {
            $issues[] =
                'Peserta terdaftar lebih dari satu slot.';
        }

        $seen[$pid] = true;
        $participantCount++;

        if (
            (int)($slot['peserta_event'] ?? 0) !== $eventId ||
            (int)($slot['peserta_kelas'] ?? 0) !== $classId
        ) {
            $issues[] =
                'Peserta berasal dari event atau kelas lain.';
        }

        if (
            (int)($slot['peserta_aktif'] ?? 0) !== 1 ||
            (int)($slot['kontingen_aktif'] ?? 0) !== 1 ||
            ($slot['status_verifikasi'] ?? '') === 'ditolak'
        ) {
            $issues[] =
                'Ada peserta atau kontingen tidak aktif/ditolak.';
        }

        if ((int)$slot['anggota_aktif'] !== $required) {
            $issues[] =
                'Jumlah anggota aktif tidak sesuai konfigurasi.';
        }
    }

    if ($participantCount !== $count) {
        $issues[] =
            'Jumlah peserta berbeda dari Drawing Run.';
    }

    // Periksa jumlah dan referensi partai.
    $stmt = $pdo->prepare(
        "SELECT
            id,
            kode_partai,
            babak,
            nomor_partai,
            slot_merah_id,
            slot_putih_id,
            status
         FROM perkemij_masskenshi_staging.mk_event_drawing_matches
         WHERE drawing_run_id = ?
         ORDER BY nomor_partai
         FOR UPDATE"
    );

    $stmt->execute([$runId]);
    $matches = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $expectedMatches = intdiv($slotCount, 2);

    if (count($matches) !== $expectedMatches) {
        $issues[] =
            'Jumlah partai babak pertama tidak sesuai.';
    }

    foreach ($matches as $index => $match) {
        $number = $index + 1;

        $a = $slots[$index * 2] ?? null;
        $b = $slots[$index * 2 + 1] ?? null;

        if (
            !$a ||
            !$b ||
            (int)$match['nomor_partai'] !== $number ||
            $match['babak'] !== 'BABAK_1' ||
            $match['kode_partai'] !== sprintf(
                'R1-%02d',
                $number
            )
        ) {
            $issues[] =
                'Urutan partai tidak cocok.';
            continue;
        }

        if (
            (int)$match['slot_merah_id'] !==
                (int)$a['id'] ||
            (int)$match['slot_putih_id'] !==
                (int)$b['id']
        ) {
            $issues[] =
                'Pasangan slot merah/putih tidak cocok.';
        }

        if (
            (int)$a['is_bye'] === 1 &&
            (int)$b['is_bye'] === 1
        ) {
            $issues[] =
                'Partai BYE melawan BYE ditemukan.';
        }

        if ($match['status'] !== 'menunggu') {
            $issues[] =
                'Ada partai yang sudah berjalan.';
        }
    }

    return array_values(array_unique($issues));
}

try {
    $stmt = $pdo->prepare(
        "SELECT nama
         FROM perkemij_masskenshi_staging.mk_events
         WHERE id = ?
           AND status = 'persiapan'"
    );

    $stmt->execute([B62F_EVENT]);

    if (
        $stmt->fetchColumn() !==
        'SIMULASI MASSKENSHI 2027'
    ) {
        throw new RuntimeException(
            'Event simulasi tidak sesuai.'
        );
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!hash_equals(
            $_SESSION['b62f_csrf'],
            (string)($_POST['csrf'] ?? '')
        )) {
            throw new RuntimeException(
                'Token keamanan tidak valid.'
            );
        }

        if (($_POST['konfirmasi'] ?? '') !== 'FINAL') {
            throw new RuntimeException(
                'Konfirmasi finalisasi diperlukan.'
            );
        }

        $runId = filter_var(
            $_POST['run_id'] ?? null,
            FILTER_VALIDATE_INT,
            [
                'options' => [
                    'min_range' => 1
                ]
            ]
        );

        if (!$runId) {
            throw new RuntimeException(
                'Drawing Run tidak valid.'
            );
        }

        $pdo->beginTransaction();

        // Kunci event terlebih dahulu.
        $stmt = $pdo->prepare(
            "SELECT id
             FROM perkemij_masskenshi_staging.mk_events
             WHERE id = ?
               AND status = 'persiapan'
             FOR UPDATE"
        );

        $stmt->execute([B62F_EVENT]);

        if (!$stmt->fetchColumn()) {
            throw new RuntimeException(
                'Event tidak tersedia.'
            );
        }

        // Kunci run yang akan difinalisasi.
        $stmt = $pdo->prepare(
            "SELECT
                r.*,
                k.status AS status_kelas,
                k.is_active AS kelas_aktif,
                c.format_bagan AS format_kelas,
                c.jumlah_peserta AS jumlah_per_entri
             FROM perkemij_masskenshi_staging.mk_event_drawing_runs r
             JOIN perkemij_masskenshi_staging.mk_event_kelas k
               ON k.id = r.kelas_id
              AND k.event_id = r.event_id
             JOIN perkemij_masskenshi_staging.mk_event_kelas_config c
               ON c.kelas_id = k.id
             WHERE r.id = ?
               AND r.event_id = ?
             FOR UPDATE"
        );

        $stmt->execute([
            $runId,
            B62F_EVENT
        ]);

        $run = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$run) {
            throw new RuntimeException(
                'Drawing tidak ditemukan dalam event ini.'
            );
        }

        if ($run['status'] !== 'draft') {
            throw new RuntimeException(
                'Drawing sudah final atau dibatalkan.'
            );
        }

        $issues = f62validate($pdo, $run);

        if ($issues) {
            throw new RuntimeException(
                'Drawing belum dapat difinalisasi: ' .
                implode('; ', $issues)
            );
        }

        // Finalisasi hanya mengubah status run.
        $stmt = $pdo->prepare(
            "UPDATE
             perkemij_masskenshi_staging.mk_event_drawing_runs
             SET
                status = 'final',
                final_oleh = ?,
                final_pada = NOW()
             WHERE id = ?
               AND event_id = ?
               AND status = 'draft'"
        );

        $stmt->execute([
            $adminId,
            $runId,
            B62F_EVENT
        ]);

        if ($stmt->rowCount() !== 1) {
            throw new RuntimeException(
                'Finalisasi tidak berhasil.'
            );
        }

        $pdo->commit();

        $_SESSION['b62f_notice'] =
            'Drawing berhasil difinalisasi. ' .
            'Run #' . $runId .
            ' sekarang berstatus FINAL.';

        header(
            'Location: ' . basename(__FILE__),
            true,
            303
        );
        exit;
    }

    if (!empty($_SESSION['b62f_notice'])) {
        $notice = $_SESSION['b62f_notice'];
        unset($_SESSION['b62f_notice']);
    }

    $stmt = $pdo->prepare(
        "SELECT
            r.id,
            r.kelas_id,
            r.versi,
            r.status,
            r.jumlah_peserta,
            r.jumlah_slot,
            r.dibuat_pada,
            r.final_pada,
            r.dibuat_oleh,
            r.final_oleh,
            k.nama_kelas
         FROM perkemij_masskenshi_staging.mk_event_drawing_runs r
         JOIN perkemij_masskenshi_staging.mk_event_kelas k
           ON k.id = r.kelas_id
          AND k.event_id = r.event_id
         WHERE r.event_id = ?
           AND r.format_bagan = 'single_elimination'
         ORDER BY r.id DESC"
    );

    $stmt->execute([B62F_EVENT]);
    $runs = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log(
        '[MassKenshi B62F] ' . $e->getMessage()
    );

    $error = $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport"
      content="width=device-width,initial-scale=1">

<title>MassKenshi - Finalisasi Drawing</title>

<style>
*{box-sizing:border-box}
body{
    margin:0;
    padding:28px 15px;
    background:#090f1d;
    color:#eef4ff;
    font-family:Arial,sans-serif
}
main{max-width:1050px;margin:auto}
h1{font-size:29px}
h2{font-size:21px}
p{line-height:1.6}
a{color:#40dfca}
.card{
    background:#19253b;
    border:1px solid #354760;
    border-radius:15px;
    padding:23px;
    margin:17px 0
}
.muted{color:#acc2dc}
.green{color:#38e0a7}
.yellow{color:#ffd16e}
.red{color:#ff8888}
table{
    width:100%;
    border-collapse:collapse
}
th,td{
    padding:13px;
    text-align:left;
    border-bottom:1px solid #354760
}
th{color:#a9c0df}
button{
    background:#d83b57;
    color:#fff;
    border:0;
    border-radius:9px;
    padding:12px 18px;
    cursor:pointer;
    font-weight:bold
}
button:hover{background:#b92b47}
.tag{
    display:inline-block;
    border:1px solid #586e88;
    padding:6px 10px;
    border-radius:20px
}
.final{
    color:#3fe0a7;
    border-color:#278c70
}
.warning{
    border:1px solid #775c34;
    background:#332a20;
    padding:13px;
    border-radius:10px;
    color:#ffd16e
}
.scroll{overflow-x:auto}
@media(max-width:700px){
    h1{font-size:25px}
    th,td{font-size:12px;padding:9px}
}
</style>
</head>
<body>
<main>

<p>
<a href="dashboard_event_v6.php">
    &larr; Dashboard Admin Event
</a>
</p>

<h1>Finalisasi Drawing</h1>

<p class="muted">
    MassKenshi V6 · B6.2F · STAGING ONLY
</p>

<section class="card">
    <h2>SIMULASI MASSKENSHI 2027</h2>

    <p>
        Admin Event dapat menetapkan Drawing
        menjadi FINAL setelah seluruh slot
        dan partai dinyatakan konsisten.
    </p>

    <div class="warning">
        Setelah finalisasi, Drawing tidak bisa
        difinalisasi ulang melalui halaman ini.

        Pengaturan revisi atau pembatalan
        Drawing akan dibuat terpisah
        dengan riwayat versi.
    </div>
</section>

<?php if ($notice): ?>
<section class="card green">
    <?= f62h($notice) ?>
</section>
<?php endif; ?>

<?php if ($error): ?>
<section class="card red">
    <?= f62h($error) ?>
</section>
<?php endif; ?>

<section class="card">
<h2>Daftar Drawing Event</h2>

<div class="scroll">
<table>
<thead>
<tr>
    <th>Kelas</th>
    <th>Run</th>
    <th>Peserta</th>
    <th>Status</th>
    <th>Aksi</th>
</tr>
</thead>
<tbody>

<?php foreach ($runs as $r): ?>
<tr>
<td>
    <strong><?= f62h($r['nama_kelas']) ?></strong>
    <p class="muted">
        Versi <?= (int)$r['versi'] ?>
    </p>
</td>

<td>#<?= (int)$r['id'] ?></td>

<td>
    <?= (int)$r['jumlah_peserta'] ?>
    <p class="muted">
        <?= (int)$r['jumlah_slot'] ?> slot
    </p>
</td>

<td>
    <span class="tag <?= $r['status'] === 'final'
        ? 'final' : 'yellow' ?>">
        <?= f62h(strtoupper($r['status'])) ?>
    </span>
</td>

<td>
<?php if ($r['status'] === 'draft'): ?>

<form method="post"
      onsubmit="return confirm(
          'Finalisasi Drawing ini?'
      )">

<input type="hidden"
       name="csrf"
       value="<?= f62h(
           $_SESSION['b62f_csrf']
       ) ?>">

<input type="hidden"
       name="run_id"
       value="<?= (int)$r['id'] ?>">

<input type="hidden"
       name="konfirmasi"
       value="FINAL">

<button type="submit">
    Finalisasi Drawing
</button>
</form>

<?php elseif ($r['status'] === 'final'): ?>

<span class="green">
    ✓ Sudah Final
</span>

<p class="muted">
    <?= f62h($r['final_pada'] ?: '-') ?>
</p>

<?php else: ?>

<span class="muted">
    Tidak tersedia
</span>

<?php endif; ?>
</td>
</tr>
<?php endforeach; ?>

<?php if (!$runs): ?>
<tr>
<td colspan="5">
    Belum ada Drawing tersimpan.
</td>
</tr>
<?php endif; ?>

</tbody>
</table>
</div>
</section>

<section class="card">
<h2>Alur Selanjutnya</h2>

<p>
    Setelah Drawing berstatus FINAL,
    hasilnya dapat menjadi sumber untuk
    Manajemen Jadwal multi-event.
</p>

<p class="yellow">
    Finalisasi ini belum berarti pertandingan
    sudah berjalan atau hasil telah disahkan.
    Bagan babak lanjutan dan penerusan pemenang
    juga masih memerlukan integrasi.
</p>

<p>
    <a href="bagan_event_b62e.php">
        Lihat Bagan Pertandingan
    </a>
</p>
</section>

<section class="card">
<h2>Perlindungan Data</h2>

<p class="green">
    Finalisasi hanya mengubah status Drawing Run
    pada database staging Event 2.
</p>

<p>
    Tidak ada perubahan pada Drawing, jadwal,
    penilaian, hasil, dan medali PORPROV 2026.
</p>
</section>

</main>
</body>
</html>
