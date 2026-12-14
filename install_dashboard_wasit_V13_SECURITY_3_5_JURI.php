<?php
/**
 * MassKenshi PATCH V13 - Dashboard Wasit Security + 3/5 Juri
 * Jalankan sekali dari folder aplikasi yang sama dengan dashboard_wasit.php dan wasit_auth.php.
 * Membuat backup otomatis sebelum menulis.
 */
ini_set('display_errors','1');
error_reporting(E_ALL);

$base = __DIR__;
$dashboard = $base . '/dashboard_wasit.php';
$auth = $base . '/wasit_auth.php';

function outv13($s){ echo htmlspecialchars($s, ENT_QUOTES, 'UTF-8')."<br>\n"; }
function failv13($s){ outv13("GAGAL: ".$s); exit; }
function replaceOnceV13(&$src, $old, $new, $label){
    if (strpos($src, $new) !== false) {
        outv13("SKIP (sudah terpasang): ".$label);
        return;
    }
    $pos = strpos($src, $old);
    if ($pos === false) failv13("Pola tidak ditemukan: ".$label.". File kemungkinan berbeda versi.");
    $src = substr_replace($src, $new, $pos, strlen($old));
    outv13("OK: ".$label);
}
function backupV13($file){
    $bak = $file . '.bak_V13_' . date('Ymd_His');
    if (!copy($file, $bak)) failv13("Tidak bisa membuat backup: ".$bak);
    outv13("Backup: ".basename($bak));
}

if (!is_file($dashboard)) failv13("dashboard_wasit.php tidak ditemukan.");
if (!is_file($auth)) failv13("wasit_auth.php tidak ditemukan.");

$dash = file_get_contents($dashboard);
$wauth = file_get_contents($auth);
if ($dash === false || $wauth === false) failv13("Gagal membaca file sumber.");

// ================================================================
// A. wasit_auth.php - token CSRF khusus sesi Wasit
// ================================================================
$oldAuth = <<<'OLD'
                            'session_token'=>$session_token,
                            'login_at'=>$login_at,
                            'nama'=>$nama_wasit.' ('.$posText.' Court '.$court_id_number.' - Matras '.$matras.')',
OLD;
$newAuth = <<<'NEW'
                            'session_token'=>$session_token,
                            'csrf_token'=>bin2hex(random_bytes(32)),
                            'login_at'=>$login_at,
                            'nama'=>$nama_wasit.' ('.$posText.' Court '.$court_id_number.' - Matras '.$matras.')',
NEW;
replaceOnceV13($wauth, $oldAuth, $newAuth, 'wasit_auth: CSRF token sesi');

// ================================================================
// B. dashboard_wasit.php - authoritative 3/5 Juri
// ================================================================
$oldHeader = <<<'OLD'
require_once 'config.php';
require_once __DIR__ . '/wasit_panel_lib.php';

// Validasi ketat sesi login wasit
$wasit_aktif = $_SESSION['wasit_auth'] ?? null;
OLD;
$newHeader = <<<'NEW'
require_once 'config.php';
require_once __DIR__ . '/wasit_panel_lib.php';

// MASSKENSHI V13 SECURITY + 3/5 JURI
$jumlah_juri_embu_aktif = 5;
try {
    $stJuriCfg = $pdo->prepare("SELECT setting_value FROM pengaturan_sistem WHERE setting_key='jumlah_juri_embu' LIMIT 1");
    $stJuriCfg->execute();
    $jv = (int)($stJuriCfg->fetchColumn() ?: 5);
    if (in_array($jv, [3,5], true)) $jumlah_juri_embu_aktif = $jv;
} catch (Throwable $e) {
    $jumlah_juri_embu_aktif = 5;
}

// Validasi ketat sesi login wasit
$wasit_aktif = $_SESSION['wasit_auth'] ?? null;
NEW;
replaceOnceV13($dash, $oldHeader, $newHeader, 'dashboard: jumlah juri authoritative');

// ================================================================
// C. dashboard - token CSRF
// ================================================================
$oldLogin = <<<'OLD'
if (!$wasit_aktif || empty($wasit_aktif['is_logged_in'])) {
    header("Location: wasit_auth.php");
    exit;
}
OLD;
$newLogin = <<<'NEW'
if (!$wasit_aktif || empty($wasit_aktif['is_logged_in'])) {
    header("Location: wasit_auth.php");
    exit;
}

// Sesi lama tetap kompatibel: buat token bila belum tersedia.
if (empty($_SESSION['wasit_auth']['csrf_token']) || !is_string($_SESSION['wasit_auth']['csrf_token'])) {
    $_SESSION['wasit_auth']['csrf_token'] = bin2hex(random_bytes(32));
    $wasit_aktif = $_SESSION['wasit_auth'];
}
$wasit_csrf_token = (string)($_SESSION['wasit_auth']['csrf_token'] ?? '');

function mkWasitValidateCsrf(array $data, string $expected): void {
    $provided = trim((string)($_SERVER['HTTP_X_CSRF_WASIT'] ?? ($data['csrf_token'] ?? '')));
    if ($expected === '' || $provided === '' || !hash_equals($expected, $provided)) {
        throw new RuntimeException('Token keamanan perangkat Wasit/Juri tidak valid. Silakan reload dashboard.');
    }
}
NEW;
replaceOnceV13($dash, $oldLogin, $newLogin, 'dashboard: CSRF guard');

// ================================================================
// D. Submit nilai - CSRF + posisi Juri 3/5
// ================================================================
$oldSubmit = <<<'OLD'
        $data = $input_json ?? $_POST;
        $session_court_id = max(1, (int)($wasit_aktif['court_id'] ?? 1));
        $court_id = (int)($data['court_id'] ?? $session_court_id);
        $posisi_juri = (int)($data['posisi_juri'] ?? 0);
        $peserta_id = (int)($data['peserta_id'] ?? 0);
OLD;
$newSubmit = <<<'NEW'
        $data = $input_json ?? $_POST;
        mkWasitValidateCsrf($data, $wasit_csrf_token);

        $session_court_id = max(1, (int)($wasit_aktif['court_id'] ?? 1));
        $court_id = (int)($data['court_id'] ?? $session_court_id);
        $posisi_juri = (int)($data['posisi_juri'] ?? 0);
        $peserta_id = (int)($data['peserta_id'] ?? 0);

        if ($posisi_juri < 1 || $posisi_juri > $jumlah_juri_embu_aktif) {
            throw new RuntimeException('Posisi Juri tidak aktif pada konfigurasi '.$jumlah_juri_embu_aktif.' Juri.');
        }
NEW;
replaceOnceV13($dash, $oldSubmit, $newSubmit, 'dashboard: submit nilai aman');

// ================================================================
// E. Court dari session, bukan query string
// ================================================================
$oldCourt = <<<'OLD'
$court_id_wasit = $_GET['court_id'] ?? $court_id;
$active_peserta_id = 0;
OLD;
$newCourt = <<<'NEW'
// V13: Court perangkat selalu berasal dari sesi login.
$court_id_wasit = (int)$court_id;
$active_peserta_id = 0;
NEW;
replaceOnceV13($dash, $oldCourt, $newCourt, 'dashboard: lock Court dari session');

// ================================================================
// F. Presensi: explicit lock Court
// ================================================================
$oldPresensi = <<<'OLD'
        $reqCourt = max(1, (int)($_GET['court_id'] ?? $court_id_wasit));
        $wasitIdPresensi = max(0, (int)($wasit_aktif['wasit_id'] ?? 0));
OLD;
$newPresensi = <<<'NEW'
        $reqCourt = max(1, (int)($_GET['court_id'] ?? $court_id_wasit));
        if ($reqCourt !== (int)$court_id_wasit) {
            http_response_code(403);
            throw new RuntimeException('Court Presensi tidak sesuai dengan sesi login Wasit/Juri.');
        }
        $wasitIdPresensi = max(0, (int)($wasit_aktif['wasit_id'] ?? 0));
NEW;
replaceOnceV13($dash, $oldPresensi, $newPresensi, 'dashboard: lock Presensi per Court');

// ================================================================
// G. Waza endpoint: explicit lock Court
// ================================================================
$oldWaza = <<<'OLD'
    $reqCourt = max(1, (int)($_GET['court_id'] ?? $court_id_wasit));
    $reqCorner = strtolower(trim((string)($_GET['corner'] ?? 'merah')));
OLD;
$newWaza = <<<'NEW'
    $reqCourt = max(1, (int)($_GET['court_id'] ?? $court_id_wasit));
    if ($reqCourt !== (int)$court_id_wasit) {
        http_response_code(403);
        echo json_encode(['status'=>'error','message'=>'Court Waza tidak sesuai dengan sesi login.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $reqCorner = strtolower(trim((string)($_GET['corner'] ?? 'merah')));
NEW;
replaceOnceV13($dash, $oldWaza, $newWaza, 'dashboard: lock Waza per Court');

// ================================================================
// H. Refresh score guard: max posisi mengikuti 3/5
// ================================================================
$oldRange = <<<'OLD'
        if ($wasitId <= 0 || $reqPosisi < 1 || $reqPosisi > 5) {
            throw new RuntimeException('Identitas/posisi Juri tidak valid.');
        }
OLD;
$newRange = <<<'NEW'
        if ($wasitId <= 0 || $reqPosisi < 1 || $reqPosisi > $jumlah_juri_embu_aktif) {
            throw new RuntimeException('Identitas/posisi Juri tidak valid untuk konfigurasi '.$jumlah_juri_embu_aktif.' Juri.');
        }
NEW;
replaceOnceV13($dash, $oldRange, $newRange, 'dashboard: refresh score 3/5 Juri');

// ================================================================
// I. Inject CSRF client interceptor di <head>
//     Mendukung fetch() dan XMLHttpRequest tanpa perlu tahu JS bagian bawah.
// ================================================================
$oldHead = <<<'OLD'
    <title>Dashboard Wasit - <?= $court_kode ?> (Matras <?= $matras_label ?>)</title>
    <script src="https://cdn.tailwindcss.com"></script>
OLD;
$newHead = <<<'NEW'
    <title>Dashboard Wasit - <?= $court_kode ?> (Matras <?= $matras_label ?>)</title>
    <meta name="mk-wasit-csrf" content="<?= htmlspecialchars($wasit_csrf_token, ENT_QUOTES, 'UTF-8') ?>">
    <script>
    // V13 SECURITY: otomatis kirim token pada POST same-origin, baik fetch maupun XHR.
    (function(){
        const token = <?= json_encode($wasit_csrf_token, JSON_UNESCAPED_SLASHES) ?>;
        const sameOrigin = (u) => {
            try { return new URL(u, window.location.href).origin === window.location.origin; }
            catch(e){ return true; }
        };
        if (window.fetch) {
            const nativeFetch = window.fetch.bind(window);
            window.fetch = function(input, init) {
                init = init || {};
                const method = String(init.method || (input && input.method) || 'GET').toUpperCase();
                const url = typeof input === 'string' ? input : (input && input.url ? input.url : window.location.href);
                if (method === 'POST' && sameOrigin(url)) {
                    const h = new Headers(init.headers || (input && input.headers) || {});
                    h.set('X-CSRF-WASIT', token);
                    init.headers = h;
                }
                return nativeFetch(input, init);
            };
        }
        const xo = XMLHttpRequest.prototype.open;
        const xs = XMLHttpRequest.prototype.send;
        XMLHttpRequest.prototype.open = function(method, url) {
            this.__mkWasitPost = String(method || 'GET').toUpperCase() === 'POST' && sameOrigin(url);
            return xo.apply(this, arguments);
        };
        XMLHttpRequest.prototype.send = function() {
            if (this.__mkWasitPost) {
                try { this.setRequestHeader('X-CSRF-WASIT', token); } catch(e) {}
            }
            return xs.apply(this, arguments);
        };
    })();
    </script>
    <script src="https://cdn.tailwindcss.com"></script>
NEW;
replaceOnceV13($dash, $oldHead, $newHead, 'dashboard: CSRF client interceptor');

// ================================================================
// J. Backup lalu tulis
// ================================================================
backupV13($dashboard);
backupV13($auth);

if (file_put_contents($dashboard, $dash, LOCK_EX) === false) failv13("Gagal menulis dashboard_wasit.php.");
if (file_put_contents($auth, $wauth, LOCK_EX) === false) failv13("Gagal menulis wasit_auth.php.");

outv13("SELESAI: PATCH V13 berhasil dipasang.");
outv13("Silakan hapus file installer ini setelah selesai, lalu logout-login Wasit/Juri dan Ctrl+F5.");
?>
