<?php
/**
 * MassKenshi V5.02B
 * B5.3C.3B.2D.1R1
 *
 * GERBANG KESIAPAN VERIFIKASI
 * STAGING - READ ONLY
 *
 * Tidak mengubah data, memberikan keputusan,
 * atau mengaktifkan Drawing.
 */

require_once __DIR__ . '/auth_event.php';

header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function gh($v): string {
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
    ($mkEventUser['role'] ?? '') !== 'admin_event'
) {
    http_response_code(403);
    exit('Akses Event Admin simulasi diperlukan.');
}

$pdo->setAttribute(
    PDO::ATTR_ERRMODE,
    PDO::ERRMODE_EXCEPTION
);

$entries = [];
$error = '';

try {
    $sql = "
        SELECT
            p.id AS pendaftaran_id,
            p.status_verifikasi,
            p.nama_tim,
            k.nama_kelas,
            k.jenis,
            k.jenis_kelamin AS kelamin_kelas,
            cfg.jumlah_peserta,
            cfg.usia_min,
            cfg.usia_max,
            cfg.berat_min,
            cfg.berat_max,
            e.tanggal_mulai,
            a.id AS anggota_id,
            t.nama_lengkap,
            t.jenis_kelamin,
            t.tanggal_lahir,
            t.is_active AS atlet_aktif,
            x.status_dokumen,
            x.status_usia,
            x.status_kategori,
            x.status_berat,
            x.berat_terukur,
            x.diperiksa_pada

        FROM perkemij_masskenshi_staging.mk_event_pendaftaran p

        JOIN perkemij_masskenshi_staging.mk_events e
          ON e.id = p.event_id

        JOIN perkemij_masskenshi_staging.mk_event_kelas k
          ON k.id = p.kelas_id
         AND k.event_id = p.event_id

        LEFT JOIN perkemij_masskenshi_staging.mk_event_kelas_config cfg
          ON cfg.kelas_id = k.id

        JOIN perkemij_masskenshi_staging.mk_event_pendaftaran_anggota a
          ON a.pendaftaran_id = p.id
         AND a.event_id = p.event_id
         AND a.kontingen_id = p.kontingen_id

        JOIN perkemij_masskenshi_staging.mk_event_atlet t
          ON t.id = a.atlet_id
         AND t.event_id = p.event_id
         AND t.kontingen_id = p.kontingen_id

        LEFT JOIN perkemij_masskenshi_staging.mk_event_pemeriksaan_atlet x
          ON x.anggota_id = a.id

        WHERE p.event_id = ?
          AND p.is_active = 1
          AND e.status = 'persiapan'

        ORDER BY p.id, a.urutan
        LIMIT 500
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([(int)$mkEventId]);

    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($rows as $r) {
        $id = (int)$r['pendaftaran_id'];

        if (!isset($entries[$id])) {
            $entries[$id] = [
                'kelas' => $r['nama_kelas'],
                'tim' => $r['nama_tim'],
                'status' => $r['status_verifikasi'],
                'required' => $r['jumlah_peserta'],
                'members' => [],
                'issues' => [],
                'reviews' => []
            ];
        }

        $issues = [];
        $review = [];

        // =========================================
        // 1. PEMERIKSAAN STATUS MANUAL
        // =========================================

        foreach ([
            'status_dokumen' => 'Dokumen',
            'status_usia' => 'Usia',
            'status_kategori' => 'Kategori'
        ] as $field => $label) {

            if ($r[$field] !== 'sesuai') {
                $issues[] =
                    $label . ' belum dinyatakan sesuai';
            }
        }

        if ((int)$r['atlet_aktif'] !== 1) {
            $issues[] = 'Atlet berstatus nonaktif';
        }

        // =========================================
        // 2. PEMERIKSAAN USIA
        // =========================================

        if (
            !$r['tanggal_lahir'] ||
            !$r['tanggal_mulai']
        ) {
            $issues[] =
                'Tanggal lahir atau tanggal event belum lengkap';
        } else {
            $birth = new DateTimeImmutable(
                $r['tanggal_lahir']
            );

            $eventDate = new DateTimeImmutable(
                $r['tanggal_mulai']
            );

            if ($birth > $eventDate) {
                $issues[] = 'Tanggal lahir tidak valid';
            } else {
                $age = $birth->diff($eventDate)->y;

                if (
                    $r['usia_min'] === null ||
                    $r['usia_max'] === null
                ) {
                    $issues[] =
                        'Konfigurasi batas usia belum lengkap';
                } elseif (
                    (int)$r['usia_min'] >
                    (int)$r['usia_max']
                ) {
                    $issues[] =
                        'Konfigurasi rentang usia tidak valid';
                } elseif (
                    $age < (int)$r['usia_min'] ||
                    $age > (int)$r['usia_max']
                ) {
                    $issues[] =
                        'Usia di luar rentang kelas';
                }
            }
        }

        // =========================================
        // 3. PEMERIKSAAN JENIS KELAMIN
        // =========================================

        $gender = strtoupper(trim(
            (string)$r['jenis_kelamin']
        ));

        $classGender = strtolower(trim(
            (string)$r['kelamin_kelas']
        ));

        if (
            ($classGender === 'putri' && $gender !== 'P') ||
            ($classGender === 'putra' && $gender !== 'L')
        ) {
            $issues[] =
                'Jenis kelamin tidak sesuai kelas';
        } elseif (
            !in_array(
                $classGender,
                ['putra', 'putri', 'campuran'],
                true
            )
        ) {
            $review[] =
                'Ketentuan jenis kelamin kelas perlu ditelaah';
        }

        // =========================================
        // 4. PEMERIKSAAN BERAT RANDORI
        // =========================================

        if ($r['jenis'] === 'randori') {

            $min = $r['berat_min'];
            $max = $r['berat_max'];
            $measured = $r['berat_terukur'];

            // Kedua batas harus ada.
            if ($min === null || $max === null) {
                $issues[] =
                    'Batas berat kelas Randori belum lengkap. ' .
                    'Verifikasi harus ditunda.';
            } elseif ((float)$min >= (float)$max) {
                $issues[] =
                    'Konfigurasi rentang berat Randori tidak valid';
            }

            // Pemeriksaan timbang wajib.
            if (
                $r['status_berat'] !== 'sesuai' ||
                $measured === null
            ) {
                $issues[] =
                    'Hasil penimbangan Randori belum lengkap';
            } elseif (
                $min !== null &&
                $max !== null &&
                (float)$min < (float)$max
            ) {
                $weight = (float)$measured;
                $minimum = (float)$min;
                $maximum = (float)$max;

                // Berat harus berada dalam rentang numerik.
                if (
                    $weight < $minimum ||
                    $weight > $maximum
                ) {
                    $issues[] =
                        'Berat atlet berada di luar rentang kelas';
                } else {

                    // Tepat pada batas: wajib telaah aturan.
                    if (
                        abs($weight - $minimum) < 0.001 ||
                        abs($weight - $maximum) < 0.001
                    ) {
                        $review[] =
                            'Berat tepat pada batas kelas (' .
                            number_format(
                                $weight,
                                2,
                                ',',
                                '.'
                            ) .
                            ' kg). Periksa ketentuan ' .
                            'batas inklusif/eksklusif.';
                    }
                }
            }

            $review[] =
                'Pastikan bukti, alat, dan waktu ' .
                'penimbangan sudah diverifikasi petugas.';

        } else {

            // Embu / Festival tidak otomatis wajib timbang.
            if (
                !in_array(
                    $r['status_berat'],
                    ['sesuai', 'tidak_berlaku'],
                    true
                )
            ) {
                $issues[] =
                    'Status pemeriksaan berat belum diselesaikan';
            }

            if (
                $r['status_berat'] === 'sesuai' &&
                $r['berat_terukur'] === null
            ) {
                $issues[] =
                    'Berat dinyatakan sesuai tetapi nilai belum diisi';
            }
        }

        // =========================================
        // 5. WAKTU PEMERIKSAAN
        // =========================================

        if (!$r['diperiksa_pada']) {
            $issues[] =
                'Belum ada waktu pemeriksaan';
        }

        $entries[$id]['members'][] = [
            'name' => $r['nama_lengkap'],
            'issues' => $issues,
            'review' => $review
        ];
    }

    // =========================================
    // 6. KESIMPULAN SETIAP ENTRI
    // =========================================

    foreach ($entries as &$entry) {

        $required = (int)$entry['required'];
        $actual = count($entry['members']);

        if (
            $required <= 0 ||
            $actual !== $required
        ) {
            $entry['issues'][] =
                'Jumlah anggota tidak sesuai konfigurasi kelas';
        }

        if (
            !in_array(
                $entry['status'],
                ['draft', 'menunggu'],
                true
            )
        ) {
            $entry['issues'][] =
                'Status pendaftaran bukan draft/menunggu';
        }

        foreach ($entry['members'] as $member) {
            foreach ($member['issues'] as $issue) {
                $entry['issues'][] =
                    $member['name'] . ': ' . $issue;
            }

            foreach ($member['review'] as $note) {
                $entry['reviews'][] =
                    $member['name'] . ': ' . $note;
            }
        }

        if ($entry['issues']) {
            $entry['label'] =
                'BELUM MEMENUHI SYARAT';

            $entry['color'] = 'red';
        } else {
            $entry['label'] =
                'PERLU TELAAH AKHIR';

            $entry['color'] = 'yellow';
        }

        // Hanya indikator pemeriksaan.
        // Tidak ada status "Disetujui" dari halaman ini.
    }

    unset($entry);

} catch (Throwable $e) {
    error_log(
        '[B53 Gate R1] ' . $e->getMessage()
    );

    $error =
        'Pemeriksaan gagal. Periksa log PHP ' .
        'dan struktur database staging.';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport"
      content="width=device-width, initial-scale=1">

<title>MassKenshi - Gerbang Verifikasi</title>

<style>
* {
    box-sizing: border-box;
}

body {
    margin: 0;
    padding: 30px 15px;
    background: #090f1d;
    color: #eef4ff;
    font-family: Arial, sans-serif;
}

main {
    max-width: 1050px;
    margin: auto;
}

h1 {
    font-size: 30px;
}

h2 {
    font-size: 21px;
}

p, li {
    line-height: 1.65;
}

.card {
    background: #19253b;
    border: 1px solid #344760;
    border-radius: 15px;
    padding: 24px;
    margin: 16px 0;
}

.green {
    color: #35e1a5;
}

.yellow {
    color: #ffd16e;
}

.red {
    color: #ff8888;
}

.muted {
    color: #aec3df;
}

a {
    color: #42dec9;
}

.member {
    border-top: 1px solid #344760;
    padding-top: 12px;
    margin-top: 12px;
}

.tag {
    display: inline-block;
    padding: 7px 11px;
    border-radius: 20px;
    border: 1px solid currentColor;
}

.info {
    background: #101c2e;
    border-radius: 10px;
    padding: 13px;
    margin-top: 10px;
}

@media(max-width:650px) {
    body {
        padding: 18px 10px;
    }

    h1 {
        font-size: 25px;
    }

    .card {
        padding: 18px;
    }
}
</style>
</head>

<body>
<main>

<p>
    <a href="audit_riwayat_pemeriksaan_b53c3b2c.php">
        &larr; Audit Pemeriksaan
    </a>
</p>

<h1>Gerbang Kesiapan Verifikasi</h1>

<p class="muted">
    MassKenshi B5.3C.3B.2D.1R1
    · STAGING · READ ONLY
</p>

<section class="card">
    <h2>SIMULASI MASSKENSHI 2027</h2>

    <p>
        Database:
        <strong>perkemij_masskenshi_staging</strong>
    </p>

    <p class="yellow">
        Tidak ada tombol persetujuan.
        Halaman ini hanya memeriksa kesiapan
        peserta sebelum telaah akhir petugas.
        Drawing tetap terkunci.
    </p>
</section>

<?php if ($error): ?>
    <section class="card red">
        <?= gh($error) ?>
    </section>
<?php endif; ?>

<?php if (!$error): ?>

    <?php foreach ($entries as $id => $entry): ?>

        <section class="card">

            <h2>
                <?= gh($entry['kelas']) ?>
            </h2>

            <p>
                Entri #<?= (int)$id ?>

                <?php if ($entry['tim']): ?>
                    · <?= gh($entry['tim']) ?>
                <?php endif; ?>
            </p>

            <p class="muted">
                Anggota:
                <?= count($entry['members']) ?>
                /
                <?= gh($entry['required'] ?? '-') ?>
            </p>

            <p>
                <span class="tag <?= gh($entry['color']) ?>">
                    <?= gh($entry['label']) ?>
                </span>
            </p>

            <?php foreach ($entry['issues'] as $issue): ?>

                <div class="info red">
                    <?= gh($issue) ?>
                </div>

            <?php endforeach; ?>

            <?php foreach ($entry['members'] as $m): ?>

                <div class="member">

                    <strong>
                        <?= gh($m['name']) ?>
                    </strong>

                    <?php if (!$m['issues']): ?>
                        <p class="green">
                            Tidak ditemukan kegagalan
                            pada pemeriksaan otomatis.
                        </p>
                    <?php endif; ?>

                    <?php foreach ($m['review'] as $note): ?>

                        <p class="yellow">
                            • <?= gh($note) ?>
                        </p>

                    <?php endforeach; ?>

                </div>

            <?php endforeach; ?>

        </section>

    <?php endforeach; ?>

    <?php if (!$entries): ?>

        <section class="card">
            Belum ada peserta simulasi
            yang dapat diperiksa.
        </section>

    <?php endif; ?>

<?php endif; ?>

<section class="card">

    <h2>Kesimpulan Pengamanan</h2>

    <p class="yellow">
        BELUM MEMENUHI SYARAT berarti ada pemeriksaan
        atau konfigurasi yang belum lengkap.
    </p>

    <p>
        PERLU TELAAH AKHIR berarti pemeriksaan otomatis
        belum menemukan penghalang, tetapi belum
        merupakan pengesahan peserta.
    </p>

    <p>
        Keputusan resmi harus mempertimbangkan
        dokumen, ketentuan berat, bukti penimbangan,
        aturan usia, dan kewenangan petugas.
    </p>

    <p>
        Drawing tetap terkunci.
        Database produksi tidak diubah.
    </p>

</section>

</main>
</body>
</html>
