<?php
// proses_by_name.php
session_start();
require_once 'config.php';

if (!isset($_SESSION['kontingen_logged_in']) || $_SESSION['kontingen_logged_in'] !== true) {
    header("Location: index.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: pendaftaran_by_name.php");
    exit;
}

if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
    $_SESSION['notif_pesan'] = "Akses ditolak. Token keamanan tidak valid.";
    $_SESSION['notif_tipe']  = "gagal";
    header("Location: pendaftaran_by_name.php");
    exit;
}

$kontingen_id = $_SESSION['kontingen_id'];
$mapping_data = $_POST['mapping'] ?? [];
$waza_data    = $_POST['waza'] ?? []; // Menangkap array 6 waza

try {
    $stmt_mk = $pdo->query("SELECT nama_kategori, jumlah_atlet FROM master_kelas");
    $master_kelas = [];
    while ($row = $stmt_mk->fetch(PDO::FETCH_ASSOC)) {
        $master_kelas[trim($row['nama_kategori'])] = $row['jumlah_atlet'];
    }

    // TAHAP 1: VALIDASI DATA & KEMPO ENGINE
    foreach ($mapping_data as $kat => $atlet_arr) {
        $kat_bersih = trim($kat);
        $kat_lower  = strtolower($kat_bersih);
        $is_embu    = true;

        if (strpos($kat_lower, 'randori') !== false) {
            $required_slots = 1;
            $is_embu = false;
        } elseif (strpos($kat_lower, 'tandoku') !== false || strpos($kat_lower, 'tandhoku') !== false) {
            $required_slots = 1;
        } elseif (strpos($kat_lower, 'berpasangan') !== false) {
            $required_slots = 2;
        } elseif (strpos($kat_lower, 'beregu') !== false) {
            $required_slots = 6;
        } else {
            $required_slots = isset($master_kelas[$kat_bersih]) ? intval($master_kelas[$kat_bersih]) : 1;
            $is_embu = false;
        }

        $atlet_terisi = array_filter($atlet_arr, function($val) {
            return !empty(trim($val));
        });
        $jumlah_diisi = count($atlet_terisi);

        // A. Validasi Kelengkapan Atlet
        if ($jumlah_diisi > 0 && $jumlah_diisi !== $required_slots) {
            $_SESSION['notif_pesan'] = "Kategori *$kat_bersih* membutuhkan $required_slots atlet. Anda hanya mengisi $jumlah_diisi.";
            $_SESSION['notif_tipe']  = "gagal";
            header("Location: pendaftaran_by_name.php");
            exit;
        }

        // B. Validasi Duplikasi Atlet
        if ($jumlah_diisi > 0) {
            $atlet_unik = array_unique($atlet_terisi);
            if (count($atlet_unik) !== $jumlah_diisi) {
                $_SESSION['notif_pesan'] = "Peringatan: Terdapat duplikasi atlet pada kategori *$kat_bersih*.";
                $_SESSION['notif_tipe']  = "gagal";
                header("Location: pendaftaran_by_name.php");
                exit;
            }
        }

        // C. Validasi Kelengkapan 6 Waza untuk Embu
        if ($is_embu && $jumlah_diisi > 0) {
            $waza_list = $waza_data[$kat] ?? [];
            $waza_terisi = array_filter($waza_list, function($val) { return !empty(trim($val)); });
            
            if (count($waza_terisi) < 6) {
                $_SESSION['notif_pesan'] = "Gagal: Anda harus mengisi lengkap 6 komposisi waza untuk kategori Embu *$kat_bersih*.";
                $_SESSION['notif_tipe']  = "gagal";
                header("Location: pendaftaran_by_name.php");
                exit;
            }
        }
    }

    // TAHAP 2: PROSES PENYIMPANAN
    $pdo->beginTransaction();

    $stmt_del = $pdo->prepare("DELETE FROM pemetaan_by_name WHERE kontingen_id = ?");
    $stmt_del->execute([$kontingen_id]);

    // Query INSERT dengan 6 kolom Waza
    $stmt_insert = $pdo->prepare("
        INSERT INTO pemetaan_by_name 
        (kontingen_id, kategori_tanding, atlet_id, waza_1, waza_2, waza_3, waza_4, waza_5, waza_6) 
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    
    foreach ($mapping_data as $kat => $atlet_arr) {
        $kat_bersih = trim($kat);
        $atlet_terisi = array_filter($atlet_arr, function($val) { return !empty(trim($val)); });
        
        // Ambil data waza (default kosong jika bukan embu)
        $w1 = isset($waza_data[$kat][1]) ? trim($waza_data[$kat][1]) : NULL;
        $w2 = isset($waza_data[$kat][2]) ? trim($waza_data[$kat][2]) : NULL;
        $w3 = isset($waza_data[$kat][3]) ? trim($waza_data[$kat][3]) : NULL;
        $w4 = isset($waza_data[$kat][4]) ? trim($waza_data[$kat][4]) : NULL;
        $w5 = isset($waza_data[$kat][5]) ? trim($waza_data[$kat][5]) : NULL;
        $w6 = isset($waza_data[$kat][6]) ? trim($waza_data[$kat][6]) : NULL;
        
        foreach ($atlet_terisi as $a_id) {
            // Data waza direplikasi untuk tiap atlet dalam regu/pasangan yang sama
            // Memudahkan Juri saat memanggil profil atlet manapun di regu tersebut
            $stmt_insert->execute([
                $kontingen_id, $kat_bersih, $a_id, 
                $w1, $w2, $w3, $w4, $w5, $w6
            ]);
        }
    }

    $pdo->commit();

    $_SESSION['notif_pesan'] = "Susunan komposisi atlet dan Waza berhasil disimpan!";
    $_SESSION['notif_tipe']  = "sukses";
    header("Location: pendaftaran_by_name.php");
    exit;

} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $_SESSION['notif_pesan'] = "Kesalahan sistem: " . $e->getMessage();
    $_SESSION['notif_tipe']  = "gagal";
    header("Location: pendaftaran_by_name.php");
    exit;
}