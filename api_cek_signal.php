<?php
header('Content-Type: application/json');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$active = false;

if (!empty($_SESSION['status_pelanggaran']['active'])) {
    $timestamp = $_SESSION['status_pelanggaran']['timestamp'] ?? 0;
    
    if (time() - $timestamp < 15) {
        $active = true;
    } else {
        $_SESSION['status_pelanggaran']['active'] = false;
    }
}

// KUNCI ANTI-MANTUL: Lepaskan sesi PHP agar perintah klik tombol bisa langsung dieksekusi server!
session_write_close(); 

echo json_encode(['ada_pelanggaran' => $active]);