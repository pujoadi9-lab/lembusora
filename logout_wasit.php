<?php
/**
 * MassKenshi - Logout Wasit/Juri V15
 * Menghapus HANYA autentikasi Wasit agar tidak mengganggu sesi Admin
 * bila kebetulan browser yang sama juga dipakai untuk administrasi.
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

// Hapus session khusus Wasit/Juri.
unset($_SESSION['wasit_auth']);

// Bersihkan key legacy Wasit bila pernah dipakai versi lama.
foreach ([
    'wasit_logged_in',
    'wasit_id',
    'wasit_nama',
    'wasit_court',
    'court_wasit',
    'posisi_juri',
    'posisi_wasit'
] as $k) {
    if (array_key_exists($k, $_SESSION)) {
        unset($_SESSION[$k]);
    }
}

// Regenerasi ID untuk mencegah session fixation,
// tetapi pertahankan session lain (mis. Admin) yang mungkin ada.
try {
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }
} catch (Throwable $e) {}

header('Location: wasit_auth.php?logout=1');
exit;
