-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Aug 28, 2026 at 11:36 AM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.0.30

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `kejuaraan_kempo`
--

-- --------------------------------------------------------

--
-- Table structure for table `admins`
--

CREATE TABLE `admins` (
  `id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `nama_lengkap` varchar(100) NOT NULL,
  `role` enum('superadmin','panitia_registrasi','panitia_pertandingan') DEFAULT 'panitia_registrasi',
  `last_login` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `admins`
--

INSERT INTO `admins` (`id`, `username`, `password_hash`, `nama_lengkap`, `role`, `last_login`, `created_at`) VALUES
(1, 'admin_tugumuda', '$2y$10$L7DtN9H7isFWWL2nNahHiuR7DTYa6W9.skq74BAM2gI673v6CFBaS', 'Administrator Utama', 'superadmin', '2026-08-27 01:51:54', '2026-08-18 02:32:59');

-- --------------------------------------------------------

--
-- Table structure for table `atlet`
--

CREATE TABLE `atlet` (
  `id` int(11) NOT NULL,
  `kontingen_id` int(11) NOT NULL,
  `asal_dojo` varchar(100) DEFAULT 'INDUK',
  `nama_lengkap` varchar(150) NOT NULL,
  `foto_atlet` varchar(255) DEFAULT NULL,
  `jenis_kelamin` enum('Putra','Putri') NOT NULL,
  `tanggal_lahir` date DEFAULT NULL,
  `berat_badan` decimal(5,2) DEFAULT NULL,
  `tingkatan_sabuk` varchar(50) NOT NULL,
  `kategori_tanding` varchar(150) DEFAULT NULL,
  `status_berkas` int(11) DEFAULT 0,
  `file_surat_pembebasan` varchar(255) DEFAULT NULL,
  `file_surat_sehat` varchar(255) DEFAULT NULL,
  `file_bpjs` varchar(255) DEFAULT NULL,
  `file_simperkemi` varchar(255) DEFAULT NULL,
  `file_identitas` varchar(255) DEFAULT NULL,
  `file_ktp` varchar(255) DEFAULT NULL,
  `file_ijazah` varchar(255) DEFAULT NULL,
  `file_sehat` varchar(255) DEFAULT NULL,
  `status_verifikasi` enum('pending','valid') DEFAULT 'pending',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `berkas_ktp` varchar(255) DEFAULT NULL,
  `surat_pembebasan` varchar(255) DEFAULT NULL,
  `surat_ket_sehat` varchar(255) DEFAULT NULL,
  `scan_bpjs` varchar(255) DEFAULT NULL,
  `simperkemi` varchar(255) DEFAULT NULL,
  `berat_badan_aktual` decimal(5,2) DEFAULT NULL,
  `status_timbang` varchar(50) DEFAULT 'Belum Timbang',
  `foto` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `atlet`
--

INSERT INTO `atlet` (`id`, `kontingen_id`, `asal_dojo`, `nama_lengkap`, `foto_atlet`, `jenis_kelamin`, `tanggal_lahir`, `berat_badan`, `tingkatan_sabuk`, `kategori_tanding`, `status_berkas`, `file_surat_pembebasan`, `file_surat_sehat`, `file_bpjs`, `file_simperkemi`, `file_identitas`, `file_ktp`, `file_ijazah`, `file_sehat`, `status_verifikasi`, `created_at`, `berkas_ktp`, `surat_pembebasan`, `surat_ket_sehat`, `scan_bpjs`, `simperkemi`, `berat_badan_aktual`, `status_timbang`, `foto`) VALUES
(1, 1, 'INDUK', 'Bambang Saputra', NULL, 'Putra', '0000-00-00', NULL, '', NULL, 0, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'pending', '2026-08-19 04:36:37', NULL, NULL, NULL, NULL, NULL, 49.50, 'Lulus', NULL),
(2, 1, 'INDUK', 'Indah Permata', NULL, 'Putri', '0000-00-00', NULL, '', NULL, 0, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'pending', '2026-08-19 04:36:37', NULL, NULL, NULL, NULL, NULL, 54.00, 'Lulus', NULL),
(3, 1, 'INDUK', 'Berseri', NULL, 'Putri', '0000-00-00', NULL, '', NULL, 0, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'pending', '2026-08-19 04:36:37', NULL, NULL, NULL, NULL, NULL, 56.50, 'Lulus', NULL),
(4, 2, 'INDUK', 'Andi Wijaya', 'pasfoto_id4_1787813799.jpg', 'Putra', '0000-00-00', NULL, 'Kyu 8', 'randori putra 50kg', 1, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'pending', '2026-08-19 04:36:37', NULL, NULL, NULL, NULL, NULL, 50.20, 'Lulus', NULL),
(5, 2, 'INDUK', 'Siti Aminah', NULL, 'Putri', '0000-00-00', NULL, '', 'randori putri 55-60 kg', 0, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'pending', '2026-08-19 04:36:37', NULL, NULL, NULL, NULL, NULL, 65.00, 'Naik Kelas', NULL),
(6, 3, 'INDUK', 'Budi Santoso', NULL, 'Putra', '0000-00-00', NULL, '', NULL, 0, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'pending', '2026-08-19 04:36:37', NULL, NULL, NULL, NULL, NULL, 48.00, 'Lulus', NULL),
(7, 3, 'INDUK', 'Dewi Kartika', NULL, 'Putri', '0000-00-00', NULL, '', NULL, 0, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'pending', '2026-08-19 04:36:37', NULL, NULL, NULL, NULL, NULL, 52.00, 'Turun Kelas', NULL),
(8, 3, 'INDUK', 'Eko Prasetyo', NULL, 'Putra', '0000-00-00', NULL, '', NULL, 0, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'pending', '2026-08-19 04:36:37', NULL, NULL, NULL, NULL, NULL, 51.00, '', NULL),
(9, 4, 'INDUK', 'Fajar Ramadhan', NULL, 'Putra', '0000-00-00', NULL, '', NULL, 0, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'pending', '2026-08-19 04:36:37', NULL, NULL, NULL, NULL, NULL, 12.00, 'Gagal', NULL),
(10, 4, 'INDUK', 'Gita Gutawa', NULL, 'Putri', '0000-00-00', NULL, '', NULL, 0, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'pending', '2026-08-19 04:36:37', NULL, NULL, NULL, NULL, NULL, 54.90, 'Lulus', NULL),
(11, 4, 'INDUK', 'Hendra Gunawan', NULL, 'Putra', '0000-00-00', NULL, '', NULL, 0, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'pending', '2026-08-19 04:36:37', NULL, NULL, NULL, NULL, NULL, 50.50, 'Lulus', NULL),
(12, 5, 'INDUK', 'Intan Berlian', 'pasfoto_id12_1787636269.jpeg', 'Putri', '0000-00-00', NULL, '2 Dan', 'embu beregu putri', 5, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'pending', '2026-08-19 04:36:37', 'ktp_id12_1787636443.jpeg', 'spembeb_id12_1787636423.jpeg', 'ssehat_id12_1787636269.jpeg', 'bpjs_id12_1787636269.jpeg', 'simper_id12_1787636269.jpeg', 57.00, 'Lulus', NULL),
(13, 5, 'INDUK', 'Joko Susilo', NULL, 'Putra', '0000-00-00', NULL, '', 'Menunggu Tahap 2', 0, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'pending', '2026-08-19 04:36:37', NULL, NULL, NULL, NULL, NULL, 49.00, 'Gagal', NULL),
(14, 5, 'INDUK', 'Kusuma Wardani', NULL, 'Putri', '0000-00-00', NULL, '', 'embu beregu putri', 0, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'pending', '2026-08-19 04:36:37', NULL, NULL, NULL, NULL, NULL, 55.20, 'Lulus', NULL),
(15, 5, 'INDUK', 'Lestari Indah', NULL, 'Putri', '0000-00-00', NULL, '', 'embu beregu putri', 0, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'pending', '2026-08-19 04:36:37', NULL, NULL, NULL, NULL, NULL, 59.00, 'Lulus', NULL),
(16, 2, 'INDUK', 'melati putih', NULL, 'Putri', '0000-00-00', NULL, 'Kyu 2', 'Menunggu Tahap 2', 0, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'pending', '2026-08-20 04:25:35', NULL, NULL, NULL, NULL, NULL, NULL, 'Belum Timbang', NULL),
(17, 5, 'INDUK', 'sri', NULL, 'Putri', NULL, NULL, 'Kyu 3', 'Menunggu Tahap 2', 0, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'pending', '2026-08-25 06:45:46', NULL, NULL, NULL, NULL, NULL, NULL, 'Belum Timbang', NULL),
(18, 5, 'INDUK', 'siti', NULL, 'Putri', NULL, NULL, 'Kyu 4', 'Menunggu Tahap 2', 0, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'pending', '2026-08-25 06:46:14', NULL, NULL, NULL, NULL, NULL, NULL, 'Belum Timbang', NULL),
(19, 5, 'INDUK', 'simili', NULL, 'Putri', NULL, NULL, 'Kyu 3', 'Menunggu Tahap 2', 0, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'pending', '2026-08-25 06:46:28', NULL, NULL, NULL, NULL, NULL, NULL, 'Belum Timbang', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `court_sessions`
--

CREATE TABLE `court_sessions` (
  `court_id` int(11) NOT NULL,
  `peserta_id` int(11) NOT NULL,
  `kategori` varchar(150) NOT NULL,
  `nama_peserta` text NOT NULL,
  `kontingen` varchar(150) NOT NULL,
  `foto_1` varchar(255) DEFAULT NULL,
  `foto_2` varchar(255) DEFAULT NULL,
  `is_randori` tinyint(1) DEFAULT 0,
  `status_panggilan` varchar(50) DEFAULT 'standby',
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `court_sessions`
--

INSERT INTO `court_sessions` (`court_id`, `peserta_id`, `kategori`, `nama_peserta`, `kontingen`, `foto_1`, `foto_2`, `is_randori`, `status_panggilan`, `updated_at`) VALUES
(1, 27, 'EMBU BERPASANGAN PUTRI (EMBU)', 'melati putih & Siti Aminah', 'Dojo Satria Kempo', '', 'https://api.dicebear.com/7.x/avataaars/svg?seed=Siti+Aminah', 0, 'aktif', '2026-08-28 08:14:47');

-- --------------------------------------------------------

--
-- Table structure for table `hasil_drawing`
--

CREATE TABLE `hasil_drawing` (
  `id` int(11) NOT NULL,
  `kelas_id` int(11) NOT NULL,
  `peserta_id` int(11) NOT NULL,
  `nomor_undian` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `babak` varchar(50) DEFAULT 'FINAL',
  `pemenang_id` int(11) DEFAULT 0,
  `status` varchar(50) DEFAULT 'Belum',
  `atlet_2_id` int(11) DEFAULT 0,
  `skor_merah` int(11) DEFAULT 0,
  `skor_putih` int(11) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `hasil_drawing`
--

INSERT INTO `hasil_drawing` (`id`, `kelas_id`, `peserta_id`, `nomor_undian`, `created_at`, `babak`, `pemenang_id`, `status`, `atlet_2_id`, `skor_merah`, `skor_putih`) VALUES
(24, 3, 2, 1, '2026-08-26 00:38:29', 'FINAL', 2, 'Selesai', 0, 5, 0),
(25, 3, 14, 2, '2026-08-26 00:38:29', 'FINAL', 0, 'Belum', 0, 0, 0),
(26, 3, 10, 3, '2026-08-26 00:38:29', 'FINAL', 0, 'Belum', 0, 0, 0),
(27, 5, 5, 1, '2026-08-26 06:02:21', 'FINAL', 0, 'Belum', 0, 0, 0),
(28, 6, 2, 1, '2026-08-26 06:07:22', 'FINAL', 0, 'Belum', 0, 0, 0),
(58, 9, 44, 1, '2026-08-27 03:18:54', 'POOL_A', 0, 'Selesai', 0, 0, 0),
(59, 9, 42, 1, '2026-08-27 03:18:54', 'POOL_B', 0, 'Belum', 0, 0, 0),
(60, 7, 15, 1, '2026-08-27 03:19:44', 'DOUBLE_ELIM', 0, 'Belum', 0, 0, 0),
(61, 7, 5, 2, '2026-08-27 03:19:44', 'DOUBLE_ELIM', 0, 'Belum', 0, 0, 0),
(62, 2, 4, 1, '2026-08-27 03:49:19', 'GUGUR', 4, 'Selesai', 0, 0, 0),
(63, 2, 6, 2, '2026-08-27 03:49:19', 'GUGUR', 0, 'Belum', 0, 0, 0),
(64, 2, 1, 3, '2026-08-27 03:49:19', 'GUGUR', 0, 'Belum', 0, 0, 0);

-- --------------------------------------------------------

--
-- Table structure for table `hasil_embu`
--

CREATE TABLE `hasil_embu` (
  `id` int(11) NOT NULL,
  `peserta_id` int(11) NOT NULL,
  `kelas_id` int(11) NOT NULL,
  `total_nilai` decimal(5,2) NOT NULL,
  `denda` decimal(5,2) DEFAULT 0.00,
  `detail_juri` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `hasil_embu`
--

INSERT INTO `hasil_embu` (`id`, `peserta_id`, `kelas_id`, `total_nilai`, `denda`, `detail_juri`, `created_at`) VALUES
(1, 34, 5, 244.00, 0.00, '[{\"posisi\":1,\"teknik\":\"85\",\"total\":\"80\"},{\"posisi\":2,\"teknik\":\"85\",\"total\":\"80\"},{\"posisi\":3,\"teknik\":\"85\",\"total\":\"88\"},{\"posisi\":4,\"teknik\":\"4\",\"total\":\"84\"},{\"posisi\":5,\"teknik\":\"21\",\"total\":\"8\"}]', '2026-08-27 06:02:04'),
(2, 36, 5, 255.00, 0.00, '[{\"posisi\":1,\"teknik\":\"84\",\"total\":\"85\"},{\"posisi\":2,\"teknik\":\"44\",\"total\":\"85\"},{\"posisi\":3,\"teknik\":\"54\",\"total\":\"86\"},{\"posisi\":4,\"teknik\":\"12\",\"total\":\"84\"},{\"posisi\":5,\"teknik\":\"25\",\"total\":\"85\"}]', '2026-08-27 06:05:21'),
(3, 28, 5, 254.00, 0.00, '[{\"posisi\":1,\"teknik\":\"80\",\"total\":\"85\"},{\"posisi\":2,\"teknik\":\"80\",\"total\":\"85\"},{\"posisi\":3,\"teknik\":\"85\",\"total\":\"84\"},{\"posisi\":4,\"teknik\":\"80\",\"total\":\"84\"},{\"posisi\":5,\"teknik\":\"88\",\"total\":\"85\"}]', '2026-08-27 08:31:09'),
(4, 62, 5, 255.00, 0.00, '[{\"posisi\":1,\"teknik\":\"85\",\"total\":\"85\"},{\"posisi\":2,\"teknik\":\"85\",\"total\":\"85\"},{\"posisi\":3,\"teknik\":\"85\",\"total\":\"85\"},{\"posisi\":4,\"teknik\":\"85\",\"total\":\"85\"},{\"posisi\":5,\"teknik\":\"85\",\"total\":\"85\"}]', '2026-08-27 09:05:28'),
(5, 58, 9, 151.00, 0.00, '[{\"posisi\":1,\"teknik\":\"32.5\",\"total\":\"51.5\"},{\"posisi\":2,\"teknik\":\"32.00\",\"total\":\"50.00\"},{\"posisi\":3,\"teknik\":\"32.5\",\"total\":\"49.5\"},{\"posisi\":4,\"teknik\":\"32.00\",\"total\":\"49.00\"},{\"posisi\":5,\"teknik\":\"32.00\",\"total\":\"51.5\"}]', '2026-08-28 09:24:09');

-- --------------------------------------------------------

--
-- Table structure for table `kontingen`
--

CREATE TABLE `kontingen` (
  `id` int(11) NOT NULL,
  `nama_kontingen` varchar(100) NOT NULL,
  `logo_kontingen` varchar(255) DEFAULT NULL,
  `pin_akses` varchar(50) NOT NULL,
  `asal_pengkab` varchar(100) DEFAULT NULL,
  `penanggung_jawab` varchar(100) DEFAULT NULL,
  `no_whatsapp` varchar(20) DEFAULT NULL,
  `email` varchar(100) DEFAULT NULL,
  `pin_kontingen` varchar(20) DEFAULT NULL,
  `status_verifikasi` enum('pending','terverifikasi') DEFAULT 'pending',
  `waktu_daftar` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `kontingen`
--

INSERT INTO `kontingen` (`id`, `nama_kontingen`, `logo_kontingen`, `pin_akses`, `asal_pengkab`, `penanggung_jawab`, `no_whatsapp`, `email`, `pin_kontingen`, `status_verifikasi`, `waktu_daftar`) VALUES
(1, 'Dojo Ulin Malam', NULL, '111111', NULL, NULL, NULL, NULL, NULL, 'pending', '2026-08-19 04:36:37'),
(2, 'Dojo Satria Kempo', 'uploads/logo/logo_kontingen_2_1787819254.png', '222222', NULL, NULL, NULL, NULL, NULL, 'pending', '2026-08-19 04:36:37'),
(3, 'Dojo Undip', NULL, '333333', NULL, NULL, NULL, NULL, NULL, 'pending', '2026-08-19 04:36:37'),
(4, 'Dojo UNNES', NULL, '444444', NULL, NULL, NULL, NULL, NULL, 'pending', '2026-08-19 04:36:37'),
(5, 'Dojo Pemuda Bangsa', NULL, '555555', NULL, NULL, NULL, NULL, NULL, 'pending', '2026-08-19 04:36:37');

-- --------------------------------------------------------

--
-- Table structure for table `master_kelas`
--

CREATE TABLE `master_kelas` (
  `id` int(11) NOT NULL,
  `nama_kategori` varchar(150) NOT NULL,
  `kelompok_tanding` varchar(50) NOT NULL,
  `jumlah_atlet` int(11) NOT NULL DEFAULT 1,
  `sistem_pertandingan` varchar(50) DEFAULT 'Gugur',
  `max_peserta_pool` int(11) DEFAULT 8,
  `jenis_lomba` enum('Randori','Embu') NOT NULL,
  `status_aktif` tinyint(1) DEFAULT 1,
  `status_drawing` varchar(50) DEFAULT 'Belum Diundi',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `master_kelas`
--

INSERT INTO `master_kelas` (`id`, `nama_kategori`, `kelompok_tanding`, `jumlah_atlet`, `sistem_pertandingan`, `max_peserta_pool`, `jenis_lomba`, `status_aktif`, `status_drawing`, `created_at`) VALUES
(2, 'randori putra 50kg', 'RANDORI PUTRA', 1, 'Gugur', 8, 'Randori', 1, 'Sudah Diundi', '2026-08-18 04:50:43'),
(3, 'randori putri 55-60 kg', 'RANDORI PUTRI', 1, 'Gugur', 8, 'Randori', 1, 'Sudah Diundi', '2026-08-18 04:50:51'),
(5, 'embu beregu putri', 'EMBU BEREGU PUTRI', 6, 'Babak Penyisihan (Pool)', 8, 'Embu', 1, 'Sudah Diundi', '2026-08-18 04:59:13'),
(6, 'EMBU TANDOKU PUTRA', 'EMBU TANDOKU PUTRA', 2, 'Babak 1 Babak 2 (Non Pool)', 6, 'Embu', 1, 'Sudah Diundi', '2026-08-19 06:12:34'),
(7, 'randori putri kelas >65kg', 'RANDORI PUTRI', 1, 'Sistem Gugur (Single Elimination)', 8, 'Randori', 1, 'Sudah Diundi', '2026-08-25 06:55:37'),
(8, 'randori putri kelas 50 - 55kg', 'RANDORI PUTRI', 1, 'Sistem Gugur (Single Elimination)', 8, 'Randori', 1, '0', '2026-08-25 07:08:23'),
(9, 'embu berpasangan putri', 'EMBU BERPASANGAN', 2, 'Babak Penyisihan (Pool)', 6, 'Embu', 1, 'Sudah Diundi', '2026-08-26 07:17:10'),
(10, 'EMBU BEREGU PUTRA', 'EMBU BEREGU', 2, 'Babak Penyisihan (Pool)', 6, 'Embu', 1, 'Belum Diundi', '2026-08-27 01:21:14');

-- --------------------------------------------------------

--
-- Table structure for table `pemetaan_by_name`
--

CREATE TABLE `pemetaan_by_name` (
  `id` int(11) NOT NULL,
  `kontingen_id` int(11) NOT NULL,
  `kategori_tanding` varchar(150) NOT NULL,
  `atlet_id` int(11) NOT NULL,
  `nama_komposisi` varchar(100) DEFAULT NULL,
  `waza_1` varchar(255) DEFAULT NULL,
  `waza_2` varchar(255) DEFAULT NULL,
  `waza_3` varchar(255) DEFAULT NULL,
  `waza_4` varchar(255) DEFAULT NULL,
  `waza_5` varchar(255) DEFAULT NULL,
  `waza_6` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `nomor_undian` int(11) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `pemetaan_by_name`
--

INSERT INTO `pemetaan_by_name` (`id`, `kontingen_id`, `kategori_tanding`, `atlet_id`, `nama_komposisi`, `waza_1`, `waza_2`, `waza_3`, `waza_4`, `waza_5`, `waza_6`, `created_at`, `nomor_undian`) VALUES
(1, 1, 'randori putra 50kg', 1, NULL, NULL, NULL, NULL, NULL, NULL, NULL, '2026-08-25 06:44:55', 3),
(2, 1, 'randori putri 55-60 kg', 2, NULL, NULL, NULL, NULL, NULL, NULL, NULL, '2026-08-25 06:44:55', 0),
(5, 3, 'randori putra 50kg', 6, NULL, NULL, NULL, NULL, NULL, NULL, NULL, '2026-08-25 06:44:55', 2),
(6, 3, 'randori putri kelas 50 - 55kg', 7, NULL, NULL, NULL, NULL, NULL, NULL, NULL, '2026-08-25 06:44:55', 0),
(8, 4, 'randori putri 55-60 kg', 10, NULL, NULL, NULL, NULL, NULL, NULL, NULL, '2026-08-25 06:44:55', 0),
(30, 2, 'randori putra 50kg', 4, NULL, NULL, NULL, NULL, NULL, NULL, NULL, '2026-08-25 06:44:55', 1),
(31, 2, 'randori putri kelas >65kg', 5, NULL, NULL, NULL, NULL, NULL, NULL, NULL, '2026-08-25 06:44:55', 2),
(32, 2, 'EMBU TANDOKU PUTRA', 4, NULL, '-', '-', '-', '-', '-', '-', '2026-08-25 06:44:55', 0),
(33, 5, 'randori putra 50kg', 13, NULL, '', '', '', '', '', '', '2026-08-25 06:44:55', 0),
(34, 5, 'embu beregu putri', 12, NULL, '1a', '2b', '3c', '4d', '5e', '6f', '2026-08-25 06:47:18', 0),
(35, 5, 'embu beregu putri', 19, NULL, '1a', '2b', '3c', '4d', '5e', '6f', '2026-08-25 06:47:18', 0),
(36, 5, 'embu beregu putri', 14, NULL, '1a', '2b', '3c', '4d', '5e', '6f', '2026-08-25 06:47:18', 0),
(37, 5, 'embu beregu putri', 18, NULL, '1a', '2b', '3c', '4d', '5e', '6f', '2026-08-25 06:47:18', 0),
(38, 5, 'embu beregu putri', 15, NULL, '1a', '2b', '3c', '4d', '5e', '6f', '2026-08-25 06:47:18', 0),
(39, 5, 'embu beregu putri', 17, NULL, '1a', '2b', '3c', '4d', '5e', '6f', '2026-08-25 06:47:18', 0),
(40, 5, 'randori putri 55-60 kg', 14, NULL, '', '', '', '', '', '', '2026-08-25 06:56:43', 0),
(41, 5, 'randori putri kelas >65kg', 15, NULL, '', '', '', '', '', '', '2026-08-25 07:00:20', 1),
(42, 5, 'embu berpasangan putri', 19, NULL, 'aa', 'bb', 'cc', 'dd', 'ee', 'ff', '2026-08-26 07:17:56', 1),
(43, 5, 'embu berpasangan putri', 18, NULL, 'aa', 'bb', 'cc', 'dd', 'ee', 'ff', '2026-08-26 07:17:56', 0),
(44, 2, 'embu berpasangan putri', 16, NULL, 'gg', 'ghsfh', 'fdj', 'dgj', 'dgjg', 'djjd', '2026-08-26 07:33:18', 1),
(45, 2, 'embu berpasangan putri', 5, NULL, 'gg', 'ghsfh', 'fdj', 'dgj', 'dgjg', 'djjd', '2026-08-26 07:33:19', 0);

-- --------------------------------------------------------

--
-- Table structure for table `pendaftaran_atlet`
--

CREATE TABLE `pendaftaran_atlet` (
  `id` int(11) NOT NULL,
  `kontingen_id` int(11) NOT NULL,
  `atlet_id` int(11) NOT NULL,
  `kelas_id` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `pendaftaran_atlet`
--

INSERT INTO `pendaftaran_atlet` (`id`, `kontingen_id`, `atlet_id`, `kelas_id`, `created_at`) VALUES
(1, 1, 1, 2, '2026-08-19 04:36:37'),
(2, 1, 2, 3, '2026-08-19 04:36:37'),
(3, 2, 4, 2, '2026-08-19 04:36:37'),
(4, 2, 5, 3, '2026-08-19 04:36:37'),
(5, 3, 6, 2, '2026-08-19 04:36:37'),
(6, 3, 7, 3, '2026-08-19 04:36:37'),
(7, 4, 9, 2, '2026-08-19 04:36:37'),
(8, 4, 10, 3, '2026-08-19 04:36:37'),
(9, 5, 13, 2, '2026-08-19 04:36:37'),
(10, 5, 14, 3, '2026-08-19 04:36:37');

-- --------------------------------------------------------

--
-- Table structure for table `pendaftaran_by_number`
--

CREATE TABLE `pendaftaran_by_number` (
  `id` int(11) NOT NULL,
  `kontingen_id` int(11) NOT NULL,
  `kategori_tanding` varchar(100) NOT NULL,
  `jumlah_kuota` int(11) NOT NULL DEFAULT 0,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `pendaftaran_by_number`
--

INSERT INTO `pendaftaran_by_number` (`id`, `kontingen_id`, `kategori_tanding`, `jumlah_kuota`, `is_active`, `created_at`) VALUES
(35, 5, 'randori putra 50kg', 1, 1, '2026-08-26 07:17:23'),
(36, 5, 'randori putri 55-60 kg', 1, 1, '2026-08-26 07:17:23'),
(37, 5, 'randori putri kelas >65kg', 1, 1, '2026-08-26 07:17:24'),
(38, 5, 'embu beregu putri', 1, 1, '2026-08-26 07:17:24'),
(39, 5, 'embu berpasangan putri', 1, 1, '2026-08-26 07:17:24'),
(40, 2, 'randori putra 50kg', 1, 1, '2026-08-26 07:33:04'),
(41, 2, 'randori putri 55-60 kg', 1, 1, '2026-08-26 07:33:04'),
(42, 2, 'embu berpasangan putri', 1, 1, '2026-08-26 07:33:04'),
(43, 2, 'EMBU TANDOKU PUTRA', 1, 1, '2026-08-26 07:33:04');

-- --------------------------------------------------------

--
-- Table structure for table `pengaturan_logo`
--

CREATE TABLE `pengaturan_logo` (
  `id` int(11) NOT NULL,
  `logo_key` varchar(50) NOT NULL,
  `nama_logo` varchar(100) NOT NULL,
  `file_path` varchar(255) NOT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `pengaturan_logo`
--

INSERT INTO `pengaturan_logo` (`id`, `logo_key`, `nama_logo`, `file_path`, `updated_at`) VALUES
(1, 'logo_kejuaraan', 'Logo Resmi Kejuaraan', 'assets/img/logo_logo_kejuaraan_1787032179.png', '2026-08-18 05:49:39'),
(2, 'logo_perkemi', 'Logo Perkemi (Organisasi)', 'assets/img/logo_logo_perkemi_1787032206.png', '2026-08-18 05:50:06'),
(3, 'logo_sponsor', 'Logo Sponsor Utama', 'assets/img/logo_logo_sponsor_1787032257.png', '2026-08-18 05:50:57'),
(4, 'logo_penyelenggara', 'Logo Penyelenggara', 'assets/img/logo_penyelenggara_1787727142.jpeg', '2026-08-26 06:52:22');

-- --------------------------------------------------------

--
-- Table structure for table `pengaturan_pendaftaran`
--

CREATE TABLE `pengaturan_pendaftaran` (
  `id` int(11) NOT NULL,
  `tahap_key` varchar(50) NOT NULL,
  `nama_tahap` varchar(100) NOT NULL,
  `status_buka` tinyint(1) NOT NULL DEFAULT 0,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `pengaturan_pendaftaran`
--

INSERT INTO `pengaturan_pendaftaran` (`id`, `tahap_key`, `nama_tahap`, `status_buka`, `updated_at`) VALUES
(1, 'database_atlet', 'Database Atlet (KTP Digital)', 1, '2026-08-19 05:46:57'),
(2, 'by_number', 'Pendaftaran Tahap 1 (By Number)', 1, '2026-08-19 06:12:58'),
(3, 'by_name', 'Pendaftaran Tahap 2 (By Name)', 1, '2026-08-19 05:47:07');

-- --------------------------------------------------------

--
-- Table structure for table `pengaturan_sistem`
--

CREATE TABLE `pengaturan_sistem` (
  `id` int(11) NOT NULL,
  `setting_key` varchar(50) NOT NULL,
  `setting_value` text NOT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `pengaturan_sistem`
--

INSERT INTO `pengaturan_sistem` (`id`, `setting_key`, `setting_value`, `updated_at`) VALUES
(1, 'nama_kejuaraan', 'PIALA TUGU MUDA CUP 2028\r\nKEJUARAAN ANTAR DOJO KOTA SEMARANG\r\nSekretariat : JL. Pleburan (AUDITORIUM IMAM BARDJO UNDIP PLEBURAN)', '2026-08-27 02:34:40');

-- --------------------------------------------------------

--
-- Table structure for table `penilaian_sementara`
--

CREATE TABLE `penilaian_sementara` (
  `court_id` int(11) NOT NULL,
  `posisi_juri` int(11) NOT NULL,
  `peserta_id` int(11) NOT NULL,
  `nilai_komposisi` decimal(5,2) DEFAULT 0.00,
  `nilai_teknik` decimal(5,2) DEFAULT 0.00,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `penilaian_sementara`
--

INSERT INTO `penilaian_sementara` (`court_id`, `posisi_juri`, `peserta_id`, `nilai_komposisi`, `nilai_teknik`, `updated_at`) VALUES
(1, 1, 58, 51.50, 32.50, '2026-08-28 09:11:30'),
(1, 1, 59, 50.00, 32.50, '2026-08-28 09:02:47'),
(1, 2, 58, 50.00, 32.00, '2026-08-28 09:17:37'),
(1, 3, 58, 49.50, 32.50, '2026-08-28 09:22:46'),
(1, 4, 58, 49.00, 32.00, '2026-08-28 09:23:46'),
(1, 5, 58, 51.50, 32.00, '2026-08-28 09:23:59');

-- --------------------------------------------------------

--
-- Table structure for table `session_matras`
--

CREATE TABLE `session_matras` (
  `court_id` int(11) NOT NULL,
  `peserta_id` int(11) NOT NULL,
  `kategori` varchar(255) DEFAULT NULL,
  `nama` text DEFAULT NULL,
  `kontingen` varchar(255) DEFAULT NULL,
  `foto_1` text DEFAULT NULL,
  `foto_2` text DEFAULT NULL,
  `is_randori` int(11) DEFAULT 0,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `session_matras`
--

INSERT INTO `session_matras` (`court_id`, `peserta_id`, `kategori`, `nama`, `kontingen`, `foto_1`, `foto_2`, `is_randori`, `updated_at`) VALUES
(1, 58, 'EMBU BERPASANGAN PUTRI (EMBU)', 'melati putih & Siti Aminah', 'Dojo Satria Kempo', '', 'https://api.dicebear.com/7.x/avataaars/svg?seed=Siti+Aminah', 0, '2026-08-28 09:06:15');

-- --------------------------------------------------------

--
-- Table structure for table `tb_atlet`
--

CREATE TABLE `tb_atlet` (
  `id_atlet` int(11) NOT NULL,
  `id_kontingen` int(11) DEFAULT NULL,
  `nama_lengkap` varchar(150) NOT NULL,
  `gender` enum('Putra','Putri') NOT NULL,
  `tingkatan` varchar(50) NOT NULL,
  `foto_atlet` varchar(255) DEFAULT NULL,
  `file_sehat` varchar(255) DEFAULT NULL,
  `file_ktp` varchar(255) DEFAULT NULL,
  `file_bpjs` varchar(255) DEFAULT NULL,
  `file_simperkemi` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `tb_atlet`
--

INSERT INTO `tb_atlet` (`id_atlet`, `id_kontingen`, `nama_lengkap`, `gender`, `tingkatan`, `foto_atlet`, `file_sehat`, `file_ktp`, `file_bpjs`, `file_simperkemi`, `created_at`) VALUES
(1, 1, 'AHMAD DAHLAN', 'Putra', 'Kyu I', NULL, NULL, NULL, NULL, NULL, '2026-08-24 07:37:05'),
(2, 2, 'BUDI SANTOSO', 'Putra', 'Kyu II', NULL, NULL, NULL, NULL, NULL, '2026-08-24 07:37:05'),
(3, 1, 'SITI AMINAH', 'Putri', 'Kyu III', NULL, NULL, NULL, NULL, NULL, '2026-08-24 07:37:05'),
(4, 1, 'ANDI WIJAYA', 'Putra', 'Kyu IV', NULL, NULL, NULL, NULL, NULL, '2026-08-24 07:37:05'),
(5, 3, 'DIMAS PRATAMA', 'Putra', 'Kyu V', NULL, NULL, NULL, NULL, NULL, '2026-08-24 07:37:05');

-- --------------------------------------------------------

--
-- Table structure for table `tb_kategori`
--

CREATE TABLE `tb_kategori` (
  `id_kategori` int(11) NOT NULL,
  `nama_kategori` varchar(100) NOT NULL,
  `jenis` enum('Embu','Randori') NOT NULL,
  `jumlah_wasit` int(1) DEFAULT NULL COMMENT 'Hanya untuk Embu: 3 atau 5',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `tb_kategori`
--

INSERT INTO `tb_kategori` (`id_kategori`, `nama_kategori`, `jenis`, `jumlah_wasit`, `created_at`) VALUES
(1, 'Embu Tandoku Kyu Kenshi Putra', 'Embu', 5, '2026-08-24 02:47:14'),
(2, 'Embu Pasangan Pemula', 'Embu', 3, '2026-08-24 02:47:14'),
(3, 'Randori Putra Dewasa Kelas < 50 kg', 'Randori', NULL, '2026-08-24 02:47:14');

-- --------------------------------------------------------

--
-- Table structure for table `tb_kontingen`
--

CREATE TABLE `tb_kontingen` (
  `id_kontingen` int(11) NOT NULL,
  `nama_kontingen` varchar(100) NOT NULL,
  `logo_kontingen` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `tb_kontingen`
--

INSERT INTO `tb_kontingen` (`id_kontingen`, `nama_kontingen`, `logo_kontingen`, `created_at`) VALUES
(1, 'DOJO UNDIP', NULL, '2026-08-24 07:37:05'),
(2, 'PENGKOT SEMARANG', NULL, '2026-08-24 07:37:05'),
(3, 'PENGKAB KENDAL', NULL, '2026-08-24 07:37:05');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `admins`
--
ALTER TABLE `admins`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`);

--
-- Indexes for table `atlet`
--
ALTER TABLE `atlet`
  ADD PRIMARY KEY (`id`),
  ADD KEY `kontingen_id` (`kontingen_id`);

--
-- Indexes for table `court_sessions`
--
ALTER TABLE `court_sessions`
  ADD PRIMARY KEY (`court_id`);

--
-- Indexes for table `hasil_drawing`
--
ALTER TABLE `hasil_drawing`
  ADD PRIMARY KEY (`id`),
  ADD KEY `kelas_id` (`kelas_id`),
  ADD KEY `peserta_id` (`peserta_id`);

--
-- Indexes for table `hasil_embu`
--
ALTER TABLE `hasil_embu`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `kontingen`
--
ALTER TABLE `kontingen`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `pin_akses` (`pin_akses`),
  ADD UNIQUE KEY `pin_kontingen` (`pin_kontingen`);

--
-- Indexes for table `master_kelas`
--
ALTER TABLE `master_kelas`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `pemetaan_by_name`
--
ALTER TABLE `pemetaan_by_name`
  ADD PRIMARY KEY (`id`),
  ADD KEY `kontingen_id` (`kontingen_id`),
  ADD KEY `atlet_id` (`atlet_id`);

--
-- Indexes for table `pendaftaran_atlet`
--
ALTER TABLE `pendaftaran_atlet`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `pendaftaran_by_number`
--
ALTER TABLE `pendaftaran_by_number`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `kontingen_id` (`kontingen_id`,`kategori_tanding`);

--
-- Indexes for table `pengaturan_logo`
--
ALTER TABLE `pengaturan_logo`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `logo_key` (`logo_key`);

--
-- Indexes for table `pengaturan_pendaftaran`
--
ALTER TABLE `pengaturan_pendaftaran`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `tahap_key` (`tahap_key`);

--
-- Indexes for table `pengaturan_sistem`
--
ALTER TABLE `pengaturan_sistem`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `setting_key` (`setting_key`);

--
-- Indexes for table `penilaian_sementara`
--
ALTER TABLE `penilaian_sementara`
  ADD PRIMARY KEY (`court_id`,`posisi_juri`,`peserta_id`);

--
-- Indexes for table `session_matras`
--
ALTER TABLE `session_matras`
  ADD PRIMARY KEY (`court_id`);

--
-- Indexes for table `tb_atlet`
--
ALTER TABLE `tb_atlet`
  ADD PRIMARY KEY (`id_atlet`),
  ADD KEY `fk_kontingen` (`id_kontingen`);

--
-- Indexes for table `tb_kategori`
--
ALTER TABLE `tb_kategori`
  ADD PRIMARY KEY (`id_kategori`);

--
-- Indexes for table `tb_kontingen`
--
ALTER TABLE `tb_kontingen`
  ADD PRIMARY KEY (`id_kontingen`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `admins`
--
ALTER TABLE `admins`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `atlet`
--
ALTER TABLE `atlet`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=20;

--
-- AUTO_INCREMENT for table `hasil_drawing`
--
ALTER TABLE `hasil_drawing`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=65;

--
-- AUTO_INCREMENT for table `hasil_embu`
--
ALTER TABLE `hasil_embu`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `kontingen`
--
ALTER TABLE `kontingen`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `master_kelas`
--
ALTER TABLE `master_kelas`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT for table `pemetaan_by_name`
--
ALTER TABLE `pemetaan_by_name`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=46;

--
-- AUTO_INCREMENT for table `pendaftaran_atlet`
--
ALTER TABLE `pendaftaran_atlet`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT for table `pendaftaran_by_number`
--
ALTER TABLE `pendaftaran_by_number`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=44;

--
-- AUTO_INCREMENT for table `pengaturan_logo`
--
ALTER TABLE `pengaturan_logo`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `pengaturan_pendaftaran`
--
ALTER TABLE `pengaturan_pendaftaran`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `pengaturan_sistem`
--
ALTER TABLE `pengaturan_sistem`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `tb_atlet`
--
ALTER TABLE `tb_atlet`
  MODIFY `id_atlet` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `tb_kategori`
--
ALTER TABLE `tb_kategori`
  MODIFY `id_kategori` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `tb_kontingen`
--
ALTER TABLE `tb_kontingen`
  MODIFY `id_kontingen` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `atlet`
--
ALTER TABLE `atlet`
  ADD CONSTRAINT `atlet_ibfk_1` FOREIGN KEY (`kontingen_id`) REFERENCES `kontingen` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `hasil_drawing`
--
ALTER TABLE `hasil_drawing`
  ADD CONSTRAINT `hasil_drawing_ibfk_1` FOREIGN KEY (`kelas_id`) REFERENCES `master_kelas` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `pemetaan_by_name`
--
ALTER TABLE `pemetaan_by_name`
  ADD CONSTRAINT `pemetaan_by_name_ibfk_1` FOREIGN KEY (`kontingen_id`) REFERENCES `kontingen` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `pemetaan_by_name_ibfk_2` FOREIGN KEY (`atlet_id`) REFERENCES `atlet` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `pendaftaran_by_number`
--
ALTER TABLE `pendaftaran_by_number`
  ADD CONSTRAINT `pendaftaran_by_number_ibfk_1` FOREIGN KEY (`kontingen_id`) REFERENCES `kontingen` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `tb_atlet`
--
ALTER TABLE `tb_atlet`
  ADD CONSTRAINT `fk_kontingen` FOREIGN KEY (`id_kontingen`) REFERENCES `tb_kontingen` (`id_kontingen`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;

-- ============================================================
-- KONSOLIDASI: struktur tb_* adalah legacy dan tidak digunakan aplikasi v2
-- ============================================================
DROP TABLE IF EXISTS tb_atlet;
DROP TABLE IF EXISTS tb_kategori;
DROP TABLE IF EXISTS tb_kontingen;

-- Tambahan schema Sistem Pertandingan Kempo v2
CREATE TABLE IF NOT EXISTS courts (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nama VARCHAR(50) NOT NULL,
  status ENUM('idle','ready','running','maintenance') NOT NULL DEFAULT 'idle',
  current_match_id INT NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pertandingan (
  id INT AUTO_INCREMENT PRIMARY KEY,
  kelas_id INT NOT NULL,
  round_no INT NOT NULL DEFAULT 1,
  match_no INT NOT NULL,
  stage VARCHAR(50) NOT NULL DEFAULT 'ROUND_1',
  red_atlet_id INT NULL,
  white_atlet_id INT NULL,
  source_red_match_id INT NULL,
  source_white_match_id INT NULL,
  winner_id INT NULL,
  score_red INT NOT NULL DEFAULT 0,
  score_white INT NOT NULL DEFAULT 0,
  status ENUM('queued','called','running','completed','bye','cancelled') NOT NULL DEFAULT 'queued',
  court_id INT NULL,
  scheduled_at DATETIME NULL,
  started_at DATETIME NULL,
  finished_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_match_round_no (kelas_id, round_no, match_no),
  KEY idx_match_status (status),
  KEY idx_match_court (court_id),
  KEY idx_match_red (red_atlet_id),
  KEY idx_match_white (white_atlet_id),
  CONSTRAINT fk_pertandingan_kelas FOREIGN KEY (kelas_id) REFERENCES master_kelas(id) ON DELETE CASCADE,
  CONSTRAINT fk_pertandingan_red FOREIGN KEY (red_atlet_id) REFERENCES atlet(id) ON DELETE SET NULL,
  CONSTRAINT fk_pertandingan_white FOREIGN KEY (white_atlet_id) REFERENCES atlet(id) ON DELETE SET NULL,
  CONSTRAINT fk_pertandingan_court FOREIGN KEY (court_id) REFERENCES courts(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pertandingan_log (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  pertandingan_id INT NULL,
  court_id INT NULL,
  event_type VARCHAR(50) NOT NULL,
  payload LONGTEXT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_log_match (pertandingan_id),
  KEY idx_log_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO courts (id, nama, status) VALUES (1,'COURT 1','idle'),(2,'COURT 2','idle')
ON DUPLICATE KEY UPDATE nama=VALUES(nama);

