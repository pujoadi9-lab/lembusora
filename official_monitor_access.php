<?php
// MASSKENSHI OFFICIAL MONITOR ACCESS V1
// PIN kontingen existing + maksimal 2 perangkat aktif per PIN.
// "Aktif" = heartbeat/request dalam 30 menit terakhir.
// TIDAK mengubah jadwal, skor, drawing, hasil pertandingan, atau data kontingen.

if (!isset($pdo) || !($pdo instanceof PDO)) {
    http_response_code(500);
    exit('Database belum siap.');
}

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

const MK_OFFICIAL_MAX_DEVICES = 2;
const MK_OFFICIAL_ACTIVE_MINUTES = 30;
const MK_OFFICIAL_DEVICE_COOKIE = 'mk_official_device';

function mkOfficialAccessIsHttps(): bool {
    if (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') return true;
    if (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string)$_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https') return true;
    return false;
}

function mkOfficialAccessCookieOptions(int $expires): array {
    return [
        'expires' => $expires,
        'path' => '/',
        'secure' => mkOfficialAccessIsHttps(),
        'httponly' => true,
        'samesite' => 'Lax',
    ];
}

function mkOfficialAccessClearSession(): void {
    unset(
        $_SESSION['mk_official_monitor_auth'],
        $_SESSION['mk_official_monitor_kontingen_id'],
        $_SESSION['mk_official_monitor_kontingen_nama'],
        $_SESSION['mk_official_monitor_device_hash'],
        $_SESSION['mk_official_monitor_login_at']
    );
}

function mkOfficialAccessJsonDenied(string $message = 'Akses PIN kontingen diperlukan.'): never {
    http_response_code(401);
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    echo json_encode([
        'status' => 'error',
        'code' => 'OFFICIAL_PIN_REQUIRED',
        'message' => $message,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function mkOfficialAccessRenderLogin(string $error = ''): never {
    $csrf = (string)($_SESSION['mk_official_monitor_csrf'] ?? '');
    if ($csrf === '') {
        $csrf = bin2hex(random_bytes(24));
        $_SESSION['mk_official_monitor_csrf'] = $csrf;
    }

    $action = htmlspecialchars((string)($_SERVER['REQUEST_URI'] ?? 'urutanmain_official.php'), ENT_QUOTES, 'UTF-8');
    $errorHtml = $error !== ''
        ? '<div class="error">'.htmlspecialchars($error, ENT_QUOTES, 'UTF-8').'</div>'
        : '';

    header('Content-Type: text/html; charset=UTF-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    echo '<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Akses Manager Official - MASS KENSHI</title>
<style>
*{box-sizing:border-box}body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:20px;background:#0f172a;color:#e2e8f0;font-family:Inter,Arial,sans-serif}
.card{width:min(430px,100%);background:#1e293b;border:1px solid #334155;border-radius:22px;padding:28px;box-shadow:0 24px 60px rgba(0,0,0,.45)}
.logo{width:58px;height:58px;border-radius:18px;margin:0 auto 18px;display:grid;place-items:center;background:#991b1b;color:#fff;font-size:25px;font-weight:900}
h1{font-size:20px;text-align:center;margin:0;color:#fff;letter-spacing:.04em}p{font-size:12px;line-height:1.65;text-align:center;color:#94a3b8}
.badge{display:block;width:max-content;max-width:100%;margin:12px auto 20px;padding:7px 11px;border:1px solid rgba(52,211,153,.35);border-radius:999px;background:rgba(16,185,129,.10);color:#a7f3d0;font-size:10px;font-weight:900;text-transform:uppercase;letter-spacing:.08em}
label{display:block;text-align:center;font-size:10px;font-weight:900;color:#94a3b8;text-transform:uppercase;letter-spacing:.12em;margin-bottom:8px}
input{width:100%;padding:16px;border-radius:13px;border:1px solid #475569;background:#0f172a;color:#fbbf24;text-align:center;font-size:22px;font-weight:900;letter-spacing:.18em;outline:none;text-transform:uppercase}
input:focus{border-color:#60a5fa;box-shadow:0 0 0 3px rgba(59,130,246,.13)}
button{width:100%;margin-top:14px;padding:15px;border:0;border-radius:13px;background:#2563eb;color:white;font-weight:900;cursor:pointer;text-transform:uppercase;letter-spacing:.06em}
button:hover{background:#1d4ed8}.error{margin:0 0 15px;padding:11px;border-radius:11px;border:1px solid rgba(248,113,113,.45);background:rgba(127,29,29,.35);color:#fecaca;font-size:12px;font-weight:700;line-height:1.45}
.note{margin-top:17px;padding-top:15px;border-top:1px solid #334155;font-size:10px;color:#64748b;text-align:center;line-height:1.5}
</style>
</head>
<body><main class="card">
<div class="logo">K</div>
<h1>AKSES MANAGER OFFICIAL</h1>
<p>Masukkan PIN akses kontingen yang sudah terdaftar di MassKenshi.</p>
<span class="badge">Maksimal 2 perangkat aktif / PIN</span>'
.$errorHtml.
'<form method="post" action="'.$action.'" autocomplete="off">
<input type="hidden" name="mk_official_action" value="login">
<input type="hidden" name="mk_official_csrf" value="'.htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8').'">
<label>PIN Kontingen</label>
<input type="password" name="pin_akses" required autofocus maxlength="40" placeholder="PIN AKSES">
<button type="submit">Masuk ke Jadwal Official</button>
</form>
<div class="note">Satu browser/perangkat dihitung satu akses. Perangkat yang tidak aktif selama 30 menit otomatis membebaskan slot.</div>
</main></body></html>';
    exit;
}

function mkOfficialAccessDeviceHashFromCookie(): string {
    $raw = trim((string)($_COOKIE[MK_OFFICIAL_DEVICE_COOKIE] ?? ''));
    if ($raw === '' || !preg_match('/^[a-f0-9]{64}$/i', $raw)) return '';
    return hash('sha256', strtolower($raw));
}

function mkOfficialAccessIssueDeviceCookie(): array {
    $raw = bin2hex(random_bytes(32));
    $hash = hash('sha256', $raw);
    setcookie(MK_OFFICIAL_DEVICE_COOKIE, $raw, mkOfficialAccessCookieOptions(time() + 60 * 60 * 24 * 90));
    $_COOKIE[MK_OFFICIAL_DEVICE_COOKIE] = $raw;
    return [$raw, $hash];
}

function mkOfficialAccessRevokeCurrent(PDO $pdo): void {
    $kid = (int)($_SESSION['mk_official_monitor_kontingen_id'] ?? 0);
    $hash = (string)($_SESSION['mk_official_monitor_device_hash'] ?? '');
    if ($kid > 0 && $hash !== '') {
        try {
            $st = $pdo->prepare("UPDATE official_monitor_device
                                 SET revoked_at=NOW(), last_seen_at=NOW()
                                 WHERE kontingen_id=? AND device_hash=?");
            $st->execute([$kid, $hash]);
        } catch (Throwable $e) {}
    }
}

function mkOfficialAccessActiveCount(PDO $pdo, int $kontingenId): int {
    $st = $pdo->prepare("
        SELECT COUNT(*)
        FROM official_monitor_device
        WHERE kontingen_id=?
          AND revoked_at IS NULL
          AND last_seen_at >= DATE_SUB(NOW(), INTERVAL " . MK_OFFICIAL_ACTIVE_MINUTES . " MINUTE)
    ");
    $st->execute([$kontingenId]);
    return (int)$st->fetchColumn();
}

function mkOfficialAccessValidateSession(PDO $pdo): bool {
    if (empty($_SESSION['mk_official_monitor_auth'])) return false;

    $kid = (int)($_SESSION['mk_official_monitor_kontingen_id'] ?? 0);
    $sessionHash = (string)($_SESSION['mk_official_monitor_device_hash'] ?? '');
    $cookieHash = mkOfficialAccessDeviceHashFromCookie();

    if ($kid <= 0 || $sessionHash === '' || $cookieHash === '' || !hash_equals($sessionHash, $cookieHash)) {
        mkOfficialAccessClearSession();
        return false;
    }

    try {
        $st = $pdo->prepare("
            SELECT d.id,k.nama_kontingen
            FROM official_monitor_device d
            INNER JOIN kontingen k ON k.id=d.kontingen_id
            WHERE d.kontingen_id=?
              AND d.device_hash=?
              AND d.revoked_at IS NULL
              AND d.last_seen_at >= DATE_SUB(NOW(), INTERVAL " . MK_OFFICIAL_ACTIVE_MINUTES . " MINUTE)
            LIMIT 1
        ");
        $st->execute([$kid, $sessionHash]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            mkOfficialAccessClearSession();
            return false;
        }

        $pdo->prepare("UPDATE official_monitor_device SET last_seen_at=NOW() WHERE id=?")
            ->execute([(int)$row['id']]);

        $_SESSION['mk_official_monitor_kontingen_nama'] = (string)$row['nama_kontingen'];
        return true;
    } catch (Throwable $e) {
        mkOfficialAccessClearSession();
        return false;
    }
}

// Logout hanya melepas akses monitor ini; session admin/fitur lain tidak dihancurkan.
if (isset($_GET['official_logout']) && $_GET['official_logout'] === '1') {
    mkOfficialAccessRevokeCurrent($pdo);
    mkOfficialAccessClearSession();
    setcookie(MK_OFFICIAL_DEVICE_COOKIE, '', mkOfficialAccessCookieOptions(time() - 3600));

    $target = strtok((string)($_SERVER['REQUEST_URI'] ?? 'urutanmain_official.php'), '?');
    header('Location: ' . ($target ?: 'urutanmain_official.php'));
    exit;
}

// Login PIN.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST'
    && (string)($_POST['mk_official_action'] ?? '') === 'login') {

    $csrf = (string)($_POST['mk_official_csrf'] ?? '');
    $csrfSession = (string)($_SESSION['mk_official_monitor_csrf'] ?? '');
    if ($csrf === '' || $csrfSession === '' || !hash_equals($csrfSession, $csrf)) {
        mkOfficialAccessRenderLogin('Token keamanan kedaluwarsa. Muat ulang halaman lalu coba lagi.');
    }

    $failCount = (int)($_SESSION['mk_official_pin_fail_count'] ?? 0);
    $failAt = (int)($_SESSION['mk_official_pin_fail_at'] ?? 0);
    if ($failCount >= 5 && $failAt > 0 && (time() - $failAt) < 60) {
        mkOfficialAccessRenderLogin('Terlalu banyak percobaan PIN. Coba lagi setelah 1 menit.');
    }

    $pin = strtoupper(trim((string)($_POST['pin_akses'] ?? '')));
    if ($pin === '' || strlen($pin) > 40) {
        mkOfficialAccessRenderLogin('PIN kontingen wajib diisi.');
    }

    try {
        $st = $pdo->prepare("
            SELECT id,nama_kontingen,pin_akses
            FROM kontingen
            WHERE UPPER(TRIM(COALESCE(pin_akses,'')))=?
            LIMIT 1
        ");
        $st->execute([$pin]);
        $kontingen = $st->fetch(PDO::FETCH_ASSOC);

        if (!$kontingen || !hash_equals(strtoupper(trim((string)$kontingen['pin_akses'])), $pin)) {
            $_SESSION['mk_official_pin_fail_count'] = $failCount + 1;
            $_SESSION['mk_official_pin_fail_at'] = time();
            mkOfficialAccessRenderLogin('PIN kontingen tidak ditemukan atau tidak sesuai.');
        }

        $kid = (int)$kontingen['id'];
        $deviceHash = mkOfficialAccessDeviceHashFromCookie();
        if ($deviceHash === '') {
            [, $deviceHash] = mkOfficialAccessIssueDeviceCookie();
        }

        $pdo->beginTransaction();
        try {
            // Lock per kontingen mencegah dua perangkat ke-3 masuk bersamaan.
            $lock = $pdo->prepare("SELECT id FROM kontingen WHERE id=? FOR UPDATE");
            $lock->execute([$kid]);
            if (!$lock->fetchColumn()) throw new RuntimeException('Kontingen tidak ditemukan.');

            $same = $pdo->prepare("
                SELECT id FROM official_monitor_device
                WHERE kontingen_id=? AND device_hash=?
                LIMIT 1
            ");
            $same->execute([$kid, $deviceHash]);
            $sameId = (int)($same->fetchColumn() ?: 0);

            if ($sameId > 0) {
                $pdo->prepare("
                    UPDATE official_monitor_device
                    SET revoked_at=NULL,last_seen_at=NOW(),user_agent=?
                    WHERE id=?
                ")->execute([
                    substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
                    $sameId
                ]);
            } else {
                $activeCount = mkOfficialAccessActiveCount($pdo, $kid);
                if ($activeCount >= MK_OFFICIAL_MAX_DEVICES) {
                    throw new OverflowException(
                        'PIN ini sudah digunakan pada 2 perangkat aktif. Logout dari salah satu perangkat, atau tunggu maksimal 30 menit setelah perangkat tersebut tidak aktif.'
                    );
                }

                $ins = $pdo->prepare("
                    INSERT INTO official_monitor_device
                        (kontingen_id,device_hash,user_agent,first_seen_at,last_seen_at,revoked_at)
                    VALUES (?,?,?,NOW(),NOW(),NULL)
                ");
                $ins->execute([
                    $kid,
                    $deviceHash,
                    substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255)
                ]);
            }

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }

        $_SESSION['mk_official_monitor_auth'] = true;
        $_SESSION['mk_official_monitor_kontingen_id'] = $kid;
        $_SESSION['mk_official_monitor_kontingen_nama'] = (string)$kontingen['nama_kontingen'];
        $_SESSION['mk_official_monitor_device_hash'] = $deviceHash;
        $_SESSION['mk_official_monitor_login_at'] = time();
        unset($_SESSION['mk_official_pin_fail_count'], $_SESSION['mk_official_pin_fail_at']);
        $_SESSION['mk_official_monitor_csrf'] = bin2hex(random_bytes(24));

        // PRG: hindari submit ulang PIN saat refresh.
        $uri = (string)($_SERVER['REQUEST_URI'] ?? 'urutanmain_official.php');
        header('Location: ' . $uri);
        exit;

    } catch (OverflowException $e) {
        mkOfficialAccessRenderLogin($e->getMessage());
    } catch (Throwable $e) {
        error_log('[OFFICIAL MONITOR ACCESS] ' . $e->getMessage());
        mkOfficialAccessRenderLogin(
            'Akses belum dapat diproses. Pastikan tabel perangkat sudah dibuat dari file SQL instalasi.'
        );
    }
}

$mkOfficialMode = defined('MK_OFFICIAL_ACCESS_MODE')
    ? strtolower((string)MK_OFFICIAL_ACCESS_MODE)
    : 'html';

if (!mkOfficialAccessValidateSession($pdo)) {
    if ($mkOfficialMode === 'json') {
        mkOfficialAccessJsonDenied();
    }
    mkOfficialAccessRenderLogin();
}

// Metadata ringan untuk tampilan halaman.
$mk_official_monitor_kontingen_id = (int)($_SESSION['mk_official_monitor_kontingen_id'] ?? 0);
$mk_official_monitor_kontingen_nama = (string)($_SESSION['mk_official_monitor_kontingen_nama'] ?? '');
$mk_official_monitor_active_devices = 0;
try {
    $mk_official_monitor_active_devices = mkOfficialAccessActiveCount($pdo, $mk_official_monitor_kontingen_id);
} catch (Throwable $e) {}

// Heartbeat tidak memuat halaman penuh.
if (($_GET['action'] ?? '') === 'official_device_heartbeat') {
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    echo json_encode([
        'status' => 'success',
        'kontingen_id' => $mk_official_monitor_kontingen_id,
        'active_devices' => $mk_official_monitor_active_devices,
        'max_devices' => MK_OFFICIAL_MAX_DEVICES,
        'server_time' => time(),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
