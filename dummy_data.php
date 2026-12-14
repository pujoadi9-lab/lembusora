<?php
/**
 * DUMMY DATA UJI COBA SISTEM PENILAIAN SHORINJI KEMPO
 * Event: Piala Tugu Muda Cup 2026
 * Deskripsi: Data simulasi Kontingen, Kelas Pertandingan, dan Atlet.
 */

// ==========================================
// 1. DATA MASTER KONTINGEN
// ==========================================
$kontingen_list = [
    ['id' => 'K-01', 'nama' => 'DOJO UNDIP'],
    ['id' => 'K-02', 'nama' => 'PENGKOT SEMARANG'],
    ['id' => 'K-03', 'nama' => 'DOJO UNNES'],
    ['id' => 'K-04', 'nama' => 'PENGKAB KENDAL'],
    ['id' => 'K-05', 'nama' => 'PENGKOT SURAKARTA']
];

// ==========================================
// 2. DATA MASTER KELAS PERTANDINGAN
// ==========================================
$kategori_list = [
    // Kategori EMBU (Durasi disesuaikan dengan standar WSKO)
    ['id' => 101, 'nama' => 'Embu Tandoku Kyu Kenshi Putra', 'jenis' => 'Embu', 'durasi' => '01:00 - 01:15'],
    ['id' => 102, 'nama' => 'Embu Tandoku Kyu Kenshi Putri', 'jenis' => 'Embu', 'durasi' => '01:00 - 01:15'],
    ['id' => 103, 'nama' => 'Embu Pasangan Kyu Kenshi Campuran', 'jenis' => 'Embu', 'durasi' => '01:30 - 02:00'],
    ['id' => 104, 'nama' => 'Embu Beregu Campuran Dewasa', 'jenis' => 'Embu', 'durasi' => '01:30 - 02:00'],
    ['id' => 105, 'nama' => 'Embu Pasangan Yudansha I-DAN', 'jenis' => 'Embu', 'durasi' => '01:30 - 02:00'],
    
    // Kategori RANDORI (Sistem Waktu Bersih)
    ['id' => 201, 'nama' => 'Randori Putra Dewasa Kelas < 50 kg', 'jenis' => 'Randori', 'durasi' => '02:00'],
    ['id' => 202, 'nama' => 'Randori Putra Dewasa Kelas 55 - 60 kg', 'jenis' => 'Randori', 'durasi' => '02:00'],
    ['id' => 203, 'nama' => 'Randori Putra Dewasa Kelas 60 - 65 kg', 'jenis' => 'Randori', 'durasi' => '02:00'],
    ['id' => 204, 'nama' => 'Randori Putri Dewasa Kelas < 50 kg', 'jenis' => 'Randori', 'durasi' => '02:00'],
    ['id' => 205, 'nama' => 'Randori Putri Dewasa Kelas 50 - 55 kg', 'jenis' => 'Randori', 'durasi' => '02:00']
];

// ==========================================
// 3. DATA PESERTA / ATLET (Telah di-mapping ke Kelas & Kontingen)
// ==========================================
$peserta_list = [
    // ---------------------------------------------------------
    // KELAS: 101 - Embu Tandoku Kyu Kenshi Putra
    // ---------------------------------------------------------
    ['id' => 'P101-1', 'kelas_id' => 101, 'no_undi' => '01', 'nama' => 'AHMAD DAHLAN', 'kontingen' => 'DOJO UNDIP', 'foto' => 'https://api.dicebear.com/7.x/avataaars/svg?seed=Ahmad'],
    ['id' => 'P101-2', 'kelas_id' => 101, 'no_undi' => '02', 'nama' => 'BUDI SANTOSO', 'kontingen' => 'PENGKOT SEMARANG', 'foto' => 'https://api.dicebear.com/7.x/avataaars/svg?seed=Budi'],
    ['id' => 'P101-3', 'kelas_id' => 101, 'no_undi' => '03', 'nama' => 'FAJAR RAMADHAN', 'kontingen' => 'DOJO UNNES', 'foto' => 'https://api.dicebear.com/7.x/avataaars/svg?seed=Fajar'],
    ['id' => 'P101-4', 'kelas_id' => 101, 'no_undi' => '04', 'nama' => 'DIMAS PRATAMA', 'kontingen' => 'PENGKAB KENDAL', 'foto' => 'https://api.dicebear.com/7.x/avataaars/svg?seed=Dimas'],
    ['id' => 'P101-5', 'kelas_id' => 101, 'no_undi' => '05', 'nama' => 'HENDRA WIJAYA', 'kontingen' => 'PENGKOT SURAKARTA', 'foto' => 'https://api.dicebear.com/7.x/avataaars/svg?seed=Hendra'],

    // ---------------------------------------------------------
    // KELAS: 102 - Embu Tandoku Kyu Kenshi Putri
    // ---------------------------------------------------------
    ['id' => 'P102-1', 'kelas_id' => 102, 'no_undi' => '01', 'nama' => 'SITI AMINAH', 'kontingen' => 'DOJO UNDIP', 'foto' => 'https://api.dicebear.com/7.x/avataaars/svg?seed=Siti'],
    ['id' => 'P102-2', 'kelas_id' => 102, 'no_undi' => '02', 'nama' => 'RINA MELATI', 'kontingen' => 'PENGKOT SEMARANG', 'foto' => 'https://api.dicebear.com/7.x/avataaars/svg?seed=Rina'],
    ['id' => 'P102-3', 'kelas_id' => 102, 'no_undi' => '03', 'nama' => 'NISA MAHARANI', 'kontingen' => 'DOJO UNNES', 'foto' => 'https://api.dicebear.com/7.x/avataaars/svg?seed=Nisa'],
    ['id' => 'P102-4', 'kelas_id' => 102, 'no_undi' => '04', 'nama' => 'AYU LESTARI', 'kontingen' => 'PENGKOT SURAKARTA', 'foto' => 'https://api.dicebear.com/7.x/avataaars/svg?seed=Ayu'],

    // ---------------------------------------------------------
    // KELAS: 103 - Embu Pasangan Kyu Kenshi Campuran
    // ---------------------------------------------------------
    ['id' => 'P103-1', 'kelas_id' => 103, 'no_undi' => '01', 'nama' => 'PASANGAN A (AHMAD & SITI)', 'kontingen' => 'DOJO UNDIP', 'foto' => 'https://api.dicebear.com/7.x/initials/svg?seed=AS'],
    ['id' => 'P103-2', 'kelas_id' => 103, 'no_undi' => '02', 'nama' => 'PASANGAN B (BUDI & RINA)', 'kontingen' => 'PENGKOT SEMARANG', 'foto' => 'https://api.dicebear.com/7.x/initials/svg?seed=BR'],
    ['id' => 'P103-3', 'kelas_id' => 103, 'no_undi' => '03', 'nama' => 'PASANGAN C (FAJAR & NISA)', 'kontingen' => 'DOJO UNNES', 'foto' => 'https://api.dicebear.com/7.x/initials/svg?seed=FN'],

    // ---------------------------------------------------------
    // KELAS: 104 - Embu Beregu Campuran Dewasa
    // ---------------------------------------------------------
    ['id' => 'P104-1', 'kelas_id' => 104, 'no_undi' => '01', 'nama' => 'REGU A (TIM DIPONEGORO)', 'kontingen' => 'DOJO UNDIP', 'foto' => 'https://api.dicebear.com/7.x/shapes/svg?seed=TimA'],
    ['id' => 'P104-2', 'kelas_id' => 104, 'no_undi' => '02', 'nama' => 'REGU B (TIM ATLAS)', 'kontingen' => 'PENGKOT SEMARANG', 'foto' => 'https://api.dicebear.com/7.x/shapes/svg?seed=TimB'],
    ['id' => 'P104-3', 'kelas_id' => 104, 'no_undi' => '03', 'nama' => 'REGU C (TIM BENGAWAN)', 'kontingen' => 'PENGKOT SURAKARTA', 'foto' => 'https://api.dicebear.com/7.x/shapes/svg?seed=TimC'],

    // ---------------------------------------------------------
    // KELAS: 201 - Randori Putra Dewasa Kelas < 50 kg
    // ---------------------------------------------------------
    ['id' => 'P201-1', 'kelas_id' => 201, 'no_undi' => '01', 'nama' => 'ALDI TAHER', 'kontingen' => 'DOJO UNDIP', 'foto' => 'https://api.dicebear.com/7.x/avataaars/svg?seed=Aldi'],
    ['id' => 'P201-2', 'kelas_id' => 201, 'no_undi' => '02', 'nama' => 'KEVIN JULIO', 'kontingen' => 'PENGKOT SEMARANG', 'foto' => 'https://api.dicebear.com/7.x/avataaars/svg?seed=Kevin'],
    ['id' => 'P201-3', 'kelas_id' => 201, 'no_undi' => '03', 'nama' => 'REZA RAHADIAN', 'kontingen' => 'DOJO UNNES', 'foto' => 'https://api.dicebear.com/7.x/avataaars/svg?seed=Reza'],
    ['id' => 'P201-4', 'kelas_id' => 201, 'no_undi' => '04', 'nama' => 'IQBAAL RAMADHAN', 'kontingen' => 'PENGKAB KENDAL', 'foto' => 'https://api.dicebear.com/7.x/avataaars/svg?seed=Iqbaal'],

    // ---------------------------------------------------------
    // KELAS: 204 - Randori Putri Dewasa Kelas < 50 kg
    // ---------------------------------------------------------
    ['id' => 'P204-1', 'kelas_id' => 204, 'no_undi' => '01', 'nama' => 'CHELSEA ISLAN', 'kontingen' => 'DOJO UNDIP', 'foto' => 'https://api.dicebear.com/7.x/avataaars/svg?seed=Chelsea'],
    ['id' => 'P204-2', 'kelas_id' => 204, 'no_undi' => '02', 'nama' => 'ISYANA SARASVATI', 'kontingen' => 'PENGKOT SURAKARTA', 'foto' => 'https://api.dicebear.com/7.x/avataaars/svg?seed=Isyana'],
    ['id' => 'P204-3', 'kelas_id' => 204, 'no_undi' => '03', 'nama' => 'MAUDY AYUNDA', 'kontingen' => 'PENGKOT SEMARANG', 'foto' => 'https://api.dicebear.com/7.x/avataaars/svg?seed=Maudy'],
];

/**
 * Fungsi Helper untuk mengambil daftar peserta berdasarkan ID Kelas
 */
function getPesertaByKelas($kelas_id, $peserta_list) {
    return array_filter($peserta_list, function($peserta) use ($kelas_id) {
        return $peserta['kelas_id'] == $kelas_id;
    });
}
?>