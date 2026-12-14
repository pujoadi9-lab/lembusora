<?php
/**
 * portal_official.php
 * Portal khusus untuk Kontingen mendaftarkan Manajer dan Official mereka
 * menggunakan PIN Akses Kontingen (Versi Input Massal / Kolom Dinamis).
 * V2: mendukung akses langsung dari dashboard_kontingen.php tanpa login PIN ulang.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/config.php';

// =========================================================================
// 1. AUTO-MIGRATION JADUAL OFFICIAL (Memastikan jadual wujud)
// =========================================================================
try {
    if (isset($pdo) && $pdo instanceof PDO) {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS manajer_official (
                id INT AUTO_INCREMENT PRIMARY KEY,
                kontingen_id INT NOT NULL,
                nama VARCHAR(255) NOT NULL,
                jabatan VARCHAR(100) DEFAULT 'Manajer',
                foto_profil TEXT,
                kode_barcode VARCHAR(50) UNIQUE,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");
    }
} catch (\Throwable $e) {}

// =========================================================================
// 1A. BRIDGE LOGIN DARI DASHBOARD KONTINGEN
// =========================================================================
// Jika kontingen sudah login sah di dashboard_kontingen.php, tidak perlu
// memasukkan PIN lagi. Tetap verifikasi ID kontingen ke database agar session
// lama/stale tidak dapat dipakai untuk mengakses kontingen yang sudah dihapus.
if (($_SESSION['official_logged_in'] ?? false) !== true
    && ($_SESSION['kontingen_logged_in'] ?? false) === true) {

    $bridgeKontingenId = (int)($_SESSION['kontingen_id'] ?? 0);

    if ($bridgeKontingenId > 0) {
        try {
            $stBridge = $pdo->prepare("SELECT id, nama_kontingen FROM kontingen WHERE id = ? LIMIT 1");
            $stBridge->execute([$bridgeKontingenId]);
            $bridgeKontingen = $stBridge->fetch(PDO::FETCH_ASSOC);

            if ($bridgeKontingen) {
                $_SESSION['official_logged_in'] = true;
                $_SESSION['official_kontingen_id'] = (int)$bridgeKontingen['id'];
                $_SESSION['official_kontingen_nama'] = (string)$bridgeKontingen['nama_kontingen'];
                $_SESSION['official_entry_source'] = 'dashboard';
            }
        } catch (Throwable $e) {
            // Fallback ke login PIN normal jika bridge gagal.
        }
    }
}

// =========================================================================
// 2. LOGIK PEMPROSESAN (LOGOUT, LOGIN, TAMBAH BATCH, HAPUS)
// =========================================================================
$error_msg = '';
$success_msg = '';

// Proses Logout
if (isset($_GET['action']) && $_GET['action'] == 'logout') {
    $fromDashboard = (($_SESSION['official_entry_source'] ?? '') === 'dashboard')
        && (($_SESSION['kontingen_logged_in'] ?? false) === true);

    unset($_SESSION['official_logged_in']);
    unset($_SESSION['official_kontingen_id']);
    unset($_SESSION['official_kontingen_nama']);
    unset($_SESSION['official_entry_source']);

    header('Location: ' . ($fromDashboard ? 'dashboard_kontingen.php' : 'portal_official.php'));
    exit;
}

// Proses Login (Berdasarkan PIN Akses)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] == 'login') {
    $pin_input = trim(strtoupper($_POST['pin_akses']));
    
    $stmt = $pdo->prepare("SELECT * FROM kontingen WHERE UPPER(pin_akses) = ? LIMIT 1");
    $stmt->execute([$pin_input]);
    $kontingen = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($kontingen) {
        $_SESSION['official_logged_in'] = true;
        $_SESSION['official_kontingen_id'] = $kontingen['id'];
        $_SESSION['official_kontingen_nama'] = $kontingen['nama_kontingen'];
        unset($_SESSION['official_entry_source']);
        header("Location: portal_official.php");
        exit;
    } else {
        $error_msg = "PIN Akses tidak sah atau tidak ditemukan!";
    }
}

// Proses Tambah Official (Massal / Array Kolom)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] == 'tambah_massal' && isset($_SESSION['official_logged_in'])) {
    $kontingen_id = $_SESSION['official_kontingen_id'];
    
    $namas = $_POST['nama'];
    $jabatans = $_POST['jabatan'];
    $fotos = $_FILES['foto_profil'];
    
    $berhasil = 0;
    $gagal = 0;

    for ($i = 0; $i < count($namas); $i++) {
        $nama = trim(strtoupper($namas[$i]));
        $jabatan = trim(strtoupper($jabatans[$i]));
        
        // Lewati jika nama kosong (baris tidak diisi)
        if (empty($nama)) {
            continue;
        }

        // Proses Upload Foto (Bisa Opsional)
        $foto_path = '';
        if (isset($fotos['error'][$i]) && $fotos['error'][$i] === UPLOAD_ERR_OK) {
            $upload_dir = 'uploads/official/';
            if (!is_dir($upload_dir)) {
                mkdir($upload_dir, 0777, true);
            }
            $ext = strtolower(pathinfo($fotos['name'][$i], PATHINFO_EXTENSION));
            if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])) {
                $filename = 'OFF_' . $kontingen_id . '_' . time() . '_' . rand(100,999) . '_' . $i . '.' . $ext;
                $foto_path = $upload_dir . $filename;
                move_uploaded_file($fotos['tmp_name'][$i], $foto_path);
            }
        }

        // Jana Kod Barcode Unik
        $kode_barcode = "OFF-" . $kontingen_id . "-" . rand(1000, 9999) . "-" . substr(time(), -3) . $i;
        
        $stmt = $pdo->prepare("INSERT INTO manajer_official (kontingen_id, nama, jabatan, foto_profil, kode_barcode) VALUES (?, ?, ?, ?, ?)");
        if ($stmt->execute([$kontingen_id, $nama, $jabatan, $foto_path, $kode_barcode])) {
            $berhasil++;
        } else {
            $gagal++;
        }
    }

    if ($berhasil > 0) {
        $success_msg = "$berhasil data official berjaya didaftarkan!";
    }
    if ($gagal > 0) {
        $error_msg .= " Terdapat $gagal data gagal disimpan.";
    }
}

// Proses Hapus Official
if (isset($_GET['action']) && $_GET['action'] == 'hapus' && isset($_GET['id']) && isset($_SESSION['official_logged_in'])) {
    $id_hapus = (int)$_GET['id'];
    $kontingen_id = $_SESSION['official_kontingen_id'];
    
    $stmt = $pdo->prepare("SELECT foto_profil FROM manajer_official WHERE id = ? AND kontingen_id = ?");
    $stmt->execute([$id_hapus, $kontingen_id]);
    $data_hapus = $stmt->fetch();
    
    if ($data_hapus) {
        if (!empty($data_hapus['foto_profil']) && file_exists($data_hapus['foto_profil'])) {
            unlink($data_hapus['foto_profil']);
        }
        $pdo->prepare("DELETE FROM manajer_official WHERE id = ?")->execute([$id_hapus]);
        header("Location: portal_official.php?msg=hapus_sukses");
        exit;
    }
}

if (isset($_GET['msg']) && $_GET['msg'] == 'hapus_sukses') {
    $success_msg = "Data official berjaya dihapuskan.";
}

// =========================================================================
// 3. AMBIL DATA SENARAI OFFICIAL
// =========================================================================
$daftar_official_saya = [];
if (isset($_SESSION['official_logged_in'])) {
    $stmt = $pdo->prepare("SELECT * FROM manajer_official WHERE kontingen_id = ? ORDER BY id DESC");
    $stmt->execute([$_SESSION['official_kontingen_id']]);
    $daftar_official_saya = $stmt->fetchAll(PDO::FETCH_ASSOC);
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Portal Registrasi Official Kontingen</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: { sans: ['Inter', 'sans-serif'] },
                    colors: {
                        bg_dark: '#0f172a', card_dark: '#1e293b', border_dark: '#334155', kempo_red: '#b91c1c'
                    }
                }
            }
        }
    </script>
</head>
<body class="bg-bg_dark font-sans text-gray-300 min-h-screen flex flex-col">

    <!-- HEADER LOGO -->
    <header class="bg-card_dark border-b border-border_dark py-4 px-6 flex justify-between items-center shadow-lg sticky top-0 z-50">
        <div class="flex items-center gap-3">
            <div class="w-10 h-10 bg-kempo_red rounded-full flex items-center justify-center font-black text-white text-xl shadow">K</div>
            <div>
    <h1 class="text-white font-black text-lg leading-tight uppercase tracking-wide">PORTAL OFFICIAL</h1>
    <?php if (isset($_SESSION['official_logged_in'])): ?>
        <p class="text-gray-400 text-[11px] font-bold uppercase tracking-widest mt-0.5">
            KONTINGEN: <span class="text-white text-base sm:text-lg font-black tracking-normal ml-1"><?= htmlspecialchars($_SESSION['official_kontingen_nama']); ?></span>
        </p>
    <?php else: ?>
        <p class="text-kempo_red text-[10px] font-bold uppercase tracking-widest">Sistem Registrasi Mandiri</p>
    <?php endif; ?>
</div>
        </div>
        
        <?php if (isset($_SESSION['official_logged_in'])): ?>
            <?php if (($_SESSION['official_entry_source'] ?? '') === 'dashboard' && (($_SESSION['kontingen_logged_in'] ?? false) === true)): ?>
                <a href="dashboard_kontingen.php" class="bg-sky-950 hover:bg-sky-900 border border-sky-800 text-sky-300 text-xs font-bold py-2 px-4 rounded-lg transition uppercase flex items-center gap-2">
                    <span>←</span> DASHBOARD KONTINGEN
                </a>
            <?php else: ?>
                <a href="portal_official.php?action=logout" class="bg-gray-800 hover:bg-red-900 border border-border_dark text-gray-300 text-xs font-bold py-2 px-4 rounded-lg transition uppercase flex items-center gap-2">
                    <span>✕</span> KELUAR
                </a>
            <?php endif; ?>
        <?php endif; ?>
    </header>

    <main class="flex-1 p-4 sm:p-8 flex flex-col items-center justify-start max-w-6xl w-full mx-auto space-y-6">
        
        <?php if (!isset($_SESSION['official_logged_in'])): ?>
            <!-- ============================================== -->
            <!-- PAPARAN 1: BORANG LOG MASUK -->
            <!-- ============================================== -->
            <div class="bg-card_dark border border-border_dark rounded-2xl p-8 max-w-md w-full shadow-2xl mt-10">
                <div class="text-center mb-8">
                    <h2 class="text-2xl font-black text-white uppercase tracking-wider mb-2">AKSES KONTINGEN</h2>
                    <p class="text-sm text-gray-400">Masukkan PIN akses kontingen / dojo anda untuk mendaftarkan Manajer dan Official.</p>
                </div>

                <?php if ($error_msg): ?>
                    <div class="bg-red-950/50 border border-red-800 text-red-400 text-sm font-bold p-3 rounded-lg text-center mb-6">
                        ⚠️️ <?= $error_msg ?>
                    </div>
                <?php endif; ?>

                <form action="portal_official.php" method="POST" class="space-y-6">
                    <input type="hidden" name="action" value="login">
                    <div>
                        <label class="block text-xs font-bold text-gray-400 uppercase tracking-widest mb-2 text-center">PIN AKSES DOJO</label>
                        <input type="password" name="pin_akses" required autocomplete="off" class="w-full bg-bg_dark border border-border_dark rounded-xl px-4 py-4 text-center text-2xl text-amber-400 uppercase tracking-[0.5em] focus:outline-none focus:border-kempo_red font-mono font-black placeholder-gray-700" placeholder="••••••••">
                    </div>
                    <button type="submit" class="w-full bg-kempo_red hover:bg-red-700 text-white font-black text-sm py-4 rounded-xl shadow-lg shadow-red-900/50 uppercase tracking-wider transition">
                        MASUK PORTAL
                    </button>
                </form>
            </div>

        <?php else: ?>
            <!-- ============================================== -->
            <!-- PAPARAN 2: INPUT MASSAL & DAFTAR OFFICIAL -->
            <!-- ============================================== -->
            <div class="w-full flex flex-col gap-8">
                
                <!-- BLOK ATAS: INPUT BARIS BANYAK (DYNAMIC ROWS) -->
                <div class="bg-card_dark border border-border_dark rounded-2xl p-6 shadow-xl w-full">
                    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-end border-b border-border_dark pb-3 mb-4">
                        <div>
                            <h3 class="text-lg font-black text-white uppercase tracking-wider mb-1">INPUT DATA OFFICIAL</h3>
                            <p class="text-[11px] text-kempo_red font-bold uppercase tracking-widest">KONTINGEN: <?= htmlspecialchars($_SESSION['official_kontingen_nama']); ?></p>
                        </div>
                        <p class="text-xs text-gray-400 mt-2 sm:mt-0">Isi data ke bawah. Foto profil opsional.</p>
                    </div>

                    <?php if ($error_msg): ?>
                        <div class="bg-red-950/50 border border-red-800 text-red-400 text-xs font-bold p-3 rounded-lg mb-4">⚠️ <?= $error_msg ?></div>
                    <?php endif; ?>
                    <?php if ($success_msg): ?>
                        <div class="bg-emerald-950/50 border border-emerald-800 text-emerald-400 text-xs font-bold p-3 rounded-lg mb-4">✅ <?= $success_msg ?></div>
                    <?php endif; ?>

                    <form action="portal_official.php" method="POST" enctype="multipart/form-data" class="space-y-4">
                        <input type="hidden" name="action" value="tambah_massal">
                        
                        <div class="overflow-x-auto w-full">
                            <table class="w-full text-left min-w-[700px]">
                                <thead>
                                    <tr class="text-[10px] text-gray-400 font-bold uppercase tracking-widest border-b border-border_dark">
                                        <th class="pb-3 w-5/12 pr-2">NAMA LENGKAP (SESUAI KTP)</th>
                                        <th class="pb-3 w-3/12 pr-2">POSISI / JABATAN</th>
                                        <th class="pb-3 w-3/12 pr-2">FOTO PROFIL</th>
                                        <th class="pb-3 text-center w-1/12">HAPUS</th>
                                    </tr>
                                </thead>
                                <tbody id="tbodyOfficial" class="divide-y divide-border_dark/50">
                                    <!-- Baris Pertama -->
                                    <tr class="official-row">
                                        <td class="py-3 pr-2">
                                            <input type="text" name="nama[]" required placeholder="Ketik nama lengkap..." class="w-full bg-bg_dark border border-border_dark rounded-lg px-3 py-2 text-xs text-white uppercase focus:outline-none focus:border-kempo_red font-bold">
                                        </td>
                                        <td class="py-3 pr-2">
                                            <select name="jabatan[]" required class="w-full bg-bg_dark border border-border_dark rounded-lg px-3 py-2 text-xs text-white uppercase focus:outline-none focus:border-kempo_red font-bold">
                                                <option value="MANAJER TIM">MANAJER TIM</option>
                                                <option value="PELATIH UTAMA">PELATIH </option>
                                                <option value="ASISTEN PELATIH">ASISTEN PELATIH</option>
                                                <option value="OFFICIAL UMUM">OFFICIAL </option>
                                               
                                            </select>
                                        </td>
                                        <td class="py-3 pr-2">
    <input type="file" name="foto_profil[]" accept="image/*" class="w-full bg-slate-800 border border-slate-600 rounded-lg text-white file:mr-2 file:py-1.5 file:px-3 file:rounded-md file:border-0 file:text-[10px] file:font-bold file:bg-sky-600 hover:file:bg-sky-500 file:text-white cursor-pointer text-[10px] shadow-sm transition">
</td>
                                        <td class="py-3 text-center">
                                            <button type="button" class="btnHapusBaris text-red-500 hover:text-red-400 text-lg font-bold opacity-50 cursor-not-allowed" disabled title="Hapus Baris">&times;</button>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <!-- Tombol Tambah Baris & Simpan -->
                        <div class="flex flex-col sm:flex-row justify-between items-center gap-4 mt-4 pt-4 border-t border-border_dark">
                            <button type="button" id="btnTambahBaris" class="w-full sm:w-auto bg-gray-800 hover:bg-gray-700 text-sky-400 font-bold text-xs py-2.5 px-5 rounded-lg shadow uppercase tracking-wider transition border border-border_dark flex items-center justify-center gap-2">
                                <span class="text-lg leading-none">+</span> TAMBAH BARIS
                            </button>
                            
                            <button type="submit" class="w-full sm:w-auto bg-emerald-600 hover:bg-emerald-500 text-white font-black text-xs py-3 px-8 rounded-lg shadow-lg uppercase tracking-wider transition">
                                SIMPAN SEMUA DATA
                            </button>
                        </div>
                    </form>
                </div>

                <!-- BLOK BAWAH: SENARAI OFFICIAL -->
                <div class="bg-card_dark border border-border_dark rounded-2xl p-6 shadow-xl w-full">
                    <div class="flex justify-between items-end border-b border-border_dark pb-3 mb-6">
                        <div>
                            <h3 class="text-sm font-black text-white uppercase tracking-wider">OFFICIAL TERDAFTAR</h3>
                            <p class="text-xs text-gray-400 mt-1">Senarai pengurus dan pegawai yang sah untuk kontinjen anda.</p>
                        </div>
                        <div class="bg-bg_dark text-amber-400 border border-border_dark text-xs font-black px-3 py-1.5 rounded-lg">
                            TOTAL: <?= count($daftar_official_saya) ?> ORANG
                        </div>
                    </div>

                    <?php if (count($daftar_official_saya) > 0): ?>
                        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                            <?php foreach ($daftar_official_saya as $off): 
                                $foto = !empty($off['foto_profil']) ? htmlspecialchars($off['foto_profil']) : 'https://ui-avatars.com/api/?name='.urlencode($off['nama']).'&background=random';
                            ?>
                                <div class="bg-bg_dark border border-border_dark rounded-xl p-4 flex gap-4 relative overflow-hidden group hover:border-gray-600 transition">
                                    <img src="<?= $foto ?>" class="w-16 h-20 object-cover rounded bg-gray-800 border border-border_dark" alt="Foto">
                                    <div class="flex-1 flex flex-col justify-center">
                                        <h4 class="text-xs font-black text-white uppercase truncate" title="<?= htmlspecialchars($off['nama']) ?>"><?= htmlspecialchars($off['nama']) ?></h4>
                                        <p class="text-[10px] font-bold text-kempo_red uppercase tracking-widest mb-1.5"><?= htmlspecialchars($off['jabatan']) ?></p>
                                        
                                        <div class="bg-gray-800 border border-border_dark px-2 py-0.5 rounded inline-block self-start">
                                            <p class="text-[9px] font-mono font-bold text-gray-300"><?= htmlspecialchars($off['kode_barcode']) ?></p>
                                        </div>
                                    </div>
                                    <a href="portal_official.php?action=hapus&id=<?= $off['id'] ?>" onclick="return confirm('Apakah Anda yakin ingin membuang data official ini?')" class="absolute top-2 right-2 bg-red-900/80 hover:bg-red-600 text-white w-6 h-6 rounded flex items-center justify-center opacity-0 group-hover:opacity-100 transition-opacity">
                                        &times;
                                    </a>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-12 border-2 border-dashed border-border_dark rounded-xl">
                            <span class="text-4xl mb-3 block">👥</span>
                            <p class="text-sm text-gray-400 font-medium">Belum ada Manajer atau Official yang didaftarkan.</p>
                        </div>
                    <?php endif; ?>
                </div>

            </div>
        <?php endif; ?>
    </main>

    <!-- Skrip Dinamis Tambah/Hapus Baris Tabel -->
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const tbody = document.getElementById('tbodyOfficial');
            const btnTambah = document.getElementById('btnTambahBaris');

            // Fungsi kemas kini butang hapus (baris terakhir tak boleh dihapus)
            function updateDeleteButtons() {
                if(!tbody) return;
                const rows = tbody.querySelectorAll('.official-row');
                rows.forEach((row, index) => {
                    const btnHapus = row.querySelector('.btnHapusBaris');
                    if (rows.length === 1) {
                        btnHapus.disabled = true;
                        btnHapus.classList.add('opacity-50', 'cursor-not-allowed');
                    } else {
                        btnHapus.disabled = false;
                        btnHapus.classList.remove('opacity-50', 'cursor-not-allowed');
                    }
                });
            }

            // Aksi Tambah Baris
            if (btnTambah && tbody) {
                btnTambah.addEventListener('click', () => {
                    const firstRow = tbody.querySelector('.official-row');
                    const newRow = firstRow.cloneNode(true);

                    // Reset nilai dalam baris baru
                    newRow.querySelector('input[type="text"]').value = '';
                    newRow.querySelector('input[type="file"]').value = '';
                    newRow.querySelector('select').selectedIndex = 0;

                    // Berikan fungsi hapus pada butang di baris baru
                    newRow.querySelector('.btnHapusBaris').addEventListener('click', function() {
                        newRow.remove();
                        updateDeleteButtons();
                    });

                    tbody.appendChild(newRow);
                    updateDeleteButtons();
                });
            }

            // Beri aksi hapus pada butang baris pertama (jika lebih dari 1 baris)
            const initialHapusBtn = document.querySelector('.btnHapusBaris');
            if (initialHapusBtn) {
                initialHapusBtn.addEventListener('click', function() {
                    if (tbody.querySelectorAll('.official-row').length > 1) {
                        this.closest('.official-row').remove();
                        updateDeleteButtons();
                    }
                });
            }
        });
    </script>
</body>
</html>