<?php
/**
 * MASSKENSHI V6 - B6.3A
 * JADWAL MULTI-EVENT - STAGING EVENT 2
 * Jadwal manual, edit, soft delete,
 * deteksi bentrok Court dan jeda atlet.
 */

require_once __DIR__ . '/auth_event.php';

header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

date_default_timezone_set('Asia/Jakarta');

function jh($v): string {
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
    ($mkEventUser['role'] ?? '') !== 'admin_event' ||
    (int)($_SESSION['mke_user_id'] ?? 0) < 1
) {
    http_response_code(403);
    exit('Akses Admin Event simulasi diperlukan.');
}

$pdo->setAttribute(
    PDO::ATTR_ERRMODE,
    PDO::ERRMODE_EXCEPTION
);

if (empty($_SESSION['b63_csrf'])) {
    $_SESSION['b63_csrf'] = bin2hex(random_bytes(32));
}

$error = '';
$success = '';
$matches = [];
$schedules = [];
$athletes = [];
$event = null;

try {
    $stmt = $pdo->prepare(
        "SELECT id, nama, status, tanggal_mulai,
                tanggal_selesai
         FROM perkemij_masskenshi_staging.mk_events
         WHERE id = ?"
    );
    $stmt->execute([2]);
    $event = $stmt->fetch(PDO::FETCH_ASSOC);

    if (
        !$event ||
        $event['nama'] !== 'SIMULASI MASSKENSHI 2027' ||
        $event['status'] !== 'persiapan'
    ) {
        throw new RuntimeException(
            'Event simulasi tidak sesuai.'
        );
    }

    /*
     * Hanya partai dari Drawing FINAL.
     * Slot BYE dikecualikan karena bukan
     * pertandingan yang dimainkan.
     */
    $sqlMatches = "
        SELECT
            m.id AS match_id,
            m.drawing_run_id,
            m.kode_partai,
            m.babak,
            m.status AS match_status,
            k.nama_kelas,
            a.pendaftaran_id AS peserta_a,
            b.pendaftaran_id AS peserta_b,
            pa.nama_tim AS tim_a,
            pb.nama_tim AS tim_b
        FROM perkemij_masskenshi_staging.mk_event_drawing_matches m
        JOIN perkemij_masskenshi_staging.mk_event_drawing_runs r
          ON r.id = m.drawing_run_id
        JOIN perkemij_masskenshi_staging.mk_event_kelas k
          ON k.id = r.kelas_id
         AND k.event_id = r.event_id
        JOIN perkemij_masskenshi_staging.mk_event_drawing_slots a
          ON a.id = m.slot_merah_id
         AND a.drawing_run_id = r.id
        JOIN perkemij_masskenshi_staging.mk_event_drawing_slots b
          ON b.id = m.slot_putih_id
         AND b.drawing_run_id = r.id
        JOIN perkemij_masskenshi_staging.mk_event_pendaftaran pa
          ON pa.id = a.pendaftaran_id
         AND pa.event_id = r.event_id
         AND pa.kelas_id = r.kelas_id
        JOIN perkemij_masskenshi_staging.mk_event_pendaftaran pb
          ON pb.id = b.pendaftaran_id
         AND pb.event_id = r.event_id
         AND pb.kelas_id = r.kelas_id
        WHERE r.event_id = ?
          AND r.status = 'final'
          AND r.format_bagan = 'single_elimination'
          AND m.babak = 'BABAK_1'
          AND m.status = 'menunggu'
          AND a.is_bye = 0
          AND b.is_bye = 0
          AND pa.is_active = 1
          AND pb.is_active = 1
        ORDER BY r.id, m.nomor_partai
    ";

    $stmt = $pdo->prepare($sqlMatches);
    $stmt->execute([2]);

    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $m) {
        $matches[(int)$m['match_id']] = $m;
    }

    // Daftar atlet pada pendaftaran event.
    $stmt = $pdo->prepare(
        "SELECT a.pendaftaran_id, a.atlet_id,
                t.nama_lengkap, t.is_active
         FROM perkemij_masskenshi_staging.mk_event_pendaftaran_anggota a
         JOIN perkemij_masskenshi_staging.mk_event_atlet t
           ON t.id = a.atlet_id
          AND t.event_id = a.event_id
          AND t.kontingen_id = a.kontingen_id
         JOIN perkemij_masskenshi_staging.mk_event_pendaftaran p
           ON p.id = a.pendaftaran_id
          AND p.event_id = a.event_id
          AND p.kontingen_id = a.kontingen_id
         WHERE a.event_id = ?
           AND p.is_active = 1
         ORDER BY a.urutan"
    );

    $stmt->execute([2]);

    $registrationAthletes = [];
    $registrationNames = [];

    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $a) {
        $pid = (int)$a['pendaftaran_id'];

        $registrationAthletes[$pid][] =
            (int)$a['atlet_id'];

        $registrationNames[$pid][] =
            (string)$a['nama_lengkap'];
    }

    foreach ($matches as $id => &$m) {
        $pa = (int)$m['peserta_a'];
        $pb = (int)$m['peserta_b'];

        $m['display_a'] = implode(
            ' & ',
            $registrationNames[$pa] ?? []
        ) ?: ($m['tim_a'] ?: 'Entri #' . $pa);

        $m['display_b'] = implode(
            ' & ',
            $registrationNames[$pb] ?? []
        ) ?: ($m['tim_b'] ?: 'Entri #' . $pb);

        $athletes[$id] = array_values(
            array_unique(
                array_merge(
                    $registrationAthletes[$pa] ?? [],
                    $registrationAthletes[$pb] ?? []
                )
            )
        );
    }
    unset($m);

    $sqlSchedules = "
        SELECT *
        FROM perkemij_masskenshi_staging.mk_event_jadwal
        WHERE event_id = ?
          AND is_active = 1
        ORDER BY mulai, court_no, id
    ";

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!hash_equals(
            $_SESSION['b63_csrf'],
            (string)($_POST['csrf'] ?? '')
        )) {
            throw new RuntimeException(
                'Token keamanan tidak valid.'
            );
        }

        $action = (string)($_POST['action'] ?? '');
        $matchId = filter_var(
            $_POST['match_id'] ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );

        if (
            !$matchId ||
            !in_array($action, ['save','disable'], true)
        ) {
            throw new RuntimeException(
                'Permintaan tidak valid.'
            );
        }

        if (!isset($matches[$matchId])) {
            throw new RuntimeException(
                'Partai tidak termasuk Drawing final event ini.'
            );
        }

        $pdo->beginTransaction();

        // Serialisasi tindakan penjadwalan
        // pada satu event.
        $lock = $pdo->prepare(
            "SELECT id
             FROM perkemij_masskenshi_staging.mk_events
             WHERE id = ? AND status = 'persiapan'
             FOR UPDATE"
        );
        $lock->execute([2]);

        if (!$lock->fetchColumn()) {
            throw new RuntimeException('Event terkunci.');
        }

        // Periksa ulang validitas partai setelah lock.
        $checkMatch = $pdo->prepare($sqlMatches);
        $checkMatch->execute([2]);

        $fresh = [];
        foreach (
            $checkMatch->fetchAll(PDO::FETCH_ASSOC) as $x
        ) {
            $fresh[(int)$x['match_id']] = $x;
        }

        if (!isset($fresh[$matchId])) {
            throw new RuntimeException(
                'Partai sudah berubah. Muat ulang halaman.'
            );
        }

        $scheduleStmt = $pdo->prepare(
            "SELECT *
             FROM perkemij_masskenshi_staging.mk_event_jadwal
             WHERE event_id = ?
               AND is_active = 1
             FOR UPDATE"
        );
        $scheduleStmt->execute([2]);
        $existing = $scheduleStmt->fetchAll(
            PDO::FETCH_ASSOC
        );

        if ($action === 'disable') {
            $stmt = $pdo->prepare(
                "UPDATE perkemij_masskenshi_staging.mk_event_jadwal
                 SET is_active = 0, diubah_oleh = ?
                 WHERE event_id = ?
                   AND match_id = ?
                   AND is_active = 1"
            );

            $stmt->execute([
                (int)$_SESSION['mke_user_id'],
                2,
                $matchId
            ]);

        } else {
            $court = filter_var(
                $_POST['court_no'] ?? null,
                FILTER_VALIDATE_INT,
                ['options' => [
                    'min_range' => 1,
                    'max_range' => 20
                ]]
            );

            $duration = filter_var(
                $_POST['durasi_menit'] ?? null,
                FILTER_VALIDATE_INT,
                ['options' => [
                    'min_range' => 1,
                    'max_range' => 120
                ]]
            );

            $input = (string)($_POST['mulai'] ?? '');

            if (
                !$court ||
                !$duration ||
                !preg_match(
                    '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/',
                    $input
                )
            ) {
                throw new RuntimeException(
                    'Court, waktu atau durasi tidak valid.'
                );
            }

            $startObject = DateTimeImmutable::createFromFormat(
                '!Y-m-d\TH:i',
                $input,
                new DateTimeZone('Asia/Jakarta')
            );

            $dateErrors = DateTimeImmutable::getLastErrors();

            if (
                !$startObject ||
                ($dateErrors !== false &&
                 ($dateErrors['warning_count'] > 0 ||
                  $dateErrors['error_count'] > 0))
            ) {
                throw new RuntimeException(
                    'Tanggal/jam tidak valid.'
                );
            }

            $start = $startObject->getTimestamp();
            $end = $start + $duration * 60;
            $dateStart = substr($input, 0, 10);

            if (
                $dateStart < substr($event['tanggal_mulai'],0,10) ||
                $dateStart > substr($event['tanggal_selesai'],0,10) ||
                date('Y-m-d', $end - 1) >
                    substr($event['tanggal_selesai'],0,10)
            ) {
                throw new RuntimeException(
                    'Jadwal berada di luar tanggal event.'
                );
            }

            foreach ($existing as $other) {
                $otherId = (int)$other['match_id'];

                if ($otherId === $matchId) {
                    continue;
                }

                $otherStart = strtotime($other['mulai']);
                $otherEnd =
                    $otherStart +
                    (int)$other['durasi_menit'] * 60;

                $overlap =
                    $start < $otherEnd &&
                    $end > $otherStart;

                if (
                    (int)$other['court_no'] === $court &&
                    $overlap
                ) {
                    throw new RuntimeException(
                        'Bentrok waktu di Court ' . $court .
                        ' dengan partai #' . $otherId
                    );
                }

                $sameAthlete = array_intersect(
                    $athletes[$matchId] ?? [],
                    $athletes[$otherId] ?? []
                );

                if ($sameAthlete) {
                    // Wajib ada jeda 30 menit
                    // antarpertandingan atlet yang sama.
                    if (
                        $start < $otherEnd + 1800 &&
                        $end > $otherStart - 1800
                    ) {
                        throw new RuntimeException(
                            'Jeda atlet kurang dari 30 menit ' .
                            'terhadap partai #' . $otherId
                        );
                    }
                }
            }

            $stmt = $pdo->prepare(
                "INSERT INTO
                 perkemij_masskenshi_staging.mk_event_jadwal
                 (
                    event_id, drawing_run_id,
                    match_id, court_no, mulai,
                    durasi_menit, dibuat_oleh,
                    diubah_oleh, is_active
                 )
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)
                 ON DUPLICATE KEY UPDATE
                    court_no = VALUES(court_no),
                    mulai = VALUES(mulai),
                    durasi_menit = VALUES(durasi_menit),
                    diubah_oleh = VALUES(diubah_oleh),
                    is_active = 1"
            );

            $stmt->execute([
                2,
                (int)$fresh[$matchId]['drawing_run_id'],
                $matchId,
                $court,
                $startObject->format('Y-m-d H:i:s'),
                $duration,
                (int)$_SESSION['mke_user_id'],
                (int)$_SESSION['mke_user_id']
            ]);
        }

        $pdo->commit();

        $_SESSION['b63_notice'] =
            $action === 'save'
            ? 'Jadwal berhasil disimpan.'
            : 'Jadwal dinonaktifkan.';

        header('Location: ' . basename(__FILE__), true, 303);
        exit;
    }

    if (isset($_SESSION['b63_notice'])) {
        $success = $_SESSION['b63_notice'];
        unset($_SESSION['b63_notice']);
    }

    $stmt = $pdo->prepare($sqlSchedules);
    $stmt->execute([2]);

    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $schedules[(int)$row['match_id']] = $row;
    }

} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('[MassKenshi B63A] ' . $e->getMessage());
    $error = $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport"
      content="width=device-width,initial-scale=1">
<title>MassKenshi - Jadwal Event V6</title>
<style>
*{box-sizing:border-box}
body{
    margin:0;padding:25px 15px;
    background:#0a1020;color:#f0f5ff;
    font-family:Arial,sans-serif
}
main{max-width:1250px;margin:auto}
h1{font-size:30px}
h2{font-size:20px}
p{line-height:1.6}
a{color:#43ddcd}
.card{
    background:#19263c;
    border:1px solid #344960;
    border-radius:15px;
    padding:22px;margin:17px 0
}
.green{color:#39dfa6}
.yellow{color:#ffd16e}
.red{color:#ff8585}
.muted{color:#acc2de}
.scroll{overflow-x:auto}
table{width:100%;border-collapse:collapse}
th,td{
    text-align:left;padding:12px;
    border-bottom:1px solid #374a63;
    vertical-align:middle
}
th{color:#a9c2e1;font-size:13px}
td{font-size:13px}
input{
    background:#0e192b;color:white;
    border:1px solid #536780;
    border-radius:8px;padding:10px;
    max-width:100%;
    font:inherit
}
input[type=number]{width:75px}
button{
    padding:11px 14px;border:0;
    color:white;border-radius:8px;
    cursor:pointer;font-weight:bold
}
.save{background:#167f74}
.delete{background:#9c3750}
form.actions{
    display:flex;flex-wrap:wrap;
    align-items:center;gap:8px
}
.tag{
    display:inline-block;padding:5px 10px;
    border:1px solid #566e89;
    border-radius:20px
}
@media(max-width:680px){
    th,td{padding:8px}
    h1{font-size:25px}
}
@media print{
    body{background:white;color:black}
    button,.no-print{display:none}
    .card{background:white;color:black}
    input{background:white;color:black;border:0}
}
</style>
</head>
<body>
<main>

<p class="no-print">
<a href="dashboard_event_v6.php">
    &larr; Dashboard Event
</a>
</p>

<h1>Manajemen Jadwal Pertandingan</h1>
<p class="muted">
    MassKenshi V6 · B6.3A · STAGING EVENT 2
</p>

<section class="card">
<h2><?= jh($event['nama'] ?? 'Event Simulasi') ?></h2>

<p class="yellow">
    Hanya partai babak pertama dari Drawing
    Single Elimination berstatus FINAL yang
    dapat dijadwalkan.
</p>

<p>
    Jadwal antar-Court tidak boleh bentrok pada
    Court yang sama. Atlet yang tampil lebih
    dari sekali harus memperoleh jeda minimal
    30 menit.
</p>
</section>

<?php if ($success): ?>
<section class="card green"><?= jh($success) ?></section>
<?php endif; ?>

<?php if ($error): ?>
<section class="card red"><?= jh($error) ?></section>
<?php endif; ?>

<section class="card">
<h2>Daftar Partai dan Pengaturan Jadwal</h2>

<div class="scroll">
<table>
<thead>
<tr>
    <th>Partai</th>
    <th>Peserta</th>
    <th>Hari & Jam</th>
    <th>Court</th>
    <th>Durasi</th>
    <th>Aksi</th>
</tr>
</thead>
<tbody>

<?php foreach ($matches as $m): ?>
<?php
$id = (int)$m['match_id'];
$jadwal = $schedules[$id] ?? null;
?>
<tr>
<td>
    <strong><?= jh($m['kode_partai']) ?></strong>
    <div class="muted">
        <?= jh($m['nama_kelas']) ?>
    </div>
</td>

<td>
    <strong><?= jh($m['display_a']) ?></strong>
    <div class="muted">VS</div>
    <strong><?= jh($m['display_b']) ?></strong>
</td>

<td colspan="4">
<form class="actions" method="post">
<input type="hidden" name="csrf"
 value="<?= jh($_SESSION['b63_csrf']) ?>">
<input type="hidden" name="match_id"
 value="<?= $id ?>">

<input type="datetime-local"
 name="mulai"
 value="<?= jh(
    $jadwal
      ? str_replace(' ','T',substr($jadwal['mulai'],0,16))
      : ($event['tanggal_mulai'] . 'T08:00')
 ) ?>" required>

<label>
    Court
    <input type="number" name="court_no"
     min="1" max="20"
     value="<?= (int)($jadwal['court_no'] ?? 1) ?>"
     required>
</label>

<label>
    Menit
    <input type="number" name="durasi_menit"
     min="1" max="120"
     value="<?= (int)($jadwal['durasi_menit'] ?? 10) ?>"
     required>
</label>

<button type="submit" name="action"
 value="save" class="save">
    <?= $jadwal ? 'Edit Jadwal' : 'Simpan Jadwal' ?>
</button>

<?php if ($jadwal): ?>
<button type="submit" name="action"
 value="disable" class="delete"
 formnovalidate
 onclick="return confirm('Nonaktifkan jadwal ini?')">
    Nonaktifkan
</button>
<?php endif; ?>

</form>
</td>
</tr>

<?php endforeach; ?>

<?php if (!$matches): ?>
<tr>
<td colspan="6">
    Belum ada partai yang dapat dijadwalkan.
    Pastikan Drawing sudah final dan memiliki
    dua peserta yang benar-benar bertanding.
</td>
</tr>
<?php endif; ?>

</tbody>
</table>
</div>
</section>

<section class="card">
<h2>Rekap Jadwal Tersimpan</h2>

<div class="scroll">
<table>
<tr>
    <th>Mulai</th>
    <th>Selesai</th>
    <th>Court</th>
    <th>Partai</th>
    <th>Status</th>
</tr>

<?php foreach ($schedules as $id => $j): ?>
<tr>
<td><?= jh($j['mulai']) ?></td>
<td>
<?php
    echo jh(date(
        'Y-m-d H:i',
        strtotime($j['mulai']) +
        (int)$j['durasi_menit'] * 60
    ));
?>
</td>
<td>Court <?= (int)$j['court_no'] ?></td>
<td>
    <?= jh(
        $matches[$id]['nama_kelas'] ?? '-'
    ) ?>
    ·
    <?= jh(
        $matches[$id]['kode_partai'] ?? '#'.$id
    ) ?>
</td>
<td><span class="tag green">Terjadwal</span></td>
</tr>
<?php endforeach; ?>

<?php if (!$schedules): ?>
<tr>
<td colspan="5">Belum ada jadwal tersimpan.</td>
</tr>
<?php endif; ?>

</table>
</div>

<p class="no-print">
<button class="save" type="button"
 onclick="window.print()">
    Cetak Rekap Jadwal
</button>
</p>
</section>

<section class="card">
<h2>Perlindungan Data</h2>
<p>
    Pengaturan Jadwal ini hanya menyimpan data
    di tabel staging
    <strong>mk_event_jadwal</strong>.
</p>

<p class="yellow">
    Jadwal belum diteruskan ke Urutan Main,
    Layar TV, Input Penilaian, atau Pengesahan.
    Pertandingan yang mendapat BYE tidak dibuat
    sebagai partai yang dimainkan.
</p>

<p>
    Data PORPROV 2026 tetap terpisah dan
    tidak diubah.
</p>
</section>

</main>
</body>
</html>
