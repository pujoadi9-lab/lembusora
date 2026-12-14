<?php
// pendaftaran_by_number.php
session_start();
require_once 'config.php';

// Validasi Sesi Kontingen
if (!isset($_SESSION['kontingen_logged_in']) || $_SESSION['kontingen_logged_in'] !== true) {
    header("Location: index.php");
    exit;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$kontingen_id   = $_SESSION['kontingen_id'];
$nama_kontingen = $_SESSION['nama_kontingen'];

$kelompok_tanding_grouped = [];
$existing_data = [];

try {
    // 1. Ambil semua master kelas dari database panitia secara independen
    $stmt_master = $pdo->query("SELECT * FROM master_kelas ORDER BY jenis_lomba ASC, kelompok_tanding ASC, nama_kategori ASC");
    $master_kelas = $stmt_master->fetchAll(PDO::FETCH_ASSOC);

    foreach ($master_kelas as $mk) {
        $kelompok = strtoupper(trim($mk['kelompok_tanding']));
        $kelompok_tanding_grouped[$kelompok][] = [
            'nama_kategori'       => $mk['nama_kategori'],
            'jenis_lomba'         => $mk['jenis_lomba'],
            'sistem_pertandingan' => $mk['sistem_pertandingan'],
            'max_peserta_pool'    => $mk['max_peserta_pool']
        ];
    }
} catch (PDOException $e) {
    $kelompok_tanding_grouped = [];
}

try {
    // 2. Ambil data pilihan kontingen (jika tabel sudah ada)
    $stmt_pilihan = $pdo->prepare("SELECT kategori_tanding, is_active FROM pendaftaran_by_number WHERE kontingen_id = :id");
    $stmt_pilihan->execute([':id' => $kontingen_id]);
    while ($row = $stmt_pilihan->fetch(PDO::FETCH_ASSOC)) {
        $existing_data[$row['kategori_tanding']] = (int)$row['is_active'];
    }
} catch (PDOException $e) {
    // Tabel pendaftaran_by_number mungkin belum dibuat, abaikan sementara
    $existing_data = [];
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tahap 1: Pendaftaran By Number - <?= htmlspecialchars($nama_kontingen); ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: { sans: ['Inter', 'sans-serif'] },
                    colors: {
                        pagebg: '#0f172a',
                        cardbg: '#1e293b',
                        inputbg: '#0f172a',
                        bordergray: '#334155',
                        kempo_red: '#b91c1c',
                        kempo_red_hover: '#991b1b'
                    }
                }
            }
        }
    </script>
</head>
<body class="bg-pagebg font-sans text-gray-300 min-h-screen p-6 sm:p-10">

    <div class="max-w-4xl mx-auto space-y-8">
        
        <!-- Header & Tombol Kembali -->
        <div class="flex justify-between items-center border-b border-bordergray pb-6">
            <div>
                <span class="text-xs font-bold text-red-500 uppercase tracking-widest bg-red-950/40 border border-red-900 px-3 py-1 rounded-full">
                    Tahap 1: Pendaftaran Kuota
                </span>
                <h1 class="text-2xl font-extrabold text-white tracking-wide mt-2">Pilihan Kategori Tanding (By Number)</h1>
            </div>
            <a href="dashboard_kontingen.php" class="bg-cardbg border border-bordergray hover:bg-bordergray text-gray-300 text-xs font-semibold py-2.5 px-4 rounded-xl transition-colors">
                &larr; Kembali ke Dashboard
            </a>
        </div>

        <!-- Notifikasi Sistem -->
        <?php if(isset($_SESSION['notif_pesan'])): ?>
            <div class="p-4 rounded-xl text-sm font-medium border <?= $_SESSION['notif_tipe'] == 'sukses' ? 'bg-green-900/30 border-green-800 text-green-400' : 'bg-red-900/30 border-red-800 text-red-400' ?>">
                <?= htmlspecialchars($_SESSION['notif_pesan']); ?>
            </div>
            <?php unset($_SESSION['notif_pesan'], $_SESSION['notif_tipe']); ?>
        <?php endif; ?>

        <?php if (empty($kelompok_tanding_grouped)): ?>
            <div class="bg-cardbg border border-bordergray rounded-2xl p-8 text-center space-y-4">
                <div class="text-amber-500 text-4xl">⚠️</div>
                <h2 class="text-lg font-bold text-white">Belum Ada Kelas Pertandingan</h2>
                <p class="text-sm text-gray-400 max-w-md mx-auto">
                    Panitia pusat belum menginput master kelas pertandingan atau melakukan sinkronisasi data kelas. Silakan hubungi panitia penyelenggara.
                </p>
            </div>
        <?php else: ?>
            <!-- Form Pilihan Berdasarkan Master Kelas -->
            <form action="proses_by_number.php" method="POST" class="space-y-8">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token']; ?>">

                <?php foreach ($kelompok_tanding_grouped as $group_name => $list_kelas): ?>
                    <div class="bg-cardbg border border-bordergray rounded-2xl overflow-hidden shadow-xl">
                        <!-- Judul Grup Kelompok Tanding -->
                        <div class="bg-inputbg border-b border-bordergray px-6 py-4 flex justify-between items-center">
                            <h2 class="text-xs font-black text-gray-400 uppercase tracking-widest"><?= htmlspecialchars($group_name); ?></h2>
                            <span class="text-[10px] text-amber-400 bg-amber-950/40 px-2.5 py-1 rounded-lg border border-amber-900/50">
                                <?= count($list_kelas); ?> Kategori
                            </span>
                        </div>

                        <!-- Daftar Kelas Tanding dengan Detail Sistem & Pool -->
                        <div class="p-6 grid grid-cols-1 md:grid-cols-2 gap-6">
                            <?php foreach ($list_kelas as $kls): ?>
                                <?php 
                                    $kat = $kls['nama_kategori'];
                                    $is_checked = isset($existing_data[$kat]) && $existing_data[$kat] == 1; 
                                ?>
                                <div class="bg-inputbg border border-bordergray p-4 rounded-xl flex items-center justify-between gap-4 hover:border-gray-500 transition-colors">
                                    <div class="space-y-1">
                                        <span class="text-sm font-bold text-gray-200 block uppercase"><?= htmlspecialchars($kat); ?></span>
                                        <div class="flex items-center gap-2 text-[11px]">
                                            <span class="text-blue-400 font-semibold uppercase"><?= htmlspecialchars($kls['jenis_lomba']); ?></span>
                                            <span class="text-gray-500">•</span>
                                            <span class="text-gray-400"><?= htmlspecialchars($kls['sistem_pertandingan']); ?></span>
                                        </div>
                                    </div>
                                    
                                    <!-- Toggle Switch -->
                                    <label class="relative inline-flex items-center cursor-pointer flex-shrink-0">
                                        <input type="checkbox" name="pilihan_kelas[]" value="<?= htmlspecialchars($kat); ?>" <?= $is_checked ? 'checked' : ''; ?> class="sr-only peer">
                                        <div class="w-11 h-6 bg-gray-700 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-green-600"></div>
                                    </label>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>

                <div class="pt-2">
                    <button type="submit" class="w-full bg-kempo_red hover:bg-kempo_red_hover text-white text-sm font-extrabold py-4 px-6 rounded-xl transition-colors shadow-lg shadow-red-900/30 uppercase tracking-wider">
                        Simpan Pilihan Kategori
                    </button>
                </div>
            </form>
        <?php endif; ?>

    </div>
</body>
</html>