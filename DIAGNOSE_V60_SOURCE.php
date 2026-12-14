<?php
/** MassKenshi V60 FIX2 - diagnostic read-only */
declare(strict_types=1);
header('Content-Type: text/plain; charset=utf-8');
$base = __DIR__;
$entry = $base . DIRECTORY_SEPARATOR . 'drawing_bagan.php';
$save = $base . DIRECTORY_SEPARATOR . 'proses_simpan_drawing.php';

echo "MASSKENSHI V60 FIX2 - DIAGNOSTIC\n";
echo "================================\n\n";

if (!is_file($entry)) {
    echo "[GAGAL] drawing_bagan.php tidak ditemukan.\n";
    exit;
}
$entrySrc = (string)file_get_contents($entry);
$wrapper = stripos($entrySrc, 'drawing_bagan_core_v58.php') !== false;
echo "[INFO] drawing_bagan.php mode: " . ($wrapper ? "WRAPPER_CORE" : "DIRECT") . "\n";

$target = $wrapper
    ? $base . DIRECTORY_SEPARATOR . 'drawing_bagan_core_v58.php'
    : $entry;

echo "[INFO] engine target: " . basename($target) . "\n";
echo "[INFO] engine exists: " . (is_file($target) ? "YA" : "TIDAK") . "\n";
echo "[INFO] engine writable: " . (is_file($target) && is_writable($target) ? "YA" : "TIDAK") . "\n";

if (is_file($target)) {
    $src = (string)file_get_contents($target);
    foreach ([
        'aturan_pool' => (stripos($src, 'aturan_pool') !== false || strpos($src, 'mkAturanPool') !== false),
        'mkV58ResolveSistemKelas' => strpos($src, 'mkV58ResolveSistemKelas') !== false,
        'renderSingleElimination' => strpos($src, 'function renderSingleElimination') !== false,
        'renderDoubleElimination' => strpos($src, 'function renderDoubleElimination') !== false,
        'lakukanDrawing' => strpos($src, 'async function lakukanDrawing()') !== false,
        'renderBaganOtomatis' => strpos($src, 'function renderBaganOtomatis') !== false,
        'V60_POOL_ENGINE' => strpos($src, 'MASSKENSHI V60 RANDORI POOL ENGINE') !== false,
    ] as $name=>$ok) {
        echo ($ok ? '[OK] ' : '[GAGAL] ') . $name . "\n";
    }
}

echo "\n[INFO] proses_simpan_drawing.php exists: " . (is_file($save) ? "YA" : "TIDAK") . "\n";
if (is_file($save)) {
    $src = (string)file_get_contents($save);
    foreach ([
        'aturan_pool' => (stripos($src, 'aturan_pool') !== false || strpos($src, 'mkAturanPool') !== false),
        'mkV58ResolveSistemKelas' => strpos($src, 'mkV58ResolveSistemKelas') !== false,
        'kelas_rule_snapshot' => strpos($src, 'kelas_rule_snapshot') !== false,
        'V60_POOL_SAVE' => strpos($src, 'MASSKENSHI V60 RANDORI POOL SAVE') !== false,
    ] as $name=>$ok) {
        echo ($ok ? '[OK] ' : '[GAGAL] ') . $name . "\n";
    }
}
