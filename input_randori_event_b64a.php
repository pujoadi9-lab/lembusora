<?php
/** MassKenshi V6 B6.4A - Input kejadian Randori (DRAFT, staging event 2).
 * Tidak memutuskan pemenang, tidak mengubah match/drawing legacy.
 */
require_once __DIR__.'/auth_event.php';
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
const MK64_EVENT=2;
const MK64_DB='perkemij_masskenshi_staging';
function h64($v):string{return htmlspecialchars((string)($v??''),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
if (!isset($pdo) || !($pdo instanceof PDO) || (int)($mkEventId??0)!==MK64_EVENT || ($mkEventUser['role']??'')!=='admin_event' || (int)($_SESSION['mke_user_id']??0)<1) {http_response_code(403);exit('Akses Admin Event simulasi diperlukan.');}
$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$adminId=(int)$_SESSION['mke_user_id'];
if(empty($_SESSION['mk64_csrf']))$_SESSION['mk64_csrf']=bin2hex(random_bytes(32));
$columns=['waza_ari_count','yusei_kachi_count','ippon_count','batsu_5_count','batsu_10_count'];
$labels=['Waza-ari','Yusei Kachi','Ippon','Batsu +5','Batsu +10'];
$error='';$notice='';$matches=[];$saved=[];
$matchSql="SELECT m.id AS match_id,m.drawing_run_id,m.kode_partai,m.status AS match_status, k.nama_kelas,k.jenis,pa.id AS merah_id,pb.id AS putih_id,pa.nama_tim AS merah_tim,pb.nama_tim AS putih_tim, ca.nama_kontingen AS merah_kontingen,cb.nama_kontingen AS putih_kontingen
FROM ".MK64_DB.".mk_event_drawing_matches m
JOIN ".MK64_DB.".mk_event_drawing_runs r ON r.id=m.drawing_run_id
JOIN ".MK64_DB.".mk_event_kelas k ON k.id=r.kelas_id AND k.event_id=r.event_id
JOIN ".MK64_DB.".mk_event_drawing_slots a ON a.id=m.slot_merah_id AND a.drawing_run_id=r.id AND a.is_bye=0
JOIN ".MK64_DB.".mk_event_drawing_slots b ON b.id=m.slot_putih_id AND b.drawing_run_id=r.id AND b.is_bye=0
JOIN ".MK64_DB.".mk_event_pendaftaran pa ON pa.id=a.pendaftaran_id AND pa.event_id=r.event_id AND pa.kelas_id=r.kelas_id AND pa.is_active=1
JOIN ".MK64_DB.".mk_event_pendaftaran pb ON pb.id=b.pendaftaran_id AND pb.event_id=r.event_id AND pb.kelas_id=r.kelas_id AND pb.is_active=1
JOIN ".MK64_DB.".mk_event_kontingen ca ON ca.id=pa.kontingen_id AND ca.event_id=pa.event_id
JOIN ".MK64_DB.".mk_event_kontingen cb ON cb.id=pb.kontingen_id AND cb.event_id=pb.event_id
WHERE r.event_id=? AND r.status='final' AND r.format_bagan='single_elimination' AND m.babak='BABAK_1' AND k.jenis='randori' AND m.status='menunggu'";
try {
 $st=$pdo->prepare("SELECT id FROM ".MK64_DB.".mk_events WHERE id=? AND status='persiapan' AND nama='SIMULASI MASSKENSHI 2027'");$st->execute([MK64_EVENT]);if(!$st->fetchColumn())throw new RuntimeException('Event staging simulasi tidak cocok.');
 if($_SERVER['REQUEST_METHOD']==='POST'){
  if(!hash_equals((string)$_SESSION['mk64_csrf'],(string)($_POST['csrf']??'')))throw new RuntimeException('Token keamanan tidak valid.');
  $matchId=filter_var($_POST['match_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
  $sudut=(string)($_POST['sudut']??'');
  if(!$matchId||!in_array($sudut,['merah','putih'],true))throw new RuntimeException('Partai atau sudut tidak valid.');
  $values=[];
  foreach($columns as $key){
   $raw=$_POST[$key]??null;
   if(!is_string($raw)||!preg_match('/^\d{1,3}$/D',$raw)||(int)$raw>99)throw new RuntimeException('Jumlah '.$key.' harus 0–99.');
   $values[$key]=(int)$raw;
  }
  $catatan=trim((string)($_POST['catatan']??''));
  if(mb_strlen($catatan,'UTF-8')>500)throw new RuntimeException('Catatan maksimal 500 karakter.');
  $pdo->beginTransaction();
  $st=$pdo->prepare("SELECT id FROM ".MK64_DB.".mk_events WHERE id=? AND status='persiapan' FOR UPDATE");$st->execute([MK64_EVENT]);if(!$st->fetchColumn())throw new RuntimeException('Event tidak siap.');
  $st=$pdo->prepare($matchSql." AND m.id=? FOR UPDATE");$st->execute([MK64_EVENT,$matchId]);$m=$st->fetch(PDO::FETCH_ASSOC);
  if(!$m)throw new RuntimeException('Partai Randori tidak termasuk Drawing final Event 2.');
  $st=$pdo->prepare("SELECT * FROM ".MK64_DB.".mk_event_randori_input WHERE match_id=? AND event_id=? AND sudut=? FOR UPDATE");$st->execute([$matchId,MK64_EVENT,$sudut]);$old=$st->fetch(PDO::FETCH_ASSOC)?:null;
  $payload=array_merge($values,['catatan'=>$catatan]);
  $st=$pdo->prepare("INSERT INTO ".MK64_DB.".mk_event_randori_input (event_id,drawing_run_id,match_id,sudut,waza_ari_count,yusei_kachi_count,ippon_count,batsu_5_count,batsu_10_count,catatan,diubah_oleh) VALUES (?,?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE waza_ari_count=VALUES(waza_ari_count),yusei_kachi_count=VALUES(yusei_kachi_count),ippon_count=VALUES(ippon_count),batsu_5_count=VALUES(batsu_5_count),batsu_10_count=VALUES(batsu_10_count),catatan=VALUES(catatan),diubah_oleh=VALUES(diubah_oleh)");
  $st->execute([MK64_EVENT,(int)$m['drawing_run_id'],$matchId,$sudut,$values['waza_ari_count'],$values['yusei_kachi_count'],$values['ippon_count'],$values['batsu_5_count'],$values['batsu_10_count'],$catatan,$adminId]);
  $before=$old?json_encode(array_intersect_key($old,array_flip(array_merge($columns,['catatan']))),JSON_UNESCAPED_UNICODE):null;
  $after=json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
  $st=$pdo->prepare("INSERT INTO ".MK64_DB.".mk_event_randori_input_log (event_id,match_id,sudut,sebelum_json,sesudah_json,diubah_oleh) VALUES (?,?,?,?,?,?)");$st->execute([MK64_EVENT,$matchId,$sudut,$before,$after,$adminId]);
  $pdo->commit();$_SESSION['mk64_notice']='Input kejadian sudut '.strtoupper($sudut).' tersimpan sebagai data DRAFT.';
  header('Location: '.basename(__FILE__),true,303);exit;
 }
 if(!empty($_SESSION['mk64_notice'])){$notice=(string)$_SESSION['mk64_notice'];unset($_SESSION['mk64_notice']);}
 $st=$pdo->prepare($matchSql.' ORDER BY k.nama_kelas,m.nomor_partai');$st->execute([MK64_EVENT]);$matches=$st->fetchAll(PDO::FETCH_ASSOC);
 $st=$pdo->prepare("SELECT i.* FROM ".MK64_DB.".mk_event_randori_input i JOIN ".MK64_DB.".mk_event_drawing_matches m ON m.id=i.match_id AND m.drawing_run_id=i.drawing_run_id JOIN ".MK64_DB.".mk_event_drawing_runs r ON r.id=i.drawing_run_id AND r.event_id=i.event_id WHERE i.event_id=? ORDER BY i.match_id,i.sudut");$st->execute([MK64_EVENT]);foreach($st->fetchAll(PDO::FETCH_ASSOC) as $v){$saved[(int)$v['match_id']][$v['sudut']]=$v;}
} catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();error_log('[MassKenshi B64A] '.$e->getMessage());$error='Operasi gagal: '.$e->getMessage();}
?>
<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>MassKenshi V6 - Input Randori</title>
<style>*{box-sizing:border-box}body{margin:0;background:#0a1120;color:#eff6ff;font:15px Arial,sans-serif;padding:24px 14px}main{max-width:1200px;margin:auto}a{color:#46e0cb}.panel{background:#18263b;border:1px solid #354965;border-radius:16px;padding:22px;margin:17px 0}h1{font-size:30px}h2{font-size:19px}.muted{color:#afc3dd}.warn{color:#ffcd78}.ok{color:#55e0af}.err{color:#ff8b91}.sides{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}.side{background:#102037;border:1px solid #38506d;border-radius:12px;padding:17px}.side.merah{border-top:4px solid #e34f67}.side.putih{border-top:4px solid #d8e6fb}.fields{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px}label{display:block;font-size:13px;margin:10px 0}input,textarea{display:block;width:100%;margin-top:6px;background:#0c1728;color:#fff;border:1px solid #526783;border-radius:8px;padding:10px;font:inherit}button{background:#138d7c;border:0;border-radius:9px;padding:12px 18px;color:#fff;font-weight:bold;cursor:pointer}button:hover{background:#0b7568}@media(max-width:760px){.sides,.fields{grid-template-columns:1fr}}@media print{button,form,a{display:none!important}}</style></head><body><main>
<p><a href="dashboard_event_v6.php">← Dashboard Admin Event</a></p>
<h1>Input Kejadian Randori</h1><p class="muted">MassKenshi V6 · B6.4A · Staging Event 2</p>
<section class="panel"><h2>SIMULASI MASSKENSHI 2027</h2><p class="warn">Tahap ini hanya mencatat JUMLAH kejadian per sudut. Belum menghitung keputusan resmi, menetapkan pemenang, mengubah status partai, atau meneruskan hasil ke bagan. Nilai/konversi dan pengesahan tetap mengikuti aturan pertandingan yang perlu diadaptasi dari modul lama.</p></section>
<?php if($notice):?><div class="panel ok"><?=h64($notice)?></div><?php endif;?>
<?php if($error):?><div class="panel err"><?=h64($error)?></div><?php endif;?>
<?php foreach($matches as $m):$mid=(int)$m['match_id'];?>
<section class="panel"><h2><?=h64($m['nama_kelas'])?> · <?=h64($m['kode_partai'])?></h2>
<div class="sides">
<?php foreach(['merah','putih'] as $side):$v=$saved[$mid][$side]??[];$title=$side==='merah'?$m['merah_tim']:$m['putih_tim'];$kontingen=$side==='merah'?$m['merah_kontingen']:$m['putih_kontingen'];?>
<div class="side <?=h64($side)?>"><h3><?=strtoupper(h64($side))?> · <?=h64($title ?: 'Peserta')?> </h3><p class="muted"><?=h64($kontingen)?></p>
<form method="post"><input type="hidden" name="csrf" value="<?=h64($_SESSION['mk64_csrf'])?>"><input type="hidden" name="match_id" value="<?=$mid?>"><input type="hidden" name="sudut" value="<?=h64($side)?>">
<div class="fields"><?php foreach($columns as $i=>$col):?><label><?=h64($labels[$i])?><input type="number" name="<?=h64($col)?>" value="<?= (int)($v[$col]??0)?>" min="0" max="99" step="1" required></label><?php endforeach;?></div>
<label>Catatan<textarea name="catatan" rows="2" maxlength="500"><?=h64($v['catatan']??'')?></textarea></label>
<button type="submit">Simpan <?=strtoupper(h64($side))?></button>
<?php if($v):?><p class="muted">Terakhir diperbarui: <?=h64($v['updated_at'])?> · Admin #<?= (int)$v['diubah_oleh']?></p><?php endif;?></form></div>
<?php endforeach;?></div></section>
<?php endforeach;?>
<?php if(!$matches && !$error):?><section class="panel warn">Belum ada partai Randori babak pertama dari Drawing Single Elimination yang berstatus final dan siap diinput. Partai BYE tidak ditampilkan.</section><?php endif;?>
<section class="panel"><h2>Pengamanan</h2><p>File ini menggunakan akun Admin Event dan database staging, mencatat setiap perubahan dalam riwayat, serta tidak menyentuh tabel penilaian PORPROV 2026. Ini bukan portal Juri/Wasit dan belum menerima skor dari perangkat juri.</p></section>
</main></body></html>
