<?php
require_once 'config.php';
header('Content-Type: application/json');

$peserta_id = (int)($_GET['peserta_id'] ?? 0);
if ($peserta_id <= 0) {
    echo json_encode(['status' => 'error', 'items' => []]);
    exit;
}

try {
    $stmt = $pdo->prepare("SELECT * FROM pengesahan_pertandingan WHERE peserta_id = ? ORDER BY id DESC");
    $stmt->execute([$peserta_id]);
    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo json_encode(['status' => 'success', 'items' => $items]);
} catch (\Throwable $e) {
    echo json_encode(['status' => 'error', 'items' => []]);
}