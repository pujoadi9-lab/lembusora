<?php
/**
 * MassKenshi - Import & Sinkronisasi Pendaftaran V1
 * Alur: Upload CSV -> Analisa -> Sinkron Sementara -> Sinkron Final & Kunci
 *
 * Prinsip keselamatan:
 * - Admin only + CSRF.
 * - Hanya status CSV "Completed" yang dianggap peserta aktif.
 * - ANALISA: read-only.
 * - SINKRON SEMENTARA: upsert peserta aktif tanpa membersihkan seluruh data kategori.
 * - SINKRON FINAL & KUNCI: hanya dapat dilakukan ketika tahap By Number dan By Name ditutup.
 *   Final sync membangun ulang relasi pendaftaran untuk kategori+kontingen yang ada di CSV.
 * - Tidak menyentuh drawing, rundown, nilai, pemenang, pengesahan, medali, atau hasil pertandingan.
 * - Tidak menghapus master atlet; hanya relasi pendaftaran yang disinkronkan.
 */
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/config.php';

if (empty($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: login_admin.php'); exit;
}
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');
if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

const MK_SYNC_LOCK_KEY = 'pendaftaran_csv_final_locked';
const MK_SYNC_HASH_KEY = 'pendaftaran_csv_final_hash';
const MK_SYNC_TIME_KEY = 'pendaftaran_csv_final_at';
const MK_SYNC_FILE_KEY = 'pendaftaran_csv_final_file';

function h($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function mkUpper(string $v): string { return function_exists('mb_strtoupper') ? mb_strtoupper($v, 'UTF-8') : strtoupper($v); }
function mkNorm($v): string {
    $v = trim((string)$v);
    $v = preg_replace('/^\xEF\xBB\xBF/', '', $v);
    $v = preg_replace('/\s+/u', ' ', $v) ?? $v;
    $v = mkUpper($v);
    return preg_replace('/[^\p{L}\p{N}]+/u', '', $v) ?? $v;
}
function mkCleanListItem($v): string {
    $v = trim((string)$v);
    $v = preg_replace('/^\s*\d+\s*[\.\)\-:]\s*/u', '', $v) ?? $v;
    return trim($v, " \t\n\r\0\x0B|");
}
function mkSplitPipe($v): array {
    $out = [];
    foreach (preg_split('/\s*\|\s*/u', (string)$v, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $x) {
        $x = mkCleanListItem($x);
        if ($x !== '') $out[] = $x;
    }
    return $out;
}
function mkParseWaza($v): array {
    $parts = mkSplitPipe($v); $out = [];
    for ($i=1; $i<=6; $i++) $out[$i] = trim((string)($parts[$i-1] ?? ''));
    return $out;
}
function mkIsCompleted($v): bool { return mkNorm($v) === 'COMPLETED'; }
function mkHasColumn(PDO $pdo, string $table, string $column): bool {
    try {
        $st = $pdo->prepare("SHOW COLUMNS FROM `{$table}` LIKE ?");
        $st->execute([$column]);
        return (bool)$st->fetch(PDO::FETCH_ASSOC);
    } catch (Throwable $e) { return false; }
}
function mkGetSetting(PDO $pdo, string $key, string $default=''): string {
    try {
        $st = $pdo->prepare("SELECT setting_value FROM pengaturan_sistem WHERE setting_key=? LIMIT 1");
        $st->execute([$key]);
        $v = $st->fetchColumn();
        return $v === false ? $default : (string)$v;
    } catch (Throwable $e) { return $default; }
}
function mkSetSetting(PDO $pdo, string $key, string $value): void {
    $st = $pdo->prepare("SELECT setting_key FROM pengaturan_sistem WHERE setting_key=? LIMIT 1");
    $st->execute([$key]);
    if ($st->fetchColumn() !== false) {
        $pdo->prepare("UPDATE pengaturan_sistem SET setting_value=? WHERE setting_key=?")->execute([$value,$key]);
    } else {
        $pdo->prepare("INSERT INTO pengaturan_sistem(setting_key,setting_value) VALUES(?,?)")->execute([$key,$value]);
    }
}
function mkPendaftaranOpen(PDO $pdo, string $key): ?bool {
    try {
        $st = $pdo->prepare("SELECT status_buka FROM pengaturan_pendaftaran WHERE tahap_key=? LIMIT 1");
        $st->execute([$key]);
        $v = $st->fetchColumn();
        return $v === false ? null : ((int)$v === 1);
    } catch (Throwable $e) { return null; }
}
function mkResolveKontingen(PDO $pdo, string $name): ?array {
    $st = $pdo->prepare("SELECT id,nama_kontingen FROM kontingen WHERE LOWER(TRIM(nama_kontingen))=LOWER(TRIM(?)) LIMIT 1");
    $st->execute([$name]);
    if ($r=$st->fetch(PDO::FETCH_ASSOC)) return $r;
    $rows = $pdo->query("SELECT id,nama_kontingen FROM kontingen ORDER BY id")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $wanted = mkNorm($name); $hit = [];
    foreach ($rows as $r) if (mkNorm($r['nama_kontingen'] ?? '') === $wanted) $hit[] = $r;
    return count($hit) === 1 ? $hit[0] : null;
}
function mkResolveKelas(PDO $pdo, string $name): ?array {
    $st = $pdo->prepare("SELECT id,nama_kategori,jenis_lomba,kelompok_tanding,jumlah_atlet FROM master_kelas WHERE LOWER(TRIM(nama_kategori))=LOWER(TRIM(?)) LIMIT 1");
    $st->execute([$name]);
    if ($r=$st->fetch(PDO::FETCH_ASSOC)) return $r;
    $rows = $pdo->query("SELECT id,nama_kategori,jenis_lomba,kelompok_tanding,jumlah_atlet FROM master_kelas ORDER BY id")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $wanted = mkNorm($name); $hit = [];
    foreach ($rows as $r) if (mkNorm($r['nama_kategori'] ?? '') === $wanted) $hit[] = $r;
    return count($hit) === 1 ? $hit[0] : null;
}
function mkFindAthlete(PDO $pdo, int $kontingenId, string $name): ?array {
    $st=$pdo->prepare("SELECT id,nama_lengkap,tingkatan_sabuk,jenis_kelamin FROM atlet WHERE kontingen_id=? AND LOWER(TRIM(nama_lengkap))=LOWER(TRIM(?)) LIMIT 1");
    $st->execute([$kontingenId,$name]);
    if ($r=$st->fetch(PDO::FETCH_ASSOC)) return $r;
    $st=$pdo->prepare("SELECT id,nama_lengkap,tingkatan_sabuk,jenis_kelamin FROM atlet WHERE kontingen_id=? ORDER BY id");
    $st->execute([$kontingenId]); $wanted=mkNorm($name); $hit=[];
    foreach($st->fetchAll(PDO::FETCH_ASSOC)?:[] as $r) if(mkNorm($r['nama_lengkap']??'')===$wanted)$hit[]=$r;
    return count($hit)===1?$hit[0]:null;
}
function mkCsvRead(string $path): array {
    $fh = fopen($path, 'r');
    if (!$fh) throw new RuntimeException('CSV tidak dapat dibaca.');
    $hdr = fgetcsv($fh, 0, ',', '"', '\\');
    if (!is_array($hdr)) { fclose($fh); throw new RuntimeException('Header CSV tidak dapat dibaca.'); }
    $idx=[]; foreach($hdr as $i=>$v)$idx[mkNorm($v)]=$i;
    $required=['NOMORPERTANDINGAN','NO','KONTINGEN','NAMAATLET','STATUS'];
    foreach($required as $k) if(!array_key_exists($k,$idx)){ fclose($fh); throw new RuntimeException('Format CSV tidak sesuai. Kolom wajib: Nomor Pertandingan, No, Kontingen, Nama Atlet, Status.'); }
    $get=static function(array $row,string $key)use($idx):string{ $k=mkNorm($key); return isset($idx[$k])?trim((string)($row[$idx[$k]]??'')):''; };
    $rows=[];$line=1;
    while(($r=fgetcsv($fh,0,',','"','\\'))!==false){$line++;
        $kat=$get($r,'Nomor Pertandingan'); $no=$get($r,'No'); $kont=$get($r,'Kontingen'); $raw=$get($r,'Nama Atlet'); $status=$get($r,'Status');
        if($kat===''&&$kont===''&&$raw==='')continue;
        $names=mkSplitPipe($raw); $levels=mkSplitPipe($get($r,'Tingkatan'));
        $rows[]=[
            'line'=>$line,'kategori_csv'=>$kat,'no'=>$no!==''?$no:(string)$line,'kontingen_csv'=>$kont,
            'names'=>$names,'levels'=>$levels,'waza'=>mkParseWaza($get($r,'Waza')),'status_csv'=>$status,
            'completed'=>mkIsCompleted($status),
        ];
    }
    fclose($fh);
    return $rows;
}
function mkStableComposition(int $kontingenId,int $kelasId,string $no):string{
    $clean=preg_replace('/[^0-9A-Za-z_-]+/u','',trim($no))?:'X';
    return 'SYNC-K'.$kontingenId.'-C'.$kelasId.'-N'.$clean;
}
function mkCompositionSets(PDO $pdo,int $kontingenId,string $kategori):array{
    $st=$pdo->prepare("SELECT pbn.id,pbn.nama_komposisi,pbn.atlet_id,a.nama_lengkap FROM pemetaan_by_name pbn JOIN atlet a ON a.id=pbn.atlet_id WHERE pbn.kontingen_id=? AND LOWER(TRIM(pbn.kategori_tanding))=LOWER(TRIM(?)) ORDER BY pbn.id");
    $st->execute([$kontingenId,$kategori]);$out=[];
    foreach($st->fetchAll(PDO::FETCH_ASSOC)?:[] as $r){$k=trim((string)($r['nama_komposisi']??''));if($k==='')$k='__LEGACY__';$out[$k][]=$r;}
    return $out;
}
function mkSameNames(array $rows,array $names):bool{
    $a=[];foreach($rows as $r)$a[]=mkNorm($r['nama_lengkap']??'');sort($a);
    $b=array_map('mkNorm',$names);sort($b);return $a===$b;
}
function mkEnsureAthlete(PDO $pdo,int $kontingenId,string $name,string $level,string $kategori):int{
    $a=mkFindAthlete($pdo,$kontingenId,$name);
    $jk=stripos($kategori,'PUTRI')!==false?'Putri':'Putra';
    if($a){$id=(int)$a['id'];if($level!=='')$pdo->prepare("UPDATE atlet SET tingkatan_sabuk=? WHERE id=?")->execute([$level,$id]);return $id;}
    $st=$pdo->prepare("INSERT INTO atlet(nama_lengkap,kontingen_id,tingkatan_sabuk,jenis_kelamin,status_timbang) VALUES(?,?,?,?,?)");
    $st->execute([mkUpper(trim($name)),$kontingenId,$level!==''?$level:'KYU 1',$jk,'Belum Timbang']);
    return (int)$pdo->lastInsertId();
}
function mkEnsurePendaftaranAtlet(PDO $pdo,int $athleteId,int $kelasId,string $kategori,bool $hasKelas):void{
    $st=$pdo->prepare("SELECT id FROM pendaftaran_atlet WHERE atlet_id=? AND LOWER(TRIM(nama_kategori))=LOWER(TRIM(?)) LIMIT 1");$st->execute([$athleteId,$kategori]);$id=$st->fetchColumn();
    if($id!==false){if($hasKelas)$pdo->prepare("UPDATE pendaftaran_atlet SET kelas_id=?,nama_kategori=? WHERE id=?")->execute([$kelasId,$kategori,$id]);return;}
    if($hasKelas)$pdo->prepare("INSERT INTO pendaftaran_atlet(atlet_id,kelas_id,nama_kategori) VALUES(?,?,?)")->execute([$athleteId,$kelasId,$kategori]);
    else $pdo->prepare("INSERT INTO pendaftaran_atlet(atlet_id,nama_kategori) VALUES(?,?)")->execute([$athleteId,$kategori]);
}
function mkUpsertByNumber(PDO $pdo,int $kontingenId,string $kategori,int $quota):void{
    $st=$pdo->prepare("SELECT id FROM pendaftaran_by_number WHERE kontingen_id=? AND LOWER(TRIM(kategori_tanding))=LOWER(TRIM(?)) LIMIT 1");$st->execute([$kontingenId,$kategori]);$id=$st->fetchColumn();
    if($id!==false)$pdo->prepare("UPDATE pendaftaran_by_number SET kategori_tanding=?,jumlah_kuota=?,is_active=? WHERE id=?")->execute([$kategori,$quota,$quota>0?1:0,$id]);
    else $pdo->prepare("INSERT INTO pendaftaran_by_number(kontingen_id,kategori_tanding,jumlah_kuota,is_active) VALUES(?,?,?,?)")->execute([$kontingenId,$kategori,$quota,$quota>0?1:0]);
}
function mkInsertMap(PDO $pdo,int $kontingenId,string $kategori,int $athleteId,string $comp,array $waza,int $kelasId,bool $hasKelas):void{
    if($hasKelas){$sql="INSERT INTO pemetaan_by_name(kontingen_id,kategori_tanding,atlet_id,nama_komposisi,waza_1,waza_2,waza_3,waza_4,waza_5,waza_6,kelas_id) VALUES(?,?,?,?,?,?,?,?,?,?,?)";$p=[$kontingenId,$kategori,$athleteId,$comp,$waza[1],$waza[2],$waza[3],$waza[4],$waza[5],$waza[6],$kelasId];}
    else{$sql="INSERT INTO pemetaan_by_name(kontingen_id,kategori_tanding,atlet_id,nama_komposisi,waza_1,waza_2,waza_3,waza_4,waza_5,waza_6) VALUES(?,?,?,?,?,?,?,?,?,?)";$p=[$kontingenId,$kategori,$athleteId,$comp,$waza[1],$waza[2],$waza[3],$waza[4],$waza[5],$waza[6]];}
    $pdo->prepare($sql)->execute($p);
}

$locked = mkGetSetting($pdo,MK_SYNC_LOCK_KEY,'0')==='1';
$lockAt = mkGetSetting($pdo,MK_SYNC_TIME_KEY,'');
$lockFile = mkGetSetting($pdo,MK_SYNC_FILE_KEY,'');
$byNumberOpen = mkPendaftaranOpen($pdo,'by_number');
$byNameOpen = mkPendaftaranOpen($pdo,'by_name');
$error='';$message='';$analysis=[];$summary=[];

if($_SERVER['REQUEST_METHOD']==='POST'){
    try{
        $token=(string)($_POST['csrf_token']??''); if($token===''||!hash_equals((string)$_SESSION['csrf_token'],$token))throw new RuntimeException('Token CSRF tidak valid.');
        $action=(string)($_POST['action']??'analisa');
        if($action==='unlock'){
            if(trim((string)($_POST['unlock_confirm']??''))!=='BUKA DATA')throw new RuntimeException('Konfirmasi buka kunci tidak sesuai. Ketik tepat: BUKA DATA');
            $pdo->beginTransaction();mkSetSetting($pdo,MK_SYNC_LOCK_KEY,'0');mkSetSetting($pdo,MK_SYNC_TIME_KEY,date('Y-m-d H:i:s'));$pdo->commit();
            $locked=false;$message='Kunci final dibuka oleh Admin. Sinkronisasi dapat dilakukan kembali.';
        } else {
            if(empty($_FILES['file_csv'])||$_FILES['file_csv']['error']!==UPLOAD_ERR_OK)throw new RuntimeException('Pilih file Data_Pertandingan_Perkemi.csv terlebih dahulu.');
            $fileName=(string)($_FILES['file_csv']['name']??'data.csv');$tmp=(string)$_FILES['file_csv']['tmp_name'];$fileHash=hash_file('sha256',$tmp)?:'';
            $rawRows=mkCsvRead($tmp);if(!$rawRows)throw new RuntimeException('CSV tidak berisi data yang dapat diproses.');
            $groups=[];$blockers=[];$count=['completed'=>0,'not_completed'=>0,'ok'=>0,'new'=>0,'changed'=>0,'repair'=>0,'blocked'=>0];
            foreach($rawRows as $r){
                if($r['completed'])$count['completed']++;else$count['not_completed']++;
                $mk=mkResolveKelas($pdo,$r['kategori_csv']);$kg=mkResolveKontingen($pdo,$r['kontingen_csv']);
                $status='OK';$detail=[];$athletes=[];$canonicalKat=$mk['nama_kategori']??$r['kategori_csv'];$byNumberDb=null;$byNameExact=false;$paFound=0;$paExpected=count($r['names']);
                if(!$mk){$status='KELAS TIDAK ADA';$detail[]='Tidak ditemukan pada master_kelas.';$blockers[]='Kelas: '.$r['kategori_csv'];}
                if(!$kg){$status='KONTINGEN TIDAK ADA';$detail[]='Tidak ditemukan pada master kontingen.';$blockers[]='Kontingen: '.$r['kontingen_csv'];}
                if(!$r['completed']){$status='NOT COMPLETED';$detail[]='Tidak akan menjadi peserta aktif.';}
                if($mk&&$kg){
                    $stBn=$pdo->prepare("SELECT jumlah_kuota,is_active FROM pendaftaran_by_number WHERE kontingen_id=? AND LOWER(TRIM(kategori_tanding))=LOWER(TRIM(?)) LIMIT 1");$stBn->execute([(int)$kg['id'],$canonicalKat]);$byNumberDb=$stBn->fetch(PDO::FETCH_ASSOC)?:null;
                    $gkey=(int)$kg['id'].'||'.(int)$mk['id'];
                    if(!isset($groups[$gkey]))$groups[$gkey]=['kontingen'=>$kg,'kelas'=>$mk,'kategori'=>$canonicalKat,'rows'=>[],'all_rows'=>[]];
                    $groups[$gkey]['all_rows'][]=$r;
                }
                if($r['completed']&&$mk&&$kg){
                    foreach($r['names'] as $i=>$nm){$a=mkFindAthlete($pdo,(int)$kg['id'],$nm);$athletes[]=['csv'=>$nm,'db'=>$a,'level'=>$r['levels'][$i]??''];}
                    $comp=mkStableComposition((int)$kg['id'],(int)$mk['id'],$r['no']);$sets=mkCompositionSets($pdo,(int)$kg['id'],$canonicalKat);
                    $stableRows=$sets[$comp]??[];$exact=false;foreach($sets as $rows)if(mkSameNames($rows,$r['names'])){$exact=true;break;}$byNameExact=$exact;
                    $missingPa=0;foreach($athletes as $a){if(!$a['db'])continue;$st=$pdo->prepare("SELECT 1 FROM pendaftaran_atlet WHERE atlet_id=? AND LOWER(TRIM(nama_kategori))=LOWER(TRIM(?)) LIMIT 1");$st->execute([(int)$a['db']['id'],$canonicalKat]);if(!$st->fetchColumn())$missingPa++;else$paFound++;}
                    if($stableRows&&!mkSameNames($stableRows,$r['names'])){$status='BERUBAH';$detail[]='Komposisi SYNC dengan No yang sama berbeda dari CSV terbaru.';$count['changed']++;}
                    elseif(!$exact){$status='BARU / BELUM SINKRON';$detail[]='Komposisi CSV belum ditemukan sebagai satu entry di pemetaan_by_name.';$count['new']++;}
                    elseif($missingPa>0){$status='RELASI BELUM LENGKAP';$detail[]=$missingPa.' atlet belum terhubung di pendaftaran_atlet.';$count['repair']++;}
                    else{$status='OK';$count['ok']++;}
                    $groups[$gkey]['rows'][]=$r+['comp'=>$comp];
                } elseif($r['completed']&&(!$mk||!$kg)){$count['blocked']++;}
                $analysis[]=$r+['db_kelas'=>$mk,'db_kontingen'=>$kg,'canonical_kategori'=>$canonicalKat,'athletes'=>$athletes,'db_by_number'=>$byNumberDb,'db_by_name_exact'=>$byNameExact,'db_pa_found'=>$paFound,'db_pa_expected'=>$paExpected,'audit_status'=>$status,'audit_detail'=>implode(' ',$detail)];
            }
            $blockers=array_values(array_unique($blockers));

            if($action==='sync_temp' || $action==='sync_final'){
                if($locked)throw new RuntimeException('Data pendaftaran sudah dikunci FINAL. Buka kunci terlebih dahulu jika memang perlu revisi.');
                if($blockers)throw new RuntimeException('Sinkronisasi dibatalkan karena ada master yang belum ditemukan: '.implode(' | ',array_slice($blockers,0,10)));
                if($action==='sync_final'){
                    if($byNumberOpen===true||$byNameOpen===true)throw new RuntimeException('SINKRON FINAL diblokir karena tahap By Number atau By Name masih dibuka. Tutup pendaftaran terlebih dahulu.');
                    if(trim((string)($_POST['final_confirm']??''))!=='FINAL')throw new RuntimeException('Konfirmasi final tidak sesuai. Ketik tepat: FINAL');
                }
                $hasPaKelas=mkHasColumn($pdo,'pendaftaran_atlet','kelas_id');$hasMapKelas=mkHasColumn($pdo,'pemetaan_by_name','kelas_id');
                $pdo->beginTransaction();
                foreach($groups as $g){
                    $kid=(int)$g['kontingen']['id'];$kelasId=(int)$g['kelas']['id'];$kat=(string)$g['kategori'];$entries=$g['rows'];$quota=count($entries);
                    mkUpsertByNumber($pdo,$kid,$kat,$quota);
                    $desiredIds=[];
                    if($action==='sync_final'){
                        // Final: CSV Completed menjadi authoritative untuk mapping grup ini.
                        $pdo->prepare("DELETE FROM pemetaan_by_name WHERE kontingen_id=? AND LOWER(TRIM(kategori_tanding))=LOWER(TRIM(?))")->execute([$kid,$kat]);
                    }
                    foreach($entries as $entry){
                        $ids=[];
                        foreach($entry['names'] as $i=>$nm){$aid=mkEnsureAthlete($pdo,$kid,$nm,(string)($entry['levels'][$i]??''),$kat);$ids[]=$aid;$desiredIds[$aid]=true;mkEnsurePendaftaranAtlet($pdo,$aid,$kelasId,$kat,$hasPaKelas);}
                        $comp=(string)$entry['comp'];
                        if($action==='sync_temp'){
                            // Bersihkan hanya entry yang dapat diidentifikasi aman: stable key atau komposisi yang memuat atlet entry saat ini.
                            $sets=mkCompositionSets($pdo,$kid,$kat);$deleteComps=[];
                            foreach($sets as $ck=>$rows){if($ck===$comp){$deleteComps[$ck]=true;continue;}if($ck==='__LEGACY__')continue;foreach($rows as $rr)if(in_array((int)$rr['atlet_id'],$ids,true)){$deleteComps[$ck]=true;break;}}
                            foreach(array_keys($deleteComps) as $dc)$pdo->prepare("DELETE FROM pemetaan_by_name WHERE kontingen_id=? AND LOWER(TRIM(kategori_tanding))=LOWER(TRIM(?)) AND nama_komposisi=?")->execute([$kid,$kat,$dc]);
                            if($ids){$ph=implode(',',array_fill(0,count($ids),'?'));$params=array_merge([$kid,$kat],$ids);$pdo->prepare("DELETE FROM pemetaan_by_name WHERE kontingen_id=? AND LOWER(TRIM(kategori_tanding))=LOWER(TRIM(?)) AND (nama_komposisi IS NULL OR TRIM(nama_komposisi)='') AND atlet_id IN ($ph)")->execute($params);}
                        }
                        foreach($ids as $aid)mkInsertMap($pdo,$kid,$kat,$aid,$comp,$entry['waza'],$kelasId,$hasMapKelas);
                    }
                    if($action==='sync_final'){
                        // Final cleanup: untuk kategori+kontingen ini, hanya atlet Completed yang tetap terdaftar.
                        if($desiredIds){$ids=array_keys($desiredIds);$ph=implode(',',array_fill(0,count($ids),'?'));$sql="DELETE pa FROM pendaftaran_atlet pa INNER JOIN atlet a ON a.id=pa.atlet_id WHERE a.kontingen_id=? AND LOWER(TRIM(pa.nama_kategori))=LOWER(TRIM(?)) AND pa.atlet_id NOT IN ($ph)";$pdo->prepare($sql)->execute(array_merge([$kid,$kat],$ids));}
                        else{$pdo->prepare("DELETE pa FROM pendaftaran_atlet pa INNER JOIN atlet a ON a.id=pa.atlet_id WHERE a.kontingen_id=? AND LOWER(TRIM(pa.nama_kategori))=LOWER(TRIM(?))")->execute([$kid,$kat]);}
                    }
                }
                if($action==='sync_final'){
                    mkSetSetting($pdo,MK_SYNC_LOCK_KEY,'1');mkSetSetting($pdo,MK_SYNC_HASH_KEY,$fileHash);mkSetSetting($pdo,MK_SYNC_TIME_KEY,date('Y-m-d H:i:s'));mkSetSetting($pdo,MK_SYNC_FILE_KEY,$fileName);
                }
                $pdo->commit();
                if($action==='sync_final'){$locked=true;$lockAt=date('Y-m-d H:i:s');$lockFile=$fileName;$message='SINKRON FINAL selesai dan data pendaftaran DIKUNCI. Hanya peserta Completed pada CSV final yang dipertahankan untuk grup yang terdapat di file.';}
                else{$message='SINKRON SEMENTARA selesai. Peserta Completed diperbarui tanpa melakukan cleanup final terhadap seluruh relasi lama.';}
            } else {$message='ANALISA selesai. Belum ada perubahan database.';}
            $summary=$count;
        }
    }catch(Throwable $e){if(isset($pdo)&&$pdo->inTransaction())$pdo->rollBack();$error=$e->getMessage();}
}

$locked = mkGetSetting($pdo,MK_SYNC_LOCK_KEY,'0')==='1';
$lockAt = mkGetSetting($pdo,MK_SYNC_TIME_KEY,$lockAt);
$lockFile = mkGetSetting($pdo,MK_SYNC_FILE_KEY,$lockFile);
?>
<!doctype html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Import & Sinkronisasi Pendaftaran - MassKenshi</title>
<style>
:root{color-scheme:dark}*{box-sizing:border-box}body{margin:0;background:#0b1220;color:#e5edf8;font-family:Arial,Helvetica,sans-serif}.wrap{max-width:1600px;margin:auto;padding:24px}.card{background:#111b2e;border:1px solid #30415e;border-radius:16px;padding:18px;margin-bottom:18px}.head{display:flex;gap:16px;justify-content:space-between;align-items:flex-start;flex-wrap:wrap}h1{margin:0 0 7px;font-size:27px}.muted{color:#8ea4c4}.badge{display:inline-block;padding:7px 11px;border-radius:999px;font-weight:800;font-size:12px}.green{background:#063c33;color:#65f0c3}.red{background:#4b1420;color:#ff9da8}.amber{background:#4a3510;color:#ffd36a}.blue{background:#12355f;color:#8dc5ff}.row{display:flex;gap:10px;align-items:center;flex-wrap:wrap}input[type=file],input[type=text]{background:#09111f;color:#e5edf8;border:1px solid #425474;border-radius:10px;padding:10px}.btn{border:0;border-radius:10px;padding:11px 14px;font-weight:900;cursor:pointer}.btn-a{background:#1976d2;color:white}.btn-t{background:#0f9b77;color:white}.btn-f{background:#c62828;color:white}.btn-u{background:#d97706;color:white}.btn:disabled{opacity:.45;cursor:not-allowed}.msg{font-weight:800}.err{background:#44131a;border-color:#7f1d1d;color:#fecaca}.grid{display:grid;grid-template-columns:repeat(6,minmax(130px,1fr));gap:10px}.stat{background:#09111f;border:1px solid #2b3a55;border-radius:12px;padding:12px}.stat b{display:block;font-size:24px;margin-top:5px}.scroll{overflow:auto;max-height:66vh}table{width:100%;border-collapse:collapse;font-size:12px;min-width:1200px}th,td{padding:9px;border-bottom:1px solid #2e3b52;text-align:left;vertical-align:top}th{position:sticky;top:0;background:#1b2940;z-index:2}.s-ok{color:#65f0c3}.s-bad{color:#ff969f}.s-warn{color:#ffd36a}.s-info{color:#8dc5ff}.dangerbox{border:1px solid #7f1d1d;background:#2c1016;border-radius:12px;padding:12px}.safe{border:1px solid #166534;background:#082b22;border-radius:12px;padding:12px}@media(max-width:900px){.grid{grid-template-columns:repeat(2,1fr)}}
</style></head><body><div class="wrap">
<div class="card head"><div><h1>Import & Sinkronisasi Pendaftaran</h1><div class="muted">V2 · Upload CSV → Analisa 3 lapis → Sinkron Sementara → Verifikasi → Sinkron Final & Kunci</div></div><div><?php if($locked):?><span class="badge red">🔒 FINAL TERKUNCI</span><?php else:?><span class="badge green">🔓 BELUM DIKUNCI</span><?php endif;?></div></div>
<div class="card"><div class="row"><span class="badge <?=$byNumberOpen===true?'amber':'green'?>">By Number: <?=$byNumberOpen===true?'BUKA':($byNumberOpen===false?'TUTUP':'TIDAK TERBACA')?></span><span class="badge <?=$byNameOpen===true?'amber':'green'?>">By Name: <?=$byNameOpen===true?'BUKA':($byNameOpen===false?'TUTUP':'TIDAK TERBACA')?></span><?php if($locked):?><span class="muted">Final: <?=h($lockAt)?> · <?=h($lockFile)?></span><?php endif;?></div></div>
<?php if($error):?><div class="card err"><b>GAGAL:</b> <?=h($error)?></div><?php endif;?>
<?php if($message):?><div class="card safe msg"><?=h($message)?></div><?php endif;?>
<div class="card">
<form method="post" enctype="multipart/form-data"><input type="hidden" name="csrf_token" value="<?=h($_SESSION['csrf_token'])?>"><div class="row"><input type="file" name="file_csv" accept=".csv" required><button class="btn btn-a" name="action" value="analisa">1. ANALISA PERUBAHAN</button><button class="btn btn-t" name="action" value="sync_temp" <?=$locked?'disabled':''?> onclick="return confirm('Sinkron sementara? Hanya peserta Completed yang di-upsert. Cleanup final belum dilakukan.')">2. SINKRON SEMENTARA</button></div><div class="dangerbox" style="margin-top:14px"><b>SINKRON FINAL</b><div class="muted" style="margin:6px 0 10px">Hanya boleh setelah By Number + By Name ditutup. Untuk grup yang ada di CSV, relasi yang tidak lagi Completed akan dibersihkan dan data kemudian dikunci.</div><div class="row"><input type="text" name="final_confirm" placeholder="Ketik FINAL"><button class="btn btn-f" name="action" value="sync_final" <?=$locked?'disabled':''?> onclick="return confirm('YAKIN melakukan SINKRON FINAL dan mengunci data pendaftaran? Nilai/drawing/rundown tidak disentuh.')">3. SINKRON FINAL & KUNCI</button></div></div></form>
<?php if($locked):?><hr style="border:0;border-top:1px solid #334155;margin:18px 0"><form method="post"><input type="hidden" name="csrf_token" value="<?=h($_SESSION['csrf_token'])?>"><div class="row"><input type="text" name="unlock_confirm" placeholder="Ketik BUKA DATA"><button class="btn btn-u" name="action" value="unlock" onclick="return confirm('Buka kunci final? Gunakan hanya jika memang ada revisi resmi setelah finalisasi.')">BUKA KUNCI FINAL</button></div></form><?php endif;?>
</div>
<?php if($summary):?><div class="card grid"><div class="stat">Completed<b><?=h($summary['completed']??0)?></b></div><div class="stat">Not Completed<b><?=h($summary['not_completed']??0)?></b></div><div class="stat">OK<b><?=h($summary['ok']??0)?></b></div><div class="stat">Baru<b><?=h($summary['new']??0)?></b></div><div class="stat">Berubah/Repair<b><?=h(($summary['changed']??0)+($summary['repair']??0))?></b></div><div class="stat">Blocker<b><?=h($summary['blocked']??0)?></b></div></div><?php endif;?>
<?php if($analysis):?><div class="card scroll"><table><thead><tr><th>Baris</th><th>Kategori CSV</th><th>Kategori Master</th><th>No</th><th>Kontingen</th><th>Komposisi CSV</th><th>Status CSV</th><th>By Number DB</th><th>By Name DB</th><th>pendaftaran_atlet</th><th>Audit</th><th>Detail</th></tr></thead><tbody><?php foreach($analysis as $r):$s=$r['audit_status'];$cls=$s==='OK'?'s-ok':($s==='NOT COMPLETED'?'s-warn':(($s==='BARU / BELUM SINKRON'||$s==='RELASI BELUM LENGKAP')?'s-info':'s-bad'));?><tr><td><?=h($r['line'])?></td><td><?=h($r['kategori_csv'])?></td><td><?=h($r['canonical_kategori'])?></td><td><?=h($r['no'])?></td><td><?=h($r['kontingen_csv'])?></td><td><?=h(implode(' & ',$r['names']))?></td><td><?=h($r['status_csv'])?></td><td><?php $bn=$r['db_by_number']??null; if($bn):?><span class="s-ok">ADA · kuota <?=h($bn['jumlah_kuota']??0)?> · <?=!empty($bn['is_active'])?'AKTIF':'NONAKTIF'?></span><?php else:?><span class="s-bad">TIDAK ADA</span><?php endif;?></td><td><?=!empty($r['db_by_name_exact'])?'<span class="s-ok">KOMPOSISI ADA</span>':'<span class="s-bad">BELUM ADA</span>'?></td><td><?php if(!empty($r['completed'])):?><span class="<?=((int)($r['db_pa_found']??0)===(int)($r['db_pa_expected']??0))?'s-ok':'s-bad'?>"><?=h($r['db_pa_found']??0)?>/<?=h($r['db_pa_expected']??0)?> atlet</span><?php else:?><span class="muted">-</span><?php endif;?></td><td class="<?=$cls?>"><b><?=h($s)?></b></td><td><?=h($r['audit_detail'])?></td></tr><?php endforeach;?></tbody></table></div><?php endif;?>
<div class="card muted"><b>Batas perubahan modul:</b> hanya tabel pendaftaran/master atlet yang diperlukan untuk sinkronisasi. Modul tidak melakukan UPDATE/DELETE pada drawing, rundown_detail, hasil_embu, log_skor_bagan, pengesahan, medali, atau tabel hasil pertandingan.</div>
</div></body></html>
