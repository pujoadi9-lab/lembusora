<?php
// pantau_bagan_official.php
// Portal publik READ ONLY untuk Manager Official memantau bagan pertandingan.
// Turunan tampilan drawing_bagan.php, tetapi TANPA login Admin, TANPA sidebar,
// TANPA tombol drawing/simpan, dan menolak seluruh request non-GET.

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    http_response_code(405);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['status'=>'error','message'=>'Mode Pantau Bagan bersifat read only.']);
    exit;
}

require_once __DIR__ . '/config.php';

// HEMAT SERVER V1: endpoint lama didelegasikan ke fingerprint kecil.
if (($_GET['action'] ?? '') === 'score_version') {
    require __DIR__ . '/api_bagan_official_version.php';
    exit;
}

// Action lain sengaja tidak tersedia pada portal Official.
if (isset($_GET['action']) && $_GET['action'] !== '') {
    http_response_code(404);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['status'=>'error','message'=>'Action tidak tersedia pada mode read only.']);
    exit;
}

// Variabel kompatibilitas untuk blok legacy drawing yang tidak dipakai di mode publik.
$drawing_session_key = '';
$drawing_admin_id = 0;
$drawing_admin_nama = 'Official';
$dbScores = [];
$kelas_id_aktif = $_GET['kelas_id'] ?? $_GET['kelas'] ?? 0;
$return_court = max(1, (int)($_GET['court'] ?? 1));
if ($kelas_id_aktif > 0) {
    try {
        $st_sc = $pdo->prepare("SELECT match_id, skor_merah, skor_putih FROM log_skor_bagan WHERE kelas_id = ?");
        $st_sc->execute([$kelas_id_aktif]);
        $dbScores = $st_sc->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        $dbScores = [];
    }
}

// --------------------------------------------------------------------------
// SINKRONISASI AUTHORITATIVE BAGAN -> RUNDOWN
// Dipakai setelah bagan selesai menghitung jalur aktual. Hanya memperbarui
// atlet_merah/atlet_putih pada baris G-x yang sudah ada; tidak mengubah urutan,
// court, kategori, status, atau struktur utama rundown.
// --------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (($_GET['action'] ?? '') === 'sync_rundown_from_bagan')) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

    try {
        $payload = json_decode(file_get_contents('php://input'), true);
        if (!is_array($payload)) $payload = [];

        $kelasIdSync = (int)($payload['kelas_id'] ?? $_GET['kelas_id'] ?? 0);
        $matchups = $payload['matchups'] ?? [];
        if ($kelasIdSync <= 0 || !is_array($matchups)) {
            throw new RuntimeException('Data sinkronisasi bagan tidak valid.');
        }

        $map = [];
        foreach ($matchups as $m) {
            if (!is_array($m)) continue;
            $matchId = strtoupper(trim((string)($m['match_id'] ?? '')));
            if (!preg_match('/^G-(\d+)$/', $matchId, $mm)) continue;

            $merah = trim(html_entity_decode((string)($m['atlet_merah'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $putih = trim(html_entity_decode((string)($m['atlet_putih'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if (function_exists('mb_substr')) {
                $merah = mb_substr($merah, 0, 1000, 'UTF-8');
                $putih = mb_substr($putih, 0, 1000, 'UTF-8');
            } else {
                $merah = substr($merah, 0, 1000);
                $putih = substr($putih, 0, 1000);
            }
            $kontMerah = trim(html_entity_decode((string)($m['kontingen_merah'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $kontPutih = trim(html_entity_decode((string)($m['kontingen_putih'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $map['G-' . (int)$mm[1]] = [$merah, $kontMerah, $putih, $kontPutih];
        }

        if (!$map) {
            echo json_encode(['status' => 'success', 'updated' => 0]);
            exit;
        }

        $stRows = $pdo->prepare("SELECT id, keterangan_partai, atlet_merah, atlet_putih, kontingen_merah, kontingen_putih FROM rundown_detail WHERE master_kelas_id = ?");
        $stRows->execute([$kelasIdSync]);
        $rows = $stRows->fetchAll(PDO::FETCH_ASSOC);

        $stUpd = $pdo->prepare("UPDATE rundown_detail SET atlet_merah = ?, kontingen_merah = ?, atlet_putih = ?, kontingen_putih = ? WHERE id = ? AND master_kelas_id = ?");
        $updated = 0;

        foreach ($rows as $row) {
            $ket = (string)($row['keterangan_partai'] ?? '');
            if (!preg_match('/\bG-?\s*(\d+)\b/i', $ket, $gm)) continue;
            $key = 'G-' . (int)$gm[1];
            if (!isset($map[$key])) continue;

            [$merahBaru, $kontMerahBaru, $putihBaru, $kontPutihBaru] = $map[$key];
            $merahLama = trim((string)($row['atlet_merah'] ?? ''));
            $putihLama = trim((string)($row['atlet_putih'] ?? ''));
            $kontMerahLama = trim((string)($row['kontingen_merah'] ?? ''));
            $kontPutihLama = trim((string)($row['kontingen_putih'] ?? ''));

            if ($merahBaru === '') $merahBaru = $merahLama;
            if ($putihBaru === '') $putihBaru = $putihLama;
            if ($kontMerahBaru === '' && $merahBaru === $merahLama) $kontMerahBaru = $kontMerahLama;
            if ($kontPutihBaru === '' && $putihBaru === $putihLama) $kontPutihBaru = $kontPutihLama;

            if ($merahBaru !== $merahLama || $putihBaru !== $putihLama || $kontMerahBaru !== $kontMerahLama || $kontPutihBaru !== $kontPutihLama) {
                $stUpd->execute([$merahBaru, $kontMerahBaru, $putihBaru, $kontPutihBaru, (int)$row['id'], $kelasIdSync]);
                $updated += $stUpd->rowCount() > 0 ? 1 : 0;
            }
        }

        echo json_encode(['status' => 'success', 'updated' => $updated]);
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
    exit;
}

// --------------------------------------------------------------------------
// PROTOKOL DRAWING RESMI 3 PUTARAN + AUDIT TRAIL
// - Setiap mode drawing memiliki maksimal 3 putaran.
// - Putaran ke-3 adalah hasil FINAL.
// - Hasil setiap putaran disimpan sebagai jejak audit dan tidak dapat ditimpa.
// - Pengacakan di browser memakai Web Crypto (crypto.getRandomValues), bukan Math.random.
// --------------------------------------------------------------------------
// OPTIMASI B2 RESOURCE:
// Schema drawing_audit_log, drawing_protocol_state, drawing_audit_log_v2, dan
// drawing_live_state sudah tersedia di database produksi. Jangan menjalankan
// CREATE/ALTER TABLE pada request Drawing/Live karena dapat memicu metadata lock.

// --------------------------------------------------------------------------
// PROTOKOL DRAWING V2 — memisahkan RIWAYAT LAMA dari SESI DRAWING AKTIF.
// Ini mencegah kelas berstatus "Belum Diundi" terkunci hanya karena pernah
// dipakai untuk uji coba/drawing lama. Riwayat lama tetap utuh di tabel legacy.
// --------------------------------------------------------------------------

// --------------------------------------------------------------------------
// LIVE DRAWING STATE (SESSION-SCOPED)
// Handler lama tetap dipertahankan untuk kompatibilitas, tetapi halaman B2
// menggunakan api_drawing_realtime.php yang jauh lebih ringan.
// --------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (($_GET['action'] ?? '') === 'live_state_set')) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    try {
        $payload = json_decode(file_get_contents('php://input'), true);
        if (!is_array($payload)) throw new RuntimeException('State Live Drawing tidak valid.');

        // Batasi hanya field yang memang dipakai oleh Live Drawing.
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
            'sentAt' => (int)($payload['sentAt'] ?? round(microtime(true) * 1000))
        ];

        $sessionKey = $drawing_session_key;
        if ($sessionKey === '') throw new RuntimeException('Sesi Live Drawing tidak tersedia.');

        $json = json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) throw new RuntimeException('State Live Drawing gagal diserialisasi.');

        $st = $pdo->prepare("
            INSERT INTO drawing_live_state (session_key, state_json)
            VALUES (?, ?)
            ON DUPLICATE KEY UPDATE state_json = VALUES(state_json), updated_at = CURRENT_TIMESTAMP
        ");
        $st->execute([$sessionKey, $json]);

        echo json_encode(['status' => 'success', 'sentAt' => $state['sentAt']]);
    } catch (Throwable $e) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && (($_GET['action'] ?? '') === 'live_state_get')) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    try {
        $sessionKey = $drawing_session_key;
        $st = $pdo->prepare("SELECT state_json, updated_at FROM drawing_live_state WHERE session_key = ? LIMIT 1");
        $st->execute([$sessionKey]);
        $row = $st->fetch(PDO::FETCH_ASSOC);

        $state = null;
        if ($row && !empty($row['state_json'])) {
            $decoded = json_decode((string)$row['state_json'], true);
            if (is_array($decoded)) $state = $decoded;
        }

        echo json_encode([
            'status' => 'success',
            'state' => $state,
            'updated_at' => $row['updated_at'] ?? null
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    } catch (Throwable $e) {
        echo json_encode(['status' => 'success', 'state' => null]);
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (($_GET['action'] ?? '') === 'record_drawing_round')) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

    try {
        $payload = json_decode(file_get_contents('php://input'), true);
        if (!is_array($payload)) throw new RuntimeException('Payload drawing tidak valid.');

        $kelasIdAudit = (int)($payload['kelas_id'] ?? 0);
        $drawingKey = strtolower(trim((string)($payload['drawing_key'] ?? 'main')));
        $roundNo = (int)($payload['round_no'] ?? 0);
        $sistemAudit = strtolower(trim((string)($payload['sistem'] ?? '')));
        $hasil = $payload['hasil'] ?? null;

        $allowedKeys = ['main', 'pool', 'game1', 'game2'];
        if (!in_array($drawingKey, $allowedKeys, true)) throw new RuntimeException('Jenis drawing tidak valid.');
        if ($kelasIdAudit <= 0 || $roundNo < 1 || $roundNo > 3 || !is_array($hasil) || empty($hasil)) {
            throw new RuntimeException('Data putaran drawing tidak lengkap.');
        }

        $stStatus = $pdo->prepare("SELECT status_drawing FROM master_kelas WHERE id = ? LIMIT 1");
        $stStatus->execute([$kelasIdAudit]);
        $statusDrawingAudit = (string)($stStatus->fetchColumn() ?: 'Belum Diundi');
        if (strcasecmp($statusDrawingAudit, 'Sudah Diundi') === 0) {
            throw new RuntimeException('Drawing kelas ini sudah dikunci/disimpan.');
        }

        // Satu kelas hanya punya satu run drawing aktif. Riwayat run lama tidak
        // dipakai untuk menentukan tombol 1/3, 2/3, 3/3 pada kelas Belum Diundi.
        $stRun = $pdo->prepare("SELECT run_id, status FROM drawing_protocol_state WHERE kelas_id = ? LIMIT 1");
        $stRun->execute([$kelasIdAudit]);
        $runRow = $stRun->fetch(PDO::FETCH_ASSOC);

        if (!$runRow) {
            if ($roundNo !== 1) {
                throw new RuntimeException('Sesi drawing aktif belum dimulai. Mulai dari putaran 1/3.');
            }
            $runId = bin2hex(random_bytes(16));
            $stCreateRun = $pdo->prepare("INSERT INTO drawing_protocol_state (kelas_id, run_id, status) VALUES (?, ?, 'ACTIVE')");
            $stCreateRun->execute([$kelasIdAudit, $runId]);
            $runStatus = 'ACTIVE';
        } else {
            $runId = (string)$runRow['run_id'];
            $runStatus = strtoupper((string)($runRow['status'] ?? 'ACTIVE'));
            if ($runStatus === 'SAVED') {
                // RESET-SAFE B2.2:
                // Jika master_kelas sudah kembali "Belum Diundi", berarti admin memang
                // telah mereset drawing. Baris protocol SAVED dari run lama tidak boleh
                // mengunci drawing baru. Mulai run baru saat tombol 1/3 ditekan, tetapi
                // riwayat audit run lama tetap utuh karena memakai run_id yang berbeda.
                if ($roundNo !== 1) {
                    throw new RuntimeException('Drawing telah direset. Mulai kembali dari putaran 1/3.');
                }
                $runId = bin2hex(random_bytes(16));
                $stRestartRun = $pdo->prepare("UPDATE drawing_protocol_state SET run_id = ?, status = 'ACTIVE', started_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP WHERE kelas_id = ?");
                $stRestartRun->execute([$runId, $kelasIdAudit]);
                $runStatus = 'ACTIVE';
            }
            if ($runStatus === 'FINAL_PENDING' && $roundNo <= 3) {
                throw new RuntimeException('Putaran final sudah selesai. Silakan simpan ulang hasil final, bukan mengacak ulang.');
            }
        }

        $stLast = $pdo->prepare("SELECT COALESCE(MAX(round_no),0) FROM drawing_audit_log_v2 WHERE kelas_id = ? AND run_id = ? AND drawing_key = ?");
        $stLast->execute([$kelasIdAudit, $runId, $drawingKey]);
        $lastRound = (int)$stLast->fetchColumn();
        $expected = $lastRound + 1;
        if ($roundNo !== $expected) {
            throw new RuntimeException('Urutan putaran tidak sesuai. Putaran berikutnya seharusnya ' . $expected . '/3.');
        }

        $hasilJson = json_encode($hasil, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($hasilJson === false) throw new RuntimeException('Hasil drawing tidak dapat diserialisasi.');
        $hasilHash = hash('sha256', $hasilJson);

        $adminId = $drawing_admin_id;
        $adminNama = $drawing_admin_nama;

        $stIns = $pdo->prepare("INSERT INTO drawing_audit_log_v2 (kelas_id, run_id, drawing_key, round_no, sistem, hasil_json, hasil_hash, admin_id, admin_nama) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stIns->execute([$kelasIdAudit, $runId, $drawingKey, $roundNo, $sistemAudit, $hasilJson, $hasilHash, $adminId ?: null, $adminNama]);

        // Untuk sistem dua-kali, FINAL_PENDING baru aktif setelah Game 1 dan Game 2
        // sama-sama 3/3. Untuk sistem lain, putaran ke-3 langsung final-pending.
        $markFinalPending = false;
        if ($sistemAudit === 'dua_kali') {
            $stBoth = $pdo->prepare("SELECT drawing_key, MAX(round_no) AS max_round FROM drawing_audit_log_v2 WHERE kelas_id = ? AND run_id = ? AND drawing_key IN ('game1','game2') GROUP BY drawing_key");
            $stBoth->execute([$kelasIdAudit, $runId]);
            $counts = ['game1' => 0, 'game2' => 0];
            foreach ($stBoth->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $k = (string)($r['drawing_key'] ?? '');
                if (isset($counts[$k])) $counts[$k] = (int)($r['max_round'] ?? 0);
            }
            $markFinalPending = ($counts['game1'] >= 3 && $counts['game2'] >= 3);
        } else {
            $markFinalPending = ($roundNo === 3);
        }

        if ($markFinalPending) {
            $pdo->prepare("UPDATE drawing_protocol_state SET status = 'FINAL_PENDING', updated_at = CURRENT_TIMESTAMP WHERE kelas_id = ? AND run_id = ?")
                ->execute([$kelasIdAudit, $runId]);
        }

        echo json_encode([
            'status' => 'success',
            'round_no' => $roundNo,
            'drawing_key' => $drawingKey,
            'run_id' => $runId,
            'hash' => $hasilHash,
            'is_final' => ($roundNo === 3),
            'protocol_final_pending' => $markFinalPending
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    } catch (Throwable $e) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    exit;
}

// Tandai protokol sebagai SAVED hanya setelah proses_simpan_drawing.php benar-benar
// mengubah status master_kelas menjadi "Sudah Diundi".
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (($_GET['action'] ?? '') === 'mark_drawing_protocol_saved')) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    try {
        $payload = json_decode(file_get_contents('php://input'), true);
        $kelasId = (int)($payload['kelas_id'] ?? 0);
        if ($kelasId <= 0) throw new RuntimeException('Kelas tidak valid.');

        $st = $pdo->prepare("SELECT status_drawing FROM master_kelas WHERE id = ? LIMIT 1");
        $st->execute([$kelasId]);
        $status = (string)($st->fetchColumn() ?: 'Belum Diundi');
        if (strcasecmp($status, 'Sudah Diundi') !== 0) {
            echo json_encode(['status' => 'pending', 'message' => 'Status kelas belum berubah menjadi Sudah Diundi.']);
            exit;
        }
        $pdo->prepare("UPDATE drawing_protocol_state SET status = 'SAVED', updated_at = CURRENT_TIMESTAMP WHERE kelas_id = ?")
            ->execute([$kelasId]);
        echo json_encode(['status' => 'success']);
    } catch (Throwable $e) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
    exit;
}

// Ambil konfigurasi sistem default global dari tabel config_sistem_kejuaraan
$global_config_sistem = ['Randori' => 'Sistem Gugur (Single Elimination)', 'Embu' => 'Babak Penyisihan (Pool)'];
try {
    $stmt_cfg = $pdo->query("SELECT jenis_lomba, sistem_default FROM config_sistem_kejuaraan");
    while ($row_cfg = $stmt_cfg->fetch(PDO::FETCH_ASSOC)) {
        $global_config_sistem[$row_cfg['jenis_lomba']] = $row_cfg['sistem_default'];
    }
} catch (PDOException $e) {}

$stmt_kelas = $pdo->query("SELECT id, nama_kategori as nama, jenis_lomba as jenis, sistem_pertandingan, status_drawing FROM master_kelas WHERE status_drawing = 'Sudah Diundi' ORDER BY jenis_lomba DESC, nama_kategori ASC");
$daftar_kelas = $stmt_kelas->fetchAll(PDO::FETCH_ASSOC);

$requested_kelas_id = isset($_GET['kelas_id']) ? (int)$_GET['kelas_id'] : 0;
$valid_kelas_ids = array_map('intval', array_column($daftar_kelas, 'id'));
$kelas_id_terpilih = in_array($requested_kelas_id, $valid_kelas_ids, true)
    ? $requested_kelas_id
    : (int)($daftar_kelas[0]['id'] ?? 0);

$kategori_terpilih = "";
$jenis_lomba_terpilih = "";
$status_kategori_terpilih = "Belum Diundi";
$sistem_pertandingan_kelas = "";

foreach ($daftar_kelas as $k) {
    if ($k['id'] == $kelas_id_terpilih) {
        $kategori_terpilih = trim($k['nama']);
        $jenis_lomba_terpilih = strtolower(trim($k['jenis']));
        $status_kategori_terpilih = $k['status_drawing'] ?? 'Belum Diundi';
        $sistem_pertandingan_kelas = $k['sistem_pertandingan'] ?? '';
        break;
    }
}

$is_randori = ($jenis_lomba_terpilih === 'randori');
$kategori_lower = strtolower($kategori_terpilih);

$is_tandoku = (strpos($kategori_lower, 'tandoku') !== false || strpos($kategori_lower, 'solo') !== false || strpos($kategori_lower, 'perorangan') !== false);
$is_berpasangan = (!$is_tandoku && (strpos($kategori_lower, 'berpasangan') !== false || strpos($kategori_lower, 'pairs') !== false));
$is_beregu = (strpos($kategori_lower, 'beregu') !== false || strpos($kategori_lower, 'team') !== false || strpos($kategori_lower, 'group') !== false);

$drawing_audit_counts = ['main' => 0, 'pool' => 0, 'game1' => 0, 'game2' => 0];
$drawing_audit_rows = [];
$drawing_final_payloads = [];
$drawing_started_system = '';
$drawing_protocol_status = '';
$drawing_protocol_run_id = '';

if ($kelas_id_terpilih > 0 && strcasecmp($status_kategori_terpilih, 'Sudah Diundi') !== 0) {
    try {
        // Hanya run V2 yang AKTIF/FINAL_PENDING yang boleh mengunci progres tombol.
        // Audit legacy dari uji coba sebelumnya tidak lagi memengaruhi kelas Belum Diundi.
        $stRun = $pdo->prepare("SELECT run_id, status FROM drawing_protocol_state WHERE kelas_id = ? AND status IN ('ACTIVE','FINAL_PENDING') LIMIT 1");
        $stRun->execute([$kelas_id_terpilih]);
        $runRow = $stRun->fetch(PDO::FETCH_ASSOC);

        if ($runRow) {
            $drawing_protocol_run_id = (string)($runRow['run_id'] ?? '');
            $drawing_protocol_status = strtoupper((string)($runRow['status'] ?? 'ACTIVE'));

            $stAudit = $pdo->prepare("SELECT drawing_key, round_no, sistem, hasil_json, hasil_hash, admin_nama, created_at FROM drawing_audit_log_v2 WHERE kelas_id = ? AND run_id = ? ORDER BY drawing_key ASC, round_no ASC");
            $stAudit->execute([$kelas_id_terpilih, $drawing_protocol_run_id]);
            $drawing_audit_rows = $stAudit->fetchAll(PDO::FETCH_ASSOC);
            foreach ($drawing_audit_rows as $ar) {
                $key = (string)($ar['drawing_key'] ?? 'main');
                $rn = (int)($ar['round_no'] ?? 0);
                if ($drawing_started_system === '' && !empty($ar['sistem'])) {
                    $drawing_started_system = (string)$ar['sistem'];
                }
                if (array_key_exists($key, $drawing_audit_counts)) {
                    $drawing_audit_counts[$key] = max($drawing_audit_counts[$key], $rn);
                }
                if ($rn === 3) {
                    $decoded = json_decode((string)($ar['hasil_json'] ?? ''), true);
                    if (is_array($decoded)) $drawing_final_payloads[$key] = $decoded;
                }
            }
        }
    } catch (Throwable $e) {
        $drawing_audit_rows = [];
        $drawing_protocol_status = '';
        $drawing_protocol_run_id = '';
    }
}
$drawing_has_started = array_sum($drawing_audit_counts) > 0;

$peserta_lolos = [];
$sudah_diundi = ($status_kategori_terpilih === 'Sudah Diundi');
$saved_rows = [];
$active_system_db = 'gugur';

// Ambil data skor dari tabel
$saved_scores = [];
$saved_embu_scores = [];
$saved_embu_outcomes = [];
if (!empty($kelas_id_terpilih)) {
    try {
        // --- JEMBATAN SKOR BAGAN ---
        // OPTIMASI B2: schema log_skor_bagan sudah terpasang; tidak ada DDL saat runtime.
        // Ambil skor Randori langsung dari tabel jembatan
        $stmt_sc = $pdo->prepare("SELECT match_id, skor_merah, skor_putih FROM log_skor_bagan WHERE kelas_id = ?");
        $stmt_sc->execute([$kelas_id_terpilih]);
        $saved_scores = $stmt_sc->fetchAll(PDO::FETCH_ASSOC);
        // ---------------------------------------

        // Nilai Total Embu (Tetap dipertahankan)
        $stmt_embu = $pdo->prepare("SELECT peserta_id, total_nilai FROM hasil_embu WHERE kelas_id = ?");
        $stmt_embu->execute([$kelas_id_terpilih]);
        $saved_embu_scores = $stmt_embu->fetchAll(PDO::FETCH_ASSOC);

        // Keputusan resmi Embu per G-x. Ini wajib dibaca terpisah dari skor karena
        // pada tie-break total Merah dan Putih dapat sama tetapi pemenang sudah sah.
        // hasil_embu.peserta_id pada alur scoring adalah rundown_detail.id.
        $stmt_embu_outcome = $pdo->prepare("
            SELECT he.id, he.peserta_id, he.total_nilai_merah, he.total_nilai_putih, he.pemenang, rd.keterangan_partai
            FROM hasil_embu he
            INNER JOIN rundown_detail rd ON rd.id = he.peserta_id
            WHERE he.kelas_id = ? AND rd.master_kelas_id = ?
            ORDER BY he.id DESC
        ");
        $stmt_embu_outcome->execute([$kelas_id_terpilih, $kelas_id_terpilih]);
        $seenEmbuMatch = [];
        foreach ($stmt_embu_outcome->fetchAll(PDO::FETCH_ASSOC) as $rowOutcome) {
            if (!preg_match('/\bG-?\s*(\d+)\b/i', (string)($rowOutcome['keterangan_partai'] ?? ''), $gmOutcome)) continue;
            $matchIdOutcome = 'G-' . (int)$gmOutcome[1];
            if (isset($seenEmbuMatch[$matchIdOutcome])) continue; // ORDER BY id DESC = hasil terbaru
            $seenEmbuMatch[$matchIdOutcome] = true;
            $saved_embu_outcomes[] = [
                'match_id' => $matchIdOutcome,
                'pemenang' => strtolower(trim((string)($rowOutcome['pemenang'] ?? ''))),
                'total_nilai_merah' => (float)($rowOutcome['total_nilai_merah'] ?? 0),
                'total_nilai_putih' => (float)($rowOutcome['total_nilai_putih'] ?? 0),
                'rundown_id' => (int)($rowOutcome['peserta_id'] ?? 0),
            ];
        }
        
    } catch (\Exception $e) {
        $saved_scores = [];
        $saved_embu_scores = [];
        $saved_embu_outcomes = [];
    }
}

// --------------------------------------------------------------------------
// AUTO REFRESH BAGAN SAAT SKOR PERTANDINGAN BERUBAH
// Signature hanya memakai skor FINAL: log_skor_bagan + penilaian_embu_disahkan.
// Dengan begitu autosave nilai sementara EMBU tidak memicu refresh bagan.
// --------------------------------------------------------------------------
function getDrawingScoreSignature(PDO $pdo, int $kelasId): string {
    if ($kelasId <= 0) return hash('sha256', 'kelas:0');

    $payload = ['bagan' => [], 'embu_final' => [], 'embu_outcome' => []];

    try {
        $st = $pdo->prepare("SELECT match_id, skor_merah, skor_putih FROM log_skor_bagan WHERE kelas_id = ? ORDER BY match_id ASC");
        $st->execute([$kelasId]);
        $payload['bagan'] = $st->fetchAll(PDO::FETCH_ASSOC);
    } catch (\Throwable $e) {}

    try {
        $st = $pdo->prepare("SELECT peserta_id, sudut, nilai_murni, denda, total_nilai, disahkan_at FROM penilaian_embu_disahkan WHERE kelas_id = ? ORDER BY peserta_id ASC, sudut ASC");
        $st->execute([$kelasId]);
        $payload['embu_final'] = $st->fetchAll(PDO::FETCH_ASSOC);
    } catch (\Throwable $e) {}

    // Pemenang resmi harus ikut signature. Pada tie-break skor akhir dapat tetap sama,
    // tetapi hasil resmi berubah dari NULL menjadi merah/putih.
    try {
        $st = $pdo->prepare("SELECT id, peserta_id, total_nilai_merah, total_nilai_putih, pemenang FROM hasil_embu WHERE kelas_id = ? ORDER BY id ASC");
        $st->execute([$kelasId]);
        $payload['embu_outcome'] = $st->fetchAll(PDO::FETCH_ASSOC);
    } catch (\Throwable $e) {}

    return hash('sha256', json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}

$score_signature = ''; // baseline fingerprint diambil pada polling pertama

if (($_GET['action'] ?? '') === 'score_version') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    echo json_encode([
        'status' => 'success',
        'kelas_id' => (int)$kelas_id_terpilih,
        'signature' => $score_signature,
        'server_time' => time()
    ]);
    exit;
}

// Fungsi helper pemetaan string sistem ke kode sistem bagan
function mapSistemToCode($textSystem, $jenisLomba) {
    $t = strtolower(trim($textSystem));
    if (strpos($t, 'gugur') !== false || strpos($t, 'single') !== false) {
        return 'gugur';
    }
    if (strpos($t, 'double') !== false) {
        return 'double_elim';
    }
    if (strpos($t, 'pool') !== false) {
        return 'pool';
    }
    if (strpos($t, 'babak 1') !== false || strpos($t, 'non pool') !== false || strpos($t, '2 kali') !== false) {
        return 'dua_kali';
    }
    if (strpos($t, '1 x main') !== false || strpos($t, 'final langsung') !== false) {
        return 'final_langsung';
    }
    return (strtolower($jenisLomba) === 'randori') ? 'gugur' : 'pool';
}

function fetchPesertaTunggal(PDO $pdo, string $kategori, bool $filterTimbangGagal): array {
    $sql = "
        SELECT a.id, a.nama_lengkap as nama, '-' as nama_atlet_2, k.nama_kontingen as dojo, 0 as nomor_undian, '' as anggota_regu 
        FROM pemetaan_by_name pbn 
        JOIN atlet a ON pbn.atlet_id = a.id 
        JOIN kontingen k ON a.kontingen_id = k.id 
        WHERE (pbn.kategori_tanding = :kategori OR LOWER(TRIM(pbn.kategori_tanding)) = LOWER(TRIM(:kategori)))
        " . ($filterTimbangGagal ? "AND (a.status_timbang IS NULL OR a.status_timbang != 'Gagal')" : "") . "
        ORDER BY k.nama_kontingen ASC, a.nama_lengkap ASC
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':kategori' => $kategori]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function formatAnggotaReguListHtml($anggotaRegu) {
    $anggotaRegu = trim((string) ($anggotaRegu ?? ''));
    if ($anggotaRegu === '') {
        return '<p class="text-gray-400 italic">-</p>';
    }

    $items = preg_split('/\s*(?:,|;|\r?\n)\s*/', $anggotaRegu, -1, PREG_SPLIT_NO_EMPTY);
    if (empty($items)) {
        return '<p class="text-gray-400 italic">-</p>';
    }

    $html = '<ol class="space-y-2 list-decimal pl-5">';
    foreach ($items as $item) {
        $html .= '<li class="pl-1 leading-relaxed text-gray-200 break-words">' . htmlspecialchars(trim($item)) . '</li>';
    }
    $html .= '</ol>';

    return $html;
}

if (!empty($kategori_terpilih)) {
    if ($is_randori || $is_tandoku) {
        try {
            $peserta_lolos = fetchPesertaTunggal($pdo, $kategori_terpilih, $is_randori);
        } catch (\Exception $ex) {
            $peserta_lolos = [];
        }
    } elseif ($is_berpasangan) {
        try {
            $sql_raw_pasangan = "
                SELECT pbn.id, a.id as atlet_id, a.nama_lengkap, k.nama_kontingen as dojo, 0 as nomor_undian
                FROM pemetaan_by_name pbn
                JOIN atlet a ON pbn.atlet_id = a.id
                JOIN kontingen k ON a.kontingen_id = k.id
                WHERE (pbn.kategori_tanding = :kategori OR LOWER(TRIM(pbn.kategori_tanding)) = LOWER(TRIM(:kategori)))
                ORDER BY k.nama_kontingen ASC, pbn.id ASC
            ";
            $stmt_b = $pdo->prepare($sql_raw_pasangan);
            $stmt_b->execute([':kategori' => $kategori_terpilih]);
            $rows = $stmt_b->fetchAll(PDO::FETCH_ASSOC);

            $temp_pairs = [];
            for ($i = 0; $i < count($rows); $i += 2) {
                $atlet1 = $rows[$i];
                $atlet2 = isset($rows[$i + 1]) ? $rows[$i + 1] : null;

                $temp_pairs[] = [
                    'id' => $atlet1['id'],
                    'nama' => $atlet1['nama_lengkap'],
                    'nama_atlet_2' => $atlet2 ? $atlet2['nama_lengkap'] : '(Belum Lengkap / 1 Orang)',
                    'dojo' => $atlet1['dojo'],
                    'nomor_undian' => 0,
                    'anggota_regu' => ''
                ];
            }
            $peserta_lolos = $temp_pairs;
        } catch (\Exception $e) {
            $peserta_lolos = [];
        }
    } elseif ($is_beregu) {
        try {
            $sql_beregu = "
                SELECT k.id, k.nama_kontingen as nama, 'Regu Resmi' as nama_atlet_2, k.nama_kontingen as dojo, 0 as nomor_undian,
                       GROUP_CONCAT(a.nama_lengkap SEPARATOR ', ') as anggota_regu
                FROM pemetaan_by_name pbn 
                JOIN atlet a ON pbn.atlet_id = a.id 
                JOIN kontingen k ON a.kontingen_id = k.id 
                WHERE (pbn.kategori_tanding = :kategori OR LOWER(TRIM(pbn.kategori_tanding)) = LOWER(TRIM(:kategori)))
                GROUP BY k.id, k.nama_kontingen
                ORDER BY k.nama_kontingen ASC
            ";
            $stmt_p = $pdo->prepare($sql_beregu);
            $stmt_p->execute([':kategori' => $kategori_terpilih]);
            $peserta_lolos = $stmt_p->fetchAll(PDO::FETCH_ASSOC);
        } catch (\Exception $e) {
            $peserta_lolos = [];
        }
    } else {
        try {
            $peserta_lolos = fetchPesertaTunggal($pdo, $kategori_terpilih, false);
        } catch (\Exception $ex) {
            $peserta_lolos = [];
        }
    }

    if ($sudah_diundi) {
        try {
            $stmt_saved = $pdo->prepare("SELECT peserta_id, nomor_undian, babak FROM hasil_drawing WHERE kelas_id = ?");
            $stmt_saved->execute([$kelas_id_terpilih]);
            $saved_rows = $stmt_saved->fetchAll(PDO::FETCH_ASSOC);

            $g1 = array_filter($saved_rows, fn($r) => ($r['babak'] ?? '') === 'GAME_1');
            $g2 = array_filter($saved_rows, fn($r) => ($r['babak'] ?? '') === 'GAME_2');
            $poolA = array_filter($saved_rows, fn($r) => ($r['babak'] ?? '') === 'POOL_A');
            $poolB = array_filter($saved_rows, fn($r) => ($r['babak'] ?? '') === 'POOL_B');
            $double_elim = array_filter($saved_rows, fn($r) => ($r['babak'] ?? '') === 'DOUBLE_ELIM');
            $gugur = array_filter($saved_rows, fn($r) => ($r['babak'] ?? '') === 'GUGUR');

            if (!empty($g1) && !empty($g2)) {
                $active_system_db = 'dua_kali';
            } elseif (!empty($poolA) || !empty($poolB)) {
                $active_system_db = 'pool';
            } elseif (!empty($double_elim)) {
                $active_system_db = 'double_elim';
            } elseif (!empty($gugur)) {
                $active_system_db = 'gugur';
            } else {
                $active_system_db = 'final_langsung';
            }
        } catch (\Exception $e) {
            $saved_rows = [];
        }
    } else {
        $target_system_text = $sistem_pertandingan_kelas;
        if (empty($target_system_text)) {
            $jenis_capital = ucfirst($jenis_lomba_terpilih);
            $target_system_text = $global_config_sistem[$jenis_capital] ?? ($is_randori ? 'Sistem Gugur (Single Elimination)' : 'Babak Penyisihan (Pool)');
        }
        $active_system_db = mapSistemToCode($target_system_text, $jenis_lomba_terpilih);
    }

    if ($sudah_diundi && !empty($saved_rows) && !empty($peserta_lolos) && in_array($active_system_db, ['gugur', 'double_elim', 'final_langsung'], true)) {
        $rows_urut = $saved_rows;
        usort($rows_urut, function($a, $b) {
            $cmp = ((int)($a['nomor_undian'] ?? 0)) <=> ((int)($b['nomor_undian'] ?? 0));
            if ($cmp !== 0) return $cmp;
            return strcmp((string)($a['babak'] ?? ''), (string)($b['babak'] ?? ''));
        });

        $map_peserta = [];
        foreach ($peserta_lolos as $p) {
            $map_peserta[(string)$p['id']] = $p;
        }

        $ordered = [];
        $seen = [];
        foreach ($rows_urut as $r) {
            $key = (string)($r['peserta_id'] ?? '');
            if ($key === '' || isset($seen[$key]) || !isset($map_peserta[$key])) continue;
            $item = $map_peserta[$key];
            $item['nomor_undian'] = (int)($r['nomor_undian'] ?? 0);
            $ordered[] = $item;
            $seen[$key] = true;
        }

        foreach ($peserta_lolos as $p) {
            $key = (string)$p['id'];
            if (!isset($seen[$key])) $ordered[] = $p;
        }
        if (!empty($ordered)) $peserta_lolos = $ordered;
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pantau Bagan Pertandingan - MASS KENSHI</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: { sans: ['Inter', 'sans-serif'] },
                    colors: {
                        pagebg: '#070b14', sidebarbg: '#0f172a', cardbg: '#131d2c', 
                        inputbg: '#090e18', bordergray: '#263448', kempo_red: '#dc2626', kempo_green: '#16a34a',
                        wb_color: '#3b82f6', lb_color: '#f97316'
                    }
                }
            }
        }
    </script>
    <style>
        @keyframes slideInRight {
            from { transform: translateX(100%); opacity: 0; }
            to { transform: translateX(0); opacity: 1; }
        }
        @keyframes fadeOut {
            from { opacity: 1; }
            to { opacity: 0; }
        }
        .toast-enter { animation: slideInRight 0.3s cubic-bezier(0.175, 0.885, 0.32, 1.275) forwards; }
        .toast-exit { animation: fadeOut 0.3s ease-out forwards; }
        
        .bracket-container {
            position: relative;
            overflow-x: auto;
            overflow-y: hidden;
            padding: 28px 24px 36px;
            background: radial-gradient(circle at 10% 10%, rgba(37, 99, 235, 0.08), transparent 35%),
                        radial-gradient(circle at 90% 90%, rgba(220, 38, 38, 0.06), transparent 35%),
                        #080d17;
            border: 1px solid rgba(51, 65, 85, 0.5);
            border-radius: 12px;
            box-shadow: inset 0 1px 0 rgba(255,255,255,0.04), 0 20px 40px rgba(0,0,0,0.5);
            scrollbar-color: #3b82f6 #0f172a;
            scrollbar-width: thin;
            -webkit-overflow-scrolling: touch;
        }
        .bracket-container::-webkit-scrollbar { height: 6px; }
        .bracket-container::-webkit-scrollbar-track { background: #0b111d; border-radius: 999px; }
        .bracket-container::-webkit-scrollbar-thumb { background: #3b82f6; border-radius: 999px; }

        .bracket-headings {
            display: grid;
            grid-auto-flow: column;
            grid-auto-columns: 360px;
            column-gap: 50px;
            padding: 0 4px 14px;
            color: #64748b;
            font-size: 10px;
            font-weight: 900;
            letter-spacing: 0.14em;
            text-transform: uppercase;
        }

        .classic-bracket {
            display: grid;
            grid-auto-flow: column;
            grid-auto-columns: 360px;
            column-gap: 50px;
            align-items: start;
            min-width: max-content;
            padding: 6px 4px 16px;
            position: relative;
        }

        .round {
            width: 360px;
            min-width: 360px;
            display: flex;
            flex-direction: column;
            position: relative;
        }

        .bracket-group {
            width: 360px;
            height: 110px;
            min-height: 110px;
            margin: 0;
            padding: 0;
            display: flex;
            align-items: stretch;
            justify-content: center;
            position: relative;
            box-sizing: border-box;
        }
        
        .round-r1 .bracket-group { margin-bottom: 28px; }
        .round-qf .bracket-group { height: 248px; min-height: 248px; }
        .round-qf .bracket-group + .bracket-group { margin-top: 28px; }
        .round-sf .bracket-group { height: 524px; min-height: 524px; }
        .round-sf .bracket-group + .bracket-group { margin-top: 28px; }
        .round-final .bracket-group { height: 1076px; min-height: 1076px; }

        .se-bracket .round-se-r1 .bracket-group {
            height: 110px;
            min-height: 110px;
            margin-bottom: 28px;
        }
        .se-bracket .round-se-sf .bracket-group {
            height: 248px;
            min-height: 248px;
        }
        .se-bracket .round-se-sf .bracket-group + .bracket-group {
            margin-top: 28px;
        }
        .se-bracket .round-se-f .bracket-group {
            height: 524px;
            min-height: 524px;
        }
        .se-bracket .round-se-f .bracket-group + .bracket-group {
            margin-top: 28px;
        }

        .match-slot {
            width: 100%;
            height: 100%;
            display: flex;
            align-items: center;
            position: relative;
            overflow: visible !important;
        }

        .matchup {
            width: 360px;
            height: auto;
            min-height: 94px;
            box-sizing: border-box;
            border: 1px solid #334155;
            border-left: 4px solid #3b82f6;
            border-radius: 8px;
            background: linear-gradient(135deg, #131d2c 0%, #0e1622 100%);
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.5);
            overflow: hidden;
            z-index: 3;
            transition: all 0.2s ease;
        }
        .matchup:hover {
            border-color: #60a5fa;
            box-shadow: 0 12px 30px rgba(59, 130, 246, 0.25);
            transform: translateY(-1px);
        }
        .matchup.wb-box { border-left-color: #3b82f6; }
        .matchup.lb-box { border-left-color: #f59e0b; }
        .matchup.gf-box { border-left-color: #10b981; }

        .matchup-header {
            height: 28px;
            min-height: 28px;
            padding: 0 10px;
            background: #0b121d;
            border-bottom: 1px solid #223046;
            font-size: 10px;
            font-weight: 900;
            letter-spacing: 0.1em;
            color: #94a3b8;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .match-number { color: #60a5fa; font-weight: 900; }
        .match-stage { background: #1e293b; padding: 2px 6px; border-radius: 4px; font-size: 8px; color: #cbd5e1; }

        .participant {
            height: auto;
            min-height: 33px;
            padding: 4px 10px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            background: rgba(19, 29, 44, 0.7);
            border-bottom: 1px solid #223046;
            font-size: 11px;
            color: #f1f5f9;
            font-weight: 600;
            position: relative;
        }
        .participant:last-child { border-bottom: none; }
        
        .participant:nth-child(2)::before {
            content: ''; position: absolute; left: 0; top: 4px; bottom: 4px; width: 3px; background: #dc2626; border-radius: 0 2px 2px 0;
        }
        .participant:nth-child(3)::before {
            content: ''; position: absolute; left: 0; top: 4px; bottom: 4px; width: 3px; background: #3b82f6; border-radius: 0 2px 2px 0;
        }

        .seed-name {
            flex: 1;
            min-width: 0;
            white-space: normal;
            overflow: visible;
            text-overflow: clip;
            overflow-wrap: anywhere;
            line-height: 1.2;
            padding-left: 6px;
            font-weight: 700;
        }
        .participant.bye { color: #64748b; font-style: italic; background: rgba(11, 18, 29, 0.5); }
        .participant.pending { color: #64748b; font-style: italic; }
        
        .dojo-label {
            flex: 0 0 auto; max-width: 95px; padding: 3px 6px; border-radius: 4px; background: #080d16; border: 1px solid #263448; color: #94a3b8; font-size: 8px; font-weight: 700; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
        }

        .score-box {
            width: 34px;
            height: 24px;
            background: #090e18;
            border: 1px solid #334155;
            border-radius: 4px;
            color: #ffffff;
            font-size: 11px;
            font-weight: 900;
            text-align: center;
            outline: none;
            transition: border-color 0.15s;
        }
        .score-box:focus {
            border-color: #60a5fa;
            background: #131d2c;
        }

        .participant-detail-btn {
            flex: 0 0 auto;
            padding: 4px 7px;
            border-radius: 5px;
            border: 1px solid #334155;
            background: #0b121d;
            color: #cbd5e1;
            font-size: 8px;
            line-height: 1;
            font-weight: 900;
            letter-spacing: 0.04em;
            text-transform: uppercase;
            cursor: pointer;
            transition: all 0.15s ease;
        }
        .participant-detail-btn:hover {
            border-color: #60a5fa;
            color: #ffffff;
            background: #172033;
        }

        .classic-bracket .bracket-group { overflow: visible !important; z-index: 2; }

        .line-left {
            position: absolute;
            left: -25px;
            top: 50%;
            width: 25px;
            height: 2px;
            transform: translateY(-50%);
            background: #3b82f6;
            z-index: 2;
            box-shadow: 0 0 6px rgba(59, 130, 246, 0.4);
        }
        .losers-bracket .line-left {
            background: #f59e0b;
            box-shadow: 0 0 6px rgba(245, 158, 11, 0.4);
        }

        .line-right {
            position: absolute;
            right: -25px;
            top: 50%;
            width: 25px;
            height: 2px;
            transform: translateY(-50%);
            background: #3b82f6;
            z-index: 2;
            box-shadow: 0 0 6px rgba(59, 130, 246, 0.4);
        }
        .losers-bracket .line-right {
            background: #f59e0b;
            box-shadow: 0 0 6px rgba(245, 158, 11, 0.4);
        }

        .line-vertical {
            position: absolute;
            right: -25px;
            top: 50%;
            width: 2px;
            background: #3b82f6;
            z-index: 2;
            box-shadow: 0 0 6px rgba(59, 130, 246, 0.4);
        }
        .losers-bracket .line-vertical {
            background: #f59e0b;
            box-shadow: 0 0 6px rgba(245, 158, 11, 0.4);
        }

        @media print {
            @page {
                size: A4 landscape;
                margin: 8mm;
            }

            html, body, main {
                background: #ffffff !important;
                color: #0f172a !important;
                font-family: 'Inter', sans-serif !important;
                width: 100% !important;
                max-width: none !important;
                height: auto !important;
                margin: 0 !important;
                padding: 0 !important;
                overflow: visible !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }

            /* Hanya elemen administrasi/interaksi yang disembunyikan saat cetak. */
            #app-sidebar,
            #sidebar-backdrop,
            .md\:hidden,
            form,
            button,
            .id-download-btn,
            #action-save,
            .fixed,
            header,
            nav,
            #container-tombol-acak,
            .lg\:col-span-3 > div:first-child,
            .p-4.sm\:p-5.bg-sidebarbg .flex,
            a[href="realtime_match.php"],
            .participant-detail-btn {
                display: none !important;
            }

            /* Lepaskan layout dashboard 1/4 + 3/4 agar area cetak memakai 100% halaman. */
            main > div,
            main .max-w-\[1450px\] {
                width: 100% !important;
                max-width: none !important;
                margin: 0 !important;
            }
            main .grid.grid-cols-1.lg\:grid-cols-4 {
                display: block !important;
                width: 100% !important;
                padding: 0 !important;
                margin: 0 !important;
            }

            .bg-cardbg, .bg-inputbg, .bg-sidebarbg {
                background: #ffffff !important;
                box-shadow: none !important;
            }

            /* Header kategori tetap tampil ringkas. */
            .p-4.sm\:p-5.bg-sidebarbg {
                border: none !important;
                border-bottom: 2px solid #0f172a !important;
                padding: 0 0 6px 0 !important;
                margin: 0 0 8px 0 !important;
                display: block !important;
            }
            .p-4.sm\:p-5.bg-sidebarbg h2 {
                color: #0f172a !important;
                font-size: 14px !important;
            }

            /* Daftar peserta dicetak penuh dan diselesaikan lebih dulu. */
            .lg\:col-span-1 {
                display: block !important;
                width: 100% !important;
                grid-column: auto !important;
                margin: 0 0 6mm 0 !important;
                background: #ffffff !important;
                border: none !important;
                padding: 0 !important;
                break-after: page;
                page-break-after: always;
            }
            .lg\:col-span-1 h3 {
                color: #0f172a !important;
                font-size: 11px !important;
                font-weight: 900 !important;
                text-transform: uppercase;
                margin-bottom: 5px !important;
            }
            #daftar-peserta-awal {
                list-style: none !important;
                padding: 0 !important;
                margin: 0 !important;
                columns: 2;
                column-gap: 10mm;
            }
            #daftar-peserta-awal li {
                background: #ffffff !important;
                border: none !important;
                border-bottom: 1px dotted #cbd5e1 !important;
                padding: 4px 0 !important;
                margin: 0 0 2px 0 !important;
                display: flex !important;
                gap: 8px !important;
                break-inside: avoid;
                page-break-inside: avoid;
            }
            #daftar-peserta-awal li * {
                background: transparent !important;
                color: #0f172a !important;
            }
            #daftar-peserta-awal .font-black {
                color: #dc2626 !important;
                font-weight: 900 !important;
            }

            /* Area bagan mendapat satu halaman penuh, tidak lagi terikat lebar kolom dashboard. */
            .lg\:col-span-3 {
                display: block !important;
                width: 100% !important;
                max-width: none !important;
                grid-column: auto !important;
                margin: 0 !important;
                padding: 0 !important;
                overflow: visible !important;
            }
            #drawing-canvas {
                background: #ffffff !important;
                border: none !important;
                box-shadow: none !important;
                padding: 0 !important;
                margin: 0 !important;
                width: 100% !important;
                max-width: none !important;
                min-height: 0 !important;
                overflow: visible !important;
            }
            #drawing-canvas > div,
            .bracket-page {
                width: 100% !important;
                max-width: none !important;
                margin: 0 !important;
                overflow: visible !important;
            }

            /* Double Elimination: Winner, Loser, dan Grand Final tidak boleh dibelah antarhalaman. */
            .bracket-section {
                width: 100% !important;
                max-width: none !important;
                margin: 0 !important;
                padding-top: 0 !important;
                border-top: none !important;
                break-inside: avoid-page !important;
                page-break-inside: avoid !important;
            }
            .bracket-section + .bracket-section {
                break-before: page !important;
                page-break-before: always !important;
            }
            .bracket-section > div:first-child,
            .bracket-page > div:first-child {
                margin-bottom: 4px !important;
            }
            .bracket-section h3,
            .bracket-page h3 {
                color: #0f172a !important;
                font-size: 11px !important;
            }

            /*
             * --print-zoom dihitung dengan JavaScript berdasarkan ukuran alami bagan
             * vs area cetak A4 landscape. Karena zoom diterapkan ke SELURUH container,
             * heading ronde, kotak pertandingan, serta garis konektor ikut mengecil
             * proporsional sehingga sisi kanan/bawah tidak terpotong.
             */
            .bracket-container {
                --print-zoom: 1;
                background: #ffffff !important;
                border: none !important;
                box-shadow: none !important;
                padding: 4px !important;
                margin: 0 !important;
                width: max-content !important;
                max-width: none !important;
                min-width: 0 !important;
                overflow: visible !important;
                zoom: var(--print-zoom) !important;
            }
            .bracket-headings,
            .classic-bracket {
                width: max-content !important;
                min-width: max-content !important;
                max-width: none !important;
                overflow: visible !important;
                transform: none !important;
                transform-origin: top left !important;
            }

            /* Pool / 2 kali main dibuat vertikal supaya tabel tidak kepotong horizontal. */
            #drawing-canvas .grid.xl\:grid-cols-2 {
                display: grid !important;
                grid-template-columns: 1fr !important;
                gap: 5mm !important;
            }
            #drawing-canvas table {
                width: 100% !important;
                max-width: 100% !important;
                table-layout: fixed !important;
                font-size: 10px !important;
            }
            #drawing-canvas th,
            #drawing-canvas td {
                overflow-wrap: anywhere !important;
                word-break: break-word !important;
            }

            .matchup {
                background: #ffffff !important;
                border: 1px solid #334155 !important;
                color: #0f172a !important;
                break-inside: avoid !important;
                page-break-inside: avoid !important;
            }
            .matchup-header {
                background: #f1f5f9 !important;
                color: #1e293b !important;
                border-bottom: 1px solid #cbd5e1 !important;
            }
            .match-number { color: #2563eb !important; }
            .match-stage { background: #e2e8f0 !important; color: #334155 !important; }
            .participant {
                background: #ffffff !important;
                color: #0f172a !important;
                border-bottom: 1px solid #e2e8f0 !important;
            }
            .seed-name {
                color: #0f172a !important;
                font-weight: 700 !important;
                overflow-wrap: anywhere !important;
            }
            .dojo-label {
                background: #f1f5f9 !important;
                border: 1px solid #cbd5e1 !important;
                color: #475569 !important;
            }
            .score-box {
                background: #f8fafc !important;
                border: 1px solid #cbd5e1 !important;
                color: #0f172a !important;
            }
            .line-left, .line-right, .line-vertical {
                background: #64748b !important;
                box-shadow: none !important;
            }
        }
    
        /* OFFICIAL READ ONLY: aksi mutasi tetap tidak terlihat walaupun renderer legacy
           mencoba membuat tombol simpan secara dinamis. */
        #action-save, #container-tombol-acak { display:none !important; }
</style>
</head>
<body class="bg-pagebg font-sans text-gray-300 min-h-screen">
    <main class="p-3 sm:p-5 md:p-7 overflow-y-auto w-full max-w-full">
        <div class="max-w-[1450px] mx-auto space-y-6">
            
            <div class="flex flex-col md:flex-row justify-between items-start md:items-center border-b border-bordergray pb-4 gap-4">
                <div>
                    <h1 class="text-xl sm:text-2xl font-extrabold text-white tracking-wide">Pantau Bagan Pertandingan</h1>
                    <div class="mt-2 inline-flex items-center gap-2 rounded-full border border-emerald-500/30 bg-emerald-500/10 px-3 py-1 text-[10px] font-black uppercase tracking-widest text-emerald-300">🔒 Read Only · Tanpa Login</div>
                    <p class="text-xs text-gray-400 mt-1">Mode Manager Official · hanya melihat bagan dan hasil terbaru, tanpa mengubah data pertandingan.</p>
                </div>
                <a href="urutanmain_official.php?court=<?= (int)$return_court ?>" class="inline-flex items-center gap-2 rounded-xl border border-slate-700 bg-slate-800 px-4 py-2.5 text-xs font-black text-slate-200 hover:bg-slate-700">← Kembali ke Urutan Main</a>
            </div>

            <form method="GET" action="pantau_bagan_official.php" class="bg-cardbg border border-bordergray rounded-xl p-4 sm:p-6 shadow-xl flex flex-col md:flex-row gap-4 items-end">
                <input type="hidden" name="court" value="<?= (int)$return_court ?>">
                <div class="flex-1 w-full">
                    <label class="block text-xs font-bold text-gray-400 uppercase tracking-wider mb-2">Pilih Kelas Pertandingan</label>
                    <select name="kelas_id" class="w-full bg-inputbg border border-bordergray rounded-lg px-4 py-3 text-sm text-white focus:outline-none focus:border-kempo_red">
                        <?php foreach ($daftar_kelas as $kelas): ?>
                            <?php 
                                $is_selected = ($kelas['id'] == $kelas_id_terpilih) ? 'selected' : '';
                                $label_jenis = (strtolower(trim($kelas['jenis'])) === 'randori') ? '[RANDORI]' : '[EMBU]';
                                $status_db = $kelas['status_drawing'] ?? 'Belum Diundi';
                                $badge_status = ($status_db === 'Sudah Diundi') ? ' ✅ [SUDAH DIUNDI]' : ' ⏳ [BELUM DIUNDI]';
                            ?>
                            <option value="<?= $kelas['id']; ?>" <?= $is_selected; ?>>
                                <?= $label_jenis . ' - ' . htmlspecialchars($kelas['nama']) . $badge_status; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" class="w-full md:w-auto bg-kempo_red hover:bg-red-700 text-white text-sm font-bold py-3 px-6 rounded-lg transition-colors whitespace-nowrap shadow-lg shadow-red-900/20">
                    Tampilkan Bagan
                </button>
            </form>

            <div class="bg-cardbg border border-bordergray rounded-xl shadow-xl overflow-hidden mt-6">
                
                <div class="border-b border-bordergray">
                    <div class="p-4 sm:p-5 bg-sidebarbg flex flex-col sm:flex-row justify-between items-start sm:items-center gap-3">
                        <div class="flex flex-wrap items-center gap-2 sm:gap-3">
                            <h2 class="text-base sm:text-lg font-bold text-white">Kategori: <span class="text-kempo_red"><?= htmlspecialchars($kategori_terpilih); ?></span></h2>
                            <?php if ($status_kategori_terpilih === 'Sudah Diundi'): ?>
                                <span class="bg-green-900/40 border border-green-600/50 text-green-400 px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider">Sudah Diundi</span>
                            <?php else: ?>
                                <span class="bg-amber-900/40 border border-amber-600/50 text-amber-400 px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider">Belum Diundi</span>
                            <?php endif; ?>
                        </div>
                        <div class="flex flex-wrap items-center gap-2 sm:gap-3 w-full sm:w-auto justify-between sm:justify-end">
                            <span class="bg-inputbg border border-bordergray px-3 py-1.5 rounded-md text-[11px] sm:text-xs font-bold uppercase tracking-wider text-gray-300 shadow-inner">
                                Mode: <?= $is_randori ? 'Randori' : ($is_tandoku ? 'Embu Tandoku' : ($is_berpasangan ? 'Embu Berpasangan' : ($is_beregu ? 'Embu Beregu' : 'Embu Tunggal'))) ?>
                            </span>
                        </div>
                    </div>
                </div>
                
                <div class="p-4 sm:p-6 grid grid-cols-1 lg:grid-cols-4 gap-6 lg:gap-8">
                    
                    <div class="hidden">
                        <div>
                            <h3 class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-3">
                                Peserta Lolos (<?= count($peserta_lolos); ?> Terdaftar)
                            </h3>
                            
                            <div class="bg-inputbg border border-bordergray rounded-lg p-3 sm:p-4 h-[300px] sm:h-[340px] overflow-y-auto shadow-inner">
                                <?php if(empty($peserta_lolos)): ?>
                                    <div class="h-full flex flex-col items-center justify-center text-center opacity-50">
                                        <span class="text-2xl mb-2">🚷</span>
                                        <span class="text-xs font-bold text-gray-400">Belum ada peserta valid di kelas ini.</span>
                                    </div>
                                <?php else: ?>
                                    <ul id="daftar-peserta-awal" class="space-y-3 text-sm">
                                        <?php foreach ($peserta_lolos as $index => $peserta): ?>
                                            <li class="flex items-start gap-2 border-b border-bordergray pb-3 last:border-0 last:pb-0 transition-all duration-300">
                                                <span class="font-black text-kempo_red w-5 pt-0.5"><?= ($peserta['nomor_undian'] > 0) ? $peserta['nomor_undian'] : ($index + 1); ?>.</span>
                                                <div class="flex-1">
                                                    <?php if ($is_berpasangan): ?>
                                                        <div class="text-white font-semibold text-xs"><?= htmlspecialchars($peserta['nama'] ?? '-'); ?></div>
                                                        <div class="text-white font-semibold text-xs">&amp; <?= htmlspecialchars($peserta['nama_atlet_2'] ?? '-'); ?></div>
                                                        <div class="text-[10px] text-kempo_red uppercase font-bold tracking-wider mt-1"><?= htmlspecialchars($peserta['dojo'] ?? '-'); ?></div>
                                                    <?php elseif ($is_beregu): ?>
                                                        <details class="group cursor-pointer">
                                                            <summary class="text-white font-bold text-xs hover:text-kempo_red transition-colors list-none flex justify-between items-center">
                                                                <span>Kontingen: <?= htmlspecialchars($peserta['nama']); ?></span>
                                                                <span class="text-[10px] bg-sidebarbg px-2 py-0.5 rounded border border-bordergray text-gray-400 group-open:bg-kempo_red group-open:text-white">Detail ▼</span>
                                                            </summary>
                                                            <div class="mt-2 p-2 bg-sidebarbg rounded border border-bordergray text-[11px] text-gray-300 space-y-1">
                                                                <span class="font-bold text-[10px] text-gray-400 uppercase tracking-widest block border-b border-bordergray pb-1 mb-1">Anggota Regu:</span>
                                                                <div class="leading-relaxed"><?= formatAnggotaReguListHtml($peserta['anggota_regu']); ?></div>
                                                            </div>
                                                        </details>
                                                    <?php else: ?>
                                                        <div class="text-white font-semibold text-xs"><?= htmlspecialchars($peserta['nama']); ?></div>
                                                        <div class="text-[10px] text-kempo_red uppercase font-bold tracking-wider mt-1"><?= htmlspecialchars($peserta['dojo']); ?></div>
                                                    <?php endif; ?>
                                                </div>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php endif; ?>
                            </div>
                        </div>
                        
                        <div class="rounded-xl border border-blue-900/50 bg-blue-950/20 p-3">
                            <div class="flex items-center justify-between gap-2">
                                <div>
                                    <div class="text-[10px] font-black uppercase tracking-[0.15em] text-blue-400">Protokol Drawing Resmi</div>
                                    <div class="mt-1 text-[11px] leading-relaxed text-slate-400">Drawing dilakukan tepat <b class="text-white">3 putaran</b>. Hasil putaran ke-3 menjadi hasil final dan dikunci.</div>
                                </div>
                                <div id="drawing-round-badge" class="shrink-0 rounded-lg border border-blue-700/60 bg-blue-950 px-2.5 py-1.5 text-xs font-black text-blue-300">0/3</div>
                            </div>
                            <div id="drawing-hash-info" class="mt-2 hidden text-[9px] font-mono text-slate-500 break-all"></div>
                        </div>
                        <div id="container-tombol-acak" class="flex flex-col gap-2"></div>
                    </div>

                    <div class="lg:col-span-4 flex flex-col gap-4 overflow-hidden">
                        
                        <div class="hidden bg-inputbg border border-bordergray p-4 rounded-xl flex-col sm:flex-row gap-4 items-start sm:items-center justify-between shadow-inner">
                            <div class="w-full">
                                <label class="block text-[10px] font-bold text-gray-400 uppercase tracking-wider mb-2">Sistem Pertandingan (Otomatis Sesuai Default Global / Kelas)</label>
                                <select id="sistem-pertandingan" onchange="handleSistemChange()" class="w-full bg-cardbg border border-bordergray rounded-lg px-4 py-2.5 text-sm text-white focus:outline-none focus:border-kempo_red transition-colors">
                                    <option value="gugur" <?= ($active_system_db === 'gugur') ? 'selected' : ''; ?>>Sistem Gugur Tunggal (Single Elimination)</option>
                                    <option value="double_elim" <?= ($active_system_db === 'double_elim') ? 'selected' : ''; ?>>Sistem Gugur Ganda (Double Elimination Pro 8-Team)</option>
                                    <?php if (!$is_randori): ?>
                                        <option value="final_langsung" <?= ($active_system_db === 'final_langsung') ? 'selected' : ''; ?>>Sistem Final Langsung (1x Main)</option>
                                        <option value="dua_kali" <?= ($active_system_db === 'dua_kali') ? 'selected' : ''; ?>>Sistem 2 Kali Main (Akumulasi)</option>
                                        <option value="pool" <?= ($active_system_db === 'pool') ? 'selected' : ''; ?>>Sistem Pool (Penyisihan 2 Pool)</option>
                                    <?php endif; ?>
                                </select>
                            </div>
                        </div>

                        <div id="drawing-canvas" class="bg-inputbg border border-bordergray rounded-xl p-3 sm:p-6 min-h-[420px] relative shadow-inner overflow-x-auto">
                            <div class="flex flex-col items-center justify-center h-full min-h-[380px]">
                                <div class="text-5xl mb-4 opacity-20">🥋</div>
                                <p class="text-gray-400 text-sm font-medium text-center">Bagan belum tersedia untuk kelas ini.</p>
                            </div>
                        </div>
                        
                        <div id="action-save" class="hidden flex justify-end mt-2"></div>

                    </div>
                </div>
            </div>
        </div>
            <div class="max-w-[1450px] mx-auto mt-4 rounded-xl border border-emerald-500/20 bg-emerald-500/5 p-3 text-[10px] sm:text-xs text-emerald-200/80">
            🔒 <strong>Pantau Bagan:</strong> halaman ini hanya membaca hasil drawing dan skor bagan terbaru. Tidak ada fungsi drawing ulang, simpan, sinkronisasi rundown, atau perubahan database.
        </div>
    </main>

    <script>
        const OFFICIAL_BAGAN_READONLY = true;
        const officialNativeFetch = window.fetch.bind(window);
        window.fetch = (input, init = {}) => {
            const method = String(init?.method || 'GET').toUpperCase();
            if (method !== 'GET') {
                return Promise.reject(new Error('READ_ONLY_MODE'));
            }
            return officialNativeFetch(input, init);
        };

        function toggleSidebar() {
            const sidebar = document.getElementById('app-sidebar');
            const backdrop = document.getElementById('sidebar-backdrop');
            
            if (sidebar.classList.contains('-translate-x-full')) {
                sidebar.classList.remove('-translate-x-full');
                backdrop.classList.remove('hidden');
            } else {
                sidebar.classList.add('-translate-x-full');
                backdrop.classList.add('hidden');
            }
        }

        const pesertaData = <?= json_encode($peserta_lolos, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        const dbSavedRows = <?= json_encode($saved_rows, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        const dbActiveSystem = <?= json_encode($active_system_db, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        const dbScores = <?= json_encode($saved_scores, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        const dbEmbuScores = <?= json_encode($saved_embu_scores, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        const dbEmbuOutcomes = <?= json_encode($saved_embu_outcomes, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;

        const isRandori = <?= $is_randori ? 'true' : 'false'; ?>;
        const isTandoku = <?= $is_tandoku ? 'true' : 'false'; ?>;
        const isBerpasangan = <?= $is_berpasangan ? 'true' : 'false'; ?>;
        const isBeregu = <?= $is_beregu ? 'true' : 'false'; ?>;
        const kelasIdTerpilih = <?= $kelas_id_terpilih; ?>;
        const kategoriNamaAktif = <?= json_encode($kategori_terpilih, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        const jenisLombaAktif = <?= json_encode($jenis_lomba_terpilih, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        const modeNamaAktif = <?= json_encode($is_randori ? 'Randori' : ($is_tandoku ? 'Embu Tandoku' : ($is_berpasangan ? 'Embu Berpasangan' : ($is_beregu ? 'Embu Beregu' : 'Embu Tunggal'))), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        const sudahDiundiDb = <?= $sudah_diundi ? 'true' : 'false'; ?>;
        const TOTAL_DRAW_ROUNDS = 3;
        const drawingAuditCountsInitial = <?= json_encode($drawing_audit_counts, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
        const drawingAuditRowsInitial = <?= json_encode($drawing_audit_rows, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
        const drawingFinalPayloads = <?= json_encode($drawing_final_payloads, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
        const drawingHasStartedDb = <?= $drawing_has_started ? 'true' : 'false' ?>;
        const drawingStartedSystem = <?= json_encode($drawing_started_system, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
        const drawingProtocolStatusDb = <?= json_encode($drawing_protocol_status, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
        const drawingProtocolRunIdDb = <?= json_encode($drawing_protocol_run_id, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
        let drawingAuditCounts = { main: 0, pool: 0, game1: 0, game2: 0, ...drawingAuditCountsInitial };
        let drawingProtocolBusy = false;
        
        let savedGame1 = null;
        let savedGame2 = null;
        let savedPoolA = null;
        let savedPoolB = null;
        let payloadDrawingSaatIni = [];

        // Sinkronisasi rundown selalu mengikuti hasil perhitungan bagan, bukan regenerate generik.
        // manajemen_jadwal tetap dipanggil untuk kompatibilitas/creation, lalu hasil akhirnya
        // dikoreksi langsung dari mapping G-x yang sedang tampil di bagan.
        async function syncRundownFromBagan(matchups) {
            if (OFFICIAL_BAGAN_READONLY) return;
            if (!Array.isArray(matchups) || matchups.length === 0 || !sudahDiundiDb) return;

            // PENTING: jangan kirim lagi ke manajemen_jadwal.php di sini.
            // Handler generik tersebut dapat membangun ulang jalur lama dan menimpa
            // mapping Double Elimination Cross (contoh G-9/G-10) sesaat setelah skor berubah.
            // Drawing ini sendiri adalah sumber kebenaran untuk pasangan G-x.
            try {
                const res = await fetch(`drawing_bagan.php?action=sync_rundown_from_bagan&kelas_id=${encodeURIComponent(kelasIdTerpilih)}`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        kelas_id: kelasIdTerpilih,
                        matchups: matchups
                    }),
                    cache: 'no-store',
                    credentials: 'same-origin'
                });
                if (!res.ok) throw new Error('HTTP ' + res.status);
                const result = await res.json();
                if (result.status !== 'success') {
                    console.warn('Koreksi rundown dari bagan gagal:', result.message || result);
                }
            } catch (err) {
                console.warn('Koreksi authoritative rundown gagal:', err);
            }
        }

        const drawingChannel = new BroadcastChannel('kempo_drawing_sync_channel');
        let drawingScoreSignature = '';
        let drawingReloadPending = false;

        function reloadDrawingForNewScore(source = 'database') {
            if (drawingReloadPending) return;
            drawingReloadPending = true;
            console.info('Skor pertandingan berubah (' + source + '). Memuat ulang bagan...');
            setTimeout(() => window.location.reload(), 250);
        }

        // Refresh instan bila input_penilaian.php berada pada browser/origin yang sama.
        drawingChannel.addEventListener('message', (event) => {
            const data = event.data || {};
            if (data.type !== 'SCORE_UPDATED') return;
            const kelasPesan = Number(data.kelas_id || 0);
            if (kelasPesan === 0 || kelasPesan === Number(kelasIdTerpilih)) {
                reloadDrawingForNewScore('broadcast');
            }
        });

        // Fallback lintas perangkat: endpoint kecil + polling non-overlap.
        // BroadcastChannel tetap memberi update instan pada browser/origin yang sama.
        let drawingScoreCheckTimer = null;
        let drawingScoreCheckBusy = false;

        function scheduleDrawingScoreCheck(delay = null) {
            if (drawingReloadPending) return;
            if (drawingScoreCheckTimer) clearTimeout(drawingScoreCheckTimer);
            if (document.hidden) return;
            const nextDelay = delay !== null ? delay : (12000 + Math.floor(Math.random() * 3000));
            drawingScoreCheckTimer = setTimeout(checkDrawingScoreUpdate, nextDelay);
        }

        async function checkDrawingScoreUpdate() {
            if (drawingReloadPending || document.hidden) return;
            if (drawingScoreCheckBusy) {
                scheduleDrawingScoreCheck(12000);
                return;
            }

            drawingScoreCheckBusy = true;
            try {
                const url = `api_bagan_official_version.php?kelas_id=${encodeURIComponent(kelasIdTerpilih)}`;
                const response = await fetch(url, { cache: 'no-store', credentials: 'same-origin' });
                if (!response.ok) return;
                const data = await response.json();
                if (data.status === 'success' && data.signature) {
                    if (drawingScoreSignature && data.signature !== drawingScoreSignature) {
                        reloadDrawingForNewScore('database');
                        return;
                    }
                    drawingScoreSignature = data.signature;
                }
            } catch (err) {
                // Gangguan jaringan sementara tidak boleh mengganggu fungsi utama drawing.
            } finally {
                drawingScoreCheckBusy = false;
                if (!drawingReloadPending) scheduleDrawingScoreCheck();
            }
        }

        document.addEventListener('visibilitychange', () => {
            if (document.hidden) {
                if (drawingScoreCheckTimer) clearTimeout(drawingScoreCheckTimer);
                drawingScoreCheckTimer = null;
            } else {
                scheduleDrawingScoreCheck(500);
            }
        });
        scheduleDrawingScoreCheck(12000);

        let livePesertaHtmlOverride = '';
        let liveListTitle = 'DAFTAR PESERTA / MENUNGGU DRAWING';
        let livePersistTimer = null;
        let livePersistBusy = false;
        let livePersistPending = null;

        function participantLiveText(p) {
            if (!p) return '-';
            if (isBerpasangan) {
                return `${escapeHtmlDetail(p.nama || '-')} &amp; ${escapeHtmlDetail(p.nama_atlet_2 || '-')}`;
            }
            if (isBeregu) return `Kontingen: ${escapeHtmlDetail(p.nama || '-')}`;
            return escapeHtmlDetail(p.nama || '-');
        }

        function participantLiveSubtext(p) {
            if (!p || isBeregu) return '';
            const dojo = String(p.dojo || '').trim();
            return dojo && dojo !== '-' ? escapeHtmlDetail(dojo) : '';
        }

        function buildLiveSimpleListHtml(dataPeserta, prefix = '') {
            if (!Array.isArray(dataPeserta) || dataPeserta.length === 0) {
                return '<p class="text-gray-500 italic text-xs">Belum ada peserta.</p>';
            }
            return dataPeserta.map((p, index) => `
                <li class="flex items-start gap-3 border-b border-slate-700/70 pb-3 last:border-0 last:pb-0">
                    <span class="font-black text-red-400 w-7 pt-0.5">${index + 1}.</span>
                    <div class="min-w-0 flex-1">
                        ${prefix ? `<div class="text-[9px] font-black uppercase tracking-widest text-blue-400 mb-1">${escapeHtmlDetail(prefix)} ${index + 1}</div>` : ''}
                        <div class="text-white font-bold text-xs leading-relaxed">${participantLiveText(p)}</div>
                        ${participantLiveSubtext(p) ? `<div class="text-[10px] mt-1 uppercase font-bold tracking-wider text-gray-400">${participantLiveSubtext(p)}</div>` : ''}
                    </div>
                    ${isBeregu && p.anggota_regu ? `<details class="ml-2 shrink-0"><summary class="participant-detail-btn cursor-pointer">Detail</summary><div class="mt-2 max-w-[240px] text-[10px] leading-relaxed text-gray-300">${formatAnggotaReguListHtml(p.anggota_regu)}</div></details>` : ''}
                </li>
            `).join('');
        }

        function getBracketVisualSlots(dataPeserta, sistem) {
            const peserta = Array.isArray(dataPeserta) ? [...dataPeserta] : [];
            const slots = [];

            if (sistem === 'double_elim') {
                while (peserta.length < 8) peserta.push({ nama: 'BYE', bye: true, dojo: '' });
                // Nomor undian = nomor slot standar bagan 8 peserta.
                // Pasangan Round 1: 1-8, 4-5, 3-6, 2-7.
                // Ini hanya memperjelas tampilan; jalur Double Elimination tidak diubah.
                const map = [
                    [1, 'MERAH', peserta[0], 1], [1, 'PUTIH', peserta[7], 8],
                    [2, 'MERAH', peserta[3], 4], [2, 'PUTIH', peserta[4], 5],
                    [3, 'MERAH', peserta[2], 3], [3, 'PUTIH', peserta[5], 6],
                    [4, 'MERAH', peserta[1], 2], [4, 'PUTIH', peserta[6], 7]
                ];
                map.forEach(([game, corner, p, undian]) => slots.push({ game, corner, participant: p, undian }));
                return slots;
            }

            if (sistem === 'gugur' || isRandori) {
                const jumlahPeserta = peserta.length;
                const baganSize = Math.pow(2, Math.ceil(Math.log2(Math.max(2, jumlahPeserta))));
                const jumlahMatch = baganSize / 2;
                const matches = Array.from({ length: jumlahMatch }, () => ({ p1: null, p2: null }));
                let pIndex = 0;
                for (let i = 0; i < jumlahMatch && pIndex < peserta.length; i++) matches[i].p1 = peserta[pIndex++];
                for (let i = 0; i < jumlahMatch && pIndex < peserta.length; i++) matches[i].p2 = peserta[pIndex++];
                for (let i = 0; i < jumlahMatch; i++) {
                    if (!matches[i].p1 && matches[i].p2) matches[i].p1 = { nama: 'BYE', bye: true, dojo: '' };
                    else if (matches[i].p1 && !matches[i].p2) matches[i].p2 = { nama: 'BYE', bye: true, dojo: '' };
                    slots.push({ game: i + 1, corner: 'MERAH', participant: matches[i].p1 });
                    slots.push({ game: i + 1, corner: 'PUTIH', participant: matches[i].p2 });
                }
                return slots;
            }

            return peserta.map((p, index) => ({ game: index + 1, corner: '', participant: p }));
        }

        function buildLiveBracketOrderHtml(dataPeserta, sistem) {
            const slots = getBracketVisualSlots(dataPeserta, sistem);

            // Untuk Double Elimination, daftar Live disusun menurut NOMOR UNDIAN,
            // bukan urutan visual G. Dengan demikian kontingen dapat langsung melihat:
            // No. undian -> masuk ke G berapa / pita apa.
            if (sistem === 'double_elim') {
                const pesertaSlots = slots
                    .filter(slot => {
                        const p = slot.participant;
                        return p && !p.bye && String(p.nama || '').toUpperCase() !== 'BYE';
                    })
                    .sort((a, b) => Number(a.undian || 999) - Number(b.undian || 999));

                const byeSlots = slots.filter(slot => {
                    const p = slot.participant;
                    return !p || p.bye || String(p.nama || '').toUpperCase() === 'BYE';
                });

                const pesertaHtml = pesertaSlots.map(slot => {
                    const p = slot.participant;
                    return `
                        <li class="flex items-start gap-3 border-b border-slate-700/70 pb-3 last:border-0 last:pb-0">
                            <span class="font-black text-red-400 w-7 pt-0.5">${slot.undian}.</span>
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="text-[9px] font-black uppercase tracking-widest text-amber-400">NO. UNDIAN ${slot.undian}</span>
                                    <span class="text-[9px] font-black uppercase tracking-widest ${slot.corner === 'MERAH' ? 'text-red-400' : 'text-blue-400'}">→ G-${slot.game} • PITA ${slot.corner}</span>
                                </div>
                                <div class="mt-1 text-white font-bold text-xs leading-relaxed">${participantLiveText(p)}</div>
                                ${participantLiveSubtext(p) ? `<div class="text-[10px] mt-1 uppercase font-bold tracking-wider text-gray-400">${participantLiveSubtext(p)}</div>` : ''}
                            </div>
                        </li>`;
                }).join('');

                const byeHtml = byeSlots.length ? `
                    <li class="mt-2 rounded-lg border border-slate-800 bg-slate-950/40 px-3 py-2.5">
                        <div class="text-[9px] font-black uppercase tracking-widest text-slate-500 mb-1">SLOT BYE PADA BAGAN</div>
                        <div class="text-[10px] text-slate-400 leading-relaxed">${byeSlots.map(slot => `No. ${slot.undian} → G-${slot.game} Pita ${slot.corner}`).join(' • ')}</div>
                    </li>` : '';

                return pesertaHtml + byeHtml;
            }

            let urutAtlet = 0;
            return slots.map(slot => {
                const p = slot.participant;
                const isBye = !p || p.bye || String(p.nama || '').toUpperCase() === 'BYE';
                if (isBye) {
                    return `
                        <li class="flex items-center gap-3 border-b border-slate-800 pb-2.5 last:border-0 last:pb-0 opacity-55">
                            <span class="w-7 text-center text-[10px] font-black text-slate-500">—</span>
                            <div class="min-w-0 flex-1">
                                <div class="text-[9px] font-black uppercase tracking-widest text-slate-500">G-${slot.game} • ${slot.corner}</div>
                                <div class="text-xs font-bold italic text-slate-500">BYE</div>
                            </div>
                        </li>`;
                }
                urutAtlet++;
                return `
                    <li class="flex items-start gap-3 border-b border-slate-700/70 pb-3 last:border-0 last:pb-0">
                        <span class="font-black text-red-400 w-7 pt-0.5">${urutAtlet}.</span>
                        <div class="min-w-0 flex-1">
                            <div class="text-[9px] font-black uppercase tracking-widest ${slot.corner === 'MERAH' ? 'text-red-400' : 'text-blue-400'}">G-${slot.game} • PITA ${slot.corner}</div>
                            <div class="mt-1 text-white font-bold text-xs leading-relaxed">${participantLiveText(p)}</div>
                            ${participantLiveSubtext(p) ? `<div class="text-[10px] mt-1 uppercase font-bold tracking-wider text-gray-400">${participantLiveSubtext(p)}</div>` : ''}
                        </div>
                    </li>`;
            }).join('');
        }

        function setLiveOrderForDrawing(dataPeserta, sistem, label = '') {
            if (sistem === 'double_elim' || sistem === 'gugur' || isRandori) {
                livePesertaHtmlOverride = buildLiveBracketOrderHtml(dataPeserta, sistem);
                liveListTitle = sistem === 'double_elim' ? 'HASIL UNDIAN & POSISI BAGAN' : 'URUTAN MASUK BAGAN — SESUAI POSISI G';
            } else {
                livePesertaHtmlOverride = buildLiveSimpleListHtml(dataPeserta, label);
                liveListTitle = label ? `URUTAN HASIL DRAWING — ${label}` : 'URUTAN HASIL DRAWING';
            }
        }

        async function flushLiveStatePersist() {
            if (livePersistBusy || !livePersistPending) return;
            const packet = livePersistPending;
            livePersistPending = null;
            livePersistBusy = true;
            try {
                const response = await fetch(`api_drawing_realtime.php?action=live_state_set&_=${Date.now()}`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    credentials: 'same-origin',
                    cache: 'no-store',
                    body: JSON.stringify(packet)
                });
                if (!response.ok) console.warn('State Live Drawing gagal disimpan ke server.');
            } catch (err) {
                // BroadcastChannel tetap menjadi jalur instan pada browser yang sama.
            } finally {
                livePersistBusy = false;
                if (livePersistPending) {
                    if (livePersistTimer) clearTimeout(livePersistTimer);
                    livePersistTimer = setTimeout(flushLiveStatePersist, 120);
                }
            }
        }

        function persistLiveState(packet) {
            if (OFFICIAL_BAGAN_READONLY) return;
            // Hanya state TERBARU yang perlu disimpan. Jika perubahan datang cepat,
            // state lama diganti sebelum request berikutnya untuk mencegah antrean POST.
            livePersistPending = packet;
            if (livePersistTimer) clearTimeout(livePersistTimer);
            livePersistTimer = setTimeout(flushLiveStatePersist, 180);
        }

        function broadcastCurrentState() {
            if (OFFICIAL_BAGAN_READONLY) return;
            const pesertaHtml = livePesertaHtmlOverride || document.getElementById('daftar-peserta-awal')?.innerHTML || '<p class="text-gray-500 italic text-xs">Belum ada peserta.</p>';
            const canvasHtml = document.getElementById('drawing-canvas')?.innerHTML || '<div class="text-center text-gray-500">Belum ada bagan.</div>';
            const roundText = getDrawingRoundStatusText();
            const sistemAktif = document.getElementById('sistem-pertandingan')?.value || dbActiveSystem || '';
            const packet = {
                type: 'UPDATE_LIVE',
                kelasId: Number(kelasIdTerpilih || 0),
                kategoriNama: String(kategoriNamaAktif || ''),
                jenisLomba: String(jenisLombaAktif || ''),
                modeNama: String(modeNamaAktif || ''),
                sistem: String(sistemAktif || ''),
                jumlahPeserta: Array.isArray(pesertaData) ? pesertaData.length : 0,
                pesertaHtml: pesertaHtml,
                canvasHtml: canvasHtml,
                roundText: roundText,
                listTitle: String(liveListTitle || ''),
                sentAt: Date.now()
            };
            drawingChannel.postMessage(packet);
            persistLiveState(packet);
        }

        window.addEventListener('DOMContentLoaded', () => {
            const selectSistem = document.getElementById('sistem-pertandingan');
            
            if (sudahDiundiDb && pesertaData.length > 0) {
                selectSistem.value = dbActiveSystem;
                handleSistemChange(false);

                if (dbActiveSystem === 'dua_kali') {
                    let g1Rows = dbSavedRows.filter(r => r.babak === 'GAME_1').sort((a,b) => a.nomor_undian - b.nomor_undian);
                    let g2Rows = dbSavedRows.filter(r => r.babak === 'GAME_2').sort((a,b) => a.nomor_undian - b.nomor_undian);

                    savedGame1 = g1Rows.map(r => pesertaData.find(p => p.id == r.peserta_id)).filter(Boolean);
                    savedGame2 = g2Rows.map(r => pesertaData.find(p => p.id == r.peserta_id)).filter(Boolean);

                    if (savedGame1.length === 0) savedGame1 = [...pesertaData];
                    if (savedGame2.length === 0) savedGame2 = [...pesertaData];

                    const canvas = document.getElementById('drawing-canvas');
                    renderSistemEmbuDuaKali(canvas, savedGame1, savedGame2);
                    tampilkanTombolSimpanDuaKali();
                    toggleDownloadBtn(true);
                } else if (dbActiveSystem === 'pool') {
                    let pARows = dbSavedRows.filter(r => r.babak === 'POOL_A').sort((a,b) => a.nomor_undian - b.nomor_undian);
                    let pBRows = dbSavedRows.filter(r => r.babak === 'POOL_B').sort((a,b) => a.nomor_undian - b.nomor_undian);

                    savedPoolA = pARows.map(r => pesertaData.find(p => p.id == r.peserta_id)).filter(Boolean);
                    savedPoolB = pBRows.map(r => pesertaData.find(p => p.id == r.peserta_id)).filter(Boolean);

                    if (savedPoolA.length === 0 && savedPoolB.length === 0) {
                        const mid = Math.ceil(pesertaData.length / 2);
                        savedPoolA = pesertaData.slice(0, mid);
                        savedPoolB = pesertaData.slice(mid);
                    }

                    const canvas = document.getElementById('drawing-canvas');
                    renderSistemEmbuPool(canvas, savedPoolA, savedPoolB);
                    tampilkanTombolSimpanPool();
                    toggleDownloadBtn(true);
                } else if (dbActiveSystem === 'double_elim') {
                    payloadDrawingSaatIni = pesertaData.map((p, index) => ({
                        id: p.id,
                        nomor_undian: p.nomor_undian || (index + 1),
                        babak: 'DOUBLE_ELIM'
                    }));
                    const canvas = document.getElementById('drawing-canvas');
                    setLiveOrderForDrawing(pesertaData, 'double_elim');
                    renderDoubleElimination(pesertaData, canvas);
                    tampilkanTombolSimpan();
                    toggleDownloadBtn(true);
                } else {
                    payloadDrawingSaatIni = pesertaData.map((p, index) => ({
                        id: p.id,
                        nomor_undian: p.nomor_undian || (index + 1),
                        babak: (dbActiveSystem === 'gugur') ? 'GUGUR' : 'FINAL_LANGSUNG'
                    }));
                    setLiveOrderForDrawing(pesertaData, dbActiveSystem);
                    renderBaganOtomatis(pesertaData, true);
                    toggleDownloadBtn(true);
                }
            } else {
                selectSistem.value = drawingStartedSystem || dbActiveSystem;
                handleSistemChange(!drawingHasStartedDb);
                restoreFinalAuditIfNeeded();
                toggleDownloadBtn(drawingHasStartedDb);
            }
            if (sudahDiundiDb) {
                const actionSave = document.getElementById('action-save');
                if (actionSave) actionSave.classList.add('hidden');
            }
            buildDrawingButtons();
            updateDrawingProtocolUI();
            broadcastCurrentState();
        });

        function toggleDownloadBtn(show) {
            const btns = document.querySelectorAll('.id-download-btn');
            btns.forEach(b => {
                if (show) b.classList.remove('hidden');
                else b.classList.add('hidden');
            });
        }

        function ukurAreaCetakA4Landscape() {
            // Menggunakan satuan mm asli agar ukuran mengikuti DPI/browser pengguna.
            const probe = document.createElement('div');
            probe.style.cssText = [
                'position:fixed',
                'left:-10000px',
                'top:-10000px',
                'width:281mm',   // 297mm - margin 8mm kiri - 8mm kanan
                'height:194mm',  // 210mm - margin 8mm atas - 8mm bawah
                'visibility:hidden',
                'pointer-events:none'
            ].join(';');
            document.body.appendChild(probe);
            const rect = probe.getBoundingClientRect();
            probe.remove();
            return { width: rect.width || 1062, height: rect.height || 733 };
        }

        function siapkanCetakBaganResponsif() {
            const area = ukurAreaCetakA4Landscape();
            const maxWidth = Math.max(1, area.width - 18);
            // Sisakan ruang untuk judul section dan toleransi header/footer browser.
            const maxHeight = Math.max(1, area.height - 58);

            document.querySelectorAll('#drawing-canvas .bracket-container').forEach((container) => {
                // Ukuran scroll tidak terpengaruh transform, sehingga aman untuk menghitung ukuran alami.
                container.style.setProperty('--print-zoom', '1');
                const naturalWidth = Math.max(1, container.scrollWidth);
                const naturalHeight = Math.max(1, container.scrollHeight);

                let scale = Math.min(1, maxWidth / naturalWidth, maxHeight / naturalHeight);
                if (!Number.isFinite(scale) || scale <= 0) scale = 1;
                // Jangan membatasi scale minimum secara agresif: prioritas utama adalah bagan TIDAK TERPOTONG.
                scale = Math.max(0.05, Math.min(1, scale));

                container.style.setProperty('--print-zoom', scale.toFixed(4));
                container.dataset.printZoom = scale.toFixed(4);
            });
        }

        function bersihkanCetakBaganResponsif() {
            // Variabel hanya dipakai di @media print, jadi aman dipertahankan.
            // Dataset dibersihkan agar DOM admin tetap rapi setelah dialog print ditutup.
            document.querySelectorAll('#drawing-canvas .bracket-container').forEach((container) => {
                delete container.dataset.printZoom;
            });
        }

        function cetakBagan() {
            siapkanCetakBaganResponsif();
            // Beri browser satu frame untuk menerapkan nilai zoom sebelum membuka Print / Save as PDF.
            requestAnimationFrame(() => {
                requestAnimationFrame(() => window.print());
            });
        }

        window.addEventListener('beforeprint', siapkanCetakBaganResponsif);
        window.addEventListener('afterprint', bersihkanCetakBaganResponsif);

        function bukaTabLiveDrawing() {
            const kategoriNama = escapeHtmlDetail(<?= json_encode($kategori_terpilih, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>);
            const jenisLomba = escapeHtmlDetail(<?= json_encode($jenis_lomba_terpilih, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>);
            const liveStateEndpoint = new URL('api_drawing_realtime.php', window.location.href).href;
            
            let tab = window.open('', '_blank');
            tab.document.write(`
                <!DOCTYPE html>
                <html lang="id">
                <head>
                    <meta charset="UTF-8">
                    <title>Live Drawing Monitor - ${kategoriNama}</title>
                    <script src="https://cdn.tailwindcss.com"><\/script>
                    <style>
                        ${document.querySelector('style').innerHTML}
                        html, body {
                            margin: 0 !important;
                            width: 100% !important;
                            min-height: 100% !important;
                            overflow-x: hidden !important;
                            background: #070b14 !important;
                            color: #f1f5f9 !important;
                        }
                        body { padding: 0 !important; }
                        .live-root {
                            width: 100% !important;
                            max-width: none !important;
                            margin: 0 !important;
                            padding: 12px !important;
                            box-sizing: border-box;
                        }
                        .live-header {
                            padding: 12px 14px !important;
                            margin: 0 !important;
                        }
                        .live-monitor-shell {
                            display: flex;
                            flex-direction: column;
                            gap: 12px;
                            min-width: 0;
                        }
                        .live-participant-panel {
                            background: #090e18;
                            border: 1px solid #263448;
                            border-radius: 12px;
                            padding: 10px;
                            overflow: visible;
                        }
                        #live-peserta-awal {
                            display: grid !important;
                            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
                            gap: 8px !important;
                            margin: 0 !important;
                            padding: 0 !important;
                            list-style: none !important;
                        }
                        #live-peserta-awal > li {
                            min-width: 0 !important;
                            margin: 0 !important;
                            padding: 9px 10px !important;
                            border: 1px solid #263448 !important;
                            border-radius: 9px !important;
                            background: rgba(15, 23, 42, 0.70) !important;
                        }
                        #live-peserta-awal > li.opacity-55 {
                            opacity: .68 !important;
                        }
                        .live-bracket-head {
                            display: flex;
                            align-items: center;
                            justify-content: space-between;
                            gap: 10px;
                            flex-wrap: wrap;
                        }
                        #live-fit-indicator {
                            border: 1px solid #334155;
                            border-radius: 999px;
                            padding: 4px 8px;
                            color: #94a3b8;
                            font-size: 9px;
                            line-height: 1;
                            font-weight: 900;
                            letter-spacing: .08em;
                            text-transform: uppercase;
                            white-space: nowrap;
                        }
                        #live-canvas {
                            width: 100% !important;
                            min-width: 0 !important;
                            min-height: 0 !important;
                            padding: 10px !important;
                            box-sizing: border-box;
                            overflow: hidden !important;
                            background: #090e18 !important;
                        }
                        #live-scale-stage {
                            position: relative;
                            width: 100%;
                            min-height: 120px;
                            overflow: hidden;
                        }
                        #live-scale-content {
                            position: absolute;
                            left: 0;
                            top: 0;
                            width: max-content;
                            max-width: none !important;
                            transform-origin: top left;
                            will-change: transform;
                        }
                        #live-scale-content .bracket-page {
                            width: max-content !important;
                            min-width: max-content !important;
                            max-width: none !important;
                        }
                        #live-scale-content .bracket-container,
                        #live-scale-content .classic-bracket-container,
                        #live-scale-content .losers-container {
                            overflow: visible !important;
                            max-width: none !important;
                        }
                        #live-scale-content .classic-bracket {
                            min-width: max-content !important;
                            width: max-content !important;
                        }
                        #live-scale-content .participant-detail-btn {
                            display: none !important;
                        }
                        #live-scale-content .bracket-section {
                            break-inside: avoid;
                        }
                        @media (min-width: 1500px) {
                            .live-root { padding: 14px 18px !important; }
                            #live-peserta-awal { grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); }
                        }
                        @media (max-width: 900px) {
                            .live-root { padding: 8px !important; }
                            .live-header { padding: 10px !important; }
                            #live-peserta-awal { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 6px !important; }
                            #live-peserta-awal > li { padding: 7px 8px !important; }
                            #live-canvas { padding: 6px !important; }
                        }
                        @media (max-width: 560px) {
                            #live-peserta-awal { grid-template-columns: 1fr; }
                        }
                    </style>
                </head>
                <body class="bg-[#070b14] text-gray-300 font-sans min-h-screen">
                    <div class="live-root space-y-3">
                        <div class="live-header bg-cardbg border border-bordergray rounded-xl shadow-xl flex flex-col sm:flex-row justify-between items-start sm:items-center bg-[#131d2c] border-slate-700 gap-3">
                            <div>
                                <span class="text-[10px] text-red-500 font-black uppercase tracking-widest bg-red-950/40 px-2.5 py-1 rounded-full border border-red-900/50">LIVE DRAWING MONITOR</span>
                                <h1 class="text-lg font-extrabold text-white mt-1">Kategori: <span id="live-kategori-name" class="text-kempo_red">${kategoriNama}</span></h1>
                                <p class="text-xs text-gray-400">Jenis Lomba: <span id="live-jenis-lomba" class="text-white font-bold uppercase">${jenisLomba}</span> <span id="live-mode-name" class="ml-2 text-slate-500 font-bold uppercase"></span></p>
                                <p id="live-drawing-round" class="mt-2 inline-flex rounded-lg border border-blue-700/60 bg-blue-950/60 px-2.5 py-1 text-[10px] font-black uppercase tracking-widest text-blue-300">MENUNGGU DRAWING</p>
                            </div>
                            <div class="flex gap-2">
                                <button onclick="window.print()" class="bg-slate-700 hover:bg-slate-600 text-white text-xs font-bold py-2 px-3 rounded-lg shadow">🖨️ Cetak</button>
                                <button onclick="window.close()" class="bg-red-600 hover:bg-red-700 text-white text-xs font-bold py-2 px-3 rounded-lg shadow">Tutup</button>
                            </div>
                        </div>
                        
                        <div class="live-monitor-shell">
                            <section class="min-w-0">
                                <h3 id="live-list-title" class="mb-2 text-xs font-bold text-gray-400 uppercase tracking-wider">Daftar Peserta / Menunggu Drawing</h3>
                                <div class="live-participant-panel shadow-inner">
                                    <ul id="live-peserta-awal" class="text-sm">
                                        <li class="text-gray-500 italic text-xs">Menunggu data peserta dari admin...</li>
                                    </ul>
                                </div>
                            </section>
                            <section class="min-w-0 flex flex-col gap-2">
                                <div class="live-bracket-head">
                                    <h3 class="text-xs font-bold text-gray-400 uppercase tracking-wider">Bagan / Hasil Drawing</h3>
                                    <span id="live-fit-indicator">Auto Fit</span>
                                </div>
                                <div id="live-canvas" class="bg-inputbg border border-bordergray rounded-xl relative shadow-inner">
                                    <div id="live-scale-stage">
                                        <div id="live-scale-content">
                                            <div class="flex flex-col items-center justify-center min-h-[220px] text-center p-8">
                                                <div class="text-4xl mb-3 opacity-20">⏳</div>
                                                <p class="text-gray-400 text-xs font-medium">Belum ada proses drawing yang dilakukan oleh Admin...</p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </section>
                        </div>
                    </div>
                   <script>
    const channel = new BroadcastChannel('kempo_drawing_sync_channel');
    const liveStateEndpoint = ${JSON.stringify(liveStateEndpoint)};
    let latestLivePacketAt = 0;
    // B2.1: cache visual packet terakhir. Polling server tetap berjalan sebagai fallback,
    // tetapi DOM hanya dirender ulang bila isi visual benar-benar berubah.
    // Ini mencegah Live Drawing berkedip setiap polling 2,5 detik.
    let lastLiveRenderState = null;

    function isSameLiveVisualState(data) {
        const next = {
            kategoriNama: String(data.kategoriNama || ''),
            jenisLomba: String(data.jenisLomba || ''),
            modeNama: String(data.modeNama || ''),
            pesertaHtml: typeof data.pesertaHtml === 'string' ? data.pesertaHtml : '',
            canvasHtml: typeof data.canvasHtml === 'string' ? data.canvasHtml : '',
            roundText: String(data.roundText || ''),
            listTitle: String(data.listTitle || '')
        };

        const prev = lastLiveRenderState;
        if (prev &&
            prev.kategoriNama === next.kategoriNama &&
            prev.jenisLomba === next.jenisLomba &&
            prev.modeNama === next.modeNama &&
            prev.pesertaHtml === next.pesertaHtml &&
            prev.canvasHtml === next.canvasHtml &&
            prev.roundText === next.roundText &&
            prev.listTitle === next.listTitle) {
            return true;
        }

        lastLiveRenderState = next;
        return false;
    }
    let liveFitFrame = 0;

    function fitLiveDrawing() {
        const canvas = document.getElementById('live-canvas');
        const stage = document.getElementById('live-scale-stage');
        const content = document.getElementById('live-scale-content');
        const indicator = document.getElementById('live-fit-indicator');
        if (!canvas || !stage || !content) return;

        content.style.transform = 'none';
        content.style.width = 'max-content';
        stage.style.height = 'auto';

        const naturalWidth = Math.max(1, content.scrollWidth, content.getBoundingClientRect().width);
        const naturalHeight = Math.max(1, content.scrollHeight, content.getBoundingClientRect().height);
        const horizontalPadding = 20;
        const availableWidth = Math.max(1, canvas.clientWidth - horizontalPadding);
        let scale = Math.min(1, availableWidth / naturalWidth);
        if (!Number.isFinite(scale) || scale <= 0) scale = 1;

        const scaledWidth = naturalWidth * scale;
        const scaledHeight = naturalHeight * scale;
        const offsetX = Math.max(0, (availableWidth - scaledWidth) / 2);

        content.style.transform = 'translateX(' + Math.round(offsetX) + 'px) scale(' + scale.toFixed(4) + ')';
        stage.style.height = Math.max(120, Math.ceil(scaledHeight)) + 'px';

        if (indicator) {
            const pct = Math.round(scale * 100);
            indicator.textContent = pct >= 99 ? 'Tampilan Penuh' : ('Auto Fit ' + pct + '%');
        }
    }

    function scheduleFitLiveDrawing() {
        if (liveFitFrame) cancelAnimationFrame(liveFitFrame);
        liveFitFrame = requestAnimationFrame(() => {
            liveFitFrame = requestAnimationFrame(() => {
                fitLiveDrawing();
                liveFitFrame = 0;
            });
        });
    }

    window.addEventListener('resize', scheduleFitLiveDrawing, { passive: true });

    function applyLivePacket(data) {
        data = data || {};
        if (data.type !== 'UPDATE_LIVE') return;

        const packetAt = Number(data.sentAt || Date.now());
        if (packetAt < latestLivePacketAt) return;
        latestLivePacketAt = Math.max(latestLivePacketAt, packetAt);

        // Jangan sentuh innerHTML kalau paket polling membawa visual yang sama.
        // Replacing innerHTML berulang membuat browser membongkar/membangun ulang bagan
        // dan terlihat seperti reload/refresh walaupun halaman sebenarnya tidak reload.
        if (isSameLiveVisualState(data)) return;

        const kategoriEl = document.getElementById('live-kategori-name');
        const jenisEl = document.getElementById('live-jenis-lomba');
        const modeEl = document.getElementById('live-mode-name');
        const pesertaEl = document.getElementById('live-peserta-awal');
        const canvasEl = document.getElementById('live-canvas');
        const roundEl = document.getElementById('live-drawing-round');
        const listTitleEl = document.getElementById('live-list-title');

        if (kategoriEl) kategoriEl.textContent = data.kategoriNama || '-';
        if (jenisEl) jenisEl.textContent = data.jenisLomba || '-';
        if (modeEl) modeEl.textContent = data.modeNama ? ('• ' + data.modeNama) : '';
        if (pesertaEl && typeof data.pesertaHtml === 'string') pesertaEl.innerHTML = data.pesertaHtml;
        if (canvasEl && typeof data.canvasHtml === 'string') {
            canvasEl.innerHTML = '<div id="live-scale-stage"><div id="live-scale-content">' + data.canvasHtml + '</div></div>';
        }
        if (roundEl) roundEl.textContent = data.roundText || 'MENUNGGU DRAWING';
        if (listTitleEl) listTitleEl.textContent = data.listTitle || 'DAFTAR PESERTA / MENUNGGU DRAWING';
        if (data.kategoriNama) document.title = 'Live Drawing Monitor - ' + data.kategoriNama;
        scheduleFitLiveDrawing();
    }

    channel.onmessage = (event) => applyLivePacket(event.data || {});

    let livePollTimer = null;
    let livePollBusy = false;

    function scheduleLiveStatePoll(delay = null) {
        if (livePollTimer) clearTimeout(livePollTimer);
        const nextDelay = delay !== null ? delay : (document.hidden ? 20000 : (8000 + Math.floor(Math.random() * 2000)));
        livePollTimer = setTimeout(pullLiveStateFromServer, nextDelay);
    }

    async function pullLiveStateFromServer() {
        if (livePollBusy) {
            scheduleLiveStatePoll();
            return;
        }
        livePollBusy = true;
        try {
            const response = await fetch(liveStateEndpoint + '?action=live_state_get&_=' + Date.now(), {
                method: 'GET',
                credentials: 'include',
                cache: 'no-store'
            });
            if (!response.ok) return;
            const result = await response.json();
            if (result && result.status === 'success' && result.state) {
                applyLivePacket(result.state);
            }
        } catch (err) {
            // BroadcastChannel tetap bekerja bila polling server sementara gagal.
        } finally {
            livePollBusy = false;
            scheduleLiveStatePoll();
        }
    }

    // BroadcastChannel = instan pada browser yang sama. Poll server hanya fallback
    // saat monitor reload/terputus dan dibuat non-overlap agar tidak menumpuk proses PHP.
    document.addEventListener('visibilitychange', () => {
        scheduleLiveStatePoll(document.hidden ? 20000 : 500);
    });
    pullLiveStateFromServer();

    // ---> SALIN DAN TEMPEL DI SINI <---
    const dbScores = <?= json_encode($dbScores, JSON_UNESCAPED_UNICODE); ?>;
<\/script>
</body>
                </html>
            `);
            tab.document.close();

            // Kirim state dua kali singkat untuk menghindari race saat tab Live
            // baru selesai memasang listener BroadcastChannel. Paketnya identik.
            setTimeout(() => broadcastCurrentState(), 180);
            setTimeout(() => broadcastCurrentState(), 650);
        }

        function getDrawingKeyForSystem(sistem, gameKe = null) {
            if (sistem === 'pool') return 'pool';
            if (sistem === 'dua_kali') return gameKe === 2 ? 'game2' : 'game1';
            return 'main';
        }

        function getDrawingRoundStatusText() {
            const sistem = document.getElementById('sistem-pertandingan')?.value || dbActiveSystem || 'gugur';
            if (sudahDiundiDb) return 'HASIL DRAWING RESMI — TERKUNCI';
            if (sistem === 'dua_kali') {
                const g1 = Number(drawingAuditCounts.game1 || 0);
                const g2 = Number(drawingAuditCounts.game2 || 0);
                return `GAME 1 ${g1}/3 • GAME 2 ${g2}/3`;
            }
            const key = getDrawingKeyForSystem(sistem);
            const n = Number(drawingAuditCounts[key] || 0);
            return n >= 3 ? 'DRAWING FINAL 3/3 — MENUNGGU PENYIMPANAN' : `PENGUNDIAN ${n + 1} DARI 3`;
        }

        function nextDrawingButtonLabel(roundDone) {
            const next = Number(roundDone || 0) + 1;
            if (next <= 1) return '🎲 MULAI DRAWING 1/3';
            if (next === 2) return '🎲 LANJUT DRAWING 2/3';
            if (next === 3) return '🎲 DRAWING FINAL 3/3';
            return '🔒 DRAWING SELESAI — HASIL TERKUNCI';
        }

        function updateDrawingProtocolUI() {
            const sistem = document.getElementById('sistem-pertandingan')?.value || dbActiveSystem || 'gugur';
            const badge = document.getElementById('drawing-round-badge');
            const hashInfo = document.getElementById('drawing-hash-info');
            const selectSistem = document.getElementById('sistem-pertandingan');
            const anyStarted = Object.values(drawingAuditCounts).some(v => Number(v || 0) > 0);

            if (selectSistem) selectSistem.disabled = sudahDiundiDb || anyStarted;

            if (badge) {
                if (sudahDiundiDb) {
                    badge.textContent = '🔒 FINAL';
                    badge.className = 'shrink-0 rounded-lg border border-emerald-700/60 bg-emerald-950 px-2.5 py-1.5 text-xs font-black text-emerald-300';
                } else if (sistem === 'dua_kali') {
                    badge.textContent = `G1 ${drawingAuditCounts.game1 || 0}/3 • G2 ${drawingAuditCounts.game2 || 0}/3`;
                } else {
                    const key = getDrawingKeyForSystem(sistem);
                    badge.textContent = `${drawingAuditCounts[key] || 0}/3`;
                }
            }

            if (hashInfo) {
                const last = [...drawingAuditRowsInitial].reverse().find(r => Number(r.round_no) === 3);
                if (last && last.hasil_hash) {
                    hashInfo.classList.remove('hidden');
                    hashInfo.textContent = `Hash final: ${last.hasil_hash}`;
                }
            }
        }

        function mapAuditOrderToPeserta(rows) {
            if (!Array.isArray(rows)) return [];
            return rows.map(r => pesertaData.find(p => String(p.id) === String(r.id))).filter(Boolean);
        }

        function restoreFinalAuditIfNeeded() {
            if (sudahDiundiDb || !drawingHasStartedDb) return;
            const sistem = document.getElementById('sistem-pertandingan')?.value || drawingStartedSystem || dbActiveSystem;
            const canvas = document.getElementById('drawing-canvas');
            let restoredFinal = false;

            if (sistem === 'dua_kali') {
                if (drawingFinalPayloads.game1) savedGame1 = mapAuditOrderToPeserta(drawingFinalPayloads.game1);
                if (drawingFinalPayloads.game2) savedGame2 = mapAuditOrderToPeserta(drawingFinalPayloads.game2);
                if (savedGame1 || savedGame2) {
                    if (!savedGame1 || savedGame1.length === 0) savedGame1 = [...pesertaData];
                    if (!savedGame2 || savedGame2.length === 0) savedGame2 = [...pesertaData];
                    renderSistemEmbuDuaKali(canvas, savedGame1, savedGame2);
                    restoredFinal = Number(drawingAuditCounts.game1 || 0) >= 3 && Number(drawingAuditCounts.game2 || 0) >= 3;
                    if (restoredFinal) tampilkanTombolSimpanDuaKali();
                }
            } else if (sistem === 'pool' && drawingFinalPayloads.pool) {
                const poolObj = drawingFinalPayloads.pool || {};
                savedPoolA = mapAuditOrderToPeserta(poolObj.poolA || []);
                savedPoolB = mapAuditOrderToPeserta(poolObj.poolB || []);
                if (savedPoolA.length || savedPoolB.length) {
                    renderSistemEmbuPool(canvas, savedPoolA, savedPoolB);
                    restoredFinal = Number(drawingAuditCounts.pool || 0) >= 3;
                    if (restoredFinal) tampilkanTombolSimpanPool();
                }
            } else if (drawingFinalPayloads.main) {
                const ordered = mapAuditOrderToPeserta(drawingFinalPayloads.main);
                if (ordered.length) {
                    payloadDrawingSaatIni = ordered.map((p, index) => ({
                        id: p.id,
                        nomor_undian: index + 1,
                        babak: (sistem === 'double_elim') ? 'DOUBLE_ELIM' : 'GUGUR'
                    }));
                    updateListUI(ordered, false);
                    setLiveOrderForDrawing(ordered, sistem);
                    renderBaganOtomatis(ordered, true);
                    restoredFinal = Number(drawingAuditCounts.main || 0) >= 3;
                    if (restoredFinal) tampilkanTombolSimpan();
                }
            }

            if (restoredFinal) {
                const action = document.getElementById('action-save');
                const btn = document.getElementById('btn-simpan-db');
                if (action) action.classList.remove('hidden');
                if (btn) {
                    btn.disabled = false;
                    btn.classList.remove('opacity-75', 'cursor-not-allowed');
                    btn.innerHTML = '💾 SIMPAN ULANG HASIL FINAL YANG SUDAH TERKUNCI';
                }
                tampilkanToast('HASIL FINAL DIPULIHKAN', 'Putaran ke-3 sudah tercatat. Sistem tidak mengacak ulang; silakan simpan ulang hasil final jika penyimpanan sebelumnya belum selesai.', 'success');
            }
        }

        function buildDrawingButtons() {
            const sistem = document.getElementById('sistem-pertandingan').value;
            const containerTombol = document.getElementById('container-tombol-acak');
            const noPeserta = pesertaData.length === 0;

            if (sudahDiundiDb) {
                containerTombol.innerHTML = `<button type="button" disabled class="w-full bg-slate-800 border border-emerald-800/60 text-emerald-300 text-xs font-extrabold py-3.5 px-4 rounded-xl cursor-not-allowed uppercase tracking-wider">🔒 DRAWING SELESAI — HASIL TERKUNCI</button>`;
                updateDrawingProtocolUI();
                return;
            }

            if (sistem === 'dua_kali') {
                const g1 = Number(drawingAuditCounts.game1 || 0);
                const g2 = Number(drawingAuditCounts.game2 || 0);
                containerTombol.innerHTML = `
                    <button type="button" onclick="lakukanDrawingGame(1)" ${(noPeserta || g1 >= 3 || drawingProtocolBusy) ? 'disabled' : ''} class="w-full bg-kempo_green hover:bg-green-600 disabled:opacity-50 disabled:cursor-not-allowed text-white text-xs font-extrabold py-3 px-4 rounded-xl transition-all shadow-md flex items-center justify-center gap-2 uppercase tracking-wider">
                        ${g1 >= 3 ? '🔒 GAME 1 FINAL — TERKUNCI' : nextDrawingButtonLabel(g1).replace('DRAWING', 'DRAWING GAME 1')}
                    </button>
                    <button type="button" onclick="lakukanDrawingGame(2)" ${(noPeserta || g2 >= 3 || drawingProtocolBusy) ? 'disabled' : ''} class="w-full bg-blue-600 hover:bg-blue-700 disabled:opacity-50 disabled:cursor-not-allowed text-white text-xs font-extrabold py-3 px-4 rounded-xl transition-all shadow-md flex items-center justify-center gap-2 uppercase tracking-wider">
                        ${g2 >= 3 ? '🔒 GAME 2 FINAL — TERKUNCI' : nextDrawingButtonLabel(g2).replace('DRAWING', 'DRAWING GAME 2')}
                    </button>`;
            } else if (sistem === 'pool') {
                const n = Number(drawingAuditCounts.pool || 0);
                containerTombol.innerHTML = `<button type="button" onclick="lakukanDrawingPool()" ${(noPeserta || n >= 3 || drawingProtocolBusy) ? 'disabled' : ''} class="w-full bg-kempo_green hover:bg-green-600 disabled:opacity-50 disabled:cursor-not-allowed text-white text-xs font-extrabold py-3.5 px-4 rounded-xl transition-all shadow-lg shadow-green-900/30 flex items-center justify-center gap-2 uppercase tracking-wider">${n >= 3 ? '🔒 DRAWING FINAL — TERKUNCI' : nextDrawingButtonLabel(n)}</button>`;
            } else {
                const n = Number(drawingAuditCounts.main || 0);
                containerTombol.innerHTML = `<button type="button" onclick="lakukanDrawing()" ${(noPeserta || n >= 3 || drawingProtocolBusy) ? 'disabled' : ''} class="w-full bg-kempo_green hover:bg-green-600 disabled:opacity-50 disabled:cursor-not-allowed text-white text-xs font-extrabold py-3.5 px-4 rounded-xl transition-all shadow-lg shadow-green-900/30 flex items-center justify-center gap-2 uppercase tracking-wider">${n >= 3 ? '🔒 DRAWING FINAL — TERKUNCI' : nextDrawingButtonLabel(n)}</button>`;
            }
            updateDrawingProtocolUI();
        }

        function handleSistemChange(resetState = true) {
            if (drawingHasStartedDb || Object.values(drawingAuditCounts).some(v => Number(v || 0) > 0)) {
                resetState = false;
            }
            if (resetState) {
                savedGame1 = null;
                savedGame2 = null;
                savedPoolA = null;
                savedPoolB = null;
                resetBagan();
                toggleDownloadBtn(false);
            }
            buildDrawingButtons();
        }

        function resetBagan() {
            livePesertaHtmlOverride = '';
            liveListTitle = 'DAFTAR PESERTA / MENUNGGU DRAWING';
            document.getElementById('drawing-canvas').innerHTML = `
                <div class="flex flex-col items-center justify-center h-full min-h-[380px]">
                    <div class="text-5xl mb-4 opacity-20">🥋</div>
                    <p class="text-gray-400 text-sm font-medium text-center">Bagan belum terbentuk.<br>Silakan mulai protokol drawing 3 putaran di panel kiri.</p>
                </div>`;
            document.getElementById('action-save').classList.add('hidden');
            broadcastCurrentState();
        }

        function secureRandomInt(maxExclusive) {
            if (!Number.isInteger(maxExclusive) || maxExclusive <= 0) return 0;
            if (!window.crypto || typeof window.crypto.getRandomValues !== 'function') {
                throw new Error('Web Crypto tidak tersedia. Drawing dihentikan agar tidak memakai random yang lebih lemah.');
            }
            const maxUint32 = 0x100000000;
            const limit = maxUint32 - (maxUint32 % maxExclusive);
            const buf = new Uint32Array(1);
            do { window.crypto.getRandomValues(buf); } while (buf[0] >= limit);
            return buf[0] % maxExclusive;
        }

        function acakArray(array) {
            const arr = [...array];
            for (let i = arr.length - 1; i > 0; i--) {
                const j = secureRandomInt(i + 1);
                [arr[i], arr[j]] = [arr[j], arr[i]];
            }
            return arr;
        }

        function snapshotPeserta(data) {
            return data.map((p, index) => ({
                id: p.id,
                nomor_undian: index + 1,
                nama: String(p.nama || ''),
                nama_atlet_2: String(p.nama_atlet_2 || ''),
                kontingen: String(p.dojo || '')
            }));
        }

        async function recordDrawingRound(drawingKey, sistem, roundNo, hasil) {
            const response = await fetch(`drawing_bagan.php?action=record_drawing_round&kelas_id=${encodeURIComponent(kelasIdTerpilih)}`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                credentials: 'same-origin',
                cache: 'no-store',
                body: JSON.stringify({
                    kelas_id: kelasIdTerpilih,
                    drawing_key: drawingKey,
                    round_no: roundNo,
                    sistem: sistem,
                    hasil: hasil
                })
            });
            const result = await response.json().catch(() => ({}));
            if (!response.ok || result.status !== 'success') {
                throw new Error(result.message || 'Gagal mencatat audit drawing.');
            }
            drawingAuditCounts[drawingKey] = roundNo;
            drawingAuditRowsInitial.push({ drawing_key: drawingKey, round_no: roundNo, hasil_hash: result.hash || '', created_at: new Date().toISOString() });
            return result;
        }

        function setDrawingBusy(isBusy) {
            drawingProtocolBusy = !!isBusy;
            buildDrawingButtons();
        }

        async function lakukanDrawing() {
            if (pesertaData.length === 0 || drawingProtocolBusy || sudahDiundiDb) return;
            const sistem = document.getElementById('sistem-pertandingan').value;
            const drawingKey = 'main';
            const nextRound = Number(drawingAuditCounts[drawingKey] || 0) + 1;
            if (nextRound > TOTAL_DRAW_ROUNDS) return;

            setDrawingBusy(true);
            const canvas = document.getElementById('drawing-canvas');
            canvas.innerHTML = `<div class="flex flex-col items-center justify-center h-full min-h-[380px] animate-pulse"><div class="text-4xl mb-3 animate-spin duration-1000">🎲</div><p class="text-kempo_red font-extrabold tracking-widest uppercase text-sm">Memproses Drawing ${nextRound}/3 dengan Secure Random...</p></div>`;
            broadcastCurrentState();

            try {
                await new Promise(resolve => setTimeout(resolve, 800));
                const pesertaDiacak = acakArray(pesertaData);
                payloadDrawingSaatIni = pesertaDiacak.map((p, index) => ({ id: p.id, nomor_undian: index + 1, babak: (sistem === 'double_elim') ? 'DOUBLE_ELIM' : 'GUGUR' }));

                const audit = await recordDrawingRound(drawingKey, sistem, nextRound, snapshotPeserta(pesertaDiacak));
                // Update daftar dan bagan dulu, lalu renderBaganOtomatis mengirim
                // satu state utuh ke Live Drawing. Hindari frame daftar baru + bagan lama.
                updateListUI(pesertaDiacak, false);
                setLiveOrderForDrawing(pesertaDiacak, sistem);
                renderBaganOtomatis(pesertaDiacak, true);
                toggleDownloadBtn(true);
                tampilkanToast(nextRound === 3 ? 'DRAWING FINAL 3/3' : `DRAWING ${nextRound}/3`, nextRound === 3 ? `Hasil final tercatat. Hash: ${(audit.hash || '').slice(0, 16)}…` : 'Susunan berubah dan putaran tercatat pada audit trail.', 'success');

                if (nextRound === 3) {
                    tampilkanTombolSimpan();
                    const btn = document.getElementById('btn-simpan-db');
                    if (btn) { btn.disabled = true; btn.innerHTML = '🔒 Mengunci & Menyimpan Hasil Final...'; }
                    await simpanKeDatabase(sistem, true);
                    return;
                }
            } catch (err) {
                console.error(err);
                tampilkanToast('DRAWING GAGAL', err.message || String(err), 'error');
            } finally {
                setDrawingBusy(false);
                broadcastCurrentState();
            }
        }

        async function lakukanDrawingPool() {
            if (pesertaData.length === 0 || drawingProtocolBusy || sudahDiundiDb) return;
            const drawingKey = 'pool';
            const nextRound = Number(drawingAuditCounts[drawingKey] || 0) + 1;
            if (nextRound > TOTAL_DRAW_ROUNDS) return;

            setDrawingBusy(true);
            const canvas = document.getElementById('drawing-canvas');
            canvas.innerHTML = `<div class="flex flex-col items-center justify-center h-full min-h-[380px] animate-pulse"><div class="text-4xl mb-3 animate-spin duration-1000">🎲</div><p class="text-kempo_red font-extrabold tracking-widest uppercase text-sm">Mengacak Pool — Putaran ${nextRound}/3...</p></div>`;
            broadcastCurrentState();

            try {
                await new Promise(resolve => setTimeout(resolve, 800));
                const pesertaDiacak = acakArray(pesertaData);
                const mid = Math.ceil(pesertaDiacak.length / 2);
                savedPoolA = pesertaDiacak.slice(0, mid);
                savedPoolB = pesertaDiacak.slice(mid);
                const auditPayload = { poolA: snapshotPeserta(savedPoolA), poolB: snapshotPeserta(savedPoolB) };
                const audit = await recordDrawingRound(drawingKey, 'pool', nextRound, auditPayload);

                // Panel kiri Live Drawing mengikuti urutan acak yang benar-benar
                // dipakai untuk membagi Pool A/B. Kirim setelah canvas selesai.
                updateListUI(pesertaDiacak, false);
                livePesertaHtmlOverride = buildLiveSimpleListHtml(pesertaDiacak, 'HASIL DRAWING');
                liveListTitle = 'URUTAN HASIL DRAWING — PEMBAGIAN POOL';
                renderSistemEmbuPool(canvas, savedPoolA, savedPoolB);
                broadcastCurrentState();
                toggleDownloadBtn(true);
                tampilkanToast(nextRound === 3 ? 'DRAWING FINAL 3/3' : `DRAWING ${nextRound}/3`, nextRound === 3 ? `Pembagian pool final tercatat. Hash: ${(audit.hash || '').slice(0, 16)}…` : 'Pembagian pool berubah dan putaran tercatat.', 'success');

                if (nextRound === 3) {
                    tampilkanTombolSimpanPool();
                    const btn = document.getElementById('btn-simpan-db');
                    if (btn) { btn.disabled = true; btn.innerHTML = '🔒 Mengunci & Menyimpan Pool Final...'; }
                    await simpanPoolDatabase(true);
                    return;
                }
            } catch (err) {
                console.error(err);
                tampilkanToast('DRAWING GAGAL', err.message || String(err), 'error');
            } finally {
                setDrawingBusy(false);
                broadcastCurrentState();
            }
        }

        async function lakukanDrawingGame(gameKe) {
            if (pesertaData.length === 0 || drawingProtocolBusy || sudahDiundiDb) return;
            const drawingKey = gameKe === 2 ? 'game2' : 'game1';
            const nextRound = Number(drawingAuditCounts[drawingKey] || 0) + 1;
            if (nextRound > TOTAL_DRAW_ROUNDS) return;

            setDrawingBusy(true);
            const canvas = document.getElementById('drawing-canvas');
            if (!document.getElementById('wrapper-game-1') || !document.getElementById('wrapper-game-2')) {
                if (!savedGame1) savedGame1 = [...pesertaData];
                if (!savedGame2) savedGame2 = [...pesertaData];
                renderSistemEmbuDuaKali(canvas, savedGame1, savedGame2);
            }
            const wrapperTarget = document.getElementById(`wrapper-game-${gameKe}`);
            if (wrapperTarget) wrapperTarget.innerHTML = `<div class="bg-cardbg border border-bordergray rounded-lg p-12 flex flex-col items-center justify-center text-center animate-pulse h-full min-h-[280px]"><div class="text-3xl mb-3 animate-spin">🎲</div><p class="text-blue-400 font-bold uppercase tracking-wider text-xs">Drawing Game ${gameKe} — Putaran ${nextRound}/3...</p></div>`;
            broadcastCurrentState();

            try {
                await new Promise(resolve => setTimeout(resolve, 500));
                const hasilAcakBaru = acakArray(pesertaData);
                if (gameKe === 1) { savedGame1 = hasilAcakBaru; if (!savedGame2) savedGame2 = [...pesertaData]; }
                else { savedGame2 = hasilAcakBaru; if (!savedGame1) savedGame1 = [...pesertaData]; }

                const audit = await recordDrawingRound(drawingKey, 'dua_kali', nextRound, snapshotPeserta(hasilAcakBaru));
                const elToUpdate = document.getElementById(`wrapper-game-${gameKe}`);
                if (elToUpdate) {
                    const finalLabel = nextRound === 3 ? 'FINAL — TERKUNCI' : `PUTARAN ${nextRound}/3`;
                    elToUpdate.innerHTML = buatTabelPool(`PENAMPILAN ${gameKe} (GAME ${gameKe}) — ${finalLabel}`, hasilAcakBaru);
                }
                // Tampilkan urutan Game yang sedang diundi pada panel kiri Live.
                updateListUI(hasilAcakBaru, false);
                livePesertaHtmlOverride = buildLiveSimpleListHtml(hasilAcakBaru, `GAME ${gameKe}`);
                liveListTitle = `URUTAN PENAMPILAN — GAME ${gameKe}`;
                broadcastCurrentState();
                toggleDownloadBtn(true);
                tampilkanToast(nextRound === 3 ? `GAME ${gameKe} FINAL` : `GAME ${gameKe} — ${nextRound}/3`, nextRound === 3 ? `Urutan final tercatat. Hash: ${(audit.hash || '').slice(0, 16)}…` : 'Urutan penampilan berubah dan tercatat.', 'success');

                if (Number(drawingAuditCounts.game1 || 0) >= 3 && Number(drawingAuditCounts.game2 || 0) >= 3) {
                    tampilkanTombolSimpanDuaKali();
                    const btn = document.getElementById('btn-simpan-db');
                    if (btn) { btn.disabled = true; btn.innerHTML = '🔒 Mengunci & Menyimpan Kedua Game Final...'; }
                    await simpanDuaKaliDatabase(true);
                    return;
                }
            } catch (err) {
                console.error(err);
                tampilkanToast('DRAWING GAGAL', err.message || String(err), 'error');
            } finally {
                setDrawingBusy(false);
                broadcastCurrentState();
            }
        }

        function tampilkanTombolSimpan() {
            const sistem = document.getElementById('sistem-pertandingan').value;
            const actionSaveContainer = document.getElementById('action-save');
            actionSaveContainer.classList.remove('hidden');
            actionSaveContainer.innerHTML = `
                <button id="btn-simpan-db" onclick="simpanKeDatabase('${sistem}')" class="w-full sm:w-auto bg-blue-600 hover:bg-blue-700 text-white text-sm font-extrabold py-3 px-8 rounded-xl shadow-lg shadow-blue-900/30 uppercase tracking-wider transition-all flex items-center justify-center gap-2">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-3m-1 4l-3 3m0 0l-3-3m3 3V4" /></svg>
                    Simpan Hasil Drawing ke Database
                </button>
            `;
        }

        function tampilkanTombolSimpanPool() {
            const actionSaveContainer = document.getElementById('action-save');
            actionSaveContainer.classList.remove('hidden');
            actionSaveContainer.innerHTML = `
                <button id="btn-simpan-db" onclick="simpanPoolDatabase()" class="w-full sm:w-auto bg-blue-600 hover:bg-blue-700 text-white text-sm font-extrabold py-3 px-8 rounded-xl shadow-lg shadow-blue-900/30 uppercase tracking-wider transition-all flex items-center justify-center gap-2">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-3m-1 4l-3 3m0 0l-3-3m3 3V4" /></svg>
                    Simpan Hasil Pool A & B ke Database
                </button>
            `;
        }

        function tampilkanTombolSimpanDuaKali() {
            const actionSaveContainer = document.getElementById('action-save');
            actionSaveContainer.classList.remove('hidden');
            actionSaveContainer.innerHTML = `
                <button id="btn-simpan-db" onclick="simpanDuaKaliDatabase()" class="w-full sm:w-auto bg-blue-600 hover:bg-blue-700 text-white text-sm font-extrabold py-3 px-8 rounded-xl shadow-lg shadow-blue-900/30 uppercase tracking-wider transition-all flex items-center justify-center gap-2">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-3m-1 4l-3 3m0 0l-3-3m3 3V4" /></svg>
                    Simpan Kedua Game (Akumulasi) ke Database
                </button>
            `;
        }

        function renderBaganOtomatis(dataPeserta, gunakanUrutanTersimpan = false) {
            const sistem = document.getElementById('sistem-pertandingan').value;
            const canvas = document.getElementById('drawing-canvas');

            if (sistem === 'double_elim') {
                renderDoubleElimination(dataPeserta, canvas);
            } else if (sistem === 'gugur' || isRandori) {
                renderSingleElimination(dataPeserta, canvas);
            } else {
                if (sistem === 'dua_kali') {
                    if (!savedGame1) savedGame1 = [...dataPeserta];
                    if (!savedGame2) savedGame2 = [...dataPeserta];
                    renderSistemEmbuDuaKali(canvas, savedGame1, savedGame2);
                    tampilkanTombolSimpanDuaKali();
                } else if (sistem === 'pool') {
                    if (!savedPoolA || !savedPoolB) {
                        const mid = Math.ceil(dataPeserta.length / 2);
                        savedPoolA = dataPeserta.slice(0, mid);
                        savedPoolB = dataPeserta.slice(mid);
                    }
                    renderSistemEmbuPool(canvas, savedPoolA, savedPoolB);
                    tampilkanTombolSimpanPool();
                } else {
                    renderSistemEmbu(dataPeserta, canvas, sistem, gunakanUrutanTersimpan);
                }
            }
            broadcastCurrentState();
        }

        function renderSistemEmbuDuaKali(canvas, dataGame1, dataGame2) {
            let html = `<div class="w-full animate-fade-in">
                        <h3 class="text-white font-extrabold mb-4 border-b border-bordergray pb-2 uppercase tracking-widest text-xs">Pengundian Sistem 2 Kali Main (Akumulasi Mandiri)</h3>
                        <div class="grid grid-cols-1 xl:grid-cols-2 gap-6">
                            <div id="wrapper-game-1">${buatTabelPool('PENAMPILAN 1 (GAME 1) - TERKUNCI', dataGame1)}</div>
                            <div id="wrapper-game-2">${buatTabelPool('PENAMPILAN 2 (GAME 2) - TERKUNCI', dataGame2)}</div>
                        </div>
                    </div>`;
            canvas.innerHTML = html;
        }

        function renderSistemEmbuPool(canvas, poolA, poolB) {
            let html = `<div class="w-full animate-fade-in">
                        <h3 class="text-white font-extrabold mb-4 border-b border-bordergray pb-2 uppercase tracking-widest text-xs">Pengundian Sistem Pool (Penyisihan 2 Pool)</h3>
                        <div class="grid grid-cols-1 xl:grid-cols-2 gap-6">
                            <div id="wrapper-pool-a">${buatTabelPool('POOL A (PENYISIHAN) - TERKUNCI', poolA)}</div>
                            <div id="wrapper-pool-b">${buatTabelPool('POOL B (PENYISIHAN) - TERKUNCI', poolB)}</div>
                        </div>
                    </div>`;
            canvas.innerHTML = html;
        }

        function updateListUI(dataPeserta, shouldBroadcast = true) {
            const listPesertaUI = document.getElementById('daftar-peserta-awal');
            let listHtml = '';
            dataPeserta.forEach((p, index) => {
                let infoTampil = '';
                const sistemAktifList = document.getElementById('sistem-pertandingan')?.value || '';
                const doubleMapByIndex = [
                    { game: 1, corner: 'MERAH' },
                    { game: 4, corner: 'MERAH' },
                    { game: 3, corner: 'MERAH' },
                    { game: 2, corner: 'MERAH' },
                    { game: 2, corner: 'PUTIH' },
                    { game: 3, corner: 'PUTIH' },
                    { game: 4, corner: 'PUTIH' },
                    { game: 1, corner: 'PUTIH' }
                ];
                const posisiBagan = (sistemAktifList === 'double_elim' && doubleMapByIndex[index]) ? doubleMapByIndex[index] : null;
                if (isBerpasangan) {
                    infoTampil = `
                        <div class="text-white font-semibold text-xs">${escapeHtmlDetail(p.nama || '-')}</div>
                        <div class="text-white font-semibold text-xs">&amp; ${escapeHtmlDetail(p.nama_atlet_2 || '-')}</div>
                        <div class="text-[10px] text-kempo_red uppercase font-bold tracking-wider mt-1">${escapeHtmlDetail(p.dojo || '-')}</div>
                    `;
                } else if (isBeregu) {
                    infoTampil = `
                        <details class="group cursor-pointer">
                            <summary class="text-white font-bold text-xs hover:text-kempo_red transition-colors list-none flex justify-between items-center">
                                <span>Kontingen: ${escapeHtmlDetail(p.nama)}</span>
                                <span class="text-[10px] bg-sidebarbg px-2 py-0.5 rounded border border-bordergray text-gray-400 group-open:bg-kempo_red group-open:text-white">Detail ▼</span>
                            </summary>
                            <div class="mt-2 p-2 bg-sidebarbg rounded border border-bordergray text-[11px] text-gray-300 space-y-1">
                                <span class="font-bold text-[10px] text-gray-400 uppercase tracking-widest block border-b border-bordergray pb-1 mb-1">Anggota Regu:</span>
                                ${formatAnggotaReguListHtml(p.anggota_regu)}
                            </div>
                        </details>
                    `;
                } else {
                    infoTampil = `
                        <div class="text-white font-semibold text-xs">${escapeHtmlDetail(p.nama)}</div>
                        <div class="text-[10px] text-kempo_red uppercase font-bold tracking-wider mt-1">${escapeHtmlDetail(p.dojo)}</div>
                    `;
                }

                listHtml += `
                    <li class="flex items-start gap-2 border-b border-bordergray pb-3 last:border-0 last:pb-0 animate-fade-in" style="animation-delay: ${index * 0.1}s">
                        <span class="font-black text-kempo_red w-5 pt-0.5">${index + 1}.</span>
                        <div class="flex-1">
                            ${posisiBagan ? `<div class="mb-1 flex flex-wrap items-center gap-1.5"><span class="text-[9px] font-black text-amber-400">NO. UNDIAN ${index + 1}</span><span class="text-[9px] font-black ${posisiBagan.corner === 'MERAH' ? 'text-red-400' : 'text-blue-400'}">→ G-${posisiBagan.game} ${posisiBagan.corner}</span></div>` : ''}
                            ${infoTampil}
                        </div>
                    </li>`;
            });
            listPesertaUI.innerHTML = listHtml;
            if (shouldBroadcast) broadcastCurrentState();
        }

        async function markDrawingProtocolSaved() {
            try {
                await fetch('drawing_bagan.php?action=mark_drawing_protocol_saved', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    credentials: 'same-origin',
                    cache: 'no-store',
                    body: JSON.stringify({ kelas_id: kelasIdTerpilih })
                });
            } catch (e) {
                // Tidak menggagalkan penyimpanan utama. Status master_kelas tetap sumber final.
            }
        }

        async function simpanKeDatabase(sistemType, otomatis = false) {
            const btnSimpan = document.getElementById('btn-simpan-db');
            if(!btnSimpan) return false;
            const teksAwal = btnSimpan.innerHTML;
            
            btnSimpan.disabled = true;
            btnSimpan.classList.add('opacity-75', 'cursor-not-allowed');
            btnSimpan.innerHTML = `<svg class="animate-spin h-5 w-5 text-white mr-2" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg> Menyimpan...`;

            try {
                const response = await fetch('proses_simpan_drawing.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        kelas_id: kelasIdTerpilih,
                        sistem: sistemType,
                        peserta: payloadDrawingSaatIni
                    })
                });

                const result = await response.json();
                if (result.status === 'success') {
                    await markDrawingProtocolSaved();
                    tampilkanToast('BERHASIL DISIMPAN', result.message, 'success');
                    window.scrollTo({ top: 0, behavior: 'smooth' });
                    setTimeout(() => { location.reload(); }, 1500);
                    return true;
                } else {
                    tampilkanToast('GAGAL', result.message, 'error');
                    btnSimpan.disabled = false;
                    btnSimpan.classList.remove('opacity-75', 'cursor-not-allowed');
                    btnSimpan.innerHTML = teksAwal;
                }
            } catch (error) {
                console.error("Fetch Error:", error);
                tampilkanToast('KESALAHAN JARINGAN', 'Gagal terhubung ke server.', 'error');
                btnSimpan.disabled = false;
                btnSimpan.classList.remove('opacity-75', 'cursor-not-allowed');
                btnSimpan.innerHTML = teksAwal;
                return false;
            }
            return false;
        }

        async function simpanPoolDatabase(otomatis = false) {
            const btnSimpan = document.getElementById('btn-simpan-db');
            if(!btnSimpan) return false;
            const teksAwal = btnSimpan.innerHTML;
            
            btnSimpan.disabled = true;
            btnSimpan.classList.add('opacity-75', 'cursor-not-allowed');
            btnSimpan.innerHTML = `<svg class="animate-spin h-5 w-5 text-white mr-2" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg> Menyimpan Pool...`;

            try {
                const response = await fetch('proses_simpan_drawing.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        kelas_id: kelasIdTerpilih,
                        sistem: 'pool',
                        poolA: savedPoolA.map((p, idx) => ({ id: p.id, nomor_undian: idx + 1 })),
                        poolB: savedPoolB.map((p, idx) => ({ id: p.id, nomor_undian: idx + 1 }))
                    })
                });

                const result = await response.json();
                if (result.status === 'success') {
                    await markDrawingProtocolSaved();
                    tampilkanToast('BERHASIL DISIMPAN', 'Data Pool A dan Pool B berhasil diamankan.', 'success');
                    window.scrollTo({ top: 0, behavior: 'smooth' });
                    setTimeout(() => { location.reload(); }, 1500);
                    return true;
                } else {
                    tampilkanToast('GAGAL', result.message, 'error');
                    btnSimpan.disabled = false;
                    btnSimpan.classList.remove('opacity-75', 'cursor-not-allowed');
                    btnSimpan.innerHTML = teksAwal;
                }
            } catch (error) {
                console.error("Fetch Error:", error);
                tampilkanToast('KESALAHAN JARINGAN', 'Gagal terhubung ke server.', 'error');
                btnSimpan.disabled = false;
                btnSimpan.classList.remove('opacity-75', 'cursor-not-allowed');
                btnSimpan.innerHTML = teksAwal;
                return false;
            }
            return false;
        }

        async function simpanDuaKaliDatabase(otomatis = false) {
            const btnSimpan = document.getElementById('btn-simpan-db');
            if(!btnSimpan) return false;
            const teksAwal = btnSimpan.innerHTML;
            
            btnSimpan.disabled = true;
            btnSimpan.classList.add('opacity-75', 'cursor-not-allowed');
            btnSimpan.innerHTML = `<svg class="animate-spin h-5 w-5 text-white mr-2" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg> Menyimpan Akumulasi...`;

            try {
                const response = await fetch('proses_simpan_drawing.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        kelas_id: kelasIdTerpilih,
                        sistem: 'dua_kali',
                        game1: savedGame1.map((p, idx) => ({ id: p.id, nomor_undian: idx + 1 })),
                        game2: savedGame2.map((p, idx) => ({ id: p.id, nomor_undian: idx + 1 }))
                    })
                });

                const result = await response.json();
                if (result.status === 'success') {
                    await markDrawingProtocolSaved();
                    tampilkanToast('BERHASIL DISIMPAN', 'Data Penampilan 1 dan 2 berhasil diamankan.', 'success');
                    window.scrollTo({ top: 0, behavior: 'smooth' });
                    setTimeout(() => { location.reload(); }, 1500);
                    return true;
                } else {
                    tampilkanToast('GAGAL', result.message, 'error');
                    btnSimpan.disabled = false;
                    btnSimpan.classList.remove('opacity-75', 'cursor-not-allowed');
                    btnSimpan.innerHTML = teksAwal;
                }
            } catch (error) {
                console.error("Fetch Error:", error);
                tampilkanToast('KESALAHAN JARINGAN', 'Gagal terhubung ke server.', 'error');
                btnSimpan.disabled = false;
                btnSimpan.classList.remove('opacity-75', 'cursor-not-allowed');
                btnSimpan.innerHTML = teksAwal;
                return false;
            }
            return false;
        }

        function tampilkanToast(judul, pesan, tipe) {
            const container = document.getElementById('toast-container');
            const toast = document.createElement('div');
            
            const isSuccess = (tipe === 'success');
            const iconBg = isSuccess ? 'bg-green-900/40 text-green-400' : 'bg-red-900/40 text-red-400';
            const borderClass = isSuccess ? 'border-green-600/50' : 'border-red-600/50';
            
            const iconSvg = isSuccess 
                ? `<svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>`
                : `<svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>`;

            toast.className = `toast-enter flex items-center w-full max-w-sm p-4 text-gray-300 bg-cardbg border ${borderClass} rounded-xl shadow-2xl pointer-events-auto mb-3`;
            toast.innerHTML = `
                <div class="flex-shrink-0 ${iconBg} p-2 rounded-lg">${iconSvg}</div>
                <div class="ml-4 text-sm font-normal">
                    <span class="mb-1 text-sm font-black text-white block uppercase tracking-wider">${judul}</span>
                    <div class="text-gray-400">${pesan}</div>
                </div>
            `;
            
            container.appendChild(toast);
            setTimeout(() => {
                toast.classList.replace('toast-enter', 'toast-exit');
                setTimeout(() => toast.remove(), 400); 
            }, 4000);
        }

        function escapeHtmlDetail(value) {
            return String(value ?? '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;');
        }

        function formatAnggotaReguListHtml(anggotaRaw) {
            const items = String(anggotaRaw ?? '-')
                .split(/\s*(?:,|;|\r?\n)\s*/)
                .map(item => item.trim())
                .filter(Boolean);

            if (!items.length || (items.length === 1 && items[0] === '-')) {
                return '<p class="text-gray-400 italic">-</p>';
            }

            return `<ol class="space-y-2 list-decimal pl-5">${items.map(item => `
                <li class="pl-1 leading-relaxed text-gray-200 break-words">${escapeHtmlDetail(item)}</li>
            `).join('')}</ol>`;
        }

        function bukaDetailBagan(button) {
            const modal = document.getElementById('participant-detail-modal');
            if (!modal || !button) return;

            const kontingen = button.dataset.kontingen || '-';
            const anggota = button.dataset.anggota || '-';

            document.getElementById('detail-bagan-kontingen').textContent = kontingen;
            document.getElementById('detail-bagan-anggota').innerHTML = formatAnggotaReguListHtml(anggota);

            modal.classList.remove('hidden');
            modal.classList.add('flex');
        }

        function tutupDetailBagan() {
            const modal = document.getElementById('participant-detail-modal');
            if (!modal) return;
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }

        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') tutupDetailBagan();
        });

        function renderSingleElimination(peserta, canvas) {
    const jumlahPeserta = peserta.length;
    const baganSize = Math.pow(2, Math.ceil(Math.log2(Math.max(2, jumlahPeserta)))); 
    const jumlahMatch = baganSize / 2;
    
    let matches = Array.from({length: jumlahMatch}, () => ({p1: null, p2: null}));
    let pIndex = 0;
    for (let i = 0; i < jumlahMatch && pIndex < peserta.length; i++) {
        matches[i].p1 = peserta[pIndex++];
    }
    for (let i = 0; i < jumlahMatch && pIndex < peserta.length; i++) {
        matches[i].p2 = peserta[pIndex++];
    }
    for (let i = 0; i < jumlahMatch; i++) {
        if (!matches[i].p1 && matches[i].p2) {
            matches[i].p1 = { nama: 'BYE', bye: true, dojo: '' };
        } else if (matches[i].p1 && !matches[i].p2) {
            matches[i].p2 = { nama: 'BYE', bye: true, dojo: '' };
        }
    }

    const namaPeserta = (p) => {
        if (!p) return 'BYE';
        if (typeof isBerpasangan !== 'undefined' && isBerpasangan) return `${escapeHtmlDetail(p.nama || '-')} &amp; ${escapeHtmlDetail(p.nama_atlet_2 || '-')}`;
        if (typeof isBeregu !== 'undefined' && isBeregu) return escapeHtmlDetail(p.nama);
        return escapeHtmlDetail(p.nama);
    };
    const dojoPeserta = (p) => p ? escapeHtmlDetail(p.dojo || '') : '';
    const aksiPeserta = (p) => {
        if (!p || p.bye) return `<span class="dojo-label">-</span>`;
        if (typeof isBeregu !== 'undefined' && isBeregu) {
            return `<button type="button" class="participant-detail-btn" title="Lihat detail ${escapeHtmlDetail(p.nama || '-') }" data-kontingen="${escapeHtmlDetail(p.nama || '-')}" data-anggota="${escapeHtmlDetail(p.anggota_regu || '-')}" onclick="event.stopPropagation(); bukaDetailBagan(this)">Detail</button>`;
        }
        return `<span class="dojo-label">${dojoPeserta(p) || '-'}</span>`;
    };

    const matchCard = (id, p1, p2, type, stage, label1, label2, hasRight = false, hasLeft = false, vertHeight = 0) => {
        let name1 = label1;
        let name2 = label2;
        let isAutoWin1 = false;
        let isAutoWin2 = false;

        if (p1 && !p1.bye && p2 && p2.bye) {
            isAutoWin1 = true;
        } else if (p1 && p1.bye && p2 && !p2.bye) {
            isAutoWin2 = true;
        }

        if (!label1) name1 = p1 ? namaPeserta(p1) : 'BYE';
        if (!label2) name2 = p2 ? namaPeserta(p2) : 'BYE';
        
        const bye1 = !!(p1 && p1.bye);
        const bye2 = !!(p2 && p2.bye);
        
        let score1 = isAutoWin1 ? 'W' : '';
        let score2 = isAutoWin2 ? 'W' : '';
        
        if (typeof dbScores !== 'undefined' && Array.isArray(dbScores)) {
            const matchData = dbScores.find(s => s.match_id === `G-${id}`);
            if (matchData) {
                if (!isAutoWin1) {
                    score1 = (matchData.skor_merah !== null && matchData.skor_merah !== '') ? matchData.skor_merah : score1;
                }
                if (!isAutoWin2) {
                    score2 = (matchData.skor_putih !== null && matchData.skor_putih !== '') ? matchData.skor_putih : score2;
                }
            }
        }

        let linesHtml = '';
        if (hasLeft) linesHtml += `<div class="line-left"></div>`;
        if (hasRight) linesHtml += `<div class="line-right"></div>`;
        if (vertHeight > 0) linesHtml += `<div class="line-vertical" style="height: ${vertHeight}px;"></div>`;

        return `
        <div class="match-slot">
            ${linesHtml}
            <div class="matchup ${type}-box" data-match="${id}">
                <div class="matchup-header">
                    <span class="match-number">G-${id}</span>
                    <span class="match-stage">${stage}</span>
                </div>
                <div class="participant ${bye1 ? 'bye' : ''} ${!p1 && !label1 ? 'pending' : ''}">
                    <span class="seed-name" title="${name1}">${name1}</span>
                    <div class="flex items-center gap-1.5">
                        <input type="text" class="score-box pointer-events-none ${isAutoWin1 ? 'text-green-400 bg-green-900/40 border-green-700 font-bold' : ''}" value="${score1}" placeholder="-" readonly tabindex="-1" />
                        ${label1 ? '<span class="dojo-label">-</span>' : aksiPeserta(p1)}
                    </div>
                </div>
                <div class="participant ${bye2 ? 'bye' : ''} ${!p2 && !label2 ? 'pending' : ''}">
                    <span class="seed-name" title="${name2}">${name2}</span>
                    <div class="flex items-center gap-1.5">
                        <input type="text" class="score-box pointer-events-none ${isAutoWin2 ? 'text-green-400 bg-green-900/40 border-green-700 font-bold' : ''}" value="${score2}" placeholder="-" readonly tabindex="-1" />
                        ${label2 ? '<span class="dojo-label">-</span>' : aksiPeserta(p2)}
                    </div>
                </div>
            </div>
        </div>`;
    };

    let matchCounter = 1;
    let round1Ids = [];
    let r1Html = '';
    let autoWinnersR1 = []; 
    // ⭐ PERBAIKAN 1: Array penampung jadwal disiapkan
    let activeMatchups = []; 

    for (let i = 0; i < jumlahMatch; i++) {
        const id = matchCounter++;
        round1Ids.push(id);
        const hasRight = (jumlahMatch > 1);
        const hasLeft = false;
        const vertH = (jumlahMatch > 1 && i % 2 === 0) ? 138 : 0;
        
        r1Html += `<div class="bracket-group">${matchCard(id, matches[i].p1, matches[i].p2, 'wb', 'R1', '', '', hasRight, hasLeft, vertH)}</div>`;
        
        if (matches[i].p1 && !matches[i].p1.bye && matches[i].p2 && matches[i].p2.bye) {
            autoWinnersR1[id] = matches[i].p1; 
        } else if (matches[i].p1 && matches[i].p1.bye && matches[i].p2 && !matches[i].p2.bye) {
            autoWinnersR1[id] = matches[i].p2; 
        }

        // ⭐ PERBAIKAN 2: Push ke jadwal untuk penyisihan Ronde 1
        let n1 = matches[i].p1 ? namaPeserta(matches[i].p1) : 'BYE';
        let n2 = matches[i].p2 ? namaPeserta(matches[i].p2) : 'BYE';
        activeMatchups.push({ match_id: `G-${id}`, atlet_merah: n1, atlet_putih: n2 });
    }

    let headingsHtml = '<span>ROUND 1</span>';
    let htmlRounds = `<div class="round round-se-r1">${r1Html}</div>`;

    let sisaMatch = jumlahMatch / 2;
    let prevIds = round1Ids;
    let roundIndex = 2;

    while (sisaMatch >= 1) {
        let currIds = [];
        let roundHtml = '';
        let stageName = (sisaMatch === 1) ? 'FINAL' : ((sisaMatch === 2) ? 'SEMIFINAL' : `ROUND ${roundIndex}`);
        let roundClass = (sisaMatch === 1) ? 'round-se-f' : ((sisaMatch === 2) ? 'round-se-sf' : 'round-se-qf');
        let vertH = (sisaMatch === 2) ? 138 : ((sisaMatch === 4) ? 276 : 552);

        for (let i = 0; i < sisaMatch; i++) {
            const id = matchCounter++;
            currIds.push(id);
            const feedA = prevIds[i * 2] || 1;
            const feedB = prevIds[i * 2 + 1] || 2;
            const hasRight = (sisaMatch > 1);
            const hasLeft = true;
            const vertHeight = (sisaMatch > 1 && i % 2 === 0) ? vertH : 0;
            
            let labelFeedA = `Pemenang G-${feedA}`;
            let labelFeedB = `Pemenang G-${feedB}`;
            
            if (roundIndex === 2 && autoWinnersR1[feedA]) {
                labelFeedA = namaPeserta(autoWinnersR1[feedA]);
            }
            if (roundIndex === 2 && autoWinnersR1[feedB]) {
                labelFeedB = namaPeserta(autoWinnersR1[feedB]);
            }

            roundHtml += `<div class="bracket-group">${matchCard(id, null, null, 'wb', stageName, labelFeedA, labelFeedB, hasRight, hasLeft, vertHeight)}</div>`;
            
            // ⭐ PERBAIKAN 3: Push ke jadwal untuk ronde selanjutnya (termasuk G9, G10, dst)
            activeMatchups.push({ match_id: `G-${id}`, atlet_merah: labelFeedA, atlet_putih: labelFeedB });
        }

        headingsHtml += `<span>${stageName}</span>`;
        htmlRounds += `<div class="round ${roundClass}">${roundHtml}</div>`;
        prevIds = currIds;
        sisaMatch = sisaMatch / 2;
        roundIndex++;
    }

    let fullHtml = `<div class="w-full animate-fade-in bracket-page">
        <div class="flex items-center gap-3 mb-3">
            <span class="w-2.5 h-2.5 rounded-full bg-blue-500 shadow-[0_0_10px_#3b82f6]"></span>
            <h3 class="text-white font-black uppercase tracking-wider text-xs">BAGAN SISTEM GUGUR TUNGGAL (${baganSize} TEAM STANDARD)</h3>
        </div>
        <div class="bracket-container classic-bracket-container se-bracket">
            <div class="bracket-headings">${headingsHtml}</div>
            <div class="bracket classic-bracket">${htmlRounds}</div>
        </div>
    </div>`;
    canvas.innerHTML = fullHtml;

    // Sinkronisasi rundown memakai mapping G-x yang sama dengan bagan yang sedang tampil.
    try {
        if (typeof sudahDiundiDb !== 'undefined' && sudahDiundiDb && typeof kelasIdTerpilih !== 'undefined') {
            syncRundownFromBagan(activeMatchups);
        }
    } catch (err) {}

    if (typeof broadcastCurrentState === 'function') broadcastCurrentState();
}
// FUNGSI EVALUASI DINAMIS (SUPPORT BYE BERPASANGAN/BEREGU)
            const getOutcome = (id, n1, n2) => {
                let w = null, l = null;
                if (!n1 || !n2 || n1.includes('Pemenang') || n2.includes('Pemenang') || n1.includes('Kalah') || n2.includes('Kalah')) return { w, l };
                
                // Deteksi BYE tunggal maupun "BYE & -"
                const isN1Bye = n1 === 'BYE' || n1.includes('BYE &');
                const isN2Bye = n2 === 'BYE' || n2.includes('BYE &');

                if (!isN1Bye && isN2Bye) { w = n1; l = n2; }
                else if (isN1Bye && !isN2Bye) { w = n2; l = n1; }
                else if (typeof dbScores !== 'undefined' && Array.isArray(dbScores)) {
                    const data = dbScores.find(s => s.match_id === `G-${id}`);
                    if (data && data.skor_merah !== null && data.skor_putih !== null && data.skor_merah !== '' && data.skor_putih !== '') {
                        const sM = parseFloat(data.skor_merah);
                        const sP = parseFloat(data.skor_putih);
                        
                        if (sM > sP) { w = n1; l = n2; }
                        else if (sP > sM) { w = n2; l = n1; }
                    }
                }
                return { w, l };
            };
        function renderDoubleElimination(peserta, canvas) {
            let activeScores = [];
            if (typeof dbScores !== 'undefined' && Array.isArray(dbScores)) {
                activeScores = dbScores;
            }

            let p = [...peserta];
            while(p.length < 8) {
                p.push({ nama: 'BYE', bye: true, dojo: '' });
            }

            const namaPeserta = (item) => {
                if (!item) return 'BYE';
                if (typeof isBerpasangan !== 'undefined' && isBerpasangan) return `${escapeHtmlDetail(item.nama || '-')} &amp; ${escapeHtmlDetail(item.nama_atlet_2 || '-')}`;
                if (typeof isBeregu !== 'undefined' && isBeregu) return escapeHtmlDetail(item.nama);
                return escapeHtmlDetail(item.nama);
            };
            
            const dojoPeserta = (item) => item ? escapeHtmlDetail(item.dojo || '') : '';
            
            const aksiPeserta = (item) => {
                if (!item || item.bye) return `<span class="dojo-label">-</span>`;
                if (typeof isBeregu !== 'undefined' && isBeregu) {
                    return `<button type="button" class="participant-detail-btn" title="Detail" data-kontingen="${escapeHtmlDetail(item.nama || '-')}" data-anggota="${escapeHtmlDetail(item.anggota_regu || '-')}" onclick="event.stopPropagation(); bukaDetailBagan(this)">Detail</button>`;
                }
                return `<span class="dojo-label">${dojoPeserta(item) || '-'}</span>`;
            };

            // PENCARI SKOR EMBU OTOMATIS BERBASIS JS (MENGHINDARI KESULITAN PHP)
            const getEmbuScoreByName = (name) => {
                if (!name || name.includes('Pemenang') || name.includes('Kalah') || name.includes('BYE')) return '';
                let cleanName = name.replace(/&amp;/g, '&').trim();
                
                // Cari peserta berdasarkan kecocokan nama di daftar peserta
                let found = p.find(item => {
                    if (!item || item.bye) return false;
                    let fullName = namaPeserta(item).replace(/&amp;/g, '&').trim();
                    return fullName.toLowerCase() === cleanName.toLowerCase() || cleanName.toLowerCase().includes(fullName.toLowerCase()) || fullName.toLowerCase().includes(cleanName.toLowerCase());
                });

                if (found && typeof dbEmbuScores !== 'undefined' && Array.isArray(dbEmbuScores)) {
                    let scoreRec = dbEmbuScores.find(s => s.peserta_id == found.id);
                    if (scoreRec && scoreRec.total_nilai) {
                        return parseFloat(scoreRec.total_nilai);
                    }
                }
                return '';
            };

            const getOutcome = (id, n1, n2) => {
                let w = null, l = null;
                if (!n1 || !n2 || n1.includes('Pemenang') || n2.includes('Pemenang') || n1.includes('Kalah') || n2.includes('Kalah')) return { w, l };
                
                const isN1Bye = n1 === 'BYE' || n1.includes('BYE &');
                const isN2Bye = n2 === 'BYE' || n2.includes('BYE &');

                if (!isN1Bye && isN2Bye) { w = n1; l = n2; }
                else if (isN1Bye && !isN2Bye) { w = n2; l = n1; }
                else {
                    // EMBU AUTHORITATIVE OUTCOME:
                    // jangan tentukan pemenang hanya dari besar-kecil total. Pada tie-break
                    // total dapat sama, sedangkan hasil_embu.pemenang sudah sah Merah/Putih.
                    const official = (typeof dbEmbuOutcomes !== 'undefined' && Array.isArray(dbEmbuOutcomes))
                        ? dbEmbuOutcomes.find(r => String(r.match_id || '').toUpperCase() === `G-${id}`)
                        : null;
                    const officialWinner = official ? String(official.pemenang || '').toLowerCase() : '';

                    if (officialWinner === 'merah') {
                        w = n1; l = n2;
                    } else if (officialWinner === 'putih') {
                        w = n2; l = n1;
                    } else {
                        // Fallback lama tetap dipertahankan untuk Randori / data Embu lama
                        // yang belum mempunyai keputusan pemenang tersimpan.
                        const data = activeScores.find(s => s.match_id === `G-${id}`);
                        let sM = data && data.skor_merah !== null && data.skor_merah !== '' ? parseFloat(data.skor_merah) : getEmbuScoreByName(n1);
                        let sP = data && data.skor_putih !== null && data.skor_putih !== '' ? parseFloat(data.skor_putih) : getEmbuScoreByName(n2);
                        
                        if (sM !== '' && sP !== '' && !isNaN(sM) && !isNaN(sP)) {
                            if (sM > sP) { w = n1; l = n2; }
                            else if (sP > sM) { w = n2; l = n1; }
                        }
                    }
                }
                return { w, l };
            };

            const matchCard = (id, p1, p2, type, stage, seedNo1, seedNo2, label1, label2, hasRight = false, hasLeft = false, vertHeight = 0) => {
                let name1 = label1 || (p1 ? namaPeserta(p1) : 'BYE');
                let name2 = label2 || (p2 ? namaPeserta(p2) : 'BYE');
                
                const isN1Bye = name1 === 'BYE' || name1.includes('BYE &');
                const isN2Bye = name2 === 'BYE' || name2.includes('BYE &');
                
                let isAutoWin1 = (!isN1Bye && !name1.includes('Pemenang') && !name1.includes('Kalah') && isN2Bye);
                let isAutoWin2 = (isN1Bye && !isN2Bye && !name2.includes('Pemenang') && !name2.includes('Kalah'));
                
                let score1 = isAutoWin1 ? 'W' : '';
                let score2 = isAutoWin2 ? 'W' : '';
                
                const matchData = activeScores.find(s => s.match_id === `G-${id}`);
                
                if (!isAutoWin1) {
                    if (matchData && matchData.skor_merah) {
                        score1 = matchData.skor_merah;
                    } else {
                        let s = getEmbuScoreByName(name1);
                        if (s !== '' && !isNaN(s)) score1 = Number(s).toFixed(2);
                    }
                }

                if (!isAutoWin2) {
                    if (matchData && matchData.skor_putih) {
                        score2 = matchData.skor_putih;
                    } else {
                        let s = getEmbuScoreByName(name2);
                        if (s !== '' && !isNaN(s)) score2 = Number(s).toFixed(2);
                    }
                }

                let linesHtml = '';
                if (hasLeft) linesHtml += `<div class="line-left"></div>`;
                if (hasRight) linesHtml += `<div class="line-right"></div>`;
                if (vertHeight > 0) linesHtml += `<div class="line-vertical" style="height: ${vertHeight}px;"></div>`;

                return `
                <div class="match-slot">
                    ${linesHtml}
                    <div class="matchup ${type}-box" data-match="${id}">
                        <div class="matchup-header">
                            <span class="match-number">G-${id}</span>
                            <span class="match-stage">${stage}</span>
                        </div>
                        <div class="participant ${(isN1Bye) ? 'bye' : ''} ${(!p1 && !label1) || name1.includes('Pemenang') || name1.includes('Kalah') ? 'pending' : ''}">
                            <div class="min-w-0 flex-1 flex items-center gap-2">
                                <span class="seed-name" title="${name1}">${name1}</span>
                                ${seedNo1 ? `<span class="shrink-0 rounded border border-amber-500/40 bg-amber-950/30 px-1.5 py-0.5 text-[8px] font-black text-amber-300">UND. #${seedNo1}</span>` : ''}
                            </div>
                            <div class="flex items-center gap-1.5">
                                <input type="text" class="score-box pointer-events-none ${isAutoWin1 ? 'text-green-400 bg-green-900/40 border-green-700 font-bold' : ''}" value="${score1}" placeholder="-" readonly tabindex="-1" />
                                ${label1 ? '<span class="dojo-label">-</span>' : aksiPeserta(p1)}
                            </div>
                        </div>
                        <div class="participant ${(isN2Bye) ? 'bye' : ''} ${(!p2 && !label2) || name2.includes('Pemenang') || name2.includes('Kalah') ? 'pending' : ''}">
                            <div class="min-w-0 flex-1 flex items-center gap-2">
                                <span class="seed-name" title="${name2}">${name2}</span>
                                ${seedNo2 ? `<span class="shrink-0 rounded border border-amber-500/40 bg-amber-950/30 px-1.5 py-0.5 text-[8px] font-black text-amber-300">UND. #${seedNo2}</span>` : ''}
                            </div>
                            <div class="flex items-center gap-1.5">
                                <input type="text" class="score-box pointer-events-none ${isAutoWin2 ? 'text-green-400 bg-green-900/40 border-green-700 font-bold' : ''}" value="${score2}" placeholder="-" readonly tabindex="-1" />
                                ${label2 ? '<span class="dojo-label">-</span>' : aksiPeserta(p2)}
                            </div>
                        </div>
                    </div>
                </div>`;
            };

            let s1 = p[0], s8 = p[7], s4 = p[3], s5 = p[4];
            let s3 = p[2], s6 = p[5], s2 = p[1], s7 = p[6];

            let m1 = getOutcome(1, namaPeserta(s1), namaPeserta(s8));
            let m2 = getOutcome(2, namaPeserta(s4), namaPeserta(s5));
            let m3 = getOutcome(3, namaPeserta(s3), namaPeserta(s6));
            let m4 = getOutcome(4, namaPeserta(s2), namaPeserta(s7));

            let m7 = getOutcome(7, m1.w, m2.w);
            let m8 = getOutcome(8, m3.w, m4.w);
            // LOSER BRACKET CROSS HANYA SAAT AWAL TURUN:
            // G-5 mempertemukan kalah jalur G-1 dengan kalah jalur G-3.
            // G-6 mempertemukan kalah jalur G-2 dengan kalah jalur G-4.
            // Setelah LB Round 1, jalur kembali lurus agar crossover tidak
            // berulang pada ronde berikutnya.
            let m5 = getOutcome(5, m1.l, m3.l);
            let m6 = getOutcome(6, m2.l, m4.l);
            let m9 = getOutcome(9, m7.l, m5.w);
            let m10 = getOutcome(10, m6.w, m8.l);
            let m11 = getOutcome(11, m7.w, m8.w);
            let m12 = getOutcome(12, m9.w, m10.w);
            let m13 = getOutcome(13, m12.w, m11.l);
            let m14 = getOutcome(14, m11.w, m13.w);

            let html = `
            <div class="w-full animate-fade-in space-y-8 bracket-page">
                <section class="bracket-section">
                    <div class="flex items-center gap-3 mb-3">
                        <span class="w-2.5 h-2.5 rounded-full bg-blue-500 shadow-[0_0_10px_#3b82f6]"></span>
                        <h3 class="text-white font-black uppercase tracking-wider text-xs">WINNER BRACKET</h3>
                    </div>
                    <div class="bracket-container classic-bracket-container">
                        <div class="bracket-headings"><span>ROUND 1</span><span>SEMI FINAL</span><span>FINAL</span></div>
                        <div class="bracket classic-bracket">
                            <div class="round round-r1">
                                <div class="bracket-group">${matchCard(1, s1, s8, 'wb', 'R1', 1, 8, '', '', true, false, 138)}</div>
                                <div class="bracket-group">${matchCard(2, s4, s5, 'wb', 'R1', 4, 5, '', '', true, false, 0)}</div>
                                <div class="bracket-group">${matchCard(3, s3, s6, 'wb', 'R1', 3, 6, '', '', true, false, 138)}</div>
                                <div class="bracket-group">${matchCard(4, s2, s7, 'wb', 'R1', 2, 7, '', '', true, false, 0)}</div>
                            </div>
                            <div class="round round-qf">
                                <div class="bracket-group">${matchCard(7, null, null, 'wb', 'SF', '', '', m1.w || 'Pemenang G-1', m2.w || 'Pemenang G-2', true, true, 276)}</div>
                                <div class="bracket-group">${matchCard(8, null, null, 'wb', 'SF', '', '', m3.w || 'Pemenang G-3', m4.w || 'Pemenang G-4', true, true, 0)}</div>
                            </div>
                            <div class="round round-sf">
                                <div class="bracket-group">${matchCard(11, null, null, 'wb final-box', 'WB FINAL', '', '', m7.w || 'Pemenang G-7', m8.w || 'Pemenang G-8', false, true, 0)}</div>
                            </div>
                        </div>
                    </div>
                </section>

                <section class="bracket-section pt-4">
                    <div class="flex items-center gap-3 mb-3">
                        <span class="w-2.5 h-2.5 rounded-full bg-amber-500 shadow-[0_0_10px_#f59e0b]"></span>
                        <h3 class="text-white font-black uppercase tracking-wider text-xs">LOSER BRACKET</h3>
                    </div>
                    <div class="bracket-container classic-bracket-container losers-container">
                        <div class="bracket-headings"><span>LB ROUND 1</span><span>LB ROUND 2</span><span>LB ROUND 3</span><span>LB FINAL</span></div>
                        <div class="bracket classic-bracket losers-bracket">
                            <div class="round round-r1">
                                <div class="bracket-group">${matchCard(5, null, null, 'lb', 'LB R1', '', '', m1.l || 'Kalah G-1', m3.l || 'Kalah G-3', true, false, 0)}</div>
                                <div class="bracket-group">${matchCard(6, null, null, 'lb', 'LB R1', '', '', m2.l || 'Kalah G-2', m4.l || 'Kalah G-4', true, false, 0)}</div>
                            </div>
                            <div class="round round-r1">
                                <div class="bracket-group">${matchCard(9, null, null, 'lb', 'LB R2', '', '', m7.l || 'Kalah G-7', m5.w || 'Pemenang G-5', true, true, 138)}</div>
                                <div class="bracket-group">${matchCard(10, null, null, 'lb', 'LB R2', '', '', m6.w || 'Pemenang G-6', m8.l || 'Kalah G-8', true, true, 0)}</div>
                            </div>
                            <div class="round round-qf">
                                <div class="bracket-group">${matchCard(12, null, null, 'lb', 'LB R3', '', '', m9.w || 'Pemenang G-9', m10.w || 'Pemenang G-10', true, true, 0)}</div>
                            </div>
                            <div class="round round-qf">
                                <div class="bracket-group">${matchCard(13, null, null, 'lb final-box', 'LB FINAL', '', '', m12.w || 'Pemenang G-12', m11.l || 'Kalah G-11', false, true, 0)}</div>
                            </div>
                        </div>
                    </div>
                </section>

                <section class="bracket-section pt-4 border-t border-bordergray">
                    <div class="flex items-center gap-3 mb-3">
                        <span class="w-2.5 h-2.5 rounded-full bg-emerald-500 shadow-[0_0_10px_#10b981]"></span>
                        <h3 class="text-white font-black uppercase tracking-wider text-xs">GRAND FINAL</h3>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6 max-w-3xl">
                        <div>${matchCard(14, null, null, 'gf', 'FINAL UTAMA', '', '', m11.w || 'Juara Winner (G-11)', m13.w || 'Juara Loser (G-13)', false, false, 0)}</div>
                        <div>${matchCard(15, null, null, 'gf', 'GRAND FINAL (JIKA PERLU)', '', '', m14.w || 'Pemenang G-14', m14.l || 'Kalah G-14', false, false, 0)}</div>
                    </div>
                </section>
            </div>`;

            canvas.innerHTML = html;

            try {
                // Fungsi helper agar nama atlet terekstrak dengan benar menjadi teks murni
                const getNama = (obj, fallback) => {
                    if (!obj) return fallback;
                    if (typeof obj === 'string') return obj;
                    if (obj.nama) return namaPeserta(obj);
                    return fallback;
                };

                const getDojoByName = (name) => {
                    const raw = String(name || '').replace(/&amp;/g, '&').trim();
                    if (!raw || raw === 'BYE' || raw.includes('Pemenang G-') || raw.includes('Kalah G-') || raw.includes('Juara ')) return '';
                    const found = p.find(item => {
                        if (!item || item.bye) return false;
                        const nm = String(namaPeserta(item) || '').replace(/&amp;/g, '&').trim();
                        return nm.toLowerCase() === raw.toLowerCase();
                    });
                    return found ? String(found.dojo || '') : '';
                };

                const makeMatchup = (matchId, merah, putih) => ({
                    match_id: matchId,
                    atlet_merah: merah,
                    kontingen_merah: getDojoByName(merah),
                    atlet_putih: putih,
                    kontingen_putih: getDojoByName(putih)
                });

                let activeMatchups = [
                    makeMatchup('G-1', getNama(s1, 'BYE'), getNama(s8, 'BYE')),
                    makeMatchup('G-2', getNama(s4, 'BYE'), getNama(s5, 'BYE')),
                    makeMatchup('G-3', getNama(s3, 'BYE'), getNama(s6, 'BYE')),
                    makeMatchup('G-4', getNama(s2, 'BYE'), getNama(s7, 'BYE')),
                    makeMatchup('G-5', getNama(m1.l, 'Kalah G-1'), getNama(m3.l, 'Kalah G-3')),
                    makeMatchup('G-6', getNama(m2.l, 'Kalah G-2'), getNama(m4.l, 'Kalah G-4')),
                    makeMatchup('G-7', getNama(m1.w, 'Pemenang G-1'), getNama(m2.w, 'Pemenang G-2')),
                    makeMatchup('G-8', getNama(m3.w, 'Pemenang G-3'), getNama(m4.w, 'Pemenang G-4')),
                    makeMatchup('G-9', getNama(m7.l, 'Kalah G-7'), getNama(m5.w, 'Pemenang G-5')),
                    makeMatchup('G-10', getNama(m6.w, 'Pemenang G-6'), getNama(m8.l, 'Kalah G-8')),
                    makeMatchup('G-11', getNama(m7.w, 'Pemenang G-7'), getNama(m8.w, 'Pemenang G-8')),
                    makeMatchup('G-12', getNama(m9.w, 'Pemenang G-9'), getNama(m10.w, 'Pemenang G-10')),
                    makeMatchup('G-13', getNama(m12.w, 'Pemenang G-12'), getNama(m11.l, 'Kalah G-11')),
                    makeMatchup('G-14', getNama(m11.w, 'Pemenang G-11'), getNama(m13.w, 'Pemenang G-13')),
                    makeMatchup('G-15', getNama(m14.w, 'Pemenang G-14'), getNama(m14.l, 'Kalah G-14'))
                ];

                if (sudahDiundiDb) {
                    syncRundownFromBagan(activeMatchups);
                }
            } catch (err) {}

            broadcastCurrentState();
        }

        function renderSistemEmbu(pesertaAwal, canvas, sistem, gunakanUrutanTersimpan = false) {
            let html = `<div class="w-full animate-fade-in"><h3 class="text-white font-extrabold mb-4 border-b border-bordergray pb-2 uppercase tracking-widest text-xs">Pengundian Urutan Tampil Embu (Final Langsung)</h3>`;
            const finalDraw = gunakanUrutanTersimpan ? [...pesertaAwal] : acakArray(pesertaAwal);
            payloadDrawingSaatIni = finalDraw.map((p, idx) => ({ id: p.id, nomor_undian: idx + 1, babak: 'FINAL_LANGSUNG' }));
            html += buatTabelPool('URUTAN TAMPIL FINAL EMBU', finalDraw);
            html += `</div>`;
            canvas.innerHTML = html;
            if (sudahDiundiDb || Number(drawingAuditCounts.main || 0) >= 3) {
                tampilkanTombolSimpan();
            } else {
                const actionSave = document.getElementById('action-save');
                if (actionSave) actionSave.classList.add('hidden');
            }
            toggleDownloadBtn(true);
            broadcastCurrentState();
        }

        function buatTabelPool(judul, data) {
            let t = `<div class="bg-cardbg border border-bordergray rounded-lg overflow-hidden shadow-xl">
                        <div class="bg-sidebarbg border-b border-bordergray px-4 py-3 font-black text-white text-xs tracking-widest">${judul}</div>
                        <div class="overflow-x-auto">
                        <table class="w-full text-sm text-left">
                            <thead class="text-[10px] text-gray-400 uppercase bg-[#0b121d]">
                                <tr>
                                    <th class="px-4 py-3 w-16 text-center">No Tampil</th>
                                    <th class="px-4 py-3">Nama Kenshi / Regu / Kontingen</th>
                                    <th class="px-4 py-3 w-32 text-center">Total Nilai</th>
                                </tr>
                            </thead>
                            <tbody>`;
            data.forEach((p, i) => {
                let noUndiTampil = p.nomor_undian > 0 ? p.nomor_undian : (i + 1);
                let infoPeserta = isBerpasangan
                    ? `${escapeHtmlDetail(p.nama || '-')} &amp; ${escapeHtmlDetail(p.nama_atlet_2 || '-')}`
                    : escapeHtmlDetail(p.nama);
                let detailRegu = isBeregu
                    ? `<button type="button" class="participant-detail-btn mt-2" data-kontingen="${escapeHtmlDetail(p.nama || '-')}" data-anggota="${escapeHtmlDetail(p.anggota_regu || '-')}" onclick="bukaDetailBagan(this)">Detail</button>`
                    : '';
                
                // Tarik data nilai Embu dari database
                let nilaiTotal = '-';
                if (typeof dbEmbuScores !== 'undefined' && Array.isArray(dbEmbuScores)) {
                    const embuData = dbEmbuScores.find(s => s.peserta_id == p.id);
                    if (embuData && embuData.total_nilai) {
                        nilaiTotal = parseFloat(embuData.total_nilai).toFixed(2);
                    }
                }
                
                t += `<tr class="border-b border-bordergray last:border-0 hover:bg-sidebarbg transition-colors">
                        <td class="px-4 py-3 font-black text-kempo_red text-center text-base">#${noUndiTampil}</td>
                        <td class="px-4 py-3">
                            <div class="text-white font-semibold text-xs">${infoPeserta}</div>
                            ${detailRegu}
                            ${isBeregu ? '' : `<div class="text-[10px] text-gray-400 uppercase font-bold tracking-wider mt-0.5">${escapeHtmlDetail(p.dojo || '-')}</div>`}
                        </td>
                        <td class="px-4 py-3 text-center">
                            <span class="inline-block bg-[#090e18] border border-bordergray text-amber-400 font-mono font-black text-sm px-3 py-1.5 rounded shadow-inner">${nilaiTotal}</span>
                        </td>
                      </tr>`;
            });
            t += `</tbody></table></div></div>`;
            return t;
        }
    </script>
    <div id="toast-container" class="fixed bottom-20 sm:bottom-5 right-5 z-50 flex flex-col gap-3 pointer-events-none"></div>

    <div id="participant-detail-modal" class="hidden fixed inset-0 z-[80] items-center justify-center bg-black/75 p-4" onclick="if (event.target === this) tutupDetailBagan()">
        <div class="w-full max-w-lg rounded-xl border border-bordergray bg-cardbg shadow-2xl overflow-hidden">
            <div class="flex items-center justify-between border-b border-bordergray bg-sidebarbg px-5 py-4">
                <div>
                    <p class="text-[10px] font-black uppercase tracking-[0.18em] text-blue-400">Detail Kontingen</p>
                    <h3 id="detail-bagan-kontingen" class="mt-1 text-base font-extrabold text-white leading-snug">-</h3>
                </div>
                <button type="button" onclick="tutupDetailBagan()" class="rounded-lg border border-bordergray bg-inputbg px-3 py-2 text-xs font-black text-gray-300 hover:text-white hover:border-gray-500">✕</button>
            </div>
            <div class="px-5 py-5">
                <div class="rounded-lg border border-bordergray bg-inputbg p-4">
                    <p class="mb-2 text-[10px] font-black uppercase tracking-[0.16em] text-gray-400">Anggota Regu</p>
                    <div id="detail-bagan-anggota" class="text-sm leading-relaxed text-gray-200">-</div>
                </div>
            </div>
        </div>
    </div>
    
</body>
</html>