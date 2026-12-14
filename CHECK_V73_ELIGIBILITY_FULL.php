<?php
/** MassKenshi V73 checker */
header('Content-Type: text/plain; charset=UTF-8');
require_once __DIR__ . '/config.php';
$fail=[]; $warn=[];
function v73c_ok($msg){ echo "[OK] {$msg}\n"; }
function v73c_fail(&$fail,$msg){ $fail[]=$msg; echo "[GAGAL] {$msg}\n"; }
function v73c_warn(&$warn,$msg){ $warn[]=$msg; echo "[PERLU KONFIGURASI] {$msg}\n"; }
function v73c_table(PDO $pdo,string $t):bool{$s=$pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?");$s->execute([$t]);return (int)$s->fetchColumn()===1;}
function v73c_col(PDO $pdo,string $t,string $c):bool{$s=$pdo->prepare("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=?");$s->execute([$t,$c]);return (int)$s->fetchColumn()===1;}
function v73c_marker(string $file,string $marker):bool{return is_file(__DIR__.'/'.$file) && strpos((string)file_get_contents(__DIR__.'/'.$file),$marker)!==false;}

echo "MASSKENSHI V73 - ELIGIBILITY FULL CHECKER\n";
echo "=========================================\n\n";

if (!isset($pdo) || !($pdo instanceof PDO)) exit("[GAGAL] PDO tidak tersedia.\n");

$markers=[
 ['eligibility_engine.php','MASSKENSHI V73 - FULL ELIGIBILITY ENFORCEMENT'],
 ['pengaturan_eligibility.php','MASSKENSHI V73 ELIGIBILITY FULL ENFORCEMENT'],
 ['proses_pengaturan_eligibility.php','V73 FULL ENFORCEMENT'],
 ['database_atlet.php','MASSKENSHI V73 ELIGIBILITY DATA READINESS'],
 ['pendaftaran_by_name.php','MASSKENSHI V73 BY NAME ELIGIBILITY ENFORCEMENT'],
];
foreach($markers as [$f,$m]){
 if(v73c_marker($f,$m)) v73c_ok("Marker {$f}"); else v73c_fail($fail,"Marker V73 tidak ditemukan pada {$f}");
}

echo "\n=== DATABASE ===\n";
$checks=[
 ['config_eligibility_kejuaraan',['tanggal_kejuaraan','require_edu_verified_default']],
 ['kelas_eligibility_rule',['jenjang_pendidikan_rule','require_edu_verified']],
 ['atlet_education_profile',['jenjang_pendidikan','kelas_sekolah','nama_sekolah','nisn','status_verifikasi']],
 ['eligibility_validation_log',['status_validasi','detail_json']],
 ['eligibility_rule_snapshot',['config_json']],
];
foreach($checks as [$t,$cols]){
 if(!v73c_table($pdo,$t)){v73c_fail($fail,"Tabel {$t} belum ada");continue;}
 v73c_ok("Tabel {$t}");
 foreach($cols as $c){ if(v73c_col($pdo,$t,$c)) v73c_ok("Kolom {$t}.{$c}"); else v73c_fail($fail,"Kolom {$t}.{$c} belum ada"); }
}

echo "\n=== ENGINE ===\n";
if(is_file(__DIR__.'/eligibility_engine.php')) require_once __DIR__.'/eligibility_engine.php';
$funcs=['mkEligibilityConfig','mkEligibilityPreview','mkEligibilityResolveKelasByKategori','mkEligibilityNormalizeGender','mkEligibilityNormalizeJenjang','mkEligibilityTingkatanScore','mkEligibilityDataReadiness'];
foreach($funcs as $fn){ if(function_exists($fn)) v73c_ok("{$fn} tersedia"); else v73c_fail($fail,"{$fn} tidak tersedia"); }
if(function_exists('mkEligibilityNormalizeGender')){
 if(mkEligibilityNormalizeGender('L')==='PUTRA' && mkEligibilityNormalizeGender('Perempuan')==='PUTRI') v73c_ok('Normalisasi gender');
 else v73c_fail($fail,'Normalisasi gender gagal');
}
if(function_exists('mkEligibilityNormalizeJenjang')){
 if(mkEligibilityNormalizeJenjang('SMK')==='SMA' && mkEligibilityNormalizeJenjang('SMP')==='SMP') v73c_ok('Normalisasi jenjang sekolah');
 else v73c_fail($fail,'Normalisasi jenjang sekolah gagal');
}
if(function_exists('mkEligibilityTingkatanScore')){
 $k3=mkEligibilityTingkatanScore('3 KYU');$k1=mkEligibilityTingkatanScore('1 KYU');$d1=mkEligibilityTingkatanScore('1 DAN');
 if($k3!==null && $k1!==null && $d1!==null && $k3<$k1 && $k1<$d1) v73c_ok('Urutan tingkatan Kyu/Dan');
 else v73c_fail($fail,'Urutan tingkatan Kyu/Dan gagal');
}

echo "\n=== KONFIGURASI AKTIF ===\n";
if(function_exists('mkEligibilityConfig')){
 $cfg=mkEligibilityConfig($pdo);
 echo "Engine          : ".(!empty($cfg['enabled'])?'ON':'OFF')."\n";
 echo "Mode            : ".($cfg['mode_klasifikasi']??'-')."\n";
 echo "Acuan Usia      : ".($cfg['tanggal_acuan_mode']??'-')."\n";
 echo "Tgl Kejuaraan   : ".($cfg['tanggal_kejuaraan']??'-')."\n";
 echo "Tgl Tetap       : ".($cfg['tanggal_acuan_tetap']??'-')."\n";
 echo "Verifikasi EDU  : ".(!empty($cfg['require_edu_verified_default'])?'WAJIB':'TIDAK WAJIB')."\n";
 if(empty($cfg['enabled'])) v73c_warn($warn,'Engine masih OFF. Aktifkan jika kejuaraan memakai eligibility.');
 if(!empty($cfg['enabled']) && in_array(($cfg['mode_klasifikasi']??''),['USIA','USIA_EDU'],true) && function_exists('mkEligibilityTanggalAcuan') && !mkEligibilityTanggalAcuan($pdo,null)){
   v73c_warn($warn,'Mode usia aktif tetapi tanggal acuan belum tersedia.');
 }
}
try{
 $n=(int)$pdo->query("SELECT COUNT(*) FROM kelas_eligibility_rule WHERE enabled=1 AND status_rule='AKTIF'")->fetchColumn();
 echo "Rule kelas aktif : {$n}\n";
 if($n===0) v73c_warn($warn,'Belum ada rule eligibility per kelas yang diaktifkan.');
}catch(Throwable $e){}

echo "\n";
if(!$fail){
 echo "STATUS: LULUS - V73 terpasang.\n";
 if($warn) echo "Catatan: instalasi lulus, tetapi ada konfigurasi yang masih perlu disetel.\n";
}else{
 echo "STATUS: GAGAL - ".count($fail)." pemeriksaan belum lulus.\n";
}
