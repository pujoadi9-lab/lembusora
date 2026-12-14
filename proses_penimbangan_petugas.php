<?php
// PATCH V13: server-side auto LULUS / TIDAK LULUS sesuai range kelas Randori.
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once __DIR__ . '/config.php';
if (empty($_SESSION['petugas_timbang_logged_in']) || $_SESSION['petugas_timbang_logged_in'] !== true) { header('Location: penimbangan_access.php'); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: penimbangan_petugas.php'); exit; }

$csrfSession=(string)($_SESSION['petugas_timbang_csrf']??'');
$csrfInput=(string)($_POST['csrf_token']??'');
if($csrfSession==='' || !hash_equals($csrfSession,$csrfInput)){
    $_SESSION['notif_pesan']='Token keamanan tidak valid atau kedaluwarsa.';
    $_SESSION['notif_tipe']='gagal';
    header('Location: penimbangan_petugas.php');
    exit;
}

function pptParseRange(string $kategori): array {
    $k = strtoupper(str_replace(',', '.', trim($kategori)));

    if (preg_match('/(?:≤|<=)\s*(\d+(?:\.\d+)?)/u', $k, $m)) {
        return ['min'=>null,'max'=>(float)$m[1],'min_exclusive'=>false];
    }
    if (preg_match('/>\s*(\d+(?:\.\d+)?)\s*(?:KG)?\s*[-–]\s*(\d+(?:\.\d+)?)/u', $k, $m)) {
        return ['min'=>(float)$m[1],'max'=>(float)$m[2],'min_exclusive'=>true];
    }
    if (preg_match('/>\s*(\d+(?:\.\d+)?)\s*(?:KG)?/u', $k, $m)) {
        return ['min'=>(float)$m[1],'max'=>null,'min_exclusive'=>true];
    }
    if (preg_match('/(\d+(?:\.\d+)?)\s*(?:KG)?\s*[-–]\s*(\d+(?:\.\d+)?)/u', $k, $m)) {
        return ['min'=>(float)$m[1],'max'=>(float)$m[2],'min_exclusive'=>false];
    }
    if (preg_match('/(\d+(?:\.\d+)?)\s*KG/u', $k, $m)) {
        return ['min'=>null,'max'=>(float)$m[1],'min_exclusive'=>false];
    }
    return ['min'=>null,'max'=>null,'min_exclusive'=>false];
}

function pptWeightInRange(float $weight, array $range): bool {
    if ($weight <= 0) return false;
    if ($range['min'] === null && $range['max'] === null) return false;

    if ($range['min'] !== null) {
        if (!empty($range['min_exclusive'])) {
            if (!($weight > (float)$range['min'])) return false;
        } else {
            if (!($weight >= (float)$range['min'])) return false;
        }
    }
    if ($range['max'] !== null && !($weight <= (float)$range['max'])) return false;
    return true;
}

$atlet_id=(int)($_POST['atlet_id']??0);

$beratRaw = trim((string)($_POST['berat_badan_aktual'] ?? ''));
$beratRaw = str_replace(',', '.', $beratRaw);
$berat_badan_aktual = is_numeric($beratRaw) ? (float)$beratRaw : -1;

$status_timbang=trim((string)($_POST['status_timbang']??'Belum Timbang'));
$current_kategori=trim((string)($_POST['current_kategori']??''));

$allowed=['Belum Timbang','Lulus','Tidak Lulus','Gagal','Naik Kelas','Turun Kelas'];
if($atlet_id<=0 || $current_kategori==='' || !in_array($status_timbang,$allowed,true) || $berat_badan_aktual<0){
    $_SESSION['notif_pesan']='Data penimbangan tidak lengkap atau tidak valid.';
    $_SESSION['notif_tipe']='gagal';
    header('Location: penimbangan_petugas.php');
    exit;
}

try{
    $cek=$pdo->prepare("SELECT a.id FROM atlet a JOIN pemetaan_by_name pbn ON pbn.atlet_id=a.id JOIN master_kelas mk ON mk.nama_kategori=pbn.kategori_tanding WHERE a.id=? AND pbn.kategori_tanding=? AND LOWER(TRIM(mk.jenis_lomba))='randori' LIMIT 1");
    $cek->execute([$atlet_id,$current_kategori]);
    if(!$cek->fetchColumn()) throw new RuntimeException('Data atlet/kategori tidak sesuai. Muat ulang halaman penimbangan.');

    // Validasi server:
    // - berat kosong / nol => BELUM TIMBANG
    // - berat sesuai range => LULUS
    // - berat di luar range => TIDAK LULUS
    // Status Gagal/Naik Kelas/Turun Kelas tetap dihormati karena merupakan keputusan manual petugas.
    $range = pptParseRange($current_kategori);
    $sesuaiRange = pptWeightInRange($berat_badan_aktual, $range);
    if (in_array($status_timbang, ['Belum Timbang','Lulus','Tidak Lulus'], true)) {
        if ($berat_badan_aktual <= 0) {
            $status_timbang = 'Belum Timbang';
        } else {
            $status_timbang = $sesuaiRange ? 'Lulus' : 'Tidak Lulus';
        }
    }

    $pdo->beginTransaction();

    $stmtUpdateAtlet=$pdo->prepare("UPDATE atlet SET berat_badan_aktual=:berat, status_timbang=:status WHERE id=:id");
    $stmtUpdateAtlet->execute([
        ':berat'=>$berat_badan_aktual,
        ':status'=>$status_timbang,
        ':id'=>$atlet_id
    ]);

    if($status_timbang==='Gagal'){
        $pesan_tambahan='Atlet ditandai GAGAL dan otomatis dicoret dari daftar undian bagan pertandingan.';
    } elseif($status_timbang==='Naik Kelas' || $status_timbang==='Turun Kelas'){
        $stmtGender=$pdo->prepare("SELECT jenis_kelamin FROM atlet WHERE id=:id");
        $stmtGender->execute([':id'=>$atlet_id]);
        $gender_atlet=strtolower((string)$stmtGender->fetchColumn());
        $gender_keyword=($gender_atlet==='putra'||$gender_atlet==='l')?'%putra%':'%putri%';

        $stmtKelas=$pdo->prepare("SELECT nama_kategori FROM master_kelas WHERE LOWER(TRIM(jenis_lomba))='randori' AND LOWER(nama_kategori) LIKE :gender");
        $stmtKelas->execute([':gender'=>$gender_keyword]);
        $daftar_kelas_randori=$stmtKelas->fetchAll(PDO::FETCH_COLUMN);

        usort($daftar_kelas_randori,function($a,$b){
            preg_match('/\d+/',(string)$a,$ma);
            preg_match('/\d+/',(string)$b,$mb);
            return (($ma[0]??0)<=>($mb[0]??0));
        });

        $currentIndex=array_search($current_kategori,$daftar_kelas_randori,true);
        $target_kategori=null;

        if($currentIndex!==false){
            if($status_timbang==='Naik Kelas' && isset($daftar_kelas_randori[$currentIndex+1])) {
                $target_kategori=$daftar_kelas_randori[$currentIndex+1];
            } elseif($status_timbang==='Turun Kelas' && isset($daftar_kelas_randori[$currentIndex-1])) {
                $target_kategori=$daftar_kelas_randori[$currentIndex-1];
            }
        }

        if($target_kategori){
            $stmtMove=$pdo->prepare("UPDATE pemetaan_by_name SET kategori_tanding=:new_kat WHERE atlet_id=:id AND kategori_tanding=:old_kat");
            $stmtMove->execute([
                ':new_kat'=>$target_kategori,
                ':id'=>$atlet_id,
                ':old_kat'=>$current_kategori
            ]);
            $pesan_tambahan='Atlet berhasil dipindahkan secara otomatis ke kelas '.$target_kategori.'.';
        } else {
            $pesan_tambahan='Batas kelas maksimal/minimal tercapai. Atlet tetap di kelas asal dengan status '.$status_timbang.'.';
        }
    } elseif($status_timbang==='Lulus'){
        $pesan_tambahan='Berat sesuai range kelas. Status otomatis LULUS.';
    } elseif($status_timbang==='Tidak Lulus'){
        $pesan_tambahan='Berat di luar range kelas. Status otomatis TIDAK LULUS.';
    } else {
        $pesan_tambahan='Berat belum diisi. Status BELUM TIMBANG.';
    }

    $pdo->commit();
    $_SESSION['notif_pesan']='Penimbangan Tersimpan! '.$pesan_tambahan;
    $_SESSION['notif_tipe']='sukses';
    header('Location: penimbangan_petugas.php');
    exit;

}catch(Throwable $e){
    if($pdo->inTransaction()) $pdo->rollBack();
    $_SESSION['notif_pesan']='Gagal memproses sistem: '.$e->getMessage();
    $_SESSION['notif_tipe']='gagal';
    header('Location: penimbangan_petugas.php');
    exit;
}
?>
