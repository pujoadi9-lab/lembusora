<?php
/**
 * MASSKENSHI V6 B6.4C - Rekap Input Randori & Embu
 * KHUSUS STAGING EVENT 2 | READ ONLY | TIDAK MENENTUKAN PEMENANG
 * Prasyarat: tabel B6.4A dan B6.4B telah dipasang.
 */
require_once __DIR__ . '/auth_event.php';
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

define('RE64_DB', 'perkemij_masskenshi_staging');
define('RE64_EVENT', 2);
function rh64($v): string { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function evt64($value): bool { return (string)$value === 'SIMULASI MASSKENSHI 2027'; }

if (!isset($pdo) || !($pdo instanceof PDO) || (int)($mkEventId ?? 0) !== RE64_EVENT ||
    ($mkEventUser['role'] ?? '') !== 'admin_event' || (int)($_SESSION['mke_user_id'] ?? 0) < 1) {
    http_response_code(403); exit('Akses Admin Event simulasi diperlukan.');
}
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$error = '';
$randori = [];
$embu = [];
$stats = ['randori_partai'=>0,'randori_lengkap'=>0,'embu_entri'=>0,'embu_isi'=>0];
try {
    // Verifikasi DB staging eksplisit. Tidak mengambil dari database produksi.
    $st = $pdo->prepare('SELECT nama FROM '.RE64_DB.'.mk_events WHERE id = ? AND status = ?');
    $st->execute([RE64_EVENT, 'persiapan']);
    if (!evt64($st->fetchColumn())) throw new RuntimeException('Identitas event staging tidak sesuai.');
    $required = ['mk_event_randori_input','mk_event_embu_input','mk_event_drawing_runs','mk_event_drawing_matches'];
    $check = $pdo->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=? AND TABLE_NAME=?');
    foreach ($required as $table) {
        $check->execute([RE64_DB, $table]);
        if ((int)$check->fetchColumn() !== 1) throw new RuntimeException('Tabel belum terpasang: '.$table);
    }

    // Rekap Randori: hanya partai babak pertama dari run final milik event 2.
    // BYE bukan pertandingan dan dikecualikan. Tidak mengasumsikan hasil resmi.
    $sql = 'SELECT m.id AS match_id,m.kode_partai,k.nama_kelas,
                  pa.id AS peserta_merah,pb.id AS peserta_putih,
                  pa.nama_tim AS tim_merah,pb.nama_tim AS tim_putih,
                  ca.nama_kontingen AS kontingen_merah,cb.nama_kontingen AS kontingen_putih,
                  ir.sudut,ir.waza_ari_count,ir.yusei_kachi_count,ir.ippon_count,
                  ir.batsu_5_count,ir.batsu_10_count,ir.catatan,ir.updated_at
            FROM '.RE64_DB.'.mk_event_drawing_matches m
            JOIN '.RE64_DB.'.mk_event_drawing_runs r ON r.id=m.drawing_run_id
            JOIN '.RE64_DB.'.mk_event_kelas k ON k.id=r.kelas_id AND k.event_id=r.event_id
            JOIN '.RE64_DB.'.mk_event_drawing_slots sa ON sa.id=m.slot_merah_id AND sa.drawing_run_id=r.id AND sa.is_bye=0
            JOIN '.RE64_DB.'.mk_event_drawing_slots sb ON sb.id=m.slot_putih_id AND sb.drawing_run_id=r.id AND sb.is_bye=0
            JOIN '.RE64_DB.'.mk_event_pendaftaran pa ON pa.id=sa.pendaftaran_id AND pa.event_id=r.event_id AND pa.kelas_id=r.kelas_id
            JOIN '.RE64_DB.'.mk_event_pendaftaran pb ON pb.id=sb.pendaftaran_id AND pb.event_id=r.event_id AND pb.kelas_id=r.kelas_id
            JOIN '.RE64_DB.'.mk_event_kontingen ca ON ca.id=pa.kontingen_id AND ca.event_id=pa.event_id
            JOIN '.RE64_DB.'.mk_event_kontingen cb ON cb.id=pb.kontingen_id AND cb.event_id=pb.event_id
            LEFT JOIN '.RE64_DB.'.mk_event_randori_input ir ON ir.match_id=m.id AND ir.event_id=r.event_id AND ir.drawing_run_id=r.id
            WHERE r.event_id=? AND r.status=\'final\' AND r.format_bagan=\'single_elimination\'
              AND k.jenis=\'randori\' AND m.babak=\'BABAK_1\'
            ORDER BY k.id,m.nomor_partai,ir.sudut';
    $st=$pdo->prepare($sql); $st->execute([RE64_EVENT]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $id=(int)$row['match_id'];
        if (!isset($randori[$id])) {
            $randori[$id]=['base'=>$row,'sudut'=>[]];
        }
        if (in_array($row['sudut'], ['merah','putih'], true)) {
            $randori[$id]['sudut'][$row['sudut']]=$row;
        }
    }
    $stats['randori_partai']=count($randori);
    foreach ($randori as $m) if (count($m['sudut']) === 2) $stats['randori_lengkap']++;

    // Nilai Embu B64B adalah per entri, belum dibedakan per babak.
    // Tampilkan 1-5 nilai mentah tanpa merangking atau menghitung total resmi.
    $sql='SELECT p.id AS pendaftaran_id,k.nama_kelas,k.id AS kelas_id,
                 p.nama_tim,c.nama_kontingen,
                 i.nomor_juri,i.nilai,i.updated_at
          FROM '.RE64_DB.'.mk_event_pendaftaran p
          JOIN '.RE64_DB.'.mk_event_kelas k ON k.id=p.kelas_id AND k.event_id=p.event_id
          JOIN '.RE64_DB.'.mk_event_kontingen c ON c.id=p.kontingen_id AND c.event_id=p.event_id
          LEFT JOIN '.RE64_DB.'.mk_event_embu_input i ON i.pendaftaran_id=p.id AND i.event_id=p.event_id AND i.kelas_id=p.kelas_id
          WHERE p.event_id=? AND p.is_active=1 AND k.jenis=\'embu\' AND k.is_active=1
            AND c.is_active=1 AND p.status_verifikasi<>\'ditolak\'
          ORDER BY k.id,p.id,i.nomor_juri';
    $st=$pdo->prepare($sql); $st->execute([RE64_EVENT]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $id=(int)$row['pendaftaran_id'];
        if (!isset($embu[$id])) $embu[$id]=['base'=>$row,'juri'=>[]];
        $j=(int)$row['nomor_juri'];
        if ($j>=1 && $j<=5 && $row['nilai'] !== null) $embu[$id]['juri'][$j]=$row['nilai'];
    }
    $stats['embu_entri']=count($embu);
    foreach ($embu as $entry) if (count($entry['juri']) > 0) $stats['embu_isi']++;
} catch (Throwable $e) {
    error_log('[MassKenshi B64C] '.$e->getMessage());
    $error='Rekap belum dapat ditampilkan: '.$e->getMessage();
}
?>
<!doctype html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>MassKenshi V6 - Rekap Penilaian Event</title>
<style>
:root{color-scheme:dark}*{box-sizing:border-box}body{margin:0;background:#09111e;color:#eff6ff;font:15px system-ui,Arial,sans-serif;padding:22px}main{max-width:1250px;margin:auto}a{color:#42e1cd}h1{margin:14px 0 6px;font-size:30px}.sub{color:#a8bed7}.panel{background:#19283e;border:1px solid #37506c;padding:22px;margin:18px 0;border-radius:15px}.grid{display:grid;grid-template-columns:repeat(4,1fr);gap:12px}.metric{background:#101e31;border-radius:10px;padding:15px}.metric strong{display:block;font-size:26px}.metric span,small{color:#acc2de}.table-wrap{overflow-x:auto}table{border-collapse:collapse;width:100%;min-width:690px}th,td{padding:12px;border-bottom:1px solid #38506a;text-align:left;vertical-align:top}th{color:#add9ec}.tag{display:inline-block;border:1px solid #66809c;border-radius:14px;padding:4px 9px;font-size:12px}.ok{color:#49e9af}.warn{color:#ffd074}.err{color:#ff899d}.score{font-variant-numeric:tabular-nums}.btn{background:#176d71;color:white;border:0;border-radius:10px;padding:10px 15px;cursor:pointer}.note{line-height:1.6;color:#ffcf81}@media(max-width:720px){.grid{grid-template-columns:repeat(2,1fr)}body{padding:12px}.panel{padding:15px}}@media print{body{background:#fff;color:#000}.panel,.metric{background:#fff;color:#000;border-color:#aaa}a,.btn,.no-print{display:none}small,.sub,.note,.warn,.ok{color:#333}th{color:#111}@page{size:A4 landscape;margin:12mm}}
</style></head><body><main>
<p class="no-print"><a href="dashboard_event_v6.php">← Dashboard Admin Event</a></p>
<h1>Rekap Input Penilaian</h1><p class="sub">MassKenshi V6 · B6.4C · Staging Event 2 · Read Only</p>
<section class="panel"><h2>SIMULASI MASSKENSHI 2027</h2><p class="note"><strong>Ini belum hasil resmi.</strong> Randori menampilkan jumlah kejadian per sudut (bukan skor akhir). Embu menampilkan nilai mentah per juri (bukan nilai akhir per babak). Tidak ada pemenang, peringkat, medali, atau pengesahan otomatis.</p></section>
<?php if ($error !== ''): ?><section class="panel err"><?=rh64($error)?></section><?php else: ?>
<div class="grid"><div class="metric"><strong><?=$stats['randori_partai']?></strong><span>Partai Randori</span></div><div class="metric"><strong><?=$stats['randori_lengkap']?></strong><span>2 sudut tercatat</span></div><div class="metric"><strong><?=$stats['embu_entri']?></strong><span>Entri Embu</span></div><div class="metric"><strong><?=$stats['embu_isi']?></strong><span>Entri dengan nilai</span></div></div>
<section class="panel"><h2>Randori — catatan kejadian per sudut</h2><div class="table-wrap"><table><thead><tr><th>Kelas / Partai</th><th>Sudut</th><th>Waza-ari</th><th>Yusei Kachi</th><th>Ippon</th><th>Batsu +5</th><th>Batsu +10</th><th>Status input</th></tr></thead><tbody>
<?php foreach ($randori as $match): $b=$match['base']; foreach (['merah','putih'] as $sudut): $r=$match['sudut'][$sudut]??null; ?>
<tr><td><strong><?=rh64($b['nama_kelas'])?></strong><br><small><?=rh64($b['kode_partai'])?></small><br><small><?=rh64(($b['tim_merah'] ?: 'Entri #'.$b['peserta_merah']).' vs '.($b['tim_putih'] ?: 'Entri #'.$b['peserta_putih']))?></small></td><td><?=ucfirst($sudut)?></td>
<?php foreach (['waza_ari_count','yusei_kachi_count','ippon_count','batsu_5_count','batsu_10_count'] as $field): ?><td class="score"><?=($r!==null)?(int)$r[$field]:'—'?></td><?php endforeach; ?>
<td><span class="tag <?=($r!==null)?'ok':'warn'?>"><?=($r!==null)?'Tercatat':'Belum diinput'?></span></td></tr>
<?php endforeach; endforeach; ?>
<?php if (!$randori): ?><tr><td colspan="8" class="warn">Belum ada partai Randori babak pertama dari Drawing Single Elimination final. BYE tidak ditampilkan.</td></tr><?php endif; ?>
</tbody></table></div><p class="no-print"><a href="input_randori_event_b64a.php">Buka Input Randori</a></p></section>
<section class="panel"><h2>Embu — nilai mentah Juri 1–5</h2><div class="table-wrap"><table><thead><tr><th>Kelas</th><th>Entri / Kontingen</th><th>Juri 1</th><th>Juri 2</th><th>Juri 3</th><th>Juri 4</th><th>Juri 5</th><th>Terisi</th></tr></thead><tbody>
<?php foreach ($embu as $entry): $b=$entry['base']; $values=$entry['juri']; ?><tr><td><?=rh64($b['nama_kelas'])?></td><td><?=rh64(($b['nama_tim'] ?: 'Entri #'.$b['pendaftaran_id']).' — '.$b['nama_kontingen'])?></td>
<?php for($j=1;$j<=5;$j++):?><td class="score"><?=array_key_exists($j,$values)?rh64($values[$j]):'—'?></td><?php endfor; ?><td><span class="tag <?=count($values)===5?'ok':'warn'?>"><?=count($values)?> / 5</span></td></tr><?php endforeach; ?>
<?php if (!$embu): ?><tr><td colspan="8" class="warn">Belum ada entri Embu aktif.</td></tr><?php endif; ?>
</tbody></table></div><p class="no-print"><a href="input_embu_event_b64b.php">Buka Input Embu</a></p><p class="note">Jumlah juri yang tercatat bukan penentu sahnya nilai. Nilai Embu pada B6.4B belum dikaitkan dengan babak atau partai, sehingga tidak boleh digunakan untuk menentukan juara.</p></section>
<?php endif; ?>
<section class="panel"><h2>Langkah Operasional</h2><p>Gunakan halaman ini untuk memantau kelengkapan input saja. Sistem pengesahan hasil, tie-break, penerusan pemenang, dan hasil resmi akan dihubungkan setelah model pertandingan multi-event sesuai dengan modul lama.</p><button class="btn no-print" onclick="window.print()">Cetak Rekap Input</button><p class="note">Data PORPROV 2026 tidak dibaca atau diubah oleh halaman ini.</p></section>
</main></body></html>
