<?php
// proses_scan_pengesahan_fix.php
// MASS KENSHI - SCAN HP NETWORK FIX V3
//
// Tujuan:
// - response SELALU JSON (agar HP tidak salah menganggap error PHP sebagai "jaringan"),
// - dukung ping endpoint,
// - Official/Manager/Pelatih dicocokkan ke kontingen pertandingan,
// - Wasit dicari dari master daftar_wasit,
// - kontingen rundown dapat diturunkan dari atlet_merah/putih jika kolom kontingen kosong.

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

ini_set('display_errors', '0');
error_reporting(E_ALL);
ob_start();

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

function jsonOut(array $payload, int $http = 200): void {
    if (ob_get_length()) @ob_clean();
    http_response_code($http);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

try {
    require_once __DIR__ . '/config.php';

    if (!isset($pdo) || !$pdo instanceof PDO) {
        throw new RuntimeException('Koneksi database tidak tersedia.');
    }

    // Health check dari scanner HP.
    if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['ping'])) {
        jsonOut([
            'status' => 'success',
            'ping' => 'ok',
            'endpoint' => basename(__FILE__),
            'server_time' => date('Y-m-d H:i:s')
        ]);
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        jsonOut(['status' => 'error', 'message' => 'Invalid request method.'], 405);
    }

    $peserta_id = (int)($_POST['peserta_id'] ?? 0);
    $court_id   = (int)($_POST['court_id'] ?? 0);
    $barcode    = trim((string)($_POST['barcode'] ?? ''));

    if ($peserta_id <= 0 || $court_id <= 0 || $barcode === '') {
        jsonOut([
            'status' => 'error',
            'message' => 'Data barcode, Court, atau ID peserta tidak valid.'
        ], 400);
    }

    function cleanName(string $s): string {
        $s = trim(preg_replace('/\s+/u', ' ', $s));
        return $s;
    }

    function normalizeName(string $s): string {
        $s = cleanName($s);
        return function_exists('mb_strtoupper')
            ? mb_strtoupper($s, 'UTF-8')
            : strtoupper($s);
    }

    function isPlaceholder(string $s): bool {
        $u = normalizeName($s);
        if ($u === '' || $u === '-') return true;
        if ($u === 'BYE') return true;
        if (preg_match('/^(PEMENANG|KALAH)\s+G-?\d+/i', $u)) return true;
        return false;
    }

    function deriveKontingen(string $kontingen, string $atlet): string {
        $kontingen = cleanName($kontingen);
        if ($kontingen !== '' && !isPlaceholder($kontingen)) return $kontingen;

        $atlet = cleanName($atlet);
        if ($atlet === '' || isPlaceholder($atlet)) return '';

        // Berpasangan: NAMA A & NAMA B (KOTA/KABUPATEN X)
        if (preg_match('/\(([^()]+)\)\s*$/u', $atlet, $m)) {
            return cleanName($m[1]);
        }

        // Beregu: atlet_merah/putih biasanya langsung berisi nama kontingen.
        return $atlet;
    }

    function kontingenMatch(string $officialKontingen, string $matchKontingen): bool {
        $a = normalizeName($officialKontingen);
        $b = normalizeName($matchKontingen);
        if ($a === '' || $b === '') return false;
        if ($a === $b) return true;

        // Pertahankan toleransi existing untuk variasi spasi/penamaan, tetapi jangan
        // menghapus kata KOTA/KABUPATEN agar KOTA SEMARANG tidak tertukar KAB. SEMARANG.
        return (stripos($a, $b) !== false || stripos($b, $a) !== false);
    }

    // ---------------------------------------------------------------------
    // 1. Partai authoritative
    // ---------------------------------------------------------------------
    $stRd = $pdo->prepare("
        SELECT id, court, keterangan_partai,
               atlet_merah, atlet_putih,
               kontingen_merah, kontingen_putih
        FROM rundown_detail
        WHERE id = ?
        LIMIT 1
    ");
    $stRd->execute([$peserta_id]);
    $rd = $stRd->fetch(PDO::FETCH_ASSOC);

    if (!$rd) {
        jsonOut(['status' => 'error', 'message' => 'Partai pertandingan tidak ditemukan.'], 404);
    }

    $courtDb = (int)($rd['court'] ?? 0);
    if ($courtDb > 0 && $courtDb !== $court_id) {
        jsonOut([
            'status' => 'error',
            'message' => "Court scanner tidak sesuai. QR: Court {$court_id}, partai: Court {$courtDb}."
        ], 409);
    }

    $kontingen_merah = deriveKontingen(
        (string)($rd['kontingen_merah'] ?? ''),
        (string)($rd['atlet_merah'] ?? '')
    );
    $kontingen_putih = deriveKontingen(
        (string)($rd['kontingen_putih'] ?? ''),
        (string)($rd['atlet_putih'] ?? '')
    );

    // ---------------------------------------------------------------------
    // 2. Official / Manager / Pelatih
    // ---------------------------------------------------------------------
    $stOff = $pdo->prepare("
        SELECT o.id, o.nama, o.jabatan, o.kode_barcode, o.kontingen_id,
               k.nama_kontingen
        FROM manajer_official o
        LEFT JOIN kontingen k ON k.id = o.kontingen_id
        WHERE UPPER(TRIM(o.kode_barcode)) = UPPER(TRIM(?))
           OR UPPER(CONCAT('OFF-', o.id)) = UPPER(TRIM(?))
        LIMIT 1
    ");
    $stOff->execute([$barcode, $barcode]);
    $official = $stOff->fetch(PDO::FETCH_ASSOC);

    $kategori = '';
    $role = '';
    $identifier = '';

    if ($official) {
        $nama = cleanName((string)($official['nama'] ?? ''));
        $jabatan = cleanName((string)($official['jabatan'] ?? 'Official'));
        $kontingenOff = cleanName((string)($official['nama_kontingen'] ?? ''));

        if ($nama === '') {
            jsonOut(['status' => 'error', 'message' => 'Nama Official/Manager pada database kosong.'], 422);
        }

        $isMerah = kontingenMatch($kontingenOff, $kontingen_merah);
        $isPutih = kontingenMatch($kontingenOff, $kontingen_putih);

        if ($isMerah && !$isPutih) {
            $kategori = 'merah';
        } elseif ($isPutih && !$isMerah) {
            $kategori = 'putih';
        } elseif ($isMerah && $isPutih) {
            jsonOut([
                'status' => 'error',
                'message' => "Kontingen barcode ambigu. Merah: {$kontingen_merah}; Putih: {$kontingen_putih}; Barcode: {$kontingenOff}."
            ], 409);
        } else {
            jsonOut([
                'status' => 'error',
                'message' =>
                    "Barcode terbaca sebagai {$nama} ({$jabatan} - {$kontingenOff}), tetapi kontingennya tidak cocok. " .
                    "Partai ini: MERAH {$kontingen_merah} vs PUTIH {$kontingen_putih}."
            ], 422);
        }

        $role = ($jabatan !== '') ? $jabatan : 'Official';
        $identifier = $nama . ' (' . $role . ($kontingenOff !== '' ? ' - ' . $kontingenOff : '') . ')';

    } else {
        // -----------------------------------------------------------------
        // 3. Wasit
        // -----------------------------------------------------------------
        $wasit = null;
        try {
            $stWasit = $pdo->prepare("
                SELECT id, nama, kode_barcode, status_aktif
                FROM daftar_wasit
                WHERE UPPER(TRIM(kode_barcode)) = UPPER(TRIM(?))
                   OR UPPER(CONCAT('WASIT-', id)) = UPPER(TRIM(?))
                LIMIT 1
            ");
            $stWasit->execute([$barcode, $barcode]);
            $wasit = $stWasit->fetch(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            // Bila tabel daftar_wasit belum tersedia, beri pesan yang jelas.
            jsonOut([
                'status' => 'error',
                'message' => 'Master daftar_wasit tidak dapat dibaca: ' . $e->getMessage()
            ], 500);
        }

        if (!$wasit) {
            jsonOut([
                'status' => 'error',
                'message' => 'Barcode tidak ditemukan pada master Official/Manager/Pelatih maupun master Wasit. Barcode: ' . $barcode
            ], 404);
        }

        if (isset($wasit['status_aktif']) && (int)$wasit['status_aktif'] !== 1) {
            jsonOut(['status' => 'error', 'message' => 'Wasit pada barcode ini berstatus tidak aktif.'], 422);
        }

        $namaWasit = cleanName((string)($wasit['nama'] ?? ''));
        if ($namaWasit === '') {
            jsonOut(['status' => 'error', 'message' => 'Nama Wasit pada master data kosong.'], 422);
        }

        $kategori = 'wasit';
        $role = 'Wasit Pertandingan';
        $identifier = $namaWasit . ' (Wasit)';
    }

    // ---------------------------------------------------------------------
    // 4. Simpan. Unique existing = peserta_id + role + identifier.
    // ---------------------------------------------------------------------
    $fullRole = $kategori . '|' . $role;

    $stIns = $pdo->prepare("
        INSERT INTO pengesahan_pertandingan
            (peserta_id, court_id, role, identifier, status_setuju)
        VALUES (?, ?, ?, ?, 1)
        ON DUPLICATE KEY UPDATE
            court_id = VALUES(court_id),
            status_setuju = 1,
            created_at = CURRENT_TIMESTAMP
    ");
    $stIns->execute([$peserta_id, $court_id, $fullRole, $identifier]);

    jsonOut([
        'status' => 'success',
        'message' => 'Persetujuan berhasil dicatat untuk: ' . $identifier,
        'kategori' => $kategori,
        'identifier' => $identifier,
        'debug' => [
            'peserta_id' => $peserta_id,
            'court_id' => $court_id,
            'merah' => $kontingen_merah,
            'putih' => $kontingen_putih,
            'endpoint' => basename(__FILE__)
        ]
    ]);

} catch (Throwable $e) {
    error_log('[PENGESAHAN_SCAN_V3] ' . $e->getMessage());
    jsonOut([
        'status' => 'error',
        'message' => 'Server pengesahan gagal: ' . $e->getMessage()
    ], 500);
}
