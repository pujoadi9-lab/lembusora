<?php
/**
 * proses_daftar_kontingen.php
 * MassKenshi V76 - Registrasi publik kontingen untuk memperoleh PIN akses.
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once 'config.php';

function mkRegKontingenRedirect(string $pesan, string $tipe = 'gagal'): never
{
    $_SESSION['notif_pesan'] = $pesan;
    $_SESSION['notif_tipe'] = $tipe;
    header('Location: index.php');
    exit;
}

function mkRegKontingenNormalizeText(string $value, int $max): string
{
    $value = trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
    if (function_exists('mb_substr')) {
        $value = mb_substr($value, 0, $max, 'UTF-8');
    } else {
        $value = substr($value, 0, $max);
    }
    return $value;
}

function mkRegKontingenGeneratePin(PDO $pdo): string
{
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    for ($attempt = 0; $attempt < 30; $attempt++) {
        $body = '';
        for ($i = 0; $i < 6; $i++) {
            $body .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }
        $pin = 'KMP-' . $body;
        $st = $pdo->prepare('SELECT 1 FROM kontingen WHERE pin_akses = ? LIMIT 1');
        $st->execute([$pin]);
        if (!$st->fetchColumn()) {
            return $pin;
        }
    }
    throw new RuntimeException('Gagal membuat PIN unik.');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    mkRegKontingenRedirect('Permintaan tidak valid.');
}

try {
    // Pendaftaran publik hanya boleh berjalan ketika dibuka oleh Panitia.
    $stOpen = $pdo->prepare("SELECT status_buka FROM pengaturan_pendaftaran WHERE tahap_key = 'kontingen_baru' LIMIT 1");
    $stOpen->execute();
    if ((int)$stOpen->fetchColumn() !== 1) {
        throw new RuntimeException('Pendaftaran Kontingen Baru sedang ditutup oleh Panitia.');
    }

    $tokenSistem = (string)($_SESSION['csrf_token'] ?? '');
    $tokenInput  = (string)($_POST['csrf_token'] ?? '');
    if ($tokenSistem === '' || $tokenInput === '' || !hash_equals($tokenSistem, $tokenInput)) {
        throw new RuntimeException('Token keamanan tidak valid atau kedaluwarsa. Muat ulang halaman lalu coba lagi.');
    }

    // Honeypot sederhana untuk bot.
    if (trim((string)($_POST['website'] ?? '')) !== '') {
        throw new RuntimeException('Permintaan tidak valid.');
    }

    // Rate limit berbasis session: maksimal 5 percobaan dalam 10 menit.
    $now = time();
    $attempts = $_SESSION['kontingen_reg_attempts'] ?? [];
    if (!is_array($attempts)) {
        $attempts = [];
    }
    $attempts = array_values(array_filter($attempts, static fn($ts) => is_int($ts) && $ts >= ($now - 600)));
    if (count($attempts) >= 5) {
        throw new RuntimeException('Terlalu banyak percobaan pendaftaran. Silakan coba kembali beberapa saat lagi.');
    }
    $attempts[] = $now;
    $_SESSION['kontingen_reg_attempts'] = $attempts;

    $nama = strtoupper(mkRegKontingenNormalizeText((string)($_POST['nama_kontingen'] ?? ''), 100));
    $asal = strtoupper(mkRegKontingenNormalizeText((string)($_POST['asal_pengkab'] ?? ''), 100));
    $pj   = strtoupper(mkRegKontingenNormalizeText((string)($_POST['penanggung_jawab'] ?? ''), 100));

    $waRaw = preg_replace('/[^\d+]/', '', (string)($_POST['no_whatsapp'] ?? '')) ?? '';
    if (str_starts_with($waRaw, '+62')) {
        $wa = '0' . substr($waRaw, 3);
    } elseif (str_starts_with($waRaw, '62')) {
        $wa = '0' . substr($waRaw, 2);
    } else {
        $wa = $waRaw;
    }

    if ($nama === '' || strlen($nama) < 3) {
        throw new RuntimeException('Nama Kontingen wajib diisi minimal 3 karakter.');
    }
    if ($asal === '' || strlen($asal) < 3) {
        throw new RuntimeException('Asal Pengkab/Pengkot wajib diisi.');
    }
    if ($pj === '' || strlen($pj) < 3) {
        throw new RuntimeException('Nama Penanggung Jawab wajib diisi.');
    }
    if (!preg_match('/^08\d{8,12}$/', $wa)) {
        throw new RuntimeException('Nomor WhatsApp tidak valid. Gunakan format 08xxxxxxxxxx.');
    }

    // Cegah pendaftaran ganda berdasarkan nama kontingen yang dinormalisasi.
    $stDup = $pdo->prepare("SELECT id, pin_akses FROM kontingen WHERE UPPER(TRIM(nama_kontingen)) = UPPER(TRIM(?)) LIMIT 1");
    $stDup->execute([$nama]);
    if ($stDup->fetch(PDO::FETCH_ASSOC)) {
        throw new RuntimeException('Nama Kontingen tersebut sudah terdaftar. Gunakan PIN yang sudah diberikan atau hubungi Panitia.');
    }

    // Cegah satu nomor WhatsApp membuat kontingen ganda tanpa sengaja.
    $stWa = $pdo->prepare("SELECT id FROM kontingen WHERE REPLACE(REPLACE(REPLACE(no_whatsapp,' ',''),'-',''),'+','') IN (?, ?) LIMIT 1");
    $wa62 = '62' . substr($wa, 1);
    $stWa->execute([$wa, $wa62]);
    if ($stWa->fetchColumn()) {
        throw new RuntimeException('Nomor WhatsApp tersebut sudah digunakan untuk pendaftaran kontingen. Hubungi Panitia jika membutuhkan bantuan.');
    }

    $pin = mkRegKontingenGeneratePin($pdo);

    $stmt = $pdo->prepare("
        INSERT INTO kontingen
            (nama_kontingen, logo_kontingen, pin_akses, asal_pengkab, penanggung_jawab, no_whatsapp, status_verifikasi)
        VALUES
            (:nama, NULL, :pin, :asal, :pj, :wa, 'pending')
    ");

    $pdo->beginTransaction();
    $stmt->execute([
        ':nama' => $nama,
        ':pin'  => $pin,
        ':asal' => $asal,
        ':pj'   => $pj,
        ':wa'   => $wa,
    ]);
    $pdo->commit();

    // PIN ditampilkan satu kali setelah redirect. Tidak melakukan login otomatis.
    $_SESSION['pendaftaran_kontingen_pin']  = $pin;
    $_SESSION['pendaftaran_kontingen_nama'] = $nama;
    $_SESSION['notif_pesan'] = 'Pendaftaran kontingen berhasil. Simpan PIN akses yang ditampilkan.';
    $_SESSION['notif_tipe'] = 'sukses';
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

    header('Location: index.php');
    exit;
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    $safeMessages = [
        'Pendaftaran Kontingen Baru sedang ditutup oleh Panitia.',
        'Token keamanan tidak valid atau kedaluwarsa. Muat ulang halaman lalu coba lagi.',
        'Permintaan tidak valid.',
        'Terlalu banyak percobaan pendaftaran. Silakan coba kembali beberapa saat lagi.',
        'Nama Kontingen wajib diisi minimal 3 karakter.',
        'Asal Pengkab/Pengkot wajib diisi.',
        'Nama Penanggung Jawab wajib diisi.',
        'Nomor WhatsApp tidak valid. Gunakan format 08xxxxxxxxxx.',
        'Nama Kontingen tersebut sudah terdaftar. Gunakan PIN yang sudah diberikan atau hubungi Panitia.',
        'Nomor WhatsApp tersebut sudah digunakan untuk pendaftaran kontingen. Hubungi Panitia jika membutuhkan bantuan.',
    ];

    $message = in_array($e->getMessage(), $safeMessages, true)
        ? $e->getMessage()
        : 'Pendaftaran kontingen belum dapat diproses. Silakan coba lagi atau hubungi Panitia.';

    error_log('[MASSKENSHI REGISTER KONTINGEN] ' . $e->getMessage());
    mkRegKontingenRedirect($message);
}
