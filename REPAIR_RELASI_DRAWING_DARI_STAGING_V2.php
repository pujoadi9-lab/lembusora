<?php
/**
 * REPAIR_RELASI_DRAWING_DARI_STAGING_V2.php
 * MassKenshi - repair relasi pendaftaran dari staging import yang sudah ada.
 *
 * KHUSUS:
 * - kontingen dan atlet HARUS sudah ada.
 * - tidak membuat kontingen/atlet baru.
 * - tidak menyentuh Drawing/Jadwal/Nilai.
 * - idempotent: aman dijalankan ulang.
 */

if (session_status()===PHP_SESSION_NONE) session_start();
require_once __DIR__.'/auth_check.php';
require_once __DIR__.'/config.php';

if (empty($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in']!==true){
    header('Location: login_admin.php'); exit;
}
if (empty($_SESSION['repair_relasi_csrf'])) $_SESSION['repair_relasi_csrf']=bin2hex(random_bytes(32));

header('Cache-Control:no-store');

function h($v){return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function parseList($s){
    $o=[];
    foreach(explode('|',(string)$s) as $p){
        $p=trim($p);
        $p=preg_replace('/^\s*\d+\s*[\.\)\-:]\s*/u','',$p)??$p;
        if($p!=='')$o[]=$p;
    }
    return $o;
}
function parseWaza($s){
    $a=parseList($s);$o=[];
    for($i=1;$i<=6;$i++)$o[$i]=$a[$i-1]??'';
    return $o;
}
function normLevel($s){
    $u=strtoupper(trim((string)$s));$u=str_replace(['-','_'],' ',$u);$u=preg_replace('/\s+/',' ',$u)??$u;
    if($u==='MINARAI')return 'Minarai';
    if(preg_match('/^(?:KYU\s*([1-8])|([1-8])\s*KYU)$/',$u,$m))return 'Kyu '.($m[1]!==''?$m[1]:$m[2]);
    if(preg_match('/^(?:DAN\s*([1-9])|([1-9])\s*DAN)$/',$u,$m))return ($m[1]!==''?$m[1]:$m[2]).' Dan';
    return trim((string)$s);
}
function tableCol(PDO $pdo,$table,$col){
    $st=$pdo->prepare("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=?");
    $st->execute([$table,$col]); return (int)$st->fetchColumn()>0;
}
function findKont(PDO $pdo,$name){
    $st=$pdo->prepare("SELECT id,nama_kontingen FROM kontingen WHERE LOWER(TRIM(nama_kontingen))=LOWER(TRIM(?)) LIMIT 1");
    $st->execute([$name]); return $st->fetch(PDO::FETCH_ASSOC)?:null;
}
function findAth(PDO $pdo,$kid,$name){
    $st=$pdo->prepare("SELECT * FROM atlet WHERE kontingen_id=? AND LOWER(TRIM(nama_lengkap))=LOWER(TRIM(?)) LIMIT 1");
    $st->execute([$kid,$name]); return $st->fetch(PDO::FETCH_ASSOC)?:null;
}
function ensurePA(PDO $pdo,$aid,$kelasId,$kat){
    $st=$pdo->prepare("SELECT id,kelas_id FROM pendaftaran_atlet WHERE atlet_id=? AND LOWER(TRIM(nama_kategori))=LOWER(TRIM(?)) LIMIT 1");
    $st->execute([$aid,$kat]); $r=$st->fetch(PDO::FETCH_ASSOC);
    if($r){
        if(tableCol($pdo,'pendaftaran_atlet','kelas_id') && (int)($r['kelas_id']??0)!==$kelasId){
            $pdo->prepare("UPDATE pendaftaran_atlet SET kelas_id=? WHERE id=?")->execute([$kelasId,(int)$r['id']]);
        }
        return;
    }
    if(tableCol($pdo,'pendaftaran_atlet','kelas_id')){
        $pdo->prepare("INSERT INTO pendaftaran_atlet(atlet_id,kelas_id,nama_kategori) VALUES(?,?,?)")->execute([$aid,$kelasId,$kat]);
    }else{
        $pdo->prepare("INSERT INTO pendaftaran_atlet(atlet_id,nama_kategori) VALUES(?,?)")->execute([$aid,$kat]);
    }
}

$classes=$pdo->query("SELECT id,nama_kategori,jenis_lomba,status_drawing FROM master_kelas ORDER BY jenis_lomba DESC,nama_kategori")->fetchAll(PDO::FETCH_ASSOC)?:[];
$kelasId=(int)($_GET['kelas_id']??$_POST['kelas_id']??($classes[0]['id']??0));
$sel=null;foreach($classes as $c)if((int)$c['id']===$kelasId){$sel=$c;break;}

$msg='';$err='';$preview=[];$batchId=0;$blockers=[];

if($sel){
    $st=$pdo->prepare("SELECT MAX(batch_id) FROM v71_import_row WHERE LOWER(TRIM(status_source))='completed' AND LOWER(TRIM(nomor_pertandingan))=LOWER(TRIM(?))");
    $st->execute([$sel['nama_kategori']]);$batchId=(int)$st->fetchColumn();

    if($batchId>0){
        $st=$pdo->prepare("SELECT * FROM v71_import_row WHERE batch_id=? AND LOWER(TRIM(status_source))='completed' AND LOWER(TRIM(nomor_pertandingan))=LOWER(TRIM(?)) ORDER BY row_no,id");
        $st->execute([$batchId,$sel['nama_kategori']]);
        foreach($st->fetchAll(PDO::FETCH_ASSOC) as $r){
            $kont=findKont($pdo,$r['kontingen']);
            $names=parseList($r['nama_atlet_raw']);
            $levels=parseList($r['tingkatan_raw']);
            $members=[];$ok=true;
            if(!$kont){
                $blockers[]='Kontingen tidak ditemukan: '.$r['kontingen'].' (baris '.$r['row_no'].')';$ok=false;
            }else{
                foreach($names as $i=>$name){
                    $a=findAth($pdo,(int)$kont['id'],$name);
                    if(!$a){
                        $blockers[]='Atlet tidak ditemukan: '.$name.' / '.$r['kontingen'].' (baris '.$r['row_no'].')';$ok=false;
                        $members[]=['name'=>$name,'ath'=>null,'level'=>$levels[$i]??''];
                    }else{
                        $members[]=['name'=>$name,'ath'=>$a,'level'=>$levels[$i]??''];
                    }
                }
            }
            $preview[]=['row'=>$r,'kont'=>$kont,'members'=>$members,'ok'=>$ok];
        }
    }
}

if($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['action']??'')==='repair'){
    try{
        if(!hash_equals((string)$_SESSION['repair_relasi_csrf'],(string)($_POST['csrf']??'')))throw new RuntimeException('Token keamanan tidak valid.');
        if(!$sel)throw new RuntimeException('Kelas tidak ditemukan.');
        if($batchId<=0)throw new RuntimeException('Staging Completed untuk kelas ini tidak ditemukan.');
        if($blockers)throw new RuntimeException('Repair diblokir karena masih ada '.count($blockers).' data master yang tidak ditemukan.');

        $kat=(string)$sel['nama_kategori'];
        $hasPbnKelas=tableCol($pdo,'pemetaan_by_name','kelas_id');
        $hasKom=tableCol($pdo,'pemetaan_by_name','nama_komposisi');

        $createdPA=0;$createdMap=0;$updatedMap=0;$updatedBN=0;$updatedLevel=0;$doneRows=0;

        $pdo->beginTransaction();
        try{
            // quota per kontingen untuk kelas ini dari staging batch yang sama
            $qQuota=$pdo->prepare("SELECT LOWER(TRIM(kontingen)) k,COUNT(*) n
                                   FROM v71_import_row
                                   WHERE batch_id=? AND LOWER(TRIM(status_source))='completed'
                                     AND LOWER(TRIM(nomor_pertandingan))=LOWER(TRIM(?))
                                   GROUP BY LOWER(TRIM(kontingen))");
            $qQuota->execute([$batchId,$kat]);$quotaMap=[];
            foreach($qQuota->fetchAll(PDO::FETCH_ASSOC) as $qr)$quotaMap[$qr['k']]=(int)$qr['n'];

            foreach($preview as $item){
                $r=$item['row'];$kont=$item['kont'];$kid=(int)$kont['id'];
                $aids=[];

                foreach($item['members'] as $m){
                    $a=$m['ath'];$aid=(int)$a['id'];$aids[]=$aid;
                    $before=(int)$pdo->query("SELECT COUNT(*) FROM pendaftaran_atlet WHERE atlet_id=".$aid." AND LOWER(TRIM(nama_kategori))=".$pdo->quote(strtolower(trim($kat))))->fetchColumn();
                    ensurePA($pdo,$aid,$kelasId,$kat);
                    if($before===0)$createdPA++;

                    $lev=normLevel($m['level']);
                    if($lev!=='' && tableCol($pdo,'atlet','tingkatan_sabuk') && trim((string)($a['tingkatan_sabuk']??''))!==$lev){
                        $pdo->prepare("UPDATE atlet SET tingkatan_sabuk=? WHERE id=?")->execute([$lev,$aid]);
                        $updatedLevel++;
                    }
                }

                // By Number
                $quota=$quotaMap[strtolower(trim((string)$r['kontingen']))]??1;
                $q=$pdo->prepare("SELECT id,jumlah_kuota,is_active FROM pendaftaran_by_number WHERE kontingen_id=? AND LOWER(TRIM(kategori_tanding))=LOWER(TRIM(?)) LIMIT 1");
                $q->execute([$kid,$kat]);$bn=$q->fetch(PDO::FETCH_ASSOC);
                if($bn){
                    if((int)$bn['jumlah_kuota']!==$quota || (int)$bn['is_active']!==1){
                        $pdo->prepare("UPDATE pendaftaran_by_number SET jumlah_kuota=?,is_active=1 WHERE id=?")->execute([$quota,(int)$bn['id']]);$updatedBN++;
                    }
                }else{
                    $pdo->prepare("INSERT INTO pendaftaran_by_number(kontingen_id,kategori_tanding,jumlah_kuota,is_active) VALUES(?,?,?,1)")->execute([$kid,$kat,$quota]);$updatedBN++;
                }

                // By Name V2 — UPSERT PER ATLET
                // Database production memiliki unique key efektif:
                // kontingen + kategori + atlet. Jadi jangan INSERT ulang bila
                // atlet sudah pernah punya row di kategori yang sama.
                $entry='REPAIR-B'.$batchId.'-R'.(int)$r['row_no'];
                $w=parseWaza($r['waza_raw']);

                foreach($aids as $aid){
                    $qExisting=$pdo->prepare("
                        SELECT id
                        FROM pemetaan_by_name
                        WHERE kontingen_id=?
                          AND LOWER(TRIM(kategori_tanding))=LOWER(TRIM(?))
                          AND atlet_id=?
                        LIMIT 1
                    ");
                    $qExisting->execute([$kid,$kat,$aid]);
                    $existingId=(int)($qExisting->fetchColumn() ?: 0);

                    if($existingId>0){
                        $sets=[
                            "waza_1=?","waza_2=?","waza_3=?",
                            "waza_4=?","waza_5=?","waza_6=?"
                        ];
                        $vals=[$w[1],$w[2],$w[3],$w[4],$w[5],$w[6]];

                        if($hasKom){
                            $sets[]="nama_komposisi=?";
                            $vals[]=$entry;
                        }
                        if($hasPbnKelas){
                            $sets[]="kelas_id=?";
                            $vals[]=$kelasId;
                        }

                        $vals[]=$existingId;
                        $pdo->prepare(
                            "UPDATE pemetaan_by_name SET ".implode(',',$sets)." WHERE id=?"
                        )->execute($vals);
                        $updatedMap++;
                    }else{
                        $cols=['kontingen_id','kategori_tanding'];
                        if($hasKom)$cols[]='nama_komposisi';
                        $cols=array_merge($cols,[
                            'atlet_id','waza_1','waza_2','waza_3',
                            'waza_4','waza_5','waza_6'
                        ]);
                        if($hasPbnKelas)$cols[]='kelas_id';

                        $vals=[$kid,$kat];
                        if($hasKom)$vals[]=$entry;
                        $vals=array_merge($vals,[
                            $aid,$w[1],$w[2],$w[3],$w[4],$w[5],$w[6]
                        ]);
                        if($hasPbnKelas)$vals[]=$kelasId;

                        $ph=implode(',',array_fill(0,count($cols),'?'));
                        $pdo->prepare(
                            "INSERT INTO pemetaan_by_name(".implode(',',$cols).") VALUES($ph)"
                        )->execute($vals);
                        $createdMap++;
                    }
                }

                if(tableCol($pdo,'v71_import_row','kelas_id')){
                    $pdo->prepare("UPDATE v71_import_row SET kelas_id=?,mapping_status='READY',import_status='IMPORTED',message='REPAIR RELASI: berhasil masuk pendaftaran_atlet, By Number, dan By Name tanpa membuat ulang atlet.' WHERE id=?")
                        ->execute([$kelasId,(int)$r['id']]);
                }
                if(tableCol($pdo,'v71_import_link','row_id')){
                    try{
                        $pdo->prepare("INSERT IGNORE INTO v71_import_link(row_id,kontingen_id,kelas_id,nama_komposisi) VALUES(?,?,?,?)")
                            ->execute([(int)$r['id'],$kid,$kelasId,$entry]);
                    }catch(Throwable $ignore){}
                }
                $doneRows++;
            }

            $pdo->commit();
            $msg="Repair berhasil: $doneRows entry staging diproses; $createdPA relasi pendaftaran_atlet dibuat; $createdMap row By Name baru; $updatedMap row By Name lama diperbarui; $updatedBN By Number dibuat/diperbarui; $updatedLevel tingkatan atlet disinkronkan.";
        }catch(Throwable $e){
            if($pdo->inTransaction())$pdo->rollBack();throw $e;
        }
    }catch(Throwable $e){$err=$e->getMessage();}
}
?>
<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Repair Relasi Drawing</title>
<style>
body{margin:0;background:#08111f;color:#e5edf8;font-family:Arial;padding:24px}.w{max-width:1400px;margin:auto}.c{background:#111c2e;border:1px solid #2b3c58;border-radius:14px;padding:18px;margin-bottom:16px}
h1,h2{margin-top:0}.m{color:#93a5bd}.ok{color:#52e6a1}.bad{color:#ff8585}.warn{color:#ffd166}select,input,button{padding:10px;border-radius:8px;border:1px solid #40536f;background:#091422;color:#fff}button{background:#0d9488;border:0;font-weight:800;cursor:pointer}.danger{background:#dc2626}
table{width:100%;border-collapse:collapse;font-size:13px}th,td{padding:9px;border-bottom:1px solid #293950;text-align:left}th{background:#1b2a40}.scroll{overflow:auto;max-height:580px}a{color:#7dd3fc}
</style></head><body><div class="w">
<div class="c"><h1>Repair Relasi Drawing dari Staging V2</h1><p class="m">Tidak membuat kontingen/atlet baru. Hanya melengkapi relasi kelas dari staging import yang sudah ada.</p>
<form method="get"><select name="kelas_id"><?php foreach($classes as $c):?><option value="<?=h($c['id'])?>" <?=$kelasId==(int)$c['id']?'selected':''?>><?=h($c['id'].' — '.$c['nama_kategori'])?></option><?php endforeach;?></select> <button>Preview</button></form></div>

<?php if($msg):?><div class="c ok"><b><?=h($msg)?></b><br><br><a href="AUDIT_RELASI_DRAWING_V1.php?kelas_id=<?=h($kelasId)?>">Audit ulang →</a> &nbsp; <a href="drawing_bagan.php?kelas_id=<?=h($kelasId)?>">Buka Drawing →</a></div><?php endif;?>
<?php if($err):?><div class="c bad"><b><?=h($err)?></b></div><?php endif;?>

<?php if($sel):?>
<div class="c"><h2><?=h($sel['nama_kategori'])?></h2><p class="m">Kelas ID <?=h($kelasId)?> • Batch staging terakhir #<?=h($batchId)?> • <?=count($preview)?> entry Completed</p>
<?php if($blockers):?><div class="bad"><b>Repair belum boleh dijalankan.</b><ul><?php foreach($blockers as $b):?><li><?=h($b)?></li><?php endforeach;?></ul></div>
<?php else:?><p class="ok"><b>Semua kontingen dan atlet staging ditemukan di master.</b> Repair aman untuk membangun relasi saja.</p><?php endif;?>
</div>

<div class="c"><h2>Preview Entry</h2><div class="scroll"><table><thead><tr><th>Row</th><th>Kontingen</th><th>Anggota</th><th>Status Master</th></tr></thead><tbody>
<?php foreach($preview as $it):?><tr><td><?=h($it['row']['row_no'])?></td><td><?=h($it['row']['kontingen'])?></td><td><?php foreach($it['members'] as $m):?><?=h($m['name'])?> <span class="m">(<?=h($m['level'])?>)</span><br><?php endforeach;?></td><td class="<?=$it['ok']?'ok':'bad'?>"><?=$it['ok']?'LENGKAP':'BLOCKER'?></td></tr><?php endforeach;?>
</tbody></table></div></div>

<?php if(!$blockers && $preview):?>
<div class="c"><h2>Eksekusi</h2><p class="warn">Aksi ini tidak menyentuh Drawing/Jadwal/Nilai. Ia hanya membangun relasi pendaftaran dari staging yang sudah ada.</p>
<form method="post" onsubmit="return confirm('Repair relasi kelas ini dari staging?');">
<input type="hidden" name="csrf" value="<?=h($_SESSION['repair_relasi_csrf'])?>"><input type="hidden" name="action" value="repair"><input type="hidden" name="kelas_id" value="<?=h($kelasId)?>">
<button class="danger">REPAIR RELASI KELAS INI</button>
</form></div>
<?php endif;?>
<?php endif;?>
</div></body></html>
