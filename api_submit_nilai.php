<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

require_once __DIR__ . '/config.php';

function respond(array $data, int $code=200): never {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function resolveDrawing(PDO $pdo, int $courtId, int $suppliedId): ?array {
    $st = $pdo->prepare("SELECT sm.peserta_id AS session_atlet_id, sm.kategori FROM session_matras sm WHERE sm.court_id=? LIMIT 1");
    $st->execute([$courtId]);
    $session = $st->fetch(PDO::FETCH_ASSOC);

    if ($session && (int)$session['session_atlet_id'] === $suppliedId) {
        $category = trim((string)($session['kategori'] ?? ''));
        if ($category !== '') {
            $st = $pdo->prepare("SELECT hd.* FROM hasil_drawing hd JOIN master_kelas mk ON mk.id=hd.kelas_id WHERE hd.peserta_id=? AND LOWER(TRIM(mk.nama_kategori))=LOWER(TRIM(?)) ORDER BY hd.id DESC LIMIT 1");
            $st->execute([$suppliedId,$category]);
            if ($row=$st->fetch(PDO::FETCH_ASSOC)) return $row;
        }
        $st = $pdo->prepare("SELECT hd.* FROM hasil_drawing hd WHERE hd.peserta_id=? ORDER BY hd.id DESC LIMIT 1");
        $st->execute([$suppliedId]);
        if ($row=$st->fetch(PDO::FETCH_ASSOC)) return $row;
    }

    $st = $pdo->prepare('SELECT * FROM hasil_drawing WHERE id=? LIMIT 1');
    $st->execute([$suppliedId]);
    return $st->fetch(PDO::FETCH_ASSOC) ?: null;
}

try {
    $method = $_SERVER['REQUEST_METHOD'];

    if ($method === 'POST') {
        $input = json_decode(file_get_contents('php://input') ?: '', true);
        if (!is_array($input)) $input = $_POST;

        $courtId = (int)($input['court_id'] ?? 0);
        $position = (int)($input['posisi_juri'] ?? 0);
        $suppliedId = (int)($input['peserta_id'] ?? 0);
        $komposisi = (float)($input['nilai_komposisi'] ?? 0);
        $teknik = (float)($input['nilai_teknik'] ?? 0);

        if ($courtId <= 0 || $position <= 0 || $suppliedId <= 0) respond(['status'=>'error','message'=>'Parameter court, juri, atau peserta tidak lengkap.'],422);
        if ($komposisi < 0 || $teknik < 0 || $komposisi > 100 || $teknik > 100) respond(['status'=>'error','message'=>'Nilai komposisi/teknik tidak valid.'],422);

        $drawing = resolveDrawing($pdo,$courtId,$suppliedId);
        if (!$drawing) respond(['status'=>'error','message'=>'Peserta tidak ditemukan pada hasil drawing.'],404);

        $drawingId = (int)$drawing['id'];
        $kelasId = (int)$drawing['kelas_id'];
        $atletId = (int)$drawing['peserta_id'];

        $st = $pdo->prepare('SELECT peserta_id FROM session_matras WHERE court_id=? LIMIT 1');
        $st->execute([$courtId]);
        $activeAtlet = (int)($st->fetchColumn() ?: 0);
        if ($activeAtlet > 0 && $activeAtlet !== $atletId) respond(['status'=>'error','message'=>'Peserta pada sesi court sudah berubah. Muat ulang halaman wasit.'],409);

        $pdo->beginTransaction();

        $pdo->exec("CREATE TABLE IF NOT EXISTS penilaian_sementara (court_id INT NOT NULL, posisi_juri INT NOT NULL, peserta_id INT NOT NULL, nilai_komposisi DECIMAL(5,2) NOT NULL DEFAULT 0, nilai_teknik DECIMAL(5,2) NOT NULL DEFAULT 0, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, PRIMARY KEY(court_id,posisi_juri,peserta_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $st = $pdo->prepare("INSERT INTO penilaian_sementara (court_id,posisi_juri,peserta_id,nilai_komposisi,nilai_teknik) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE nilai_komposisi=VALUES(nilai_komposisi), nilai_teknik=VALUES(nilai_teknik)");
        $st->execute([$courtId,$position,$atletId,$komposisi,$teknik]);

        $pdo->exec("CREATE TABLE IF NOT EXISTS audit_trail_nilai (id BIGINT AUTO_INCREMENT PRIMARY KEY, court_id INT NOT NULL, peserta_id INT NOT NULL, posisi_juri INT NOT NULL, nilai_komposisi DECIMAL(5,2) NOT NULL, nilai_teknik DECIMAL(5,2) NOT NULL, total_juri DECIMAL(6,2) NOT NULL, waktu_submit TIMESTAMP DEFAULT CURRENT_TIMESTAMP, KEY idx_audit_score(court_id,peserta_id,posisi_juri)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        
        $totalJuri = $komposisi + $teknik;
        $st = $pdo->prepare("INSERT INTO audit_trail_nilai (court_id,peserta_id,posisi_juri,nilai_komposisi,nilai_teknik,total_juri) VALUES(?,?,?,?,?,?)");
        $st->execute([$courtId,$atletId,$position,$komposisi,$teknik,$totalJuri]);

        $st = $pdo->prepare("SELECT COALESCE(SUM(nilai_komposisi+nilai_teknik),0) AS total_akumulasi, COUNT(*) AS jumlah_juri FROM penilaian_sementara WHERE court_id=? AND peserta_id=?");
        $st->execute([$courtId,$atletId]);
        $summary = $st->fetch(PDO::FETCH_ASSOC);
        $total = (float)($summary['total_akumulasi'] ?? 0);

        $pdo->exec("CREATE TABLE IF NOT EXISTS hasil_embu (id INT AUTO_INCREMENT PRIMARY KEY, peserta_id INT NOT NULL, kelas_id INT NOT NULL, total_nilai DECIMAL(7,2) NOT NULL DEFAULT 0, denda DECIMAL(7,2) NOT NULL DEFAULT 0, detail_juri TEXT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, UNIQUE KEY uk_peserta_kelas(peserta_id,kelas_id), KEY idx_embu_kelas(kelas_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $st = $pdo->prepare("SELECT posisi_juri,nilai_komposisi,nilai_teknik FROM penilaian_sementara WHERE court_id=? AND peserta_id=? ORDER BY posisi_juri");
        $st->execute([$courtId,$atletId]);
        $details = $st->fetchAll(PDO::FETCH_ASSOC);

        $st = $pdo->prepare("INSERT INTO hasil_embu (peserta_id,kelas_id,total_nilai,detail_juri) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE total_nilai=VALUES(total_nilai), detail_juri=VALUES(detail_juri), updated_at=CURRENT_TIMESTAMP");
        $st->execute([$atletId, $kelasId, $total, json_encode($details,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)]);

        /* ====================================================
           JEMBATAN BAGAN: BERBASIS NOMOR UNDIAN (MATEMATIS & 100% AKURAT)
           ==================================================== */
        try {
            $pdo->exec("CREATE TABLE IF NOT EXISTS log_skor_bagan (kelas_id INT, match_id VARCHAR(15), skor_merah VARCHAR(20) NULL, skor_putih VARCHAR(20) NULL, PRIMARY KEY (kelas_id, match_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

            // Ambil nomor_undian peserta ini dari tabel hasil_drawing
            $st_seed = $pdo->prepare("SELECT nomor_undian FROM hasil_drawing WHERE peserta_id = ? AND kelas_id = ? LIMIT 1");
            $st_seed->execute([$atletId, $kelasId]);
            $seed = (int)($st_seed->fetchColumn() ?: 0);

            if ($seed > 0) {
                $match_id = '';
                $is_merah = true;

                // Pemetaan posisi berdasarkan seed standar 8-Team
                if ($seed === 1) { $match_id = 'G-1'; $is_merah = true; }
                elseif ($seed === 8) { $match_id = 'G-1'; $is_merah = false; }
                elseif ($seed === 4) { $match_id = 'G-2'; $is_merah = true; }
                elseif ($seed === 5) { $match_id = 'G-2'; $is_merah = false; }
                elseif ($seed === 3) { $match_id = 'G-3'; $is_merah = true; }
                elseif ($seed === 6) { $match_id = 'G-3'; $is_merah = false; }
                elseif ($seed === 2) { $match_id = 'G-4'; $is_merah = true; }
                elseif ($seed === 7) { $match_id = 'G-4'; $is_merah = false; }

                if ($match_id !== '') {
                    $val = number_format((float)$total, 2, '.', '');
                    
                    // Cek data log_skor_bagan yang ada
                    $st_chk = $pdo->prepare("SELECT skor_merah, skor_putih FROM log_skor_bagan WHERE kelas_id = ? AND match_id = ?");
                    $st_chk->execute([$kelasId, $match_id]);
                    $existing = $st_chk->fetch(PDO::FETCH_ASSOC);

                    if ($existing) {
                        $sm = $is_merah ? $val : $existing['skor_merah'];
                        $sp = !$is_merah ? $val : $existing['skor_putih'];
                        $pdo->prepare("UPDATE log_skor_bagan SET skor_merah = ?, skor_putih = ? WHERE kelas_id = ? AND match_id = ?")
                            ->execute([$sm, $sp, $kelasId, $match_id]);
                    } else {
                        $sm = $is_merah ? $val : null;
                        $sp = !$is_merah ? $val : null;
                        $pdo->prepare("INSERT INTO log_skor_bagan (kelas_id, match_id, skor_merah, skor_putih) VALUES (?, ?, ?, ?)")
                            ->execute([$kelasId, $match_id, $sm, $sp]);
                    }
                }
            }
        } catch (Throwable $t) {
            error_log('[Bridge Seed Embu] ' . $t->getMessage());
        }
        /* ==================================================== */

        $pdo->commit();

        respond([
            'status'=>'success', 'message'=>'Nilai berhasil disimpan.', 'drawing_id'=>$drawingId,
            'peserta_id'=>$atletId, 'kelas_id'=>$kelasId, 'jumlah_juri'=>(int)($summary['jumlah_juri'] ?? 0),
            'total_nilai'=>round($total,2)
        ]);
    }

    if ($method === 'GET') {
        $courtId = (int)($_GET['court_id'] ?? 0);
        $suppliedId = (int)($_GET['peserta_id'] ?? 0);
        if ($courtId <= 0 || $suppliedId <= 0) respond(['status'=>'success','data'=>[]]);

        $drawing = resolveDrawing($pdo,$courtId,$suppliedId);
        if (!$drawing) respond(['status'=>'success','data'=>[]]);

        $atletId = (int)$drawing['peserta_id'];
        $st = $pdo->prepare("SELECT posisi_juri,nilai_komposisi,nilai_teknik FROM penilaian_sementara WHERE court_id=? AND peserta_id=? ORDER BY posisi_juri");
        $st->execute([$courtId,$atletId]);
        
        $data = $st->fetchAll(PDO::FETCH_ASSOC);
        
        if (empty($data)) {
            $data = [
                ['posisi_juri'=>1, 'nilai_komposisi'=>0, 'nilai_teknik'=>0],
                ['posisi_juri'=>2, 'nilai_komposisi'=>0, 'nilai_teknik'=>0],
                ['posisi_juri'=>3, 'nilai_komposisi'=>0, 'nilai_teknik'=>0],
                ['posisi_juri'=>4, 'nilai_komposisi'=>0, 'nilai_teknik'=>0],
                ['posisi_juri'=>5, 'nilai_komposisi'=>0, 'nilai_teknik'=>0],
            ];
        }

        respond(['status'=>'success', 'data'=>$data, 'drawing_id'=>(int)$drawing['id'], 'peserta_id'=>$atletId]);
    }

    respond(['status'=>'error','message'=>'Method tidak didukung'],405);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    respond(['status'=>'error','message'=>'Terjadi kesalahan server.'],500);
}