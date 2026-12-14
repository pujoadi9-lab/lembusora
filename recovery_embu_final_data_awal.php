<?php
/**
 * MassKenshi Recovery FINAL dari DATA AWAL — Source of Truth
 *
 * Prinsip:
 * - Sumber: MASTER_RECOVERY_EMBU_FINAL_DARI_DATA_AWAL.csv yang diekstrak
 *   langsung dari sheet "Entri" file awal sebelum kehilangan data.
 * - Tidak pernah DELETE.
 * - Default DRY RUN.
 * - Matching master: exact-normalized, tidak fuzzy.
 * - Default hanya mengisi mapping/Waza yang hilang.
 * - Existing Waza tidak ditimpa kecuali opsi overwrite dicentang.
 * - Grouping ENTRI tidak diubah kecuali opsi sinkron grup dicentang.
 */
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/config.php';

function rf_h($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function rf_norm($s){
    $s=html_entity_decode(trim((string)$s),ENT_QUOTES|ENT_HTML5,'UTF-8');
    $s=preg_replace('/[\x{200B}-\x{200D}\x{2060}\x{FEFF}]/u','',$s);
    $s=function_exists('mb_strtolower')?mb_strtolower($s,'UTF-8'):strtolower($s);
    $s=preg_replace('/[\x{2010}-\x{2015}]/u','-',$s);
    $s=preg_replace('/[^a-z0-9]+/u',' ',$s);
    return preg_replace('/\s+/u',' ',trim($s));
}
function rf_norm_class($s){
    $n=rf_norm($s);
    $n=str_replace('tandhoku','tandoku',$n);
    return $n;
}
function rf_norm_waza($s){
    $s=preg_replace('/[\x{200B}-\x{200D}\x{2060}\x{FEFF}]/u','',trim((string)$s));
    $s=preg_replace('/\s+/u',' ',trim($s));
    return function_exists('mb_strtolower')?mb_strtolower($s,'UTF-8'):strtolower($s);
}
function rf_all(PDO $pdo,$sql){
    $st=$pdo->query($sql);
    return $st ? ($st->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
}
function rf_find_exact($needle,array $rows,string $field,$normalizer='rf_norm'){
    $want=$normalizer($needle);
    foreach($rows as $r){
        if($normalizer($r[$field]??'')===$want) return $r;
    }
    return null;
}
function rf_has_col(PDO $pdo,$table,$col){
    static $cache=[];
    $k=$table.'.'.$col;
    if(array_key_exists($k,$cache)) return $cache[$k];
    $st=$pdo->prepare("SHOW COLUMNS FROM `$table` LIKE ?");
    $st->execute([$col]);
    return $cache[$k]=(bool)$st->fetch(PDO::FETCH_ASSOC);
}
function rf_waza_from_row($row){
    $w=[]; for($i=1;$i<=6;$i++) $w[$i]=(string)($row['waza_'.$i]??'');
    return $w;
}
function rf_waza_equal($old,$src){
    for($i=1;$i<=6;$i++){
        if(rf_norm_waza($old['waza_'.$i]??'')!==rf_norm_waza($src[$i]??'')) return false;
    }
    return true;
}
function rf_waza_any($old){
    for($i=1;$i<=6;$i++) if(trim((string)($old['waza_'.$i]??''))!=='') return true;
    return false;
}

$classes=rf_all($pdo,"SELECT id,nama_kategori FROM master_kelas ORDER BY nama_kategori");
$kontingens=rf_all($pdo,"SELECT id,nama_kontingen FROM kontingen ORDER BY nama_kontingen");
$athletes=rf_all($pdo,"SELECT id,kontingen_id,nama_lengkap FROM atlet ORDER BY kontingen_id,nama_lengkap");

$apply=isset($_POST['apply']) && $_POST['apply']==='1';
$overwrite=isset($_POST['overwrite']) && $_POST['overwrite']==='1';
$syncGroup=isset($_POST['sync_group']) && $_POST['sync_group']==='1';
$report=[];
$summary=[];

if($_SERVER['REQUEST_METHOD']==='POST' && isset($_FILES['csv']) && is_uploaded_file($_FILES['csv']['tmp_name'])){
    $fp=fopen($_FILES['csv']['tmp_name'],'r');
    if(!$fp) die('Gagal membuka CSV.');
    $head=fgetcsv($fp);
    if(!$head) die('Header CSV tidak ditemukan.');
    $head[0]=preg_replace('/^\xEF\xBB\xBF/','',$head[0]);
    $idx=array_flip($head);
    $required=['source_row','kelas_pertandingan','kontingen','entry_no','atlet_1','atlet_2','atlet_3','atlet_4','waza_1','waza_2','waza_3','waza_4','waza_5','waza_6'];
    foreach($required as $c) if(!isset($idx[$c])) die('Kolom wajib tidak ada: '.rf_h($c));

    if($apply) $pdo->beginTransaction();
    try{
        while(($row=fgetcsv($fp))!==false){
            $get=function($k)use($row,$idx){ return isset($idx[$k])?trim((string)($row[$idx[$k]]??'')):''; };
            $sourceRow=(int)$get('source_row');
            $kelasCsv=$get('kelas_pertandingan');
            $kontCsv=$get('kontingen');
            $entryNo=max(1,(int)$get('entry_no'));
            $targetGroup='ENTRI '.$entryNo;
            $srcW=[]; for($i=1;$i<=6;$i++) $srcW[$i]=$get('waza_'.$i);

            $kelas=rf_find_exact($kelasCsv,$classes,'nama_kategori','rf_norm_class');
            if(!$kelas){
                $report[]=['status'=>'MASTER-KELAS-HILANG','row'=>$sourceRow,'kelas'=>$kelasCsv,'kontingen'=>$kontCsv,'atlet'=>'-','info'=>'Nama kelas sumber tidak ditemukan exact-normalized di master_kelas'];
                continue;
            }
            $dbClass=(string)$kelas['nama_kategori'];

            $kont=rf_find_exact($kontCsv,$kontingens,'nama_kontingen','rf_norm');
            if(!$kont){
                $report[]=['status'=>'MASTER-KONTINGEN-HILANG','row'=>$sourceRow,'kelas'=>$dbClass,'kontingen'=>$kontCsv,'atlet'=>'-','info'=>'Kontingen ada di data awal tetapi tidak ditemukan di master kontingen saat ini'];
                continue;
            }

            for($slot=1;$slot<=4;$slot++){
                $athCsv=$get('atlet_'.$slot);
                if($athCsv==='') continue;

                $ath=null;
                $want=rf_norm($athCsv);
                foreach($athletes as $a){
                    if((int)($a['kontingen_id']??0)!==(int)$kont['id']) continue;
                    if(rf_norm($a['nama_lengkap']??'')===$want){ $ath=$a; break; }
                }
                if(!$ath){
                    $report[]=['status'=>'MASTER-ATLET-HILANG','row'=>$sourceRow,'kelas'=>$dbClass,'kontingen'=>$kont['nama_kontingen'],'atlet'=>$athCsv,'info'=>'Atlet ada di data awal tetapi tidak ditemukan pada master atlet kontingen saat ini'];
                    continue;
                }

                $st=$pdo->prepare("SELECT * FROM pemetaan_by_name WHERE kontingen_id=? AND LOWER(TRIM(kategori_tanding))=LOWER(TRIM(?)) AND atlet_id=? ORDER BY id LIMIT 1");
                $st->execute([(int)$kont['id'],$dbClass,(int)$ath['id']]);
                $old=$st->fetch(PDO::FETCH_ASSOC);

                if(!$old){
                    if($apply){
                        $hasKelasId=rf_has_col($pdo,'pemetaan_by_name','kelas_id');
                        if($hasKelasId){
                            $ins=$pdo->prepare("INSERT INTO pemetaan_by_name(kontingen_id,kategori_tanding,atlet_id,nama_komposisi,waza_1,waza_2,waza_3,waza_4,waza_5,waza_6,kelas_id) VALUES(?,?,?,?,?,?,?,?,?,?,?)");
                            $ins->execute([(int)$kont['id'],$dbClass,(int)$ath['id'],$targetGroup,$srcW[1],$srcW[2],$srcW[3],$srcW[4],$srcW[5],$srcW[6],(int)$kelas['id']]);
                        }else{
                            $ins=$pdo->prepare("INSERT INTO pemetaan_by_name(kontingen_id,kategori_tanding,atlet_id,nama_komposisi,waza_1,waza_2,waza_3,waza_4,waza_5,waza_6) VALUES(?,?,?,?,?,?,?,?,?,?)");
                            $ins->execute([(int)$kont['id'],$dbClass,(int)$ath['id'],$targetGroup,$srcW[1],$srcW[2],$srcW[3],$srcW[4],$srcW[5],$srcW[6]]);
                        }
                    }
                    $report[]=['status'=>$apply?'INSERT':'DRY-INSERT','row'=>$sourceRow,'kelas'=>$dbClass,'kontingen'=>$kont['nama_kontingen'],'atlet'=>$ath['nama_lengkap'],'info'=>'Mapping hilang; akan dibuat dari data awal · '.$targetGroup];
                    continue;
                }

                $hasWaza=rf_waza_any($old);
                $wazaSame=rf_waza_equal($old,$srcW);
                $oldGroup=trim((string)($old['nama_komposisi']??''));
                $groupSame=(rf_norm($oldGroup)===rf_norm($targetGroup));

                if(!$hasWaza){
                    if($apply){
                        $up=$pdo->prepare("UPDATE pemetaan_by_name SET nama_komposisi=?,waza_1=?,waza_2=?,waza_3=?,waza_4=?,waza_5=?,waza_6=? WHERE id=?");
                        $up->execute([$targetGroup,$srcW[1],$srcW[2],$srcW[3],$srcW[4],$srcW[5],$srcW[6],(int)$old['id']]);
                    }
                    $report[]=['status'=>$apply?'UPDATE-WAZA':'DRY-UPDATE-WAZA','row'=>$sourceRow,'kelas'=>$dbClass,'kontingen'=>$kont['nama_kontingen'],'atlet'=>$ath['nama_lengkap'],'info'=>'Mapping ada tetapi Waza kosong; dipulihkan dari data awal · '.$targetGroup];
                    continue;
                }

                if(!$wazaSame){
                    if($overwrite){
                        if($apply){
                            $sql="UPDATE pemetaan_by_name SET waza_1=?,waza_2=?,waza_3=?,waza_4=?,waza_5=?,waza_6=?";
                            $args=[$srcW[1],$srcW[2],$srcW[3],$srcW[4],$srcW[5],$srcW[6]];
                            if($syncGroup){ $sql.=",nama_komposisi=?"; $args[]=$targetGroup; }
                            $sql.=" WHERE id=?"; $args[]=(int)$old['id'];
                            $up=$pdo->prepare($sql); $up->execute($args);
                        }
                        $report[]=['status'=>$apply?'OVERWRITE-WAZA':'DRY-OVERWRITE-WAZA','row'=>$sourceRow,'kelas'=>$dbClass,'kontingen'=>$kont['nama_kontingen'],'atlet'=>$ath['nama_lengkap'],'info'=>'Waza existing berbeda dari sumber awal; overwrite diizinkan'];
                    }else{
                        $report[]=['status'=>'BEDA-WAZA','row'=>$sourceRow,'kelas'=>$dbClass,'kontingen'=>$kont['nama_kontingen'],'atlet'=>$ath['nama_lengkap'],'info'=>'Waza existing berbeda dari data awal. TIDAK diubah tanpa opsi overwrite'];
                    }
                    continue;
                }

                if(!$groupSame){
                    if($syncGroup){
                        if($apply){
                            $up=$pdo->prepare("UPDATE pemetaan_by_name SET nama_komposisi=? WHERE id=?");
                            $up->execute([$targetGroup,(int)$old['id']]);
                        }
                        $report[]=['status'=>$apply?'SYNC-GROUP':'DRY-SYNC-GROUP','row'=>$sourceRow,'kelas'=>$dbClass,'kontingen'=>$kont['nama_kontingen'],'atlet'=>$ath['nama_lengkap'],'info'=>'Waza cocok; grup disinkronkan '.$oldGroup.' → '.$targetGroup];
                    }else{
                        $report[]=['status'=>'GROUP-BEDA','row'=>$sourceRow,'kelas'=>$dbClass,'kontingen'=>$kont['nama_kontingen'],'atlet'=>$ath['nama_lengkap'],'info'=>'Waza cocok tetapi grup berbeda: '.$oldGroup.' → sumber '.$targetGroup.'; belum diubah'];
                    }
                    continue;
                }

                $report[]=['status'=>'AMAN-COCOK','row'=>$sourceRow,'kelas'=>$dbClass,'kontingen'=>$kont['nama_kontingen'],'atlet'=>$ath['nama_lengkap'],'info'=>'Mapping, Waza, dan grup cocok dengan data awal'];
            }
        }
        fclose($fp);
        if($apply) $pdo->commit();
    }catch(Throwable $e){
        if($apply && $pdo->inTransaction()) $pdo->rollBack();
        die('Recovery dibatalkan: '.rf_h($e->getMessage()));
    }

    foreach($report as $r){
        $summary[$r['status']]=($summary[$r['status']]??0)+1;
    }
}
?>
<!doctype html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>MassKenshi Recovery FINAL dari Data Awal</title>
<style>
body{font-family:Arial,sans-serif;background:#07101f;color:#e5e7eb;margin:0;padding:24px}
.card{max-width:1450px;margin:auto;background:#101a2d;border:1px solid #334155;border-radius:16px;padding:22px}
input,button{padding:10px;margin:6px 0}button{font-weight:700}
table{width:100%;border-collapse:collapse;margin-top:18px;font-size:12px}th,td{border-bottom:1px solid #334155;padding:8px;text-align:left;vertical-align:top}
.warn{background:#3b1d0b;padding:12px;border-radius:10px;margin-bottom:12px}
.safe{background:#073b2a;padding:12px;border-radius:10px;margin-bottom:12px}
.summary{display:flex;flex-wrap:wrap;gap:8px;margin:12px 0}.badge{background:#1e293b;border:1px solid #475569;border-radius:999px;padding:7px 10px}
</style></head><body><div class="card">
<h2>MassKenshi Recovery FINAL — Berdasarkan Data Awal Sebelum Hilang</h2>
<div class="safe"><b>Source of Truth:</b> CSV ini diekstrak langsung dari sheet <b>Entri</b> file awal. Matching master exact-normalized, bukan fuzzy.</div>
<div class="warn"><b>SAFE:</b> Tidak pernah DELETE. Default DRY RUN. Jangan centang overwrite/sinkron grup pada percobaan pertama.</div>
<form method="post" enctype="multipart/form-data">
<p><input type="file" name="csv" accept=".csv" required></p>
<label><input type="checkbox" name="overwrite" value="1"> Overwrite Waza existing jika berbeda dari data awal</label><br>
<label><input type="checkbox" name="sync_group" value="1"> Sinkronkan nama grup ENTRI sesuai data awal</label><br>
<label><input type="checkbox" name="apply" value="1"> APPLY KE DATABASE (kosong = DRY RUN)</label><br>
<button type="submit">PROSES RECOVERY FINAL</button>
</form>
<?php if($report): ?>
<h3>Hasil <?= $apply?'APPLY':'DRY RUN' ?></h3>
<div class="summary">
<?php foreach($summary as $k=>$v): ?><span class="badge"><?=rf_h($k)?>: <b><?=rf_h($v)?></b></span><?php endforeach; ?>
</div>
<table><thead><tr><th>Status</th><th>Row Sumber</th><th>Kelas</th><th>Kontingen</th><th>Atlet</th><th>Info</th></tr></thead><tbody>
<?php foreach($report as $r): ?><tr>
<td><?=rf_h($r['status'])?></td><td><?=rf_h($r['row'])?></td><td><?=rf_h($r['kelas'])?></td><td><?=rf_h($r['kontingen'])?></td><td><?=rf_h($r['atlet'])?></td><td><?=rf_h($r['info'])?></td>
</tr><?php endforeach; ?>
</tbody></table>
<?php endif; ?>
</div></body></html>
