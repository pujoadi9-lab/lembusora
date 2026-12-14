<?php
// proses_generate_pin.php
session_start();
require_once 'config.php';

// Validasi otorisasi dan request POST
if (!isset($_SESSION['admin_logged_in']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: dashboard_admin.php");
    exit;
}

// Validasi CSRF Token
if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
    $_SESSION['notif_pesan'] = "Aksi ditolak: Token keamanan tidak valid.";
    $_SESSION['notif_tipe'] = "gagal";
    header("Location: manajemen_kontingen.php");
    exit;
}

$kontingen_id = filter_var($_POST['kontingen_id'], FILTER_VALIDATE_INT);

if (!$kontingen_id) {
    $_SESSION['notif_pesan'] = "ID Kontingen tidak valid.";
    $_SESSION['notif_tipe'] = "gagal";
    header("Location: manajemen_kontingen.php");
    exit;
}

/**
 * Fungsi untuk menghasilkan PIN Unik (Kombinasi Huruf & Angka)
 */
function generateUniquePIN($pdo) {
    $prefix = "TMC26-";
    $characters = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; 
    $is_unique = false;
    $new_pin = "";

    while (!$is_unique) {
        $random_string = '';
        for ($i = 0; $i < 4; $i++) {
            $random_string .= $characters[random_int(0, strlen($characters) - 1)];
        }
        $new_pin = $prefix . $random_string;

        $stmt = $pdo->prepare("SELECT id FROM kontingen WHERE pin_kontingen = :pin");
        $stmt->execute([':pin' => $new_pin]);
        if ($stmt->rowCount() == 0) {
            $is_unique = true;
        }
    }
    return $new_pin;
}

/**
 * Fungsi Modular untuk Mengirim WhatsApp via Gateway
 */
function sendWhatsApp($target_number, $message) {
    $curl = curl_init();

    curl_setopt_array($curl, array(
        CURLOPT_URL => WA_API_URL,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_ENCODING => '',
        CURLOPT_MAXREDIRS => 10,
        CURLOPT_TIMEOUT => 0,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
        CURLOPT_CUSTOMREQUEST => 'POST',
        CURLOPT_POSTFIELDS => array(
            'target' => $target_number,
            'message' => $message, 
            'countryCode' => '62', // Default kode negara Indonesia
        ),
        CURLOPT_HTTPHEADER => array(
            'Authorization: ' . WA_API_TOKEN
        ),
    ));

    $response = curl_exec($curl);
    $curl_error = curl_error($curl);
    curl_close($curl);

    if ($curl_error) {
        return false;
    }
    
    $result = json_decode($response, true);
    return isset($result['status']) && $result['status'] == true;
}

try {
    $pdo->beginTransaction(); // Memulai transaksi database agar aman

    // 1. Ambil data kontingen untuk mendapatkan nomor WA dan Nama
    $stmt_check = $pdo->prepare("SELECT nama_kontingen, penanggung_jawab, no_whatsapp, pin_kontingen FROM kontingen WHERE id = :id FOR UPDATE");
    $stmt_check->execute([':id' => $kontingen_id]);
    $kontingen = $stmt_check->fetch();

    if (!$kontingen) {
        throw new Exception("Data kontingen tidak ditemukan.");
    }

    if (!empty($kontingen['pin_kontingen'])) {
         throw new Exception("Kontingen ini sudah memiliki PIN yang aktif.");
    }

    // 2. Format Nomor WhatsApp (Pastikan diawali dengan 0 atau 62, API Fonnte bisa mentolerir 08xxx)
    $no_wa = preg_replace('/[^0-9]/', '', $kontingen['no_whatsapp']);

    // 3. Generate PIN
    $pin_baru = generateUniquePIN($pdo);

    // 4. Update database (Verifikasi Dojo & Simpan PIN)
    $stmt_update = $pdo->prepare("UPDATE kontingen SET pin_kontingen = :pin, status_verifikasi = 'terverifikasi' WHERE id = :id");
    $stmt_update->execute([
        ':pin' => $pin_baru,
        ':id'  => $kontingen_id
    ]);

    // 5. Rakit Pesan WhatsApp (Format tebal menggunakan *asterisk*)
    $pesan_wa = "Salam Persaudaraan,\n\n";
    $pesan_wa .= "Halo Bpk/Ibu *" . $kontingen['penanggung_jawab'] . "*, pendaftaran kontingen *" . $kontingen['nama_kontingen'] . "* untuk kejuaraan *Tugu Muda Cup 2026* telah disetujui.\n\n";
    $pesan_wa .= "Berikut adalah akses login Portal Kontingen Anda:\n";
    $pesan_wa .= "PIN KONTINGEN: *" . $pin_baru . "*\n\n";
    $pesan_wa .= "Gunakan PIN di atas untuk mendaftarkan atlet pada kelas Embu dan Randori melalui portal pendaftaran kami.\n\n";
    $pesan_wa .= "Demi keamanan, mohon tidak membagikan PIN ini kepada pihak yang tidak berkepentingan.\n\n";
    $pesan_wa .= "Kempo! 👊";

    // 6. Eksekusi Pengiriman WA
    $kirim_wa = sendWhatsApp($no_wa, $pesan_wa);

    $pdo->commit(); // Konfirmasi semua perubahan database

    if ($kirim_wa) {
        $_SESSION['notif_pesan'] = "PIN berhasil di-generate dan terkirim ke WhatsApp Manager Kontingen.";
        $_SESSION['notif_tipe'] = "sukses";
    } else {
        $_SESSION['notif_pesan'] = "PIN berhasil di-generate, tetapi GAGAL terkirim ke WhatsApp. Silakan berikan PIN [$pin_baru] secara manual.";
        $_SESSION['notif_tipe'] = "gagal"; // Tetap merah agar admin tahu pesan tidak sampai
    }

} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack(); // Batalkan jika terjadi error di tengah jalan
    }
    $_SESSION['notif_pesan'] = $e->getMessage();
    $_SESSION['notif_tipe'] = "gagal";
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $_SESSION['notif_pesan'] = "Terjadi gangguan pada database server.";
    $_SESSION['notif_tipe'] = "gagal";
}

// 7. Redirect kembali ke halaman manajemen
header("Location: manajemen_kontingen.php");
exit;
?>