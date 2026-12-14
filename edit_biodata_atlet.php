<?php
// edit_biodata_atlet.php
session_start();
require_once 'config.php';

// Validasi Keamanan Sesi Kontingen
if (!isset($_SESSION['kontingen_logged_in']) || $_SESSION['kontingen_logged_in'] !== true) {
    header("Location: index.php");
    exit;
}

$kontingen_id = $_SESSION['kontingen_id'];
$atlet_id = $_GET['id'] ?? null;

if (!$atlet_id) {
    header("Location: database_atlet.php");
    exit;
}

// Ambil data atlet berdasarkan ID dan pastikan milik kontingen yang sedang login (mencegah IDOR)
try {
    $stmt = $pdo->prepare("SELECT * FROM atlet WHERE id = :id AND kontingen_id = :kid");
    $stmt->execute([':id' => $atlet_id, ':kid' => $kontingen_id]);
    $atlet = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$atlet) {
        $_SESSION['notif_pesan'] = "Data atlet tidak ditemukan atau Anda tidak memiliki hak akses.";
        $_SESSION['notif_tipe'] = "gagal";
        header("Location: database_atlet.php");
        exit;
    }
} catch (PDOException $e) {
    header("Location: database_atlet.php");
    exit;
}

// Proses form update ketika disubmit
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nama_lengkap    = trim($_POST['nama_lengkap'] ?? '');
    $asal_dojo       = trim($_POST['asal_dojo'] ?? '');
    $jenis_kelamin   = trim($_POST['jenis_kelamin'] ?? '');
    $tingkatan_sabuk = trim($_POST['tingkatan_sabuk'] ?? '');

    if (empty($nama_lengkap) || empty($jenis_kelamin)) {
        $error_msg = "Nama lengkap dan jenis kelamin wajib diisi.";
    } else {
        try {
            $stmt_update = $pdo->prepare("
                UPDATE atlet 
                SET nama_lengkap = :nama, 
                    asal_dojo = :dojo, 
                    jenis_kelamin = :jk, 
                    tingkatan_sabuk = :sabuk 
                WHERE id = :id AND kontingen_id = :kid
            ");
            $stmt_update->execute([
                ':nama'   => $nama_lengkap,
                ':dojo'   => $asal_dojo,
                ':jk'     => $jenis_kelamin,
                ':sabuk'  => $tingkatan_sabuk,
                ':id'     => $atlet_id,
                ':kid'    => $kontingen_id
            ]);

            $_SESSION['notif_pesan'] = "Biodata kenshi " . htmlspecialchars($nama_lengkap) . " berhasil diperbarui.";
            $_SESSION['notif_tipe']  = "sukses";

            header("Location: database_atlet.php");
            exit;
        } catch (PDOException $e) {
            $error_msg = "Terjadi kesalahan database: " . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Biodata Kenshi - <?= htmlspecialchars($atlet['nama_lengkap']); ?></title>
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
<body class="bg-pagebg font-sans text-gray-300 min-h-screen p-6 sm:p-10">
    <div class="max-w-2xl mx-auto space-y-8">
        
        <!-- Header -->
        <div class="flex justify-between items-center border-b border-bordergray pb-6">
            <div>
                <span class="text-xs font-bold text-amber-500 uppercase tracking-widest bg-amber-950/40 border border-amber-900 px-3 py-1 rounded-full">Form Manajemen Atlet</span>
                <h1 class="text-2xl font-extrabold text-white tracking-wide mt-2">Edit Biodata Kenshi</h1>
            </div>
            <a href="database_atlet.php" class="bg-cardbg border border-bordergray hover:bg-bordergray text-gray-300 text-xs font-semibold py-2.5 px-4 rounded-xl transition-colors">&larr; Kembali</a>
        </div>

        <?php if(isset($error_msg)): ?>
            <div class="p-4 rounded-xl text-sm font-medium border bg-red-900/30 border-red-800 text-red-400">
                <?= htmlspecialchars($error_msg); ?>
            </div>
        <?php endif; ?>

        <!-- Form Edit -->
        <form action="" method="POST" class="bg-cardbg border border-bordergray rounded-2xl p-6 sm:p-8 shadow-xl space-y-6">
            
            <div>
                <label class="block text-xs font-bold text-gray-400 uppercase tracking-wider mb-2">Nama Lengkap Kenshi</label>
                <input type="text" name="nama_lengkap" value="<?= htmlspecialchars($atlet['nama_lengkap']); ?>" required class="w-full bg-inputbg border border-bordergray rounded-xl px-4 py-3 text-sm text-white focus:outline-none focus:border-red-500 transition-colors uppercase">
            </div>

            <div>
                <label class="block text-xs font-bold text-gray-400 uppercase tracking-wider mb-2">Asal Dojo / Cabang</label>
                <input type="text" name="asal_dojo" value="<?= htmlspecialchars($atlet['asal_dojo']); ?>" class="w-full bg-inputbg border border-bordergray rounded-xl px-4 py-3 text-sm text-white focus:outline-none focus:border-red-500 transition-colors uppercase">
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-6">
                <div>
                    <label class="block text-xs font-bold text-gray-400 uppercase tracking-wider mb-2">Jenis Kelamin</label>
                    <select name="jenis_kelamin" required class="w-full bg-inputbg border border-bordergray rounded-xl px-4 py-3 text-sm text-white focus:outline-none focus:border-red-500 transition-colors">
                        <option value="Putra" <?= ($atlet['jenis_kelamin'] == 'Putra' || $atlet['jenis_kelamin'] == 'L') ? 'selected' : ''; ?>>Putra (L)</option>
                        <option value="Putri" <?= ($atlet['jenis_kelamin'] == 'Putri' || $atlet['jenis_kelamin'] == 'P') ? 'selected' : ''; ?>>Putri (P)</option>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-bold text-gray-400 uppercase tracking-wider mb-2">Tingkatan Sabuk (Kyu / Dan)</label>
                    <input type="text" name="tingkatan_sabuk" value="<?= htmlspecialchars($atlet['tingkatan_sabuk']); ?>" placeholder="Contoh: Kyu 1 / Dan 1" class="w-full bg-inputbg border border-bordergray rounded-xl px-4 py-3 text-sm text-white focus:outline-none focus:border-red-500 transition-colors">
                </div>
            </div>

            <div class="pt-4 flex justify-end gap-3 border-t border-bordergray">
                <a href="database_atlet.php" class="bg-inputbg border border-bordergray hover:bg-bordergray text-gray-300 text-xs font-bold py-3 px-6 rounded-xl transition-colors uppercase">Batal</a>
                <button type="submit" class="bg-kempo_red hover:bg-kempo_red_hover text-white text-xs font-bold py-3 px-6 rounded-xl transition-all shadow-lg shadow-red-900/30 uppercase tracking-wider">Simpan Perubahan</button>
            </div>

        </form>

    </div>
</body>
</html>