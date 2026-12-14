<?php
// KOORDINATOR WASIT AUTH V88.1 DISPLAY SAFE
// - Perbaikan tampilan karakter rusak/mojibake pada ikon dan label Admin.
// - Ikon Unicode diganti SVG inline; separator dekoratif memakai ASCII.
// - Logika autentikasi, Court Lock, CSRF, password, dan session TIDAK diubah.
// KOORDINATOR WASIT AUTH V88 COURT-FIRST LOGIN
// - Password Court yang dipilih diperiksa TERLEBIH DAHULU.
// - Abritase baru diperiksa bila password tidak cocok dengan Court yang dipilih.
// - Mencegah password Court 2 masuk sebagai ABRITASE/READ ONLY lalu jatuh ke Court 1.
// - Setelah login Koordinator, Court terkunci dari session dan dropdown Panel tidak muncul.
// KOORDINATOR WASIT AUTH V87 COURT LOCK + LEGACY VERSION SAFE
// - Login Koordinator terkunci ke Court yang dipilih.
// - Session tidak lagi gugur hanya karena kw_wasit_ver_court_X belum pernah dibuat.
// - Bila version setting kosong, fingerprint password-hash dipakai sebagai versi kredensial stabil.
// - Abritase tetap membuka semua Court (read-only di panel).

if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/config.php';

header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: same-origin');

function kwAccessSetting(PDO $pdo, string $key): string {
    try {
        $st = $pdo->prepare("SELECT setting_value FROM pengaturan_sistem WHERE setting_key=? ORDER BY id DESC LIMIT 1");
        $st->execute([$key]);
        $v = $st->fetchColumn();
        return $v === false ? '' : trim((string)$v);
    } catch (Throwable $e) {
        return '';
    }
}

/**
 * V87: instalasi lama kadang sudah punya HASH tetapi belum punya VERSION.
 * Jangan batalkan session valid hanya karena version belum pernah dibuat.
 * Fingerprint hash stabil dan otomatis berubah saat password dirotasi.
 */
function kwCredentialVersionSafe(string $hash, string $version): string {
    $version = trim($version);
    if ($version !== '') return $version;
    $hash = trim($hash);
    return $hash !== '' ? ('HASH-' . substr(hash('sha256', $hash), 0, 24)) : '';
}

try {
    $stmt = $pdo->query("SELECT jumlah_court FROM config_jadwal WHERE id = 1 LIMIT 1");
    $jumlah_court = max(1, (int)($stmt->fetchColumn() ?: 4));
} catch (Throwable $e) {
    $jumlah_court = 4;
}

if (empty($_SESSION['koordinator_wasit_csrf'])) {
    $_SESSION['koordinator_wasit_csrf'] = bin2hex(random_bytes(32));
}

$error = '';
$now = time();
$blockedUntil = (int)($_SESSION['koordinator_wasit_blocked_until'] ?? 0);

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $csrf = (string)($_POST['csrf_token'] ?? '');
    if (!hash_equals((string)$_SESSION['koordinator_wasit_csrf'], $csrf)) {
        $error = 'Token keamanan tidak valid. Muat ulang halaman lalu coba lagi.';
    } elseif ($blockedUntil > $now) {
        $error = 'Terlalu banyak percobaan gagal. Tunggu beberapa saat lalu coba lagi.';
    } else {
        $courtId = max(0, (int)($_POST['court_id'] ?? 0));
        $password = (string)($_POST['password'] ?? '');

        if ($password === '') {
            $error = 'Password akses wajib diisi.';
        } else {
            // ============================================================
            // V88 COURT-FIRST LOGIN
            // 1. Bila Court valid dan password cocok dengan Court tersebut,
            //    LOGIN HARUS menjadi KOORDINATOR Court itu.
            // 2. Hanya bila password Court tidak cocok, baru cek Abritase.
            // ============================================================
            $courtMatched = false;

            if ($courtId >= 1 && $courtId <= $jumlah_court) {
                $courtHash = kwAccessSetting($pdo, 'kw_wasit_hash_court_'.$courtId);
                $courtVer  = kwAccessSetting($pdo, 'kw_wasit_ver_court_'.$courtId);

                if ($courtHash !== '' && password_verify($password, $courtHash)) {
                    $courtMatched = true;

                    session_regenerate_id(true);

                    $_SESSION['koordinator_wasit_auth'] = [
                        'is_logged_in' => true,
                        'role' => 'koordinator',
                        'all_courts' => false,
                        'court_id' => $courtId,
                        'court_kode' => 'COURT-' . $courtId,
                        'matras_label' => chr(64 + min(26, $courtId)),
                        'credential_version' => kwCredentialVersionSafe($courtHash, $courtVer),
                        'login_at' => date('Y-m-d H:i:s'),
                    ];

                    // Hard lock: Panel tidak boleh pindah Court lewat GET/POST/dropdown.
                    $_SESSION['koordinator_wasit_context_lock'] = 'COURT-'.$courtId;
                    $_SESSION['audit_access_mode'] = 'koordinator';

                    unset(
                        $_SESSION['koordinator_wasit_fail_count'],
                        $_SESSION['koordinator_wasit_blocked_until']
                    );

                    $_SESSION['koordinator_wasit_csrf'] = bin2hex(random_bytes(32));

                    header('Location: panel_wasit.php?court_id='.$courtId.'&kw_lock=1');
                    exit;
                }
            }

            // Bila tidak cocok dengan password Court yang dipilih,
            // baru beri kesempatan sebagai ABRITASE.
            $abritaseHash = kwAccessSetting($pdo, 'abritase_wasit_hash');
            $abritaseVer  = kwAccessSetting($pdo, 'abritase_wasit_ver');
            $isAbritase = $abritaseHash !== '' && password_verify($password, $abritaseHash);

            if ($isAbritase) {
                session_regenerate_id(true);

                $_SESSION['koordinator_wasit_auth'] = [
                    'is_logged_in' => true,
                    'role' => 'abritase',
                    'all_courts' => true,
                    'court_id' => 0,
                    'court_kode' => 'ALL',
                    'matras_label' => 'SEMUA',
                    'credential_version' => kwCredentialVersionSafe($abritaseHash, $abritaseVer),
                    'login_at' => date('Y-m-d H:i:s'),
                ];

                $_SESSION['koordinator_wasit_context_lock'] = 'ABRITASE';
                $_SESSION['audit_access_mode'] = 'abritase';

                unset(
                    $_SESSION['koordinator_wasit_fail_count'],
                    $_SESSION['koordinator_wasit_blocked_until']
                );

                $_SESSION['koordinator_wasit_csrf'] = bin2hex(random_bytes(32));

                header('Location: panel_wasit.php');
                exit;
            }

            // Tidak cocok sebagai Court maupun Abritase.
            if ($courtId < 1 || $courtId > $jumlah_court) {
                $error = 'Court yang dipilih tidak aktif.';
            } else {
                $courtHash = kwAccessSetting($pdo, 'kw_wasit_hash_court_'.$courtId);

                if ($courtHash === '') {
                    $error = 'Password Koordinator Court '.$courtId.' belum dikonfigurasi oleh Admin.';
                } else {
                    $failCount = (int)($_SESSION['koordinator_wasit_fail_count'] ?? 0) + 1;
                    $_SESSION['koordinator_wasit_fail_count'] = $failCount;

                    if ($failCount >= 5) {
                        $_SESSION['koordinator_wasit_blocked_until'] = time() + 60;
                        $_SESSION['koordinator_wasit_fail_count'] = 0;
                        $error = 'Password salah. Akses dikunci 60 detik setelah beberapa percobaan gagal.';
                    } else {
                        $error = 'Password akses tidak valid untuk Court '.$courtId.'.';
                    }
                }
            }
        }
    }
}

$isAdmin = isset($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true;
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Akses Abritase / Koordinator Wasit</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700;800;900&display=swap" rel="stylesheet">
    <style>
        body { font-family:'Inter',sans-serif; -webkit-tap-highlight-color:transparent; }
        @media (max-width:768px){input,select{font-size:16px!important}}
    </style>
</head>
<body class="min-h-screen bg-slate-950 text-slate-100 flex items-center justify-center p-4">
<div class="w-full max-w-md">
    <div class="text-center mb-6">
        <div class="mx-auto w-16 h-16 rounded-2xl bg-blue-600/20 border border-blue-500/30 flex items-center justify-center mb-4" aria-label="Abritase">
            <svg viewBox="0 0 24 24" class="w-8 h-8 text-blue-300" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M12 3v18"></path>
                <path d="M7 21h10"></path>
                <path d="M5 6h14"></path>
                <path d="M8 6 4.5 12h7L8 6Z"></path>
                <path d="M16 6 12.5 12h7L16 6Z"></path>
                <path d="M4.5 12c0 2 1.5 3 3.5 3s3.5-1 3.5-3"></path>
                <path d="M12.5 12c0 2 1.5 3 3.5 3s3.5-1 3.5-3"></path>
            </svg>
        </div>
        <div class="inline-flex px-3 py-1 rounded-full border border-emerald-500/30 bg-emerald-500/10 text-emerald-300 text-[10px] font-black tracking-widest mb-3">V88 COURT-FIRST</div>
        <h1 class="text-2xl font-black tracking-tight">Abritase / Koordinator Wasit</h1>
        <p class="text-sm text-slate-400 mt-1">Kredensial terpisah dari login Wasit/Juri</p>
    </div>

    <div class="bg-slate-900/90 border border-slate-800 rounded-3xl p-5 sm:p-7 shadow-2xl">
        <?php if ($error !== ''): ?>
        <div class="mb-5 rounded-xl border border-red-900/60 bg-red-950/30 px-4 py-3 text-sm font-bold text-red-300 text-center">
            <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
        </div>
        <?php endif; ?>

        <?php if ($isAdmin): ?>
        <a href="pengaturan_akses_wasit.php" class="mb-5 block rounded-xl border border-amber-700/60 bg-amber-950/30 px-4 py-3 text-center text-xs font-black text-amber-300">ADMIN - ATUR / ROTASI PASSWORD</a>
        <?php endif; ?>

        <form method="POST" class="space-y-5" autocomplete="off">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['koordinator_wasit_csrf'], ENT_QUOTES, 'UTF-8') ?>">

            <div>
                <label class="block text-[11px] font-black text-slate-400 uppercase tracking-widest mb-2">Court Koordinator</label>
                <select name="court_id" required class="w-full bg-slate-950 border border-slate-700 rounded-xl px-4 py-3.5 text-white outline-none focus:border-blue-500">
                    <?php for ($i=1; $i<=$jumlah_court; $i++): $m=chr(64+min(26,$i)); ?>
                    <option value="<?= $i ?>" <?= ((int)($_POST['court_id'] ?? 1) === $i) ? 'selected' : '' ?>>COURT <?= $i ?> (Matras <?= $m ?>)</option>
                    <?php endfor; ?>
                </select>
                <p class="text-[10px] text-slate-500 mt-1">Pilih Court yang akan dikelola. Setelah login Koordinator, Court akan terkunci dan tidak dapat dipindah dari Panel.</p>
            </div>

            <div>
                <label class="block text-[11px] font-black text-slate-400 uppercase tracking-widest mb-2">Password Koordinator / Abritase</label>
                <input type="password" name="password" required autocomplete="current-password" class="w-full bg-slate-950 border border-slate-700 rounded-xl px-4 py-3.5 text-center font-black tracking-[0.18em] text-white outline-none focus:border-blue-500" placeholder="Masukkan password khusus">
                <p class="text-[10px] text-slate-500 mt-2 leading-relaxed">Password ini <b class="text-slate-300">bukan</b> password Wasit/Juri. Koordinator hanya dapat mengelola Court miliknya; Abritase dapat melihat semua Court.</p>
            </div>

            <button type="submit" class="w-full bg-blue-600 hover:bg-blue-500 active:scale-[.99] text-white font-black py-3.5 rounded-xl transition shadow-lg shadow-blue-900/30 uppercase tracking-wider text-xs">Masuk ke Panel Wasit</button>
        </form>
    </div>
</div>
</body>
</html>
