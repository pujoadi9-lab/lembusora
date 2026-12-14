<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "<pre style='font-family:monospace;background:#111;color:#0f0;padding:20px;font-size:14px'>";
echo "=== DIAGNOSA MASSKENSHI ===\n\n";

echo "[1] PHP Version : " . PHP_VERSION . "\n";
echo "[2] PDO MySQL   : " . (extension_loaded('pdo_mysql') ? '✅' : '❌') . "\n\n";

echo "[3] File penting:\n";
foreach (['config.php','auth_check.php','sidebar.php','login_admin.php','dashboard_admin.php'] as $f) {
    echo "    " . (file_exists(__DIR__.'/'.$f) ? '✅' : '❌') . "  $f\n";
}

echo "\n[4] Tes host 'localhost'...\n";
try {
    $pdo1 = new PDO("mysql:host=localhost;dbname=perkemij_masskenshi;charset=utf8mb4", "perkemij", "dodolpesawat");
    echo "    ✅ localhost OK. Server: " . $pdo1->getAttribute(PDO::ATTR_SERVER_VERSION) . "\n";
    $pdo = $pdo1;
} catch (\Throwable $e) {
    echo "    ❌ localhost GAGAL: " . $e->getMessage() . "\n";
}

echo "\n[5] Tes host 'perkemijateng.com'...\n";
try {
    $pdo2 = new PDO("mysql:host=perkemijateng.com;dbname=perkemij_masskenshi;charset=utf8mb4", "perkemij", "dodolpesawat");
    echo "    ✅ domain OK\n";
} catch (\Throwable $e) {
    echo "    ❌ domain GAGAL: " . $e->getMessage() . "\n";
}

echo "\n[6] Cek tabel (via koneksi yang berhasil):\n";
if (isset($pdo)) {
    foreach (['kontingen','atlet','master_kelas','pemetaan_by_name','admin'] as $t) {
        try {
            $n = $pdo->query("SELECT COUNT(*) FROM `$t`")->fetchColumn();
            echo "    ✅ $t → $n baris\n";
        } catch (\Throwable $e) {
            echo "    ❌ $t → " . $e->getMessage() . "\n";
        }
    }
}

echo "\n[7] Session admin:\n";
echo "    admin_logged_in = " . var_export($_SESSION['admin_logged_in'] ?? null, true) . "\n";

echo "\n=== SELESAI ===\n";
echo "</pre>";