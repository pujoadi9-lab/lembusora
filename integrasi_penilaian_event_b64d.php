<?php
/**
 * MassKenshi V6 B6.4D — Peta Keterkaitan Penilaian dengan Partai
 * READ ONLY / STAGING / EVENT 2. Tidak menyimpan atau menetapkan pemenang.
 */
require_once __DIR__ . '/auth_event.php';
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
const MK64D_EVENT = 2;
const MK64D_SCHEMA = 'perkemij_masskenshi_staging';
function mk64dh($x): string { return htmlspecialchars((string)($x ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
if (!isset($pdo) || !($pdo instanceof PDO) || (int)($mkEventId ?? 0) !== MK64D_EVENT || ($mkEventUser['role'] ?? '') !== 'admin_event' || (int)($_SESSION['mke_user_id'] ?? 0) < 1) {
    http_response_code(403); exit('Akses Admin Event simulasi diperlukan.');
}
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$error = ''; $eventName = ''; $randori = []; $embu = []; $warnings = [];
try {
    $e = $pdo->prepare('SELECT nama FROM '.MK64D_SCHEMA.'.mk_events WHERE id=? AND status=? LIMIT 1');
    $e->execute([MK64D_EVENT, 'persiapan']);
    $eventName = (string)($e->fetchColumn() ?: '');
    if ($eventName !== 'SIMULASI MASSKENSHI 2027') throw new RuntimeException('Event simulasi staging tidak cocok.');
    $required = ['mk_event_randori_input','mk_event_embu_input','mk_event_drawing_runs','mk_event_drawing_matches','mk_event_drawing_slots','mk_event_pendaftaran'];
    $q = $pdo->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=? AND TABLE_NAME=?');
    foreach ($required as $name) {
        $q->execute([MK64D_SCHEMA,$name]);
        if ((int)$q->fetchColumn() !== 1) throw new RuntimeException('Tabel staging belum tersedia: '.$name);
    }
    // Randori: simpan sebagai nilai terikat ke partai dan run, bukan menebak hasil pertandingan.
    $sql = "SELECT m.id AS match_id,m.kode_partai,m.babak,m.status AS match_status,
             r.id AS run_id,r.status AS run_status,k.nama_kelas,
             sa.is_bye AS merah_bye,sb.is_bye AS putih_bye,
             pa.id AS merah_id,pb.id AS putih_id,
             pa.nama_tim AS merah_tim,pb.nama_tim AS putih_tim,
             ca.nama_kontingen AS merah_kontingen,cb.nama_kontingen AS putih_kontingen
             FROM ".MK64D_SCHEMA.".mk_event_drawing_matches m
             JOIN ".MK64D_SCHEMA.".mk_event_drawing_runs r ON r.id=m.drawing_run_id
             JOIN ".MK64D_SCHEMA.".mk_event_kelas k ON k.id=r.kelas_id AND k.event_id=r.event_id
             LEFT JOIN ".MK64D_SCHEMA.".mk_event_drawing_slots sa ON sa.id=m.slot_merah_id AND sa.drawing_run_id=r.id
             LEFT JOIN ".MK64D_SCHEMA.".mk_event_drawing_slots sb ON sb.id=m.slot_putih_id AND sb.drawing_run_id=r.id
             LEFT JOIN ".MK64D_SCHEMA.".mk_event_pendaftaran pa ON pa.id=sa.pendaftaran_id AND pa.event_id=r.event_id AND pa.kelas_id=r.kelas_id
             LEFT JOIN ".MK64D_SCHEMA.".mk_event_pendaftaran pb ON pb.id=sb.pendaftaran_id AND pb.event_id=r.event_id AND pb.kelas_id=r.kelas_id
             LEFT JOIN ".MK64D_SCHEMA.".mk_event_kontingen ca ON ca.id=pa.kontingen_id AND ca.event_id=pa.event_id
             LEFT JOIN ".MK64D_SCHEMA.".mk_event_kontingen cb ON cb.id=pb.kontingen_id AND cb.event_id=pb.event_id
             WHERE r.event_id=? AND k.jenis='randori'
             ORDER BY r.id,m.nomor_partai,m.id";
    $s = $pdo->prepare($sql); $s->execute([MK64D_EVENT]);
    $randori = $s->fetchAll(PDO::FETCH_ASSOC);
    $score = $pdo->prepare('SELECT sudut,waza_ari_count,yusei_kachi_count,ippon_count,batsu_5_count,batsu_10_count,updated_at FROM '.MK64D_SCHEMA.'.mk_event_randori_input WHERE event_id=? AND drawing_run_id=? AND match_id=?');
    foreach ($randori as &$m) {
        $score->execute([MK64D_EVENT,(int)$m['run_id'],(int)$m['match_id']]);
        $m['scores'] = [];
        foreach ($score->fetchAll(PDO::FETCH_ASSOC) as $r) $m['scores'][$r['sudut']] = $r;
        $m['issues'] = [];
        if ($m['run_status'] !== 'final') $m['issues'][] = 'Drawing belum final';
        if ((int)($m['merah_bye'] ?? -1) !== 0 || (int)($m['putih_bye'] ?? -1) !== 0) $m['issues'][] = 'BYE atau referensi slot tidak lengkap';
        if (!$m['merah_id'] || !$m['putih_id']) $m['issues'][] = 'Peserta merah/putih tidak lengkap';
        if (count($m['scores']) < 2) $m['issues'][] = 'Catatan dua sudut belum lengkap';
        if ($m['babak'] !== 'BABAK_1') $m['issues'][] = 'Babak ini belum dihubungkan ke input B6.4A';
    }
    unset($m);
    // Embu B6.4B menggunakan (event, kelas, pendaftaran, nomor_juri), tanpa babak / match_id.
    $sql = 'SELECT p.id AS pendaftaran_id,p.nama_tim,p.status_verifikasi,
            k.id AS kelas_id,k.nama_kelas,c.nama_kontingen,
            COUNT(i.id) AS jumlah_juri,MIN(i.nilai) AS min_nilai,MAX(i.nilai) AS max_nilai,
            GROUP_CONCAT(CONCAT("J",i.nomor_juri,": ",i.nilai) ORDER BY i.nomor_juri SEPARATOR " | ") AS rincian_juri
            FROM '.MK64D_SCHEMA.'.mk_event_pendaftaran p
            JOIN '.MK64D_SCHEMA.'.mk_event_kelas k ON k.id=p.kelas_id AND k.event_id=p.event_id
            JOIN '.MK64D_SCHEMA.'.mk_event_kontingen c ON c.id=p.kontingen_id AND c.event_id=p.event_id
            LEFT JOIN '.MK64D_SCHEMA.'.mk_event_embu_input i ON i.event_id=p.event_id AND i.kelas_id=p.kelas_id AND i.pendaftaran_id=p.id
            WHERE p.event_id=? AND p.is_active=1 AND k.jenis=\'embu\'
            GROUP BY p.id,p.nama_tim,p.status_verifikasi,k.id,k.nama_kelas,c.nama_kontingen
            ORDER BY k.id,p.id';
    $s = $pdo->prepare($sql); $s->execute([MK64D_EVENT]); $embu = $s->fetchAll(PDO::FETCH_ASSOC);
    // Tunjukkan data nilai yang tidak memiliki identitas partai secara jelas.
    if ($embu) $warnings[] = 'Catatan Embu B6.4B belum memiliki match_id dan babak. Tidak aman untuk menetapkan hasil per babak.';
    $warnings[] = 'Pemenang Randori tidak dihitung otomatis dari jumlah kejadian; keputusan wasit, tie-break, dan pengesahan wajib mengikuti aturan modul lama.';
    $warnings[] = 'Belum ada penerusan hasil ke Drawing, jadwal, atau laporan akhir.';
} catch (Throwable $ex) {
    error_log('[MassKenshi B64D] '.$ex->getMessage());
    $error = 'Gagal membaca data staging: '.$ex->getMessage();
}
?>
<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>MassKenshi — Integrasi Penilaian B6.4D</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#090f1d;color:#f0f5ff;font:15px Arial,sans-serif}main{max-width:1250px;margin:auto;padding:25px 16px}h1{font-size:30px}h2{font-size:20px}p{line-height:1.65}a{color:#3de0ca}.panel{background:#19263d;border:1px solid #364d69;border-radius:16px;padding:22px;margin:16px 0}.muted{color:#a9bfdb}.warn{color:#ffd16b}.danger{color:#ff9292}.good{color:#50e5b6}.scroll{overflow-x:auto}table{width:100%;border-collapse:collapse;min-width:800px}th,td{text-align:left;vertical-align:top;border-bottom:1px solid #344960;padding:12px;font-size:13px}th{color:#b6cce6}.pill{display:inline-block;padding:5px 9px;border-radius:15px;border:1px solid #607791;font-size:11px}.links{display:flex;flex-wrap:wrap;gap:12px}.links a{padding:10px 12px;background:#11263a;border-radius:9px;text-decoration:none}@media print{body{background:white;color:black}.panel{background:white;color:black;border-color:#aaa}.links,.back{display:none}.muted,.warn,.danger,.good{color:black}@page{size:A3 landscape;margin:12mm}}
</style></head><body><main>
<p class="back"><a href="dashboard_event_v6.php">← Dashboard Admin Event</a></p>
<h1>Integrasi Penilaian ke Partai</h1><p class="muted">MassKenshi V6 · B6.4D · READ ONLY · STAGING EVENT 2</p>
<div class="panel"><h2><?=mk64dh($eventName ?: 'Event simulasi')?></h2><p class="warn">Halaman ini memeriksa keterkaitan nilai, bukan mengesahkan pertandingan. Tidak ada tombol pemenang otomatis.</p><div class="links"><a href="input_randori_event_b64a.php">Input Randori</a><a href="input_embu_event_b64b.php">Input Embu</a><a href="rekap_penilaian_event_b64c.php">Rekap B6.4C</a></div></div>
<?php if ($error): ?><div class="panel danger"><?=mk64dh($error)?></div><?php else: ?>
<div class="panel"><h2>Randori — Keterkaitan ke Partai Drawing</h2><div class="scroll"><table><thead><tr><th>Drawing / Partai</th><th>Kelas</th><th>Merah</th><th>Putih</th><th>Rekam Nilai</th><th>Kesiapan</th></tr></thead><tbody>
<?php foreach ($randori as $m): ?>
<tr><td>Run #<?= (int)$m['run_id']?><br><b><?=mk64dh($m['kode_partai'])?></b><br><span class="muted"><?=mk64dh($m['babak'])?></span></td><td><?=mk64dh($m['nama_kelas'])?></td>
<td><?=mk64dh($m['merah_tim'] ?: ('Entri #'.($m['merah_id'] ?: '-')))?><br><span class="muted"><?=mk64dh($m['merah_kontingen'])?></span></td>
<td><?=mk64dh($m['putih_tim'] ?: ('Entri #'.($m['putih_id'] ?: '-')))?><br><span class="muted"><?=mk64dh($m['putih_kontingen'])?></span></td>
<td><?php foreach (['merah','putih'] as $corner): $r=$m['scores'][$corner]??null; ?><div><strong><?=ucfirst($corner)?>:</strong> <?php if ($r): ?>W<?= (int)$r['waza_ari_count']?> · Y<?= (int)$r['yusei_kachi_count']?> · I<?= (int)$r['ippon_count']?> · B5<?= (int)$r['batsu_5_count']?> · B10<?= (int)$r['batsu_10_count']?><?php else: ?><span class="warn">belum dicatat</span><?php endif; ?></div><?php endforeach; ?></td>
<td><?php if ($m['issues']): foreach ($m['issues'] as $issue): ?><div class="warn">• <?=mk64dh($issue)?></div><?php endforeach; else: ?><span class="good">Catatan 2 sudut tersedia</span><?php endif; ?><div class="muted">Bukan keputusan pemenang</div></td></tr>
<?php endforeach; ?><?php if (!$randori): ?><tr><td colspan="6" class="warn">Belum ditemukan partai Randori pada Drawing staging Event 2.</td></tr><?php endif; ?></tbody></table></div></div>
<div class="panel"><h2>Embu — Catatan Nilai per Entri</h2><p class="warn">B6.4B mencatat nilai per pendaftaran, belum mengikatnya ke partai/babak. Jangan dipakai untuk penetapan ranking atau pemenang.</p><div class="scroll"><table><thead><tr><th>Kelas</th><th>Peserta</th><th>Juri Tercatat</th><th>Nilai Mentah</th><th>Kaitan Partai</th></tr></thead><tbody>
<?php foreach ($embu as $e): ?><tr><td><?=mk64dh($e['nama_kelas'])?></td><td><?=mk64dh($e['nama_tim'] ?: 'Entri #'.$e['pendaftaran_id'])?><br><span class="muted"><?=mk64dh($e['nama_kontingen'])?></span></td><td><?= (int)$e['jumlah_juri']?> dari maksimal 5</td><td><?=mk64dh($e['rincian_juri'] ?: 'Belum ada nilai')?></td><td><span class="warn">Belum terhubung ke match_id / babak</span></td></tr><?php endforeach; ?><?php if (!$embu): ?><tr><td colspan="5" class="warn">Belum ada entri Embu pada staging.</td></tr><?php endif; ?></tbody></table></div></div>
<div class="panel"><h2>Batasan sebelum pengesahan</h2><?php foreach ($warnings as $w): ?><p class="warn">• <?=mk64dh($w)?></p><?php endforeach; ?><p class="good">Tidak menjalankan INSERT, UPDATE, DELETE, maupun migrasi database.</p></div>
<?php endif; ?></main></body></html>
