<?php
// sidebar.php - Responsive Navigation V5.5.2 - Group Color Accent
$current_page = basename($_SERVER['PHP_SELF'] ?? '');
$is_zona_penting_page = in_array($current_page, ['reset_pertandingan.php', 'download_seluruh_data.php', 'upload_seluruh_data.php'], true);

function mkSidebarActive(array $pages): bool {
    global $current_page;
    return in_array($current_page, $pages, true);
}

function mkSidebarLink(string $href, string $icon, string $label, array $pages = [], string $accent = 'red'): void {
    $active = mkSidebarActive($pages ?: [$href]);
    $accentClass = $accent === 'cyan' ? 'border-cyan-500' : 'border-kempo_red';
    $class = $active
        ? "bg-slate-800 text-white border-l-4 {$accentClass} shadow-inner"
        : 'text-slate-300 hover:bg-slate-800/70 hover:text-white border-l-4 border-transparent';
    ?>
    <a href="<?= htmlspecialchars($href, ENT_QUOTES, 'UTF-8') ?>"
       class="mk-sidebar-link group flex min-w-0 items-center gap-3 rounded-xl px-3 py-2.5 text-[13px] font-semibold transition-all <?= $class ?>"
       <?= $active ? 'aria-current="page"' : '' ?>>
        <span class="mk-sidebar-icon flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-slate-800/70 text-base group-hover:bg-slate-700/80"><?= $icon ?></span>
        <span class="min-w-0 flex-1 whitespace-normal break-words leading-4"><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></span>
    </a>
    <?php
}
?>

<style>
    /* Sidebar responsive guard: tetap bekerja meski wrapper halaman berbeda-beda. */
    #sidebar-container { max-width: 100vw; }
    #mk-sidebar { width: min(20rem, 88vw); height: 100dvh; }
    #mk-sidebar nav { scrollbar-width: thin; scrollbar-color: rgba(100,116,139,.55) transparent; }
    #mk-sidebar nav::-webkit-scrollbar { width: 6px; }
    #mk-sidebar nav::-webkit-scrollbar-thumb { background: rgba(100,116,139,.55); border-radius: 999px; }
    #mk-sidebar nav::-webkit-scrollbar-track { background: transparent; }
    @media (min-width: 768px) {
        #mk-sidebar { width: 16rem; height: 100vh; }
    }
    @media (min-width: 1280px) {
        #mk-sidebar { width: 18rem; }
    }
    @media (max-width: 767px) {
        #sidebar-container { width: min(20rem, 88vw); }
        #mk-sidebar .mk-sidebar-link { min-height: 46px; }
    }

    /* V5.5.2: identitas visual per kelompok menu. Warna sengaja sangat tipis agar
       orientasi lebih cepat tanpa membuat sidebar terlihat ramai. */
    #mk-sidebar .mk-sidebar-group {
        border: 1px solid transparent;
        border-radius: 16px;
        padding: 10px 8px 8px;
        box-shadow: inset 0 1px 0 rgba(255,255,255,.015);
    }
    #mk-sidebar .mk-sidebar-group-title {
        display: flex;
        align-items: center;
        gap: 7px;
        margin-bottom: 7px;
    }
    #mk-sidebar .mk-sidebar-group-title::before {
        content: '';
        width: 5px;
        height: 5px;
        border-radius: 999px;
        flex: 0 0 auto;
        background: currentColor;
        box-shadow: 0 0 10px currentColor;
        opacity: .85;
    }
    #mk-sidebar .mk-group-main {
        background: rgba(30, 64, 175, .095);
        border-color: rgba(59, 130, 246, .14);
    }
    #mk-sidebar .mk-group-main .mk-sidebar-group-title { color: rgb(96 165 250); }

    #mk-sidebar .mk-group-operational {
        background: rgba(127, 29, 29, .105);
        border-color: rgba(239, 68, 68, .14);
    }
    #mk-sidebar .mk-group-operational .mk-sidebar-group-title { color: rgb(248 113 113); }

    #mk-sidebar .mk-group-analytics {
        background: rgba(88, 28, 135, .105);
        border-color: rgba(168, 85, 247, .15);
    }
    #mk-sidebar .mk-group-analytics .mk-sidebar-group-title { color: rgb(192 132 252); }

    #mk-sidebar .mk-group-data {
        background: rgba(6, 78, 59, .105);
        border-color: rgba(16, 185, 129, .14);
    }
    #mk-sidebar .mk-group-data .mk-sidebar-group-title { color: rgb(52 211 153); }

    #mk-sidebar .mk-group-settings {
        background: rgba(120, 53, 15, .105);
        border-color: rgba(245, 158, 11, .14);
    }
    #mk-sidebar .mk-group-settings .mk-sidebar-group-title { color: rgb(251 191 36); }

    #mk-sidebar .mk-group-access {
        background: rgba(8, 51, 68, .12);
        border-color: rgba(34, 211, 238, .14);
    }
    #mk-sidebar .mk-group-access .mk-sidebar-group-title { color: rgb(103 232 249); }

    #mk-sidebar .mk-group-danger {
        background: rgba(69, 10, 10, .12);
        border-color: rgba(248, 113, 113, .13);
    }

    #mk-sidebar .mk-group-account {
        background: rgba(30, 41, 59, .38);
        border-color: rgba(100, 116, 139, .12);
    }

    @media (max-width: 767px) {
        #mk-sidebar .mk-sidebar-group { border-radius: 14px; padding: 9px 7px 7px; }
    }
</style>

<aside id="mk-sidebar" class="bg-[#0f172a] text-white flex flex-col shadow-2xl border-r border-slate-800 shrink-0 overflow-hidden">
    <!-- Header selalu terlihat -->
    <div class="h-16 sm:h-20 flex items-center justify-between gap-3 px-4 sm:px-5 border-b border-slate-800 shrink-0 bg-[#0f172a]">
        <a href="dashboard_admin.php" class="min-w-0 flex items-center gap-3" aria-label="MassKenshi - Beranda">
            <div class="h-9 w-9 shrink-0 rounded-xl bg-red-600/15 border border-red-500/25 flex items-center justify-center text-lg">🥋</div>
            <div class="min-w-0">
                <div class="text-sm font-black tracking-[0.16em] text-kempo_red uppercase truncate">MASS KENSHI</div>
                <div class="text-[9px] sm:text-[10px] font-bold tracking-wider text-slate-500 uppercase truncate">Tournament Management</div>
            </div>
        </a>
        <button id="sidebar-close-btn" type="button"
                class="md:hidden shrink-0 text-slate-400 hover:text-white hover:bg-slate-800 p-2 rounded-xl focus:outline-none focus:ring-2 focus:ring-red-500/60"
                aria-label="Tutup menu">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
            </svg>
        </button>
    </div>

    <!-- Area menu yang bisa di-scroll -->
    <nav class="flex-1 min-h-0 overflow-y-auto overflow-x-hidden px-3 py-4 space-y-5 overscroll-contain" aria-label="Navigasi Admin">
        <!-- MASSKENSHI V69 GLOBAL FINAL DRAW NOTICE -->
        <?php include __DIR__ . '/v69_global_final_drawing_notice.php'; ?>
        <section class="mk-sidebar-group mk-group-main">
            <div class="mk-sidebar-group-title px-3 text-[9px] font-black uppercase tracking-[0.18em]">Utama</div>
            <div class="space-y-1">
                <?php mkSidebarLink('dashboard_admin.php', '🏠', 'Beranda'); ?>
                <?php mkSidebarLink('checking_peserta.php', '✅', 'Checking Peserta'); ?>
                 <?php mkSidebarLink('penimbangan_randori.php', '⚖️', 'Penimbangan Randori'); ?>
            </div>
        </section>

        <section class="mk-sidebar-group mk-group-operational">
            <div class="mk-sidebar-group-title px-3 text-[9px] font-black uppercase tracking-[0.18em]">Operasional Pertandingan</div>
            <div class="space-y-1">
                <?php mkSidebarLink('drawing_bagan.php', '📊', 'Drawing Bagan'); ?>
                <?php mkSidebarLink('manajemen_jadwal.php', '📅', 'Manajemen Jadwal'); ?>
                <?php mkSidebarLink('manajemen_cetak_form.php', '🖨️', 'Cetak Form Pertandingan'); ?>
                <?php mkSidebarLink('input_wasit.php', '🧑‍⚖️', 'Input Wasit'); ?>
                <?php mkSidebarLink('input_penilaian.php', '✍️', 'Input Penilaian', ['input_penilaian.php', 'input_nilai_embu.php']); ?>
                <?php mkSidebarLink('pengaturan_urutanmain_official.php', '📋', 'Pengaturan Urutan Main Official'); ?>
            </div>
        </section>

        <section class="mk-sidebar-group mk-group-analytics">
            <div class="mk-sidebar-group-title px-3 text-[9px] font-black uppercase tracking-[0.18em]">Hasil &amp; Analitik</div>
            <div class="space-y-1">
                <?php mkSidebarLink('rekap_hasil.php', '🏆', 'Rekap Hasil'); ?>
                <?php mkSidebarLink('catatan_pertandingan.php', '📜', 'Hasil Pertandingan'); ?>
                <?php mkSidebarLink('audit_grafik_wasit.php', '📈', 'Grafik Wasit'); ?>
            </div>
        </section>

        <section class="mk-sidebar-group mk-group-data">
            <div class="mk-sidebar-group-title px-3 text-[9px] font-black uppercase tracking-[0.18em]">Data Kejuaraan</div>
            <div class="space-y-1">
                <?php mkSidebarLink('manajemen_kontingen.php', '🏫', 'Manajemen Kontingen'); ?>
                <?php mkSidebarLink('manajemen_atlet.php', '👥', 'Manajemen Atlet'); ?>
                <?php mkSidebarLink('manajemen_kelas.php', '🥋', 'Manajemen Kelas'); ?>
                <?php mkSidebarLink('manajemen_pendaftaran.php', '📝', 'Manajemen Pendaftaran'); ?>
            </div>
        </section>

        <section class="mk-sidebar-group mk-group-settings">
            <div class="mk-sidebar-group-title px-3 text-[9px] font-black uppercase tracking-[0.18em]">Pengaturan</div>
            <div class="space-y-1">
                <?php mkSidebarLink('pengaturan_pertandingan.php', '⚙️', 'Pengaturan Pertandingan Aktif', ['pengaturan_pertandingan.php'], 'cyan'); ?>

<?php mkSidebarLink(
    'pengaturan_eligibility.php',
    '🎓',
    'Eligibility Usia / Sekolah',
    [
        'pengaturan_eligibility.php',
        'preview_eligibility.php'
    ],
    'cyan'
); ?>

<?php mkSidebarLink('pengaturan_format_kelas.php', '🧩', 'Format Pertandingan'); ?>
                <?php mkSidebarLink('festival_tandoku.php', '🎯', 'Festival Tandoku'); ?>
                <?php mkSidebarLink('manajemen_logo.php', '🖼️', 'Logo & Identitas'); ?>
            </div>
        </section>

        <section class="mk-sidebar-group mk-group-access">
            <div class="mk-sidebar-group-title px-3 text-[9px] font-black uppercase tracking-[0.18em]">Akses & Bantuan</div>
            <div class="space-y-1.5">
                <a href="portal_akses.php"
                   class="mk-sidebar-link group flex min-w-0 items-center gap-3 rounded-xl px-3 py-2.5 text-[13px] font-semibold transition-all border <?= mkSidebarActive(['portal_akses.php']) ? 'border-cyan-500/50 bg-cyan-950/40 text-cyan-200' : 'border-cyan-900/50 bg-cyan-950/20 text-cyan-300 hover:bg-cyan-950/40 hover:text-cyan-200' ?>">
                    <span class="mk-sidebar-icon flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-cyan-950/80 text-base">🔗</span>
                    <span class="min-w-0 flex-1 leading-4">Portal Akses</span>
                    <span class="shrink-0 rounded-md border border-cyan-800/70 bg-cyan-950/70 px-1.5 py-0.5 text-[8px] font-black tracking-wider text-cyan-400">LINK</span>
                </a>
                <a href="training_console_D1.php" target="_blank" rel="noopener noreferrer"
                   class="mk-sidebar-link group flex min-w-0 items-center gap-3 rounded-xl px-3 py-2.5 text-[13px] font-semibold transition-all border border-emerald-900/50 bg-emerald-950/20 text-emerald-300 hover:bg-emerald-950/40 hover:text-emerald-200">
                    <span class="mk-sidebar-icon flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-emerald-950/80 text-base">🎓</span>
                    <span class="min-w-0 flex-1 leading-4">Pusat Latihan</span>
                    <span class="shrink-0 rounded-md border border-emerald-800/70 bg-emerald-950/70 px-1.5 py-0.5 text-[8px] font-black tracking-wider text-emerald-400">SANDBOX</span>
                </a>
            </div>
        </section>

        <section class="mk-sidebar-group mk-group-danger">
            <button type="button" onclick="toggleZonaPenting()"
                    class="w-full flex items-center justify-between gap-3 px-3 py-2.5 rounded-xl text-[13px] font-bold transition border <?= $is_zona_penting_page ? 'bg-red-950/40 text-red-300 border-red-900/60' : 'text-slate-300 bg-slate-800/60 border-slate-700/60 hover:bg-slate-800 hover:text-white' ?>"
                    aria-controls="zonaPentingMenu" aria-expanded="<?= $is_zona_penting_page ? 'true' : 'false' ?>" id="zonaPentingButton">
                <span class="flex min-w-0 items-center gap-2"><span class="shrink-0">⚠️</span><span class="text-left">Zona Penting</span></span>
                <span id="zonaPentingArrow" class="shrink-0 transform transition-transform duration-200 <?= $is_zona_penting_page ? 'rotate-180' : '' ?>">▼</span>
            </button>
            <div id="zonaPentingMenu" class="space-y-1 mt-2 pl-2 border-l-2 border-red-900/60 ml-4 <?= $is_zona_penting_page ? '' : 'hidden' ?>">
                <?php mkSidebarLink('reset_pertandingan.php', '🗑️', 'Reset Pertandingan'); ?>
                <?php mkSidebarLink('download_seluruh_data.php', '📥', 'Backup Data'); ?>
                <?php mkSidebarLink('upload_seluruh_data.php', '📤', 'Restore Data'); ?>
            </div>
        </section>

        <section class="mk-sidebar-group mk-group-account pb-2">
            <?php mkSidebarLink('ganti_password_admin.php', '🔑', 'Pengaturan Akun'); ?>
        </section>
    </nav>

    <!-- Footer selalu terlihat -->
    <div class="p-3 sm:p-4 border-t border-slate-800 shrink-0 bg-[#0f172a]">
        <a href="logout_admin.php" class="flex w-full items-center justify-center gap-2 bg-red-950/60 border border-red-900 hover:bg-red-900 text-red-300 text-xs font-bold py-2.5 rounded-xl transition shadow-lg">
            <span>↪</span><span>Log Out</span>
        </a>
    </div>
</aside>

<script>
(function () {
    function getSidebarParts() {
        return {
            container: document.getElementById('sidebar-container'),
            backdrop: document.getElementById('sidebar-backdrop')
        };
    }

    window.toggleZonaPenting = function () {
        const menu = document.getElementById('zonaPentingMenu');
        const arrow = document.getElementById('zonaPentingArrow');
        const button = document.getElementById('zonaPentingButton');
        if (!menu) return;
        menu.classList.toggle('hidden');
        const isOpen = !menu.classList.contains('hidden');
        if (arrow) arrow.classList.toggle('rotate-180', isOpen);
        if (button) button.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
    };

    function closeSidebar() {
        const { container, backdrop } = getSidebarParts();
        if (window.innerWidth >= 768) return;
        if (container) container.classList.add('-translate-x-full');
        if (backdrop) backdrop.classList.add('hidden');
        document.documentElement.classList.remove('overflow-hidden');
        document.body.classList.remove('overflow-hidden');
    }

    function openSidebar() {
        const { container, backdrop } = getSidebarParts();
        if (container) container.classList.remove('-translate-x-full');
        if (backdrop) backdrop.classList.remove('hidden');
        if (window.innerWidth < 768) {
            document.documentElement.classList.add('overflow-hidden');
            document.body.classList.add('overflow-hidden');
        }
    }

    // Bisa dipakai halaman yang belum punya fungsi toggle sendiri.
    window.openMassKenshiSidebar = openSidebar;
    window.closeMassKenshiSidebar = closeSidebar;

    document.addEventListener('DOMContentLoaded', function () {
        const { container, backdrop } = getSidebarParts();
        const closeBtn = document.getElementById('sidebar-close-btn');

        if (closeBtn) closeBtn.addEventListener('click', closeSidebar);
        if (backdrop) backdrop.addEventListener('click', closeSidebar);

        // Jika tombol hamburger halaman memakai id standar ini, otomatis tersambung.
        const mobileBtn = document.getElementById('mobile-menu-btn');
        if (mobileBtn && !mobileBtn.dataset.mkSidebarBound) {
            mobileBtn.dataset.mkSidebarBound = '1';
            mobileBtn.addEventListener('click', function () {
                if (!container) return;
                const isClosed = container.classList.contains('-translate-x-full');
                if (isClosed) openSidebar(); else closeSidebar();
            });
        }

        // Pada HP, klik menu menutup drawer setelah navigasi dimulai.
        document.querySelectorAll('#mk-sidebar a[href]').forEach(function (link) {
            link.addEventListener('click', function () {
                if (window.innerWidth < 768 && link.getAttribute('target') !== '_blank') closeSidebar();
            });
        });

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') closeSidebar();
        });

        // Pastikan state mobile/desktop bersih saat resize/rotate.
        window.addEventListener('resize', function () {
            if (window.innerWidth >= 768) {
                if (container) container.classList.remove('-translate-x-full');
                if (backdrop) backdrop.classList.add('hidden');
                document.documentElement.classList.remove('overflow-hidden');
                document.body.classList.remove('overflow-hidden');
            }
        });

        // Scroll menu aktif ke area terlihat, berguna pada layar pendek.
        const active = document.querySelector('#mk-sidebar [aria-current="page"]');
        if (active && active.scrollIntoView) {
            setTimeout(function () {
                active.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
            }, 80);
        }
    });
})();
</script>
