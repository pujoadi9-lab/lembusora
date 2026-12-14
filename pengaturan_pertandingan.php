<?php
// MASSKENSHI V85 RANDORI POOL ADVANCE MODE
// - Single Elimination multi-pool: CROSSOVER / JUARA POOL SAJA.
// - Default CROSSOVER untuk menjaga kompatibilitas drawing lama.
// MASSKENSHI V84 AUDIT MAPPING AKTIF + DETEKSI MAPPING LAMA
// - Audit gender hanya memakai kategori yang masih aktif di By Number.
// - Mapping lama/orphan ditampilkan sebagai MAPPING LAMA, bukan SALAH GENDER.
// MASSKENSHI V83 DOWNLOAD HASIL AUDIT PENDAFTARAN
// - Tambah download Excel-compatible CSV dari hasil audit registration.
// MASSKENSHI V82 AUDIT PELANGGARAN PENDAFTARAN
// Audit read-only: Randori wajib Embu, gender Putra/Putri, komposisi Campuran, dan rule pendaftaran existing.
// MASSKENSHI V81 JURI EMBU BERTINGKAT
// Default global -> per kelas -> per stage -> snapshot partai.
// MASSKENSHI V79 STEP NILAI WASIT SETTINGS
// Kelipatan Nilai Wasit dipindahkan dari Manajemen Jadwal ke Pengaturan Pertandingan.
// MASSKENSHI V78 JUDGE COUNT SETTINGS
// MASSKENSHI V77 SAFE GUARD SETTINGS
// MASSKENSHI V67 EXTENDED EMBU POOL
// MASSKENSHI V60 FIX3 SETTINGS: Randori 3 peserta.
require_once 'auth_check.php';
if (session_status() === PHP_SESSION_NONE) session_start();
require_once 'config.php';
require_once __DIR__ . '/aturan_pool.php';
require_once __DIR__ . '/aturan_sistem_aktif.php';
require_once __DIR__ . '/aturan_juri_embu.php';
require_once __DIR__ . '/klasifikasi_medali_v70.php';
if (is_file(__DIR__ . '/pendaftaran_rules.php')) require_once __DIR__ . '/pendaftaran_rules.php';
// MASSKENSHI V70 AUTO EKSHIBISI

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: login_admin.php');
    exit;
}
if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

// V77: halaman operasional tidak melakukan CREATE/ALTER TABLE saat dibuka.
function mkSettingsTableExists(PDO $pdo, string $table): bool {
    try {
        $st = $pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?");
        $st->execute([$table]);
        return (int)$st->fetchColumn() > 0;
    } catch (Throwable $e) { return false; }
}

function mkSettingsColumnExists(PDO $pdo, string $table, string $column): bool {
    try {
        $st = $pdo->prepare("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?");
        $st->execute([$table, $column]);
        return (int)$st->fetchColumn() > 0;
    } catch (Throwable $e) { return false; }
}

$schemaIssues = [];
foreach (['config_aturan_pertandingan_aktif','drawing_rule_snapshot','master_kelas','pengaturan_sistem','config_jadwal'] as $tbl) {
    if (!mkSettingsTableExists($pdo, $tbl)) $schemaIssues[] = 'Tabel ' . $tbl . ' belum tersedia';
}
foreach (['juara_3_override','status_medali','durasi_override_detik'] as $col) {
    if (!mkSettingsColumnExists($pdo, 'master_kelas', $col)) $schemaIssues[] = 'Kolom master_kelas.' . $col . ' belum tersedia';
}
if (!mkSettingsColumnExists($pdo, 'config_jadwal', 'step_nilai')) {
    $schemaIssues[] = 'Kolom config_jadwal.step_nilai belum tersedia';
}
$schemaReady = empty($schemaIssues);

function angkaPost(string $key, int $default, int $min = 1, int $max = 999): int {
    $v = isset($_POST[$key]) ? (int)$_POST[$key] : $default;
    return max($min, min($max, $v));
}

function waktuPostDetik(string $prefix, int $defaultDetik): int {
    $m = isset($_POST[$prefix . '_menit']) ? (int)$_POST[$prefix . '_menit'] : intdiv($defaultDetik, 60);
    $d = isset($_POST[$prefix . '_detik']) ? (int)$_POST[$prefix . '_detik'] : ($defaultDetik % 60);
    $m = max(0, min(60, $m));
    $d = max(0, min(59, $d));
    return max(0, min(3600, ($m * 60) + $d));
}

// Sistem pertandingan aktif V58.
function sistemRandoriPost(): string {
    $v = mkV58NormalizeSistem((string)($_POST['rule_sistem_randori'] ?? 'Sistem Gugur (Single Elimination)'));
    return in_array($v, ['Sistem Gugur (Single Elimination)', 'Double Eliminasi'], true)
        ? $v : 'Sistem Gugur (Single Elimination)';
}

function randori3SystemPost(): string {
    $v = strtolower(trim((string)($_POST['randori_three_participant_system'] ?? 'gugur')));
    return in_array($v, ['gugur','double_elim','half_competition'], true) ? $v : 'gugur';
}

// V85: cara peserta multi-pool Randori Single Elimination maju ke stage berikutnya.
function randoriPoolAdvanceModePost(): string {
    $v = strtolower(trim((string)($_POST['randori_pool_advance_mode'] ?? 'crossover')));
    return in_array($v, ['crossover','juara_pool'], true) ? $v : 'crossover';
}

function modeEmbuPost(): string {
    $v = strtoupper(trim((string)($_POST['rule_sistem_embu_mode'] ?? 'AUTO_PESERTA')));
    return in_array($v, ['AUTO_PESERTA', 'MANUAL'], true) ? $v : 'AUTO_PESERTA';
}

function sistemEmbuManualPost(): string {
    $v = mkV58NormalizeSistem((string)($_POST['rule_sistem_embu_manual'] ?? 'Babak 1 Babak 2 (Non Pool)'));
    $allowed = ['Babak Penyisihan (Pool)', 'Babak 1 Babak 2 (Non Pool)', 'Double Eliminasi', '1 x Main'];
    return in_array($v, $allowed, true) ? $v : 'Babak 1 Babak 2 (Non Pool)';
}


function mkRegistrationRuleHash(array $cfg): string {
    $p = $cfg['pendaftaran'] ?? [];
    $normalized = [
        'max_nomor_per_atlet' => (int)($p['max_nomor_per_atlet'] ?? 3),
        'randori_wajib_embu' => !empty($p['randori_wajib_embu']) ? 1 : 0,
        'max_berpasangan_per_kontingen_kelas' => (int)($p['max_berpasangan_per_kontingen_kelas'] ?? 1),
        'max_randori_per_kontingen_kelas' => (int)($p['max_randori_per_kontingen_kelas'] ?? 1),
        'max_tandoku_per_kontingen_kelas' => (int)($p['max_tandoku_per_kontingen_kelas'] ?? 1),
    ];
    return hash('sha256', json_encode($normalized, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}

function mkFinalisasiTableExists(PDO $pdo): bool {
    return mkSettingsTableExists($pdo, 'pendaftaran_rule_finalisasi');
}

function mkSyncLegacyJuara3Unlocked(PDO $pdo, array $cfg): void {
    if (!mkSettingsColumnExists($pdo, 'master_kelas', 'juara_3_bersama') ||
        !mkSettingsColumnExists($pdo, 'master_kelas', 'juara_3_override') ||
        !mkSettingsTableExists($pdo, 'drawing_rule_snapshot')) {
        return;
    }
    $sql = "UPDATE master_kelas mk
            LEFT JOIN drawing_rule_snapshot drs ON drs.kelas_id = mk.id
            SET mk.juara_3_bersama = ?
            WHERE LOWER(TRIM(mk.jenis_lomba)) = ?
              AND mk.juara_3_override IS NULL
              AND drs.kelas_id IS NULL";
    $st = $pdo->prepare($sql);
    $st->execute([(int)$cfg['podium']['randori']['juara_3_bersama'], 'randori']);
    $st->execute([(int)$cfg['podium']['embu']['juara_3_bersama'], 'embu']);
}

/* ============================================================
 * V82 - AUDIT PELANGGARAN PENDAFTARAN (READ ONLY)
 * ============================================================ */
function mkAuditNormalizeGender($value): string {
    $v = strtolower(trim((string)$value));
    if (in_array($v, ['putra','l','lk','laki','laki-laki','pria','male','m'], true)) return 'PUTRA';
    if (in_array($v, ['putri','p','pr','perempuan','wanita','female','f'], true)) return 'PUTRI';
    return '';
}

function mkAuditExpectedGender(array $row): string {
    $rule = strtoupper(trim((string)($row['gender_rule'] ?? 'ANY')));
    $enabled = (int)($row['elig_enabled'] ?? 0) === 1;
    $status = strtoupper(trim((string)($row['elig_status'] ?? 'AKTIF')));
    if ($enabled && $status === 'AKTIF' && in_array($rule, ['PUTRA','PUTRI','CAMPURAN'], true)) {
        return $rule;
    }

    $txt = strtolower(trim(
        (string)($row['nama_kategori'] ?? '') . ' ' .
        (string)($row['kategori_tanding'] ?? '') . ' ' .
        (string)($row['kelompok_tanding'] ?? '')
    ));
    if (strpos($txt, 'campuran') !== false || strpos($txt, 'mixed') !== false) return 'CAMPURAN';
    if (strpos($txt, 'putri') !== false) return 'PUTRI';
    if (strpos($txt, 'putra') !== false) return 'PUTRA';
    return 'ANY';
}

function mkAuditJenisLomba(array $row): string {
    $jenis = strtolower(trim((string)($row['jenis_lomba'] ?? '')));
    $txt = strtolower(trim((string)($row['kategori_tanding'] ?? '') . ' ' . (string)($row['nama_kategori'] ?? '')));
    if ($jenis === 'randori' || strpos($txt, 'randori') !== false) return 'RANDORI';
    if ($jenis === 'embu' || strpos($txt, 'embu') !== false ||
        strpos($txt, 'tandoku') !== false || strpos($txt, 'berpasangan') !== false || strpos($txt, 'beregu') !== false) return 'EMBU';
    return strtoupper($jenis ?: 'LAINNYA');
}

function mkAuditTeamSize(array $row): int {
    $txt = strtolower(trim((string)($row['nama_kategori'] ?? '') . ' ' . (string)($row['kategori_tanding'] ?? '')));
    if (strpos($txt, 'berpasangan') !== false) return 2;
    if (strpos($txt, 'beregu') !== false) return max(2, (int)($row['jumlah_atlet'] ?? 6));
    $n = (int)($row['jumlah_atlet'] ?? 1);
    return max(1, $n);
}

function mkAuditAddIssue(array &$issues, array &$dedupe, array $issue): void {
    $key = implode('|', [
        (string)($issue['type'] ?? ''),
        (string)($issue['kontingen_id'] ?? 0),
        (string)($issue['atlet_id'] ?? 0),
        strtolower(trim((string)($issue['kelas'] ?? ''))),
        strtolower(trim((string)($issue['peserta'] ?? ''))),
        strtolower(trim((string)($issue['detail'] ?? '')))
    ]);
    if (isset($dedupe[$key])) return;
    $dedupe[$key] = true;
    $issues[] = $issue;
}

function mkBuildRegistrationAudit(PDO $pdo, array $cfg): array {
    $required = ['pemetaan_by_name','atlet','kontingen','master_kelas'];
    $missing = [];
    foreach ($required as $tbl) if (!mkSettingsTableExists($pdo, $tbl)) $missing[] = $tbl;
    if ($missing) {
        return [
            'ok' => false,
            'message' => 'Audit belum dapat dijalankan. Tabel belum tersedia: ' . implode(', ', $missing),
            'issues' => [],
            'summary' => ['total'=>0,'kontingen'=>0,'randori_tanpa_embu'=>0,'gender'=>0,'campuran'=>0,'rule_lain'=>0],
        ];
    }

    $pendaftaranCfg = (array)($cfg['pendaftaran'] ?? []);
    $randoriWajibEmbu = !empty($pendaftaranCfg['randori_wajib_embu']);

    $hasKelasId = mkSettingsColumnExists($pdo, 'pemetaan_by_name', 'kelas_id');
    $hasEligibility = mkSettingsTableExists($pdo, 'kelas_eligibility_rule');

    // V84: By Number adalah sumber kategori aktif kontingen.
    $hasByNumberV84 = mkSettingsTableExists($pdo, 'pendaftaran_by_number');
    $hasByNumberActiveV84 = $hasByNumberV84
        ? mkSettingsColumnExists($pdo, 'pendaftaran_by_number', 'is_active')
        : false;

    $kelasJoin = $hasKelasId
        ? "LEFT JOIN master_kelas mk
             ON (p.kelas_id IS NOT NULL AND p.kelas_id > 0 AND mk.id = p.kelas_id)
             OR ((p.kelas_id IS NULL OR p.kelas_id = 0)
                 AND LOWER(TRIM(mk.nama_kategori)) = LOWER(TRIM(p.kategori_tanding)))"
        : "LEFT JOIN master_kelas mk
             ON LOWER(TRIM(mk.nama_kategori)) = LOWER(TRIM(p.kategori_tanding))";

    $eligJoin = $hasEligibility ? "LEFT JOIN kelas_eligibility_rule ker ON ker.kelas_id = mk.id" : "";
    $eligSelect = $hasEligibility
        ? "COALESCE(ker.gender_rule,'ANY') AS gender_rule,
           COALESCE(ker.enabled,0) AS elig_enabled,
           COALESCE(ker.status_rule,'AKTIF') AS elig_status"
        : "'ANY' AS gender_rule, 0 AS elig_enabled, 'AKTIF' AS elig_status";

    if ($hasByNumberV84) {
        $activeConditionV84 = $hasByNumberActiveV84
            ? "AND COALESCE(bn.is_active,1)=1"
            : "";

        $activeSelectV84 = "CASE WHEN EXISTS (
                SELECT 1
                FROM pendaftaran_by_number bn
                WHERE bn.kontingen_id = p.kontingen_id
                  AND LOWER(TRIM(bn.kategori_tanding)) = LOWER(TRIM(p.kategori_tanding))
                  $activeConditionV84
            ) THEN 1 ELSE 0 END AS kategori_masih_aktif";
    } else {
        // Database lama tanpa By Number: jangan tandai mapping sebagai orphan.
        $activeSelectV84 = "1 AS kategori_masih_aktif";
    }

    $sql = "SELECT
                p.id AS mapping_id,
                p.kontingen_id,
                p.atlet_id,
                p.kategori_tanding,
                COALESCE(p.nama_komposisi,'') AS nama_komposisi,
                a.nama_lengkap,
                a.jenis_kelamin,
                COALESCE(k.nama_kontingen, CONCAT('Kontingen #', p.kontingen_id)) AS nama_kontingen,
                COALESCE(mk.id,0) AS kelas_id,
                COALESCE(mk.nama_kategori,p.kategori_tanding) AS nama_kategori,
                COALESCE(mk.jenis_lomba,'') AS jenis_lomba,
                COALESCE(mk.kelompok_tanding,'') AS kelompok_tanding,
                COALESCE(mk.jumlah_atlet,1) AS jumlah_atlet,
                $eligSelect,
                $activeSelectV84
            FROM pemetaan_by_name p
            INNER JOIN atlet a ON a.id = p.atlet_id
            LEFT JOIN kontingen k ON k.id = p.kontingen_id
            $kelasJoin
            $eligJoin
            WHERE p.atlet_id IS NOT NULL
            ORDER BY p.kontingen_id ASC, p.kategori_tanding ASC, p.nama_komposisi ASC, p.id ASC";

    try {
        $rows = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        return [
            'ok' => false,
            'message' => 'Gagal membaca data By Name: ' . $e->getMessage(),
            'issues' => [],
            'summary' => ['total'=>0,'kontingen'=>0,'randori_tanpa_embu'=>0,'gender'=>0,'campuran'=>0,'rule_lain'=>0],
        ];
    }

    $issues = [];
    $dedupe = [];
    $athletes = [];
    $mixedNamed = [];
    $mixedLegacy = [];
    $kontingenRows = [];

    foreach ($rows as $row) {
        $kid = (int)$row['kontingen_id'];
        $aid = (int)$row['atlet_id'];
        $kontingenRows[$kid] = (string)$row['nama_kontingen'];

        // V84:
        // Mapping lama yang kategorinya sudah tidak aktif di By Number
        // jangan dipakai untuk audit gender/Randori wajib Embu.
        if ((int)($row['kategori_masih_aktif'] ?? 1) !== 1) {
            mkAuditAddIssue($issues, $dedupe, [
                'type'=>'MAPPING_LAMA','level'=>'warning',
                'kontingen_id'=>$kid,'atlet_id'=>$aid,
                'kontingen'=>(string)$row['nama_kontingen'],
                'peserta'=>(string)$row['nama_lengkap'],
                'kelas'=>trim((string)$row['kategori_tanding']),
                'detail'=>'Mapping By Name lama masih tersimpan, tetapi kelas ini sudah tidak aktif pada By Number. Mapping ini tidak dihitung sebagai pelanggaran gender.',
                'rule'=>'Sinkronisasi By Number → By Name',
            ]);
            continue;
        }

        if (!isset($athletes[$kid][$aid])) {
            $athletes[$kid][$aid] = [
                'nama' => (string)$row['nama_lengkap'],
                'kontingen' => (string)$row['nama_kontingen'],
                'randori' => [],
                'embu' => [],
            ];
        }
        $jenis = mkAuditJenisLomba($row);
        $kelas = trim((string)$row['nama_kategori']);
        if ($jenis === 'RANDORI') $athletes[$kid][$aid]['randori'][$kelas] = true;
        if ($jenis === 'EMBU') $athletes[$kid][$aid]['embu'][$kelas] = true;

        $expected = mkAuditExpectedGender($row);
        $actual = mkAuditNormalizeGender($row['jenis_kelamin'] ?? '');

        if ($expected === 'PUTRA' || $expected === 'PUTRI') {
            if ($actual === '') {
                mkAuditAddIssue($issues, $dedupe, [
                    'type'=>'GENDER_BELUM_JELAS','level'=>'warning',
                    'kontingen_id'=>$kid,'atlet_id'=>$aid,
                    'kontingen'=>(string)$row['nama_kontingen'],
                    'peserta'=>(string)$row['nama_lengkap'],
                    'kelas'=>$kelas,
                    'detail'=>'Jenis kelamin atlet belum dapat dikenali sehingga kesesuaian kelas ' . $expected . ' belum dapat dipastikan.',
                    'rule'=>'Gender kelas ' . $expected,
                ]);
            } elseif ($actual !== $expected) {
                mkAuditAddIssue($issues, $dedupe, [
                    'type'=>'SALAH_GENDER','level'=>'error',
                    'kontingen_id'=>$kid,'atlet_id'=>$aid,
                    'kontingen'=>(string)$row['nama_kontingen'],
                    'peserta'=>(string)$row['nama_lengkap'],
                    'kelas'=>$kelas,
                    'detail'=>'Atlet ' . $actual . ' terdaftar pada kelas ' . $expected . '.',
                    'rule'=>'Kesesuaian gender kelas',
                ]);
            }
        }

        if ($expected === 'CAMPURAN') {
            $comp = trim((string)($row['nama_komposisi'] ?? ''));
            $base = $kid . '|' . strtolower($kelas);
            if ($comp !== '') {
                $gk = $base . '|named|' . strtolower($comp);
                $mixedNamed[$gk]['meta'] = $row;
                $mixedNamed[$gk]['rows'][] = $row;
            } else {
                $mixedLegacy[$base]['meta'] = $row;
                $mixedLegacy[$base]['rows'][] = $row;
            }
        }
    }

    // Aturan Randori wajib minimal 1 nomor Embu.
    if ($randoriWajibEmbu) {
        foreach ($athletes as $kid => $byAth) {
            foreach ($byAth as $aid => $a) {
                if (!empty($a['randori']) && empty($a['embu'])) {
                    mkAuditAddIssue($issues, $dedupe, [
                        'type'=>'RANDORI_TANPA_EMBU','level'=>'error',
                        'kontingen_id'=>(int)$kid,'atlet_id'=>(int)$aid,
                        'kontingen'=>(string)$a['kontingen'],
                        'peserta'=>(string)$a['nama'],
                        'kelas'=>implode(', ', array_keys($a['randori'])),
                        'detail'=>'Mengikuti Randori tetapi belum terdaftar pada minimal 1 nomor Embu.',
                        'rule'=>'Randori wajib mengikuti minimal 1 nomor Embu',
                    ]);
                }
            }
        }
    }

    $checkMixedGroup = static function(array $group, string $label) use (&$issues, &$dedupe): void {
        if (empty($group['rows'])) return;
        $rowsG = array_values($group['rows']);
        $meta = $group['meta'] ?? $rowsG[0];
        $seen = [];
        $names = [];
        foreach ($rowsG as $r) {
            $g = mkAuditNormalizeGender($r['jenis_kelamin'] ?? '');
            if ($g !== '') $seen[$g] = true;
            $names[] = (string)($r['nama_lengkap'] ?? 'Atlet');
        }
        if (!empty($seen['PUTRA']) && !empty($seen['PUTRI'])) return;

        $known = !empty($seen['PUTRA']) ? 'seluruhnya PUTRA' : (!empty($seen['PUTRI']) ? 'seluruhnya PUTRI' : 'gender belum dikenali');
        mkAuditAddIssue($issues, $dedupe, [
            'type'=>'CAMPURAN_TIDAK_VALID',
            'level'=>empty($seen) ? 'warning' : 'error',
            'kontingen_id'=>(int)($meta['kontingen_id'] ?? 0),
            'atlet_id'=>0,
            'kontingen'=>(string)($meta['nama_kontingen'] ?? '-'),
            'peserta'=>implode(' + ', $names),
            'kelas'=>(string)($meta['nama_kategori'] ?? $meta['kategori_tanding'] ?? '-'),
            'detail'=>$label . ' pada kelas Campuran ' . $known . '; komposisi harus memiliki Putra dan Putri.',
            'rule'=>'Komposisi kelas Campuran',
        ]);
    };

    foreach ($mixedNamed as $group) $checkMixedGroup($group, 'Pasangan/regu');

    // Data legacy tanpa nama_komposisi dibagi per ukuran peserta/tim agar tidak
    // salah menganggap seluruh kontingen sebagai satu pasangan/regu.
    foreach ($mixedLegacy as $base => $group) {
        $meta = $group['meta'] ?? [];
        $size = max(2, mkAuditTeamSize($meta));
        $chunks = array_chunk(array_values($group['rows'] ?? []), $size);
        foreach ($chunks as $idx => $chunk) {
            $checkMixedGroup(['meta'=>$meta,'rows'=>$chunk], 'Entri ' . ($idx + 1));
        }
    }

    // Sertakan rule engine pendaftaran existing agar audit tidak hanya gender/Randori.
    if (function_exists('mkRegAuditKontingen')) {
        foreach ($kontingenRows as $kid => $namaKontingen) {
            try {
                $existing = mkRegAuditKontingen($pdo, (int)$kid);
                foreach ((array)($existing['issues'] ?? []) as $msg) {
                    $msg = trim((string)$msg);
                    if ($msg === '') continue;
                    $low = strtolower($msg);
                    // Sudah disajikan lebih rinci oleh audit V82.
                    if (strpos($low, 'mengikuti randori tetapi belum mengikuti minimal 1 nomor embu') !== false) continue;
                    if (strpos($low, 'kelas campuran harus memiliki komposisi putra dan putri') !== false) continue;

                    mkAuditAddIssue($issues, $dedupe, [
                        'type'=>'RULE_PENDAFTARAN','level'=>'error',
                        'kontingen_id'=>(int)$kid,'atlet_id'=>0,
                        'kontingen'=>(string)$namaKontingen,
                        'peserta'=>'-',
                        'kelas'=>'-',
                        'detail'=>$msg,
                        'rule'=>'Rule engine pendaftaran MassKenshi',
                    ]);
                }
            } catch (Throwable $e) {
                mkAuditAddIssue($issues, $dedupe, [
                    'type'=>'AUDIT_RULE_GAGAL','level'=>'warning',
                    'kontingen_id'=>(int)$kid,'atlet_id'=>0,
                    'kontingen'=>(string)$namaKontingen,
                    'peserta'=>'-','kelas'=>'-',
                    'detail'=>'Rule engine tidak dapat diaudit: ' . $e->getMessage(),
                    'rule'=>'Audit sistem',
                ]);
            }
        }
    }

    // Status finalisasi per kontingen, hanya informatif.
    $finalisasi = [];
    if (mkFinalisasiTableExists($pdo)) {
        try {
            $st = $pdo->query("SELECT kontingen_id,status,finalized_at FROM pendaftaran_rule_finalisasi");
            foreach (($st ? $st->fetchAll(PDO::FETCH_ASSOC) : []) as $fr) {
                $finalisasi[(int)$fr['kontingen_id']] = [
                    'status'=>(string)($fr['status'] ?? 'DRAFT'),
                    'finalized_at'=>$fr['finalized_at'] ?? null,
                ];
            }
        } catch (Throwable $e) {}
    }

    usort($issues, static function($a,$b){
        $la = (($a['level'] ?? '') === 'error') ? 0 : 1;
        $lb = (($b['level'] ?? '') === 'error') ? 0 : 1;
        if ($la !== $lb) return $la <=> $lb;
        $k = strcasecmp((string)($a['kontingen'] ?? ''), (string)($b['kontingen'] ?? ''));
        if ($k !== 0) return $k;
        return strcasecmp((string)($a['kelas'] ?? ''), (string)($b['kelas'] ?? ''));
    });

    $affected = [];
    $summary = [
        'total'=>count($issues),
        'error'=>0,
        'warning'=>0,
        'kontingen'=>0,
        'randori_tanpa_embu'=>0,
        'gender'=>0,
        'campuran'=>0,
        'rule_lain'=>0,
    ];
    foreach ($issues as $is) {
        if (($is['level'] ?? '') === 'warning') $summary['warning']++; else $summary['error']++;
        if ((int)($is['kontingen_id'] ?? 0) > 0) $affected[(int)$is['kontingen_id']] = true;
        $type = (string)($is['type'] ?? '');
        if ($type === 'RANDORI_TANPA_EMBU') $summary['randori_tanpa_embu']++;
        elseif ($type === 'SALAH_GENDER' || $type === 'GENDER_BELUM_JELAS') $summary['gender']++;
        elseif ($type === 'CAMPURAN_TIDAK_VALID') $summary['campuran']++;
        else $summary['rule_lain']++;
    }
    $summary['kontingen'] = count($affected);

    return [
        'ok'=>true,
        'generated_at'=>date('Y-m-d H:i:s'),
        'rule_randori_wajib_embu'=>$randoriWajibEmbu ? 1 : 0,
        'jumlah_mapping'=>count($rows),
        'jumlah_kontingen'=>count($kontingenRows),
        'summary'=>$summary,
        'issues'=>$issues,
        'finalisasi'=>$finalisasi,
    ];
}

// Endpoint read-only; tidak mengubah data pendaftaran.
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['ajax_audit_pendaftaran'])) {
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    try {
        $auditCfg = mkNormalisasiConfigAturan(mkLoadAturanAktif($pdo));
        echo json_encode(
            mkBuildRegistrationAudit($pdo, $auditCfg),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode([
            'ok'=>false,
            'message'=>'Audit pendaftaran gagal: ' . $e->getMessage(),
            'issues'=>[],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$schemaReady) {
        $_SESSION['notif_pesan'] = 'Struktur database Pengaturan Pertandingan belum siap. Jalankan installer V77 terlebih dahulu.';
        $_SESSION['notif_tipe'] = 'gagal';
        header('Location: pengaturan_pertandingan.php');
        exit;
    }

    $csrf = (string)($_POST['csrf_token'] ?? '');
    if (!$csrf || !hash_equals((string)($_SESSION['csrf_token'] ?? ''), $csrf)) {
        $_SESSION['notif_pesan'] = 'Token keamanan tidak valid.';
        $_SESSION['notif_tipe'] = 'gagal';
        header('Location: pengaturan_pertandingan.php');
        exit;
    }

    $action = (string)($_POST['action'] ?? 'save');
    if (!in_array($action, ['save','reset_default'], true)) {
        $_SESSION['notif_pesan'] = 'Aksi pengaturan tidak dikenali.';
        $_SESSION['notif_tipe'] = 'gagal';
        header('Location: pengaturan_pertandingan.php');
        exit;
    }

    $oldCfg = mkNormalisasiConfigAturan(mkLoadAturanAktif($pdo));
    $oldRegistrationHash = mkRegistrationRuleHash($oldCfg);
    $v70NewCfg = null;
    $ownTransaction = false;

    try {
        if ($action === 'reset_default') {
            $cfg = mkConfigAturanDefault();
            $cfg['version'] = 58;
            $cfg['sistem'] = [
                'randori' => 'Sistem Gugur (Single Elimination)',
                'embu_mode' => 'AUTO_PESERTA',
                'embu_manual' => 'Babak 1 Babak 2 (Non Pool)',
            ];
            if (function_exists('v70DefaultConfig')) $v70NewCfg = v70DefaultConfig();
            $stepNilaiWasitPost = 0.5;
        } else {
            $r1 = angkaPost('randori_max_1', 8);
            $r2 = angkaPost('randori_max_2', 16);
            $r3 = angkaPost('randori_max_3', 32);
            if (!($r1 < $r2 && $r2 < $r3)) throw new RuntimeException('Batas peserta Randori harus berurutan naik.');

            $e0 = angkaPost('embu_non_pool_max', 9);
            $e1 = angkaPost('embu_max_1', 18);
            $e2 = angkaPost('embu_max_2', 27);
            $e3 = angkaPost('embu_max_3', 36);
            if (!($e0 < $e1 && $e1 < $e2 && $e2 < $e3)) throw new RuntimeException('Batas peserta Embu harus berurutan naik.');

            $cfg = [
                'version' => 58,
                'sistem' => [
                    'randori' => sistemRandoriPost(),
                    'embu_mode' => modeEmbuPost(),
                    'embu_manual' => sistemEmbuManualPost(),
                ],
                'podium' => [
                    'randori' => ['juara_3_bersama' => !empty($_POST['juara_3_randori']) ? 1 : 0],
                    'embu' => ['juara_3_bersama' => !empty($_POST['juara_3_embu']) ? 1 : 0],
                ],
                'pendaftaran' => [
                    'max_nomor_per_atlet' => angkaPost('max_nomor_per_atlet', 3, 1, 99),
                    'randori_wajib_embu' => !empty($_POST['randori_wajib_embu']) ? 1 : 0,
                    'max_berpasangan_per_kontingen_kelas' => isset($_POST['max_berpasangan_per_kontingen_kelas']) ? max(0, min(99, (int)$_POST['max_berpasangan_per_kontingen_kelas'])) : 1,
                    'max_randori_per_kontingen_kelas' => isset($_POST['max_randori_per_kontingen_kelas']) ? max(0, min(99, (int)$_POST['max_randori_per_kontingen_kelas'])) : 1,
                    'max_tandoku_per_kontingen_kelas' => isset($_POST['max_tandoku_per_kontingen_kelas']) ? max(0, min(99, (int)$_POST['max_tandoku_per_kontingen_kelas'])) : 1,
                ],
                'randori' => [
                    'three_participant_system' => randori3SystemPost(),
                    // V85: hanya dipakai Single Elimination ketika jumlah pool > 1.
                    'pool_advance_mode' => randoriPoolAdvanceModePost(),
                    'ranges' => [
                        ['max' => $r1, 'pools' => angkaPost('randori_pool_1', 1, 1, 8)],
                        ['max' => $r2, 'pools' => angkaPost('randori_pool_2', 2, 1, 8)],
                        ['max' => $r3, 'pools' => angkaPost('randori_pool_3', 4, 1, 8)],
                    ],
                ],
                'waktu' => [
                    'randori' => [
                        'durasi_detik' => max(10, waktuPostDetik('waktu_randori', 120)),
                    ],
                    'embu' => [
                        'berpasangan' => [
                            'min_detik' => waktuPostDetik('waktu_embu_berpasangan_min', 90),
                            'max_detik' => waktuPostDetik('waktu_embu_berpasangan_max', 120),
                            'denda_poin' => max(0.0, min(100.0, (float)($_POST['denda_embu_berpasangan'] ?? 5.0))),
                        ],
                        'beregu' => [
                            'min_detik' => waktuPostDetik('waktu_embu_beregu_min', 90),
                            'max_detik' => waktuPostDetik('waktu_embu_beregu_max', 120),
                            'denda_poin' => max(0.0, min(100.0, (float)($_POST['denda_embu_beregu'] ?? 5.0))),
                        ],
                        'tandoku' => [
                            'min_detik' => waktuPostDetik('waktu_embu_tandoku_min', 90),
                            'max_detik' => waktuPostDetik('waktu_embu_tandoku_max', 120),
                            'denda_poin' => max(0.0, min(100.0, (float)($_POST['denda_embu_tandoku'] ?? 5.0))),
                        ],
                        'lainnya' => [
                            'min_detik' => waktuPostDetik('waktu_embu_lainnya_min', 90),
                            'max_detik' => waktuPostDetik('waktu_embu_lainnya_max', 120),
                            'denda_poin' => max(0.0, min(100.0, (float)($_POST['denda_embu_lainnya'] ?? 5.0))),
                        ],
                    ],
                ],
                'embu' => [
                    'non_pool_max' => $e0,
                    'ranges' => [
                        ['max' => $e1, 'pools' => angkaPost('embu_pool_1', 2, 2, 8), 'lolos_per_pool' => angkaPost('embu_lolos_1', 4, 1, 32)],
                        ['max' => $e2, 'pools' => angkaPost('embu_pool_2', 3, 2, 8), 'lolos_per_pool' => angkaPost('embu_lolos_2', 3, 1, 32)],
                        ['max' => $e3, 'pools' => angkaPost('embu_pool_3', 4, 2, 8), 'lolos_per_pool' => angkaPost('embu_lolos_3', 2, 1, 32)],
                    ],
                ],
            ];
            foreach (['berpasangan','beregu','tandoku','lainnya'] as $tipeWaktu) {
                if ((int)$cfg['waktu']['embu'][$tipeWaktu]['min_detik'] > (int)$cfg['waktu']['embu'][$tipeWaktu]['max_detik']) {
                    throw new RuntimeException('Batas waktu minimum Embu ' . ucfirst($tipeWaktu) . ' tidak boleh melebihi batas maksimum.');
                }
            }
            // V79: Kelipatan Nilai Wasit authoritative dari Pengaturan Pertandingan.
            $stepNilaiWasitPost = isset($_POST['step_nilai_wasit']) ? (float)$_POST['step_nilai_wasit'] : 0.5;
            if (!in_array($stepNilaiWasitPost, [0.5, 1.0], true)) $stepNilaiWasitPost = 0.5;

            $v70NewCfg = [
                'auto_eksibisi' => !empty($_POST['v70_auto_eksibisi']) ? 1 : 0,
                'min_resmi' => [
                    'randori'=>angkaPost('v70_min_randori',5,1,999),
                    'embu_tandoku'=>angkaPost('v70_min_tandoku',1,1,999),
                    'embu_berpasangan'=>angkaPost('v70_min_berpasangan',5,1,999),
                    'embu_beregu'=>angkaPost('v70_min_beregu',5,1,999),
                    'embu_lainnya'=>angkaPost('v70_min_lainnya',1,1,999),
                ]
            ];

            $cfg = mkNormalisasiConfigAturan($cfg);
        }

        $cfg = mkNormalisasiConfigAturan($cfg);
        $newRegistrationHash = mkRegistrationRuleHash($cfg);
        $registrationChanged = !hash_equals($oldRegistrationHash, $newRegistrationHash);

        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
            $ownTransaction = true;
        }

        $json = json_encode($cfg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) throw new RuntimeException('Konfigurasi gagal diserialisasi.');
        $st = $pdo->prepare("INSERT INTO config_aturan_pertandingan_aktif (id, config_json) VALUES (1, ?) ON DUPLICATE KEY UPDATE config_json = VALUES(config_json), updated_at = CURRENT_TIMESTAMP");
        $st->execute([$json]);

        // V79: storage tetap config_jadwal.step_nilai agar modul scoring existing tetap kompatibel.
        $stStepNilai = $pdo->prepare("UPDATE config_jadwal SET step_nilai=? WHERE id=1");
        $stStepNilai->execute([$stepNilaiWasitPost]);

        // Sinkronkan sistem aktif V58 ke pengaturan_sistem agar Manajemen Kelas dan Drawing
        // dapat membaca satu sumber yang sama melalui aturan_sistem_aktif.php.
        $sistemCfg = $cfg['sistem'] ?? [
            'randori' => 'Sistem Gugur (Single Elimination)',
            'embu_mode' => 'AUTO_PESERTA',
            'embu_manual' => 'Babak 1 Babak 2 (Non Pool)',
        ];
        mkV58SetSetting($pdo, 'rule_sistem_randori', (string)$sistemCfg['randori']);
        mkV58SetSetting($pdo, 'rule_sistem_embu_mode', (string)$sistemCfg['embu_mode']);
        mkV58SetSetting($pdo, 'rule_sistem_embu_manual', (string)$sistemCfg['embu_manual']);

        // V78: jumlah juri Embu authoritative.
        $jumlahJuriEmbuPost = isset($_POST['jumlah_juri_embu']) ? (int)$_POST['jumlah_juri_embu'] : 5;
        if (!in_array($jumlahJuriEmbuPost, [3,5], true)) $jumlahJuriEmbuPost = 5;
        mkV58SetSetting($pdo, 'jumlah_juri_embu', (string)$jumlahJuriEmbuPost);

        // V81: override Juri Embu per kelas + stage.
        // Global di atas tetap fallback kompatibel semua modul lama.
        if (mkJuriEmbuTablesReady($pdo)) {
            if ($action === 'reset_default') {
                $pdo->exec("DELETE FROM config_juri_embu_kelas");
                // Snapshot historis TIDAK dihapus.
            } else {
                $postedJuriKelas = $_POST['juri_embu_kelas'] ?? [];
                if (is_array($postedJuriKelas)) {
                    $stUpJuri = $pdo->prepare("
                        INSERT INTO config_juri_embu_kelas
                            (kelas_id,default_juri,pool_juri,semifinal_juri,final_juri)
                        VALUES (?,?,?,?,?)
                        ON DUPLICATE KEY UPDATE
                            default_juri=VALUES(default_juri),
                            pool_juri=VALUES(pool_juri),
                            semifinal_juri=VALUES(semifinal_juri),
                            final_juri=VALUES(final_juri)
                    ");
                    $stDelJuri = $pdo->prepare("DELETE FROM config_juri_embu_kelas WHERE kelas_id=?");

                    $cleanJuri = static function($v) {
                        $n = (int)$v;
                        return in_array($n,[3,5],true) ? $n : null;
                    };

                    foreach ($postedJuriKelas as $kelasIdJuri => $rowJuri) {
                        $kidJuri = (int)$kelasIdJuri;
                        if ($kidJuri <= 0 || !is_array($rowJuri)) continue;

                        $d = $cleanJuri($rowJuri['default'] ?? null);
                        $p = $cleanJuri($rowJuri['pool'] ?? null);
                        $s = $cleanJuri($rowJuri['semifinal'] ?? null);
                        $f = $cleanJuri($rowJuri['final'] ?? null);

                        if ($d===null && $p===null && $s===null && $f===null) {
                            $stDelJuri->execute([$kidJuri]);
                        } else {
                            $stUpJuri->execute([$kidJuri,$d,$p,$s,$f]);
                        }
                    }
                }
            }
        }

        if ($v70NewCfg !== null && function_exists('v70SaveConfig')) {
            v70SaveConfig($pdo, $v70NewCfg);
        }

        // Finalisasi kontingen hanya dibatalkan bila aturan PENDAFTARAN benar-benar berubah.
        if ($registrationChanged && mkFinalisasiTableExists($pdo)) {
            $pdo->exec("UPDATE pendaftaran_rule_finalisasi SET status='DRAFT', config_hash=NULL, finalized_at=NULL");
        }

        // Kolom legacy hanya disinkronkan untuk kelas yang BELUM mempunyai snapshot drawing.
        mkSyncLegacyJuara3Unlocked($pdo, $cfg);

        if ($ownTransaction && $pdo->inTransaction()) {
            $pdo->commit();
        }
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

        $_SESSION['notif_pesan'] = $action === 'reset_default'
            ? 'Pengaturan pertandingan dikembalikan ke default.'
            : 'Pengaturan pertandingan aktif berhasil disimpan dan akan dipakai oleh drawing berikutnya.';
        $_SESSION['notif_tipe'] = 'sukses';
    } catch (Throwable $e) {
        if ($ownTransaction && $pdo->inTransaction()) {
            try { $pdo->rollBack(); } catch (Throwable $ignore) {}
        }
        error_log('[pengaturan_pertandingan V77] ' . $e->getMessage());
        $_SESSION['notif_pesan'] = 'Pengaturan gagal disimpan. Tidak ada perubahan parsial yang dipertahankan.';
        $_SESSION['notif_tipe'] = 'gagal';
    }
    header('Location: pengaturan_pertandingan.php');
    exit;
}

$config = mkLoadAturanAktif($pdo);
$r = $config['randori']['ranges'];
$randoriThreeParticipantSystem = mkRandori3ParticipantSystem($config);

// V85: default CROSSOVER untuk config lama yang belum memiliki field ini.
$randoriPoolAdvanceMode = strtolower(trim((string)($config['randori']['pool_advance_mode'] ?? 'crossover')));
if (!in_array($randoriPoolAdvanceMode, ['crossover','juara_pool'], true)) {
    $randoriPoolAdvanceMode = 'crossover';
}

$e = $config['embu']['ranges'];
$waktu = $config['waktu'];
$podium = $config['podium'];
$pendaftaran = $config['pendaftaran'] ?? mkConfigAturanDefault()['pendaftaran'];
$v70cfg = function_exists('v70LoadConfig') ? v70LoadConfig($pdo) : v70DefaultConfig();

$stepNilaiWasit = 0.5;
try {
    $stStepNilai = $pdo->query("SELECT step_nilai FROM config_jadwal WHERE id=1 LIMIT 1");
    $sv = (float)($stStepNilai ? $stStepNilai->fetchColumn() : 0.5);
    if (in_array($sv, [0.5, 1.0], true)) $stepNilaiWasit = $sv;
} catch (Throwable $e) {
    $stepNilaiWasit = 0.5;
}

// V78: jumlah juri Embu authoritative (3 atau 5).
$jumlahJuriEmbu = 5;
try {
    $stJuri = $pdo->prepare("SELECT setting_value FROM pengaturan_sistem WHERE setting_key='jumlah_juri_embu' LIMIT 1");
    $stJuri->execute();
    $vj = (int)($stJuri->fetchColumn() ?: 5);
    if (in_array($vj, [3,5], true)) $jumlahJuriEmbu = $vj;
} catch (Throwable $e) {
    $jumlahJuriEmbu = 5;
}

// V81: daftar kelas Embu + konfigurasi 3/5 Juri per stage.
$juriEmbuTablesReady = mkJuriEmbuTablesReady($pdo);
$kelasEmbuJuri = [];
$juriEmbuOverrideMap = [];

try {
    $stKelasJuri = $pdo->query("
        SELECT id,nama_kategori,jenis_lomba,sistem_pertandingan
        FROM master_kelas
        WHERE LOWER(COALESCE(jenis_lomba,''))='embu'
           OR LOWER(COALESCE(nama_kategori,'')) LIKE '%embu%'
        ORDER BY nama_kategori ASC
    ");
    $kelasEmbuJuri = $stKelasJuri ? $stKelasJuri->fetchAll(PDO::FETCH_ASSOC) : [];
} catch (Throwable $e) {
    $kelasEmbuJuri = [];
}

if ($juriEmbuTablesReady) {
    try {
        $stOvJuri = $pdo->query("
            SELECT kelas_id,default_juri,pool_juri,semifinal_juri,final_juri
            FROM config_juri_embu_kelas
        ");
        foreach (($stOvJuri ? $stOvJuri->fetchAll(PDO::FETCH_ASSOC) : []) as $ovJuri) {
            $juriEmbuOverrideMap[(int)$ovJuri['kelas_id']] = $ovJuri;
        }
    } catch (Throwable $e) {}
}

// Sistem aktif V58. Prioritaskan nilai pada config utama, lalu fallback helper/legacy.
$sistemConfig = $config['sistem'] ?? [];
$sistemRandoriAktif = mkV58NormalizeSistem((string)($sistemConfig['randori'] ?? mkV58GetRandoriDefault($pdo)));
$modeEmbuAktif = strtoupper(trim((string)($sistemConfig['embu_mode'] ?? mkV58GetEmbuMode($pdo))));
if (!in_array($modeEmbuAktif, ['AUTO_PESERTA','MANUAL'], true)) $modeEmbuAktif = 'AUTO_PESERTA';
$sistemEmbuManualAktif = mkV58NormalizeSistem((string)($sistemConfig['embu_manual'] ?? mkV58GetEmbuManualDefault($pdo)));

$updatedAt = null;
try {
    $st = $pdo->query("SELECT updated_at FROM config_aturan_pertandingan_aktif WHERE id = 1");
    $updatedAt = $st ? $st->fetchColumn() : null;
} catch (Throwable $ignore) {}
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Pengaturan Pertandingan Aktif - MassKenshi</title>
<script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-slate-950 text-slate-200 min-h-screen flex">
<div class="hidden md:block"><?php include 'sidebar.php'; ?></div>
<main class="flex-1 p-4 sm:p-6 lg:p-8 max-w-7xl mx-auto w-full">
    <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4 border-b border-slate-800 pb-5 mb-6">
        <div>
            <h1 class="text-2xl font-black text-white">Pengaturan Pertandingan Aktif</h1>
            <p class="text-sm text-slate-400 mt-1">Atur sekali di awal kejuaraan. Untuk kejuaraan berikutnya, cukup ubah kembali halaman ini.</p>
        </div>
        <a href="manajemen_kelas.php" class="inline-flex justify-center rounded-xl border border-slate-700 bg-slate-900 px-4 py-2.5 text-xs font-bold hover:bg-slate-800">← Kembali ke Manajemen Kelas</a>
    </div>

    <?php if(isset($_SESSION['notif_pesan'])): ?>
    <div class="mb-5 rounded-xl border p-4 text-sm <?= ($_SESSION['notif_tipe'] ?? '') === 'sukses' ? 'border-emerald-800 bg-emerald-950/40 text-emerald-300' : 'border-red-800 bg-red-950/40 text-red-300' ?>">
        <?= htmlspecialchars((string)$_SESSION['notif_pesan']) ?>
    </div>
    <?php unset($_SESSION['notif_pesan'], $_SESSION['notif_tipe']); endif; ?>

    <?php if(!$schemaReady): ?>
    <div class="mb-5 rounded-xl border border-amber-800 bg-amber-950/30 p-4 text-sm text-amber-200">
        <b>Struktur V77 belum siap.</b> Halaman ini tidak melakukan migrasi database otomatis.
        Jalankan <a href="install_pengaturan_pertandingan_v77.php" class="underline font-black text-amber-100">Installer V77</a> sekali sebagai Admin.
        <div class="mt-2 text-xs text-amber-300"><?= htmlspecialchars(implode(' · ', $schemaIssues), ENT_QUOTES, 'UTF-8') ?></div>
    </div>
    <?php endif; ?>

    <div class="mb-6 rounded-2xl border border-cyan-900/60 bg-cyan-950/20 p-5">
        <div class="font-black text-cyan-300 uppercase tracking-wider text-xs">Cara Kerja</div>
        <p class="mt-2 text-sm leading-relaxed text-slate-300">Konfigurasi ini adalah <b class="text-white">satu-satunya aturan aktif</b>. Tidak ada daftar profil kejuaraan. Setelah drawing suatu kelas dikunci, MassKenshi menyimpan snapshot aturan yang dipakai kelas tersebut sehingga perubahan untuk kejuaraan berikutnya tidak mengubah hasil lama.</p>
        <?php if($updatedAt): ?><div class="mt-2 text-[11px] text-slate-500">Terakhir diperbarui: <?= htmlspecialchars((string)$updatedAt) ?></div><?php endif; ?>
    </div>

    <form method="post" class="space-y-6">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
        <input type="hidden" name="action" value="save">

        <!-- SISTEM PERTANDINGAN AKTIF V58 -->
        <section class="rounded-2xl border border-indigo-900/60 bg-slate-900/70 p-5 sm:p-6">
            <div class="mb-5">
                <div class="flex flex-wrap items-center gap-2">
                    <h2 class="font-black text-indigo-300">SISTEM PERTANDINGAN AKTIF</h2>
                    <span class="rounded-lg border border-emerald-800 bg-emerald-950/40 px-2.5 py-1 text-[9px] font-black uppercase tracking-widest text-emerald-300">Default Kejuaraan</span>
                </div>
                <p class="text-xs text-slate-400 mt-1.5">Menjadi sumber utama untuk kelas dengan mode FOLLOW. Kelas tertentu tetap dapat memakai Override Khusus Kelas. Setelah drawing dikunci, snapshot aturan kelas tidak berubah walaupun pengaturan aktif diganti.</p>
            </div>

            <div class="grid grid-cols-1 xl:grid-cols-2 gap-5">
                <div class="rounded-2xl border border-blue-900/50 bg-blue-950/20 p-4 sm:p-5">
                    <div class="mb-4">
                        <div class="text-[10px] font-black uppercase tracking-[0.18em] text-blue-400">Randori</div>
                        <h3 class="mt-1 text-base font-black text-white">Sistem Utama Randori</h3>
                        <p class="mt-1 text-[11px] text-slate-500">Berlaku untuk semua kelas Randori yang mengikuti aturan aktif.</p>
                    </div>
                    <label class="block text-[10px] font-black uppercase tracking-wider text-slate-500 mb-2">Sistem pertandingan</label>
                    <select name="rule_sistem_randori" id="ruleSistemRandori" class="w-full rounded-xl border border-slate-700 bg-slate-950 px-4 py-3 text-sm font-bold text-white focus:border-blue-500 focus:outline-none">
                        <option value="Sistem Gugur (Single Elimination)" <?= $sistemRandoriAktif === 'Sistem Gugur (Single Elimination)' ? 'selected' : '' ?>>Sistem Gugur (Single Elimination)</option>
                        <option value="Double Eliminasi" <?= $sistemRandoriAktif === 'Double Eliminasi' ? 'selected' : '' ?>>Double Eliminasi</option>
                    </select>

                    <!-- V85: hanya relevan untuk Single Elimination multi-pool -->
                    <div id="randoriPoolAdvanceWrap"
                         class="<?= $sistemRandoriAktif === 'Sistem Gugur (Single Elimination)' ? '' : 'hidden' ?> mt-4 rounded-xl border border-cyan-900/50 bg-slate-950/55 p-4">
                        <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                            <div>
                                <div class="text-[10px] font-black uppercase tracking-[0.16em] text-cyan-400">
                                    Kelolosan Antar Pool
                                </div>
                                <div class="mt-1 text-sm font-black text-white">
                                    Jika Single Elimination terbagi menjadi beberapa Pool
                                </div>
                            </div>
                            <span class="rounded-lg border border-cyan-800 bg-cyan-950/30 px-2.5 py-1 text-[9px] font-black text-cyan-300">
                                V85
                            </span>
                        </div>

                        <div class="grid gap-3">
                            <label class="cursor-pointer rounded-xl border p-3 transition
                                <?= $randoriPoolAdvanceMode === 'crossover'
                                    ? 'border-blue-600 bg-blue-950/35'
                                    : 'border-slate-800 bg-slate-950/40' ?>">
                                <div class="flex items-start gap-3">
                                    <input type="radio"
                                           name="randori_pool_advance_mode"
                                           value="crossover"
                                           <?= $randoriPoolAdvanceMode === 'crossover' ? 'checked' : '' ?>
                                           class="mt-1 h-4 w-4 accent-blue-600">
                                    <div>
                                        <div class="font-black text-white">CROSSOVER — Juara + Runner-up Pool</div>
                                        <div class="mt-1 text-[11px] leading-relaxed text-slate-400">
                                            <b>2 Pool:</b> A1 vs B2 dan B1 vs A2 → Grand Final.
                                            <br><b>4 Pool:</b> A1 vs D2, B1 vs C2, C1 vs B2, D1 vs A2 → Semifinal → Grand Final.
                                        </div>
                                    </div>
                                </div>
                            </label>

                            <label class="cursor-pointer rounded-xl border p-3 transition
                                <?= $randoriPoolAdvanceMode === 'juara_pool'
                                    ? 'border-emerald-600 bg-emerald-950/30'
                                    : 'border-slate-800 bg-slate-950/40' ?>">
                                <div class="flex items-start gap-3">
                                    <input type="radio"
                                           name="randori_pool_advance_mode"
                                           value="juara_pool"
                                           <?= $randoriPoolAdvanceMode === 'juara_pool' ? 'checked' : '' ?>
                                           class="mt-1 h-4 w-4 accent-emerald-600">
                                    <div>
                                        <div class="font-black text-white">TANPA CROSSOVER — Hanya Juara Pool</div>
                                        <div class="mt-1 text-[11px] leading-relaxed text-slate-400">
                                            Runner-up berhenti di Pool.
                                            <br><b>2 Pool:</b> A1 vs B1 langsung Grand Final.
                                            <br><b>4 Pool:</b> A1 vs D1 dan B1 vs C1 di Semifinal → Grand Final.
                                        </div>
                                    </div>
                                </div>
                            </label>
                        </div>

                        <div class="mt-3 rounded-lg border border-amber-900/50 bg-amber-950/20 px-3 py-2 text-[10px] leading-relaxed text-amber-200">
                            <b>Catatan:</b> pilihan ini tidak mengubah Double Eliminasi.
                            Setelah drawing kelas dikunci, mode yang dipakai ikut tersimpan pada snapshot aturan kelas.
                        </div>
                    </div>
                </div>

                <div class="rounded-2xl border border-purple-900/50 bg-purple-950/20 p-4 sm:p-5">
                    <div class="mb-4">
                        <div class="text-[10px] font-black uppercase tracking-[0.18em] text-purple-400">Embu</div>
                        <h3 class="mt-1 text-base font-black text-white">Cara Menentukan Sistem Embu</h3>
                        <p class="mt-1 text-[11px] text-slate-500">Disarankan otomatis berdasarkan jumlah peserta kelas.</p>
                    </div>

                    <label class="block text-[10px] font-black uppercase tracking-wider text-slate-500 mb-2">Mode Embu</label>
                    <select name="rule_sistem_embu_mode" id="ruleSistemEmbuMode" class="w-full rounded-xl border border-slate-700 bg-slate-950 px-4 py-3 text-sm font-bold text-white focus:border-purple-500 focus:outline-none">
                        <option value="AUTO_PESERTA" <?= $modeEmbuAktif === 'AUTO_PESERTA' ? 'selected' : '' ?>>Otomatis berdasarkan jumlah peserta</option>
                        <option value="MANUAL" <?= $modeEmbuAktif === 'MANUAL' ? 'selected' : '' ?>>Gunakan satu sistem manual</option>
                    </select>

                    <div id="embuAutoInfo" class="<?= $modeEmbuAktif === 'AUTO_PESERTA' ? '' : 'hidden' ?> mt-4 rounded-xl border border-purple-900/50 bg-slate-950/40 overflow-hidden">
                        <div class="grid grid-cols-[72px_1fr] gap-3 px-4 py-3 border-b border-slate-800"><b class="text-white">1–9</b><span class="text-xs text-cyan-300 font-bold">Babak 1 + Babak 2 (Non Pool)</span></div>
                        <div class="grid grid-cols-[72px_1fr] gap-3 px-4 py-3 border-b border-slate-800"><b class="text-white">10–18</b><span class="text-xs text-purple-300 font-bold">2 Pool · 4/pool → 8 finalis</span></div>
                        <div class="grid grid-cols-[72px_1fr] gap-3 px-4 py-3 border-b border-slate-800"><b class="text-white">19–27</b><span class="text-xs text-purple-300 font-bold">3 Pool · 3/pool → 9 finalis</span></div>
                        <div class="grid grid-cols-[72px_1fr] gap-3 px-4 py-3 border-b border-slate-800"><b class="text-white">28–36</b><span class="text-xs text-purple-300 font-bold">4 Pool · 2/pool → 8 finalis</span></div>
                        <div class="grid grid-cols-[72px_1fr] gap-3 px-4 py-3"><b class="text-amber-300">&gt;36</b><span class="text-xs text-amber-300 font-bold">Perlu Telaah / Override Khusus Kelas</span></div>
                    </div>

                    <div id="embuManualWrap" class="<?= $modeEmbuAktif === 'MANUAL' ? '' : 'hidden' ?> mt-4">
                        <label class="block text-[10px] font-black uppercase tracking-wider text-slate-500 mb-2">Sistem Embu Manual</label>
                        <select name="rule_sistem_embu_manual" class="w-full rounded-xl border border-slate-700 bg-slate-950 px-4 py-3 text-sm font-bold text-white focus:border-purple-500 focus:outline-none">
                            <option value="Babak 1 Babak 2 (Non Pool)" <?= $sistemEmbuManualAktif === 'Babak 1 Babak 2 (Non Pool)' ? 'selected' : '' ?>>Babak 1 & Babak 2 (Non Pool)</option>
                            <option value="Babak Penyisihan (Pool)" <?= $sistemEmbuManualAktif === 'Babak Penyisihan (Pool)' ? 'selected' : '' ?>>Babak Penyisihan (Pool)</option>
                            <option value="Double Eliminasi" <?= $sistemEmbuManualAktif === 'Double Eliminasi' ? 'selected' : '' ?>>Double Eliminasi</option>
                            <option value="1 x Main" <?= $sistemEmbuManualAktif === '1 x Main' ? 'selected' : '' ?>>1 x Main</option>
                        </select>
                    </div>
                </div>
            </div>

            <div class="mt-4 rounded-xl border border-slate-800 bg-slate-950/50 p-4">
                <div class="text-[10px] font-black uppercase tracking-widest text-slate-500 mb-2">Urutan Prioritas</div>
                <div class="flex flex-wrap items-center gap-2 text-[10px] font-black">
                    <span class="rounded-lg border border-emerald-800 bg-emerald-950/30 px-2.5 py-1 text-emerald-300">1. SNAPSHOT DRAWING</span>
                    <span class="text-slate-600">→</span>
                    <span class="rounded-lg border border-amber-800 bg-amber-950/30 px-2.5 py-1 text-amber-300">2. OVERRIDE KELAS</span>
                    <span class="text-slate-600">→</span>
                    <span class="rounded-lg border border-blue-800 bg-blue-950/30 px-2.5 py-1 text-blue-300">3. PENGATURAN AKTIF</span>
                </div>
            </div>
        </section>

        <section class="rounded-2xl border border-cyan-900/60 bg-slate-900/70 p-5 sm:p-6">
            <div class="mb-5">
                <h2 class="font-black text-cyan-300">PENGATURAN PENDAFTARAN PESERTA</h2>
                <p class="text-xs text-slate-400 mt-1">Aturan ini divalidasi oleh server saat kontingen menyimpan By Name. Nilai 0 pada batas per kelas berarti BEBAS.</p>
            </div>
            <div class="grid md:grid-cols-2 xl:grid-cols-3 gap-4">
                <div><label class="block text-[11px] font-black uppercase text-slate-500 mb-2">Maksimal nomor per atlet</label><input type="number" min="1" max="99" name="max_nomor_per_atlet" value="<?= (int)$pendaftaran['max_nomor_per_atlet'] ?>" class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2"></div>
                <div><label class="block text-[11px] font-black uppercase text-slate-500 mb-2">Embu Berpasangan / kontingen / kelas</label><select name="max_berpasangan_per_kontingen_kelas" class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2"><?php foreach([1,2,3,0] as $v):?><option value="<?=$v?>" <?=((int)$pendaftaran['max_berpasangan_per_kontingen_kelas']===$v?'selected':'')?>><?=$v===0?'Bebas':$v.' pasangan'?></option><?php endforeach;?></select></div>
                <div><label class="block text-[11px] font-black uppercase text-slate-500 mb-2">Randori / kontingen / kelas</label><select name="max_randori_per_kontingen_kelas" class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2"><?php foreach([1,2,3,0] as $v):?><option value="<?=$v?>" <?=((int)$pendaftaran['max_randori_per_kontingen_kelas']===$v?'selected':'')?>><?=$v===0?'Bebas':$v.' atlet'?></option><?php endforeach;?></select></div>
                <div><label class="block text-[11px] font-black uppercase text-slate-500 mb-2">Tandoku / kontingen / kelas</label><select name="max_tandoku_per_kontingen_kelas" class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2"><?php foreach([1,2,3,0] as $v):?><option value="<?=$v?>" <?=((int)$pendaftaran['max_tandoku_per_kontingen_kelas']===$v?'selected':'')?>><?=$v===0?'Bebas':$v.' atlet'?></option><?php endforeach;?></select></div>
                <label class="rounded-xl border border-amber-900/50 bg-amber-950/20 p-4 flex items-start gap-3 cursor-pointer md:col-span-2">
                    <input type="checkbox" name="randori_wajib_embu" value="1" <?= !empty($pendaftaran['randori_wajib_embu']) ? 'checked' : '' ?> class="mt-1 w-4 h-4">
                    <span><b class="text-white block">Atlet Randori WAJIB mengikuti minimal 1 nomor Embu</b><span class="text-[11px] text-slate-400">Jenis Embu bebas: Berpasangan, Tandoku, atau Beregu. Pemeriksaan final dilakukan saat kontingen melakukan Finalisasi Pendaftaran.</span></span>
                </label>
            </div>
            <div class="mt-4 rounded-xl border border-slate-800 bg-slate-950/50 p-4 text-[11px] text-slate-400"><b class="text-white">Catatan:</b> batas per kelas dihitung sebagai peserta/tim. Embu Berpasangan = 1 pasangan (2 atlet), Randori/Tandoku = 1 atlet.</div>

            <!-- V82: AUDIT PELANGGARAN PENDAFTARAN -->
            <div class="mt-4 rounded-2xl border border-rose-900/60 bg-gradient-to-r from-rose-950/25 to-slate-950/40 p-4 sm:p-5">
                <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                    <div>
                        <div class="text-[10px] font-black uppercase tracking-[0.18em] text-rose-400">Audit Pendaftaran</div>
                        <h3 class="mt-1 text-sm sm:text-base font-black text-white">Periksa Pelanggaran By Name</h3>
                        <p class="mt-1 text-[11px] leading-relaxed text-slate-400 max-w-3xl">
                            Memeriksa Randori tanpa Embu, Putra/Putri salah kelas, komposisi kelas Campuran,
                            serta pelanggaran rule pendaftaran MassKenshi lainnya. Audit hanya membaca data dan tidak mengubah pendaftaran.
                        </p>
                    </div>
                    <button type="button" id="btnAuditPendaftaran"
                            class="shrink-0 rounded-xl border border-rose-700 bg-rose-600/90 hover:bg-rose-500 px-5 py-3 text-xs font-black text-white shadow-lg shadow-rose-950/30">
                        🔎 CEK PELANGGARAN PENDAFTARAN
                    </button>
                </div>
                <div class="mt-3 text-[10px] text-amber-300">
                    Bila pengaturan di atas baru diubah, tekan <b>Simpan Pengaturan Aktif</b> terlebih dahulu agar audit menggunakan aturan terbaru.
                </div>
            </div>
        </section>

        <section class="rounded-2xl border border-amber-900/60 bg-slate-900/70 p-5 sm:p-6">
 <div class="flex items-start justify-between gap-4 mb-4"><div><h2 class="font-black text-amber-300">KELAS RESMI / EKSHIBISI</h2><p class="text-xs text-slate-400 mt-1">Jika peserta sah kurang dari minimum, kelas otomatis EKSHIBISI: tetap bertanding dan menerima podium/medali, tetapi tidak dihitung Juara Umum.</p></div><a href="kelas_eksibisi.php" class="rounded-xl border border-amber-800 bg-amber-950/30 px-3 py-2 text-[10px] font-black text-amber-300">Kelola Status</a></div>
 <label class="flex items-center gap-2 text-xs font-bold mb-4"><input type="checkbox" name="v70_auto_eksibisi" value="1" <?= !empty($v70cfg['auto_eksibisi']) ? 'checked' : '' ?>> Aktifkan klasifikasi otomatis</label>
 <div class="grid sm:grid-cols-2 lg:grid-cols-5 gap-3">
 <?php foreach(['randori'=>'Randori','embu_tandoku'=>'Embu Tandoku','embu_berpasangan'=>'Embu Berpasangan','embu_beregu'=>'Embu Beregu','embu_lainnya'=>'Embu Lainnya'] as $vk=>$vl): $vn=['randori'=>'v70_min_randori','embu_tandoku'=>'v70_min_tandoku','embu_berpasangan'=>'v70_min_berpasangan','embu_beregu'=>'v70_min_beregu','embu_lainnya'=>'v70_min_lainnya'][$vk]; ?><label class="text-[11px] text-slate-500"><b class="block text-slate-300 mb-1"><?=$vl?></b><input type="number" min="1" max="999" name="<?=$vn?>" value="<?=(int)$v70cfg['min_resmi'][$vk]?>" class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2"></label><?php endforeach; ?>
 </div><div class="mt-3 text-[10px] text-slate-500">Default aturan sumber: Randori 5, Berpasangan 5, Beregu 5. Tandoku default 1 karena sumber tidak menyebut ambang ekshibisi 5.</div>
</section>
<section class="rounded-2xl border border-fuchsia-900/60 bg-slate-900/70 p-5 sm:p-6">
            <div class="mb-5">
                <h2 class="font-black text-fuchsia-300">PANEL WASIT / JURI EMBU</h2>
                <p class="text-xs text-slate-400 mt-1">
                    Jumlah Juri dapat berbeda antar kelas dan antar tahap pertandingan.
                    Prioritas: <b class="text-white">Snapshot Partai → Stage Kelas → Default Kelas → Default Global</b>.
                </p>
            </div>

            <div class="grid md:grid-cols-2 gap-4 items-end">
                <div>
                    <label class="block text-[11px] font-black uppercase text-slate-500 mb-2">Default Global Juri Embu</label>
                    <select name="jumlah_juri_embu" class="w-full rounded-xl border border-fuchsia-800/60 bg-slate-950 px-4 py-3 text-sm font-black text-white">
                        <option value="3" <?= $jumlahJuriEmbu===3 ? 'selected' : '' ?>>3 Juri</option>
                        <option value="5" <?= $jumlahJuriEmbu===5 ? 'selected' : '' ?>>5 Juri</option>
                    </select>
                </div>

                <div>
                    <label class="block text-[11px] font-black uppercase text-slate-500 mb-2">Kelipatan Nilai Wasit</label>
                    <select name="step_nilai_wasit" class="w-full rounded-xl border border-cyan-800/60 bg-slate-950 px-4 py-3 text-sm font-black text-white">
                        <option value="0.5" <?= abs($stepNilaiWasit - 0.5) < 0.001 ? 'selected' : '' ?>>0.5 Poin</option>
                        <option value="1.0" <?= abs($stepNilaiWasit - 1.0) < 0.001 ? 'selected' : '' ?>>1.0 Poin</option>
                    </select>
                </div>

                <div class="md:col-span-2 rounded-xl border border-slate-800 bg-slate-950/50 px-4 py-3 text-[11px] leading-relaxed text-slate-400">
                    <b class="text-white">Cara kerja:</b>
                    bila kelas/stage tidak diatur khusus, sistem mengikuti Default Global.
                    <b class="text-emerald-300">3 Juri</b> = semua nilai dipakai.
                    <b class="text-fuchsia-300">5 Juri</b> = K tertinggi dan terendah dicoret; 3 nilai tengah dipakai.
                    <b class="text-cyan-300">Kelipatan Nilai Wasit</b> tetap 0.5/1.0 poin seperti V79.
                </div>
            </div>

            <?php if(!$juriEmbuTablesReady): ?>
                <div class="mt-5 rounded-xl border border-amber-800 bg-amber-950/30 p-4 text-xs leading-relaxed text-amber-200">
                    <b>Pengaturan Juri per kelas/stage belum aktif.</b>
                    Jalankan <a href="INSTALL_JURI_EMBU_BERTINGKAT_V81.php" class="underline font-black text-amber-100">Installer Juri Embu V81</a> sekali sebagai Admin.
                    Sampai installer dijalankan, Default Global tetap bekerja seperti V79.
                </div>
            <?php else: ?>
                <div class="mt-5">
                    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <div class="text-xs font-black text-white uppercase tracking-wider">Override per Kelas / Tahap</div>
                            <div class="mt-1 text-[10px] text-slate-500">Kosongkan / pilih “Ikuti” bila tidak memerlukan aturan khusus.</div>
                        </div>
                        <div class="rounded-lg border border-fuchsia-800/50 bg-fuchsia-950/20 px-3 py-1.5 text-[10px] font-black text-fuchsia-300">
                            <?= count($kelasEmbuJuri) ?> KELAS EMBU
                        </div>
                    </div>

                    <div class="overflow-x-auto rounded-xl border border-slate-800">
                        <table class="w-full min-w-[980px] text-xs">
                            <thead class="bg-slate-950/90 text-[10px] uppercase tracking-wider text-slate-500">
                                <tr>
                                    <th class="p-3 text-left">Kelas Embu</th>
                                    <th class="p-3 text-center">Default Kelas</th>
                                    <th class="p-3 text-center">Pool / Penyisihan</th>
                                    <th class="p-3 text-center">Semifinal</th>
                                    <th class="p-3 text-center">Final</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-800">
                            <?php foreach($kelasEmbuJuri as $kelasJuri):
                                $kidJuri = (int)$kelasJuri['id'];
                                $ovJuri = $juriEmbuOverrideMap[$kidJuri] ?? [];
                                $selectedJuri = static function($value,$target) {
                                    return (int)$value === (int)$target ? 'selected' : '';
                                };
                            ?>
                                <tr class="bg-slate-900/30 hover:bg-slate-900/60">
                                    <td class="p-3">
                                        <div class="font-black text-white"><?= htmlspecialchars((string)$kelasJuri['nama_kategori']) ?></div>
                                        <div class="mt-1 text-[9px] text-slate-500">
                                            ID <?= $kidJuri ?> · <?= htmlspecialchars((string)($kelasJuri['sistem_pertandingan'] ?? '-')) ?>
                                        </div>
                                    </td>
                                    <?php foreach([
                                        'default'=>'default_juri',
                                        'pool'=>'pool_juri',
                                        'semifinal'=>'semifinal_juri',
                                        'final'=>'final_juri'
                                    ] as $postKeyJuri=>$dbKeyJuri): ?>
                                    <td class="p-3">
                                        <select name="juri_embu_kelas[<?= $kidJuri ?>][<?= $postKeyJuri ?>]"
                                                class="w-full rounded-lg border border-slate-700 bg-slate-950 px-2 py-2 text-xs font-black text-white">
                                            <option value="0">Ikuti <?= $postKeyJuri==='default' ? 'Global' : 'Default Kelas' ?></option>
                                            <option value="3" <?= $selectedJuri($ovJuri[$dbKeyJuri] ?? null,3) ?>>3 Juri</option>
                                            <option value="5" <?= $selectedJuri($ovJuri[$dbKeyJuri] ?? null,5) ?>>5 Juri</option>
                                        </select>
                                    </td>
                                    <?php endforeach; ?>
                                </tr>
                            <?php endforeach; ?>
                            <?php if(!$kelasEmbuJuri): ?>
                                <tr><td colspan="5" class="p-5 text-center text-slate-500">Belum ada kelas Embu pada master_kelas.</td></tr>
                            <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="mt-4 grid md:grid-cols-3 gap-3 text-[10px] leading-relaxed">
                    <div class="rounded-xl border border-slate-800 bg-slate-950/40 p-3">
                        <b class="text-fuchsia-300">Pool / Penyisihan</b>
                        <div class="mt-1 text-slate-500">POOL, PENYISIHAN, BABAK/GAME 1–2. “Final Pool” tetap dibaca sebagai Pool.</div>
                    </div>
                    <div class="rounded-xl border border-slate-800 bg-slate-950/40 p-3">
                        <b class="text-fuchsia-300">Semifinal</b>
                        <div class="mt-1 text-slate-500">Dipakai bila keterangan rundown menyebut SEMIFINAL / SEMI FINAL.</div>
                    </div>
                    <div class="rounded-xl border border-slate-800 bg-slate-950/40 p-3">
                        <b class="text-fuchsia-300">Final</b>
                        <div class="mt-1 text-slate-500">Dipakai untuk FINAL / GRAND FINAL yang bukan “Final Pool”.</div>
                    </div>
                </div>

                <div class="mt-4 rounded-xl border border-cyan-900/50 bg-cyan-950/20 p-4 text-[11px] leading-relaxed text-cyan-100">
                    <b>Snapshot otomatis:</b> ketika Panitera menekan <b>PANGGIL KE MATRAS</b>,
                    jumlah Juri untuk partai tersebut dikunci. Mengubah setting setelah itu tidak mengubah partai yang sedang berjalan/historis.
                </div>
            <?php endif; ?>
        </section>

        <section class="rounded-2xl border border-emerald-900/60 bg-slate-900/70 p-5 sm:p-6">
            <div class="mb-5">
                <h2 class="font-black text-emerald-300">PODIUM & JUARA 3</h2>
                <p class="text-xs text-slate-400 mt-1">Ini menjadi aturan default kejuaraan. Kelas tertentu dapat melakukan override dari Manajemen Kelas.</p>
            </div>
            <div class="grid md:grid-cols-2 gap-4">
                <label class="rounded-xl border border-blue-900/50 bg-blue-950/20 p-4 flex items-start gap-3 cursor-pointer">
                    <input type="checkbox" name="juara_3_randori" value="1" <?= !empty($podium['randori']['juara_3_bersama']) ? 'checked' : '' ?> class="mt-1 w-4 h-4">
                    <span><b class="text-white block">Randori — Juara 3 Bersama</b><span class="text-[11px] text-slate-400">Double Eliminasi mengikuti jalur existing. Pada multi-pool sistem gugur, dua semifinalis/runner-up yang ditetapkan aturan menjadi dua perunggu.</span></span>
                </label>
                <label class="rounded-xl border border-purple-900/50 bg-purple-950/20 p-4 flex items-start gap-3 cursor-pointer">
                    <input type="checkbox" name="juara_3_embu" value="1" <?= !empty($podium['embu']['juara_3_bersama']) ? 'checked' : '' ?> class="mt-1 w-4 h-4">
                    <span><b class="text-white block">Embu — Juara 3 Bersama</b><span class="text-[11px] text-slate-400">Peringkat 3 dan 4 sama-sama berstatus Juara 3 dan menerima medali perunggu.</span></span>
                </label>
            </div>
            <div class="mt-4 rounded-xl border border-slate-800 bg-slate-950/50 p-4 text-[11px] text-slate-400"><b class="text-white">Kelas Festival/Eksibisi:</b> podium tetap dapat ditampilkan, tetapi tidak dimasukkan ke klasemen perolehan medali.</div>
        </section>

        <section class="rounded-2xl border border-amber-900/60 bg-slate-900/70 p-4 sm:p-5 lg:p-6">
            <div class="mb-5 sm:mb-6">
                <h2 class="font-black text-amber-300 text-base sm:text-lg">BATAS WAKTU PERTANDINGAN / TAMPIL</h2>
                <p class="text-xs sm:text-sm text-slate-400 mt-1.5 max-w-4xl leading-relaxed">Randori memakai satu durasi untuk seluruh kelas. Embu memiliki batas minimum–maksimum per jenis. Denda waktu dikenakan satu kali apabila durasi berada di luar rentang yang ditetapkan.</p>
            </div>
            <?php
            $fmtTimerBox = static function(string $name, int $detik, string $label): string {
                $m = intdiv(max(0,$detik),60); $s = max(0,$detik)%60;
                return '<div class="min-w-0"><label class="block text-[10px] sm:text-[11px] font-black uppercase tracking-wide text-slate-500 mb-2">'.htmlspecialchars($label).'</label><div class="flex items-center gap-2"><input aria-label="'.htmlspecialchars($label).' menit" type="number" min="0" max="60" name="'.$name.'_menit" value="'.$m.'" class="w-[72px] sm:w-20 rounded-xl border border-slate-700 bg-slate-950 px-3 py-2.5 text-center text-lg sm:text-xl font-black text-white focus:border-amber-500 focus:outline-none"><span class="text-lg font-black text-slate-600">:</span><input aria-label="'.htmlspecialchars($label).' detik" type="number" min="0" max="59" name="'.$name.'_detik" value="'.str_pad((string)$s,2,'0',STR_PAD_LEFT).'" class="w-[72px] sm:w-20 rounded-xl border border-slate-700 bg-slate-950 px-3 py-2.5 text-center text-lg sm:text-xl font-black text-white focus:border-amber-500 focus:outline-none"></div><div class="mt-1.5 flex gap-9 text-[9px] font-bold uppercase tracking-wider text-slate-600"><span>menit</span><span>detik</span></div></div>';
            };
            $timeCards = [
                ['key'=>'randori','title'=>'RANDORI','tone'=>'blue','hint'=>'Durasi semua kelas Randori'],
                ['key'=>'berpasangan','title'=>'EMBU BERPASANGAN','tone'=>'purple','hint'=>'Rentang waktu tampil'],
                ['key'=>'beregu','title'=>'EMBU BEREGU','tone'=>'emerald','hint'=>'Rentang waktu tampil'],
                ['key'=>'tandoku','title'=>'EMBU TANDOKU','tone'=>'rose','hint'=>'Rentang waktu tampil'],
            ];
            ?>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 lg:gap-5">
                <div class="rounded-2xl border border-blue-900/50 bg-gradient-to-br from-blue-950/35 to-slate-950/45 p-4 sm:p-5 shadow-inner">
                    <div class="flex items-start justify-between gap-3 mb-4">
                        <div>
                            <div class="text-[10px] font-black uppercase tracking-[0.18em] text-blue-400">Pertandingan</div>
                            <h3 class="mt-1 text-base sm:text-lg font-black text-white">RANDORI</h3>
                            <p class="mt-1 text-[11px] text-slate-500">Durasi berlaku untuk semua kelas, kecuali kelas yang memakai override.</p>
                        </div>
                        <span class="shrink-0 rounded-lg border border-blue-800/60 bg-blue-950/50 px-2.5 py-1 text-[9px] font-black uppercase text-blue-300">Durasi</span>
                    </div>
                    <?= $fmtTimerBox('waktu_randori', (int)$waktu['randori']['durasi_detik'], 'Waktu pertandingan') ?>
                </div>

                <?php foreach ([
                    'berpasangan'=>['title'=>'EMBU BERPASANGAN','border'=>'border-purple-900/50','from'=>'from-purple-950/35','tag'=>'text-purple-300 border-purple-800/60 bg-purple-950/50','accent'=>'text-purple-400'],
                    'beregu'=>['title'=>'EMBU BEREGU','border'=>'border-emerald-900/50','from'=>'from-emerald-950/30','tag'=>'text-emerald-300 border-emerald-800/60 bg-emerald-950/50','accent'=>'text-emerald-400'],
                    'tandoku'=>['title'=>'EMBU TANDOKU','border'=>'border-rose-900/50','from'=>'from-rose-950/30','tag'=>'text-rose-300 border-rose-800/60 bg-rose-950/50','accent'=>'text-rose-400'],
                ] as $k=>$meta): $ww=$waktu['embu'][$k]; ?>
                <div class="rounded-2xl border <?= $meta['border'] ?> bg-gradient-to-br <?= $meta['from'] ?> to-slate-950/45 p-4 sm:p-5 shadow-inner">
                    <div class="flex items-start justify-between gap-3 mb-4">
                        <div>
                            <div class="text-[10px] font-black uppercase tracking-[0.18em] <?= $meta['accent'] ?>">Penampilan</div>
                            <h3 class="mt-1 text-base sm:text-lg font-black text-white"><?= $meta['title'] ?></h3>
                            <p class="mt-1 text-[11px] text-slate-500">Batas minimum–maksimum waktu tampil.</p>
                        </div>
                        <span class="shrink-0 rounded-lg border px-2.5 py-1 text-[9px] font-black uppercase <?= $meta['tag'] ?>">Embu</span>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <?= $fmtTimerBox('waktu_embu_'.$k.'_min', (int)$ww['min_detik'], 'Minimum') ?>
                        <?= $fmtTimerBox('waktu_embu_'.$k.'_max', (int)$ww['max_detik'], 'Maksimum') ?>
                    </div>

                    <div class="mt-4 pt-4 border-t border-slate-800/80 flex flex-col sm:flex-row sm:items-end sm:justify-between gap-3">
                        <div>
                            <label class="block text-[10px] sm:text-[11px] font-black uppercase tracking-wide text-slate-500 mb-2">Denda waktu</label>
                            <div class="flex items-center gap-2">
                                <input type="number" min="0" max="100" step="0.5" name="denda_embu_<?= $k ?>" value="<?= htmlspecialchars((string)($ww['denda_poin'] ?? 5.0)) ?>" class="w-24 rounded-xl border border-slate-700 bg-slate-950 px-3 py-2.5 text-center text-lg font-black text-white focus:border-amber-500 focus:outline-none">
                                <span class="text-xs font-bold text-slate-500">poin</span>
                            </div>
                        </div>
                        <div class="text-[10px] text-slate-600 sm:text-right">1× penalti bila di luar rentang</div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>

            <?php $ww=$waktu['embu']['lainnya']; ?>
            <details class="mt-4 rounded-xl border border-slate-800 bg-slate-950/40 overflow-hidden">
                <summary class="cursor-pointer select-none px-4 py-3 text-xs font-black text-slate-400 hover:text-white">Pengaturan Embu lainnya / fallback</summary>
                <div class="border-t border-slate-800 p-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-[1fr_1fr_auto] gap-4 items-end">
                    <?= $fmtTimerBox('waktu_embu_lainnya_min',(int)$ww['min_detik'],'Minimum') ?>
                    <?= $fmtTimerBox('waktu_embu_lainnya_max',(int)$ww['max_detik'],'Maksimum') ?>
                    <div><label class="block text-[10px] sm:text-[11px] font-black uppercase text-slate-500 mb-2">Denda waktu</label><div class="flex items-center gap-2"><input type="number" min="0" max="100" step="0.5" name="denda_embu_lainnya" value="<?= htmlspecialchars((string)($ww['denda_poin'] ?? 5.0)) ?>" class="w-24 rounded-xl border border-slate-700 bg-slate-950 px-3 py-2.5 text-center text-lg font-black text-white"><span class="text-xs text-slate-500">poin</span></div></div>
                </div>
            </details>
        </section>

        <section class="rounded-2xl border border-blue-900/60 bg-slate-900/70 p-5 sm:p-6">
            <div class="mb-5">
                <h2 class="font-black text-blue-300">RANDORI</h2>
                <p class="text-xs text-slate-400 mt-1">Atur batas peserta dan jumlah pool. Peserta di atas batas terakhir akan ditandai “Perlu Keputusan Panitia”.</p>
            </div>            <div class="mb-5 rounded-2xl border border-amber-900/60 bg-amber-950/20 p-4 sm:p-5">
                <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                    <div>
                        <div class="text-[10px] font-black uppercase tracking-[0.18em] text-amber-300">Aturan Khusus</div>
                        <h3 class="mt-1 text-base font-black text-white">Randori tepat 3 peserta</h3>
                        <p class="mt-1 text-[11px] leading-relaxed text-slate-400">Pilih sistem yang dipakai bila satu kelas Randori hanya memiliki 3 peserta sah. Snapshot/override kelas lama tetap diprioritaskan.</p>
                    </div>
                    <div class="w-full lg:w-[360px]">
                        <label class="block text-[10px] font-black uppercase tracking-wider text-slate-500 mb-2">Sistem 3 Peserta</label>
                        <select name="randori_three_participant_system" class="w-full rounded-xl border border-amber-800/60 bg-slate-950 px-4 py-3 text-sm font-black text-white focus:border-amber-500 focus:outline-none">
                            <option value="gugur" <?= $randoriThreeParticipantSystem === 'gugur' ? 'selected' : '' ?>>Sistem Gugur</option>
                            <option value="double_elim" <?= $randoriThreeParticipantSystem === 'double_elim' ? 'selected' : '' ?>>Double Eliminasi</option>
                            <option value="half_competition" <?= $randoriThreeParticipantSystem === 'half_competition' ? 'selected' : '' ?>>1/2 Kompetisi — semua bertemu 1x (3 partai)</option>
                        </select>
                    </div>
                </div>
                <div class="mt-3 rounded-xl border border-slate-800 bg-slate-950/50 px-4 py-3 text-[11px] text-slate-400">
                    <b class="text-white">1/2 Kompetisi:</b> A–B, A–C, B–C. Bila jumlah kemenangan sama, aplikasi tidak mengarang tie-break; penetapan peringkat mengikuti aturan/keputusan panitia yang berlaku.
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-sm min-w-[620px]">
                    <thead class="text-[11px] uppercase text-slate-500 border-b border-slate-800"><tr><th class="text-left py-3">Rentang</th><th class="text-left">Maks. Peserta</th><th class="text-left">Jumlah Pool</th><th class="text-left">Keterangan</th></tr></thead>
                    <tbody class="divide-y divide-slate-800">
                    <?php for($i=0;$i<3;$i++): $min = $i===0 ? 1 : ((int)$r[$i-1]['max']+1); ?>
                        <tr><td class="py-4 font-bold text-white">Tahap <?= $i+1 ?></td>
                        <td><input type="number" min="1" name="randori_max_<?= $i+1 ?>" value="<?= (int)$r[$i]['max'] ?>" class="w-28 rounded-lg border border-slate-700 bg-slate-950 px-3 py-2"></td>
                        <td><input type="number" min="1" max="8" name="randori_pool_<?= $i+1 ?>" value="<?= (int)$r[$i]['pools'] ?>" class="w-24 rounded-lg border border-slate-700 bg-slate-950 px-3 py-2"></td>
                        <td class="text-xs text-slate-400">Peserta <?= $min ?> s.d. batas ini → <?= (int)$r[$i]['pools'] ?> pool</td></tr>
                    <?php endfor; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="rounded-2xl border border-purple-900/60 bg-slate-900/70 p-5 sm:p-6">
            <div class="mb-5">
                <h2 class="font-black text-purple-300">EMBU</h2>
                <p class="text-xs text-slate-400 mt-1">Peserta sampai batas Non Pool menjalani Babak 1 + Babak 2. Di atasnya pool dibentuk otomatis dengan maksimum 9 peserta per pool; jumlah pool dapat berkembang sampai 9 pool.</p>
            </div>
            <div class="mb-5 grid sm:grid-cols-2 gap-4 rounded-xl border border-slate-800 bg-slate-950/60 p-4">
                <div><label class="text-[11px] font-black uppercase text-slate-500">Batas Non Pool</label><input type="number" min="1" name="embu_non_pool_max" value="<?= (int)$config['embu']['non_pool_max'] ?>" class="mt-2 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2"></div>
                <div class="text-xs text-slate-400 flex items-end pb-2">Peserta 1 s.d. batas ini → <b class="text-white ml-1">Babak 1 + Babak 2 (Non Pool)</b></div>
            </div>
                        <!-- V67_EXTENDED_EMBU_TABLE -->
            <div class="overflow-x-auto">
                <table class="w-full text-sm min-w-[820px]">
                    <thead class="text-[11px] uppercase text-slate-500 border-b border-slate-800">
                        <tr><th class="text-left py-3">Jumlah Peserta</th><th class="text-left">Jumlah Pool</th><th class="text-left">Maks/Pool</th><th class="text-left">Kelolosan Final</th><th class="text-left">Total Finalis</th></tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800">
                        <tr><td class="py-3 font-bold text-white">10–18</td><td>2 Pool</td><td>9</td><td>Ranking 1–4 tiap pool</td><td class="font-black text-emerald-300">8</td></tr>
                        <tr><td class="py-3 font-bold text-white">19–27</td><td>3 Pool</td><td>9</td><td>Ranking 1–3 tiap pool</td><td class="font-black text-emerald-300">9</td></tr>
                        <tr><td class="py-3 font-bold text-white">28–36</td><td>4 Pool</td><td>9</td><td>Ranking 1–2 tiap pool</td><td class="font-black text-emerald-300">8</td></tr>
                        <tr class="bg-purple-950/15"><td class="py-3 font-bold text-white">37–45</td><td>5 Pool</td><td>9</td><td>Juara tiap pool + 3 runner-up terbaik</td><td class="font-black text-emerald-300">8</td></tr>
                        <tr class="bg-purple-950/15"><td class="py-3 font-bold text-white">46–54</td><td>6 Pool</td><td>9</td><td>Juara tiap pool + 2 runner-up terbaik</td><td class="font-black text-emerald-300">8</td></tr>
                        <tr class="bg-purple-950/15"><td class="py-3 font-bold text-white">55–63</td><td>7 Pool</td><td>9</td><td>Juara tiap pool + 1 runner-up terbaik</td><td class="font-black text-emerald-300">8</td></tr>
                        <tr class="bg-purple-950/15"><td class="py-3 font-bold text-white">64–72</td><td>8 Pool</td><td>9</td><td>Juara tiap pool</td><td class="font-black text-emerald-300">8</td></tr>
                        <tr class="bg-purple-950/15"><td class="py-3 font-bold text-white">73–81</td><td>9 Pool</td><td>9</td><td>Juara tiap pool</td><td class="font-black text-emerald-300">9</td></tr>
                    </tbody>
                </table>
                <div class="mt-3 rounded-xl border border-amber-900/50 bg-amber-950/20 p-3 text-[11px] leading-relaxed text-amber-200">
                    <b>Aturan pengembangan V67:</b> distribusi peserta dibuat seimbang (selisih maksimum 1). Contoh 42 peserta = 9–9–8–8–8; 43 peserta = 9–9–9–8–8. Lebih dari 81 peserta memerlukan keputusan panitia.
                </div>
                <!-- field legacy dipertahankan agar POST lama tetap kompatibel -->
                <input type="hidden" name="embu_max_1" value="18"><input type="hidden" name="embu_pool_1" value="2"><input type="hidden" name="embu_lolos_1" value="4">
                <input type="hidden" name="embu_max_2" value="27"><input type="hidden" name="embu_pool_2" value="3"><input type="hidden" name="embu_lolos_2" value="3">
                <input type="hidden" name="embu_max_3" value="36"><input type="hidden" name="embu_pool_3" value="4"><input type="hidden" name="embu_lolos_3" value="2">
            </div>
        </section>

        <div class="flex flex-col sm:flex-row gap-3 justify-end">
            <button type="submit" class="rounded-xl bg-emerald-600 hover:bg-emerald-500 px-6 py-3 text-sm font-black text-white">Simpan Pengaturan Aktif</button>
        </div>
    </form>

    <form method="post" class="mt-3 flex justify-end" onsubmit="return confirm('Kembalikan seluruh aturan ke default MassKenshi?');">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
        <input type="hidden" name="action" value="reset_default">
        <button type="submit" class="rounded-xl border border-slate-700 bg-slate-900 hover:bg-slate-800 px-5 py-2.5 text-xs font-bold text-slate-300">Kembalikan ke Default</button>
    </form>

    <!-- V82 MODAL AUDIT PENDAFTARAN -->
    <div id="auditPendaftaranModal" class="hidden fixed inset-0 z-[100] bg-black/75 backdrop-blur-sm p-3 sm:p-6">
        <div class="mx-auto flex h-full max-w-7xl flex-col overflow-hidden rounded-2xl border border-slate-700 bg-slate-950 shadow-2xl">
            <div class="flex items-start justify-between gap-4 border-b border-slate-800 bg-slate-900/90 px-4 py-4 sm:px-6">
                <div>
                    <div class="text-[10px] font-black uppercase tracking-[0.2em] text-rose-400">MassKenshi · Registration Audit</div>
                    <h2 class="mt-1 text-lg sm:text-xl font-black text-white">CATATAN PELANGGARAN PENDAFTARAN</h2>
                    <div id="auditGeneratedAt" class="mt-1 text-[10px] text-slate-500">Memuat hasil audit...</div>
                </div>
                <button type="button" id="btnCloseAuditPendaftaran"
                        class="rounded-xl border border-slate-700 bg-slate-800 px-3 py-2 text-sm font-black text-slate-300 hover:bg-slate-700">✕</button>
            </div>

            <div class="flex-1 overflow-y-auto p-4 sm:p-6">
                <div id="auditLoading" class="rounded-2xl border border-cyan-900/50 bg-cyan-950/20 p-6 text-center text-sm font-bold text-cyan-200">
                    ⏳ Memeriksa seluruh data By Name...
                </div>

                <div id="auditContent" class="hidden space-y-5">
                    <div id="auditRuleInfo" class="rounded-xl border border-slate-800 bg-slate-900/60 px-4 py-3 text-[11px] text-slate-400"></div>

                    <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
                        <div class="rounded-xl border border-rose-900/50 bg-rose-950/25 p-4"><div class="text-[9px] font-black uppercase tracking-widest text-rose-400">Pelanggaran</div><div id="auditSumError" class="mt-1 text-3xl font-black text-white">0</div></div>
                        <div class="rounded-xl border border-amber-900/50 bg-amber-950/20 p-4"><div class="text-[9px] font-black uppercase tracking-widest text-amber-400">Peringatan</div><div id="auditSumWarning" class="mt-1 text-3xl font-black text-white">0</div></div>
                        <div class="rounded-xl border border-blue-900/50 bg-blue-950/20 p-4"><div class="text-[9px] font-black uppercase tracking-widest text-blue-400">Kontingen Terdampak</div><div id="auditSumKontingen" class="mt-1 text-3xl font-black text-white">0</div></div>
                        <div class="rounded-xl border border-slate-700 bg-slate-900/70 p-4"><div class="text-[9px] font-black uppercase tracking-widest text-slate-400">Total Catatan</div><div id="auditSumTotal" class="mt-1 text-3xl font-black text-white">0</div></div>
                    </div>

                    <div class="flex flex-col md:flex-row gap-3">
                        <input type="text" id="auditSearch" placeholder="Cari nama atlet, kontingen, kelas..."
                               class="flex-1 rounded-xl border border-slate-700 bg-slate-900 px-4 py-2.5 text-xs text-white outline-none focus:border-cyan-500">
                        <select id="auditTypeFilter" class="rounded-xl border border-slate-700 bg-slate-900 px-4 py-2.5 text-xs font-bold text-white">
                            <option value="">Semua jenis pelanggaran</option>
                            <option value="RANDORI_TANPA_EMBU">Randori tanpa Embu</option>
                            <option value="SALAH_GENDER">Salah gender</option>
                            <option value="MAPPING_LAMA">Mapping lama</option>
                            <option value="GENDER_BELUM_JELAS">Gender belum jelas</option>
                            <option value="CAMPURAN_TIDAK_VALID">Campuran tidak valid</option>
                            <option value="RULE_PENDAFTARAN">Rule pendaftaran lainnya</option>
                        </select>
                        <button type="button" id="btnDownloadAuditPendaftaran"
                                disabled
                                class="rounded-xl border border-emerald-800 bg-emerald-950/30 px-4 py-2.5 text-xs font-black text-emerald-300 hover:bg-emerald-900/40 disabled:cursor-not-allowed disabled:opacity-40">
                            ⬇ DOWNLOAD EXCEL (.CSV)
                        </button>
                        <button type="button" id="btnRefreshAuditPendaftaran"
                                class="rounded-xl border border-cyan-800 bg-cyan-950/30 px-4 py-2.5 text-xs font-black text-cyan-300 hover:bg-cyan-900/40">↻ AUDIT ULANG</button>
                    </div>

                    <div id="auditClean" class="hidden rounded-2xl border border-emerald-800 bg-emerald-950/30 p-7 text-center">
                        <div class="text-4xl">✅</div>
                        <div class="mt-2 text-lg font-black text-emerald-300">TIDAK DITEMUKAN PELANGGARAN</div>
                        <div class="mt-1 text-xs text-emerald-200/70">Data By Name yang terbaca sesuai dengan pemeriksaan audit aktif.</div>
                    </div>

                    <div id="auditTableWrap" class="overflow-x-auto rounded-xl border border-slate-800">
                        <table class="w-full min-w-[1050px] text-xs">
                            <thead class="sticky top-0 bg-slate-900 text-[9px] uppercase tracking-wider text-slate-500">
                                <tr>
                                    <th class="p-3 text-left w-12">No</th>
                                    <th class="p-3 text-left w-28">Jenis</th>
                                    <th class="p-3 text-left w-52">Kontingen</th>
                                    <th class="p-3 text-left w-56">Peserta / Tim</th>
                                    <th class="p-3 text-left w-64">Kelas</th>
                                    <th class="p-3 text-left">Catatan Pelanggaran</th>
                                </tr>
                            </thead>
                            <tbody id="auditTableBody" class="divide-y divide-slate-800"></tbody>
                        </table>
                    </div>

                    <div id="auditEmptyFilter" class="hidden rounded-xl border border-slate-800 bg-slate-900/50 p-5 text-center text-xs text-slate-500">
                        Tidak ada catatan yang cocok dengan filter.
                    </div>
                </div>

                <div id="auditError" class="hidden rounded-2xl border border-red-800 bg-red-950/30 p-5 text-sm text-red-300"></div>
            </div>
        </div>
    </div>
</main>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const mode = document.getElementById('ruleSistemEmbuMode');
    const autoInfo = document.getElementById('embuAutoInfo');
    const manualWrap = document.getElementById('embuManualWrap');

    // V85: pengaturan crossover hanya tampil untuk Single Elimination.
    const randoriSystem = document.getElementById('ruleSistemRandori');
    const randoriPoolAdvanceWrap = document.getElementById('randoriPoolAdvanceWrap');

    function refreshRandoriPoolAdvanceModeV85() {
        if (!randoriSystem || !randoriPoolAdvanceWrap) return;
        const isSingle = randoriSystem.value === 'Sistem Gugur (Single Elimination)';
        randoriPoolAdvanceWrap.classList.toggle('hidden', !isSingle);
    }

    randoriSystem?.addEventListener('change', refreshRandoriPoolAdvanceModeV85);
    refreshRandoriPoolAdvanceModeV85();

    function refreshEmbuMode() {
        if (!mode) return;
        const manual = mode.value === 'MANUAL';
        if (autoInfo) autoInfo.classList.toggle('hidden', manual);
        if (manualWrap) manualWrap.classList.toggle('hidden', !manual);
    }

    if (mode) {
        mode.addEventListener('change', refreshEmbuMode);
        refreshEmbuMode();
    }

    // V82: Audit Pelanggaran Pendaftaran.
    const auditBtn = document.getElementById('btnAuditPendaftaran');
    const auditModal = document.getElementById('auditPendaftaranModal');
    const auditClose = document.getElementById('btnCloseAuditPendaftaran');
    const auditRefresh = document.getElementById('btnRefreshAuditPendaftaran');
    const auditDownload = document.getElementById('btnDownloadAuditPendaftaran');
    const auditLoading = document.getElementById('auditLoading');
    const auditContent = document.getElementById('auditContent');
    const auditError = document.getElementById('auditError');
    const auditBody = document.getElementById('auditTableBody');
    const auditSearch = document.getElementById('auditSearch');
    const auditType = document.getElementById('auditTypeFilter');
    const auditTableWrap = document.getElementById('auditTableWrap');
    const auditClean = document.getElementById('auditClean');
    const auditEmptyFilter = document.getElementById('auditEmptyFilter');
    let auditRows = [];
    let auditGeneratedAtValue = '';
    let auditSummaryValue = {};

    const esc = (value) => String(value ?? '')
        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;').replace(/'/g, '&#039;');

    const typeLabel = (type) => ({
        RANDORI_TANPA_EMBU: 'RANDORI → EMBU',
        SALAH_GENDER: 'SALAH GENDER',
        MAPPING_LAMA: 'MAPPING LAMA',
        GENDER_BELUM_JELAS: 'CEK GENDER',
        CAMPURAN_TIDAK_VALID: 'CAMPURAN',
        RULE_PENDAFTARAN: 'RULE LAIN',
        AUDIT_RULE_GAGAL: 'AUDIT SISTEM'
    }[type] || type || 'CATATAN');

    const typeClass = (row) => {
        if ((row.level || '') === 'warning') return 'border-amber-800 bg-amber-950/30 text-amber-300';
        if (row.type === 'RANDORI_TANPA_EMBU') return 'border-orange-800 bg-orange-950/30 text-orange-300';
        if (row.type === 'SALAH_GENDER' || row.type === 'CAMPURAN_TIDAK_VALID') return 'border-rose-800 bg-rose-950/30 text-rose-300';
        return 'border-red-800 bg-red-950/30 text-red-300';
    };

    const csvCellAuditV83 = (value) => {
        const text = String(value ?? '').replace(/\r?\n/g, ' ').trim();
        return '"' + text.replace(/"/g, '""') + '"';
    };

    function downloadAuditCsvV83() {
        if (!Array.isArray(auditRows) || auditRows.length === 0) {
            alert('Belum ada catatan audit untuk diunduh.');
            return;
        }

        const rows = [];
        rows.push([
            'LAPORAN AUDIT PELANGGARAN PENDAFTARAN MASSKENSHI'
        ]);
        rows.push([
            'Waktu Audit',
            auditGeneratedAtValue || '-'
        ]);
        rows.push([
            'Pelanggaran',
            Number(auditSummaryValue.error || 0),
            'Peringatan',
            Number(auditSummaryValue.warning || 0),
            'Kontingen Terdampak',
            Number(auditSummaryValue.kontingen || 0),
            'Total Catatan',
            Number(auditSummaryValue.total || auditRows.length)
        ]);
        rows.push([]);

        rows.push([
            'No',
            'Level',
            'Jenis Pelanggaran',
            'Kontingen',
            'Peserta / Tim',
            'Kelas',
            'Rule',
            'Catatan'
        ]);

        auditRows.forEach((row, idx) => {
            rows.push([
                idx + 1,
                String(row.level || 'error').toUpperCase(),
                typeLabel(row.type),
                row.kontingen || '-',
                row.peserta || '-',
                row.kelas || '-',
                row.rule || '-',
                row.detail || '-'
            ]);
        });

        // Separator semicolon lebih ramah Excel pada locale Indonesia.
        const csv = '\uFEFF' + rows
            .map(cols => cols.map(csvCellAuditV83).join(';'))
            .join('\r\n');

        const blob = new Blob([csv], {
            type: 'text/csv;charset=utf-8;'
        });

        const now = new Date();
        const pad = n => String(n).padStart(2, '0');
        const filename = `audit_pelanggaran_pendaftaran_${now.getFullYear()}${pad(now.getMonth()+1)}${pad(now.getDate())}_${pad(now.getHours())}${pad(now.getMinutes())}${pad(now.getSeconds())}.csv`;

        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = filename;
        document.body.appendChild(a);
        a.click();
        a.remove();
        window.setTimeout(() => URL.revokeObjectURL(url), 1500);
    }

    function renderAuditRows() {
        if (!auditBody) return;
        const q = (auditSearch?.value || '').toLowerCase().trim();
        const t = auditType?.value || '';

        const filtered = auditRows.filter(row => {
            if (t && row.type !== t) return false;
            if (!q) return true;
            return [
                row.kontingen,row.peserta,row.kelas,row.detail,row.rule,typeLabel(row.type)
            ].join(' ').toLowerCase().includes(q);
        });

        auditBody.innerHTML = filtered.map((row, idx) => `
            <tr class="${(row.level || '') === 'warning' ? 'bg-amber-950/5' : 'bg-slate-950/20'} hover:bg-slate-900/60 align-top">
                <td class="p-3 font-black text-slate-500">${idx + 1}</td>
                <td class="p-3"><span class="inline-flex rounded-lg border px-2 py-1 text-[9px] font-black ${typeClass(row)}">${esc(typeLabel(row.type))}</span></td>
                <td class="p-3"><div class="font-black text-white">${esc(row.kontingen || '-')}</div></td>
                <td class="p-3"><div class="font-bold text-slate-200">${esc(row.peserta || '-')}</div></td>
                <td class="p-3"><div class="font-bold text-cyan-200">${esc(row.kelas || '-')}</div></td>
                <td class="p-3">
                    <div class="${(row.level || '') === 'warning' ? 'text-amber-200' : 'text-rose-200'} font-bold leading-relaxed">${esc(row.detail || '-')}</div>
                    <div class="mt-1 text-[9px] text-slate-600">Rule: ${esc(row.rule || '-')}</div>
                </td>
            </tr>
        `).join('');

        const hasAny = auditRows.length > 0;
        const hasFiltered = filtered.length > 0;
        if (auditClean) auditClean.classList.toggle('hidden', hasAny);
        if (auditTableWrap) auditTableWrap.classList.toggle('hidden', !hasAny || !hasFiltered);
        if (auditEmptyFilter) auditEmptyFilter.classList.toggle('hidden', !hasAny || hasFiltered);
    }

    async function loadAuditPendaftaran() {
        if (!auditModal) return;
        auditModal.classList.remove('hidden');
        document.body.classList.add('overflow-hidden');
        auditLoading?.classList.remove('hidden');
        auditContent?.classList.add('hidden');
        auditError?.classList.add('hidden');
        if (auditDownload) auditDownload.disabled = true;

        try {
            const res = await fetch(`pengaturan_pertandingan.php?ajax_audit_pendaftaran=1&_=${Date.now()}`, {
                method: 'GET',
                credentials: 'same-origin',
                cache: 'no-store',
                headers: {'Accept':'application/json'}
            });
            const raw = await res.text();
            let data;
            try { data = JSON.parse(raw); }
            catch (e) { throw new Error('Respons audit bukan JSON yang valid. ' + raw.slice(0, 160)); }

            if (!res.ok || !data || data.ok !== true) {
                throw new Error(data?.message || `Audit gagal (HTTP ${res.status}).`);
            }

            auditRows = Array.isArray(data.issues) ? data.issues : [];
            const s = data.summary || {};
            auditGeneratedAtValue = String(data.generated_at || '');
            auditSummaryValue = {...s};

            document.getElementById('auditSumError').textContent = Number(s.error || 0);
            document.getElementById('auditSumWarning').textContent = Number(s.warning || 0);
            document.getElementById('auditSumKontingen').textContent = Number(s.kontingen || 0);
            document.getElementById('auditSumTotal').textContent = Number(s.total || 0);

            const gen = document.getElementById('auditGeneratedAt');
            if (gen) gen.textContent = `Audit server: ${data.generated_at || '-'} · ${Number(data.jumlah_mapping || 0)} mapping By Name · ${Number(data.jumlah_kontingen || 0)} kontingen`;

            const ruleInfo = document.getElementById('auditRuleInfo');
            if (ruleInfo) {
                ruleInfo.innerHTML = data.rule_randori_wajib_embu
                    ? '<b class="text-emerald-300">Randori wajib Embu: AKTIF.</b> Audit akan menandai atlet Randori yang belum mengikuti minimal 1 nomor Embu. Pemeriksaan gender dijalankan untuk kelas yang masih aktif di By Number. Mapping lama ditandai terpisah dan tidak dihitung sebagai salah gender.'
                    : '<b class="text-amber-300">Randori wajib Embu: NONAKTIF.</b> Kasus Randori tanpa Embu tidak ditandai sebagai pelanggaran. Pemeriksaan gender dijalankan untuk kelas yang masih aktif di By Number. Mapping lama ditandai terpisah dan tidak dihitung sebagai salah gender.';
            }

            if (auditSearch) auditSearch.value = '';
            if (auditType) auditType.value = '';
            renderAuditRows();

            auditLoading?.classList.add('hidden');
            auditContent?.classList.remove('hidden');
            if (auditDownload) auditDownload.disabled = auditRows.length === 0;
        } catch (err) {
            auditLoading?.classList.add('hidden');
            auditContent?.classList.add('hidden');
            if (auditDownload) auditDownload.disabled = true;
            if (auditError) {
                auditError.textContent = '⚠ ' + (err?.message || 'Audit pendaftaran gagal.');
                auditError.classList.remove('hidden');
            }
        }
    }

    auditBtn?.addEventListener('click', loadAuditPendaftaran);
    auditDownload?.addEventListener('click', downloadAuditCsvV83);
    auditRefresh?.addEventListener('click', loadAuditPendaftaran);
    auditClose?.addEventListener('click', () => {
        auditModal?.classList.add('hidden');
        document.body.classList.remove('overflow-hidden');
    });
    auditModal?.addEventListener('click', (e) => {
        if (e.target === auditModal) {
            auditModal.classList.add('hidden');
            document.body.classList.remove('overflow-hidden');
        }
    });
    auditSearch?.addEventListener('input', renderAuditRows);
    auditType?.addEventListener('change', renderAuditRows);
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && auditModal && !auditModal.classList.contains('hidden')) {
            auditModal.classList.add('hidden');
            document.body.classList.remove('overflow-hidden');
        }
    });
});
</script>
</body>
</html>
