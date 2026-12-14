<?php
/**
 * MASSKENSHI V58
 * proses_pengaturan_eligibility.php
 *
 * V77 SAFE GUARD:
 * - menyimpan konfigurasi yang digunakan By Name + Finalisasi
 * - transaction + invalidasi finalisasi hanya bila rule benar-benar berubah
 * - detail error hanya ke server log
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/config.php';

if (
    empty($_SESSION['admin_logged_in'])
    ||
    $_SESSION['admin_logged_in'] !== true
) {
    header('Location: login_admin.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: pengaturan_eligibility.php');
    exit;
}

$csrfSession = (string)($_SESSION['eligibility_csrf'] ?? '');
$csrfInput = (string)($_POST['csrf_token'] ?? '');

if (
    $csrfSession === ''
    ||
    $csrfInput === ''
    ||
    !hash_equals($csrfSession, $csrfInput)
) {
    $_SESSION['notif_pesan'] =
        'Token keamanan tidak valid atau kedaluwarsa.';

    $_SESSION['notif_tipe'] =
        'gagal';

    header('Location: pengaturan_eligibility.php');
    exit;
}

function nullableInt($value, int $min, int $max): ?int {
    if ($value === null || $value === '') {
        return null;
    }

    $n = filter_var($value, FILTER_VALIDATE_INT);

    if ($n === false || $n < $min || $n > $max) {
        return null;
    }

    return (int)$n;
}

function nullableText($value, int $maxLen = 255): ?string {
    $v = trim((string)$value);

    if ($v === '') {
        return null;
    }

    return mb_substr($v, 0, $maxLen);
}

$action =
    trim(
        (string)(
            $_POST['action']
            ??
            ''
        )
    );

function validDateYmd(?string $value): bool
{
    $value = trim((string)$value);
    if ($value === '') return false;
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $d !== false && $d->format('Y-m-d') === $value;
}


function eligibilityStateHash(PDO $pdo): string
{
    $global = [];
    $rules = [];
    try {
        $st = $pdo->query("SELECT id,enabled,mode_klasifikasi,tanggal_acuan_mode,tanggal_acuan_tetap,tanggal_kejuaraan,allow_age_up_default,allow_age_down_default,require_main_age_member_default,require_edu_verified_default FROM config_eligibility_kejuaraan WHERE id = 1 LIMIT 1");
        $global = $st ? ($st->fetch(PDO::FETCH_ASSOC) ?: []) : [];
    } catch (Throwable $e) {
        $global = [];
    }
    try {
        $st = $pdo->query("SELECT kelas_id,enabled,mode_klasifikasi,usia_min,usia_max,kelas_sekolah_min,kelas_sekolah_max,jenjang_pendidikan_rule,require_edu_verified,allow_age_up,allow_age_down,require_main_age_member,gender_rule,tingkatan_min,tingkatan_max,status_rule,catatan FROM kelas_eligibility_rule ORDER BY kelas_id ASC");
        $rules = $st ? ($st->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
    } catch (Throwable $e) {
        $rules = [];
    }
    return hash('sha256', json_encode([$global, $rules], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}

function tableExistsEligibility(PDO $pdo, string $table): bool
{
    try {
        $st = $pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?");
        $st->execute([$table]);
        return (int)$st->fetchColumn() > 0;
    } catch (Throwable $e) {
        return false;
    }
}

$eligibilityHashBefore = eligibilityStateHash($pdo);
$ownTransaction = false;

try {
    if (!$pdo->inTransaction()) {
        $pdo->beginTransaction();
        $ownTransaction = true;
    }

    if ($action === 'save_global') {

        $enabled =
            (int)($_POST['enabled'] ?? 0) === 1
            ? 1
            : 0;

        $mode =
            strtoupper(
                trim(
                    (string)(
                        $_POST['mode_klasifikasi']
                        ??
                        'USIA'
                    )
                )
            );

        if (
            !in_array(
                $mode,
                [
                    'USIA',
                    'EDU',
                    'USIA_EDU'
                ],
                true
            )
        ) {
            $mode = 'USIA';
        }


        $tanggalMode =
            strtoupper(
                trim(
                    (string)(
                        $_POST['tanggal_acuan_mode']
                        ??
                        'TANGGAL_KEJUARAAN'
                    )
                )
            );

        if (
            !in_array(
                $tanggalMode,
                [
                    'TANGGAL_KEJUARAAN',
                    'TANGGAL_TETAP'
                ],
                true
            )
        ) {
            $tanggalMode =
                'TANGGAL_KEJUARAAN';
        }


        $tanggalTetap =
            trim(
                (string)(
                    $_POST['tanggal_acuan_tetap']
                    ??
                    ''
                )
            );

        if ($tanggalMode !== 'TANGGAL_TETAP') {
            $tanggalTetap = null;

        } elseif ($tanggalTetap === '') {
            throw new RuntimeException(
                'Tanggal acuan tetap wajib diisi.'
            );
        }

        if ($tanggalTetap !== null && !validDateYmd($tanggalTetap)) {
            throw new RuntimeException('Format tanggal acuan tetap tidak valid.');
        }

        $tanggalKejuaraan = trim((string)($_POST['tanggal_kejuaraan'] ?? ''));
        if ($tanggalMode === 'TANGGAL_KEJUARAAN') {
            if ($tanggalKejuaraan === '') {
                throw new RuntimeException('Tanggal kejuaraan wajib diisi untuk Acuan Usia = Tanggal Kejuaraan.');
            }
            if (!validDateYmd($tanggalKejuaraan)) {
                throw new RuntimeException('Format tanggal kejuaraan tidak valid.');
            }
        } elseif ($tanggalKejuaraan === '') {
            $tanggalKejuaraan = null;
        } elseif (!validDateYmd($tanggalKejuaraan)) {
            throw new RuntimeException('Format tanggal kejuaraan tidak valid.');
        }



        $allowUp =
            isset($_POST['allow_age_up_default'])
            ? 1
            : 0;

        $allowDown =
            isset($_POST['allow_age_down_default'])
            ? 1
            : 0;

        $requireMain =
            isset($_POST['require_main_age_member_default'])
            ? 1
            : 0;

        $requireEduVerified = isset($_POST['require_edu_verified_default']) ? 1 : 0;


        $stmt =
            $pdo->prepare("
                INSERT INTO config_eligibility_kejuaraan
                (
                    id,
                    enabled,
                    mode_klasifikasi,
                    tanggal_acuan_mode,
                    tanggal_acuan_tetap,
                    tanggal_kejuaraan,
                    allow_age_up_default,
                    allow_age_down_default,
                    require_main_age_member_default,
                    require_edu_verified_default
                )
                VALUES
                (
                    1,
                    :enabled,
                    :mode,
                    :tanggal_mode,
                    :tanggal_tetap,
                    :tanggal_kejuaraan,
                    :allow_up,
                    :allow_down,
                    :require_main,
                    :require_edu_verified
                )
                ON DUPLICATE KEY UPDATE
                    enabled = VALUES(enabled),
                    mode_klasifikasi = VALUES(mode_klasifikasi),
                    tanggal_acuan_mode = VALUES(tanggal_acuan_mode),
                    tanggal_acuan_tetap = VALUES(tanggal_acuan_tetap),
                    tanggal_kejuaraan = VALUES(tanggal_kejuaraan),
                    allow_age_up_default = VALUES(allow_age_up_default),
                    allow_age_down_default = VALUES(allow_age_down_default),
                    require_main_age_member_default = VALUES(require_main_age_member_default),
                    require_edu_verified_default = VALUES(require_edu_verified_default)
            ");


        $stmt->execute([
            ':enabled' =>
                $enabled,

            ':mode' =>
                $mode,

            ':tanggal_mode' =>
                $tanggalMode,

            ':tanggal_tetap' =>
                $tanggalTetap,

            ':tanggal_kejuaraan' =>
                $tanggalKejuaraan,

            ':allow_up' =>
                $allowUp,

            ':allow_down' =>
                $allowDown,

            ':require_main' =>
                $requireMain,

            ':require_edu_verified' =>
                $requireEduVerified,
        ]);


        $_SESSION['notif_pesan'] =
            'Pengaturan Eligibility global V73 berhasil disimpan dan aktif untuk By Name/Finalisasi.';

        $_SESSION['notif_tipe'] =
            'sukses';


    } elseif ($action === 'save_class') {

        $kelasId =
            (int)(
                $_POST['kelas_id']
                ??
                0
            );

        if ($kelasId <= 0) {
            throw new RuntimeException(
                'ID kelas tidak valid.'
            );
        }


        $cek =
            $pdo->prepare("
                SELECT id
                FROM master_kelas
                WHERE id = ?
                LIMIT 1
            ");

        $cek->execute([
            $kelasId
        ]);

        if (!$cek->fetchColumn()) {
            throw new RuntimeException(
                'Master kelas tidak ditemukan.'
            );
        }


        $enabled =
            (int)($_POST['enabled'] ?? 0) === 1
            ? 1
            : 0;


        $mode =
            strtoupper(
                trim(
                    (string)(
                        $_POST['mode_klasifikasi']
                        ??
                        'INHERIT'
                    )
                )
            );

        if (
            !in_array(
                $mode,
                [
                    'INHERIT',
                    'USIA',
                    'EDU',
                    'USIA_EDU'
                ],
                true
            )
        ) {
            $mode = 'INHERIT';
        }


        $usiaMin =
            nullableInt(
                $_POST['usia_min'] ?? null,
                0,
                99
            );

        $usiaMax =
            nullableInt(
                $_POST['usia_max'] ?? null,
                0,
                99
            );

        if (
            $usiaMin !== null
            &&
            $usiaMax !== null
            &&
            $usiaMin > $usiaMax
        ) {
            throw new RuntimeException(
                'Usia minimum tidak boleh lebih besar dari usia maksimum.'
            );
        }


        $kelasSekolahMin =
            nullableInt(
                $_POST['kelas_sekolah_min'] ?? null,
                1,
                12
            );

        $kelasSekolahMax =
            nullableInt(
                $_POST['kelas_sekolah_max'] ?? null,
                1,
                12
            );

        if (
            $kelasSekolahMin !== null
            &&
            $kelasSekolahMax !== null
            &&
            $kelasSekolahMin > $kelasSekolahMax
        ) {
            throw new RuntimeException(
                'Kelas sekolah minimum tidak boleh lebih besar dari maksimum.'
            );
        }


        $jenjangPendidikan = strtoupper(trim((string)($_POST['jenjang_pendidikan_rule'] ?? 'ANY')));
        if (!in_array($jenjangPendidikan, ['ANY','SD','SMP','SMA','PERGURUAN_TINGGI','LAINNYA'], true)) {
            $jenjangPendidikan = 'ANY';
        }

        $eduVerifyRaw = $_POST['require_edu_verified'] ?? '';
        $requireEduVerifiedClass = ($eduVerifyRaw === '' ? null : ((string)$eduVerifyRaw === '1' ? 1 : 0));

        $gender =
            strtoupper(
                trim(
                    (string)(
                        $_POST['gender_rule']
                        ??
                        'ANY'
                    )
                )
            );

        if (
            !in_array(
                $gender,
                [
                    'ANY',
                    'PUTRA',
                    'PUTRI',
                    'CAMPURAN'
                ],
                true
            )
        ) {
            $gender = 'ANY';
        }


        $statusRule =
            strtoupper(
                trim(
                    (string)(
                        $_POST['status_rule']
                        ??
                        'AKTIF'
                    )
                )
            );

        if (
            !in_array(
                $statusRule,
                [
                    'AKTIF',
                    'NONAKTIF'
                ],
                true
            )
        ) {
            $statusRule = 'AKTIF';
        }


        $allowUp =
            isset($_POST['allow_age_up'])
            ? 1
            : 0;

        $allowDown =
            isset($_POST['allow_age_down'])
            ? 1
            : 0;

        $requireMain =
            isset($_POST['require_main_age_member'])
            ? 1
            : 0;


        $tingkatanMin =
            nullableText(
                $_POST['tingkatan_min']
                ??
                null,
                50
            );

        $tingkatanMax =
            nullableText(
                $_POST['tingkatan_max']
                ??
                null,
                50
            );

        $catatan =
            nullableText(
                $_POST['catatan']
                ??
                null,
                255
            );


        $stmt =
            $pdo->prepare("
                INSERT INTO kelas_eligibility_rule
                (
                    kelas_id,
                    enabled,
                    mode_klasifikasi,
                    usia_min,
                    usia_max,
                    kelas_sekolah_min,
                    kelas_sekolah_max,
                    jenjang_pendidikan_rule,
                    require_edu_verified,
                    allow_age_up,
                    allow_age_down,
                    require_main_age_member,
                    gender_rule,
                    tingkatan_min,
                    tingkatan_max,
                    status_rule,
                    catatan
                )
                VALUES
                (
                    :kelas_id,
                    :enabled,
                    :mode,
                    :usia_min,
                    :usia_max,
                    :kelas_sekolah_min,
                    :kelas_sekolah_max,
                    :jenjang_pendidikan_rule,
                    :require_edu_verified,
                    :allow_up,
                    :allow_down,
                    :require_main,
                    :gender,
                    :tingkatan_min,
                    :tingkatan_max,
                    :status_rule,
                    :catatan
                )
                ON DUPLICATE KEY UPDATE
                    enabled = VALUES(enabled),
                    mode_klasifikasi = VALUES(mode_klasifikasi),
                    usia_min = VALUES(usia_min),
                    usia_max = VALUES(usia_max),
                    kelas_sekolah_min = VALUES(kelas_sekolah_min),
                    kelas_sekolah_max = VALUES(kelas_sekolah_max),
                    jenjang_pendidikan_rule = VALUES(jenjang_pendidikan_rule),
                    require_edu_verified = VALUES(require_edu_verified),
                    allow_age_up = VALUES(allow_age_up),
                    allow_age_down = VALUES(allow_age_down),
                    require_main_age_member = VALUES(require_main_age_member),
                    gender_rule = VALUES(gender_rule),
                    tingkatan_min = VALUES(tingkatan_min),
                    tingkatan_max = VALUES(tingkatan_max),
                    status_rule = VALUES(status_rule),
                    catatan = VALUES(catatan)
            ");


        $stmt->execute([
            ':kelas_id' =>
                $kelasId,

            ':enabled' =>
                $enabled,

            ':mode' =>
                $mode,

            ':usia_min' =>
                $usiaMin,

            ':usia_max' =>
                $usiaMax,

            ':kelas_sekolah_min' =>
                $kelasSekolahMin,

            ':kelas_sekolah_max' =>
                $kelasSekolahMax,

            ':jenjang_pendidikan_rule' =>
                $jenjangPendidikan,

            ':require_edu_verified' =>
                $requireEduVerifiedClass,

            ':allow_up' =>
                $allowUp,

            ':allow_down' =>
                $allowDown,

            ':require_main' =>
                $requireMain,

            ':gender' =>
                $gender,

            ':tingkatan_min' =>
                $tingkatanMin,

            ':tingkatan_max' =>
                $tingkatanMax,

            ':status_rule' =>
                $statusRule,

            ':catatan' =>
                $catatan,
        ]);


        $_SESSION['notif_pesan'] =
            'Rule eligibility kelas V73 berhasil disimpan.';

        $_SESSION['notif_tipe'] =
            'sukses';


    } else {

        throw new RuntimeException(
            'Aksi tidak dikenali.'
        );
    }


    $eligibilityHashAfter = eligibilityStateHash($pdo);
    if (!hash_equals($eligibilityHashBefore, $eligibilityHashAfter) && tableExistsEligibility($pdo, 'pendaftaran_rule_finalisasi')) {
        $pdo->exec("UPDATE pendaftaran_rule_finalisasi SET status='DRAFT', config_hash=NULL, finalized_at=NULL");
    }

    if ($ownTransaction && $pdo->inTransaction()) {
        $pdo->commit();
    }

    $_SESSION['eligibility_csrf'] = bin2hex(random_bytes(32));

} catch (Throwable $e) {
    if ($ownTransaction && $pdo->inTransaction()) {
        try { $pdo->rollBack(); } catch (Throwable $ignore) {}
    }

    error_log(
        '[proses_pengaturan_eligibility] '
        .
        $e->getMessage()
    );


    $_SESSION['notif_pesan'] =
        'Gagal menyimpan pengaturan Eligibility. Periksa data yang dimasukkan atau hubungi administrator.';

    $_SESSION['notif_tipe'] =
        'gagal';
}


header(
    'Location: pengaturan_eligibility.php'
);

exit;