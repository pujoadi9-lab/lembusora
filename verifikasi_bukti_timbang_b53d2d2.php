<?php
/**
 * MASSKENSHI V5.02B
 * B5.3D.2D.3 - SIMPLE ADMIN EVENT
 *
 * STAGING ONLY
 * Admin Event dapat menelaah bukti sendiri.
 * Tunda dan Tolak dengan audit trail.
 * Persetujuan dan Drawing tetap terkunci.
 */

require_once __DIR__ . '/auth_event.php';

header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function bh($value): string {
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

const EVENT_ID = 2;
const STAGING = 'perkemij_masskenshi_staging';

if (
    !isset($pdo) ||
    !($pdo instanceof PDO) ||
    (int)($mkEventId ?? 0) !== EVENT_ID ||
    ($mkEventUser['role'] ?? '') !== 'admin_event' ||
    (int)($_SESSION['mke_user_id'] ?? 0) <= 0
) {
    http_response_code(403);
    exit('Akses Admin Event simulasi diperlukan.');
}

$petugasId = (int)$_SESSION['mke_user_id'];

$pdo->setAttribute(
    PDO::ATTR_ERRMODE,
    PDO::ERRMODE_EXCEPTION
);

if (empty($_SESSION['b53_simple_csrf'])) {
    $_SESSION['b53_simple_csrf'] =
        bin2hex(random_bytes(32));
}

$error = '';
$notice = '';
$records = [];
$history = [];

try {
    // Periksa identitas event di staging.
    $s = $pdo->prepare(
        "SELECT nama
         FROM perkemij_masskenshi_staging.mk_events
         WHERE id = ?
           AND status = 'persiapan'"
    );
    $s->execute([EVENT_ID]);

    if (
        $s->fetchColumn() !==
        'SIMULASI MASSKENSHI 2027'
    ) {
        throw new RuntimeException(
            'Event simulasi tidak sesuai.'
        );
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {

        if (!hash_equals(
            $_SESSION['b53_simple_csrf'],
            (string)($_POST['csrf'] ?? '')
        )) {
            throw new RuntimeException(
                'Token keamanan tidak valid.'
            );
        }

        $id = filter_var(
            $_POST['bukti_id'] ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );

        $action = (string)(
            $_POST['tindakan'] ?? ''
        );

        $reason = trim(
            (string)($_POST['alasan'] ?? '')
        );

        if (
            !$id ||
            !in_array(
                $action,
                ['tunda', 'tolak'],
                true
            )
        ) {
            throw new RuntimeException(
                'Permintaan tidak valid.'
            );
        }

        $length = mb_strlen(
            $reason,
            'UTF-8'
        );

        if ($length < 10 || $length > 2000) {
            throw new RuntimeException(
                'Alasan wajib 10 sampai 2000 karakter.'
            );
        }

        $pdo->beginTransaction();

        // Lock bukti dan pastikan milik Event 2.
        $s = $pdo->prepare(
            "SELECT
                b.id,
                b.status_bukti,
                b.petugas_id AS pencatat_id,
                p.status_verifikasi
             FROM perkemij_masskenshi_staging.mk_event_bukti_timbang b
             JOIN perkemij_masskenshi_staging.mk_event_pendaftaran_anggota a
               ON a.id = b.anggota_id
             JOIN perkemij_masskenshi_staging.mk_event_pendaftaran p
               ON p.id = a.pendaftaran_id
              AND p.event_id = a.event_id
              AND p.kontingen_id = a.kontingen_id
             JOIN perkemij_masskenshi_staging.mk_event_kelas k
               ON k.id = p.kelas_id
              AND k.event_id = p.event_id
             JOIN perkemij_masskenshi_staging.mk_event_atlet t
               ON t.id = a.atlet_id
              AND t.event_id = p.event_id
              AND t.kontingen_id = p.kontingen_id
             WHERE b.id = ?
               AND p.event_id = ?
               AND p.is_active = 1
               AND t.is_active = 1
               AND k.jenis = 'randori'
             FOR UPDATE"
        );

        $s->execute([$id, EVENT_ID]);
        $bukti = $s->fetch(PDO::FETCH_ASSOC);

        if (!$bukti) {
            throw new RuntimeException(
                'Bukti tidak ditemukan pada event aktif.'
            );
        }

        if (
            $bukti['status_bukti'] !== 'dicatat' ||
            !in_array(
                $bukti['status_verifikasi'],
                ['draft', 'menunggu'],
                true
            )
        ) {
            throw new RuntimeException(
                'Bukti atau pendaftaran sudah diputuskan.'
            );
        }

        /*
         * PERUBAHAN UTAMA:
         * Tidak ada larangan petugas pencatat
         * menelaah bukti yang dibuat sendiri.
         *
         * Hak akses Admin Event, CSRF,
         * pembatasan event dan audit tetap berlaku.
         */

        $before = 'dicatat';
        $after = 'dicatat';

        if ($action === 'tolak') {
            $s = $pdo->prepare(
                "UPDATE
                 perkemij_masskenshi_staging.mk_event_bukti_timbang
                 SET
                    status_bukti = 'ditolak',
                    diverifikasi_oleh = ?,
                    diverifikasi_pada = NOW()
                 WHERE id = ?
                   AND status_bukti = 'dicatat'"
            );

            $s->execute([
                $petugasId,
                $id
            ]);

            if ($s->rowCount() !== 1) {
                throw new RuntimeException(
                    'Status bukti gagal diperbarui.'
                );
            }

            $after = 'ditolak';
        }

        // Audit trail wajib dalam transaksi sama.
        $s = $pdo->prepare(
            "INSERT INTO
             perkemij_masskenshi_staging.mk_event_riwayat_verifikasi_timbang
             (
                event_id,
                bukti_id,
                petugas_id,
                tindakan,
                status_sebelum,
                status_sesudah,
                alasan
             )
             VALUES (?, ?, ?, ?, ?, ?, ?)"
        );

        $s->execute([
            EVENT_ID,
            $id,
            $petugasId,
            $action,
            $before,
            $after,
            $reason
        ]);

        $pdo->commit();

        $_SESSION['b53_simple_notice'] =
            $action === 'tolak'
                ? 'Bukti ditolak. Riwayat tersimpan.'
                : 'Penundaan tercatat. Status bukti tetap dicatat.';

        header(
            'Location: ' . basename(__FILE__),
            true,
            303
        );
        exit;
    }

    if (!empty($_SESSION['b53_simple_notice'])) {
        $notice = $_SESSION['b53_simple_notice'];
        unset($_SESSION['b53_simple_notice']);
    }

    // Daftar bukti timbang event simulasi.
    $s = $pdo->prepare(
        "SELECT
            b.id,
            b.anggota_id,
            b.berat_terukur,
            b.waktu_timbang,
            b.status_bukti,
            b.referensi_bukti,
            b.petugas_id AS pencatat_id,
            p.status_verifikasi,
            p.is_active AS pendaftaran_aktif,
            t.nama_lengkap,
            k.nama_kelas
         FROM perkemij_masskenshi_staging.mk_event_bukti_timbang b
         JOIN perkemij_masskenshi_staging.mk_event_pendaftaran_anggota a
           ON a.id = b.anggota_id
         JOIN perkemij_masskenshi_staging.mk_event_pendaftaran p
           ON p.id = a.pendaftaran_id
          AND p.event_id = a.event_id
          AND p.kontingen_id = a.kontingen_id
         JOIN perkemij_masskenshi_staging.mk_event_atlet t
           ON t.id = a.atlet_id
          AND t.event_id = p.event_id
          AND t.kontingen_id = p.kontingen_id
         JOIN perkemij_masskenshi_staging.mk_event_kelas k
           ON k.id = p.kelas_id
          AND k.event_id = p.event_id
         WHERE p.event_id = ?
           AND k.jenis = 'randori'
         ORDER BY b.id DESC
         LIMIT 100"
    );

    $s->execute([EVENT_ID]);
    $records = $s->fetchAll(PDO::FETCH_ASSOC);

    // Riwayat tindakan event simulasi.
    $s = $pdo->prepare(
        "SELECT
            h.id,
            h.bukti_id,
            h.petugas_id,
            h.tindakan,
            h.alasan,
            h.status_sebelum,
            h.status_sesudah,
            h.created_at
         FROM perkemij_masskenshi_staging.mk_event_riwayat_verifikasi_timbang h
         JOIN perkemij_masskenshi_staging.mk_event_bukti_timbang b
           ON b.id = h.bukti_id
         JOIN perkemij_masskenshi_staging.mk_event_pendaftaran_anggota a
           ON a.id = b.anggota_id
         JOIN perkemij_masskenshi_staging.mk_event_pendaftaran p
           ON p.id = a.pendaftaran_id
          AND p.event_id = a.event_id
          AND p.kontingen_id = a.kontingen_id
         WHERE h.event_id = ?
           AND p.event_id = ?
         ORDER BY h.id DESC
         LIMIT 100"
    );

    $s->execute([
        EVENT_ID,
        EVENT_ID
    ]);

    $history = $s->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log(
        '[MassKenshi B53 Simple] ' .
        $e->getMessage()
    );

    $error =
        'Operasi gagal. Periksa input, sesi, ' .
        'struktur staging, atau log PHP.';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport"
      content="width=device-width,initial-scale=1">

<title>MassKenshi - Telaah Bukti Timbang</title>

<style>
*{box-sizing:border-box}
body{
    margin:0;
    padding:28px 15px;
    background:#09101d;
    color:#eef4ff;
    font-family:Arial,sans-serif;
}
main{max-width:1050px;margin:auto}
h1{font-size:29px}
h2{font-size:21px}
p{line-height:1.65}
.card{
    background:#19253b;
    border:1px solid #354760;
    border-radius:15px;
    padding:23px;
    margin:17px 0;
}
.muted{color:#afc4df}
.green{color:#37e0a3}
.yellow{color:#ffd16e}
.red{color:#ff8686}
a{color:#40dfca}
textarea{
    width:100%;
    min-height:90px;
    margin:10px 0;
    padding:12px;
    background:#111c2d;
    color:white;
    border:1px solid #455874;
    border-radius:9px;
    font:inherit;
}
button{
    border:0;
    padding:12px 18px;
    color:white;
    border-radius:9px;
    font-weight:bold;
    cursor:pointer;
    margin:5px;
}
.btn-wait{background:#93671d}
.btn-reject{background:#ce3b57}
.item{
    border-top:1px solid #354760;
    padding:15px 0;
}
.tag{
    border:1px solid #536983;
    border-radius:20px;
    padding:6px 10px;
    display:inline-block;
}
</style>
</head>
<body>
<main>

<p>
    <a href="audit_bukti_timbang_b53d2d1.php">
        &larr; Audit Bukti Timbang
    </a>
</p>

<h1>Keputusan Telaah Bukti Timbang</h1>
<p class="muted">
    MassKenshi B5.3D.2D.3 · STAGING
</p>

<section class="card">
    <h2>SIMULASI MASSKENSHI 2027</h2>
    <p>Database: <?= bh(STAGING) ?></p>

    <p class="green">
        Admin Event dapat mencatat sekaligus
        menelaah bukti timbang sendiri.
    </p>

    <p class="yellow">
        Persetujuan bukti dan peserta
        belum diaktifkan.
        Drawing tetap terkunci.
    </p>
</section>

<?php if ($notice): ?>
<section class="card green">
    <?= bh($notice) ?>
</section>
<?php endif; ?>

<?php if ($error): ?>
<section class="card red">
    <?= bh($error) ?>
</section>
<?php endif; ?>

<?php if (!$error): ?>

<section class="card">
<h2>Daftar Bukti Timbang</h2>

<?php foreach ($records as $r): ?>
<div class="item">

<h3><?= bh($r['nama_lengkap']) ?></h3>

<p>
    <?= bh($r['nama_kelas']) ?>
    · Bukti #<?= (int)$r['id'] ?>
</p>

<p>
    Berat:
    <strong><?= bh($r['berat_terukur']) ?> kg</strong>
    · Waktu: <?= bh($r['waktu_timbang']) ?>
</p>

<p>Referensi: <?= bh($r['referensi_bukti']) ?></p>

<p>
    Pencatat: #<?= (int)$r['pencatat_id'] ?>
    · Status:
    <span class="tag">
        <?= bh($r['status_bukti']) ?>
    </span>
</p>

<?php if (
    $r['status_bukti'] === 'dicatat' &&
    in_array(
        $r['status_verifikasi'],
        ['draft', 'menunggu'],
        true
    ) &&
    (int)$r['pendaftaran_aktif'] === 1
): ?>

<form method="post">

<input type="hidden"
       name="csrf"
       value="<?= bh($_SESSION['b53_simple_csrf']) ?>">

<input type="hidden"
       name="bukti_id"
       value="<?= (int)$r['id'] ?>">

<label for="alasan-<?= (int)$r['id'] ?>">
    Alasan Telaah
</label>

<textarea
    id="alasan-<?= (int)$r['id'] ?>"
    name="alasan"
    minlength="10"
    maxlength="2000"
    required
    placeholder="Tuliskan alasan pemeriksaan..."></textarea>

<button
    class="btn-wait"
    name="tindakan"
    value="tunda"
    type="submit">
    Tunda Pemeriksaan
</button>

<button
    class="btn-reject"
    name="tindakan"
    value="tolak"
    type="submit"
    onclick="return confirm('Tolak bukti simulasi ini?')">
    Tolak Bukti
</button>

</form>

<?php else: ?>

<p class="muted">
    Bukti tidak dapat diproses lagi
    pada tahap ini.
</p>

<?php endif; ?>

</div>
<?php endforeach; ?>

<?php if (!$records): ?>
<p>Belum ada bukti timbang.</p>
<?php endif; ?>

</section>

<section class="card">
<h2>Riwayat Keputusan</h2>

<?php foreach ($history as $h): ?>
<div class="item">

<strong><?= bh(strtoupper($h['tindakan'])) ?></strong>

<p class="muted">
    Bukti #<?= (int)$h['bukti_id'] ?>
    · Admin Event #<?= (int)$h['petugas_id'] ?>
    · <?= bh($h['created_at']) ?>
</p>

<p>
    <?= bh($h['status_sebelum']) ?>
    →
    <?= bh($h['status_sesudah']) ?>
</p>

<p><?= nl2br(bh($h['alasan'])) ?></p>

</div>
<?php endforeach; ?>

<?php if (!$history): ?>
<p>Belum ada riwayat keputusan.</p>
<?php endif; ?>

</section>

<?php endif; ?>

<section class="card">
<h2>Pengamanan</h2>

<p>
    Tidak memerlukan akun petugas tambahan.
    Seluruh tindakan tetap dicatat menggunakan
    identitas Admin Event yang login.
</p>

<p class="yellow">
    Bukti yang ditolak tidak dihapus.
    Penolakan bukti tidak otomatis
    menolak pendaftaran peserta.
</p>

<p>
    Tidak ada perubahan database produksi.
    Drawing tetap terkunci.
</p>

</section>

</main>
</body>
</html>
