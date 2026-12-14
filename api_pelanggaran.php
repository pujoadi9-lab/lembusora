<?php
// api_pelanggaran.php
header('Content-Type: application/json');
require_once 'config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$input = json_decode(file_get_contents('php://input'), true);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    // 1. Cek apakah ini aksi untuk MENGIRIM SINYAL dari Dashboard Wasit
    if (isset($input['action']) && $input['action'] === 'signal_pelanggaran') {
        $_SESSION['status_pelanggaran'] = [
            'active' => true,
            'timestamp' => time()
        ];
        echo json_encode(['status' => 'success', 'message' => 'Sinyal pelanggaran dikirim.']);
        exit;
    }

    // 2. Cek apakah ini aksi untuk MERESET/MENUTUP SINYAL
    if (isset($input['action']) && $input['action'] === 'reset_signal') {
        if (isset($_SESSION['status_pelanggaran'])) {
            $_SESSION['status_pelanggaran']['active'] = false;
        }
        echo json_encode(['status' => 'success', 'message' => 'Sinyal direset.']);
        exit;
    }

    // 3. Aksi utama: MENYIMPAN LOG PELANGGARAN KE DATABASE (Sesuai kode awal Anda)
    $court_id          = (int)($input['court_id'] ?? 0);
    $peserta_id        = (int)($input['peserta_id'] ?? 0);
    $jenis_pelanggaran = trim($input['jenis_pelanggaran'] ?? '');
    $keterangan        = trim($input['keterangan'] ?? '');

    if ($court_id > 0 && $peserta_id > 0 && !empty($jenis_pelanggaran)) {
        try {
            $stmt = $pdo->prepare("
                INSERT INTO log_pelanggaran (court_id, peserta_id, jenis_pelanggaran, keterangan)
                VALUES (:court_id, :peserta_id, :jenis_pelanggaran, :keterangan)
            ");
            $stmt->execute([
                ':court_id'          => $court_id,
                ':peserta_id'        => $peserta_id,
                ':jenis_pelanggaran' => $jenis_pelanggaran,
                ':keterangan'        => $keterangan
            ]);

            // Setelah disimpan, matikan juga sinyalnya secara otomatis agar modal tertutup
            if (isset($_SESSION['status_pelanggaran'])) {
                $_SESSION['status_pelanggaran']['active'] = false;
            }

            echo json_encode(['status' => 'success', 'message' => 'Log pelanggaran berhasil dicatat.']);
        } catch (Exception $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Data tidak lengkap.']);
    }
    exit;
}