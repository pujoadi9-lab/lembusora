<?php
// index.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once 'config.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Ambil nama kejuaraan dan logo secara dinamis dari database
$nama_kejuaraan = getNamaKejuaraan($pdo);
$logo_kejuaraan = getLogoPath($pdo, 'logo_kejuaraan');

// Status pendaftaran kontingen baru. Default TUTUP jika konfigurasi belum tersedia.
$kontingen_baru_dibuka = false;
try {
    $stmt = $pdo->prepare("SELECT status_buka FROM pengaturan_pendaftaran WHERE tahap_key = 'kontingen_baru' LIMIT 1");
    $stmt->execute();
    $kontingen_baru_dibuka = ((int)$stmt->fetchColumn() === 1);
} catch (Throwable $e) {
    $kontingen_baru_dibuka = false;
}

$logo_kejuaraan_html = htmlspecialchars((string)$logo_kejuaraan, ENT_QUOTES, 'UTF-8');
$logo_kejuaraan_css  = str_replace(["\\", "'", "\r", "\n"], ["\\\\", "\\'", '', ''], (string)$logo_kejuaraan);
$pin_baru = $_SESSION['pendaftaran_kontingen_pin'] ?? null;
$nama_kontingen_baru = $_SESSION['pendaftaran_kontingen_nama'] ?? null;
unset($_SESSION['pendaftaran_kontingen_pin'], $_SESSION['pendaftaran_kontingen_nama']);
?>
<!DOCTYPE html>
<html lang="id" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($nama_kejuaraan); ?> - Portal Resmi Kejuaraan Shorinji Kempo</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: { sans: ['Inter', 'sans-serif'] },
                    colors: {
                        pagebg: '#0d0d0d', cardbg: '#161616', inputbg: '#080808',
                        bordergray: '#242424', kempo_red: '#dc2626', kempo_red_hover: '#b91c1c'
                    }
                }
            }
        }
    </script>
</head>
<body class="bg-pagebg font-sans text-gray-300 min-h-screen flex flex-col justify-between selection:bg-kempo_red selection:text-white antialiased">

    <!-- HEADER / NAVBAR -->
    <header class="w-full border-b border-bordergray/80 bg-cardbg/80 backdrop-blur-xl sticky top-0 z-50 px-4 sm:px-8 py-3.5 flex justify-between items-center shadow-lg">
        <div class="flex items-center gap-3.5">
            <img src="<?= $logo_kejuaraan_html; ?>?t=<?= time(); ?>" alt="Logo Kejuaraan" class="h-10 w-10 sm:h-11 sm:w-11 object-contain bg-inputbg p-1.5 rounded-xl border border-bordergray shrink-0 shadow-md">
            <div>
                <h1 class="text-white font-extrabold text-xs sm:text-sm tracking-wider uppercase whitespace-pre-line leading-snug"><?= htmlspecialchars($nama_kejuaraan); ?></h1>
                <p class="text-[10px] text-gray-400 font-medium">Shorinji Kempo Championship Management System.</p>
            </div>
        </div>
        <div>
            <a href="login_admin.php" class="bg-cardbg hover:bg-bordergray border border-bordergray text-gray-300 text-[10px] sm:text-xs font-bold py-2.5 px-4 sm:px-5 rounded-xl transition-all duration-200 whitespace-nowrap shadow-sm hover:border-gray-500">
                Login Panitia / Admin
            </a>
        </div>
    </header>

    <!-- KONTEN UTAMA / HERO SECTION DENGAN BACKGROUND LOGO -->
    <main class="flex-1 flex flex-col items-center justify-center px-4 sm:px-6 py-10 sm:py-16 w-full">
        
        <div class="w-full max-w-4xl mx-auto">
            
            <!-- Notifikasi Pesan Kesalahan / Sukses -->
            <?php if(isset($_SESSION['notif_pesan'])): ?>
                <div class="w-full mb-6 p-4 rounded-2xl text-xs sm:text-sm font-medium border shadow-lg backdrop-blur-md animate-fade-in <?= $_SESSION['notif_tipe'] == 'sukses' ? 'bg-green-950/40 border-green-800/60 text-green-400' : 'bg-red-950/40 border-red-800/60 text-red-400' ?>">
                    <?= htmlspecialchars($_SESSION['notif_pesan']); ?>
                </div>
                <?php unset($_SESSION['notif_pesan'], $_SESSION['notif_tipe']); ?>
            <?php endif; ?>

            <?php if ($pin_baru && $nama_kontingen_baru): ?>
                <div class="w-full mb-6 p-5 rounded-2xl border border-emerald-700/70 bg-emerald-950/45 shadow-xl">
                    <p class="text-[11px] uppercase tracking-widest font-bold text-emerald-400 mb-2">Pendaftaran Kontingen Berhasil</p>
                    <p class="text-sm text-gray-300">Kontingen: <strong class="text-white"><?= htmlspecialchars((string)$nama_kontingen_baru, ENT_QUOTES, 'UTF-8'); ?></strong></p>
                    <div class="mt-4 bg-black/40 border border-emerald-800 rounded-xl p-4 text-center">
                        <p class="text-[10px] text-gray-400 uppercase tracking-widest mb-1">PIN Akses Kontingen</p>
                        <p class="text-2xl sm:text-3xl font-black tracking-[0.25em] text-emerald-300 font-mono"><?= htmlspecialchars((string)$pin_baru, ENT_QUOTES, 'UTF-8'); ?></p>
                    </div>
                    <p class="text-[11px] text-amber-300 mt-3 text-center">Simpan PIN ini. Gunakan PIN tersebut pada form login di bawah untuk masuk ke Dashboard Kontingen.</p>
                </div>
            <?php endif; ?>

            <!-- CONTAINER UTAMA DENGAN BACKGROUND LOGO & LAPISAN MULTI-GRADIENT -->
            <div style="background-image: url('<?= $logo_kejuaraan_css; ?>?t=<?= time(); ?>');" class="relative bg-cover bg-center bg-no-repeat p-6 sm:p-14 lg:p-16 rounded-3xl border border-bordergray shadow-2xl overflow-hidden flex flex-col items-center text-center">
                
                <!-- Lapisan Gelap Transparan & Multi-Gradient untuk Kedalaman Visual -->
                <div class="absolute inset-0 bg-gradient-to-b from-pagebg/85 via-pagebg/70 to-pagebg/90 backdrop-blur-[2.5px] rounded-3xl"></div>
                
                <!-- Efek Ambient Cahaya Halus di Tengah -->
                <div class="absolute inset-0 bg-[radial-gradient(circle_at_center,rgba(220,38,38,0.06)_0%,transparent_75%)] pointer-events-none rounded-3xl"></div>

                <!-- ISI KONTEN DI ATAS BACKGROUND -->
                <div class="relative z-10 space-y-6 sm:space-y-8 w-full max-w-2xl flex flex-col items-center">
                    
                    <div class="inline-flex items-center gap-2 bg-red-950/60 border border-red-900/60 text-red-400 text-[11px] sm:text-xs font-bold uppercase tracking-widest px-4 py-1.5 rounded-full shadow-inner">
                        <span class="w-2 h-2 rounded-full bg-kempo_red animate-pulse"></span>
                        MASS KENSHI
                    </div>

                    <div class="space-y-3.5 w-full">
                        <h1 class="text-3xl sm:text-5xl lg:text-6xl font-black text-white tracking-tight leading-[1.15] drop-shadow-md">
                            Selamat Datang di <br>
                            <span class="text-kempo_red whitespace-pre-line block mt-2"><?= htmlspecialchars($nama_kejuaraan); ?></span>
                        </h1>
                        <p class="text-xs sm:text-base text-gray-300 max-w-lg mx-auto leading-relaxed font-normal drop-shadow">
                            Portal terpadu manajemen pendaftaran kontingen & verifikasi atlet.
                        </p>
                    </div>

                    <!-- FORM LOGIN KONTINGEN -->
                    <div class="w-full max-w-md pt-1">
                        <div class="bg-cardbg/95 backdrop-blur-xl border border-bordergray/90 p-6 sm:p-8 rounded-2xl shadow-2xl space-y-5 text-left relative overflow-hidden">
                            
                            <!-- Aksen Garis Atas Kartu -->
                            <div class="absolute top-0 left-0 right-0 h-[2px] bg-gradient-to-r from-transparent via-kempo_red/50 to-transparent"></div>

                            <div class="space-y-1">
                                <h3 class="text-xs font-bold text-gray-300 uppercase tracking-widest text-center">Akses Portal Kontingen / Dojo</h3>
                                <p class="text-[10px] text-gray-500 text-center">Masukkan PIN resmi kontingen Anda untuk melanjutkan</p>
                            </div>

                            <form action="proses_login_kontingen.php" method="POST" class="space-y-4">
                                <div class="space-y-2">
                                    <label class="block text-[11px] font-bold text-gray-400 uppercase tracking-wider">PIN Akses Kontingen</label>
                                    <input type="text" name="pin_akses" required placeholder="Masukkan PIN Kontingen..." class="w-full bg-inputbg border border-bordergray rounded-xl px-4 py-3.5 text-xs sm:text-sm text-center text-white placeholder-gray-600 focus:outline-none focus:border-red-500 focus:ring-2 focus:ring-red-500/20 font-mono tracking-widest uppercase transition-all">
                                </div>

                                <button type="submit" class="w-full bg-kempo_red hover:bg-kempo_red_hover active:scale-[0.99] text-white text-xs sm:text-sm font-extrabold py-3.5 px-6 rounded-xl transition-all duration-200 shadow-lg shadow-red-950/50 uppercase tracking-wider cursor-pointer">
                                    Masuk ke Dashboard Kontingen
                                </button>
                            </form>

                            <!-- <?php if ($kontingen_baru_dibuka): ?>
                                <div class="pt-4 border-t border-bordergray/80">
                                    <button type="button" id="btnDaftarKontingen" class="w-full bg-zinc-800 hover:bg-zinc-700 border border-zinc-700 text-white text-xs sm:text-sm font-extrabold py-3.5 px-6 rounded-xl transition uppercase tracking-wider">
                                        + Daftar Kontingen Baru
                                    </button> -->

                                    <form id="formDaftarKontingen" action="proses_daftar_kontingen.php" method="POST" class="hidden mt-4 space-y-3 bg-inputbg/70 border border-bordergray rounded-xl p-4">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)$_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                                        <input type="text" name="website" value="" tabindex="-1" autocomplete="off" class="hidden" aria-hidden="true">

                                        <div>
                                            <label class="block text-[10px] font-bold text-gray-400 uppercase mb-1.5">Nama Kontingen</label>
                                            <input type="text" name="nama_kontingen" maxlength="100" required autocomplete="organization"
                                                   class="w-full bg-black/40 border border-bordergray rounded-lg px-3.5 py-3 text-xs text-white uppercase"
                                                   placeholder="Contoh: KOTA SEMARANG">
                                        </div>

                                        <div>
                                            <label class="block text-[10px] font-bold text-gray-400 uppercase mb-1.5">Asal Pengkab / Pengkot</label>
                                            <input type="text" name="asal_pengkab" maxlength="100" required
                                                   class="w-full bg-black/40 border border-bordergray rounded-lg px-3.5 py-3 text-xs text-white uppercase"
                                                   placeholder="Contoh: PENGKOT PERKEMI SEMARANG">
                                        </div>

                                        <div>
                                            <label class="block text-[10px] font-bold text-gray-400 uppercase mb-1.5">Nama Penanggung Jawab</label>
                                            <input type="text" name="penanggung_jawab" maxlength="100" required autocomplete="name"
                                                   class="w-full bg-black/40 border border-bordergray rounded-lg px-3.5 py-3 text-xs text-white uppercase">
                                        </div>

                                        <div>
                                            <label class="block text-[10px] font-bold text-gray-400 uppercase mb-1.5">Nomor WhatsApp</label>
                                            <input type="tel" name="no_whatsapp" maxlength="20" required inputmode="tel" autocomplete="tel"
                                                   class="w-full bg-black/40 border border-bordergray rounded-lg px-3.5 py-3 text-xs text-white"
                                                   placeholder="08xxxxxxxxxx">
                                        </div>

                                        <button type="submit" class="w-full bg-emerald-700 hover:bg-emerald-600 text-white text-xs font-extrabold py-3.5 px-5 rounded-xl uppercase tracking-wider">
                                            Daftarkan Kontingen & Buat PIN
                                        </button>
                                        <p class="text-[10px] leading-relaxed text-gray-500 text-center">PIN akan ditampilkan setelah pendaftaran berhasil. Simpan PIN tersebut untuk login ke Dashboard Kontingen.</p>
                                    </form>
                                </div>
                            <?php else: ?>
                                <div class="pt-4 border-t border-bordergray/80 text-center">
                                    <p class="text-[10px] text-gray-500">Pendaftaran Kontingen Baru sedang ditutup oleh Panitia.</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                </div>

            </div>

        </div>

    </main>

    <!-- FOOTER -->
    <footer class="w-full border-t border-bordergray/80 py-6 px-4 text-center text-[10px] sm:text-xs text-yellow-500 bg-cardbg/50 backdrop-blur-md">
        &copy; <?= date('Y'); ?> Mass Kenshi. by Pujo Adi Pratikto & Katon Suryo Nugroho
    </footer>

    <script>
        const btnDaftarKontingen = document.getElementById('btnDaftarKontingen');
        const formDaftarKontingen = document.getElementById('formDaftarKontingen');
        if (btnDaftarKontingen && formDaftarKontingen) {
            btnDaftarKontingen.addEventListener('click', function () {
                formDaftarKontingen.classList.toggle('hidden');
                if (!formDaftarKontingen.classList.contains('hidden')) {
                    formDaftarKontingen.querySelector('input[name="nama_kontingen"]')?.focus();
                }
            });
        }
    </script>

</body>
</html>