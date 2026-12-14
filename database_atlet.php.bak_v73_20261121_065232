<?php
// database_atlet.php
session_start();
require_once 'config.php';
if (is_file(__DIR__ . '/eligibility_engine.php')) {
    require_once __DIR__ . '/eligibility_engine.php';
}


// Validasi Keamanan: Pastikan kontingen sudah login melalui PIN
if (!isset($_SESSION['kontingen_logged_in']) || $_SESSION['kontingen_logged_in'] !== true) {
    header("Location: index.php");
    exit;
}

$kontingen_id   = (int)$_SESSION['kontingen_id'];
$nama_kontingen = (string)$_SESSION['nama_kontingen'];

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$eligibility_enabled = function_exists('mkEligibilityEngineAktif')
    ? mkEligibilityEngineAktif($pdo)
    : false;
$eligibility_date = function_exists('mkEligibilityTanggalAcuan')
    ? mkEligibilityTanggalAcuan($pdo, null)
    : null;


// Ambil data atlet dan logo kontingen terbaru dari database
try {
    $stmt_k = $pdo->prepare("SELECT logo_kontingen FROM kontingen WHERE id = :id");
    $stmt_k->execute([':id' => $kontingen_id]);
    $data_kontingen = $stmt_k->fetch(PDO::FETCH_ASSOC);
    $logo_kontingen = $data_kontingen['logo_kontingen'] ?? '';

    // Ambil daftar atlet + profil pendidikan.
    // Jika tabel EDU belum ada, fallback ke query lama agar halaman tetap hidup.
    try {
        $stmt = $pdo->prepare("
            SELECT
                a.*,
                ep.jenjang_pendidikan,
                ep.kelas_sekolah,
                ep.nama_sekolah,
                ep.nisn,
                ep.status_verifikasi AS status_edu
            FROM atlet a
            LEFT JOIN atlet_education_profile ep
                ON ep.atlet_id = a.id
            WHERE a.kontingen_id = :id
            ORDER BY a.id ASC
        ");
        $stmt->execute([':id' => $kontingen_id]);
        $atlet_list = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        $stmt = $pdo->prepare("SELECT * FROM atlet WHERE kontingen_id = :id ORDER BY id ASC");
        $stmt->execute([':id' => $kontingen_id]);
        $atlet_list = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    $total_atlet = count($atlet_list);
} catch (PDOException $e) {
    $atlet_list = [];
    $total_atlet = 0;
    $logo_kontingen = '';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Database Kenshi / Atlet - <?= htmlspecialchars($nama_kontingen); ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: { sans: ['Inter', 'sans-serif'] },
                    colors: {
                        pagebg: '#121212',
                        cardbg: '#1a1a1a',
                        inputbg: '#0a0a0a',
                        bordergray: '#2a2a2a',
                        kempo_red: '#dc2626',
                        kempo_red_hover: '#b91c1c'
                    }
                }
            }
        }
    </script>
</head>
<body class="bg-pagebg font-sans text-gray-300 min-h-screen p-6 sm:p-10 relative">
    
    <!-- Toast Notification Container -->
    <div id="toast-container" class="fixed bottom-6 right-6 z-50 flex flex-col gap-2 pointer-events-none"></div>

    <div class="max-w-7xl mx-auto space-y-8">
        
        <!-- Navigasi Kembali ke Dashboard -->
        <div class="flex justify-between items-center">
            <a href="dashboard_kontingen.php" class="bg-cardbg border border-bordergray hover:bg-bordergray text-gray-300 text-xs font-semibold py-2 px-4 rounded-xl transition-colors flex items-center gap-2">
                &larr; Kembali ke Menu Utama
            </a>
            <a href="logout_kontingen.php" class="text-xs text-red-500 hover:underline font-semibold">
                Keluar Sistem
            </a>
        </div>
        
        <!-- 1. KOTAK HEADER KONTINGEN -->
        <div class="bg-cardbg border-2 border-red-600 rounded-2xl p-6 shadow-[0_0_25px_rgba(220,38,38,0.2)] flex items-center justify-between">
            <div class="flex items-center gap-4">
                <div class="w-16 h-16 bg-inputbg border border-bordergray rounded-xl overflow-hidden flex items-center justify-center shrink-0">
                    <?php if (!empty($logo_kontingen) && file_exists($logo_kontingen)): ?>
                        <img src="<?= htmlspecialchars($logo_kontingen); ?>" alt="Logo Dojo" class="w-full h-full object-cover">
                    <?php else: ?>
                        <span class="text-[9px] text-gray-500 uppercase font-bold text-center px-1">No Logo</span>
                    <?php endif; ?>
                </div>
                <div>
                    <div class="flex items-center gap-2 text-red-500 text-xs font-bold tracking-widest uppercase mb-1">
                        <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24"><path d="M12 2C8.13 2 5 5.13 5 9c0 5.25 7 13 7 13s7-7.75 7-13c0-3.87-3.13-7-7-7zm0 9.5c-1.38 0-2.5-1.12-2.5-2.5s1.12-2.5 2.5-2.5 2.5 1.12 2.5 2.5-1.12 2.5-2.5 2.5z"/></svg>
                        KONTINGEN / DOJO
                    </div>
                    <h1 class="text-2xl sm:text-3xl font-black text-white tracking-wider uppercase"><?= htmlspecialchars($nama_kontingen); ?></h1>
                </div>
            </div>
        </div>
        
        <!-- Notifikasi Pesan Sukses / Gagal Umum -->
        <?php if(isset($_SESSION['notif_pesan'])): ?>
            <div class="p-4 rounded-xl text-sm font-medium border <?= $_SESSION['notif_tipe'] == 'sukses' ? 'bg-green-900/30 border-green-800 text-green-400' : 'bg-red-900/30 border-red-800 text-red-400' ?>">
                <?= htmlspecialchars($_SESSION['notif_pesan']); ?>
            </div>
            <?php unset($_SESSION['notif_pesan'], $_SESSION['notif_tipe']); ?>
        <?php endif; ?>

        <!-- Informasi Panduan Input Kenshi Satuan -->
        <div class="bg-blue-950/30 border border-blue-900/50 p-4 rounded-xl text-xs text-blue-300 flex items-start gap-3">
            <svg class="w-5 h-5 text-blue-400 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            <div>
                <strong class="font-bold text-white uppercase">Catatan Penting Pendaftaran Atlet:</strong> 
                Setiap Kenshi wajib diinput secara individu (nama tunggal per baris). Untuk kategori Embu Berpasangan atau Beregu, pendaftaran pasangan dilakukan pada modul pemilihan kelas tanding, bukan dengan menggabungkan nama dalam satu kolom atlet.
            </div>
        </div>
        
        <?php if ($eligibility_enabled): ?>
        <div class="bg-emerald-950/20 border border-emerald-900/60 p-4 rounded-xl text-xs text-emerald-200 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div><b>Eligibility V73 AKTIF</b> · Mode <?= htmlspecialchars((string)(mkEligibilityConfig($pdo)['mode_klasifikasi'] ?? '-')); ?>. Kesiapan data di bawah menunjukkan apakah biodata dasar usia/EDU sudah cukup untuk dinilai.</div>
            <div class="text-[10px] text-slate-400">Acuan usia: <b class="text-white"><?= htmlspecialchars((string)($eligibility_date ?: 'BELUM DIATUR')); ?></b></div>
        </div>
        <?php endif; ?>

        <!-- 2. PANEL KTP DIGITAL ATLET & TOMBOL AKSI -->
        <div class="flex flex-col xl:flex-row justify-between items-start xl:items-center gap-4 bg-cardbg border border-bordergray rounded-2xl p-6">
            <div>
                <h2 class="text-xl font-bold text-white flex items-center gap-2 uppercase tracking-wide">
                    <svg class="w-6 h-6 text-red-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                    DATABASE KENSHI / ATLET KONTINGEN
                </h2>
                <p class="text-xs text-gray-400 uppercase tracking-wider mt-1">TOTAL TERDAFTAR: <?= $total_atlet; ?> KENSHI</p>
            </div>
            
            <!-- Tombol Aksi Kanan -->
            <!-- <div class="flex flex-wrap items-center gap-3 w-full xl:w-auto">
                <div class="relative inline-block">
                    <input type="file" id="inputLogoKontingen" accept=".jpg, .jpeg, .png, .webp" class="hidden" onchange="uploadLogoAjax(this)">
                    <label for="inputLogoKontingen" class="cursor-pointer bg-inputbg border border-bordergray hover:bg-bordergray text-gray-200 text-xs font-bold py-2.5 px-4 rounded-xl transition-colors flex items-center gap-2 shadow-sm">
                        <svg class="w-4 h-4 text-blue-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                        UPLOAD LOGO
                    </label>
                </div>

                <a href="download_template.php" class="bg-inputbg border border-bordergray hover:bg-bordergray text-gray-200 text-xs font-bold py-2.5 px-4 rounded-xl transition-colors flex items-center gap-2 shadow-sm">
                    <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                    TEMPLATE
                </a>
                
                <form action="import_excel_atlet.php" method="POST" enctype="multipart/form-data" class="flex items-center m-0">
                    <label class="cursor-pointer bg-inputbg border border-bordergray hover:bg-bordergray text-gray-200 text-xs font-bold py-2.5 px-4 rounded-xl transition-colors flex items-center gap-2 shadow-sm">
                        <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/></svg>
                        UPLOAD EXCEL
                        <input type="file" name="file_excel" accept=".xlsx, .xls, .csv" class="hidden" onchange="this.form.submit()">
                    </label>
                </form>
                
                <a href="tambah_atlet.php" class="bg-kempo_red hover:bg-kempo_red_hover text-white text-xs font-bold py-2.5 px-5 rounded-xl transition-colors shadow-lg shadow-red-900/30 flex items-center gap-2">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                    TAMBAH ATLET
                </a> --!>
            </div>
        </div>
        
        <!-- 3. TABEL DATA KENSHI -->
        <div class="bg-cardbg border border-bordergray rounded-2xl overflow-hidden shadow-2xl">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="border-b border-bordergray bg-inputbg/60 text-gray-400 text-xs font-bold uppercase tracking-widest">
                            <th class="py-4 px-6 w-20">No</th>
                            <th class="py-4 px-6 w-36">Asal Dojo</th>
                            <th class="py-4 px-6">Nama Lengkap Kenshi</th>
                            <th class="py-4 px-6 w-24 text-center">L/P</th>
                            <th class="py-4 px-6 w-44">Usia</th>
                            <th class="py-4 px-6 min-w-[220px]">Pendidikan</th>
                            <th class="py-4 px-6 min-w-[180px] text-center">Kesiapan Eligibility</th>
                            <th class="py-4 px-6 w-40 text-center">Status Berkas</th>
                            <th class="py-4 px-6 w-44 text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-bordergray text-sm">
                        <?php if ($total_atlet > 0): ?>
                            <?php $no = 1; foreach ($atlet_list as $row): 
                                $status_berkas = isset($row['status_berkas']) ? intval($row['status_berkas']) : 0;
                                $eligReady = function_exists('mkEligibilityDataReadiness')
                                    ? mkEligibilityDataReadiness($pdo, $row)
                                    : ['status'=>'OFF','messages'=>['Engine belum tersedia.']];
                                $eligReadyStatus = (string)($eligReady['status'] ?? 'OFF');
                                $eligReadyMsg = implode(' ', (array)($eligReady['messages'] ?? []));
                            ?>
                            <tr class="hover:bg-inputbg/40 transition-colors">
                                <td class="py-4 px-6 text-gray-400 font-semibold"><?= $no++; ?></td>
                                <td class="py-4 px-6">
                                    <span class="inline-block bg-red-950/70 border border-red-900 text-red-400 text-[11px] font-extrabold px-3 py-1 rounded-md tracking-wider">
                                        <?= htmlspecialchars($row['asal_dojo'] ?? 'INDUK'); ?>
                                    </span>
                                </td>
                                <td class="py-4 px-6 font-extrabold text-white tracking-wide uppercase">
                                    <?= htmlspecialchars($row['nama_lengkap']); ?>
                                </td>
                                <td class="py-4 px-6 text-center font-bold text-gray-300">
                                    <?= ($row['jenis_kelamin'] == 'Putra' || $row['jenis_kelamin'] == 'L') ? 'L' : 'P'; ?>
                                </td>
                                <td class="py-4 px-6">
                                    <?php
                                    $usiaAcuan = null;
                                    if (
                                        function_exists('mkHitungUsiaPadaTanggal')
                                        && !empty($row['tanggal_lahir'])
                                        && !empty($eligibility_date)
                                    ) {
                                        $usiaAcuan = mkHitungUsiaPadaTanggal(
                                            (string)$row['tanggal_lahir'],
                                            (string)$eligibility_date
                                        );
                                    }
                                    ?>
                                    <div class="font-bold text-white">
                                        <?= !empty($row['tanggal_lahir'])
                                            ? htmlspecialchars(date('d-m-Y', strtotime((string)$row['tanggal_lahir'])))
                                            : '<span class="text-amber-400">Belum diisi</span>'; ?>
                                    </div>
                                    <?php if ($usiaAcuan !== null): ?>
                                        <div class="text-[10px] text-cyan-400 mt-1">
                                            <?= (int)$usiaAcuan; ?> tahun pada tanggal acuan
                                        </div>
                                    <?php endif; ?>
                                </td>

                                <td class="py-4 px-6">
                                    <?php if (!empty($row['kelas_sekolah']) || !empty($row['jenjang_pendidikan'])): ?>
                                        <div class="font-bold text-white">
                                            <?= htmlspecialchars((string)($row['jenjang_pendidikan'] ?? '-')); ?>
                                            <?= !empty($row['kelas_sekolah']) ? ' · Kelas ' . (int)$row['kelas_sekolah'] : ''; ?>
                                        </div>
                                        <div class="text-[10px] text-slate-500 mt-1">
                                            <?= htmlspecialchars((string)($row['nama_sekolah'] ?? 'Nama sekolah belum diisi')); ?>
                                        </div>
                                    <?php else: ?>
                                        <span class="text-amber-400 text-xs font-bold">Belum diisi</span>
                                    <?php endif; ?>
                                </td>
                                <td class="py-4 px-6 text-center">
                                    <?php if ($eligReadyStatus === 'READY'): ?>
                                        <span class="inline-block bg-emerald-950/40 border border-emerald-900 text-emerald-400 text-[10px] font-black px-3 py-1.5 rounded-full" title="<?= htmlspecialchars($eligReadyMsg, ENT_QUOTES, 'UTF-8'); ?>">✓ DATA LENGKAP</span>
                                    <?php elseif ($eligReadyStatus === 'INCOMPLETE'): ?>
                                        <span class="inline-block bg-amber-950/40 border border-amber-900 text-amber-400 text-[10px] font-black px-3 py-1.5 rounded-full" title="<?= htmlspecialchars($eligReadyMsg, ENT_QUOTES, 'UTF-8'); ?>">⚠ PERLU DILENGKAPI</span>
                                        <div class="text-[9px] text-slate-500 mt-1 max-w-[220px] whitespace-normal mx-auto"><?= htmlspecialchars($eligReadyMsg, ENT_QUOTES, 'UTF-8'); ?></div>
                                    <?php else: ?>
                                        <span class="inline-block bg-slate-900 border border-slate-700 text-slate-500 text-[10px] font-black px-3 py-1.5 rounded-full">ENGINE OFF</span>
                                    <?php endif; ?>
                                </td>
                                <td class="py-4 px-6 text-center">
                                    <span class="inline-block <?= $status_berkas >= 5 ? 'bg-emerald-950/40 border-emerald-900 text-emerald-400' : 'bg-amber-950/40 border-amber-900/60 text-amber-500'; ?> border text-xs font-bold px-3 py-1.5 rounded-full tracking-wide">
                                        <?= $status_berkas; ?>/5 Wajib OK
                                    </span>
                                </td>
                                <td class="py-4 px-6 text-center">
                                    <div class="flex items-center justify-center gap-2">
                                        <!-- Tombol Edit Biodata Atlet -->
                                        <a href="edit_biodata_atlet.php?id=<?= $row['id']; ?>" class="p-2.5 bg-amber-950/40 border border-amber-900 text-amber-400 hover:bg-amber-900/60 rounded-xl transition-colors" title="Edit Biodata Atlet">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                        </a>

                                        <!-- Profil Pendidikan untuk Eligibility -->
                                        <button
                                            type="button"
                                            class="btnEdu p-2.5 bg-cyan-950/40 border border-cyan-900 text-cyan-400 hover:bg-cyan-900/60 rounded-xl transition-colors"
                                            title="Profil Pendidikan / Eligibility"
                                            data-id="<?= (int)$row['id']; ?>"
                                            data-nama="<?= htmlspecialchars((string)$row['nama_lengkap'], ENT_QUOTES, 'UTF-8'); ?>"
                                            data-jenjang="<?= htmlspecialchars((string)($row['jenjang_pendidikan'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>"
                                            data-kelas="<?= htmlspecialchars((string)($row['kelas_sekolah'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>"
                                            data-sekolah="<?= htmlspecialchars((string)($row['nama_sekolah'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>"
                                            data-nisn="<?= htmlspecialchars((string)($row['nisn'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>"
                                        >
                                            EDU
                                        </button>

                                        <!-- Tombol Kelola Dokumen / KTP Digital -->
                                        <a href="edit_atlet.php?id=<?= $row['id']; ?>" class="p-2.5 bg-blue-950/40 border border-blue-900 text-blue-400 hover:bg-blue-900/60 rounded-xl transition-colors" title="Kelola KTP / Dokumen">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/></svg>
                                        </a>

                                        <!-- Tombol Hapus Atlet -->
                                        <a href="hapus_atlet.php?id=<?= $row['id']; ?>" onclick="return confirm('Apakah Anda yakin ingin menghapus data atlet ini?');" class="p-2.5 bg-red-950/40 border border-red-900 text-red-400 hover:bg-red-900/60 rounded-xl transition-colors" title="Hapus Atlet">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <? else: ?>
                            <tr>
                                <td colspan="9" class="py-12 text-center text-gray-500 font-medium">
                                    Belum ada data atlet yang diinput. Silakan klik tombol <span class="text-white">"TAMBAH ATLET"</span> atau <span class="text-white">"UPLOAD EXCEL"</span> di atas.
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        
    </div>

    <!-- MODAL PROFIL PENDIDIKAN -->
    <div id="modalEdu" class="fixed inset-0 bg-black/70 backdrop-blur-sm z-50 hidden items-center justify-center p-4">
        <div class="bg-cardbg border border-bordergray rounded-2xl w-full max-w-lg shadow-2xl">
            <div class="flex items-center justify-between p-5 border-b border-bordergray">
                <div>
                    <div class="text-[10px] font-black uppercase tracking-widest text-cyan-400">Eligibility</div>
                    <h3 class="text-lg font-black text-white">Profil Pendidikan Kenshi</h3>
                    <p id="eduNama" class="text-xs text-slate-400 mt-1"></p>
                </div>
                <button type="button" id="closeEdu" class="text-2xl text-slate-500 hover:text-white">&times;</button>
            </div>

            <form action="proses_education_profile_kontingen.php" method="POST" class="p-5 space-y-4">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="atlet_id" id="eduAtletId">

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-[10px] uppercase font-black text-slate-500 mb-1">Jenjang</label>
                        <select name="jenjang_pendidikan" id="eduJenjang" class="w-full bg-inputbg border border-bordergray rounded-xl px-3 py-2.5 text-sm text-white">
                            <option value="">-- Pilih --</option>
                            <option value="SD">SD / Sederajat</option>
                            <option value="SMP">SMP / Sederajat</option>
                            <option value="SMA">SMA / Sederajat</option>
                            <option value="PERGURUAN_TINGGI">Perguruan Tinggi</option>
                            <option value="LAINNYA">Lainnya</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-[10px] uppercase font-black text-slate-500 mb-1">Kelas Sekolah</label>
                        <input type="number" min="1" max="12" name="kelas_sekolah" id="eduKelas" class="w-full bg-inputbg border border-bordergray rounded-xl px-3 py-2.5 text-sm text-white" placeholder="1 - 12">
                    </div>
                </div>

                <div>
                    <label class="block text-[10px] uppercase font-black text-slate-500 mb-1">Nama Sekolah</label>
                    <input type="text" maxlength="150" name="nama_sekolah" id="eduSekolah" class="w-full bg-inputbg border border-bordergray rounded-xl px-3 py-2.5 text-sm text-white">
                </div>

                <div>
                    <label class="block text-[10px] uppercase font-black text-slate-500 mb-1">NISN</label>
                    <input type="text" maxlength="30" name="nisn" id="eduNisn" class="w-full bg-inputbg border border-bordergray rounded-xl px-3 py-2.5 text-sm text-white">
                </div>

                <div class="bg-amber-950/20 border border-amber-900/50 rounded-xl p-3 text-[11px] text-amber-300">
                    Setelah data diubah, status verifikasi pendidikan kembali menjadi <b>BELUM DIVERIFIKASI</b> untuk diperiksa panitia.
                </div>

                <div class="flex justify-end gap-3 pt-2">
                    <button type="button" id="cancelEdu" class="border border-bordergray bg-inputbg text-slate-300 px-4 py-2.5 rounded-xl text-xs font-bold">Batal</button>
                    <button type="submit" class="bg-cyan-700 hover:bg-cyan-600 text-white px-5 py-2.5 rounded-xl text-xs font-black">Simpan Profil EDU</button>
                </div>
            </form>
        </div>
    </div>

    <!-- SCRIPT JAVASCRIPT -->
    <script>
        function showToast(message, type = 'success') {
            const container = document.getElementById('toast-container');
            const toast = document.createElement('div');
            toast.className = `pointer-events-auto flex items-center gap-3 px-5 py-3 rounded-xl shadow-2xl text-xs font-black uppercase tracking-wider text-white transition-all transform translate-y-2 opacity-0 ${type === 'success' ? 'bg-emerald-600 border border-emerald-500' : 'bg-red-600 border border-red-500'}`;
            toast.innerHTML = `<span>${type === 'success' ? '🚀' : '⚠️'}</span> <span>${message}</span>`;
            container.appendChild(toast);
            setTimeout(() => toast.classList.remove('translate-y-2', 'opacity-0'), 10);
            setTimeout(() => { toast.classList.add('translate-y-2', 'opacity-0'); setTimeout(() => toast.remove(), 300); }, 3000);
        }

        function uploadLogoAjax(inputElement) {
            if (!inputElement.files || inputElement.files.length === 0) return;

            const formData = new FormData();
            formData.append('kontingen_id', '<?= $kontingen_id; ?>');
            formData.append('logo', inputElement.files[0]);

            showToast('Mengunggah logo...', 'success');

            fetch('proses_upload_logo.php', {
                method: 'POST',
                body: formData
            })
            .then(res => res.json())
            .then(data => {
                if (data.status === 'success') {
                    showToast('Berhasil Upload', 'success');
                    setTimeout(() => location.reload(), 1500);
                } else {
                    showToast(data.message, 'error');
                }
            })
            .catch(err => {
                console.error(err);
                showToast('Gagal terhubung ke server.', 'error');
            });
        }

        const modalEdu = document.getElementById('modalEdu');
        const closeEduBtn = document.getElementById('closeEdu');
        const cancelEduBtn = document.getElementById('cancelEdu');

        function closeEduModal() {
            if (!modalEdu) return;
            modalEdu.classList.add('hidden');
            modalEdu.classList.remove('flex');
        }

        document.querySelectorAll('.btnEdu').forEach(btn => {
            btn.addEventListener('click', function() {
                document.getElementById('eduAtletId').value = this.dataset.id || '';
                document.getElementById('eduNama').textContent = this.dataset.nama || '';
                document.getElementById('eduJenjang').value = this.dataset.jenjang || '';
                document.getElementById('eduKelas').value = this.dataset.kelas || '';
                document.getElementById('eduSekolah').value = this.dataset.sekolah || '';
                document.getElementById('eduNisn').value = this.dataset.nisn || '';

                modalEdu.classList.remove('hidden');
                modalEdu.classList.add('flex');
            });
        });

        if (closeEduBtn) closeEduBtn.addEventListener('click', closeEduModal);
        if (cancelEduBtn) cancelEduBtn.addEventListener('click', closeEduModal);

        if (modalEdu) {
            modalEdu.addEventListener('click', function(e) {
                if (e.target === modalEdu) closeEduModal();
            });
        }

    </script>
<!-- MASSKENSHI V73 ELIGIBILITY DATA READINESS -->
</body>
</html>