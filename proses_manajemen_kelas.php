<?php
/**
 * proses_manajemen_kelas.php
 * MassKenshi V75 - Safe Guard Manajemen Kelas
 *
 * Prinsip:
 * - Admin only, POST only, CSRF wajib.
 * - Tidak ada CREATE/ALTER TABLE saat request operasional.
 * - Kelas yang sudah digunakan/drawing/historis tidak boleh diedit atau dihapus.
 * - Hapus semua hanya boleh bila seluruh kelas benar-benar belum digunakan.
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: login_admin.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $_SESSION['notif_pesan'] = 'Metode request tidak diizinkan. Perubahan kelas hanya boleh melalui POST.';
    $_SESSION['notif_tipe'] = 'gagal';
    header('Location: manajemen_kelas.php');
    exit;
}

$action = trim((string)($_POST['action'] ?? ''));
$tokenSistem = (string)($_SESSION['csrf_token'] ?? '');
$tokenInput = (string)($_POST['csrf_token'] ?? '');
if ($tokenSistem === '' || $tokenInput === '' || !hash_equals($tokenSistem, $tokenInput)) {
    $_SESSION['notif_pesan'] = 'Token keamanan CSRF tidak valid atau kedaluwarsa.';
    $_SESSION['notif_tipe'] = 'gagal';
    header('Location: manajemen_kelas.php');
    exit;
}

require_once 'config.php';
require_once __DIR__ . '/aturan_pool.php';
require_once __DIR__ . '/aturan_sistem_aktif.php';

function mkKelasTableExists(PDO $pdo, string $table): bool
{
    if (!preg_match('/^[A-Za-z0-9_]+$/', $table)) return false;
    try {
        $stmt = $pdo->prepare('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? LIMIT 1');
        $stmt->execute([$table]);
        return (bool)$stmt->fetchColumn();
    } catch (Throwable $e) {
        return false;
    }
}

function mkKelasColumnExists(PDO $pdo, string $table, string $column): bool
{
    if (!preg_match('/^[A-Za-z0-9_]+$/', $table) || !preg_match('/^[A-Za-z0-9_]+$/', $column)) return false;
    try {
        $stmt = $pdo->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ? LIMIT 1');
        $stmt->execute([$table, $column]);
        return (bool)$stmt->fetchColumn();
    } catch (Throwable $e) {
        return false;
    }
}

function mkKelasSchemaReady(PDO $pdo): void
{
    $required = [
        'durasi_menit', 'durasi_override_detik', 'juara_3_bersama', 'juara_3_override',
        'status_medali', 'embu_min_override_detik', 'embu_max_override_detik',
        'embu_denda_waktu_override', 'aturan_sistem_mode',
        'sistem_pertandingan_override', 'aturan_snapshot_locked'
    ];
    foreach ($required as $column) {
        if (!mkKelasColumnExists($pdo, 'master_kelas', $column)) {
            throw new RuntimeException('Struktur master_kelas belum lengkap (kolom ' . $column . ' belum tersedia). Jalankan installer/migrasi schema MassKenshi terlebih dahulu.');
        }
    }
}

function mkKelasHasValue(PDO $pdo, string $table, string $column, $value): bool
{
    if (!mkKelasColumnExists($pdo, $table, $column)) return false;
    $sql = "SELECT 1 FROM `{$table}` WHERE `{$column}` = ? LIMIT 1";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$value]);
    return (bool)$stmt->fetchColumn();
}

function mkKelasUsageReasons(PDO $pdo, array $kelas): array
{
    $id = (int)($kelas['id'] ?? 0);
    $nama = trim((string)($kelas['nama_kategori'] ?? ''));
    $reasons = [];

    if (!empty($kelas['aturan_snapshot_locked'])) {
        $reasons[] = 'snapshot drawing sudah terkunci';
    }

    $statusDrawing = strtolower(trim((string)($kelas['status_drawing'] ?? '')));
    if ($statusDrawing !== '' && !in_array($statusDrawing, ['belum diundi', 'belum', 'none'], true)) {
        $reasons[] = 'status drawing sudah ' . (string)$kelas['status_drawing'];
    }

    $byId = [
        ['pendaftaran_atlet', 'kelas_id', 'pendaftaran atlet'],
        ['hasil_drawing', 'kelas_id', 'hasil drawing'],
        ['hasil_embu', 'kelas_id', 'hasil Embu'],
        ['penilaian_embu_disahkan', 'kelas_id', 'nilai Embu disahkan'],
        ['pertandingan', 'kelas_id', 'bagan/pertandingan Randori'],
        ['jadwal_pertandingan', 'kelas_id', 'jadwal pertandingan'],
        ['rundown_detail', 'master_kelas_id', 'rundown pertandingan'],
        ['randori_warning_log', 'kelas_id', 'log pelanggaran Randori'],
        ['randori_score_breakdown', 'kelas_id', 'breakdown skor Randori'],
        ['perolehan_medali', 'kelas_id', 'perolehan medali'],
        ['klasemen_juara', 'kelas_id', 'klasemen juara'],
        ['festival_pool_peserta', 'kelas_id', 'pool Festival'],
        ['festival_drawing_state', 'kelas_id', 'state drawing Festival'],
        ['festival_drawing_audit', 'kelas_id', 'audit drawing Festival'],
        ['drawing_protocol_state', 'kelas_id', 'state protokol drawing'],
        ['drawing_protocol_audit', 'kelas_id', 'audit protokol drawing'],
        ['drawing_audit_log', 'kelas_id', 'audit drawing'],
        ['drawing_audit_log_v2', 'kelas_id', 'audit drawing V2'],
        ['kelas_rule_snapshot', 'kelas_id', 'snapshot aturan kelas'],
        ['drawing_rule_snapshot', 'kelas_id', 'snapshot aturan drawing'],
        ['log_skor_bagan', 'kelas_id', 'log skor bagan'],
    ];

    foreach ($byId as [$table, $column, $label]) {
        try {
            if ($id > 0 && mkKelasHasValue($pdo, $table, $column, $id)) {
                $reasons[] = $label;
            }
        } catch (Throwable $e) {
            // Tabel opsional/versi lama: tidak menggagalkan pemeriksaan lainnya.
        }
    }

    if ($nama !== '') {
        $byName = [
            ['pendaftaran_by_number', 'kategori_tanding', 'pendaftaran by number'],
            ['pemetaan_by_name', 'kategori_tanding', 'pemetaan by name'],
        ];
        foreach ($byName as [$table, $column, $label]) {
            try {
                if (!mkKelasColumnExists($pdo, $table, $column)) continue;
                $stmt = $pdo->prepare("SELECT 1 FROM `{$table}` WHERE LOWER(TRIM(`{$column}`)) = LOWER(TRIM(?)) LIMIT 1");
                $stmt->execute([$nama]);
                if ($stmt->fetchColumn()) $reasons[] = $label;
            } catch (Throwable $e) {
            }
        }
    }

    return array_values(array_unique($reasons));
}


function mkKelasCleanupUnusedConfig(PDO $pdo, int $kelasId): void
{
    if ($kelasId <= 0) return;
    $optional = [
        ['kelas_format_config', 'kelas_id'],
    ];
    foreach ($optional as [$table, $column]) {
        if (!mkKelasColumnExists($pdo, $table, $column)) continue;
        $stmt = $pdo->prepare("DELETE FROM `{$table}` WHERE `{$column}` = ?");
        $stmt->execute([$kelasId]);
    }
}

function mkKelasAssertUnused(PDO $pdo, array $kelas, string $verb): void
{
    $reasons = mkKelasUsageReasons($pdo, $kelas);
    if ($reasons) {
        $nama = trim((string)($kelas['nama_kategori'] ?? 'kelas ini'));
        throw new RuntimeException($nama . ' tidak boleh ' . $verb . ' karena sudah digunakan: ' . implode(', ', array_slice($reasons, 0, 5)) . '. Gunakan prosedur reset resmi bila memang ingin memulai ulang data pertandingan.');
    }
}

function mkKelasAssertUniqueName(PDO $pdo, string $nama, int $excludeId = 0): void
{
    $sql = 'SELECT id FROM master_kelas WHERE LOWER(TRIM(nama_kategori)) = LOWER(TRIM(?))';
    $args = [$nama];
    if ($excludeId > 0) {
        $sql .= ' AND id <> ?';
        $args[] = $excludeId;
    }
    $sql .= ' LIMIT 1';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($args);
    if ($stmt->fetchColumn()) {
        throw new RuntimeException('Nama kelas sudah ada. Gunakan nama kategori yang unik agar pendaftaran, drawing, dan hasil tidak ambigu.');
    }
}

function mkKelasJenis(string $raw): string
{
    $v = strtoupper(trim($raw));
    if ($v === 'RANDORI') return 'Randori';
    if ($v === 'EMBU') return 'Embu';
    throw new RuntimeException('Jenis lomba tidak valid.');
}

function mkKelasText(string $value, int $max, string $label): string
{
    $value = trim($value);
    if ($value === '') throw new RuntimeException($label . ' wajib diisi.');
    if (function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') > $max : strlen($value) > $max) {
        throw new RuntimeException($label . ' terlalu panjang. Maksimal ' . $max . ' karakter.');
    }
    return $value;
}

function tentukanJumlahAtletPerPeserta(string $jenisLomba, string $kelompokTanding, string $namaKategori): int
{
    $jenis = strtoupper(trim($jenisLomba));
    $penanda = strtoupper(trim($kelompokTanding . ' ' . $namaKategori));
    if ($jenis === 'RANDORI') return 1;
    if ($jenis === 'EMBU' && strpos($penanda, 'TANDOKU') !== false) return 1;
    if ($jenis === 'EMBU') return 2;
    return 1;
}

function bacaDurasiOverrideDetik(array $src): ?int
{
    if (empty($src['gunakan_durasi_override'])) return null;
    $m = max(0, min(60, (int)($src['durasi_override_menit'] ?? 0)));
    $d = max(0, min(59, (int)($src['durasi_override_detik_sisa'] ?? 0)));
    $total = ($m * 60) + $d;
    if ($total <= 0) throw new RuntimeException('Durasi override harus lebih dari 0 detik.');
    return min(3600, $total);
}

function bacaOverrideWaktuEmbu(array $src): array
{
    if (empty($src['gunakan_waktu_embu_override'])) return ['min' => null, 'max' => null, 'denda' => null];
    $minM = max(0, min(60, (int)($src['embu_min_menit'] ?? 0)));
    $minD = max(0, min(59, (int)($src['embu_min_detik'] ?? 0)));
    $maxM = max(0, min(60, (int)($src['embu_max_menit'] ?? 0)));
    $maxD = max(0, min(59, (int)($src['embu_max_detik'] ?? 0)));
    $min = min(3600, ($minM * 60) + $minD);
    $max = min(3600, ($maxM * 60) + $maxD);
    $denda = max(0.0, min(100.0, (float)($src['embu_denda_waktu_override'] ?? 0)));
    if ($min <= 0 || $max <= 0) throw new RuntimeException('Batas waktu override Embu harus lebih dari 0 detik.');
    if ($min > $max) throw new RuntimeException('Batas minimum override Embu tidak boleh melebihi batas maksimum.');
    return ['min' => $min, 'max' => $max, 'denda' => $denda];
}

function bacaAturanPodiumForm(array $src, array $config, string $jenisLomba): array
{
    $mode = strtolower(trim((string)($src['juara_3_mode'] ?? 'default')));
    $override = null;
    if ($mode === 'bersama') $override = 1;
    elseif ($mode === 'tunggal') $override = 0;
    $effective = $override === null ? mkDefaultJuara3Bersama($config, $jenisLomba) : $override;
    $status = strtoupper(trim((string)($src['status_medali'] ?? 'MEDALI')));
    if (!in_array($status, ['MEDALI', 'EKSIBISI', 'FESTIVAL'], true)) $status = 'MEDALI';
    return ['override' => $override, 'effective' => $effective, 'status_medali' => $status];
}

function bacaModeSistemV58(array $src): string
{
    $mode = strtoupper(trim((string)($src['aturan_sistem_mode'] ?? 'FOLLOW')));
    return in_array($mode, ['FOLLOW', 'OVERRIDE'], true) ? $mode : 'FOLLOW';
}

function sistemLegacyUntukKelas(PDO $pdo, string $jenisLomba, string $mode, ?string $override): string
{
    if ($mode === 'OVERRIDE' && trim((string)$override) !== '') return mkV58NormalizeSistem((string)$override);
    if (strcasecmp(trim($jenisLomba), 'Randori') === 0) return mkV58GetRandoriDefault($pdo);
    if (mkV58GetEmbuMode($pdo) === 'MANUAL') return mkV58GetEmbuManualDefault($pdo);
    return 'Babak 1 Babak 2 (Non Pool)';
}

function validasiOverrideSistem(string $jenisLomba, string $mode, ?string $override): ?string
{
    if ($mode !== 'OVERRIDE') return null;
    $override = mkV58NormalizeSistem((string)$override);
    if ($override === '') throw new RuntimeException('Sistem pertandingan override wajib dipilih.');
    $allowedRandori = ['Sistem Gugur (Single Elimination)', 'Double Eliminasi'];
    $allowedEmbu = ['Babak Penyisihan (Pool)', 'Babak 1 Babak 2 (Non Pool)', 'Double Eliminasi', '1 x Main'];
    $allowed = strcasecmp(trim($jenisLomba), 'Randori') === 0 ? $allowedRandori : $allowedEmbu;
    if (!in_array($override, $allowed, true)) throw new RuntimeException('Sistem pertandingan override tidak valid untuk jenis lomba tersebut.');
    return $override;
}

try {
    mkKelasSchemaReady($pdo);
    $configAturanAktif = mkLoadAturanAktif($pdo);

    if ($action === 'tambah_satuan') {
        $nama = strtoupper(mkKelasText((string)($_POST['nama_kategori'] ?? ''), 150, 'Nama kategori'));
        $jenis = mkKelasJenis((string)($_POST['jenis_lomba'] ?? ''));
        $kelompok = strtoupper(mkKelasText((string)($_POST['kelompok_tanding'] ?? ''), 50, 'Kelompok tanding'));
        mkKelasAssertUniqueName($pdo, $nama);

        $maxPool = max(2, min(32, (int)($_POST['max_peserta_pool'] ?? 8)));
        $jumlahAtlet = tentukanJumlahAtletPerPeserta($jenis, $kelompok, $nama);
        $durasiOverride = bacaDurasiOverrideDetik($_POST);
        $waktuEmbuOverride = bacaOverrideWaktuEmbu($_POST);
        $durasiMenit = $durasiOverride ? max(1, (int)ceil($durasiOverride / 60)) : 2;
        $podium = bacaAturanPodiumForm($_POST, $configAturanAktif, $jenis);
        $modeSistem = bacaModeSistemV58($_POST);
        $overrideSistem = validasiOverrideSistem($jenis, $modeSistem, $_POST['sistem_pertandingan_override'] ?? null);
        $sistemLegacy = sistemLegacyUntukKelas($pdo, $jenis, $modeSistem, $overrideSistem);

        $stmt = $pdo->prepare("INSERT INTO master_kelas
            (nama_kategori, jenis_lomba, kelompok_tanding, sistem_pertandingan, aturan_sistem_mode, sistem_pertandingan_override, aturan_snapshot_locked,
             max_peserta_pool, jumlah_atlet, durasi_menit, durasi_override_detik, embu_min_override_detik, embu_max_override_detik,
             embu_denda_waktu_override, juara_3_override, juara_3_bersama, status_medali, status_aktif)
            VALUES
            (:nama, :jenis, :kelompok, :sistem, :mode, :override_sistem, 0,
             :max_pool, :jml, :durasi, :durasi_override, :embu_min, :embu_max,
             :embu_denda, :j3_override, :j3_effective, :status_medali, 1)");
        $stmt->execute([
            ':nama' => $nama, ':jenis' => $jenis, ':kelompok' => $kelompok, ':sistem' => $sistemLegacy,
            ':mode' => $modeSistem, ':override_sistem' => $overrideSistem,
            ':max_pool' => $maxPool, ':jml' => $jumlahAtlet, ':durasi' => $durasiMenit,
            ':durasi_override' => $durasiOverride, ':embu_min' => $waktuEmbuOverride['min'], ':embu_max' => $waktuEmbuOverride['max'],
            ':embu_denda' => $waktuEmbuOverride['denda'], ':j3_override' => $podium['override'], ':j3_effective' => $podium['effective'],
            ':status_medali' => $podium['status_medali']
        ]);
        $_SESSION['notif_pesan'] = 'Master kelas ' . $nama . ' berhasil ditambahkan (mode sistem: ' . $modeSistem . ').';
        $_SESSION['notif_tipe'] = 'sukses';

    } elseif ($action === 'tambah_masal') {
        $data = trim((string)($_POST['data_masal'] ?? ''));
        if ($data === '') throw new RuntimeException('Data masal tidak boleh kosong.');
        $baris = preg_split('/\r\n|\r|\n/', $data);
        $berhasil = 0;
        $gagal = 0;
        $pdo->beginTransaction();

        $stmt = $pdo->prepare("INSERT INTO master_kelas
            (nama_kategori, jenis_lomba, kelompok_tanding, sistem_pertandingan, aturan_sistem_mode, sistem_pertandingan_override, aturan_snapshot_locked,
             max_peserta_pool, jumlah_atlet, durasi_menit, durasi_override_detik, embu_min_override_detik, embu_max_override_detik,
             embu_denda_waktu_override, juara_3_override, juara_3_bersama, status_medali, status_aktif)
            VALUES
            (:nama, :jenis, :kelompok, :sistem, :mode, :override_sistem, 0,
             :max_pool, :jml, :durasi, NULL, NULL, NULL, NULL, NULL, :j3_effective, 'MEDALI', 1)");

        foreach ($baris as $line) {
            $line = trim((string)$line);
            if ($line === '') continue;
            $kolom = array_map('trim', explode('|', $line));
            if (count($kolom) < 3) { $gagal++; continue; }

            try {
                $nama = strtoupper(mkKelasText((string)($kolom[0] ?? ''), 150, 'Nama kategori'));
                $jenis = mkKelasJenis((string)($kolom[1] ?? ''));
                $kelompok = strtoupper(mkKelasText((string)($kolom[2] ?? ''), 50, 'Kelompok tanding'));
                mkKelasAssertUniqueName($pdo, $nama);

                $sistemRaw = trim((string)($kolom[3] ?? ''));
                $modeSistem = 'FOLLOW';
                $overrideSistem = null;
                if ($sistemRaw !== '' && !in_array(strtoupper($sistemRaw), ['FOLLOW', 'IKUTI ATURAN AKTIF', 'DEFAULT'], true)) {
                    $modeSistem = 'OVERRIDE';
                    $overrideSistem = validasiOverrideSistem($jenis, $modeSistem, $sistemRaw);
                }
                $sistemLegacy = sistemLegacyUntukKelas($pdo, $jenis, $modeSistem, $overrideSistem);
                $maxPool = isset($kolom[4]) && is_numeric($kolom[4]) ? max(2, min(32, (int)$kolom[4])) : ($jenis === 'Randori' ? 8 : 6);
                $jumlahAtlet = tentukanJumlahAtletPerPeserta($jenis, $kelompok, $nama);
                $j3 = mkDefaultJuara3Bersama($configAturanAktif, $jenis);

                $stmt->execute([
                    ':nama' => $nama, ':jenis' => $jenis, ':kelompok' => $kelompok, ':sistem' => $sistemLegacy,
                    ':mode' => $modeSistem, ':override_sistem' => $overrideSistem,
                    ':max_pool' => $maxPool, ':jml' => $jumlahAtlet, ':durasi' => 2, ':j3_effective' => $j3
                ]);
                $berhasil++;
            } catch (Throwable $rowError) {
                $gagal++;
            }
        }

        $pdo->commit();
        $_SESSION['notif_pesan'] = "Tambah masal selesai. Berhasil {$berhasil} kelas; {$gagal} baris diabaikan/gagal. Kolom SISTEM sekarang diterapkan: kosong/FOLLOW = mengikuti aturan aktif, nilai sistem = override kelas.";
        $_SESSION['notif_tipe'] = $berhasil > 0 ? 'sukses' : 'gagal';

    } elseif ($action === 'edit') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id <= 0) throw new RuntimeException('ID kelas tidak valid.');
        $stCurrent = $pdo->prepare('SELECT * FROM master_kelas WHERE id = ? LIMIT 1');
        $stCurrent->execute([$id]);
        $current = $stCurrent->fetch(PDO::FETCH_ASSOC);
        if (!$current) throw new RuntimeException('Master kelas tidak ditemukan.');

        mkKelasAssertUnused($pdo, $current, 'diedit');

        $nama = strtoupper(mkKelasText((string)($_POST['nama_kategori'] ?? ''), 150, 'Nama kategori'));
        $jenis = mkKelasJenis((string)($_POST['jenis_lomba'] ?? ''));
        $kelompok = strtoupper(mkKelasText((string)($_POST['kelompok_tanding'] ?? ''), 50, 'Kelompok tanding'));
        mkKelasAssertUniqueName($pdo, $nama, $id);

        $maxPool = max(2, min(32, (int)($_POST['max_peserta_pool'] ?? 8)));
        $jumlahAtlet = tentukanJumlahAtletPerPeserta($jenis, $kelompok, $nama);
        $durasiOverride = bacaDurasiOverrideDetik($_POST);
        $waktuEmbuOverride = bacaOverrideWaktuEmbu($_POST);
        $durasiMenit = $durasiOverride ? max(1, (int)ceil($durasiOverride / 60)) : 2;
        $podium = bacaAturanPodiumForm($_POST, $configAturanAktif, $jenis);
        $modeSistem = bacaModeSistemV58($_POST);
        $overrideSistem = validasiOverrideSistem($jenis, $modeSistem, $_POST['sistem_pertandingan_override'] ?? null);
        $sistemLegacy = sistemLegacyUntukKelas($pdo, $jenis, $modeSistem, $overrideSistem);

        $stmt = $pdo->prepare("UPDATE master_kelas SET
            nama_kategori = :nama, jenis_lomba = :jenis, kelompok_tanding = :kelompok,
            sistem_pertandingan = :sistem, aturan_sistem_mode = :mode,
            sistem_pertandingan_override = :override_sistem, max_peserta_pool = :max_pool,
            jumlah_atlet = :jml, durasi_menit = :durasi, durasi_override_detik = :durasi_override,
            embu_min_override_detik = :embu_min, embu_max_override_detik = :embu_max,
            embu_denda_waktu_override = :embu_denda, juara_3_override = :j3_override,
            juara_3_bersama = :j3_effective, status_medali = :status_medali WHERE id = :id");
        $stmt->execute([
            ':nama' => $nama, ':jenis' => $jenis, ':kelompok' => $kelompok, ':sistem' => $sistemLegacy,
            ':mode' => $modeSistem, ':override_sistem' => $overrideSistem,
            ':max_pool' => $maxPool, ':jml' => $jumlahAtlet, ':durasi' => $durasiMenit,
            ':durasi_override' => $durasiOverride, ':embu_min' => $waktuEmbuOverride['min'], ':embu_max' => $waktuEmbuOverride['max'],
            ':embu_denda' => $waktuEmbuOverride['denda'], ':j3_override' => $podium['override'], ':j3_effective' => $podium['effective'],
            ':status_medali' => $podium['status_medali'], ':id' => $id
        ]);
        $_SESSION['notif_pesan'] = 'Master kelas ' . $nama . ' berhasil diperbarui.';
        $_SESSION['notif_tipe'] = 'sukses';

    } elseif ($action === 'hapus') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id <= 0) throw new RuntimeException('ID kelas tidak valid.');
        $st = $pdo->prepare('SELECT * FROM master_kelas WHERE id = ? LIMIT 1');
        $st->execute([$id]);
        $kelas = $st->fetch(PDO::FETCH_ASSOC);
        if (!$kelas) throw new RuntimeException('Master kelas tidak ditemukan.');
        mkKelasAssertUnused($pdo, $kelas, 'dihapus');

        $pdo->beginTransaction();
        mkKelasCleanupUnusedConfig($pdo, $id);
        $stmt = $pdo->prepare('DELETE FROM master_kelas WHERE id = ?');
        $stmt->execute([$id]);
        $pdo->commit();
        $_SESSION['notif_pesan'] = 'Master kelas ' . (string)$kelas['nama_kategori'] . ' berhasil dihapus karena belum pernah digunakan.';
        $_SESSION['notif_tipe'] = 'sukses';

    } elseif ($action === 'hapus_semua_kelas') {
        if ((string)($_POST['konfirmasi_hapus_semua'] ?? '') !== 'HAPUS SEMUA') {
            throw new RuntimeException('Konfirmasi hapus semua tidak sesuai.');
        }
        $kelasList = $pdo->query('SELECT * FROM master_kelas ORDER BY id')->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $blocked = [];
        foreach ($kelasList as $kelas) {
            $reasons = mkKelasUsageReasons($pdo, $kelas);
            if ($reasons) {
                $blocked[] = (string)$kelas['nama_kategori'] . ' (' . implode(', ', array_slice($reasons, 0, 2)) . ')';
                if (count($blocked) >= 5) break;
            }
        }
        if ($blocked) {
            throw new RuntimeException('Hapus semua dibatalkan karena ada kelas yang sudah digunakan: ' . implode('; ', $blocked) . '. Reset data pertandingan harus dilakukan melalui prosedur resmi terlebih dahulu.');
        }

        $jumlah = count($kelasList);
        $pdo->beginTransaction();
        if (mkKelasColumnExists($pdo, 'kelas_format_config', 'kelas_id')) {
            $pdo->exec('DELETE FROM kelas_format_config');
        }
        $pdo->exec('DELETE FROM master_kelas');
        $pdo->commit();
        $_SESSION['notif_pesan'] = $jumlah > 0 ? "Berhasil menghapus {$jumlah} kelas yang seluruhnya belum pernah digunakan." : 'Master kelas sudah kosong.';
        $_SESSION['notif_tipe'] = 'sukses';

    } else {
        throw new RuntimeException('Aksi manajemen kelas tidak dikenal.');
    }

} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    if ($e instanceof PDOException) {
        error_log('[MANAJEMEN KELAS V75] ' . $e->getMessage());
        $_SESSION['notif_pesan'] = 'Gagal memproses karena kesalahan database. Tidak ada perubahan setengah jalan yang dipertahankan.';
    } else {
        $_SESSION['notif_pesan'] = 'Gagal memproses: ' . $e->getMessage();
    }
    $_SESSION['notif_tipe'] = 'gagal';
}

if (($_SESSION['notif_tipe'] ?? '') === 'sukses') {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

header('Location: manajemen_kelas.php');
exit;
