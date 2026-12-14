<?php
// panitera.php
error_reporting(E_ALL);
ini_set('display_errors', 1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (file_exists('config.php')) {
    require_once 'config.php';
}

$jumlah_court = 4; // Default jika konfigurasi belum termuat
if (isset($pdo) && $pdo instanceof PDO) {
    try {
        $stmt = $pdo->query("SELECT jumlah_court FROM config_jadwal WHERE id = 1");
        $res = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($res && !empty($res['jumlah_court'])) {
            $jumlah_court = (int)$res['jumlah_court'];
        }
    } catch (Exception $e) {}
}

$error_msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = trim($_POST['password'] ?? '');

    // Validasi format tatami{nomor} menggunakan regex
    if (preg_match('/^tatami(\d+)$/i', $password, $matches)) {
        $court_num = (int)$matches[1];

        if ($court_num >= 1 && $court_num <= $jumlah_court) {
            // V2: session Panitera authoritative.
            // Simpan dua key untuk kompatibilitas seluruh modul lama/baru.
            session_regenerate_id(true);

            $_SESSION['panitera_logged_in'] = true;
            $_SESSION['court'] = $court_num;
            $_SESSION['court_id'] = $court_num;

            // Bersihkan context Court lama yang berpotensi tertinggal.
            $_SESSION['panitera_court_locked'] = $court_num;

            // Gunakan court_id agar konsisten dengan input_penilaian.php.
            header("Location: input_penilaian.php?court_id=" . $court_num);
            exit;
        } else {
            $error_msg = "Nomor Tatami / Court tidak terdaftar (Tersedia Court 1 s.d. $jumlah_court).";
        }
    } else {
        $error_msg = "Password salah. Gunakan format tatami1, tatami2, dst.";
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login Panitera - Shorinji Kempo</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: { sans: ['Inter', 'sans-serif'] },
                    colors: {
                        pagebg: '#070b14', cardbg: '#131d2c',
                        inputbg: '#090e18', bordergray: '#263448', kempo_red: '#dc2626'
                    }
                }
            }
        }
    </script>
</head>
<body class="bg-pagebg font-sans text-gray-300 min-h-screen flex items-center justify-center p-4">
    <div class="w-full max-w-md bg-cardbg border border-bordergray rounded-2xl p-6 sm:p-8 shadow-2xl">
        <div class="text-center mb-6">
            <div class="inline-flex items-center justify-center w-12 h-12 rounded-xl bg-red-950/60 border border-red-900/50 text-red-400 text-xl font-bold mb-3 shadow-inner">
                🥋
            </div>
            <h1 class="text-xl font-extrabold text-white tracking-wide">Portal Panitera Tatami</h1>
            <p class="text-xs text-gray-400 mt-1">Masukkan password tatami untuk mengakses lembar penilaian khusus court.</p>
        </div>

        <?php if (!empty($error_msg)): ?>
            <div class="bg-red-950/50 border border-red-600/60 text-red-300 px-4 py-3 rounded-xl text-xs font-semibold mb-5 flex items-center gap-2 shadow-md">
                <span>❌</span> <?= htmlspecialchars($error_msg); ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="panitera.php" class="space-y-4">
            <div>
                <label class="block text-xs font-bold text-gray-400 uppercase tracking-wider mb-2">Password Tatami</label>
                <input type="password" name="password" placeholder="Contoh: tatami1, tatami2" required autofocus
                       class="w-full bg-inputbg border border-bordergray rounded-xl px-4 py-3 text-sm text-white focus:outline-none focus:border-kempo_red transition">
            </div>
            <button type="submit" class="w-full bg-kempo_red hover:bg-red-700 active:scale-95 text-white text-xs sm:text-sm font-extrabold py-3.5 px-4 rounded-xl transition shadow-lg shadow-red-950/30 uppercase tracking-wider cursor-pointer">
                Masuk Tatami
            </button>
        </form>

        <div class="text-center mt-6 pt-4 border-t border-bordergray/50">
            <a href="login_admin.php" class="text-xs text-gray-400 hover:text-white transition">← Kembali ke Login Admin</a>
        </div>
    </div>
</body>
</html>
