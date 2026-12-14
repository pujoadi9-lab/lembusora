<?php
/**
 * petugas_timbang_auth.php
 * Gateway login khusus Petugas Penimbangan MASS KENSHI.
 *
 * Prinsip keamanan:
 * - TIDAK membuat sesi admin utama.
 * - Memakai akun khusus `timbang` yang sudah ada pada tabel admins.
 * - Setelah login hanya membuka wrapper penimbangan_petugas.php.
 */

$defaultSessionName = session_name();
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}
session_name('MASSKENSHI_TIMBANG');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

require_once __DIR__ . '/config.php';

if (!empty($_SESSION['petugas_timbang_logged_in'])) {
    header('Location: penimbangan_petugas.php');
    exit;
}

if (empty($_SESSION['petugas_timbang_csrf'])) {
    $_SESSION['petugas_timbang_csrf'] = bin2hex(random_bytes(32));
}

$error = '';
$namaPetugas = trim((string)($_POST['nama_petugas'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = (string)($_POST['csrf_token'] ?? '');
    $password = (string)($_POST['password'] ?? '');

    $now = time();
    $lockedUntil = (int)($_SESSION['petugas_timbang_locked_until'] ?? 0);
    if ($lockedUntil > $now) {
        $sisa = max(1, $lockedUntil - $now);
        $error = "Terlalu banyak percobaan. Coba lagi dalam {$sisa} detik.";
    } elseif (!hash_equals((string)$_SESSION['petugas_timbang_csrf'], $token)) {
        $error = 'Sesi keamanan kedaluwarsa. Muat ulang halaman lalu coba lagi.';
    } elseif ($namaPetugas === '') {
        $error = 'Nama petugas wajib diisi.';
    } elseif ($password === '') {
        $error = 'Password petugas wajib diisi.';
    } else {
        try {
            $stmt = $pdo->prepare("SELECT id, username, password_hash, nama_lengkap FROM admins WHERE username = 'timbang' LIMIT 1");
            $stmt->execute();
            $akun = $stmt->fetch(PDO::FETCH_ASSOC);

            $valid = $akun && !empty($akun['password_hash']) && password_verify($password, (string)$akun['password_hash']);
            if (!$valid) {
                $attempts = (int)($_SESSION['petugas_timbang_attempts'] ?? 0) + 1;
                $_SESSION['petugas_timbang_attempts'] = $attempts;
                if ($attempts >= 5) {
                    $_SESSION['petugas_timbang_attempts'] = 0;
                    $_SESSION['petugas_timbang_locked_until'] = $now + 60;
                    $error = 'Password salah. Akses dikunci sementara selama 60 detik.';
                } else {
                    $sisa = 5 - $attempts;
                    $error = "Password salah. Sisa percobaan: {$sisa}.";
                }
            } else {
                session_regenerate_id(true);
                $_SESSION['petugas_timbang_logged_in'] = true;
                $_SESSION['petugas_timbang_id'] = (int)$akun['id'];
                $_SESSION['petugas_timbang_username'] = (string)$akun['username'];
                $_SESSION['petugas_timbang_nama_akun'] = (string)($akun['nama_lengkap'] ?? 'Petugas Penimbangan');
                $_SESSION['petugas_timbang_nama_petugas'] = mb_substr($namaPetugas, 0, 100);
                $_SESSION['petugas_timbang_login_at'] = time();
                $_SESSION['petugas_timbang_attempts'] = 0;
                unset($_SESSION['petugas_timbang_locked_until']);

                try {
                    $upd = $pdo->prepare('UPDATE admins SET last_login = CURRENT_TIMESTAMP WHERE id = ?');
                    $upd->execute([(int)$akun['id']]);
                } catch (Throwable $e) {
                    // Tidak menghalangi login jika pencatatan last_login gagal.
                }

                header('Location: penimbangan_petugas.php');
                exit;
            }
        } catch (Throwable $e) {
            $error = 'Gateway petugas timbang belum dapat digunakan. Pastikan akun khusus penimbangan tersedia.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Gateway Petugas Timbang - MASS KENSHI</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { font-family: Inter, ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif; }
        input { font-size: 16px !important; }
    </style>
</head>
<body class="min-h-screen bg-slate-950 text-slate-100 flex items-center justify-center p-4">
    <div class="w-full max-w-md">
        <div class="rounded-3xl border border-slate-800 bg-slate-900/90 shadow-2xl overflow-hidden">
            <div class="border-b border-slate-800 bg-gradient-to-r from-amber-950/50 via-slate-900 to-slate-900 px-6 py-6">
                <div class="flex items-center gap-4">
                    <div class="w-14 h-14 rounded-2xl border border-amber-500/30 bg-amber-500/10 flex items-center justify-center text-3xl">⚖️</div>
                    <div>
                        <div class="text-[10px] font-black uppercase tracking-[0.22em] text-amber-400">MASS KENSHI</div>
                        <h1 class="text-xl font-black text-white">Gateway Petugas Timbang</h1>
                        <p class="text-xs text-slate-400 mt-1">Akses khusus meja penimbangan Randori</p>
                    </div>
                </div>
            </div>

            <div class="p-6">
                <div class="mb-5 rounded-xl border border-emerald-500/20 bg-emerald-500/10 p-3 text-[11px] leading-relaxed text-emerald-200">
                    🔒 Login ini terpisah dari Administrator. Setelah masuk, akses diarahkan hanya ke halaman operasional penimbangan.
                </div>

                <?php if ($error !== ''): ?>
                    <div class="mb-5 rounded-xl border border-red-500/30 bg-red-500/10 p-3 text-xs font-bold text-red-300">
                        <?= htmlspecialchars($error) ?>
                    </div>
                <?php endif; ?>

                <form method="post" class="space-y-4" autocomplete="off">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['petugas_timbang_csrf']) ?>">

                    <div>
                        <label class="block text-[10px] font-black uppercase tracking-widest text-slate-500 mb-2">Nama Petugas</label>
                        <input type="text" name="nama_petugas" required maxlength="100" value="<?= htmlspecialchars($namaPetugas) ?>"
                               class="w-full rounded-xl border border-slate-700 bg-slate-950 px-4 py-3.5 text-white outline-none focus:border-amber-500"
                               placeholder="Contoh: Bagus / Petugas Meja 1">
                    </div>

                    <div>
                        <label class="block text-[10px] font-black uppercase tracking-widest text-slate-500 mb-2">Password Petugas Timbang</label>
                        <input type="password" name="password" required autocomplete="current-password"
                               class="w-full rounded-xl border border-slate-700 bg-slate-950 px-4 py-3.5 text-white outline-none focus:border-amber-500"
                               placeholder="Masukkan password">
                    </div>

                    <button type="submit" class="w-full rounded-xl bg-amber-500 hover:bg-amber-400 active:scale-[.99] px-4 py-3.5 text-sm font-black text-slate-950 transition">
                        MASUK KE PENIMBANGAN
                    </button>
                </form>

                <p class="mt-5 text-center text-[10px] leading-relaxed text-slate-600">Gunakan hanya pada perangkat petugas resmi. Jangan membagikan password melalui link publik.</p>
            </div>
        </div>
    </div>
</body>
</html>
