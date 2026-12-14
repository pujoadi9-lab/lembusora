<?php
/**
 * manajemen_atlet.php
 * MASSKENSHI V74 SAFE RESET
 *
 * Manajemen Data Kenshi
 * - Import Atlet CSV
 * - Hapus / Reset Semua Data Kenshi
 */

require_once 'auth_check.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once 'config.php';

if (
    !isset($_SESSION['admin_logged_in']) ||
    $_SESSION['admin_logged_in'] !== true
) {
    header("Location: login_admin.php");
    exit;
}


/**
 * ==========================================================
 * CSRF TOKEN
 * ==========================================================
 */

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}


/**
 * ==========================================================
 * AMBIL DATA KENSHI
 * ==========================================================
 */

try {

    // MASSKENSHI V72 FIX1 - SINKRON KELAS ATLET
    // Sumber utama pendaftaran baru: pemetaan_by_name.
    // pendaftaran_atlet tetap dibaca untuk kompatibilitas data lama.
    $stmt = $pdo->query("
        SELECT
            a.*,
            k.nama_kontingen,
            kelas.daftar_kategori

        FROM atlet a

        JOIN kontingen k
            ON a.kontingen_id = k.id

        LEFT JOIN (
            SELECT
                sumber.atlet_id,
                GROUP_CONCAT(
                    DISTINCT sumber.nama_kategori
                    ORDER BY sumber.nama_kategori ASC
                    SEPARATOR '\n'
                ) AS daftar_kategori
            FROM (
                SELECT
                    pa.atlet_id,
                    TRIM(pa.nama_kategori) AS nama_kategori
                FROM pendaftaran_atlet pa
                WHERE TRIM(COALESCE(pa.nama_kategori, '')) <> ''

                UNION

                SELECT
                    pbn.atlet_id,
                    TRIM(pbn.kategori_tanding) AS nama_kategori
                FROM pemetaan_by_name pbn
                WHERE TRIM(COALESCE(pbn.kategori_tanding, '')) <> ''
            ) sumber
            GROUP BY sumber.atlet_id
        ) kelas
            ON kelas.atlet_id = a.id

        ORDER BY
            a.nama_lengkap ASC
    ");

    $daftar_atlet =
        $stmt->fetchAll(PDO::FETCH_ASSOC);

    $total_kenshi_fix =
        count($daftar_atlet);

} catch (Throwable $e) {

    $daftar_atlet = [];

    $total_kenshi_fix = 0;
}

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
        Manajemen Atlet - Panitia Portal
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
        }

    </script>

</head>


<body
    class="bg-adminbg font-sans text-gray-300 min-h-screen flex flex-col md:flex-row overflow-x-hidden"
>


    <!-- =====================================================
         MOBILE HEADER
    ====================================================== -->

    <header
        class="md:hidden bg-cardbg border-b border-bordergray px-4 py-3 flex items-center justify-between sticky top-0 z-40"
    >

        <div class="flex items-center gap-3">

            <button
                id="mobile-menu-btn"
                class="text-gray-300 hover:text-white focus:outline-none p-1.5 rounded-xl bg-adminbg border border-bordergray"
            >

                <svg
                    class="w-5 h-5"
                    fill="none"
                    stroke="currentColor"
                    viewBox="0 0 24 24"
                >

                    <path
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        stroke-width="2"
                        d="M4 6h16M4 12h16M4 18h16"
                    ></path>

                </svg>

            </button>


            <span
                class="font-bold text-white text-sm tracking-wide"
            >
                MANAJEMEN KENSHI
            </span>

        </div>


        <div
            class="bg-red-950/40 text-red-400 border border-red-900/50 text-[10px] font-bold px-2.5 py-1 rounded-full"
        >
            PANITIA
        </div>

    </header>



    <!-- =====================================================
         SIDEBAR
    ====================================================== -->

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



    <!-- =====================================================
         MAIN CONTENT
    ====================================================== -->

    <main
        class="flex-1 p-4 sm:p-6 md:p-8 overflow-y-auto space-y-6 md:space-y-8 w-full max-w-full"
    >


        <!-- =================================================
             HEADER
        ================================================== -->

        <div
            class="flex flex-col lg:flex-row justify-between items-start lg:items-center border-b border-bordergray pb-6 gap-4"
        >

            <div>

                <h1
                    class="text-xl sm:text-2xl font-black text-white tracking-wide"
                >
                    MANAJEMEN DATA KENSHI (UNIK)
                </h1>


                <p
                    class="text-gray-400 text-xs mt-1"
                >

                    Total Kenshi Riil Terdaftar:

                    <strong
                        class="text-white font-bold"
                    >
                        <?= $total_kenshi_fix; ?> Orang
                    </strong>

                    (Nama tidak duplikat meskipun mengikuti banyak kategori).

                </p>

            </div>



            <!-- =============================================
                 BUTTON AREA
            ============================================== -->

            <div
                class="flex flex-wrap gap-3 w-full lg:w-auto"
            >


                <!-- IMPORT -->

                <button
                    id="btnImportAtlet"
                    type="button"
                    class="w-full lg:w-auto bg-green-700 hover:bg-green-600 text-white text-xs font-bold py-3 px-4 rounded-xl transition-colors shadow-lg shadow-green-900/30 flex items-center justify-center gap-2 uppercase tracking-wider cursor-pointer"
                >

                    <svg
                        class="w-4 h-4 shrink-0"
                        fill="none"
                        stroke="currentColor"
                        viewBox="0 0 24 24"
                    >

                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            stroke-width="2"
                            d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"
                        />

                    </svg>


                    <span>
                        IMPORT ATLET (CSV)
                    </span>

                </button>



                                <!-- MASSKENSHI_SAFE_IMPORT_FOTO_PESERTA_BUTTON -->
                <a
                    href="import_foto_peserta_zip.php"
                    class="w-full lg:w-auto bg-teal-700 hover:bg-teal-600 text-white text-xs font-bold py-3 px-4 rounded-xl transition-colors shadow-lg shadow-teal-900/30 flex items-center justify-center gap-2 uppercase tracking-wider cursor-pointer"
                >
                    <span>📷 IMPORT FOTO PESERTA (ZIP)</span>
                </a>

<!-- HAPUS SEMUA -->

                <button
                    id="btnHapusSemuaAtlet"
                    type="button"
                    class="w-full lg:w-auto bg-red-700 hover:bg-red-600 text-white text-xs font-bold py-3 px-4 rounded-xl transition-colors shadow-lg shadow-red-900/30 flex items-center justify-center gap-2 uppercase tracking-wider cursor-pointer"
                >

                    <span>
                        🗑
                    </span>

                    <span>
                        HAPUS SEMUA DATA KENSHI
                    </span>

                </button>


            </div>

        </div>



        <!-- =================================================
             NOTIFIKASI
        ================================================== -->

        <?php if (isset($_SESSION['notif_pesan'])): ?>

            <div
                class="p-4 rounded-xl text-xs sm:text-sm font-medium border
                <?= ($_SESSION['notif_tipe'] ?? '') === 'sukses'
                    ? 'bg-green-900/30 border-green-800 text-green-400'
                    : 'bg-red-900/30 border-red-800 text-red-400'
                ?>"
            >

                <?= htmlspecialchars(
                    (string)$_SESSION['notif_pesan'],
                    ENT_QUOTES,
                    'UTF-8'
                ); ?>

            </div>


            <?php

            unset(
                $_SESSION['notif_pesan'],
                $_SESSION['notif_tipe']
            );

            ?>


        <?php endif; ?>



        <!-- =================================================
             TABEL DATA KENSHI
        ================================================== -->

        <div
            class="bg-cardbg border border-bordergray rounded-2xl p-4 sm:p-6 shadow-xl space-y-4"
        >


            <h2
                class="text-xs font-bold text-gray-400 uppercase tracking-widest border-b border-bordergray pb-3"
            >
                DAFTAR KENSHI RIIL & KATEGORI MERANGKAP
            </h2>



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
                                NO
                            </th>

                            <th class="py-3 px-3">
                                NAMA LENGKAP KENSHI
                            </th>

                            <th class="py-3 px-3">
                                KONTINGEN / DOJO
                            </th>

                            <th class="py-3 px-3">
                                KATEGORI / KELAS YANG DIIKUTI
                            </th>

                            <th class="py-3 px-3 text-center">
                                STATUS TIMBANG
                            </th>

                        </tr>

                    </thead>



                    <tbody
                        class="divide-y divide-bordergray/50"
                    >


                    <?php if (count($daftar_atlet) > 0): ?>


                        <?php

                        $no = 1;

                        foreach ($daftar_atlet as $row):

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
                                        (string)$row['nama_lengkap'],
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ); ?>

                                </td>


                                <td
                                    class="py-3 px-3 text-gray-300 uppercase"
                                >

                                    <?= htmlspecialchars(
                                        (string)$row['nama_kontingen'],
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ); ?>

                                </td>


                                <td
                                    class="py-3 px-3 font-semibold text-blue-400 uppercase text-xs leading-relaxed whitespace-normal min-w-[200px]"
                                >

                                    <?php

                                    if (
                                        !empty(
                                            $row['daftar_kategori']
                                        )
                                    ) {

                                        echo nl2br(
                                            htmlspecialchars(
                                                (string)$row['daftar_kategori'],
                                                ENT_QUOTES,
                                                'UTF-8'
                                            ),
                                            false
                                        );

                                    } else {

                                        echo
                                            '<span class="text-gray-500 italic">
                                            Belum ada kelas
                                            </span>';
                                    }

                                    ?>

                                </td>


                                <td
                                    class="py-3 px-3 text-center"
                                >

                                    <?php

                                    $statusTimbang =
                                        (string)(
                                            $row['status_timbang']
                                            ?? 'Belum Timbang'
                                        );

                                    ?>


                                    <span
                                        class="px-2.5 py-1 rounded-lg text-[10px] sm:text-xs font-bold uppercase inline-block
                                        <?= $statusTimbang === 'Lulus'
                                            ? 'bg-green-950/60 border border-green-800 text-green-400'
                                            : 'bg-slate-800 text-gray-400 border border-bordergray'
                                        ?>"
                                    >

                                        <?= htmlspecialchars(
                                            $statusTimbang,
                                            ENT_QUOTES,
                                            'UTF-8'
                                        ); ?>

                                    </span>

                                </td>


                            </tr>


                        <?php endforeach; ?>


                    <?php else: ?>


                        <tr>

                            <td
                                colspan="5"
                                class="py-6 text-center text-gray-500 italic"
                            >

                                BELUM ADA DATA KENSHI.
                                SILAKAN LAKUKAN IMPORT CSV.

                            </td>

                        </tr>


                    <?php endif; ?>


                    </tbody>

                </table>

            </div>

        </div>


    </main>



    <!-- =====================================================
         MODAL IMPORT
    ====================================================== -->

    <div
        id="modalImportAtlet"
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
                    IMPORT DATA ATLET MASSAL
                </h3>


                <button
                    type="button"
                    class="btnTutupModalImportAtlet text-gray-400 hover:text-white font-bold text-xl cursor-pointer"
                >
                    &times;
                </button>


            </div>



            <form
                action="proses_import_atlet.php"
                method="POST"
                enctype="multipart/form-data"
                class="space-y-4"
            >


                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= htmlspecialchars(
                        $_SESSION['csrf_token'],
                        ENT_QUOTES,
                        'UTF-8'
                    ); ?>"
                >


                <div>


                    <label
                        class="block text-xs font-bold text-gray-400 uppercase tracking-wider mb-2"
                    >
                        PILIH FILE CSV
                    </label>


                    <input
                        type="file"
                        name="file_csv"
                        accept=".csv,.txt"
                        required
                        class="w-full text-xs text-gray-400 file:mr-4 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-gray-800 file:text-white cursor-pointer"
                    >


                </div>



                <div
                    class="flex justify-end gap-3 pt-4 border-t border-bordergray"
                >


                    <button
                        type="button"
                        class="btnTutupModalImportAtlet bg-cardbg border border-bordergray text-gray-300 text-xs font-bold py-3 px-5 rounded-xl transition uppercase cursor-pointer"
                    >
                        BATAL
                    </button>


                    <button
                        type="submit"
                        class="bg-green-700 hover:bg-green-600 text-white text-xs font-extrabold py-3 px-6 rounded-xl transition uppercase tracking-wider cursor-pointer"
                    >
                        UNGGAH & PROSES
                    </button>


                </div>


            </form>


        </div>

    </div>



    <!-- =====================================================
         MODAL HAPUS SEMUA KENSHI
    ====================================================== -->

    <div
        id="modalHapusSemuaAtlet"
        class="fixed inset-0 bg-black/80 backdrop-blur-sm z-[60] flex items-center justify-center p-4 hidden"
    >


        <div
            class="bg-cardbg border border-red-800/70 rounded-2xl w-full max-w-xl p-5 sm:p-6 shadow-2xl space-y-5"
        >


            <div
                class="flex justify-between items-start gap-4 border-b border-bordergray pb-4"
            >


                <div>

                    <h3
                        class="text-base font-black text-red-400 uppercase"
                    >
                        HAPUS SEMUA DATA KENSHI
                    </h3>


                    <p
                        class="text-[11px] text-gray-400 mt-1"
                    >
                        Reset seluruh data peserta dan data pertandingan
                        yang bergantung pada peserta.
                    </p>

                </div>


                <button
                    type="button"
                    class="btnTutupModalHapus text-gray-400 hover:text-white font-bold text-xl cursor-pointer"
                >
                    &times;
                </button>


            </div>



            <div
                class="rounded-xl border border-red-900/60 bg-red-950/30 p-4 text-xs leading-relaxed text-red-100"
            >


                <div
                    class="font-black mb-2"
                >
                    ⚠ TINDAKAN INI TIDAK DAPAT DIBATALKAN
                </div>


                <ul
                    class="list-disc pl-5 space-y-1 text-red-200"
                >

                    <li>
                        Semua data Kenshi / Atlet akan dihapus.
                    </li>

                    <li>
                        Pendaftaran, pemetaan peserta, drawing,
                        rundown, hasil pertandingan, outcome,
                        medali dan snapshot drawing akan dibersihkan.
                    </li>

                    <li>
                        Master kelas, kontingen,
                        konfigurasi pertandingan, logo,
                        user/admin dan pengaturan sistem
                        tetap dipertahankan.
                    </li>

                    <li>
                        Status Drawing seluruh kelas
                        dikembalikan menjadi
                        <b>Belum Diundi</b>.
                    </li>

                </ul>


            </div>



            <form
                action="proses_hapus_semua_atlet.php"
                method="POST"
                class="space-y-4"
                onsubmit="return konfirmasiHapusSemuaAtlet()"
            >


                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= htmlspecialchars(
                        $_SESSION['csrf_token'],
                        ENT_QUOTES,
                        'UTF-8'
                    ); ?>"
                >



                <div>


                    <label
                        class="block text-[11px] font-bold text-gray-300 uppercase mb-2"
                    >

                        Ketik persis:

                        <span
                            class="text-red-400"
                        >
                            HAPUS SEMUA KENSHI
                        </span>

                    </label>



                    <input
                        id="konfirmasiHapusSemuaAtlet"
                        name="konfirmasi"
                        type="text"
                        autocomplete="off"
                        required
                        placeholder="HAPUS SEMUA KENSHI"
                        class="w-full bg-inputbg border border-red-900/70 rounded-xl px-4 py-3 text-sm text-white font-bold outline-none focus:border-red-500"
                    >


                </div>



                <div
                    class="flex flex-col-reverse sm:flex-row justify-end gap-3 pt-2"
                >


                    <button
                        type="button"
                        class="btnTutupModalHapus bg-slate-800 hover:bg-slate-700 text-gray-200 text-xs font-bold py-3 px-5 rounded-xl uppercase cursor-pointer"
                    >
                        BATAL
                    </button>


                    <button
                        id="btnSubmitHapusSemuaAtlet"
                        type="submit"
                        class="bg-red-700 hover:bg-red-600 text-white text-xs font-black py-3 px-5 rounded-xl uppercase shadow-lg cursor-pointer"
                    >
                        🗑 HAPUS SEMUA DATA KENSHI
                    </button>


                </div>


            </form>


        </div>

    </div>



    <!-- =====================================================
         JAVASCRIPT
    ====================================================== -->

    <script>


        document.addEventListener(
            'DOMContentLoaded',
            function () {


                /**
                 * ===========================================
                 * MODAL IMPORT
                 * ===========================================
                 */

                const modalImportAtlet =
                    document.getElementById(
                        'modalImportAtlet'
                    );


                const btnImportAtlet =
                    document.getElementById(
                        'btnImportAtlet'
                    );


                if (btnImportAtlet) {

                    btnImportAtlet.addEventListener(
                        'click',
                        function () {

                            modalImportAtlet
                                .classList
                                .remove('hidden');

                        }
                    );

                }


                document
                    .querySelectorAll(
                        '.btnTutupModalImportAtlet'
                    )
                    .forEach(
                        function (btn) {

                            btn.addEventListener(
                                'click',
                                function () {

                                    modalImportAtlet
                                        .classList
                                        .add('hidden');

                                }
                            );

                        }
                    );



                /**
                 * ===========================================
                 * MODAL RESET KENSHI
                 * ===========================================
                 */

                const modalHapusSemuaAtlet =
                    document.getElementById(
                        'modalHapusSemuaAtlet'
                    );


                const btnHapusSemuaAtlet =
                    document.getElementById(
                        'btnHapusSemuaAtlet'
                    );


                if (btnHapusSemuaAtlet) {

                    btnHapusSemuaAtlet.addEventListener(
                        'click',
                        function () {


                            const input =
                                document.getElementById(
                                    'konfirmasiHapusSemuaAtlet'
                                );


                            if (input) {
                                input.value = '';
                            }


                            modalHapusSemuaAtlet
                                .classList
                                .remove('hidden');


                            setTimeout(
                                function () {

                                    if (input) {
                                        input.focus();
                                    }

                                },
                                100
                            );

                        }
                    );

                }



                document
                    .querySelectorAll(
                        '.btnTutupModalHapus'
                    )
                    .forEach(
                        function (btn) {

                            btn.addEventListener(
                                'click',
                                function () {

                                    modalHapusSemuaAtlet
                                        .classList
                                        .add('hidden');

                                }
                            );

                        }
                    );



                /**
                 * ===========================================
                 * MOBILE SIDEBAR
                 * ===========================================
                 */

                const menuBtn =
                    document.getElementById(
                        'mobile-menu-btn'
                    );


                const sidebarContainer =
                    document.getElementById(
                        'sidebar-container'
                    );


                const backdrop =
                    document.getElementById(
                        'sidebar-backdrop'
                    );


                function toggleSidebar() {

                    sidebarContainer
                        .classList
                        .toggle(
                            '-translate-x-full'
                        );


                    backdrop
                        .classList
                        .toggle('hidden');

                }


                if (menuBtn) {

                    menuBtn.addEventListener(
                        'click',
                        toggleSidebar
                    );

                }


                if (backdrop) {

                    backdrop.addEventListener(
                        'click',
                        toggleSidebar
                    );

                }


            }
        );



        /**
         * ==================================================
         * KONFIRMASI RESET
         * ==================================================
         */

        function konfirmasiHapusSemuaAtlet() {


            const input =
                document.getElementById(
                    'konfirmasiHapusSemuaAtlet'
                );


            const expected =
                'HAPUS SEMUA KENSHI';



            if (
                !input ||
                input.value.trim() !== expected
            ) {


                alert(
                    'Konfirmasi tidak sesuai.\n\n' +
                    'Ketik persis: ' +
                    expected
                );


                if (input) {
                    input.focus();
                }


                return false;

            }



            const yakin =
                confirm(
                    'PERINGATAN!\n\n' +

                    'Semua data Kenshi beserta data ' +
                    'pertandingan yang bergantung pada ' +
                    'peserta akan dihapus.\n\n' +

                    'Master Kelas, Kontingen, Pengaturan, ' +
                    'Logo dan User Admin tetap dipertahankan.\n\n' +

                    'Yakin ingin melanjutkan?'
                );


            if (!yakin) {
                return false;
            }



            const btn =
                document.getElementById(
                    'btnSubmitHapusSemuaAtlet'
                );


            if (btn) {

                btn.disabled = true;

                btn.classList.add(
                    'opacity-60',
                    'cursor-wait'
                );

                btn.innerHTML =
                    '⏳ MENGHAPUS DATA...';

            }


            return true;

        }


    </script>


</body>

</html>