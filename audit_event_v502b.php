<?php
/**
 * MassKenshi V5.02B / fase A - AUDIT READ-ONLY
 * Tidak membuat, menghapus, atau mengubah tabel/baris.
 * Hanya Super Admin legacy yang telah memverifikasi sesi pada manajemen_event.php.
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/config.php';
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
if (($_SESSION['admin_logged_in'] ?? false) !== true) {
    header('Location: login_admin.php');
    exit;
}
function mkb_h($s) {
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function mkb_table(PDO $db, $table) {
    $q = $db->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?');
    $q->execute([$table]);
    return (int)$q->fetchColumn() > 0;
}
function mkb_columns(PDO $db, $table) {
    $q = $db->prepare('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?');
    $q->execute([$table]);
    return array_fill_keys($q->fetchAll(PDO::FETCH_COLUMN), true);
}
function mkb_count(PDO $db, $table) {
    // Nama tabel hanya berasal dari daftar statis tepercaya dalam kode ini.
    return (int)$db->query('SELECT COUNT(*) FROM `' . $table . '`')->fetchColumn();
}
function mkb_orphans(PDO $db, $child, $foreign, $parent, $parentKey = 'id') {
    // Argumen hanya digunakan dari pasangan statis di bawah.
    $sql = 'SELECT COUNT(*) FROM `' . $child . '` c LEFT JOIN `' . $parent . '` p ON c.`' . $foreign . '` = p.`' . $parentKey . '` WHERE c.`' . $foreign . '` IS NOT NULL AND p.`' . $parentKey . '` IS NULL';
    return (int)$db->query($sql)->fetchColumn();
}
if (!isset($pdo) || !($pdo instanceof PDO)) {
    http_response_code(503);
    exit('Koneksi PDO tidak tersedia.');
}
try {
    // Samakan otorisasi dengan Manajemen Admin Event V5.02A yang sudah diuji.
    // Sesi Portal Admin Event tidak dapat digunakan untuk mengakses audit ini.
    $username = (string)($_SESSION['admin_username'] ?? '');
    if (($_SESSION['admin_logged_in'] ?? false) !== true || $username === '') {
        http_response_code(403);
        exit('Silakan login sebagai administrator utama. <a href="login_admin.php">Login Admin</a>.');
    }

    $qAccount = $pdo->prepare('SELECT id, username FROM admin WHERE username = ? LIMIT 1');
    $qAccount->execute([$username]);
    $account = $qAccount->fetch(PDO::FETCH_ASSOC);

    $qProfile = $pdo->prepare('SELECT id, role FROM admins WHERE username = ? LIMIT 1');
    $qProfile->execute([$username]);
    $profile = $qProfile->fetch(PDO::FETCH_ASSOC);

    $role = trim((string)($profile['role'] ?? ''));
    $allowed = $account && $profile && (
        $role === 'superadmin'
        || ($role === '' && (int)$profile['id'] === 1 && $username === 'masskenshi')
    );

    // V5.02A menggunakan ticket sesi ini (bukan mk501_verified).
    $ticket = $_SESSION['mk501_verified_v4'] ?? [];
    $verified = $allowed
        && is_array($ticket)
        && (int)($ticket['id'] ?? 0) === (int)$account['id']
        && hash_equals($username, (string)($ticket['username'] ?? ''))
        && (int)($ticket['expires'] ?? 0) > time();

    if (!$verified) {
        http_response_code(403);
        exit('Akses audit hanya untuk Super Admin terverifikasi. <a href="manajemen_event.php">Verifikasi di Manajemen Kejuaraan</a>.');
    }
} catch (Throwable $e) {
    error_log('[MK V502B AUTH] ' . get_class($e) . ': ' . $e->getCode());
    http_response_code(503);
    exit('Gagal memeriksa otorisasi audit. Periksa error_log.');
}

// Daftar prioritas dari audit SQL V5.02B tanggal 4 November 2026.
$groups = [
 'Event & admin' => ['mk_events','mk_event_users','mk_event_admins','mk_event_admin_logs'],
 'Peserta' => ['kontingen','atlet','pendaftaran_atlet','pendaftaran_by_number','pemetaan_by_name','reg_atlet','reg_kontingen','reg_finalisasi','manajer_official'],
 'Kelas & drawing' => ['master_kelas','hasil_drawing','drawing_audit_log_v2','drawing_protocol_state','drawing_live_state','rundown_detail','jadwal_generate_snapshot','jadwal_court_transfer_log'],
 'Pertandingan & hasil' => ['pertandingan','hasil_embu','penilaian_sementara','penilaian_embu_disahkan','audit_juri_snapshot','pengesahan_pertandingan','randori_match_outcome','session_matras','perolehan_medali','rekap_pelaporan_hasil']
];
$tables = [];
foreach ($groups as $label => $list) {
    foreach ($list as $table) {
        $tables[$table] = ['group'=>$label,'exists'=>false,'count'=>null,'has_event'=>false,'error'=>''];
    }
}
$alerts = [];
$links = [
 ['atlet','kontingen_id','kontingen','Atlet → Kontingen'],
 ['hasil_drawing','kelas_id','master_kelas','Drawing → Kelas'],
 ['rundown_detail','master_kelas_id','master_kelas','Rundown → Kelas'],
 ['hasil_embu','kelas_id','master_kelas','Hasil Embu → Kelas'],
 ['hasil_embu','peserta_id','rundown_detail','Hasil Embu → Rundown (perlu telaah makna ID)']
];
$linksResult = [];
$eventCount = null;
$legacyRows = null;
$fkCount = null;
$colCache = [];
try {
    foreach ($tables as $table => &$meta) {
        try {
            $meta['exists'] = mkb_table($pdo,$table);
            if ($meta['exists']) {
                $colCache[$table] = mkb_columns($pdo,$table);
                $meta['has_event'] = isset($colCache[$table]['event_id']);
                $meta['count'] = mkb_count($pdo,$table);
            }
        } catch (Throwable $e) {
            $meta['error'] = 'Tidak dapat diperiksa';
            error_log('[MK V502B table] ' . $table . ': ' . $e->getCode());
        }
    }
    unset($meta);
    $q = $pdo->query('SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL');
    $fkCount = (int)$q->fetchColumn();
    if ($tables['mk_events']['exists']) {
        $eventCount = (int)$pdo->query('SELECT COUNT(*) FROM mk_events')->fetchColumn();
    }
    foreach ($links as $pair) {
        list($child,$foreign,$parent,$label) = $pair;
        $state = 'Tidak dapat diperiksa';
        $orphans = null;
        if ($tables[$child]['exists'] && $tables[$parent]['exists'] && isset($colCache[$child][$foreign]) && isset($colCache[$parent]['id'])) {
            try {
                $orphans = mkb_orphans($pdo,$child,$foreign,$parent);
                $state = $orphans ? 'Perlu telaah' : 'Tidak ada orphan pada relasi ID';
            } catch (Throwable $e) {
                error_log('[MK V502B relation] ' . $child . ': ' . $e->getCode());
            }
        }
        $linksResult[] = ['name'=>$label,'orphans'=>$orphans,'state'=>$state];
    }
} catch (Throwable $e) {
    error_log('[MK V502B audit] ' . $e->getCode());
    $alerts[] = 'Sebagian pemeriksaan tidak dapat dilanjutkan; lihat error_log.';
}
$opsMissingScope = 0;
foreach ($tables as $table=>$meta) {
    if (!in_array($meta['group'], ['Event & admin'], true) && $meta['exists'] && !$meta['has_event']) $opsMissingScope++;
}
?>
<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>MassKenshi V5.02B — Audit Isolasi Event</title>
<style>
:root{color-scheme:dark}*{box-sizing:border-box}body{font:14px/1.5 system-ui,Arial;background:#0b1322;color:#ebf2fa;margin:0}main{max-width:1180px;padding:24px;margin:auto}header{display:flex;gap:16px;justify-content:space-between;align-items:center;flex-wrap:wrap}a{color:#73d9d3}h1{margin:8px 0}h2{font-size:18px;margin:0 0 12px}.muted{color:#a8b8cd}.panel{background:#18253a;border:1px solid #364b63;padding:19px;border-radius:12px;margin:16px 0}.warning{border-left:4px solid #e9ad56;padding:12px;background:#3a3027;border-radius:7px}.stats{display:grid;grid-template-columns:repeat(4,1fr);gap:10px}.stats .panel{margin:0}.value{font-size:26px;font-weight:800}.scroll{overflow:auto}table{width:100%;border-collapse:collapse;min-width:650px}th,td{text-align:left;padding:10px;border-bottom:1px solid #34465d}th{color:#86dbd6}tr:hover{background:#22344a}.bad{color:#ffb0a8}.good{color:#8be0bd}.tag{padding:3px 8px;border:1px solid #536980;border-radius:20px;white-space:nowrap}button{padding:10px 14px;border:0;background:#10958e;color:white;border-radius:8px;cursor:pointer}ul{line-height:1.9}@media(max-width:700px){.stats{grid-template-columns:repeat(2,1fr)}main{padding:12px}}@media print{body{background:white;color:black}main{max-width:none}.panel{background:white;border:1px solid #bbb}button{display:none}.muted{color:#444}}
</style></head><body><main>
<header><div><a href="manajemen_event.php">← Manajemen Kejuaraan</a><h1>MassKenshi V5.02B</h1><div class="muted">Audit kesiapan isolasi data antar-kejuaraan · Hanya baca · <?=mkb_h(date('Y-m-d H:i:s'))?></div></div><button onclick="window.print()">Cetak / Simpan PDF</button></header>
<p class="warning"><strong>MODE AUDIT — TIDAK MELAKUKAN MIGRASI.</strong> Seluruh pemeriksaan bersifat SELECT dan pembacaan metadata. Tidak ada operasi CREATE, ALTER, INSERT, UPDATE, DELETE atau TRUNCATE. Data PORPROV 2026 tetap dipertahankan. Jangan mengaktifkan pertandingan Admin Event baru sampai semua endpoint terisolasi.</p>
<div class="stats"><div class="panel"><div class="muted">Event terdaftar</div><div class="value"><?= $eventCount === null ? '—' : (int)$eventCount ?></div></div><div class="panel"><div class="muted">Tabel diperiksa</div><div class="value"><?= count($tables) ?></div></div><div class="panel"><div class="muted">Tabel operasional tanpa event_id</div><div class="value"><?= $opsMissingScope ?></div></div><div class="panel"><div class="muted">Relasi FK terdaftar</div><div class="value"><?= $fkCount === null ? '—' : (int)$fkCount ?></div></div></div>
<section class="panel"><h2>Inventaris tabel prioritas</h2><div class="scroll"><table><thead><tr><th>Kelompok</th><th>Tabel</th><th>Jumlah baris saat ini</th><th>event_id</th><th>Kondisi</th></tr></thead><tbody>
<?php foreach ($tables as $name=>$t): ?><tr><td><?=mkb_h($t['group'])?></td><td><code><?=mkb_h($name)?></code></td><td><?= $t['count'] === null ? '—' : number_format($t['count'],0,',','.') ?></td><td class="<?= $t['has_event']?'good':'bad' ?>"><?= $t['has_event'] ? 'Ada' : 'Tidak ada' ?></td><td><?= $t['error'] ? mkb_h($t['error']) : ($t['exists'] ? 'Tersedia' : 'Belum tersedia') ?></td></tr><?php endforeach; ?>
</tbody></table></div></section>
<section class="panel"><h2>Pemeriksaan keterhubungan ID (indikatif)</h2><p class="muted">Angka orphan = baris anak yang menunjuk ID induk tidak ditemukan. Tidak berarti data boleh dihapus. Beberapa tabel memakai ID dengan makna khusus sehingga hasil perlu dikonfirmasi dari kode aplikasi.</p><div class="scroll"><table><thead><tr><th>Relasi</th><th>Orphan</th><th>Status</th></tr></thead><tbody><?php foreach($linksResult as $r): ?><tr><td><?=mkb_h($r['name'])?></td><td><?= $r['orphans']===null?'—':(int)$r['orphans'] ?></td><td><?=mkb_h($r['state'])?></td></tr><?php endforeach; ?></tbody></table></div></section>
<section class="panel"><h2>Kesimpulan tahap A</h2><p><strong>Belum aman mengaktifkan fitur pertandingan multi-event.</strong> Keberadaan identitas event dan admin hanya mengisolasi Portal; data operasional lama harus diberi konteks event dan semua query halaman/API wajib diperiksa. Hasil di atas merupakan baseline audit untuk perencanaan migrasi pada salinan database.</p><ul><li>Cadangkan website dan database sebelum migrasi.</li><li>Audit semua SELECT/INSERT/UPDATE/DELETE pada halaman pendaftaran, drawing, jadwal, nilai, pengesahan, dan laporan.</li><li>Rancang perubahan skema aditif pada salinan database; jaga seluruh primary key PORPROV 2026.</li><li>Uji bahwa Admin Event simulasi tidak dapat membaca ataupun mengubah event arsip, termasuk via API dan tautan langsung.</li><li>Cocokkan total hasil/medali/skor sebelum dan setelah migrasi.</li></ul><p class="muted">Untuk keamanan, hapus file audit ini dari server setelah selesai digunakan. Jangan mengirim file SQL lengkap kepada pihak yang tidak berkepentingan.</p></section>
</main></body></html>
