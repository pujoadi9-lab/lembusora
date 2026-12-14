<?php
/**
 * api_session_matras.php - Endpoint REST API Sesi Matras Kejuaraan
 * 
 * Patch: Support kolom `is_published` untuk kontrol Winner Screen di layar TV.
 * - `is_published = 0` → layar TV tampilkan Live Score / Standby
 * - `is_published = 1` → layar TV tampilkan Winner Screen
 * 
 * `is_published = 1` hanya di-set oleh handler `publish_pemenang_tv` di input_penilaian.php.
 * Optimasi Resource B1: runtime DDL dihapus; kompatibilitas GET/POST dipertahankan.
 */

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');
require_once 'config.php';

// OPTIMASI RESOURCE B1:
// Struktur session_matras sudah diverifikasi dari database aktif.
// Endpoint realtime tidak boleh menjalankan CREATE/ALTER TABLE.
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

$method = $_SERVER['REQUEST_METHOD'];

// ============================================================
// POST — Simpan / Reset Sesi Matras
// ============================================================
if ($method === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true);
    
    $court_id = (int)($input['court_id'] ?? 0);
    $peserta_id = (int)($input['peserta_id'] ?? 0);
    $kategori = $input['kategori'] ?? '';
    
    // Identitas Default / Aktif
    $nama = $input['nama'] ?? '';
    $kontingen = $input['kontingen'] ?? '';
    $foto_1 = $input['foto_1'] ?? '';
    $foto_2 = $input['foto_2'] ?? '';
    
    // Identitas Pita Merah
    $nama_merah = $input['nama_merah'] ?? $nama;
    $kontingen_merah = $input['kontingen_merah'] ?? $kontingen;
    $foto_merah_1 = $input['foto_merah_1'] ?? '';
    $foto_merah_2 = $input['foto_merah_2'] ?? '';
    
    // Identitas Pita Putih
    $nama_putih = $input['nama_putih'] ?? ($input['putih'] ?? '');
    $kontingen_putih = $input['kontingen_putih'] ?? '';
    $foto_putih_1 = $input['foto_putih_1'] ?? '';
    $foto_putih_2 = $input['foto_putih_2'] ?? '';
    
    $logo_kontingen = $input['logo_kontingen'] ?? '';
    
    // Pengaturan Tipe Partai & Nilai
    $is_randori = (int)($input['is_randori'] ?? 0);
    $is_beregu = (int)($input['is_beregu'] ?? 0);
    $is_berpasangan = (int)($input['is_berpasangan'] ?? 0);
    $total_akhir = isset($input['total_akhir']) && $input['total_akhir'] !== '' ? (float)$input['total_akhir'] : null;
    $denda = isset($input['denda']) && $input['denda'] !== '' ? (float)$input['denda'] : 0;
    $juri_json = isset($input['juri']) ? json_encode($input['juri'], JSON_UNESCAPED_UNICODE) : null;
    
    // Deteksi Sudut Aktif secara eksplisit dari parameter payload
    $active_corner = strtolower(trim($input['active_corner'] ?? ($input['sudut'] ?? ($input['corner'] ?? 'merah'))));
    $session_type = strtolower(trim($input['session_type'] ?? ($is_randori ? 'randori' : 'embu')));
    $session_nonce = isset($input['session_nonce']) ? (int)$input['session_nonce'] : (int)round(microtime(true) * 1000);
    
    // PERBAIKAN: baca is_published dari payload (default 0)
    $is_published = isset($input['is_published']) ? (int)$input['is_published'] : 0;

    if ($court_id > 0) {
        try {
            // ============================================================
            // Mode Reset (Standby) — reset is_published ke 0
            // ============================================================
            if ($peserta_id <= 0) {
                $stmtReset = $pdo->prepare("
                    INSERT INTO session_matras (court_id, peserta_id, session_nonce, is_published) 
                    VALUES (:court_id, 0, :session_nonce, 0)
                    ON DUPLICATE KEY UPDATE 
                        peserta_id = 0, nama = '', kategori = '', kontingen = '', 
                        juri_json = NULL, total_akhir = NULL, active_corner = 'merah', 
                        session_nonce = VALUES(session_nonce),
                        is_published = 0
                ");
                $stmtReset->execute([':court_id' => $court_id, ':session_nonce' => $session_nonce]);
                echo json_encode(['status' => 'success', 'message' => 'Sesi matras berhasil dikembalikan ke standby.']);
                exit;
            }

            // ============================================================
            // Mode Simpan / Panggil Peserta ke Matras
            // ============================================================
            $stmt = $pdo->prepare("
                INSERT INTO session_matras (
                    court_id, peserta_id, kategori, nama, kontingen, 
                    nama_merah, kontingen_merah, nama_putih, kontingen_putih,
                    foto_1, foto_2, foto_merah_1, foto_merah_2, foto_putih_1, foto_putih_2, logo_kontingen, 
                    is_randori, is_beregu, is_berpasangan,
                    total_akhir, denda, juri_json, session_type, active_corner, session_nonce, is_published
                )
                VALUES (
                    :court_id, :peserta_id, :kategori, :nama, :kontingen, 
                    :nama_merah, :kontingen_merah, :nama_putih, :kontingen_putih,
                    :foto_1, :foto_2, :foto_merah_1, :foto_merah_2, :foto_putih_1, :foto_putih_2, :logo_kontingen, 
                    :is_randori, :is_beregu, :is_berpasangan,
                    :total_akhir, :denda, :juri_json, :session_type, :active_corner, :session_nonce, :is_published
                )
                ON DUPLICATE KEY UPDATE 
                    peserta_id = VALUES(peserta_id),
                    kategori = VALUES(kategori),
                    nama = VALUES(nama),
                    kontingen = VALUES(kontingen),
                    nama_merah = VALUES(nama_merah),
                    kontingen_merah = VALUES(kontingen_merah),
                    nama_putih = VALUES(nama_putih),
                    kontingen_putih = VALUES(kontingen_putih),
                    foto_1 = VALUES(foto_1),
                    foto_2 = VALUES(foto_2),
                    foto_merah_1 = VALUES(foto_merah_1),
                    foto_merah_2 = VALUES(foto_merah_2),
                    foto_putih_1 = VALUES(foto_putih_1),
                    foto_putih_2 = VALUES(foto_putih_2),
                    logo_kontingen = VALUES(logo_kontingen),
                    is_randori = VALUES(is_randori),
                    is_beregu = VALUES(is_beregu),
                    is_berpasangan = VALUES(is_berpasangan),
                    total_akhir = VALUES(total_akhir),
                    denda = VALUES(denda),
                    juri_json = VALUES(juri_json),
                    session_type = VALUES(session_type),
                    active_corner = VALUES(active_corner),
                    session_nonce = VALUES(session_nonce),
                    is_published = VALUES(is_published)
            ");
            
            $stmt->execute([
                ':court_id' => $court_id,
                ':peserta_id' => $peserta_id,
                ':kategori' => $kategori,
                ':nama' => $nama,
                ':kontingen' => $kontingen,
                ':nama_merah' => $nama_merah,
                ':kontingen_merah' => $kontingen_merah,
                ':nama_putih' => $nama_putih,
                ':kontingen_putih' => $kontingen_putih,
                ':foto_1' => $foto_1,
                ':foto_2' => $foto_2,
                ':foto_merah_1' => $foto_merah_1,
                ':foto_merah_2' => $foto_merah_2,
                ':foto_putih_1' => $foto_putih_1,
                ':foto_putih_2' => $foto_putih_2,
                ':logo_kontingen' => $logo_kontingen,
                ':is_randori' => $is_randori,
                ':is_beregu' => $is_beregu,
                ':is_berpasangan' => $is_berpasangan,
                ':total_akhir' => $total_akhir,
                ':denda' => $denda,
                ':juri_json' => $juri_json,
                ':session_type' => $session_type,
                ':active_corner' => $active_corner,
                ':session_nonce' => $session_nonce,
                ':is_published' => $is_published
            ]);
            
            echo json_encode(['status' => 'success', 'message' => 'Sesi matras berhasil diperbarui.']);
        } catch (\Exception $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Parameter court_id tidak lengkap.']);
    }
    exit;
}

// ============================================================
// GET — Ambil Sesi Matras (dipakai oleh layar_tv.php)
// ============================================================
if ($method === 'GET') {
    $court_id = (int)($_GET['court_id'] ?? 1);
    try {
        $stmt = $pdo->prepare("SELECT * FROM session_matras WHERE court_id = :court_id");
        $stmt->execute([':court_id' => $court_id]);
        $data = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($data && (int)($data['peserta_id'] ?? 0) > 0) {
            echo json_encode(['status' => 'success', 'data' => $data]);
        } else {
            echo json_encode(['status' => 'success', 'data' => null]);
        }
    } catch (\Exception $e) {
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
    exit;
}