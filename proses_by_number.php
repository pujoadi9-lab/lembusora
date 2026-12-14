<?php
/**
 * proses_by_number.php
 * Backend Controller untuk Memproses Pendaftaran By Number (Kuota Kategori Tanding)
 *
 * MassKenshi V2 SAFE PRESERVE
 * - TIDAK lagi DELETE seluruh data pendaftaran_by_number milik kontingen.
 * - Kategori yang dilepas centangnya hanya diubah is_active = 0.
 * - Kategori yang dicentang diaktifkan kembali dengan is_active = 1.
 * - jumlah_kuota, created_at, id, dan data lama tetap dipertahankan.
 * - Kategori baru yang belum pernah ada baru akan di-INSERT dengan jumlah_kuota default 1.
 * - Seluruh perubahan tetap transaction-safe.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once 'config.php';

// Validasi Metode Akses dan Status Sesi Kontingen (atau Super Admin yang bertindak)
if (
    !isset($_SESSION['kontingen_logged_in'])
    || $_SESSION['kontingen_logged_in'] !== true
    || $_SERVER['REQUEST_METHOD'] !== 'POST'
) {
    header("Location: index.php");
    exit;
}

// Validasi Keamanan Token CSRF
$csrfSession = (string)($_SESSION['csrf_token'] ?? '');
$csrfInput   = (string)($_POST['csrf_token'] ?? '');

if (
    $csrfSession === ''
    || $csrfInput === ''
    || !hash_equals($csrfSession, $csrfInput)
) {
    $_SESSION['notif_pesan'] = "Token keamanan tidak valid.";
    $_SESSION['notif_tipe'] = "gagal";
    header("Location: pendaftaran_by_number.php");
    exit;
}

$kontingen_id = (int)($_SESSION['kontingen_id'] ?? 0);

if ($kontingen_id <= 0) {
    $_SESSION['notif_pesan'] = "Kontingen tidak valid.";
    $_SESSION['notif_tipe'] = "gagal";
    header("Location: pendaftaran_by_number.php");
    exit;
}

// Array nama kategori yang dicentang.
$pilihan_aktif_raw = $_POST['pilihan_kelas'] ?? [];
$pilihan_aktif_raw = is_array($pilihan_aktif_raw) ? $pilihan_aktif_raw : [];

// Normalisasi ringan + hilangkan duplikasi dari request.
$pilihan_aktif = [];
foreach ($pilihan_aktif_raw as $kat) {
    $kat = trim((string)$kat);
    if ($kat === '') {
        continue;
    }
    $pilihan_aktif[$kat] = $kat;
}
$pilihan_aktif = array_values($pilihan_aktif);

try {
    /*
     * 1. Ambil master kelas yang valid.
     *    Nama dari request tidak boleh membuat kategori di luar master kelas.
     */
    $stmt_valid = $pdo->query("
        SELECT nama_kategori
        FROM master_kelas
        ORDER BY id ASC
    ");

    $valid_kategori = $stmt_valid
        ? ($stmt_valid->fetchAll(PDO::FETCH_COLUMN) ?: [])
        : [];

    // Lookup case-sensitive mengikuti perilaku lama in_array().
    $valid_lookup = array_fill_keys(
        array_map(static fn($v) => (string)$v, $valid_kategori),
        true
    );

    // Hanya pilihan yang benar-benar terdapat pada master kelas.
    $pilihan_valid = [];
    foreach ($pilihan_aktif as $kat) {
        if (isset($valid_lookup[$kat])) {
            $pilihan_valid[] = $kat;
        }
    }

    $pdo->beginTransaction();

    /*
     * 2. NON-DESTRUCTIVE RESET.
     *
     * DULU:
     * DELETE FROM pendaftaran_by_number WHERE kontingen_id=...
     *
     * SEKARANG:
     * Baris lama tetap ada; hanya status aktifnya dimatikan.
     *
     * Dengan demikian:
     * - id tidak berubah,
     * - jumlah_kuota tidak berubah,
     * - created_at tidak berubah,
     * - pilihan lama dapat diaktifkan kembali tanpa kehilangan data.
     */
    $stmt_nonaktif = $pdo->prepare("
        UPDATE pendaftaran_by_number
        SET is_active = 0
        WHERE kontingen_id = :kid
    ");
    $stmt_nonaktif->execute([
        ':kid' => $kontingen_id
    ]);

    /*
     * 3. Untuk setiap kategori yang dicentang:
     *    - bila baris lama sudah ada => aktifkan kembali, JANGAN ubah jumlah_kuota;
     *    - bila benar-benar belum ada => insert baris baru.
     *
     * SELECT COUNT dipakai, bukan rowCount UPDATE, karena MySQL dapat mengembalikan
     * rowCount=0 ketika nilai sebelumnya memang sudah sama. Ini mencegah insert ganda.
     */
    $stmt_cek = $pdo->prepare("
        SELECT COUNT(*)
        FROM pendaftaran_by_number
        WHERE kontingen_id = :kid
          AND LOWER(TRIM(kategori_tanding)) = LOWER(TRIM(:kat))
    ");

    $stmt_aktifkan = $pdo->prepare("
        UPDATE pendaftaran_by_number
        SET is_active = 1
        WHERE kontingen_id = :kid
          AND LOWER(TRIM(kategori_tanding)) = LOWER(TRIM(:kat))
    ");

    $stmt_insert = $pdo->prepare("
        INSERT INTO pendaftaran_by_number
            (kontingen_id, kategori_tanding, jumlah_kuota, is_active)
        VALUES
            (:kid, :kat, 1, 1)
    ");

    foreach ($pilihan_valid as $kat) {
        $stmt_cek->execute([
            ':kid' => $kontingen_id,
            ':kat' => $kat,
        ]);

        $sudah_ada = (int)$stmt_cek->fetchColumn() > 0;

        if ($sudah_ada) {
            // Aktifkan kembali baris existing TANPA mereset jumlah_kuota.
            $stmt_aktifkan->execute([
                ':kid' => $kontingen_id,
                ':kat' => $kat,
            ]);
        } else {
            // Hanya kategori yang benar-benar baru yang dibuat.
            $stmt_insert->execute([
                ':kid' => $kontingen_id,
                ':kat' => $kat,
            ]);
        }
    }

    /*
     * 4. Verifikasi sederhana sebelum commit:
     *    jumlah kategori aktif harus sama dengan jumlah kategori valid yang dipilih.
     *    DISTINCT dipakai agar database legacy dengan baris duplikat tidak membuat
     *    validasi salah dan tidak memaksa penghapusan data lama.
     */
    $stmt_verifikasi = $pdo->prepare("
        SELECT COUNT(DISTINCT LOWER(TRIM(kategori_tanding)))
        FROM pendaftaran_by_number
        WHERE kontingen_id = :kid
          AND COALESCE(is_active, 0) = 1
    ");
    $stmt_verifikasi->execute([
        ':kid' => $kontingen_id
    ]);

    $jumlah_aktif_db = (int)$stmt_verifikasi->fetchColumn();
    $jumlah_dipilih  = count(array_unique(array_map(
        static fn($v) => mb_strtolower(trim((string)$v), 'UTF-8'),
        $pilihan_valid
    )));

    if ($jumlah_aktif_db !== $jumlah_dipilih) {
        throw new RuntimeException(
            "Verifikasi penyimpanan By Number tidak sesuai. Perubahan dibatalkan demi keamanan data."
        );
    }

    $pdo->commit();

    $_SESSION['notif_pesan'] =
        "Pilihan kategori tanding (By Number) berhasil diperbarui tanpa menghapus data lama.";
    $_SESSION['notif_tipe'] = "sukses";

} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('[MASSKENSHI BY NUMBER SAFE PRESERVE] ' . $e->getMessage());

    $_SESSION['notif_pesan'] =
        "Terjadi kesalahan saat menyimpan pilihan. Perubahan dibatalkan agar data lama tetap aman.";
    $_SESSION['notif_tipe'] = "gagal";
}

// Kembalikan pengguna ke halaman pendaftaran By Number.
header("Location: pendaftaran_by_number.php");
exit;
