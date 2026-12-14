<?php
/**
 * MASSKENSHI V6 - B6.2D
 * Drawing Single Elimination Multi-Event
 *
 * KHUSUS STAGING / EVENT 2
 * Tidak menyentuh drawing legacy.
 */

require_once __DIR__ . '/auth_event.php';

header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

const B62_DB = 'perkemij_masskenshi_staging';
const B62_EVENT = 2;

function e62($v): string {
    return htmlspecialchars(
        (string)($v ?? ''),
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

function shuffle62(array &$items): void {
    for ($i = count($items) - 1; $i > 0; $i--) {
        $j = random_int(0, $i);
        [$items[$i], $items[$j]] =
            [$items[$j], $items[$i]];
    }
}

function power62(int $n): int {
    $p = 1;
    while ($p < $n) $p *= 2;
    return $p;
}

if (
    !isset($pdo) ||
    !($pdo instanceof PDO) ||
    (int)($mkEventId ?? 0) !== B62_EVENT ||
    ($mkEventUser['role'] ?? '') !== 'admin_event' ||
    (int)($_SESSION['mke_user_id'] ?? 0) <= 0
) {
    http_response_code(403);
    exit('Akses Admin Event simulasi diperlukan.');
}

$adminId = (int)$_SESSION['mke_user_id'];

$pdo->setAttribute(
    PDO::ATTR_ERRMODE,
    PDO::ERRMODE_EXCEPTION
);

if (empty($_SESSION['b62_csrf'])) {
    $_SESSION['b62_csrf'] = bin2hex(random_bytes(32));
}

$error = '';
$notice = '';
$classes = [];
$runs = [];
$slots = [];

try {

    // -----------------------------------------
    // 1. Periksa database dan struktur
    // -----------------------------------------
    $needed = [
        'mk_events',
        'mk_event_kelas',
        'mk_event_kelas_config',
        'mk_event_pendaftaran',
        'mk_event_pendaftaran_anggota',
        'mk_event_atlet',
        'mk_event_kontingen',
        'mk_event_drawing_runs',
        'mk_event_drawing_slots',
        'mk_event_drawing_matches'
    ];

    $check = $pdo->prepare(
        "SELECT COUNT(*)
         FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = ?
           AND TABLE_NAME = ?"
    );

    foreach ($needed as $table) {
        $check->execute([B62_DB, $table]);

        if ((int)$check->fetchColumn() !== 1) {
            throw new RuntimeException(
                'Tabel staging belum ada: ' . $table
            );
        }
    }

    $s = $pdo->prepare(
        "SELECT nama
         FROM perkemij_masskenshi_staging.mk_events
         WHERE id = ?
           AND status = 'persiapan'"
    );
    $s->execute([B62_EVENT]);

    if ($s->fetchColumn() !==
        'SIMULASI MASSKENSHI 2027') {
        throw new RuntimeException(
            'Identitas Event 2 staging tidak cocok.'
        );
    }

    // -----------------------------------------
    // 2. Proses Drawing (POST)
    // -----------------------------------------
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {

        if (!hash_equals(
            $_SESSION['b62_csrf'],
            (string)($_POST['csrf'] ?? '')
        )) {
            throw new RuntimeException(
                'Token keamanan tidak valid.'
            );
        }

        if (($_POST['konfirmasi'] ?? '') !== 'ya') {
            throw new RuntimeException(
                'Konfirmasi Drawing diperlukan.'
            );
        }

        $kelasId = filter_var(
            $_POST['kelas_id'] ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );

        if (!$kelasId) {
            throw new RuntimeException(
                'Kelas tidak valid.'
            );
        }

        $pdo->beginTransaction();

        // Kunci event agar proses Drawing
        // dari halaman ini tidak berjalan bersamaan.
        $s = $pdo->prepare(
            "SELECT id
             FROM perkemij_masskenshi_staging.mk_events
             WHERE id = ?
               AND status = 'persiapan'
             FOR UPDATE"
        );

        $s->execute([B62_EVENT]);

        if (!$s->fetchColumn()) {
            throw new RuntimeException(
                'Event tidak dapat digunakan.'
            );
        }

        // Periksa kelas dan format.
        $s = $pdo->prepare(
            "SELECT
                k.id, k.nama_kelas, k.status,
                k.is_active, c.format_bagan,
                c.jumlah_peserta
             FROM perkemij_masskenshi_staging.mk_event_kelas k
             JOIN perkemij_masskenshi_staging.mk_event_kelas_config c
               ON c.kelas_id = k.id
             WHERE k.id = ?
               AND k.event_id = ?
             FOR UPDATE"
        );

        $s->execute([$kelasId, B62_EVENT]);
        $kelas = $s->fetch(PDO::FETCH_ASSOC);

        if (!$kelas) {
            throw new RuntimeException(
                'Kelas tidak ditemukan.'
            );
        }

        if (
            (int)$kelas['is_active'] !== 1 ||
            $kelas['status'] !== 'dibuka'
        ) {
            throw new RuntimeException(
                'Kelas belum dibuka atau nonaktif.'
            );
        }

        if (
            $kelas['format_bagan'] !==
            'single_elimination'
        ) {
            throw new RuntimeException(
                'B6.2D hanya mendukung ' .
                'Single Elimination.'
            );
        }

        $required = (int)$kelas['jumlah_peserta'];

        if ($required < 1) {
            throw new RuntimeException(
                'Jumlah atlet per entri belum valid.'
            );
        }

        // Jangan mengundi ulang kelas yang
        // sudah mempunyai riwayat Drawing.
        $s = $pdo->prepare(
            "SELECT COUNT(*)
             FROM perkemij_masskenshi_staging.mk_event_drawing_runs
             WHERE event_id = ?
               AND kelas_id = ?"
        );

        $s->execute([B62_EVENT, $kelasId]);

        if ((int)$s->fetchColumn() > 0) {
            throw new RuntimeException(
                'Kelas sudah mempunyai Drawing. ' .
                'Tidak boleh mengundi ulang otomatis.'
            );
        }

        // Ambil pendaftaran dari event dan kelas
        // yang sesuai. Draft diperbolehkan sesuai
        // alur sederhana Admin Event.
        $s = $pdo->prepare(
            "SELECT p.id
             FROM perkemij_masskenshi_staging.mk_event_pendaftaran p
             JOIN perkemij_masskenshi_staging.mk_event_kontingen c
               ON c.id = p.kontingen_id
              AND c.event_id = p.event_id
             WHERE p.event_id = ?
               AND p.kelas_id = ?
               AND p.is_active = 1
               AND p.status_verifikasi <> 'ditolak'
               AND c.is_active = 1
             ORDER BY p.id
             FOR UPDATE"
        );

        $s->execute([B62_EVENT, $kelasId]);

        $ids = array_map(
            'intval',
            $s->fetchAll(PDO::FETCH_COLUMN)
        );

        $count = count($ids);

        if ($count < 2 || $count > 64) {
            throw new RuntimeException(
                'Diperlukan 2 sampai 64 entri aktif.'
            );
        }

        // Validasi semua anggota setiap entri.
        $marks = implode(
            ',',
            array_fill(0, $count, '?')
        );

        $s = $pdo->prepare(
            "SELECT
                a.pendaftaran_id,
                COUNT(*) AS jumlah,
                SUM(
                    CASE WHEN
                        t.id IS NULL OR
                        t.is_active <> 1
                    THEN 1 ELSE 0 END
                ) AS bermasalah
             FROM perkemij_masskenshi_staging.mk_event_pendaftaran_anggota a
             LEFT JOIN perkemij_masskenshi_staging.mk_event_atlet t
               ON t.id = a.atlet_id
              AND t.event_id = a.event_id
              AND t.kontingen_id = a.kontingen_id
             WHERE a.pendaftaran_id IN ($marks)
               AND a.event_id = ?
             GROUP BY a.pendaftaran_id"
        );

        $s->execute(array_merge(
            $ids,
            [B62_EVENT]
        ));

        $valid = [];

        foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $r) {
            if (
                (int)$r['jumlah'] === $required &&
                (int)$r['bermasalah'] === 0
            ) {
                $valid[(int)$r['pendaftaran_id']] = true;
            }
        }

        if (count($valid) !== $count) {
            throw new RuntimeException(
                'Ada pendaftaran dengan anggota ' .
                'belum lengkap atau atlet nonaktif.'
            );
        }

        // -----------------------------------------
        // 3. Acak peserta dan distribusikan BYE
        // -----------------------------------------
        shuffle62($ids);

        $slotCount = power62($count);
        $pairCount = intdiv($slotCount, 2);

        // Banyak partai yang berisi dua peserta.
        // Dengan pola ini, tidak terjadi BYE vs BYE.
        $doublePairs = $count - $pairCount;

        $pairs = [];
        $cursor = 0;

        // Tempatkan satu peserta pada tiap pasangan.
        for ($i = 0; $i < $pairCount; $i++) {
            $pairs[$i] = [
                $ids[$cursor++],
                null
            ];
        }

        // Tambahkan peserta kedua ke sebagian pasangan.
        for ($i = 0; $i < $doublePairs; $i++) {
            $pairs[$i][1] = $ids[$cursor++];
        }

        shuffle62($pairs);

        // -----------------------------------------
        // 4. Simpan satu Drawing Run
        // -----------------------------------------
        $s = $pdo->prepare(
            "INSERT INTO
             perkemij_masskenshi_staging.mk_event_drawing_runs
             (
                 event_id, kelas_id, format_bagan,
                 status, versi, jumlah_peserta,
                 jumlah_slot, dibuat_oleh, dibuat_pada
             )
             VALUES (?, ?, 'single_elimination',
                     'draft', 1, ?, ?, ?, NOW())"
        );

        $s->execute([
            B62_EVENT,
            $kelasId,
            $count,
            $slotCount,
            $adminId
        ]);

        $runId = (int)$pdo->lastInsertId();

        $insertSlot = $pdo->prepare(
            "INSERT INTO
             perkemij_masskenshi_staging.mk_event_drawing_slots
             (
                drawing_run_id, nomor_slot,
                pendaftaran_id, is_bye
             )
             VALUES (?, ?, ?, ?)"
        );

        $insertMatch = $pdo->prepare(
            "INSERT INTO
             perkemij_masskenshi_staging.mk_event_drawing_matches
             (
                drawing_run_id, kode_partai,
                babak, nomor_partai,
                slot_merah_id, slot_putih_id,
                status
             )
             VALUES (?, ?, 'BABAK_1', ?, ?, ?,
                     'menunggu')"
        );

        $slotNo = 1;

        foreach ($pairs as $i => $pair) {
            $slotIds = [];

            foreach ($pair as $registrationId) {
                $isBye = $registrationId === null
                    ? 1 : 0;

                $insertSlot->execute([
                    $runId,
                    $slotNo++,
                    $registrationId,
                    $isBye
                ]);

                $slotIds[] =
                    (int)$pdo->lastInsertId();
            }

            $matchNo = $i + 1;

            $insertMatch->execute([
                $runId,
                sprintf('R1-%02d', $matchNo),
                $matchNo,
                $slotIds[0],
                $slotIds[1]
            ]);
        }

        $pdo->commit();

        $_SESSION['b62_notice'] =
            'Drawing draft berhasil disimpan: ' .
            $count . ' peserta, ' .
            $slotCount . ' slot.';

        header(
            'Location: ' . basename(__FILE__),
            true,
            303
        );
        exit;
    }

    // -----------------------------------------
    // 5. Baca kelas dan Drawing yang tersimpan
    // -----------------------------------------
    if (!empty($_SESSION['b62_notice'])) {
        $notice = $_SESSION['b62_notice'];
        unset($_SESSION['b62_notice']);
    }

    $s = $pdo->prepare(
        "SELECT
            k.id, k.nama_kelas, k.status,
            k.is_active, c.format_bagan,
            (
                SELECT COUNT(*)
                FROM perkemij_masskenshi_staging.mk_event_pendaftaran p
                WHERE p.event_id = k.event_id
                  AND p.kelas_id = k.id
                  AND p.is_active = 1
                  AND p.status_verifikasi <> 'ditolak'
            ) AS peserta
         FROM perkemij_masskenshi_staging.mk_event_kelas k
         LEFT JOIN perkemij_masskenshi_staging.mk_event_kelas_config c
           ON c.kelas_id = k.id
         WHERE k.event_id = ?
         ORDER BY k.id"
    );

    $s->execute([B62_EVENT]);
    $classes = $s->fetchAll(PDO::FETCH_ASSOC);

    $s = $pdo->prepare(
        "SELECT
            r.id, r.kelas_id,
            r.status, r.versi,
            r.jumlah_peserta, r.jumlah_slot,
            k.nama_kelas
         FROM perkemij_masskenshi_staging.mk_event_drawing_runs r
         JOIN perkemij_masskenshi_staging.mk_event_kelas k
           ON k.id = r.kelas_id
          AND k.event_id = r.event_id
         WHERE r.event_id = ?
         ORDER BY r.id DESC"
    );

    $s->execute([B62_EVENT]);
    $runs = $s->fetchAll(PDO::FETCH_ASSOC);

    $s = $pdo->prepare(
        "SELECT
            d.drawing_run_id,
            d.nomor_slot,
            d.is_bye,
            d.pendaftaran_id,
            p.nama_tim,
            c.nama_kontingen
         FROM perkemij_masskenshi_staging.mk_event_drawing_slots d
         JOIN perkemij_masskenshi_staging.mk_event_drawing_runs r
           ON r.id = d.drawing_run_id
         LEFT JOIN perkemij_masskenshi_staging.mk_event_pendaftaran p
           ON p.id = d.pendaftaran_id
          AND p.event_id = r.event_id
          AND p.kelas_id = r.kelas_id
         LEFT JOIN perkemij_masskenshi_staging.mk_event_kontingen c
           ON c.id = p.kontingen_id
          AND c.event_id = p.event_id
         WHERE r.event_id = ?
         ORDER BY d.drawing_run_id, d.nomor_slot"
    );

    $s->execute([B62_EVENT]);

    foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $slots[(int)$r['drawing_run_id']][] = $r;
    }

} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('[MassKenshi B62D] ' . $e->getMessage());
    $error =
        'Proses gagal. Periksa kesiapan kelas, peserta, ' .
        'struktur staging, dan log PHP.';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>MassKenshi - Drawing Multi-Event</title>
<style>
*{box-sizing:border-box}
body{
    margin:0;padding:25px 15px;
    background:#090f1d;color:#edf4ff;
    font-family:Arial,sans-serif
}
main{max-width:1100px;margin:auto}
h1{font-size:29px}
h2{font-size:21px}
p{line-height:1.65}
a{color:#40dfca}
.card{
    background:#19253a;
    border:1px solid #354760;
    border-radius:15px;
    padding:23px;margin:17px 0
}
.green{color:#35e2a5}
.yellow{color:#ffd16e}
.red{color:#ff8585}
.muted{color:#abc1df}
table{width:100%;border-collapse:collapse}
th,td{
    padding:12px;text-align:left;
    border-bottom:1px solid #354760
}
input[type=checkbox]{margin-right:8px}
button{
    background:#d93b58;border:0;
    border-radius:9px;color:white;
    padding:13px 21px;font-weight:bold;
    cursor:pointer
}
button:disabled{background:#465570;cursor:not-allowed}
.tag{
    display:inline-block;border:1px solid #526983;
    border-radius:20px;padding:5px 10px
}
.matches{
    display:grid;grid-template-columns:repeat(2,1fr);
    gap:12px;margin-top:15px
}
.match{
    border:1px solid #405470;
    border-radius:10px;overflow:hidden;
    background:#101a2c
}
.matchhead{
    padding:10px 13px;color:#a8c0dc;
    border-bottom:1px solid #405470;font-size:12px
}
.slot{
    padding:13px;border-bottom:1px solid #30445e
}
.slot:last-child{border:0}
.bye{color:#ffd16e}
small{color:#a8c0dc}
@media(max-width:700px){
    .matches{grid-template-columns:1fr}
}
</style>
</head>
<body>
<main>
<p><a href="dashboard_event_v6.php">
    &larr; Dashboard Event
</a></p>

<h1>Drawing Multi-Event</h1>
<p class="muted">
    MassKenshi V6 — B6.2D · STAGING ONLY
</p>

<section class="card">
    <h2>SIMULASI MASSKENSHI 2027</h2>
    <p class="yellow">
        Drawing yang dibuat masih berstatus DRAFT.
        Belum terhubung ke Jadwal, Penilaian,
        Pengesahan, atau Drawing legacy.
    </p>
</section>

<?php if (!empty($notice)): ?>
<section class="card green"><?= e62($notice) ?></section>
<?php endif; ?>

<?php if ($error): ?>
<section class="card red"><?= e62($error) ?></section>
<?php else: ?>

<section class="card">
<h2>1. Pilih Kelas untuk Drawing</h2>

<table>
<tr>
    <th>Kelas</th>
    <th>Format</th>
    <th>Peserta</th>
    <th>Aksi</th>
</tr>
<?php foreach ($classes as $c): ?>
<tr>
<td><?= e62($c['nama_kelas']) ?></td>
<td><?= e62($c['format_bagan'] ?? '-') ?></td>
<td><?= (int)$c['peserta'] ?></td>
<td>
<?php
$ready =
    $c['format_bagan'] === 'single_elimination'
    && $c['status'] === 'dibuka'
    && (int)$c['is_active'] === 1
    && (int)$c['peserta'] >= 2
    && (int)$c['peserta'] <= 64;

$already = false;

foreach ($runs as $r) {
    if ((int)$r['kelas_id'] === (int)$c['id']) {
        $already = true;
        break;
    }
}
?>

<?php if ($ready && !$already): ?>
<form method="post">
<input type="hidden" name="csrf"
 value="<?= e62($_SESSION['b62_csrf']) ?>">
<input type="hidden" name="kelas_id"
 value="<?= (int)$c['id'] ?>">
<label>
<input type="checkbox" name="konfirmasi"
 value="ya" required>
Saya menyetujui Drawing simulasi
</label>
<button type="submit">
    Acak & Simpan Drawing
</button>
</form>
<?php else: ?>
<span class="tag yellow">
<?= $already
    ? 'Sudah diundi'
    : 'Belum siap / format lain' ?>
</span>
<?php endif; ?>
</td>
</tr>
<?php endforeach; ?>

<?php if (!$classes): ?>
<tr><td colspan="4">Belum ada kelas.</td></tr>
<?php endif; ?>
</table>
</section>

<section class="card">
<h2>2. Hasil Drawing Tersimpan</h2>

<?php foreach ($runs as $run): ?>
<h3><?= e62($run['nama_kelas']) ?></h3>
<p class="muted">
Run #<?= (int)$run['id'] ?>
· Versi <?= (int)$run['versi'] ?>
· <?= e62($run['status']) ?>
· <?= (int)$run['jumlah_peserta'] ?> peserta
· <?= (int)$run['jumlah_slot'] ?> slot
</p>

<div class="matches">
<?php
$list = $slots[(int)$run['id']] ?? [];
$matchNo = 1;

for ($i = 0; $i + 1 < count($list); $i += 2):
    $a = $list[$i];
    $b = $list[$i + 1];
?>
<div class="match">
    <div class="matchhead">
        BABAK 1 · PARTAI <?= $matchNo++ ?>
    </div>

    <?php foreach ([$a, $b] as $slot): ?>
    <div class="slot <?= (int)$slot['is_bye']
        ? 'bye' : '' ?>">
        <?php if ((int)$slot['is_bye'] === 1): ?>
            BYE
        <?php else: ?>
            <strong>
            <?= e62(
                $slot['nama_tim']
                ?: 'Entri #' . $slot['pendaftaran_id']
            ) ?>
            </strong>
            <br>
            <small><?= e62($slot['nama_kontingen']) ?></small>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>
</div>
<?php endfor; ?>
</div>
<?php endforeach; ?>

<?php if (!$runs): ?>
<p class="yellow">Belum ada Drawing tersimpan.</p>
<?php endif; ?>
</section>
<?php endif; ?>

<section class="card">
<h2>Pengamanan</h2>
<p>
    Satu kelas hanya dapat memiliki satu run
    Drawing pada tahap ini. Pengundian ulang,
    pembatalan, dan finalisasi belum tersedia.
</p>
<p class="yellow">
    Foreign key gabungan lintas-run belum selesai
    diperkuat. Jangan memakai hasil ini sebagai
    bagan pertandingan resmi.
</p>
<p>
    Database produksi dan data PORPROV 2026
    tidak diubah. Drawing lama tetap terpisah.
</p>
</section>
</main>
</body>
</html>
