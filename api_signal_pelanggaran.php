<?php
/**
 * api_signal_pelanggaran.php
 *
 * MASSKENSHI V3 - GLOBAL PITA RULE
 *
 * Kanal sinyal PERINGATAN PELANGGARAN lintas perangkat.
 * Tidak menggantikan fungsi penilaian utama.
 *
 * POST:
 *   action=signal_pelanggaran
 *   court_id
 *   posisi_juri
 *   peserta_id
 *   sudut
 *   label_sudut (opsional: TANDOKU / MERAH / PUTIH)
 *   is_tandoku  (opsional: 1 / 0)
 *
 * GET:
 *   action=check
 *   court_id
 *   peserta_id
 *   after_id (opsional)
 *
 * CATATAN:
 * - Kolom database tetap sama.
 * - label_sudut TIDAK disimpan ke tabel; ditentukan ulang saat GET
 *   berdasarkan session_matras aktif agar tidak perlu migrasi schema.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once 'config.php';
require_once __DIR__.'/aturan_label_pita.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

function json_out(array $data, int $http = 200): never {
    http_response_code($http);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * Tentukan label tampilan operasional.
 * - Tandoku: TANDOKU
 * - Selain Tandoku: MERAH / PUTIH
 *
 * Tidak pernah menghasilkan "PITA MERAH/PITA PUTIH".
 */
function resolve_signal_label(PDO $pdo, int $courtId, int $pesertaId, string $sudut): array {
    $kategori=''; $jenisLomba=''; $kelasId=0;
    try{
        $st=$pdo->prepare("SELECT sm.kategori,sm.is_randori,rd.master_kelas_id,mk.jenis_lomba
                           FROM session_matras sm
                           LEFT JOIN rundown_detail rd ON rd.id=sm.peserta_id
                           LEFT JOIN master_kelas mk ON mk.id=rd.master_kelas_id
                           WHERE sm.court_id=? AND sm.peserta_id=? LIMIT 1");
        $st->execute([$courtId,$pesertaId]);
        $row=$st->fetch(PDO::FETCH_ASSOC)?:[];
        $kategori=trim((string)($row['kategori']??''));
        $kelasId=max(0,(int)($row['master_kelas_id']??0));
        $jenisLomba=trim((string)($row['jenis_lomba']??''));
        if($jenisLomba==='')$jenisLomba=!empty($row['is_randori'])?'Randori':'Embu';
    }catch(Throwable $e){}
    return [
        'label_sudut'=>mkPitaDisplayLabel($pdo,$jenisLomba,$kategori,$sudut,$kelasId,$pesertaId),
        'show_pita'=>mkShouldShowPita($pdo,$jenisLomba,$kelasId,$pesertaId)?1:0,
        'is_double_elim'=>mkPitaKelasIsDoubleElim($pdo,$kelasId)?1:0,
        'jenis_lomba'=>$jenisLomba,'kategori'=>$kategori,'kelas_id'=>$kelasId
    ];
}

try {
    /*
     * Penyimpanan server-side.
     * Dipertahankan demi kompatibilitas instalasi existing.
     */
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS sinyal_pelanggaran (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            court_id INT NOT NULL,
            posisi_juri INT NOT NULL DEFAULT 0,
            peserta_id INT NOT NULL,
            sudut VARCHAR(10) NOT NULL DEFAULT 'merah',
            status VARCHAR(20) NOT NULL DEFAULT 'active',
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_signal_court_peserta (court_id, peserta_id, id),
            KEY idx_signal_created (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
    ");

    $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

    /*
     * ============================================================
     * PENGIRIM: dashboard_wasit.php
     * ============================================================
     */
    if ($method === 'POST') {
        $raw = file_get_contents('php://input');
        $json = json_decode($raw, true);
        $data = is_array($json) ? $json : $_POST;

        $action      = trim((string)($data['action'] ?? ''));
        $court_id    = (int)($data['court_id'] ?? 0);
        $posisi_juri = (int)($data['posisi_juri'] ?? 0);
        $peserta_id  = (int)($data['peserta_id'] ?? 0);
        $sudut       = strtolower(trim((string)($data['sudut'] ?? 'merah')));

        if ($action !== 'signal_pelanggaran') {
            json_out(['status' => 'error', 'message' => 'Action tidak valid.'], 400);
        }

        if ($court_id <= 0 || $peserta_id <= 0) {
            json_out([
                'status' => 'error',
                'message' => 'Court ID atau Peserta ID tidak valid.'
            ], 422);
        }

        if (!in_array($sudut, ['merah', 'putih', 'aka', 'shiro'], true)) {
            $sudut = 'merah';
        }
        if ($sudut === 'aka') $sudut = 'merah';
        if ($sudut === 'shiro') $sudut = 'putih';

        /*
         * Bersihkan sinyal yang terlalu lama agar tabel tidak tumbuh
         * tanpa batas. Riwayat log pertandingan tidak disentuh.
         */
        try {
            $pdo->exec("
                DELETE FROM sinyal_pelanggaran
                WHERE created_at < (NOW() - INTERVAL 1 DAY)
            ");
        } catch (Throwable $ignore) {}

        $stmt = $pdo->prepare("
            INSERT INTO sinyal_pelanggaran
                (court_id, posisi_juri, peserta_id, sudut, status)
            VALUES (?, ?, ?, ?, 'active')
        ");
        $stmt->execute([
            $court_id,
            $posisi_juri,
            $peserta_id,
            $sudut
        ]);

        $signal_id = (int)$pdo->lastInsertId();

        // V2: selalu kembalikan label tampilan yang netral/benar.
        $labelInfo = resolve_signal_label($pdo, $court_id, $peserta_id, $sudut);

        json_out([
            'status' => 'success',
            'signal_id' => $signal_id,
            'message' => 'Sinyal peringatan berhasil dikirim.',
            'court_id' => $court_id,
            'peserta_id' => $peserta_id,
            'posisi_juri' => $posisi_juri,
            'sudut' => $sudut,
            'label_sudut' => $labelInfo['label_sudut'],
            'show_pita' => $labelInfo['show_pita'],
            'is_double_elim' => $labelInfo['is_double_elim'],
            'jenis_lomba' => $labelInfo['jenis_lomba'],
            'kategori' => $labelInfo['kategori'],
        ]);
    }

    /*
     * ============================================================
     * PENERIMA: input_penilaian.php
     * ============================================================
     */
    if ($method === 'GET') {
        $action     = trim((string)($_GET['action'] ?? ''));
        $court_id   = (int)($_GET['court_id'] ?? 0);
        $peserta_id = (int)($_GET['peserta_id'] ?? 0);
        $after_id   = (int)($_GET['after_id'] ?? 0);

        if ($action !== 'check') {
            json_out(['status' => 'error', 'message' => 'Action tidak valid.'], 400);
        }

        if ($court_id <= 0 || $peserta_id <= 0) {
            json_out([
                'status' => 'success',
                'signal' => null
            ]);
        }

        /*
         * Hanya sinyal baru untuk court + partai yang sedang aktif.
         * TTL 15 detik mencegah peringatan lama muncul saat halaman
         * baru dibuka atau partai berganti.
         */
        $stmt = $pdo->prepare("
            SELECT
                id,
                court_id,
                posisi_juri,
                peserta_id,
                sudut,
                status,
                created_at
            FROM sinyal_pelanggaran
            WHERE court_id = ?
              AND peserta_id = ?
              AND id > ?
              AND status = 'active'
              AND created_at >= (NOW() - INTERVAL 15 SECOND)
            ORDER BY id ASC
            LIMIT 1
        ");
        $stmt->execute([$court_id, $peserta_id, $after_id]);
        $signal = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$signal) {
            json_out([
                'status' => 'success',
                'signal' => null
            ]);
        }

        // V2: label tampilan ditentukan dari session_matras aktif.
        $labelInfo = resolve_signal_label(
            $pdo,
            (int)$signal['court_id'],
            (int)$signal['peserta_id'],
            (string)$signal['sudut']
        );

        json_out([
            'status' => 'success',
            'signal' => [
                'id' => (int)$signal['id'],
                'court_id' => (int)$signal['court_id'],
                'posisi_juri' => (int)$signal['posisi_juri'],
                'peserta_id' => (int)$signal['peserta_id'],

                // Internal compatibility
                'sudut' => $signal['sudut'],

                // Gunakan ini untuk TEKS yang tampil di Input Penilaian
                'label_sudut' => $labelInfo['label_sudut'],
                'show_pita' => $labelInfo['show_pita'],
            'is_double_elim' => $labelInfo['is_double_elim'],
            'jenis_lomba' => $labelInfo['jenis_lomba'],
                'kategori' => $labelInfo['kategori'],

                'status' => $signal['status'],
                'created_at' => $signal['created_at']
            ]
        ]);
    }

    json_out(['status' => 'error', 'message' => 'Method tidak didukung.'], 405);

} catch (Throwable $e) {
    json_out([
        'status' => 'error',
        'message' => 'Server gagal memproses sinyal peringatan.'
    ], 500);
}
