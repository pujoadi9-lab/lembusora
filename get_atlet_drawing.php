<?php
/**
 * MASSKENSHI V58
 * get_atlet_drawing.php
 *
 * Fungsi:
 * - Menampilkan daftar atlet/peserta kelas untuk kebutuhan panel Drawing legacy/AJAX.
 * - Tidak menentukan sistem pertandingan.
 * - Sistem pertandingan tetap ditentukan oleh drawing_bagan.php + aturan_sistem_aktif.php.
 *
 * V58:
 * - Proteksi admin.
 * - Sumber utama peserta diselaraskan dengan pemetaan_by_name seperti drawing_bagan.php.
 * - Fallback ke pendaftaran_atlet dipertahankan untuk kompatibilitas data lama.
 * - Randori tetap wajib status_timbang = Lulus.
 */

require_once 'auth_check.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once 'config.php';

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    http_response_code(401);
    echo '<p class="text-red-500 italic">Sesi admin tidak valid.</p>';
    exit;
}

$kelas_id = (int)($_GET['kelas_id'] ?? 0);

if ($kelas_id <= 0) {
    http_response_code(400);
    echo '<p class="text-red-500 italic">ID Kelas tidak valid.</p>';
    exit;
}

try {
    $stmt_jenis = $pdo->prepare("
        SELECT id, jenis_lomba, nama_kategori
        FROM master_kelas
        WHERE id = ?
        LIMIT 1
    ");
    $stmt_jenis->execute([$kelas_id]);
    $kelas_info = $stmt_jenis->fetch(PDO::FETCH_ASSOC);

    if (!$kelas_info) {
        http_response_code(404);
        echo '<p class="text-red-500 italic">Kelas tidak ditemukan.</p>';
        exit;
    }

    $jenis_lomba = strtolower(trim((string)$kelas_info['jenis_lomba']));
    $nama_kategori = trim((string)$kelas_info['nama_kategori']);

    $atlets = [];

    /**
     * SUMBER UTAMA V58:
     * pemetaan_by_name, sama dengan drawing_bagan.php.
     */
    try {
        if ($jenis_lomba === 'randori') {
            $sql = "
                SELECT DISTINCT
                    a.id,
                    a.nama_lengkap,
                    k.nama_kontingen
                FROM pemetaan_by_name pbn
                INNER JOIN atlet a
                    ON a.id = pbn.atlet_id
                INNER JOIN kontingen k
                    ON k.id = a.kontingen_id
                WHERE LOWER(TRIM(pbn.kategori_tanding)) = LOWER(TRIM(?))
                  AND a.status_timbang = 'Lulus'
                ORDER BY k.nama_kontingen ASC, a.nama_lengkap ASC
            ";
        } else {
            $sql = "
                SELECT DISTINCT
                    a.id,
                    a.nama_lengkap,
                    k.nama_kontingen
                FROM pemetaan_by_name pbn
                INNER JOIN atlet a
                    ON a.id = pbn.atlet_id
                INNER JOIN kontingen k
                    ON k.id = a.kontingen_id
                WHERE LOWER(TRIM(pbn.kategori_tanding)) = LOWER(TRIM(?))
                ORDER BY k.nama_kontingen ASC, a.nama_lengkap ASC
            ";
        }

        $stmt = $pdo->prepare($sql);
        $stmt->execute([$nama_kategori]);
        $atlets = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    } catch (Throwable $primaryError) {
        $atlets = [];
    }

    /**
     * FALLBACK LEGACY:
     * Beberapa data lama masih mungkin memakai pendaftaran_atlet.kelas_id.
     * Hanya dipakai bila sumber utama tidak menghasilkan peserta.
     */
    if (!$atlets) {
        try {
            if ($jenis_lomba === 'randori') {
                $sql = "
                    SELECT DISTINCT
                        a.id,
                        a.nama_lengkap,
                        k.nama_kontingen
                    FROM atlet a
                    INNER JOIN pendaftaran_atlet pa
                        ON a.id = pa.atlet_id
                    INNER JOIN kontingen k
                        ON a.kontingen_id = k.id
                    WHERE pa.kelas_id = ?
                      AND a.status_timbang = 'Lulus'
                    ORDER BY k.nama_kontingen ASC, a.nama_lengkap ASC
                ";
            } else {
                $sql = "
                    SELECT DISTINCT
                        a.id,
                        a.nama_lengkap,
                        k.nama_kontingen
                    FROM atlet a
                    INNER JOIN pendaftaran_atlet pa
                        ON a.id = pa.atlet_id
                    INNER JOIN kontingen k
                        ON a.kontingen_id = k.id
                    WHERE pa.kelas_id = ?
                    ORDER BY k.nama_kontingen ASC, a.nama_lengkap ASC
                ";
            }

            $stmt = $pdo->prepare($sql);
            $stmt->execute([$kelas_id]);
            $atlets = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        } catch (Throwable $legacyError) {
            $atlets = [];
        }
    }

    if ($atlets) {
        $label_status = ($jenis_lomba === 'randori')
            ? 'Peserta Lolos Penimbangan'
            : 'Peserta Terdaftar Embu';

        echo '<p class="mb-2 text-xs text-gray-400 uppercase font-bold">'
            . htmlspecialchars($label_status, ENT_QUOTES, 'UTF-8')
            . ':</p>';

        echo '<ul class="list-decimal ml-5 mb-4 space-y-1">';

        foreach ($atlets as $a) {
            echo '<li class="text-white font-medium">'
                . htmlspecialchars((string)($a['nama_lengkap'] ?? '-'), ENT_QUOTES, 'UTF-8')
                . ' <span class="text-gray-400 text-xs">('
                . htmlspecialchars((string)($a['nama_kontingen'] ?? '-'), ENT_QUOTES, 'UTF-8')
                . ')</span></li>';
        }

        echo '</ul>';

    } else {
        $pesan_kosong = ($jenis_lomba === 'randori')
            ? 'Tidak ada atlet yang lulus penimbangan untuk kelas ini.'
            : 'Belum ada peserta yang mendaftar di kelas Embu ini.';

        echo '<p class="text-red-400 italic text-sm">'
            . htmlspecialchars($pesan_kosong, ENT_QUOTES, 'UTF-8')
            . '</p>';
    }

} catch (Throwable $e) {
    http_response_code(500);
    echo '<p class="text-red-500 italic">Kesalahan Sistem saat membaca peserta Drawing.</p>';
}
