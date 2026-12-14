<?php
// MASSKENSHI V67 EXTENDED EMBU POOL
/**
 * manajemen_kelas.php
 * MASSKENSHI V58
 *
 * Manajemen Kelas & Sistem Pertandingan
 * - Pengaturan pertandingan aktif sebagai default
 * - FOLLOW / OVERRIDE per kelas
 * - Snapshot Drawing
 * - Durasi aktif + override kelas
 * - Waktu Embu + denda
 * - Juara 3
 * - Status medali
 * - Import CSV
 * - Tambah masal
 */

require_once 'auth_check.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once 'config.php';
require_once __DIR__ . '/aturan_pool.php';
require_once __DIR__ . '/aturan_sistem_aktif.php';


/* =========================================================
 * VALIDASI LOGIN
 * ========================================================= */

if (
    !isset($_SESSION['admin_logged_in']) ||
    $_SESSION['admin_logged_in'] !== true
) {
    header('Location: login_admin.php');
    exit;
}


/* =========================================================
 * CSRF
 * ========================================================= */

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}


/* =========================================================
 * STRUKTUR DATABASE
 * =========================================================
 * V75: halaman operasional tidak lagi menjalankan CREATE/ALTER/INSERT schema.
 * Struktur disiapkan melalui installer/migrasi agar membuka halaman ini read-only.
 */

/* =========================================================
 * KONFIGURASI PERTANDINGAN AKTIF
 * ========================================================= */

$config_aturan_aktif =
    mkLoadAturanAktif($pdo);


/* =========================================================
 * MUTASI DATA
 * =========================================================
 * V75: seluruh tambah/edit/hapus diproses hanya oleh proses_manajemen_kelas.php.
 */

/* =========================================================
 * DEFAULT SISTEM
 * ========================================================= */

$sistem_default_config = [

    'Randori' =>
        'Sistem Gugur (Single Elimination)',

    'Embu' =>
        'Babak Penyisihan (Pool)'
];


try {

    $stmtConfig =
        $pdo->query("
            SELECT
                jenis_lomba,
                sistem_default

            FROM
                config_sistem_kejuaraan
        ");


    while (
        $rowConfig =
        $stmtConfig->fetch(PDO::FETCH_ASSOC)
    ) {

        $jenis =
            trim(
                (string)$rowConfig['jenis_lomba']
            );


        if (
            strcasecmp(
                $jenis,
                'Randori'
            ) === 0
        ) {

            $sistem_default_config['Randori'] =
                trim(
                    (string)$rowConfig['sistem_default']
                );

        }


        if (
            strcasecmp(
                $jenis,
                'Embu'
            ) === 0
        ) {

            $sistem_default_config['Embu'] =
                trim(
                    (string)$rowConfig['sistem_default']
                );

        }

    }

} catch (Throwable $e) {
}


/* =========================================================
 * V58 DEFAULT AUTHORITATIVE
 * ========================================================= */

try {

    $sistem_default_config['Randori'] =
        mkV58GetRandoriDefault($pdo);


    if (
        mkV58GetEmbuMode($pdo)
        ===
        'MANUAL'
    ) {

        $sistem_default_config['Embu'] =
            mkV58GetEmbuManualDefault($pdo);

    } else {

        $sistem_default_config['Embu'] =
            'Babak 1 Babak 2 (Non Pool)';

    }

} catch (Throwable $e) {
}


/* =========================================================
 * DAFTAR KELAS
 * ========================================================= */

try {

    $stmtKelas =
        $pdo->query("
            SELECT *
            FROM master_kelas

            ORDER BY
                jenis_lomba ASC,
                kelompok_tanding ASC,
                nama_kategori ASC
        ");


    $daftar_kelas =
        $stmtKelas->fetchAll(
            PDO::FETCH_ASSOC
        );


} catch (Throwable $e) {

    $daftar_kelas = [];

}


/* =========================================================
 * PILIHAN KELOMPOK
 * ========================================================= */

$pilihan_kelompok = [

    "RANDORI PUTRA",
    "RANDORI PUTRI",

    "EMBU TANDOKU PUTRA",
    "EMBU TANDOKU PUTRI",

    "EMBU BERPASANGAN PUTRA",
    "EMBU BERPASANGAN PUTRI",
    "EMBU BERPASANGAN CAMPURAN",

    "EMBU BEREGU PUTRA",
    "EMBU BEREGU PUTRI",
    "EMBU BEREGU CAMPURAN"

];

?>
<!DOCTYPE html>

<html lang="id">

<head>

<meta charset="UTF-8">

<meta
    name="viewport"
    content="width=device-width, initial-scale=1.0"
>

<title>
    Manajemen Kelas & Sistem Pertandingan
</title>


<link
    href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap"
    rel="stylesheet"
>


<script src="https://cdn.tailwindcss.com"></script>


<script>

tailwind.config = {

    theme: {

        extend: {

            fontFamily: {
                sans: ['Inter', 'sans-serif']
            },

            colors: {

                adminbg: '#0f172a',

                cardbg: '#1e293b',

                inputbg: '#0f172a',

                bordergray: '#334155',

                kempo_red: '#b91c1c',

                kempo_red_hover: '#991b1b'
            }
        }
    }
};

</script>

</head>


<body
class="bg-adminbg font-sans text-gray-300 min-h-screen flex flex-col md:flex-row overflow-x-hidden"
>


<!-- =======================================================
     HEADER MOBILE
======================================================== -->

<header
class="md:hidden bg-cardbg border-b border-bordergray px-4 py-3 flex items-center justify-between sticky top-0 z-40"
>

    <div class="flex items-center gap-3">

        <button
        id="mobile-menu-btn"
        class="text-gray-300 hover:text-white focus:outline-none p-1.5 rounded-xl bg-adminbg border border-bordergray"
        >

            ☰

        </button>


        <span
        class="font-bold text-white text-sm tracking-wide"
        >
            KELAS & SISTEM
        </span>

    </div>


    <div
    class="bg-red-950/40 text-red-400 border border-red-900/50 text-[10px] font-bold px-2.5 py-1 rounded-full"
    >
        PANITIA
    </div>

</header>



<!-- =======================================================
     SIDEBAR
======================================================== -->

<div
id="sidebar-container"
class="fixed inset-y-0 left-0 z-50 transform -translate-x-full md:translate-x-0 transition-transform duration-300 ease-in-out md:static"
>

    <?php include 'sidebar.php'; ?>

</div>


<div
id="sidebar-backdrop"
class="fixed inset-0 bg-black/60 z-40 hidden md:hidden backdrop-blur-sm transition-opacity"
></div>



<!-- =======================================================
     MAIN
======================================================== -->

<main
class="flex-1 p-4 sm:p-6 md:p-8 overflow-y-auto space-y-6 md:space-y-8 w-full max-w-full"
>


<!-- =======================================================
     JUDUL
======================================================== -->

<div
class="flex flex-col lg:flex-row justify-between items-start lg:items-center border-b border-bordergray pb-6 gap-4"
>

    <div>

        <h1
        class="text-xl sm:text-2xl font-black text-white tracking-wide"
        >
            Manajemen Kelas & Sistem Pertandingan
        </h1>


        <p
        class="text-gray-400 text-xs mt-1"
        >
            Kelola kelas, sistem pertandingan,
            durasi, aturan podium, medali
            dan impor data kelas.
        </p>

    </div>


    <div
    class="flex items-center gap-3 w-full lg:w-auto"
    >

        <button
        type="button"
        id="btnImportModal"
        class="w-full lg:w-auto bg-emerald-700 hover:bg-emerald-600 text-white text-xs font-bold py-3 px-4 rounded-xl transition shadow-lg flex items-center justify-center gap-2 uppercase tracking-wider"
        >

            ↑ IMPORT KELAS (CSV)

        </button>

    </div>

</div>



<!-- =======================================================
     NOTIFIKASI
======================================================== -->

<?php if (isset($_SESSION['notif_pesan'])): ?>

<div
class="p-4 rounded-xl text-xs sm:text-sm font-medium border
<?= ($_SESSION['notif_tipe'] ?? '') === 'sukses'
    ? 'bg-green-900/30 border-green-800 text-green-400'
    : 'bg-red-900/30 border-red-800 text-red-400'
?>"
>

    <?= htmlspecialchars(
        (string)$_SESSION['notif_pesan']
    ); ?>

</div>


<?php

unset(
    $_SESSION['notif_pesan'],
    $_SESSION['notif_tipe']
);

?>

<?php endif; ?>



<!-- =======================================================
     PENGATURAN AKTIF
======================================================== -->

<div
class="bg-cardbg border border-cyan-900/60 rounded-2xl p-5 sm:p-6 shadow-xl"
>

    <div
    class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4"
    >

        <div>

            <h2
            class="text-xs font-bold text-cyan-400 uppercase tracking-widest flex items-center gap-2"
            >

                <span>⚙</span>

                Pengaturan Pertandingan Aktif

            </h2>


            <p
            class="text-xs text-gray-400 mt-1 max-w-3xl"
            >

                Aturan pertandingan ditetapkan sebelum
                kejuaraan dimulai.

                Kelas dengan mode
                <b class="text-cyan-300">
                    Ikuti Aturan Aktif
                </b>

                akan menggunakan pengaturan ini.

            </p>

        </div>


        <a
        href="pengaturan_pertandingan.php"
        class="shrink-0 inline-flex items-center justify-center gap-2 bg-cyan-700 hover:bg-cyan-600 text-white text-xs font-extrabold py-3 px-5 rounded-xl transition shadow-lg uppercase tracking-wider"
        >

            ⚙ ATUR PERATURAN PERTANDINGAN

        </a>

    </div>

</div>



<!-- =======================================================
     RINGKASAN ATURAN OTOMATIS V58
======================================================== -->

<div
class="bg-cardbg border border-bordergray rounded-2xl p-5 sm:p-6 shadow-xl"
>


    <div
    class="flex flex-col lg:flex-row lg:items-start lg:justify-between gap-4 border-b border-bordergray pb-4 mb-5"
    >

        <div>

            <h2
            class="text-xs font-bold text-cyan-400 uppercase tracking-widest flex items-center gap-2"
            >

                ⚙ Aturan Otomatis Pertandingan

            </h2>


            <p
            class="text-xs text-gray-400 mt-1"
            >

                Ringkasan aturan V58.

                Aturan yang digunakan Drawing
                tetap mengikuti
                Pengaturan Aktif,
                Aturan Khusus Kelas,
                atau Aturan Terkunci.

            </p>

        </div>


        <span
        class="inline-flex items-center px-3 py-1.5 rounded-lg bg-emerald-950/50 border border-emerald-800 text-emerald-300 text-[10px] font-black uppercase tracking-wider"
        >

            AKTIF • V58

        </span>

    </div>



    <div
    class="grid grid-cols-1 xl:grid-cols-2 gap-5"
    >


        <!-- RANDORI -->

        <div
        class="bg-inputbg/60 border border-blue-900/60 rounded-xl p-4"
        >

            <div
            class="flex items-center justify-between gap-3 mb-4"
            >

                <h3
                class="text-sm font-black text-blue-300 uppercase"
                >
                    RANDORI
                </h3>


                <span
                class="text-[10px] text-blue-300 border border-blue-900 bg-blue-950/50 px-2 py-1 rounded-lg font-bold"
                >
                    SISTEM GUGUR
                </span>

            </div>


            <div
            class="space-y-3 text-xs"
            >

                <div
                class="border-b border-bordergray/60 pb-3"
                >

                    <span
                    class="block text-gray-400 text-[10px] uppercase mb-1"
                    >
                        Sistem Utama
                    </span>


                    <strong
                    class="text-white"
                    >
                        Sistem Gugur
                    </strong>

                </div>


                <div
                class="border-b border-bordergray/60 pb-3"
                >

                    <span
                    class="block text-gray-400 text-[10px] uppercase mb-1"
                    >
                        Pilihan Lain
                    </span>


                    <strong
                    class="text-white"
                    >
                        Sistem Gugur Ganda
                    </strong>

                </div>


                <p
                class="text-[11px] text-blue-200 leading-relaxed"
                >

                    Jumlah peserta tidak lagi
                    menentukan Pool Randori.

                    Sistem pertandingan mengikuti
                    Pengaturan Aktif atau
                    Aturan Khusus Kelas.

                </p>

            </div>

        </div>



        <!-- EMBU -->

        <div
        class="bg-inputbg/60 border border-purple-900/60 rounded-xl p-4"
        >

            <div
            class="flex items-center justify-between gap-3 mb-3"
            >

                <h3
                class="text-sm font-black text-purple-300 uppercase"
                >
                    EMBU
                </h3>


                <span
                class="text-[10px] text-purple-300 border border-purple-900 bg-purple-950/50 px-2 py-1 rounded-lg font-bold"
                >
                    OTOMATIS BERDASARKAN PESERTA
                </span>

            </div>


            <div
            class="space-y-2 text-xs"
            >


                <div
                class="flex justify-between gap-4 border-b border-bordergray/60 pb-2"
                >

                    <span class="text-gray-400">
                        1–9 peserta
                    </span>

                    <strong class="text-white text-right">
                        Babak 1 + Babak 2
                        (Tanpa Pool)
                    </strong>

                </div>



                <div
                class="flex justify-between gap-4 border-b border-bordergray/60 pb-2"
                >

                    <span class="text-gray-400">
                        10–18 peserta
                    </span>

                    <strong class="text-white text-right">
                        2 Pool • 4 Terbaik / Pool
                    </strong>

                </div>



                <div
                class="flex justify-between gap-4 border-b border-bordergray/60 pb-2"
                >

                    <span class="text-gray-400">
                        19–27 peserta
                    </span>

                    <strong class="text-white text-right">
                        3 Pool • 3 Terbaik / Pool
                    </strong>

                </div>



                <div
                class="flex justify-between gap-4"
                >

                    <span class="text-gray-400">
                        28–36 peserta
                    </span>

                    <strong class="text-white text-right">
                        4 Pool • 2 Terbaik / Pool
                    </strong>

                </div>

            </div>


            <p
            class="text-[11px] leading-relaxed text-amber-300 mt-3 bg-amber-950/20 border border-amber-900/40 rounded-lg p-2.5"
            >

                Lebih dari 36 peserta:
                Drawing dihentikan dan
                meminta keputusan panitia.

            </p>

        </div>


    </div>



    <div
    class="mt-4 grid grid-cols-1 md:grid-cols-2 gap-3"
    >


        <div
        class="rounded-xl border border-bordergray bg-inputbg/40 p-3"
        >

            <p
            class="text-[10px] font-black uppercase tracking-widest text-gray-400 mb-1"
            >
                Mode Normal
            </p>


            <p
            class="text-xs text-gray-300"
            >

                Kelas mengikuti Pengaturan Pertandingan Aktif.

            </p>

        </div>



        <div
        class="rounded-xl border border-bordergray bg-inputbg/40 p-3"
        >

            <p
            class="text-[10px] font-black uppercase tracking-widest text-gray-400 mb-1"
            >
                Proteksi
            </p>


            <p
            class="text-xs text-gray-300"
            >

                Kelas yang sudah Drawing menggunakan
                Aturan Terkunci sehingga perubahan
                pengaturan tidak mengubah histori pertandingan.

            </p>

        </div>


    </div>

</div>



<!-- =======================================================
     TAMBAH KELAS
======================================================== -->

<div
class="grid grid-cols-1 lg:grid-cols-2 gap-6"
>


<!-- =======================================================
     TAMBAH SATUAN
======================================================== -->

<div
class="bg-cardbg border border-bordergray rounded-2xl p-5 sm:p-6 shadow-xl space-y-6"
>

    <h2
    class="text-xs font-bold text-gray-400 uppercase tracking-widest border-b border-bordergray pb-3"
    >
        Tambah Kelas Satuan
    </h2>


    <form
    action="proses_manajemen_kelas.php"
    method="POST"
    id="formTambahKelas"
    class="space-y-4"
    >


        <input
        type="hidden"
        name="csrf_token"
        value="<?= htmlspecialchars($_SESSION['csrf_token']); ?>"
        >


        <input
        type="hidden"
        name="action"
        value="tambah_satuan"
        >



        <div>

            <label
            class="block text-xs font-bold text-gray-400 uppercase tracking-wider mb-2"
            >
                Nama Kategori Kelas
            </label>


            <input
            type="text"
            name="nama_kategori"
            required
            placeholder="CONTOH: EMBU BERPASANGAN PUTRA"
            oninput="this.value=this.value.toUpperCase()"
            class="w-full bg-inputbg border border-bordergray rounded-xl px-4 py-3 text-xs sm:text-sm text-white uppercase focus:outline-none focus:border-red-500 font-bold"
            >

        </div>



        <div
        class="grid grid-cols-1 sm:grid-cols-2 gap-4"
        >


            <div>

                <label
                class="block text-xs font-bold text-gray-400 uppercase tracking-wider mb-2"
                >
                    Jenis Lomba
                </label>


                <select
                name="jenis_lomba"
                id="tambahJenisLomba"
                required
                class="w-full bg-inputbg border border-bordergray rounded-xl px-4 py-3 text-xs sm:text-sm text-white"
                >

                    <option value="Randori">
                        Randori
                    </option>

                    <option
                    value="Embu"
                    selected
                    >
                        Embu
                    </option>

                </select>

            </div>



            <div>

                <label
                class="block text-xs font-bold text-gray-400 uppercase tracking-wider mb-2"
                >
                    Maks. Peserta / Pool
                </label>


                <input
                type="number"
                name="max_peserta_pool"
                id="tambahMaxPool"
                value="6"
                min="2"
                max="32"
                required
                class="w-full bg-inputbg border border-bordergray rounded-xl px-4 py-3 text-xs sm:text-sm text-white font-mono"
                >

            </div>


        </div>



        <div>

            <label
            class="block text-xs font-bold text-gray-400 uppercase tracking-wider mb-2"
            >
                Kelompok
            </label>


            <select
            name="kelompok_tanding"
            id="tambahKelompok"
            required
            class="w-full bg-inputbg border border-bordergray rounded-xl px-4 py-3 text-xs sm:text-sm text-white"
            >

                <option value="">
                    -- Pilih Kelompok --
                </option>


                <?php foreach ($pilihan_kelompok as $kelompok): ?>

                    <option
                    value="<?= htmlspecialchars($kelompok); ?>"
                    >
                        <?= htmlspecialchars($kelompok); ?>
                    </option>

                <?php endforeach; ?>


            </select>

        </div>



        <div
        id="tambahKomposisiInfo"
        class="bg-cyan-950/30 border border-cyan-900/60 rounded-xl p-3.5"
        >

            <div
            class="flex flex-wrap items-center gap-2"
            >

                <span
                class="text-[10px] font-black uppercase tracking-widest text-cyan-300"
                >
                    Komposisi Peserta
                </span>


                <span
                id="tambahKomposisiBadge"
                class="px-2.5 py-1 rounded-lg bg-cyan-950 text-cyan-300 border border-cyan-800 text-[10px] font-extrabold"
                >
                    2 atlet / peserta
                </span>

            </div>


            <p
            id="tambahKomposisiText"
            class="text-[11px] text-gray-400 mt-2 leading-relaxed"
            >

                Komposisi peserta ditentukan otomatis.

            </p>

        </div>



        <!-- DURASI OVERRIDE -->

        <div
        class="bg-amber-950/20 border border-amber-900/60 rounded-xl p-3.5"
        >

            <label
            class="flex items-center gap-2.5 text-xs font-bold text-gray-300 cursor-pointer"
            >

                <input
                type="checkbox"
                name="gunakan_durasi_override"
                id="tambahGunakanDurasiOverride"
                value="1"
                class="w-4 h-4 rounded"
                >


                <span>
                    Gunakan durasi khusus kelas ini
                </span>

            </label>


            <div
            id="tambahDurasiOverrideBox"
            class="hidden mt-3 grid grid-cols-2 gap-3 max-w-xs"
            >


                <div>

                    <label
                    class="text-[10px] uppercase text-gray-500 font-bold"
                    >
                        Menit
                    </label>

                    <input
                    type="number"
                    min="0"
                    max="60"
                    name="durasi_override_menit"
                    id="tambahDurasiOverrideMenit"
                    value="2"
                    class="mt-1 w-full bg-inputbg border border-bordergray rounded-lg px-3 py-2 text-sm"
                    >

                </div>


                <div>

                    <label
                    class="text-[10px] uppercase text-gray-500 font-bold"
                    >
                        Detik
                    </label>

                    <input
                    type="number"
                    min="0"
                    max="59"
                    name="durasi_override_detik_sisa"
                    id="tambahDurasiOverrideDetik"
                    value="0"
                    class="mt-1 w-full bg-inputbg border border-bordergray rounded-lg px-3 py-2 text-sm"
                    >

                </div>


            </div>

        </div>



        <!-- EMBU OVERRIDE -->

        <div
        class="bg-purple-950/20 border border-purple-900/60 rounded-xl p-3.5"
        >

            <label
            class="flex items-center gap-2.5 text-xs font-bold text-gray-300 cursor-pointer"
            >

                <input
                type="checkbox"
                name="gunakan_waktu_embu_override"
                id="tambahGunakanWaktuEmbuOverride"
                value="1"
                class="w-4 h-4 rounded"
                >


                <span>
                    Gunakan batas waktu dan denda Embu khusus
                </span>

            </label>



            <div
            id="tambahWaktuEmbuOverrideBox"
            class="hidden mt-3 grid grid-cols-2 sm:grid-cols-5 gap-3"
            >


                <div>
                    <label class="text-[10px] uppercase text-gray-500 font-bold">
                        Min Menit
                    </label>

                    <input
                    type="number"
                    name="embu_min_menit"
                    value="1"
                    min="0"
                    max="60"
                    class="mt-1 w-full bg-inputbg border border-bordergray rounded-lg px-3 py-2 text-sm"
                    >
                </div>


                <div>
                    <label class="text-[10px] uppercase text-gray-500 font-bold">
                        Min Detik
                    </label>

                    <input
                    type="number"
                    name="embu_min_detik"
                    value="30"
                    min="0"
                    max="59"
                    class="mt-1 w-full bg-inputbg border border-bordergray rounded-lg px-3 py-2 text-sm"
                    >
                </div>


                <div>
                    <label class="text-[10px] uppercase text-gray-500 font-bold">
                        Maks Menit
                    </label>

                    <input
                    type="number"
                    name="embu_max_menit"
                    value="2"
                    min="0"
                    max="60"
                    class="mt-1 w-full bg-inputbg border border-bordergray rounded-lg px-3 py-2 text-sm"
                    >
                </div>


                <div>
                    <label class="text-[10px] uppercase text-gray-500 font-bold">
                        Maks Detik
                    </label>

                    <input
                    type="number"
                    name="embu_max_detik"
                    value="0"
                    min="0"
                    max="59"
                    class="mt-1 w-full bg-inputbg border border-bordergray rounded-lg px-3 py-2 text-sm"
                    >
                </div>


                <div>
                    <label class="text-[10px] uppercase text-gray-500 font-bold">
                        Denda
                    </label>

                    <input
                    type="number"
                    name="embu_denda_waktu_override"
                    value="5"
                    min="0"
                    max="100"
                    step="0.5"
                    class="mt-1 w-full bg-inputbg border border-bordergray rounded-lg px-3 py-2 text-sm"
                    >
                </div>


            </div>

        </div>



        <!-- SISTEM -->

        <div
        class="rounded-xl border border-cyan-900/60 bg-cyan-950/20 p-3.5"
        >

            <label
            class="block text-[10px] font-black uppercase tracking-widest text-cyan-300 mb-2"
            >
                Sumber Sistem Pertandingan
            </label>


            <select
            name="aturan_sistem_mode"
            id="tambahAturanSistemMode"
            class="w-full bg-inputbg border border-bordergray rounded-xl px-4 py-3 text-xs sm:text-sm text-white"
            >

                <option
                value="FOLLOW"
                selected
                >
                    Ikuti Pengaturan Pertandingan Aktif
                </option>


                <option
                value="OVERRIDE"
                >
                    Aturan Khusus Kelas
                </option>

            </select>


            <p
            class="mt-2 text-[10px] text-gray-500"
            >

                Pilihan normal adalah mengikuti
                Pengaturan Pertandingan Aktif.

            </p>

        </div>



        <div
        id="tambahSistemOverrideBox"
        class="hidden"
        >

            <label
            class="block text-xs font-bold text-gray-400 uppercase tracking-wider mb-2"
            >
                Sistem Pertandingan Khusus
            </label>


            <select
            name="sistem_pertandingan_override"
            id="tambahSistem"
            class="w-full bg-inputbg border border-bordergray rounded-xl px-4 py-3 text-xs sm:text-sm text-white"
            >
            </select>

        </div>



        <!-- MEDALI -->

        <div
        class="grid sm:grid-cols-2 gap-3"
        >


            <div
            class="bg-inputbg/50 border border-bordergray p-3.5 rounded-xl"
            >

                <label
                class="block text-[10px] font-black text-gray-500 uppercase mb-2"
                >
                    Aturan Juara 3
                </label>


                <select
                name="juara_3_mode"
                class="w-full bg-inputbg border border-bordergray rounded-lg px-3 py-2 text-xs text-white"
                >

                    <option value="default">
                        Ikuti Pengaturan Aktif
                    </option>

                    <option value="bersama">
                        Juara 3 Bersama
                    </option>

                    <option value="tunggal">
                        Juara 3 Tunggal
                    </option>

                </select>

            </div>



            <div
            class="bg-inputbg/50 border border-bordergray p-3.5 rounded-xl"
            >

                <label
                class="block text-[10px] font-black text-gray-500 uppercase mb-2"
                >
                    Status Perolehan Medali
                </label>


                <select
                name="status_medali"
                class="w-full bg-inputbg border border-bordergray rounded-lg px-3 py-2 text-xs text-white"
                >

                    <option value="MEDALI">
                        Kelas Medali
                    </option>

                    <option value="EKSIBISI">
                        Eksibisi - Tidak Masuk Klasemen
                    </option>

                    <option value="FESTIVAL">
                        Festival - Tidak Masuk Klasemen
                    </option>

                </select>

            </div>


        </div>



        <input
        type="hidden"
        name="jumlah_atlet"
        id="tambahJumlahAtlet"
        value="2"
        >



        <div
        class="pt-2 flex items-center gap-3"
        >

            <button
            type="reset"
            id="btnResetForm"
            class="w-1/3 bg-zinc-700 hover:bg-zinc-600 text-white text-xs font-extrabold py-3.5 px-4 rounded-xl uppercase"
            >
                Reset
            </button>


            <button
            type="submit"
            class="w-2/3 bg-kempo_red hover:bg-kempo_red_hover text-white text-xs font-extrabold py-3.5 px-4 rounded-xl uppercase"
            >
                Simpan Kelas
            </button>

        </div>


    </form>

</div>



<!-- =======================================================
     TAMBAH MASAL
======================================================== -->

<div
class="bg-cardbg border border-bordergray rounded-2xl p-5 sm:p-6 shadow-xl space-y-6"
>

    <div
    class="flex justify-between items-center border-b border-bordergray pb-3"
    >

        <h2
        class="text-xs font-bold text-gray-400 uppercase tracking-widest"
        >
            Tambah Kelas Masal
        </h2>


        <span
        class="text-[10px] text-amber-400 bg-amber-950/40 px-2.5 py-1 rounded-lg border border-amber-900/50"
        >
            MULTI BARIS
        </span>

    </div>



    <form
    action="proses_manajemen_kelas.php"
    method="POST"
    class="space-y-4"
    >


        <input
        type="hidden"
        name="csrf_token"
        value="<?= htmlspecialchars($_SESSION['csrf_token']); ?>"
        >


        <input
        type="hidden"
        name="action"
        value="tambah_masal"
        >



        <div>


            <div
            class="flex justify-between items-center mb-2"
            >

                <label
                class="block text-xs font-bold text-gray-400 uppercase tracking-wider"
                >
                    Format Baris
                </label>


                <button
                type="button"
                onclick="isiContohBulk()"
                class="text-[11px] text-blue-400 hover:underline"
                >
                    Muat Contoh
                </button>

            </div>



            <textarea
            name="data_masal"
            id="inputDataMasal"
            rows="9"
            required
            oninput="this.value=this.value.toUpperCase()"
            placeholder="NAMA KELAS | JENIS | KELOMPOK | SISTEM | MAX POOL"
            class="w-full bg-inputbg border border-bordergray rounded-xl p-4 text-xs text-white uppercase font-mono leading-relaxed"
            ></textarea>


            <p
            class="text-[11px] text-gray-500 mt-1.5"
            >

                Pemisah menggunakan tanda
                <code class="text-amber-300">|</code>.

                Kolom SISTEM: kosong/FOLLOW = mengikuti aturan aktif; isi nama sistem = aturan khusus kelas. Durasi mengikuti Pengaturan Pertandingan Aktif.

            </p>

        </div>



        <button
        type="submit"
        class="w-full bg-blue-700 hover:bg-blue-600 text-white text-xs font-extrabold py-3.5 px-6 rounded-xl uppercase"
        >
            Proses & Simpan Data Masal
        </button>


    </form>

</div>


</div>



<!-- =======================================================
     DAFTAR KELAS
======================================================== -->

<div
class="bg-cardbg border border-bordergray rounded-2xl p-5 sm:p-6 shadow-xl space-y-4"
>


<div
class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-bordergray pb-3"
>

    <h2
    class="text-xs font-bold text-gray-400 uppercase tracking-widest"
    >
        Daftar Master Kelas Pertandingan
    </h2>



    <?php if (count($daftar_kelas) > 0): ?>


    <form
    action="proses_manajemen_kelas.php"
    method="POST"
    id="formHapusSemuaKelas"
    >


        <input
        type="hidden"
        name="csrf_token"
        value="<?= htmlspecialchars($_SESSION['csrf_token']); ?>"
        >


        <input
        type="hidden"
        name="action"
        value="hapus_semua_kelas"
        >


        <input
        type="hidden"
        name="konfirmasi_hapus_semua"
        id="konfirmasiHapusSemua"
        value=""
        >


        <button
        type="submit"
        class="bg-red-700 hover:bg-red-600 text-white text-[10px] sm:text-xs font-extrabold py-2.5 px-4 rounded-xl uppercase"
        >
            🗑 Hapus Semua Kelas
        </button>


    </form>


    <?php endif; ?>


</div>



<div
class="overflow-x-auto w-full"
>


<table
class="w-full text-left border-collapse text-xs sm:text-sm whitespace-nowrap"
>


<thead>

<tr
class="border-b border-bordergray text-gray-400 text-[10px] sm:text-xs uppercase tracking-wider"
>

    <th class="py-3 px-3">
        No
    </th>

    <th class="py-3 px-3">
        Nama Kategori
    </th>

    <th class="py-3 px-3">
        Jenis
    </th>

    <th class="py-3 px-3">
        Kelompok
    </th>

    <th class="py-3 px-3">
        Sistem Pertandingan
    </th>

    <th class="py-3 px-3">
        Durasi
    </th>

    <th class="py-3 px-3">
        Medali
    </th>

    <th class="py-3 px-3 text-center">
        Aksi
    </th>

</tr>

</thead>


<tbody
class="divide-y divide-bordergray/50"
>


<?php if (count($daftar_kelas) > 0): ?>


<?php

$no = 1;

foreach ($daftar_kelas as $kls):


$podium_info =
    mkAturanPodiumKelas(
        $pdo,
        (int)$kls['id'],
        $config_aturan_aktif
    );


$is_j3 =
    (int)$podium_info[
        'juara_3_bersama'
    ];


$status_medali_kelas =
    (string)$podium_info[
        'status_medali'
    ];


$juara3_override =
    array_key_exists(
        'juara_3_override',
        $kls
    )
    &&
    $kls['juara_3_override'] !== null

    ? (int)$kls['juara_3_override']

    : null;


$durasi_override =
    isset($kls['durasi_override_detik'])
    &&
    $kls['durasi_override_detik'] !== null

    ? (int)$kls['durasi_override_detik']

    : null;


$durasi_info =
    mkDurasiPertandinganAktif(
        $config_aturan_aktif,
        (string)$kls['jenis_lomba'],
        (string)$kls['nama_kategori'],
        (string)$kls['kelompok_tanding'],
        $durasi_override
    );


$durasi_detik =
    (int)$durasi_info[
        'durasi_detik'
    ];


$durasi_label =
    sprintf(
        '%02d:%02d',
        intdiv(
            $durasi_detik,
            60
        ),
        $durasi_detik % 60
    );


$mode_sistem =
    strtoupper(
        trim(
            (string)(
                $kls[
                    'aturan_sistem_mode'
                ]
                ?? 'FOLLOW'
            )
        )
    );


if (
    !in_array(
        $mode_sistem,
        [
            'FOLLOW',
            'OVERRIDE'
        ],
        true
    )
) {

    $mode_sistem =
        'FOLLOW';

}


$snapshot_locked =
    !empty(
        $kls[
            'aturan_snapshot_locked'
        ]
    );


$override_sistem =
    trim(
        (string)(
            $kls[
                'sistem_pertandingan_override'
            ]
            ?? ''
        )
    );

?>


<tr
class="hover:bg-inputbg/50 transition"
>


<td
class="py-3 px-3 text-gray-500 font-bold"
>
    <?= $no++; ?>
</td>



<td
class="py-3 px-3 font-bold text-white uppercase"
>
    <?= htmlspecialchars(
        strtoupper(
            (string)$kls[
                'nama_kategori'
            ]
        )
    ); ?>
</td>



<td
class="py-3 px-3"
>

    <span
    class="px-2.5 py-1 rounded-lg text-[10px] sm:text-xs font-bold uppercase
    <?= strtolower(
        (string)$kls['jenis_lomba']
    ) === 'randori'
        ? 'bg-blue-950/60 text-blue-400 border border-blue-900'
        : 'bg-purple-950/60 text-purple-400 border border-purple-900'
    ?>"
    >

        <?= htmlspecialchars(
            strtoupper(
                (string)$kls[
                    'jenis_lomba'
                ]
            )
        ); ?>

    </span>

</td>



<td
class="py-3 px-3 font-semibold text-gray-300 uppercase"
>

    <?= htmlspecialchars(
        strtoupper(
            (string)$kls[
                'kelompok_tanding'
            ]
        )
    ); ?>

</td>



<td
class="py-3 px-3 text-xs"
>


<div
class="flex flex-wrap items-center gap-1.5 mb-1"
>


    <?php if ($mode_sistem === 'OVERRIDE'): ?>

        <span
        class="inline-flex px-2 py-0.5 rounded text-[9px] font-black bg-amber-950 text-amber-300 border border-amber-800"
        >
            ATURAN KHUSUS
        </span>

    <?php else: ?>

        <span
        class="inline-flex px-2 py-0.5 rounded text-[9px] font-black bg-cyan-950 text-cyan-300 border border-cyan-800"
        >
            IKUTI ATURAN AKTIF
        </span>

    <?php endif; ?>



    <?php if ($snapshot_locked): ?>

        <span
        class="inline-flex px-2 py-0.5 rounded text-[9px] font-black bg-purple-950 text-purple-300 border border-purple-800"
        >
            🔒 ATURAN TERKUNCI
        </span>

    <?php endif; ?>


</div>



<?php if ($mode_sistem === 'OVERRIDE'): ?>


<span
class="text-amber-400 font-bold block uppercase"
>

    <?= htmlspecialchars(
        strtoupper(
            $override_sistem !== ''
            ? $override_sistem
            : (string)$kls[
                'sistem_pertandingan'
            ]
        )
    ); ?>

</span>


<?php else: ?>


<span
class="text-cyan-300 font-bold block"
>

    Ikuti Pengaturan Pertandingan Aktif

</span>


<?php endif; ?>



<?php if (
    strtolower(
        (string)$kls[
            'jenis_lomba'
        ]
    )
    ===
    'embu'
): ?>


<span
class="text-gray-400 text-[10px]"
>
    Maks. Peserta / Pool:
    <?= (int)$kls[
        'max_peserta_pool'
    ]; ?>
</span>


<?php endif; ?>


</td>



<td
class="py-3 px-3 text-xs"
>

    <span
    class="text-cyan-400 font-mono font-bold bg-cyan-950/60 border border-cyan-900 px-2 py-0.5 rounded"
    >
        <?= $durasi_label; ?>
    </span>


    <span
    class="block mt-1 text-[9px]
    <?= $durasi_override
        ? 'text-amber-400'
        : 'text-gray-500'
    ?>"
    >

        <?= $durasi_override
            ? 'Durasi Khusus Kelas'
            : 'Mengikuti Aturan Aktif'
        ?>

    </span>

</td>



<td
class="py-3 px-3 text-xs space-y-1.5"
>


<?php if ($is_j3 === 1): ?>

<span
class="inline-flex px-2 py-0.5 rounded bg-emerald-950 text-emerald-400 border border-emerald-800 text-[10px] font-bold"
>
    Juara 3 Bersama
</span>


<?php else: ?>


<span
class="inline-flex px-2 py-0.5 rounded bg-slate-900 text-slate-300 border border-slate-700 text-[10px] font-bold"
>
    Juara 3 Tunggal
</span>


<?php endif; ?>



<span
class="block w-max px-2 py-0.5 rounded text-[9px] font-black
<?= $status_medali_kelas === 'MEDALI'
    ? 'bg-blue-950 text-blue-300 border border-blue-900'
    : (
        $status_medali_kelas === 'FESTIVAL'
        ? 'bg-purple-950 text-purple-300 border border-purple-900'
        : 'bg-amber-950 text-amber-300 border border-amber-900'
    )
?>"
>

<?php

if (
    $status_medali_kelas
    ===
    'MEDALI'
) {

    echo 'KELAS MEDALI';

} elseif (
    $status_medali_kelas
    ===
    'FESTIVAL'
) {

    echo 'FESTIVAL';

} else {

    echo 'EKSIBISI';

}

?>

</span>


<span
class="block text-[9px] text-gray-500"
>

<?= $juara3_override === null
    ? 'Mengikuti Aturan Aktif'
    : 'Aturan Khusus Kelas'
?>

</span>


</td>



<td
class="py-3 px-3 text-center"
>


<div
class="inline-flex items-center gap-1.5 justify-center"
>


<button
type="button"
class="btn-edit-kelas bg-blue-950/60 border border-blue-900 hover:bg-blue-900 text-blue-300 text-[10px] sm:text-xs font-bold py-1.5 px-2.5 rounded-lg uppercase"

data-id="<?= (int)$kls['id']; ?>"

data-nama="<?= htmlspecialchars(
    strtoupper(
        (string)$kls[
            'nama_kategori'
        ]
    ),
    ENT_QUOTES
); ?>"

data-jenis="<?= htmlspecialchars(
    (string)$kls[
        'jenis_lomba'
    ],
    ENT_QUOTES
); ?>"

data-kelompok="<?= htmlspecialchars(
    (string)$kls[
        'kelompok_tanding'
    ],
    ENT_QUOTES
); ?>"

data-sistem="<?= htmlspecialchars(
    (string)$kls[
        'sistem_pertandingan'
    ],
    ENT_QUOTES
); ?>"

data-aturan-mode="<?= htmlspecialchars(
    $mode_sistem,
    ENT_QUOTES
); ?>"

data-sistem-override="<?= htmlspecialchars(
    $override_sistem,
    ENT_QUOTES
); ?>"

data-snapshot-locked="<?= $snapshot_locked ? '1' : '0'; ?>"

data-maxpool="<?= (int)$kls[
    'max_peserta_pool'
]; ?>"

data-durasi-override="<?= $durasi_override !== null
    ? (int)$durasi_override
    : ''
; ?>"

data-jumlah="<?= (int)$kls[
    'jumlah_atlet'
]; ?>"

data-embu-min-override="<?= isset(
    $kls[
        'embu_min_override_detik'
    ]
)
&&
$kls[
    'embu_min_override_detik'
] !== null

? (int)$kls[
    'embu_min_override_detik'
]

: ''
?>"

data-embu-max-override="<?= isset(
    $kls[
        'embu_max_override_detik'
    ]
)
&&
$kls[
    'embu_max_override_detik'
] !== null

? (int)$kls[
    'embu_max_override_detik'
]

: ''
?>"

data-embu-denda-override="<?= isset(
    $kls[
        'embu_denda_waktu_override'
    ]
)
&&
$kls[
    'embu_denda_waktu_override'
] !== null

? htmlspecialchars(
    (string)$kls[
        'embu_denda_waktu_override'
    ]
)

: ''
?>"

data-juara3-override="<?= $juara3_override === null
    ? ''
    : $juara3_override
?>"

data-status-medali="<?= htmlspecialchars(
    $status_medali_kelas
); ?>"
>

    Edit

</button>



<form action="proses_manajemen_kelas.php" method="POST" class="inline-block" onsubmit="return confirm('Yakin ingin menghapus kelas ini? Penghapusan otomatis ditolak bila kelas sudah digunakan untuk pendaftaran, drawing, jadwal, nilai, atau hasil pertandingan.')">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
    <input type="hidden" name="action" value="hapus">
    <input type="hidden" name="id" value="<?= (int)$kls['id']; ?>">
    <button type="submit" class="bg-red-950/60 border border-red-900 hover:bg-red-900 text-red-300 px-2.5 py-1.5 rounded-lg transition text-[10px]">
        Hapus
    </button>
</form>


</div>


</td>


</tr>


<?php endforeach; ?>


<?php else: ?>


<tr>

<td
colspan="8"
class="py-6 text-center text-gray-500 italic"
>

    Belum ada master kelas.

</td>

</tr>


<?php endif; ?>


</tbody>

</table>


</div>

</div>


</main>



<!-- =======================================================
     MODAL IMPORT
======================================================== -->

<div
id="modalImportKelas"
class="fixed inset-0 bg-black/70 backdrop-blur-sm z-50 flex items-center justify-center p-4 hidden"
>


<div
class="bg-cardbg border border-bordergray rounded-2xl w-full max-w-lg p-5 sm:p-6 shadow-2xl space-y-6"
>


<div
class="flex justify-between items-center border-b border-bordergray pb-4"
>

<h3
class="text-sm sm:text-base font-extrabold text-white uppercase"
>
    Import Masal Master Kelas
</h3>


<button
type="button"
id="btnTutupModalImport"
class="text-gray-400 hover:text-white font-bold text-xl"
>
    &times;
</button>

</div>



<div
class="bg-blue-950/40 border border-blue-900 p-4 rounded-xl text-xs text-blue-300 leading-relaxed"
>

    Durasi tidak wajib dimasukkan pada CSV karena
    otomatis mengikuti Pengaturan Pertandingan Aktif.

</div>



<a
href="download_template_kelas_csv.php"
class="block w-full text-center bg-inputbg border border-bordergray hover:bg-bordergray text-white text-xs font-bold py-3 px-5 rounded-xl uppercase"
>
    ↓ Download Template CSV Kelas
</a>



<form
action="proses_import_kelas.php"
method="POST"
enctype="multipart/form-data"
class="space-y-4 border-t border-bordergray pt-4"
>


<input
type="hidden"
name="csrf_token"
value="<?= htmlspecialchars($_SESSION['csrf_token']); ?>"
>


<div>

<label
class="block text-xs font-bold text-gray-400 uppercase tracking-wider mb-2"
>
    Pilih Berkas CSV
</label>


<input
type="file"
name="file_csv"
accept=".csv,.txt"
required
class="w-full text-xs text-gray-400"
>

</div>



<div
class="flex justify-end gap-3 pt-4 border-t border-bordergray"
>


<button
type="button"
id="btnBatalModalImport"
class="bg-cardbg border border-bordergray text-gray-300 text-xs font-bold py-3 px-5 rounded-xl uppercase"
>
    Batal
</button>


<button
type="submit"
class="bg-emerald-700 hover:bg-emerald-600 text-white text-xs font-extrabold py-3 px-6 rounded-xl uppercase"
>
    Unggah & Proses
</button>


</div>


</form>

</div>

</div>



<!-- =======================================================
     MODAL EDIT
======================================================== -->

<div
id="modalEditKelas"
class="fixed inset-0 bg-black/70 backdrop-blur-sm z-50 flex items-center justify-center p-4 hidden"
>


<div
class="bg-cardbg border border-bordergray rounded-2xl w-full max-w-xl max-h-[92vh] overflow-y-auto p-5 sm:p-6 shadow-2xl space-y-6"
>


<div
class="flex justify-between items-center border-b border-bordergray pb-4"
>


<h3
class="text-sm sm:text-base font-extrabold text-white uppercase"
>
    Edit Master Kelas
</h3>


<button
type="button"
id="btnTutupModal"
class="text-gray-400 hover:text-white font-bold text-xl"
>
    &times;
</button>


</div>



<form
action="proses_manajemen_kelas.php"
method="POST"
class="space-y-4"
>


<input
type="hidden"
name="csrf_token"
value="<?= htmlspecialchars($_SESSION['csrf_token']); ?>"
>


<input
type="hidden"
name="action"
value="edit"
>


<input
type="hidden"
name="id"
id="editId"
>


<input
type="hidden"
name="jumlah_atlet"
id="editJumlahAtlet"
value="2"
>



<div>

<label
class="block text-xs font-bold text-gray-400 uppercase tracking-wider mb-2"
>
    Nama Kategori
</label>


<input
type="text"
name="nama_kategori"
id="editNamaKategori"
required
oninput="this.value=this.value.toUpperCase()"
class="w-full bg-inputbg border border-bordergray rounded-xl px-4 py-3 text-xs sm:text-sm text-white uppercase font-bold"
>

</div>



<div
class="grid grid-cols-1 sm:grid-cols-2 gap-4"
>


<div>

<label
class="block text-xs font-bold text-gray-400 uppercase tracking-wider mb-2"
>
    Jenis Lomba
</label>


<select
name="jenis_lomba"
id="editJenisLomba"
required
class="w-full bg-inputbg border border-bordergray rounded-xl px-4 py-3 text-xs sm:text-sm text-white"
>

<option value="Randori">
    Randori
</option>

<option value="Embu">
    Embu
</option>

</select>

</div>



<div>

<label
class="block text-xs font-bold text-gray-400 uppercase tracking-wider mb-2"
>
    Maks. Peserta / Pool
</label>


<input
type="number"
name="max_peserta_pool"
id="editMaxPool"
min="2"
max="32"
required
class="w-full bg-inputbg border border-bordergray rounded-xl px-4 py-3 text-xs sm:text-sm text-white"
>

</div>


</div>



<div>

<label
class="block text-xs font-bold text-gray-400 uppercase tracking-wider mb-2"
>
    Kelompok
</label>


<select
name="kelompok_tanding"
id="editKelompok"
required
class="w-full bg-inputbg border border-bordergray rounded-xl px-4 py-3 text-xs sm:text-sm text-white"
>


<?php foreach ($pilihan_kelompok as $kelompok): ?>

<option
value="<?= htmlspecialchars($kelompok); ?>"
>
    <?= htmlspecialchars($kelompok); ?>
</option>

<?php endforeach; ?>


</select>

</div>



<!-- DURASI -->

<div
class="bg-amber-950/20 border border-amber-900/60 rounded-xl p-3.5"
>

<label
class="flex items-center gap-2.5 text-xs font-bold text-gray-300 cursor-pointer"
>

<input
type="checkbox"
name="gunakan_durasi_override"
id="editGunakanDurasiOverride"
value="1"
>

<span>
    Gunakan durasi khusus kelas
</span>

</label>


<div
id="editDurasiOverrideBox"
class="hidden mt-3 grid grid-cols-2 gap-3"
>


<input
type="number"
name="durasi_override_menit"
id="editDurasiOverrideMenit"
min="0"
max="60"
value="2"
class="bg-inputbg border border-bordergray rounded-lg px-3 py-2"
>


<input
type="number"
name="durasi_override_detik_sisa"
id="editDurasiOverrideDetik"
min="0"
max="59"
value="0"
class="bg-inputbg border border-bordergray rounded-lg px-3 py-2"
>


</div>

</div>



<!-- EMBU -->

<div
class="bg-purple-950/20 border border-purple-900/60 rounded-xl p-3.5"
>


<label
class="flex items-center gap-2.5 text-xs font-bold text-gray-300 cursor-pointer"
>

<input
type="checkbox"
name="gunakan_waktu_embu_override"
id="editGunakanWaktuEmbuOverride"
value="1"
>

<span>
    Gunakan waktu dan denda Embu khusus
</span>

</label>


<div
id="editWaktuEmbuOverrideBox"
class="hidden mt-3 grid grid-cols-2 sm:grid-cols-5 gap-3"
>


<input type="number" name="embu_min_menit" value="1"
class="bg-inputbg border border-bordergray rounded-lg px-3 py-2">

<input type="number" name="embu_min_detik" value="30"
class="bg-inputbg border border-bordergray rounded-lg px-3 py-2">

<input type="number" name="embu_max_menit" value="2"
class="bg-inputbg border border-bordergray rounded-lg px-3 py-2">

<input type="number" name="embu_max_detik" value="0"
class="bg-inputbg border border-bordergray rounded-lg px-3 py-2">

<input type="number" name="embu_denda_waktu_override" value="5" step="0.5"
class="bg-inputbg border border-bordergray rounded-lg px-3 py-2">


</div>

</div>



<!-- SISTEM -->

<div
class="rounded-xl border border-cyan-900/60 bg-cyan-950/20 p-3.5"
>


<label
class="block text-[10px] font-black uppercase tracking-widest text-cyan-300 mb-2"
>
    Sumber Sistem Pertandingan
</label>


<select
name="aturan_sistem_mode"
id="editAturanSistemMode"
class="w-full bg-inputbg border border-bordergray rounded-xl px-4 py-3 text-xs text-white"
>

<option value="FOLLOW">
    Ikuti Pengaturan Pertandingan Aktif
</option>

<option value="OVERRIDE">
    Aturan Khusus Kelas
</option>

</select>


<p
id="editSnapshotInfo"
class="hidden mt-2 text-[10px] text-amber-300"
>

    🔒 Kelas sudah memiliki Aturan Terkunci.
    Perubahan default tidak mengubah Drawing historis.

</p>


</div>



<div
id="editSistemOverrideBox"
class="hidden"
>

<label
class="block text-xs font-bold text-gray-400 uppercase tracking-wider mb-2"
>
    Sistem Pertandingan Khusus
</label>


<select
name="sistem_pertandingan_override"
id="editSistem"
class="w-full bg-inputbg border border-bordergray rounded-xl px-4 py-3 text-xs text-white"
>
</select>

</div>



<div
class="grid sm:grid-cols-2 gap-3"
>


<div>

<label
class="block text-[10px] font-black text-gray-500 uppercase mb-2"
>
    Aturan Juara 3
</label>


<select
name="juara_3_mode"
id="editJuara3Mode"
class="w-full bg-inputbg border border-bordergray rounded-lg px-3 py-2 text-xs text-white"
>

<option value="default">
    Ikuti Pengaturan Aktif
</option>

<option value="bersama">
    Juara 3 Bersama
</option>

<option value="tunggal">
    Juara 3 Tunggal
</option>

</select>

</div>



<div>

<label
class="block text-[10px] font-black text-gray-500 uppercase mb-2"
>
    Status Medali
</label>


<select
name="status_medali"
id="editStatusMedali"
class="w-full bg-inputbg border border-bordergray rounded-lg px-3 py-2 text-xs text-white"
>

<option value="MEDALI">
    Kelas Medali
</option>

<option value="EKSIBISI">
    Eksibisi
</option>

<option value="FESTIVAL">
    Festival
</option>

</select>

</div>


</div>



<div
class="flex justify-end gap-3 pt-4 border-t border-bordergray"
>

<button
type="button"
id="btnBatalModal"
class="bg-cardbg border border-bordergray text-gray-300 text-xs font-bold py-3 px-5 rounded-xl uppercase"
>
    Batal
</button>


<button
type="submit"
class="bg-kempo_red hover:bg-kempo_red_hover text-white text-xs font-extrabold py-3 px-6 rounded-xl uppercase"
>
    Simpan Perubahan
</button>

</div>


</form>

</div>

</div>



<!-- =======================================================
     JAVASCRIPT
======================================================== -->

<script>


const defaultSistemMap = {
    Randori: <?= json_encode((string)$sistem_default_config['Randori'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>,
    Embu: <?= json_encode((string)$sistem_default_config['Embu'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>
};



function populateSistemOptions(
    jenis,
    selectId,
    selectedValue = ''
) {

    const el =
        document.getElementById(
            selectId
        );


    if (!el) {
        return;
    }


    el.innerHTML = '';


    let options = [];


    if (jenis === 'Randori') {

        options = [

            {
                val:
                    'Sistem Gugur (Single Elimination)',

                label:
                    'Sistem Gugur'
            },

            {
                val:
                    'Double Eliminasi',

                label:
                    'Sistem Gugur Ganda'
            }

        ];

    } else {

        options = [

            {
                val:
                    'Babak Penyisihan (Pool)',

                label:
                    'Babak Penyisihan Pool'
            },

            {
                val:
                    'Babak 1 Babak 2 (Non Pool)',

                label:
                    'Babak 1 + Babak 2 (Tanpa Pool)'
            },

            {
                val:
                    'Double Eliminasi',

                label:
                    'Sistem Gugur Ganda'
            },

            {
                val:
                    '1 x Main',

                label:
                    '1 Kali Tampil'
            }

        ];

    }


    if (!selectedValue) {

        selectedValue =
            defaultSistemMap[jenis]
            ||
            options[0].val;

    }


    options.forEach(
        function (opt) {

            const o =
                document.createElement(
                    'option'
                );


            o.value =
                opt.val;


            o.textContent =
                opt.label;


            if (
                opt.val
                    .trim()
                    .toLowerCase()
                ===
                String(
                    selectedValue
                )
                    .trim()
                    .toLowerCase()
            ) {

                o.selected = true;

            }


            el.appendChild(o);

        }
    );

}



function jumlahAtletPeserta(
    jenis,
    kelompok
) {

    jenis =
        String(jenis)
            .toUpperCase();


    kelompok =
        String(kelompok)
            .toUpperCase();


    if (
        jenis ===
        'RANDORI'
    ) {

        return 1;

    }


    if (
        jenis === 'EMBU'
        &&
        kelompok.includes(
            'TANDOKU'
        )
    ) {

        return 1;

    }


    if (
        jenis ===
        'EMBU'
    ) {

        return 2;

    }


    return 1;

}



function updateKomposisi(
    mode
) {

    const tambah =
        mode === 'tambah';


    const jenis =
        document.getElementById(
            tambah
            ? 'tambahJenisLomba'
            : 'editJenisLomba'
        );


    const kelompok =
        document.getElementById(
            tambah
            ? 'tambahKelompok'
            : 'editKelompok'
        );


    const jumlah =
        document.getElementById(
            tambah
            ? 'tambahJumlahAtlet'
            : 'editJumlahAtlet'
        );


    if (
        !jenis
        ||
        !kelompok
        ||
        !jumlah
    ) {

        return;

    }


    const n =
        jumlahAtletPeserta(
            jenis.value,
            kelompok.value
        );


    jumlah.value =
        String(n);


    if (tambah) {

        const badge =
            document.getElementById(
                'tambahKomposisiBadge'
            );


        const text =
            document.getElementById(
                'tambahKomposisiText'
            );


        if (badge) {

            badge.textContent =
                n
                +
                ' atlet / peserta';

        }


        if (text) {

            if (
                jenis.value === 'Randori'
            ) {

                text.textContent =
                    'Randori menggunakan 1 atlet sebagai 1 peserta.';

            } else if (
                String(
                    kelompok.value
                )
                    .toUpperCase()
                    .includes(
                        'TANDOKU'
                    )
            ) {

                text.textContent =
                    'Embu Tandoku menggunakan 1 atlet sebagai 1 peserta.';

            } else {

                text.textContent =
                    'Embu non-Tandoku mengikuti komposisi 2 atlet per peserta.';

            }

        }

    }

}



function updateSistemMode(
    mode
) {

    const tambah =
        mode ===
        'tambah';


    const modeEl =
        document.getElementById(
            tambah
            ? 'tambahAturanSistemMode'
            : 'editAturanSistemMode'
        );


    const box =
        document.getElementById(
            tambah
            ? 'tambahSistemOverrideBox'
            : 'editSistemOverrideBox'
        );


    const sistem =
        document.getElementById(
            tambah
            ? 'tambahSistem'
            : 'editSistem'
        );


    if (
        !modeEl
        ||
        !box
    ) {

        return;

    }


    const aktif =
        modeEl.value
        ===
        'OVERRIDE';


    box.classList.toggle(
        'hidden',
        !aktif
    );


    if (sistem) {

        sistem.disabled =
            !aktif;

    }

}



function updateDurasiBox(
    mode
) {

    const cb =
        document.getElementById(
            mode
            +
            'GunakanDurasiOverride'
        );


    const box =
        document.getElementById(
            mode
            +
            'DurasiOverrideBox'
        );


    if (box) {

        box.classList.toggle(
            'hidden',
            !(cb && cb.checked)
        );

    }

}



function updateEmbuBox(
    mode
) {

    const cb =
        document.getElementById(
            mode
            +
            'GunakanWaktuEmbuOverride'
        );


    const box =
        document.getElementById(
            mode
            +
            'WaktuEmbuOverrideBox'
        );


    if (box) {

        box.classList.toggle(
            'hidden',
            !(cb && cb.checked)
        );

    }

}



function isiContohBulk() {

    document.getElementById(
        'inputDataMasal'
    ).value =

`EMBU BERPASANGAN PUTRA | EMBU | EMBU BERPASANGAN | ${defaultSistemMap.Embu} | 6
EMBU TANDOKU PUTRI | EMBU | EMBU TANDOKU PUTRI | 1 x Main | 4
RANDORI PUTRA 50KG | RANDORI | RANDORI PUTRA | ${defaultSistemMap.Randori} | 8`;

}



document.addEventListener(
    'DOMContentLoaded',
    function () {


        /* TAMBAH */


        const tambahJenis =
            document.getElementById(
                'tambahJenisLomba'
            );


        const tambahKelompok =
            document.getElementById(
                'tambahKelompok'
            );


        const tambahMode =
            document.getElementById(
                'tambahAturanSistemMode'
            );


        if (tambahJenis) {

            tambahJenis.addEventListener(
                'change',
                function () {

                    populateSistemOptions(
                        this.value,
                        'tambahSistem'
                    );


                    document.getElementById(
                        'tambahMaxPool'
                    ).value =
                        this.value === 'Randori'
                        ? 8
                        : 6;


                    updateKomposisi(
                        'tambah'
                    );

                }
            );


            populateSistemOptions(
                tambahJenis.value,
                'tambahSistem'
            );

        }


        if (tambahKelompok) {

            tambahKelompok.addEventListener(
                'change',
                function () {

                    updateKomposisi(
                        'tambah'
                    );

                }
            );

        }


        if (tambahMode) {

            tambahMode.addEventListener(
                'change',
                function () {

                    updateSistemMode(
                        'tambah'
                    );

                }
            );


            updateSistemMode(
                'tambah'
            );

        }



        [
            'tambah',
            'edit'
        ].forEach(
            function (mode) {

                const d =
                    document.getElementById(
                        mode
                        +
                        'GunakanDurasiOverride'
                    );


                if (d) {

                    d.addEventListener(
                        'change',
                        function () {

                            updateDurasiBox(
                                mode
                            );

                        }
                    );

                }


                const e =
                    document.getElementById(
                        mode
                        +
                        'GunakanWaktuEmbuOverride'
                    );


                if (e) {

                    e.addEventListener(
                        'change',
                        function () {

                            updateEmbuBox(
                                mode
                            );

                        }
                    );

                }

            }
        );



        /* EDIT */


        const modalEdit =
            document.getElementById(
                'modalEditKelas'
            );


        document
            .querySelectorAll(
                '.btn-edit-kelas'
            )
            .forEach(
                function (btn) {

                    btn.addEventListener(
                        'click',
                        function () {


                            const id =
                                this.dataset.id;


                            const jenis =
                                this.dataset.jenis;


                            document.getElementById(
                                'editId'
                            ).value =
                                id;


                            document.getElementById(
                                'editNamaKategori'
                            ).value =
                                this.dataset.nama;


                            document.getElementById(
                                'editJenisLomba'
                            ).value =
                                jenis;


                            document.getElementById(
                                'editKelompok'
                            ).value =
                                this.dataset.kelompok;


                            document.getElementById(
                                'editMaxPool'
                            ).value =
                                this.dataset.maxpool;


                            document.getElementById(
                                'editJumlahAtlet'
                            ).value =
                                this.dataset.jumlah;


                            const modeEl =
                                document.getElementById(
                                    'editAturanSistemMode'
                                );


                            modeEl.value =
                                this.dataset.aturanMode
                                ===
                                'OVERRIDE'

                                ? 'OVERRIDE'

                                : 'FOLLOW';


                            populateSistemOptions(
                                jenis,
                                'editSistem',
                                this.dataset.sistemOverride
                                ||
                                this.dataset.sistem
                            );


                            updateSistemMode(
                                'edit'
                            );


                            const snap =
                                document.getElementById(
                                    'editSnapshotInfo'
                                );


                            snap.classList.toggle(
                                'hidden',
                                this.dataset.snapshotLocked
                                !==
                                '1'
                            );


                            const durasi =
                                parseInt(
                                    this.dataset.durasiOverride
                                    ||
                                    '0',
                                    10
                                );


                            const durasiCb =
                                document.getElementById(
                                    'editGunakanDurasiOverride'
                                );


                            durasiCb.checked =
                                durasi > 0;


                            document.getElementById(
                                'editDurasiOverrideMenit'
                            ).value =
                                durasi > 0
                                ? Math.floor(
                                    durasi / 60
                                )
                                : 2;


                            document.getElementById(
                                'editDurasiOverrideDetik'
                            ).value =
                                durasi > 0
                                ? durasi % 60
                                : 0;


                            updateDurasiBox(
                                'edit'
                            );


                            const embuMin =
                                parseInt(
                                    this.dataset.embuMinOverride
                                    ||
                                    '0',
                                    10
                                );


                            const embuMax =
                                parseInt(
                                    this.dataset.embuMaxOverride
                                    ||
                                    '0',
                                    10
                                );


                            const embuDenda =
                                this.dataset.embuDendaOverride
                                ||
                                '';


                            const embuCb =
                                document.getElementById(
                                    'editGunakanWaktuEmbuOverride'
                                );


                            embuCb.checked =
                                embuMin > 0
                                ||
                                embuMax > 0
                                ||
                                embuDenda !== '';


                            const embuInputs =
                                document
                                    .getElementById(
                                        'editWaktuEmbuOverrideBox'
                                    )
                                    .querySelectorAll(
                                        'input'
                                    );


                            if (
                                embuInputs.length >= 5
                            ) {

                                embuInputs[0].value =
                                    embuMin > 0
                                    ? Math.floor(
                                        embuMin / 60
                                    )
                                    : 1;


                                embuInputs[1].value =
                                    embuMin > 0
                                    ? embuMin % 60
                                    : 30;


                                embuInputs[2].value =
                                    embuMax > 0
                                    ? Math.floor(
                                        embuMax / 60
                                    )
                                    : 2;


                                embuInputs[3].value =
                                    embuMax > 0
                                    ? embuMax % 60
                                    : 0;


                                embuInputs[4].value =
                                    embuDenda !== ''
                                    ? embuDenda
                                    : 5;

                            }


                            updateEmbuBox(
                                'edit'
                            );


                            const j3 =
                                this.dataset.juara3Override;


                            document.getElementById(
                                'editJuara3Mode'
                            ).value =
                                j3 === ''
                                ? 'default'
                                : (
                                    j3 === '1'
                                    ? 'bersama'
                                    : 'tunggal'
                                );


                            document.getElementById(
                                'editStatusMedali'
                            ).value =
                                this.dataset.statusMedali
                                ||
                                'MEDALI';


                            modalEdit
                                .classList
                                .remove(
                                    'hidden'
                                );

                        }
                    );

                }
            );



        const editMode =
            document.getElementById(
                'editAturanSistemMode'
            );


        if (editMode) {

            editMode.addEventListener(
                'change',
                function () {

                    updateSistemMode(
                        'edit'
                    );

                }
            );

        }



        document
            .getElementById(
                'btnTutupModal'
            )
            ?.addEventListener(
                'click',
                function () {

                    modalEdit.classList.add(
                        'hidden'
                    );

                }
            );


        document
            .getElementById(
                'btnBatalModal'
            )
            ?.addEventListener(
                'click',
                function () {

                    modalEdit.classList.add(
                        'hidden'
                    );

                }
            );



        /* IMPORT */


        const modalImport =
            document.getElementById(
                'modalImportKelas'
            );


        document
            .getElementById(
                'btnImportModal'
            )
            ?.addEventListener(
                'click',
                function () {

                    modalImport
                        .classList
                        .remove(
                            'hidden'
                        );

                }
            );


        function tutupImport() {

            modalImport
                .classList
                .add(
                    'hidden'
                );

        }


        document
            .getElementById(
                'btnTutupModalImport'
            )
            ?.addEventListener(
                'click',
                tutupImport
            );


        document
            .getElementById(
                'btnBatalModalImport'
            )
            ?.addEventListener(
                'click',
                tutupImport
            );



        /* HAPUS SEMUA */


        const formHapus =
            document.getElementById(
                'formHapusSemuaKelas'
            );


        if (formHapus) {

            formHapus.addEventListener(
                'submit',
                function (e) {

                    e.preventDefault();


                    if (
                        !confirm(
                            'PERINGATAN! Sistem hanya akan menghapus semua kelas bila SELURUH kelas belum pernah digunakan. Lanjutkan pemeriksaan?'
                        )
                    ) {

                        return;

                    }


                    const ketik =
                        prompt(
                            'Ketik tepat: HAPUS SEMUA'
                        );


                    if (
                        ketik !==
                        'HAPUS SEMUA'
                    ) {

                        alert(
                            'Konfirmasi tidak sesuai.'
                        );

                        return;

                    }


                    if (
                        !confirm(
                            'Konfirmasi terakhir: hapus seluruh kelas yang belum pernah digunakan sekarang?'
                        )
                    ) {

                        return;

                    }


                    document.getElementById(
                        'konfirmasiHapusSemua'
                    ).value =
                        'HAPUS SEMUA';


                    formHapus.submit();

                }
            );

        }



        /* MOBILE SIDEBAR */


        const menuBtn =
            document.getElementById(
                'mobile-menu-btn'
            );


        const sidebar =
            document.getElementById(
                'sidebar-container'
            );


        const backdrop =
            document.getElementById(
                'sidebar-backdrop'
            );


        function toggleSidebar() {

            sidebar.classList.toggle(
                '-translate-x-full'
            );


            backdrop.classList.toggle(
                'hidden'
            );

        }


        menuBtn
            ?.addEventListener(
                'click',
                toggleSidebar
            );


        backdrop
            ?.addEventListener(
                'click',
                toggleSidebar
            );


        updateKomposisi(
            'tambah'
        );

    }
);


</script>


</body>

</html>