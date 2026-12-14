<?php
/**
 * MassKenshi Dashboard Wasit V14
 * LIVE POSITION SYNC FROM PANEL WASIT
 *
 * Installer patch aman:
 * - membuat backup dashboard_wasit.php
 * - hanya menambahkan sinkronisasi posisi aktif dari wasit_panel_assignment
 * - tidak mengubah scoring/database
 */

ini_set('display_errors','1');
error_reporting(E_ALL);

$file = __DIR__ . '/dashboard_wasit.php';

function v14out(string $s): void {
    echo htmlspecialchars($s, ENT_QUOTES, 'UTF-8') . "<br>\n";
}
function v14fail(string $s): void {
    v14out("GAGAL: ".$s);
    exit;
}

if (!is_file($file)) {
    v14fail('dashboard_wasit.php tidak ditemukan di folder ini.');
}

$src = file_get_contents($file);
if ($src === false) {
    v14fail('dashboard_wasit.php tidak dapat dibaca.');
}

$marker = '// MASSKENSHI V14 LIVE POSITION SYNC FROM PANEL';
if (strpos($src, $marker) !== false) {
    v14out('SKIP: Patch V14 sudah terpasang.');
    exit;
}

$anchor = <<<'ANCHOR'
// Semua request setelah titik ini hanya membaca identitas sesi yang sudah disalin ke $wasit_aktif.
// Lepaskan session lock sedini mungkin agar 5 dashboard juri tidak saling menunggu.
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}
ANCHOR;

if (strpos($src, $anchor) === false) {
    v14fail('Anchor sinkronisasi tidak ditemukan. Versi dashboard berbeda.');
}

$patch = <<<'PATCH'
// MASSKENSHI V14 LIVE POSITION SYNC FROM PANEL
// Posisi Juri authoritative SELALU dibaca ulang dari wasit_panel_assignment.
// Jangan percaya posisi_juri lama yang tersimpan saat login.
try {
    $v14CourtId = max(1, (int)($wasit_aktif['court_id'] ?? 1));
    $v14WasitId = max(0, (int)($wasit_aktif['wasit_id'] ?? 0));

    if ($v14WasitId > 0) {
        $v14Assignment = mwPanelGetAssignmentForWasit(
            $pdo,
            $v14CourtId,
            $v14WasitId,
            true
        );

        if (!empty($v14Assignment['active'])) {
            $v14Posisi = max(1, (int)($v14Assignment['posisi_juri'] ?? 0));

            $wasit_aktif['posisi_juri'] = $v14Posisi;
            $wasit_aktif['posisi_wasit'] = 'JURI '.$v14Posisi;

            // Selama session masih terbuka, sinkronkan juga session agar request berikutnya konsisten.
            if (session_status() === PHP_SESSION_ACTIVE) {
                $_SESSION['wasit_auth']['posisi_juri'] = $v14Posisi;
                $_SESSION['wasit_auth']['posisi_wasit'] = 'JURI '.$v14Posisi;
            }
        } else {
            // Bila tidak lagi memegang slot aktif, jangan mempertahankan posisi lama.
            $wasit_aktif['posisi_juri'] = 0;
            $wasit_aktif['posisi_wasit'] = 'MENUNGGU PENUGASAN';

            if (session_status() === PHP_SESSION_ACTIVE) {
                $_SESSION['wasit_auth']['posisi_juri'] = 0;
                $_SESSION['wasit_auth']['posisi_wasit'] = 'MENUNGGU PENUGASAN';
            }
        }
    }
} catch (Throwable $e) {
    // Fail-safe: dashboard tetap berjalan memakai session lama bila tabel panel bermasalah.
}

// Semua request setelah titik ini hanya membaca identitas sesi yang sudah disalin ke $wasit_aktif.
// Lepaskan session lock sedini mungkin agar 5 dashboard juri tidak saling menunggu.
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}
PATCH;

$src = str_replace($anchor, $patch, $src, $count);
if ($count !== 1) {
    v14fail('Patch tidak dapat diterapkan secara unik.');
}

$backup = $file . '.bak_V14_' . date('Ymd_His');
if (!copy($file, $backup)) {
    v14fail('Gagal membuat backup dashboard.');
}

if (file_put_contents($file, $src, LOCK_EX) === false) {
    v14fail('Gagal menulis dashboard_wasit.php.');
}

v14out('SELESAI: Dashboard Wasit V14 berhasil dipasang.');
v14out('Backup: '.basename($backup));
v14out('Setelah ini logout-login Wasit/Juri sekali lalu Ctrl+F5.');
?>
