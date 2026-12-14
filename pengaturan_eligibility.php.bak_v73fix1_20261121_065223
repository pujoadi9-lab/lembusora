<?php
/**
 * MASSKENSHI V58
 * pengaturan_eligibility.php
 *
 * V73 FIX1 AUTO EVENT DATE + ADMIN QUEUE:
 * - tanggal kejuaraan efektif mengikuti Event Aktif/Persiapan yang tidak ambigu
 * - halaman cepat untuk peserta yang perlu tindakan eligibility
 *
 * V73 FULL ENFORCEMENT:
 * - Pengaturan global Eligibility Rule Engine
 * - Rule eligibility per kelas
 * - Terhubung ke By Name dan Finalisasi Pendaftaran
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/eligibility_engine.php';

if (
    empty($_SESSION['admin_logged_in'])
    ||
    $_SESSION['admin_logged_in'] !== true
) {
    header('Location: login_admin.php');
    exit;
}

if (empty($_SESSION['eligibility_csrf'])) {
    $_SESSION['eligibility_csrf'] = bin2hex(random_bytes(32));
}

$config = mkEligibilityConfig($pdo);
$eligDateInfo = function_exists('mkEligibilityTanggalAcuanInfo')
    ? mkEligibilityTanggalAcuanInfo($pdo, null)
    : ['tanggal'=>mkEligibilityTanggalAcuan($pdo,null),'source'=>'LEGACY','event'=>null,'message'=>''];
$eligEffectiveDate = $eligDateInfo['tanggal'] ?? null;
$eligEvent = is_array($eligDateInfo['event'] ?? null) ? $eligDateInfo['event'] : null;

try {
    $stmt = $pdo->query("
        SELECT
            mk.id,
            mk.nama_kategori,
            mk.jenis_lomba,
            mk.kelompok_tanding,
            mk.status_aktif,
            ker.enabled AS rule_enabled,
            ker.mode_klasifikasi,
            ker.usia_min,
            ker.usia_max,
            ker.kelas_sekolah_min,
            ker.kelas_sekolah_max,
            ker.jenjang_pendidikan_rule,
            ker.require_edu_verified,
            ker.allow_age_up,
            ker.allow_age_down,
            ker.require_main_age_member,
            ker.gender_rule,
            ker.tingkatan_min,
            ker.tingkatan_max,
            ker.status_rule,
            ker.catatan
        FROM master_kelas mk
        LEFT JOIN kelas_eligibility_rule ker
          ON ker.kelas_id = mk.id
        ORDER BY
            mk.jenis_lomba ASC,
            mk.kelompok_tanding ASC,
            mk.nama_kategori ASC
    ");

    $kelas = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $e) {
    $kelas = [];
}

function e($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pengaturan Eligibility - MASS KENSHI</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        pagebg: '#0f172a',
                        cardbg: '#1e293b',
                        inputbg: '#0b1220',
                        bordergray: '#334155'
                    }
                }
            }
        }
    </script>
</head>

<body class="bg-pagebg text-slate-200 min-h-screen">

<div class="min-h-screen flex">

    <div id="sidebar-container" class="hidden md:block">
        <?php include __DIR__ . '/sidebar.php'; ?>
    </div>

    <main class="flex-1 p-4 sm:p-6 md:p-8 overflow-x-hidden">

        <div class="max-w-7xl mx-auto space-y-6">

            <div class="border-b border-slate-800 pb-5">
                <div class="text-[10px] font-black uppercase tracking-[.18em] text-cyan-400">
                    MASSKENSHi V73 FIX1
                </div>

                <h1 class="text-2xl md:text-3xl font-black text-white mt-1">
                    Pengaturan Eligibility Peserta
                </h1>

                <p class="text-sm text-slate-400 mt-2 max-w-4xl">
                    Atur eligibility usia, pendidikan/sekolah, gender, dan tingkatan.
                    Rule aktif diterapkan pada Pendaftaran By Name dan diperiksa ulang saat Finalisasi.
                </p>
            </div>

            <?php if (isset($_SESSION['notif_pesan'])): ?>
                <div class="p-4 rounded-xl border
                    <?= ($_SESSION['notif_tipe'] ?? '') === 'sukses'
                        ? 'bg-emerald-950/30 border-emerald-800 text-emerald-300'
                        : 'bg-red-950/30 border-red-800 text-red-300'
                    ?>">
                    <?= e($_SESSION['notif_pesan']); ?>
                </div>
                <?php unset($_SESSION['notif_pesan'], $_SESSION['notif_tipe']); ?>
            <?php endif; ?>

            <div class="bg-amber-950/20 border border-amber-800/60 rounded-2xl p-4">
                <div class="text-xs font-black text-amber-300 uppercase tracking-wider">
                    Enforcement V73
                </div>
                <p class="text-xs text-slate-400 mt-1">
                    TIDAK MEMENUHI diblokir pada By Name. PERLU VERIFIKASI masih dapat disimpan, tetapi menahan Finalisasi sampai data dilengkapi/diverifikasi.
                    Drawing, Penimbangan, dan Jadwal tetap tidak diubah oleh modul ini.
                </p>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
                <div class="lg:col-span-2 bg-cyan-950/20 border border-cyan-800/60 rounded-2xl p-4">
                    <div class="text-xs font-black text-cyan-300 uppercase tracking-wider">Tanggal Eligibility Efektif</div>
                    <div class="mt-2 flex flex-wrap items-center gap-3">
                        <span class="text-xl font-black text-white"><?= e($eligEffectiveDate ?: 'BELUM TERSEDIA'); ?></span>
                        <span class="px-2 py-1 rounded-lg text-[10px] font-black bg-slate-950 border border-slate-700 text-slate-300"><?= e($eligDateInfo['source'] ?? '-'); ?></span>
                    </div>
                    <div class="text-xs text-slate-400 mt-2">
                        <?= e($eligDateInfo['message'] ?? ''); ?>
                        <?php if ($eligEvent): ?>
                            <span class="text-slate-300">Event: <b class="text-white"><?= e($eligEvent['nama'] ?? '-'); ?></b> (<?= e($eligEvent['status'] ?? '-'); ?>).</span>
                        <?php endif; ?>
                    </div>
                    <div class="text-[10px] text-slate-500 mt-2">Jika satu Event Aktif/Persiapan terdeteksi dengan aman, tanggal event menjadi sumber utama. Kolom tanggal manual di bawah hanya fallback.</div>
                </div>
                <a href="eligibility_pending_admin.php" class="bg-violet-950/30 border border-violet-800/60 rounded-2xl p-4 hover:bg-violet-950/50 transition">
                    <div class="text-xs font-black text-violet-300 uppercase tracking-wider">Tugas Eligibility Admin</div>
                    <div class="text-lg font-black text-white mt-2">Atlet Perlu Lengkapi</div>
                    <div class="text-xs text-slate-400 mt-1">Lihat peserta By Name yang tertahan dan data Kenshi yang belum siap.</div>
                    <div class="mt-3 text-xs font-black text-violet-300">BUKA DAFTAR →</div>
                </a>
            </div>

            <!-- GLOBAL -->
            <section class="bg-cardbg border border-bordergray rounded-2xl p-5 sm:p-6 shadow-xl">

                <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4 border-b border-bordergray pb-4 mb-5">

                    <div>
                        <h2 class="font-black text-white">
                            Pengaturan Global Eligibility
                        </h2>
                        <p class="text-xs text-slate-400 mt-1">
                            Default untuk kelas yang memilih mode INHERIT.
                        </p>
                    </div>

                    <span class="px-3 py-1 rounded-lg text-[10px] font-black uppercase
                        <?= !empty($config['enabled'])
                            ? 'bg-emerald-950 text-emerald-300 border border-emerald-800'
                            : 'bg-slate-900 text-slate-400 border border-slate-700'
                        ?>">
                        <?= !empty($config['enabled']) ? 'ENGINE ON' : 'ENGINE OFF'; ?>
                    </span>

                </div>

                <form action="proses_pengaturan_eligibility.php" method="POST" class="space-y-5">

                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['eligibility_csrf']); ?>">
                    <input type="hidden" name="action" value="save_global">

                    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4">

                        <div class="bg-inputbg border border-bordergray rounded-xl p-4">
                            <label class="text-xs font-black text-slate-400 uppercase">
                                Status Engine
                            </label>

                            <select name="enabled" class="mt-2 w-full bg-slate-950 border border-slate-700 rounded-lg px-3 py-2 text-sm text-white">
                                <option value="0" <?= empty($config['enabled']) ? 'selected' : ''; ?>>OFF</option>
                                <option value="1" <?= !empty($config['enabled']) ? 'selected' : ''; ?>>ON</option>
                            </select>
                        </div>

                        <div class="bg-inputbg border border-bordergray rounded-xl p-4">
                            <label class="text-xs font-black text-slate-400 uppercase">
                                Mode Klasifikasi
                            </label>

                            <select name="mode_klasifikasi" class="mt-2 w-full bg-slate-950 border border-slate-700 rounded-lg px-3 py-2 text-sm text-white">
                                <option value="USIA" <?= $config['mode_klasifikasi']==='USIA'?'selected':''; ?>>Berbasis Usia</option>
                                <option value="EDU" <?= $config['mode_klasifikasi']==='EDU'?'selected':''; ?>>Sekolah / EDU</option>
                                <option value="USIA_EDU" <?= $config['mode_klasifikasi']==='USIA_EDU'?'selected':''; ?>>Usia + Pendidikan</option>
                            </select>
                        </div>

                        <div class="bg-inputbg border border-bordergray rounded-xl p-4">
                            <label class="text-xs font-black text-slate-400 uppercase">
                                Acuan Usia
                            </label>

                            <select name="tanggal_acuan_mode" id="tanggalAcuanMode" class="mt-2 w-full bg-slate-950 border border-slate-700 rounded-lg px-3 py-2 text-sm text-white">
                                <option value="TANGGAL_KEJUARAAN" <?= $config['tanggal_acuan_mode']==='TANGGAL_KEJUARAAN'?'selected':''; ?>>
                                    Tanggal Kejuaraan
                                </option>
                                <option value="TANGGAL_TETAP" <?= $config['tanggal_acuan_mode']==='TANGGAL_TETAP'?'selected':''; ?>>
                                    Tanggal Tetap
                                </option>
                            </select>
                        </div>

                        <div class="bg-inputbg border border-bordergray rounded-xl p-4">
                            <label class="text-xs font-black text-slate-400 uppercase">
                                Tanggal Kejuaraan Manual / Fallback
                            </label>
                            <input
                                type="date"
                                name="tanggal_kejuaraan"
                                id="tanggalKejuaraan"
                                value="<?= e($config['tanggal_kejuaraan'] ?? ''); ?>"
                                class="mt-2 w-full bg-slate-950 border border-slate-700 rounded-lg px-3 py-2 text-sm text-white"
                            >
                            <div class="text-[10px] text-slate-500 mt-1">Dipakai hanya bila Event Aktif/Persiapan tidak dapat ditentukan otomatis dengan aman.</div>
                        </div>

                        <div class="bg-inputbg border border-bordergray rounded-xl p-4">
                            <label class="text-xs font-black text-slate-400 uppercase">
                                Tanggal Acuan Tetap
                            </label>

                            <input
                                type="date"
                                name="tanggal_acuan_tetap"
                                id="tanggalAcuanTetap"
                                value="<?= e($config['tanggal_acuan_tetap'] ?? ''); ?>"
                                class="mt-2 w-full bg-slate-950 border border-slate-700 rounded-lg px-3 py-2 text-sm text-white"
                            >
                        </div>

                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4">

                        <label class="bg-inputbg border border-bordergray rounded-xl p-4 flex items-start gap-3 cursor-pointer">
                            <input
                                type="checkbox"
                                name="allow_age_up_default"
                                value="1"
                                class="mt-1"
                                <?= !empty($config['allow_age_up_default']) ? 'checked' : ''; ?>
                            >
                            <span>
                                <span class="block text-sm font-black text-white">Izinkan Naik Kategori</span>
                                <span class="block text-xs text-slate-400 mt-1">
                                    Atlet lebih muda boleh ikut kelompok usia di atasnya.
                                </span>
                            </span>
                        </label>

                        <label class="bg-inputbg border border-red-900/70 rounded-xl p-4 flex items-start gap-3 cursor-pointer">
                            <input
                                type="checkbox"
                                name="allow_age_down_default"
                                value="1"
                                class="mt-1"
                                <?= !empty($config['allow_age_down_default']) ? 'checked' : ''; ?>
                            >
                            <span>
                                <span class="block text-sm font-black text-red-300">Izinkan Turun Kategori</span>
                                <span class="block text-xs text-slate-400 mt-1">
                                    Default disarankan OFF.
                                </span>
                            </span>
                        </label>

                        <label class="bg-inputbg border border-bordergray rounded-xl p-4 flex items-start gap-3 cursor-pointer">
                            <input
                                type="checkbox"
                                name="require_main_age_member_default"
                                value="1"
                                class="mt-1"
                                <?= !empty($config['require_main_age_member_default']) ? 'checked' : ''; ?>
                            >
                            <span>
                                <span class="block text-sm font-black text-white">Minimal 1 Anggota Usia Utama</span>
                                <span class="block text-xs text-slate-400 mt-1">
                                    Untuk Embu Berpasangan/Beregu.
                                </span>
                            </span>
                        </label>

                        <label class="bg-inputbg border border-cyan-900/70 rounded-xl p-4 flex items-start gap-3 cursor-pointer">
                            <input
                                type="checkbox"
                                name="require_edu_verified_default"
                                value="1"
                                class="mt-1"
                                <?= !empty($config['require_edu_verified_default']) ? 'checked' : ''; ?>
                            >
                            <span>
                                <span class="block text-sm font-black text-cyan-200">Wajib Verifikasi EDU</span>
                                <span class="block text-xs text-slate-400 mt-1">Profil pendidikan harus diverifikasi panitia sebelum Finalisasi.</span>
                            </span>
                        </label>

                    </div>

                    <div class="flex justify-end">
                        <button
                            type="submit"
                            class="bg-cyan-700 hover:bg-cyan-600 text-white text-xs font-black uppercase px-5 py-3 rounded-xl"
                        >
                            Simpan Pengaturan Global
                        </button>
                    </div>

                </form>

            </section>


            <!-- PER KELAS -->
            <section class="bg-cardbg border border-bordergray rounded-2xl p-5 sm:p-6 shadow-xl">

                <div class="border-b border-bordergray pb-4 mb-5">
                    <h2 class="font-black text-white">
                        Rule Eligibility Per Kelas
                    </h2>

                    <p class="text-xs text-slate-400 mt-1">
                        Rule kelas aktif digunakan pada By Name dan pemeriksaan Finalisasi.
                    </p>
                </div>

                <div class="space-y-4">

                    <?php if (empty($kelas)): ?>

                        <div class="text-sm text-slate-500 text-center py-10">
                            Belum ada master kelas.
                        </div>

                    <?php else: ?>

                        <?php foreach ($kelas as $k): ?>

                            <?php
                            $ruleEnabled = (int)($k['rule_enabled'] ?? 0) === 1;
                            $mode = strtoupper(trim((string)($k['mode_klasifikasi'] ?? 'INHERIT')));
                            $gender = strtoupper(trim((string)($k['gender_rule'] ?? 'ANY')));
                            $jenjangRule = strtoupper(trim((string)($k['jenjang_pendidikan_rule'] ?? 'ANY')));
                            $eduVerify = array_key_exists('require_edu_verified',$k) && $k['require_edu_verified'] !== null ? (string)(int)$k['require_edu_verified'] : '';
                            ?>

                            <details class="bg-inputbg border border-bordergray rounded-xl overflow-hidden">

                                <summary class="cursor-pointer px-4 py-4 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">

                                    <div>
                                        <div class="text-sm font-black text-white uppercase">
                                            <?= e($k['nama_kategori']); ?>
                                        </div>

                                        <div class="text-[10px] text-slate-500 mt-1 uppercase">
                                            <?= e($k['jenis_lomba']); ?>
                                            ·
                                            <?= e($k['kelompok_tanding']); ?>
                                        </div>
                                    </div>

                                    <div class="flex flex-wrap gap-2">
                                        <span class="px-2 py-1 rounded text-[9px] font-black
                                            <?= $ruleEnabled
                                                ? 'bg-emerald-950 text-emerald-300 border border-emerald-800'
                                                : 'bg-slate-900 text-slate-500 border border-slate-700'
                                            ?>">
                                            <?= $ruleEnabled ? 'RULE ON' : 'RULE OFF'; ?>
                                        </span>

                                        <span class="px-2 py-1 rounded text-[9px] font-black bg-indigo-950 text-indigo-300 border border-indigo-800">
                                            <?= e($mode ?: 'INHERIT'); ?>
                                        </span>
                                    </div>

                                </summary>

                                <div class="border-t border-bordergray p-4 sm:p-5">

                                    <form action="proses_pengaturan_eligibility.php" method="POST" class="space-y-5">

                                        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['eligibility_csrf']); ?>">
                                        <input type="hidden" name="action" value="save_class">
                                        <input type="hidden" name="kelas_id" value="<?= (int)$k['id']; ?>">

                                        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">

                                            <div>
                                                <label class="block text-[10px] uppercase font-black text-slate-500 mb-1">
                                                    Rule Aktif
                                                </label>
                                                <select name="enabled" class="w-full bg-slate-950 border border-slate-700 rounded-lg px-3 py-2 text-sm text-white">
                                                    <option value="0" <?= !$ruleEnabled?'selected':''; ?>>OFF</option>
                                                    <option value="1" <?= $ruleEnabled?'selected':''; ?>>ON</option>
                                                </select>
                                            </div>

                                            <div>
                                                <label class="block text-[10px] uppercase font-black text-slate-500 mb-1">
                                                    Mode
                                                </label>
                                                <select name="mode_klasifikasi" class="w-full bg-slate-950 border border-slate-700 rounded-lg px-3 py-2 text-sm text-white">
                                                    <option value="INHERIT" <?= $mode==='INHERIT'?'selected':''; ?>>Ikuti Global</option>
                                                    <option value="USIA" <?= $mode==='USIA'?'selected':''; ?>>Usia</option>
                                                    <option value="EDU" <?= $mode==='EDU'?'selected':''; ?>>Sekolah / EDU</option>
                                                    <option value="USIA_EDU" <?= $mode==='USIA_EDU'?'selected':''; ?>>Usia + EDU</option>
                                                </select>
                                            </div>

                                            <div>
                                                <label class="block text-[10px] uppercase font-black text-slate-500 mb-1">
                                                    Usia Min
                                                </label>
                                                <input
                                                    type="number"
                                                    name="usia_min"
                                                    min="0"
                                                    max="99"
                                                    value="<?= e($k['usia_min'] ?? ''); ?>"
                                                    class="w-full bg-slate-950 border border-slate-700 rounded-lg px-3 py-2 text-sm text-white"
                                                >
                                            </div>

                                            <div>
                                                <label class="block text-[10px] uppercase font-black text-slate-500 mb-1">
                                                    Usia Maks
                                                </label>
                                                <input
                                                    type="number"
                                                    name="usia_max"
                                                    min="0"
                                                    max="99"
                                                    value="<?= e($k['usia_max'] ?? ''); ?>"
                                                    class="w-full bg-slate-950 border border-slate-700 rounded-lg px-3 py-2 text-sm text-white"
                                                >
                                            </div>

                                            <div>
                                                <label class="block text-[10px] uppercase font-black text-slate-500 mb-1">
                                                    Kelas Sekolah Min
                                                </label>
                                                <input
                                                    type="number"
                                                    name="kelas_sekolah_min"
                                                    min="1"
                                                    max="12"
                                                    value="<?= e($k['kelas_sekolah_min'] ?? ''); ?>"
                                                    class="w-full bg-slate-950 border border-slate-700 rounded-lg px-3 py-2 text-sm text-white"
                                                >
                                            </div>

                                            <div>
                                                <label class="block text-[10px] uppercase font-black text-slate-500 mb-1">
                                                    Kelas Sekolah Maks
                                                </label>
                                                <input
                                                    type="number"
                                                    name="kelas_sekolah_max"
                                                    min="1"
                                                    max="12"
                                                    value="<?= e($k['kelas_sekolah_max'] ?? ''); ?>"
                                                    class="w-full bg-slate-950 border border-slate-700 rounded-lg px-3 py-2 text-sm text-white"
                                                >
                                            </div>

                                            <div>
                                                <label class="block text-[10px] uppercase font-black text-slate-500 mb-1">
                                                    Jenjang Pendidikan
                                                </label>
                                                <select name="jenjang_pendidikan_rule" class="w-full bg-slate-950 border border-slate-700 rounded-lg px-3 py-2 text-sm text-white">
                                                    <option value="ANY" <?= $jenjangRule==='ANY'?'selected':''; ?>>Bebas / Tidak Dibatasi</option>
                                                    <option value="SD" <?= $jenjangRule==='SD'?'selected':''; ?>>SD / Sederajat</option>
                                                    <option value="SMP" <?= $jenjangRule==='SMP'?'selected':''; ?>>SMP / Sederajat</option>
                                                    <option value="SMA" <?= $jenjangRule==='SMA'?'selected':''; ?>>SMA/SMK / Sederajat</option>
                                                    <option value="PERGURUAN_TINGGI" <?= $jenjangRule==='PERGURUAN_TINGGI'?'selected':''; ?>>Perguruan Tinggi</option>
                                                    <option value="LAINNYA" <?= $jenjangRule==='LAINNYA'?'selected':''; ?>>Lainnya</option>
                                                </select>
                                            </div>

                                            <div>
                                                <label class="block text-[10px] uppercase font-black text-slate-500 mb-1">
                                                    Verifikasi EDU
                                                </label>
                                                <select name="require_edu_verified" class="w-full bg-slate-950 border border-slate-700 rounded-lg px-3 py-2 text-sm text-white">
                                                    <option value="" <?= $eduVerify===''?'selected':''; ?>>Ikuti Global</option>
                                                    <option value="1" <?= $eduVerify==='1'?'selected':''; ?>>Wajib Terverifikasi</option>
                                                    <option value="0" <?= $eduVerify==='0'?'selected':''; ?>>Tidak Wajib</option>
                                                </select>
                                            </div>

                                            <div>
                                                <label class="block text-[10px] uppercase font-black text-slate-500 mb-1">
                                                    Gender
                                                </label>
                                                <select name="gender_rule" class="w-full bg-slate-950 border border-slate-700 rounded-lg px-3 py-2 text-sm text-white">
                                                    <option value="ANY" <?= $gender==='ANY'?'selected':''; ?>>Bebas</option>
                                                    <option value="PUTRA" <?= $gender==='PUTRA'?'selected':''; ?>>Putra</option>
                                                    <option value="PUTRI" <?= $gender==='PUTRI'?'selected':''; ?>>Putri</option>
                                                    <option value="CAMPURAN" <?= $gender==='CAMPURAN'?'selected':''; ?>>Campuran</option>
                                                </select>
                                            </div>

                                            <div>
                                                <label class="block text-[10px] uppercase font-black text-slate-500 mb-1">
                                                    Status Rule
                                                </label>
                                                <select name="status_rule" class="w-full bg-slate-950 border border-slate-700 rounded-lg px-3 py-2 text-sm text-white">
                                                    <option value="AKTIF" <?= strtoupper((string)($k['status_rule']??'AKTIF'))==='AKTIF'?'selected':''; ?>>Aktif</option>
                                                    <option value="NONAKTIF" <?= strtoupper((string)($k['status_rule']??''))==='NONAKTIF'?'selected':''; ?>>Nonaktif</option>
                                                </select>
                                            </div>

                                        </div>

                                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">

                                            <label class="bg-slate-950 border border-slate-700 rounded-xl p-3 flex items-start gap-3">
                                                <input
                                                    type="checkbox"
                                                    name="allow_age_up"
                                                    value="1"
                                                    class="mt-1"
                                                    <?= (int)($k['allow_age_up'] ?? 0)===1 ? 'checked' : ''; ?>
                                                >
                                                <span>
                                                    <span class="block text-xs font-black text-white">Izinkan Naik Kategori</span>
                                                    <span class="block text-[10px] text-slate-500 mt-1">Override per kelas.</span>
                                                </span>
                                            </label>

                                            <label class="bg-slate-950 border border-red-900 rounded-xl p-3 flex items-start gap-3">
                                                <input
                                                    type="checkbox"
                                                    name="allow_age_down"
                                                    value="1"
                                                    class="mt-1"
                                                    <?= (int)($k['allow_age_down'] ?? 0)===1 ? 'checked' : ''; ?>
                                                >
                                                <span>
                                                    <span class="block text-xs font-black text-red-300">Izinkan Turun Kategori</span>
                                                    <span class="block text-[10px] text-slate-500 mt-1">Default disarankan OFF.</span>
                                                </span>
                                            </label>

                                            <label class="bg-slate-950 border border-slate-700 rounded-xl p-3 flex items-start gap-3">
                                                <input
                                                    type="checkbox"
                                                    name="require_main_age_member"
                                                    value="1"
                                                    class="mt-1"
                                                    <?= (int)($k['require_main_age_member'] ?? 1)===1 ? 'checked' : ''; ?>
                                                >
                                                <span>
                                                    <span class="block text-xs font-black text-white">Minimal 1 Anggota Usia Utama</span>
                                                    <span class="block text-[10px] text-slate-500 mt-1">Untuk Embu pasangan/beregu.</span>
                                                </span>
                                            </label>

                                        </div>

                                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">

                                            <div>
                                                <label class="block text-[10px] uppercase font-black text-slate-500 mb-1">
                                                    Tingkatan Minimum
                                                </label>
                                                <input
                                                    type="text"
                                                    name="tingkatan_min"
                                                    value="<?= e($k['tingkatan_min'] ?? ''); ?>"
                                                    placeholder="Contoh: Kyu 3"
                                                    class="w-full bg-slate-950 border border-slate-700 rounded-lg px-3 py-2 text-sm text-white"
                                                >
                                            </div>

                                            <div>
                                                <label class="block text-[10px] uppercase font-black text-slate-500 mb-1">
                                                    Tingkatan Maksimum
                                                </label>
                                                <input
                                                    type="text"
                                                    name="tingkatan_max"
                                                    value="<?= e($k['tingkatan_max'] ?? ''); ?>"
                                                    placeholder="Contoh: Dan 2"
                                                    class="w-full bg-slate-950 border border-slate-700 rounded-lg px-3 py-2 text-sm text-white"
                                                >
                                            </div>

                                        </div>

                                        <div>
                                            <label class="block text-[10px] uppercase font-black text-slate-500 mb-1">
                                                Catatan
                                            </label>
                                            <textarea
                                                name="catatan"
                                                rows="2"
                                                class="w-full bg-slate-950 border border-slate-700 rounded-lg px-3 py-2 text-sm text-white"
                                            ><?= e($k['catatan'] ?? ''); ?></textarea>
                                        </div>

                                        <div class="flex justify-end">
                                            <button
                                                type="submit"
                                                class="bg-indigo-700 hover:bg-indigo-600 text-white text-xs font-black uppercase px-4 py-2.5 rounded-xl"
                                            >
                                                Simpan Rule Kelas
                                            </button>
                                        </div>

                                    </form>

                                </div>

                            </details>

                        <?php endforeach; ?>

                    <?php endif; ?>

                </div>

            </section>

        </div>

    </main>

</div>

<script>
const modeAcuan = document.getElementById('tanggalAcuanMode');
const tanggalTetap = document.getElementById('tanggalAcuanTetap');

const tanggalKejuaraan = document.getElementById('tanggalKejuaraan');

function syncTanggalAcuan() {
    if (!modeAcuan || !tanggalTetap) return;

    tanggalTetap.disabled = modeAcuan.value !== 'TANGGAL_TETAP';
    tanggalTetap.classList.toggle('opacity-50', tanggalTetap.disabled);

    if (tanggalKejuaraan) {
        tanggalKejuaraan.disabled = modeAcuan.value !== 'TANGGAL_KEJUARAAN';
        tanggalKejuaraan.classList.toggle('opacity-50', tanggalKejuaraan.disabled);
    }
}

modeAcuan?.addEventListener('change', syncTanggalAcuan);

syncTanggalAcuan();
</script>

<!-- MASSKENSHI V73 FIX1 AUTO EVENT DATE + ADMIN QUEUE -->
</body>
</html>