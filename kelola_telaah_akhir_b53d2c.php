<?php
/**
 * MassKenshi V5.02B - B5.3D.2C
 * Pencatatan Aturan Berat dan Bukti Timbang
 *
 * KHUSUS STAGING / EVENT SIMULASI ID 2
 * Tidak mengubah produksi, keputusan peserta,
 * pengesahan atau Drawing.
 */

require_once __DIR__ . '/auth_event.php';

header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

const TEST_DB = 'perkemij_masskenshi_staging';
const TEST_EVENT = 2;

function h53($v): string {
    return htmlspecialchars(
        (string)($v ?? ''),
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

if (
    !isset($pdo) ||
    !($pdo instanceof PDO) ||
    (int)($mkEventId ?? 0) !== TEST_EVENT ||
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

$petugasId = (int)$_SESSION['mke_user_id'];

if (empty($_SESSION['b53d2c_csrf'])) {
    $_SESSION['b53d2c_csrf'] =
        bin2hex(random_bytes(32));
}

$error = '';
$success = '';
$classes = [];
$athletes = [];
$evidence = [];

try {
    // Pastikan event target benar-benar event simulasi.
    $s = $pdo->prepare(
        "SELECT nama
         FROM perkemij_masskenshi_staging.mk_events
         WHERE id = ?
           AND status = 'persiapan'"
    );
    $s->execute([TEST_EVENT]);

    if (
        $s->fetchColumn() !==
        'SIMULASI MASSKENSHI 2027'
    ) {
        throw new RuntimeException(
            'Identitas event staging tidak sesuai.'
        );
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $token = (string)($_POST['csrf'] ?? '');

        if (!hash_equals(
            $_SESSION['b53d2c_csrf'],
            $token
        )) {
            throw new RuntimeException(
                'Token keamanan tidak valid.'
            );
        }

        if (($_POST['konfirmasi'] ?? '') !== 'ya') {
            throw new RuntimeException(
                'Konfirmasi data simulasi diperlukan.'
            );
        }

        $aksi = (string)($_POST['aksi'] ?? '');

        $pdo->beginTransaction();

        // Kunci event simulasi selama transaksi.
        $s = $pdo->prepare(
            "SELECT id
             FROM perkemij_masskenshi_staging.mk_events
             WHERE id = ?
               AND status = 'persiapan'
             FOR UPDATE"
        );
        $s->execute([TEST_EVENT]);

        if (!$s->fetchColumn()) {
            throw new RuntimeException(
                'Event simulasi tidak aktif.'
            );
        }

        if ($aksi === 'aturan') {

            // ===============================
            // PENETAPAN ATURAN BERAT
            // ===============================
            $kelasId = filter_var(
                $_POST['kelas_id'] ?? null,
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1]]
            );

            $minInklusif = (string)(
                $_POST['batas_min_inklusif'] ?? ''
            );

            $maxInklusif = (string)(
                $_POST['batas_max_inklusif'] ?? ''
            );

            $dasar = trim(
                (string)($_POST['dasar_aturan'] ?? '')
            );

            $catatan = trim(
                (string)($_POST['catatan'] ?? '')
            );

            if (
                !$kelasId ||
                !in_array(
                    $minInklusif,
                    ['ya', 'tidak'],
                    true
                ) ||
                !in_array(
                    $maxInklusif,
                    ['ya', 'tidak'],
                    true
                )
            ) {
                throw new RuntimeException(
                    'Konfigurasi aturan tidak valid.'
                );
            }

            if (
                strlen($dasar) < 10 ||
                strlen($dasar) > 255 ||
                strlen($catatan) > 2000
            ) {
                throw new RuntimeException(
                    'Dasar aturan wajib 10-255 karakter. ' .
                    'Catatan maksimal 2000 karakter.'
                );
            }

            // Semua penetapan pada tahap ini
            // wajib diberi label simulasi.
            if (
                stripos($dasar, 'SIMULASI') === false
            ) {
                throw new RuntimeException(
                    'Dasar aturan wajib mencantumkan ' .
                    'SIMULASI karena belum berlaku resmi.'
                );
            }

            $s = $pdo->prepare(
                "SELECT
                    k.id,
                    cfg.berat_min,
                    cfg.berat_max
                 FROM perkemij_masskenshi_staging.mk_event_kelas k
                 JOIN perkemij_masskenshi_staging.mk_event_kelas_config cfg
                   ON cfg.kelas_id = k.id
                 WHERE k.id = ?
                   AND k.event_id = ?
                   AND k.jenis = 'randori'
                   AND k.is_active = 1
                 FOR UPDATE"
            );

            $s->execute([$kelasId, TEST_EVENT]);
            $kelas = $s->fetch(PDO::FETCH_ASSOC);

            if (!$kelas) {
                throw new RuntimeException(
                    'Kelas Randori tidak ditemukan.'
                );
            }

            if (
                $kelas['berat_min'] === null ||
                $kelas['berat_max'] === null ||
                (float)$kelas['berat_min'] >=
                (float)$kelas['berat_max']
            ) {
                throw new RuntimeException(
                    'Batas berat kelas belum valid.'
                );
            }

            // INSERT, bukan UPDATE:
            // penetapan yang ada tidak ditimpa.
            $s = $pdo->prepare(
                "INSERT INTO
                 perkemij_masskenshi_staging.mk_event_aturan_berat
                 (
                    kelas_id,
                    batas_min_inklusif,
                    batas_max_inklusif,
                    dasar_aturan,
                    catatan,
                    ditetapkan_oleh,
                    ditetapkan_pada
                 )
                 VALUES (?, ?, ?, ?, ?, ?, NOW())"
            );

            $s->execute([
                $kelasId,
                $minInklusif,
                $maxInklusif,
                $dasar,
                $catatan,
                $petugasId
            ]);

            $notice =
                'Aturan berat simulasi berhasil dicatat.';

        } elseif ($aksi === 'timbang') {

            // ===============================
            // PENCATATAN BUKTI TIMBANG
            // ===============================
            $anggotaId = filter_var(
                $_POST['anggota_id'] ?? null,
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1]]
            );

            $rawWeight = trim(
                (string)($_POST['berat_terukur'] ?? '')
            );

            $rawTime = trim(
                (string)($_POST['waktu_timbang'] ?? '')
            );

            $referensi = trim(
                (string)($_POST['referensi_bukti'] ?? '')
            );

            $catatan = trim(
                (string)($_POST['catatan'] ?? '')
            );

            if (!$anggotaId) {
                throw new RuntimeException(
                    'Anggota tidak valid.'
                );
            }

            if (
                !preg_match(
                    '/^\d{1,3}(?:\.\d{1,2})?$/',
                    $rawWeight
                ) ||
                (float)$rawWeight <= 0 ||
                (float)$rawWeight > 500
            ) {
                throw new RuntimeException(
                    'Berat harus 0,01-500,00 kg ' .
                    'dengan maksimal dua desimal.'
                );
            }

            $time = DateTimeImmutable::createFromFormat(
                '!Y-m-d\TH:i',
                $rawTime
            );

            if (
                !$time ||
                $time->format('Y-m-d\TH:i') !== $rawTime ||
                $time > new DateTimeImmutable('now')
            ) {
                throw new RuntimeException(
                    'Waktu timbang tidak valid ' .
                    'atau berada di masa depan.'
                );
            }

            if (
                strlen($referensi) < 5 ||
                strlen($referensi) > 255 ||
                strlen($catatan) > 2000
            ) {
                throw new RuntimeException(
                    'Referensi bukti wajib 5-255 karakter. ' .
                    'Catatan maksimal 2000 karakter.'
                );
            }

            // Pastikan hanya anggota Randori
            // dengan pendaftaran aktif yang diproses.
            $s = $pdo->prepare(
                "SELECT
                    a.id,
                    p.status_verifikasi
                 FROM perkemij_masskenshi_staging.mk_event_pendaftaran_anggota a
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
                 WHERE a.id = ?
                   AND p.event_id = ?
                   AND p.is_active = 1
                   AND k.jenis = 'randori'
                   AND t.is_active = 1
                 FOR UPDATE"
            );

            $s->execute([$anggotaId, TEST_EVENT]);
            $target = $s->fetch(PDO::FETCH_ASSOC);

            if (
                !$target ||
                !in_array(
                    $target['status_verifikasi'],
                    ['draft', 'menunggu'],
                    true
                )
            ) {
                throw new RuntimeException(
                    'Peserta tidak boleh diproses.'
                );
            }

            // Catatan baru selalu berstatus dicatat.
            // Tidak boleh otomatis terverifikasi.
            $s = $pdo->prepare(
                "INSERT INTO
                 perkemij_masskenshi_staging.mk_event_bukti_timbang
                 (
                    anggota_id,
                    berat_terukur,
                    waktu_timbang,
                    petugas_id,
                    referensi_bukti,
                    catatan,
                    status_bukti
                 )
                 VALUES (?, ?, ?, ?, ?, ?, 'dicatat')"
            );

            $s->execute([
                $anggotaId,
                $rawWeight,
                $time->format('Y-m-d H:i:s'),
                $petugasId,
                $referensi,
                $catatan
            ]);

            $notice =
                'Bukti timbang berhasil dicatat. ' .
                'Status masih BELUM TERVERIFIKASI.';

        } else {
            throw new RuntimeException(
                'Aksi tidak dikenal.'
            );
        }

        $pdo->commit();

        $_SESSION['b53d2c_notice'] = $notice;

        header(
            'Location: ' . basename(__FILE__),
            true,
            303
        );
        exit;
    }

    if (!empty($_SESSION['b53d2c_notice'])) {
        $success = $_SESSION['b53d2c_notice'];
        unset($_SESSION['b53d2c_notice']);
    }

    // ===============================
    // BACA KELAS DAN ATURAN
    // ===============================
    $s = $pdo->prepare(
        "SELECT
            k.id,
            k.nama_kelas,
            cfg.berat_min,
            cfg.berat_max,
            b.batas_min_inklusif,
            b.batas_max_inklusif,
            b.dasar_aturan,
            b.ditetapkan_oleh,
            b.ditetapkan_pada
         FROM perkemij_masskenshi_staging.mk_event_kelas k
         JOIN perkemij_masskenshi_staging.mk_event_kelas_config cfg
           ON cfg.kelas_id = k.id
         LEFT JOIN perkemij_masskenshi_staging.mk_event_aturan_berat b
           ON b.kelas_id = k.id
         WHERE k.event_id = ?
           AND k.jenis = 'randori'
           AND k.is_active = 1
         ORDER BY k.id"
    );

    $s->execute([TEST_EVENT]);
    $classes = $s->fetchAll(PDO::FETCH_ASSOC);

    // ===============================
    // BACA PESERTA RANDORI
    // ===============================
    $s = $pdo->prepare(
        "SELECT
            a.id AS anggota_id,
            p.id AS pendaftaran_id,
            p.status_verifikasi,
            t.nama_lengkap,
            k.nama_kelas
         FROM perkemij_masskenshi_staging.mk_event_pendaftaran_anggota a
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
         WHERE p.event_id = ?
           AND p.is_active = 1
           AND k.jenis = 'randori'
           AND t.is_active = 1
         ORDER BY p.id, a.urutan"
    );

    $s->execute([TEST_EVENT]);
    $athletes = $s->fetchAll(PDO::FETCH_ASSOC);

    // ===============================
    // BACA RIWAYAT BUKTI TIMBANG
    // ===============================
    $s = $pdo->prepare(
        "SELECT
            b.id,
            b.anggota_id,
            b.berat_terukur,
            b.waktu_timbang,
            b.petugas_id,
            b.referensi_bukti,
            b.status_bukti,
            b.created_at,
            t.nama_lengkap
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
         WHERE p.event_id = ?
         ORDER BY b.id DESC
         LIMIT 50"
    );

    $s->execute([TEST_EVENT]);
    $evidence = $s->fetchAll(PDO::FETCH_ASSOC);


} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log(
        '[MassKenshi B53D2C] ' .
        $e->getMessage()
    );

    $kode = $e instanceof PDOException
        ? (string)$e->getCode()
        : 'PHP';

    $nomor = $e instanceof PDOException
        ? (string)($e->errorInfo[1] ?? '-')
        : '-';

    $error =
        'DIAGNOSTIK STAGING — ' .
        'SQLSTATE: ' . $kode .
        ' | MySQL Error: ' . $nomor .
        ' | Pesan: ' . $e->getMessage();
}

?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport"
      content="width=device-width,initial-scale=1">

<title>MassKenshi - Telaah Akhir</title>

<style>
*{box-sizing:border-box}
body{
    margin:0;
    padding:28px 15px;
    background:#090f1d;
    color:#edf4ff;
    font-family:Arial,sans-serif;
}
main{max-width:1100px;margin:auto}
h1{font-size:30px}
h2{font-size:21px}
p{line-height:1.65}
.card{
    background:#19253b;
    border:1px solid #354760;
    border-radius:15px;
    padding:23px;
    margin:17px 0;
}
.grid{
    display:grid;
    grid-template-columns:repeat(2,1fr);
    gap:14px;
}
label{
    display:block;
    font-size:14px;
    color:#c5d7ef;
}
input,select,textarea{
    display:block;
    width:100%;
    margin-top:7px;
    padding:12px;
    border:1px solid #405675;
    border-radius:9px;
    background:#101b2d;
    color:white;
    font:inherit;
}
input[type=checkbox]{
    width:auto;
    display:inline-block;
}
textarea{min-height:80px}
button{
    background:#d83a56;
    color:white;
    font-weight:bold;
    border:0;
    border-radius:9px;
    padding:13px 21px;
    cursor:pointer;
    margin-top:15px;
}
button:disabled{
    background:#43516a;
    cursor:not-allowed;
}
.muted{color:#aebfdd}
.green{color:#37e0a3}
.yellow{color:#ffd16b}
.red{color:#ff8585}
a{color:#40dfcb}
table{width:100%;border-collapse:collapse}
th,td{
    text-align:left;
    vertical-align:top;
    padding:11px;
    border-bottom:1px solid #354760;
    font-size:13px;
}
th{color:#bcd0ea}
.tablewrap{overflow-x:auto}
@media(max-width:700px){
    .grid{grid-template-columns:1fr}
}
</style>
</head>
<body>
<main>

<p>
    <a href="telaah_akhir_b53d2b.php">
        &larr; Pratinjau Telaah Akhir
    </a>
</p>

<h1>Manajemen Aturan Berat & Bukti Timbang</h1>

<p class="muted">
    MassKenshi B5.3D.2C · STAGING ONLY
</p>

<section class="card">
    <h2>SIMULASI MASSKENSHI 2027</h2>
    <p>Database: <?= h53(TEST_DB) ?></p>
    <p class="yellow">
        Aturan dan bukti hanya dicatat untuk simulasi.
        Penyimpanan tidak mengesahkan atlet atau membuka Drawing.
    </p>
</section>

<?php if ($success): ?>
    <section class="card green">
        <?= h53($success) ?>
    </section>
<?php endif; ?>

<?php if ($error): ?>
    <section class="card red">
        <?= h53($error) ?>
    </section>
<?php endif; ?>

<?php if (!$error): ?>

<section class="card">
    <h2>1. Penetapan Ketentuan Berat</h2>

    <?php foreach ($classes as $c): ?>
    <div style="border-top:1px solid #354760;padding:14px 0">
        <h3><?= h53($c['nama_kelas']) ?></h3>

        <p class="muted">
            Rentang:
            <?= h53($c['berat_min']) ?>
            –
            <?= h53($c['berat_max']) ?> kg
        </p>

        <?php if ($c['dasar_aturan'] !== null): ?>
            <p class="green">
                Aturan simulasi sudah tercatat.
            </p>
            <p>
                Batas minimum:
                <?= h53($c['batas_min_inklusif']) ?>
                · Batas maksimum:
                <?= h53($c['batas_max_inklusif']) ?>
            </p>
            <p class="muted">
                Dasar:
                <?= h53($c['dasar_aturan']) ?>
                · Petugas #<?= (int)$c['ditetapkan_oleh'] ?>
                · <?= h53($c['ditetapkan_pada']) ?>
            </p>
        <?php else: ?>

        <form method="post">
            <input type="hidden" name="csrf"
                   value="<?= h53($_SESSION['b53d2c_csrf']) ?>">
            <input type="hidden" name="aksi" value="aturan">
            <input type="hidden" name="kelas_id"
                   value="<?= (int)$c['id'] ?>">

            <div class="grid">
                <label>Batas Minimum
                    <select name="batas_min_inklusif" required>
                        <option value="">-- Pilih --</option>
                        <option value="ya">
                            Termasuk batas minimum
                        </option>
                        <option value="tidak">
                            Tidak termasuk batas minimum
                        </option>
                    </select>
                </label>

                <label>Batas Maksimum
                    <select name="batas_max_inklusif" required>
                        <option value="">-- Pilih --</option>
                        <option value="ya">
                            Termasuk batas maksimum
                        </option>
                        <option value="tidak">
                            Tidak termasuk batas maksimum
                        </option>
                    </select>
                </label>
            </div>

            <label>Dasar Aturan Simulasi
                <input type="text"
                    name="dasar_aturan"
                    maxlength="255"
                    required
                    placeholder="SIMULASI - aturan batas berat untuk pengujian">
            </label>

            <label>Catatan
                <textarea name="catatan"
                    maxlength="2000"></textarea>
            </label>

            <label>
                <input type="checkbox"
                    name="konfirmasi"
                    value="ya" required>
                Saya memahami ini hanya aturan simulasi.
            </label>

            <button type="submit">
                Simpan Ketentuan Berat
            </button>
        </form>

        <?php endif; ?>
    </div>
    <?php endforeach; ?>
</section>

<section class="card">
    <h2>2. Catat Bukti Penimbangan</h2>

    <form method="post">
        <input type="hidden" name="csrf"
               value="<?= h53($_SESSION['b53d2c_csrf']) ?>">
        <input type="hidden" name="aksi" value="timbang">

        <div class="grid">
            <label>Atlet Randori
                <select name="anggota_id" required>
                    <option value="">-- Pilih atlet --</option>

                    <?php foreach ($athletes as $a): ?>
                        <?php if (in_array(
                            $a['status_verifikasi'],
                            ['draft', 'menunggu'],
                            true
                        )): ?>
                        <option value="<?= (int)$a['anggota_id'] ?>">
                            <?= h53($a['nama_lengkap']) ?>
                            — <?= h53($a['nama_kelas']) ?>
                        </option>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </select>
            </label>

            <label>Berat Terukur (kg)
                <input type="number"
                    name="berat_terukur"
                    min="0.01"
                    max="500"
                    step="0.01"
                    required>
            </label>

            <label>Waktu Timbang
                <input type="datetime-local"
                    name="waktu_timbang"
                    required>
            </label>

            <label>Referensi Bukti
                <input type="text"
                    name="referensi_bukti"
                    maxlength="255"
                    required
                    placeholder="Contoh: SIMULASI-BERITA-ACARA-001">
            </label>
        </div>

        <label>Catatan Penimbangan
            <textarea name="catatan"
                maxlength="2000"></textarea>
        </label>

        <label>
            <input type="checkbox"
                name="konfirmasi"
                value="ya" required>
            Saya menyatakan data ini merupakan
            catatan pengujian yang dapat ditelusuri.
        </label>

        <button type="submit">
            Simpan Bukti Timbang
        </button>
    </form>
</section>

<section class="card">
    <h2>3. Riwayat Bukti Timbang</h2>

    <div class="tablewrap">
    <table>
        <thead>
        <tr>
            <th>ID</th>
            <th>Atlet</th>
            <th>Berat</th>
            <th>Waktu Timbang</th>
            <th>Referensi</th>
            <th>Petugas</th>
            <th>Status</th>
        </tr>
        </thead>
        <tbody>

        <?php foreach ($evidence as $b): ?>
        <tr>
            <td><?= (int)$b['id'] ?></td>
            <td><?= h53($b['nama_lengkap']) ?></td>
            <td><?= h53($b['berat_terukur']) ?> kg</td>
            <td><?= h53($b['waktu_timbang']) ?></td>
            <td><?= h53($b['referensi_bukti']) ?></td>
            <td>#<?= (int)$b['petugas_id'] ?></td>
            <td><?= h53($b['status_bukti']) ?></td>
        </tr>
        <?php endforeach; ?>

        <?php if (!$evidence): ?>
        <tr>
            <td colspan="7">
                Belum ada bukti penimbangan tercatat.
            </td>
        </tr>
        <?php endif; ?>

        </tbody>
    </table>
    </div>
</section>

<?php endif; ?>

<section class="card">
    <h2>Pengamanan</h2>
    <p class="yellow">
        Status bukti baru selalu "dicatat",
        bukan "terverifikasi".
    </p>
    <p>
        Aturan berat yang sudah disimpan tidak dapat
        diganti dari halaman ini. Koreksi aturan
        membutuhkan mekanisme revisi berjejak
        pada tahap berikutnya.
    </p>
    <p>
        Tidak ada tombol Setujui Peserta,
        tidak ada perubahan ke database produksi,
        dan Drawing tetap terkunci.
    </p>
</section>

</main>
</body>
</html>
