<?php
// galeri_var_kelas.php
session_start();
require_once 'config.php';

// Validasi akses Admin/Panitia
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header("Location: login_admin.php");
    exit;
}

$kelas_id = isset($_GET['kelas_id']) ? (int)$_GET['kelas_id'] : 0;

if ($kelas_id === 0) {
    die("ID Kelas tidak valid.");
}

$pesan_notifikasi = '';

// =========================================================================
// FITUR BARU: PROSES UPLOAD VIDEO LOKAL KE DATABASE
// =========================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['video_var'])) {
    $file = $_FILES['video_var'];
    if ($file['error'] === UPLOAD_ERR_OK) {
        $filename = $file['name'];
        $fileData = file_get_contents($file['tmp_name']);
        $mime = mime_content_type($file['tmp_name']);
        
        $base64Video = 'data:' . $mime . ';base64,' . base64_encode($fileData);
        
        $peserta_id = 0;
        if (preg_match('/Partai_(\d+)/', $filename, $matches)) {
            $peserta_id = (int)$matches[1];
        }
        $court_id = 0; 
        
        try {
            $stmt_insert = $pdo->prepare("INSERT INTO var_recordings (court_id, kelas_id, peserta_id, video_data, created_at) VALUES (?, ?, ?, ?, CURRENT_TIMESTAMP)");
            $stmt_insert->execute([$court_id, $kelas_id, $peserta_id, $base64Video]);
            $pesan_notifikasi = "<div class='bg-emerald-900/50 border border-emerald-500 text-emerald-400 px-4 py-3 rounded-xl text-sm font-bold mb-6'>✅ Video berhasil diunggah dan masuk ke arsip!</div>";
        } catch (Exception $e) {
            $pesan_notifikasi = "<div class='bg-red-900/50 border border-red-500 text-red-400 px-4 py-3 rounded-xl text-sm font-bold mb-6'>⚠ Gagal menyimpan ke database: " . $e->getMessage() . "</div>";
        }
    } else {
        $pesan_notifikasi = "<div class='bg-red-900/50 border border-red-500 text-red-400 px-4 py-3 rounded-xl text-sm font-bold mb-6'>⚠ Terjadi kesalahan saat mengunggah file. Pastikan file tidak terlalu besar.</div>";
    }
}

// =========================================================================
// FITUR HAPUS VIDEO VAR
// =========================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_var_id'])) {
    $var_id_to_delete = (int)$_POST['delete_var_id'];
    try {
        $stmt_delete = $pdo->prepare("DELETE FROM var_recordings WHERE id = ?");
        $stmt_delete->execute([$var_id_to_delete]);
        $pesan_notifikasi = "<div class='bg-emerald-900/50 border border-emerald-500 text-emerald-400 px-4 py-3 rounded-xl text-sm font-bold mb-6'>✅ Video VAR berhasil dihapus dari arsip!</div>";
    } catch (Exception $e) {
        $pesan_notifikasi = "<div class='bg-red-900/50 border border-red-500 text-red-400 px-4 py-3 rounded-xl text-sm font-bold mb-6'>⚠ Gagal menghapus video: " . $e->getMessage() . "</div>";
    }
}

// 1. Ambil Informasi Nama Kelas
try {
    $stmt_kelas = $pdo->prepare("SELECT nama_kategori FROM master_kelas WHERE id = ?");
    $stmt_kelas->execute([$kelas_id]);
    $kelas = $stmt_kelas->fetch(PDO::FETCH_ASSOC);
    $nama_kategori = $kelas ? $kelas['nama_kategori'] : 'Kelas Tidak Ditemukan';
} catch (Exception $e) {
    $nama_kategori = 'Error memuat kelas';
}

// 2. Ambil Data Rekaman VAR khusus untuk Kelas Ini
try {
    $stmt_var = $pdo->prepare("
        SELECT * FROM var_recordings 
        WHERE kelas_id = ? 
        ORDER BY created_at DESC
    ");
    $stmt_var->execute([$kelas_id]);
    $daftar_var = $stmt_var->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $daftar_var = [];
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Galeri VAR - <?= htmlspecialchars($nama_kategori) ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: { sans: ['Inter', 'sans-serif'] },
                    colors: { pagebg: '#0f172a', cardbg: '#1e293b', bordergray: '#334155' }
                }
            }
        }
    </script>
</head>
<body class="bg-pagebg font-sans text-gray-300 min-h-screen p-4 md:p-8">

    <div class="max-w-6xl mx-auto">
        <?= $pesan_notifikasi ?>

        <!-- Header & Tombol Kembali + Tombol Upload -->
        <div class="flex flex-col lg:flex-row justify-between items-start lg:items-center border-b border-bordergray pb-5 gap-4 mb-6">
            <div>
                <h1 class="text-xl sm:text-2xl font-extrabold text-white tracking-wide uppercase flex items-center gap-2">
                    <span>📹</span> VAR: <?= htmlspecialchars($nama_kategori) ?>
                </h1>
                <p class="text-xs text-gray-400 mt-1">Galeri rekaman Video Assistant Referee khusus untuk kelas ini.</p>
            </div>
            
            <div class="flex flex-col sm:flex-row items-center gap-3 w-full lg:w-auto">
                <form action="" method="POST" enctype="multipart/form-data" class="flex w-full sm:w-auto items-center gap-2 bg-cardbg p-1.5 rounded-xl border border-bordergray">
                    <input type="file" name="video_var" accept="video/webm, video/mp4" required 
                           class="text-xs text-gray-400 w-full sm:w-48
                                 file:mr-2 file:py-1.5 file:px-3 file:rounded-lg file:border-0 
                                 file:text-xs file:font-bold file:bg-blue-900/50 file:text-blue-300 
                                 hover:file:bg-blue-800 cursor-pointer">
                    <button type="submit" class="bg-blue-600 hover:bg-blue-500 active:scale-95 text-white text-xs font-bold py-2 px-4 rounded-lg transition shadow flex items-center gap-1 shrink-0">
                        ⬆ Upload 
                    </button>
                </form>

                <a href="catatan_pertandingan.php" class="w-full sm:w-auto bg-gray-700 hover:bg-gray-600 active:scale-95 text-white text-xs font-bold py-2.5 px-4 rounded-xl transition shadow flex items-center justify-center gap-2 shrink-0">
                    ⬅ Kembali ke Rekap
                </a>
            </div>
        </div>

        <!-- Grid Galeri Video VAR -->
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
            <?php if (!empty($daftar_var)): ?>
                <?php foreach ($daftar_var as $var): 
                    $vid_id = $var['id']; // Menggunakan ID unik database untuk pembeda tiap video
                ?>
                    <div class="bg-cardbg border border-bordergray rounded-xl p-4 space-y-3 shadow-lg">
                        <div class="flex justify-between items-center text-[11px]">
                            <span class="bg-blue-900/40 text-blue-400 border border-blue-600/50 px-2 py-1 rounded-md font-bold">
                                Court <?= htmlspecialchars($var['court_id'] ?: '-'); ?>
                            </span>
                            <span class="text-gray-400 bg-[#0f172a] px-2 py-1 rounded-md border border-bordergray">
                                <?= date('d M Y, H:i', strtotime($var['created_at'])); ?>
                            </span>
                        </div>
                        
                        <div class="flex justify-between items-center">
                            <div class="text-xs font-bold text-white uppercase truncate flex items-center gap-1.5">
                                <span class="text-amber-500">ID Partai:</span> <?= htmlspecialchars($var['peserta_id'] ?: 'N/A'); ?>
                            </div>
                            
                            <form action="" method="POST" onsubmit="return confirm('Hapus rekaman VAR ini? Tindakan ini tidak dapat dibatalkan.');">
                                <input type="hidden" name="delete_var_id" value="<?= $vid_id; ?>">
                                <button type="submit" class="bg-red-950 hover:bg-red-700 text-red-400 hover:text-white px-2.5 py-1 rounded-lg text-[10px] font-bold transition border border-red-800/50 flex items-center gap-1 cursor-pointer">
                                    🗑️ Hapus
                                </button>
                            </form>
                        </div>

                        <!-- Pemutar Video dengan ID Unik -->
                        <div class="bg-black rounded-lg border border-bordergray overflow-hidden">
                            <video id="video_<?= $vid_id ?>" controls class="w-full aspect-video object-cover">
                                <source src="<?= $var['video_data']; ?>" type="video/webm">
                                Browser Anda tidak Mendukung Pemutar Video.
                            </video>
                        </div>

                        <!-- PANEL KONTROL TAMBAHAN (SKIP & PLAYBACK SPEED) -->
                        <div class="bg-[#090e18] border border-bordergray rounded-lg p-2.5 space-y-2">
                            <!-- Tombol Skip / Maju Mundur -->
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-[9px] font-black text-slate-400 uppercase">Navigasi:</span>
                                <div class="flex gap-1 justify-end">
                                    <button type="button" onclick="skipVideo(<?= $vid_id ?>, -5)" class="bg-slate-800 hover:bg-slate-700 text-white text-[10px] font-bold px-2 py-1 rounded">⏪ -5s</button>
                                    <button type="button" onclick="skipVideo(<?= $vid_id ?>, -1)" class="bg-slate-800 hover:bg-slate-700 text-white text-[10px] font-bold px-2 py-1 rounded">◀ -1s</button>
                                    <button type="button" onclick="skipVideo(<?= $vid_id ?>, 1)" class="bg-slate-800 hover:bg-slate-700 text-white text-[10px] font-bold px-2 py-1 rounded">+1s ▶</button>
                                    <button type="button" onclick="skipVideo(<?= $vid_id ?>, 5)" class="bg-slate-800 hover:bg-slate-700 text-white text-[10px] font-bold px-2 py-1 rounded">+5s ⏩</button>
                                </div>
                            </div>

                            <!-- Tombol Kontrol Kecepatan (Playback Speed) -->
                            <div class="flex items-center justify-between gap-2 pt-1 border-t border-bordergray/50">
                                <span class="text-[9px] font-black text-slate-400 uppercase">Kecepatan:</span>
                                <div class="flex gap-1">
                                    <button type="button" onclick="setSpeed(<?= $vid_id ?>, 0.25)" class="speed-btn-<?= $vid_id ?> bg-slate-800 hover:bg-slate-700 text-slate-300 text-[9px] font-bold px-2 py-0.5 rounded">0.25x</button>
                                    <button type="button" onclick="setSpeed(<?= $vid_id ?>, 0.5)" class="speed-btn-<?= $vid_id ?> bg-slate-800 hover:bg-slate-700 text-slate-300 text-[9px] font-bold px-2 py-0.5 rounded">0.5x</button>
                                    <button type="button" onclick="setSpeed(<?= $vid_id ?>, 1)" class="speed-btn-<?= $vid_id ?> bg-blue-600 text-white text-[9px] font-bold px-2 py-0.5 rounded">1.0x</button>
                                    <button type="button" onclick="setSpeed(<?= $vid_id ?>, 1.5)" class="speed-btn-<?= $vid_id ?> bg-slate-800 hover:bg-slate-700 text-slate-300 text-[9px] font-bold px-2 py-0.5 rounded">1.5x</button>
                                    <button type="button" onclick="setSpeed(<?= $vid_id ?>, 2)" class="speed-btn-<?= $vid_id ?> bg-slate-800 hover:bg-slate-700 text-slate-300 text-[9px] font-bold px-2 py-0.5 rounded">2.0x</button>
                                </div>
                            </div>
                        </div>

                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="col-span-full py-16 px-4 flex flex-col items-center justify-center bg-cardbg border border-bordergray rounded-2xl text-center space-y-3">
                    <span class="text-5xl opacity-50">📭</span>
                    <h3 class="text-lg font-bold text-gray-300">Belum Ada Rekaman VAR</h3>
                    <p class="text-xs text-gray-500 italic max-w-sm">
                        Silahkan klik tombol Upload di atas untuk menambahkan rekaman yang telah diunduh dari lapangan.
                    </p>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Script JavaScript untuk Skip dan Playback Speed -->
    <script>
        function skipVideo(vidId, seconds) {
            const video = document.getElementById('video_' + vidId);
            if (video) {
                let newTime = video.currentTime + seconds;
                if (newTime < 0) newTime = 0;
                if (newTime > video.duration) newTime = video.duration;
                video.currentTime = newTime;
            }
        }

        function setSpeed(vidId, rate) {
            const video = document.getElementById('video_' + vidId);
            if (video) {
                video.playbackRate = rate;
                
                // Ubah tampilan tombol aktif untuk video bersangkutan
                document.querySelectorAll('.speed-btn-' + vidId).forEach(btn => {
                    btn.classList.remove('bg-blue-600', 'text-white');
                    btn.classList.add('bg-slate-800', 'text-slate-300');
                });
                
                if (event && event.target) {
                    event.target.classList.remove('bg-slate-800', 'text-slate-300');
                    event.target.classList.add('bg-blue-600', 'text-white');
                }
            }
        }
    </script>
</body>
</html>