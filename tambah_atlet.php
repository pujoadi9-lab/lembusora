<?php
// tambah_atlet.php
session_start();
require_once 'config.php';

if (!isset($_SESSION['kontingen_logged_in']) || $_SESSION['kontingen_logged_in'] !== true) {
    header("Location: index.php");
    exit;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$nama_kontingen = $_SESSION['nama_kontingen'];

// Daftar pilihan tingkatan resmi Shorinji Kempo
$pilihan_tingkatan = [
    "Minarai",
    "Kyu 8",
    "Kyu 7",
    "Kyu 6",
    "Kyu 5",
    "Kyu 4",
    "Kyu 3",
    "Kyu 2",
    "Kyu 1",
    "1 Dan",
    "2 Dan",
    "3 Dan"
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registrasi Atlet Baru - <?= htmlspecialchars($nama_kontingen); ?></title>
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
<body class="bg-pagebg font-sans text-gray-300 min-h-screen p-4 sm:p-8 flex items-center justify-center">

    <div class="max-w-4xl w-full bg-cardbg border border-bordergray rounded-2xl shadow-2xl overflow-hidden relative">
        
        <!-- HEADER MODAL / HALAMAN -->
        <div class="bg-kempo_red py-4 px-6 flex justify-between items-center text-white">
            <div class="flex items-center gap-3">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z"/></svg>
                <h1 class="text-lg font-black tracking-wider uppercase">REGISTRASI ATLET BARU</h1>
            </div>
            <a href="database_atlet.php" class="text-white hover:text-gray-200 transition-colors text-xl font-bold px-2" title="Tutup">
                &times;
            </a>
        </div>

        <!-- INFO PERINGATAN -->
        <div class="bg-blue-950/30 border-b border-blue-900/50 px-6 py-3 flex items-center gap-3 text-blue-400 text-xs font-medium">
            <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            <span><strong>WAJIB:</strong> Ketik Nama Lengkap sebelum upload. Format JPG/PNG, Maks 200KB per berkas.</span>
        </div>

        <!-- FORM UTAMA -->
        <form action="proses_tambah_atlet.php" method="POST" enctype="multipart/form-data" class="p-6 sm:p-8 space-y-8">
            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token']; ?>">

            <div class="grid grid-cols-1 md:grid-cols-2 gap-8">
                
                <!-- KOLOM KIRI: 1. BIODATA DASAR -->
                <div class="space-y-6">
                    <h2 class="text-xs font-bold text-gray-400 uppercase tracking-widest border-b border-bordergray pb-2">
                        1. Biodata Dasar
                    </h2>

                    <div>
                        <label class="block text-xs font-bold text-gray-400 uppercase tracking-wider mb-2">Nama Lengkap Sesuai KTP</label>
                        <input type="text" name="nama_lengkap" required placeholder="KETIK NAMA LENGKAP..." class="w-full bg-inputbg border border-bordergray rounded-xl px-4 py-3.5 text-sm text-white placeholder-gray-600 focus:outline-none focus:border-red-500 uppercase tracking-wide font-semibold">
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-gray-400 uppercase tracking-wider mb-2">Gender</label>
                        <select name="jenis_kelamin" required class="w-full bg-inputbg border border-bordergray rounded-xl px-4 py-3.5 text-sm text-white focus:outline-none focus:border-red-500">
                            <option value="">--Pilih--</option>
                            <option value="Putra">Putra (L)</option>
                            <option value="Putri">Putri (P)</option>
                        </select>
                    </div>

                    <!-- ELEMEN TINGKATAN DIUBAH MENJADI DROPDOWN -->
                    <div>
                        <label class="block text-xs font-bold text-gray-400 uppercase tracking-wider mb-2">Tingkatan</label>
                        <select name="tingkatan_sabuk" required class="w-full bg-inputbg border border-bordergray rounded-xl px-4 py-3.5 text-sm text-white focus:outline-none focus:border-red-500">
                            <option value="">-- Pilih Tingkatan Sabuk --</option>
                            <?php foreach ($pilihan_tingkatan as $tingkat): ?>
                                <option value="<?= htmlspecialchars($tingkat); ?>"><?= htmlspecialchars($tingkat); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <!-- KOLOM KANAN: 2. LOKET UPLOAD BERKAS (JPG/PNG) -->
                <div class="space-y-6">
                    <h2 class="text-xs font-bold text-gray-400 uppercase tracking-widest border-b border-bordergray pb-2">
                        2. Loket Upload Berkas (JPG/PNG)
                    </h2>

                    <div class="space-y-4">
                        <!-- File 1: Surat Pembebasan -->
                        <div class="bg-inputbg border border-bordergray rounded-xl p-3 flex items-center justify-between">
                            <span class="text-xs font-medium text-gray-300">Surat Pembebasan</span>
                            <label class="cursor-pointer bg-cardbg hover:bg-bordergray border border-bordergray text-gray-300 text-[11px] font-bold py-1.5 px-4 rounded-lg transition-colors">
                                BROWSE...
                                <input type="file" name="file_surat_pembebasan" accept=".jpg, .jpeg, .png" class="hidden">
                            </label>
                        </div>

                        <!-- File 2: Surat Keterangan Sehat -->
                        <div class="bg-inputbg border border-bordergray rounded-xl p-3 flex items-center justify-between">
                            <span class="text-xs font-medium text-gray-300">Surat Keterangan Sehat</span>
                            <label class="cursor-pointer bg-cardbg hover:bg-bordergray border border-bordergray text-gray-300 text-[11px] font-bold py-1.5 px-4 rounded-lg transition-colors">
                                BROWSE...
                                <input type="file" name="file_surat_sehat" accept=".jpg, .jpeg, .png" class="hidden">
                            </label>
                        </div>

                        <!-- File 3: Scan BPJS Ketenagakerjaan -->
                        <div class="bg-inputbg border border-bordergray rounded-xl p-3 flex items-center justify-between">
                            <span class="text-xs font-medium text-gray-300">Scan BPJS Ketenagakerjaan</span>
                            <label class="cursor-pointer bg-cardbg hover:bg-bordergray border border-bordergray text-gray-300 text-[11px] font-bold py-1.5 px-4 rounded-lg transition-colors">
                                BROWSE...
                                <input type="file" name="file_bpjs" accept=".jpg, .jpeg, .png" class="hidden">
                            </label>
                        </div>

                        <!-- File 4: Screenshot SIMPERKEMI -->
                        <div class="bg-inputbg border border-bordergray rounded-xl p-3 flex items-center justify-between">
                            <span class="text-xs font-medium text-gray-300">Screenshot SIMPERKEMI</span>
                            <label class="cursor-pointer bg-cardbg hover:bg-bordergray border border-bordergray text-gray-300 text-[11px] font-bold py-1.5 px-4 rounded-lg transition-colors">
                                BROWSE...
                                <input type="file" name="file_simperkemi" accept=".jpg, .jpeg, .png" class="hidden">
                            </label>
                        </div>

                        <!-- File 5: KTP/KK/Akte -->
                        <div class="bg-inputbg border border-bordergray rounded-xl p-3 flex items-center justify-between">
                            <span class="text-xs font-medium text-gray-300">KTP/KK/Akte</span>
                            <label class="cursor-pointer bg-cardbg hover:bg-bordergray border border-bordergray text-gray-300 text-[11px] font-bold py-1.5 px-4 rounded-lg transition-colors">
                                BROWSE...
                                <input type="file" name="file_identitas" accept=".jpg, .jpeg, .png" class="hidden">
                            </label>
                        </div>
                    </div>

                    <p class="text-[11px] text-gray-500 italic">
                        *Berkas wajib harus diisi agar atlet bisa dipanggil masuk ke dalam Regu Tahap 2.
                    </p>
                </div>

            </div>

            <!-- TOMBOL AKSI UTAMA DI BAWAH -->
            <div class="pt-4 border-t border-bordergray">
                <button type="submit" class="w-full bg-kempo_red hover:bg-kempo_red_hover text-white text-sm font-extrabold py-4 px-6 rounded-xl transition-colors shadow-xl shadow-red-900/30 flex items-center justify-center gap-2 tracking-wide uppercase">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-3m-1 4l-3 3m0 0l-3-3m3 3V4"/></svg>
                    SIMPAN ATLET & BERKAS
                </button>
            </div>

        </form>
    </div>

</body>
</html>