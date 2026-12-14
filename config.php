<?php
// config.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$host = 'localhost';
$dbname = 'perkemij_lembusora';
$username = 'perkemij';
$password = 'sepertibiasa';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
    ]);
} catch (PDOException $e) {
    die("Koneksi database gagal: " . $e->getMessage());
}

/**
 * Fungsi satpam digital untuk mengecek status buka/tutup tahapan pendaftaran
 */
function cekStatusPendaftaran($pdo, $tahap_key) {
    try {
        $stmt = $pdo->prepare("SELECT status_buka FROM pengaturan_pendaftaran WHERE tahap_key = :key LIMIT 1");
        $stmt->execute([':key' => $tahap_key]);
        $status = $stmt->fetchColumn();
        return intval($status) === 1;
    } catch (PDOException $e) {
        return false;
    }
}

/**
 * Fungsi untuk mengambil direktori file logo berdasarkan key secara dinamis dari database
 */
function getLogoPath($pdo, $logo_key) {
    try {
        $stmt = $pdo->prepare("SELECT file_path FROM pengaturan_logo WHERE logo_key = :key LIMIT 1");
        $stmt->execute([':key' => $logo_key]);
        $path = $stmt->fetchColumn();
        
        if ($path && file_exists($path)) {
            return htmlspecialchars($path);
        }
        return 'assets/img/logo_default_kejuaraan.png';
    } catch (PDOException $e) {
        return 'assets/img/logo_default_kejuaraan.png';
    }
}

/**
 * Mengambil nama kejuaraan secara dinamis dari database
 */
function getNamaKejuaraan($pdo) {
    try {
        $stmt = $pdo->prepare("SELECT setting_value FROM pengaturan_sistem WHERE setting_key = 'nama_kejuaraan' LIMIT 1");
        $stmt->execute();
        $nama = $stmt->fetchColumn();
        return $nama ? htmlspecialchars($nama) : 'Piala Tugu Muda Cup 2026';
    } catch (PDOException $e) {
        return 'Piala Tugu Muda Cup 2026';
    }
}

/**
 * Otomatisasi pencatatan perolehan medali kontingen
 */
function prosesOtomatisMedali($pdo, $kelas_id, $peserta_id, $jenis_medali) {
    try {
        $stmt = $pdo->prepare("
            SELECT a.kontingen_id 
            FROM hasil_drawing hd 
            JOIN atlet a ON hd.peserta_id = a.id 
            WHERE hd.id = ?
        ");
        $stmt->execute([$peserta_id]);
        $atlet = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($atlet && isset($atlet['kontingen_id'])) {
            $kontingen_id = $atlet['kontingen_id'];

            $stmt_insert = $pdo->prepare("
                INSERT INTO perolehan_medali (kontingen_id, kelas_id, jenis_medali, peserta_id) 
                VALUES (:kontingen_id, :kelas_id, :jenis_medali, :peserta_id)
                ON DUPLICATE KEY UPDATE kontingen_id = VALUES(kontingen_id)
            ");
            $stmt_insert->execute([
                ':kontingen_id' => $kontingen_id,
                ':kelas_id' => $kelas_id,
                ':jenis_medali' => $jenis_medali,
                ':peserta_id' => $peserta_id
            ]);
        }
    } catch (PDOException $e) {
        // Abaikan atau log error jika tabel perolehan_medali belum dibuat
    }
}
?>