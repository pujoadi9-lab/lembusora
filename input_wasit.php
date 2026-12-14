<?php
// input_wasit.php
// MASSKENSHI V87 MASTER DROPDOWN + AUTO TINGKATAN
// MASSKENSHI V85 AUTH SESSION FIX
// Gunakan pola autentikasi yang sama dengan halaman admin MassKenshi lain.

ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
error_reporting(E_ALL);

require_once __DIR__ . '/auth_check.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/config.php';

if (empty($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: login_admin.php');
    exit;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// ============================================================
// V87 - MASTER WASIT AUTHORITATIVE + AUTO TINGKATAN
// daftar_wasit = master identitas resmi; Input Wasit hanya memilih.
// ============================================================
$schema_error = '';
try {
    $pdo->query("SELECT 1 FROM daftar_wasit LIMIT 1");
    $pdo->query("SELECT 1 FROM wasit_court LIMIT 1");
} catch (Throwable $e) {
    $schema_error = 'Struktur daftar_wasit / wasit_court belum siap.';
}

$master_wasit_aktif = [];
try {
    $stMaster = $pdo->query("SELECT id,nama,foto_profil,kode_barcode,tingkatan FROM daftar_wasit WHERE status_aktif=1 ORDER BY nama ASC,id ASC");
    $master_wasit_aktif = $stMaster ? ($stMaster->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
} catch (Throwable $e) { $master_wasit_aktif = []; }

function v87GetActiveWasit(PDO $pdo, int $wasitId): ?array {
    if ($wasitId <= 0) return null;
    $st = $pdo->prepare("SELECT id,nama,tingkatan FROM daftar_wasit WHERE id=? AND status_aktif=1 LIMIT 1");
    $st->execute([$wasitId]);
    $r=$st->fetch(PDO::FETCH_ASSOC);
    return $r ?: null;
}

// ============================================================
// AMBIL JUMLAH COURT DARI config_jadwal
// ============================================================
$jumlah_court = 2;
try {
    $stCfg = $pdo->query("SELECT jumlah_court FROM config_jadwal WHERE id = 1 LIMIT 1");
    if ($stCfg) {
        $val = (int)$stCfg->fetchColumn();
        if ($val > 0) $jumlah_court = $val;
    }
} catch (\Throwable $e) {}

// ============================================================
// HANDLER: SIMPAN DATA WASIT
// ============================================================
$pesan_sukses = "";
$pesan_error = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'simpan_wasit') {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $pesan_error = "Token keamanan CSRF tidak valid.";
    } else {
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare("
                INSERT INTO wasit_court (court_id, posisi_wasit, wasit_id, nama_wasit, tingkatan)
                VALUES (?, ?, ?, ?, ?)
            ");

            $del = $pdo->prepare("DELETE FROM wasit_court WHERE court_id = ?");

            for ($c = 1; $c <= $jumlah_court; $c++) {
                $del->execute([$c]);

                $wasit_id_arr = $_POST["wasit_id_{$c}"] ?? [];
                if (!is_array($wasit_id_arr)) $wasit_id_arr = [];
                $maxBaris = max(count($wasit_id_arr), 1);

                $posisi = 1;
                $seenCourtWasit = [];
                for ($i = 0; $i < $maxBaris; $i++) {
                    $wasit_id = max(0,(int)($wasit_id_arr[$i] ?? 0));
                    if ($wasit_id <= 0) continue;
                    if (isset($seenCourtWasit[$wasit_id])) throw new RuntimeException('Wasit yang sama tidak boleh dipilih dua kali pada Court '.$c.'.');
                    $master = v87GetActiveWasit($pdo,$wasit_id);
                    if (!$master) throw new RuntimeException('Pilihan Wasit tidak valid atau sudah nonaktif.');
                    $nama = trim((string)$master['nama']);
                    $tingkat = trim((string)($master['tingkatan'] ?? ''));
                    $stmt->execute([$c,$posisi,$wasit_id,$nama,$tingkat]);
                    $seenCourtWasit[$wasit_id]=true;
                    $posisi++;
                }
            }

            $pdo->commit();
            $pesan_sukses = "Roster Wasit berhasil disimpan dari Master Daftar Wasit dan siap dipakai Panel Wasit!";
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $pesan_error = "Gagal menyimpan: " . $e->getMessage();
        }
    }
}

// ============================================================
// AMBIL DATA WASIT YANG SUDAH TERSIMPAN
// ============================================================
$data_wasit = [];
try {
    $stmt = $pdo->query("SELECT * FROM wasit_court ORDER BY court_id ASC, posisi_wasit ASC");
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $data_wasit[(int)$row['court_id']][] = $row;
    }
} catch (\Throwable $e) {}

for ($c = 1; $c <= $jumlah_court; $c++) {
    if (empty($data_wasit[$c])) {
        $data_wasit[$c] = [];
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Input Wasit - Portal Panitia</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: { sans: ['Inter', 'sans-serif'] },
                    colors: { 
                        pagebg: '#070b14', sidebarbg: '#0f172a', cardbg: '#131d2c', 
                        inputbg: '#090e18', bordergray: '#263448', kempo_red: '#dc2626', kempo_green: '#16a34a'
                    }
                }
            }
        }
    </script>
    <style>
        @media print {
            @page {
                size: A4 landscape;
                margin: 8mm;
            }
            body {
                background: white !important;
                color: #111 !important;
                font-size: 9pt;
                font-family: 'Inter', sans-serif;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
            #sidebar-container, header, form, .print-hidden, .no-print, button, a {
                display: none !important;
            }
            main {
                padding: 0 !important;
                margin: 0 !important;
                width: 100% !important;
                max-width: 100% !important;
                background: white !important;
            }
            .print-header {
                display: block !important;
                text-align: center;
                border-bottom: 2px solid #000;
                padding-bottom: 6px;
                margin-bottom: 12px;
            }
            .print-header h1 {
                font-size: 14pt !important;
                font-weight: 800 !important;
                color: #000 !important;
                margin: 0;
                text-transform: uppercase;
            }
            .print-header h2 {
                font-size: 11pt !important;
                font-weight: 700 !important;
                color: #222 !important;
                margin: 2px 0 0 0;
            }
            .print-header p {
                font-size: 9pt !important;
                color: #444 !important;
                margin: 2px 0 0 0;
            }
            .print-grid-court {
                display: grid !important;
                grid-template-columns: repeat(3, 1fr);
                gap: 6mm;
                page-break-after: always;
            }
            .print-grid-court:last-child {
                page-break-after: auto;
            }
            .print-court-box {
                border: 1.5px solid #000 !important;
                border-radius: 0 !important;
                padding: 6px !important;
                background: white !important;
                page-break-inside: avoid;
            }
            .print-court-title {
                background: #1e3a8a !important;
                color: white !important;
                text-align: center;
                font-weight: 800;
                font-size: 11pt;
                padding: 4px;
                margin: -6px -6px 8px -6px;
                text-transform: uppercase;
                border-bottom: 1.5px solid #000;
            }
            .print-court-table {
                width: 100%;
                border-collapse: collapse;
                font-size: 9pt;
            }
            .print-court-table th {
                background: #f3f4f6 !important;
                color: #111 !important;
                border: 1px solid #333;
                padding: 3px 5px;
                font-weight: 700;
                text-align: left;
                text-transform: uppercase;
                font-size: 8pt;
            }
            .print-court-table td {
                border: 1px solid #333;
                padding: 4px 5px;
                color: #111 !important;
                font-weight: 500;
                height: 22px;
            }
            .print-court-table td.posisi {
                text-align: center;
                font-weight: 800;
                width: 25px;
                background: #f9fafb !important;
            }
        }
        
        .print-header { display: none; }
        .print-grid-court { display: none; }
    </style>
</head>
<body class="bg-pagebg font-sans text-gray-300 min-h-screen flex flex-col md:flex-row antialiased">

    <header class="md:hidden bg-cardbg border-b border-bordergray px-4 py-3 flex items-center justify-between sticky top-0 z-40 print-hidden no-print">
        <div class="flex items-center gap-3">
            <button id="mobile-menu-btn" class="text-gray-300 hover:text-white p-2 rounded-xl bg-inputbg border border-bordergray focus:outline-none">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                </svg>
            </button>
            <span class="font-extrabold text-white text-xs tracking-wider uppercase">Input Wasit</span>
        </div>
        <span class="bg-red-950/60 text-red-400 border border-red-900/50 text-[10px] font-bold px-2.5 py-1 rounded-full uppercase tracking-wider">Panitia</span>
    </header>

    <div id="sidebar-container" class="fixed inset-y-0 left-0 z-50 transform -translate-x-full md:translate-x-0 transition-transform duration-300 ease-in-out md:static flex-shrink-0 print-hidden no-print">
        <?php 
        if (file_exists('sidebar.php')) {
            include 'sidebar.php';
        } else {
            echo '<div class="w-64 bg-sidebarbg text-white p-4 text-xs">Sidebar file missing</div>';
        }
        ?>
    </div>
    <div id="sidebar-backdrop" class="fixed inset-0 bg-black/70 z-40 hidden md:hidden backdrop-blur-sm transition-opacity print-hidden no-print"></div>

    <main class="flex-1 p-4 sm:p-6 md:p-10 overflow-y-auto w-full max-w-full">
        <div class="max-w-[1550px] mx-auto space-y-6">

            <div class="print-header">
                <h1>DAFTAR WASIT PERTANDINGAN</h1>
                <h2>KEJUARAAN SHORINJI KEMPO</h2>
                <p><?= date('d F Y') ?></p>
            </div>

            <div class="flex flex-col md:flex-row justify-between items-start md:items-center border-b border-bordergray pb-5 gap-4 print-hidden no-print">
                <div>
                    <h1 class="text-xl sm:text-2xl font-black text-white tracking-wide">⚖️ Input Wasit Per Court</h1>
                    <p class="text-xs text-gray-400 mt-1">Klik <strong>+ Tambah Wasit</strong>, lalu pilih nama dari <strong>Master Daftar Wasit</strong>. Tingkatan terisi otomatis. Jumlah court: <strong><?= $jumlah_court ?></strong>.</p>
                    <p class="text-[10px] text-blue-300 mt-1.5">Data pada halaman ini menjadi <strong>roster resmi per Court</strong>. Nama dan tingkatan berasal dari <strong>Daftar Wasit aktif</strong>.</p>
                </div>
                <div class="flex items-center gap-3 w-full md:w-auto">
                    <a href="daftar_wasit.php" class="flex-1 md:flex-none bg-slate-800 hover:bg-slate-700 border border-slate-700 text-white text-xs font-bold py-3 px-5 rounded-xl transition text-center">👨‍⚖️ Daftar Wasit</a>
                    <button onclick="window.print()" class="flex-1 md:flex-none bg-blue-600 hover:bg-blue-700 active:scale-95 text-white text-xs font-bold py-3 px-5 rounded-xl transition shadow-lg flex items-center justify-center gap-2 cursor-pointer">
                        🖨️ Cetak Daftar Wasit (A4 Landscape)
                    </button>
                </div>
            </div>

            <?php if (!empty($jumlah_sinkron_otomatis)): ?>
                <div class="bg-blue-950/50 border border-blue-600/50 text-blue-300 px-4 py-3 rounded-xl text-xs font-semibold flex items-center gap-3 shadow-md print-hidden no-print">
                    <span>🔄</span> <?= (int)$jumlah_sinkron_otomatis ?> data roster lama otomatis ditautkan ke master Wasit dan sekarang tersedia untuk Panel.
                </div>
            <?php endif; ?>

            <?php if (!empty($pesan_sukses)): ?>
                <div class="bg-green-950/50 border border-green-600/60 text-green-300 px-4 py-3 rounded-xl text-xs sm:text-sm font-semibold flex items-center gap-3 shadow-md print-hidden no-print">
                    <span>✅</span> <?= htmlspecialchars($pesan_sukses); ?>
                </div>
            <?php endif; ?>
            <?php if (!empty($pesan_error)): ?>
                <div class="bg-red-950/50 border border-red-600/60 text-red-300 px-4 py-3 rounded-xl text-xs sm:text-sm font-semibold flex items-center gap-3 shadow-md print-hidden no-print">
                    <span>❌</span> <?= htmlspecialchars($pesan_error); ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="input_wasit.php" class="space-y-5 print-hidden no-print" id="form-wasit">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token']; ?>">
                <input type="hidden" name="action" value="simpan_wasit">

                <?php for ($c = 1; $c <= $jumlah_court; $c++): 
                    $rows = $data_wasit[$c] ?? [];
                    if (empty($rows)) {
                        $rows = [['nama_wasit' => '', 'tingkatan' => '']];
                    }
                ?>
                    <div class="bg-cardbg border border-bordergray rounded-2xl p-5 shadow-xl" data-court="<?= $c ?>">
                        <div class="flex items-center justify-between border-b border-bordergray pb-3 mb-4">
                            <h3 class="text-sm font-black text-white uppercase tracking-wider flex items-center gap-2">
                                <span class="w-2.5 h-2.5 rounded-full bg-emerald-500 shadow-[0_0_8px_#10b981]"></span>
                                COURT / GELANGGANG <?= $c ?>
                            </h3>
                            <span class="text-[10px] text-gray-400 font-semibold">
                                <span class="jumlah-baris"><?= count($rows) ?></span> Wasit
                            </span>
                        </div>

                        <!-- HEADER KOLOM (Desktop) -->
                        <div class="hidden md:grid grid-cols-12 gap-2 mb-2 px-2">
                            <div class="col-span-1 text-[9px] font-black text-slate-400 uppercase tracking-widest text-center">No</div>
                            <div class="col-span-7 text-[9px] font-black text-slate-400 uppercase tracking-widest">Nama Wasit</div>
                            <div class="col-span-3 text-[9px] font-black text-slate-400 uppercase tracking-widest">Tingkatan</div>
                            <div class="col-span-1 text-[9px] font-black text-slate-400 uppercase tracking-widest text-center">Aksi</div>
                        </div>

                        <div class="space-y-2 baris-wasit-container" data-court="<?= $c ?>">
                            <?php foreach ($rows as $idx => $row): 
                                $nama_val = $row['nama_wasit'] ?? '';
                                $tingkat_val = $row['tingkatan'] ?? '';
                            ?>
                            <div class="baris-wasit grid grid-cols-12 gap-2 items-center bg-inputbg border border-bordergray rounded-xl p-2 hover:border-blue-500/50 transition">
                                <div class="col-span-1 text-center font-black text-amber-400 text-xs no-baris"><?= $idx + 1 ?></div>
                                <div class="col-span-11 md:col-span-7">
                                    <select name="wasit_id_<?= $c ?>[]" class="wasit-master-select w-full bg-inputbg text-white text-xs px-2 py-2 focus:outline-none focus:bg-cardbg rounded border border-slate-700">
                                        <option value="">-- Pilih Wasit Aktif --</option>
                                        <?php $selectedWasitId=(int)($row['wasit_id'] ?? 0); foreach($master_wasit_aktif as $mw): ?>
                                        <option value="<?= (int)$mw['id'] ?>" data-tingkatan="<?= htmlspecialchars((string)($mw['tingkatan'] ?? ''),ENT_QUOTES) ?>" <?= $selectedWasitId===(int)$mw['id']?'selected':'' ?>><?= htmlspecialchars((string)$mw['nama']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-span-10 md:col-span-3">
                                    <div class="tingkatan-display min-h-[36px] flex items-center rounded-lg border border-slate-800 bg-slate-950/60 px-3 py-2 text-xs font-bold text-slate-300"><?= htmlspecialchars(trim((string)$tingkat_val)!==''?(string)$tingkat_val:'-') ?></div>
                                </div>
                                <div class="col-span-1 text-center">
                                    <button type="button" onclick="hapusBaris(this)" class="text-red-400 hover:text-red-300 hover:bg-red-950/50 rounded-lg w-7 h-7 flex items-center justify-center mx-auto transition" title="Hapus baris">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"></path>
                                        </svg>
                                    </button>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>

                        <button type="button" onclick="tambahBaris(<?= $c ?>)" class="mt-3 w-full bg-emerald-950/60 border border-emerald-800 hover:bg-emerald-900 hover:border-emerald-600 text-emerald-300 text-xs font-bold py-2.5 px-4 rounded-xl transition flex items-center justify-center gap-2 uppercase tracking-wider cursor-pointer">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"></path>
                            </svg>
                            Tambah Wasit
                        </button>
                    </div>
                <?php endfor; ?>

                <div class="flex justify-end pt-3 sticky bottom-4">
                    <button type="submit" class="bg-emerald-600 hover:bg-emerald-500 active:scale-95 text-white text-xs font-extrabold py-3.5 px-8 rounded-xl transition shadow-2xl shadow-green-900/50 uppercase tracking-wider cursor-pointer border-2 border-emerald-400/30">
                        💾 Simpan Semua Data Wasit
                    </button>
                </div>
            </form>

            <!-- ============================================================ -->
            <!-- AREA PRINT: 3 COURT PER HALAMAN, A4 LANDSCAPE -->
            <!-- Kolom: No | Nama Wasit | Tingkatan | Keterangan (kosong) -->
            <!-- ============================================================ -->
            <?php
            $total_per_halaman = 3;
            $chunks = array_chunk(range(1, $jumlah_court), $total_per_halaman);
            ?>

            <?php foreach ($chunks as $chunk): ?>
                <div class="print-grid-court">
                    <?php foreach ($chunk as $c): 
                        $rows_print = $data_wasit[$c] ?? [];
                        $ada_isi = false;
                        foreach ($rows_print as $r) {
                            if (!empty(trim($r['nama_wasit'] ?? ''))) { $ada_isi = true; break; }
                        }
                    ?>
                        <div class="print-court-box">
                            <div class="print-court-title">
                                COURT <?= $c ?>
                            </div>
                            <table class="print-court-table">
                                <thead>
                                    <tr>
                                        <th style="width: 25px;">No</th>
                                        <th>Nama Wasit</th>
                                        <th style="width: 80px;">Tingkatan</th>
                                        <th style="width: 80px;">Keterangan</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if ($ada_isi): ?>
                                        <?php 
                                        $no = 1;
                                        foreach ($rows_print as $r): 
                                            $nm = trim($r['nama_wasit'] ?? '');
                                            if ($nm === '') continue;
                                        ?>
                                        <tr>
                                            <td class="posisi"><?= $no ?></td>
                                            <td><?= htmlspecialchars($nm) ?></td>
                                            <td><?= htmlspecialchars($r['tingkatan'] ?: '-') ?></td>
                                            <td></td> <!-- Keterangan: kosong untuk tulis tangan -->
                                        </tr>
                                        <?php 
                                        $no++;
                                        endforeach; 
                                        ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="4" style="text-align:center; font-style:italic; color:#666; padding: 12px;">
                                                (Belum ada data wasit)
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endforeach; ?>
                    <?php 
                    $sisa = $total_per_halaman - count($chunk);
                    for ($i = 0; $i < $sisa; $i++): 
                    ?>
                        <div style="visibility: hidden;"></div>
                    <?php endfor; ?>
                </div>
            <?php endforeach; ?>

        </div>
    </main>

    <script>
        const MASTER_WASIT_AKTIF = <?= json_encode(array_map(static function($r){ return ['id'=>(int)$r['id'],'nama'=>(string)$r['nama'],'tingkatan'=>(string)($r['tingkatan'] ?? '')]; }, $master_wasit_aktif), JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) ?>;

        function escAttr(s){ return String(s??'').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;').replace(/'/g,'&#039;'); }
        function masterWasitOptions(){ let h='<option value="">-- Pilih Wasit Aktif --</option>'; MASTER_WASIT_AKTIF.forEach(w=>{ h += `<option value="${Number(w.id)}" data-tingkatan="${escAttr(w.tingkatan)}">${escAttr(w.nama)}</option>`; }); return h; }
        function syncTingkatanSelect(sel){ const row=sel?.closest('.baris-wasit'); const d=row?.querySelector('.tingkatan-display'); if(!d)return; const o=sel.options[sel.selectedIndex]; d.textContent=(o?.dataset?.tingkatan||'').trim()||'-'; }
        function bindTingkatanAuto(scope=document){ scope.querySelectorAll('select[name^="wasit_id_"]').forEach(sel=>{ if(sel.dataset.bound==='1')return; sel.dataset.bound='1'; sel.addEventListener('change',()=>syncTingkatanSelect(sel)); syncTingkatanSelect(sel); }); }

        const menuBtn = document.getElementById('mobile-menu-btn');
        const sidebarContainer = document.getElementById('sidebar-container');
        const backdrop = document.getElementById('sidebar-backdrop');

        function toggleSidebar() {
            sidebarContainer.classList.toggle('-translate-x-full');
            backdrop.classList.toggle('hidden');
        }

        if(menuBtn) menuBtn.addEventListener('click', toggleSidebar);
        if(backdrop) backdrop.addEventListener('click', toggleSidebar);
        bindTingkatanAuto(document);

        function tambahBaris(courtId) {
            const container = document.querySelector(`.baris-wasit-container[data-court="${courtId}"]`);
            if (!container) return;

            const template = `
                <div class="baris-wasit grid grid-cols-12 gap-2 items-center bg-inputbg border border-bordergray rounded-xl p-2 hover:border-blue-500/50 transition">
                    <div class="col-span-1 text-center font-black text-amber-400 text-xs no-baris">0</div>
                    <div class="col-span-11 md:col-span-7">
                        <select name="wasit_id_${courtId}[]" class="wasit-master-select w-full bg-inputbg text-white text-xs px-2 py-2 focus:outline-none focus:bg-cardbg rounded border border-slate-700">${masterWasitOptions()}</select>
                    </div>
                    <div class="col-span-10 md:col-span-3">
                        <div class="tingkatan-display min-h-[36px] flex items-center rounded-lg border border-slate-800 bg-slate-950/60 px-3 py-2 text-xs font-bold text-slate-300">-</div>
                    </div>
                    <div class="col-span-1 text-center">
                        <button type="button" onclick="hapusBaris(this)" class="text-red-400 hover:text-red-300 hover:bg-red-950/50 rounded-lg w-7 h-7 flex items-center justify-center mx-auto transition" title="Hapus baris">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"></path>
                            </svg>
                        </button>
                    </div>
                </div>
            `;
            container.insertAdjacentHTML('beforeend', template);
            bindTingkatanAuto(container);
            updateNomorBaris(courtId);
            const allRows = container.querySelectorAll('.baris-wasit');
            const lastRow = allRows[allRows.length - 1];
            if (lastRow) {
                const firstInput = lastRow.querySelector('input');
                if (firstInput) firstInput.focus();
            }
        }

        function hapusBaris(btn) {
            const baris = btn.closest('.baris-wasit');
            if (!baris) return;

            const container = baris.closest('.baris-wasit-container');
            if (!container) return;

            const jumlahBaris = container.querySelectorAll('.baris-wasit').length;
            if (jumlahBaris <= 1) {
                container.querySelectorAll('input,select').forEach(i => i.value = '');
                return;
            }

            baris.remove();
            const courtId = container.dataset.court;
            updateNomorBaris(courtId);
        }

        function updateNomorBaris(courtId) {
            const container = document.querySelector(`.baris-wasit-container[data-court="${courtId}"]`);
            if (!container) return;

            const rows = container.querySelectorAll('.baris-wasit');
            rows.forEach((row, idx) => {
                const noEl = row.querySelector('.no-baris');
                if (noEl) noEl.textContent = idx + 1;
            });

            const courtBox = container.closest('[data-court]');
            if (courtBox) {
                const counter = courtBox.querySelector('.jumlah-baris');
                if (counter) counter.textContent = rows.length;
            }
        }
    </script>
</body>
</html>