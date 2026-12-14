<?php
/**
 * MassKenshi B5.3C.3B.2B.2
 * Form pemeriksaan per atlet - STAGING ONLY.
 * Tidak mengesahkan peserta atau membuka Drawing.
 */
require_once __DIR__ . '/auth_event.php';

header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store');

function b53h($v): string {
    return htmlspecialchars(
        (string)($v ?? ''),
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

const B53_DB = 'perkemij_masskenshi_staging';
const B53_EVENT = 2;

if (!isset($pdo) || !($pdo instanceof PDO)) {
    http_response_code(500);
    exit('Koneksi PDO tidak tersedia.');
}

if (
    (int)($mkEventId ?? 0) !== B53_EVENT ||
    ($mkEventUser['role'] ?? '') !== 'admin_event'
) {
    http_response_code(403);
    exit('Akses khusus Admin Event simulasi.');
}

$petugasId = (int)($_SESSION['mke_user_id'] ?? 0);

if ($petugasId <= 0) {
    http_response_code(403);
    exit('Identitas petugas tidak tersedia.');
}

$pdo->setAttribute(
    PDO::ATTR_ERRMODE,
    PDO::ERRMODE_EXCEPTION
);

if (empty($_SESSION['b53_exam_csrf'])) {
    $_SESSION['b53_exam_csrf'] = bin2hex(random_bytes(32));
}

$errors = [];
$message = '';
$rows = [];

$choices = [
    'belum' => 'Belum diperiksa',
    'sesuai' => 'Sesuai',
    'tidak_sesuai' => 'Tidak sesuai'
];

$weightChoices = $choices + [
    'tidak_berlaku' => 'Tidak berlaku'
];

try {
    // Pastikan ini benar-benar event simulasi staging.
    $checkEvent = $pdo->prepare(
        "SELECT nama
         FROM perkemij_masskenshi_staging.mk_events
         WHERE id = ? AND status = 'persiapan'"
    );
    $checkEvent->execute([B53_EVENT]);

    if (
        $checkEvent->fetchColumn() !==
        'SIMULASI MASSKENSHI 2027'
    ) {
        throw new RuntimeException(
            'Event staging tidak sesuai.'
        );
    }

    // Semua tabel pendukung wajib tersedia.
    foreach ([
        'mk_event_pemeriksaan_atlet',
        'mk_event_riwayat_pemeriksaan_atlet',
        'mk_event_pendaftaran_pemeriksaan'
    ] as $table) {
        $s = $pdo->prepare(
            "SELECT COUNT(*)
             FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = ?
               AND TABLE_NAME = ?"
        );
        $s->execute([B53_DB, $table]);

        if ((int)$s->fetchColumn() !== 1) {
            throw new RuntimeException(
                'Tabel belum tersedia: ' . $table
            );
        }
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!hash_equals(
            $_SESSION['b53_exam_csrf'],
            (string)($_POST['csrf'] ?? '')
        )) {
            throw new RuntimeException(
                'Token keamanan tidak valid.'
            );
        }

        $anggotaId = filter_var(
            $_POST['anggota_id'] ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );

        if (!$anggotaId) {
            throw new RuntimeException(
                'ID anggota tidak valid.'
            );
        }

        $fields = [
            'status_dokumen',
            'status_usia',
            'status_kategori',
            'status_berat'
        ];

        $data = [];

        foreach ($fields as $field) {
            $value = (string)($_POST[$field] ?? '');

            $allowed = $field === 'status_berat'
                ? $weightChoices
                : $choices;

            if (!array_key_exists($value, $allowed)) {
                throw new RuntimeException(
                    'Pilihan pemeriksaan tidak valid.'
                );
            }

            $data[$field] = $value;
        }

        $rawWeight = trim(
            (string)($_POST['berat_terukur'] ?? '')
        );

        $weight = null;

        if ($rawWeight !== '') {
            if (
                !is_numeric($rawWeight) ||
                (float)$rawWeight <= 0 ||
                (float)$rawWeight > 500
            ) {
                throw new RuntimeException(
                    'Berat badan tidak valid.'
                );
            }

            $weight = round((float)$rawWeight, 2);
        }

        $note = trim(
            (string)($_POST['catatan'] ?? '')
        );

        if (mb_strlen($note, 'UTF-8') > 2000) {
            throw new RuntimeException(
                'Catatan maksimal 2000 karakter.'
            );
        }

        if (
            in_array('tidak_sesuai', $data, true) &&
            $note === ''
        ) {
            throw new RuntimeException(
                'Ketidaksesuaian harus disertai catatan.'
            );
        }

        $pdo->beginTransaction();

        // Identitas anggota berasal dari DB, bukan form.
        $s = $pdo->prepare(
            "SELECT
                a.id AS anggota_id,
                p.id AS pendaftaran_id,
                p.event_id,
                k.jenis,
                p.status_verifikasi,
                x.keputusan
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
             LEFT JOIN perkemij_masskenshi_staging.mk_event_pendaftaran_pemeriksaan x
               ON x.pendaftaran_id = p.id
             WHERE a.id = ?
               AND p.event_id = ?
               AND p.is_active = 1
               AND t.is_active = 1
             FOR UPDATE"
        );

        $s->execute([$anggotaId, B53_EVENT]);
        $target = $s->fetch(PDO::FETCH_ASSOC);

        if (!$target) {
            throw new RuntimeException(
                'Anggota tidak ditemukan pada event ini.'
            );
        }

        if (
            $target['status_verifikasi'] !== 'draft' &&
            $target['status_verifikasi'] !== 'menunggu'
        ) {
            throw new RuntimeException(
                'Status pendaftaran tidak dapat diedit.'
            );
        }

        if (
            $target['keputusan'] !== null &&
            $target['keputusan'] !== 'belum'
        ) {
            throw new RuntimeException(
                'Peserta sudah memiliki keputusan.'
            );
        }

        if (
            $target['jenis'] === 'randori' &&
            $data['status_berat'] === 'tidak_berlaku'
        ) {
            throw new RuntimeException(
                'Pemeriksaan berat Randori wajib berlaku.'
            );
        }

        if (
            $target['jenis'] === 'randori' &&
            $data['status_berat'] === 'sesuai' &&
            $weight === null
        ) {
            throw new RuntimeException(
                'Isi berat terukur sebelum menandai sesuai.'
            );
        }

        if (
            $target['jenis'] !== 'randori' &&
            $data['status_berat'] === 'sesuai' &&
            $weight === null
        ) {
            throw new RuntimeException(
                'Berat terukur diperlukan jika dinyatakan sesuai.'
            );
        }

        // Ambil catatan sebelumnya dan kunci baris.
        $s = $pdo->prepare(
            "SELECT
                status_dokumen,
                status_usia,
                status_kategori,
                status_berat,
                berat_terukur,
                catatan
             FROM perkemij_masskenshi_staging.mk_event_pemeriksaan_atlet
             WHERE anggota_id = ?
             FOR UPDATE"
        );

        $s->execute([$anggotaId]);
        $before = $s->fetch(PDO::FETCH_ASSOC) ?: null;

        $after = $data + [
            'berat_terukur' => $weight,
            'catatan' => $note
        ];

        if ($before === null) {
            $s = $pdo->prepare(
                "INSERT INTO
                 perkemij_masskenshi_staging.mk_event_pemeriksaan_atlet
                 (
                    anggota_id,
                    status_dokumen,
                    status_usia,
                    status_kategori,
                    status_berat,
                    berat_terukur,
                    catatan,
                    petugas_id,
                    diperiksa_pada
                 )
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())"
            );

            $s->execute([
                $anggotaId,
                $data['status_dokumen'],
                $data['status_usia'],
                $data['status_kategori'],
                $data['status_berat'],
                $weight,
                $note,
                $petugasId
            ]);

            $action = 'buat';
        } else {
            $s = $pdo->prepare(
                "UPDATE
                 perkemij_masskenshi_staging.mk_event_pemeriksaan_atlet
                 SET
                    status_dokumen = ?,
                    status_usia = ?,
                    status_kategori = ?,
                    status_berat = ?,
                    berat_terukur = ?,
                    catatan = ?,
                    petugas_id = ?,
                    diperiksa_pada = NOW()
                 WHERE anggota_id = ?"
            );

            $s->execute([
                $data['status_dokumen'],
                $data['status_usia'],
                $data['status_kategori'],
                $data['status_berat'],
                $weight,
                $note,
                $petugasId,
                $anggotaId
            ]);

            $action = 'ubah';
        }

        // Riwayat wajib berhasil sebelum COMMIT.
        $s = $pdo->prepare(
            "INSERT INTO
             perkemij_masskenshi_staging.mk_event_riwayat_pemeriksaan_atlet
             (
                event_id,
                pendaftaran_id,
                anggota_id,
                petugas_id,
                aksi,
                sebelum_json,
                sesudah_json
             )
             VALUES (?, ?, ?, ?, ?, ?, ?)"
        );

        $s->execute([
            B53_EVENT,
            $target['pendaftaran_id'],
            $anggotaId,
            $petugasId,
            $action,
            $before === null
                ? null
                : json_encode($before, JSON_THROW_ON_ERROR),
            json_encode($after, JSON_THROW_ON_ERROR)
        ]);

        $pdo->commit();

        // PRG: cegah kirim ulang saat refresh.
        $_SESSION['b53_exam_notice'] =
            'Pemeriksaan disimpan beserta riwayatnya.';

        header(
            'Location: ' .
            basename(__FILE__),
            true,
            303
        );
        exit;
    }

    if (!empty($_SESSION['b53_exam_notice'])) {
        $message = $_SESSION['b53_exam_notice'];
        unset($_SESSION['b53_exam_notice']);
    }

    $s = $pdo->prepare(
        "SELECT
            a.id AS anggota_id,
            p.id AS pendaftaran_id,
            k.nama_kelas,
            k.jenis,
            c.nama_kontingen,
            t.nama_lengkap,
            t.tanggal_lahir,
            t.jenis_kelamin,
            x.status_dokumen,
            x.status_usia,
            x.status_kategori,
            x.status_berat,
            x.berat_terukur,
            x.catatan,
            y.keputusan
         FROM perkemij_masskenshi_staging.mk_event_pendaftaran_anggota a
         JOIN perkemij_masskenshi_staging.mk_event_pendaftaran p
           ON p.id = a.pendaftaran_id
          AND p.event_id = a.event_id
          AND p.kontingen_id = a.kontingen_id
         JOIN perkemij_masskenshi_staging.mk_event_kelas k
           ON k.id = p.kelas_id
          AND k.event_id = p.event_id
         JOIN perkemij_masskenshi_staging.mk_event_kontingen c
           ON c.id = p.kontingen_id
          AND c.event_id = p.event_id
         JOIN perkemij_masskenshi_staging.mk_event_atlet t
           ON t.id = a.atlet_id
          AND t.event_id = p.event_id
          AND t.kontingen_id = p.kontingen_id
         LEFT JOIN perkemij_masskenshi_staging.mk_event_pemeriksaan_atlet x
           ON x.anggota_id = a.id
         LEFT JOIN perkemij_masskenshi_staging.mk_event_pendaftaran_pemeriksaan y
           ON y.pendaftaran_id = p.id
         WHERE p.event_id = ?
           AND p.is_active = 1
           AND p.status_verifikasi IN ('draft','menunggu')
           AND t.is_active = 1
           AND (y.keputusan IS NULL OR y.keputusan = 'belum')
         ORDER BY p.id, a.urutan
         LIMIT 100"
    );

    $s->execute([B53_EVENT]);
    $rows = $s->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('[B53 Periksa Atlet] ' . $e->getMessage());

    $errors[] =
        'Operasi gagal. Periksa struktur staging, ' .
        'sesi petugas, dan log PHP.';
}

function b53select(
    string $field,
    ?string $current,
    array $options
): void {
    echo '<select name="' . b53h($field) . '">';

    foreach ($options as $value => $label) {
        $selected = ($current ?? 'belum') === $value
            ? ' selected'
            : '';

        echo '<option value="' . b53h($value) . '"' .
            $selected . '>' . b53h($label) . '</option>';
    }

    echo '</select>';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>MassKenshi - Pemeriksaan Atlet</title>
<style>
*{box-sizing:border-box}
body{
    margin:0;
    padding:28px 16px;
    background:#090f1d;
    color:#eff4ff;
    font-family:Arial,sans-serif;
}
main{max-width:1080px;margin:auto}
h1{font-size:30px}
h2{font-size:21px}
p{line-height:1.6}
.muted{color:#acc1dc}
.card{
    background:#19253b;
    border:1px solid #344860;
    border-radius:15px;
    padding:22px;
    margin:16px 0;
}
.grid{
    display:grid;
    grid-template-columns:repeat(2,1fr);
    gap:15px;
}
label{
    display:block;
    color:#c5d6ef;
    font-size:14px;
}
select,input,textarea{
    display:block;
    width:100%;
    padding:12px;
    margin-top:8px;
    border:1px solid #405672;
    border-radius:9px;
    color:#f3f7ff;
    background:#101a2b;
    font:inherit;
}
textarea{min-height:80px}
button{
    background:#d93c59;
    color:white;
    border:0;
    border-radius:9px;
    padding:13px 22px;
    margin-top:17px;
    cursor:pointer;
    font-weight:bold;
}
.green{color:#37e5a7}
.yellow{color:#ffd16d}
.red{color:#ff8585}
a{color:#3ddbc7}
@media(max-width:700px){
    .grid{grid-template-columns:1fr}
}
</style>
</head>
<body>
<main>
    <p>
        <a href="verifikasi_peserta_b53c3b1.php">
            &larr; Pratinjau Verifikasi
        </a>
    </p>

    <h1>Pemeriksaan Kelayakan per Atlet</h1>
    <p class="muted">
        MassKenshi B5.3C.3B.2B.2 · STAGING ONLY
    </p>

    <section class="card">
        <h2>SIMULASI MASSKENSHI 2027</h2>
        <p>
            Database:
            <strong><?= b53h(B53_DB) ?></strong>
        </p>
        <p class="yellow">
            Menyimpan catatan pemeriksaan dan riwayat.
            Tidak menyetujui peserta atau membuka Drawing.
        </p>
    </section>

    <?php if ($message): ?>
        <div class="card green"><?= b53h($message) ?></div>
    <?php endif; ?>

    <?php foreach ($errors as $error): ?>
        <div class="card red"><?= b53h($error) ?></div>
    <?php endforeach; ?>

    <?php if (!$errors): ?>
        <?php foreach ($rows as $r): ?>
        <section class="card">
            <h2><?= b53h($r['nama_lengkap']) ?></h2>
            <p class="muted">
                <?= b53h($r['nama_kelas']) ?> ·
                <?= b53h($r['nama_kontingen']) ?> ·
                Anggota #<?= (int)$r['anggota_id'] ?>
            </p>

            <p class="muted">
                Jenis kelamin:
                <?= b53h($r['jenis_kelamin']) ?>
                · Tanggal lahir:
                <?= b53h($r['tanggal_lahir']) ?>
            </p>

            <form method="post">
                <input type="hidden" name="csrf"
                    value="<?= b53h($_SESSION['b53_exam_csrf']) ?>">
                <input type="hidden" name="anggota_id"
                    value="<?= (int)$r['anggota_id'] ?>">

                <div class="grid">
                    <label>Dokumen
                        <?php b53select(
                            'status_dokumen',
                            $r['status_dokumen'],
                            $choices
                        ); ?>
                    </label>

                    <label>Usia
                        <?php b53select(
                            'status_usia',
                            $r['status_usia'],
                            $choices
                        ); ?>
                    </label>

                    <label>Kategori
                        <?php b53select(
                            'status_kategori',
                            $r['status_kategori'],
                            $choices
                        ); ?>
                    </label>

                    <label>Berat Badan
                        <?php b53select(
                            'status_berat',
                            $r['status_berat'],
                            $weightChoices
                        ); ?>
                    </label>

                    <label>Berat Terukur (kg)
                        <input type="number"
                            name="berat_terukur"
                            min="0.01"
                            max="500"
                            step="0.01"
                            value="<?= b53h(
                                $r['berat_terukur']
                            ) ?>">
                    </label>
                </div>

                <label style="margin-top:16px">
                    Catatan Pemeriksaan
                    <textarea name="catatan"
                        maxlength="2000"><?= b53h(
                            $r['catatan']
                        ) ?></textarea>
                </label>

                <button type="submit">
                    Simpan Pemeriksaan
                </button>
            </form>
        </section>
        <?php endforeach; ?>

        <?php if (!$rows): ?>
            <section class="card">
                Belum ada anggota yang dapat diperiksa
                pada event simulasi.
            </section>
        <?php endif; ?>
    <?php endif; ?>
</main>
</body>
</html>
