<?php
/**
 * MASSKENSHI V58
 * proses_education_profile_kontingen.php
 *
 * Kontingen hanya boleh mengubah profil pendidikan atlet miliknya sendiri.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/config.php';

if (
    empty($_SESSION['kontingen_logged_in'])
    ||
    $_SESSION['kontingen_logged_in'] !== true
) {
    header('Location: index.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: database_atlet.php');
    exit;
}

$sessionToken = (string)($_SESSION['csrf_token'] ?? '');
$inputToken   = (string)($_POST['csrf_token'] ?? '');

if (
    $sessionToken === ''
    ||
    $inputToken === ''
    ||
    !hash_equals($sessionToken, $inputToken)
) {
    $_SESSION['notif_pesan'] = 'Token keamanan tidak valid atau kedaluwarsa.';
    $_SESSION['notif_tipe'] = 'gagal';
    header('Location: database_atlet.php');
    exit;
}

$kontingenId = (int)($_SESSION['kontingen_id'] ?? 0);
$atletId = (int)($_POST['atlet_id'] ?? 0);

$jenjang = strtoupper(trim((string)($_POST['jenjang_pendidikan'] ?? '')));
$kelasRaw = trim((string)($_POST['kelas_sekolah'] ?? ''));
$namaSekolah = trim((string)($_POST['nama_sekolah'] ?? ''));
$nisn = trim((string)($_POST['nisn'] ?? ''));

$allowedJenjang = ['', 'SD', 'SMP', 'SMA', 'PERGURUAN_TINGGI', 'LAINNYA'];

if (!in_array($jenjang, $allowedJenjang, true)) {
    $jenjang = '';
}

$kelasSekolah = null;

if ($kelasRaw !== '') {
    $kelasSekolah = filter_var($kelasRaw, FILTER_VALIDATE_INT);

    if (
        $kelasSekolah === false
        ||
        $kelasSekolah < 1
        ||
        $kelasSekolah > 12
    ) {
        $_SESSION['notif_pesan'] = 'Kelas sekolah harus antara 1 sampai 12.';
        $_SESSION['notif_tipe'] = 'gagal';
        header('Location: database_atlet.php');
        exit;
    }
}

if ($atletId <= 0 || $kontingenId <= 0) {
    $_SESSION['notif_pesan'] = 'Data atlet tidak valid.';
    $_SESSION['notif_tipe'] = 'gagal';
    header('Location: database_atlet.php');
    exit;
}

try {
    // Ownership guard: atlet harus milik kontingen yang sedang login.
    $cek = $pdo->prepare("
        SELECT id
        FROM atlet
        WHERE id = ?
          AND kontingen_id = ?
        LIMIT 1
    ");
    $cek->execute([$atletId, $kontingenId]);

    if (!$cek->fetchColumn()) {
        throw new RuntimeException('Atlet tidak ditemukan pada kontingen ini.');
    }

    $stmt = $pdo->prepare("
        INSERT INTO atlet_education_profile
        (
            atlet_id,
            jenjang_pendidikan,
            kelas_sekolah,
            nama_sekolah,
            nisn,
            status_verifikasi
        )
        VALUES
        (
            :atlet_id,
            :jenjang,
            :kelas,
            :sekolah,
            :nisn,
            'BELUM_DIVERIFIKASI'
        )
        ON DUPLICATE KEY UPDATE
            jenjang_pendidikan = VALUES(jenjang_pendidikan),
            kelas_sekolah = VALUES(kelas_sekolah),
            nama_sekolah = VALUES(nama_sekolah),
            nisn = VALUES(nisn),
            status_verifikasi = 'BELUM_DIVERIFIKASI',
            catatan = NULL
    ");

    $stmt->execute([
        ':atlet_id' => $atletId,
        ':jenjang'  => $jenjang !== '' ? $jenjang : null,
        ':kelas'    => $kelasSekolah !== false ? $kelasSekolah : null,
        ':sekolah'  => $namaSekolah !== '' ? mb_substr($namaSekolah, 0, 150) : null,
        ':nisn'     => $nisn !== '' ? mb_substr($nisn, 0, 30) : null,
    ]);

    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    $_SESSION['notif_pesan'] = 'Profil pendidikan Kenshi berhasil disimpan.';
    $_SESSION['notif_tipe'] = 'sukses';

} catch (Throwable $e) {
    error_log('[proses_education_profile_kontingen] ' . $e->getMessage());

    $_SESSION['notif_pesan'] =
        'Gagal menyimpan profil pendidikan: ' . $e->getMessage();

    $_SESSION['notif_tipe'] = 'gagal';
}

header('Location: database_atlet.php');
exit;
