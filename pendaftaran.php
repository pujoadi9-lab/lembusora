<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pendaftaran Kontingen - Kejuaraan Kempo</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100 min-h-screen py-12 px-4 sm:px-6 lg:px-8 flex items-center justify-center">

    <div class="max-w-md w-full bg-white rounded-lg shadow-lg overflow-hidden">
        <div class="bg-red-700 py-4 px-6">
            <h2 class="text-2xl font-bold text-white text-center">Registrasi Kontingen</h2>
        </div>
        
        <!-- Menampilkan pesan notifikasi jika ada -->
        <?php if(isset($_GET['status']) && $_GET['status'] == 'sukses'): ?>
            <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded m-4 text-center">
                Pendaftaran berhasil! Tim verifikasi akan segera menghubungi Anda.
            </div>
        <?php elseif(isset($_GET['status']) && $_GET['status'] == 'gagal'): ?>
            <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded m-4 text-center">
                Terjadi kesalahan. Pastikan semua data terisi dengan benar.
            </div>
        <?php endif; ?>

        <form action="proses_daftar.php" method="POST" class="py-6 px-8 space-y-6">
            <div>
                <label class="block text-sm font-medium text-gray-700">Nama Kontingen / Dojo</label>
                <input type="text" name="nama_kontingen" required class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-red-500 focus:ring-red-500 sm:text-sm p-2 border" placeholder="Contoh: Dojo Universitas A">
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700">Nama Manager / Penanggung Jawab</label>
                <input type="text" name="penanggung_jawab" required class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-red-500 focus:ring-red-500 sm:text-sm p-2 border" placeholder="Nama Lengkap">
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700">Nomor WhatsApp Aktif</label>
                <input type="tel" name="no_whatsapp" required class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-red-500 focus:ring-red-500 sm:text-sm p-2 border" placeholder="081234567890">
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700">Email Resmi</label>
                <input type="email" name="email" required class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-red-500 focus:ring-red-500 sm:text-sm p-2 border" placeholder="email@kontingen.com">
            </div>

            <button type="submit" class="w-full flex justify-center py-2 px-4 border border-transparent rounded-md shadow-sm text-sm font-medium text-white bg-red-700 hover:bg-red-800 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-red-500 transition">
                Daftar Sekarang
            </button>
            
            <div class="text-center mt-4">
                <a href="index.php" class="text-sm text-red-600 hover:underline">Kembali ke Beranda</a>
            </div>
        </form>
    </div>

</body>
</html>