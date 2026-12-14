<?php
// panel_inspektur.php
session_start();

// =========================================================================
// 1. DEFENSIVE PROGRAMMING: Pengecekan Library Composer
// =========================================================================
$composer_installed = file_exists(__DIR__ . '/vendor/autoload.php');
$pusher = null;

if ($composer_installed) {
    require __DIR__ . '/vendor/autoload.php';
    
    // Konfigurasi Kredensial Pusher Anda (Dapatkan di dashboard Pusher)
    // TODO: Ganti dengan kredensial asli Anda sebelum deployment
    $options = array(
        'cluster' => 'ap1',
        'useTLS' => true
    );
    try {
        $pusher = new Pusher\Pusher(
            'YOUR_APP_KEY',
            'YOUR_APP_SECRET',
            'YOUR_APP_ID',
            $options
        );
    } catch (Exception $e) {
        $pusher = null; // Failsafe jika kredensial salah
    }
}

// =========================================================================
// 2. PENANGANAN REQUEST API DARI FRONTEND
// =========================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'broadcast_partai') {
    header('Content-Type: application/json');
    
    if (!$composer_installed || !$pusher) {
        echo json_encode(['status' => 'error', 'message' => 'Sistem WebSocket (Pusher) belum terinstal atau tidak terkonfigurasi.']);
        exit;
    }

    $data_partai = [
        'id_partai' => $_POST['id_partai'],
        'kategori'  => $_POST['kategori'],
        'no_undi'   => $_POST['no_undi'],
        'nama_kenshi' => $_POST['nama_kenshi'],
        'kontingen' => $_POST['kontingen'],
        'timestamp' => time()
    ];

    try {
        // Trigger event 'partai-baru' ke channel 'matras-1'
        $pusher->trigger('matras-1', 'partai-baru', $data_partai);
        echo json_encode(['status' => 'success', 'message' => 'Data berhasil di-broadcast ke perangkat Wasit', 'data' => $data_partai]);
    } catch (Exception $e) {
        echo json_encode(['status' => 'error', 'message' => 'Gagal menghubungi server WebSocket: ' . $e->getMessage()]);
    }
    exit;
}

// =========================================================================
// 3. SIMULASI DATA ANTREAN PERTANDINGAN
// =========================================================================
$antrean_partai = [
    ['id' => 'E-101', 'kategori' => 'Embu Tandoku Usia 14-15 Tahun Putra', 'no_undi' => '05', 'nama' => 'Ahmad Dahlan', 'dojo' => 'Pemuda Bangsa'],
    ['id' => 'E-102', 'kategori' => 'Embu Tandoku Usia 14-15 Tahun Putra', 'no_undi' => '06', 'nama' => 'Budi Santoso', 'dojo' => 'Dojo Undip'],
    ['id' => 'E-103', 'kategori' => 'Embu Tandoku Usia 14-15 Tahun Putra', 'no_undi' => '07', 'nama' => 'Fajar Ramadhan', 'dojo' => 'UNNES']
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panel Inspektur Pertandingan - Piala Tugu Muda Cup</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;800;900&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = { theme: { extend: { fontFamily: { sans: ['Inter', 'sans-serif'] }, colors: { kempo_bg: '#0f172a', kempo_card: '#1e293b', kempo_green: '#10b981', kempo_blue: '#3b82f6' } } } }
    </script>
</head>
<body class="bg-kempo_bg font-sans text-gray-200 p-4 md:p-8 min-h-screen">
    
    <div class="max-w-6xl mx-auto">
        
        <!-- HEADER -->
        <div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-8 border-b border-slate-700 pb-5 gap-4">
            <div>
                <div class="flex items-center gap-3 mb-1">
                    <span class="bg-kempo_blue text-white text-[10px] font-black px-2 py-1 rounded uppercase tracking-widest shadow">ADMIN MEJA</span>
                    <h1 class="text-2xl font-black text-white uppercase tracking-wider">Kontrol Matras 1 (Embu)</h1>
                </div>
                <p class="text-sm text-gray-400">Inspektur Pertandingan: Dashboard Sinkronisasi Wasit Kosei</p>
            </div>
            
            <?php if ($composer_installed): ?>
                <div class="bg-green-900/30 text-green-400 border border-green-800 px-4 py-2.5 rounded-lg text-sm font-bold flex items-center gap-2 shadow-lg">
                    <span class="w-2.5 h-2.5 bg-green-500 rounded-full animate-pulse"></span> WebSocket Aktif
                </div>
            <?php else: ?>
                <div class="bg-red-900/30 text-red-400 border border-red-800 px-4 py-2.5 rounded-lg text-sm font-bold flex items-center gap-2 shadow-lg">
                    <span class="w-2.5 h-2.5 bg-red-500 rounded-full"></span> WebSocket Offline
                </div>
            <?php endif; ?>
        </div>

        <!-- NOTIFIKASI ERROR COMPOSER (Akan muncul jika library Pusher belum diinstal) -->
        <?php if (!$composer_installed): ?>
        <div class="bg-amber-900/20 border-l-4 border-amber-500 p-5 rounded-r-xl mb-8 shadow-lg flex items-start gap-4">
            <div class="text-3xl">⚠️</div>
            <div>
                <h3 class="text-amber-400 font-bold text-lg mb-1">Sistem Real-Time (WebSocket) Belum Terkonfigurasi</h3>
                <p class="text-sm text-gray-300 leading-relaxed">
                    Sistem mendeteksi bahwa berkas <code class="bg-slate-800 px-1.5 py-0.5 rounded text-amber-300">vendor/autoload.php</code> tidak ditemukan. Anda belum menginstal library Pusher PHP SDK.
                    Untuk mengaktifkan fitur sinkronisasi otomatis ke HP wasit, silakan buka Command Prompt di folder <code class="bg-slate-800 px-1.5 py-0.5 rounded text-amber-300">C:\xampp\htdocs\kejuaraan-kempo</code> lalu jalankan perintah: 
                    <br><code class="inline-block bg-[#0f172a] border border-slate-700 px-3 py-1.5 rounded text-green-400 mt-2 font-mono text-xs">composer require pusher/pusher-php-server</code>
                </p>
            </div>
        </div>
        <?php endif; ?>

        <!-- TABEL ANTREAN PARTAI -->
        <div class="bg-kempo_card border border-slate-700 rounded-xl overflow-hidden shadow-2xl">
            <div class="p-5 border-b border-slate-700 bg-slate-800/50 flex justify-between items-center">
                <h2 class="text-sm font-bold text-white uppercase tracking-wider">Antrean Tampil Embu</h2>
                <span class="text-xs font-semibold text-gray-400 bg-slate-900 px-3 py-1 rounded-full border border-slate-700"><?= count($antrean_partai) ?> Partai Tersedia</span>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm whitespace-nowrap">
                    <thead class="bg-slate-900 text-gray-400 uppercase text-[10px] tracking-widest border-b border-slate-700">
                        <tr>
                            <th class="px-6 py-4">No Undi</th>
                            <th class="px-6 py-4">Data Kenshi / Regu</th>
                            <th class="px-6 py-4">Dojo / Kontingen</th>
                            <th class="px-6 py-4 text-center">Sinkronisasi Wasit</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-700">
                        <?php foreach($antrean_partai as $partai): ?>
                        <tr class="hover:bg-slate-800/50 transition-colors" id="row-<?= $partai['id'] ?>">
                            <td class="px-6 py-4">
                                <span class="text-2xl font-black text-kempo_red"><?= $partai['no_undi'] ?></span>
                            </td>
                            <td class="px-6 py-4">
                                <div class="font-bold text-white text-base mb-0.5"><?= htmlspecialchars($partai['nama']) ?></div>
                                <div class="text-[10px] text-gray-500 uppercase tracking-wider font-semibold"><?= htmlspecialchars($partai['kategori']) ?></div>
                            </td>
                            <td class="px-6 py-4 font-semibold text-gray-300">
                                <?= htmlspecialchars($partai['dojo']) ?>
                            </td>
                            <td class="px-6 py-4 text-center">
                                <button onclick='broadcastPartai(<?= json_encode($partai) ?>)' class="bg-kempo_blue hover:bg-blue-500 active:scale-95 text-white text-xs font-bold py-3 px-6 rounded-lg transition-all shadow-lg flex items-center justify-center gap-2 mx-auto">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"></path></svg>
                                    PANGGIL & MULAI
                                </button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

    </div>

    <!-- SCRIPT LOGIKA API -->
    <script>
        function broadcastPartai(partai) {
            if(!confirm(`PANGGIL KE MATRAS:\nAnda yakin ingin memulai partai untuk ${partai.nama}?\n\nTindakan ini akan me-reset layar 5 perangkat Wasit secara otomatis.`)) return;

            // Efek Loading pada tombol
            const btn = event.currentTarget;
            const originalHtml = btn.innerHTML;
            btn.innerHTML = `<svg class="animate-spin h-4 w-4 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg> MENGIRIM...`;
            btn.disabled = true;

            let formData = new FormData();
            formData.append('action', 'broadcast_partai');
            formData.append('id_partai', partai.id);
            formData.append('kategori', partai.kategori);
            formData.append('no_undi', partai.no_undi);
            formData.append('nama_kenshi', partai.nama);
            formData.append('kontingen', partai.dojo);

            fetch('panel_inspektur.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                btn.innerHTML = originalHtml;
                btn.disabled = false;

                if(data.status === 'success') {
                    // Highlight baris tabel sebagai tanda partai sedang aktif
                    document.querySelectorAll('tbody tr').forEach(tr => tr.classList.remove('bg-blue-900/20', 'border-l-4', 'border-blue-500'));
                    const activeRow = document.getElementById(`row-${partai.id}`);
                    activeRow.classList.add('bg-blue-900/20', 'border-l-4', 'border-blue-500');
                    
                    alert('BERHASIL: Data telah tersinkronisasi ke perangkat Wasit.');
                } else {
                    alert('GAGAL: ' + data.message);
                }
            })
            .catch(error => {
                console.error('Error:', error);
                btn.innerHTML = originalHtml;
                btn.disabled = false;
                alert('Terjadi kesalahan jaringan saat mencoba sinkronisasi.');
            });
        }
    </script>
</body>
</html>