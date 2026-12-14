<?php
/**
 * MassKenshi V6 B6.4B - Input nilai mentah per juri Embu.
 * HANYA SIMULASI EVENT 2 DI DATABASE STAGING.
 * Tidak mengubah legacy, Drawing, hasil resmi, atau ranking.
 * Data per pendaftaran; belum terhubung ke pertandingan/babak.
 */
require_once __DIR__ . '/auth_event.php';
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
const EM64_DB = 'perkemij_masskenshi_staging';
const EM64_EVENT = 2;
function emh($v): string {return htmlspecialchars((string)($v ?? ''), ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8');}
if (!isset($pdo) || !($pdo instanceof PDO) || (int)($mkEventId ?? 0) !== EM64_EVENT || ($mkEventUser['role'] ?? '') !== 'admin_event' || (int)($_SESSION['mke_user_id'] ?? 0) < 1) {
 http_response_code(403); exit('Akses Admin Event simulasi diperlukan.');
}
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$adminId = (int)$_SESSION['mke_user_id'];
if (empty($_SESSION['b64b_csrf'])) $_SESSION['b64b_csrf'] = bin2hex(random_bytes(32));
$error = ''; $success = ''; $entries = []; $saved = []; $history = [];
$entrySql = 'SELECT p.id AS pendaftaran_id,p.kelas_id,p.nama_tim,p.nomor_peserta,p.kontingen_id,k.nama_kelas,k.jenis,k.is_active AS kelas_aktif,c.nama_kontingen,
 (SELECT COUNT(*) FROM '.EM64_DB.'.mk_event_pendaftaran_anggota a WHERE a.pendaftaran_id=p.id AND a.event_id=p.event_id AND a.kontingen_id=p.kontingen_id) AS jumlah_anggota,
 cfg.jumlah_peserta AS anggota_wajib
 FROM '.EM64_DB.'.mk_event_pendaftaran p
 JOIN '.EM64_DB.'.mk_event_kelas k ON k.id=p.kelas_id AND k.event_id=p.event_id
 JOIN '.EM64_DB.'.mk_event_kontingen c ON c.id=p.kontingen_id AND c.event_id=p.event_id
 LEFT JOIN '.EM64_DB.'.mk_event_kelas_config cfg ON cfg.kelas_id=k.id
 WHERE p.event_id=? AND p.is_active=1 AND p.status_verifikasi <> \'ditolak\' AND c.is_active=1 AND k.jenis=\'embu\' AND k.is_active=1';
try {
 $st=$pdo->prepare('SELECT nama FROM '.EM64_DB.'.mk_events WHERE id=? AND status=\'persiapan\'');
 $st->execute([EM64_EVENT]);
 if ((string)$st->fetchColumn() !== 'SIMULASI MASSKENSHI 2027') throw new RuntimeException('Event simulasi staging belum siap.');
 if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
  if (!hash_equals((string)$_SESSION['b64b_csrf'],(string)($_POST['csrf']??''))) throw new RuntimeException('Token keamanan tidak valid.');
  $entryId=filter_var($_POST['pendaftaran_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
  $juri=filter_var($_POST['nomor_juri']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>5]]);
  $raw=trim((string)($_POST['nilai']??''));
  $comment=trim((string)($_POST['catatan']??''));
  if (!$entryId || !$juri || !preg_match('/^(?:\d{1,2}(?:\.\d{1,2})?|100(?:\.0{1,2})?)$/D',$raw)) throw new RuntimeException('Isi nilai 0-100 (maksimal dua desimal), nomor juri 1-5, dan pendaftaran yang valid.');
  if (mb_strlen($comment, 'UTF-8')>500) throw new RuntimeException('Catatan maksimal 500 karakter.');
  $pdo->beginTransaction();
  $st=$pdo->prepare('SELECT id FROM '.EM64_DB.'.mk_events WHERE id=? AND status=\'persiapan\' FOR UPDATE');
  $st->execute([EM64_EVENT]); if (!$st->fetchColumn()) throw new RuntimeException('Event sudah tidak dalam persiapan.');
  $st=$pdo->prepare($entrySql.' AND p.id=? FOR UPDATE');
  $st->execute([EM64_EVENT,$entryId]);$entry=$st->fetch(PDO::FETCH_ASSOC);
  if (!$entry) throw new RuntimeException('Entri Embu tidak tersedia di event simulasi ini.');
  if ((int)$entry['anggota_wajib']<1 || (int)$entry['jumlah_anggota'] !== (int)$entry['anggota_wajib']) throw new RuntimeException('Anggota entri Embu belum lengkap.');
  $st=$pdo->prepare('SELECT COUNT(*) FROM '.EM64_DB.'.mk_event_pendaftaran_anggota a JOIN '.EM64_DB.'.mk_event_atlet t ON t.id=a.atlet_id AND t.event_id=a.event_id AND t.kontingen_id=a.kontingen_id WHERE a.pendaftaran_id=? AND a.event_id=? AND t.is_active=1');
  $st->execute([$entryId,EM64_EVENT]);
  if ((int)$st->fetchColumn() !== (int)$entry['anggota_wajib']) throw new RuntimeException('Ada atlet dalam entri yang tidak aktif.');
  $st=$pdo->prepare('SELECT nilai,catatan FROM '.EM64_DB.'.mk_event_embu_input WHERE event_id=? AND kelas_id=? AND pendaftaran_id=? AND nomor_juri=? FOR UPDATE');
  $st->execute([EM64_EVENT,(int)$entry['kelas_id'],$entryId,$juri]);$before=$st->fetch(PDO::FETCH_ASSOC)?:null;
  $st=$pdo->prepare('INSERT INTO '.EM64_DB.'.mk_event_embu_input(event_id,kelas_id,pendaftaran_id,nomor_juri,nilai,catatan,diubah_oleh) VALUES(?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE nilai=VALUES(nilai),catatan=VALUES(catatan),diubah_oleh=VALUES(diubah_oleh)');
  $st->execute([EM64_EVENT,(int)$entry['kelas_id'],$entryId,$juri,$raw,$comment,$adminId]);
  $after=['nilai'=>number_format((float)$raw,2,'.',''),'catatan'=>$comment];
  $st=$pdo->prepare('INSERT INTO '.EM64_DB.'.mk_event_embu_input_log(event_id,kelas_id,pendaftaran_id,nomor_juri,sebelum_json,sesudah_json,diubah_oleh) VALUES(?,?,?,?,?,?,?)');
  $st->execute([EM64_EVENT,(int)$entry['kelas_id'],$entryId,$juri,$before?json_encode($before,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR):null,json_encode($after,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$adminId]);
  $pdo->commit();$_SESSION['b64b_notice']='Nilai mentah Juri '.$juri.' berhasil disimpan untuk Entri #'.$entryId.'.';
  header('Location: '.basename(__FILE__),true,303);exit;
 }
 if (isset($_SESSION['b64b_notice'])) {$success=(string)$_SESSION['b64b_notice'];unset($_SESSION['b64b_notice']);}
 $st=$pdo->prepare($entrySql.' ORDER BY k.nama_kelas,p.id');$st->execute([EM64_EVENT]);$entries=$st->fetchAll(PDO::FETCH_ASSOC);
 $st=$pdo->prepare('SELECT a.pendaftaran_id,t.nama_lengkap FROM '.EM64_DB.'.mk_event_pendaftaran_anggota a JOIN '.EM64_DB.'.mk_event_pendaftaran p ON p.id=a.pendaftaran_id AND p.event_id=a.event_id AND p.kontingen_id=a.kontingen_id JOIN '.EM64_DB.'.mk_event_atlet t ON t.id=a.atlet_id AND t.event_id=a.event_id AND t.kontingen_id=a.kontingen_id WHERE p.event_id=? ORDER BY a.pendaftaran_id,a.urutan');$st->execute([EM64_EVENT]);$athletes=[];foreach($st->fetchAll(PDO::FETCH_ASSOC) as $r)$athletes[(int)$r['pendaftaran_id']][]=$r['nama_lengkap'];
 foreach($entries as &$entry){$id=(int)$entry['pendaftaran_id'];$entry['display']=implode(' & ',$athletes[$id]??[]) ?: ($entry['nama_tim']?:'Entri #'.$id);}unset($entry);
 $st=$pdo->prepare('SELECT i.* FROM '.EM64_DB.'.mk_event_embu_input i JOIN '.EM64_DB.'.mk_event_pendaftaran p ON p.id=i.pendaftaran_id AND p.event_id=i.event_id AND p.kelas_id=i.kelas_id WHERE i.event_id=? ORDER BY i.pendaftaran_id,i.nomor_juri');$st->execute([EM64_EVENT]);foreach($st->fetchAll(PDO::FETCH_ASSOC) as $r)$saved[(int)$r['pendaftaran_id']][(int)$r['nomor_juri']]=$r;
 $st=$pdo->prepare('SELECT l.pendaftaran_id,l.nomor_juri,l.diubah_oleh,l.created_at FROM '.EM64_DB.'.mk_event_embu_input_log l JOIN '.EM64_DB.'.mk_event_pendaftaran p ON p.id=l.pendaftaran_id AND p.event_id=l.event_id AND p.kelas_id=l.kelas_id WHERE l.event_id=? ORDER BY l.id DESC LIMIT 15');$st->execute([EM64_EVENT]);$history=$st->fetchAll(PDO::FETCH_ASSOC);
} catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();error_log('[MassKenshi B64B] '.$e->getMessage());$error='Operasi gagal: '.$e->getMessage();}
?>
<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>MassKenshi V6 - Input Embu</title>
<style>*{box-sizing:border-box}body{background:#0a1120;color:#eff6ff;margin:0;padding:24px 14px;font:15px Arial,sans-serif}main{max-width:1200px;margin:auto}a{color:#46e0cb}.panel{background:#19263b;border:1px solid #354965;border-radius:15px;padding:22px;margin:16px 0}h1{font-size:30px}.muted{color:#afc3dd}.warn{color:#ffcc78}.ok{color:#55e0af}.err{color:#ff8b91}.entries{display:grid;grid-template-columns:repeat(auto-fit,minmax(340px,1fr));gap:15px}.entry{background:#101e32;border:1px solid #39516d;border-radius:13px;padding:17px}label{display:block;margin:8px 0;font-size:13px}input,textarea{display:block;width:100%;margin:6px 0 12px;background:#0b1727;color:white;border:1px solid #526783;border-radius:8px;padding:10px;font:inherit}button{background:#148b7c;color:white;border:0;border-radius:9px;padding:12px 18px;cursor:pointer;font-weight:bold}.score{display:grid;grid-template-columns:repeat(5,1fr);gap:6px}.score span{background:#20354d;padding:9px;border-radius:7px;text-align:center;font-size:12px}.score strong{display:block;font-size:16px}.sub{color:#a7bcd5;font-size:12px}.log{border-top:1px solid #354965;padding:10px 0}@media(max-width:700px){.entries{grid-template-columns:1fr}.score{grid-template-columns:repeat(3,1fr)}}</style></head><body><main>
<p><a href="dashboard_event_v6.php">← Dashboard Admin Event</a></p><h1>Input Nilai Embu</h1><p class="muted">MassKenshi V6 · B6.4B · Staging Event 2</p>
<section class="panel"><h2>SIMULASI MASSKENSHI 2027</h2><p class="warn">Input nilai mentah per Juri 1–5 untuk menguji penyimpanan dan riwayat. Belum menggunakan formula total nilai/penalti/tie-break dan belum mengesahkan pemenang. Input ini dicatat per ENTRI PENDAFTARAN, belum per babak atau partai. Bukan portal penilaian Juri/Wasit resmi.</p></section>
<?php if($success):?><div class="panel ok"><?=emh($success)?></div><?php endif;?><?php if($error):?><div class="panel err"><?=emh($error)?></div><?php endif;?>
<section class="entries">
<?php foreach($entries as $entry):$eid=(int)$entry['pendaftaran_id'];$v=$saved[$eid]??[];?><article class="entry"><h2><?=emh($entry['nama_kelas'])?></h2><p><strong><?=emh($entry['display'])?></strong></p><p class="sub"><?=emh($entry['nama_kontingen'])?> · Entri #<?=$eid?> · <?= (int)$entry['jumlah_anggota']?> atlet</p>
<div class="score"><?php for($j=1;$j<=5;$j++):?><span>Juri <?=$j?><strong><?=isset($v[$j])?emh($v[$j]['nilai']):'—'?></strong></span><?php endfor;?></div>
<?php $valid=((int)$entry['jumlah_anggota']===(int)$entry['anggota_wajib'] && (int)$entry['anggota_wajib']>0);?>
<?php if($valid):?><?php for($j=1;$j<=5;$j++):?><details><summary>Isi / Edit Juri <?=$j?></summary><form method="post"><input type="hidden" name="csrf" value="<?=emh($_SESSION['b64b_csrf'])?>"><input type="hidden" name="pendaftaran_id" value="<?=$eid?>"><input type="hidden" name="nomor_juri" value="<?=$j?>"><label>Nilai mentah (0–100, 2 desimal)<input name="nilai" inputmode="decimal" type="number" min="0" max="100" step="0.01" required value="<?=emh($v[$j]['nilai']??'')?>"></label><label>Catatan<textarea name="catatan" rows="2" maxlength="500"><?=emh($v[$j]['catatan']??'')?></textarea></label><button>Simpan Nilai Juri <?=$j?></button></form></details><?php endfor;?><?php else:?><p class="warn">Entri belum lengkap; lengkapi anggota sesuai konfigurasi kelas.</p><?php endif;?></article><?php endforeach;?>
</section>
<?php if(!$entries && !$error):?><section class="panel warn">Belum ada pendaftaran Embu aktif pada Event 2 di database staging. Jika entri simulasi dibuat di database utama, data tersebut tidak muncul di sini.</section><?php endif;?>
<section class="panel"><h2>Riwayat Perubahan Terakhir</h2><?php foreach($history as $h):?><div class="log">Entri #<?= (int)$h['pendaftaran_id']?> · Juri <?= (int)$h['nomor_juri']?> · Admin #<?= (int)$h['diubah_oleh']?> · <?=emh($h['created_at'])?></div><?php endforeach;?><?php if(!$history):?><p class="muted">Belum ada riwayat nilai Embu.</p><?php endif;?></section>
<section class="panel"><h2>Pengamanan</h2><p>Hanya menggunakan tabel Embu baru di staging. Perubahan dicatat ke log dalam transaksi yang sama. Nilai ini belum menentukan peringkat, pemenang, atau mengubah bagan. Data PORPROV 2026 tidak disentuh.</p></section></main></body></html>
