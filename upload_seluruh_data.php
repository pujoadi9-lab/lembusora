<?php
// MASS KENSHI FULL ARCHIVE V1 - upload_seluruh_data.php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/archive_full_lib.php';

if (empty($_SESSION['admin_logged_in'])) {
    header('Location: login_admin.php');
    exit;
}
if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals((string)$_SESSION['csrf_token'], (string)($_POST['csrf_token'] ?? ''))) {
        $_SESSION['notif_pesan'] = 'Validasi token keamanan gagal.';
        $_SESSION['notif_tipe'] = 'error';
        header('Location: upload_seluruh_data.php');
        exit;
    }

    $phrase = strtoupper(trim((string)($_POST['confirm_phrase'] ?? '')));
    if ($phrase !== 'RESTORE ARSIP') {
        $_SESSION['notif_pesan'] = 'Konfirmasi salah. Ketik RESTORE ARSIP untuk menjalankan pemulihan.';
        $_SESSION['notif_tipe'] = 'error';
        header('Location: upload_seluruh_data.php');
        exit;
    }

    if (!isset($_FILES['file_backup']) || (int)$_FILES['file_backup']['error'] !== UPLOAD_ERR_OK) {
        $_SESSION['notif_pesan'] = 'Gagal mengunggah berkas backup.';
        $_SESSION['notif_tipe'] = 'error';
        header('Location: upload_seluruh_data.php');
        exit;
    }

    $tmp = (string)$_FILES['file_backup']['tmp_name'];
    $name = (string)$_FILES['file_backup']['name'];
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));

    try {
        @set_time_limit(0);
        if ($ext === 'zip') {
            $result = mkArchiveRestoreFullZip($pdo, $tmp, __DIR__);
            $_SESSION['notif_pesan'] = 'Restore Full Archive berhasil: ' .
                $result['tables'] . ' tabel, ' . number_format($result['rows']) . ' record, ' .
                number_format($result['media']) . ' file media dipulihkan. Kejuaraan: ' . $result['tournament_name'];
            $_SESSION['notif_tipe'] = 'sukses';
        } elseif ($ext === 'json') {
            // Kompatibilitas backup JSON lama.
            $json = file_get_contents($tmp);
            $data = json_decode((string)$json, true);
            if (!is_array($data) || !isset($data['tables']) || !is_array($data['tables'])) {
                throw new RuntimeException('Format JSON lama tidak valid.');
            }
            $pdo->beginTransaction();
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
            try {
                $tables = 0; $rows = 0;
                foreach ($data['tables'] as $table => $tableRows) {
                    $table = (string)$table;
                    if (!mkArchiveSafeTable($table) || in_array($table, mkArchiveExcludedTables(), true)) continue;
                    if (!mkArchiveTableExists($pdo, $table)) continue;
                    $pdo->exec("DELETE FROM `{$table}`");
                    if (is_array($tableRows)) {
                        foreach ($tableRows as $row) {
                            if (!is_array($row) || !$row) continue;
                            $cols = array_keys($row);
                            foreach ($cols as $c) if (!preg_match('/^[A-Za-z0-9_]+$/', (string)$c)) throw new RuntimeException('Kolom JSON tidak aman.');
                            $colSql = '`' . implode('`,`', $cols) . '`';
                            $ph = implode(',', array_fill(0, count($cols), '?'));
                            $st = $pdo->prepare("INSERT INTO `{$table}` ({$colSql}) VALUES ({$ph})");
                            $st->execute(array_values($row));
                            $rows++;
                        }
                    }
                    $tables++;
                }
                $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
                $pdo->commit();
                $_SESSION['notif_pesan'] = "Restore Legacy JSON berhasil ({$tables} tabel, " . number_format($rows) . ' record). Catatan: file media tidak dipulihkan oleh format JSON lama.';
                $_SESSION['notif_tipe'] = 'sukses';
            } catch (Throwable $e) {
                try { $pdo->exec('SET FOREIGN_KEY_CHECKS = 1'); } catch (Throwable $ignore) {}
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $e;
            }
        } else {
            throw new RuntimeException('Gunakan berkas .ZIP Full Archive atau .JSON legacy.');
        }
    } catch (Throwable $e) {
        $_SESSION['notif_pesan'] = 'Restore dibatalkan/gagal: ' . $e->getMessage();
        $_SESSION['notif_tipe'] = 'error';
    }

    header('Location: upload_seluruh_data.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>Restore Full Archive - MASS KENSHI</title>
<script src="https://cdn.tailwindcss.com"></script>
<style>body{font-family:Inter,ui-sans-serif,system-ui,sans-serif}</style>
</head>
<body class="bg-slate-950 text-slate-200 min-h-screen flex flex-col md:flex-row overflow-x-hidden">
<header class="md:hidden bg-slate-900 border-b border-slate-800 px-4 py-3 flex items-center justify-between sticky top-0 z-40">
<button id="mobile-menu-btn" class="rounded-xl bg-slate-950 border border-slate-700 px-3 py-2">☰</button><span class="font-black text-white text-sm">RESTORE ARCHIVE</span><span class="text-[10px] px-2 py-1 rounded-full border border-red-500/30 bg-red-500/10 text-red-300">ADMIN</span>
</header>
<div id="sidebar-container" class="fixed inset-y-0 left-0 z-50 transform -translate-x-full md:translate-x-0 transition md:static"><?php include __DIR__ . '/sidebar.php'; ?></div>
<div id="sidebar-backdrop" class="fixed inset-0 bg-black/70 z-40 hidden md:hidden"></div>
<main class="flex-1 p-4 sm:p-6 lg:p-8 overflow-y-auto">
<div class="max-w-4xl mx-auto space-y-6">
<div class="border-b border-slate-800 pb-5"><div class="text-[10px] uppercase tracking-[.2em] text-red-400 font-black">ZONA PENTING · FULL ARCHIVE V1</div><h1 class="mt-1 text-xl sm:text-3xl font-black text-white">📤 Restore Arsip Kejuaraan</h1><p class="mt-2 text-xs sm:text-sm text-slate-400">Restore Full Archive akan mengganti isi tabel turnamen yang ada di arsip. Akun Admin aktif tidak ikut ditimpa.</p></div>

<?php if(isset($_SESSION['notif_pesan'])): ?><div class="rounded-xl border p-4 text-sm <?= ($_SESSION['notif_tipe'] ?? '') === 'sukses' ? 'border-emerald-800 bg-emerald-950/30 text-emerald-300' : 'border-red-800 bg-red-950/30 text-red-300' ?>"><?= htmlspecialchars($_SESSION['notif_pesan']) ?></div><?php unset($_SESSION['notif_pesan'],$_SESSION['notif_tipe']); endif; ?>

<div class="rounded-2xl border border-red-900/60 bg-slate-900/80 p-5 sm:p-6 shadow-xl">
<div class="rounded-xl border border-red-500/30 bg-red-500/10 p-4 text-xs leading-relaxed text-red-200"><b>⚠️ PERINGATAN:</b> gunakan fitur ini hanya untuk pemulihan. Jangan restore arsip kejuaraan lama ketika kejuaraan aktif sedang berjalan karena data turnamen aktif akan diganti pada tabel yang tercakup.</div>
<div class="mt-4 rounded-xl border border-emerald-500/20 bg-emerald-500/5 p-4 text-xs text-slate-300 leading-relaxed"><b class="text-emerald-300">Proteksi V1:</b> sebelum database disentuh, sistem memeriksa manifest dan SHA-256 seluruh data tabel, schema, serta media. Arsip rusak akan ditolak sebelum proses DELETE.</div>
<form method="POST" enctype="multipart/form-data" class="mt-6 space-y-5" onsubmit="return confirm('Restore akan mengganti data turnamen aktif dengan isi arsip. Lanjutkan?')">
<input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
<div><label class="block text-[10px] uppercase tracking-wider font-black text-slate-400 mb-2">Berkas Backup</label><input type="file" name="file_backup" accept=".zip,.json,application/zip,application/json" required class="w-full rounded-xl border border-slate-700 bg-slate-950 p-3 text-xs text-slate-300 file:mr-4 file:rounded-lg file:border-0 file:bg-slate-800 file:px-4 file:py-2 file:text-xs file:font-black file:text-white"></div>
<div><label class="block text-[10px] uppercase tracking-wider font-black text-slate-400 mb-2">Konfirmasi</label><input type="text" name="confirm_phrase" autocomplete="off" required placeholder="Ketik: RESTORE ARSIP" class="w-full rounded-xl border border-slate-700 bg-slate-950 px-4 py-3 text-sm font-black tracking-wider text-white outline-none focus:border-red-500"><p class="mt-2 text-[10px] text-slate-500">Ketik persis <b class="text-slate-300">RESTORE ARSIP</b>.</p></div>
<button class="w-full rounded-xl bg-red-700 hover:bg-red-600 px-5 py-4 text-sm font-black uppercase tracking-wider text-white">Pulihkan Arsip ke Sistem</button>
</form>
</div>

<div class="rounded-2xl border border-slate-800 bg-slate-900/60 p-5 text-xs text-slate-400 leading-relaxed"><b class="text-white">Format yang didukung:</b> Full Archive ZIP V1 (disarankan) dan JSON legacy. JSON legacy hanya memulihkan database yang tabelnya sudah ada dan tidak membawa media.</div>
</div>
</main>
<script>const b=document.getElementById('mobile-menu-btn'),s=document.getElementById('sidebar-container'),d=document.getElementById('sidebar-backdrop');if(b&&s&&d){b.onclick=()=>{s.classList.remove('-translate-x-full');d.classList.remove('hidden')};d.onclick=()=>{s.classList.add('-translate-x-full');d.classList.add('hidden')}};</script>
</body></html>
