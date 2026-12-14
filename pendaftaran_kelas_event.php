<?php
/** MassKenshi B5.3A: read-only registration readiness, no INSERT/UPDATE/DELETE. */
require_once __DIR__ . '/auth_event.php';
header('Content-Type: text/html; charset=UTF-8');
if (!isset($pdo) || !($pdo instanceof PDO) || $mkEventId < 1) {
    http_response_code(403);
    exit('Event login tidak valid.');
}
function b53a_h($v) { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
$eventId = (int)$mkEventId;
$error = '';
$kelas = [];
$stats = ['kontingen'=>0, 'atlet'=>0, 'pendaftaran'=>0];
try {
    // No user-supplied event_id: all data is scoped to authenticated event.
    $q = $pdo->prepare('SELECT COUNT(*) FROM mk_event_kontingen WHERE event_id = ? AND is_active = 1');
    $q->execute([$eventId]); $stats['kontingen'] = (int)$q->fetchColumn();
    $q = $pdo->prepare('SELECT COUNT(*) FROM mk_event_atlet WHERE event_id = ? AND is_active = 1');
    $q->execute([$eventId]); $stats['atlet'] = (int)$q->fetchColumn();
    $q = $pdo->prepare('SELECT COUNT(*) FROM mk_event_pendaftaran WHERE event_id = ? AND is_active = 1');
    $q->execute([$eventId]); $stats['pendaftaran'] = (int)$q->fetchColumn();
    $q = $pdo->prepare("SELECT k.id, k.kode_kelas, k.nama_kelas, k.jenis, k.status,
         k.is_active, k.jenis_kelamin, c.jumlah_peserta, c.kuota_pendaftar,
         c.metode_penilaian,
         (SELECT COUNT(*) FROM mk_event_pendaftaran p
          WHERE p.event_id = k.event_id AND p.kelas_id = k.id AND p.is_active = 1) AS entri_aktif,
         (SELECT COUNT(*) FROM mk_event_pendaftaran p
          WHERE p.event_id = k.event_id AND p.kelas_id = k.id AND p.is_active = 1
          AND p.status_verifikasi = 'terverifikasi') AS entri_terverifikasi
         FROM mk_event_kelas k
         LEFT JOIN mk_event_kelas_config c ON c.kelas_id = k.id
         WHERE k.event_id = ? ORDER BY k.jenis, k.nama_kelas, k.id");
    $q->execute([$eventId]); $kelas = $q->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    error_log('MassKenshi B5.3A: ' . $e->getMessage());
    $error = 'Pemeriksaan belum dapat selesai. Pastikan tabel B5.2D tersedia dan periksa log server.';
}
?><!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>MassKenshi — Kesiapan Pendaftaran Kelas</title><style>
:root{color-scheme:dark}*{box-sizing:border-box}body{margin:0;background:#080f1f;color:#f0f5ff;font:15px/1.55 system-ui,Arial,sans-serif}main{max-width:1140px;margin:35px auto;padding:0 18px}a{color:#37e1c8}h1{font-size:clamp(25px,4vw,38px);margin:6px 0}h2{font-size:21px}.muted{color:#a9bbd7}.hero,.card{background:#17243a;border:1px solid #354765;border-radius:16px;padding:22px;margin:14px 0}.hero{border-left:5px solid #28d9b4}.stats{display:grid;grid-template-columns:repeat(3,1fr);gap:12px}.stat{border:1px solid #354765;background:#142036;border-radius:12px;padding:16px}.number{font-size:28px;font-weight:800}.tablewrap{overflow:auto}table{border-collapse:collapse;width:100%;min-width:800px}th,td{text-align:left;padding:13px 10px;border-bottom:1px solid #354765;vertical-align:top}th{color:#acbfdf}.ok{color:#36dfa9}.warn{color:#ffd275}.danger{color:#ff8e96}.pill{display:inline-block;border:1px solid #56657a;border-radius:18px;padding:2px 8px;font-size:12px}.disabled{opacity:.65}.note{border-left:3px solid #f4b85e;padding-left:12px}@media(max-width:650px){.stats{grid-template-columns:1fr}}
</style></head><body><main>
<p><a href="manajemen_admin_event.php?portal=1&amp;dashboard=1">← Dashboard Event</a></p>
<h1>Pendaftaran Peserta per Kelas</h1><p class="muted">MassKenshi B5.3A · Pratinjau kesiapan · READ ONLY</p>
<div class="hero"><h2><?=b53a_h($mkEventUser['event_name'] ?? 'Event')?></h2>
<p>Kode: <?=b53a_h($mkEventUser['event_code'] ?? '-')?> · Event ID: <?=$eventId?></p>
<p class="warn">Pendaftaran belum dibuka oleh halaman ini. Drawing tetap terkunci.</p></div>
<?php if($error): ?><div class="card danger"><?=b53a_h($error)?></div><?php else: ?>
<div class="stats"><div class="stat"><span class="muted">Kontingen aktif</span><div class="number"><?=$stats['kontingen']?></div></div><div class="stat"><span class="muted">Atlet aktif</span><div class="number"><?=$stats['atlet']?></div></div><div class="stat"><span class="muted">Entri pendaftaran aktif</span><div class="number"><?=$stats['pendaftaran']?></div></div></div>
<div class="card"><h2>Daftar Kelas Event</h2><div class="tablewrap"><table><thead><tr><th>Kelas</th><th>Jenis</th><th>Atlet per entri</th><th>Kuota entri</th><th>Terdaftar</th><th>Terverifikasi</th><th>Status kelas</th></tr></thead><tbody>
<?php foreach($kelas as $k): $q = $k['kuota_pendaftar']; $used=(int)$k['entri_aktif']; $cap=$q===null?'Belum ditentukan':(string)(int)$q; ?>
<tr><td><strong><?=b53a_h($k['nama_kelas'])?></strong><br><span class="muted"><?=b53a_h($k['kode_kelas'])?></span></td><td><?=b53a_h(ucfirst($k['jenis']))?></td><td><?=($k['jumlah_peserta']===null?'Belum diatur':(int)$k['jumlah_peserta'])?></td><td><?=b53a_h($cap)?></td><td><?=$used?></td><td><?=(int)$k['entri_terverifikasi']?></td><td><span class="pill <?=!(int)$k['is_active']?'danger':($k['status']==='dibuka'?'ok':'warn')?>"><?=!(int)$k['is_active']?'Nonaktif':b53a_h($k['status'])?></span><?php if($q!==null && $used>=(int)$q): ?><br><span class="warn">Kuota tercapai</span><?php endif; ?></td></tr>
<?php endforeach; ?><?php if(!$kelas): ?><tr><td colspan="7">Belum ada kelas untuk event ini.</td></tr><?php endif; ?>
</tbody></table></div></div>
<div class="card"><h2>Gerbang menuju B5.3B</h2><p class="note">Halaman ini tidak memutuskan kelayakan atlet, usia, berat, aturan skor, atau kesiapan Drawing. B5.3B akan menambahkan pendaftaran dengan pemeriksaan event, kontingen, status kelas, atlet aktif, komposisi anggota, kuota, CSRF, transaksi, serta penolakan duplikasi.</p><p class="muted">Kuota kosong berarti belum ditentukan; bukan izin pendaftaran tanpa batas. Semua angka bersumber dari event login saja.</p></div>
<?php endif; ?></main></body></html>
