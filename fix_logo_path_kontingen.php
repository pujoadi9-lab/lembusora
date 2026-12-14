<?php
// MASSKENSHI V75.9 - FIX PATH LOGO KONTINGEN
// Memperbaiki path hasil Repair Logo V75.8:
//   logo_kontingen/xxx.png
// menjadi:
//   uploads/logo_kontingen/xxx.png
// Tidak menyentuh data selain kolom kontingen.logo_kontingen.

if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/config.php';

if (empty($_SESSION['admin_logged_in'])) {
    header('Location: login_admin.php');
    exit;
}

function h759($v){ return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

$result = null;
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $rows = $pdo->query("
            SELECT id, nama_kontingen, logo_kontingen
            FROM kontingen
            WHERE logo_kontingen IS NOT NULL
              AND TRIM(logo_kontingen) <> ''
            ORDER BY id ASC
        ")->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $updated = 0;
        $already = 0;
        $missing = 0;
        $details = [];

        $stUpdate = $pdo->prepare("UPDATE kontingen SET logo_kontingen=? WHERE id=?");

        foreach ($rows as $row) {
            $id = (int)($row['id'] ?? 0);
            $name = trim((string)($row['nama_kontingen'] ?? ''));
            $raw = trim((string)($row['logo_kontingen'] ?? ''));
            if ($id <= 0 || $raw === '') continue;

            $norm = str_replace('\\', '/', $raw);
            $norm = preg_replace('~^\./+~', '', $norm);
            $norm = ltrim($norm, '/');

            // Sudah canonical
            if (preg_match('~^uploads/logo_kontingen/~i', $norm)) {
                $full = __DIR__ . '/' . $norm;
                if (is_file($full)) {
                    $already++;
                    $details[] = "OK: {$name} → {$norm}";
                } else {
                    $missing++;
                    $details[] = "FILE TIDAK ADA: {$name} → {$norm}";
                }
                continue;
            }

            // Bug V75.8: DB menyimpan logo_kontingen/xxx, file fisik ada di uploads/logo_kontingen/xxx
            if (preg_match('~^logo_kontingen/(.+)$~i', $norm, $m)) {
                $candidate = 'uploads/logo_kontingen/' . ltrim($m[1], '/');
                $full = __DIR__ . '/' . $candidate;

                if (is_file($full)) {
                    $stUpdate->execute([$candidate, $id]);
                    $updated++;
                    $details[] = "DIPERBAIKI: {$name} → {$candidate}";
                } else {
                    $missing++;
                    $details[] = "FILE TIDAK ADA: {$name} → {$candidate}";
                }
                continue;
            }

            // Bentuk lain: jangan diubah otomatis.
            $already++;
            $details[] = "DILEWATI: {$name} → {$norm}";
        }

        $result = [
            'updated'=>$updated,
            'already'=>$already,
            'missing'=>$missing,
            'details'=>$details
        ];
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Fix Path Logo Kontingen V75.9</title>
<style>
body{font-family:Arial,sans-serif;background:#0f172a;color:#e2e8f0;margin:0;padding:24px}
.wrap{max-width:1000px;margin:auto;background:#111827;border:1px solid #334155;border-radius:18px;padding:24px}
h1{margin-top:0}
.note{color:#94a3b8;line-height:1.6}
button{background:#059669;color:white;border:0;border-radius:12px;padding:14px 20px;font-weight:800;cursor:pointer}
.ok{margin-top:20px;background:#052e16;border:1px solid #166534;padding:18px;border-radius:14px}
.err{margin-top:20px;background:#450a0a;border:1px solid #991b1b;padding:18px;border-radius:14px}
pre{white-space:pre-wrap;max-height:440px;overflow:auto;background:#020617;padding:14px;border-radius:10px;font-size:12px}
a{color:#93c5fd}
</style>
</head>
<body>
<div class="wrap">
<h1>Fix Path Logo Kontingen V75.9</h1>
<p class="note">
Tool ini hanya memperbaiki path database dari <b>logo_kontingen/...</b> menjadi
<b>uploads/logo_kontingen/...</b> bila file fisiknya memang ada.
Tidak mengubah atlet, kelas, rundown, nilai, hasil pertandingan, atau status DONE.
</p>

<form method="post">
<button type="submit" onclick="return confirm('Perbaiki path logo kontingen sekarang?')">PERBAIKI PATH LOGO SEKARANG</button>
</form>

<?php if($error): ?>
<div class="err"><b>Gagal:</b> <?=h759($error)?></div>
<?php endif; ?>

<?php if($result): ?>
<div class="ok">
<b>Perbaikan selesai.</b><br>
Path diperbaiki: <b><?= (int)$result['updated'] ?></b><br>
Sudah benar / dilewati: <b><?= (int)$result['already'] ?></b><br>
File tidak ditemukan: <b><?= (int)$result['missing'] ?></b>
<pre><?=h759(implode("\n",$result['details']))?></pre>
</div>
<?php endif; ?>

<p class="note" style="margin-top:20px">
Sesudah selesai, buka <a href="manajemen_kontingen.php">Manajemen Kontingen</a> lalu tekan <b>Ctrl+F5</b>.
</p>
</div>
</body>
</html>
