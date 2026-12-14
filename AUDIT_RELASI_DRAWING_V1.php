<?php
if (session_status()===PHP_SESSION_NONE) session_start();
require_once __DIR__.'/auth_check.php';
require_once __DIR__.'/config.php';
if (empty($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in']!==true){header('Location: login_admin.php');exit;}
header('Cache-Control:no-store');

function h($v){return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function te(PDO $p,$t){$s=$p->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?");$s->execute([$t]);return (int)$s->fetchColumn()>0;}
function ce(PDO $p,$t,$c){$s=$p->prepare("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=?");$s->execute([$t,$c]);return (int)$s->fetchColumn()>0;}
function sc(PDO $p,$sql,$a=[]){try{$s=$p->prepare($sql);$s->execute($a);return (int)$s->fetchColumn();}catch(Throwable $e){return -1;}}
function isPair($n){$u=strtoupper($n);return strpos($u,'BERPASANGAN')!==false||strpos($u,'PAIR')!==false;}
function isTeam($n){$u=strtoupper($n);return strpos($u,'BEREGU')!==false||strpos($u,'TEAM')!==false||strpos($u,'GROUP')!==false;}

$classes=$pdo->query("SELECT id,nama_kategori,jenis_lomba,kelompok_tanding,status_drawing FROM master_kelas ORDER BY jenis_lomba DESC,nama_kategori")->fetchAll(PDO::FETCH_ASSOC)?:[];
$kelasId=(int)($_GET['kelas_id']??($classes[0]['id']??0));
$sel=null; foreach($classes as $c) if((int)$c['id']===$kelasId){$sel=$c;break;}
$sum=[];$rows=[];$err='';

if($sel){
  $kat=$sel['nama_kategori'];
  $paId=te($pdo,'pendaftaran_atlet')?sc($pdo,"SELECT COUNT(DISTINCT atlet_id) FROM pendaftaran_atlet WHERE kelas_id=?",[$kelasId]):-1;
  $paNm=te($pdo,'pendaftaran_atlet')?sc($pdo,"SELECT COUNT(DISTINCT atlet_id) FROM pendaftaran_atlet WHERE LOWER(TRIM(nama_kategori))=LOWER(TRIM(?))",[$kat]):-1;
  $pbId=(te($pdo,'pemetaan_by_name')&&ce($pdo,'pemetaan_by_name','kelas_id'))?sc($pdo,"SELECT COUNT(DISTINCT atlet_id) FROM pemetaan_by_name WHERE kelas_id=?",[$kelasId]):-1;
  $pbNm=te($pdo,'pemetaan_by_name')?sc($pdo,"SELECT COUNT(DISTINCT atlet_id) FROM pemetaan_by_name WHERE LOWER(TRIM(kategori_tanding))=LOWER(TRIM(?))",[$kat]):-1;
  $bn=te($pdo,'pendaftaran_by_number')?sc($pdo,"SELECT COALESCE(SUM(jumlah_kuota),0) FROM pendaftaran_by_number WHERE is_active=1 AND LOWER(TRIM(kategori_tanding))=LOWER(TRIM(?))",[$kat]):-1;
  $stg=te($pdo,'v71_import_row')?sc($pdo,"SELECT COUNT(*) FROM v71_import_row WHERE LOWER(TRIM(status_source))='completed' AND LOWER(TRIM(nomor_pertandingan))=LOWER(TRIM(?))",[$kat]):-1;

  $src='TIDAK ADA';$ath=0;
  if(max($paId,$paNm)>0){$src='pendaftaran_atlet';$ath=max($paId,$paNm);}
  elseif(max($pbId,$pbNm)>0){$src='pemetaan_by_name';$ath=max($pbId,$pbNm);}
  $entries=isPair($kat)?intdiv($ath,2):$ath;

  $sum=['stg'=>$stg,'paId'=>$paId,'paNm'=>$paNm,'pbId'=>$pbId,'pbNm'=>$pbNm,'bn'=>$bn,'src'=>$src,'ath'=>$ath,'entries'=>$entries];

  try{
    if($src==='pendaftaran_atlet'){
      $q=$pdo->prepare("SELECT pa.id relasi_id,pa.atlet_id,pa.kelas_id,pa.nama_kategori kategori,a.nama_lengkap,a.jenis_kelamin,a.tingkatan_sabuk,k.nama_kontingen
                        FROM pendaftaran_atlet pa JOIN atlet a ON a.id=pa.atlet_id LEFT JOIN kontingen k ON k.id=a.kontingen_id
                        WHERE pa.kelas_id=? OR LOWER(TRIM(pa.nama_kategori))=LOWER(TRIM(?))
                        ORDER BY k.nama_kontingen,pa.id");
      $q->execute([$kelasId,$kat]);$rows=$q->fetchAll(PDO::FETCH_ASSOC)?:[];
    }elseif($src==='pemetaan_by_name'){
      $hasK=ce($pdo,'pemetaan_by_name','kelas_id');$hasC=ce($pdo,'pemetaan_by_name','nama_komposisi');
      $sql="SELECT p.id relasi_id,p.atlet_id,".($hasK?"p.kelas_id":"0 kelas_id").",p.kategori_tanding kategori,".($hasC?"p.nama_komposisi":"NULL nama_komposisi").",
                   a.nama_lengkap,a.jenis_kelamin,a.tingkatan_sabuk,k.nama_kontingen
            FROM pemetaan_by_name p JOIN atlet a ON a.id=p.atlet_id LEFT JOIN kontingen k ON k.id=a.kontingen_id
            WHERE ".($hasK?"p.kelas_id=? OR ":"")."LOWER(TRIM(p.kategori_tanding))=LOWER(TRIM(?))
            ORDER BY k.nama_kontingen,p.id";
      $q=$pdo->prepare($sql);$q->execute($hasK?[$kelasId,$kat]:[$kat]);$rows=$q->fetchAll(PDO::FETCH_ASSOC)?:[];
    }
  }catch(Throwable $e){$err=$e->getMessage();}
}
?>
<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Audit Relasi Drawing</title>
<style>
body{margin:0;background:#08111f;color:#e5edf8;font-family:Arial;padding:24px}.w{max-width:1350px;margin:auto}.c{background:#111c2e;border:1px solid #2b3c58;border-radius:14px;padding:18px;margin-bottom:16px}
h1,h2{margin-top:0}.g{display:grid;grid-template-columns:repeat(4,1fr);gap:10px}.s{background:#091422;border:1px solid #2b3c58;border-radius:10px;padding:13px}.b{font-size:27px;font-weight:900}.m{color:#93a5bd}.ok{color:#52e6a1}.bad{color:#ff8585}.warn{color:#ffd166}
select,button{padding:10px;border-radius:8px;border:1px solid #40536f;background:#091422;color:#fff}button{background:#0d9488;border:0;font-weight:800}
table{width:100%;border-collapse:collapse;font-size:13px}th,td{padding:9px;border-bottom:1px solid #293950;text-align:left}th{background:#1b2a40}.scroll{overflow:auto;max-height:520px}a{color:#7dd3fc}
@media(max-width:850px){.g{grid-template-columns:1fr 1fr}}@media(max-width:550px){.g{grid-template-columns:1fr}}
</style></head><body><div class="w">
<div class="c"><h1>Audit Relasi Drawing</h1><p class="m">Read-only. Tidak mengubah database.</p>
<form method="get"><select name="kelas_id"><?php foreach($classes as $c):?><option value="<?=h($c['id'])?>" <?=$kelasId==(int)$c['id']?'selected':''?>><?=h($c['id'].' — '.$c['nama_kategori'])?></option><?php endforeach;?></select> <button>Periksa</button>
<?php if($sel):?> <a href="drawing_bagan.php?kelas_id=<?=h($kelasId)?>">Buka Drawing →</a><?php endif;?></form></div>
<?php if($sel):?>
<div class="c"><h2><?=h($sel['nama_kategori'])?></h2><p class="m">ID <?=h($kelasId)?> • <?=h($sel['jenis_lomba'])?> • <?=h($sel['status_drawing'])?></p>
<div class="g">
<div class="s"><div class="m">Completed staging</div><div class="b"><?=h($sum['stg'])?></div></div>
<div class="s"><div class="m">pendaftaran_atlet by ID</div><div class="b"><?=h($sum['paId'])?></div></div>
<div class="s"><div class="m">pendaftaran_atlet by nama</div><div class="b"><?=h($sum['paNm'])?></div></div>
<div class="s"><div class="m">pemetaan_by_name by ID</div><div class="b"><?=h($sum['pbId'])?></div></div>
<div class="s"><div class="m">pemetaan_by_name by nama</div><div class="b"><?=h($sum['pbNm'])?></div></div>
<div class="s"><div class="m">Kuota By Number</div><div class="b"><?=h($sum['bn'])?></div></div>
<div class="s"><div class="m">Sumber Drawing</div><div class="b" style="font-size:18px"><?=h($sum['src'])?></div><div class="m"><?=h($sum['ath'])?> atlet</div></div>
<div class="s"><div class="m">Estimasi Entry Drawing</div><div class="b"><?=h($sum['entries'])?></div></div>
</div></div>
<div class="c"><h2>Kesimpulan</h2>
<?php if((int)$sum['entries']<=0):?><p class="bad"><b>Drawing belum punya peserta.</b> Relasi kelas belum terbentuk/terbaca.</p>
<?php elseif((int)$sum['stg']>0 && (int)$sum['entries']<(int)$sum['stg']):?><p class="warn"><b>Drawing membaca sebagian peserta.</b> Jumlah entry lebih kecil dari Completed staging.</p>
<?php else:?><p class="ok"><b>Relasi peserta sudah terbaca Drawing.</b></p><?php endif;?>
</div>
<div class="c"><h2>Detail Relasi</h2><?php if($err):?><p class="bad"><?=h($err)?></p><?php endif;?>
<?php if(!$rows):?><p class="bad">Tidak ada row relasi.</p><?php else:?><div class="scroll"><table><thead><tr><th>No</th><th>Relasi</th><th>Atlet ID</th><th>Nama</th><th>Kontingen</th><th>Gender</th><th>Tingkatan</th><th>Kelas ID</th><th>Kategori</th><th>Komposisi</th></tr></thead><tbody>
<?php foreach($rows as $i=>$r):?><tr><td><?=$i+1?></td><td><?=h($r['relasi_id']??'')?></td><td><?=h($r['atlet_id']??'')?></td><td><?=h($r['nama_lengkap']??'')?></td><td><?=h($r['nama_kontingen']??'')?></td><td><?=h($r['jenis_kelamin']??'')?></td><td><?=h($r['tingkatan_sabuk']??'')?></td><td><?=h($r['kelas_id']??'')?></td><td><?=h($r['kategori']??'')?></td><td><?=h($r['nama_komposisi']??'-')?></td></tr><?php endforeach;?>
</tbody></table></div><?php endif;?></div>
<?php endif;?></div></body></html>
