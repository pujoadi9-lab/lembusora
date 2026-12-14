<?php
/**
 * DIAGNOSTIK_PLACEHOLDER_PASANGAN_V1.php
 * READ ONLY.
 * Memetakan PASANGAN #xxx di rundown terhadap kandidat ID di:
 * - pendaftaran_atlet.id
 * - pemetaan_by_name.id
 * - hasil_drawing.id
 * - hasil_drawing.peserta_id
 */
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/config.php';

if (empty($_SESSION['admin_logged_in'])) {
    header('Location: login_admin.php');
    exit;
}

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

function h($v){ return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function nkey($v){
    $v = mb_strtoupper(trim((string)$v),'UTF-8');
    $v = preg_replace('/\s+/u',' ',$v);
    return preg_replace('/[^\p{L}\p{N}]+/u','',$v);
}
function rowOne(PDO $pdo, string $sql, array $args=[]){
    try{$s=$pdo->prepare($sql);$s->execute($args);$r=$s->fetch(PDO::FETCH_ASSOC);return $r?:null;}catch(Throwable $e){return null;}
}
function rowsAll(PDO $pdo, string $sql, array $args=[]){
    try{$s=$pdo->prepare($sql);$s->execute($args);return $s->fetchAll(PDO::FETCH_ASSOC)?:[];}catch(Throwable $e){return [];}
}

$court=max(0,(int)($_GET['court']??0));
$where=["rd.atlet_merah REGEXP '^PASANGAN #[0-9]+$'"];
$args=[];
if($court>0){$where[]='rd.court=?';$args[]=$court;}

$sql="SELECT rd.id,rd.court,rd.urutan,rd.master_kelas_id,rd.keterangan_partai,
             rd.atlet_merah,rd.kontingen_merah,mk.nama_kategori
      FROM rundown_detail rd
      LEFT JOIN master_kelas mk ON mk.id=rd.master_kelas_id
      WHERE ".implode(' AND ',$where)."
      ORDER BY rd.court,rd.urutan,rd.id";
$st=$pdo->prepare($sql);$st->execute($args);
$rundowns=$st->fetchAll(PDO::FETCH_ASSOC)?:[];

$out=[];
foreach($rundowns as $rd){
    preg_match('/#(\d+)/',(string)$rd['atlet_merah'],$m);
    $pid=(int)($m[1]??0);
    $item=['rd'=>$rd,'pid'=>$pid,'matches'=>[]];

    // Candidate A: pendaftaran_atlet.id
    $pa=rowOne($pdo,"
        SELECT pa.id,pa.atlet_id,pa.kelas_id,pa.nama_kategori,
               a.nama_lengkap,a.kontingen_id,k.nama_kontingen
        FROM pendaftaran_atlet pa
        LEFT JOIN atlet a ON a.id=pa.atlet_id
        LEFT JOIN kontingen k ON k.id=a.kontingen_id
        WHERE pa.id=? LIMIT 1",[$pid]);
    if($pa){
        $item['matches'][]=[
            'source'=>'pendaftaran_atlet.id',
            'name'=>$pa['nama_lengkap']??'',
            'kontingen'=>$pa['nama_kontingen']??'',
            'kategori'=>$pa['nama_kategori']??'',
            'kelas_id'=>$pa['kelas_id']??'',
            'komposisi'=>'',
            'detail'=>'atlet_id='.(int)($pa['atlet_id']??0)
        ];
    }

    // Candidate B: pemetaan_by_name.id
    $pbn=rowOne($pdo,"
        SELECT pbn.id,pbn.kontingen_id,pbn.kategori_tanding,pbn.atlet_id,
               COALESCE(pbn.nama_komposisi,'') nama_komposisi,
               a.nama_lengkap,k.nama_kontingen
        FROM pemetaan_by_name pbn
        LEFT JOIN atlet a ON a.id=pbn.atlet_id
        LEFT JOIN kontingen k ON k.id=COALESCE(NULLIF(pbn.kontingen_id,0),a.kontingen_id)
        WHERE pbn.id=? LIMIT 1",[$pid]);
    if($pbn){
        $item['matches'][]=[
            'source'=>'pemetaan_by_name.id',
            'name'=>$pbn['nama_lengkap']??'',
            'kontingen'=>$pbn['nama_kontingen']??'',
            'kategori'=>$pbn['kategori_tanding']??'',
            'kelas_id'=>'',
            'komposisi'=>$pbn['nama_komposisi']??'',
            'detail'=>'atlet_id='.(int)($pbn['atlet_id']??0)
        ];
    }

    // Candidate C: hasil_drawing.id
    $hd=rowOne($pdo,"
        SELECT hd.id,hd.kelas_id,hd.peserta_id,hd.nomor_undian,
               COALESCE(hd.atlet_2_id,0) atlet_2_id,hd.babak
        FROM hasil_drawing hd WHERE hd.id=? LIMIT 1",[$pid]);
    if($hd){
        $names=[];$kont='';$kat='';
        $p1=(int)($hd['peserta_id']??0);
        if($p1>0){
            $x=rowOne($pdo,"
                SELECT pbn.id,pbn.atlet_id,pbn.kategori_tanding,COALESCE(pbn.nama_komposisi,'') nama_komposisi,
                       a.nama_lengkap,k.nama_kontingen
                FROM pemetaan_by_name pbn
                LEFT JOIN atlet a ON a.id=pbn.atlet_id
                LEFT JOIN kontingen k ON k.id=COALESCE(NULLIF(pbn.kontingen_id,0),a.kontingen_id)
                WHERE pbn.id=? LIMIT 1",[$p1]);
            if(!$x){
                $x=rowOne($pdo,"
                    SELECT pa.id,pa.atlet_id,pa.nama_kategori AS kategori_tanding,'' nama_komposisi,
                           a.nama_lengkap,k.nama_kontingen
                    FROM pendaftaran_atlet pa
                    LEFT JOIN atlet a ON a.id=pa.atlet_id
                    LEFT JOIN kontingen k ON k.id=a.kontingen_id
                    WHERE pa.id=? LIMIT 1",[$p1]);
            }
            if($x){$names[]=$x['nama_lengkap']??'';$kont=$x['nama_kontingen']??'';$kat=$x['kategori_tanding']??'';}
        }
        $a2=(int)($hd['atlet_2_id']??0);
        if($a2>0){
            $x=rowOne($pdo,"SELECT a.nama_lengkap,k.nama_kontingen FROM atlet a LEFT JOIN kontingen k ON k.id=a.kontingen_id WHERE a.id=? LIMIT 1",[$a2]);
            if($x){$names[]=$x['nama_lengkap']??''; if($kont==='')$kont=$x['nama_kontingen']??'';}
        }
        $item['matches'][]=[
            'source'=>'hasil_drawing.id',
            'name'=>implode(' & ',array_filter($names)),
            'kontingen'=>$kont,
            'kategori'=>$kat,
            'kelas_id'=>$hd['kelas_id']??'',
            'komposisi'=>'',
            'detail'=>'peserta_id='.(int)($hd['peserta_id']??0).' | atlet_2_id='.(int)($hd['atlet_2_id']??0).' | undian='.(int)($hd['nomor_undian']??0).' | babak='.($hd['babak']??'')
        ];
    }

    // Candidate D: hasil_drawing.peserta_id
    $hdps=rowsAll($pdo,"
        SELECT hd.id,hd.kelas_id,hd.peserta_id,hd.nomor_undian,
               COALESCE(hd.atlet_2_id,0) atlet_2_id,hd.babak
        FROM hasil_drawing hd WHERE hd.peserta_id=? ORDER BY hd.id",[$pid]);
    foreach($hdps as $h){
        $item['matches'][]=[
            'source'=>'hasil_drawing.peserta_id',
            'name'=>'',
            'kontingen'=>'',
            'kategori'=>'',
            'kelas_id'=>$h['kelas_id']??'',
            'komposisi'=>'',
            'detail'=>'hasil_drawing.id='.(int)($h['id']??0).' | atlet_2_id='.(int)($h['atlet_2_id']??0).' | undian='.(int)($h['nomor_undian']??0).' | babak='.($h['babak']??'')
        ];
    }

    // Candidate E: composition groups that happen to contain pid as pbn id and all its members
    if($pbn && trim((string)($pbn['nama_komposisi']??''))!==''){
        $members=rowsAll($pdo,"
            SELECT a.nama_lengkap,k.nama_kontingen,pbn.id,pbn.atlet_id
            FROM pemetaan_by_name pbn
            JOIN atlet a ON a.id=pbn.atlet_id
            LEFT JOIN kontingen k ON k.id=COALESCE(NULLIF(pbn.kontingen_id,0),a.kontingen_id)
            WHERE pbn.kontingen_id=? AND LOWER(TRIM(pbn.kategori_tanding))=LOWER(TRIM(?))
              AND COALESCE(pbn.nama_komposisi,'')=?
            ORDER BY pbn.id",[
                (int)($pbn['kontingen_id']??0),
                (string)($pbn['kategori_tanding']??''),
                (string)($pbn['nama_komposisi']??'')
            ]);
        if($members){
            $item['matches'][]=[
                'source'=>'komposisi_pemetaan_by_name',
                'name'=>implode(' & ',array_map(fn($x)=>$x['nama_lengkap']??'', $members)),
                'kontingen'=>$members[0]['nama_kontingen']??'',
                'kategori'=>$pbn['kategori_tanding']??'',
                'kelas_id'=>'',
                'komposisi'=>$pbn['nama_komposisi']??'',
                'detail'=>'member_pbn_ids='.implode(',',array_map(fn($x)=>(int)$x['id'],$members))
            ];
        }
    }

    $out[]=$item;
}
?>
<!doctype html>
<html lang="id">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Diagnostik Placeholder Pasangan</title>
<style>
body{background:#08111f;color:#edf3fb;font-family:Arial,sans-serif;margin:0;padding:24px}
.wrap{max-width:1800px;margin:auto}.card{background:#111c2e;border:1px solid #2c3b55;border-radius:16px;padding:18px;margin-bottom:18px}
table{width:100%;border-collapse:collapse;font-size:13px}th,td{padding:10px;border-bottom:1px solid #2a3950;vertical-align:top;text-align:left}th{background:#1d2b42}
.ok{color:#4ff0a0}.warn{color:#ffd166}.bad{color:#ff7b7b}.muted{color:#91a3bb}.src{font-weight:700;color:#79c2ff}
input{background:#081321;color:#fff;border:1px solid #40526f;border-radius:8px;padding:8px;width:90px}
button{background:#1677ff;color:#fff;border:0;border-radius:8px;padding:9px 14px;font-weight:700}
</style></head>
<body><div class="wrap">
<div class="card">
<h1>DIAGNOSTIK PLACEHOLDER PASANGAN</h1>
<div class="muted">READ ONLY — mencari arti sebenarnya dari PASANGAN #xxx pada rundown.</div>
<form method="get" style="margin-top:14px"><label>Court (0=semua) <input type="number" name="court" min="0" value="<?=h($court)?>"></label> <button>DIAGNOSTIK</button></form>
</div>
<div class="card"><b>Total placeholder: <?=count($out)?></b></div>
<div class="card" style="overflow:auto">
<table><thead><tr><th>Rundown</th><th>Kategori</th><th>Placeholder</th><th>Sumber Kandidat</th><th>Nama/Kontingen</th><th>Detail</th></tr></thead><tbody>
<?php foreach($out as $item): $rd=$item['rd']; $first=true; ?>
<?php if(!$item['matches']): ?>
<tr><td>ID <?=h($rd['id'])?><br>Court <?=h($rd['court'])?> / #<?=h($rd['urutan'])?></td><td><?=h($rd['nama_kategori'])?></td><td class="bad"><b><?=h($rd['atlet_merah'])?></b></td><td colspan="3" class="bad">Tidak ada kandidat ID di tabel yang diperiksa.</td></tr>
<?php else: foreach($item['matches'] as $m): ?>
<tr>
<?php if($first): ?><td rowspan="<?=count($item['matches'])?>">ID <?=h($rd['id'])?><br>Court <?=h($rd['court'])?> / #<?=h($rd['urutan'])?><br><span class="muted"><?=h($rd['keterangan_partai'])?></span></td><td rowspan="<?=count($item['matches'])?>"><?=h($rd['nama_kategori'])?></td><td rowspan="<?=count($item['matches'])?>" class="warn"><b><?=h($rd['atlet_merah'])?></b><br>ID <?=h($item['pid'])?></td><?php $first=false; endif;?>
<td class="src"><?=h($m['source'])?></td>
<td><b><?=h($m['name']?:'-')?></b><br><span class="ok"><?=h($m['kontingen']?:'-')?></span><br><span class="muted"><?=h($m['kategori']?:'-')?> <?=($m['komposisi']??'')!==''?'| '.h($m['komposisi']):''?></span></td>
<td><?=h($m['detail'])?><?=($m['kelas_id']??'')!==''?'<br>kelas_id='.h($m['kelas_id']):''?></td>
</tr>
<?php endforeach; endif; endforeach; ?>
</tbody></table></div>
</div></body></html>
