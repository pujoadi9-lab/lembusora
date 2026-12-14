<?php
/**
 * wasit_auth.php - Portal Wasit/Juri + Panel Wasit & Cadangan V1
 * Posisi Juri tidak lagi dipilih sendiri; ditentukan oleh Panel Court.
 * V2: Court/Matras otomatis mengikuti roster Input Wasit.
 * V3: pengaturan global tampil/sembunyi asal Court (hanya presentasi).
 * V4: password login dapat diatur Admin dari Panel Wasit V17.7.
 */
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/wasit_panel_lib.php';

// V17.7: konfigurasi password login Wasit, terpisah dari password Koordinator/Abritase.
function mkWasitLoginPasswordSettings(PDO $pdo, array $keys): array {
    $marks = implode(',', array_fill(0, count($keys), '?'));
    $st = $pdo->prepare("SELECT setting_key,setting_value FROM pengaturan_sistem WHERE setting_key IN ($marks) ORDER BY id DESC");
    if (!$st || !$st->execute($keys)) throw new RuntimeException('Konfigurasi password tidak dapat dibaca.');
    $out = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $key = (string)$row['setting_key'];
        if (!array_key_exists($key, $out)) $out[$key] = (string)$row['setting_value'];
    }
    return $out;
}
function mkWasitLoginPasswordMode(array $settings): string {
    $mode = $settings['wasit_login_password_mode'] ?? 'default';
    if (!in_array($mode, ['default','global','individual'], true)) throw new RuntimeException('Mode password tidak valid.');
    return $mode;
}
function mkWasitLoginHashValid(string $hash): bool {
    return (password_get_info($hash)['algoName'] ?? 'unknown') === 'bcrypt';
}
function mkWasitLoginPasswordMatches(PDO $pdo, int $courtId, string $password): bool {
    $courtKey = 'wasit_login_password_court_'.$courtId.'_hash';
    $settings = mkWasitLoginPasswordSettings($pdo, ['wasit_login_password_mode','wasit_login_password_global_hash',$courtKey]);
    $mode = mkWasitLoginPasswordMode($settings);
    if ($mode === 'default') {
        $pw = strtolower(trim(preg_replace('/\s+/', '', $password)));
        return in_array($pw, ['tatami'.$courtId, 'court'.$courtId, 'tatami-'.$courtId], true);
    }
    $hash = $settings[$mode === 'global' ? 'wasit_login_password_global_hash' : $courtKey] ?? '';
    if (!mkWasitLoginHashValid($hash)) throw new RuntimeException('Password belum dikonfigurasi.');
    if (strlen($password)>72 || strpos($password, "\0") !== false) return false;
    return password_verify($password,$hash);
}


// V3: key yang sama dengan Panel Wasit V17.6. Default tetap tampil.
// Tidak mengubah autentikasi, roster, password, ataupun hak menilai.
$showWasitOrigin = true;
try {
    $stOriginDisplay = $pdo->prepare("SELECT setting_value FROM pengaturan_sistem WHERE setting_key=? ORDER BY id DESC LIMIT 1");
    $stOriginDisplay->execute(['wasit_auth_show_origin_court']);
    $showWasitOrigin = trim((string)$stOriginDisplay->fetchColumn()) !== '0';
} catch (Throwable $e) {
    // Instalasi lama: pertahankan tampilan bawaan bila setting belum tersedia.
}
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');


if (isset($_GET['exit'])) {
    unset($_SESSION['wasit_auth']);
    session_regenerate_id(true);
    header('Location: wasit_auth.php');
    exit;
}

try {
    $stmt_cfg = $pdo->query("SELECT jumlah_court FROM config_jadwal WHERE id=1 LIMIT 1");
    $jumlah_court = max(1, (int)($stmt_cfg->fetchColumn() ?: 2));
} catch (Throwable $e) {
    $jumlah_court = 2;
}

$error = '';
$panel_ready = mwPanelTablesReady($pdo);
$daftar_wasit_aktif = [];
try {
    $st = $pdo->query("SELECT id,nama,foto_profil,kode_barcode FROM daftar_wasit WHERE status_aktif=1 ORDER BY nama ASC,id ASC");
    $daftar_wasit_aktif = $st ? ($st->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
} catch (Throwable $e) {}
$master_wasit_ready = !empty($daftar_wasit_aktif);

// V2 - Court/Matras authoritative dari Input Wasit (wasit_court).
$wasit_roster_courts = [];
try {
    $stRosterMap = $pdo->query("
        SELECT wasit_id, court_id
        FROM wasit_court
        WHERE wasit_id IS NOT NULL AND wasit_id > 0
        ORDER BY wasit_id ASC, court_id ASC
    ");
    foreach (($stRosterMap ? $stRosterMap->fetchAll(PDO::FETCH_ASSOC) : []) as $rr) {
        $wid = (int)($rr['wasit_id'] ?? 0);
        $cid = (int)($rr['court_id'] ?? 0);
        if ($wid <= 0 || $cid <= 0) continue;
        if (!isset($wasit_roster_courts[$wid])) $wasit_roster_courts[$wid] = [];
        if (!in_array($cid, $wasit_roster_courts[$wid], true)) {
            $wasit_roster_courts[$wid][] = $cid;
        }
    }
} catch (Throwable $e) {}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    unset($_SESSION['wasit_auth']);

    $password = trim((string)($_POST['password'] ?? ''));
    $wasit_id = max(0, (int)($_POST['wasit_id'] ?? 0));

    // Court dari browser tidak dipercaya; selalu ditentukan ulang dari roster Input Wasit.
    $court_id_number = 0;
    $court = '';

    $nama_wasit = '';
    $kode_barcode_wasit = '';
    $foto_profil_wasit = '';

    if (!$panel_ready) {
        $error = 'Panel Wasit belum diinstal. Admin harus menjalankan INSTALL_PANEL_WASIT.sql terlebih dahulu.';
    } elseif (!$master_wasit_ready) {
        $error = 'Master Daftar Wasit aktif belum tersedia. Panel Wasit membutuhkan identitas dari Daftar Wasit.';
    } elseif ($wasit_id <= 0) {
        $error = 'Silakan pilih Wasit/Juri dari Daftar Wasit aktif.';
    } else {
        try {
            $st = $pdo->prepare("SELECT id,nama,foto_profil,kode_barcode FROM daftar_wasit WHERE id=? AND status_aktif=1 LIMIT 1");
            $st->execute([$wasit_id]);
            $row = $st->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                $nama_wasit = trim((string)$row['nama']);
                $kode_barcode_wasit = trim((string)($row['kode_barcode'] ?? ''));
                $foto_profil_wasit = trim((string)($row['foto_profil'] ?? ''));
            }
        } catch (Throwable $e) {}

        if ($nama_wasit === '') {
            $error = 'Identitas Wasit/Juri tidak ditemukan atau sudah tidak aktif.';
        } else {
            // V2: Court/Matras ditentukan authoritative dari wasit_court.
            try {
                $stRosterCourt = $pdo->prepare("
                    SELECT DISTINCT court_id
                    FROM wasit_court
                    WHERE wasit_id=?
                    ORDER BY court_id ASC
                ");
                $stRosterCourt->execute([$wasit_id]);
                $courtRows = array_values(array_unique(array_map('intval', $stRosterCourt->fetchAll(PDO::FETCH_COLUMN))));

                if (count($courtRows) === 0) {
                    $error = $nama_wasit.' belum terdaftar pada Input Wasit Court mana pun.';
                } elseif (count($courtRows) > 1) {
                    $error = $nama_wasit.' terdaftar pada lebih dari satu Court ('.implode(', ', $courtRows).'). Perbaiki roster Input Wasit agar satu Wasit hanya berada pada satu Court.';
                } else {
                    $court_id_number = (int)$courtRows[0];
                    $court = 'COURT-'.$court_id_number;
                    if ($court_id_number < 1 || $court_id_number > $jumlah_court) {
                        $error = 'Court dari roster tidak aktif pada konfigurasi jadwal.';
                    }
                }
            } catch (Throwable $e) {
                $error = 'Roster Input Wasit belum tersinkron. Admin perlu membuka Input Wasit dan menyimpan data sekali.';
            }

            if ($error === '' && $password === '') {
                $error = 'Password Court wajib diisi.';
            }

            if ($error === '') {
                $passwordOk = false;
                try {
                    $passwordOk = mkWasitLoginPasswordMatches($pdo, $court_id_number, $password);
                } catch (Throwable $e) {
                    $error = 'Konfigurasi password login belum siap. Hubungi Admin.';
                }
                if ($error !== '') {
                    // Gagal membaca konfigurasi: jangan fallback ke password bawaan.
                } elseif (!$passwordOk) {
                    $error = 'Password Court salah. Hubungi Admin bila diperlukan.';
                } else {
                    $assignment = mwPanelGetAssignmentForWasit($pdo, $court_id_number, $wasit_id, true);
                    if (empty($assignment['ready'])) {
                        $error = 'Panel Wasit belum siap. Jalankan INSTALL_PANEL_WASIT.sql.';
                    } else {
                        session_regenerate_id(true);
                        try { $session_token = bin2hex(random_bytes(16)); }
                        catch (Throwable $e) { $session_token = sha1(uniqid((string)mt_rand(), true)); }
                        $login_at = date('Y-m-d H:i:s');
                        $pos = !empty($assignment['active']) ? (int)$assignment['posisi_juri'] : 0;
                        $role = $pos > 0 ? 'juri' : 'cadangan';
                        $posText = $pos > 0 ? ('JURI '.$pos) : 'CADANGAN';
                        $matras = chr(64 + min(26, $court_id_number));

                        $_SESSION['wasit_auth'] = [
                            'is_logged_in'=>true,
                            'court_id'=>$court_id_number,
                            'court_kode'=>'COURT-'.$court_id_number,
                            'matras_label'=>$matras,
                            'posisi_juri'=>$pos,
                            'posisi_wasit'=>$posText,
                            'panel_role'=>$role,
                            'assignment_version'=>(int)($assignment['assignment_version'] ?? 0),
                            'nama_wasit'=>$nama_wasit,
                            'wasit_id'=>$wasit_id,
                            'kode_barcode'=>$kode_barcode_wasit,
                            'foto_profil'=>$foto_profil_wasit,
                            'session_token'=>$session_token,
                            'csrf_token'=>bin2hex(random_bytes(32)),
                            'login_at'=>$login_at,
                            'nama'=>$nama_wasit.' ('.$posText.' Court '.$court_id_number.' - Matras '.$matras.')',
                        ];

                        // Catat login. Cadangan ditulis posisi_juri=0; perubahan slot berikutnya bersumber dari Panel Assignment.
                        try {
                            $stLog = $pdo->prepare("INSERT INTO wasit_sessions_log (court_kode,posisi_wasit,nama_wasit,posisi_juri,session_token,login_at) VALUES (?,?,?,?,?,?)");
                            $stLog->execute(['COURT-'.$court_id_number,$posText,$nama_wasit,$pos,$session_token,$login_at]);
                        } catch (Throwable $e) {
                            try {
                                $stLog = $pdo->prepare("INSERT INTO wasit_sessions_log (court_kode,posisi_wasit,nama_wasit) VALUES (?,?,?)");
                                $stLog->execute(['COURT-'.$court_id_number,$posText,$nama_wasit]);
                            } catch (Throwable $e2) {}
                        }

                        header('Location: dashboard_wasit.php');
                        exit;
                    }
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
<title>Autentikasi Wasit - Portal Wasit</title>
<script src="https://cdn.tailwindcss.com"></script>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;800;900&display=swap" rel="stylesheet">
<style>body{font-family:Inter,sans-serif;background:#0f172a;-webkit-tap-highlight-color:transparent}@media(max-width:768px){input,select{font-size:16px!important}}</style>
</head>
<body class="min-h-screen flex items-center justify-center p-3 sm:p-4 text-slate-100">
<div class="bg-[#1e293b] border border-slate-700 p-5 sm:p-8 rounded-2xl w-full max-w-md shadow-2xl my-auto">
    <div class="text-center mb-6">
        <div class="text-[10px] font-black tracking-[.18em] text-blue-400 uppercase">Panel Wasit & Cadangan</div>
        <h1 class="text-xl sm:text-2xl font-black text-white tracking-widest uppercase mt-1">Portal Wasit</h1>
        <p class="text-xs text-slate-400 mt-1">Posisi Juri ditentukan Koordinator Wasit</p>
    </div>

    <?php if ($error !== ''): ?>
        <div class="bg-red-500/20 text-red-300 p-3 rounded-xl text-xs font-bold text-center mb-5 border border-red-500/50 leading-relaxed"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>
    <?php if (!$panel_ready): ?>
        <div class="bg-amber-500/10 text-amber-300 p-3 rounded-xl text-xs font-bold mb-5 border border-amber-500/30">⚠️ Panel Wasit belum diinstal. Jalankan <b>INSTALL_PANEL_WASIT.sql</b>.</div>
    <?php endif; ?>

    <form method="POST" class="space-y-4 sm:space-y-5" autocomplete="off">
        <div>
            <label class="block text-[11px] font-bold text-slate-400 uppercase tracking-widest mb-1.5">Pilih Wasit/Juri</label>
            <select name="wasit_id" id="wasit_id" required onchange="updateWasitPreview(this)" class="w-full bg-[#0f172a] text-white border border-slate-600 rounded-xl p-3.5 outline-none focus:border-blue-500">
                <option value="">-- Pilih dari Daftar Wasit Aktif --</option>
                <?php foreach($daftar_wasit_aktif as $dw): $id=(int)$dw['id']; ?>
                    <?php
                        $courtListDw = $wasit_roster_courts[$id] ?? [];
                        $courtDw = count($courtListDw) === 1 ? (int)$courtListDw[0] : 0;
                        $courtTextDw = $courtDw > 0 ? ('COURT '.$courtDw.' · Matras '.chr(64+min(26,$courtDw))) : '';
                    ?>
                    <option value="<?= $id ?>"
                            data-nama="<?= htmlspecialchars((string)$dw['nama'],ENT_QUOTES) ?>"
                            data-foto="<?= htmlspecialchars((string)($dw['foto_profil']??''),ENT_QUOTES) ?>"
                            data-barcode="<?= htmlspecialchars((string)($dw['kode_barcode']??''),ENT_QUOTES) ?>"
                            data-court="<?= $courtDw ?>"
                            data-court-text="<?= htmlspecialchars($courtTextDw, ENT_QUOTES) ?>"
                            data-court-count="<?= count($courtListDw) ?>"
                            <?= ((int)($_POST['wasit_id']??0)===$id)?'selected':'' ?>><?= htmlspecialchars((string)$dw['nama']) ?></option>
                <?php endforeach; ?>
            </select>
            <div id="wasit-master-preview" class="mt-2 rounded-xl border border-slate-700 bg-slate-900/70 px-3 py-2.5 flex items-center gap-3 hidden">
                <img id="wasit-master-foto" class="w-10 h-12 rounded-lg object-cover bg-slate-800 border border-slate-700 hidden" alt="Foto Wasit">
                <div class="min-w-0"><div id="wasit-master-nama" class="text-xs font-black text-white uppercase truncate"></div><div id="wasit-master-barcode" class="text-[9px] font-mono text-amber-300 mt-0.5 truncate"></div></div>
            </div>
        </div>

        <?php if ($showWasitOrigin): ?>
        <div>
            <label class="block text-[11px] font-bold text-slate-400 uppercase tracking-widest mb-1.5">Court / Matras</label>
            <div id="court-auto-box" class="w-full bg-[#0f172a] border border-slate-600 rounded-xl p-3.5 min-h-[52px] flex items-center justify-between gap-3">
                <div>
                    <div id="court-auto-main" class="text-sm font-black text-white">Pilih Wasit terlebih dahulu</div>
                    <div id="court-auto-sub" class="text-[10px] text-slate-500 mt-0.5">Court otomatis mengikuti Input Wasit.</div>
                </div>
                <span class="shrink-0 rounded-lg border border-blue-800/60 bg-blue-950/40 px-2.5 py-1 text-[9px] font-black text-blue-300 uppercase">OTOMATIS</span>
            </div>
        </div>

        <div class="rounded-xl border border-blue-900/60 bg-blue-950/25 px-3.5 py-3 text-[11px] leading-relaxed text-blue-200">
            <b>Tidak perlu memilih Court/Matras maupun JURI 1–5.</b> Court otomatis mengikuti <b>Input Wasit</b>, sedangkan posisi Juri mengikuti <b>Panel Wasit</b>. Jika belum mendapat slot Juri, perangkat masuk sebagai <b>CADANGAN</b>.
        </div>

        <?php endif; ?>

        <div>
            <label class="block text-[11px] font-bold text-slate-400 uppercase tracking-widest mb-1.5">Password Court</label>
            <input type="password" name="password" id="court_password" required class="w-full bg-[#0f172a] text-white font-black text-center tracking-[.25em] border border-slate-600 rounded-xl p-3.5 outline-none focus:border-blue-500" placeholder="Password Court">
        </div>
        <button type="submit" class="w-full bg-blue-600 hover:bg-blue-500 text-white font-black py-4 rounded-xl shadow-lg uppercase tracking-wider text-xs active:scale-95">MASUK KE COURT</button>
    </form>
</div>
<script>
function updateWasitPreview(sel){
    const p=document.getElementById('wasit-master-preview'),
          n=document.getElementById('wasit-master-nama'),
          b=document.getElementById('wasit-master-barcode'),
          f=document.getElementById('wasit-master-foto'),
          cm=document.getElementById('court-auto-main'),
          cs=document.getElementById('court-auto-sub'),
          pw=document.getElementById('court_password');
    const o=sel?.options[sel.selectedIndex];

    if(!o||!o.value){
        p.classList.add('hidden');
        f.classList.add('hidden');
        if(cm) cm.textContent='Pilih Wasit terlebih dahulu';
        if(cs) cs.textContent='Court otomatis mengikuti Input Wasit.';
        if(pw) pw.placeholder='Password Court';
        return;
    }

    n.textContent=o.dataset.nama||o.textContent;
    b.textContent=o.dataset.barcode?('ID: '+o.dataset.barcode):'ID Card aktif';
    p.classList.remove('hidden');

    const src=o.dataset.foto||'';
    if(src){f.src=src;f.classList.remove('hidden');f.onerror=()=>f.classList.add('hidden')}
    else f.classList.add('hidden');

    const courtCount=Number(o.dataset.courtCount||0);
    const court=Number(o.dataset.court||0);
    const courtText=o.dataset.courtText||'';

    if(courtCount===1 && court>0){
        if(cm) cm.textContent=courtText || ('COURT '+court);
        if(cs) cs.textContent='Diambil otomatis dari roster Input Wasit.';
        if(pw) pw.placeholder='Password Court';
    }else if(courtCount===0){
        if(cm) cm.textContent='BELUM TERDAFTAR DI COURT';
        if(cs) cs.textContent='Tambahkan Wasit ini pada Input Wasit terlebih dahulu.';
        if(pw) pw.placeholder='Password Court';
    }else{
        if(cm) cm.textContent='ROSTER GANDA';
        if(cs) cs.textContent='Wasit terdaftar di lebih dari satu Court. Perbaiki Input Wasit.';
        if(pw) pw.placeholder='Password Court';
    }
}
document.addEventListener('DOMContentLoaded',()=>{const s=document.getElementById('wasit_id');if(s)updateWasitPreview(s)});
</script>
</body>
</html>