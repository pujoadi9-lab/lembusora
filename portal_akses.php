<?php
// portal_akses.php - MASS KENSHI Portal Akses V84.1 LIVE ALL TV TOP
// - Menambahkan menu LIVE ALL TV untuk membuka Court 1, 2, dan 3 sekaligus di tab baru.
// - Tidak mengubah fungsi portal existing, link petugas, token, atau database.
// portal_akses.php - MASS KENSHI Portal Akses V83 ONE CLICK COPY
// Satu klik langsung copy via synchronous selection + execCommand; Clipboard API hanya fallback.
// portal_akses.php - MASS KENSHI Portal Akses V81 Safe Guard
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/config.php';

// Halaman pengelola link hanya untuk Admin.
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: login_admin.php');
    exit;
}

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');

if (empty($_SESSION['portal_akses_csrf'])) {
    $_SESSION['portal_akses_csrf'] = bin2hex(random_bytes(32));
}

function paBaseUrl(): string {
    // Bila tersedia, utamakan konfigurasi eksplisit dari config.php / environment.
    $configured = '';
    if (defined('MASSKENSHI_BASE_URL')) {
        $configured = trim((string)constant('MASSKENSHI_BASE_URL'));
    }
    if ($configured === '') {
        $env = getenv('MASSKENSHI_BASE_URL');
        if ($env !== false) $configured = trim((string)$env);
    }
    if ($configured !== '' && filter_var($configured, FILTER_VALIDATE_URL)) {
        $parts = parse_url($configured);
        $scheme = strtolower((string)($parts['scheme'] ?? ''));
        if (in_array($scheme, ['http','https'], true)) {
            return rtrim($configured, '/') . '/';
        }
    }

    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ((int)($_SERVER['SERVER_PORT'] ?? 80) === 443)
        || (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');
    $scheme = $https ? 'https' : 'http';

    // SERVER_NAME lebih aman untuk membentuk link administratif daripada mempercayai HTTP_HOST mentah.
    $host = strtolower(trim((string)($_SERVER['SERVER_NAME'] ?? '')));
    if ($host === '' || !preg_match('/^(?:[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?)$/', $host)) {
        $host = 'perkemijateng.com';
    }

    $port = (int)($_SERVER['SERVER_PORT'] ?? 0);
    $portPart = '';
    if ($port > 0 && !(($scheme === 'https' && $port === 443) || ($scheme === 'http' && $port === 80))) {
        $portPart = ':' . $port;
    }

    $script = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? '/masskenshi/portal_akses.php'));
    $dir = str_replace('\\', '/', dirname($script));
    if ($dir === '/' || $dir === '.') $dir = '';
    // Tolak karakter aneh pada path hasil server agar URL yang disalin tetap predictable.
    if ($dir !== '' && !preg_match('~^/[A-Za-z0-9._~!$&\'()*+,;=:@%/-]*$~', $dir)) {
        $dir = '/masskenshi';
    }

    return $scheme . '://' . $host . $portPart . rtrim($dir, '/') . '/';
}

function paGetSetting(PDO $pdo, string $key, string $default = ''): string {
    try {
        $st = $pdo->prepare('SELECT setting_value FROM pengaturan_sistem WHERE setting_key=? LIMIT 1');
        $st->execute([$key]);
        $v = $st->fetchColumn();
        return $v === false ? $default : trim((string)$v);
    } catch (Throwable $e) {
        error_log('Portal Akses V81 read setting: ' . $e->getMessage());
        return $default;
    }
}

function paSetSetting(PDO $pdo, string $key, string $value): void {
    $st = $pdo->prepare("INSERT INTO pengaturan_sistem (setting_key, setting_value)
                         VALUES (?, ?)
                         ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)");
    $st->execute([$key, $value]);
}

// Token Penimbangan tidak lagi ditanam di source code. Admin dapat membuat/merotasi dari halaman ini.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string)($_POST['action'] ?? '') === 'rotate_penimbangan_token') {
    $csrf = (string)($_POST['csrf_token'] ?? '');
    if (!hash_equals((string)($_SESSION['portal_akses_csrf'] ?? ''), $csrf)) {
        $_SESSION['portal_akses_flash'] = ['type'=>'error','message'=>'Token keamanan tidak valid. Muat ulang halaman lalu coba lagi.'];
        header('Location: portal_akses.php');
        exit;
    }

    try {
        $newToken = bin2hex(random_bytes(32));
        paSetSetting($pdo, 'penimbangan_access_token', $newToken);
        $_SESSION['portal_akses_flash'] = [
            'type'=>'success',
            'message'=>'Link akses Penimbangan berhasil dibuat/dirotasi. Link lama tidak dapat dipakai untuk login baru.'
        ];
        $_SESSION['portal_akses_csrf'] = bin2hex(random_bytes(32));
    } catch (Throwable $e) {
        error_log('Portal Akses V81 rotate token: ' . $e->getMessage());
        $_SESSION['portal_akses_flash'] = ['type'=>'error','message'=>'Gagal membuat link Penimbangan. Silakan periksa server/database.'];
    }
    header('Location: portal_akses.php');
    exit;
}

$baseUrl = paBaseUrl();
$penimbanganToken = paGetSetting($pdo, 'penimbangan_access_token', '');
$penimbanganReady = preg_match('/^[a-f0-9]{64}$/', $penimbanganToken) === 1;
$penimbanganFile = $penimbanganReady
    ? 'penimbangan_access.php?k=' . rawurlencode($penimbanganToken)
    : 'penimbangan_access.php';

$flash = $_SESSION['portal_akses_flash'] ?? null;
unset($_SESSION['portal_akses_flash']);

$links = [
    [
        'icon' => '⚖️',
        'title' => 'Portal Wasit / Juri',
        'role' => 'Wasit / Juri 1–5',
        'file' => 'wasit_auth.php',
        'badge' => 'LOGIN KHUSUS',
        'badge_class' => 'bg-blue-500/10 text-blue-300 border-blue-500/30',
        'desc' => 'Masuk melalui autentikasi perangkat wasit. Tidak menggunakan login admin utama.',
        'note' => 'Setelah otorisasi, perangkat diarahkan ke Dashboard Wasit sesuai Court/Matras dan posisi juri.'
    ],
    [
        'icon' => '🛡️',
        'title' => 'Koordinator Wasit / Audit Court',
        'role' => 'Koordinator Wasit per Court',
        'file' => 'koordinator_wasit_auth.php',
        'badge' => 'LOGIN COURT',
        'badge_class' => 'bg-indigo-500/10 text-indigo-300 border-indigo-500/30',
        'desc' => 'Akses Koordinator untuk mengelola penugasan W1-W5 pada Court/Matras yang menjadi tanggung jawabnya.',
        'note' => 'Gunakan password Koordinator khusus yang diatur Admin melalui pengaturan_akses_wasit.php. Koordinator hanya dapat mengelola Court-nya; Abritase memakai password terpisah dan bersifat read-only untuk semua Court.'
    ],
    [
        'icon' => '🧾',
        'title' => 'Panitera Matras',
        'role' => 'Panitera / Petugas Meja',
        'file' => 'panitera.php',
        'badge' => 'LOGIN PANITERA',
        'badge_class' => 'bg-violet-500/10 text-violet-300 border-violet-500/30',
        'desc' => 'Akses langsung ke Portal Panitera untuk menjalankan tugas meja pertandingan sesuai Court/Matras.',
        'note' => 'Gunakan akun/otorisasi Panitera yang berlaku. Link ini tidak menggunakan login admin utama.'
    ],
    [
        'icon' => '🪪',
        'title' => 'Pendaftaran Official / Manager',
        'role' => 'Manager / Official Kontingen',
        'file' => 'portal_official.php',
        'badge' => 'PENDAFTARAN',
        'badge_class' => 'bg-cyan-500/10 text-cyan-300 border-cyan-500/30',
        'desc' => 'Portal pendaftaran Manager dan Official kontingen berikut foto serta identitas untuk pembuatan ID Card.',
        'note' => 'Bagikan link ini kepada Manager/Official yang akan melakukan pendaftaran. Data kartu dikelola terpisah dari akun admin.'
    ],
    [
        'icon' => '🧑‍⚖️',
        'title' => 'Daftar Wasit & ID Card',
        'role' => 'Administrator / Panitia',
        'file' => 'daftar_wasit.php',
        'badge' => 'ADMIN',
        'badge_class' => 'bg-rose-500/10 text-rose-300 border-rose-500/30',
        'desc' => 'Kelola daftar wasit, foto, asal/organisasi, QR Code, serta cetak ID Card Wasit dari panel admin.',
        'note' => 'Halaman ini hanya untuk Administrator. ID Card menggunakan format visual yang selaras dengan ID Card Official.'
    ],
    [
        'icon' => '📋',
        'title' => 'Urutan Main / Manager Official',
        'role' => 'Manager Official / Panitera Matras',
        'file' => 'urutanmain_official.php?court=1',
        'badge' => 'TANPA LOGIN',
        'badge_class' => 'bg-emerald-500/10 text-emerald-300 border-emerald-500/30',
        'desc' => 'Langsung pantau Urutan Main tanpa password. Court dapat diganti dari dropdown di halaman utama.',
        'note' => 'Akses langsung membuka Court 1. Manager/Official dapat mengganti Court dari dropdown tanpa kembali ke halaman pemilihan.'
    ],
    [
        'icon' => '✅',
        'title' => 'Rekap Hasil - Panitia',
        'role' => 'Panitia Pelaporan Hasil',
        'file' => 'rekap_hasil_panitia.php',
        'badge' => 'TANPA LOGIN',
        'badge_class' => 'bg-emerald-500/10 text-emerald-300 border-emerald-500/30',
        'desc' => 'Buka gateway Rekap Hasil Panitia tanpa login Admin. Panitia dapat mencentang status administratif SUDAH/BELUM DILAPORKAN sesuai guard pada modul Rekap.',
        'note' => 'Skor, pemenang, bagan, dan hasil pertandingan tetap read-only. Gateway ini mengikuti mode akses langsung pada Rekap Hasil versi project saat ini.'
    ],
    [
        'icon' => '👁️',
        'title' => 'Rekap Hasil - Official / Manager',
        'role' => 'Official / Manager Kontingen',
        'file' => 'rekap_hasil_official.php',
        'badge' => 'READ ONLY',
        'badge_class' => 'bg-cyan-500/10 text-cyan-300 border-cyan-500/30',
        'desc' => 'Buka gateway Rekap Hasil Official/Manager tanpa login Admin.',
        'note' => 'Mode Official/Manager bersifat read-only sesuai implementasi Rekap Hasil versi project saat ini.'
    ],
    [
        'icon' => '📁',
        'title' => 'Registrasi Berkas & Pengesahan',
        'role' => 'Administrator / Panitia Registrasi',
        'file' => 'registrasi_berkas.php',
        'badge' => 'ADMIN',
        'badge_class' => 'bg-teal-500/10 text-teal-300 border-teal-500/30',
        'desc' => 'Pemeriksaan kelengkapan administrasi atlet, iuran kontingen, QR pengesahan Manager/Official, finalisasi panitia, dan rekap keputusan registrasi.',
        'note' => 'Halaman utama hanya untuk Administrator/Panitia. Tautan QR pengesahan yang dibuat dari modul dapat dibuka di HP Manager/Official tanpa login admin.'
    ],
    [
        'icon' => '⚖️',
        'title' => 'Penimbangan Randori',
        'role' => 'Petugas Penimbangan',
        'file' => $penimbanganFile,
        'badge' => $penimbanganReady ? '1 KLIK' : 'BELUM AKTIF',
        'badge_class' => $penimbanganReady
            ? 'bg-amber-500/10 text-amber-300 border-amber-500/30'
            : 'bg-red-500/10 text-red-300 border-red-500/30',
        'desc' => $penimbanganReady
            ? 'Akses langsung Petugas Penimbangan tanpa mengetik password dan tanpa membuka sesi Superadmin.'
            : 'Token Penimbangan belum dibuat pada V81. Buat/rotasi link terlebih dahulu dari tombol khusus Admin di kartu ini.',
        'note' => 'Token tidak lagi ditanam di source code. Rotasi link akan membuat login baru dengan link lama ditolak.',
        'sensitive' => true,
        'enabled' => $penimbanganReady,
    ],
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Portal Akses Perangkat - MASS KENSHI</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: { extend: { colors: {
                kempo_red:'#ef4444', bgmain:'#020617', panel:'#0f172a', card:'#111827', bordergray:'#1f2937'
            }}}
        };
    </script>
    <style>
        body { font-family: Inter, ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif; }
        .copy-toast { transition: opacity .2s ease, transform .2s ease; }
    </style>
</head>
<body class="bg-bgmain text-slate-100 min-h-screen">
<div class="min-h-screen flex">
    <div id="sidebar-container" class="fixed md:static inset-y-0 left-0 z-40 transform -translate-x-full md:translate-x-0 transition-transform duration-200">
        <?php include __DIR__ . '/sidebar.php'; ?>
    </div>
    <div id="sidebar-backdrop" class="fixed inset-0 bg-black/70 z-30 hidden md:hidden"></div>

    <main class="flex-1 min-w-0">
        <header class="sticky top-0 z-20 bg-slate-950/90 backdrop-blur border-b border-slate-800">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 py-4 flex items-center justify-between gap-3">
                <div class="flex items-center gap-3 min-w-0">
                    <button id="sidebar-open-btn" class="md:hidden shrink-0 rounded-xl border border-slate-700 bg-slate-900 p-2 text-slate-300">☰</button>
                    <div class="min-w-0">
                        <div class="text-[10px] uppercase tracking-[0.2em] text-slate-500 font-black">MASS KENSHI</div>
                        <h1 class="text-lg sm:text-2xl font-black text-white truncate">🔗 Portal Akses Perangkat</h1>
                    </div>
                </div>
                <span class="hidden sm:inline-flex px-3 py-1.5 rounded-full border border-cyan-500/30 bg-cyan-500/10 text-cyan-300 text-[10px] font-black tracking-wider">V83 ONE CLICK COPY</span>
            </div>
        </header>

        <div class="max-w-7xl mx-auto p-4 sm:p-6 lg:p-8 space-y-6">
            <?php if (is_array($flash)): ?>
            <div class="rounded-xl border px-4 py-3 text-xs font-bold <?= ($flash['type'] ?? '') === 'success' ? 'border-emerald-800 bg-emerald-950/30 text-emerald-300' : 'border-red-800 bg-red-950/30 text-red-300' ?>">
                <?= htmlspecialchars((string)($flash['message'] ?? '')) ?>
            </div>
            <?php endif; ?>

            <section class="rounded-2xl border border-cyan-500/30 bg-gradient-to-r from-cyan-950/35 via-slate-900 to-violet-950/30 p-4 sm:p-5 shadow-xl">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                    <div>
                        <div class="text-[10px] font-black uppercase tracking-[0.2em] text-cyan-400">Monitor Pertandingan</div>
                        <h2 class="mt-1 text-base sm:text-lg font-black text-white">🖥️ LIVE ALL TV</h2>
                        <p class="mt-1 text-xs text-slate-400">Tampilkan Layar TV Court 1, Court 2, dan Court 3 sekaligus dalam satu tab.</p>
                    </div>
                    <a href="<?= htmlspecialchars($baseUrl . 'live_all_tv.php') ?>" target="_blank" rel="noopener noreferrer"
                       class="inline-flex shrink-0 items-center justify-center gap-2 rounded-xl border border-cyan-400/50 bg-cyan-500 hover:bg-cyan-400 px-5 py-3 text-sm font-black text-slate-950 transition shadow-[0_0_28px_rgba(34,211,238,0.20)]">
                        🖥️ BUKA LIVE ALL TV ↗
                    </a>
                </div>
            </section>

            <section class="rounded-2xl border border-slate-800 bg-gradient-to-br from-slate-900 to-slate-950 p-5 sm:p-6 shadow-xl">
                <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-5">
                    <div class="max-w-3xl">
                        <h2 class="text-base sm:text-lg font-black text-white">Link untuk perangkat di lapangan</h2>
                        <p class="mt-2 text-xs sm:text-sm leading-relaxed text-slate-400">Halaman ini hanya menjadi pusat distribusi link. Wasit, Manager Official/Panitera, layar TV, dan petugas lain tidak perlu diberi akun admin utama. Salin link sesuai peran lalu kirim ke perangkat yang bersangkutan.</p>
                    </div>
                    <div class="rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-xs text-emerald-200 max-w-md">
                        <div class="font-black uppercase tracking-wider mb-1">🔒 Prinsip Akses</div>
                        Akun admin utama tetap terpisah. Token sensitif tidak ditanam di source Portal V81.
                    </div>
                </div>
            </section>

            <section>
                <div class="flex items-end justify-between gap-3 mb-3">
                    <div>
                        <h2 class="text-sm font-black uppercase tracking-wider text-white">Akses Petugas</h2>
                        <p class="text-[11px] text-slate-500 mt-1">Buka atau salin link untuk dibagikan.</p>
                    </div>
                </div>
                <div class="grid grid-cols-1 xl:grid-cols-3 gap-4">
                    <?php foreach ($links as $item):
                        $url = $baseUrl . $item['file'];
                        $enabled = !array_key_exists('enabled', $item) || $item['enabled'] === true;
                    ?>
                    <article class="rounded-2xl border border-slate-800 bg-slate-900/70 p-5 shadow-lg flex flex-col">
                        <div class="flex items-start justify-between gap-3">
                            <div class="flex gap-3 min-w-0">
                                <div class="w-11 h-11 rounded-xl bg-slate-800 border border-slate-700 flex items-center justify-center text-xl shrink-0"><?= htmlspecialchars($item['icon']) ?></div>
                                <div class="min-w-0">
                                    <h3 class="font-black text-white text-sm sm:text-base"><?= htmlspecialchars($item['title']) ?></h3>
                                    <p class="text-[10px] text-slate-500 uppercase font-bold tracking-wider mt-0.5"><?= htmlspecialchars($item['role']) ?></p>
                                </div>
                            </div>
                            <span class="shrink-0 px-2 py-1 rounded-lg border text-[8px] font-black tracking-wider <?= htmlspecialchars($item['badge_class']) ?>"><?= htmlspecialchars($item['badge']) ?></span>
                        </div>
                        <p class="text-xs text-slate-400 leading-relaxed mt-4"><?= htmlspecialchars($item['desc']) ?></p>
                        <div class="mt-4 rounded-xl border border-slate-800 bg-slate-950/70 p-3">
                            <div class="text-[9px] text-slate-600 uppercase font-black tracking-wider mb-1">Alamat</div>
                            <div class="text-[11px] text-slate-300 font-mono break-all" id="url-<?= md5((string)$item['file']) ?>"><?= $enabled ? htmlspecialchars($url) : 'Belum tersedia — buat token terlebih dahulu' ?></div>
                        </div>
                        <p class="mt-3 text-[10px] leading-relaxed text-slate-500"><?= htmlspecialchars($item['note']) ?></p>

                        <?php if (!empty($item['sensitive'])): ?>
                        <div class="mt-3 rounded-xl border border-amber-500/20 bg-amber-500/5 px-3 py-2 text-[9px] leading-relaxed text-amber-200/80">
                            🔐 Link Penimbangan bersifat rahasia. Bagikan hanya kepada Petugas Penimbangan yang bertugas.
                        </div>
                        <form action="portal_akses.php" method="POST" class="mt-3" onsubmit="return confirm('Buat/rotasi link Penimbangan? Link lama tidak dapat digunakan untuk login baru.');">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)$_SESSION['portal_akses_csrf']) ?>">
                            <input type="hidden" name="action" value="rotate_penimbangan_token">
                            <button type="submit" class="w-full rounded-xl border border-amber-700/60 bg-amber-950/30 hover:bg-amber-950/60 px-3 py-2.5 text-xs font-black text-amber-300">
                                <?= $penimbanganReady ? '🔄 ROTASI LINK PENIMBANGAN' : '🔑 BUAT LINK PENIMBANGAN' ?>
                            </button>
                        </form>
                        <?php endif; ?>

                        <div class="mt-auto pt-4 grid grid-cols-2 gap-2">
                            <?php if ($enabled): ?>
                            <button type="button" onclick="copyUrl(<?= json_encode($url, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>, this)" class="rounded-xl bg-slate-800 hover:bg-slate-700 border border-slate-700 px-3 py-2.5 text-xs font-black text-slate-200 transition">📋 Salin Link</button>
                            <a href="<?= htmlspecialchars($url) ?>" target="_blank" rel="noopener noreferrer" class="rounded-xl bg-blue-600 hover:bg-blue-500 px-3 py-2.5 text-xs font-black text-white transition text-center">↗ Buka</a>
                            <?php else: ?>
                            <button type="button" disabled class="rounded-xl bg-slate-900 border border-slate-800 px-3 py-2.5 text-xs font-black text-slate-600 cursor-not-allowed">📋 Belum Aktif</button>
                            <span class="rounded-xl bg-slate-900 border border-slate-800 px-3 py-2.5 text-xs font-black text-slate-600 text-center">↗ Belum Aktif</span>
                            <?php endif; ?>
                        </div>
                    </article>
                    <?php endforeach; ?>
                </div>
            </section>

            <section class="rounded-2xl border border-slate-800 bg-slate-900/70 p-5 sm:p-6 shadow-lg">
                <div class="flex flex-col lg:flex-row lg:items-start lg:justify-between gap-5">
                    <div>
                        <h2 class="text-sm font-black uppercase tracking-wider text-white">📺 Layar TV per Court / Matras</h2>
                        <p class="mt-1 text-xs text-slate-500">Pilih nomor Court lalu salin link untuk perangkat TV/monitor.</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <label for="courtInput" class="text-xs font-bold text-slate-400">Court</label>
                        <input id="courtInput" type="number" min="1" max="32" value="1" class="w-20 rounded-xl border border-slate-700 bg-slate-950 px-3 py-2 text-sm font-black text-white outline-none focus:border-blue-500">
                        <button type="button" onclick="updateTvLink()" class="rounded-xl border border-slate-700 bg-slate-800 hover:bg-slate-700 px-3 py-2 text-xs font-black">Buat Link</button>
                    </div>
                </div>
                <div class="mt-4 grid grid-cols-1 lg:grid-cols-[1fr_auto_auto] gap-2">
                    <div id="tvUrl" class="rounded-xl border border-slate-800 bg-slate-950/70 px-4 py-3 text-xs text-slate-300 font-mono break-all"></div>
                    <button type="button" onclick="copyTvUrl(this)" class="rounded-xl bg-slate-800 hover:bg-slate-700 border border-slate-700 px-4 py-3 text-xs font-black">📋 Salin</button>
                    <a id="tvOpen" href="#" target="_blank" rel="noopener noreferrer" class="rounded-xl bg-purple-600 hover:bg-purple-500 px-4 py-3 text-xs font-black text-white text-center">↗ Buka TV</a>
                </div>
            </section>

            <section class="rounded-2xl border border-slate-800 bg-slate-900/50 p-5">
                <h2 class="text-xs font-black uppercase tracking-wider text-slate-300">Catatan Keamanan V81</h2>
                <p class="mt-2 text-xs leading-relaxed text-slate-500">Portal ini tidak mengubah skor, drawing, hasil pertandingan, medali, atau pengesahan. Satu-satunya write database V81 adalah menyimpan token akses Penimbangan saat Admin menekan Buat/Rotasi Link.</p>
            </section>
        </div>
    </main>
</div>

<div id="copyToast" class="copy-toast fixed bottom-5 left-1/2 -translate-x-1/2 translate-y-3 opacity-0 pointer-events-none z-50 rounded-xl border border-emerald-500/30 bg-emerald-950/95 px-4 py-3 text-xs font-black text-emerald-200 shadow-2xl">Link disalin</div>

<script>
const BASE_URL = <?= json_encode($baseUrl, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
function showToast(message){
    const el=document.getElementById('copyToast');
    if(!el)return;
    el.textContent=message||'Link disalin';
    el.classList.remove('opacity-0','translate-y-3');
    clearTimeout(window.__accessToastTimer);
    window.__accessToastTimer=setTimeout(()=>el.classList.add('opacity-0','translate-y-3'),1600);
}

function copyTextOneClick(text){
    const value=String(text||'').trim();
    if(!value) return false;

    const ta=document.createElement('textarea');
    ta.value=value;
    ta.setAttribute('readonly','');
    ta.setAttribute('aria-hidden','true');
    ta.style.position='fixed';
    ta.style.left='0';
    ta.style.top='0';
    ta.style.width='1px';
    ta.style.height='1px';
    ta.style.opacity='0';
    ta.style.zIndex='-1';
    ta.style.pointerEvents='none';
    document.body.appendChild(ta);

    ta.focus({preventScroll:true});
    ta.select();
    ta.setSelectionRange(0,value.length);

    let copied=false;
    try{ copied=document.execCommand('copy')===true; }
    catch(e){ copied=false; }
    ta.remove();
    return copied;
}

function copyUrl(url,button){
    const value=String(url||'').trim();
    if(!value){ showToast('Link kosong'); return false; }

    const copied=copyTextOneClick(value);
    if(copied){
        showToast('Link berhasil disalin');
        if(button){
            const old=button.textContent;
            button.textContent='✅ Tersalin';
            setTimeout(()=>{button.textContent=old;},1200);
        }
        return false;
    }

    if(navigator.clipboard&&window.isSecureContext){
        navigator.clipboard.writeText(value).then(()=>{
            showToast('Link berhasil disalin');
            if(button){
                const old=button.textContent;
                button.textContent='✅ Tersalin';
                setTimeout(()=>{button.textContent=old;},1200);
            }
        }).catch(()=>showToast('Browser memblokir clipboard'));
        return false;
    }

    showToast('Browser memblokir clipboard');
    return false;
}
function getCourtNumber(){const input=document.getElementById('courtInput');let value=parseInt(input.value||'1',10);if(!Number.isFinite(value)||value<1)value=1;if(value>32)value=32;input.value=value;return value;}
function updateTvLink(){const court=getCourtNumber();const url=BASE_URL+'layar_tv.php?court='+encodeURIComponent(court);document.getElementById('tvUrl').textContent=url;document.getElementById('tvOpen').href=url;}
async function copyTvUrl(button){await copyUrl(document.getElementById('tvUrl').textContent,button);}
const openBtn=document.getElementById('sidebar-open-btn');const sidebarContainer=document.getElementById('sidebar-container');const backdrop=document.getElementById('sidebar-backdrop');if(openBtn&&sidebarContainer&&backdrop){openBtn.addEventListener('click',()=>{sidebarContainer.classList.remove('-translate-x-full');backdrop.classList.remove('hidden');});backdrop.addEventListener('click',()=>{sidebarContainer.classList.add('-translate-x-full');backdrop.classList.add('hidden');});}
document.addEventListener('DOMContentLoaded',updateTvLink);
</script>
</body>
</html>
