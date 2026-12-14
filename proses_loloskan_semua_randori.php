<?php
// MassKenshi V84 - Mass Pass Randori khusus MODE UJI COBA
session_start();
require_once 'auth_check.php';
require_once 'config.php';

function kembaliMass(string $pesan, string $tipe='gagal'): void {
    $_SESSION['notif_pesan']=$pesan; $_SESSION['notif_tipe']=$tipe;
    header('Location: penimbangan_randori.php'); exit;
}
if ($_SERVER['REQUEST_METHOD']!=='POST') { http_response_code(405); kembaliMass('Permintaan tidak diizinkan.'); }
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in']!==true) { http_response_code(403); kembaliMass('Akses ditolak.'); }
$stoken=(string)($_SESSION['penimbangan_admin_csrf']??''); $itoken=(string)($_POST['csrf_token']??'');
if($stoken===''||$itoken===''||!hash_equals($stoken,$itoken)){ http_response_code(419); kembaliMass('Token keamanan tidak valid. Muat ulang halaman.'); }
if((string)($_POST['source']??'')!=='admin' || (string)($_POST['mode']??'')!=='test' || (string)($_POST['konfirmasi']??'')!=='LOLOSKAN SEMUA RANDORI'){
    kembaliMass('Konfirmasi MODE UJI COBA tidak valid.');
}

function normMassV84(string $s): string {
    $s=strtoupper(trim($s));
    $s=str_replace(['≤','≥','–','—','−','_','/','\\','(',')','[',']','{','}',',','.',':',';'],[' <= ',' >= ','-','-','-',' ',' ',' ',' ',' ',' ',' ',' ',' ',' ',' '],$s);
    $s=preg_replace('/\s+/u',' ',$s)??$s; return trim($s);
}
function hasColumnMassV84(PDO $pdo,string $table,string $column): bool {
    static $cache=[]; $k=$table.'.'.$column; if(isset($cache[$k]))return $cache[$k];
    if(!preg_match('/^[A-Za-z0-9_]+$/',$table)||!preg_match('/^[A-Za-z0-9_]+$/',$column))return false;
    try{$st=$pdo->query("SHOW COLUMNS FROM `{$table}` LIKE ".$pdo->quote($column));return $cache[$k]=(bool)$st->fetch(PDO::FETCH_ASSOC);}catch(Throwable $e){error_log('V84 mass column: '.$e->getMessage());return $cache[$k]=false;}
}
function anyRandoriOfficialEvidenceV84(PDO $pdo): bool {
    foreach(['hasil_drawing','pertandingan','rundown_detail','jadwal_pertandingan'] as $table){
        if(!hasColumnMassV84($pdo,$table,'kelas_id'))continue;
        try{
            $sql="SELECT 1 FROM `{$table}` t JOIN master_kelas mk ON mk.id=t.kelas_id WHERE LOWER(TRIM(mk.jenis_lomba))='randori' LIMIT 1";
            if($pdo->query($sql)->fetchColumn())return true;
        }catch(Throwable $e){error_log('V84 mass evidence '.$table.': '.$e->getMessage());}
    }
    return false;
}

try{
    if(anyRandoriOfficialEvidenceV84($pdo)){
        kembaliMass('MODE UJI COBA dikunci karena sudah ada Drawing/Jadwal/Pertandingan Randori. Reset data ujicoba terlebih dahulu.');
    }

    $masterById=[]; $masterByNorm=[];
    $st=$pdo->query("SELECT id,nama_kategori,jenis_lomba,status_aktif FROM master_kelas");
    foreach($st->fetchAll(PDO::FETCH_ASSOC) as $mk){
        $id=(int)$mk['id']; $masterById[$id]=$mk; $masterByNorm[normMassV84((string)$mk['nama_kategori'])][]=$mk;
    }

    $rows=$pdo->query("SELECT id,atlet_id,COALESCE(kelas_id,0) kelas_id,nama_kategori FROM pendaftaran_atlet")->fetchAll(PDO::FETCH_ASSOC);
    $target=[]; $skippedInvalid=0;
    foreach($rows as $r){
        $kid=(int)$r['kelas_id']; $isRandori=false;
        if($kid>0){
            if(!isset($masterById[$kid])){$skippedInvalid++;continue;}
            $mk=$masterById[$kid];
            $isRandori=(strtolower(trim((string)$mk['jenis_lomba']))==='randori' && (int)$mk['status_aktif']===1);
        }else{
            $norm=normMassV84((string)$r['nama_kategori']);
            $matches=array_values(array_filter($masterByNorm[$norm]??[],static fn($mk)=>strtolower(trim((string)$mk['jenis_lomba']))==='randori' && (int)$mk['status_aktif']===1));
            if(count($matches)===1)$isRandori=true;
            elseif(strpos($norm,'RANDORI')!==false)$isRandori=true; // kompatibilitas legacy murni untuk TEST MODE.
        }
        if($isRandori)$target[(int)$r['atlet_id']]=true;
    }
    $ids=array_keys($target);
    if(!$ids) kembaliMass('Tidak ada atlet Randori aktif yang dapat diloloskan.');

    $pdo->beginTransaction();
    $up=$pdo->prepare("UPDATE atlet SET status_timbang='Lulus' WHERE id=?");
    foreach($ids as $id)$up->execute([$id]);
    $pdo->commit();

    error_log('MassKenshi V84 TEST mass-pass Randori admin count='.count($ids).' skipped_invalid='.$skippedInvalid);
    $msg='MODE UJI COBA: '.count($ids).' atlet Randori diberi status LULUS. Berat badan dan kelas tidak diubah.';
    if($skippedInvalid>0)$msg.=' '.$skippedInvalid.' pendaftaran dengan referensi kelas tidak valid dilewati.';
    kembaliMass($msg,'sukses');
}catch(Throwable $e){
    if($pdo->inTransaction())$pdo->rollBack();
    error_log('MassKenshi V84 mass-pass: '.$e->getMessage());
    kembaliMass('Gagal menjalankan mass-pass ujicoba. Tidak ada perubahan sebagian yang dipertahankan.','gagal');
}
