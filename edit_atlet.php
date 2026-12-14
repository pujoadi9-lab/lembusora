<?php
// edit_atlet.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once 'config.php';

// Validasi sesi kontingen
if (!isset($_SESSION['kontingen_logged_in']) || $_SESSION['kontingen_logged_in'] !== true) {
    header("Location: index.php");
    exit;
}

// Auto-Migrasi Tabel Atlet untuk memastikan seluruh kolom tersedia
try {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS atlet (
            id INT AUTO_INCREMENT PRIMARY KEY,
            kontingen_id INT NOT NULL,
            nama_lengkap VARCHAR(255) NOT NULL,
            jenis_kelamin VARCHAR(50) NOT NULL,
            tingkatan_sabuk VARCHAR(50) DEFAULT 'Minarai',
            foto_atlet TEXT,
            surat_pembebasan TEXT,
            surat_ket_sehat TEXT,
            scan_bpjs TEXT,
            simperkemi TEXT,
            berkas_ktp TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB;
    ");
    $cols = [
        "foto_atlet TEXT",
        "surat_pembebasan TEXT",
        "surat_ket_sehat TEXT",
        "scan_bpjs TEXT",
        "simperkemi TEXT",
        "berkas_ktp TEXT",
        "tingkatan_sabuk VARCHAR(50) DEFAULT 'Minarai'"
    ];
    foreach ($cols as $colDef) {
        try { $pdo->exec("ALTER TABLE atlet ADD COLUMN $colDef"); } catch (Throwable $e) {}
    }
} catch (Throwable $e) {}

$kontingen_id = $_SESSION['kontingen_id'];
$atlet_id     = intval($_GET['id'] ?? 0);

if ($atlet_id <= 0) {
    $_SESSION['notif_pesan'] = "ID Atlet tidak valid.";
    $_SESSION['notif_tipe'] = "gagal";
    header("Location: database_atlet.php");
    exit;
}

// Ambil data atlet dari database
try {
    $stmt = $pdo->prepare("SELECT * FROM atlet WHERE id = :id AND kontingen_id = :kontingen_id LIMIT 1");
    $stmt->execute([':id' => $atlet_id, ':kontingen_id' => $kontingen_id]);
    $atlet = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$atlet) {
        $_SESSION['notif_pesan'] = "Data atlet tidak ditemukan atau bukan milik kontingen Anda.";
        $_SESSION['notif_tipe'] = "gagal";
        header("Location: database_atlet.php");
        exit;
    }
} catch (PDOException $e) {
    $_SESSION['notif_pesan'] = "Kesalahan database: " . $e->getMessage();
    $_SESSION['notif_tipe'] = "gagal";
    header("Location: database_atlet.php");
    exit;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Daftar pilihan tingkatan resmi Shorinji Kempo
$pilihan_tingkatan = [
    "Minarai", "Kyu 8", "Kyu 7", "Kyu 6", "Kyu 5", "Kyu 4", 
    "Kyu 3", "Kyu 2", "Kyu 1", "1 Dan", "2 Dan", "3 Dan"
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Biodata & Berkas Atlet - Panitia Portal</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: { sans: ['Inter', 'sans-serif'] },
                    colors: {
                        pagebg: '#121212', cardbg: '#1a1a1a', inputbg: '#0a0a0a',
                        bordergray: '#2a2a2a', kempo_red: '#dc2626', kempo_red_hover: '#b91c1c'
                    }
                }
            }
        }
    </script>
</head>
<body class="bg-pagebg font-sans text-gray-300 min-h-screen p-6 sm:p-10">

    <div class="max-w-5xl mx-auto space-y-8">
        
        <!-- HEADER KEMBALI -->
        <div class="flex justify-between items-center border-b border-bordergray pb-6">
            <div>
                <span class="text-xs font-bold text-red-500 uppercase tracking-widest bg-red-950/40 border border-red-900 px-3 py-1 rounded-full">Portal Kontingen</span>
                <h1 class="text-2xl font-black text-white tracking-wide mt-2">Edit Kenshi: <?= htmlspecialchars($atlet['nama_lengkap']); ?></h1>
            </div>
            <a href="database_atlet.php" class="bg-cardbg border border-bordergray hover:bg-bordergray text-gray-300 text-xs font-bold py-2.5 px-4 rounded-xl transition">
                &larr; Kembali ke Database
            </a>
        </div>

        <!-- NOTIFIKASI -->
        <?php if(isset($_SESSION['notif_pesan'])): ?>
            <div class="p-4 rounded-xl text-sm font-medium border <?= $_SESSION['notif_tipe'] == 'sukses' ? 'bg-green-900/30 border-green-800 text-green-400' : 'bg-red-900/30 border-red-800 text-red-400' ?>">
                <?= htmlspecialchars($_SESSION['notif_pesan']); ?>
            </div>
            <?php unset($_SESSION['notif_pesan'], $_SESSION['notif_tipe']); ?>
        <?php endif; ?>

        <!-- FORM UTAMA -->
        <form action="proses_edit_atlet.php" method="POST" enctype="multipart/form-data" class="space-y-8">
            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token']; ?>">
            <input type="hidden" name="id" value="<?= $atlet['id']; ?>">

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-8 items-start">
                
                <!-- KOLOM 1: BIODATA DASAR -->
                <div class="space-y-6">
                    <h2 class="text-xs font-bold text-gray-400 uppercase tracking-widest">1. BIODATA DASAR</h2>

                    <div class="space-y-2">
                        <label class="block text-xs font-bold text-gray-300 uppercase tracking-wider">NAMA LENGKAP SESUAI KTP</label>
                        <input type="text" name="nama_lengkap" value="<?= htmlspecialchars($atlet['nama_lengkap']); ?>" required placeholder="KETIK NAMA LENGKAP..." class="w-full bg-inputbg border border-bordergray rounded-xl px-4 py-4 text-sm text-white placeholder-gray-600 focus:outline-none focus:border-red-500 uppercase font-bold shadow-inner">
                    </div>

                    <div class="space-y-2">
                        <label class="block text-xs font-bold text-gray-300 uppercase tracking-wider">GENDER</label>
                        <select name="jenis_kelamin" required class="w-full bg-inputbg border border-bordergray rounded-xl px-4 py-4 text-sm text-white focus:outline-none focus:border-red-500 shadow-inner">
                            <option value="">--Pilih--</option>
                            <option value="Putra" <?= $atlet['jenis_kelamin'] == 'Putra' ? 'selected' : ''; ?>>Putra</option>
                            <option value="Putri" <?= $atlet['jenis_kelamin'] == 'Putri' ? 'selected' : ''; ?>>Putri</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-gray-400 uppercase tracking-wider mb-2">Tingkatan</label>
                        <select name="tingkatan_sabuk" required class="w-full bg-inputbg border border-bordergray rounded-xl px-4 py-3.5 text-sm text-white focus:outline-none focus:border-red-500">
                            <option value="">-- Pilih Tingkatan Sabuk --</option>
                            <?php foreach ($pilihan_tingkatan as $tingkat): ?>
                                <option value="<?= htmlspecialchars($tingkat); ?>" <?= (isset($atlet['tingkatan_sabuk']) && $atlet['tingkatan_sabuk'] == $tingkat) ? 'selected' : ''; ?>><?= htmlspecialchars($tingkat); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <!-- KOLOM 2: LOKET UPLOAD BERKAS -->
                <div class="space-y-6">
                    <h2 class="text-xs font-bold text-gray-400 uppercase tracking-widest flex justify-between items-center">
                        2. LOKET UPLOAD BERKAS
                        <span class="text-[9px] bg-gray-800 text-gray-400 px-2 py-0.5 rounded-full">Maks. 2MB / File</span>
                    </h2>

                    <!-- Item 1: Pas Foto Atlet -->
                    <div class="file-row bg-inputbg border border-bordergray p-3.5 rounded-xl flex items-center justify-between gap-4 shadow-inner transition-colors">
                        <div class="overflow-hidden pl-2 flex-1">
                            <span class="text-xs font-bold text-white block truncate">Pas Foto Atlet (Warna)</span>
                            <?php if(!empty($atlet['foto_atlet'])): ?>
                                <a href="uploads/<?= htmlspecialchars($atlet['foto_atlet']); ?>" target="_blank" class="old-status text-[10px] text-blue-400 underline mt-0.5 block">Lihat File Tersimpan</a>
                            <?php else: ?>
                                <span class="old-status text-[10px] text-gray-500 italic mt-0.5 block">Belum ada file</span>
                            <?php endif; ?>
                            <span class="new-status text-[10px] text-green-400 font-bold hidden mt-0.5 block truncate"></span>
                        </div>
                        <label class="cursor-pointer bg-cardbg hover:bg-bordergray border border-bordergray text-gray-200 text-xs font-extrabold py-2.5 px-4 rounded-lg transition-all flex-shrink-0 tracking-wider">
                            BROWSE...
                            <input type="file" name="foto_atlet" accept=".jpg, .jpeg, .png" class="hidden file-input">
                        </label>
                    </div>

                    <!-- Item 2: Surat Pembebasan -->
                    <div class="file-row bg-inputbg border border-bordergray p-3.5 rounded-xl flex items-center justify-between gap-4 shadow-inner transition-colors">
                        <div class="overflow-hidden pl-2 flex-1">
                            <span class="text-xs font-bold text-white block truncate">Surat Pembebasan</span>
                            <?php if(!empty($atlet['surat_pembebasan'])): ?>
                                <a href="uploads/<?= htmlspecialchars($atlet['surat_pembebasan']); ?>" target="_blank" class="old-status text-[10px] text-blue-400 underline mt-0.5 block">Lihat File Tersimpan</a>
                            <?php else: ?>
                                <span class="old-status text-[10px] text-gray-500 italic mt-0.5 block">Belum ada file</span>
                            <?php endif; ?>
                            <span class="new-status text-[10px] text-green-400 font-bold hidden mt-0.5 block truncate"></span>
                        </div>
                        <label class="cursor-pointer bg-cardbg hover:bg-bordergray border border-bordergray text-gray-200 text-xs font-extrabold py-2.5 px-4 rounded-lg transition-all flex-shrink-0 tracking-wider">
                            BROWSE...
                            <input type="file" name="surat_pembebasan" accept=".pdf, .jpg, .jpeg, .png" class="hidden file-input">
                        </label>
                    </div>

                    <!-- Item 3: Surat Keterangan Sehat -->
                    <div class="file-row bg-inputbg border border-bordergray p-3.5 rounded-xl flex items-center justify-between gap-4 shadow-inner transition-colors">
                        <div class="overflow-hidden pl-2 flex-1">
                            <span class="text-xs font-bold text-white block truncate">Surat Keterangan Sehat</span>
                            <?php if(!empty($atlet['surat_ket_sehat'])): ?>
                                <a href="uploads/<?= htmlspecialchars($atlet['surat_ket_sehat']); ?>" target="_blank" class="old-status text-[10px] text-blue-400 underline mt-0.5 block">Lihat File Tersimpan</a>
                            <?php else: ?>
                                <span class="old-status text-[10px] text-gray-500 italic mt-0.5 block">Belum ada file</span>
                            <?php endif; ?>
                            <span class="new-status text-[10px] text-green-400 font-bold hidden mt-0.5 block truncate"></span>
                        </div>
                        <label class="cursor-pointer bg-cardbg hover:bg-bordergray border border-bordergray text-gray-200 text-xs font-extrabold py-2.5 px-4 rounded-lg transition-all flex-shrink-0 tracking-wider">
                            BROWSE...
                            <input type="file" name="surat_ket_sehat" accept=".pdf, .jpg, .jpeg, .png" class="hidden file-input">
                        </label>
                    </div>

                    <!-- Item 4: Scan BPJS Ketenagakerjaan -->
                    <div class="file-row bg-inputbg border border-bordergray p-3.5 rounded-xl flex items-center justify-between gap-4 shadow-inner transition-colors">
                        <div class="overflow-hidden pl-2 flex-1">
                            <span class="text-xs font-bold text-white block truncate">Scan BPJS Ketenagakerjaan</span>
                            <?php if(!empty($atlet['scan_bpjs'])): ?>
                                <a href="uploads/<?= htmlspecialchars($atlet['scan_bpjs']); ?>" target="_blank" class="old-status text-[10px] text-blue-400 underline mt-0.5 block">Lihat File Tersimpan</a>
                            <?php else: ?>
                                <span class="old-status text-[10px] text-gray-500 italic mt-0.5 block">Belum ada file</span>
                            <?php endif; ?>
                            <span class="new-status text-[10px] text-green-400 font-bold hidden mt-0.5 block truncate"></span>
                        </div>
                        <label class="cursor-pointer bg-cardbg hover:bg-bordergray border border-bordergray text-gray-200 text-xs font-extrabold py-2.5 px-4 rounded-lg transition-all flex-shrink-0 tracking-wider">
                            BROWSE...
                            <input type="file" name="scan_bpjs" accept=".pdf, .jpg, .jpeg, .png" class="hidden file-input">
                        </label>
                    </div>

                    <!-- Item 5: Screenshot SIMPERKEMI -->
                    <div class="file-row bg-inputbg border border-bordergray p-3.5 rounded-xl flex items-center justify-between gap-4 shadow-inner transition-colors">
                        <div class="overflow-hidden pl-2 flex-1">
                            <span class="text-xs font-bold text-white block truncate">Screenshot SIMPERKEMI</span>
                            <?php if(!empty($atlet['simperkemi'])): ?>
                                <a href="uploads/<?= htmlspecialchars($atlet['simperkemi']); ?>" target="_blank" class="old-status text-[10px] text-blue-400 underline mt-0.5 block">Lihat File Tersimpan</a>
                            <?php else: ?>
                                <span class="old-status text-[10px] text-gray-500 italic mt-0.5 block">Belum ada file</span>
                            <?php endif; ?>
                            <span class="new-status text-[10px] text-green-400 font-bold hidden mt-0.5 block truncate"></span>
                        </div>
                        <label class="cursor-pointer bg-cardbg hover:bg-bordergray border border-bordergray text-gray-200 text-xs font-extrabold py-2.5 px-4 rounded-lg transition-all flex-shrink-0 tracking-wider">
                            BROWSE...
                            <input type="file" name="simperkemi" accept=".pdf, .jpg, .jpeg, .png" class="hidden file-input">
                        </label>
                    </div>

                    <!-- Item 6: KTP/KK/Akte -->
                    <div class="file-row bg-inputbg border border-bordergray p-3.5 rounded-xl flex items-center justify-between gap-4 shadow-inner transition-colors">
                        <div class="overflow-hidden pl-2 flex-1">
                            <span class="text-xs font-bold text-white block truncate">KTP/KK/Akte</span>
                            <?php if(!empty($atlet['berkas_ktp'])): ?>
                                <a href="uploads/<?= htmlspecialchars($atlet['berkas_ktp']); ?>" target="_blank" class="old-status text-[10px] text-blue-400 underline mt-0.5 block">Lihat File Tersimpan</a>
                            <?php else: ?>
                                <span class="old-status text-[10px] text-gray-500 italic mt-0.5 block">Belum ada file</span>
                            <?php endif; ?>
                            <span class="new-status text-[10px] text-green-400 font-bold hidden mt-0.5 block truncate"></span>
                        </div>
                        <label class="cursor-pointer bg-cardbg hover:bg-bordergray border border-bordergray text-gray-200 text-xs font-extrabold py-2.5 px-4 rounded-lg transition-all flex-shrink-0 tracking-wider">
                            BROWSE...
                            <input type="file" name="berkas_ktp" accept=".pdf, .jpg, .jpeg, .png" class="hidden file-input">
                        </label>
                    </div>

                    <p class="text-[11px] text-gray-500 italic leading-relaxed pt-1">
                        *Seluruh berkas dan pas foto wajib diunggah agar Kenshi dapat diverifikasi untuk masuk ke dalam Bagan Pertandingan / Regu Tahap 2.
                    </p>
                </div>

            </div>

            <!-- TOMBOL AKSI UTAMA -->
            <div class="pt-4">
                <button type="submit" class="w-full bg-kempo_red hover:bg-kempo_red_hover text-white text-sm font-extrabold py-4 px-6 rounded-2xl transition-colors shadow-2xl shadow-red-900/50 flex items-center justify-center gap-3 uppercase tracking-wider">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/></svg>
                    SIMPAN ATLET & BERKAS
                </button>
            </div>

        </form>

    </div>

    <script>
        document.addEventListener("DOMContentLoaded", function() {
            const fileInputs = document.querySelectorAll('.file-input');
            const MAX_FILE_SIZE = 2 * 1024 * 1024; // Batas Maksimal 2MB (dalam bytes)

            fileInputs.forEach(input => {
                const labelElement = input.closest('label');
                const originalTextNode = Array.from(labelElement.childNodes).find(node => node.nodeType === Node.TEXT_NODE);
                const originalText = originalTextNode ? originalTextNode.nodeValue.trim() : "BROWSE...";

                input.addEventListener('change', function(e) {
                    const row = this.closest('.file-row');
                    const oldStatusElements = row.querySelectorAll('.old-status');
                    const newStatusElement = row.querySelector('.new-status');

                    if (this.files && this.files.length > 0) {
                        const file = this.files[0];
                        const fileName = file.name;
                        const fileSizeMB = (file.size / (1024 * 1024)).toFixed(2);

                        // --- VALIDASI UKURAN FILE (MAKS 2MB) ---
                        if (file.size > MAX_FILE_SIZE) {
                            alert(`⚠️ UKURAN FILE TERLALU BESAR!\n\nFile "${fileName}" berukuran ${fileSizeMB} MB.\nMaksimal ukuran file yang diperbolehkan adalah 2.00 MB.\n\nSilakan kompres/kecilkan ukuran file Anda terlebih dahulu.`);
                            
                            // Reset input file agar tidak ikut terunggah
                            this.value = '';

                            // Kembalikan tampilan ke kondisi semula
                            oldStatusElements.forEach(el => el.classList.remove('hidden'));
                            newStatusElement.classList.add('hidden');
                            row.classList.remove('border-green-900/50', 'bg-green-950/10');
                            labelElement.classList.add('bg-cardbg', 'text-gray-200');
                            labelElement.classList.remove('bg-green-900/50', 'text-green-400', 'border-green-800');
                            
                            if(originalTextNode) {
                                originalTextNode.nodeValue = originalText + ' ';
                            }
                            return;
                        }

                        // Jika ukuran file valid (<= 2MB)
                        oldStatusElements.forEach(el => el.classList.add('hidden'));
                        newStatusElement.innerHTML = `✅ Siap simpan: <span class="font-normal italic">${fileName} (${fileSizeMB} MB)</span>`;
                        newStatusElement.classList.remove('hidden');

                        row.classList.add('border-green-900/50', 'bg-green-950/10');
                        labelElement.classList.remove('bg-cardbg', 'text-gray-200');
                        labelElement.classList.add('bg-green-900/50', 'text-green-400', 'border-green-800');
                        
                        if(originalTextNode) {
                            originalTextNode.nodeValue = 'GANTI... ';
                        }
                    } else {
                        oldStatusElements.forEach(el => el.classList.remove('hidden'));
                        newStatusElement.classList.add('hidden');
                        row.classList.remove('border-green-900/50', 'bg-green-950/10');
                        labelElement.classList.add('bg-cardbg', 'text-gray-200');
                        labelElement.classList.remove('bg-green-900/50', 'text-green-400', 'border-green-800');
                        
                        if(originalTextNode) {
                            originalTextNode.nodeValue = originalText + ' ';
                        }
                    }
                });
            });
        });
    </script>
</body>
</html>