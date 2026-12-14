<?php
// MASS KENSHI - Gateway Rekap Hasil Panitia
// Tanpa login/sidebar Admin. Wajib token akses + binding 1 perangkat; hasil pertandingan read only; status pelaporan boleh dicentang.
define('REKAP_ACCESS_MODE', 'panitia');
require __DIR__ . '/rekap_hasil.php';
