<?php
// reset_pertandingan.php
session_start();
require_once 'config.php';

// Validasi akses Admin/Panitia
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header("Location: login_admin.php");
    exit;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// FULL ARCHIVE V1: Factory Reset hanya boleh dilakukan setelah arsip lengkap
// berhasil dibuat pada session Admin ini dalam 12 jam terakhir.
$archive_verified_at = (int)($_SESSION['full_archive_verified_at'] ?? 0);
$archive_is_fresh = $archive_verified_at > 0 && (time() - $archive_verified_at) <= 43200;
$archive_filename = (string)($_SESSION['full_archive_filename'] ?? '');
$archive_sha256 = (string)($_SESSION['full_archive_sha256'] ?? '');

// Proses Eksekusi Reset
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $_SESSION['notif_pesan'] = "Validasi token keamanan gagal.";
        $_SESSION['notif_tipe'] = 'error';
        header("Location: reset_pertandingan.php");
        exit;
    }

    $jenis_reset = $_POST['jenis_reset'] ?? '';

    // Proteksi server-side untuk Factory Reset. Tidak lagi menggunakan password
    // hard-code di JavaScript browser.
    if ($jenis_reset === 'semua') {
        $archive_verified_at = (int)($_SESSION['full_archive_verified_at'] ?? 0);
        $archive_is_fresh = $archive_verified_at > 0 && (time() - $archive_verified_at) <= 43200;
        if (!$archive_is_fresh) {
            $_SESSION['notif_pesan'] = 'Factory Reset DIBATALKAN: buat dan unduh Full Archive ZIP terlebih dahulu dari menu Backup. Arsip terverifikasi berlaku 12 jam pada session Admin ini.';
            $_SESSION['notif_tipe'] = 'error';
            header('Location: reset_pertandingan.php');
            exit;
        }
        $confirm_phrase = strtoupper(trim((string)($_POST['confirm_phrase'] ?? '')));
        if ($confirm_phrase !== 'RESET TOTAL') {
            $_SESSION['notif_pesan'] = 'Factory Reset DIBATALKAN: konfirmasi tidak sesuai. Ketik RESET TOTAL.';
            $_SESSION['notif_tipe'] = 'error';
            header('Location: reset_pertandingan.php');
            exit;
        }
    }

    try {
        // PERBAIKAN: Karena TRUNCATE memicu implicit commit, kita TIDAK memakai
        // transaksi untuk kasus 'semua'. Untuk kasus lain tetap pakai transaksi.
        $pakai_transaksi = ($jenis_reset !== 'semua');

        if ($pakai_transaksi) {
            $pdo->beginTransaction();
        }

        switch ($jenis_reset) {
            case 'timbang':
                $pdo->exec("UPDATE atlet SET status_timbang = 'Belum', berat_badan = 0");
                $_SESSION['notif_pesan'] = "Berhasil mereset seluruh data penimbangan atlet.";
                break;

            case 'drawing':
                // RESET BAGAN DRAWING V3 - DRAWING + SELURUH DATA TURUNANNYA
                // -----------------------------------------------------------------
                // Fungsi tombol ini adalah mengembalikan turnamen ke kondisi
                // SEBELUM DIUNDI. Karena itu bagan, rundown/jadwal yang dibentuk dari
                // bagan, dan hasil pertandingan yang merujuk ke bagan lama harus bersih.
                // Data master atlet/kontingen/kelas/wasit TIDAK dihapus.

                // 1) Bagan dan jadwal turunan drawing lama.
                $pdo->exec("DELETE FROM hasil_drawing");
                $pdo->exec("DELETE FROM rundown_detail");
                $pdo->exec("DELETE FROM jadwal_pertandingan");

                // 2) State operasional Court yang merujuk rundown lama.
                $pdo->exec("DELETE FROM panitera_assignment_state");
                $pdo->exec("DELETE FROM session_matras");
                try { $pdo->exec("DELETE FROM tv_presensi_state"); } catch (\Throwable $e) {}
                // Publish peringkat Embu juga merupakan state turunan pertandingan/drawing.
                try { $pdo->exec("DELETE FROM tv_embu_ranking_publish"); } catch (\Throwable $e) {}

                // 3) Nilai/hasil yang merupakan turunan dari drawing lama.
                $pdo->exec("DELETE FROM penilaian_sementara");
                $pdo->exec("DELETE FROM hasil_embu");
                try { $pdo->exec("DELETE FROM embu_denda_state"); } catch (\Throwable $e) {}
                try { $pdo->exec("DELETE FROM log_skor_bagan"); } catch (\Throwable $e) {}
                try { $pdo->exec("DELETE FROM penilaian_embu_disahkan"); } catch (\Throwable $e) {}
                try { $pdo->exec("DELETE FROM audit_trail_nilai"); } catch (\Throwable $e) {}
                try { $pdo->exec("DELETE FROM audit_juri_snapshot"); } catch (\Throwable $e) {}
                try { $pdo->exec("DELETE FROM pengesahan_pertandingan"); } catch (\Throwable $e) {}
                try { $pdo->exec("DELETE FROM log_pelanggaran"); } catch (\Throwable $e) {}
                try { $pdo->exec("DELETE FROM sinyal_pelanggaran"); } catch (\Throwable $e) {}
                try { $pdo->exec("DELETE FROM randori_warning_log"); } catch (\Throwable $e) {}
                try { $pdo->exec("DELETE FROM randori_match_outcome"); } catch (\Throwable $e) {}
                try { $pdo->exec("DELETE FROM randori_disqualification"); } catch (\Throwable $e) {}

                // 4) Medali/klasemen dan status pelaporan hasil lama tidak boleh
                //    menempel pada drawing baru.
                try { $pdo->exec("DELETE FROM perolehan_medali"); } catch (\Throwable $e) {}
                try { $pdo->exec("DELETE FROM klasemen_juara"); } catch (\Throwable $e) {}
                try { $pdo->exec("DELETE FROM rekap_pelaporan_hasil"); } catch (\Throwable $e) {}

                // 5) Kelas kembali Belum Diundi dan signature jadwal lama dibatalkan.
                $pdo->exec("UPDATE master_kelas SET status_drawing = 'Belum Diundi'");
                try { $pdo->exec("UPDATE config_jadwal SET drawing_signature = NULL WHERE id = 1"); } catch (\Throwable $e) {}

                $_SESSION['notif_pesan'] = "Berhasil mereset BAGAN DRAWING. Drawing, rundown/jadwal, hasil/nilai turunan, medali, dan status pelaporan lama telah dibersihkan. Data master peserta tetap dipertahankan.";
                break;

            case 'jadwal':
                $pdo->exec("DELETE FROM rundown_detail");
                $pdo->exec("DELETE FROM jadwal_pertandingan");
                $pdo->exec("DELETE FROM panitera_assignment_state");
                $pdo->exec("DELETE FROM session_matras");
                $_SESSION['notif_pesan'] = "Berhasil mereset seluruh jadwal pertandingan dan membersihkan antrean matras.";
                break;

            case 'nilai':
                // RESET NILAI & MEDALI V2 - STRICT SCOPE
                // ------------------------------------------------------------
                // Tujuan tombol ini HANYA menghapus hasil/nilai pertandingan dan
                // perolehan medali. Struktur drawing serta jadwal WAJIB tetap utuh.
                // Karena itu JANGAN DELETE rundown_detail / jadwal_pertandingan dan
                // JANGAN mengubah config_jadwal / master_kelas.status_drawing.

                $resetOps = [];
                $safeDelete = static function(PDO $pdo, string $table) use (&$resetOps): void {
                    try {
                        $st = $pdo->prepare('SHOW TABLES LIKE ?');
                        $st->execute([$table]);
                        if (!$st->fetchColumn()) return;
                        $count = $pdo->exec("DELETE FROM `" . str_replace('`', '', $table) . "`");
                        $resetOps[$table] = (int)$count;
                    } catch (Throwable $e) {
                        // Fail-safe: instalasi lama boleh tidak memiliki tabel tambahan.
                    }
                };

                // 1) Nilai/hasil Embu dan Randori.
                foreach ([
                    'penilaian_sementara',
                    'hasil_embu',
                    'embu_denda_state',
                    'penilaian_embu_disahkan',
                    'log_skor_bagan',
                    'randori_match_outcome',       // winner resmi / tie-break Waza-ari
                    'randori_disqualification',    // outcome DQ harus hilang saat hasil diulang
                    'randori_warning_log',
                    'log_pelanggaran',
                    'sinyal_pelanggaran',
                    'pengesahan_pertandingan',
                    'audit_trail_nilai',
                    'audit_juri_snapshot',

                    // State publish khusus Layar TV V10.18+.
                    // Jika tidak dibersihkan, ranking/pool/game/final Embu lama tetap dianggap aktif
                    // oleh layar_tv.php walaupun nilai dan medali sudah di-reset.
                    'tv_embu_ranking_publish',
                ] as $tbl) {
                    $safeDelete($pdo, $tbl);
                }

                // 2) Medali/klasemen.
                foreach (['perolehan_medali', 'klasemen_juara'] as $tbl) {
                    $safeDelete($pdo, $tbl);
                }

                // 2b) Status administratif pelaporan hasil ikut dikosongkan.
                //     Alasannya: setelah nilai di-reset dan pertandingan dimainkan ulang,
                //     hasil BARU tidak boleh mewarisi status "SUDAH DILAPORKAN" dari hasil lama.
                //     Konfigurasi/link akses Rekap Hasil TIDAK disentuh.
                $safeDelete($pdo, 'rekap_pelaporan_hasil');

                // 3) Drawing TETAP ADA. Hanya hasil pertandingannya yang dikosongkan.
                //    Nomor undian, peserta, babak, dan status drawing kelas tidak disentuh.
                try {
                    $stResetDrawing = $pdo->prepare("UPDATE hasil_drawing
                        SET skor_merah = 0,
                            skor_putih = 0,
                            pemenang_id = 0,
                            status = 'Belum'");
                    $stResetDrawing->execute();
                    $resetOps['hasil_drawing_hasil_reset'] = $stResetDrawing->rowCount();
                } catch (Throwable $e) {}

                // 4) Antrean Panitera dipertahankan, BUKAN dihapus.
                //    Status dikembalikan ke queued agar partai yang sama dapat dinilai ulang
                //    tanpa mengubah Court, hari, urutan, atau waktu pada rundown/jadwal.
                try {
                    $stResetAsg = $pdo->prepare("UPDATE panitera_assignment_state
                        SET status = 'queued',
                            started_at = NULL,
                            finished_at = NULL");
                    $stResetAsg->execute();
                    $resetOps['panitera_assignment_state_reset'] = $stResetAsg->rowCount();
                } catch (Throwable $e) {}

                // 5) Session matras dipertahankan. Hanya state NILAI/pemenang/publish
                //    dikosongkan agar tidak membawa hasil lama ke layar TV.
                try { $pdo->exec("UPDATE session_matras SET total_nilai_merah=0, total_nilai_putih=0, pemenang=NULL, is_published=0"); } catch (Throwable $e) {}
                try { $pdo->exec("UPDATE session_matras SET total_nilai=0"); } catch (Throwable $e) {}

                // PENTING: sengaja TIDAK menyentuh:
                // - rundown_detail
                // - jadwal_pertandingan
                // - master_kelas.status_drawing
                // - config_jadwal.drawing_signature
                // - hasil/protokol drawing
                // - data atlet/kontingen
                // - penugasan/panel wasit
                // - tv_presensi_state
                // - rekaman VAR

                $_SESSION['notif_pesan'] = "Berhasil mereset NILAI & MEDALI. Nilai, medali, dan publish peringkat Layar TV telah dibersihkan. Drawing dan jadwal pertandingan tetap dipertahankan.";
                break;

            case 'semua':
                // 1. Matikan Foreign Key Check
                $pdo->exec("SET FOREIGN_KEY_CHECKS = 0");

                try {
                    // 2. Daftar tabel yang akan disapu bersih
                    $tabel_dihapus = [
                        // Peserta / pendaftaran turnamen
                        'atlet', 'kontingen', 'pendaftaran_atlet', 'pendaftaran_by_number', 'pemetaan_by_name',
                        'manajer_official',

                        // Drawing / festival / rundown
                        'hasil_drawing', 'drawing_audit_log', 'drawing_audit_log_v2', 'drawing_live_state',
                        'drawing_protocol_state', 'festival_drawing_audit', 'festival_drawing_state', 'festival_pool_peserta',
                        'rundown_detail', 'jadwal_pertandingan',

                        // Penilaian / hasil / audit
                        'penilaian_sementara', 'hasil_embu', 'embu_denda_state', 'penilaian_embu_disahkan', 'audit_trail_nilai',
                        'audit_juri_snapshot', 'log_skor_bagan', 'log_pelanggaran', 'sinyal_pelanggaran',
                        'pengesahan_pertandingan', 'perolehan_medali', 'klasemen_juara',

                        // State operasional Court / Panitera / Wasit
                        'panitera_assignment_state', 'session_matras', 'tv_presensi_state', 'tv_embu_ranking_publish', 'wasit_court', 'wasit_sessions_log',
                        'wasit_panel_assignment', 'wasit_panel_history',
                        'pertandingan', 'pertandingan_log', 'pertandingan_panggilan', 'var_recordings',

                        // Branding kejuaraan yang memang perlu diganti pada event berikutnya
                        'pengaturan_logo'

                        // CATATAN: daftar_wasit SENGAJA tidak dihapus. Master wasit punya reset tersendiri.
                    ];

                    foreach ($tabel_dihapus as $tabel) {
                        try {
                            // PERBAIKAN: gunakan backtick untuk keamanan reserved word
                            $pdo->exec("TRUNCATE TABLE `$tabel`");
                        } catch (Exception $e) {
                            // Fallback: DELETE + reset AUTO_INCREMENT manual
                            $pdo->exec("DELETE FROM `$tabel`");
                            try {
                                $pdo->exec("ALTER TABLE `$tabel` AUTO_INCREMENT = 1");
                            } catch (Exception $e2) {}
                        }
                    }

                    // 3. Reset Pengaturan Master
                    try {
                        $pdo->exec("UPDATE pengaturan_sistem SET nama_kejuaraan = 'KEJUARAAN BARU (BELUM DIATUR)'");
                    } catch (Exception $e) {}
                    $pdo->exec("UPDATE master_kelas SET status_drawing = 'Belum Diundi'");

                } finally {
                    // 4. PERBAIKAN: SELALU nyalakan kembali FK check, walau ada error
                    $pdo->exec("SET FOREIGN_KEY_CHECKS = 1");
                }

                // 5. Hapus file fisik
                $folder_uploads = [
                    'uploads/foto_atlet',
                    'uploads/berkas',
                    'uploads/logo',
                    'uploads/kontingen',
                    'uploads/official'
                    // uploads/wasit sengaja dipertahankan bersama master daftar_wasit.
                ];

                foreach ($folder_uploads as $folder) {
                    $files = glob($folder . '/*');
                    if ($files !== false) {
                        foreach ($files as $file) {
                            if (is_file($file) && basename($file) !== 'index.php' && basename($file) !== '.htaccess') {
                                @unlink($file);
                            }
                        }
                    }
                }

                $_SESSION['notif_pesan'] = "FACTORY RESET BERHASIL: Seluruh data kontingen, atlet, nilai, jadwal, dan file fisik telah dihapus bersih. Sistem siap digunakan untuk kejuaraan baru.";
                // Arsip yang tadi dipakai sebagai prasyarat dianggap sudah dikonsumsi.
                unset($_SESSION['full_archive_verified_at'], $_SESSION['full_archive_filename'], $_SESSION['full_archive_sha256'], $_SESSION['full_archive_table_count'], $_SESSION['full_archive_total_rows'], $_SESSION['full_archive_media_count']);
                break;

            default:
                throw new Exception("Jenis reset tidak valid.");
        }

        if ($pakai_transaksi) {
            $pdo->commit();
        }
        $_SESSION['notif_tipe'] = 'sukses';

    } catch (Exception $e) {
        if (isset($pakai_transaksi) && $pakai_transaksi && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $_SESSION['notif_pesan'] = "Gagal melakukan reset: " . $e->getMessage();
        $_SESSION['notif_tipe'] = 'error';
    }

    header("Location: reset_pertandingan.php");
    exit;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Zona Penting - Reset Pertandingan - Panitia Portal</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: { sans: ['Inter', 'sans-serif'] },
                    colors: {
                        adminbg: '#0f172a', cardbg: '#1e293b', inputbg: '#0f172a',
                        bordergray: '#334155', kempo_red: '#b91c1c', kempo_red_hover: '#991b1b'
                    }
                }
            }
        }
    </script>
</head>
<body class="bg-adminbg font-sans text-gray-300 min-h-screen flex flex-col md:flex-row overflow-x-hidden">

    <header class="md:hidden bg-cardbg border-b border-bordergray px-4 py-3 flex items-center justify-between sticky top-0 z-40">
        <div class="flex items-center gap-3">
            <button id="mobile-menu-btn" class="text-gray-300 hover:text-white focus:outline-none p-1.5 rounded-xl bg-adminbg border border-bordergray cursor-pointer">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                </svg>
            </button>
            <span class="font-bold text-white text-sm tracking-wide">ZONA RESET</span>
        </div>
        <div class="bg-red-950/40 text-red-400 border border-red-900/50 text-[10px] font-bold px-2.5 py-1 rounded-full">
            PANITIA
        </div>
    </header>

    <div id="sidebar-container" class="fixed inset-y-0 left-0 z-50 transform -translate-x-full md:translate-x-0 transition-transform duration-300 ease-in-out md:static">
        <?php include 'sidebar.php'; ?>
    </div>

    <div id="sidebar-backdrop" class="fixed inset-0 bg-black/60 z-40 hidden md:hidden backdrop-blur-sm transition-opacity"></div>

    <main class="flex-1 p-4 sm:p-6 md:p-8 overflow-y-auto space-y-6 md:space-y-8 w-full max-w-full">

        <div class="border-b border-bordergray pb-6">
            <h1 class="text-xl sm:text-2xl font-black text-red-500 tracking-wide flex items-center gap-2">
                <span>⚠️</span> ZONA PENTING: KONTROL RESET PERTANDINGAN
            </h1>
            <p class="text-gray-400 text-xs mt-1">Gunakan halaman ini dengan hati-hati. Tindakan reset bersifat permanen dan menghapus data operasional turnamen sesuai modul yang dipilih.</p>
        </div>

        <?php if(isset($_SESSION['notif_pesan'])): ?>
            <div class="p-4 rounded-xl text-xs sm:text-sm font-medium border <?= $_SESSION['notif_tipe'] == 'sukses' ? 'bg-green-900/30 border-green-800 text-green-400' : 'bg-red-900/30 border-red-800 text-red-400' ?>">
                <?= htmlspecialchars($_SESSION['notif_pesan']); ?>
            </div>
            <?php unset($_SESSION['notif_pesan'], $_SESSION['notif_tipe']); ?>
        <?php endif; ?>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">

            <div class="bg-cardbg border border-bordergray rounded-2xl p-5 sm:p-6 shadow-xl flex flex-col justify-between space-y-4">
                <div>
                    <h2 class="text-xs sm:text-sm font-black text-white uppercase tracking-wider mb-2">1. Reset Data Timbang Badan</h2>
                    <p class="text-xs text-gray-400 leading-relaxed">Mengembalikan status timbang seluruh atlet Randori menjadi "Belum" dan mereset catatan berat badan ke angka 0.</p>
                </div>
                <form action="reset_pertandingan.php" method="POST" onsubmit="return confirm('Yakin ingin mereset seluruh data timbang badan atlet?')">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token']; ?>">
                    <input type="hidden" name="jenis_reset" value="timbang">
                    <button type="submit" class="w-full bg-amber-950/60 border border-amber-900 hover:bg-amber-900 text-amber-300 text-xs font-bold py-3 px-4 rounded-xl transition uppercase cursor-pointer">
                        Reset Timbang Badan
                    </button>
                </form>
            </div>

            <div class="bg-cardbg border border-bordergray rounded-2xl p-5 sm:p-6 shadow-xl flex flex-col justify-between space-y-4">
                <div>
                    <h2 class="text-xs sm:text-sm font-black text-white uppercase tracking-wider mb-2">2. Reset Bagan Drawing</h2>
                    <p class="text-xs text-gray-400 leading-relaxed">Mengembalikan turnamen ke kondisi sebelum diundi: menghapus bagan drawing, rundown/jadwal hasil drawing, nilai/hasil turunannya, medali, dan status pelaporan lama. Data master atlet/kontingen tetap dipertahankan.</p>
                </div>
                <form action="reset_pertandingan.php" method="POST" onsubmit="return confirm('PERINGATAN: Seluruh bagan undian yang sudah dibuat akan terhapus bersih. Lanjutkan?')">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token']; ?>">
                    <input type="hidden" name="jenis_reset" value="drawing">
                    <button type="submit" class="w-full bg-amber-950/60 border border-amber-900 hover:bg-amber-900 text-amber-300 text-xs font-bold py-3 px-4 rounded-xl transition uppercase cursor-pointer">
                        Reset Bagan Drawing
                    </button>
                </form>
            </div>

            <div class="bg-cardbg border border-bordergray rounded-2xl p-5 sm:p-6 shadow-xl flex flex-col justify-between space-y-4">
                <div>
                    <h2 class="text-xs sm:text-sm font-black text-white uppercase tracking-wider mb-2">3. Reset Manajemen Jadwal</h2>
                    <p class="text-xs text-gray-400 leading-relaxed">Menghapus seluruh alokasi waktu dan antrean partai pertandingan yang telah dijadwalkan di arena.</p>
                </div>
                <form action="reset_pertandingan.php" method="POST" onsubmit="return confirm('Yakin ingin menghapus seluruh jadwal pertandingan?')">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token']; ?>">
                    <input type="hidden" name="jenis_reset" value="jadwal">
                    <button type="submit" class="w-full bg-amber-950/60 border border-amber-900 hover:bg-amber-900 text-amber-300 text-xs font-bold py-3 px-4 rounded-xl transition uppercase cursor-pointer">
                        Reset Jadwal Pertandingan
                    </button>
                </form>
            </div>

            <div class="bg-cardbg border border-bordergray rounded-2xl p-5 sm:p-6 shadow-xl flex flex-col justify-between space-y-4">
                <div>
                    <h2 class="text-xs sm:text-sm font-black text-white uppercase tracking-wider mb-2">4. Reset Nilai & Klasemen Medali</h2>
                    <p class="text-xs text-gray-400 leading-relaxed">Menghapus seluruh nilai/hasil pertandingan dan perolehan medali. Drawing, urutan partai, Court, hari, dan jadwal pertandingan tetap dipertahankan.</p>
                </div>
                <form action="reset_pertandingan.php" method="POST" onsubmit="return confirm('PERINGATAN: Seluruh nilai/hasil pertandingan dan medali akan dihapus. Drawing dan jadwal tetap dipertahankan. Lanjutkan?')">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token']; ?>">
                    <input type="hidden" name="jenis_reset" value="nilai">
                    <button type="submit" class="w-full bg-red-950/60 border border-red-900 hover:bg-red-900 text-red-300 text-xs font-bold py-3 px-4 rounded-xl transition uppercase cursor-pointer">
                        Reset Nilai & Medali
                    </button>
                </form>
            </div>

        </div>

        <div class="bg-red-950/20 border-2 border-red-900/60 rounded-2xl p-5 sm:p-6 shadow-xl space-y-4 mt-8">
            <h2 class="text-xs sm:text-sm font-black text-red-400 uppercase tracking-wider">⚠️ Tindakan Berbahaya: Reset Total Turnamen</h2>
            <p class="text-xs text-gray-400 leading-relaxed">Tombol ini akan mengeksekusi pembersihan seluruh modul di atas secara simultan. FULL ARCHIVE V1 mewajibkan arsip lengkap terverifikasi sebelum Factory Reset dapat dijalankan.</p>

            <?php if ($archive_is_fresh): ?>
            <div class="rounded-xl border border-emerald-700/60 bg-emerald-950/30 p-4 text-xs text-emerald-300 leading-relaxed">
                <div class="font-black">✓ FULL ARCHIVE TERVERIFIKASI</div>
                <div class="mt-1 break-all"><?= htmlspecialchars($archive_filename) ?></div>
                <?php if ($archive_sha256 !== ''): ?><div class="mt-1 text-[10px] text-emerald-400/80 font-mono break-all">SHA-256: <?= htmlspecialchars($archive_sha256) ?></div><?php endif; ?>
                <div class="mt-1 text-[10px]">Dibuat <?= date('d-m-Y H:i:s', $archive_verified_at) ?> · berlaku sebagai syarat reset selama 12 jam.</div>
            </div>
            <?php else: ?>
            <div class="rounded-xl border border-amber-700/60 bg-amber-950/30 p-4 text-xs text-amber-300 leading-relaxed">
                <div class="font-black">⚠ FULL ARCHIVE BELUM TERVERIFIKASI</div>
                <div class="mt-1">Buka menu Backup / Download Seluruh Data dan unduh <b>Full Archive ZIP</b> terlebih dahulu. Factory Reset akan ditolak server sampai langkah ini selesai.</div>
            </div>
            <?php endif; ?>

            <form action="reset_pertandingan.php" method="POST" onsubmit="return confirm('PERINGATAN: Setelah dikirim, server akan menghapus data turnamen. Pastikan file Full Archive ZIP sudah tersimpan aman. Lanjutkan?')" class="space-y-3">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token']; ?>">
                <input type="hidden" name="jenis_reset" value="semua">
                <div>
                    <label class="block text-[10px] font-black uppercase tracking-wider text-gray-400 mb-1.5">Konfirmasi Factory Reset</label>
                    <input type="text" name="confirm_phrase" autocomplete="off" placeholder="Ketik: RESET TOTAL" <?= $archive_is_fresh ? 'required' : 'disabled' ?> class="w-full sm:max-w-sm bg-inputbg border border-red-900 rounded-xl px-4 py-3 text-sm font-black text-white tracking-wider outline-none focus:border-red-500 disabled:opacity-40">
                </div>
                <button type="submit" <?= $archive_is_fresh ? '' : 'disabled' ?> class="w-full sm:w-auto bg-kempo_red hover:bg-kempo_red_hover disabled:bg-gray-800 disabled:text-gray-500 disabled:cursor-not-allowed text-white text-xs font-extrabold py-3.5 px-6 rounded-xl transition uppercase tracking-wider shadow-lg shadow-red-900/40 cursor-pointer">
                    🔥 EKSEKUSI RESET TOTAL KESELURUHAN SISTEM
                </button>
            </form>
        </div>

    </main>

    <script>
        const menuBtn = document.getElementById('mobile-menu-btn');
        const sidebarContainer = document.getElementById('sidebar-container');
        const backdrop = document.getElementById('sidebar-backdrop');
        function toggleSidebar() {
            sidebarContainer.classList.toggle('-translate-x-full');
            backdrop.classList.toggle('hidden');
        }
        if(menuBtn) menuBtn.addEventListener('click', toggleSidebar);
        if(backdrop) backdrop.addEventListener('click', toggleSidebar);
    </script>

</body>
</html>