<?php
/** MASSKENSHI P2 - AUDIT INTEGRITAS HASIL (READ ONLY)
 * Tidak mengubah database, skor, hasil, bagan, atau medali.
 */
if (session_status() === PHP_SESSION_NONE) session_start();
if (empty($_SESSION['admin_logged_in'])) { header('Location: login_admin.php'); exit; }
require_once __DIR__ . '/config.php';
header('Cache-Control: private, no-store');
function ah($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
$checks = [];
function auditQuery($pdo, &$checks, $key, $title, $sql, $detail) {
    try {
        $stmt=$pdo->query($sql);
        $rows=$stmt->fetchAll(PDO::FETCH_ASSOC);
        $checks[]=['key'=>$key,'title'=>$title,'detail'=>$detail,'rows'=>$rows,'error'=>null];
    } catch (Throwable $e) {
        $checks[]=['key'=>$key,'title'=>$title,'detail'=>$detail,'rows'=>[],'error'=>'Pemeriksaan tidak tersedia untuk skema ini: '.$e->getMessage()];
    }
}
auditQuery($pdo,$checks,'R1','Randori: skor bagan tanpa outcome final',
"SELECT ls.kelas_id, ls.match_id, ls.skor_merah, ls.skor_putih, mk.nama_kategori
 FROM log_skor_bagan ls
 LEFT JOIN master_kelas mk ON mk.id=ls.kelas_id
 WHERE LOWER(TRIM(COALESCE(mk.jenis_lomba,'')))='randori'
 AND (COALESCE(ls.skor_merah,0)<>0 OR COALESCE(ls.skor_putih,0)<>0)
 AND NOT EXISTS (SELECT 1 FROM randori_match_outcome o WHERE o.kelas_id=ls.kelas_id AND o.match_id=ls.match_id AND o.is_final=1)
 ORDER BY ls.kelas_id,ls.match_id LIMIT 300",
'Skor tercatat di bagan, tetapi tidak ditemukan hasil Randori dengan is_final=1 untuk kelas dan game tersebut. Periksa termasuk kemungkinan hasil BYE/DQ.');
auditQuery($pdo,$checks,'R2','Randori: final tanpa pemenang sah',
"SELECT o.kelas_id,o.rundown_id,o.match_id,o.court_id,o.winner_sudut,o.is_final,o.finalized_at
 FROM randori_match_outcome o WHERE o.is_final=1
 AND (LOWER(TRIM(COALESCE(o.winner_sudut,''))) NOT IN ('merah','putih') OR o.finalized_at IS NULL)
 ORDER BY o.kelas_id,o.match_id LIMIT 300",
'Outcome bertanda final tetapi sudut pemenang tidak valid atau tidak memiliki waktu finalisasi.');
auditQuery($pdo,$checks,'R3','Randori: hasil resmi tidak cocok dengan rundown',
"SELECT o.kelas_id,o.rundown_id,o.match_id,o.court_id,rd.master_kelas_id,rd.keterangan_partai,rd.court
 FROM randori_match_outcome o LEFT JOIN rundown_detail rd ON rd.id=o.rundown_id
 WHERE o.is_final=1 AND (rd.id IS NULL OR rd.master_kelas_id<>o.kelas_id)
 ORDER BY o.kelas_id,o.match_id LIMIT 300",
'Rundown hasil final tidak ada, atau kelas di hasil final berbeda dari kelas pada rundown.');
auditQuery($pdo,$checks,'R4','Randori: lebih dari satu final untuk game yang sama',
"SELECT kelas_id,match_id,COUNT(*) AS jumlah_final,GROUP_CONCAT(id ORDER BY id SEPARATOR ', ') AS outcome_ids
 FROM randori_match_outcome WHERE is_final=1 GROUP BY kelas_id,match_id HAVING COUNT(*)>1 ORDER BY jumlah_final DESC LIMIT 300",
'Dua atau lebih outcome final pada pasangan kelas dan match yang sama berpotensi membuat sumber hasil ambigu.');
auditQuery($pdo,$checks,'E1','Embu: hasil berpemenang tanpa nilai sudut disahkan lengkap',
"SELECT he.id AS hasil_id,he.kelas_id,he.peserta_id,he.pemenang,rd.court,rd.keterangan_partai
 FROM hasil_embu he INNER JOIN rundown_detail rd ON rd.id=he.peserta_id
 WHERE LOWER(TRIM(COALESCE(he.pemenang,''))) IN ('merah','putih')
 AND (SELECT COUNT(DISTINCT LOWER(TRIM(p.sudut))) FROM penilaian_embu_disahkan p WHERE p.peserta_id=he.peserta_id AND LOWER(TRIM(p.sudut)) IN ('merah','putih'))<2
 AND TRIM(COALESCE(rd.atlet_merah,'')) NOT LIKE '%BYE%'
 AND TRIM(COALESCE(rd.atlet_putih,'')) NOT LIKE '%BYE%'
 ORDER BY he.kelas_id,he.peserta_id LIMIT 300",
'Hasil Embu menyebut pemenang, tetapi tidak terdapat dua sudut nilai final. Periksa histori serta prosedur koreksi penilaian.');
auditQuery($pdo,$checks,'E2','Embu: lebih dari satu hasil per partai',
"SELECT kelas_id,peserta_id,COUNT(*) AS jumlah_hasil,GROUP_CONCAT(id ORDER BY id SEPARATOR ', ') AS hasil_ids
 FROM hasil_embu GROUP BY kelas_id,peserta_id HAVING COUNT(*)>1 ORDER BY jumlah_hasil DESC LIMIT 300",
'Bisa merupakan histori koreksi yang sah; periksa apakah hanya hasil terakhir yang dipakai sebagai sumber resmi.');
auditQuery($pdo,$checks,'S1','Jadwal: pertandingan lewat pukul 15.00',
"SELECT id,master_kelas_id,nama_kategori,court,hari,keterangan_partai,waktu_mulai_rencana,waktu_selesai_rencana
 FROM rundown_detail WHERE waktu_mulai_rencana>'15:00' OR waktu_selesai_rencana>'15:00'
 ORDER BY hari,court,waktu_mulai_rencana LIMIT 300",
'Peringatan jadwal berdasarkan batas contoh 15.00; sesuaikan dengan jam resmi event sebelum memutuskan ada pelanggaran.');
$total=0; foreach($checks as $c) $total+=count($c['rows']);
?><!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Audit Integritas Hasil | MassKenshi</title><style>
*{box-sizing:border-box}body{font:15px/1.5 system-ui,Arial;background:#f4f6fa;color:#182334;margin:0}.wrap{max-width:1280px;margin:30px auto;padding:0 18px}h1{margin:0 0 4px;font-size:27px}h2{font-size:18px;margin:0}.intro{color:#516076}.stat{display:flex;gap:12px;flex-wrap:wrap;margin:20px 0}.pill{background:white;border:1px solid #d9e1e9;border-radius:13px;padding:13px 18px}.alert{border-left:4px solid #a65100;background:#fff7e6;padding:14px;margin-bottom:18px;border-radius:8px}.panel{background:#fff;border:1px solid #dce3ea;border-radius:15px;margin:16px 0;overflow:hidden}.head{padding:17px 19px;display:flex;align-items:center;justify-content:space-between;gap:12px}.desc{color:#506176;margin:0 19px 14px}.count{border-radius:999px;background:#ebedf0;padding:4px 11px;font-weight:700}.bad{background:#fff0df;color:#9d3900}.tablewrap{overflow:auto;max-height:440px}table{border-collapse:collapse;width:100%;font-size:13px}th,td{padding:9px 10px;text-align:left;border-top:1px solid #e9edf2;white-space:nowrap}th{background:#f6f8fb}button{border:1px solid #c6d0da;background:white;border-radius:8px;padding:9px 14px;cursor:pointer}.small{font-size:12px;color:#667085}.error{color:#a32020;padding:0 19px 15px;overflow-wrap:anywhere}@media print{button{display:none}.tablewrap{max-height:none}}
</style></head><body><main class="wrap"><h1>Audit Integritas Hasil MassKenshi</h1><p class="intro">Pemeriksaan baca-saja terhadap database yang sedang terhubung • <?=ah(date('d-m-Y H:i:s'))?></p><div class="alert"><b>Tidak ada perubahan data.</b> Temuan adalah indikator untuk diperiksa, bukan vonis hasil pertandingan salah. Nilai resmi tetap harus diverifikasi panitia.</div><div class="stat"><div class="pill"><b><?=count($checks)?></b> pemeriksaan</div><div class="pill"><b><?=$total?></b> baris perlu telaah</div><div class="pill"><b>0</b> data dimodifikasi</div></div><button type="button" onclick="window.print()">Cetak / Simpan PDF</button> <button type="button" onclick="location.reload()">Perbarui Audit</button>
<?php foreach($checks as $c): ?><section class="panel"><div class="head"><h2><?=ah($c['key'])?> — <?=ah($c['title'])?></h2><span class="count <?=count($c['rows'])?'bad':''?>"><?=count($c['rows'])?> temuan</span></div><p class="desc"><?=ah($c['detail'])?></p>
<?php if($c['error']):?><p class="error"><?=ah($c['error'])?></p><?php elseif($c['rows']):?><div class="tablewrap"><table><thead><tr><?php foreach(array_keys($c['rows'][0]) as $column):?><th><?=ah($column)?></th><?php endforeach;?></tr></thead><tbody><?php foreach($c['rows'] as $r):?><tr><?php foreach($r as $v):?><td><?=ah($v)?></td><?php endforeach;?></tr><?php endforeach;?></tbody></table></div><?php else:?><p class="desc">Tidak ditemukan anomali dengan aturan pemeriksaan ini.</p><?php endif;?></section><?php endforeach;?><p class="small">MassKenshi P2 · Hanya SELECT · Tidak melakukan DELETE, UPDATE, INSERT maupun sinkronisasi medali. Batas keluaran masing-masing pemeriksaan: 300 baris.</p></main></body></html>
