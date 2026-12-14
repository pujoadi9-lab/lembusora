<?php
/**
 * proses_festival_tandoku.php
 * MASS KENSHI - Festival Tandoku V79 Safe Guard
 * Backend drawing Festival: audit 1/3, 2/3, 3/3 + lock pool final.
 *
 * Prinsip V79:
 * - Admin only + POST only + CSRF.
 * - Peserta authoritative berdasarkan pemetaan_by_name.kelas_id.
 * - Fallback nama kategori hanya untuk data legacy yang kelas_id-nya kosong/0.
 * - Tidak boleh dimulai bila ada jejak drawing/pertandingan legacy.
 * - Audit SHA-256 diverifikasi ulang sebelum melanjutkan/finalisasi.
 * - Transaction + SELECT ... FOR UPDATE untuk state Festival.
 * - Reset ditolak bila kelas sudah masuk jadwal/rundown/scoring/hasil/medali.
 * - Tidak menulis hasil_drawing, rundown, scoring, medali, atau master_kelas.
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once 'config.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

function ftJson(int $http, array $payload): never {
    http_response_code($http);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    ftJson(401, ['status'=>'error','message'=>'Sesi Superadmin tidak aktif. Silakan login kembali.']);
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    ftJson(405, ['status'=>'error','message'=>'Metode request tidak diizinkan.']);
}

$rawBody = file_get_contents('php://input');
$payload = json_decode((string)$rawBody, true);
if (!is_array($payload)) {
    $payload = $_POST;
}

$csrfSession = (string)($_SESSION['csrf_token'] ?? '');
$csrfInput = (string)($payload['csrf_token'] ?? '');
if ($csrfSession === '' || $csrfInput === '' || !hash_equals($csrfSession, $csrfInput)) {
    ftJson(403, ['status'=>'error','message'=>'Token keamanan CSRF tidak valid atau kedaluwarsa.']);
}

$action = strtolower(trim((string)($payload['action'] ?? '')));
if (!in_array($action, ['draw','finalize','reset'], true)) {
    ftJson(400, ['status'=>'error','message'=>'Aksi Festival tidak dikenali.']);
}

$kelasId = max(0, (int)($payload['kelas_id'] ?? 0));
if ($kelasId <= 0) {
    ftJson(400, ['status'=>'error','message'=>'Kelas Festival tidak valid.']);
}

function ftBackendTableExists(PDO $pdo, string $table): bool {
    static $allowed = [
        'kelas_format_config',
        'festival_drawing_state',
        'festival_drawing_audit',
        'festival_pool_peserta',
        'hasil_drawing',
        'drawing_rule_snapshot',
        'kelas_rule_snapshot',
        'drawing_protocol_state',
        'drawing_audit_log',
        'drawing_audit_log_v2',
        'pertandingan',
        'rundown_detail',
        'jadwal_pertandingan',
        'hasil_embu',
        'penilaian_embu_disahkan',
        'perolehan_medali',
        'klasemen_juara'
    ];
    if (!in_array($table, $allowed, true)) return false;
    $st = $pdo->query("SHOW TABLES LIKE " . $pdo->quote($table));
    return (bool)$st->fetchColumn();
}

function ftBackendColumnExists(PDO $pdo, string $table, string $column): bool {
    static $allowed = [
        'master_kelas' => ['aturan_snapshot_locked','status_drawing'],
        'pemetaan_by_name' => ['kelas_id']
    ];
    if (!isset($allowed[$table]) || !in_array($column, $allowed[$table], true)) return false;
    $st = $pdo->query("SHOW COLUMNS FROM `{$table}` LIKE " . $pdo->quote($column));
    return (bool)$st->fetch(PDO::FETCH_ASSOC);
}

function ftBackendPoolCode(int $index): string {
    $index = max(1, $index);
    $code = '';
    while ($index > 0) {
        $index--;
        $code = chr(65 + ($index % 26)) . $code;
        $index = intdiv($index, 26);
    }
    return $code;
}

function ftBackendSecureShuffle(array $items): array {
    $items = array_values($items);
    for ($i = count($items) - 1; $i > 0; $i--) {
        $j = random_int(0, $i);
        if ($i !== $j) {
            [$items[$i], $items[$j]] = [$items[$j], $items[$i]];
        }
    }
    return $items;
}

function ftBackendLoadClass(PDO $pdo, int $kelasId): array {
    $st = $pdo->prepare("SELECT mk.id, mk.nama_kategori, mk.jenis_lomba, mk.status_drawing,
                                kfc.aktifkan_format_baru, kfc.jenis_pertandingan_detail,
                                kfc.status_kelas, kfc.format_pertandingan,
                                kfc.max_peserta_pool, kfc.jumlah_putaran_drawing,
                                kfc.jumlah_penampilan, kfc.hitung_juara_umum
                         FROM master_kelas mk
                         INNER JOIN kelas_format_config kfc ON kfc.kelas_id = mk.id
                         WHERE mk.id = ? LIMIT 1");
    $st->execute([$kelasId]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!$row) throw new RuntimeException('Kelas atau konfigurasi Festival tidak ditemukan.');

    $valid = (int)$row['aktifkan_format_baru'] === 1
        && strtoupper(trim((string)$row['jenis_lomba'])) === 'EMBU'
        && strtoupper(trim((string)$row['jenis_pertandingan_detail'])) === 'EMBU_TANDOKU'
        && strtoupper(trim((string)$row['status_kelas'])) === 'FESTIVAL'
        && strtoupper(trim((string)$row['format_pertandingan'])) === 'FESTIVAL_POOL';
    if (!$valid) throw new RuntimeException('Kelas belum dikonfigurasi sebagai Festival Embu Tandoku.');

    return $row;
}

/**
 * Sumber utama peserta adalah kelas_id.
 * Fallback nama kategori hanya untuk baris legacy yang kelas_id NULL/0.
 */
function ftBackendLoadParticipants(PDO $pdo, int $kelasId, string $kategori): array {
    $base = "SELECT DISTINCT a.id AS atlet_id, a.nama_lengkap, COALESCE(k.nama_kontingen,'-') AS nama_kontingen
             FROM pemetaan_by_name pbn
             INNER JOIN atlet a ON a.id = pbn.atlet_id
             LEFT JOIN kontingen k ON k.id = a.kontingen_id";

    if (ftBackendColumnExists($pdo, 'pemetaan_by_name', 'kelas_id')) {
        $st = $pdo->prepare($base . " WHERE pbn.kelas_id = ?
                                    ORDER BY COALESCE(k.nama_kontingen,''), a.nama_lengkap, a.id");
        $st->execute([$kelasId]);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);
        if ($rows) return $rows;

        // Legacy fallback: hanya data yang belum pernah dimapping ke kelas tertentu.
        $st = $pdo->prepare($base . " WHERE (pbn.kelas_id IS NULL OR pbn.kelas_id = 0)
                                      AND (pbn.kategori_tanding = :kategori1
                                           OR LOWER(TRIM(pbn.kategori_tanding)) = LOWER(TRIM(:kategori2)))
                                    ORDER BY COALESCE(k.nama_kontingen,''), a.nama_lengkap, a.id");
        $st->execute([':kategori1'=>$kategori, ':kategori2'=>$kategori]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    // Database sangat lama: fallback nama kategori.
    $st = $pdo->prepare($base . " WHERE pbn.kategori_tanding = :kategori1
                                  OR LOWER(TRIM(pbn.kategori_tanding)) = LOWER(TRIM(:kategori2))
                                ORDER BY COALESCE(k.nama_kontingen,''), a.nama_lengkap, a.id");
    $st->execute([':kategori1'=>$kategori, ':kategori2'=>$kategori]);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

function ftBackendCount(PDO $pdo, string $table, string $column, int $kelasId): int {
    static $allowedMap = [
        'hasil_drawing'=>'kelas_id',
        'drawing_rule_snapshot'=>'kelas_id',
        'kelas_rule_snapshot'=>'kelas_id',
        'drawing_protocol_state'=>'kelas_id',
        'drawing_audit_log'=>'kelas_id',
        'drawing_audit_log_v2'=>'kelas_id',
        'pertandingan'=>'kelas_id',
        'rundown_detail'=>'master_kelas_id',
        'jadwal_pertandingan'=>'kelas_id',
        'hasil_embu'=>'kelas_id',
        'penilaian_embu_disahkan'=>'kelas_id',
        'perolehan_medali'=>'kelas_id',
        'klasemen_juara'=>'kelas_id'
    ];
    if (($allowedMap[$table] ?? null) !== $column) return 0;
    if (!ftBackendTableExists($pdo, $table)) return 0;
    $st = $pdo->prepare("SELECT COUNT(*) FROM `{$table}` WHERE `{$column}` = ?");
    $st->execute([$kelasId]);
    return (int)$st->fetchColumn();
}

/**
 * Jejak engine/drawing lama yang membuat Festival tidak boleh dimulai/finalisasi.
 */
function ftBackendLegacyEvidence(PDO $pdo, int $kelasId, array $kelas): array {
    $reasons = [];

    if (strcasecmp(trim((string)($kelas['status_drawing'] ?? '')), 'Sudah Diundi') === 0) {
        $reasons[] = 'status master kelas sudah diundi';
    }

    if (ftBackendColumnExists($pdo, 'master_kelas', 'aturan_snapshot_locked')) {
        $st = $pdo->prepare("SELECT aturan_snapshot_locked FROM master_kelas WHERE id=? LIMIT 1");
        $st->execute([$kelasId]);
        if ((int)$st->fetchColumn() === 1) $reasons[] = 'snapshot aturan kelas terkunci';
    }

    $checks = [
        ['hasil_drawing','kelas_id','hasil drawing utama'],
        ['drawing_rule_snapshot','kelas_id','snapshot drawing utama'],
        ['kelas_rule_snapshot','kelas_id','snapshot aturan kelas'],
        ['drawing_protocol_state','kelas_id','protokol drawing utama'],
        ['drawing_audit_log','kelas_id','audit drawing utama'],
        ['drawing_audit_log_v2','kelas_id','audit drawing utama V2'],
        ['pertandingan','kelas_id','bagan/pertandingan utama'],
        ['rundown_detail','master_kelas_id','rundown pertandingan'],
        ['jadwal_pertandingan','kelas_id','jadwal pertandingan'],
        ['hasil_embu','kelas_id','hasil Embu'],
        ['penilaian_embu_disahkan','kelas_id','nilai Embu disahkan'],
        ['perolehan_medali','kelas_id','perolehan medali'],
        ['klasemen_juara','kelas_id','klasemen juara']
    ];

    foreach ($checks as [$table,$column,$label]) {
        if (ftBackendCount($pdo, $table, $column, $kelasId) > 0) {
            $reasons[] = $label;
        }
    }

    return array_values(array_unique($reasons));
}

/**
 * Reset Festival dilarang setelah kelas masuk ke proses pertandingan downstream.
 * Audit Festival sendiri tidak dihitung karena memang dipertahankan sebagai riwayat.
 */
function ftBackendResetBlockers(PDO $pdo, int $kelasId): array {
    $checks = [
        ['hasil_drawing','kelas_id','hasil drawing utama'],
        ['pertandingan','kelas_id','bagan/pertandingan utama'],
        ['rundown_detail','master_kelas_id','rundown pertandingan'],
        ['jadwal_pertandingan','kelas_id','jadwal pertandingan'],
        ['hasil_embu','kelas_id','hasil Embu'],
        ['penilaian_embu_disahkan','kelas_id','nilai Embu disahkan'],
        ['perolehan_medali','kelas_id','perolehan medali'],
        ['klasemen_juara','kelas_id','klasemen juara']
    ];
    $reasons = [];
    foreach ($checks as [$table,$column,$label]) {
        if (ftBackendCount($pdo, $table, $column, $kelasId) > 0) $reasons[] = $label;
    }
    return $reasons;
}

function ftBackendBalancedPools(array $participants, int $maxPool): array {
    $n = count($participants);
    if ($n <= 0) return [];
    $maxPool = max(1, min(4, $maxPool));
    $poolCount = (int)ceil($n / $maxPool);
    $base = intdiv($n, $poolCount);
    $extra = $n % $poolCount;

    $pools = [];
    $cursor = 0;
    $nomorUndian = 1;
    for ($p = 1; $p <= $poolCount; $p++) {
        $size = $base + ($p <= $extra ? 1 : 0);
        $pool = ['pool_no'=>$p, 'pool_code'=>ftBackendPoolCode($p), 'peserta'=>[]];
        for ($slot = 1; $slot <= $size; $slot++) {
            $row = $participants[$cursor++] ?? null;
            if (!$row) break;
            $pool['peserta'][] = [
                'slot_no'=>$slot,
                'nomor_undian'=>$nomorUndian++,
                'atlet_id'=>(int)$row['atlet_id'],
                'nama'=>(string)$row['nama_lengkap'],
                'kontingen'=>(string)($row['nama_kontingen'] ?? '-'),
            ];
        }
        $pools[] = $pool;
    }
    return $pools;
}

function ftBackendAuditIds(array $audit): array {
    $ids = [];
    foreach (($audit['pools'] ?? []) as $pool) {
        foreach (($pool['peserta'] ?? []) as $p) {
            $id = (int)($p['atlet_id'] ?? 0);
            if ($id > 0) $ids[] = $id;
        }
    }
    sort($ids, SORT_NUMERIC);
    return array_values(array_unique($ids));
}

function ftBackendCurrentIds(array $participants): array {
    $ids = array_map(static fn($p)=>(int)$p['atlet_id'], $participants);
    sort($ids, SORT_NUMERIC);
    return array_values(array_unique($ids));
}

function ftBackendVerifyAuditRow(array $row, int $kelasId, string $runId, int $roundNo): array {
    $json = (string)($row['hasil_json'] ?? '');
    $savedHash = strtolower(trim((string)($row['hasil_hash'] ?? '')));
    if ($json === '' || !preg_match('/^[a-f0-9]{64}$/', $savedHash)) {
        throw new RuntimeException('Audit drawing tidak lengkap atau hash tidak valid.');
    }

    $actualHash = hash('sha256', $json);
    if (!hash_equals($savedHash, $actualHash)) {
        throw new RuntimeException('Integritas audit drawing gagal: hash SHA-256 tidak cocok. Finalisasi/lanjutan drawing dibatalkan.');
    }

    $audit = json_decode($json, true);
    if (!is_array($audit)) throw new RuntimeException('Payload audit drawing tidak dapat dibaca.');
    if ((int)($audit['kelas_id'] ?? 0) !== $kelasId
        || (string)($audit['run_id'] ?? '') !== $runId
        || (int)($audit['round_no'] ?? 0) !== $roundNo) {
        throw new RuntimeException('Metadata audit drawing tidak konsisten dengan state Festival.');
    }
    if (empty($audit['pools']) || !is_array($audit['pools'])) {
        throw new RuntimeException('Payload audit drawing tidak memiliki data pool yang valid.');
    }
    return $audit;
}

function ftBackendValidateFinalPools(array $audit, array $participants): void {
    $expectedIds = ftBackendCurrentIds($participants);
    $seenIds = [];
    $seenNumbers = [];
    $count = 0;

    foreach (($audit['pools'] ?? []) as $pool) {
        $poolNo = (int)($pool['pool_no'] ?? 0);
        $poolCode = trim((string)($pool['pool_code'] ?? ''));
        if ($poolNo <= 0 || $poolCode === '') throw new RuntimeException('Identitas pool final tidak valid.');
        $seenSlots = [];

        foreach (($pool['peserta'] ?? []) as $p) {
            $slot = (int)($p['slot_no'] ?? 0);
            $nomor = (int)($p['nomor_undian'] ?? 0);
            $atletId = (int)($p['atlet_id'] ?? 0);
            if ($slot <= 0 || $nomor <= 0 || $atletId <= 0) {
                throw new RuntimeException('Data peserta pool final tidak lengkap.');
            }
            if (isset($seenSlots[$slot])) throw new RuntimeException('Slot peserta ganda ditemukan pada pool final.');
            if (isset($seenIds[$atletId])) throw new RuntimeException('Atlet ganda ditemukan pada pool final.');
            if (isset($seenNumbers[$nomor])) throw new RuntimeException('Nomor undian ganda ditemukan pada pool final.');
            $seenSlots[$slot] = true;
            $seenIds[$atletId] = true;
            $seenNumbers[$nomor] = true;
            $count++;
        }
    }

    $actualIds = array_map('intval', array_keys($seenIds));
    sort($actualIds, SORT_NUMERIC);
    if ($actualIds !== $expectedIds || $count !== count($participants)) {
        throw new RuntimeException('Isi pool final tidak sama dengan daftar peserta aktif.');
    }
}

function ftBackendAdminInfo(): array {
    $id = (int)($_SESSION['admin_id'] ?? $_SESSION['id_admin'] ?? $_SESSION['user_id'] ?? 0);
    $nama = trim((string)($_SESSION['nama_lengkap'] ?? $_SESSION['admin_nama'] ?? $_SESSION['username'] ?? 'ADMIN'));
    return [$id > 0 ? $id : null, $nama !== '' ? $nama : 'ADMIN'];
}

try {
    foreach (['kelas_format_config','festival_drawing_state','festival_drawing_audit','festival_pool_peserta'] as $table) {
        if (!ftBackendTableExists($pdo, $table)) {
            throw new RuntimeException("Tabel {$table} belum tersedia. Modul Festival belum dapat digunakan.");
        }
    }

    $kelas = ftBackendLoadClass($pdo, $kelasId);
    $participants = ftBackendLoadParticipants($pdo, $kelasId, trim((string)$kelas['nama_kategori']));
    if (!$participants) throw new RuntimeException('Belum ada peserta pada kelas Festival ini.');

    $totalRounds = in_array((int)$kelas['jumlah_putaran_drawing'], [1,3], true)
        ? (int)$kelas['jumlah_putaran_drawing'] : 3;
    $maxPool = max(1, min(4, (int)($kelas['max_peserta_pool'] ?? 4)));

    if ($action === 'draw') {
        $legacyEvidence = ftBackendLegacyEvidence($pdo, $kelasId, $kelas);
        if ($legacyEvidence) {
            throw new RuntimeException('Drawing Festival ditolak karena kelas sudah memiliki jejak engine pertandingan lama: ' . implode(', ', $legacyEvidence) . '.');
        }

        $pdo->beginTransaction();
        $stState = $pdo->prepare("SELECT * FROM festival_drawing_state WHERE kelas_id = ? FOR UPDATE");
        $stState->execute([$kelasId]);
        $state = $stState->fetch(PDO::FETCH_ASSOC) ?: null;

        $needNewRun = !$state || strtoupper((string)($state['status'] ?? '')) === 'RESET' || trim((string)($state['run_id'] ?? '')) === '';
        if ($needNewRun) {
            $runId = date('YmdHis') . '-' . bin2hex(random_bytes(12));
            $pdo->prepare("INSERT INTO festival_drawing_state
                           (kelas_id, run_id, status, current_round, jumlah_pool, max_peserta_pool)
                           VALUES (?, ?, 'ACTIVE', 0, 0, ?)
                           ON DUPLICATE KEY UPDATE run_id=VALUES(run_id), status='ACTIVE', current_round=0,
                                                   jumlah_pool=0, max_peserta_pool=VALUES(max_peserta_pool), updated_at=CURRENT_TIMESTAMP")
                ->execute([$kelasId, $runId, $maxPool]);
            $state = [
                'kelas_id'=>$kelasId, 'run_id'=>$runId, 'status'=>'ACTIVE',
                'current_round'=>0, 'jumlah_pool'=>0, 'max_peserta_pool'=>$maxPool
            ];
        }

        $runId = (string)$state['run_id'];
        $stateStatus = strtoupper(trim((string)($state['status'] ?? 'ACTIVE')));
        $currentRound = (int)($state['current_round'] ?? 0);

        if ($stateStatus === 'FINAL') throw new RuntimeException('Hasil Festival sudah FINAL. Gunakan Reset Run hanya jika benar-benar harus mengulang.');
        if ($stateStatus === 'FINAL_PENDING' || $currentRound >= $totalRounds) {
            throw new RuntimeException('Semua putaran drawing sudah selesai. Silakan Kunci Hasil Final.');
        }

        // Peserta dan integritas audit putaran pertama tidak boleh berubah.
        if ($currentRound > 0) {
            $stFirst = $pdo->prepare("SELECT hasil_json, hasil_hash FROM festival_drawing_audit
                                     WHERE kelas_id = ? AND run_id = ? AND round_no = 1 LIMIT 1");
            $stFirst->execute([$kelasId, $runId]);
            $firstRow = $stFirst->fetch(PDO::FETCH_ASSOC);
            if (!$firstRow) throw new RuntimeException('Audit putaran pertama tidak ditemukan.');
            $firstAudit = ftBackendVerifyAuditRow($firstRow, $kelasId, $runId, 1);
            if (ftBackendAuditIds($firstAudit) !== ftBackendCurrentIds($participants)) {
                throw new RuntimeException('Daftar peserta berubah sejak drawing dimulai. Reset Run terlebih dahulu agar audit tetap konsisten.');
            }
        }

        $nextRound = $currentRound + 1;
        $shuffled = ftBackendSecureShuffle($participants);
        $pools = ftBackendBalancedPools($shuffled, $maxPool);
        $auditPayload = [
            'version'=>2,
            'kelas_id'=>$kelasId,
            'run_id'=>$runId,
            'round_no'=>$nextRound,
            'max_peserta_pool'=>$maxPool,
            'jumlah_pool'=>count($pools),
            'pools'=>$pools,
        ];
        $json = json_encode($auditPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) throw new RuntimeException('Gagal membentuk audit drawing.');
        $hash = hash('sha256', $json);
        [$adminId, $adminNama] = ftBackendAdminInfo();

        $stAudit = $pdo->prepare("INSERT INTO festival_drawing_audit
                                 (kelas_id, run_id, round_no, hasil_json, hasil_hash, admin_id, admin_nama)
                                 VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stAudit->execute([$kelasId, $runId, $nextRound, $json, $hash, $adminId, $adminNama]);

        $newState = $nextRound >= $totalRounds ? 'FINAL_PENDING' : 'ACTIVE';
        $pdo->prepare("UPDATE festival_drawing_state
                       SET status=?, current_round=?, jumlah_pool=?, max_peserta_pool=?, updated_at=CURRENT_TIMESTAMP
                       WHERE kelas_id=? AND run_id=?")
            ->execute([$newState, $nextRound, count($pools), $maxPool, $kelasId, $runId]);

        $pdo->commit();
        ftJson(200, [
            'status'=>'success',
            'message'=>$nextRound >= $totalRounds
                ? "Drawing {$nextRound}/{$totalRounds} selesai. Periksa hasil lalu Kunci Hasil Final."
                : "Drawing {$nextRound}/{$totalRounds} berhasil dicatat.",
            'run_id'=>$runId,
            'current_round'=>$nextRound,
            'total_rounds'=>$totalRounds,
            'state_status'=>$newState,
            'hash'=>$hash,
            'pools'=>$pools,
        ]);
    }

    if ($action === 'finalize') {
        $legacyEvidence = ftBackendLegacyEvidence($pdo, $kelasId, $kelas);
        if ($legacyEvidence) {
            throw new RuntimeException('Finalisasi Festival ditolak karena kelas sudah memiliki jejak engine pertandingan lama: ' . implode(', ', $legacyEvidence) . '.');
        }

        $pdo->beginTransaction();
        $stState = $pdo->prepare("SELECT * FROM festival_drawing_state WHERE kelas_id = ? FOR UPDATE");
        $stState->execute([$kelasId]);
        $state = $stState->fetch(PDO::FETCH_ASSOC);
        if (!$state) throw new RuntimeException('Belum ada run Drawing Festival.');

        $runId = (string)$state['run_id'];
        $currentRound = (int)$state['current_round'];
        $stateStatus = strtoupper(trim((string)$state['status']));
        if ($stateStatus === 'FINAL') throw new RuntimeException('Hasil Festival sudah dikunci FINAL.');
        if ($currentRound < $totalRounds || $stateStatus !== 'FINAL_PENDING') {
            throw new RuntimeException("Drawing belum lengkap {$currentRound}/{$totalRounds}.");
        }

        $stAudit = $pdo->prepare("SELECT hasil_json, hasil_hash FROM festival_drawing_audit
                                  WHERE kelas_id=? AND run_id=? AND round_no=? LIMIT 1");
        $stAudit->execute([$kelasId, $runId, $totalRounds]);
        $auditRow = $stAudit->fetch(PDO::FETCH_ASSOC);
        if (!$auditRow) throw new RuntimeException('Audit putaran final tidak ditemukan.');

        $audit = ftBackendVerifyAuditRow($auditRow, $kelasId, $runId, $totalRounds);
        if (ftBackendAuditIds($audit) !== ftBackendCurrentIds($participants)) {
            throw new RuntimeException('Daftar peserta berubah setelah drawing final. Finalisasi dibatalkan; lakukan Reset Run.');
        }
        ftBackendValidateFinalPools($audit, $participants);

        $pdo->prepare("DELETE FROM festival_pool_peserta WHERE kelas_id=? AND run_id=?")
            ->execute([$kelasId, $runId]);
        $stIns = $pdo->prepare("INSERT INTO festival_pool_peserta
                               (kelas_id, run_id, pool_no, pool_code, slot_no, nomor_undian, atlet_id)
                               VALUES (?, ?, ?, ?, ?, ?, ?)");

        $inserted = 0;
        foreach ($audit['pools'] as $pool) {
            $poolNo = (int)$pool['pool_no'];
            $poolCode = trim((string)$pool['pool_code']);
            foreach (($pool['peserta'] ?? []) as $p) {
                $stIns->execute([
                    $kelasId,
                    $runId,
                    $poolNo,
                    $poolCode,
                    (int)$p['slot_no'],
                    (int)$p['nomor_undian'],
                    (int)$p['atlet_id']
                ]);
                $inserted++;
            }
        }
        if ($inserted !== count($participants)) throw new RuntimeException('Jumlah peserta final tidak sama dengan peserta aktif.');

        $pdo->prepare("UPDATE festival_drawing_state SET status='FINAL', updated_at=CURRENT_TIMESTAMP
                       WHERE kelas_id=? AND run_id=?")
            ->execute([$kelasId, $runId]);
        $pdo->commit();

        ftJson(200, [
            'status'=>'success',
            'message'=>'Hasil Drawing Festival berhasil diverifikasi SHA-256 dan dikunci FINAL.',
            'run_id'=>$runId,
            'current_round'=>$totalRounds,
            'total_rounds'=>$totalRounds,
            'state_status'=>'FINAL',
            'hash'=>(string)$auditRow['hasil_hash'],
            'pools'=>$audit['pools'],
        ]);
    }

    if ($action === 'reset') {
        $pdo->beginTransaction();
        $stState = $pdo->prepare("SELECT * FROM festival_drawing_state WHERE kelas_id=? FOR UPDATE");
        $stState->execute([$kelasId]);
        $state = $stState->fetch(PDO::FETCH_ASSOC);
        if (!$state) {
            $pdo->commit();
            ftJson(200, ['status'=>'success','message'=>'Belum ada run Festival yang perlu di-reset.']);
        }

        $blockers = ftBackendResetBlockers($pdo, $kelasId);
        if ($blockers) {
            throw new RuntimeException('Reset Festival ditolak karena kelas sudah masuk proses lanjutan: ' . implode(', ', $blockers) . '. Gunakan prosedur reset resmi pada modul terkait.');
        }

        $pdo->prepare("UPDATE festival_drawing_state
                       SET status='RESET', current_round=0, jumlah_pool=0, updated_at=CURRENT_TIMESTAMP
                       WHERE kelas_id=?")
            ->execute([$kelasId]);
        $pdo->commit();
        ftJson(200, [
            'status'=>'success',
            'message'=>'Run Festival di-reset. Audit dan pool final lama tetap disimpan sebagai riwayat; drawing berikutnya memakai run baru.'
        ]);
    }

} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        try { $pdo->rollBack(); } catch (Throwable $ignore) {}
    }

    error_log('Festival Tandoku V79: ' . $e->getMessage());

    if ($e instanceof PDOException) {
        ftJson(500, ['status'=>'error','message'=>'Gagal memproses Drawing Festival karena kendala database. Detail telah dicatat pada log server.']);
    }

    $message = trim((string)$e->getMessage());
    if ($message === '') $message = 'Gagal memproses Drawing Festival.';
    ftJson(400, ['status'=>'error','message'=>$message]);
}
