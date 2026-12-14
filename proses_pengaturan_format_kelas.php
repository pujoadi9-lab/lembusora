<?php
/**
 * proses_pengaturan_format_kelas.php
 * MASSKENSHI V78 SAFE GUARD
 * Menyimpan konfigurasi format pada tabel kelas_format_config.
 * Tidak menulis langsung ke master_kelas, drawing, skor, rundown, hasil, medali, atau pengesahan.
 * Catatan: kelas_format_config dapat dibaca oleh resolver medali/juara umum pada modul lain.
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once 'config.php';

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: login_admin.php');
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Method Not Allowed');
}

function kembaliDenganNotif(string $tipe, string $pesan, int $kelasId = 0): void {
    $_SESSION['notif_format_pesan'] = $pesan;
    $_SESSION['notif_format_tipe'] = $tipe;
    $url = 'pengaturan_format_kelas.php';
    if ($kelasId > 0) {
        $url .= '?kelas_id=' . $kelasId;
    }
    header('Location: ' . $url);
    exit;
}

function tabelAda(PDO $pdo, string $nama): bool {
    static $cache = [];
    if (isset($cache[$nama])) return $cache[$nama];
    $allowed = [
        'kelas_format_config', 'drawing_rule_snapshot', 'kelas_rule_snapshot',
        'hasil_drawing', 'pertandingan', 'jadwal_pertandingan', 'rundown_detail',
        'hasil_embu', 'penilaian_embu_disahkan', 'log_skor_bagan',
        'perolehan_medali', 'klasemen_juara', 'festival_pool_peserta'
    ];
    if (!in_array($nama, $allowed, true)) return false;
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?');
    $stmt->execute([$nama]);
    return $cache[$nama] = ((int)$stmt->fetchColumn() > 0);
}

function kolomAda(PDO $pdo, string $tabel, string $kolom): bool {
    static $cache = [];
    $key = $tabel . '.' . $kolom;
    if (isset($cache[$key])) return $cache[$key];
    $allowed = [
        'master_kelas.aturan_snapshot_locked',
        'drawing_rule_snapshot.kelas_id', 'kelas_rule_snapshot.kelas_id',
        'hasil_drawing.kelas_id', 'pertandingan.kelas_id', 'jadwal_pertandingan.kelas_id',
        'rundown_detail.master_kelas_id', 'hasil_embu.kelas_id',
        'penilaian_embu_disahkan.kelas_id', 'log_skor_bagan.kelas_id',
        'perolehan_medali.kelas_id', 'klasemen_juara.kelas_id',
        'festival_pool_peserta.kelas_id'
    ];
    if (!in_array($key, $allowed, true)) return false;
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
    $stmt->execute([$tabel, $kolom]);
    return $cache[$key] = ((int)$stmt->fetchColumn() > 0);
}

function kelasFormatLockReason(PDO $pdo, array $kelas): ?string {
    $kelasId = (int)($kelas['id'] ?? 0);
    if ($kelasId <= 0) return 'Kelas pertandingan tidak valid.';

    if (strcasecmp(trim((string)($kelas['status_drawing'] ?? '')), 'Sudah Diundi') === 0) {
        return 'status drawing sudah dikunci';
    }

    if (array_key_exists('aturan_snapshot_locked', $kelas) && (int)$kelas['aturan_snapshot_locked'] === 1) {
        return 'snapshot aturan kelas sudah dikunci';
    }

    $checks = [
        ['drawing_rule_snapshot', 'kelas_id', 'snapshot drawing'],
        ['kelas_rule_snapshot', 'kelas_id', 'snapshot aturan kelas'],
        ['hasil_drawing', 'kelas_id', 'hasil drawing'],
        ['pertandingan', 'kelas_id', 'bagan/pertandingan'],
        ['jadwal_pertandingan', 'kelas_id', 'jadwal pertandingan'],
        ['rundown_detail', 'master_kelas_id', 'rundown pertandingan'],
        ['hasil_embu', 'kelas_id', 'hasil Embu'],
        ['penilaian_embu_disahkan', 'kelas_id', 'nilai Embu yang disahkan'],
        ['log_skor_bagan', 'kelas_id', 'skor bagan'],
        ['perolehan_medali', 'kelas_id', 'perolehan medali'],
        ['klasemen_juara', 'kelas_id', 'klasemen juara'],
        ['festival_pool_peserta', 'kelas_id', 'drawing Festival'],
    ];

    foreach ($checks as [$tabel, $kolom, $label]) {
        if (!tabelAda($pdo, $tabel) || !kolomAda($pdo, $tabel, $kolom)) continue;
        $sql = "SELECT 1 FROM `{$tabel}` WHERE `{$kolom}` = ? LIMIT 1";
        $st = $pdo->prepare($sql);
        $st->execute([$kelasId]);
        if ($st->fetchColumn()) return $label . ' sudah tersedia';
    }

    return null;
}

function nilaiPilihan(string $value, array $allowed, string $default): string {
    return in_array($value, $allowed, true) ? $value : $default;
}

$action = $_POST['action'] ?? '';
$kelasId = (int)($_POST['kelas_id'] ?? 0);

try {
    $tokenSistem = $_SESSION['csrf_token'] ?? '';
    $tokenInput = $_POST['csrf_token'] ?? '';
    if ($tokenSistem === '' || !hash_equals($tokenSistem, $tokenInput)) {
        throw new RuntimeException('Token keamanan CSRF tidak valid atau kedaluwarsa.');
    }

    if (!tabelAda($pdo, 'kelas_format_config')) {
        throw new RuntimeException('Tabel kelas_format_config belum tersedia. Jalankan install_format_pertandingan_tahap1.sql terlebih dahulu.');
    }

    if ($kelasId <= 0) {
        throw new RuntimeException('Kelas pertandingan tidak valid.');
    }

    $hasSnapshotLock = kolomAda($pdo, 'master_kelas', 'aturan_snapshot_locked');
    $sqlKelas = "SELECT id, nama_kategori, jenis_lomba, kelompok_tanding, status_drawing" .
        ($hasSnapshotLock ? ", aturan_snapshot_locked" : "") .
        " FROM master_kelas WHERE id = ? LIMIT 1";
    $stmtKelas = $pdo->prepare($sqlKelas);
    $stmtKelas->execute([$kelasId]);
    $kelas = $stmtKelas->fetch(PDO::FETCH_ASSOC);
    if (!$kelas) {
        throw new RuntimeException('Master kelas tidak ditemukan.');
    }

    $lockReason = kelasFormatLockReason($pdo, $kelas);
    if ($lockReason !== null) {
        throw new RuntimeException('Konfigurasi format kelas dikunci karena ' . $lockReason . '. Jangan ubah format kelas yang sudah masuk proses/histori pertandingan.');
    }

    if ($action === 'legacy') {
        $stmt = $pdo->prepare("UPDATE kelas_format_config SET aktifkan_format_baru = 0 WHERE kelas_id = ?");
        $stmt->execute([$kelasId]);
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        kembaliDenganNotif('sukses', 'Format baru dinonaktifkan. Kelas kembali menggunakan sistem pertandingan lama yang sudah berjalan.', $kelasId);
    }

    if ($action !== 'save') {
        throw new RuntimeException('Aksi tidak dikenali.');
    }

    $aktif = ((int)($_POST['aktifkan_format_baru'] ?? 0) === 1) ? 1 : 0;
    $jenisLomba = strtoupper(trim((string)$kelas['jenis_lomba']));

    $jenisDetail = strtoupper(trim((string)($_POST['jenis_pertandingan_detail'] ?? 'AUTO')));
    if ($jenisLomba === 'RANDORI') {
        $jenisDetail = 'RANDORI';
    } else {
        $jenisDetail = nilaiPilihan($jenisDetail, ['EMBU_TANDOKU', 'EMBU_BERPASANGAN', 'EMBU_BEREGU', 'EMBU_LAIN'], 'EMBU_LAIN');
    }

    $statusKelas = nilaiPilihan(strtoupper(trim((string)($_POST['status_kelas'] ?? 'PRESTASI'))), ['PRESTASI', 'FESTIVAL', 'EKSIBISI'], 'PRESTASI');
    $formatPrestasi = nilaiPilihan(strtoupper(trim((string)($_POST['format_prestasi'] ?? 'NORMAL'))), ['NORMAL', 'HYBRID_POOL_FINAL'], 'NORMAL');

    $minPesertaPrestasi = max(2, min(64, (int)($_POST['min_peserta_prestasi'] ?? 5)));
    $maxPesertaLangsung = max(2, min(64, (int)($_POST['max_peserta_langsung'] ?? 8)));
    $maxPesertaPool = max(2, min(32, (int)($_POST['max_peserta_pool'] ?? 8)));
    if ($maxPesertaLangsung < $minPesertaPrestasi) {
        throw new RuntimeException('Maksimal peserta tanpa pembagian pool tidak boleh lebih kecil dari minimal peserta kelas prestasi.');
    }
    $jumlahLolosPool = max(1, min(4, (int)($_POST['jumlah_lolos_pool'] ?? 1)));
    $metodePembagian = nilaiPilihan(strtoupper(trim((string)($_POST['metode_pembagian'] ?? 'SEIMBANG'))), ['SEIMBANG', 'MANUAL'], 'SEIMBANG');
    $putaranDrawing = (int)($_POST['jumlah_putaran_drawing'] ?? 3);
    if (!in_array($putaranDrawing, [1, 3], true)) {
        $putaranDrawing = 3;
    }

    $format = 'NORMAL';
    $sistemPool = 'NONE';
    $sistemChampionship = 'NONE';
    $jumlahPenampilan = 1;
    $juara3Bersama = 1;
    $hitungJuaraUmum = 1;

    if ($statusKelas === 'FESTIVAL') {
        if ($jenisLomba !== 'EMBU' || $jenisDetail !== 'EMBU_TANDOKU') {
            throw new RuntimeException('Format Festival pada tahap ini hanya diperbolehkan untuk kelas Embu Tandoku.');
        }
        $format = 'FESTIVAL_POOL';
        $maxPesertaPool = 4; // Aturan Festival Tandoku: maksimal 4 peserta/pool.
        $sistemPool = 'FESTIVAL_RANKING';
        $jumlahLolosPool = 0;
        $sistemChampionship = 'NONE';
        $jumlahPenampilan = 1;
        $juara3Bersama = 1;
        $hitungJuaraUmum = 0;
    } elseif ($statusKelas === 'EKSIBISI') {
        $format = 'EXHIBITION';
        $sistemPool = 'NONE';
        $jumlahLolosPool = 0;
        $sistemChampionship = 'NONE';
        $jumlahPenampilan = 1;
        $juara3Bersama = 0;
        $hitungJuaraUmum = 0;
    } else {
        $statusKelas = 'PRESTASI';
        $hitungJuaraUmum = 1;
        if ($formatPrestasi === 'HYBRID_POOL_FINAL') {
            $format = 'HYBRID_POOL_FINAL';
            $sistemPool = 'DOUBLE_ELIMINATION';
            $sistemChampionship = 'SINGLE_ELIMINATION';
            $jumlahLolosPool = max(1, $jumlahLolosPool);
        } else {
            $format = 'NORMAL';
            $sistemPool = 'NONE';
            $sistemChampionship = 'NONE';
        }
    }

    $sql = "
        INSERT INTO kelas_format_config (
            kelas_id, aktifkan_format_baru, jenis_pertandingan_detail, status_kelas,
            format_pertandingan, min_peserta_prestasi, max_peserta_langsung,
            max_peserta_pool, sistem_pool, jumlah_lolos_pool, sistem_championship,
            metode_pembagian, jumlah_putaran_drawing, jumlah_penampilan,
            juara_3_bersama, hitung_juara_umum
        ) VALUES (
            :kelas_id, :aktif, :jenis_detail, :status_kelas,
            :format, :min_prestasi, :max_langsung,
            :max_pool, :sistem_pool, :lolos_pool, :sistem_championship,
            :metode, :putaran, :penampilan, :juara3, :hitung
        )
        ON DUPLICATE KEY UPDATE
            aktifkan_format_baru = VALUES(aktifkan_format_baru),
            jenis_pertandingan_detail = VALUES(jenis_pertandingan_detail),
            status_kelas = VALUES(status_kelas),
            format_pertandingan = VALUES(format_pertandingan),
            min_peserta_prestasi = VALUES(min_peserta_prestasi),
            max_peserta_langsung = VALUES(max_peserta_langsung),
            max_peserta_pool = VALUES(max_peserta_pool),
            sistem_pool = VALUES(sistem_pool),
            jumlah_lolos_pool = VALUES(jumlah_lolos_pool),
            sistem_championship = VALUES(sistem_championship),
            metode_pembagian = VALUES(metode_pembagian),
            jumlah_putaran_drawing = VALUES(jumlah_putaran_drawing),
            jumlah_penampilan = VALUES(jumlah_penampilan),
            juara_3_bersama = VALUES(juara_3_bersama),
            hitung_juara_umum = VALUES(hitung_juara_umum),
            updated_at = CURRENT_TIMESTAMP
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':kelas_id' => $kelasId,
        ':aktif' => $aktif,
        ':jenis_detail' => $jenisDetail,
        ':status_kelas' => $statusKelas,
        ':format' => $format,
        ':min_prestasi' => $minPesertaPrestasi,
        ':max_langsung' => $maxPesertaLangsung,
        ':max_pool' => $maxPesertaPool,
        ':sistem_pool' => $sistemPool,
        ':lolos_pool' => $jumlahLolosPool,
        ':sistem_championship' => $sistemChampionship,
        ':metode' => $metodePembagian,
        ':putaran' => $putaranDrawing,
        ':penampilan' => $jumlahPenampilan,
        ':juara3' => $juara3Bersama,
        ':hitung' => $hitungJuaraUmum,
    ]);

    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    $mode = $aktif ? 'Format Pertandingan Baru' : 'Sistem Lama / Legacy';
    kembaliDenganNotif('sukses', 'Pengaturan kelas berhasil disimpan. Mode kelas saat ini: ' . $mode . '.', $kelasId);

} catch (Throwable $e) {
    error_log('[FORMAT KELAS V78] kelas_id=' . $kelasId . ' action=' . (string)$action . ' error=' . $e->getMessage());
    $safeMessage = $e instanceof RuntimeException
        ? $e->getMessage()
        : 'Gagal menyimpan pengaturan format kelas. Silakan periksa konfigurasi atau log server.';
    kembaliDenganNotif('gagal', $safeMessage, $kelasId);
}
