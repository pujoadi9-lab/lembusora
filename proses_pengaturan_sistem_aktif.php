<?php
/**
 * ============================================================
 * MASSKENSHI V58
 * PROSES PENGATURAN SISTEM PERTANDINGAN AKTIF
 * ============================================================
 *
 * Menyimpan:
 * - Sistem default Randori
 * - Mode Embu AUTO / MANUAL
 * - Sistem Embu manual
 *
 * Pengaturan ini menjadi sumber utama bagi:
 * - Manajemen Kelas
 * - Drawing
 *
 * TIDAK mengubah kelas yang sudah memiliki snapshot.
 * ============================================================
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once 'auth_check.php';
require_once 'config.php';
require_once 'aturan_sistem_aktif.php';


/**
 * ------------------------------------------------------------
 * VALIDASI LOGIN
 * ------------------------------------------------------------
 */
if (
    !isset($_SESSION['admin_logged_in']) ||
    $_SESSION['admin_logged_in'] !== true
) {
    header('Location: login_admin.php');
    exit;
}


/**
 * ------------------------------------------------------------
 * HANYA POST
 * ------------------------------------------------------------
 */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {

    $_SESSION['notif_pesan'] =
        'Metode penyimpanan pengaturan tidak valid.';

    $_SESSION['notif_tipe'] = 'gagal';

    header('Location: pengaturan_pertandingan.php');
    exit;
}


/**
 * ------------------------------------------------------------
 * VALIDASI CSRF
 * ------------------------------------------------------------
 */
$csrfPost = (string)($_POST['csrf_token'] ?? '');
$csrfSession = (string)($_SESSION['csrf_token'] ?? '');

if (
    $csrfSession === '' ||
    $csrfPost === '' ||
    !hash_equals($csrfSession, $csrfPost)
) {

    $_SESSION['notif_pesan'] =
        'Token keamanan tidak valid. Silakan muat ulang halaman.';

    $_SESSION['notif_tipe'] = 'gagal';

    header('Location: pengaturan_pertandingan.php');
    exit;
}


/**
 * ------------------------------------------------------------
 * AMBIL INPUT
 * ------------------------------------------------------------
 */

$sistemRandori = trim(
    (string)($_POST['rule_sistem_randori'] ?? '')
);

$modeEmbu = strtoupper(trim(
    (string)($_POST['rule_sistem_embu_mode'] ?? 'AUTO_PESERTA')
));

$sistemEmbuManual = trim(
    (string)($_POST['rule_sistem_embu_manual'] ?? '')
);


/**
 * ------------------------------------------------------------
 * VALIDASI RANDORI
 * ------------------------------------------------------------
 */

$randoriAllowed = [
    'Sistem Gugur (Single Elimination)',
    'Double Eliminasi'
];

$sistemRandori = mkV58NormalizeSistem(
    $sistemRandori
);

if (!in_array(
    $sistemRandori,
    $randoriAllowed,
    true
)) {

    $_SESSION['notif_pesan'] =
        'Sistem pertandingan Randori tidak valid.';

    $_SESSION['notif_tipe'] = 'gagal';

    header('Location: pengaturan_pertandingan.php');
    exit;
}


/**
 * ------------------------------------------------------------
 * VALIDASI MODE EMBU
 * ------------------------------------------------------------
 */

$embuModeAllowed = [
    'AUTO_PESERTA',
    'MANUAL'
];

if (!in_array(
    $modeEmbu,
    $embuModeAllowed,
    true
)) {

    $modeEmbu = 'AUTO_PESERTA';
}


/**
 * ------------------------------------------------------------
 * VALIDASI EMBU MANUAL
 * ------------------------------------------------------------
 */

$embuAllowed = [
    'Babak Penyisihan (Pool)',
    'Babak 1 Babak 2 (Non Pool)',
    'Double Eliminasi',
    '1 x Main'
];

$sistemEmbuManual = mkV58NormalizeSistem(
    $sistemEmbuManual
);

if (
    $modeEmbu === 'MANUAL' &&
    !in_array(
        $sistemEmbuManual,
        $embuAllowed,
        true
    )
) {

    $_SESSION['notif_pesan'] =
        'Sistem pertandingan Embu manual tidak valid.';

    $_SESSION['notif_tipe'] = 'gagal';

    header('Location: pengaturan_pertandingan.php');
    exit;
}


/**
 * Kalau AUTO, tetap simpan nilai manual terakhir.
 * Jadi bila nanti user beralih kembali ke MANUAL,
 * pilihan sebelumnya tidak hilang.
 */
if ($sistemEmbuManual === '') {
    $sistemEmbuManual =
        'Babak 1 Babak 2 (Non Pool)';
}


/**
 * ------------------------------------------------------------
 * SIMPAN
 * ------------------------------------------------------------
 */

try {

    $pdo->beginTransaction();


    /**
     * RANDORI
     */
    mkV58SetSetting(
        $pdo,
        'rule_sistem_randori',
        $sistemRandori
    );


    /**
     * EMBU MODE
     */
    mkV58SetSetting(
        $pdo,
        'rule_sistem_embu_mode',
        $modeEmbu
    );


    /**
     * EMBU MANUAL
     */
    mkV58SetSetting(
        $pdo,
        'rule_sistem_embu_manual',
        $sistemEmbuManual
    );


    /**
     * --------------------------------------------------------
     * KOMPATIBILITAS DENGAN config_sistem_kejuaraan LAMA
     * --------------------------------------------------------
     *
     * Kita pertahankan tabel lama karena beberapa modul lama
     * MassKenshi masih mungkin membacanya.
     *
     * Tetapi sumber aturan utama V58 tetap pengaturan_sistem.
     */
    try {

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS config_sistem_kejuaraan
            (
                id INT AUTO_INCREMENT PRIMARY KEY,
                jenis_lomba VARCHAR(50),
                sistem_default VARCHAR(100)
            )
        ");


        /**
         * RANDORI LEGACY
         */
        $stmt = $pdo->prepare("
            SELECT id
            FROM config_sistem_kejuaraan
            WHERE LOWER(TRIM(jenis_lomba)) = 'randori'
            LIMIT 1
        ");

        $stmt->execute();

        $randoriLegacyId = $stmt->fetchColumn();

        if ($randoriLegacyId) {

            $stmt = $pdo->prepare("
                UPDATE config_sistem_kejuaraan
                SET sistem_default = ?
                WHERE id = ?
            ");

            $stmt->execute([
                $sistemRandori,
                $randoriLegacyId
            ]);

        } else {

            $stmt = $pdo->prepare("
                INSERT INTO config_sistem_kejuaraan
                (
                    jenis_lomba,
                    sistem_default
                )
                VALUES
                (
                    'Randori',
                    ?
                )
            ");

            $stmt->execute([
                $sistemRandori
            ]);
        }


        /**
         * EMBU LEGACY
         *
         * Bila AUTO, nilai legacy hanya fallback.
         * Rule jumlah peserta tetap ditentukan oleh V58.
         */
        $embuLegacyValue =
            $modeEmbu === 'AUTO_PESERTA'
            ? 'Babak 1 Babak 2 (Non Pool)'
            : $sistemEmbuManual;


        $stmt = $pdo->prepare("
            SELECT id
            FROM config_sistem_kejuaraan
            WHERE LOWER(TRIM(jenis_lomba)) = 'embu'
            LIMIT 1
        ");

        $stmt->execute();

        $embuLegacyId = $stmt->fetchColumn();

        if ($embuLegacyId) {

            $stmt = $pdo->prepare("
                UPDATE config_sistem_kejuaraan
                SET sistem_default = ?
                WHERE id = ?
            ");

            $stmt->execute([
                $embuLegacyValue,
                $embuLegacyId
            ]);

        } else {

            $stmt = $pdo->prepare("
                INSERT INTO config_sistem_kejuaraan
                (
                    jenis_lomba,
                    sistem_default
                )
                VALUES
                (
                    'Embu',
                    ?
                )
            ");

            $stmt->execute([
                $embuLegacyValue
            ]);
        }

    } catch (Throwable $legacyException) {

        /**
         * Jangan batalkan pengaturan V58 hanya karena
         * tabel legacy bermasalah.
         */
    }


    $pdo->commit();


    /**
     * --------------------------------------------------------
     * NOTIFIKASI
     * --------------------------------------------------------
     */

    if ($modeEmbu === 'AUTO_PESERTA') {

        $embuInfo =
            'Embu otomatis berdasarkan jumlah peserta.';

    } else {

        $embuInfo =
            'Embu menggunakan sistem manual: ' .
            $sistemEmbuManual . '.';
    }


    $_SESSION['notif_pesan'] =
        'Sistem Pertandingan Aktif berhasil disimpan. ' .
        'Randori: ' .
        $sistemRandori .
        '. ' .
        $embuInfo;


    $_SESSION['notif_tipe'] = 'sukses';


} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }


    $_SESSION['notif_pesan'] =
        'Gagal menyimpan Sistem Pertandingan Aktif: ' .
        $e->getMessage();


    $_SESSION['notif_tipe'] = 'gagal';
}


/**
 * ------------------------------------------------------------
 * KEMBALI KE PENGATURAN
 * ------------------------------------------------------------
 */
header('Location: pengaturan_pertandingan.php');
exit;