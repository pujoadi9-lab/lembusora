<?php
// PANEL WASIT V17.7 - pengaturan password login Wasit (Admin saja).
// PANEL WASIT V17.6 - global login display setting moved to header (left of AUDIT).
// PANEL WASIT V17.4 NAME-ONLY DROPDOWN (DISPLAY ONLY).
// Semua Wasit aktif diurutkan berdasarkan nama; label roster/asal/pinjam/assignment tidak ditampilkan.
// Validasi penugasan, keamanan Court, penyimpanan, dan polling tetap dipertahankan.
// PANEL WASIT V17.3 COURT SESSION LOCK + DROPDOWN STABILITY.
// - Koordinator selalu terkunci ke Court dari session; GET/POST court_id tidak dapat memindahkan Court.
// - Session legacy tanpa kw_wasit_ver_court_X tetap valid memakai fingerprint password hash.
// - Jika Koordinator session rusak/tidak lengkap, fail-closed ke halaman login; tidak fallback diam-diam ke mode Admin.
// - Polling tidak boleh menimpa pilihan dropdown Wasit saat operator sedang berinteraksi.
// PANEL WASIT V17.2 DYNAMIC SLOT 3/5 JURI.
 // - Jika setting Embu = 3 Juri, UI hanya menampilkan W1-W3.
 // - Jika setting Embu = 5 Juri, UI menampilkan W1-W5.
 // - Backend, required field, counter, validasi JS, swap, dan penyimpanan mengikuti jumlah Juri aktif.
 // PANEL WASIT V17.1 FIX SIMPAN 3 JURI.
 // - Jika setting Embu = 3 Juri, hanya W1-W3 wajib diisi saat Simpan Penugasan.
 // - W4-W5 boleh kosong dan tidak memblokir submit.
 // - Jika setting Embu = 5 Juri, perilaku tetap W1-W5 wajib lengkap.
 // - Validasi backend, required HTML, tombol Simpan, dan validasi JavaScript sudah disinkronkan.
 // PANEL WASIT V17 EMBU 3/5 + LINTAS COURT.
// - Koordinator dapat memilih jumlah Juri Embu 3 atau 5 secara global.
// - Setting disimpan ke pengaturan_sistem dan disinkronkan ke master_kelas.jumlah_wasit bila kolom tersedia.
// - Dropdown dapat memilih seluruh Wasit aktif lintas Court, bukan hanya roster Court sendiri.
// - Wasit dari Court lain boleh dipinjam jika tidak sedang dipakai pada partai ACTIVE di Court asal.
// - Penugasan aktif ganda lintas Court tetap dilarang.
// PANEL WASIT V16 CLEAN ONE-LINE ACTIONS.
// - Slot terisi nama => badge LOGIN hijau.
// - LOGIN + aksi satu baris.
// - TUKAR POSISI hanya W1.
// PANEL WASIT V15 ACTIONS ALL SLOTS + INLINE LOGIN STATUS.
// - Tukar Posisi tersedia pada semua slot W1-W5 yang terisi.
// - Status login hijau bila session Wasit aktif.
// - Status login sejajar dengan tombol aksi.
// PANEL WASIT V14 MATCH INFO + MOBILE ACTIONS + LOGIN STATUS.
// - Informasi kelas langsung dari session_matras agar selalu muncul setelah PANGGIL KE MATRAS.
// - Tombol aksi diperbesar untuk HP.
// - 'AKTIF SEKARANG' diganti status LOGIN / LOGIN.
// PANEL WASIT V13 SMOOTH SYNC + MATCH CONTEXT.
// - Polling tidak lagi membangun ulang dropdown bila data tidak berubah.
// - Badge tidak berkedip SYNC... setiap polling.
// - Menampilkan kelas/partai aktif yang sedang dinilai oleh panel W1-W5.
// PANEL WASIT V12 LIVE SLOT SYNC: sinkron otomatis W1-W5 antar perangkat tanpa reload penuh.
// PANEL WASIT V11 ACTIVE/PENDING CLARITY: dropdown selalu menampilkan AKTIF SEKARANG; pending ditampilkan terpisah.
// PATCH V9 SWAP POSISI W1-W5: tukar antar-juri aktif langsung sebelum scoring, atau otomatis partai berikutnya setelah scoring berjalan.
// SAFETY V9: RESET PANEL ditolak server-side saat Court masih ACTIVE.
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/wasit_panel_lib.php';

// ENCODING FIX V4: paksa HTML dikirim sebagai UTF-8.
header('Content-Type: text/html; charset=UTF-8');

$adminSession = isset($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true;
$kw = $_SESSION['koordinator_wasit_auth'] ?? null;
$isKw = is_array($kw) && !empty($kw['is_logged_in']);

function panelAccessSetting(PDO $pdo, string $key): string {
    try {
        $st = $pdo->prepare("SELECT setting_value FROM pengaturan_sistem WHERE setting_key=? ORDER BY id DESC LIMIT 1");
        $st->execute([$key]);
        $v = $st->fetchColumn();
        return $v === false ? '' : trim((string)$v);
    } catch (Throwable $e) {
        return '';
    }
}



function panelCredentialVersionSafe(PDO $pdo, string $role, int $courtId = 0): string {
    if ($role === 'abritase') {
        $ver = panelAccessSetting($pdo, 'abritase_wasit_ver');
        if ($ver !== '') return $ver;
        $hash = panelAccessSetting($pdo, 'abritase_wasit_hash');
        return $hash !== '' ? ('HASH-' . substr(hash('sha256', $hash), 0, 24)) : '';
    }

    if ($courtId <= 0) return '';
    $ver = panelAccessSetting($pdo, 'kw_wasit_ver_court_'.$courtId);
    if ($ver !== '') return $ver;
    $hash = panelAccessSetting($pdo, 'kw_wasit_hash_court_'.$courtId);
    return $hash !== '' ? ('HASH-' . substr(hash('sha256', $hash), 0, 24)) : '';
}

function panelWriteSetting(PDO $pdo, string $key, string $value): void {
    $st = $pdo->prepare("SELECT 1 FROM pengaturan_sistem WHERE setting_key=? LIMIT 1");
    $st->execute([$key]);
    if ($st->fetchColumn()) {
        $up = $pdo->prepare("UPDATE pengaturan_sistem SET setting_value=? WHERE setting_key=?");
        $up->execute([$value,$key]);
    } else {
        $ins = $pdo->prepare("INSERT INTO pengaturan_sistem (setting_key,setting_value) VALUES (?,?)");
        $ins->execute([$key,$value]);
    }
}

// V17.7: konfigurasi password login Wasit, terpisah dari password Koordinator/Abritase.
function mkWasitLoginPasswordSettings(PDO $pdo, array $keys): array {
    $marks = implode(',', array_fill(0, count($keys), '?'));
    $st = $pdo->prepare("SELECT setting_key,setting_value FROM pengaturan_sistem WHERE setting_key IN ($marks) ORDER BY id DESC");
    if (!$st || !$st->execute($keys)) throw new RuntimeException('Konfigurasi password tidak dapat dibaca.');
    $out = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $key = (string)$row['setting_key'];
        if (!array_key_exists($key, $out)) $out[$key] = (string)$row['setting_value'];
    }
    return $out;
}
function mkWasitLoginPasswordMode(array $settings): string {
    $mode = $settings['wasit_login_password_mode'] ?? 'default';
    if (!in_array($mode, ['default','global','individual'], true)) throw new RuntimeException('Mode password tidak valid.');
    return $mode;
}
function mkWasitLoginHashValid(string $hash): bool {
    return (password_get_info($hash)['algoName'] ?? 'unknown') === 'bcrypt';
}
function mkWasitLoginNewHash(string $password): string {
    if ($password !== trim($password) || strlen($password) < 8 || strlen($password) > 72 || strpos($password, "\0") !== false) {
        throw new RuntimeException('Password baru harus 8–72 byte, tanpa spasi di awal/akhir atau karakter NUL.');
    }
    return password_hash($password, PASSWORD_BCRYPT);
}
function mkWasitLoginBuildChanges(string $mode, array $existing, array $posted, int $courtCount): array {
    if (!in_array($mode, ['default','global','individual'], true)) throw new RuntimeException('Pilih mode password yang valid.');
    $oldMode = mkWasitLoginPasswordMode($existing);
    $changes = [];
    $keys = $mode === 'global' ? ['wasit_login_password_global_hash'=>'global'] : [];
    if ($mode === 'individual') {
        for ($i=1; $i<=$courtCount; $i++) $keys['wasit_login_password_court_'.$i.'_hash'] = 'court_'.$i;
    }
    foreach ($keys as $key=>$field) {
        $value = $posted[$field] ?? '';
        if (!is_string($value)) throw new RuntimeException('Format password tidak valid.');
        if ($value === '') {
            if ($mode !== $oldMode || !mkWasitLoginHashValid($existing[$key] ?? '')) {
                throw new RuntimeException('Isi password baru untuk '.($field==='global' ? 'seluruh Court' : 'Court '.substr($field,6)).'.');
            }
        } else {
            $changes[$key] = mkWasitLoginNewHash($value);
        }
    }
    $changes['wasit_login_password_mode'] = $mode;
    return $changes;
}

function panelApplyEmbuJudgeCount(PDO $pdo, int $count): int {
    if (!in_array($count,[3,5],true)) {
        throw new RuntimeException('Jumlah Juri Embu hanya boleh 3 atau 5.');
    }

    panelWriteSetting($pdo, 'jumlah_juri_embu', (string)$count);

    // Input Penilaian versi lama membaca master_kelas.jumlah_wasit.
    // Sinkronkan bila kolom sudah tersedia, tanpa melakukan ALTER TABLE saat pertandingan.
    try {
        $col = $pdo->query("SHOW COLUMNS FROM master_kelas LIKE 'jumlah_wasit'")->fetch(PDO::FETCH_ASSOC);
        if ($col) {
            $up = $pdo->prepare("
                UPDATE master_kelas
                SET jumlah_wasit=?
                WHERE LOWER(TRIM(COALESCE(jenis_lomba,'')))='embu'
                   OR LOWER(COALESCE(nama_kategori,'')) LIKE '%embu%'
            ");
            $up->execute([$count]);
            return (int)$up->rowCount();
        }
    } catch (Throwable $e) {
        // Setting global tetap tersimpan; Input V38 membaca setting global langsung.
    }
    return 0;
}

/**
 * Meminjam Wasit dari Court lain secara aman.
 * - Roster asal tidak dihapus: hanya assignment aktif/pending yang dipindahkan.
 * - Bila Wasit sedang ACTIVE pada pertandingan Court asal, pemindahan ditolak.
 * - Pending di Court lain boleh dilepas karena belum aktif.
 * - Assignment aktif di Court lain hanya dilepas bila Court asal benar-benar standby.
 */
function panelBorrowJudgeIntoCourt(PDO $pdo, int $targetCourt, int $wasitId, string $actor): int {
    if ($targetCourt <= 0 || $wasitId <= 0) return 0;

    $st = $pdo->prepare("
        SELECT a.court_id,a.posisi_juri,a.wasit_id,a.pending_wasit_id,
               w.nama AS wasit_nama
        FROM wasit_panel_assignment a
        LEFT JOIN daftar_wasit w ON w.id=?
        WHERE a.court_id<>?
          AND (a.wasit_id=? OR a.pending_wasit_id=?)
        ORDER BY a.court_id,a.posisi_juri
        FOR UPDATE
    ");
    $st->execute([$wasitId,$targetCourt,$wasitId,$wasitId]);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $released = 0;

    foreach ($rows as $r) {
        $sourceCourt = (int)($r['court_id'] ?? 0);
        $pos = (int)($r['posisi_juri'] ?? 0);
        $activeId = (int)($r['wasit_id'] ?? 0);
        $pendingId = (int)($r['pending_wasit_id'] ?? 0);
        $name = trim((string)($r['wasit_nama'] ?? '')) ?: ('Wasit ID '.$wasitId);

        if ($activeId === $wasitId) {
            $ctx = panelLiveMatchContext($pdo, $sourceCourt);
            if ((int)($ctx['peserta_id'] ?? 0) > 0) {
                throw new RuntimeException(
                    $name.' sedang ACTIVE di Court '.$sourceCourt.' JURI '.$pos.
                    '. Selesaikan partai di Court asal atau keluarkan Wasit dari panel asal terlebih dahulu.'
                );
            }

            $up = $pdo->prepare("
                UPDATE wasit_panel_assignment
                SET wasit_id=NULL,
                    assignment_version=assignment_version+1,
                    assigned_at=NOW(),
                    assigned_by=?,
                    pending_wasit_id=CASE WHEN pending_wasit_id=? THEN NULL ELSE pending_wasit_id END,
                    pending_after_peserta_id=CASE WHEN pending_wasit_id=? THEN NULL ELSE pending_after_peserta_id END,
                    pending_requested_at=CASE WHEN pending_wasit_id=? THEN NULL ELSE pending_requested_at END,
                    pending_requested_by=CASE WHEN pending_wasit_id=? THEN NULL ELSE pending_requested_by END
                WHERE court_id=? AND posisi_juri=?
            ");
            $up->execute([$actor,$wasitId,$wasitId,$wasitId,$wasitId,$sourceCourt,$pos]);

            mwPanelInsertHistory($pdo, [
                'court_id'=>$sourceCourt,
                'posisi_juri'=>$pos,
                'old_wasit_id'=>$wasitId,
                'old_wasit_nama'=>$name,
                'new_wasit_id'=>0,
                'new_wasit_nama'=>'',
                'action'=>'BORROW_OUT',
                'reason'=>'Wasit dipinjam ke Court '.$targetCourt.' saat Court asal standby.',
                'peserta_id'=>0,
                'changed_by'=>$actor,
            ]);
            $released++;
            continue;
        }

        if ($pendingId === $wasitId) {
            $up = $pdo->prepare("
                UPDATE wasit_panel_assignment
                SET pending_wasit_id=NULL,
                    pending_after_peserta_id=NULL,
                    pending_requested_at=NULL,
                    pending_requested_by=NULL
                WHERE court_id=? AND posisi_juri=?
            ");
            $up->execute([$sourceCourt,$pos]);

            mwPanelInsertHistory($pdo, [
                'court_id'=>$sourceCourt,
                'posisi_juri'=>$pos,
                'old_wasit_id'=>$wasitId,
                'old_wasit_nama'=>$name,
                'new_wasit_id'=>0,
                'new_wasit_nama'=>'',
                'action'=>'BORROW_CANCEL_PENDING',
                'reason'=>'Pending dibatalkan karena Wasit dipinjam ke Court '.$targetCourt.'.',
                'peserta_id'=>0,
                'changed_by'=>$actor,
            ]);
            $released++;
        }
    }

    return $released;
}

// V17.3 / V87: password rotation tetap membatalkan session,
// tetapi instalasi legacy tanpa *_ver tidak boleh langsung dianggap expired.
if ($isKw) {
    $kwRoleCheck = strtolower(trim((string)($kw['role'] ?? 'koordinator')));
    $kwCourtCheck = $kwRoleCheck === 'abritase' ? 0 : max(1, (int)($kw['court_id'] ?? 0));
    $sessionVersion = trim((string)($kw['credential_version'] ?? ''));
    $expectedVersion = panelCredentialVersionSafe($pdo, $kwRoleCheck, $kwCourtCheck);

    $invalidKwSession =
        $expectedVersion === '' ||
        $sessionVersion === '' ||
        !hash_equals($expectedVersion, $sessionVersion) ||
        ($kwRoleCheck === 'koordinator' && $kwCourtCheck <= 0);

    if ($invalidKwSession) {
        unset(
            $_SESSION['koordinator_wasit_auth'],
            $_SESSION['koordinator_wasit_context_lock'],
            $_SESSION['audit_access_mode']
        );
        $kw = null;
        $isKw = false;

        // FAIL-CLOSED:
        // jangan diam-diam jatuh ke mode Admin karena itu dapat membuka Court lain.
        header('Location: koordinator_wasit_auth.php?session=expired');
        exit;
    }
}

if (!$adminSession && !$isKw) {
    header('Location: koordinator_wasit_auth.php');
    exit;
}

if (!mwPanelTablesReady($pdo)) {
    http_response_code(503);
    die('<div style="font-family:sans-serif;background:#0f172a;color:#fff;padding:30px"><h2>Panel Wasit belum diinstal</h2><p>Jalankan <b>INSTALL_PANEL_WASIT.sql</b> satu kali melalui phpMyAdmin, lalu buka halaman ini kembali.</p></div>');
}

try {
    $jumlahCourt = max(1, (int)($pdo->query("SELECT jumlah_court FROM config_jadwal WHERE id=1 LIMIT 1")->fetchColumn() ?: 2));
} catch (Throwable $e) {
    $jumlahCourt = 2;
}

/*
 * PANEL WASIT MOBILE SIMPLE V1.1
 * Jika session Koordinator/Abritase ada, session tersebut SELALU menjadi konteks Panel,
 * walaupun browser juga masih memiliki session Admin. Untuk kembali ke mode Admin,
 * logout dari Koordinator/Abritase terlebih dahulu.
 */
$useKwContext = $isKw;
$isAdmin = !$useKwContext && $adminSession;
$role = $useKwContext ? strtolower((string)($kw['role'] ?? 'koordinator')) : 'admin';
$isAbritase = $useKwContext && $role === 'abritase';
$canManagePanel = $isAdmin || ($useKwContext && $role === 'koordinator');
$allCourts = $isAdmin || $isAbritase;

$lockedCourt = 0;
if ($useKwContext && $role === 'koordinator') {
    $sessionCourt = (int)($kw['court_id'] ?? 0);
    if ($sessionCourt < 1 || $sessionCourt > $jumlahCourt) {
        unset(
            $_SESSION['koordinator_wasit_auth'],
            $_SESSION['koordinator_wasit_context_lock'],
            $_SESSION['audit_access_mode']
        );
        header('Location: koordinator_wasit_auth.php?session=invalid_court');
        exit;
    }
    $lockedCourt = $sessionCourt;

    // Hard lock tambahan untuk mendeteksi session/context yang tertukar.
    $_SESSION['koordinator_wasit_context_lock'] = 'COURT-'.$lockedCourt;
}

// Untuk Koordinator, court SELALU berasal dari session.
// Query-string dan hidden POST court_id tidak pernah dipercaya.
$courtId = $lockedCourt > 0
    ? $lockedCourt
    : max(1, min($jumlahCourt, (int)($_GET['court_id'] ?? $_POST['court_id'] ?? 1)));

if (empty($_SESSION['panel_wasit_csrf'])) {
    $_SESSION['panel_wasit_csrf'] = bin2hex(random_bytes(32));
}
$csrf = (string)$_SESSION['panel_wasit_csrf'];
$message = '';
$error = '';

// V17.5: default tampil; hanya pengaturan presentasi login.
$showWasitOrigin = panelAccessSetting($pdo, 'wasit_auth_show_origin_court') !== '0';
$loginPasswordKeys = ['wasit_login_password_mode','wasit_login_password_global_hash'];
for ($i=1; $i<=$jumlahCourt; $i++) $loginPasswordKeys[] = 'wasit_login_password_court_'.$i.'_hash';
$loginPasswordSettings = [];
$loginPasswordMode = 'default';
$loginPasswordConfigReady = false;
if ($isAdmin) {
    try {
        $loginPasswordSettings = mkWasitLoginPasswordSettings($pdo, $loginPasswordKeys);
        $loginPasswordMode = mkWasitLoginPasswordMode($loginPasswordSettings);
        $loginPasswordConfigReady = true;
    } catch (Throwable $e) { /* Tidak izinkan perubahan jika konfigurasi tidak dapat dibaca. */ }
}

$embuJudgeCount = 5;
$embuJudgeMixed = false;
try {
    $cfg = (int)panelAccessSetting($pdo, 'jumlah_juri_embu');
    if (in_array($cfg,[3,5],true)) {
        $embuJudgeCount = $cfg;
    } else {
        // Fallback instalasi lama: baca nilai yang sudah tersimpan pada master_kelas.
        $vals = [];
        try {
            $col = $pdo->query("SHOW COLUMNS FROM master_kelas LIKE 'jumlah_wasit'")->fetch(PDO::FETCH_ASSOC);
            if ($col) {
                $stCfgOld = $pdo->query("
                    SELECT DISTINCT jumlah_wasit
                    FROM master_kelas
                    WHERE (LOWER(TRIM(COALESCE(jenis_lomba,'')))='embu'
                           OR LOWER(COALESCE(nama_kategori,'')) LIKE '%embu%')
                      AND jumlah_wasit IN (3,5)
                    ORDER BY jumlah_wasit
                ");
                $vals = array_map('intval', $stCfgOld->fetchAll(PDO::FETCH_COLUMN) ?: []);
            }
        } catch (Throwable $e) {}
        $vals = array_values(array_unique(array_filter($vals, fn($v)=>in_array((int)$v,[3,5],true))));
        if (count($vals) === 1) $embuJudgeCount = (int)$vals[0];
        if (count($vals) > 1) $embuJudgeMixed = true;
    }
} catch (Throwable $e) {
    $embuJudgeCount = 5;
}

// V12 LIVE SLOT SYNC - endpoint read-only untuk menyamakan tampilan Panel Wasit antar perangkat.
if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['action'] ?? '') === 'panel_slot_snapshot') {
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');

    try {
        $snapCourt = $lockedCourt ?: max(1, min($jumlahCourt, (int)($_GET['court_id'] ?? $courtId)));
        $stSnap = $pdo->prepare("
            SELECT a.posisi_juri,a.wasit_id,a.pending_wasit_id,
                   w.nama AS wasit_nama,p.nama AS pending_nama,
                   a.assignment_version,a.assigned_at
            FROM wasit_panel_assignment a
            LEFT JOIN daftar_wasit w ON w.id=a.wasit_id
            LEFT JOIN daftar_wasit p ON p.id=a.pending_wasit_id
            WHERE a.court_id=?
            ORDER BY a.posisi_juri ASC
        ");
        $stSnap->execute([$snapCourt]);

        $rows = [];
        foreach ($stSnap->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $posSnap = max(1, min(5, (int)($r['posisi_juri'] ?? 0)));
            $rows[$posSnap] = [
                'posisi'=>$posSnap,
                'wasit_id'=>(int)($r['wasit_id'] ?? 0),
                'nama'=>trim((string)($r['wasit_nama'] ?? '')),
                'pending_wasit_id'=>(int)($r['pending_wasit_id'] ?? 0),
                'pending_nama'=>trim((string)($r['pending_nama'] ?? '')),
                'assignment_version'=>(int)($r['assignment_version'] ?? 0),
                'assigned_at'=>(string)($r['assigned_at'] ?? ''),
            ];
        }
        $panel = [];
        for ($i=1; $i<=5; $i++) {
            $panel[] = $rows[$i] ?? [
                'posisi'=>$i,'wasit_id'=>0,'nama'=>'',
                'pending_wasit_id'=>0,'pending_nama'=>'',
                'assignment_version'=>0,'assigned_at'=>''
            ];
        }

        // V14: baca konteks kelas langsung dari session_matras agar informasi
        // penugasan tetap muncul segera setelah PANGGIL KE MATRAS.
        $matchContext = [];
        $matchState = '';
        try {
            $stMatch = $pdo->prepare("SELECT * FROM session_matras WHERE court_id=? LIMIT 1");
            $stMatch->execute([$snapCourt]);
            $matchContext = $stMatch->fetch(PDO::FETCH_ASSOC) ?: [];

            $matchPesertaId = (int)($matchContext['peserta_id'] ?? 0);
            if ($matchPesertaId > 0) {
                $stState = $pdo->prepare("SELECT status FROM panitera_assignment_state WHERE court_id=? AND rundown_id=? LIMIT 1");
                $stState->execute([$snapCourt, $matchPesertaId]);
                $matchState = strtolower(trim((string)$stState->fetchColumn()));
            }
        } catch (Throwable $e) {
            $matchContext = [];
            $matchPesertaId = 0;
            $matchState = '';
        }

        echo json_encode([
            'status'=>'success',
            'court_id'=>$snapCourt,
            'panel'=>$panel,
            'jumlah_juri_embu'=>$embuJudgeCount,
            'match_context'=>[
                'active'=>$matchPesertaId > 0 && $matchState === 'active',
                'has_session'=>$matchPesertaId > 0,
                'peserta_id'=>$matchPesertaId,
                'kategori'=>trim((string)($matchContext['kategori'] ?? '')),
                'nama'=>trim((string)($matchContext['nama'] ?? '')),
                'kontingen'=>trim((string)($matchContext['kontingen'] ?? '')),
                'session_type'=>trim((string)($matchContext['session_type'] ?? '')),
                'state'=>$matchState,
            ],
            'server_time'=>date('Y-m-d H:i:s'),
        ], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(['status'=>'error','message'=>'Gagal membaca snapshot Panel Wasit.'], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

function panelActorLabel(bool $isAdmin, ?array $kw = null): string {
    if ($isAdmin) return 'ADMIN';
    $role = strtolower((string)($kw['role'] ?? 'koordinator'));
    if ($role === 'abritase') return 'ABRITASE';
    return 'KOORDINATOR WASIT';
}

function panelAutoReason(string $mode, int $oldId, int $newId): string {
    if ($oldId <= 0) return 'Penugasan awal panel oleh Koordinator/Admin.';
    if ($oldId === $newId) return 'Penugasan panel tidak berubah.';
    return $mode === 'now'
        ? 'Pergantian darurat oleh Koordinator/Admin.'
        : 'Pergantian dijadwalkan mulai partai berikutnya.';
}

function ensurePanelSlots(PDO $pdo, int $courtId): void {
    $st = $pdo->prepare("INSERT IGNORE INTO wasit_panel_assignment (court_id,posisi_juri,assignment_version) VALUES (?, ?, 1)");
    for ($i = 1; $i <= 5; $i++) $st->execute([$courtId, $i]);
}

// --------------------------------------------------------------------------
// SINKRON PANEL WASIT REALTIME V3
// session_matras.peserta_id bisa masih menyimpan partai terakhir walau sudah selesai.
// Untuk keputusan penugasan, status DONE/SKIPPED pada panitera_assignment_state
// berarti Court sudah standby.
// --------------------------------------------------------------------------
function panelLiveMatchContext(PDO $pdo, int $courtId): array {
    $cur = mwPanelCurrentSession($pdo, $courtId);
    $pesertaId = (int)($cur['peserta_id'] ?? 0);

    if ($pesertaId > 0) {
        try {
            $st = $pdo->prepare("SELECT status FROM panitera_assignment_state WHERE court_id=? AND rundown_id=? LIMIT 1");
            $st->execute([$courtId, $pesertaId]);
            $status = strtolower(trim((string)$st->fetchColumn()));

            // SINKRON AKTIF V4:
            // session_matras dapat menyimpan peserta terakhir. Court hanya dianggap
            // benar-benar sedang bertanding bila state Panitera = ACTIVE.
            // QUEUED artinya belum mulai; DONE/SKIPPED artinya sudah selesai.
            if ($status !== 'active') {
                $pesertaId = 0;
            }
        } catch (Throwable $e) {
            // Fail-safe kompatibilitas instalasi lama:
            // bila tabel status tidak dapat dibaca, pertahankan perilaku existing.
        }
    }

    $cur['peserta_id'] = $pesertaId;
    return $cur;
}


// --------------------------------------------------------------------------
// REALTIME PRE-SCORE V1
// Koordinator boleh mengubah urutan/penugasan W1-W5 secara langsung setelah
// PANGGIL KE MATRAS selama belum ada jejak penilaian pada partai aktif.
// Begitu nilai/peringatan sudah masuk, Simpan Penugasan kembali aman: perubahan
// dijadwalkan untuk partai berikutnya kecuali operator memakai GANTI SEKARANG.
// --------------------------------------------------------------------------
function panelMatchHasStartedScoring(PDO $pdo, int $courtId, int $pesertaId): bool {
    if ($courtId <= 0 || $pesertaId <= 0) return false;

    $checks = [
        "SELECT 1 FROM penilaian_sementara WHERE court_id=? AND peserta_id=? LIMIT 1",
        "SELECT 1 FROM penilaian_embu_disahkan WHERE court_id=? AND peserta_id=? LIMIT 1",
        "SELECT 1 FROM randori_warning_log WHERE court_id=? AND peserta_id=? AND cancelled_at IS NULL LIMIT 1",
    ];

    foreach ($checks as $sql) {
        try {
            $st = $pdo->prepare($sql);
            $st->execute([$courtId, $pesertaId]);
            if ($st->fetchColumn()) return true;
        } catch (Throwable $e) {
            // Kompatibilitas instalasi lama: tabel fitur tambahan mungkin belum ada.
        }
    }

    return false;
}

// Fallback deterministik: bila pergantian terjadwal menunggu partai yang sudah
// DONE/SKIPPED, promosikan ke wasit_id aktif. Panitera tetap hanya membaca wasit_id.
function panelPromoteFinishedPending(PDO $pdo, int $courtId): int {
    try {
        $st = $pdo->prepare("
            UPDATE wasit_panel_assignment a
            INNER JOIN panitera_assignment_state ps
                ON ps.court_id = a.court_id
               AND ps.rundown_id = a.pending_after_peserta_id
            SET a.wasit_id = a.pending_wasit_id,
                a.assignment_version = a.assignment_version + 1,
                a.assigned_at = NOW(),
                a.assigned_by = COALESCE(a.pending_requested_by,a.assigned_by,'AUTO_NEXT'),
                a.pending_wasit_id = NULL,
                a.pending_after_peserta_id = NULL,
                a.pending_requested_at = NULL,
                a.pending_requested_by = NULL
            WHERE a.court_id = ?
              AND a.pending_wasit_id IS NOT NULL
              AND ps.status IN ('done','skipped')
        ");
        $st->execute([$courtId]);
        return (int)$st->rowCount();
    } catch (Throwable $e) {
        return 0;
    }
}

// V86: Abritase benar-benar read-only. Membuka panel tidak boleh menulis/mempromosikan assignment.
if ($canManagePanel) {
    ensurePanelSlots($pdo, $courtId);
    mwPanelPromotePendingForCourt($pdo, $courtId);
    panelPromoteFinishedPending($pdo, $courtId);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Tegakkan lagi scope Court dari server-side session.
    if ($lockedCourt > 0) $courtId = $lockedCourt;

    if (!$canManagePanel) {
        http_response_code(403);
        $error = 'Akses Abritase bersifat READ ONLY. Perubahan penugasan W1-W5 ditolak server.';
    } elseif (!hash_equals($csrf, (string)($_POST['csrf_token'] ?? ''))) {
        $error = 'Token keamanan tidak valid. Muat ulang halaman.';
    } else {
        $action = (string)($_POST['action'] ?? '');
        $pos = max(1, min(5, (int)($_POST['posisi_juri'] ?? 0)));
        $actor = panelActorLabel($isAdmin, $kw ?: []);
        ensurePanelSlots($pdo, $courtId);

        try {
            if ($action === 'set_wasit_login_password') {
                if (!$isAdmin) throw new RuntimeException('Hanya Admin yang boleh mengubah password login Wasit.');
                if (!$loginPasswordConfigReady) throw new RuntimeException('Konfigurasi password tidak dapat dibaca.');
                $mode = (string)($_POST['login_password_mode'] ?? '');
                $postedPasswords = $_POST['login_password'] ?? [];
                if (!is_array($postedPasswords)) throw new RuntimeException('Format password tidak valid.');
                $pdo->beginTransaction();
                $existing = mkWasitLoginPasswordSettings($pdo, $loginPasswordKeys);
                $changes = mkWasitLoginBuildChanges($mode, $existing, $postedPasswords, $jumlahCourt);
                foreach ($changes as $key=>$value) panelWriteSetting($pdo, $key, $value);
                $saved = mkWasitLoginPasswordSettings($pdo, $loginPasswordKeys);
                foreach ($changes as $key=>$value) {
                    if (!isset($saved[$key]) || !hash_equals($value,$saved[$key])) throw new RuntimeException('Password gagal tersimpan lengkap.');
                }
                $pdo->commit();
                $loginPasswordSettings = $saved;
                $loginPasswordMode = $mode;
                $message = 'Pengaturan password login Wasit berhasil disimpan. Berlaku saat login berikutnya; sesi Wasit berjalan tidak diputus.';
            } elseif ($action === 'set_wasit_origin_display') {
                $originDisplay = (string)($_POST['show_origin_court'] ?? '');
                if (!in_array($originDisplay, ['0','1'], true)) {
                    throw new RuntimeException('Pilihan tampilan asal Court tidak valid.');
                }
                panelWriteSetting($pdo, 'wasit_auth_show_origin_court', $originDisplay);
                $showWasitOrigin = $originDisplay === '1';
                $message = 'Tampilan asal Court di portal login Wasit: '.($showWasitOrigin ? 'DIMUNCULKAN' : 'DISEMBUNYIKAN').'. Berlaku untuk seluruh Court.';
            } elseif ($action === 'set_embu_judges') {
                $newCount = (int)($_POST['jumlah_juri_embu'] ?? 0);
                if (!in_array($newCount,[3,5],true)) {
                    throw new RuntimeException('Pilih jumlah Juri Embu 3 atau 5.');
                }
                $updatedClasses = panelApplyEmbuJudgeCount($pdo, $newCount);

                if ($newCount === 3) {
                    try {
                        $stClearExtra = $pdo->prepare("
                            UPDATE wasit_panel_assignment
                            SET wasit_id=NULL,
                                pending_wasit_id=NULL,
                                pending_after_peserta_id=NULL,
                                pending_requested_at=NULL,
                                pending_requested_by=NULL,
                                assignment_version=assignment_version+1,
                                assigned_at=NOW(),
                                assigned_by=?
                            WHERE court_id=? AND posisi_juri IN (4,5)
                        ");
                        $stClearExtra->execute([$actor,$courtId]);
                    } catch (Throwable $e) {}
                }

                $embuJudgeCount = $newCount;
                $embuJudgeMixed = false;
                $message = 'Jumlah Juri Embu ditetapkan '.$newCount.' Juri.'
                    .($updatedClasses > 0 ? ' '.$updatedClasses.' kelas Embu disinkronkan.' : '');

            } elseif ($action === 'reset_panel') {
                // RESET PANEL V2: server-side guard. Reset hanya boleh saat Court benar-benar standby.
                // panelLiveMatchContext() sudah mengabaikan session_matras lama bila state Panitera bukan ACTIVE.
                $resetContext = panelLiveMatchContext($pdo, $courtId);
                if ((int)($resetContext['peserta_id'] ?? 0) > 0) {
                    throw new RuntimeException('RESET PANEL ditolak karena Court sedang memiliki partai ACTIVE. Selesaikan partai terlebih dahulu.');
                }

                // Reset hanya menyentuh penugasan W1-W5/pending; skor, hasil, roster, dan audit nilai tidak diubah.
                $stOld = $pdo->prepare("SELECT a.posisi_juri,a.wasit_id,a.pending_wasit_id,w.nama AS wasit_nama,p.nama AS pending_nama
                                        FROM wasit_panel_assignment a
                                        LEFT JOIN daftar_wasit w ON w.id=a.wasit_id
                                        LEFT JOIN daftar_wasit p ON p.id=a.pending_wasit_id
                                        WHERE a.court_id=? ORDER BY a.posisi_juri");
                $stOld->execute([$courtId]);
                $oldRows = $stOld->fetchAll(PDO::FETCH_ASSOC) ?: [];

                $pdo->beginTransaction();
                $upReset = $pdo->prepare("UPDATE wasit_panel_assignment
                                          SET wasit_id=NULL,
                                              pending_wasit_id=NULL,
                                              pending_after_peserta_id=NULL,
                                              pending_requested_at=NULL,
                                              pending_requested_by=NULL,
                                              assignment_version=assignment_version+1,
                                              assigned_at=NOW(),
                                              assigned_by=?
                                          WHERE court_id=?");
                $upReset->execute([$actor, $courtId]);

                foreach ($oldRows as $oldRow) {
                    $oldId = (int)($oldRow['wasit_id'] ?? 0);
                    $pendingId = (int)($oldRow['pending_wasit_id'] ?? 0);
                    if ($oldId <= 0 && $pendingId <= 0) continue;
                    mwPanelInsertHistory($pdo, [
                        'court_id'=>$courtId,
                        'posisi_juri'=>(int)($oldRow['posisi_juri'] ?? 0),
                        'old_wasit_id'=>$oldId,
                        'old_wasit_nama'=>(string)($oldRow['wasit_nama'] ?? ''),
                        'new_wasit_id'=>0,
                        'new_wasit_nama'=>'',
                        'action'=>'RESET_PANEL',
                        'reason'=>'Panel Court direset untuk penugasan ulang.',
                        'peserta_id'=>0,
                        'changed_by'=>$actor,
                    ]);
                }
                $pdo->commit();
                $message = 'Panel Court '.$courtId.' berhasil direset. W1-W5 siap ditugaskan ulang.';

            } elseif ($action === 'save_assignments') {
                // BATCH REALTIME V7: Koordinator memilih W1-W5 lalu SIMPAN sebagai aktivasi sesi perangkat.
                // Court standby atau partai aktif yang belum mulai dinilai: perubahan langsung aktif.
                // Jika penilaian sudah berjalan, perubahan normal dijadwalkan ke partai berikutnya.
                // V17.1 - jumlah slot wajib mengikuti setting Juri Embu aktif.
                // 3 Juri => hanya W1-W3 wajib. W4-W5 boleh kosong.
                // 5 Juri => W1-W5 wajib lengkap.
                $requiredJudgeCount = in_array((int)$embuJudgeCount, [3,5], true) ? (int)$embuJudgeCount : 5;
                $selected = [];

                for ($i = 1; $i <= 5; $i++) {
                    $wid = max(0, (int)($_POST['wasit_slot'][$i] ?? 0));

                    if ($i <= $requiredJudgeCount && $wid <= 0) {
                        throw new RuntimeException(
                            'Lengkapi penugasan W1 sampai W'.$requiredJudgeCount.' sebelum menyimpan.'
                        );
                    }

                    // Slot di luar kebutuhan aktif boleh kosong.
                    if ($wid <= 0) {
                        continue;
                    }

                    if (in_array($wid, $selected, true)) {
                        throw new RuntimeException('Satu Wasit tidak boleh dipilih pada lebih dari satu posisi Juri.');
                    }
                    $selected[$i] = $wid;
                }

                // V17.2: bila mode 3 Juri, W4-W5 tidak aktif untuk sesi Embu.
                // Bersihkan assignment/pending ekstra agar panel lain tidak membaca Wasit lama pada slot tersembunyi.
                if ($requiredJudgeCount === 3) {
                    try {
                        $stClearExtra = $pdo->prepare("
                            UPDATE wasit_panel_assignment
                            SET wasit_id=NULL,
                                pending_wasit_id=NULL,
                                pending_after_peserta_id=NULL,
                                pending_requested_at=NULL,
                                pending_requested_by=NULL,
                                assignment_version=assignment_version+1,
                                assigned_at=NOW(),
                                assigned_by=?
                            WHERE court_id=? AND posisi_juri IN (4,5)
                        ");
                        $stClearExtra->execute([$actor,$courtId]);
                    } catch (Throwable $e) {}
                }

                // V17: pilihan boleh berasal dari roster Court mana pun.
                // Master daftar_wasit adalah sumber identitas resmi; perpindahan assignment
                // lintas Court diamankan sesudah transaksi dimulai.
                $ph = implode(',', array_fill(0, count($selected), '?'));
                $params = array_values($selected);
                $stValid = $pdo->prepare("SELECT id,nama FROM daftar_wasit WHERE status_aktif=1 AND id IN ($ph)");
                $stValid->execute($params);
                $validNames = [];
                foreach ($stValid->fetchAll(PDO::FETCH_ASSOC) as $vw) {
                    $validNames[(int)$vw['id']] = trim((string)$vw['nama']);
                }
                if (count($validNames) !== count($selected)) {
                    throw new RuntimeException('Ada Wasit yang tidak aktif atau tidak ditemukan pada master Wasit.');
                }

                $stSlots = $pdo->prepare("SELECT * FROM wasit_panel_assignment WHERE court_id=? ORDER BY posisi_juri FOR UPDATE");
                $cur = panelLiveMatchContext($pdo, $courtId);
                $pesertaId = (int)($cur['peserta_id'] ?? 0);
                $scoringStarted = $pesertaId > 0 ? panelMatchHasStartedScoring($pdo, $courtId, $pesertaId) : false;

                $pdo->beginTransaction();
                $stSlots->execute([$courtId]);
                $slotRows = [];
                foreach ($stSlots->fetchAll(PDO::FETCH_ASSOC) as $sr) {
                    $slotRows[(int)$sr['posisi_juri']] = $sr;
                }

                $changed = 0;
                $liveChanged = 0;
                $scheduled = 0;
                $cancelled = 0;
                $reconfirmed = 0;
                $borrowed = 0;

                // Ambil Wasit lintas Court secara atomik. Jika Court asal sedang ACTIVE,
                // helper akan melempar error dan seluruh transaksi di-rollback.
                foreach (array_values(array_unique($params)) as $borrowWasitId) {
                    $borrowed += panelBorrowJudgeIntoCourt($pdo, $courtId, (int)$borrowWasitId, $actor);
                }

                for ($i = 1; $i <= 5; $i++) {
                    // Untuk mode 3 Juri, W4-W5 boleh tidak ikut disimpan.
                    if (!isset($selected[$i])) {
                        continue;
                    }
                    $newId = (int)$selected[$i];
                    $newName = (string)$validNames[$newId];
                    $slot = $slotRows[$i] ?? [];
                    $oldId = (int)($slot['wasit_id'] ?? 0);
                    $pendingId = (int)($slot['pending_wasit_id'] ?? 0);
                    $oldName = mwPanelJudgeName($pdo, $oldId);

                    // V8 - SIMPAN PENUGASAN menegaskan roster aktif W1-W5.
                    // Walaupun nama W1-W5 sama, versi slot tetap dinaikkan agar perangkat
                    // mencatat penegasan ulang secara realtime; dashboard membaca slot aktif langsung tanpa tiket versi login.
                    if ($pendingId === 0 && $oldId === $newId) {
                        $upConfirm = $pdo->prepare("UPDATE wasit_panel_assignment
                                                   SET assignment_version=assignment_version+1,
                                                       assigned_at=NOW(),
                                                       assigned_by=?
                                                   WHERE court_id=? AND posisi_juri=?");
                        $upConfirm->execute([$actor,$courtId,$i]);
                        mwPanelInsertHistory($pdo, [
                            'court_id'=>$courtId,'posisi_juri'=>$i,
                            'old_wasit_id'=>$oldId,'old_wasit_nama'=>$oldName,
                            'new_wasit_id'=>$newId,'new_wasit_nama'=>$newName,
                            'action'=>'RECONFIRM_ASSIGNMENT',
                            'reason'=>'Penugasan ditegaskan ulang oleh Koordinator agar perangkat Wasit aktif pada sesi pertandingan saat ini.',
                            'peserta_id'=>$pesertaId,
                            'changed_by'=>$actor,
                        ]);
                        $reconfirmed++;
                        continue;
                    }
                    if ($pendingId > 0 && $pendingId === $newId) continue;

                    // Jika partai aktif DAN penilaian sudah mulai, perubahan normal baru berlaku
                    // pada partai berikutnya. Selama masih fase pembacaan panel (belum ada nilai),
                    // perubahan Koordinator langsung menjadi panel AKTIF secara realtime.
                    if ($pesertaId > 0 && $oldId > 0 && $scoringStarted) {
                        // Memilih kembali Wasit aktif = batalkan pending yang ada.
                        if ($newId === $oldId) {
                            if ($pendingId > 0) {
                                $up = $pdo->prepare("UPDATE wasit_panel_assignment
                                                     SET pending_wasit_id=NULL,pending_after_peserta_id=NULL,
                                                         pending_requested_at=NULL,pending_requested_by=NULL
                                                     WHERE court_id=? AND posisi_juri=?");
                                $up->execute([$courtId, $i]);
                                mwPanelInsertHistory($pdo, [
                                    'court_id'=>$courtId,'posisi_juri'=>$i,
                                    'old_wasit_id'=>$pendingId,'old_wasit_nama'=>mwPanelJudgeName($pdo,$pendingId),
                                    'new_wasit_id'=>$oldId,'new_wasit_nama'=>$oldName,
                                    'action'=>'CANCEL_PENDING','reason'=>'Pergantian terjadwal dibatalkan melalui Simpan Penugasan.',
                                    'peserta_id'=>$pesertaId,'changed_by'=>$actor,
                                ]);
                                $cancelled++;
                            }
                            continue;
                        }

                        $up = $pdo->prepare("UPDATE wasit_panel_assignment
                                             SET pending_wasit_id=?,pending_after_peserta_id=?,
                                                 pending_requested_at=NOW(),pending_requested_by=?
                                             WHERE court_id=? AND posisi_juri=?");
                        $up->execute([$newId,$pesertaId,$actor,$courtId,$i]);
                        mwPanelInsertHistory($pdo, [
                            'court_id'=>$courtId,'posisi_juri'=>$i,
                            'old_wasit_id'=>$oldId,'old_wasit_nama'=>$oldName,
                            'new_wasit_id'=>$newId,'new_wasit_nama'=>$newName,
                            'action'=>'SCHEDULE_NEXT','reason'=>'Pergantian batch dijadwalkan mulai partai berikutnya.',
                            'peserta_id'=>$pesertaId,'changed_by'=>$actor,
                        ]);
                        $scheduled++;
                        continue;
                    }

                    // Court standby / slot kosong / partai baru yang BELUM dinilai:
                    // aktifkan langsung agar Panel Panitera membaca susunan terbaru tanpa refresh manual.
                    $up = $pdo->prepare("UPDATE wasit_panel_assignment
                                         SET wasit_id=?,assignment_version=assignment_version+1,
                                             assigned_at=NOW(),assigned_by=?,
                                             pending_wasit_id=NULL,pending_after_peserta_id=NULL,
                                             pending_requested_at=NULL,pending_requested_by=NULL
                                         WHERE court_id=? AND posisi_juri=?");
                    $up->execute([$newId,$actor,$courtId,$i]);

                    $isLivePreScore = ($pesertaId > 0 && !$scoringStarted);
                    mwPanelInsertHistory($pdo, [
                        'court_id'=>$courtId,'posisi_juri'=>$i,
                        'old_wasit_id'=>$oldId,'old_wasit_nama'=>$oldName,
                        'new_wasit_id'=>$newId,'new_wasit_nama'=>$newName,
                        'action'=>$isLivePreScore ? 'REPLACE_LIVE_PRE_SCORE' : ($oldId > 0 ? 'REPLACE' : 'ASSIGN'),
                        'reason'=>$isLivePreScore
                            ? 'Penugasan diubah realtime oleh Koordinator saat fase pembacaan panel sebelum penilaian dimulai.'
                            : ($oldId > 0 ? 'Pergantian panel melalui Simpan Penugasan.' : 'Penugasan awal panel melalui Simpan Penugasan.'),
                        'peserta_id'=>$isLivePreScore ? $pesertaId : 0,
                        'changed_by'=>$actor,
                    ]);
                    $changed++;
                    if ($isLivePreScore) $liveChanged++;
                }

                $pdo->commit();
                $parts = [];
                if ($changed > 0) $parts[] = $changed.' slot aktif diperbarui';
                if ($liveChanged > 0) $parts[] = $liveChanged.' perubahan tersinkron realtime ke Panel Panitera';
                if ($scheduled > 0) $parts[] = $scheduled.' pergantian dijadwalkan untuk partai berikutnya karena penilaian sudah berjalan';
                if ($cancelled > 0) $parts[] = $cancelled.' pending dibatalkan';
                if ($reconfirmed > 0) $parts[] = $reconfirmed.' slot ditegaskan ulang/diaktifkan ke perangkat Wasit';
                if ($borrowed > 0) $parts[] = $borrowed.' assignment lintas Court dilepas/dipindahkan aman';
                $message = $parts ? ('Penugasan berhasil disimpan: '.implode(', ', $parts).'.') : 'Penugasan W1-W'.$requiredJudgeCount.' sudah sesuai.';

            } elseif ($action === 'cancel_pending') {
                $st = $pdo->prepare("SELECT pending_wasit_id FROM wasit_panel_assignment WHERE court_id=? AND posisi_juri=? LIMIT 1");
                $st->execute([$courtId, $pos]);
                $pid = (int)$st->fetchColumn();
                $pname = mwPanelJudgeName($pdo, $pid);
                $up = $pdo->prepare("UPDATE wasit_panel_assignment SET pending_wasit_id=NULL,pending_after_peserta_id=NULL,pending_requested_at=NULL,pending_requested_by=NULL WHERE court_id=? AND posisi_juri=?");
                $up->execute([$courtId, $pos]);
                mwPanelInsertHistory($pdo, [
                    'court_id'=>$courtId, 'posisi_juri'=>$pos,
                    'old_wasit_id'=>0, 'old_wasit_nama'=>'',
                    'new_wasit_id'=>$pid, 'new_wasit_nama'=>$pname,
                    'action'=>'CANCEL_PENDING',
                    'reason'=>'Pergantian terjadwal dibatalkan oleh Koordinator/Abritase.',
                    'peserta_id'=>0, 'changed_by'=>$actor,
                ]);
                $message = 'Pergantian terjadwal JURI '.$pos.' dibatalkan.';

            } elseif ($action === 'clear_slot') {
                $cur = panelLiveMatchContext($pdo, $courtId);
                if ((int)$cur['peserta_id'] > 0) {
                    throw new RuntimeException('Slot tidak dapat dikosongkan saat partai sedang aktif.');
                }

                $st = $pdo->prepare("SELECT wasit_id FROM wasit_panel_assignment WHERE court_id=? AND posisi_juri=? LIMIT 1");
                $st->execute([$courtId, $pos]);
                $oldId = (int)$st->fetchColumn();
                $oldName = mwPanelJudgeName($pdo, $oldId);

                $up = $pdo->prepare("UPDATE wasit_panel_assignment SET wasit_id=NULL,assignment_version=assignment_version+1,assigned_at=NOW(),assigned_by=?,pending_wasit_id=NULL,pending_after_peserta_id=NULL,pending_requested_at=NULL,pending_requested_by=NULL WHERE court_id=? AND posisi_juri=?");
                $up->execute([$actor, $courtId, $pos]);

                mwPanelInsertHistory($pdo, [
                    'court_id'=>$courtId, 'posisi_juri'=>$pos,
                    'old_wasit_id'=>$oldId, 'old_wasit_nama'=>$oldName,
                    'new_wasit_id'=>0, 'new_wasit_nama'=>'',
                    'action'=>'CLEAR_SLOT',
                    'reason'=>'Slot dikosongkan sebelum pertandingan.',
                    'peserta_id'=>0, 'changed_by'=>$actor,
                ]);
                $message = 'Slot JURI '.$pos.' dikosongkan.';

            } elseif ($action === 'swap_positions') {
                // SWAP POSISI W1-W5 V1:
                // - Court standby / partai ACTIVE tetapi belum ada nilai: tukar langsung.
                // - Penilaian sudah berjalan: jadwalkan pertukaran mulai partai berikutnya.
                // Tidak menghapus nilai sementara maupun nilai yang sudah disahkan.
                $fromPos = max(1, min(5, (int)($_POST['from_pos'] ?? 0)));
                $toPos = max(1, min(5, (int)($_POST['to_pos'] ?? 0)));
                if ($fromPos === $toPos) {
                    throw new RuntimeException('Pilih posisi Juri yang berbeda untuk ditukar.');
                }

                $cur = panelLiveMatchContext($pdo, $courtId);
                $pesertaId = (int)($cur['peserta_id'] ?? 0);
                $scoringStarted = $pesertaId > 0 ? panelMatchHasStartedScoring($pdo, $courtId, $pesertaId) : false;

                $pdo->beginTransaction();
                $stSwap = $pdo->prepare("SELECT a.posisi_juri,a.wasit_id,a.pending_wasit_id,w.nama AS wasit_nama
                                         FROM wasit_panel_assignment a
                                         LEFT JOIN daftar_wasit w ON w.id=a.wasit_id
                                         WHERE a.court_id=? AND a.posisi_juri IN (?,?)
                                         ORDER BY a.posisi_juri FOR UPDATE");
                $stSwap->execute([$courtId,$fromPos,$toPos]);
                $swapRows = [];
                foreach ($stSwap->fetchAll(PDO::FETCH_ASSOC) as $rowSwap) {
                    $swapRows[(int)$rowSwap['posisi_juri']] = $rowSwap;
                }
                if (!isset($swapRows[$fromPos], $swapRows[$toPos])) {
                    throw new RuntimeException('Slot Juri yang akan ditukar tidak lengkap.');
                }

                $fromId = (int)($swapRows[$fromPos]['wasit_id'] ?? 0);
                $toId = (int)($swapRows[$toPos]['wasit_id'] ?? 0);
                $fromName = trim((string)($swapRows[$fromPos]['wasit_nama'] ?? ''));
                $toName = trim((string)($swapRows[$toPos]['wasit_nama'] ?? ''));
                if ($fromId <= 0 || $toId <= 0) {
                    throw new RuntimeException('Kedua posisi harus memiliki Wasit aktif sebelum dapat ditukar.');
                }
                if (!empty($swapRows[$fromPos]['pending_wasit_id']) || !empty($swapRows[$toPos]['pending_wasit_id'])) {
                    throw new RuntimeException('Salah satu posisi memiliki pergantian terjadwal. Batalkan pending terlebih dahulu sebelum menukar posisi.');
                }

                if ($pesertaId > 0 && $scoringStarted) {
                    // Aman untuk pertandingan berjalan: kedua Wasit tetap menyelesaikan posisi saat ini,
                    // lalu saling bertukar otomatis setelah partai ini selesai.
                    $upPending = $pdo->prepare("UPDATE wasit_panel_assignment
                                                SET pending_wasit_id=?,pending_after_peserta_id=?,
                                                    pending_requested_at=NOW(),pending_requested_by=?
                                                WHERE court_id=? AND posisi_juri=?");
                    $upPending->execute([$toId,$pesertaId,$actor,$courtId,$fromPos]);
                    $upPending->execute([$fromId,$pesertaId,$actor,$courtId,$toPos]);

                    mwPanelInsertHistory($pdo, [
                        'court_id'=>$courtId,'posisi_juri'=>$fromPos,
                        'old_wasit_id'=>$fromId,'old_wasit_nama'=>$fromName,
                        'new_wasit_id'=>$toId,'new_wasit_nama'=>$toName,
                        'action'=>'SWAP_SCHEDULED','reason'=>'Pertukaran posisi antar Juri dijadwalkan mulai partai berikutnya karena penilaian sudah berjalan.',
                        'peserta_id'=>$pesertaId,'changed_by'=>$actor,
                    ]);
                    mwPanelInsertHistory($pdo, [
                        'court_id'=>$courtId,'posisi_juri'=>$toPos,
                        'old_wasit_id'=>$toId,'old_wasit_nama'=>$toName,
                        'new_wasit_id'=>$fromId,'new_wasit_nama'=>$fromName,
                        'action'=>'SWAP_SCHEDULED','reason'=>'Pertukaran posisi antar Juri dijadwalkan mulai partai berikutnya karena penilaian sudah berjalan.',
                        'peserta_id'=>$pesertaId,'changed_by'=>$actor,
                    ]);
                    $pdo->commit();
                    $message = 'Pertukaran W'.$fromPos.' ('.$fromName.') dengan W'.$toPos.' ('.$toName.') dijadwalkan otomatis mulai partai berikutnya.';
                } else {
                    // Set keduanya NULL lebih dulu agar aman jika database memakai unique constraint wasit_id.
                    $clearSwap = $pdo->prepare("UPDATE wasit_panel_assignment
                                                SET wasit_id=NULL,pending_wasit_id=NULL,pending_after_peserta_id=NULL,
                                                    pending_requested_at=NULL,pending_requested_by=NULL
                                                WHERE court_id=? AND posisi_juri IN (?,?)");
                    $clearSwap->execute([$courtId,$fromPos,$toPos]);

                    $upSwap = $pdo->prepare("UPDATE wasit_panel_assignment
                                             SET wasit_id=?,assignment_version=assignment_version+1,
                                                 assigned_at=NOW(),assigned_by=?
                                             WHERE court_id=? AND posisi_juri=?");
                    $upSwap->execute([$toId,$actor,$courtId,$fromPos]);
                    $upSwap->execute([$fromId,$actor,$courtId,$toPos]);

                    mwPanelInsertHistory($pdo, [
                        'court_id'=>$courtId,'posisi_juri'=>$fromPos,
                        'old_wasit_id'=>$fromId,'old_wasit_nama'=>$fromName,
                        'new_wasit_id'=>$toId,'new_wasit_nama'=>$toName,
                        'action'=>'SWAP_NOW','reason'=>'Pertukaran posisi antar Juri dilakukan langsung sebelum penilaian dimulai.',
                        'peserta_id'=>$pesertaId,'changed_by'=>$actor,
                    ]);
                    mwPanelInsertHistory($pdo, [
                        'court_id'=>$courtId,'posisi_juri'=>$toPos,
                        'old_wasit_id'=>$toId,'old_wasit_nama'=>$toName,
                        'new_wasit_id'=>$fromId,'new_wasit_nama'=>$fromName,
                        'action'=>'SWAP_NOW','reason'=>'Pertukaran posisi antar Juri dilakukan langsung sebelum penilaian dimulai.',
                        'peserta_id'=>$pesertaId,'changed_by'=>$actor,
                    ]);
                    $pdo->commit();
                    $message = 'Posisi berhasil ditukar: W'.$fromPos.' sekarang '.$toName.' dan W'.$toPos.' sekarang '.$fromName.'.';
                }

            } elseif ($action === 'force_remove') {
                // FORCE REMOVE V2: boleh dipakai saat partai aktif bila perangkat Wasit bermasalah.
                // Nilai yang sudah disahkan tidak disentuh.
                $stForce = $pdo->prepare("SELECT wasit_id,pending_wasit_id FROM wasit_panel_assignment WHERE court_id=? AND posisi_juri=? LIMIT 1");
                $stForce->execute([$courtId, $pos]);
                $forceSlot = $stForce->fetch(PDO::FETCH_ASSOC) ?: [];

                $oldId = (int)($forceSlot['wasit_id'] ?? 0);
                $pendingId = (int)($forceSlot['pending_wasit_id'] ?? 0);
                $oldName = mwPanelJudgeName($pdo, $oldId);

                if ($oldId <= 0 && $pendingId <= 0) {
                    throw new RuntimeException('Slot JURI '.$pos.' sudah kosong.');
                }

                $cur = panelLiveMatchContext($pdo, $courtId);
                $pesertaId = (int)($cur['peserta_id'] ?? 0);
                $corner = strtolower(trim((string)($cur['active_corner'] ?? 'merah')));
                if (!in_array($corner, ['merah','putih'], true)) $corner = 'merah';

                $pdo->beginTransaction();

                // Saat partai aktif, hapus hanya nilai sementara slot lama pada sudut aktif
                // agar Wasit pengganti dapat mulai menilai dari keadaan bersih.
                if ($pesertaId > 0 && $oldId > 0) {
                    try {
                        $delTmp = $pdo->prepare("DELETE FROM penilaian_sementara WHERE court_id=? AND peserta_id=? AND sudut=? AND posisi_juri=?");
                        $delTmp->execute([$courtId, $pesertaId, $corner, $pos]);
                    } catch (Throwable $e) {}
                }

                $upForce = $pdo->prepare("UPDATE wasit_panel_assignment
                                         SET wasit_id=NULL,
                                             pending_wasit_id=NULL,
                                             pending_after_peserta_id=NULL,
                                             pending_requested_at=NULL,
                                             pending_requested_by=NULL,
                                             assignment_version=assignment_version+1,
                                             assigned_at=NOW(),
                                             assigned_by=?
                                         WHERE court_id=? AND posisi_juri=?");
                $upForce->execute([$actor, $courtId, $pos]);

                mwPanelInsertHistory($pdo, [
                    'court_id'=>$courtId,
                    'posisi_juri'=>$pos,
                    'old_wasit_id'=>$oldId,
                    'old_wasit_nama'=>$oldName,
                    'new_wasit_id'=>0,
                    'new_wasit_nama'=>'',
                    'action'=>'FORCE_REMOVE',
                    'reason'=>'Wasit dikeluarkan paksa dari penugasan karena perangkat bermasalah/tidak dapat digunakan.',
                    'peserta_id'=>$pesertaId,
                    'changed_by'=>$actor,
                ]);

                $pdo->commit();
                $message = ($oldName !== '' ? $oldName : 'Wasit').' berhasil DIKELUARKAN PAKSA dari JURI '.$pos.'. Slot sekarang kosong dan dapat langsung diisi Wasit pengganti.';

            } elseif ($action === 'assign') {
                $newId = max(0, (int)($_POST['new_wasit_id'] ?? 0));
                $mode = (string)($_POST['mode'] ?? 'next');
                if ($newId <= 0) throw new RuntimeException('Pilih Wasit terlebih dahulu.');
                if (!in_array($mode, ['next','now'], true)) $mode = 'next';

                // V17: Wasit boleh dipilih dari roster Court mana pun.
                $stW = $pdo->prepare("SELECT id,nama FROM daftar_wasit WHERE id=? AND status_aktif=1 LIMIT 1");
                $stW->execute([$newId]);
                $newW = $stW->fetch(PDO::FETCH_ASSOC);
                if (!$newW) throw new RuntimeException('Wasit yang dipilih tidak aktif/tidak ditemukan.');
                $newName = trim((string)$newW['nama']);

                $stSlot = $pdo->prepare("SELECT * FROM wasit_panel_assignment WHERE court_id=? AND posisi_juri=? LIMIT 1");
                $stSlot->execute([$courtId, $pos]);
                $slot = $stSlot->fetch(PDO::FETCH_ASSOC) ?: [];
                $oldId = (int)($slot['wasit_id'] ?? 0);
                $oldName = mwPanelJudgeName($pdo, $oldId);

                if ($oldId === $newId && empty($slot['pending_wasit_id'])) {
                    throw new RuntimeException($newName.' sudah aktif sebagai JURI '.$pos.'.');
                }

                $cur = panelLiveMatchContext($pdo, $courtId);
                $pesertaId = (int)$cur['peserta_id'];
                $corner = (string)$cur['active_corner'];
                $scoringStarted = $pesertaId > 0 ? panelMatchHasStartedScoring($pdo, $courtId, $pesertaId) : false;
                $autoReason = panelAutoReason($mode, $oldId, $newId);

                $pdo->beginTransaction();
                $borrowedOne = panelBorrowJudgeIntoCourt($pdo, $courtId, $newId, $actor);

                // Mode normal: hanya pending bila partai aktif SUDAH memiliki jejak penilaian.
                // Pada fase pembacaan panel sebelum penilaian, perubahan langsung aktif/realtime.
                if ($mode === 'next' && $oldId > 0 && $pesertaId > 0 && $scoringStarted) {
                    $up = $pdo->prepare("UPDATE wasit_panel_assignment SET pending_wasit_id=?,pending_after_peserta_id=?,pending_requested_at=NOW(),pending_requested_by=? WHERE court_id=? AND posisi_juri=?");
                    $up->execute([$newId, $pesertaId, $actor, $courtId, $pos]);

                    mwPanelInsertHistory($pdo, [
                        'court_id'=>$courtId, 'posisi_juri'=>$pos,
                        'old_wasit_id'=>$oldId, 'old_wasit_nama'=>$oldName,
                        'new_wasit_id'=>$newId, 'new_wasit_nama'=>$newName,
                        'action'=>'SCHEDULE_NEXT', 'reason'=>$autoReason,
                        'peserta_id'=>$pesertaId, 'changed_by'=>$actor,
                    ]);
                    $pdo->commit();
                    $message = $newName.' dijadwalkan menjadi JURI '.$pos.' mulai partai berikutnya.'
                        .($borrowedOne > 0 ? ' Assignment lama lintas Court telah dilepas aman.' : '');
                } else {
                    $isLivePreScore = ($mode === 'next' && $pesertaId > 0 && !$scoringStarted);
                    $actionHist = ($oldId > 0 && $oldId !== $newId)
                        ? ($mode === 'now' ? 'REPLACE_NOW' : ($isLivePreScore ? 'REPLACE_LIVE_PRE_SCORE' : 'REPLACE'))
                        : 'ASSIGN';

                    $up = $pdo->prepare("UPDATE wasit_panel_assignment SET wasit_id=?,assignment_version=assignment_version+1,assigned_at=NOW(),assigned_by=?,pending_wasit_id=NULL,pending_after_peserta_id=NULL,pending_requested_at=NULL,pending_requested_by=NULL WHERE court_id=? AND posisi_juri=?");
                    $up->execute([$newId, $actor, $courtId, $pos]);

                    // Ganti Sekarang di tengah penampilan: nilai sementara slot lama pada sudut aktif dibuang.
                    // Nilai yang sudah disahkan tidak disentuh.
                    if ($mode === 'now' && $pesertaId > 0 && $oldId > 0 && $oldId !== $newId) {
                        try {
                            $del = $pdo->prepare("DELETE FROM penilaian_sementara WHERE court_id=? AND peserta_id=? AND sudut=? AND posisi_juri=?");
                            $del->execute([$courtId, $pesertaId, $corner, $pos]);
                        } catch (Throwable $e) {}
                    }

                    mwPanelInsertHistory($pdo, [
                        'court_id'=>$courtId, 'posisi_juri'=>$pos,
                        'old_wasit_id'=>$oldId, 'old_wasit_nama'=>$oldName,
                        'new_wasit_id'=>$newId, 'new_wasit_nama'=>$newName,
                        'action'=>$actionHist,
                        'reason'=>$isLivePreScore
                            ? 'Penugasan diubah realtime oleh Koordinator saat fase pembacaan panel sebelum penilaian dimulai.'
                            : $autoReason,
                        'peserta_id'=>$pesertaId,
                        'changed_by'=>$actor,
                    ]);
                    $pdo->commit();
                    $message = $newName.' sekarang aktif sebagai JURI '.$pos.($isLivePreScore ? ' dan langsung tersinkron ke Panel Panitera.' : '.')
                        .($borrowedOne > 0 ? ' Assignment lama lintas Court telah dilepas aman.' : '');
                }
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                try { $pdo->rollBack(); } catch (Throwable $rollbackError) {}
            }
            $error = $action === 'set_wasit_login_password' && !($e instanceof RuntimeException && !($e instanceof PDOException))
                ? 'Pengaturan password gagal disimpan. Periksa konfigurasi database.' : $e->getMessage();
        }
    }

    if ($canManagePanel) {
        mwPanelPromotePendingForCourt($pdo, $courtId);
        panelPromoteFinishedPending($pdo, $courtId);
    }
}

$slots = [];
$st = $pdo->prepare("SELECT a.*, w.nama AS wasit_nama, p.nama AS pending_nama
                     FROM wasit_panel_assignment a
                     LEFT JOIN daftar_wasit w ON w.id=a.wasit_id
                     LEFT JOIN daftar_wasit p ON p.id=a.pending_wasit_id
                     WHERE a.court_id=? ORDER BY a.posisi_juri");
$st->execute([$courtId]);
foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) $slots[(int)$r['posisi_juri']] = $r;
for ($i=1; $i<=5; $i++) {
    if (!isset($slots[$i])) {
        $slots[$i] = [
            'posisi_juri'=>$i, 'wasit_id'=>null, 'wasit_nama'=>null,
            'pending_wasit_id'=>null, 'pending_nama'=>null,
        ];
    }
}
ksort($slots);

// V17 POOL WASIT LINTAS COURT.
// Semua daftar_wasit aktif dapat dipilih. wasit_court hanya menjadi informasi roster asal.
$wasitAll = [];
$rosterReady = false;
$rosterMessage = '';
$wasitRosterCourts = [];
$wasitAssignmentInfo = [];

try {
    $stAll = $pdo->query("
        SELECT id,nama,foto_profil,kode_barcode
        FROM daftar_wasit
        WHERE status_aktif=1
        ORDER BY nama ASC
    ");
    $wasitAll = $stAll ? ($stAll->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];

    $stOrigins = $pdo->query("SELECT wasit_id,court_id FROM wasit_court ORDER BY court_id,wasit_id");
    foreach (($stOrigins ? $stOrigins->fetchAll(PDO::FETCH_ASSOC) : []) as $or) {
        $wid = (int)($or['wasit_id'] ?? 0);
        $cid = (int)($or['court_id'] ?? 0);
        if ($wid > 0 && $cid > 0) $wasitRosterCourts[$wid][$cid] = true;
    }

    $stAsgAll = $pdo->query("
        SELECT court_id,posisi_juri,wasit_id,pending_wasit_id
        FROM wasit_panel_assignment
        ORDER BY court_id,posisi_juri
    ");
    foreach (($stAsgAll ? $stAsgAll->fetchAll(PDO::FETCH_ASSOC) : []) as $ar) {
        $cid = (int)($ar['court_id'] ?? 0);
        $posA = (int)($ar['posisi_juri'] ?? 0);
        $widA = (int)($ar['wasit_id'] ?? 0);
        $widP = (int)($ar['pending_wasit_id'] ?? 0);
        if ($widA > 0) $wasitAssignmentInfo[$widA][] = ['court'=>$cid,'pos'=>$posA,'type'=>'AKTIF'];
        if ($widP > 0) $wasitAssignmentInfo[$widP][] = ['court'=>$cid,'pos'=>$posA,'type'=>'PENDING'];
    }

    foreach ($wasitAll as &$w) {
        $wid = (int)($w['id'] ?? 0);
        $courts = array_keys($wasitRosterCourts[$wid] ?? []);
        sort($courts, SORT_NUMERIC);
        $w['roster_courts'] = $courts;
        $w['is_home_current'] = in_array($courtId, $courts, true);
        $w['assignment_info'] = $wasitAssignmentInfo[$wid] ?? [];
    }
    unset($w);

    // V17.4: seluruh Wasit aktif setara dalam daftar pilihan, urut nama A-Z.
    usort($wasitAll, static function(array $a, array $b): int {
        $cmp = strcasecmp((string)($a['nama'] ?? ''), (string)($b['nama'] ?? ''));
        return $cmp !== 0 ? $cmp : ((int)$a['id'] <=> (int)$b['id']);
    });

    $rosterReady = true;
    if (!$wasitAll) $rosterMessage = 'Belum ada Wasit aktif pada master daftar_wasit.';
} catch (Throwable $e) {
    $rosterMessage = 'Pool Wasit lintas Court belum dapat dibaca: '.$e->getMessage();
}

$assignedIds = [];
foreach ($slots as $r) {
    if (!empty($r['wasit_id'])) $assignedIds[(int)$r['wasit_id']] = true;
    if (!empty($r['pending_wasit_id'])) $assignedIds[(int)$r['pending_wasit_id']] = true;
}

$recentLogin = [];
try {
    $stL = $pdo->prepare("SELECT nama_wasit,MAX(COALESCE(login_at,created_at)) AS last_login FROM wasit_sessions_log GROUP BY nama_wasit");
    $stL->execute();
    foreach ($stL->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $recentLogin[mb_strtolower(trim((string)$r['nama_wasit']), 'UTF-8')] = $r['last_login'];
    }
} catch (Throwable $e) {}

/* STATUS LOGIN V2
 * wasit_sessions_log mencatat login, tetapi sistem existing belum punya heartbeat/logout realtime.
 * Jadi badge di Panel berarti SUDAH PERNAH LOGIN pada Court ini, bukan status online saat ini.
 */
function panelLoginInfo(array $recentLogin, string $nama): array {
    $key = mb_strtolower(trim($nama), 'UTF-8');
    $last = $key !== '' ? ($recentLogin[$key] ?? null) : null;
    if ($last) {
        $ts = strtotime((string)$last);
        return [
            'logged'=>true,
            'last'=>(string)$last,
            'time'=>$ts ? date('H:i:s', $ts) : (string)$last,
        ];
    }
    return ['logged'=>false,'last'=>'','time'=>''];
}

$history = [];
try {
    $stH = $pdo->prepare("SELECT * FROM wasit_panel_history WHERE court_id=? ORDER BY id DESC LIMIT 20");
    $stH->execute([$courtId]);
    $history = $stH->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {}

$current = [];
$partaiAktif = 0;
$partaiKategori = '';
$partaiNama = '';
$partaiKontingen = '';
$partaiSessionType = '';
$partaiState = '';

try {
    $stCurrentV14 = $pdo->prepare("SELECT * FROM session_matras WHERE court_id=? LIMIT 1");
    $stCurrentV14->execute([$courtId]);
    $current = $stCurrentV14->fetch(PDO::FETCH_ASSOC) ?: [];

    $partaiAktif = (int)($current['peserta_id'] ?? 0);
    $partaiKategori = trim((string)($current['kategori'] ?? ''));
    $partaiNama = trim((string)($current['nama'] ?? ''));
    $partaiKontingen = trim((string)($current['kontingen'] ?? ''));
    $partaiSessionType = strtoupper(trim((string)($current['session_type'] ?? '')));

    if ($partaiAktif > 0) {
        $stStateV14 = $pdo->prepare("SELECT status FROM panitera_assignment_state WHERE court_id=? AND rundown_id=? LIMIT 1");
        $stStateV14->execute([$courtId, $partaiAktif]);
        $partaiState = strtolower(trim((string)$stStateV14->fetchColumn()));
    }
} catch (Throwable $e) {}

$matras = chr(64 + min(26, $courtId));
$actorLabel = panelActorLabel($isAdmin, $kw ?: []);
$reserveNames = [];
foreach ($wasitAll as $w) {
    $wid = (int)$w['id'];
    if (!isset($assignedIds[$wid])) $reserveNames[] = (string)$w['nama'];
}

// Data ringkas untuk modal Tukar Posisi W1-W5.
$panelSwapData = [];
foreach ($slots as $swapPos => $swapSlot) {
    if ((int)$swapPos > (int)$embuJudgeCount) continue;
    $swapWasitId = (int)($swapSlot['wasit_id'] ?? 0);
    $swapName = trim((string)($swapSlot['wasit_nama'] ?? ''));
    if ($swapWasitId > 0 && $swapName !== '') {
        $panelSwapData[(int)$swapPos] = [
            'posisi'=>(int)$swapPos,
            'wasit_id'=>$swapWasitId,
            'nama'=>$swapName,
        ];
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1.0,maximum-scale=1.0,user-scalable=no">
    <title>Panel Wasit Court <?= $courtId ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        * { box-sizing:border-box; -webkit-tap-highlight-color:transparent; }
        body { font-family:Inter,ui-sans-serif,system-ui,sans-serif; }
        select,button { min-height:44px; }
        @media (max-width:768px) { select,button { font-size:16px; } }
    </style>
</head>
<body class="min-h-screen bg-slate-950 text-slate-100">

<header class="sticky top-0 z-40 border-b border-slate-800 bg-slate-950/95 backdrop-blur">
    <div class="relative mx-auto max-w-xl px-3 py-3">
        <div class="flex items-center justify-between gap-3">
            <div class="min-w-0">
                <div class="text-[9px] font-black tracking-[.18em] text-emerald-400">PENUGASAN WASIT</div>
                <div class="mt-0.5 flex items-center gap-2 flex-wrap">
                    <h1 class="text-lg font-black leading-none">COURT <?= $courtId ?> &middot; MATRAS <?= $matras ?></h1>
                    <span class="rounded-full border border-slate-700 bg-slate-900 px-2 py-0.5 text-[8px] font-black text-slate-400"><?= htmlspecialchars($actorLabel) ?></span>
                    <?php if ($isAbritase): ?><span class="rounded-full border border-amber-800/70 bg-amber-950/30 px-2 py-0.5 text-[8px] font-black text-amber-300">READ ONLY</span><?php endif; ?>
                </div>
                <div class="mt-1 text-[10px] text-slate-500">
                    <?= $partaiAktif > 0 ? 'Partai aktif #'.(int)$partaiAktif : 'Court standby' ?>
                </div>
            </div>
            <div class="flex items-center gap-1.5 flex-shrink-0">
                <?php if ($canManagePanel): ?>
                <details id="origin-display-menu" class="group">
                    <summary aria-label="Pengaturan login wasit" title="Pengaturan login wasit" class="relative flex h-10 w-10 cursor-pointer list-none items-center justify-center rounded-xl border border-slate-700 bg-slate-900 text-slate-200 [&::-webkit-details-marker]:hidden">
                        <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 8.5a3.5 3.5 0 1 0 0 7 3.5 3.5 0 0 0 0-7Z"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.17A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.17A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.68a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.17A1.65 1.65 0 0 0 15 4.6a1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 19.32 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.17A1.65 1.65 0 0 0 19.4 15Z"/></svg>
                        <span class="absolute right-1 top-1 h-1.5 w-1.5 rounded-full <?= $showWasitOrigin ? 'bg-emerald-400' : 'bg-slate-500' ?>"></span>
                    </summary>
                    <div class="absolute right-3 top-full z-50 mt-2 w-80 max-w-[calc(100vw-24px)] max-h-[70vh] overflow-y-auto rounded-2xl border border-slate-700 bg-slate-900 p-3 shadow-2xl">
                        <div class="flex items-center justify-between gap-2">
                            <div class="text-xs font-black text-white">TAMPILAN LOGIN WASIT</div>
                            <span class="rounded-md border border-slate-700 px-2 py-1 text-[9px] font-bold <?= $showWasitOrigin ? 'text-emerald-300' : 'text-slate-400' ?>"><?= $showWasitOrigin ? 'TAMPIL' : 'SEMBUNYI' ?></span>
                        </div>
                        <p class="mt-1 text-[10px] text-slate-400">Asal Court / Matras · berlaku untuk seluruh Court.</p>
                        <form method="post" class="mt-3 space-y-2">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
                            <input type="hidden" name="court_id" value="<?= (int)$courtId ?>">
                            <input type="hidden" name="action" value="set_wasit_origin_display">
                            <button type="submit" name="show_origin_court" value="1" class="w-full rounded-xl border px-3 py-2 text-[10px] font-black <?= $showWasitOrigin ? 'border-emerald-600 bg-emerald-600 text-white' : 'border-slate-700 bg-slate-950 text-slate-300' ?>">MUNCULKAN ASAL COURT</button>
                            <button type="submit" name="show_origin_court" value="0" class="w-full rounded-xl border px-3 py-2 text-[10px] font-black <?= !$showWasitOrigin ? 'border-emerald-600 bg-emerald-600 text-white' : 'border-slate-700 bg-slate-950 text-slate-300' ?>">HILANGKAN</button>
                        </form>
                        <?php if ($isAdmin): ?>
                        <div class="mt-4 border-t border-slate-700 pt-3">
                            <div class="text-xs font-black text-white">PASSWORD LOGIN WASIT</div>
                            <p class="mt-1 text-[10px] text-slate-400">Khusus Admin. Sesi yang sudah login tetap berjalan. Password Koordinator/Abritase tidak berubah.</p>
                            <?php if (!$loginPasswordConfigReady): ?>
                            <p class="mt-2 text-xs text-rose-300">Konfigurasi password tidak dapat dibaca. Periksa database.</p>
                            <?php else: ?>
                            <form method="post" class="mt-3 space-y-2" autocomplete="off" onsubmit="return confirm('Simpan mode password login Wasit? Perubahan berlaku pada login berikutnya.');">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
                                <input type="hidden" name="court_id" value="<?= (int)$courtId ?>">
                                <input type="hidden" name="action" value="set_wasit_login_password">
                                <label for="login-password-mode" class="block text-[10px] font-bold text-slate-300">Mode password</label>
                                <select id="login-password-mode" name="login_password_mode" onchange="mkWasitPasswordFields()" class="w-full rounded-lg border border-slate-700 bg-slate-950 px-2 py-2 text-xs text-white">
                                    <option value="default" <?= $loginPasswordMode==='default'?'selected':'' ?>>Password bawaan sistem</option>
                                    <option value="global" <?= $loginPasswordMode==='global'?'selected':'' ?>>Satu password seluruh Court</option>
                                    <option value="individual" <?= $loginPasswordMode==='individual'?'selected':'' ?>>Password berbeda per Court</option>
                                </select>
                                <div id="login-password-default" class="text-[10px] text-amber-300">Mode bawaan mengaktifkan kembali password lama yang mudah ditebak.</div>
                                <div id="login-password-global" class="space-y-1" hidden>
                                    <label for="login-password-global-input" class="block text-[10px] text-slate-300">Password seluruh Court</label>
                                    <input id="login-password-global-input" type="password" name="login_password[global]" autocomplete="new-password" minlength="8" maxlength="72" class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white" placeholder="<?= $loginPasswordMode==='global' && mkWasitLoginHashValid($loginPasswordSettings['wasit_login_password_global_hash']??'') ? 'Kosong = tetap' : 'Password baru' ?>">
                                </div>
                                <div id="login-password-individual" class="space-y-2" hidden>
                                    <?php for ($pc=1; $pc<=$jumlahCourt; $pc++): ?>
                                    <label class="block text-[10px] text-slate-300">Court <?= $pc ?> · Matras <?= chr(64+min(26,$pc)) ?>
                                        <input type="password" name="login_password[court_<?= $pc ?>]" autocomplete="new-password" minlength="8" maxlength="72" class="mt-1 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white" placeholder="<?= $loginPasswordMode==='individual' && mkWasitLoginHashValid($loginPasswordSettings['wasit_login_password_court_'.$pc.'_hash']??'') ? 'Kosong = tetap' : 'Password baru' ?>">
                                    </label>
                                    <?php endfor; ?>
                                </div>
                                <p id="login-password-hint" class="text-[10px] text-slate-400">Mode baru: isi semua password yang diperlukan (minimal 8 karakter ASCII, maksimal 72 byte). Jika mode tetap sama, kolom kosong mempertahankan password yang sudah ada.</p>
                                <button type="submit" class="w-full rounded-xl bg-emerald-600 px-3 py-2 text-xs font-black text-white">SIMPAN PASSWORD</button>
                            </form>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>
                    </div>
                </details>
                <?php endif; ?>
                <a href="audit_grafik_wasit.php" title="Audit Wasit" class="flex h-10 items-center justify-center rounded-xl border border-indigo-800 bg-indigo-950/40 px-3 text-[9px] font-black">AUDIT</a>
                <a href="panel_wasit.php<?= $allCourts ? '?court_id='.$courtId : '' ?>" title="Refresh" class="flex h-10 items-center justify-center rounded-xl border border-slate-700 bg-slate-900 px-3 text-[9px] font-black">REFRESH</a>
                <?php if (!$isAdmin): ?>
                <a href="logout_koordinator_wasit.php" title="Keluar" class="flex h-10 items-center justify-center rounded-xl border border-red-900/70 bg-red-950/30 px-3 text-[9px] font-black text-red-300">KELUAR</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</header>

<main class="mx-auto max-w-xl p-3 pb-10 space-y-3">

    <?php if ($allCourts): ?>
    <form method="get" class="rounded-2xl border border-slate-800 bg-slate-900 p-3">
        <label class="mb-1.5 block text-[9px] font-black uppercase tracking-wider text-slate-500">Pilih Court</label>
        <select name="court_id" onchange="this.form.submit()" class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3 py-2.5 font-black text-white outline-none">
            <?php for ($c=1; $c<=$jumlahCourt; $c++): ?>
            <option value="<?= $c ?>" <?= $c === $courtId ? 'selected' : '' ?>>COURT <?= $c ?> &middot; Matras <?= chr(64 + min(26,$c)) ?></option>
            <?php endfor; ?>
        </select>
    </form>
    <?php endif; ?>

    <?php if ($message): ?>
    <div class="rounded-xl border border-emerald-800/60 bg-emerald-950/30 px-3 py-2.5 text-xs font-bold text-emerald-300">OK - <?= htmlspecialchars($message) ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
    <div class="rounded-xl border border-red-800/60 bg-red-950/30 px-3 py-2.5 text-xs font-bold text-red-300">! <?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <!-- V13: KONTEKS PENUGASAN PANEL -->
    <section id="panel-match-context"
             class="rounded-2xl border <?= $partaiAktif > 0 ? 'border-blue-800/70 bg-blue-950/25' : 'border-slate-800 bg-slate-900' ?> p-3">
        <div class="flex items-start gap-3">
            <div id="panel-match-indicator"
                 class="mt-0.5 flex h-9 w-9 flex-shrink-0 items-center justify-center rounded-xl <?= $partaiAktif > 0 ? 'bg-blue-500/15 text-blue-300' : 'bg-slate-950 text-slate-500' ?> text-base">
                <?= $partaiAktif > 0 ? '●' : '○' ?>
            </div>
            <div class="min-w-0 flex-1">
                <div id="panel-match-label"
                     class="text-[9px] font-black uppercase tracking-[.16em] <?= $partaiAktif > 0 ? 'text-blue-300' : 'text-slate-500' ?>">
                    <?= $partaiAktif > 0
                        ? ($partaiState === 'active' ? 'SEDANG MENILAI' : 'PENUGASAN KELAS SAAT INI')
                        : 'PENUGASAN PANEL COURT' ?>
                </div>
                <div id="panel-match-category" class="mt-1 text-base font-black text-white">
                    <?= $partaiAktif > 0 && $partaiKategori !== ''
                        ? htmlspecialchars($partaiKategori)
                        : 'Menunggu pertandingan berikutnya' ?>
                </div>
                <div id="panel-match-participant" class="mt-1 text-[11px] leading-relaxed text-slate-300">
                    <?php if ($partaiAktif > 0): ?>
                        <b><?= $partaiSessionType !== '' ? htmlspecialchars($partaiSessionType).' · ' : '' ?></b>
                        <?= $partaiNama !== '' ? htmlspecialchars($partaiNama) : 'Peserta #'.(int)$partaiAktif ?>
                        <?= $partaiKontingen !== '' && stripos($partaiNama, $partaiKontingen) === false
                            ? ' · '.htmlspecialchars($partaiKontingen) : '' ?>
                    <?php else: ?>
                        W1–W<?= (int)$embuJudgeCount ?> berlaku untuk Court <?= (int)$courtId ?> sampai Koordinator mengubah penugasan.
                        Saat PANGGIL KE MATRAS ditekan, kelas aktif akan muncul otomatis di sini.
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </section>

    <?php if ($canManagePanel): ?>
    <section class="rounded-2xl border border-violet-800/60 bg-violet-950/20 p-3">
        <div class="flex items-start justify-between gap-3">
            <div>
                <div class="text-[9px] font-black uppercase tracking-[.16em] text-violet-300">JUMLAH JURI EMBU</div>
                <div class="mt-1 text-sm font-black text-white"><?= (int)$embuJudgeCount ?> JURI AKTIF UNTUK EMBU</div>
                <div class="mt-1 text-[9px] leading-relaxed text-slate-400">
                    3 Juri: seluruh 3 nilai dipakai. 5 Juri: nilai tertinggi dan terendah dianulir, 3 nilai tengah dipakai.
                    Pengaturan ini hanya untuk Embu; Randori tidak berubah.
                </div>
                <?php if ($embuJudgeMixed): ?>
                <div class="mt-2 rounded-lg border border-amber-800/60 bg-amber-950/30 px-2 py-1.5 text-[9px] font-bold text-amber-300">
                    Data lama memiliki jumlah Juri Embu yang tidak seragam. Pilih 3 atau 5 untuk menyeragamkan seluruh kelas Embu.
                </div>
                <?php endif; ?>
            </div>
            <span class="rounded-xl border border-violet-700/60 bg-violet-950/50 px-3 py-2 text-lg font-black text-violet-200"><?= (int)$embuJudgeCount ?></span>
        </div>
        <form method="post" class="mt-3 grid grid-cols-2 gap-2">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
            <input type="hidden" name="court_id" value="<?= $courtId ?>">
            <input type="hidden" name="action" value="set_embu_judges">
            <button type="submit" name="jumlah_juri_embu" value="3"
                    onclick="return confirm('Gunakan 3 Juri untuk seluruh kelas Embu?');"
                    class="rounded-xl border px-3 py-3 text-xs font-black <?= $embuJudgeCount===3 ? 'border-emerald-600 bg-emerald-600 text-white' : 'border-slate-700 bg-slate-950 text-slate-300' ?>">
                3 JURI
            </button>
            <button type="submit" name="jumlah_juri_embu" value="5"
                    onclick="return confirm('Gunakan 5 Juri untuk seluruh kelas Embu?');"
                    class="rounded-xl border px-3 py-3 text-xs font-black <?= $embuJudgeCount===5 ? 'border-emerald-600 bg-emerald-600 text-white' : 'border-slate-700 bg-slate-950 text-slate-300' ?>">
                5 JURI
            </button>
        </form>
    </section>

    <form method="post" class="flex justify-end">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
        <input type="hidden" name="court_id" value="<?= $courtId ?>">
        <input type="hidden" name="action" value="reset_panel">
        <button
            onclick="return confirm('Pastikan pertandingan sudah SELESAI. Reset seluruh penugasan W1-W5 di Court <?= $courtId ?>? Wasit tetap berada di roster/cadangan dan dapat dipilih ulang.');"
            class="rounded-xl border border-rose-800/70 bg-rose-950/30 px-3 py-2 text-[10px] font-black uppercase tracking-wider text-rose-300 active:scale-95"
            title="Gunakan setelah pertandingan selesai untuk mengosongkan W1-W5 dan menyusun panel baru">
            RESET PANEL
        </button>
    </form>
    <?php else: ?>
    <div class="rounded-xl border border-amber-800/60 bg-amber-950/20 px-3 py-2.5 text-[10px] font-bold text-amber-300">ABRITASE · READ ONLY · Tidak dapat mengubah, reset, menukar, atau mengeluarkan Juri.</div>
    <?php endif; ?>

    <form method="post" id="batch-assignment-form" class="space-y-3">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
        <input type="hidden" name="court_id" value="<?= $courtId ?>">
        <input type="hidden" name="action" value="save_assignments">

        <section class="overflow-hidden rounded-2xl border border-slate-800 bg-slate-900">
            <div class="flex items-center justify-between border-b border-slate-800 px-3 py-2.5">
                <div>
                    <div class="text-xs font-black">PANEL W1-W5 <span class="text-violet-300">· EMBU <?= (int)$embuJudgeCount ?> JURI</span></div>
                    <div class="mt-0.5 text-[9px] text-slate-500">Dropdown W1-W<?= (int)$embuJudgeCount ?> selalu menunjukkan WASIT AKTIF SEKARANG. Jika ada pergantian terjadwal, nama pengganti ditampilkan terpisah sebagai BERIKUTNYA. Setelah penilaian mulai, perubahan normal berlaku pada partai berikutnya; gunakan GANTI SEKARANG hanya untuk pergantian darurat.</div>
                    <div class="mt-1 text-[8px] text-slate-600">Status LOGIN menunjukkan slot W1–W5 sudah terisi nama Wasit pada Panel Court.</div>
                </div>
                <div class="flex items-center gap-2">
                    <span id="panel-live-sync-badge" class="rounded-lg border border-slate-700 bg-slate-950 px-2 py-1 text-[8px] font-black text-slate-500">SYNC</span>
                    <?php
                        $activeFilled = 0;
                        foreach ($slots as $pCnt => $rCnt) {
                            if ((int)$pCnt <= (int)$embuJudgeCount && !empty($rCnt['wasit_id'])) $activeFilled++;
                        }
                    ?>
                    <span class="rounded-lg bg-emerald-500/10 px-2 py-1 text-[9px] font-black text-emerald-300"><?= $activeFilled ?>/<?= (int)$embuJudgeCount ?></span>
                </div>
            </div>

            <?php if ($rosterMessage !== ''): ?>
            <div class="border-b border-amber-900/40 bg-amber-950/20 px-3 py-2 text-[10px] font-bold text-amber-300">! <?= htmlspecialchars($rosterMessage) ?></div>
            <?php else: ?>
            <div class="border-b border-slate-800 bg-slate-950/30 px-3 py-1.5 text-[9px] text-slate-500">
                Pool Wasit: <?= count($wasitAll) ?> Wasit aktif · Dapat dipilih lintas Court
            </div>
            <?php endif; ?>

            <div class="divide-y divide-slate-800">
            <?php foreach ($slots as $pos=>$slot):
                if ((int)$pos > (int)$embuJudgeCount) continue;
                $old = (int)($slot['wasit_id'] ?? 0);
                $pending = (int)($slot['pending_wasit_id'] ?? 0);
                // V11: dropdown selalu mencerminkan WASIT AKTIF SEKARANG.
                // pending_wasit_id hanya ditampilkan sebagai BERIKUTNYA, tidak boleh
                // membuat operator mengira Wasit sudah aktif pada partai berjalan.
                $selectedId = $old;
                $selectId = 'wasit-slot-'.$pos;
                $activeName = trim((string)($slot['wasit_nama'] ?? ''));
                $loginInfo = $activeName !== '' ? panelLoginInfo($recentLogin, $activeName) : ['logged'=>false,'last'=>'','time'=>''];
            ?>
                <div class="p-2.5" data-panel-row="<?= (int)$pos ?>">
                    <div class="flex items-center gap-2">
                        <div class="flex h-11 w-12 flex-shrink-0 items-center justify-center rounded-xl border <?= $old ? 'border-emerald-800/70 bg-emerald-950/25 text-emerald-300' : 'border-slate-700 bg-slate-950 text-blue-300' ?> text-xs font-black">
                            W<?= $pos ?>
                        </div>

                        <select id="<?= $selectId ?>" data-panel-select="<?= (int)$pos ?>" name="wasit_slot[<?= $pos ?>]" <?= !$canManagePanel ? 'disabled' : ((int)$pos <= (int)$embuJudgeCount ? 'required' : '') ?> class="min-w-0 flex-1 rounded-xl border border-slate-700 bg-slate-950 px-3 py-2 font-bold text-white outline-none focus:border-blue-500">
                            <option value="">-- Pilih Wasit --</option>
                            <?php foreach ($wasitAll as $w):
                                $wid = (int)$w['id'];
                                $optionLabel = trim((string)$w['nama']);
                            ?>
                            <option value="<?= $wid ?>" <?= $wid === $selectedId ? 'selected' : '' ?>><?= htmlspecialchars($optionLabel) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
<?php if ($pending || $old): ?>
                    <div class="mt-3 ml-14 flex items-center gap-2 overflow-x-auto pb-1 whitespace-nowrap">
                        <!-- V16: slot berisi nama Wasit = LOGIN hijau -->
                        <?php if ($old): ?>
                            <span id="panel-active-status-<?= (int)$pos ?>"
                                  class="inline-flex min-h-[48px] flex-shrink-0 items-center justify-center gap-2 rounded-xl border border-emerald-700/80 bg-emerald-950/40 px-4 py-3 text-[10px] font-black uppercase tracking-wide text-emerald-300 shadow-sm">
                                <span class="h-2.5 w-2.5 rounded-full bg-emerald-400"></span>
                                LOGIN
                            </span>
                        <?php else: ?>
                            <span id="panel-active-status-<?= (int)$pos ?>"
                                  class="inline-flex min-h-[48px] flex-shrink-0 items-center justify-center gap-2 rounded-xl border border-amber-800/70 bg-amber-950/25 px-4 py-3 text-[10px] font-black uppercase tracking-wide text-amber-300 shadow-sm">
                                SLOT BELUM DIISI
                            </span>
                        <?php endif; ?>

                        <?php if ($old): ?>
                            <?php if ($canManagePanel): ?>
                            <?php if ((int)$pos === 1): ?>
                            <button type="button"
                                    onclick="openSwapPosisi(<?= (int)$pos ?>)"
                                    class="inline-flex min-h-[48px] flex-shrink-0 items-center justify-center gap-2 rounded-xl border border-cyan-700/80 bg-cyan-950/45 px-4 py-3 text-[11px] font-black uppercase tracking-wide text-cyan-200 shadow-sm active:scale-95"
                                    title="Tukar posisi W<?= (int)$pos ?> dengan W1-W5 lainnya">
                                ⇄ TUKAR POSISI
                            </button>
                            <?php endif; ?>

                            <button type="button"
                                    onclick="forceRemoveWasit(<?= (int)$pos ?>, <?= htmlspecialchars(json_encode($activeName, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8') ?>)"
                                    class="inline-flex min-h-[48px] flex-shrink-0 items-center justify-center gap-2 rounded-xl border border-rose-700/80 bg-rose-950/45 px-4 py-3 text-[11px] font-black uppercase tracking-wide text-rose-200 shadow-sm active:scale-95"
                                    title="Keluarkan paksa Wasit ini dari JURI <?= (int)$pos ?>">
                                KELUARKAN PAKSA
                            </button>

                            <?php if ($partaiAktif > 0): ?>
                            <button type="button"
                                    onclick="gantiWasitSekarang(<?= (int)$pos ?>, '<?= htmlspecialchars($selectId, ENT_QUOTES, 'UTF-8') ?>', <?= htmlspecialchars(json_encode($activeName, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8') ?>)"
                                    class="inline-flex min-h-[48px] flex-shrink-0 items-center justify-center gap-2 rounded-xl border border-orange-600/80 bg-orange-950/45 px-4 py-3 text-[11px] font-black uppercase tracking-wide text-orange-200 shadow-sm active:scale-95"
                                    title="Darurat: langsung ganti JURI <?= (int)$pos ?> pada partai yang sedang berjalan">
                                ⚡ Ganti Sekarang
                            </button>
                            <?php endif; ?>
                            <?php endif; ?>
                        <?php endif; ?>

                        <?php if ($pending): ?>
                        <span class="inline-flex items-center rounded-full border border-amber-800/70 bg-amber-950/35 px-2 py-1 text-[8px] font-black uppercase tracking-wide text-amber-300">
                            BERIKUTNYA (BELUM AKTIF) W<?= (int)$pos ?>: <?= htmlspecialchars((string)$slot['pending_nama']) ?>
                        </span>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
            </div>
        </section>

        <?php if ($canManagePanel): ?>
        <button type="submit"
                <?= !$rosterReady || count($wasitAll) < (int)$embuJudgeCount ? 'disabled' : '' ?>
                onclick="return confirm('Simpan penugasan W1-W<?= (int)$embuJudgeCount ?> untuk Court <?= $courtId ?>?');"
                class="w-full rounded-xl px-4 py-3 text-xs font-black uppercase tracking-wider shadow-lg <?= (!$rosterReady || count($wasitAll) < (int)$embuJudgeCount) ? 'cursor-not-allowed bg-slate-800 text-slate-600' : 'bg-emerald-600 text-white active:scale-[.99]' ?>">
            SIMPAN PENUGASAN
        </button>
        <?php else: ?>
        <div class="rounded-xl border border-slate-800 bg-slate-950 px-3 py-3 text-center text-[10px] font-black text-slate-400">MODE READ ONLY · Susunan W1-W5 hanya dapat dilihat.</div>
        <?php endif; ?>
        <?php if ($partaiAktif > 0 && $canManagePanel): ?>
        <div class="rounded-xl border border-amber-900/50 bg-amber-950/20 px-3 py-2 text-[9px] font-bold text-amber-300">
            Partai sedang aktif. Jika penilaian belum dimulai, perubahan W1-W5 langsung tersinkron ke Panel Panitera. Jika nilai sudah masuk, perubahan normal diamankan untuk partai berikutnya.
        </div>
        <?php endif; ?>
    </form>

    <!-- SWAP POSISI W1-W5 V1 -->
    <form method="post" id="swap-posisi-form" class="hidden">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
        <input type="hidden" name="court_id" value="<?= $courtId ?>">
        <input type="hidden" name="action" value="swap_positions">
        <input type="hidden" name="from_pos" id="swap-from-pos" value="">
        <input type="hidden" name="to_pos" id="swap-to-pos" value="">
    </form>

    <div id="swap-posisi-modal" class="hidden fixed inset-0 z-50 items-center justify-center bg-slate-950/80 p-4" role="dialog" aria-modal="true" aria-labelledby="swap-posisi-title">
        <div class="w-full max-w-md rounded-2xl border border-cyan-800/60 bg-slate-900 p-4 shadow-2xl">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <div class="text-[9px] font-black uppercase tracking-[.18em] text-cyan-400">Tukar Posisi Panel</div>
                    <h2 id="swap-posisi-title" class="mt-1 text-base font-black text-white">Pilih posisi pengganti</h2>
                    <p id="swap-posisi-current" class="mt-1 text-[10px] text-slate-400"></p>
                </div>
                <button type="button" onclick="closeSwapPosisi()" class="flex h-10 w-10 items-center justify-center rounded-xl border border-slate-700 bg-slate-950 text-slate-300" aria-label="Tutup">×</button>
            </div>
            <label for="swap-target-select" class="mt-4 block text-[9px] font-black uppercase tracking-wider text-slate-500">Tukar dengan</label>
            <select id="swap-target-select" class="mt-1 w-full rounded-xl border border-slate-700 bg-slate-950 px-3 py-3 text-base font-bold text-white outline-none focus:border-cyan-500"></select>
            <div class="mt-3 rounded-xl border border-slate-800 bg-slate-950/60 px-3 py-2 text-[9px] leading-relaxed text-slate-400">
                Jika penilaian belum dimulai, posisi langsung bertukar. Jika nilai sudah berjalan, pertukaran otomatis berlaku mulai partai berikutnya. Nilai pertandingan tidak dihapus.
            </div>
            <div class="mt-4 grid grid-cols-2 gap-2">
                <button type="button" onclick="closeSwapPosisi()" class="rounded-xl border border-slate-700 bg-slate-950 px-3 py-3 text-xs font-black text-slate-300">BATAL</button>
                <button type="button" onclick="submitSwapPosisi()" class="rounded-xl bg-cyan-600 px-3 py-3 text-xs font-black text-white active:scale-[.99]">TUKAR POSISI</button>
            </div>
        </div>
    </div>

    <!-- FORCE REMOVE V2: form mandiri agar tidak menumpuk form di dalam batch assignment -->
    <form method="post" id="force-remove-form" class="hidden">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
        <input type="hidden" name="court_id" value="<?= $courtId ?>">
        <input type="hidden" name="action" value="force_remove">
        <input type="hidden" name="posisi_juri" id="force-remove-posisi" value="">
    </form>

    <!-- GANTI SEKARANG V3: jalur darurat, tidak mengubah perilaku Simpan Penugasan normal -->
    <form method="post" id="ganti-sekarang-form" class="hidden">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
        <input type="hidden" name="court_id" value="<?= $courtId ?>">
        <input type="hidden" name="action" value="assign">
        <input type="hidden" name="mode" value="now">
        <input type="hidden" name="posisi_juri" id="ganti-sekarang-posisi" value="">
        <input type="hidden" name="new_wasit_id" id="ganti-sekarang-wasit" value="">
    </form>

    <section class="rounded-2xl border border-slate-800 bg-slate-900 p-3">
        <div class="flex items-center justify-between gap-2">
            <div class="text-xs font-black">POOL WASIT BELUM DIPAKAI DI COURT INI</div>
            <span class="rounded-lg bg-slate-950 px-2 py-1 text-[9px] font-black text-slate-400"><?= count($reserveNames) ?> ORANG</span>
        </div>
        <?php if ($reserveNames): ?>
        <div class="mt-2 flex flex-wrap gap-1.5">
            <?php foreach ($reserveNames as $name):
                $reserveLogin = panelLoginInfo($recentLogin, (string)$name);
            ?>
            <span class="inline-flex items-center gap-1.5 rounded-lg border border-slate-800 bg-slate-950 px-2 py-1.5 text-[10px] font-bold text-slate-300">
                <?= htmlspecialchars($name) ?>
                <?php if (!empty($reserveLogin['logged'])): ?>
                    <span class="rounded-full bg-emerald-500/10 px-1.5 py-0.5 text-[7px] font-black text-emerald-300" title="Login terakhir <?= htmlspecialchars((string)$reserveLogin['last']) ?>">LOGIN</span>
                <?php else: ?>
                    <span class="rounded-full bg-slate-800 px-1.5 py-0.5 text-[7px] font-black text-slate-500">BELUM</span>
                <?php endif; ?>
            </span>
            <?php endforeach; ?>
        </div>
        <?php else: ?>
        <div class="mt-2 text-[10px] text-slate-500">Tidak ada wasit cadangan.</div>
        <?php endif; ?>
    </section>

    <details class="rounded-2xl border border-slate-800 bg-slate-900">
        <summary class="cursor-pointer list-none px-3 py-3 text-xs font-black text-slate-300">RIWAYAT PERGANTIAN <span class="ml-1 text-[9px] font-normal text-slate-600">(20 terbaru)</span></summary>
        <div class="border-t border-slate-800 divide-y divide-slate-800">
            <?php foreach ($history as $h): ?>
            <div class="px-3 py-2.5">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <div class="text-[10px] font-black text-blue-300">W<?= (int)$h['posisi_juri'] ?> &middot; <?= htmlspecialchars((string)$h['action']) ?></div>
                        <div class="mt-0.5 truncate text-[11px] font-bold text-white"><?= htmlspecialchars((string)($h['old_wasit_nama'] ?: '-')) ?> &rarr; <?= htmlspecialchars((string)($h['new_wasit_nama'] ?: '-')) ?></div>
                    </div>
                    <div class="flex-shrink-0 text-right text-[8px] text-slate-600"><?= htmlspecialchars((string)$h['created_at']) ?></div>
                </div>
            </div>
            <?php endforeach; ?>
            <?php if (!$history): ?><div class="px-3 py-5 text-center text-[10px] text-slate-500">Belum ada riwayat pergantian.</div><?php endif; ?>
        </div>
    </details>

</main>

<script>
function mkWasitPasswordFields() {
    const sel = document.getElementById('login-password-mode');
    if (!sel) return;
    ['default','global','individual'].forEach(mode => {
        const el = document.getElementById('login-password-'+mode);
        if (!el) return;
        el.hidden = sel.value !== mode;
        el.querySelectorAll('input').forEach(input => { input.disabled = el.hidden; });
    });
}
mkWasitPasswordFields();
const panelSwapData = <?= json_encode($panelSwapData, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) ?>;
let swapFromPos = 0;

function openSwapPosisi(posisi) {
    const modal = document.getElementById('swap-posisi-modal');
    const select = document.getElementById('swap-target-select');
    const current = document.getElementById('swap-posisi-current');
    if (!modal || !select || !current) return;

    const from = panelSwapData[String(posisi)] || panelSwapData[posisi];
    if (!from) {
        alert('Wasit aktif pada posisi tersebut belum tersedia.');
        return;
    }

    swapFromPos = Number(posisi || 0);
    current.textContent = 'W' + swapFromPos + ' · ' + String(from.nama || '-');
    select.replaceChildren();

    Object.keys(panelSwapData)
        .map(Number)
        .sort((a,b) => a-b)
        .forEach(function(targetPos) {
            if (targetPos === swapFromPos) return;
            const row = panelSwapData[String(targetPos)] || panelSwapData[targetPos];
            if (!row) return;
            const opt = document.createElement('option');
            opt.value = String(targetPos);
            opt.textContent = 'W' + targetPos + ' · ' + String(row.nama || '-');
            select.appendChild(opt);
        });

    if (!select.options.length) {
        alert('Tidak ada posisi Juri lain yang dapat ditukar.');
        return;
    }
    modal.classList.remove('hidden');
    modal.classList.add('flex');
    select.focus();
}

function closeSwapPosisi() {
    const modal = document.getElementById('swap-posisi-modal');
    if (!modal) return;
    modal.classList.add('hidden');
    modal.classList.remove('flex');
    swapFromPos = 0;
}

function submitSwapPosisi() {
    const form = document.getElementById('swap-posisi-form');
    const select = document.getElementById('swap-target-select');
    const fromInp = document.getElementById('swap-from-pos');
    const toInp = document.getElementById('swap-to-pos');
    if (!form || !select || !fromInp || !toInp || !swapFromPos) return;
    const toPos = Number(select.value || 0);
    if (!toPos || toPos === swapFromPos) {
        alert('Pilih posisi Juri yang berbeda.');
        return;
    }
    const from = panelSwapData[String(swapFromPos)] || panelSwapData[swapFromPos];
    const to = panelSwapData[String(toPos)] || panelSwapData[toPos];
    const pesan = 'Tukar posisi?\n\nW' + swapFromPos + ': ' + String(from?.nama || '-') +
        '\nW' + toPos + ': ' + String(to?.nama || '-') +
        '\n\nKeduanya akan saling berpindah posisi. Jika penilaian sudah berjalan, pertukaran akan berlaku otomatis pada partai berikutnya.';
    if (!window.confirm(pesan)) return;
    fromInp.value = String(swapFromPos);
    toInp.value = String(toPos);
    form.submit();
}

function gantiWasitSekarang(posisi, selectId, namaAktif) {
    const select = document.getElementById(selectId);
    const form = document.getElementById('ganti-sekarang-form');
    const inpPos = document.getElementById('ganti-sekarang-posisi');
    const inpWasit = document.getElementById('ganti-sekarang-wasit');
    if (!select || !form || !inpPos || !inpWasit) return;

    const newId = String(select.value || '').trim();
    const newName = select.options[select.selectedIndex] ? String(select.options[select.selectedIndex].textContent || '').trim() : '';
    if (!newId) {
        alert('Pilih Wasit pengganti terlebih dahulu.');
        return;
    }
    if (newId === String((panelSwapData[String(posisi)] || {}).wasit_id || '')) {
        alert(newName + ' sudah menjadi JURI ' + posisi + ' yang aktif.');
        return;
    }

    const pesan =
        'GANTI SEKARANG JURI ' + posisi + '?\n\n' +
        'AKTIF: ' + (namaAktif || '-') + '\n' +
        'PENGGANTI: ' + (newName || '-') + '\n\n' +
        'Gunakan hanya untuk pergantian darurat saat partai berjalan. ' +
        'Panel Panitera akan berubah otomatis dan nilai sementara slot Juri lama pada sudut aktif akan dibersihkan.';
    if (!window.confirm(pesan)) return;

    inpPos.value = String(posisi || '');
    inpWasit.value = newId;
    form.submit();
}

function forceRemoveWasit(posisi, nama) {
    const namaAman = String(nama || 'Wasit');
    const pesan =
        'KELUARKAN PAKSA ' + namaAman + ' dari JURI ' + posisi + '?\n\n' +
        'Gunakan bila HP/perangkat Wasit mati, rusak, atau harus segera diganti.\n' +
        'Slot JURI akan langsung dikosongkan.\n' +
        'Jika partai sedang aktif, nilai sementara pada slot tersebut akan dibersihkan agar Wasit pengganti dapat menilai dari awal.\n' +
        'Nilai yang sudah DISAHKAN tidak akan dihapus.';

    if (!window.confirm(pesan)) return;

    const form = document.getElementById('force-remove-form');
    const pos = document.getElementById('force-remove-posisi');
    if (!form || !pos) return;
    pos.value = String(posisi || '');
    form.submit();
}


// ============================================================
// V13 SMOOTH LIVE SLOT SYNC + MATCH CONTEXT
// ============================================================
let panelAssignmentDirty = false;
let panelLiveSyncTimer = null;
let panelLiveSyncBusy = false;
let panelLastSignature = '';

function setPanelSyncBadge(state, text) {
    const el = document.getElementById('panel-live-sync-badge');
    if (!el) return;
    el.textContent = text || 'LIVE';
    el.className = 'rounded-lg border px-2 py-1 text-[8px] font-black ' + (
        state === 'ok'
            ? 'border-emerald-800 bg-emerald-950/30 text-emerald-300'
            : state === 'error'
                ? 'border-rose-800 bg-rose-950/30 text-rose-300'
                : 'border-slate-700 bg-slate-950 text-slate-500'
    );
}

function updatePanelMatchContext(ctx) {
    const wrap = document.getElementById('panel-match-context');
    const indicator = document.getElementById('panel-match-indicator');
    const label = document.getElementById('panel-match-label');
    const category = document.getElementById('panel-match-category');
    const participant = document.getElementById('panel-match-participant');
    if (!wrap || !indicator || !label || !category || !participant) return;

    const active = !!(ctx && ctx.active);
    const hasSession = !!(ctx && ctx.has_session);
    const kategori = String((ctx && ctx.kategori) || '').trim();
    const nama = String((ctx && ctx.nama) || '').trim();
    const kontingen = String((ctx && ctx.kontingen) || '').trim();
    const tipe = String((ctx && ctx.session_type) || '').trim().toUpperCase();
    const state = String((ctx && ctx.state) || '').trim().toLowerCase();
    const pid = Number((ctx && ctx.peserta_id) || 0);

    wrap.className = 'rounded-2xl border p-3 ' + (
        active ? 'border-blue-800/70 bg-blue-950/25' : 'border-slate-800 bg-slate-900'
    );

    indicator.textContent = active ? '●' : '○';
    indicator.className = 'mt-0.5 flex h-9 w-9 flex-shrink-0 items-center justify-center rounded-xl text-base ' + (
        active ? 'bg-blue-500/15 text-blue-300' : 'bg-slate-950 text-slate-500'
    );

    label.textContent = hasSession
        ? (active ? 'SEDANG MENILAI' : 'PENUGASAN KELAS SAAT INI')
        : 'PENUGASAN PANEL COURT';
    label.className = 'text-[9px] font-black uppercase tracking-[.16em] ' + (
        hasSession ? 'text-blue-300' : 'text-slate-500'
    );

    if (hasSession) {
        category.textContent = kategori || ('Pertandingan #' + pid);
        const namaBersih = nama || ('Peserta #' + pid);
        const suffixKontingen = kontingen && !namaBersih.toLowerCase().includes(kontingen.toLowerCase())
            ? ' · ' + kontingen : '';
        participant.textContent = (tipe ? tipe + ' · ' : '') + namaBersih + suffixKontingen;
    } else {
        category.textContent = 'Menunggu pertandingan berikutnya';
        participant.textContent =
            'W1–W5 berlaku untuk Court <?= (int)$courtId ?> sampai Koordinator mengubah penugasan. ' +
            'Saat PANGGIL KE MATRAS ditekan, kelas aktif akan muncul otomatis di sini.';
    }
}

async function syncPanelSlotsFromServer(force = false) {
    if (panelLiveSyncBusy) return;
    if (!force && panelAssignmentDirty) return;
    if (!force && document.hidden) return;

    const activeEl = document.activeElement;
    if (!force && activeEl && activeEl.matches && activeEl.matches('select[name^="wasit_slot["]')) return;

    panelLiveSyncBusy = true;

    try {
        const url = new URL('panel_wasit.php', window.location.href);
        url.searchParams.set('action', 'panel_slot_snapshot');
        url.searchParams.set('court_id', '<?= (int)$courtId ?>');
        url.searchParams.set('_', Date.now());

        const res = await fetch(url.toString(), {
            method: 'GET',
            cache: 'no-store',
            credentials: 'same-origin'
        });
        const data = await res.json();

        if (!data || data.status !== 'success' || !Array.isArray(data.panel)) {
            throw new Error('Snapshot panel tidak valid.');
        }

        const compact = {
            panel: data.panel.map(row => ({
                posisi: Number(row.posisi || 0),
                wasit_id: Number(row.wasit_id || 0),
                nama: String(row.nama || ''),
                pending_wasit_id: Number(row.pending_wasit_id || 0),
                pending_nama: String(row.pending_nama || ''),
                assignment_version: Number(row.assignment_version || 0)
            })),
            match_context: {
                active: !!(data.match_context && data.match_context.active),
                has_session: !!(data.match_context && data.match_context.has_session),
                peserta_id: Number((data.match_context && data.match_context.peserta_id) || 0),
                kategori: String((data.match_context && data.match_context.kategori) || ''),
                nama: String((data.match_context && data.match_context.nama) || ''),
                kontingen: String((data.match_context && data.match_context.kontingen) || ''),
                session_type: String((data.match_context && data.match_context.session_type) || ''),
                state: String((data.match_context && data.match_context.state) || '')
            }
        };

        const signature = JSON.stringify(compact);

        if (!force && signature === panelLastSignature) {
            setPanelSyncBadge('ok', 'LIVE');
            return;
        }
        panelLastSignature = signature;

        let panelChanged = false;

        data.panel.forEach(row => {
            const pos = Number(row.posisi || 0);
            if (!pos) return;

            const sel = document.querySelector(`select[data-panel-select="${pos}"]`);
            const status = document.getElementById(`panel-active-status-${pos}`);
            const wid = String(Number(row.wasit_id || 0));
            const nama = String(row.nama || '').trim();

            if (sel) {
                const currentValue = String(sel.value || '');

                if (wid !== '0' && !Array.from(sel.options).some(o => String(o.value) === wid)) {
                    const opt = document.createElement('option');
                    opt.value = wid;
                    opt.textContent = nama || ('Wasit ID ' + wid);
                    sel.appendChild(opt);
                }

                const targetValue = wid === '0' ? '' : wid;
                if (currentValue !== targetValue) {
                    sel.value = targetValue;
                    panelChanged = true;
                }
            }

            // V15: status login sepenuhnya ditentukan server-side.
            // Polling assignment tidak menimpa badge LOGIN / LOGIN.
            // Badge akan diperbarui saat reload/focus berikutnya jika session login berubah.
        });

        updatePanelMatchContext(data.match_context || {});

        if (panelChanged && typeof window.refreshPanelWasitOptions === 'function') {
            window.refreshPanelWasitOptions();
        }

        setPanelSyncBadge('ok', 'LIVE');
    } catch (e) {
        setPanelSyncBadge('error', 'SYNC !');
    } finally {
        panelLiveSyncBusy = false;
    }
}

document.querySelectorAll('select[name^="wasit_slot["]').forEach(sel => {
    // V17.3: sejak operator mulai membuka dropdown, polling tidak boleh
    // mengembalikan pilihan ke snapshot server lama.
    const lockSelection = () => { panelAssignmentDirty = true; };
    sel.addEventListener('pointerdown', lockSelection);
    sel.addEventListener('focus', lockSelection);
    sel.addEventListener('change', lockSelection);
});

const batchFormLive = document.getElementById('batch-assignment-form');
if (batchFormLive) {
    batchFormLive.addEventListener('submit', () => {
        // Tetap lock sampai navigasi POST benar-benar terjadi.
        panelAssignmentDirty = true;
    });
}

document.addEventListener('visibilitychange', () => {
    if (!document.hidden) syncPanelSlotsFromServer(true);
});
window.addEventListener('focus', () => syncPanelSlotsFromServer(true));

syncPanelSlotsFromServer(true);
panelLiveSyncTimer = setInterval(() => syncPanelSlotsFromServer(false), 5000);


// PANEL WASIT BATCH ASSIGN V1.1
// Nama Wasit yang sudah dipilih pada satu slot tidak ditampilkan pada slot lain.
(function () {
    const form = document.getElementById('batch-assignment-form');
    if (!form) return;

    const selects = Array.from(form.querySelectorAll('select[name^="wasit_slot["]'));
    if (!selects.length) return;

    // Simpan katalog roster dari HTML awal satu kali.
    const roster = Array.from(selects[0].options)
        .filter(opt => opt.value !== '')
        .map(opt => ({ value: String(opt.value), label: opt.textContent || '' }));

    function refreshWasitOptions() {
        const currentValues = new Map();
        selects.forEach(sel => currentValues.set(sel, String(sel.value || '')));

        selects.forEach(sel => {
            const ownValue = currentValues.get(sel) || '';
            const usedElsewhere = new Set(
                selects
                    .filter(other => other !== sel)
                    .map(other => currentValues.get(other) || '')
                    .filter(Boolean)
            );

            const frag = document.createDocumentFragment();
            const blank = document.createElement('option');
            blank.value = '';
            blank.textContent = '-- Pilih Wasit --';
            frag.appendChild(blank);

            roster.forEach(item => {
                if (usedElsewhere.has(item.value) && item.value !== ownValue) return;
                const opt = document.createElement('option');
                opt.value = item.value;
                opt.textContent = item.label;
                if (item.value === ownValue) opt.selected = true;
                frag.appendChild(opt);
            });

            sel.replaceChildren(frag);
            sel.value = ownValue;
        });
    }

    window.refreshPanelWasitOptions = refreshWasitOptions;
    selects.forEach(sel => sel.addEventListener('change', refreshWasitOptions));
    refreshWasitOptions();

    // Pengaman UX sebelum submit; backend tetap melakukan validasi final.
    form.addEventListener('submit', function (e) {
        const requiredCount = <?= (int)$embuJudgeCount ?>;
        const requiredSelects = selects.filter((sel, idx) => idx < requiredCount);
        const requiredValues = requiredSelects.map(sel => String(sel.value || '')).filter(Boolean);
        const allValues = selects.map(sel => String(sel.value || '')).filter(Boolean);

        if (requiredValues.length !== requiredCount) {
            e.preventDefault();
            alert('Lengkapi penugasan W1 sampai W' + requiredCount + ' terlebih dahulu.');
            return;
        }
        if ((new Set(allValues)).size !== allValues.length) {
            e.preventDefault();
            alert('Satu Wasit tidak boleh ditugaskan pada lebih dari satu posisi Juri.');
        }
    });
})();
</script>
</body>
</html>
