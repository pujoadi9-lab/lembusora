<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/config.php';

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: login_admin.php');
    exit;
}

header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: same-origin');

function accessSetting(PDO $pdo, string $key): string {
    try {
        $st = $pdo->prepare("SELECT setting_value FROM pengaturan_sistem WHERE setting_key=? ORDER BY id DESC LIMIT 1");
        $st->execute([$key]);
        $v = $st->fetchColumn();
        return $v === false ? '' : trim((string)$v);
    } catch (Throwable $e) {
        return '';
    }
}

function saveAccessSetting(PDO $pdo, string $key, string $value): void {
    $st = $pdo->prepare("SELECT id FROM pengaturan_sistem WHERE setting_key=? ORDER BY id DESC LIMIT 1");
    $st->execute([$key]);
    $id = (int)($st->fetchColumn() ?: 0);
    if ($id > 0) {
        $up = $pdo->prepare("UPDATE pengaturan_sistem SET setting_value=? WHERE id=?");
        $up->execute([$value, $id]);
    } else {
        $ins = $pdo->prepare("INSERT INTO pengaturan_sistem (setting_key,setting_value) VALUES (?,?)");
        $ins->execute([$key, $value]);
    }
}

try {
    $stmt = $pdo->query("SELECT jumlah_court FROM config_jadwal WHERE id=1 LIMIT 1");
    $jumlahCourt = max(1, (int)($stmt->fetchColumn() ?: 4));
} catch (Throwable $e) {
    $jumlahCourt = 4;
}

if (empty($_SESSION['akses_wasit_admin_csrf'])) {
    $_SESSION['akses_wasit_admin_csrf'] = bin2hex(random_bytes(32));
}

$message = '';
$error = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $csrf = (string)($_POST['csrf_token'] ?? '');
    if (!hash_equals((string)$_SESSION['akses_wasit_admin_csrf'], $csrf)) {
        $error = 'Token keamanan tidak valid. Muat ulang halaman.';
    } else {
        try {
            $action = (string)($_POST['action'] ?? '');
            $password = (string)($_POST['password'] ?? '');
            $confirm = (string)($_POST['password_confirm'] ?? '');

            if (strlen($password) < 8) {
                throw new RuntimeException('Password minimal 8 karakter. Disarankan kombinasi huruf, angka, dan simbol.');
            }
            if (!hash_equals($password, $confirm)) {
                throw new RuntimeException('Konfirmasi password tidak sama.');
            }

            $hash = password_hash($password, PASSWORD_DEFAULT);
            if (!is_string($hash) || $hash === '') throw new RuntimeException('Gagal membuat hash password.');
            $version = bin2hex(random_bytes(16));

            $pdo->beginTransaction();
            if ($action === 'save_abritase') {
                saveAccessSetting($pdo, 'abritase_wasit_hash', $hash);
                saveAccessSetting($pdo, 'abritase_wasit_ver', $version);
                $message = 'Password Abritase berhasil disimpan/dirotasi. Session Abritase lama otomatis tidak berlaku.';
            } elseif ($action === 'save_court') {
                $courtId = (int)($_POST['court_id'] ?? 0);
                if ($courtId < 1 || $courtId > $jumlahCourt) throw new RuntimeException('Court tidak valid.');
                saveAccessSetting($pdo, 'kw_wasit_hash_court_'.$courtId, $hash);
                saveAccessSetting($pdo, 'kw_wasit_ver_court_'.$courtId, $version);
                $message = 'Password Koordinator Court '.$courtId.' berhasil disimpan/dirotasi. Session lama Court tersebut otomatis tidak berlaku.';
            } else {
                throw new RuntimeException('Aksi tidak dikenali.');
            }
            $pdo->commit();
            $_SESSION['akses_wasit_admin_csrf'] = bin2hex(random_bytes(32));
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                try { $pdo->rollBack(); } catch (Throwable $rollbackError) {}
            }
            error_log('[pengaturan_akses_wasit] '.$e->getMessage());
            $error = $e instanceof RuntimeException ? $e->getMessage() : 'Gagal menyimpan pengaturan akses.';
        }
    }
}

$abritaseConfigured = accessSetting($pdo, 'abritase_wasit_hash') !== '';
$courtConfigured = [];
for ($i=1; $i<=$jumlahCourt; $i++) {
    $courtConfigured[$i] = accessSetting($pdo, 'kw_wasit_hash_court_'.$i) !== '';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>Pengaturan Akses Wasit</title>
<script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="min-h-screen bg-slate-950 text-slate-100 p-4">
<div class="mx-auto max-w-3xl space-y-4">
    <div class="flex items-center justify-between gap-3">
        <div>
            <div class="text-[10px] font-black tracking-[.2em] text-emerald-400">V86 ROLE & CREDENTIAL SAFE GUARD</div>
            <h1 class="text-2xl font-black">Pengaturan Akses Wasit</h1>
            <p class="text-sm text-slate-400">Password Koordinator dan Abritase disimpan sebagai hash. Password Wasit/Juri tidak berubah.</p>
        </div>
        <a href="koordinator_wasit_auth.php" class="rounded-xl border border-slate-700 bg-slate-900 px-3 py-2 text-xs font-black">LOGIN PANEL</a>
    </div>

    <?php if ($message): ?><div class="rounded-xl border border-emerald-800 bg-emerald-950/30 px-4 py-3 text-sm font-bold text-emerald-300"><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
    <?php if ($error): ?><div class="rounded-xl border border-red-800 bg-red-950/30 px-4 py-3 text-sm font-bold text-red-300"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>

    <section class="rounded-2xl border border-amber-800/50 bg-slate-900 p-4">
        <div class="flex items-center justify-between gap-2">
            <div><div class="text-sm font-black text-amber-300">ABRITASE · SEMUA COURT · READ ONLY</div><div class="text-xs text-slate-500">Hanya monitoring/audit. Tidak dapat reset, assign, swap, force remove, atau ganti Juri.</div></div>
            <span class="rounded-full px-2 py-1 text-[10px] font-black <?= $abritaseConfigured ? 'bg-emerald-950 text-emerald-300' : 'bg-red-950 text-red-300' ?>"><?= $abritaseConfigured ? 'TERKONFIGURASI' : 'BELUM' ?></span>
        </div>
        <form method="post" class="mt-4 grid gap-3 sm:grid-cols-2">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['akses_wasit_admin_csrf'], ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="action" value="save_abritase">
            <input type="password" name="password" required minlength="8" autocomplete="new-password" placeholder="Password baru Abritase" class="rounded-xl border border-slate-700 bg-slate-950 px-3 py-3 text-sm">
            <input type="password" name="password_confirm" required minlength="8" autocomplete="new-password" placeholder="Ulangi password" class="rounded-xl border border-slate-700 bg-slate-950 px-3 py-3 text-sm">
            <button class="sm:col-span-2 rounded-xl bg-amber-600 px-4 py-3 text-xs font-black text-white">SIMPAN / ROTASI PASSWORD ABRITASE</button>
        </form>
    </section>

    <?php for ($i=1; $i<=$jumlahCourt; $i++): ?>
    <section class="rounded-2xl border border-slate-800 bg-slate-900 p-4">
        <div class="flex items-center justify-between gap-2">
            <div><div class="text-sm font-black">KOORDINATOR COURT <?= $i ?> · MATRAS <?= chr(64+min(26,$i)) ?></div><div class="text-xs text-slate-500">Boleh mengelola W1-W5 hanya pada Court <?= $i ?>.</div></div>
            <span class="rounded-full px-2 py-1 text-[10px] font-black <?= $courtConfigured[$i] ? 'bg-emerald-950 text-emerald-300' : 'bg-red-950 text-red-300' ?>"><?= $courtConfigured[$i] ? 'TERKONFIGURASI' : 'BELUM' ?></span>
        </div>
        <form method="post" class="mt-4 grid gap-3 sm:grid-cols-2">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['akses_wasit_admin_csrf'], ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="action" value="save_court">
            <input type="hidden" name="court_id" value="<?= $i ?>">
            <input type="password" name="password" required minlength="8" autocomplete="new-password" placeholder="Password baru Koordinator Court <?= $i ?>" class="rounded-xl border border-slate-700 bg-slate-950 px-3 py-3 text-sm">
            <input type="password" name="password_confirm" required minlength="8" autocomplete="new-password" placeholder="Ulangi password" class="rounded-xl border border-slate-700 bg-slate-950 px-3 py-3 text-sm">
            <button class="sm:col-span-2 rounded-xl bg-blue-600 px-4 py-3 text-xs font-black text-white">SIMPAN / ROTASI COURT <?= $i ?></button>
        </form>
    </section>
    <?php endfor; ?>

    <div class="rounded-xl border border-slate-800 bg-slate-900 px-4 py-3 text-xs leading-relaxed text-slate-400">
        <b class="text-white">Catatan:</b> penggantian password tidak mengubah roster, W1-W5, nilai, hasil, drawing, atau jadwal. Hanya kredensial akses dan validitas session role yang berubah.
    </div>
</div>
</body>
</html>
