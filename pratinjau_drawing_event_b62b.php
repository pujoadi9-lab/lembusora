<?php
/**
 * MASSKENSHI V6 - B6.2B
 * PRATINJAU DRAWING MULTI-EVENT
 *
 * READ ONLY - DATABASE UTAMA
 * Tidak membuat drawing resmi.
 * Tidak mengubah pertandingan lama.
 */

require_once __DIR__ . '/auth_event.php';

header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

function mk62h($v): string {
    return htmlspecialchars(
        (string)($v ?? ''),
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

if (
    !isset($pdo) ||
    !($pdo instanceof PDO) ||
    (int)($mkEventId ?? 0) <= 0 ||
    ($mkEventUser['role'] ?? '') !== 'admin_event'
) {
    http_response_code(403);
    exit('Akses Admin Event diperlukan.');
}

$pdo->setAttribute(
    PDO::ATTR_ERRMODE,
    PDO::ERRMODE_EXCEPTION
);

$eventId = (int)$mkEventId;
$classes = [];
$members = [];
$participants = [];
$error = '';
$eventName = '';

function mk62power(int $n): int {
    $power = 1;

    while ($power < $n) {
        $power *= 2;
    }

    return $power;
}

try {
    $stmt = $pdo->prepare(
        "SELECT nama
         FROM mk_events
         WHERE id = ?
         LIMIT 1"
    );

    $stmt->execute([$eventId]);
    $eventName = (string)(
        $stmt->fetchColumn() ?: ''
    );

    if ($eventName === '') {
        throw new RuntimeException(
            'Event tidak ditemukan.'
        );
    }

    // Kelas dari event login saja.
    $stmt = $pdo->prepare(
        "SELECT
            k.id,
            k.nama_kelas,
            k.kode_kelas,
            k.jenis,
            k.status,
            k.is_active,
            c.format_bagan,
            c.jumlah_peserta
         FROM mk_event_kelas k
         LEFT JOIN mk_event_kelas_config c
           ON c.kelas_id = k.id
         WHERE k.event_id = ?
         ORDER BY k.id"
    );

    $stmt->execute([$eventId]);
    $classes = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Ambil pendaftaran aktif yang mempunyai
    // kelas dan kontingen dari event yang sama.
    $stmt = $pdo->prepare(
        "SELECT
            p.id AS pendaftaran_id,
            p.kelas_id,
            p.nama_tim,
            p.nomor_peserta,
            p.status_verifikasi,
            c.nama_kontingen
         FROM mk_event_pendaftaran p
         JOIN mk_event_kelas k
           ON k.id = p.kelas_id
          AND k.event_id = p.event_id
         JOIN mk_event_kontingen c
           ON c.id = p.kontingen_id
          AND c.event_id = p.event_id
         WHERE p.event_id = ?
           AND p.is_active = 1
         ORDER BY p.kelas_id, p.id"
    );

    $stmt->execute([$eventId]);

    foreach (
        $stmt->fetchAll(PDO::FETCH_ASSOC) as $r
    ) {
        $kelasId = (int)$r['kelas_id'];
        $pendaftaranId = (int)$r['pendaftaran_id'];

        $participants[$kelasId][$pendaftaranId] = $r;
    }

    // Nama anggota tiap pendaftaran.
    // Dibatasi pada event dari sesi.
    $stmt = $pdo->prepare(
        "SELECT
            a.pendaftaran_id,
            a.atlet_id,
            a.urutan,
            t.nama_lengkap,
            t.is_active AS atlet_aktif
         FROM mk_event_pendaftaran_anggota a
         JOIN mk_event_pendaftaran p
           ON p.id = a.pendaftaran_id
          AND p.event_id = a.event_id
          AND p.kontingen_id = a.kontingen_id
         JOIN mk_event_atlet t
           ON t.id = a.atlet_id
          AND t.event_id = p.event_id
          AND t.kontingen_id = p.kontingen_id
         WHERE p.event_id = ?
           AND p.is_active = 1
         ORDER BY a.pendaftaran_id, a.urutan"
    );

    $stmt->execute([$eventId]);

    foreach (
        $stmt->fetchAll(PDO::FETCH_ASSOC) as $a
    ) {
        $members[(int)$a['pendaftaran_id']][] = $a;
    }

    foreach ($participants as &$group) {
        foreach ($group as &$p) {
            $list = $members[
                (int)$p['pendaftaran_id']
            ] ?? [];

            $names = [];

            foreach ($list as $athlete) {
                $names[] = $athlete['nama_lengkap'];
            }

            $p['member_count'] = count($list);
            $p['inactive_member'] = false;

            foreach ($list as $athlete) {
                if ((int)$athlete['atlet_aktif'] !== 1) {
                    $p['inactive_member'] = true;
                }
            }

            $p['display_name'] = $names
                ? implode(' & ', $names)
                : (
                    trim((string)$p['nama_tim']) !== ''
                    ? $p['nama_tim']
                    : 'Entri #' . $p['pendaftaran_id']
                );
        }
        unset($p);
    }
    unset($group);

} catch (Throwable $e) {
    error_log(
        '[MassKenshi B62B] ' . $e->getMessage()
    );

    $error =
        'Pratinjau gagal dibaca. Periksa struktur ' .
        'pendaftaran dan log PHP.';
}

?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">

<title>MassKenshi - Pratinjau Drawing</title>

<style>
*{box-sizing:border-box}
body{
    margin:0;
    padding:28px 15px;
    background:#090f1c;
    color:#edf4ff;
    font-family:Arial,sans-serif
}
main{max-width:1120px;margin:auto}
h1{font-size:30px}
h2{font-size:21px}
h3{font-size:16px}
p{line-height:1.6}
a{color:#40dfcb}
.card{
    background:#19253a;
    border:1px solid #344760;
    border-radius:16px;
    padding:24px;
    margin:16px 0
}
.muted{color:#a9c0dd}
.yellow{color:#ffd16d}
.green{color:#38e2a7}
.red{color:#ff8787}
.stats{
    display:flex;
    flex-wrap:wrap;
    gap:10px;
    margin:12px 0
}
.tag{
    display:inline-block;
    border:1px solid #4b6380;
    border-radius:22px;
    padding:6px 11px;
    font-size:12px
}
.list{
    border:1px solid #364963;
    border-radius:12px;
    overflow:hidden;
    margin:14px 0
}
.entry{
    padding:13px 16px;
    border-bottom:1px solid #364963
}
.entry:last-child{border-bottom:0}
.entry strong{display:block}
.entry small{
    color:#abc0db;
    display:block;
    margin-top:5px
}
.matches{
    display:grid;
    grid-template-columns:repeat(
        2,minmax(0,1fr)
    );
    gap:15px
}
.match{
    background:#101b2d;
    border:1px solid #40536b;
    border-radius:12px;
    overflow:hidden
}
.match-title{
    padding:11px 14px;
    font-size:12px;
    color:#8faacb;
    border-bottom:1px solid #40536b
}
.slot{
    padding:14px;
    min-height:55px;
    border-bottom:1px solid #2d415a
}
.slot:last-child{border-bottom:0}
.bye{color:#ffd16d}
.notice{
    background:#101b2d;
    border-radius:10px;
    padding:13px;
    margin:12px 0
}
@media(max-width:700px){
    .matches{grid-template-columns:1fr}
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

<h1>Pratinjau Drawing & Bagan</h1>

<p class="muted">
    MassKenshi V6 — B6.2B · READ ONLY
</p>

<section class="card">
    <h2><?= mk62h(
        $eventName ?: 'Event belum terbaca'
    ) ?></h2>

    <p>
        Event ID: <strong><?= $eventId ?></strong>
    </p>

    <p class="yellow">
        Ini bukan hasil undian resmi.
        Urutan contoh mengikuti ID pendaftaran,
        bukan hasil pengacakan.
        Tidak ada data yang disimpan atau
        pertandingan yang dijalankan.
    </p>
</section>

<?php if ($error): ?>
<section class="card red">
    <?= mk62h($error) ?>
</section>
<?php else: ?>

<?php foreach ($classes as $class): ?>

<?php
    $classId = (int)$class['id'];

    $data = array_values(
        $participants[$classId] ?? []
    );

    $count = count($data);

    $needed = (int)(
        $class['jumlah_peserta'] ?? 0
    );

    $format = (string)(
        $class['format_bagan'] ?? ''
    );

    $issues = [];

    if ((int)$class['is_active'] !== 1) {
        $issues[] = 'Kelas nonaktif';
    }

    if ($count < 2) {
        $issues[] =
            'Memerlukan minimal dua entri ' .
            'untuk contoh pasangan pertandingan';
    }

    if ($needed <= 0) {
        $issues[] =
            'Jumlah atlet per entri belum ditetapkan';
    }

    foreach ($data as $p) {
        if ($needed > 0 &&
            $p['member_count'] !== $needed) {

            $issues[] =
                'Entri #' . $p['pendaftaran_id'] .
                ' memiliki jumlah atlet tidak sesuai';
        }

        if ($p['inactive_member']) {
            $issues[] =
                'Entri #' . $p['pendaftaran_id'] .
                ' mengandung atlet nonaktif';
        }
    }

    $canPreview =
        !$issues &&
        $format === 'single_elimination';

    $slots = [];

    if ($canPreview) {
        $slots = $data;

        // Pengisian contoh BYE di akhir daftar.
        // BELUM menerapkan seeding atau aturan BYE resmi.
        $targetCount = mk62power($count);

        while (count($slots) < $targetCount) {
            $slots[] = null;
        }
    }
?>

<section class="card">

    <h2><?= mk62h($class['nama_kelas']) ?></h2>

    <div class="stats">
        <span class="tag">
            <?= mk62h($class['jenis']) ?>
        </span>

        <span class="tag">
            <?= mk62h($format ?: 'Format belum diatur') ?>
        </span>

        <span class="tag">
            <?= $count ?> entri terdaftar
        </span>

        <span class="tag">
            <?= mk62h($class['status']) ?>
        </span>
    </div>

    <?php foreach ($issues as $issue): ?>
        <div class="notice yellow">
            <?= mk62h($issue) ?>
        </div>
    <?php endforeach; ?>

    <h3>Daftar Peserta</h3>

    <div class="list">
        <?php foreach ($data as $p): ?>
            <div class="entry">
                <strong>
                    <?= mk62h($p['display_name']) ?>
                </strong>

                <small>
                    Entri #<?= (int)$p['pendaftaran_id'] ?>
                    · <?= mk62h(
                        $p['nama_kontingen']
                    ) ?>
                    · <?= (int)$p['member_count'] ?>
                    atlet
                </small>
            </div>
        <?php endforeach; ?>

        <?php if (!$data): ?>
            <div class="entry muted">
                Belum ada peserta terdaftar.
            </div>
        <?php endif; ?>
    </div>

    <?php if ($canPreview): ?>

        <h3>Contoh Pasangan Babak Pertama</h3>

        <div class="matches">

        <?php
        $matchNo = 1;

        for (
            $i = 0;
            $i < count($slots);
            $i += 2
        ):
            $a = $slots[$i];
            $b = $slots[$i + 1];
        ?>

            <div class="match">
                <div class="match-title">
                    Partai Contoh #<?= $matchNo++ ?>
                </div>

                <div class="slot">
                    <?= mk62h(
                        $a['display_name'] ?? 'BYE'
                    ) ?>
                </div>

                <div class="slot <?= $b === null
                    ? 'bye' : '' ?>">
                    <?= mk62h(
                        $b['display_name'] ?? 'BYE'
                    ) ?>
                </div>
            </div>

        <?php endfor; ?>

        </div>

        <p class="yellow">
            Susunan di atas hanya pemeriksaan
            visual slot. Belum menggunakan
            undian acak, seeding, penempatan BYE,
            atau aturan bagan resmi.
        </p>

    <?php elseif (
        $format !== 'single_elimination'
    ): ?>

        <div class="notice yellow">
            Format <?= mk62h(
                $format ?: 'belum dipilih'
            ) ?> belum dibuatkan pratinjau bagan.

            Daftar peserta tetap dapat diperiksa.
            Format ini akan diadaptasi dari
            Drawing MassKenshi sebelumnya.
        </div>

    <?php endif; ?>

</section>

<?php endforeach; ?>

<?php if (!$classes): ?>
<section class="card">
    Belum ada kelas pada event ini.
</section>
<?php endif; ?>

<?php endif; ?>

<section class="card">
    <h2>Pengamanan Data</h2>

    <p class="green">
        Halaman ini hanya menjalankan SELECT.
        Tidak menulis hasil Drawing.
    </p>

    <p>
        Data peserta dibatasi menggunakan
        Event ID dari sesi Admin Event,
        bukan dari parameter URL.
    </p>

    <p class="yellow">
        Drawing lama, jadwal, penilaian,
        pengesahan, dan hasil PORPROV 2026
        tidak diubah.
    </p>
</section>

</main>
</body>
</html>
