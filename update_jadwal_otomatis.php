<?php
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/config.php';

try {
    // SAFE V1: endpoint mutasi tidak boleh dipanggil tanpa sesi petugas.
    $authorized = !empty($_SESSION['admin_logged_in']) || !empty($_SESSION['panitera_logged_in']);
    if (!$authorized) {
        http_response_code(401);
        throw new RuntimeException('Sesi petugas tidak valid. Silakan login kembali.');
    }

    $data = json_decode(file_get_contents('php://input'), true);
    if (!is_array($data)) $data = [];

    $csrf = (string)($data['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
    $sessionCsrf = (string)($_SESSION['csrf_token'] ?? '');
    if ($csrf === '' || $sessionCsrf === '' || !hash_equals($sessionCsrf, $csrf)) {
        http_response_code(403);
        throw new RuntimeException('Token CSRF tidak valid atau sesi telah habis.');
    }

    if (!isset($data['kelas_id'], $data['matchups']) || !is_array($data['matchups'])) {
        throw new RuntimeException('Data tidak lengkap.');
    }

    $kelasId = (int)$data['kelas_id'];
    if ($kelasId <= 0) throw new RuntimeException('Kelas pertandingan tidak valid.');

    // Ambil seluruh rundown kelas satu kali, lalu cocokkan G-x secara EXACT di PHP.
    // Ini mencegah G-1 ikut mengenai G-10/G-11/... seperti LIKE "%G-1%".
    $stRows = $pdo->prepare("SELECT id, keterangan_partai FROM rundown_detail WHERE master_kelas_id = ? ORDER BY id ASC");
    $stRows->execute([$kelasId]);
    $rows = $stRows->fetchAll(PDO::FETCH_ASSOC);

    $gameRows = [];
    foreach ($rows as $row) {
        if (preg_match('/\bG-?\s*(\d+)\b/i', (string)($row['keterangan_partai'] ?? ''), $m)) {
            $g = (int)$m[1];
            if ($g > 0) $gameRows[$g][] = (int)$row['id'];
        }
    }

    // Deteksi kolom kontingen tanpa memaksa migrasi di request pertandingan.
    $hasKontingenMerah = false;
    $hasKontingenPutih = false;
    try {
        $cols = $pdo->query("SHOW COLUMNS FROM rundown_detail")->fetchAll(PDO::FETCH_COLUMN);
        $hasKontingenMerah = in_array('kontingen_merah', $cols, true);
        $hasKontingenPutih = in_array('kontingen_putih', $cols, true);
    } catch (Throwable $e) {}

    if ($hasKontingenMerah && $hasKontingenPutih) {
        $stUpdate = $pdo->prepare("UPDATE rundown_detail SET atlet_merah = ?, atlet_putih = ?, kontingen_merah = ?, kontingen_putih = ? WHERE id = ? AND master_kelas_id = ?");
    } else {
        $stUpdate = $pdo->prepare("UPDATE rundown_detail SET atlet_merah = ?, atlet_putih = ? WHERE id = ? AND master_kelas_id = ?");
    }

    $pdo->beginTransaction();
    $updated = 0;
    $skipped = [];

    foreach ($data['matchups'] as $m) {
        if (!is_array($m)) continue;
        $matchId = trim((string)($m['match_id'] ?? ''));
        if (!preg_match('/^G-?(\d+)$/i', $matchId, $mm)) {
            $skipped[] = $matchId !== '' ? $matchId : '(kosong)';
            continue;
        }

        $g = (int)$mm[1];
        $merah = trim((string)($m['atlet_merah'] ?? ''));
        $putih = trim((string)($m['atlet_putih'] ?? ''));
        if ($g <= 0 || $merah === '' || $putih === '') {
            $skipped[] = 'G-' . $g;
            continue;
        }

        foreach (($gameRows[$g] ?? []) as $rid) {
            if ($hasKontingenMerah && $hasKontingenPutih) {
                $stUpdate->execute([
                    $merah,
                    $putih,
                    trim((string)($m['kontingen_merah'] ?? '')),
                    trim((string)($m['kontingen_putih'] ?? '')),
                    $rid,
                    $kelasId,
                ]);
            } else {
                $stUpdate->execute([$merah, $putih, $rid, $kelasId]);
            }
            $updated += $stUpdate->rowCount();
        }
    }

    $pdo->commit();
    echo json_encode([
        'status' => 'success',
        'updated' => $updated,
        'skipped' => array_values(array_unique($skipped)),
        'message' => 'Sinkronisasi rundown selesai dengan pencocokan Game ID exact.'
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        try { $pdo->rollBack(); } catch (Throwable $rollbackError) {}
    }
    if (http_response_code() < 400) http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}
