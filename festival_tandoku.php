<?php
/**
 * festival_tandoku.php
 * MASS KENSHI - Festival Tandoku V79 Safe Guard
 * Drawing Festival Embu Tandoku terpisah dari engine drawing existing.
 */
require_once 'auth_check.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once 'config.php';

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: login_admin.php');
    exit;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function ftTableExists(PDO $pdo, string $table): bool {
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

function ftColumnExists(PDO $pdo, string $table, string $column): bool {
    static $allowed = [
        'master_kelas' => ['aturan_snapshot_locked'],
        'pemetaan_by_name' => ['kelas_id']
    ];
    if (!isset($allowed[$table]) || !in_array($column, $allowed[$table], true)) return false;
    $st = $pdo->query("SHOW COLUMNS FROM `{$table}` LIKE " . $pdo->quote($column));
    return (bool)$st->fetch(PDO::FETCH_ASSOC);
}

function ftPoolCode(int $index): string {
    $index = max(1, $index);
    $code = '';
    while ($index > 0) {
        $index--;
        $code = chr(65 + ($index % 26)) . $code;
        $index = intdiv($index, 26);
    }
    return $code;
}

function ftLoadParticipants(PDO $pdo, int $kelasId, string $kategori): array {
    $base = "SELECT DISTINCT a.id AS atlet_id, a.nama_lengkap, COALESCE(k.nama_kontingen,'-') AS nama_kontingen
             FROM pemetaan_by_name pbn
             INNER JOIN atlet a ON a.id = pbn.atlet_id
             LEFT JOIN kontingen k ON k.id = a.kontingen_id";

    if (ftColumnExists($pdo, 'pemetaan_by_name', 'kelas_id')) {
        $st = $pdo->prepare($base . " WHERE pbn.kelas_id = ?
                                    ORDER BY COALESCE(k.nama_kontingen,''), a.nama_lengkap, a.id");
        $st->execute([$kelasId]);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);
        if ($rows) return $rows;

        $st = $pdo->prepare($base . " WHERE (pbn.kelas_id IS NULL OR pbn.kelas_id = 0)
                                      AND (pbn.kategori_tanding = :kategori1
                                           OR LOWER(TRIM(pbn.kategori_tanding)) = LOWER(TRIM(:kategori2)))
                                    ORDER BY COALESCE(k.nama_kontingen,''), a.nama_lengkap, a.id");
        $st->execute([':kategori1'=>$kategori, ':kategori2'=>$kategori]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    $st = $pdo->prepare($base . " WHERE pbn.kategori_tanding = :kategori1
                                  OR LOWER(TRIM(pbn.kategori_tanding)) = LOWER(TRIM(:kategori2))
                                ORDER BY COALESCE(k.nama_kontingen,''), a.nama_lengkap, a.id");
    $st->execute([':kategori1'=>$kategori, ':kategori2'=>$kategori]);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

function ftCount(PDO $pdo, string $table, string $column, int $kelasId): int {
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
    if (($allowedMap[$table] ?? null) !== $column || !ftTableExists($pdo, $table)) return 0;
    $st = $pdo->prepare("SELECT COUNT(*) FROM `{$table}` WHERE `{$column}` = ?");
    $st->execute([$kelasId]);
    return (int)$st->fetchColumn();
}

function ftLegacyEvidence(PDO $pdo, int $kelasId, array $kelas): array {
    $reasons = [];
    if (strcasecmp(trim((string)($kelas['status_drawing'] ?? '')), 'Sudah Diundi') === 0) {
        $reasons[] = 'status master kelas sudah diundi';
    }
    if (ftColumnExists($pdo, 'master_kelas', 'aturan_snapshot_locked')) {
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
        if (ftCount($pdo, $table, $column, $kelasId) > 0) $reasons[] = $label;
    }
    return array_values(array_unique($reasons));
}

function ftNormalizePoolsFromAudit(array $audit): array {
    $out = [];
    foreach (($audit['pools'] ?? []) as $pool) {
        if (!is_array($pool)) continue;
        $peserta = [];
        foreach (($pool['peserta'] ?? []) as $p) {
            if (!is_array($p)) continue;
            $peserta[] = [
                'slot_no' => (int)($p['slot_no'] ?? 0),
                'nomor_undian' => (int)($p['nomor_undian'] ?? 0),
                'atlet_id' => (int)($p['atlet_id'] ?? 0),
                'nama' => (string)($p['nama'] ?? ''),
                'kontingen' => (string)($p['kontingen'] ?? '-'),
            ];
        }
        $out[] = [
            'pool_no' => (int)($pool['pool_no'] ?? 0),
            'pool_code' => (string)($pool['pool_code'] ?? ''),
            'peserta' => $peserta,
        ];
    }
    return $out;
}

function ftVerifyAuditPayload(array $row, int $kelasId, string $runId, int $roundNo): array {
    $json = (string)($row['hasil_json'] ?? '');
    $savedHash = strtolower(trim((string)($row['hasil_hash'] ?? '')));
    if ($json === '' || !preg_match('/^[a-f0-9]{64}$/', $savedHash)) {
        throw new RuntimeException('Audit Drawing Festival tidak lengkap atau hash tidak valid.');
    }
    $actualHash = hash('sha256', $json);
    if (!hash_equals($savedHash, $actualHash)) {
        throw new RuntimeException('Integritas audit Drawing Festival gagal: hash SHA-256 tidak cocok.');
    }
    $audit = json_decode($json, true);
    if (!is_array($audit)
        || (int)($audit['kelas_id'] ?? 0) !== $kelasId
        || (string)($audit['run_id'] ?? '') !== $runId
        || (int)($audit['round_no'] ?? 0) !== $roundNo) {
        throw new RuntimeException('Metadata audit Drawing Festival tidak konsisten.');
    }
    return $audit;
}

function ftPoolSignature(array $pools): array {
    $out = [];
    foreach ($pools as $pool) {
        $poolNo = (int)($pool['pool_no'] ?? 0);
        $poolCode = (string)($pool['pool_code'] ?? '');
        foreach (($pool['peserta'] ?? []) as $p) {
            $out[] = [
                $poolNo,
                $poolCode,
                (int)($p['slot_no'] ?? 0),
                (int)($p['nomor_undian'] ?? 0),
                (int)($p['atlet_id'] ?? 0),
            ];
        }
    }
    sort($out);
    return $out;
}

$kelasId = max(0, (int)($_GET['kelas_id'] ?? 0));
$fatalError = '';
$kelas = null;
$config = null;
$participants = [];
$state = null;
$currentPools = [];
$currentHash = '';
$totalRounds = 3;
$maxPool = 4;

try {
    foreach (['kelas_format_config','festival_drawing_state','festival_drawing_audit','festival_pool_peserta'] as $table) {
        if (!ftTableExists($pdo, $table)) {
            throw new RuntimeException("Tabel {$table} belum tersedia. Modul Festival belum dapat digunakan.");
        }
    }

    if ($kelasId <= 0) {
        throw new RuntimeException('Pilih kelas Festival Embu Tandoku dari halaman Pengaturan Format Kelas.');
    }

    $st = $pdo->prepare("SELECT mk.*, kfc.aktifkan_format_baru, kfc.jenis_pertandingan_detail,
                                kfc.status_kelas, kfc.format_pertandingan, kfc.max_peserta_pool AS format_max_pool,
                                kfc.jumlah_putaran_drawing, kfc.jumlah_penampilan, kfc.hitung_juara_umum
                         FROM master_kelas mk
                         INNER JOIN kelas_format_config kfc ON kfc.kelas_id = mk.id
                         WHERE mk.id = ? LIMIT 1");
    $st->execute([$kelasId]);
    $kelas = $st->fetch(PDO::FETCH_ASSOC);
    if (!$kelas) throw new RuntimeException('Kelas atau konfigurasi format kelas tidak ditemukan.');

    $config = $kelas;
    if ((int)$kelas['aktifkan_format_baru'] !== 1
        || strtoupper(trim((string)$kelas['status_kelas'])) !== 'FESTIVAL'
        || strtoupper(trim((string)$kelas['jenis_pertandingan_detail'])) !== 'EMBU_TANDOKU'
        || strtoupper(trim((string)$kelas['format_pertandingan'])) !== 'FESTIVAL_POOL'
        || strtoupper(trim((string)$kelas['jenis_lomba'])) !== 'EMBU') {
        throw new RuntimeException('Kelas ini belum dikonfigurasi sebagai Festival Embu Tandoku pada Format Pertandingan Baru.');
    }

    $legacyEvidence = ftLegacyEvidence($pdo, $kelasId, $kelas);
    if ($legacyEvidence) {
        throw new RuntimeException('Kelas tidak boleh masuk Drawing Festival karena sudah memiliki jejak engine pertandingan lama: ' . implode(', ', $legacyEvidence) . '.');
    }

    $totalRounds = in_array((int)$kelas['jumlah_putaran_drawing'], [1,3], true)
        ? (int)$kelas['jumlah_putaran_drawing'] : 3;
    $maxPool = max(1, min(4, (int)($kelas['format_max_pool'] ?? 4)));
    $participants = ftLoadParticipants($pdo, $kelasId, trim((string)$kelas['nama_kategori']));

    $stState = $pdo->prepare("SELECT * FROM festival_drawing_state WHERE kelas_id = ? LIMIT 1");
    $stState->execute([$kelasId]);
    $state = $stState->fetch(PDO::FETCH_ASSOC) ?: null;

    if ($state && !empty($state['run_id'])) {
        $status = strtoupper(trim((string)($state['status'] ?? 'ACTIVE')));
        $runId = (string)$state['run_id'];

        if ($status === 'FINAL') {
            $stFinal = $pdo->prepare("SELECT f.pool_no, f.pool_code, f.slot_no, f.nomor_undian, f.atlet_id,
                                             a.nama_lengkap, COALESCE(k.nama_kontingen,'-') AS nama_kontingen
                                      FROM festival_pool_peserta f
                                      INNER JOIN atlet a ON a.id = f.atlet_id
                                      LEFT JOIN kontingen k ON k.id = a.kontingen_id
                                      WHERE f.kelas_id = ? AND f.run_id = ?
                                      ORDER BY f.pool_no, f.slot_no");
            $stFinal->execute([$kelasId, $runId]);
            $rows = $stFinal->fetchAll(PDO::FETCH_ASSOC);
            $byPool = [];
            foreach ($rows as $r) {
                $pn = (int)$r['pool_no'];
                if (!isset($byPool[$pn])) {
                    $byPool[$pn] = ['pool_no'=>$pn, 'pool_code'=>(string)$r['pool_code'], 'peserta'=>[]];
                }
                $byPool[$pn]['peserta'][] = [
                    'slot_no'=>(int)$r['slot_no'],
                    'nomor_undian'=>(int)$r['nomor_undian'],
                    'atlet_id'=>(int)$r['atlet_id'],
                    'nama'=>(string)$r['nama_lengkap'],
                    'kontingen'=>(string)$r['nama_kontingen'],
                ];
            }
            $currentPools = array_values($byPool);

            $stHash = $pdo->prepare("SELECT hasil_json, hasil_hash, round_no FROM festival_drawing_audit
                                     WHERE kelas_id = ? AND run_id = ?
                                     ORDER BY round_no DESC LIMIT 1");
            $stHash->execute([$kelasId, $runId]);
            $finalAuditRow = $stHash->fetch(PDO::FETCH_ASSOC);
            if (!$finalAuditRow) throw new RuntimeException('Audit final Drawing Festival tidak ditemukan.');
            $finalRound = (int)($finalAuditRow['round_no'] ?? 0);
            $finalAudit = ftVerifyAuditPayload($finalAuditRow, $kelasId, $runId, $finalRound);
            $auditPools = ftNormalizePoolsFromAudit($finalAudit);
            if (ftPoolSignature($currentPools) !== ftPoolSignature($auditPools)) {
                throw new RuntimeException('Pool FINAL Festival tidak konsisten dengan audit final.');
            }
            $currentHash = (string)$finalAuditRow['hasil_hash'];
        } elseif (in_array($status, ['ACTIVE','FINAL_PENDING'], true) && (int)($state['current_round'] ?? 0) > 0) {
            $stAudit = $pdo->prepare("SELECT hasil_json, hasil_hash FROM festival_drawing_audit
                                      WHERE kelas_id = ? AND run_id = ? AND round_no = ? LIMIT 1");
            $stAudit->execute([$kelasId, $runId, (int)$state['current_round']]);
            $ar = $stAudit->fetch(PDO::FETCH_ASSOC);
            if ($ar) {
                $decoded = ftVerifyAuditPayload($ar, $kelasId, $runId, (int)$state['current_round']);
                $currentPools = ftNormalizePoolsFromAudit($decoded);
                $currentHash = (string)($ar['hasil_hash'] ?? '');
            }
        }
    }
} catch (Throwable $e) {
    error_log('Festival Tandoku V79 page: ' . $e->getMessage());
    $fatalError = ($e instanceof PDOException)
        ? 'Festival belum dapat dibuka karena kendala database. Detail telah dicatat pada log server.'
        : $e->getMessage();
}

$stateStatus = strtoupper(trim((string)($state['status'] ?? 'NOT_STARTED')));
$currentRound = (int)($state['current_round'] ?? 0);
$jumlahPool = (int)($state['jumlah_pool'] ?? 0);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Festival Embu Tandoku - MASS KENSHI</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: { extend: { fontFamily: { sans: ['Inter','sans-serif'] }, colors: {
                adminbg:'#0f172a', cardbg:'#1e293b', inputbg:'#0b1220', bordergray:'#334155', festival:'#7c3aed'
            }}}
        };
    </script>
    <style>
        .pool-card{background:linear-gradient(160deg,rgba(30,41,59,.94),rgba(15,23,42,.96));}
        .draw-pulse{animation:drawPulse .8s ease-in-out infinite alternate}
        @keyframes drawPulse{from{transform:scale(.985);opacity:.72}to{transform:scale(1);opacity:1}}
    </style>
</head>
<body class="bg-adminbg font-sans text-slate-300 min-h-screen flex flex-col md:flex-row overflow-x-hidden">
    <header class="md:hidden bg-cardbg border-b border-bordergray px-4 py-3 flex items-center justify-between sticky top-0 z-40">
        <div class="flex items-center gap-3">
            <button id="mobile-menu-btn" class="text-gray-300 hover:text-white p-1.5 rounded-xl bg-adminbg border border-bordergray" type="button">☰</button>
            <span class="font-bold text-white text-sm tracking-wide">FESTIVAL TANDOKU</span>
        </div>
        <span class="bg-purple-950/50 text-purple-300 border border-purple-800/60 text-[10px] font-black px-2.5 py-1 rounded-full">V79</span>
    </header>

    <div id="sidebar-container" class="fixed inset-y-0 left-0 z-50 transform -translate-x-full md:translate-x-0 transition-transform duration-300 ease-in-out md:static">
        <?php if (file_exists(__DIR__ . '/sidebar.php')) include 'sidebar.php'; ?>
    </div>
    <div id="sidebar-backdrop" class="fixed inset-0 bg-black/60 z-40 hidden md:hidden backdrop-blur-sm"></div>

    <main class="flex-1 p-4 sm:p-6 md:p-8 overflow-y-auto space-y-6 w-full max-w-full">
        <div class="flex flex-col xl:flex-row xl:items-center xl:justify-between gap-4 border-b border-bordergray pb-5">
            <div>
                <div class="flex flex-wrap items-center gap-2 mb-2">
                    <span class="px-2.5 py-1 rounded-full bg-purple-500/10 border border-purple-500/30 text-purple-300 text-[10px] font-black uppercase tracking-wider">Tahap 2 · Drawing Festival</span>
                    <span class="px-2.5 py-1 rounded-full bg-slate-900 border border-slate-700 text-slate-400 text-[10px] font-black uppercase">Tidak Masuk Juara Umum</span>
                </div>
                <h1 class="text-xl sm:text-2xl font-black text-white tracking-wide">Festival Embu Tandoku</h1>
                <p class="text-xs text-slate-400 mt-1">Drawing server-side <?= (int)$totalRounds ?> putaran, pembagian pool seimbang maksimal <?= (int)$maxPool ?> peserta/pool.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="pengaturan_format_kelas.php<?= $kelasId > 0 ? '?kelas_id='.(int)$kelasId : '' ?>" class="px-4 py-2.5 rounded-xl bg-slate-800 hover:bg-slate-700 border border-slate-700 text-xs font-black text-slate-200">← Pengaturan Format</a>
            </div>
        </div>

        <?php if ($fatalError !== ''): ?>
            <div class="rounded-2xl border border-red-800/70 bg-red-950/30 p-5 text-red-200">
                <div class="font-black text-sm">Festival belum dapat dibuka</div>
                <p class="text-xs mt-2 leading-relaxed"><?= htmlspecialchars($fatalError) ?></p>
            </div>
        <?php else: ?>
            <section class="grid grid-cols-1 xl:grid-cols-4 gap-4">
                <div class="bg-cardbg border border-bordergray rounded-2xl p-4">
                    <div class="text-[10px] text-slate-500 font-black uppercase tracking-widest">Kategori</div>
                    <div class="text-sm font-black text-white mt-1 leading-snug"><?= htmlspecialchars((string)$kelas['nama_kategori']) ?></div>
                </div>
                <div class="bg-cardbg border border-bordergray rounded-2xl p-4">
                    <div class="text-[10px] text-slate-500 font-black uppercase tracking-widest">Peserta</div>
                    <div class="text-2xl font-black text-white mt-1"><?= count($participants) ?></div>
                    <div class="text-[10px] text-slate-500">atlet Tandoku</div>
                </div>
                <div class="bg-cardbg border border-bordergray rounded-2xl p-4">
                    <div class="text-[10px] text-slate-500 font-black uppercase tracking-widest">Progres Drawing</div>
                    <div id="progressText" class="text-2xl font-black text-purple-300 mt-1"><?= min($currentRound, $totalRounds) ?> / <?= (int)$totalRounds ?></div>
                    <div id="stateText" class="text-[10px] text-slate-500"><?= htmlspecialchars($stateStatus) ?></div>
                </div>
                <div class="bg-cardbg border border-bordergray rounded-2xl p-4">
                    <div class="text-[10px] text-slate-500 font-black uppercase tracking-widest">Jumlah Pool</div>
                    <div id="poolCount" class="text-2xl font-black text-white mt-1"><?= (int)$jumlahPool ?></div>
                    <div class="text-[10px] text-slate-500">maks. <?= (int)$maxPool ?> / pool</div>
                </div>
            </section>

            <section class="grid grid-cols-1 xl:grid-cols-[330px_1fr] gap-6">
                <aside class="bg-cardbg border border-bordergray rounded-2xl p-4 sm:p-5 h-fit">
                    <div class="flex items-center justify-between gap-3 mb-4">
                        <div>
                            <h2 class="text-xs font-black text-white uppercase tracking-widest">Peserta Terdaftar</h2>
                            <p class="text-[10px] text-slate-500 mt-1">Sumber: pemetaan_by_name kategori aktif.</p>
                        </div>
                        <span class="px-2 py-1 rounded-lg bg-slate-900 border border-slate-700 text-[10px] font-black"><?= count($participants) ?></span>
                    </div>
                    <div class="space-y-2 max-h-[66vh] overflow-y-auto pr-1">
                        <?php foreach ($participants as $i => $p): ?>
                            <div class="rounded-xl border border-slate-700/80 bg-slate-900/45 p-3">
                                <div class="flex items-start gap-3">
                                    <span class="w-7 h-7 shrink-0 rounded-lg bg-purple-500/10 border border-purple-500/30 text-purple-300 flex items-center justify-center text-[10px] font-black"><?= $i+1 ?></span>
                                    <div class="min-w-0">
                                        <div class="text-xs font-black text-slate-100 uppercase break-words"><?= htmlspecialchars((string)$p['nama_lengkap']) ?></div>
                                        <div class="text-[10px] text-amber-300/80 mt-1 uppercase"><?= htmlspecialchars((string)($p['nama_kontingen'] ?? '-')) ?></div>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                        <?php if (!$participants): ?>
                            <div class="rounded-xl border border-amber-800/60 bg-amber-950/20 p-4 text-xs text-amber-200">Belum ada atlet pada kategori ini.</div>
                        <?php endif; ?>
                    </div>
                </aside>

                <div class="space-y-4">
                    <div class="bg-cardbg border border-bordergray rounded-2xl p-4 sm:p-5">
                        <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                            <div>
                                <h2 class="text-sm font-black text-white uppercase tracking-widest">Kontrol Drawing</h2>
                                <p id="controlInfo" class="text-xs text-slate-400 mt-1">Drawing dilakukan di server dan setiap putaran dicatat pada audit Festival.</p>
                            </div>
                            <div class="flex flex-wrap gap-2">
                                <button id="btnDraw" type="button" class="px-5 py-3 rounded-xl bg-purple-700 hover:bg-purple-600 disabled:bg-slate-700 disabled:text-slate-500 text-white text-xs font-black uppercase tracking-wider transition">Drawing</button>
                                <button id="btnFinalize" type="button" class="hidden px-5 py-3 rounded-xl bg-emerald-700 hover:bg-emerald-600 text-white text-xs font-black uppercase tracking-wider transition">Kunci Hasil Final</button>
                                <button id="btnReset" type="button" class="px-4 py-3 rounded-xl bg-slate-900 hover:bg-red-950/40 border border-slate-700 hover:border-red-800 text-slate-300 hover:text-red-300 text-xs font-black uppercase transition">Reset Run</button>
                            </div>
                        </div>
                        <div class="mt-4 flex flex-wrap items-center gap-2 text-[10px]">
                            <span class="text-slate-500 uppercase font-black tracking-wider">Hash putaran terakhir:</span>
                            <code id="hashText" class="px-2 py-1 rounded bg-slate-950 border border-slate-700 text-cyan-300 break-all"><?= htmlspecialchars($currentHash !== '' ? $currentHash : '-') ?></code>
                        </div>
                    </div>

                    <div id="drawingStatus" class="hidden rounded-2xl border border-purple-700/60 bg-purple-950/20 p-5 text-center draw-pulse">
                        <div class="text-3xl mb-2">🎲</div>
                        <div class="text-sm font-black text-purple-200 uppercase tracking-widest">Mengacak peserta secara aman...</div>
                        <div class="text-[10px] text-purple-300/60 mt-2">Hasil dibuat server-side dan dicatat ke audit.</div>
                    </div>

                    <div class="bg-cardbg border border-bordergray rounded-2xl p-4 sm:p-5">
                        <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                            <div>
                                <h2 class="text-sm font-black text-white uppercase tracking-widest">Hasil Pembagian Pool</h2>
                                <p class="text-[10px] text-slate-500 mt-1">Ukuran pool dibuat seimbang dan tidak melebihi <?= (int)$maxPool ?> peserta.</p>
                            </div>
                            <span id="resultBadge" class="px-3 py-1.5 rounded-full bg-slate-900 border border-slate-700 text-slate-400 text-[10px] font-black uppercase"><?= htmlspecialchars($stateStatus) ?></span>
                        </div>
                        <div id="poolGrid" class="grid grid-cols-1 lg:grid-cols-2 2xl:grid-cols-3 gap-4"></div>
                        <div id="emptyPools" class="<?= $currentPools ? 'hidden' : '' ?> rounded-xl border border-dashed border-slate-700 p-10 text-center text-sm text-slate-500">Belum ada hasil drawing.</div>
                    </div>

                    <div class="rounded-2xl border border-cyan-900/60 bg-cyan-950/15 p-4 text-xs text-cyan-100/80 leading-relaxed">
                        <strong>V79 Safe Guard:</strong> peserta diprioritaskan berdasarkan <code>kelas_id</code>, audit memakai verifikasi SHA-256, dan modul menolak kelas yang sudah memiliki jejak drawing/pertandingan legacy. Modul ini tetap tidak menulis <code>hasil_drawing</code>, rundown, scoring, medali, atau <code>master_kelas</code>. Jangan menjalankan Drawing Utama untuk kelas yang sedang ACTIVE/FINAL di Festival.
                    </div>
                </div>
            </section>
        <?php endif; ?>
    </main>

<?php if ($fatalError === ''): ?>
<script>
const kelasId = <?= (int)$kelasId ?>;
const csrfToken = <?= json_encode($_SESSION['csrf_token'], JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;
const totalRounds = <?= (int)$totalRounds ?>;
let currentRound = <?= (int)$currentRound ?>;
let stateStatus = <?= json_encode($stateStatus, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;
let pools = <?= json_encode($currentPools, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;

function esc(v){
    return String(v ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[c]));
}

function renderPools(data){
    pools = Array.isArray(data) ? data : [];
    const grid = document.getElementById('poolGrid');
    const empty = document.getElementById('emptyPools');
    if (!grid) return;
    if (!pools.length){
        grid.innerHTML = '';
        empty?.classList.remove('hidden');
        return;
    }
    empty?.classList.add('hidden');
    grid.innerHTML = pools.map(pool => {
        const rows = (pool.peserta || []).map(p => `
            <div class="flex items-start gap-3 rounded-xl border border-slate-700/80 bg-slate-950/45 p-3">
                <div class="w-8 h-8 shrink-0 rounded-lg bg-purple-500/10 border border-purple-500/30 text-purple-300 flex items-center justify-center text-[10px] font-black">${esc(p.slot_no)}</div>
                <div class="min-w-0 flex-1">
                    <div class="text-xs font-black text-white uppercase break-words">${esc(p.nama)}</div>
                    <div class="text-[10px] text-amber-300/80 uppercase mt-1">${esc(p.kontingen || '-')}</div>
                </div>
                <div class="text-[9px] font-black text-slate-500">#${esc(p.nomor_undian)}</div>
            </div>`).join('');
        return `<div class="pool-card border border-purple-900/50 rounded-2xl p-4 shadow-xl">
            <div class="flex items-center justify-between gap-3 mb-3">
                <div><div class="text-[10px] text-purple-400 uppercase font-black tracking-widest">Pool</div><div class="text-2xl text-white font-black">${esc(pool.pool_code)}</div></div>
                <span class="px-2.5 py-1 rounded-full bg-purple-500/10 border border-purple-500/30 text-purple-300 text-[10px] font-black">${(pool.peserta||[]).length} peserta</span>
            </div>
            <div class="space-y-2">${rows}</div>
        </div>`;
    }).join('');
}

function updateControls(){
    const draw = document.getElementById('btnDraw');
    const fin = document.getElementById('btnFinalize');
    const reset = document.getElementById('btnReset');
    const progress = document.getElementById('progressText');
    const st = document.getElementById('stateText');
    const badge = document.getElementById('resultBadge');
    const pc = document.getElementById('poolCount');
    if (progress) progress.textContent = `${Math.min(currentRound,totalRounds)} / ${totalRounds}`;
    if (st) st.textContent = stateStatus;
    if (badge) badge.textContent = stateStatus;
    if (pc) pc.textContent = String(pools.length || 0);

    if (!draw || !fin) return;
    fin.classList.add('hidden');
    draw.disabled = false;

    if (stateStatus === 'FINAL') {
        draw.disabled = true;
        draw.textContent = 'HASIL FINAL TERKUNCI';
    } else if (stateStatus === 'FINAL_PENDING' || currentRound >= totalRounds) {
        draw.disabled = true;
        draw.textContent = `DRAWING ${totalRounds}/${totalRounds} SELESAI`;
        fin.classList.remove('hidden');
    } else {
        const next = Math.max(1, currentRound + 1);
        draw.textContent = `DRAWING PUTARAN ${next}/${totalRounds}`;
    }
    if (reset) reset.disabled = false;
}

async function callApi(action){
    const res = await fetch('proses_festival_tandoku.php', {
        method:'POST',
        credentials:'same-origin',
        cache:'no-store',
        headers:{'Content-Type':'application/json'},
        body:JSON.stringify({ action, kelas_id:kelasId, csrf_token:csrfToken })
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok || data.status !== 'success') throw new Error(data.message || `HTTP ${res.status}`);
    return data;
}

function setBusy(busy){
    document.getElementById('drawingStatus')?.classList.toggle('hidden', !busy);
    ['btnDraw','btnFinalize','btnReset'].forEach(id => {
        const el = document.getElementById(id);
        if (el) el.disabled = busy;
    });
}

function showMessage(message, type='ok'){
    const old = document.getElementById('festivalToast');
    if (old) old.remove();
    const el = document.createElement('div');
    el.id = 'festivalToast';
    el.className = `fixed top-4 right-4 z-[100] max-w-sm rounded-xl border px-4 py-3 text-xs font-bold shadow-2xl ${type==='err'?'bg-red-950 border-red-800 text-red-200':'bg-emerald-950 border-emerald-800 text-emerald-200'}`;
    el.textContent = message;
    document.body.appendChild(el);
    setTimeout(() => el.remove(), 4200);
}

document.getElementById('btnDraw')?.addEventListener('click', async () => {
    try {
        setBusy(true);
        const data = await callApi('draw');
        currentRound = Number(data.current_round || currentRound);
        stateStatus = String(data.state_status || 'ACTIVE');
        renderPools(data.pools || []);
        document.getElementById('hashText').textContent = data.hash || '-';
        showMessage(data.message || `Drawing ${currentRound}/${totalRounds} berhasil dicatat.`);
    } catch(e){
        showMessage(e.message || String(e), 'err');
    } finally {
        setBusy(false);
        updateControls();
    }
});

document.getElementById('btnFinalize')?.addEventListener('click', async () => {
    if (!confirm('Kunci hasil Drawing Festival final? Setelah dikunci, lakukan Reset Run jika benar-benar perlu mengulang.')) return;
    try {
        setBusy(true);
        const data = await callApi('finalize');
        currentRound = Number(data.current_round || totalRounds);
        stateStatus = 'FINAL';
        renderPools(data.pools || pools);
        document.getElementById('hashText').textContent = data.hash || document.getElementById('hashText').textContent;
        showMessage('Hasil Festival berhasil dikunci sebagai hasil final.');
    } catch(e){
        showMessage(e.message || String(e), 'err');
    } finally {
        setBusy(false);
        updateControls();
    }
});

document.getElementById('btnReset')?.addEventListener('click', async () => {
    if (!confirm('Reset run Drawing Festival ini? Audit lama tetap disimpan sebagai riwayat dan drawing berikutnya akan memakai run baru.')) return;
    try {
        setBusy(true);
        const data = await callApi('reset');
        showMessage(data.message || 'Run Festival di-reset.');
        setTimeout(() => window.location.reload(), 500);
    } catch(e){
        showMessage(e.message || String(e), 'err');
        setBusy(false);
        updateControls();
    }
});

renderPools(pools);
updateControls();

const mobileBtn = document.getElementById('mobile-menu-btn');
const sidebar = document.getElementById('sidebar-container');
const backdrop = document.getElementById('sidebar-backdrop');
function toggleSidebar(show){
    if (!sidebar || !backdrop) return;
    sidebar.classList.toggle('-translate-x-full', !show);
    backdrop.classList.toggle('hidden', !show);
}
mobileBtn?.addEventListener('click', () => toggleSidebar(true));
backdrop?.addEventListener('click', () => toggleSidebar(false));
</script>
<?php endif; ?>
</body>
</html>
