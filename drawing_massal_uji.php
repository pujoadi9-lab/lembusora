<?php
// MASSKENSHI - DRAWING MASSAL UJI V2
// V2 SNAPSHOT CROSSOVER SYNC:
// - Menyimpan drawing_rule_snapshot saat drawing massal berhasil.
// - Randori pool_advance_mode (crossover / juara_pool) ikut dikunci.
// - Snapshot lama dari uji sebelumnya di-UPDATE agar mengikuti pengaturan aktif saat uji baru.
// - Menyediakan aksi SINKRON SNAPSHOT UJI untuk hasil massal lama tanpa perlu drawing ulang.
// MASSKENSHI - DRAWING MASSAL UJI V1
// KHUSUS SIMULASI / UJI COBA. Bukan pengganti Drawing Resmi 3 Putaran.
//
// Tujuan:
// - Memproses semua kelas berstatus Belum Diundi yang sudah siap.
// - Menggunakan peserta authoritative yang sama: pendaftaran_atlet -> fallback pemetaan_by_name.
// - Randori tetap wajib status_timbang = Lulus.
// - Mengikuti Snapshot/Override/Pengaturan Aktif melalui mkV58ResolveSistemKelas().
// - Embu 37-81 mengikuti aturan pool aktif 5-9 pool.
// - Kelas yang belum siap DILEWATI, tidak dipaksa.
// - Menulis hasil_drawing + status_drawing agar tahap Jadwal/Rundown dapat diuji.
//
// Catatan: modul ini sengaja TIDAK mengisi audit 3-putaran resmi.
// Reset uji/drawing ulang harus dilakukan sebelum event resmi.

if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__.'/auth_check.php';
require_once __DIR__.'/config.php';
require_once __DIR__.'/aturan_pool.php';
require_once __DIR__.'/aturan_sistem_aktif.php';

if (empty($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: login_admin.php');
    exit;
}
if (empty($_SESSION['drawing_massal_uji_csrf'])) {
    $_SESSION['drawing_massal_uji_csrf'] = bin2hex(random_bytes(32));
}
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

function dmH($v){ return htmlspecialchars((string)$v, ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8'); }

function dmNorm(string $s): string {
    $s = strtoupper(trim($s));
    $s = str_replace(
        ['≤','≥','–','—','−','_','/','\\','(',')','[',']','{','}',',','.',':',';'],
        [' <= ',' >= ','-','-','-',' ',' ',' ',' ',' ',' ',' ',' ',' ',' ',' '],
        $s
    );
    $s = preg_replace('/\s+/u',' ',$s) ?? $s;
    return trim($s);
}
function dmJenisEmbu(string $s): string {
    $n=dmNorm($s);
    if(strpos($n,'TANDOKU')!==false || strpos($n,'SOLO')!==false || strpos($n,'PERORANGAN')!==false) return 'TANDOKU';
    if(strpos($n,'BERPASANGAN')!==false || strpos($n,'PAIR')!==false) return 'BERPASANGAN';
    if(strpos($n,'BEREGU')!==false || strpos($n,'TEAM')!==false || strpos($n,'GROUP')!==false) return 'BEREGU';
    return '';
}
function dmGender(string $s): string {
    $n=dmNorm($s);
    if(strpos($n,'CAMPURAN')!==false || strpos($n,'MIX')!==false) return 'CAMPURAN';
    if(strpos($n,'PUTRI')!==false || strpos($n,'WOMEN')!==false || strpos($n,'FEMALE')!==false) return 'PUTRI';
    if(strpos($n,'PUTRA')!==false || strpos($n,'MEN')!==false || strpos($n,'MALE')!==false) return 'PUTRA';
    return '';
}
function dmTingkat(string $s): string {
    $n=dmNorm($s);
    if(strpos($n,'YUDANSHA')!==false || preg_match('/\bDAN\b/u',$n)) return 'YUDANSHA';
    if(strpos($n,'KYUKENSHI')!==false || strpos($n,'KYU KENSHI')!==false || preg_match('/\bKYU\b/u',$n)) {
        preg_match_all('/\bKYU\s*([0-9]+)\b/u',$n,$m);
        if(!empty($m[1])) {
            $nums=array_values(array_unique(array_map('intval',$m[1]))); sort($nums);
            return 'KYU:'.implode(',',$nums);
        }
        return 'KYU';
    }
    return '';
}
function dmRandoriSignature(string $s): string {
    $n=dmNorm($s);
    if(strpos($n,'RANDORI')===false) return '';
    $gender=dmGender($n); if($gender==='') return '';
    preg_match_all('/\d+(?:[.,]\d+)?/u',$n,$m);
    $nums=[];
    foreach(($m[0]??[]) as $v){
        $num=(float)str_replace(',','.',$v);
        if($num>0 && $num<200) $nums[(string)$num]=$num;
    }
    $nums=array_values($nums); sort($nums,SORT_NUMERIC);
    if(count($nums)>=2){ $shape='RANGE'; $keyNums=[reset($nums),end($nums)]; }
    elseif(count($nums)===1){
        $one=$nums[0];
        if(strpos($n,'<=')!==false || strpos($n,'< =')!==false || strpos($n,'MAKS')!==false || strpos($n,'SAMPAI')!==false) $shape='LE';
        elseif(strpos($n,'>')!==false || strpos($n,'DI ATAS')!==false || strpos($n,'PLUS')!==false) $shape='GT';
        else $shape='ONE';
        $keyNums=[$one];
    } else return '';
    return $gender.'|'.$shape.'|'.implode('-',array_map(static fn($x)=>rtrim(rtrim(number_format((float)$x,2,'.',''),'0'),'.'),$keyNums));
}
function dmRandoriEq(string $a,string $b): bool {
    $sa=dmRandoriSignature($a); $sb=dmRandoriSignature($b);
    if($sa===''||$sb==='') return false;
    if($sa===$sb) return true;
    $pa=explode('|',$sa); $pb=explode('|',$sb);
    return count($pa)===3 && count($pb)===3 && $pa[0]===$pb[0] && $pa[2]===$pb[2] && ($pa[1]==='ONE'||$pb[1]==='ONE');
}
function dmKategoriEq(string $master,string $kelompok,string $mapped,string $jenis): bool {
    $m=dmNorm($master); $k=dmNorm($kelompok); $x=dmNorm($mapped);
    if($x==='' ) return false;
    if($x===$m) return true;
    if(strtoupper(trim($jenis))==='RANDORI') return dmRandoriEq($master,$mapped);

    $tm=dmJenisEmbu($m.' '.$k); $tx=dmJenisEmbu($x);
    if($tm!=='' && $tx!=='' && $tm!==$tx) return false;
    $gm=dmGender($m.' '.$k); $gx=dmGender($x);
    if($gm!=='' && $gx!=='' && $gm!==$gx) return false;
    $am=dmTingkat($m); $ax=dmTingkat($x);
    if($am!=='' && $ax!==''){
        if($am==='YUDANSHA'||$ax==='YUDANSHA'){ if($am!==$ax) return false; }
        elseif(str_starts_with($am,'KYU:') && str_starts_with($ax,'KYU:') && $am!==$ax) return false;
    }
    return $tm!=='' && $tx===$tm;
}

function dmLoadRows(PDO $pdo,int $kelasId,string $kategori,string $kelompok,string $jenis,bool $wajibLulus): array {
    $out=[];$seen=[];

    // pendaftaran_atlet authoritative
    try{
        $sql="SELECT pa.id mapping_id,COALESCE(pa.kelas_id,0) kelas_id,COALESCE(pa.nama_kategori,'') kategori_tanding,
                    pa.atlet_id,a.kontingen_id,a.nama_lengkap,COALESCE(a.status_timbang,'') status_timbang,k.nama_kontingen
             FROM pendaftaran_atlet pa
             JOIN atlet a ON a.id=pa.atlet_id
             LEFT JOIN kontingen k ON k.id=a.kontingen_id
             WHERE pa.atlet_id IS NOT NULL AND pa.atlet_id>0
             ORDER BY k.nama_kontingen,a.nama_lengkap,pa.id";
        foreach($pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC) as $r){
            $aid=(int)$r['atlet_id']; $rowK=(int)$r['kelas_id']; $rowKat=trim((string)$r['kategori_tanding']);
            $match=($kelasId>0 && $rowK===$kelasId)
                || ($rowKat!=='' && strcasecmp($rowKat,$kategori)===0)
                || dmKategoriEq($kategori,$kelompok,$rowKat,$jenis);
            if(!$match) continue;
            if($wajibLulus && strcasecmp(trim((string)$r['status_timbang']),'Lulus')!==0) continue;
            if(isset($seen[$aid])) continue;
            $seen[$aid]=1;$out[]=$r;
        }
        if($out) return $out;
    }catch(Throwable $e){}

    // fallback pemetaan_by_name
    try{
        $hasKelas=false;
        $stc=$pdo->query("SHOW COLUMNS FROM pemetaan_by_name LIKE 'kelas_id'");
        if($stc && $stc->fetch(PDO::FETCH_ASSOC)) $hasKelas=true;
        $sql="SELECT p.id mapping_id,".($hasKelas?"COALESCE(p.kelas_id,0)":"0")." kelas_id,
                    COALESCE(p.kategori_tanding,'') kategori_tanding,p.atlet_id,
                    COALESCE(NULLIF(p.kontingen_id,0),a.kontingen_id) kontingen_id,
                    a.nama_lengkap,COALESCE(a.status_timbang,'') status_timbang,k.nama_kontingen
             FROM pemetaan_by_name p
             JOIN atlet a ON a.id=p.atlet_id
             LEFT JOIN kontingen k ON k.id=COALESCE(NULLIF(p.kontingen_id,0),a.kontingen_id)
             WHERE p.atlet_id IS NOT NULL AND p.atlet_id>0
             ORDER BY k.nama_kontingen,p.id";
        foreach($pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC) as $r){
            $aid=(int)$r['atlet_id']; $rowK=(int)$r['kelas_id']; $rowKat=trim((string)$r['kategori_tanding']);
            if($wajibLulus && strcasecmp(trim((string)$r['status_timbang']),'Lulus')!==0) continue;
            $match=($kelasId>0 && $rowK===$kelasId)
                || ($rowKat!=='' && strcasecmp($rowKat,$kategori)===0)
                || dmKategoriEq($kategori,$kelompok,$rowKat,$jenis);
            if(!$match || isset($seen[$aid])) continue;
            $seen[$aid]=1;$out[]=$r;
        }
    }catch(Throwable $e){}
    return $out;
}

function dmParticipants(PDO $pdo,array $kelas): array {
    $id=(int)$kelas['id'];
    $kat=trim((string)$kelas['nama_kategori']);
    $kel=trim((string)($kelas['kelompok_tanding']??''));
    $rawJenis=strtoupper(trim((string)($kelas['jenis_lomba']??'')));
    $jenis=strpos($rawJenis,'RANDORI')!==false?'Randori':'Embu';
    $lower=strtolower($kat);
    $isRandori=$jenis==='Randori';
    $isTandoku=strpos($lower,'tandoku')!==false||strpos($lower,'solo')!==false||strpos($lower,'perorangan')!==false;
    $isPair=!$isTandoku && (strpos($lower,'berpasangan')!==false||strpos($lower,'pairs')!==false);
    $isTeam=strpos($lower,'beregu')!==false||strpos($lower,'team')!==false||strpos($lower,'group')!==false;

    $raw=dmLoadRows($pdo,$id,$kat,$kel,$jenis,$isRandori);

    if($isRandori || $isTandoku){
        return array_values(array_map(static fn($r)=>[
            'id'=>(int)$r['atlet_id'],
            'nama'=>(string)$r['nama_lengkap'],
            'dojo'=>(string)($r['nama_kontingen']??'-')
        ],$raw));
    }

    if($isPair){
        $by=[];
        foreach($raw as $r){
            $kid=(int)($r['kontingen_id']??0);
            $key=$kid>0?'ID'.$kid:'N'.strtoupper(trim((string)($r['nama_kontingen']??'-')));
            $by[$key]['rows'][]=$r;
            $by[$key]['nama']=(string)($r['nama_kontingen']??'-');
        }
        $pairs=[];
        foreach($by as $g){
            $rows=$g['rows']??[];
            for($i=0;$i<count($rows);$i+=2){
                $a=$rows[$i];$b=$rows[$i+1]??null;
                if(!$b) continue; // pasangan tidak lengkap dilewati
                $pairs[]=[
                    'id'=>(int)($a['mapping_id']??$a['atlet_id']),
                    'nama'=>(string)$a['nama_lengkap'].' & '.(string)$b['nama_lengkap'],
                    'dojo'=>(string)($a['nama_kontingen']??'-')
                ];
            }
        }
        return $pairs;
    }

    if($isTeam){
        $by=[];
        foreach($raw as $r){
            $kid=(int)($r['kontingen_id']??0);
            $key=$kid>0?'ID'.$kid:'N'.strtoupper(trim((string)($r['nama_kontingen']??'-')));
            $by[$key]['id']=$kid>0?$kid:(int)($r['mapping_id']??0);
            $by[$key]['nama']=(string)($r['nama_kontingen']??'-');
        }
        $teams=[];
        foreach($by as $g) $teams[]=['id'=>(int)$g['id'],'nama'=>(string)$g['nama'],'dojo'=>(string)$g['nama']];
        return $teams;
    }

    return array_values(array_map(static fn($r)=>[
        'id'=>(int)$r['atlet_id'],'nama'=>(string)$r['nama_lengkap'],'dojo'=>(string)($r['nama_kontingen']??'-')
    ],$raw));
}

function dmShuffle(array $items): array {
    // Fisher-Yates menggunakan random_int (CSPRNG PHP)
    for($i=count($items)-1;$i>0;$i--){
        $j=random_int(0,$i);
        [$items[$i],$items[$j]]=[$items[$j],$items[$i]];
    }
    return $items;
}
function dmSplitPools(array $items,int $n): array {
    $n=max(1,min(9,$n));
    $labels=range('A','I');
    $out=[];
    for($i=0;$i<$n;$i++) $out[$labels[$i]]=[];
    foreach(array_values($items) as $i=>$p) $out[$labels[$i%$n]][]=$p;
    return $out;
}
function dmSystemText(string $code): string {
    return match($code){
        'gugur'=>'Sistem Gugur (Single Elimination)',
        'double_elim'=>'Double Eliminasi',
        'final_langsung'=>'1 x Main',
        'dua_kali'=>'Babak 1 Babak 2 (Non Pool)',
        'pool'=>'Babak Penyisihan (Pool)',
        default=>'Sistem Gugur (Single Elimination)'
    };
}


// ============================================================================
// V2 SNAPSHOT RULE SYNC
// ============================================================================
function dmCurrentConfigV2(PDO $pdo): array {
    return mkLoadAturanAktif($pdo);
}

function dmResolvedSnapshotV2(
    array $kelas,
    int $count,
    array $resolved,
    array $poolRule
): array {
    $rule = $poolRule;

    // Simpan juga sistem efektif agar modul legacy tetap dapat membaca snapshot.
    $rule['sistem_efektif'] = (string)($resolved['sistem'] ?? '');
    $rule['sistem'] = (string)($resolved['sistem'] ?? '');
    $rule['code'] = (string)($resolved['kode'] ?? '');
    $rule['kode_sistem'] = (string)($resolved['kode'] ?? '');
    $rule['sumber'] = (string)($resolved['sumber'] ?? 'DRAWING_MASSAL_UJI');
    $rule['jumlah_peserta'] = $count;
    $rule['jenis_lomba'] = (string)($kelas['jenis_lomba'] ?? '');

    return $rule;
}

function dmSaveRuleSnapshotV2(
    PDO $pdo,
    array $kelas,
    int $count,
    array $resolved,
    array $poolRule,
    array $configAktif
): void {
    $kelasId = (int)($kelas['id'] ?? 0);
    if ($kelasId <= 0) throw new RuntimeException('Kelas snapshot tidak valid.');

    $stExists = $pdo->query("SHOW TABLES LIKE 'drawing_rule_snapshot'");
    if (!$stExists || !$stExists->fetchColumn()) {
        throw new RuntimeException(
            'Tabel drawing_rule_snapshot belum tersedia. Buka Pengaturan Pertandingan Aktif terlebih dahulu.'
        );
    }

    $resolvedSnap = dmResolvedSnapshotV2($kelas,$count,$resolved,$poolRule);
    $configJson = json_encode(
        $configAktif,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    ) ?: '{}';
    $ruleJson = json_encode(
        $resolvedSnap,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    ) ?: '{}';

    // Drawing Massal Uji memang bersifat simulasi. Karena itu snapshot uji BOLEH
    // di-refresh ke pengaturan aktif terbaru setiap kali uji dijalankan.
    $st = $pdo->prepare("
        INSERT INTO drawing_rule_snapshot
            (kelas_id,jenis_lomba,jumlah_peserta,config_json,resolved_rule_json,captured_at)
        VALUES (?,?,?,?,?,CURRENT_TIMESTAMP)
        ON DUPLICATE KEY UPDATE
            jenis_lomba=VALUES(jenis_lomba),
            jumlah_peserta=VALUES(jumlah_peserta),
            config_json=VALUES(config_json),
            resolved_rule_json=VALUES(resolved_rule_json),
            captured_at=CURRENT_TIMESTAMP
    ");
    $st->execute([
        $kelasId,
        (string)($kelas['jenis_lomba'] ?? ''),
        $count,
        $configJson,
        $ruleJson,
    ]);

    // Tandai snapshot lock jika kolom tersedia.
    try {
        $col = $pdo->query("SHOW COLUMNS FROM master_kelas LIKE 'aturan_snapshot_locked'");
        if ($col && $col->fetch(PDO::FETCH_ASSOC)) {
            $pdo->prepare("
                UPDATE master_kelas
                SET aturan_snapshot_locked=1
                WHERE id=?
            ")->execute([$kelasId]);
        }
    } catch (Throwable $ignore) {}
}

function dmPoolAdvanceLabelV2(array $poolRule,string $system): string {
    if ($system !== 'gugur') return '-';
    $pc=(int)($poolRule['jumlah_pool']??0);
    if ($pc<=1) return '1 Pool';

    $mode=strtolower(trim((string)($poolRule['pool_advance_mode']??'crossover')));
    return $mode==='juara_pool'
        ? 'TANPA CROSSOVER - JUARA POOL SAJA'
        : 'CROSSOVER - JUARA + RUNNER-UP';
}

function dmCanRepairSnapshotV2(array $kelas): bool {
    // Aman untuk hasil uji lama: massal V1 tidak pernah mengunci snapshot.
    return strcasecmp(trim((string)($kelas['status_drawing']??'')),'Sudah Diundi')===0
        && empty($kelas['aturan_snapshot_locked']);
}
function dmResolve(PDO $pdo,array $kelas,int $count): array {
    $r=mkV58ResolveSistemKelas($pdo,$kelas,$count);
    $isRandori=strtoupper(trim((string)($kelas['jenis_lomba']??'')))==='RANDORI';

    // V68 Embu 37-81
    if(!$isRandori && $count>36 && $count<=81){
        $rule=mkAturanPool('Embu',$count,mkLoadAturanAktif($pdo));
        $pc=(int)($rule['jumlah_pool']??0);
        if($pc>=5 && $pc<=9){
            $r=[
                'valid'=>true,
                'sumber'=>'PENGATURAN_AKTIF_EMBU_POOL_V68',
                'sistem'=>'Babak Penyisihan (Pool)',
                'kode'=>'pool',
                'jumlah_pool'=>$pc,
                'keterangan'=>$count.' peserta Embu → '.$pc.' pool'
            ];
        }
    }
    return $r;
}

$classes=$pdo->query("
    SELECT id,nama_kategori,jenis_lomba,kelompok_tanding,sistem_pertandingan,
           aturan_sistem_mode,sistem_pertandingan_override,aturan_snapshot_locked,
           max_peserta_pool,status_drawing
    FROM master_kelas
    ORDER BY jenis_lomba DESC,nama_kategori
")->fetchAll(PDO::FETCH_ASSOC) ?: [];

$configAktifV2=dmCurrentConfigV2($pdo);

$preview=[];
foreach($classes as $kelas){
    $status=trim((string)($kelas['status_drawing']??'Belum Diundi'));
    if(strcasecmp($status,'Sudah Diundi')===0){
        // V2: tetap hitung peserta + rule aktif untuk kebutuhan repair snapshot uji lama.
        $pesertaExisting=dmParticipants($pdo,$kelas);
        $countExisting=count($pesertaExisting);
        $resolvedExisting=null;
        $poolRuleExisting=[];
        $systemExisting='-';
        $poolModeExisting='-';

        if($countExisting>0){
            try{
                $resolvedExisting=dmResolve($pdo,$kelas,$countExisting);
                $systemExisting=(string)($resolvedExisting['kode']??'-');
                $isRandoriExisting=strtoupper(trim((string)$kelas['jenis_lomba']))==='RANDORI';
                $poolRuleExisting=mkAturanPool(
                    $isRandoriExisting?'Randori':'Embu',
                    $countExisting,
                    $configAktifV2
                );
                $poolModeExisting=dmPoolAdvanceLabelV2($poolRuleExisting,$systemExisting);
            }catch(Throwable $ignore){}
        }

        $repairable=dmCanRepairSnapshotV2($kelas) && $countExisting>0 && is_array($resolvedExisting);

        $preview[]=[
            'kelas'=>$kelas,
            'count'=>$countExisting,
            'system'=>$systemExisting,
            'ready'=>false,
            'reason'=>$repairable
                ? 'Sudah Diundi oleh alur lama / snapshot belum dikunci. Bisa Sinkron Snapshot Uji.'
                : 'Sudah Diundi',
            'skip_already'=>true,
            'repair_snapshot'=>$repairable,
            'resolved'=>$resolvedExisting,
            'pool_rule'=>$poolRuleExisting,
            'pool_mode'=>$poolModeExisting,
            'peserta'=>$pesertaExisting,
        ];
        continue;
    }

    $peserta=dmParticipants($pdo,$kelas);
    $count=count($peserta);
    if($count<=0){
        $preview[]=['kelas'=>$kelas,'count'=>0,'system'=>'-','ready'=>false,'reason'=>'Tidak ada peserta valid. Randori harus Lulus timbang.'];
        continue;
    }

    try{
        $resolved=dmResolve($pdo,$kelas,$count);
    }catch(Throwable $e){
        $preview[]=['kelas'=>$kelas,'count'=>$count,'system'=>'-','ready'=>false,'reason'=>'Resolver error: '.$e->getMessage()];
        continue;
    }

    if(empty($resolved['valid'])){
        $preview[]=['kelas'=>$kelas,'count'=>$count,'system'=>'-','ready'=>false,'reason'=>(string)($resolved['keterangan']??'Aturan tidak valid.')];
        continue;
    }

    $code=(string)($resolved['kode']??'');
    if(!in_array($code,['gugur','double_elim','final_langsung','dua_kali','pool'],true)){
        $preview[]=['kelas'=>$kelas,'count'=>$count,'system'=>$code,'ready'=>false,'reason'=>'Sistem tidak didukung Drawing Massal Uji.'];
        continue;
    }

    $isRandori=strtoupper(trim((string)$kelas['jenis_lomba']))==='RANDORI';
    $poolRule=mkAturanPool($isRandori?'Randori':'Embu',$count,$configAktifV2);
    $poolCount=(int)($poolRule['jumlah_pool']??0);
    $poolMode=dmPoolAdvanceLabelV2($poolRule,$code);

    if($isRandori && ($count>32 || !in_array($poolCount,[1,2,4],true))){
        $preview[]=['kelas'=>$kelas,'count'=>$count,'system'=>$code,'ready'=>false,'reason'=>'Randori >32 atau struktur pool tidak valid.'];
        continue;
    }
    if(!$isRandori && $code==='double_elim' && $count>8){
        $preview[]=['kelas'=>$kelas,'count'=>$count,'system'=>$code,'ready'=>false,'reason'=>'Double Eliminasi Embu >8 belum didukung.'];
        continue;
    }

    $preview[]=[
        'kelas'=>$kelas,'count'=>$count,'system'=>$code,'ready'=>true,'reason'=>'Siap',
        'pool_count'=>$poolCount,
        'pool_rule'=>$poolRule,
        'pool_mode'=>$poolMode,
        'resolved'=>$resolved,
        'peserta'=>$peserta
    ];
}

$result=null;$error='';
$repairResult=null;

// V2: perbaiki hasil Drawing Massal V1 yang sudah terlanjur "Sudah Diundi"
// tetapi belum memiliki snapshot aturan. Tidak mengacak ulang peserta.
if($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['action']??'')==='repair_snapshot'){
    try{
        $csrf=(string)($_POST['csrf']??'');
        if(!hash_equals((string)$_SESSION['drawing_massal_uji_csrf'],$csrf)) {
            throw new RuntimeException('Token keamanan tidak valid.');
        }
        $confirm=strtoupper(trim((string)($_POST['confirm']??'')));
        if($confirm!=='SINKRON SNAPSHOT UJI') {
            throw new RuntimeException('Konfirmasi sinkron snapshot tidak sesuai.');
        }

        $fixed=[];$skipped=[];$failed=[];

        foreach($preview as $item){
            if(empty($item['repair_snapshot'])) continue;

            $k=$item['kelas'];
            try{
                $pdo->beginTransaction();

                dmSaveRuleSnapshotV2(
                    $pdo,
                    $k,
                    (int)$item['count'],
                    (array)$item['resolved'],
                    (array)$item['pool_rule'],
                    $configAktifV2
                );

                $pdo->commit();

                $fixed[]=[
                    'id'=>(int)$k['id'],
                    'nama'=>(string)$k['nama_kategori'],
                    'mode'=>(string)($item['pool_mode']??'-')
                ];
            }catch(Throwable $e){
                if($pdo->inTransaction()) $pdo->rollBack();
                $failed[]=[
                    'id'=>(int)$k['id'],
                    'nama'=>(string)$k['nama_kategori'],
                    'alasan'=>$e->getMessage()
                ];
            }
        }

        $repairResult=['fixed'=>$fixed,'failed'=>$failed];
    }catch(Throwable $e){
        $error=$e->getMessage();
    }
}

if($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['action']??'')==='run'){
    try{
        $csrf=(string)($_POST['csrf']??'');
        if(!hash_equals((string)$_SESSION['drawing_massal_uji_csrf'],$csrf)) throw new RuntimeException('Token keamanan tidak valid.');
        $confirm=strtoupper(trim((string)($_POST['confirm']??'')));
        if($confirm!=='DRAWING MASSAL UJI') throw new RuntimeException('Konfirmasi tidak sesuai.');

        $ok=[];$skip=[];$fail=[];
        $stDel=$pdo->prepare("DELETE FROM hasil_drawing WHERE kelas_id=?");
        $stIns=$pdo->prepare("INSERT INTO hasil_drawing(kelas_id,peserta_id,nomor_undian,babak) VALUES(?,?,?,?)");
        $stUpd=$pdo->prepare("UPDATE master_kelas SET status_drawing='Sudah Diundi',sistem_pertandingan=? WHERE id=?");

        foreach($preview as $item){
            $k=$item['kelas'];
            if(empty($item['ready'])){
                $skip[]=['id'=>(int)$k['id'],'nama'=>$k['nama_kategori'],'alasan'=>$item['reason']];
                continue;
            }

            try{
                $pdo->beginTransaction();

                $kelasId=(int)$k['id'];
                $system=(string)$item['system'];
                $peserta=(array)$item['peserta'];
                $stDel->execute([$kelasId]);

                if($system==='dua_kali'){
                    $g1=dmShuffle($peserta);
                    $g2=dmShuffle($peserta);
                    foreach($g1 as $i=>$p) $stIns->execute([$kelasId,(int)$p['id'],$i+1,'GAME_1']);
                    foreach($g2 as $i=>$p) $stIns->execute([$kelasId,(int)$p['id'],$i+1,'GAME_2']);
                    $saved=count($g1)+count($g2);
                }elseif($system==='pool'){
                    $order=dmShuffle($peserta);
                    $pc=(int)($item['pool_count']??0);
                    if($pc<2) $pc=(int)(dmResolve($pdo,$k,count($peserta))['jumlah_pool']??2);
                    $pc=max(2,min(9,$pc));
                    $pools=dmSplitPools($order,$pc);
                    $saved=0;
                    foreach($pools as $label=>$rows){
                        foreach($rows as $i=>$p){
                            $stIns->execute([$kelasId,(int)$p['id'],$i+1,'POOL_'.$label]);
                            $saved++;
                        }
                    }
                }else{
                    $order=dmShuffle($peserta);
                    $babak=$system==='double_elim'?'DOUBLE_ELIM':($system==='gugur'?'GUGUR':'FINAL_LANGSUNG');
                    foreach($order as $i=>$p) $stIns->execute([$kelasId,(int)$p['id'],$i+1,$babak]);
                    $saved=count($order);
                }

                // V2: snapshot aturan WAJIB disimpan pada transaksi drawing massal.
                $resolvedForSnapshot=(array)($item['resolved']??dmResolve($pdo,$k,count($peserta)));
                $poolRuleForSnapshot=(array)($item['pool_rule']??mkAturanPool(
                    strtoupper(trim((string)$k['jenis_lomba']))==='RANDORI'?'Randori':'Embu',
                    count($peserta),
                    $configAktifV2
                ));

                dmSaveRuleSnapshotV2(
                    $pdo,
                    $k,
                    count($peserta),
                    $resolvedForSnapshot,
                    $poolRuleForSnapshot,
                    $configAktifV2
                );

                $stUpd->execute([dmSystemText($system),$kelasId]);
                $pdo->commit();

                $ok[]=[
                    'id'=>$kelasId,'nama'=>$k['nama_kategori'],'system'=>$system,
                    'peserta'=>count($peserta),'rows'=>$saved,
                    'pool_mode'=>(string)($item['pool_mode']??'-')
                ];
            }catch(Throwable $e){
                if($pdo->inTransaction()) $pdo->rollBack();
                $fail[]=['id'=>(int)$k['id'],'nama'=>$k['nama_kategori'],'alasan'=>$e->getMessage()];
            }
        }

        $result=['ok'=>$ok,'skip'=>$skip,'fail'=>$fail];
    }catch(Throwable $e){
        $error=$e->getMessage();
    }
}

$readyCount=count(array_filter($preview,fn($x)=>!empty($x['ready'])));
$alreadyCount=count(array_filter($preview,fn($x)=>!empty($x['skip_already'])));
$repairableCount=count(array_filter($preview,fn($x)=>!empty($x['repair_snapshot'])));
$blockedCount=count($preview)-$readyCount-$alreadyCount;
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Drawing Massal Uji | MassKenshi</title>
<style>
body{margin:0;background:#07101d;color:#e5edf8;font-family:Arial,sans-serif;padding:24px}
.w{max-width:1450px;margin:auto}.c{background:#111c2e;border:1px solid #2b3c58;border-radius:16px;padding:20px;margin-bottom:18px}
h1,h2{margin-top:0}.m{color:#94a3b8}.ok{color:#52e6a1}.bad{color:#ff8585}.warn{color:#ffd166}
.g{display:grid;grid-template-columns:repeat(4,1fr);gap:12px}.s{background:#091422;border:1px solid #2b3c58;border-radius:12px;padding:15px}.big{font-size:30px;font-weight:900}
table{width:100%;border-collapse:collapse;font-size:13px}th,td{padding:10px;border-bottom:1px solid #293950;text-align:left}th{background:#1b2a40;position:sticky;top:0}.scroll{overflow:auto;max-height:620px}
input{background:#091422;color:#fff;border:1px solid #40536f;border-radius:8px;padding:10px;width:280px}button{border:0;border-radius:9px;padding:11px 18px;background:#d97706;color:#fff;font-weight:900;cursor:pointer}a{color:#7dd3fc}
.tag{font-size:11px;font-weight:800;padding:3px 7px;border-radius:999px;border:1px solid #334155}
@media(max-width:800px){.g{grid-template-columns:1fr}}
</style>
</head>
<body><div class="w">
<div class="c">
<h1>⚡ Drawing Massal Uji</h1>
<p class="warn"><b>Khusus simulasi sebelum pertandingan resmi.</b> Modul ini langsung membuat hasil final uji agar tahap Jadwal/Rundown dapat diuji. Tidak menggantikan protokol Drawing Resmi 3 Putaran.</p>
<p><a href="drawing_bagan.php">← Kembali ke Drawing & Bagan</a></p>
</div>

<?php if($error):?><div class="c bad"><b><?=dmH($error)?></b></div><?php endif;?>

<?php if($repairResult):?>
<div class="c">
<h2>Hasil Sinkron Snapshot Uji</h2>
<p class="ok"><b><?=count($repairResult['fixed'])?> kelas berhasil disinkronkan.</b>
<?=count($repairResult['failed'])?> gagal.</p>
<?php if($repairResult['fixed']):?>
<ul class="ok"><?php foreach($repairResult['fixed'] as $x):?>
<li>#<?=dmH($x['id'])?> <?=dmH($x['nama'])?> — <?=dmH($x['mode'])?></li>
<?php endforeach;?></ul>
<?php endif;?>
<?php if($repairResult['failed']):?>
<ul class="bad"><?php foreach($repairResult['failed'] as $x):?>
<li>#<?=dmH($x['id'])?> <?=dmH($x['nama'])?> — <?=dmH($x['alasan'])?></li>
<?php endforeach;?></ul>
<?php endif;?>
<p><a href="drawing_bagan.php">Periksa Drawing →</a></p>
</div>
<?php endif;?>

<div class="c"><div class="g">
<div class="s"><div class="m">Kelas siap drawing massal</div><div class="big ok"><?=$readyCount?></div></div>
<div class="s"><div class="m">Sudah diundi</div><div class="big"><?=$alreadyCount?></div></div>
<div class="s"><div class="m">Belum siap / diblokir</div><div class="big warn"><?=$blockedCount?></div></div>
<div class="s"><div class="m">Snapshot uji lama bisa disinkronkan</div><div class="big warn"><?=$repairableCount?></div></div>
</div></div>

<?php if($result):?>
<div class="c">
<h2>Hasil Drawing Massal Uji</h2>
<p class="ok"><b><?=count($result['ok'])?> kelas berhasil.</b> <?=count($result['skip'])?> dilewati. <?=count($result['fail'])?> gagal.</p>
<?php if($result['fail']):?><ul class="bad"><?php foreach($result['fail'] as $x):?><li>#<?=dmH($x['id'])?> <?=dmH($x['nama'])?> — <?=dmH($x['alasan'])?></li><?php endforeach;?></ul><?php endif;?>
<p><a href="drawing_bagan.php">Periksa Drawing →</a></p>
</div>
<?php endif;?>

<div class="c">
<h2>Preview Semua Kelas</h2>
<div class="scroll"><table>
<thead><tr><th>ID</th><th>Kelas</th><th>Jenis</th><th>Peserta Valid</th><th>Sistem</th><th>Antar Pool</th><th>Status</th><th>Catatan</th></tr></thead>
<tbody>
<?php foreach($preview as $x): $k=$x['kelas'];?>
<tr>
<td><?=dmH($k['id'])?></td>
<td><?=dmH($k['nama_kategori'])?></td>
<td><?=dmH($k['jenis_lomba'])?></td>
<td><?=dmH($x['count'])?></td>
<td><span class="tag"><?=dmH($x['system'])?></span></td>
<td><?=dmH($x['pool_mode']??'-')?></td>
<td class="<?=!empty($x['ready'])?'ok':(!empty($x['skip_already'])?'m':'warn')?>"><?=!empty($x['ready'])?'SIAP':(!empty($x['skip_already'])?'SUDAH DIUNDI':'DILEWATI')?></td>
<td><?=dmH($x['reason'])?></td>
</tr>
<?php endforeach;?>
</tbody></table></div>
</div>

<?php if($repairableCount>0):?>
<div class="c">
<h2>🔧 Sinkron Snapshot Drawing Massal Uji Lama</h2>
<p class="warn">
Ditemukan <b><?=$repairableCount?></b> kelas yang sudah diundi oleh alur uji lama tetapi snapshot aturan belum terkunci.
Aksi ini <b>tidak mengacak ulang peserta</b>; hanya menyimpan Pengaturan Pertandingan Aktif saat ini
(Crossover / Tanpa Crossover) ke snapshot kelas.
</p>
<form method="post" onsubmit="return confirm('Sinkronkan snapshot kelas hasil Drawing Massal Uji lama ke Pengaturan Pertandingan Aktif saat ini? Peserta tidak akan diacak ulang.');">
<input type="hidden" name="action" value="repair_snapshot">
<input type="hidden" name="csrf" value="<?=dmH($_SESSION['drawing_massal_uji_csrf'])?>">
<label class="m">Ketik tepat <b>SINKRON SNAPSHOT UJI</b></label><br><br>
<input name="confirm" autocomplete="off" required placeholder="SINKRON SNAPSHOT UJI">
<button type="submit">🔧 SINKRON SNAPSHOT UJI</button>
</form>
</div>
<?php endif;?>

<?php if($readyCount>0):?>
<div class="c">
<h2>Eksekusi</h2>
<p class="m">Hanya kelas berstatus <b class="ok">SIAP</b> yang diproses. Kelas Randori tanpa peserta Lulus timbang akan otomatis dilewati.</p>
<form method="post" onsubmit="return confirm('Jalankan DRAWING MASSAL UJI untuk semua kelas yang SIAP? Ini akan mengubah status kelas tersebut menjadi Sudah Diundi.');">
<input type="hidden" name="action" value="run">
<input type="hidden" name="csrf" value="<?=dmH($_SESSION['drawing_massal_uji_csrf'])?>">
<label class="m">Ketik tepat <b>DRAWING MASSAL UJI</b></label><br><br>
<input name="confirm" autocomplete="off" required placeholder="DRAWING MASSAL UJI">
<button type="submit">⚡ JALANKAN DRAWING MASSAL UJI</button>
</form>
</div>
<?php endif;?>
</div></body></html>
