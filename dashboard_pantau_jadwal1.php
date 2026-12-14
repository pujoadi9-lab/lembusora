<?php
// dashboard_pantau_jadwal.php
// Gateway kompatibilitas: halaman pemilihan Court ditiadakan.
// Link lama langsung diarahkan ke Urutan Main Official.

$court = isset($_GET['court']) ? (int)$_GET['court'] : 1;
if ($court < 1) $court = 1;

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Location: urutanmain_official1.php?court=' . $court, true, 302);
exit;
