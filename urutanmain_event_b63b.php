<?php
/**
 * MASSKENSHI V6 - B6.3B
 * URUTAN MAIN PER COURT - MULTI-EVENT
 *
 * Staging Event 2, read-only.
 * Tidak mengubah jadwal, skor, bagan,
 * pengesahan, atau database legacy.
 */

require_once __DIR__ . '/auth_event.php';

header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

date_default_timezone_set('Asia/Jakarta');

const U63_EVENT = 2;
const U63_DB = 'perkemij_masskenshi_staging';

function u63h($value): string {
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

function u63date($value): bool {
    if (!is_string($value) ||
        !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
        return false;
    }

    $d = DateTimeImmutable::createFromFormat(
        '!Y-m-d',
        $value
    );

    return $d !== false && $d->format('Y-m-d') === $value;
}

if (
    !isset($pdo) ||
    !($pdo instanceof PDO) ||
    (int)($mkEventId ?? 0) !== U63_EVENT ||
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

$event = null;
$error = '';
$days = [];
$groups = [];
$total = 0;
$selectedDay = '';
$now = new DateTimeImmutable(
    'now',
    new DateTimeZone('Asia/Jakarta')
);

try {
    // Identitas event harus cocok dengan sesi.
    $stmt = $pdo->prepare(
        "SELECT
            id, nama, status,
            tanggal_mulai, tanggal_selesai
         FROM perkemij_masskenshi_staging.mk_events
         WHERE id = ?
         LIMIT 1"
    );

    $stmt->execute([U63_EVENT]);
    $event = $stmt->fetch(PDO::FETCH_ASSOC);

    if (
        !$event ||
        $event['nama'] !== 'SIMULASI MASSKENSHI 2027'
    ) {
        throw new RuntimeException(
            'Identitas event simulasi tidak cocok.'
        );
    }

    // Hari yang benar-benar memiliki jadwal.
    $stmt = $pdo->prepare(
        "SELECT DISTINCT DATE(j.mulai) AS hari
         FROM perkemij_masskenshi_staging.mk_event_jadwal j
         JOIN perkemij_masskenshi_staging.mk_event_drawing_runs r
           ON r.id = j.drawing_run_id
          AND r.event_id = j.event_id
         JOIN perkemij_masskenshi_staging.mk_event_drawing_matches m
           ON m.id = j.match_id
          AND m.drawing_run_id = r.id
         WHERE j.event_id = ?
           AND j.is_active = 1
           AND r.status = 'final'
           AND r.format_bagan = 'single_elimination'
         ORDER BY hari"
    );

    $stmt->execute([U63_EVENT]);
    $days = $stmt->fetchAll(PDO::FETCH_COLUMN);

    // Jika tidak memilih hari, gunakan hari
    // terjadwal pertama yang belum lewat.
    $requested = (string)($_GET['hari'] ?? '');

    if ($requested !== '') {
        if (
            !u63date($requested) ||
            !in_array($requested, $days, true)
        ) {
            throw new RuntimeException(
                'Tanggal yang diminta tidak tersedia.'
            );
        }

        $selectedDay = $requested;

    } elseif ($days) {
        $selectedDay = $days[0];

        foreach ($days as $day) {
            if ($day >= $now->format('Y-m-d')) {
                $selectedDay = $day;
                break;
            }
        }
    }

    if ($selectedDay !== '') {

        /*
         * Ambil jadwal beserta peserta.
         * Semua tabel berasal dari staging.
         *
         * Join ke run, match, kelas, slot,
         * dan pendaftaran menjaga agar
         * pertandingan sesuai event.
         */
        $stmt = $pdo->prepare(
            "SELECT
                j.id AS jadwal_id,
                j.match_id,
                j.court_no,
                j.mulai,
                j.durasi_menit,
                m.kode_partai,
                m.babak,
                m.status AS status_partai,
                r.id AS run_id,
                k.nama_kelas,

                pa.id AS peserta_merah_id,
                pb.id AS peserta_putih_id,

                pa.nama_tim AS tim_merah,
                pb.nama_tim AS tim_putih,

                ca.nama_kontingen AS kontingen_merah,
                cb.nama_kontingen AS kontingen_putih

             FROM perkemij_masskenshi_staging.mk_event_jadwal j

             JOIN perkemij_masskenshi_staging.mk_event_drawing_runs r
               ON r.id = j.drawing_run_id
              AND r.event_id = j.event_id

             JOIN perkemij_masskenshi_staging.mk_event_drawing_matches m
               ON m.id = j.match_id
              AND m.drawing_run_id = r.id

             JOIN perkemij_masskenshi_staging.mk_event_kelas k
               ON k.id = r.kelas_id
              AND k.event_id = r.event_id

             JOIN perkemij_masskenshi_staging.mk_event_drawing_slots sa
               ON sa.id = m.slot_merah_id
              AND sa.drawing_run_id = r.id
              AND sa.is_bye = 0

             JOIN perkemij_masskenshi_staging.mk_event_drawing_slots sb
               ON sb.id = m.slot_putih_id
              AND sb.drawing_run_id = r.id
              AND sb.is_bye = 0

             JOIN perkemij_masskenshi_staging.mk_event_pendaftaran pa
               ON pa.id = sa.pendaftaran_id
              AND pa.event_id = r.event_id
              AND pa.kelas_id = r.kelas_id

             JOIN perkemij_masskenshi_staging.mk_event_pendaftaran pb
               ON pb.id = sb.pendaftaran_id
              AND pb.event_id = r.event_id
              AND pb.kelas_id = r.kelas_id

             JOIN perkemij_masskenshi_staging.mk_event_kontingen ca
               ON ca.id = pa.kontingen_id
              AND ca.event_id = pa.event_id

             JOIN perkemij_masskenshi_staging.mk_event_kontingen cb
               ON cb.id = pb.kontingen_id
              AND cb.event_id = pb.event_id

             WHERE j.event_id = ?
               AND j.is_active = 1
               AND DATE(j.mulai) = ?
               AND r.status = 'final'
               AND r.format_bagan = 'single_elimination'
               AND m.babak = 'BABAK_1'

             ORDER BY j.court_no, j.mulai, j.id"
        );

        $stmt->execute([
            U63_EVENT,
            $selectedDay
        ]);

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Siapkan nama-nama atlet dalam satu query
        // agar tidak melakukan query per partai.
        $registrationIds = [];

        foreach ($rows as $row) {
            $registrationIds[] =
                (int)$row['peserta_merah_id'];
            $registrationIds[] =
                (int)$row['peserta_putih_id'];
        }

        $registrationIds = array_values(
            array_unique($registrationIds)
        );

        $names = [];

        if ($registrationIds) {
            $marks = implode(
                ',',
                array_fill(
                    0,
                    count($registrationIds),
                    '?'
                )
            );

            $stmt = $pdo->prepare(
                "SELECT
                    a.pendaftaran_id,
                    t.nama_lengkap
                 FROM perkemij_masskenshi_staging.mk_event_pendaftaran_anggota a
                 JOIN perkemij_masskenshi_staging.mk_event_pendaftaran p
                   ON p.id = a.pendaftaran_id
                  AND p.event_id = a.event_id
                  AND p.kontingen_id = a.kontingen_id
                 JOIN perkemij_masskenshi_staging.mk_event_atlet t
                   ON t.id = a.atlet_id
                  AND t.event_id = a.event_id
                  AND t.kontingen_id = a.kontingen_id
                 WHERE a.event_id = ?
                   AND a.pendaftaran_id IN ($marks)
                 ORDER BY a.pendaftaran_id, a.urutan"
            );

            $stmt->execute(array_merge(
                [U63_EVENT],
                $registrationIds
            ));

            foreach (
                $stmt->fetchAll(PDO::FETCH_ASSOC) as $athlete
            ) {
                $pid = (int)$athlete['pendaftaran_id'];
                $names[$pid][] =
                    (string)$athlete['nama_lengkap'];
            }
        }

        // Kelompokkan jadwal menurut Court.
        foreach ($rows as $row) {
            $court = (int)$row['court_no'];

            $redId = (int)$row['peserta_merah_id'];
            $whiteId = (int)$row['peserta_putih_id'];

            $row['merah'] = implode(
                ' & ',
                $names[$redId] ?? []
            ) ?: (
                $row['tim_merah'] ?:
                'Entri #' . $redId
            );

            $row['putih'] = implode(
                ' & ',
                $names[$whiteId] ?? []
            ) ?: (
                $row['tim_putih'] ?:
                'Entri #' . $whiteId
            );

            $start = new DateTimeImmutable(
                $row['mulai'],
                new DateTimeZone('Asia/Jakarta')
            );

            $finish = $start->modify(
                '+' . (int)$row['durasi_menit'] . ' minutes'
            );

            $row['start'] = $start;
            $row['finish'] = $finish;
            $row['jam'] = $start->format('H:i');
            $row['selesai'] = $finish->format('H:i');

            $groups[$court][] = $row;
            $total++;
        }

        ksort($groups);

        // Status berdasarkan JAM RENCANA.
        // Bukan status realisasi pertandingan.
        foreach ($groups as $court => &$courtRows) {

            $nextIndex = null;

            foreach ($courtRows as $i => $row) {
                if ($row['start'] > $now) {
                    $nextIndex = $i;
                    break;
                }
            }

            foreach ($courtRows as $i => &$row) {
                if (
                    $now >= $row['start'] &&
                    $now < $row['finish']
                ) {
                    $row['display_status'] =
                        'Jadwal berlangsung';
                    $row['css_status'] = 'playing';

                } elseif ($now >= $row['finish']) {
                    $row['display_status'] =
                        'Waktu rencana terlewati';
                    $row['css_status'] = 'past';

                } elseif ($nextIndex === $i) {
                    $row['display_status'] =
                        'Berikutnya';
                    $row['css_status'] = 'next';

                } else {
                    $row['display_status'] =
                        'Menunggu';
                    $row['css_status'] = 'waiting';
                }
            }
            unset($row);
        }
        unset($courtRows);
    }

} catch (Throwable $e) {
    error_log(
        '[MassKenshi B63B] ' . $e->getMessage()
    );

    $error =
        'Gagal membaca urutan main. ' .
        'Periksa jadwal, Drawing final, ' .
        'dan log PHP.';
}

?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport"
      content="width=device-width,initial-scale=1">

<title>MassKenshi V6 - Urutan Main</title>

<style>
:root{
    --bg:#090f1d;
    --panel:#18253b;
    --border:#344860;
    --muted:#aabfdb;
    --teal:#39ddbd;
    --gold:#ffd16e;
}
*{box-sizing:border-box}
body{
    margin:0;
    padding:25px 15px;
    color:#edf4ff;
    background:var(--bg);
    font-family:Arial,sans-serif;
}
main{max-width:1350px;margin:auto}
h1{font-size:30px;margin-bottom:8px}
h2{font-size:21px}
p{line-height:1.6}
a{color:#41dfca}
.muted{color:var(--muted)}
.gold{color:var(--gold)}
.green{color:#39e0a5}
.red{color:#ff8585}
.toolbar{
    display:flex;
    align-items:center;
    justify-content:space-between;
    flex-wrap:wrap;
    gap:16px;
    margin-bottom:20px;
}
.actions{
    display:flex;
    flex-wrap:wrap;
    gap:9px;
}
button,select{
    border:1px solid #516883;
    background:#14243a;
    color:white;
    border-radius:9px;
    padding:11px 15px;
    font:inherit;
}
button{
    cursor:pointer;
    font-weight:bold;
    background:#176f69;
}
.card{
    border:1px solid var(--border);
    background:var(--panel);
    border-radius:15px;
    padding:23px;
    margin:16px 0;
}
.summary{
    display:flex;
    gap:10px;
    flex-wrap:wrap;
    margin-top:15px;
}
.chip{
    display:inline-block;
    font-size:12px;
    border:1px solid #526a85;
    border-radius:30px;
    padding:7px 11px;
}
.court-grid{
    display:grid;
    grid-template-columns:repeat(
        auto-fit,minmax(320px,1fr)
    );
    gap:17px;
}
.court{
    border:1px solid #38516c;
    border-radius:17px;
    overflow:hidden;
    background:#132036;
}
.court-header{
    padding:18px;
    background:#21344e;
    display:flex;
    align-items:center;
    justify-content:space-between;
}
.court-header h2{
    margin:0;
    font-size:21px;
}
.match{
    margin:13px;
    border:1px solid #3d536b;
    border-left:5px solid #718398;
    background:#17273d;
    border-radius:12px;
    padding:16px;
}
.match.playing{
    border-left-color:#38e0a5;
    background:#143b38;
}
.match.next{
    border-left-color:#4da6ff;
    background:#172c48;
}
.match.past{
    border-left-color:#8a93a4;
    opacity:.8;
}
.match.waiting{
    border-left-color:#e4b755;
}
.match-top{
    display:flex;
    justify-content:space-between;
    align-items:center;
    flex-wrap:wrap;
    gap:9px;
    margin-bottom:12px;
}
.time{
    font-size:15px;
    font-weight:800;
}
.status{
    font-size:11px;
    border:1px solid #5d7895;
    border-radius:20px;
    padding:6px 9px;
    font-weight:bold;
}
.class-name{
    font-size:12px;
    color:#a8bedc;
    margin:10px 0;
}
.player{
    display:flex;
    gap:10px;
    align-items:flex-start;
    margin:8px 0;
    font-size:14px;
    font-weight:bold;
    overflow-wrap:anywhere;
}
.corner{
    width:22px;
    height:22px;
    border-radius:5px;
    flex-shrink:0;
}
.corner.red{background:#dc405c}
.corner.white{
    background:#f1f5f9;
    border:1px solid #92a0b3;
}
.player small{
    font-weight:normal;
    color:#aac1df;
    display:block;
    margin-top:5px;
}
.vs{
    margin:7px 0 7px 32px;
    color:#ffcf75;
    font-size:11px;
    font-weight:bold;
}
.empty{
    padding:23px;
    text-align:center;
    color:var(--muted);
}
@media(max-width:560px){
    h1{font-size:25px}
    .court-grid{grid-template-columns:1fr}
    .card{padding:17px}
}
@media print{
    body{
        background:white;
        color:black;
        padding:0;
    }
    .no-print{display:none!important}
    .card,.court,.match{
        background:white!important;
        color:black!important;
        border-color:#999;
    }
    .court-header{background:#eee;color:black}
    .class-name,.muted,.player small{
        color:#444;
    }
    .court-grid{
        display:block;
    }
    .court{
        margin-bottom:18px;
        break-inside:avoid;
    }
    .match{break-inside:avoid}
    @page{size:A4 landscape;margin:10mm}
}
</style>
</head>

<body>
<main>

<p class="no-print">
<a href="dashboard_event_v6.php">
    &larr; Dashboard Admin Event
</a>
</p>

<div class="toolbar">
    <div>
        <h1>Urutan Main Pertandingan</h1>
        <p class="muted">
            MassKenshi V6 · B6.3B · STAGING
        </p>
    </div>

    <div class="actions no-print">
        <button type="button"
                onclick="location.reload()">
            ↻ Refresh
        </button>

        <button type="button"
                onclick="window.print()">
            Cetak Urutan Main
        </button>
    </div>
</div>

<section class="card">
    <h2><?= u63h(
        $event['nama'] ?? 'Event Simulasi'
    ) ?></h2>

    <p class="muted">
        Tanggal event:
        <?= u63h(
            $event['tanggal_mulai'] ?? '-'
        ) ?>
        s.d.
        <?= u63h(
            $event['tanggal_selesai'] ?? '-'
        ) ?>
    </p>

    <div class="summary">
        <span class="chip">
            <?= count($groups) ?> Court terjadwal
        </span>

        <span class="chip">
            <?= $total ?> Partai
        </span>

        <span class="chip">
            Waktu sistem:
            <?= u63h($now->format('d-m-Y H:i')) ?> WIB
        </span>
    </div>

    <p class="gold">
        Status warna mengikuti jam rencana.
        Belum menunjukkan realisasi pertandingan
        atau hasil input wasit.
    </p>
</section>

<?php if ($error): ?>

<section class="card red">
    <?= u63h($error) ?>
</section>

<?php else: ?>

<section class="card no-print">
    <form method="get">
        <label for="hari">
            <strong>Pilih Hari Pertandingan</strong>
        </label>

        <div class="actions" style="margin-top:10px">
            <select name="hari" id="hari">
                <?php foreach ($days as $day): ?>
                    <option
                        value="<?= u63h($day) ?>"
                        <?= $day === $selectedDay
                            ? 'selected' : '' ?>>
                        <?= u63h($day) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <button type="submit"
                <?= !$days ? 'disabled' : '' ?>>
                Tampilkan
            </button>
        </div>
    </form>
</section>

<?php if ($selectedDay): ?>
<h2>
    Jadwal <?= u63h($selectedDay) ?>
</h2>
<?php endif; ?>

<div class="court-grid">

<?php foreach ($groups as $courtNo => $rows): ?>

<section class="court">

    <div class="court-header">
        <h2>
            COURT <?= (int)$courtNo ?>
        </h2>

        <span class="chip">
            <?= count($rows) ?> Partai
        </span>
    </div>

    <?php foreach ($rows as $index => $r): ?>

    <article class="match <?= u63h(
        $r['css_status']
    ) ?>">

        <div class="match-top">
            <div class="time">
                <?= u63h($r['jam']) ?>
                –
                <?= u63h($r['selesai']) ?>
            </div>

            <span class="status">
                <?= u63h($r['display_status']) ?>
            </span>
        </div>

        <div class="class-name">
            Urutan <?= $index + 1 ?>
            ·
            <?= u63h($r['kode_partai']) ?>
            ·
            <?= u63h($r['nama_kelas']) ?>
        </div>

        <div class="player">
            <span class="corner red"></span>

            <div>
                <?= u63h($r['merah']) ?>

                <small>
                    <?= u63h(
                        $r['kontingen_merah']
                    ) ?>
                </small>
            </div>
        </div>

        <div class="vs">VS</div>

        <div class="player">
            <span class="corner white"></span>

            <div>
                <?= u63h($r['putih']) ?>

                <small>
                    <?= u63h(
                        $r['kontingen_putih']
                    ) ?>
                </small>
            </div>
        </div>

    </article>

    <?php endforeach; ?>

</section>

<?php endforeach; ?>

</div>

<?php if (!$groups): ?>

<section class="card empty">
    <h2>Belum Ada Jadwal</h2>

    <p>
        Tidak ditemukan pertandingan terjadwal
        pada hari yang dipilih.
    </p>

    <p>
        Buat jadwal dari Drawing final
        menggunakan Manajemen Jadwal B6.3A.
    </p>

    <p class="no-print">
        <a href="jadwal_event_b63a.php">
            Buka Manajemen Jadwal
        </a>
    </p>
</section>

<?php endif; ?>

<?php endif; ?>

<section class="card">
    <h2>Informasi Status</h2>

    <p>
        <strong class="green">
            Jadwal berlangsung:
        </strong>
        waktu sekarang berada dalam rentang
        jadwal rencana pertandingan.
    </p>

    <p>
        <strong style="color:#75b9ff">
            Berikutnya:
        </strong>
        pertandingan mendatang paling awal
        pada Court tersebut.
    </p>

    <p>
        <strong class="gold">
            Menunggu:
        </strong>
        pertandingan lain yang dijadwalkan
        setelah partai berikutnya.
    </p>

    <p>
        <strong class="muted">
            Waktu rencana terlewati:
        </strong>
        jam rencana telah berlalu,
        tetapi belum berarti pertandingan selesai.
    </p>
</section>

<section class="card">
    <h2>Perlindungan Data</h2>

    <p>
        Halaman ini hanya membaca data
        jadwal dan Drawing final dari
        database staging Event 2.
    </p>

    <p class="gold">
        Tidak ada tombol mengubah hasil,
        menetapkan pemenang, atau mengesahkan
        pertandingan.
    </p>

    <p>
        Jadwal PORPROV 2026 tidak diubah.
    </p>
</section>

</main>
</body>
</html>
