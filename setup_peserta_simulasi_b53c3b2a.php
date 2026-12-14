<?php
/**
 * MassKenshi V5.02B - B5.3C.3B.2A
 * Membuat peserta fiktif khusus database STAGING.
 * Tidak mengubah database produksi.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/config.php';

header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store');

function mkh($v): string {
    return htmlspecialchars(
        (string)$v,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

$v = $_SESSION['mk501_verified_v4'] ?? null;

$authorized =
    !empty($_SESSION['admin_logged_in']) &&
    is_array($v) &&
    !empty($v['id']) &&
    !empty($v['username']) &&
    isset($v['expires']) &&
    is_numeric($v['expires']) &&
    (int)$v['expires'] > time();

if (!$authorized) {
    http_response_code(403);
    exit('Verifikasi ulang Super Admin diperlukan.');
}

if (!isset($pdo) || !($pdo instanceof PDO)) {
    http_response_code(500);
    exit('Koneksi PDO tidak tersedia.');
}

$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

const DB_TEST = 'perkemij_masskenshi_staging';
const EVENT_TEST = 2;
const MARKER = 'B53TEST-2027';

if (empty($_SESSION['mk_b53seed_csrf'])) {
    $_SESSION['mk_b53seed_csrf'] = bin2hex(random_bytes(32));
}

$errors = [];
$success = '';
$eventName = '';
$exists = false;

try {
    $tables = [
        'mk_events',
        'mk_event_kelas',
        'mk_event_kelas_config',
        'mk_event_kontingen',
        'mk_event_atlet',
        'mk_event_pendaftaran',
        'mk_event_pendaftaran_anggota',
        'mk_event_pendaftaran_pemeriksaan'
    ];

    $q = $pdo->prepare(
        "SELECT COUNT(*)
         FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = ?
           AND TABLE_NAME = ?"
    );

    foreach ($tables as $table) {
        $q->execute([DB_TEST, $table]);

        if ((int)$q->fetchColumn() !== 1) {
            throw new RuntimeException(
                'Tabel staging belum tersedia: ' . $table
            );
        }
    }

    $q = $pdo->prepare(
        "SELECT nama FROM
         perkemij_masskenshi_staging.mk_events
         WHERE id = ? AND status = 'persiapan'"
    );
    $q->execute([EVENT_TEST]);
    $eventName = (string)($q->fetchColumn() ?: '');

    if ($eventName !== 'SIMULASI MASSKENSHI 2027') {
        throw new RuntimeException(
            'Identitas atau status Event 2 di staging ' .
            'belum sesuai. Instalasi dibatalkan.'
        );
    }

    $q = $pdo->prepare(
        "SELECT COUNT(*)
         FROM perkemij_masskenshi_staging.mk_event_kelas
         WHERE event_id = ?
           AND kode_kelas = ?"
    );
    $q->execute([EVENT_TEST, MARKER . '-RANDORI']);
    $exists = (int)$q->fetchColumn() > 0;

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!hash_equals(
            $_SESSION['mk_b53seed_csrf'],
            (string)($_POST['csrf'] ?? '')
        )) {
            throw new RuntimeException('Token keamanan tidak valid.');
        }

        if (($_POST['confirm'] ?? '') !== 'yes') {
            throw new RuntimeException(
                'Konfirmasi backup staging diperlukan.'
            );
        }

        if ($exists) {
            throw new RuntimeException(
                'Data uji dengan penanda ini sudah tersedia. ' .
                'Installer tidak akan membuat duplikat.'
            );
        }

        $pdo->beginTransaction();

        // Kunci event simulasi saat persiapan fixture.
        $q = $pdo->prepare(
            "SELECT id FROM
             perkemij_masskenshi_staging.mk_events
             WHERE id = ? AND status = 'persiapan'
             FOR UPDATE"
        );
        $q->execute([EVENT_TEST]);

        if (!$q->fetchColumn()) {
            throw new RuntimeException(
                'Event simulasi tidak tersedia.'
            );
        }

        // Pastikan installer tidak dijalankan berulang.
        $q = $pdo->prepare(
            "SELECT COUNT(*)
             FROM perkemij_masskenshi_staging.mk_event_kelas
             WHERE event_id = ?
               AND kode_kelas IN (?, ?)"
        );
        $q->execute([
            EVENT_TEST,
            MARKER . '-RANDORI',
            MARKER . '-EMBU'
        ]);

        if ((int)$q->fetchColumn() !== 0) {
            throw new RuntimeException(
                'Sebagian fixture sudah ada. ' .
                'Tidak dilakukan penyisipan ulang.'
            );
        }

        // 1. Kontingen fiktif.
        $q = $pdo->prepare(
            "INSERT INTO
             perkemij_masskenshi_staging.mk_event_kontingen
             (event_id, nama_kontingen, is_active)
             VALUES (?, ?, 1)"
        );
        $q->execute([
            EVENT_TEST,
            'KONTINGEN FIKTIF B53 TEST'
        ]);
        $kontingenId = (int)$pdo->lastInsertId();

        // 2. Tiga atlet perempuan fiktif.
        $athletes = [
            ['ATLET UJI RANDORI B53', '2004-02-10'],
            ['ATLET UJI EMBU A B53', '2005-03-12'],
            ['ATLET UJI EMBU B B53', '2005-06-15']
        ];

        $athleteIds = [];

        $q = $pdo->prepare(
            "INSERT INTO
             perkemij_masskenshi_staging.mk_event_atlet
             (
                event_id, kontingen_id,
                nama_lengkap, jenis_kelamin,
                tanggal_lahir, is_active
             )
             VALUES (?, ?, ?, 'P', ?, 1)"
        );

        foreach ($athletes as $athlete) {
            $q->execute([
                EVENT_TEST,
                $kontingenId,
                $athlete[0],
                $athlete[1]
            ]);
            $athleteIds[] = (int)$pdo->lastInsertId();
        }

        // 3. Kelas Randori dan Embu.
        $classes = [
            [
                'code' => MARKER . '-RANDORI',
                'name' => 'Randori Putri - UJI B53',
                'jenis' => 'randori',
                'members' => 1,
                'method' => 'keputusan_wasit'
            ],
            [
                'code' => MARKER . '-EMBU',
                'name' => 'Embu Berpasangan Putri - UJI B53',
                'jenis' => 'embu',
                'members' => 2,
                'method' => 'nilai_juri_embu'
            ]
        ];

        $classIds = [];

        $qClass = $pdo->prepare(
            "INSERT INTO
             perkemij_masskenshi_staging.mk_event_kelas
             (
                event_id, kode_kelas, nama_kelas,
                jenis, kategori, kelompok,
                jenis_kelamin, status, is_active
             )
             VALUES (?, ?, ?, ?, 'Simulasi',
                     'Dewasa', 'putri', 'dibuka', 1)"
        );

        $qConfig = $pdo->prepare(
            "INSERT INTO
             perkemij_masskenshi_staging.mk_event_kelas_config
             (
                kelas_id, bentuk_embu, jumlah_peserta,
                kuota_pendaftar, usia_min, usia_max,
                metode_penilaian
             )
             VALUES (?, ?, ?, 8, 17, 35, ?)"
        );

        foreach ($classes as $i => $class) {
            $qClass->execute([
                EVENT_TEST,
                $class['code'],
                $class['name'],
                $class['jenis']
            ]);

            $classId = (int)$pdo->lastInsertId();
            $classIds[] = $classId;

            $qConfig->execute([
                $classId,
                $class['jenis'] === 'embu'
                    ? 'berpasangan'
                    : null,
                $class['members'],
                $class['method']
            ]);
        }

        // 4. Dua entri pendaftaran draft.
        $qRegistration = $pdo->prepare(
            "INSERT INTO
             perkemij_masskenshi_staging.mk_event_pendaftaran
             (
                event_id, kelas_id, kontingen_id,
                nomor_peserta, nama_tim,
                status_verifikasi, is_active
             )
             VALUES (?, ?, ?, ?, ?, 'draft', 1)"
        );

        $qMember = $pdo->prepare(
            "INSERT INTO
             perkemij_masskenshi_staging.mk_event_pendaftaran_anggota
             (
                pendaftaran_id, event_id,
                kontingen_id, atlet_id, urutan
             )
             VALUES (?, ?, ?, ?, ?)"
        );

        $registrations = [
            [
                'class' => $classIds[0],
                'number' => 'B53-TEST-R01',
                'team' => 'Randori Uji',
                'members' => [$athleteIds[0]]
            ],
            [
                'class' => $classIds[1],
                'number' => 'B53-TEST-E01',
                'team' => 'Pasangan Embu Uji',
                'members' => [
                    $athleteIds[1],
                    $athleteIds[2]
                ]
            ]
        ];

        foreach ($registrations as $r) {
            $qRegistration->execute([
                EVENT_TEST,
                $r['class'],
                $kontingenId,
                $r['number'],
                $r['team']
            ]);

            $registrationId = (int)$pdo->lastInsertId();

            foreach ($r['members'] as $i => $athleteId) {
                $qMember->execute([
                    $registrationId,
                    EVENT_TEST,
                    $kontingenId,
                    $athleteId,
                    $i + 1
                ]);
            }
        }

        // Tidak membuat keputusan pemeriksaan otomatis.
        $pdo->commit();

        $exists = true;
        $success =
            'Data simulasi berhasil dibuat: ' .
            '2 entri dan 3 atlet fiktif. ' .
            'Semua pendaftaran berstatus draft.';
    }

} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('[MassKenshi B53 Seed] ' . $e->getMessage());
    $errors[] =
        'Proses dihentikan. Periksa log error PHP ' .
        'dan kesesuaian struktur staging.';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport"
      content="width=device-width, initial-scale=1">
<title>MassKenshi - Data Simulasi B53</title>
<style>
* {box-sizing:border-box}
body {
    background:#090f1d;
    color:#edf3ff;
    font-family:Arial,sans-serif;
    margin:0;
    padding:32px 16px;
}
main {max-width:850px;margin:auto}
.card {
    background:#19253a;
    border:1px solid #36465f;
    border-radius:16px;
    padding:25px;
    margin:18px 0;
}
h1 {font-size:29px}
p {line-height:1.7}
.green {color:#36e0a3}
.yellow {color:#ffd16c}
.red {color:#ff8585}
button {
    border:0;
    background:#df3b59;
    color:white;
    border-radius:9px;
    font-weight:bold;
    padding:14px 20px;
    cursor:pointer;
}
a {color:#39e0cb}
code {color:#abeada}
label {display:block;margin:18px 0}
</style>
</head>
<body>
<main>
    <h1>MassKenshi — B5.3C.3B.2A</h1>
    <p>Pembuatan Data Peserta Simulasi</p>

    <section class="card">
        <h2>Database Target</h2>
        <p><strong><?= mkh(DB_TEST) ?></strong></p>
        <p>Event:
            <?= mkh($eventName ?: 'Belum tersedia') ?>
        </p>
        <p class="yellow">
            Khusus staging. Tidak mengambil data produksi,
            tidak mengubah arsip PORPROV 2026,
            dan tidak mengaktifkan Drawing.
        </p>
    </section>

    <section class="card">
        <h2>Status</h2>

        <?php foreach ($errors as $e): ?>
            <p class="red"><?= mkh($e) ?></p>
        <?php endforeach; ?>

        <?php if ($success): ?>
            <p class="green"><?= mkh($success) ?></p>
        <?php endif; ?>

        <?php if ($exists): ?>
            <h2 class="green">DATA UJI TERDETEKSI</h2>
            <p>
                Penanda kelas simulasi sudah tersedia.
                Periksa hasil pada halaman verifikasi.
            </p>
        <?php elseif (!$errors): ?>
            <p>
                Akan membuat satu kontingen fiktif,
                tiga atlet, dua kelas, dan dua entri draft.
            </p>
            <form method="post">
                <input type="hidden" name="csrf"
                    value="<?= mkh(
                        $_SESSION['mk_b53seed_csrf']
                    ) ?>">
                <label>
                    <input type="checkbox"
                           name="confirm"
                           value="yes"
                           required>
                    Saya sudah membackup staging dan
                    menyetujui pembuatan data fiktif.
                </label>
                <button type="submit">
                    Buat Data Simulasi
                </button>
            </form>
        <?php endif; ?>
    </section>

    <section class="card">
        <h2>Pengujian Berikutnya</h2>
        <p>
            Buka halaman Verifikasi Peserta B5.3C.3B.1
            setelah data uji tersedia.
        </p>
        <p class="yellow">
            Data uji tidak boleh digunakan
            untuk pertandingan resmi.
        </p>
        <p>
            <a href="verifikasi_peserta_b53c3b1.php">
                Lihat Verifikasi Peserta
            </a>
        </p>
    </section>
</main>
</body>
</html>
