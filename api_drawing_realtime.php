<?php
/**
 * MASS KENSHI - API Realtime Drawing (Optimasi Resource B2)
 *
 * Endpoint ringan untuk:
 * - live_state_get  : fallback Live Drawing
 * - live_state_set  : simpan hanya state Live Drawing terbaru
 * - score_version   : deteksi perubahan skor final untuk refresh bagan
 *
 * Tidak melakukan CREATE/ALTER TABLE dan melepas PHP session lock sedini mungkin.
 */
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');
header('X-Content-Type-Options: nosniff');

$startedAt = microtime(true);

function drawingRealtimeOut(array $data, int $status = 200): void {
    global $startedAt;
    http_response_code($status);
    $data['server_ms'] = round((microtime(true) - $startedAt) * 1000, 2);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

try {
    require_once __DIR__ . '/config.php';

    $sessionKey = session_id();
    $isAdmin = !empty($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true;

    // Semua action endpoint ini hanya membutuhkan identitas session/admin saat awal.
    // Lepaskan lock agar tab Admin, Live Drawing, dan AJAX tidak saling menunggu.
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    if (!$isAdmin || $sessionKey === '') {
        drawingRealtimeOut(['status' => 'error', 'message' => 'Sesi admin tidak valid.'], 401);
    }

    $action = trim((string)($_GET['action'] ?? ''));

    if ($action === 'live_state_get') {
        $st = $pdo->prepare('SELECT state_json, updated_at FROM drawing_live_state WHERE session_key = ? LIMIT 1');
        $st->execute([$sessionKey]);
        $row = $st->fetch(PDO::FETCH_ASSOC);

        $state = null;
        if ($row && !empty($row['state_json'])) {
            $decoded = json_decode((string)$row['state_json'], true);
            if (is_array($decoded)) $state = $decoded;
        }

        drawingRealtimeOut([
            'status' => 'success',
            'state' => $state,
            'updated_at' => $row['updated_at'] ?? null,
        ]);
    }

    if ($action === 'live_state_set') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            drawingRealtimeOut(['status' => 'error', 'message' => 'Method tidak diizinkan.'], 405);
        }

        $payload = json_decode(file_get_contents('php://input'), true);
        if (!is_array($payload)) {
            drawingRealtimeOut(['status' => 'error', 'message' => 'State Live Drawing tidak valid.'], 400);
        }

        // Batasi field persis seperti protokol existing. Tidak mengubah format data Live Drawing.
        $state = [
            'type' => 'UPDATE_LIVE',
            'kelasId' => (int)($payload['kelasId'] ?? 0),
            'kategoriNama' => (string)($payload['kategoriNama'] ?? ''),
            'jenisLomba' => (string)($payload['jenisLomba'] ?? ''),
            'modeNama' => (string)($payload['modeNama'] ?? ''),
            'sistem' => (string)($payload['sistem'] ?? ''),
            'jumlahPeserta' => (int)($payload['jumlahPeserta'] ?? 0),
            'pesertaHtml' => (string)($payload['pesertaHtml'] ?? ''),
            'canvasHtml' => (string)($payload['canvasHtml'] ?? ''),
            'roundText' => (string)($payload['roundText'] ?? ''),
            'listTitle' => (string)($payload['listTitle'] ?? 'DAFTAR PESERTA / MENUNGGU DRAWING'),
            'sentAt' => (int)($payload['sentAt'] ?? round(microtime(true) * 1000)),
        ];

        $json = json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            drawingRealtimeOut(['status' => 'error', 'message' => 'State Live Drawing gagal diserialisasi.'], 400);
        }

        $st = $pdo->prepare(
            'INSERT INTO drawing_live_state (session_key, state_json) VALUES (?, ?) '
            . 'ON DUPLICATE KEY UPDATE state_json = VALUES(state_json), updated_at = CURRENT_TIMESTAMP'
        );
        $st->execute([$sessionKey, $json]);

        drawingRealtimeOut(['status' => 'success', 'sentAt' => $state['sentAt']]);
    }

    if ($action === 'score_version') {
        $kelasId = max(0, (int)($_GET['kelas_id'] ?? $_GET['kelas'] ?? 0));
        if ($kelasId <= 0) {
            drawingRealtimeOut([
                'status' => 'success',
                'kelas_id' => 0,
                'signature' => hash('sha256', 'kelas:0'),
            ]);
        }

        // Gunakan sumber skor FINAL yang sama dengan drawing_bagan.php existing.
        $payload = ['bagan' => [], 'embu_final' => [], 'embu_outcome' => []];

        $stBagan = $pdo->prepare('SELECT match_id, skor_merah, skor_putih FROM log_skor_bagan WHERE kelas_id = ? ORDER BY match_id ASC');
        $stBagan->execute([$kelasId]);
        $payload['bagan'] = $stBagan->fetchAll(PDO::FETCH_ASSOC);

        $stEmbu = $pdo->prepare(
            'SELECT peserta_id, sudut, nilai_murni, denda, total_nilai, disahkan_at '
            . 'FROM penilaian_embu_disahkan WHERE kelas_id = ? ORDER BY peserta_id ASC, sudut ASC'
        );
        $stEmbu->execute([$kelasId]);
        $payload['embu_final'] = $stEmbu->fetchAll(PDO::FETCH_ASSOC);

        // Tie-break Embu dapat menetapkan pemenang tanpa mengubah angka total akhir.
        // Karena itu keputusan resmi hasil_embu.pemenang wajib ikut signature realtime.
        $stOutcome = $pdo->prepare(
            'SELECT id, peserta_id, total_nilai_merah, total_nilai_putih, pemenang '
            . 'FROM hasil_embu WHERE kelas_id = ? ORDER BY id ASC'
        );
        $stOutcome->execute([$kelasId]);
        $payload['embu_outcome'] = $stOutcome->fetchAll(PDO::FETCH_ASSOC);

        drawingRealtimeOut([
            'status' => 'success',
            'kelas_id' => $kelasId,
            'signature' => hash('sha256', json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)),
        ]);
    }

    drawingRealtimeOut(['status' => 'error', 'message' => 'Action tidak dikenal.'], 400);
} catch (Throwable $e) {
    drawingRealtimeOut(['status' => 'error', 'message' => 'Gagal membaca state Drawing.'], 500);
}
