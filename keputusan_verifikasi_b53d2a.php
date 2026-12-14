<?php
/**
 * MASSKENSHI V5.02B
 * B5.3C.3B.2D.2A
 *
 * UJI KEPUTUSAN VERIFIKASI
 * KHUSUS DATABASE STAGING
 *
 * Tindakan:
 * - Tunda: catat alasan, status tidak berubah
 * - Tolak: ubah status menjadi ditolak
 *
 * Persetujuan belum diaktifkan.
 * Tidak mengubah Drawing atau database produksi.
 */

require_once __DIR__ . '/auth_event.php';

header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function mkd_h($v): string {
    return htmlspecialchars(
        (string)($v ?? ''),
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

const MKD_EVENT = 2;
const MKD_DB = 'perkemij_masskenshi_staging';

if (
    !isset($pdo) ||
    !($pdo instanceof PDO) ||
    (int)($mkEventId ?? 0) !== MKD_EVENT ||
    ($mkEventUser['role'] ?? '') !== 'admin_event'
) {
    http_response_code(403);
    exit('Akses Admin Event simulasi diperlukan.');
}

$petugasId = (int)($_SESSION['mke_user_id'] ?? 0);

if ($petugasId <= 0) {
    http_response_code(403);
    exit('Sesi petugas tidak valid.');
}

$pdo->setAttribute(
    PDO::ATTR_ERRMODE,
    PDO::ERRMODE_EXCEPTION
);

if (empty($_SESSION['mkd_csrf'])) {
    $_SESSION['mkd_csrf'] = bin2hex(random_bytes(32));
}

$error = '';
$message = '';
$rows = [];
$history = [];

try {
    // Pastikan targetnya event simulasi di staging.
    $stmt = $pdo->prepare(
        "SELECT nama
         FROM perkemij_masskenshi_staging.mk_events
         WHERE id = ?
           AND status = 'persiapan'"
    );

    $stmt->execute([MKD_EVENT]);

    if (
        $stmt->fetchColumn() !==
        'SIMULASI MASSKENSHI 2027'
    ) {
        throw new RuntimeException(
            'Identitas event staging tidak sesuai.'
        );
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {

        $csrf = (string)($_POST['csrf'] ?? '');

        if (!hash_equals(
            $_SESSION['mkd_csrf'],
            $csrf
        )) {
            throw new RuntimeException(
                'Token keamanan tidak valid.'
            );
        }

        $pendaftaranId = filter_var(
            $_POST['pendaftaran_id'] ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );

        $tindakan = (string)(
            $_POST['tindakan'] ?? ''
        );

        $alasan = trim(
            (string)($_POST['alasan'] ?? '')
        );

        if (!$pendaftaranId) {
            throw new RuntimeException(
                'ID pendaftaran tidak valid.'
            );
        }

        if (!in_array(
            $tindakan,
            ['tunda', 'tolak'],
            true
        )) {
            throw new RuntimeException(
                'Tindakan tidak diizinkan.'
            );
        }

        if (
            strlen($alasan) < 10 ||
            strlen($alasan) > 2000
        ) {
            throw new RuntimeException(
                'Alasan wajib diisi 10-2000 karakter.'
            );
        }

        $pdo->beginTransaction();

        // Kunci baris pendaftaran dan periksa event.
        $stmt = $pdo->prepare(
            "SELECT
                p.id,
                p.event_id,
                p.status_verifikasi,
                p.is_active
             FROM perkemij_masskenshi_staging.mk_event_pendaftaran p
             JOIN perkemij_masskenshi_staging.mk_events e
               ON e.id = p.event_id
             WHERE p.id = ?
               AND p.event_id = ?
               AND e.status = 'persiapan'
             FOR UPDATE"
        );

        $stmt->execute([
            $pendaftaranId,
            MKD_EVENT
        ]);

        $target = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$target) {
            throw new RuntimeException(
                'Pendaftaran tidak ditemukan pada event.'
            );
        }

        if ((int)$target['is_active'] !== 1) {
            throw new RuntimeException(
                'Pendaftaran sudah nonaktif.'
            );
        }

        $statusSebelum =
            (string)$target['status_verifikasi'];

        if (!in_array(
            $statusSebelum,
            ['draft', 'menunggu'],
            true
        )) {
            throw new RuntimeException(
                'Pendaftaran sudah diputuskan. ' .
                'Tidak dapat diproses ulang.'
            );
        }

        $statusSesudah = $statusSebelum;

        // Tunda tidak mengubah status pendaftaran.
        // Tolak mengubah status menjadi ditolak.
        if ($tindakan === 'tolak') {

            $statusSesudah = 'ditolak';

            $stmt = $pdo->prepare(
                "UPDATE
                 perkemij_masskenshi_staging.mk_event_pendaftaran
                 SET status_verifikasi = 'ditolak'
                 WHERE id = ?
                   AND event_id = ?
                   AND status_verifikasi IN (
                       'draft', 'menunggu'
                   )
                   AND is_active = 1"
            );

            $stmt->execute([
                $pendaftaranId,
                MKD_EVENT
            ]);

            if ($stmt->rowCount() !== 1) {
                throw new RuntimeException(
                    'Status pendaftaran gagal diperbarui.'
                );
            }
        }

        // Riwayat wajib dicatat sebelum commit.
        $stmt = $pdo->prepare(
            "INSERT INTO
             perkemij_masskenshi_staging.mk_event_riwayat_keputusan
             (
                event_id,
                pendaftaran_id,
                petugas_id,
                tindakan,
                status_sebelum,
                status_sesudah,
                alasan
             )
             VALUES (?, ?, ?, ?, ?, ?, ?)"
        );

        $stmt->execute([
            MKD_EVENT,
            $pendaftaranId,
            $petugasId,
            $tindakan,
            $statusSebelum,
            $statusSesudah,
            $alasan
        ]);

        $pdo->commit();

        $_SESSION['mkd_notice'] =
            $tindakan === 'tolak'
                ? 'Penolakan simulasi berhasil dicatat.'
                : 'Penundaan simulasi berhasil dicatat.';

        header(
            'Location: ' . basename(__FILE__),
            true,
            303
        );
        exit;
    }

    if (!empty($_SESSION['mkd_notice'])) {
        $message = $_SESSION['mkd_notice'];
        unset($_SESSION['mkd_notice']);
    }

    // Daftar entri: hanya event yang login.
    $stmt = $pdo->prepare(
        "SELECT
            p.id,
            p.nama_tim,
            p.status_verifikasi,
            k.nama_kelas,
            c.nama_kontingen
         FROM perkemij_masskenshi_staging.mk_event_pendaftaran p
         JOIN perkemij_masskenshi_staging.mk_event_kelas k
           ON k.id = p.kelas_id
          AND k.event_id = p.event_id
         JOIN perkemij_masskenshi_staging.mk_event_kontingen c
           ON c.id = p.kontingen_id
          AND c.event_id = p.event_id
         WHERE p.event_id = ?
           AND p.is_active = 1
         ORDER BY p.id
         LIMIT 100"
    );

    $stmt->execute([MKD_EVENT]);

    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Daftar riwayat keputusan pada event simulasi.
    $stmt = $pdo->prepare(
        "SELECT
            h.id,
            h.pendaftaran_id,
            h.petugas_id,
            h.tindakan,
            h.status_sebelum,
            h.status_sesudah,
            h.alasan,
            h.created_at
         FROM perkemij_masskenshi_staging.mk_event_riwayat_keputusan h
         JOIN perkemij_masskenshi_staging.mk_event_pendaftaran p
           ON p.id = h.pendaftaran_id
          AND p.event_id = h.event_id
         WHERE h.event_id = ?
         ORDER BY h.id DESC
         LIMIT 50"
    );

    $stmt->execute([MKD_EVENT]);

    $history = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log(
        '[MK B53D2A] ' . $e->getMessage()
    );

    $error =
        'Proses gagal. Periksa sesi, tabel staging, ' .
        'dan log error PHP.';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>MassKenshi - Keputusan Verifikasi</title>
<style>
*{box-sizing:border-box}
body{
    margin:0;
    padding:30px 15px;
    background:#090f1d;
    color:#eef4ff;
    font-family:Arial,sans-serif;
}
main{max-width:1050px;margin:auto}
h1{font-size:30px}
h2{font-size:21px}
p{line-height:1.6}
.card{
    background:#19253b;
    border:1px solid #344760;
    border-radius:15px;
    padding:22px;
    margin:17px 0;
}
.muted{color:#aec3df}
.green{color:#35dfa2}
.yellow{color:#ffd16e}
.red{color:#ff8686}
a{color:#40dec9}
label{
    display:block;
    margin:12px 0;
    font-size:14px;
}
textarea{
    display:block;
    width:100%;
    background:#101b2d;
    color:white;
    border:1px solid #455a75;
    border-radius:9px;
    padding:12px;
    margin-top:8px;
    min-height:85px;
}
button{
    border:0;
    border-radius:9px;
    color:white;
    padding:12px 18px;
    font-weight:bold;
    cursor:pointer;
    margin:5px 6px 5px 0;
}
.btn-tunda{background:#8a6119}
.btn-tolak{background:#cf3452}
.tag{
    display:inline-block;
    padding:6px 10px;
    border:1px solid #536983;
    border-radius:20px;
}
.history{
    padding:13px 0;
    border-bottom:1px solid #344760;
}
</style>
</head>
<body>
<main>

<p>
<a href="gate_verifikasi_b53d1.php">
    &larr; Gerbang Kesiapan Verifikasi
</a>
</p>

<h1>Keputusan Verifikasi Peserta</h1>
<p class="muted">
MassKenshi B5.3C.3B.2D.2A · STAGING
</p>

<section class="card">
<h2>SIMULASI MASSKENSHI 2027</h2>
<p>Database: <?= mkd_h(MKD_DB) ?></p>

<p class="yellow">
Mode pengujian. Hanya tindakan
Tunda dan Tolak yang aktif.
Persetujuan dan Drawing tetap terkunci.
</p>
</section>

<?php if ($message): ?>
<section class="card green">
    <?= mkd_h($message) ?>
</section>
<?php endif; ?>

<?php if ($error): ?>
<section class="card red">
    <?= mkd_h($error) ?>
</section>
<?php endif; ?>

<?php if (!$error): ?>

<?php foreach ($rows as $r): ?>

<section class="card">

<h2><?= mkd_h($r['nama_kelas']) ?></h2>

<p>
    Entri #<?= (int)$r['id'] ?>
    <?php if ($r['nama_tim']): ?>
        · <?= mkd_h($r['nama_tim']) ?>
    <?php endif; ?>
</p>

<p class="muted">
    <?= mkd_h($r['nama_kontingen']) ?>
</p>

<p>
    Status:
    <span class="tag">
        <?= mkd_h($r['status_verifikasi']) ?>
    </span>
</p>

<?php if (in_array(
    $r['status_verifikasi'],
    ['draft', 'menunggu'],
    true
)): ?>

<form method="post">

<input type="hidden" name="csrf"
       value="<?= mkd_h($_SESSION['mkd_csrf']) ?>">

<input type="hidden" name="pendaftaran_id"
       value="<?= (int)$r['id'] ?>">

<label>
    Alasan Keputusan
    <textarea
        name="alasan"
        maxlength="2000"
        minlength="10"
        required
        placeholder="Tuliskan alasan yang dapat dipertanggungjawabkan..."
    ></textarea>
</label>

<button
    type="submit"
    name="tindakan"
    value="tunda"
    class="btn-tunda">
    Tunda Pemeriksaan
</button>

<button
    type="submit"
    name="tindakan"
    value="tolak"
    class="btn-tolak"
    onclick="return confirm(
        'Tolak peserta simulasi ini?'
    )">
    Tolak Peserta
</button>

</form>

<?php else: ?>

<p class="yellow">
    Entri sudah memiliki status keputusan.
    Perubahan lanjutan terkunci pada modul ini.
</p>

<?php endif; ?>

</section>

<?php endforeach; ?>

<section class="card">
<h2>Riwayat Keputusan</h2>

<?php foreach ($history as $h): ?>

<div class="history">
<strong>
    <?= mkd_h(strtoupper($h['tindakan'])) ?>
</strong>

<p class="muted">
    Entri #<?= (int)$h['pendaftaran_id'] ?>
    · Petugas #<?= (int)$h['petugas_id'] ?>
    · <?= mkd_h($h['created_at']) ?>
</p>

<p>
    <?= mkd_h($h['status_sebelum']) ?>
    →
    <?= mkd_h($h['status_sesudah']) ?>
</p>

<p><?= nl2br(mkd_h($h['alasan'])) ?></p>
</div>

<?php endforeach; ?>

<?php if (!$history): ?>
<p>Belum ada riwayat keputusan.</p>
<?php endif; ?>
</section>

<?php endif; ?>

<section class="card">
<h2>Pengamanan</h2>

<p class="yellow">
Tindakan Tolak pada tahap ini hanya untuk
peserta fiktif di staging.
</p>

<p>
Setiap tindakan dicatat dalam transaksi
yang sama dengan perubahan status.
Riwayat tidak dihapus melalui halaman ini.
</p>

<p>
Keputusan persetujuan belum tersedia.
Data produksi dan Drawing tidak diubah.
</p>
</section>

</main>
</body>
</html>
