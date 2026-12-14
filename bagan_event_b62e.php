<?php
/**
 * MASSKENSHI V6 - B6.2E
 * BAGAN SINGLE ELIMINATION MULTI-EVENT
 *
 * STAGING ONLY / READ ONLY
 * Tidak mengubah Drawing, jadwal, nilai,
 * pengesahan, atau data pertandingan legacy.
 */

require_once __DIR__ . '/auth_event.php';

header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

function bh62($value): string {
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

function pow62(int $n): bool {
    return $n >= 2 && ($n & ($n - 1)) === 0;
}

const EVENT_62 = 2;

if (
    !isset($pdo) ||
    !($pdo instanceof PDO) ||
    (int)($mkEventId ?? 0) !== EVENT_62 ||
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
$eventName = '';
$brackets = [];

try {
    $s = $pdo->prepare(
        "SELECT nama
         FROM perkemij_masskenshi_staging.mk_events
         WHERE id = ?
           AND status = 'persiapan'"
    );
    $s->execute([EVENT_62]);

    $eventName = (string)($s->fetchColumn() ?: '');

    if ($eventName !== 'SIMULASI MASSKENSHI 2027') {
        throw new RuntimeException(
            'Identitas event staging tidak sesuai.'
        );
    }

    $s = $pdo->prepare(
        "SELECT
            r.id,
            r.kelas_id,
            r.versi,
            r.status,
            r.format_bagan,
            r.jumlah_peserta,
            r.jumlah_slot,
            r.dibuat_pada,
            k.nama_kelas,
            k.jenis
         FROM perkemij_masskenshi_staging.mk_event_drawing_runs r
         JOIN perkemij_masskenshi_staging.mk_event_kelas k
           ON k.id = r.kelas_id
          AND k.event_id = r.event_id
         WHERE r.event_id = ?
           AND r.format_bagan = 'single_elimination'
         ORDER BY r.id DESC
         LIMIT 50"
    );

    $s->execute([EVENT_62]);
    $runs = $s->fetchAll(PDO::FETCH_ASSOC);

    $slotQuery = $pdo->prepare(
        "SELECT
            d.id AS slot_id,
            d.nomor_slot,
            d.pendaftaran_id,
            d.is_bye,
            p.id AS pendaftaran_valid,
            p.nama_tim,
            p.kelas_id AS peserta_kelas_id,
            p.is_active AS peserta_aktif,
            c.nama_kontingen
         FROM perkemij_masskenshi_staging.mk_event_drawing_slots d
         LEFT JOIN perkemij_masskenshi_staging.mk_event_pendaftaran p
           ON p.id = d.pendaftaran_id
          AND p.event_id = ?
         LEFT JOIN perkemij_masskenshi_staging.mk_event_kontingen c
           ON c.id = p.kontingen_id
          AND c.event_id = p.event_id
         WHERE d.drawing_run_id = ?
         ORDER BY d.nomor_slot"
    );

    $matchQuery = $pdo->prepare(
        "SELECT
            kode_partai,
            nomor_partai,
            slot_merah_id,
            slot_putih_id
         FROM perkemij_masskenshi_staging.mk_event_drawing_matches
         WHERE drawing_run_id = ?
           AND babak = 'BABAK_1'
         ORDER BY nomor_partai"
    );

    $memberQuery = $pdo->prepare(
        "SELECT t.nama_lengkap
         FROM perkemij_masskenshi_staging.mk_event_pendaftaran_anggota a
         JOIN perkemij_masskenshi_staging.mk_event_atlet t
           ON t.id = a.atlet_id
          AND t.event_id = a.event_id
          AND t.kontingen_id = a.kontingen_id
         WHERE a.pendaftaran_id = ?
           AND a.event_id = ?
         ORDER BY a.urutan"
    );

    foreach ($runs as $run) {
        $runId = (int)$run['id'];
        $slotCount = (int)$run['jumlah_slot'];
        $issues = [];
        $rounds = [];

        $slotQuery->execute([EVENT_62, $runId]);
        $slots = $slotQuery->fetchAll(PDO::FETCH_ASSOC);

        $matchQuery->execute([$runId]);
        $savedMatches = $matchQuery->fetchAll(PDO::FETCH_ASSOC);

        if (
            !pow62($slotCount) ||
            $slotCount > 64
        ) {
            $issues[] =
                'Jumlah slot tidak memenuhi format 2 sampai 64.';
        }

        if (count($slots) !== $slotCount) {
            $issues[] =
                'Jumlah baris slot berbeda dari data Drawing.';
        }

        if (count($savedMatches) !== intdiv($slotCount, 2)) {
            $issues[] =
                'Jumlah partai babak pertama tidak sesuai.';
        }

        $seenParticipants = [];
        $validParticipants = 0;
        $seenSlotIds = [];

        foreach ($slots as $index => &$slot) {
            $expectedSlot = $index + 1;

            if ((int)$slot['nomor_slot'] !== $expectedSlot) {
                $issues[] =
                    'Nomor slot tidak berurutan.';
            }

            $slotId = (int)$slot['slot_id'];
            $seenSlotIds[$slotId] = true;

            $bye = (int)$slot['is_bye'] === 1;
            $participantId = $slot['pendaftaran_id'];

            $slot['display'] = 'BYE';
            $slot['kontingen'] = '';

            if ($bye) {
                if ($participantId !== null) {
                    $issues[] =
                        'Slot BYE memiliki pendaftaran.';
                }
            } else {
                if (
                    $participantId === null ||
                    $slot['pendaftaran_valid'] === null ||
                    (int)$slot['peserta_kelas_id'] !==
                        (int)$run['kelas_id']
                ) {
                    $issues[] =
                        'Peserta slot tidak cocok dengan kelas/event.';
                } else {
                    $pid = (int)$participantId;

                    if (isset($seenParticipants[$pid])) {
                        $issues[] =
                            'Peserta muncul lebih dari satu kali.';
                    }

                    $seenParticipants[$pid] = true;
                    $validParticipants++;

                    $memberQuery->execute([
                        $pid,
                        EVENT_62
                    ]);

                    $names = $memberQuery->fetchAll(
                        PDO::FETCH_COLUMN
                    );

                    $slot['display'] = $names
                        ? implode(' & ', $names)
                        : (
                            trim((string)$slot['nama_tim']) !== ''
                            ? $slot['nama_tim']
                            : 'Entri #' . $pid
                        );

                    $slot['kontingen'] =
                        (string)($slot['nama_kontingen'] ?? '');

                    if ((int)$slot['peserta_aktif'] !== 1) {
                        $issues[] =
                            'Ada peserta Drawing yang sudah nonaktif.';
                    }
                }
            }
        }
        unset($slot);

        if ($validParticipants !==
            (int)$run['jumlah_peserta']) {
            $issues[] =
                'Jumlah peserta valid berbeda dari Drawing run.';
        }

        // Validasi partai yang disimpan oleh B6.2D.
        foreach ($savedMatches as $index => $match) {
            $a = $slots[$index * 2] ?? null;
            $b = $slots[$index * 2 + 1] ?? null;

            if (
                !$a || !$b ||
                (int)$match['slot_merah_id'] !==
                    (int)$a['slot_id'] ||
                (int)$match['slot_putih_id'] !==
                    (int)$b['slot_id']
            ) {
                $issues[] =
                    'Referensi slot pada partai babak pertama tidak cocok.';
            }
        }

        // Jangan tampilkan bracket seolah valid
        // jika data penyimpanannya tidak konsisten.
        if (!$issues && $slots) {
            $first = [];
            $nextSources = [];

            for ($i = 0; $i < count($slots); $i += 2) {
                $a = $slots[$i];
                $b = $slots[$i + 1];

                $aBye = (int)$a['is_bye'] === 1;
                $bBye = (int)$b['is_bye'] === 1;

                if ($aBye && $bBye) {
                    $issues[] = 'Terdapat partai BYE melawan BYE.';
                    break;
                }

                $number = intdiv($i, 2) + 1;

                $first[] = [
                    'code' => 'R1-' . str_pad(
                        (string)$number,
                        2,
                        '0',
                        STR_PAD_LEFT
                    ),
                    'a' => $a['display'],
                    'b' => $b['display'],
                    'kontingen_a' => $a['kontingen'],
                    'kontingen_b' => $b['kontingen'],
                    'bye_a' => $aBye,
                    'bye_b' => $bBye
                ];

                if ($aBye || $bBye) {
                    $nextSources[] = $aBye
                        ? $b['display']
                        : $a['display'];
                } else {
                    $nextSources[] =
                        'Pemenang R1-' . $number;
                }
            }

            if (!$issues) {
                $rounds[] = [
                    'title' => 'Babak 1',
                    'matches' => $first
                ];

                $roundNumber = 2;

                while (count($nextSources) >= 2) {
                    $matches = [];
                    $future = [];

                    for (
                        $i = 0;
                        $i < count($nextSources);
                        $i += 2
                    ) {
                        $number = intdiv($i, 2) + 1;

                        $matches[] = [
                            'code' => 'R' . $roundNumber .
                                '-' . $number,
                            'a' => $nextSources[$i],
                            'b' => $nextSources[$i + 1],
                            'kontingen_a' => '',
                            'kontingen_b' => '',
                            'bye_a' => false,
                            'bye_b' => false
                        ];

                        $future[] =
                            'Pemenang R' .
                            $roundNumber . '-' . $number;
                    }

                    $title = count($matches) === 1
                        ? 'Final'
                        : (
                            count($matches) === 2
                            ? 'Semifinal'
                            : 'Babak ' . $roundNumber
                        );

                    $rounds[] = [
                        'title' => $title,
                        'matches' => $matches
                    ];

                    $nextSources = $future;
                    $roundNumber++;
                }
            }
        }

        $brackets[] = [
            'run' => $run,
            'issues' => array_values(array_unique($issues)),
            'rounds' => $issues ? [] : $rounds
        ];
    }

} catch (Throwable $e) {
    error_log('[MassKenshi B62E] ' . $e->getMessage());

    $error =
        'Bagan gagal dibaca. Periksa struktur staging ' .
        'dan log error PHP.';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>MassKenshi V6 - Bagan Pertandingan</title>
<style>
*{box-sizing:border-box}
body{
    margin:0;
    padding:26px 15px;
    background:#090f1d;
    color:#edf4ff;
    font-family:Arial,sans-serif
}
main{max-width:1400px;margin:auto}
h1{font-size:30px}
h2{font-size:21px}
h3{font-size:17px}
p{line-height:1.65}
a{color:#40dfca}
.card{
    background:#19253b;
    border:1px solid #354760;
    border-radius:15px;
    padding:23px;
    margin:17px 0
}
.muted{color:#adc3df}
.yellow{color:#ffd16e}
.red{color:#ff8585}
.green{color:#39e0a5}
.controls{
    display:flex;
    justify-content:space-between;
    align-items:center;
    flex-wrap:wrap;
    gap:12px
}
button{
    background:#d93b57;
    color:white;
    font-weight:bold;
    border:0;
    border-radius:8px;
    padding:12px 18px;
    cursor:pointer
}
.bracket{
    display:flex;
    gap:14px;
    overflow-x:auto;
    padding:10px 2px 20px
}
.round{
    flex:0 0 260px;
    min-width:260px
}
.round-title{
    padding:12px;
    font-weight:bold;
    color:#47e3cc;
    text-align:center
}
.match{
    background:#101b2d;
    border:1px solid #435875;
    border-radius:12px;
    overflow:hidden;
    margin:13px 0
}
.match-title{
    padding:9px 12px;
    background:#202f48;
    color:#a8bfda;
    font-size:12px
}
.slot{
    padding:14px;
    border-top:1px solid #344962;
    min-height:58px;
    overflow-wrap:anywhere;
    font-size:13px
}
.slot small{
    display:block;
    margin-top:5px;
    color:#a5bad7
}
.bye{color:#ffd16e}
.warning{
    padding:12px;
    margin:10px 0;
    border:1px solid #815e37;
    border-radius:8px;
    color:#ffd16e
}
.tag{
    display:inline-block;
    border:1px solid #536981;
    padding:6px 10px;
    border-radius:20px;
    font-size:12px
}
@media print{
    body{
        background:white;
        color:black;
        padding:0
    }
    .card{
        background:white;
        color:black;
        border-color:#999;
        break-inside:avoid
    }
    .bracket{overflow:visible}
    .round{flex-basis:230px;min-width:230px}
    .match{background:white;color:black;border-color:#888}
    .match-title{background:#eee;color:black}
    .slot{border-color:#bbb}
    .round-title,.muted,.yellow,.green{color:black}
    .controls button,.back-link{display:none}
    @page{size:A3 landscape;margin:10mm}
}
</style>
</head>
<body>
<main>

<p class="back-link">
<a href="dashboard_event_v6.php">
    &larr; Dashboard Admin Event
</a>
</p>

<div class="controls">
    <div>
        <h1>Bagan Pertandingan</h1>
        <p class="muted">
            MassKenshi V6 · B6.2E · STAGING
        </p>
    </div>
    <button type="button" onclick="window.print()">
        Cetak Bagan
    </button>
</div>

<section class="card">
    <h2><?= bh62($eventName ?: 'Event simulasi') ?></h2>
    <p class="yellow">
        Bagan ini membaca hasil Drawing yang tersimpan.
        Pemenang pertandingan belum dihitung dari skor.
        Status Drawing masih draft.
    </p>
</section>

<?php if ($error): ?>
<section class="card red">
    <?= bh62($error) ?>
</section>
<?php else: ?>

<?php foreach ($brackets as $bracket): ?>
<?php
    $run = $bracket['run'];
    $issues = $bracket['issues'];
?>

<section class="card">
    <h2><?= bh62($run['nama_kelas']) ?></h2>

    <p class="muted">
        Run #<?= (int)$run['id'] ?>
        · Versi <?= (int)$run['versi'] ?>
        · Status <?= bh62($run['status']) ?>
        · <?= (int)$run['jumlah_peserta'] ?> peserta
        · <?= (int)$run['jumlah_slot'] ?> slot
    </p>

    <?php if ($issues): ?>
        <p class="red">
            Struktur Drawing belum konsisten.
            Bagan tidak ditampilkan untuk mencegah
            kesalahan pertandingan.
        </p>

        <?php foreach ($issues as $issue): ?>
            <div class="warning">
                <?= bh62($issue) ?>
            </div>
        <?php endforeach; ?>

    <?php else: ?>

        <div class="bracket">
        <?php foreach ($bracket['rounds'] as $round): ?>
            <div class="round">
                <div class="round-title">
                    <?= bh62($round['title']) ?>
                </div>

                <?php foreach ($round['matches'] as $match): ?>
                <div class="match">
                    <div class="match-title">
                        <?= bh62($match['code']) ?>
                    </div>

                    <div class="slot <?= $match['bye_a']
                        ? 'bye' : '' ?>">
                        <?= bh62($match['a']) ?>
                        <?php if ($match['kontingen_a']): ?>
                        <small>
                            <?= bh62($match['kontingen_a']) ?>
                        </small>
                        <?php endif; ?>
                    </div>

                    <div class="slot <?= $match['bye_b']
                        ? 'bye' : '' ?>">
                        <?= bh62($match['b']) ?>
                        <?php if ($match['kontingen_b']): ?>
                        <small>
                            <?= bh62($match['kontingen_b']) ?>
                        </small>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endforeach; ?>
        </div>

        <p class="yellow">
            Nama yang lolos karena BYE merupakan
            hasil turunan tampilan, bukan hasil
            pertandingan yang sudah disahkan.
            Babak berikutnya masih berupa placeholder.
        </p>

    <?php endif; ?>
</section>

<?php endforeach; ?>

<?php if (!$brackets): ?>
<section class="card">
    <h2>Belum ada Drawing Single Elimination</h2>
    <p>
        Belum ditemukan Drawing tersimpan untuk
        event simulasi ini. Buat Drawing draft
        terlebih dahulu melalui B6.2D.
    </p>
</section>
<?php endif; ?>

<?php endif; ?>

<section class="card">
    <h2>Pengamanan Multi-Event</h2>
    <p>
        Bagan ditampilkan dari tabel
        <strong>mk_event_drawing_*</strong>
        pada database staging, dan dibatasi
        berdasarkan Event ID akun yang login.
    </p>
    <p class="yellow">
        Tidak ada fitur mengubah hasil, memilih
        pemenang, reset Drawing, atau finalisasi
        pada halaman ini.
    </p>
    <p>
        Drawing PORPROV 2026 dan sistem penilaian
        lama tidak menjadi sumber hasil bagan ini.
    </p>
</section>

</main>
</body>
</html>
