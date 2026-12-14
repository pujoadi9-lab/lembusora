<?php
/**
 * proses_tambah_atlet.php
 * Backend Controller untuk Registrasi Atlet Baru & Upload Berkas Digital
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once 'config.php';

// Validasi Keamanan Sesi Kontingen
if (!isset($_SESSION['kontingen_logged_in']) || $_SESSION['kontingen_logged_in'] !== true) {
    header("Location: index.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        // Validasi Token CSRF
        $token_sistem = $_SESSION['csrf_token'] ?? '';
        $token_input  = $_POST['csrf_token'] ?? '';

        if (empty($token_sistem) || $token_sistem !== $token_input) {
            throw new Exception("Token keamanan CSRF tidak valid.");
        }

        $kontingen_id    = $_SESSION['kontingen_id'];
        $nama_lengkap    = strtoupper(trim($_POST['nama_lengkap'] ?? ''));
        $jenis_kelamin   = trim($_POST['jenis_kelamin'] ?? '');
        $tingkatan_sabuk = trim($_POST['tingkatan_sabuk'] ?? '');

        if (empty($nama_lengkap) || empty($jenis_kelamin) || empty($tingkatan_sabuk)) {
            throw new Exception("Nama lengkap, gender, dan tingkatan sabuk wajib diisi.");
        }

        // Direktori penyimpanan berkas atlet
        $upload_dir = 'uploads/berkas_atlet/';
        if (!is_dir($upload_dir)) {
            mkdir($upload_dir, 0777, true);
        }

        // Array field berkas yang akan di-upload
        $fields_berkas = [
            'file_surat_pembebasan',
            'file_surat_sehat',
            'file_bpjs',
            'file_simperkemi',
            'file_identitas'
        ];

        $path_berkas = [];
        $status_berkas_counter = 0;

        foreach ($fields_berkas as $field) {
            if (isset($_FILES[$field]) && $_FILES[$field]['error'] === UPLOAD_ERR_OK) {
                $fileTmpPath   = $_FILES[$field]['tmp_name'];
                $fileName      = $_FILES[$field]['name'];
                $fileSize      = $_FILES[$field]['size'];
                $fileExtension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

                // Validasi Ekstensi (Hanya JPG, JPEG, PNG)
                $allowed_extensions = ['jpg', 'jpeg', 'png'];
                if (!in_array($fileExtension, $allowed_extensions)) {
                    throw new Exception("Format berkas untuk " . str_replace('file_', '', $field) . " harus JPG atau PNG.");
                }

                // Validasi Ukuran Maksimal (200 KB = 204800 Bytes)
                if ($fileSize > 204800) {
                    throw new Exception("Ukuran berkas " . str_replace('file_', '', $field) . " melebihi 200KB (Maksimal 200KB).");
                }

                // Buat nama unik untuk file
                $newFileName = 'atlet_' . $kontingen_id . '_' . time() . '_' . rand(100, 999) . '.' . $fileExtension;
                $dest_path   = $upload_dir . $newFileName;

                if (move_uploaded_file($fileTmpPath, $dest_path)) {
                    $path_berkas[$field] = $dest_path;
                    $status_berkas_counter++; // Hitung berkas yang sukses di-upload
                } else {
                    $path_berkas[$field] = null;
                }
            } else {
                $path_berkas[$field] = null;
            }
        }

        // Simpan data ke tabel atlet menggunakan Prepared Statement
        $stmt = $pdo->prepare("
            INSERT INTO atlet (
                kontingen_id, nama_lengkap, jenis_kelamin, tingkatan_sabuk, 
                file_surat_pembebasan, file_surat_sehat, file_bpjs, file_simperkemi, file_identitas,
                status_berkas, status_timbang
            ) VALUES (
                :kontingen_id, :nama_lengkap, :jenis_kelamin, :tingkatan_sabuk, 
                :surat_pembebasan, :surat_sehat, :bpjs, :simperkemi, :identitas,
                :status_berkas, 'Belum Timbang'
            )
        ");

        $stmt->execute([
            ':kontingen_id'     => $kontingen_id,
            ':nama_lengkap'     => $nama_lengkap,
            ':jenis_kelamin'    => $jenis_kelamin,
            ':tingkatan_sabuk'  => $tingkatan_sabuk,
            ':surat_pembebasan' => $path_berkas['file_surat_pembebasan'],
            ':surat_sehat'      => $path_berkas['file_surat_sehat'],
            ':bpjs'             => $path_berkas['file_bpjs'],
            ':simperkemi'       => $path_berkas['file_simperkemi'],
            ':identitas'        => $path_berkas['file_identitas'],
            ':status_berkas'    => $status_berkas_counter
        ]);

        $_SESSION['notif_pesan'] = "Kenshi $nama_lengkap berhasil didaftarkan dengan $status_berkas_counter/5 berkas valid.";
        $_SESSION['notif_tipe']  = "sukses";

        header("Location: database_atlet.php");
        exit;

    } catch (Exception $e) {
        $_SESSION['notif_pesan'] = "Gagal mendaftarkan atlet: " . $e->getMessage();
        $_SESSION['notif_tipe']  = "gagal";
        header("Location: tambah_atlet.php");
        exit;
    }
} else {
    header("Location: tambah_atlet.php");
    exit;
}