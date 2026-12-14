<?php
// SAFE INPUT PENILAIAN V1 - V68 schema is installed once by installer, never from live scoring request.
/**
 * MassKenshi V68.1 - Auto Finalis Embu Pool (signed + cycle guard)
 *
 * Prinsip:
 * - Menunggu SEMUA nilai penyisihan pool resmi tersimpan di hasil_embu.
 * - Ranking per pool: total -> T 3 juri aktif -> K+T Juri 1 -> T Juri 1.
 * - 2 pool : Top 4/pool = 8 finalis.
 * - 3 pool : Top 3/pool = 9 finalis.
 * - 4 pool : Top 2/pool = 8 finalis.
 * - 5 pool : Juara tiap pool + 3 runner-up terbaik lintas pool = 8.
 * - 6 pool : Juara tiap pool + 2 runner-up terbaik = 8.
 * - 7 pool : Juara tiap pool + 1 runner-up terbaik = 8.
 * - 8 pool : Juara tiap pool = 8.
 * - 9 pool : Juara tiap pool = 9.
 *
 * Bila seluruh metrik tie-break masih identik tepat di batas kelolosan,
 * sistem TIDAK memilih secara sembarang: status NEEDS_DECISION.
 */
declare(strict_types=1);
require_once __DIR__.'/v69_final_drawing_core.php';

if (!function_exists('mkV68FinalisEnsureSchema')) {
    function mkV68FinalisEnsureSchema(PDO $pdo): void
    {
        // SAFE INPUT PENILAIAN V1:
        // Schema `embu_pool_finalis` dan `embu_pool_final_state` dibuat sekali oleh installer.
        // Live scoring tidak boleh menjalankan CREATE/ALTER TABLE karena dapat menimbulkan
        // metadata lock pada shared hosting. Checker memastikan kedua tabel tersedia.
        return;
    }
}

if (!function_exists('mkV68IsKtV2')) {
    function mkV68IsKtV2(array $j): bool
    {
        return (int)($j['kt_version'] ?? 0) >= 2 || array_key_exists('k_total',$j) || array_key_exists('t_teknik',$j);
    }
}
if (!function_exists('mkV68JudgeK')) {
    function mkV68JudgeK(array $j): float
    {
        if (mkV68IsKtV2($j)) {
            if (array_key_exists('k_total',$j)) return (float)$j['k_total'];
            if (array_key_exists('komposisi',$j)) return (float)$j['komposisi'];
            return (float)($j['subtotal'] ?? 0);
        }
        if (array_key_exists('subtotal',$j)) return (float)$j['subtotal'];
        return (float)($j['komposisi'] ?? 0) + (float)($j['teknik'] ?? 0);
    }
}
if (!function_exists('mkV68JudgeT')) {
    function mkV68JudgeT(array $j): float
    {
        if (mkV68IsKtV2($j)) {
            if (array_key_exists('t_teknik',$j)) return (float)$j['t_teknik'];
            return (float)($j['teknik'] ?? 0);
        }
        return (float)($j['komposisi'] ?? 0);
    }
}
if (!function_exists('mkV68ScoreMetrics')) {
    function mkV68ScoreMetrics(float $total, $detailJson): array
    {
        $decoded = json_decode((string)$detailJson, true);
        if (!is_array($decoded)) $decoded = [];
        $rows=[]; $hasFlag=false; $j1kt=0.0; $j1t=0.0;
        foreach ($decoded as $idx=>$j) {
            if (!is_array($j)) continue;
            if (array_key_exists('dianulir',$j)) $hasFlag=true;
            $pos=(int)($j['juri'] ?? $j['posisi'] ?? $j['posisi_juri'] ?? ($idx+1));
            $k=mkV68JudgeK($j); $t=mkV68JudgeT($j);
            if ($pos===1) { $j1kt=$k+$t; $j1t=$t; }
            $rows[]=['idx'=>(int)$idx,'k'=>$k,'t'=>$t,'dianulir'=>!empty($j['dianulir'])];
        }
        $t3=0.0;
        if ($hasFlag) {
            $aktif=array_values(array_filter($rows, static fn($r)=>empty($r['dianulir'])));
            if (count($aktif)===3) $t3=array_sum(array_map(static fn($r)=>(float)$r['t'],$aktif));
        }
        if ($t3==0.0 && count($rows)===5) {
            usort($rows, static function($a,$b){
                if (abs((float)$a['k']-(float)$b['k'])<0.00001) return (int)$a['idx'] <=> (int)$b['idx'];
                return (float)$a['k'] <=> (float)$b['k'];
            });
            $t3=(float)$rows[1]['t']+(float)$rows[2]['t']+(float)$rows[3]['t'];
        } elseif ($t3==0.0 && $rows) {
            $t3=array_sum(array_map(static fn($r)=>(float)$r['t'],$rows));
        }
        return ['total'=>$total,'t3'=>$t3,'j1kt'=>$j1kt,'j1t'=>$j1t];
    }
}
if (!function_exists('mkV68ScoreCompare')) {
    function mkV68ScoreCompare(array $a, array $b): int
    {
        foreach (['total','t3','j1kt','j1t'] as $k) {
            $av=(float)($a[$k]??0); $bv=(float)($b[$k]??0);
            if (abs($av-$bv)>0.00001) return $av>$bv ? -1 : 1; // desc
        }
        return 0;
    }
}
if (!function_exists('mkV68PoolRule')) {
    function mkV68PoolRule(int $poolCount): array
    {
        $map=[
            2=>['direct'=>4,'wildcard'=>0,'final'=>8],
            3=>['direct'=>3,'wildcard'=>0,'final'=>9],
            4=>['direct'=>2,'wildcard'=>0,'final'=>8],
            5=>['direct'=>1,'wildcard'=>3,'final'=>8],
            6=>['direct'=>1,'wildcard'=>2,'final'=>8],
            7=>['direct'=>1,'wildcard'=>1,'final'=>8],
            8=>['direct'=>1,'wildcard'=>0,'final'=>8],
            9=>['direct'=>1,'wildcard'=>0,'final'=>9],
        ];
        return $map[$poolCount] ?? ['direct'=>0,'wildcard'=>0,'final'=>0];
    }
}
if (!function_exists('mkV68SetFinalState')) {
    function mkV68SetFinalState(PDO $pdo,int $kelasId,string $status,int $poolCount,int $expected,int $scored,int $finalCount,string $message): void
    {
        $st=$pdo->prepare("INSERT INTO embu_pool_final_state (kelas_id,status,jumlah_pool,expected_scores,scored_count,jumlah_finalis,message)
                          VALUES (?,?,?,?,?,?,?)
                          ON DUPLICATE KEY UPDATE status=VALUES(status),jumlah_pool=VALUES(jumlah_pool),expected_scores=VALUES(expected_scores),scored_count=VALUES(scored_count),jumlah_finalis=VALUES(jumlah_finalis),message=VALUES(message),updated_at=CURRENT_TIMESTAMP");
        $st->execute([$kelasId,$status,$poolCount,$expected,$scored,$finalCount,$message]);
    }
}
if (!function_exists('mkV68FinalAlreadyStarted')) {
    function mkV68FinalAlreadyStarted(PDO $pdo,int $kelasId): bool
    {
        try {
            $st=$pdo->prepare("SELECT rd.id FROM rundown_detail rd WHERE rd.master_kelas_id=? AND UPPER(TRIM(rd.keterangan_partai)) LIKE 'FINAL %' LIMIT 100");
            $st->execute([$kelasId]);
            $ids=array_map('intval',$st->fetchAll(PDO::FETCH_COLUMN));
            if (!$ids) return false;
            $ph=implode(',',array_fill(0,count($ids),'?'));
            $q=$pdo->prepare("SELECT 1 FROM hasil_embu WHERE peserta_id IN ($ph) LIMIT 1");
            $q->execute($ids);
            if ($q->fetchColumn()) return true;
            try {
                $q2=$pdo->prepare("SELECT 1 FROM panitera_assignment_state WHERE rundown_id IN ($ph) AND status IN ('active','done') LIMIT 1");
                $q2->execute($ids);
                if ($q2->fetchColumn()) return true;
            } catch (Throwable $ignore) {}
        } catch (Throwable $e) {}
        return false;
    }
}
function mkV681IdentityPool($value): string {
    $v=strtoupper(trim((string)$value));
    return preg_match('/^POOL[ _-]*([A-I])$/D',$v,$m)?'POOL_'.$m[1]:'';
}
function mkV681IdentityNameKey($value): string {
    $s=trim((string)$value);$s=preg_replace('/\s+/u',' ',$s)??$s;
    return function_exists('mb_strtolower')?mb_strtolower($s,'UTF-8'):strtolower($s);
}
function mkV681IdentityIdentityMap(array $audit,array $drawing,bool $pair): array {
    $raw=(string)($audit['hasil_json']??'');$hash=(string)($audit['hasil_hash']??'');
    $payload=json_decode($raw,true);
    if(!is_array($payload)||!is_array($payload['pools']??null))throw new RuntimeException('Snapshot Drawing Pool tidak valid.');
    $canonical=json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    if($hash===''||(!hash_equals($hash,hash('sha256',$raw))&&!hash_equals($hash,hash('sha256',(string)$canonical))))throw new RuntimeException('Hash Drawing Pool tidak cocok.');
    $slots=[];$map=[];$ids=[];
    foreach($drawing as $d){
        $pool=mkV681IdentityPool($d['babak']??'');if($pool==='')continue;
        $no=(int)($d['nomor_undian']??0);$id=(int)($d['peserta_id']??0);$key=$pool.':'.$no;
        if($no<1||$id<1||isset($slots[$key])||isset($ids[$id]))throw new RuntimeException('Slot/ID Drawing Pool tidak unik.');
        $slots[$key]=$id;$ids[$id]=true;
    }
    foreach($payload['pools'] as $poolRaw=>$items){
        $pool=mkV681IdentityPool($poolRaw);
        if($pool===''||!is_array($items))throw new RuntimeException('Pool snapshot tidak valid.');
        foreach($items as $item){
            if(!is_array($item))throw new RuntimeException('Identitas snapshot tidak valid.');
            $pid=(int)($item['id']??0);$no=(int)($item['nomor_undian']??0);$key=$pool.':'.$no;
            if($pid<1||$no<1||($slots[$key]??0)!==$pid||isset($map[$pid]))throw new RuntimeException('Snapshot dan Drawing berbeda di '.$key.'.');
            $n=trim((string)($item['nama']??''));$n2=trim((string)($item['nama_atlet_2']??''));$k=trim((string)($item['kontingen']??''));
            if($n===''||$n==='-'||$k===''||$k==='-'||preg_match('/#\s*\d+$/',$n))throw new RuntimeException('Nama/kontingen Drawing belum lengkap di '.$key.'.');
            if($pair&&($n2===''||$n2==='-'||stripos($n2,'belum lengkap')!==false||preg_match('/#\s*\d+$/',$n2)||mkV681IdentityNameKey($n)===mkV681IdentityNameKey($n2)))throw new RuntimeException('Pasangan Drawing belum lengkap di '.$key.'.');
            $map[$pid]=['nama'=>$pair?$n.' & '.$n2:$n,'kontingen'=>$k,'pool'=>$pool,'no'=>$no,'pair'=>$pair];
        }
    }
    if(!$map||count($map)!==count($slots))throw new RuntimeException('Jumlah slot Drawing dan snapshot tidak sesuai.');
    return $map;
}
function mkV681IdentityLoad(PDO $pdo,int $kelasId): array {
    $q=$pdo->prepare("SELECT a.hasil_json,a.hasil_hash,k.nama_kategori FROM drawing_audit_log_v2 a JOIN drawing_protocol_state s ON s.kelas_id=a.kelas_id AND s.run_id=a.run_id JOIN master_kelas k ON k.id=a.kelas_id WHERE a.kelas_id=? AND a.drawing_key='pool' AND a.round_no=3 AND UPPER(TRIM(s.status))='SAVED' AND LOWER(TRIM(k.status_drawing))='sudah diundi'");
    $q->execute([$kelasId]);$a=$q->fetchAll(PDO::FETCH_ASSOC)?:[];
    if(count($a)!==1)throw new RuntimeException('Snapshot resmi Drawing Pool putaran 3 tidak tersedia atau tidak unik.');
    $q=$pdo->prepare('SELECT peserta_id,nomor_undian,babak FROM hasil_drawing WHERE kelas_id=?');$q->execute([$kelasId]);
    $pair=stripos((string)$a[0]['nama_kategori'],'berpasangan')!==false;
    return mkV681IdentityIdentityMap($a[0],$q->fetchAll(PDO::FETCH_ASSOC)?:[],$pair);
}

// V68.1: read authoritative signed scores for the latest locked Pool cycle.
function mkV681Rows(PDO $pdo,string $sql,array $args=[]): array {
    $q=$pdo->prepare($sql);$q->execute($args);return $q->fetchAll(PDO::FETCH_ASSOC)?:[];
}
function mkV681Stamp($v): int {
    $s=trim((string)$v);if($s===''||str_starts_with($s,'0000-'))return 0;
    $t=strtotime($s);return $t===false?0:$t;
}
function mkV681Matches(string $raw,array $p,bool $pair): bool {
    $raw=trim($raw);
    if(preg_match('/^(.*?)\s*\(([^()]*)\)\s*$/u',$raw,$m)&&mkV681IdentityNameKey($m[2])===mkV681IdentityNameKey($p['kontingen']))$raw=$m[1];
    if(!$pair)return mkV681IdentityNameKey($raw)===mkV681IdentityNameKey($p['nama']);
    $x=array_map('mkV681IdentityNameKey',preg_split('/\s*(?:&|\bdan\b)\s*/iu',$raw,-1,PREG_SPLIT_NO_EMPTY)?:[]);
    $y=array_map('mkV681IdentityNameKey',preg_split('/\s*&\s*/u',$p['nama'],-1,PREG_SPLIT_NO_EMPTY)?:[]);
    sort($x);sort($y);return $x===$y&&count($x)===2;
}
function mkV681FinalSlots(array $rd,int $expected): array {
    $ids=[];
    foreach($rd as $r){
        $ket=trim((string)$r['keterangan_partai']);
        if(!preg_match('/^FINAL\s*(?:[•·:\-]\s*)?TAMPIL\s+NO\.?\s*(\d+)\s*$/iu',$ket,$m))continue;
        $no=(int)$m[1];$id=(int)$r['id'];
        if($no<1||$no>$expected||$id<1||isset($ids[$no]))throw new RuntimeException('Slot Final duplikat/tidak valid.');
        $ids[$no]=$id;
    }
    // Do not require generated schedule in pre-event use; however, stale-cycle reset requires all reserved slots.
    return $ids;
}
function mkV681FinalEvidence(PDO $pdo,array $ids): bool {
    if(!$ids)return false;
    $ids=array_values($ids);$ph=implode(',',array_fill(0,count($ids),'?'));
    foreach(mkV681Rows($pdo,"SELECT * FROM panitera_assignment_state WHERE rundown_id IN ($ph) FOR UPDATE",$ids) as $r){
        if(strtolower(trim((string)$r['status']))!=='queued'||!empty($r['started_at'])||!empty($r['finished_at']))return true;
    }
    // Any official score, result, active session or signed record protects the final.
    foreach(['session_matras','penilaian_sementara','penilaian_embu_disahkan','hasil_embu','pengesahan_pertandingan'] as $t){
        if(mkV681Rows($pdo,"SELECT peserta_id FROM `$t` WHERE peserta_id IN ($ph) LIMIT 1 FOR UPDATE",$ids))return true;
    }
    return false;
}
function mkV681OldCycle(array $state,int $poolAt): bool {
    $at=mkV681Stamp(($state['locked_at']??'')?:($state['updated_at']??''));
    return $at>0&&$poolAt>0&&$at<$poolAt;
}
function mkV681RequireInnoDB(PDO $pdo): void {
    $tables=['master_kelas','embu_pool_finalis','embu_pool_final_state','embu_final_drawing_state','embu_final_drawing_audit','hasil_drawing','rundown_detail','panitera_assignment_state','penilaian_sementara','penilaian_embu_disahkan','hasil_embu','session_matras','pengesahan_pertandingan'];
    $ph=implode(',',array_fill(0,count($tables),'?'));
    $rows=mkV681Rows($pdo,"SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ($ph)",$tables);
    $map=[];foreach($rows as $r)$map[strtolower((string)$r['TABLE_NAME'])]=strtolower((string)$r['ENGINE']);
    foreach($tables as $t)if(($map[$t]??'')!=='innodb')throw new RuntimeException('Tabel '.$t.' belum terverifikasi InnoDB. Tidak ada perubahan.');
}

if (!function_exists('mkV68AutoSyncEmbuPoolFinalis')) {
    function mkV68AutoSyncEmbuPoolFinalis(PDO $pdo,int $kelasId): array {
        if($kelasId<=0)return ['status'=>'NOT_APPLICABLE','message'=>'Kelas tidak valid.'];
        if($pdo->inTransaction())return ['status'=>'ERROR','message'=>'Sinkron Final harus dijalankan di luar transaksi scoring.'];
        try {
            if($pdo->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION)throw new RuntimeException('PDO harus memakai ERRMODE_EXCEPTION.');
            $pdo->beginTransaction();
            // Same master row lock as V69.1 Drawing Final; serialize these two operations per class.
            $cls=mkV681Rows($pdo,'SELECT * FROM master_kelas WHERE id=? FOR UPDATE',[$kelasId]);
            if(count($cls)!==1||stripos((string)$cls[0]['jenis_lomba'],'embu')===false){$pdo->rollBack();return ['status'=>'NOT_APPLICABLE','message'=>'Bukan kelas Embu.'];}
            $draw=mkV681Rows($pdo,"SELECT peserta_id,nomor_undian,UPPER(TRIM(babak)) babak,created_at FROM hasil_drawing WHERE kelas_id=? AND UPPER(TRIM(babak)) REGEXP '^POOL_[A-I]$' ORDER BY babak,nomor_undian,id FOR UPDATE",[$kelasId]);
            if(!$draw){$pdo->rollBack();return ['status'=>'NOT_APPLICABLE','message'=>'Drawing Pool belum tersimpan.'];}
            $poolAt=0;foreach($draw as $d){$at=mkV681Stamp($d['created_at']??'');if(!$at)throw new RuntimeException('Tanggal Drawing Pool tidak valid.');$poolAt=max($poolAt,$at);}
            $states=mkV681Rows($pdo,'SELECT * FROM embu_final_drawing_state WHERE kelas_id=? FOR UPDATE',[$kelasId]);
            $state=$states[0]??[];$round=(int)($state['current_round']??0);$status=strtoupper(trim((string)($state['status']??'READY')));
            $stale=mkV681OldCycle($state,$poolAt);
            if(($status==='LOCKED'||$round>0)&&!$stale){$pdo->rollBack();return ['status'=>$status==='LOCKED'||$round>=3?'LOCKED':'DRAWING','round'=>$round,'message'=>'Drawing Final siklus aktif dipertahankan.'];}
            $poolLabels=array_values(array_unique(array_column($draw,'babak')));sort($poolLabels,SORT_STRING);
            $poolCount=count($poolLabels);$rule=mkV68PoolRule($poolCount);
            if($rule['final']<=0){$pdo->rollBack();return ['status'=>'NOT_APPLICABLE','message'=>'Jumlah Pool tidak didukung.'];}
            $rd=mkV681Rows($pdo,'SELECT * FROM rundown_detail WHERE master_kelas_id=? ORDER BY id FOR UPDATE',[$kelasId]);
            $slots=mkV681FinalSlots($rd,(int)$rule['final']);
            $poolState=mkV681Rows($pdo,'SELECT * FROM embu_pool_final_state WHERE kelas_id=? FOR UPDATE',[$kelasId]);
            $ps=$poolState[0]??[];$psOld=mkV681Stamp($ps['updated_at']??'')>0&&mkV681Stamp($ps['updated_at'])<$poolAt;
            $oldFinal=mkV681Rows($pdo,"SELECT peserta_id,nomor_undian,created_at FROM hasil_drawing WHERE kelas_id=? AND UPPER(TRIM(babak))='FINAL' FOR UPDATE",[$kelasId]);
            $oldAudit=mkV681Rows($pdo,'SELECT round_no,created_at FROM embu_final_drawing_audit WHERE kelas_id=? FOR UPDATE',[$kelasId]);
            foreach(array_merge($oldFinal,$oldAudit) as $old){$t=mkV681Stamp($old['created_at']??'');if(!$t||$t>=$poolAt)throw new RuntimeException('Ada Drawing Final pada siklus aktif atau tanggal tidak jelas. Tidak direset.');}
            $recover=$stale||$psOld||!empty($oldFinal)||!empty($oldAudit);
            if(($recover||$slots)&&count($slots)!==(int)$rule['final'])throw new RuntimeException('Slot Final belum lengkap; kunci lama tidak dibuka.');
            if(mkV681FinalEvidence($pdo,$slots)){$pdo->rollBack();return ['status'=>'ERROR','message'=>'Final mempunyai riwayat penilaian/penugasan; tidak diubah.'];}
            // Match current locked Pool snapshot, not IDs from a different namespace.
            $identity=mkV681IdentityLoad($pdo,$kelasId);
            $pair=stripos((string)$cls[0]['nama_kategori'],'berpasangan')!==false;
            $rdMap=[];
            foreach($rd as $r){
                if(!preg_match('/^POOL\s+([A-I])\s*.*?Tampil\s+No\.?\s*(\d+)\s*$/iu',trim((string)$r['keterangan_partai']),$m))continue;
                $key='POOL_'.strtoupper($m[1]).'|'.(int)$m[2];
                if(isset($rdMap[$key]))throw new RuntimeException('Rundown Pool duplikat: '.$key);
                $rdMap[$key]=$r;
            }
            $participants=[];$ridMap=[];
            foreach($draw as $d){
                $pid=(int)$d['peserta_id'];$key=(string)$d['babak'].'|'.(int)$d['nomor_undian'];$r=$rdMap[$key]??null;$p=$identity[$pid]??null;
                if(!$r||!$p)throw new RuntimeException('Slot/identitas Pool belum cocok: '.$key);
                if(!mkV681Matches((string)$r['atlet_merah'],$p,$pair))throw new RuntimeException('Nama rundown berbeda dari Drawing Pool: '.$key.'. Verifikasi identitas dahulu.');
                $kt=trim((string)($r['kontingen_merah']??''));
                if($kt!==''&&$kt!=='-'&&mkV681IdentityNameKey($kt)!==mkV681IdentityNameKey($p['kontingen']))throw new RuntimeException('Kontingen rundown berbeda: '.$key);
                $white=trim((string)($r['atlet_putih']??''));
                if(!in_array($white,['','-','—','–'],true))throw new RuntimeException('Slot Pool bukan penampilan tunggal: '.$key);
                $rid=(int)$r['id'];if($rid<1||isset($ridMap[$rid]))throw new RuntimeException('ID rundown Pool tidak unik.');
                $ridMap[$rid]=(int)$r['court'];
                $participants[]=['peserta_id'=>$pid,'nomor_undian'=>(int)$d['nomor_undian'],'pool'=>(string)$d['babak'],'rundown_id'=>$rid,'nama'=>$p['nama']];
            }
            if(count($rdMap)!==count($participants))throw new RuntimeException('Jumlah rundown dan Drawing Pool berbeda.');
            $expected=count($participants);$ids=array_keys($ridMap);$ph=implode(',',array_fill(0,count($ids),'?'));
            $signed=mkV681Rows($pdo,"SELECT peserta_id,court_id,sudut,total_nilai,detail_juri,disahkan_at FROM penilaian_embu_disahkan WHERE kelas_id=? AND peserta_id IN ($ph) FOR UPDATE",array_merge([$kelasId],$ids));
            $scoreMap=[];
            foreach($signed as $s){
                $rid=(int)$s['peserta_id'];if(mkV681Stamp($s['disahkan_at']??'')<$poolAt)continue;
                if((int)$s['court_id']!==$ridMap[$rid])throw new RuntimeException('Court nilai sah berbeda dari rundown ID '.$rid);
                if(!in_array(strtolower(trim((string)$s['sudut'])),['merah','aka','putih','shiro'],true)||!is_numeric($s['total_nilai'])||!is_finite((float)$s['total_nilai']))throw new RuntimeException('Nilai sah tidak valid ID '.$rid);
                if(isset($scoreMap[$rid]))throw new RuntimeException('Lebih dari satu nilai sah ID '.$rid.'. Verifikasi sudut terlebih dahulu.');
                $detail=json_decode((string)$s['detail_juri'],true);
                if(!is_array($detail)||!in_array(count($detail),[3,5],true))throw new RuntimeException('Detail juri nilai sah belum lengkap ID '.$rid);
                foreach($detail as $j){
                    if(!is_array($j))throw new RuntimeException('Detail juri tidak valid ID '.$rid);
                    $k=mkV68IsKtV2($j)?($j['k_total']??$j['komposisi']??$j['subtotal']??null):($j['subtotal']??$j['komposisi']??null);
                    $t=mkV68IsKtV2($j)?($j['t_teknik']??$j['teknik']??null):($j['komposisi']??null);
                    if(!is_numeric($k)||!is_numeric($t)||!is_finite((float)$k)||!is_finite((float)$t))throw new RuntimeException('Metrik K/T detail juri tidak lengkap ID '.$rid);
                }
                $scoreMap[$rid]=['total'=>(float)$s['total_nilai'],'detail'=>(string)$s['detail_juri']];
            }
            $scored=count($scoreMap);$groups=[];
            if($scored<$expected){$pdo->rollBack();return ['status'=>'WAITING','message'=>"Menunggu nilai sah Pool terbaru: $scored/$expected.",'jumlah_pool'=>$poolCount,'expected'=>$expected,'scored'=>$scored,'final_count'=>$rule['final']];}
            foreach($participants as $p){$score=$scoreMap[$p['rundown_id']];$groups[$p['pool']][]=array_merge($p,mkV68ScoreMetrics($score['total'],$score['detail']));}
        $standings=[]; $tieReasons=[]; $selected=[]; $runnerUps=[];
        foreach ($poolLabels as $label) {
            $rows=$groups[$label]??[];
            usort($rows,static function($a,$b){
                $c=mkV68ScoreCompare($a,$b);
                if ($c!==0) return $c;
                $c=(int)$a['nomor_undian']<=>(int)$b['nomor_undian'];
                return $c!==0?$c:((int)$a['peserta_id']<=>(int)$b['peserta_id']);
            });
            foreach ($rows as $i=>&$rr) $rr['pool_rank']=$i+1;
            unset($rr);
            $standings[$label]=$rows;

            $direct=(int)$rule['direct'];
            if (count($rows)<$direct) { $tieReasons[]="{$label}: peserta kurang dari kuota kelolosan."; continue; }
            if (isset($rows[$direct]) && mkV68ScoreCompare($rows[$direct-1],$rows[$direct])===0) {
                $tieReasons[]="{$label}: tie belum terpecahkan pada batas Ranking {$direct}.";
            }
            // Untuk extended pool, runner-up harus unik karena dipakai sebagai kandidat wildcard.
            if ((int)$rule['wildcard']>0 && isset($rows[2]) && mkV68ScoreCompare($rows[1],$rows[2])===0) {
                $tieReasons[]="{$label}: Runner-up (Ranking 2) masih tie dengan Ranking 3.";
            }
            if ((int)$rule['wildcard']>0 && isset($rows[1]) && mkV68ScoreCompare($rows[0],$rows[1])===0) {
                $tieReasons[]="{$label}: Juara Pool masih tie dengan Runner-up.";
            }

            for($i=0;$i<$direct && isset($rows[$i]);$i++) {
                $x=$rows[$i]; $x['qualification_type']=$direct===1?'POOL_WINNER':'POOL_RANK';
                $selected[]=$x;
            }
            if ((int)$rule['wildcard']>0 && isset($rows[1])) {
                $x=$rows[1]; $x['qualification_type']='RUNNER_UP_CANDIDATE';
                $runnerUps[]=$x;
            }
        }

        if (!$tieReasons && (int)$rule['wildcard']>0) {
            usort($runnerUps,static function($a,$b){
                $c=mkV68ScoreCompare($a,$b);
                if($c!==0)return $c;
                return strcmp((string)$a['pool'],(string)$b['pool']);
            });
            $wc=(int)$rule['wildcard'];
            if (count($runnerUps)<$wc) $tieReasons[]='Jumlah runner-up kandidat tidak mencukupi wildcard.';
            elseif (isset($runnerUps[$wc]) && mkV68ScoreCompare($runnerUps[$wc-1],$runnerUps[$wc])===0) {
                $tieReasons[]='Runner-up lintas pool tie tepat pada batas wildcard. Keputusan Wasit Utama/Panitia diperlukan.';
            }
            for($i=0;$i<$wc && isset($runnerUps[$i]);$i++) {
                $x=$runnerUps[$i]; $x['qualification_type']='BEST_RUNNER_UP';
                $selected[]=$x;
            }
        }


            if($tieReasons){$pdo->rollBack();return ['status'=>'NEEDS_DECISION','message'=>implode(' ',array_values(array_unique($tieReasons))),'standings'=>$standings,'final_count'=>$rule['final']];}
            if(count($selected)!==(int)$rule['final'])throw new RuntimeException('Jumlah finalis tidak sesuai aturan.');
            mkV681RequireInnoDB($pdo);
            // Only derived current-state rows are replaced. All original score tables remain read-only.
            // Old audit rounds are retained until an authorized new round replaces the same unique key.
            $pdo->prepare('DELETE FROM embu_pool_finalis WHERE kelas_id=?')->execute([$kelasId]);
            $pdo->prepare("DELETE FROM hasil_drawing WHERE kelas_id=? AND UPPER(TRIM(babak))='FINAL'")->execute([$kelasId]);
            $ins=$pdo->prepare('INSERT INTO embu_pool_finalis (kelas_id,peserta_id,source_rundown_id,pool_label,pool_rank,qualification_type,selection_order,nama_peserta,total_nilai,teknik_3,juri1_total,juri1_teknik) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)');
            $order=0;foreach($selected as $x){$ins->execute([$kelasId,(int)$x['peserta_id'],(int)$x['rundown_id'],(string)$x['pool'],(int)$x['pool_rank'],(string)$x['qualification_type'],++$order,(string)$x['nama'],(float)$x['total'],(float)$x['t3'],(float)$x['j1kt'],(float)$x['j1t']]);}
            $pdo->prepare("INSERT INTO embu_final_drawing_state (kelas_id,status,current_round,final_count,final_hash,locked_at) VALUES (?,'READY',0,?,NULL,NULL) ON DUPLICATE KEY UPDATE status='READY',current_round=0,final_count=VALUES(final_count),final_hash=NULL,locked_at=NULL,updated_at=CURRENT_TIMESTAMP")->execute([$kelasId,$order]);
            $msg='Finalis resmi tersedia: '.$order.' peserta dari '.$scored.' nilai sah Pool terbaru. Lanjutkan Drawing Final 3 putaran.';
            mkV68SetFinalState($pdo,$kelasId,'FINALIST_READY',$poolCount,$expected,$scored,$order,$msg);
            $pdo->commit();return ['status'=>'FINALIST_READY','message'=>$msg,'jumlah_pool'=>$poolCount,'expected'=>$expected,'scored'=>$scored,'final_count'=>$order,'finalis'=>$selected,'standings'=>$standings];
        } catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();return ['status'=>'ERROR','message'=>'Auto Finalis V68.1: '.$e->getMessage()];}
    }
}
