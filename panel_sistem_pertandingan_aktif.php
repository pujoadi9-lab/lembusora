<?php
/**
 * ============================================================
 * MASSKENSHI V58
 * PANEL SISTEM PERTANDINGAN AKTIF
 * ============================================================
 */

if (!isset($pdo)) {
    return;
}

require_once __DIR__ . '/aturan_sistem_aktif.php';

/**
 * CSRF
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}


/**
 * ============================================================
 * BACA PENGATURAN AKTIF
 * ============================================================
 */

$mkSistemRandoriAktif = mkV58GetRandoriDefault($pdo);

$mkModeEmbuAktif = mkV58GetEmbuMode($pdo);

$mkSistemEmbuManual = mkV58GetEmbuManualDefault($pdo);


/**
 * Label ringkas
 */
$mkLabelModeEmbu =
    $mkModeEmbuAktif === 'AUTO_PESERTA'
        ? 'Otomatis Berdasarkan Jumlah Peserta'
        : 'Manual';
?>

<!-- =========================================================
     MASSKENSHI V58
     SISTEM PERTANDINGAN AKTIF
========================================================= -->

<div class="bg-cardbg border border-bordergray rounded-2xl p-5 sm:p-6 shadow-xl">

    <!-- HEADER -->
    <div class="flex flex-col lg:flex-row lg:items-start lg:justify-between gap-4 border-b border-bordergray pb-5 mb-5">

        <div>
            <div class="flex flex-wrap items-center gap-2">

                <h2 class="text-sm sm:text-base font-black text-white uppercase tracking-wider">
                    Sistem Pertandingan Aktif
                </h2>

                <span class="px-2.5 py-1 rounded-lg bg-emerald-950/60 border border-emerald-800 text-emerald-300 text-[9px] sm:text-[10px] font-black uppercase tracking-widest">
                    Default Kejuaraan
                </span>

            </div>

            <p class="text-xs text-gray-400 mt-2 max-w-3xl leading-relaxed">
                Aturan pada bagian ini menjadi sistem pertandingan utama untuk kelas yang menggunakan
                <strong class="text-cyan-300">Ikuti Pengaturan Pertandingan Aktif</strong>.
                Kelas tertentu tetap dapat menggunakan override khusus melalui Manajemen Kelas.
            </p>

        </div>

        <div class="shrink-0">

            <div class="rounded-xl bg-slate-950/60 border border-slate-700 px-3 py-2">

                <div class="text-[9px] font-black uppercase tracking-widest text-gray-500">
                    Status
                </div>

                <div class="text-[11px] font-bold text-emerald-300 mt-0.5">
                    ● Aturan Aktif
                </div>

            </div>

        </div>

    </div>


    <form
        method="POST"
        action="proses_pengaturan_sistem_aktif.php"
        class="space-y-6"
    >

        <input
            type="hidden"
            name="csrf_token"
            value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES); ?>"
        >


        <!-- =====================================================
             GRID RANDORI + EMBU
        ====================================================== -->

        <div class="grid grid-cols-1 xl:grid-cols-2 gap-5">


            <!-- =================================================
                 RANDORI
            ================================================== -->

            <div class="rounded-2xl border border-blue-900/70 bg-blue-950/20 overflow-hidden">

                <div class="px-5 py-4 border-b border-blue-900/60 bg-blue-950/30">

                    <div class="flex items-center justify-between gap-3">

                        <div>

                            <div class="flex items-center gap-2">

                                <span class="text-lg">🥋</span>

                                <h3 class="text-sm font-black uppercase tracking-wider text-blue-300">
                                    Randori
                                </h3>

                            </div>

                            <p class="text-[11px] text-gray-400 mt-1">
                                Sistem utama seluruh kelas Randori yang menggunakan mode FOLLOW.
                            </p>

                        </div>

                        <span class="px-2.5 py-1 rounded-lg bg-blue-950 border border-blue-800 text-blue-300 text-[9px] font-black uppercase">
                            Default
                        </span>

                    </div>

                </div>


                <div class="p-5 space-y-4">

                    <div>

                        <label class="block text-[10px] font-black uppercase tracking-widest text-gray-400 mb-2">
                            Sistem Pertandingan Randori
                        </label>

                        <select
                            name="rule_sistem_randori"
                            required
                            class="w-full bg-inputbg border border-bordergray rounded-xl px-4 py-3.5 text-sm text-white font-bold focus:outline-none focus:border-blue-500 transition"
                        >

                            <option
                                value="Sistem Gugur (Single Elimination)"
                                <?= $mkSistemRandoriAktif === 'Sistem Gugur (Single Elimination)' ? 'selected' : ''; ?>
                            >
                                Sistem Gugur (Single Elimination)
                            </option>

                            <option
                                value="Double Eliminasi"
                                <?= $mkSistemRandoriAktif === 'Double Eliminasi' ? 'selected' : ''; ?>
                            >
                                Double Eliminasi
                            </option>

                        </select>

                    </div>


                    <div class="rounded-xl bg-slate-950/40 border border-slate-700/70 p-4">

                        <div class="flex items-start gap-3">

                            <div class="text-blue-400 text-base leading-none mt-0.5">
                                ℹ
                            </div>

                            <p class="text-[11px] leading-relaxed text-gray-400">

                                Semua kelas Randori baru akan mengikuti pilihan ini secara default.
                                Jika satu kelas mempunyai ketentuan khusus, gunakan
                                <strong class="text-white">Override Khusus Kelas</strong>
                                pada Manajemen Kelas.

                            </p>

                        </div>

                    </div>

                </div>

            </div>



            <!-- =================================================
                 EMBU
            ================================================== -->

            <div class="rounded-2xl border border-purple-900/70 bg-purple-950/20 overflow-hidden">

                <div class="px-5 py-4 border-b border-purple-900/60 bg-purple-950/30">

                    <div class="flex items-center justify-between gap-3">

                        <div>

                            <div class="flex items-center gap-2">

                                <span class="text-lg">🏆</span>

                                <h3 class="text-sm font-black uppercase tracking-wider text-purple-300">
                                    Embu
                                </h3>

                            </div>

                            <p class="text-[11px] text-gray-400 mt-1">
                                Dapat ditentukan otomatis berdasarkan jumlah peserta.
                            </p>

                        </div>

                        <span
                            id="mkEmbuModeBadge"
                            class="px-2.5 py-1 rounded-lg bg-purple-950 border border-purple-800 text-purple-300 text-[9px] font-black uppercase"
                        >
                            <?= htmlspecialchars($mkLabelModeEmbu); ?>
                        </span>

                    </div>

                </div>


                <div class="p-5 space-y-5">

                    <!-- MODE -->
                    <div>

                        <label class="block text-[10px] font-black uppercase tracking-widest text-gray-400 mb-2">
                            Cara Menentukan Sistem Embu
                        </label>

                        <select
                            name="rule_sistem_embu_mode"
                            id="mkRuleEmbuMode"
                            class="w-full bg-inputbg border border-bordergray rounded-xl px-4 py-3.5 text-sm text-white font-bold focus:outline-none focus:border-purple-500 transition"
                        >

                            <option
                                value="AUTO_PESERTA"
                                <?= $mkModeEmbuAktif === 'AUTO_PESERTA' ? 'selected' : ''; ?>
                            >
                                Otomatis berdasarkan jumlah peserta
                            </option>

                            <option
                                value="MANUAL"
                                <?= $mkModeEmbuAktif === 'MANUAL' ? 'selected' : ''; ?>
                            >
                                Gunakan satu sistem manual
                            </option>

                        </select>

                    </div>


                    <!-- =================================================
                         AUTO RULE
                    ================================================== -->

                    <div
                        id="mkEmbuAutoPanel"
                        class="<?= $mkModeEmbuAktif === 'AUTO_PESERTA' ? '' : 'hidden'; ?>"
                    >

                        <div class="rounded-xl border border-purple-900/60 bg-slate-950/30 overflow-hidden">

                            <div class="px-4 py-3 border-b border-purple-900/50">

                                <div class="text-[10px] font-black uppercase tracking-widest text-purple-300">
                                    Rule Otomatis Embu
                                </div>

                                <p class="text-[10px] text-gray-500 mt-1">
                                    Sistem ditentukan saat jumlah peserta kelas sudah diketahui.
                                </p>

                            </div>


                            <div class="divide-y divide-slate-800">


                                <!-- 1 - 9 -->
                                <div class="grid grid-cols-[70px_1fr] sm:grid-cols-[95px_1fr] gap-3 px-4 py-3">

                                    <div class="text-xs font-black text-white">
                                        1–9
                                    </div>

                                    <div>

                                        <div class="text-xs font-bold text-cyan-300">
                                            Babak 1 + Babak 2
                                        </div>

                                        <div class="text-[10px] text-gray-500 mt-0.5">
                                            Non Pool
                                        </div>

                                    </div>

                                </div>


                                <!-- 10 - 18 -->
                                <div class="grid grid-cols-[70px_1fr] sm:grid-cols-[95px_1fr] gap-3 px-4 py-3">

                                    <div class="text-xs font-black text-white">
                                        10–18
                                    </div>

                                    <div>

                                        <div class="text-xs font-bold text-purple-300">
                                            2 Pool
                                        </div>

                                        <div class="text-[10px] text-gray-500 mt-0.5">
                                            4 terbaik dari masing-masing pool → 8 Finalis
                                        </div>

                                    </div>

                                </div>


                                <!-- 19 - 27 -->
                                <div class="grid grid-cols-[70px_1fr] sm:grid-cols-[95px_1fr] gap-3 px-4 py-3">

                                    <div class="text-xs font-black text-white">
                                        19–27
                                    </div>

                                    <div>

                                        <div class="text-xs font-bold text-purple-300">
                                            3 Pool
                                        </div>

                                        <div class="text-[10px] text-gray-500 mt-0.5">
                                            3 terbaik dari masing-masing pool → 9 Finalis
                                        </div>

                                    </div>

                                </div>


                                <!-- 28 - 36 -->
                                <div class="grid grid-cols-[70px_1fr] sm:grid-cols-[95px_1fr] gap-3 px-4 py-3">

                                    <div class="text-xs font-black text-white">
                                        28–36
                                    </div>

                                    <div>

                                        <div class="text-xs font-bold text-purple-300">
                                            4 Pool
                                        </div>

                                        <div class="text-[10px] text-gray-500 mt-0.5">
                                            2 terbaik dari masing-masing pool → 8 Finalis
                                        </div>

                                    </div>

                                </div>


                                <!-- > 36 -->
                                <div class="grid grid-cols-[70px_1fr] sm:grid-cols-[95px_1fr] gap-3 px-4 py-3 bg-amber-950/10">

                                    <div class="text-xs font-black text-amber-300">
                                        &gt;36
                                    </div>

                                    <div>

                                        <div class="text-xs font-bold text-amber-300">
                                            Perlu Telaah
                                        </div>

                                        <div class="text-[10px] text-gray-500 mt-0.5">
                                            Gunakan override khusus pada kelas tersebut.
                                        </div>

                                    </div>

                                </div>

                            </div>

                        </div>

                    </div>



                    <!-- =================================================
                         MANUAL
                    ================================================== -->

                    <div
                        id="mkEmbuManualPanel"
                        class="<?= $mkModeEmbuAktif === 'MANUAL' ? '' : 'hidden'; ?>"
                    >

                        <label class="block text-[10px] font-black uppercase tracking-widest text-gray-400 mb-2">
                            Sistem Embu Manual
                        </label>

                        <select
                            name="rule_sistem_embu_manual"
                            class="w-full bg-inputbg border border-bordergray rounded-xl px-4 py-3.5 text-sm text-white font-bold focus:outline-none focus:border-purple-500 transition"
                        >

                            <option
                                value="Babak 1 Babak 2 (Non Pool)"
                                <?= $mkSistemEmbuManual === 'Babak 1 Babak 2 (Non Pool)' ? 'selected' : ''; ?>
                            >
                                Babak 1 & Babak 2 (Non Pool)
                            </option>

                            <option
                                value="Babak Penyisihan (Pool)"
                                <?= $mkSistemEmbuManual === 'Babak Penyisihan (Pool)' ? 'selected' : ''; ?>
                            >
                                Babak Penyisihan (Pool)
                            </option>

                            <option
                                value="Double Eliminasi"
                                <?= $mkSistemEmbuManual === 'Double Eliminasi' ? 'selected' : ''; ?>
                            >
                                Double Eliminasi
                            </option>

                            <option
                                value="1 x Main"
                                <?= $mkSistemEmbuManual === '1 x Main' ? 'selected' : ''; ?>
                            >
                                1 x Main
                            </option>

                        </select>


                        <div class="mt-3 rounded-xl bg-amber-950/20 border border-amber-900/60 p-3.5">

                            <p class="text-[10px] sm:text-[11px] text-amber-200/80 leading-relaxed">

                                Mode manual membuat seluruh kelas Embu yang memakai
                                <strong>FOLLOW</strong>
                                menggunakan sistem yang sama, tanpa melihat jumlah peserta.

                            </p>

                        </div>

                    </div>

                </div>

            </div>

        </div>



        <!-- =====================================================
             INFO PRIORITAS RULE
        ====================================================== -->

        <div class="rounded-xl border border-slate-700 bg-slate-950/40 p-4">

            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">

                <div>

                    <div class="text-[10px] font-black text-gray-300 uppercase tracking-widest">
                        Prioritas Sistem Pertandingan
                    </div>

                    <div class="flex flex-wrap items-center gap-2 mt-2 text-[10px] font-bold">

                        <span class="px-2.5 py-1 rounded-lg border border-emerald-800 bg-emerald-950/40 text-emerald-300">
                            1. SNAPSHOT DRAWING
                        </span>

                        <span class="text-gray-600">→</span>

                        <span class="px-2.5 py-1 rounded-lg border border-amber-800 bg-amber-950/40 text-amber-300">
                            2. OVERRIDE KELAS
                        </span>

                        <span class="text-gray-600">→</span>

                        <span class="px-2.5 py-1 rounded-lg border border-blue-800 bg-blue-950/40 text-blue-300">
                            3. PENGATURAN AKTIF
                        </span>

                    </div>

                </div>


                <button
                    type="submit"
                    class="w-full lg:w-auto bg-emerald-700 hover:bg-emerald-600 text-white text-xs font-black py-3 px-6 rounded-xl transition shadow-lg shadow-emerald-950/30 uppercase tracking-wider"
                >
                    Simpan Sistem Pertandingan
                </button>

            </div>

        </div>

    </form>

</div>



<script>
document.addEventListener('DOMContentLoaded', function () {

    const modeSelect =
        document.getElementById('mkRuleEmbuMode');

    const autoPanel =
        document.getElementById('mkEmbuAutoPanel');

    const manualPanel =
        document.getElementById('mkEmbuManualPanel');

    const badge =
        document.getElementById('mkEmbuModeBadge');


    function refreshEmbuMode() {

        if (!modeSelect) return;

        const mode = modeSelect.value;

        if (mode === 'MANUAL') {

            if (autoPanel) {
                autoPanel.classList.add('hidden');
            }

            if (manualPanel) {
                manualPanel.classList.remove('hidden');
            }

            if (badge) {
                badge.textContent = 'Manual';
            }

        } else {

            if (autoPanel) {
                autoPanel.classList.remove('hidden');
            }

            if (manualPanel) {
                manualPanel.classList.add('hidden');
            }

            if (badge) {
                badge.textContent = 'Otomatis Berdasarkan Jumlah Peserta';
            }
        }
    }


    if (modeSelect) {

        modeSelect.addEventListener(
            'change',
            refreshEmbuMode
        );

        refreshEmbuMode();
    }

});
</script>