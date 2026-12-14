<?php
/**
 * MassKenshi B5.3D.2E
 * Kebijakan Waktu Timbang - STAGING ONLY
 */
require_once __DIR__ . '/auth_event.php';

header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store');

function eh($v): string {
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

if (empty($_SESSION['b53e_csrf'])) {
    $_SESSION['b53e_csrf'] = bin2hex(random_bytes(32));
}

$error = '';
$message = '';
$policy = null;
$proofs = [];

try {
    $s = $pdo->prepare(
        "SELECT nama, tanggal_mulai
         FROM perkemij_masskenshi_staging.mk_events
         WHERE id = ? AND status = 'persiapan'"
    );
    $s->execute([2]);
    $event = $s->fetch(PDO::FETCH_ASSOC);

    if (
        !$event ||
        $event['nama'] !== 'SIMULASI MASSKENSHI 2027' ||
        empty($event['tanggal_mulai'])
    ) {
        throw new RuntimeException(
            'Event simulasi tidak valid.'
        );
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!hash_equals(
            $_SESSION['b53e_csrf'],
            (string)($_POST['csrf'] ?? '')
        )) {
            throw new RuntimeException(
                'Token keamanan tidak valid.'
            );
        }

        $days = filter_var(
            $_POST['maksimal_hari'] ?? null,
            FILTER_VALIDATE_INT,
            ['options' => [
                'min_range' => 0,
                'max_range' => 120
            ]]
        );

        $basis = trim(
            (string)($_POST['dasar_kebijakan'] ?? '')
        );

        if (
            $days === false ||
            $days === null ||
            strlen($basis) < 10 ||
            strlen($basis) > 255 ||
            stripos($basis, 'SIMULASI') === false
        ) {
            throw new RuntimeException(
                'Isi rentang 0-120 hari dan dasar ' .
                'kebijakan bertanda SIMULASI ' .
                '(10-255 karakter).'
            );
        }

        $pdo->beginTransaction();

        $s = $pdo->prepare(
            "SELECT id
             FROM perkemij_masskenshi_staging.mk_events
             WHERE id = 2 AND status = 'persiapan'
             FOR UPDATE"
        );
        $s->execute();

        if (!$s->fetchColumn()) {
            throw new RuntimeException(
                'Event tidak tersedia.'
            );
        }

        // INSERT saja. Kebijakan lama tidak ditimpa.
        $s = $pdo->prepare(
            "INSERT INTO
             perkemij_masskenshi_staging.mk_event_kebijakan_timbang
             (
                 event_id, maksimal_hari_sebelum,
                 dasar_kebijakan,
                 ditetapkan_oleh, ditetapkan_pada
             )
             VALUES (2, ?, ?, ?, NOW())"
        );
        $s->execute([
            $days,
            $basis,
            (int)$_SESSION['mke_user_id']
        ]);

        $pdo->commit();

        $_SESSION['b53e_notice'] =
            'Kebijakan simulasi berhasil disimpan.';

        header(
            'Location: ' . basename(__FILE__),
            true,
            303
        );
        exit;
    }

    if (!empty($_SESSION['b53e_notice'])) {
        $message = $_SESSION['b53e_notice'];
        unset($_SESSION['b53e_notice']);
    }

    $s = $pdo->prepare(
        "SELECT *
         FROM perkemij_masskenshi_staging.mk_event_kebijakan_timbang
         WHERE event_id = ?"
    );
    $s->execute([2]);
    $policy = $s->fetch(PDO::FETCH_ASSOC) ?: null;

    $s = $pdo->prepare(
        "SELECT b.id, b.berat_terukur, b.waktu_timbang,
                b.status_bukti, t.nama_lengkap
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
         ORDER BY b.id DESC LIMIT 50"
    );
    $s->execute([2]);
    $proofs = $s->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[MassKenshi B53E] ' . $e->getMessage());
    $error = 'Penyimpanan atau pembacaan gagal. ' .
             'Periksa input dan log PHP.';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>MassKenshi - Kebijakan Timbang</title>
<style>
*{box-sizing:border-box}
body{margin:0;padding:28px 15px;background:#09101d;
color:#eef4ff;font-family:Arial,sans-serif}
main{max-width:950px;margin:auto}
h1{font-size:29px}
h2{font-size:21px}
.card{background:#19253b;border:1px solid #354760;
border-radius:15px;padding:23px;margin:17px 0}
p{line-height:1.65}
.muted{color:#abc1df}
.yellow{color:#ffd16e}
.green{color:#35e0a3}
.red{color:#ff8585}
input{display:block;width:100%;padding:12px;margin:8px 0 16px;
background:#101b2c;color:white;border:1px solid #405573;
border-radius:9px}
label{display:block}
button{padding:13px 20px;border:0;border-radius:9px;
background:#d83b56;color:white;font-weight:bold;cursor:pointer}
table{width:100%;border-collapse:collapse}
td,th{padding:12px;text-align:left;
border-bottom:1px solid #354760}
a{color:#40dfca}
</style>
</head>
<body><main>
<h1>Kebijakan Waktu Penimbangan</h1>
<p class="muted">MassKenshi B5.3D.2E · STAGING ONLY</p>

<div class="card">
<h2>SIMULASI MASSKENSHI 2027</h2>
<p>Database: perkemij_masskenshi_staging</p>
<p class="yellow">
Kebijakan ini hanya untuk uji sistem.
Tidak menjadi ketentuan resmi kejuaraan.
Drawing tetap terkunci.
</p>
</div>

<?php if ($error): ?>
<div class="card red"><?= eh($error) ?></div>
<?php endif; ?>

<?php if ($message): ?>
<div class="card green"><?= eh($message) ?></div>
<?php endif; ?>

<?php if (!$error): ?>
<div class="card">
<h2>Aturan Waktu Timbang</h2>

<?php if ($policy): ?>
<p class="green">Kebijakan simulasi telah tercatat.</p>
<p>Maksimal:
<strong>
<?= (int)$policy['maksimal_hari_sebelum'] ?> hari
</strong> sebelum tanggal mulai event.</p>
<p>Dasar: <?= eh($policy['dasar_kebijakan']) ?></p>
<p class="muted">
Admin Event #<?= (int)$policy['ditetapkan_oleh'] ?>
· <?= eh($policy['ditetapkan_pada']) ?>
</p>
<?php else: ?>
<form method="post">
<input type="hidden" name="csrf"
 value="<?= eh($_SESSION['b53e_csrf']) ?>">
<label>Maksimal Hari Sebelum Event
<input type="number" name="maksimal_hari"
 min="0" max="120" required
 placeholder="Tetapkan sesuai ketentuan simulasi">
</label>
<label>Dasar Kebijakan
<input type="text" name="dasar_kebijakan"
 maxlength="255" required
 placeholder="SIMULASI - pengujian aturan waktu timbang">
</label>
<button type="submit">Simpan Kebijakan Simulasi</button>
</form>
<?php endif; ?>
</div>

<div class="card">
<h2>Evaluasi Waktu Bukti Timbang</h2>
<table>
<thead><tr>
<th>Atlet</th><th>Waktu</th><th>Hasil</th>
</tr></thead><tbody>
<?php foreach ($proofs as $b): ?>
<?php
try {
    $start = new DateTimeImmutable(
        $event['tanggal_mulai'] . ' 00:00:00'
    );
    $weighed = new DateTimeImmutable($b['waktu_timbang']);
    $days = $weighed < $start
        ? (int)$weighed->diff($start)->format('%a')
        : 0;

    $valid = $policy !== null
        && $weighed <= $start
        && $days <= (int)$policy['maksimal_hari_sebelum'];

    $result = !$policy
        ? 'Kebijakan belum ditetapkan'
        : ($valid
            ? 'Sesuai jendela waktu simulasi'
            : 'Di luar jendela waktu simulasi');
} catch (Throwable $e) {
    $result = 'Tanggal tidak valid';
}
?>
<tr>
<td><?= eh($b['nama_lengkap']) ?></td>
<td><?= eh($b['waktu_timbang']) ?></td>
<td class="<?= !empty($valid) ? 'green' : 'yellow' ?>">
<?= eh($result) ?>
</td>
</tr>
<?php endforeach; ?>
<?php if (!$proofs): ?>
<tr><td colspan="3">Belum ada bukti timbang.</td></tr>
<?php endif; ?>
</tbody></table>
</div>
<?php endif; ?>

<div class="card">
<p class="yellow">
Kesesuaian waktu saja tidak mengesahkan bukti timbang.
Berat, identitas, referensi bukti, dan kondisi
penimbangan tetap harus diperiksa Admin Event.
</p>
<p><a href="verifikasi_bukti_timbang_b53d2d2.php">
Kembali ke Telaah Bukti Timbang
</a></p>
</div>
</main></body></html>
