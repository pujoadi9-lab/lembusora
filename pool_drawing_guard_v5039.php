<?php
// V50.37 - authoritative locked Embu Berpasangan Pool identity. Read-only helpers.
function mk5037Norm($v): string {
    $v=trim((string)$v); $v=preg_replace('/\s+/u',' ',$v)??$v;
    return function_exists('mb_strtolower')?mb_strtolower($v,'UTF-8'):strtolower($v);
}
function mk5037Slot(array $r): ?string {
    if (stripos((string)($r['nama_kategori']??''),'berpasangan')===false || stripos((string)($r['jenis_lomba']??''),'randori')!==false) return null;
    $ket=(string)($r['keterangan_partai']??'');
    if (!preg_match('/\bPOOL[\s_-]*([A-I])\b/i',$ket,$p) || preg_match('/\bFINAL\b/i',$ket)) return null;
    if (!preg_match('/\b(?:TAMPIL\s*(?:NO\.?\s*)?|GAME[\s_-]*)(\d+)\b/i',$ket,$n)) return 'INVALID';
    return 'POOL_'.strtoupper($p[1]).':'.(int)$n[1];
}
function mk5037Query(PDO $pdo,string $sql,array $args=[]): array {
    $s=$pdo->prepare($sql); $s->execute($args); return $s->fetchAll(PDO::FETCH_ASSOC)?:[];
}
function mk5037Load(PDO $pdo,int $kid): array {
    $a=mk5037Query($pdo,"SELECT a.hasil_json,a.hasil_hash FROM drawing_audit_log_v2 a JOIN drawing_protocol_state s ON s.kelas_id=a.kelas_id AND s.run_id=a.run_id JOIN master_kelas k ON k.id=a.kelas_id WHERE a.kelas_id=? AND a.drawing_key='pool' AND a.round_no=3 AND UPPER(TRIM(s.status))='SAVED' AND LOWER(TRIM(k.status_drawing))='sudah diundi'",[$kid]);
    if(count($a)!==1) throw new RuntimeException('Audit Drawing putaran 3 terkunci tidak ditemukan/ambigu.');
    $raw=(string)$a[0]['hasil_json']; $payload=json_decode($raw,true);
    if(!is_array($payload)||!is_array($payload['pools']??null)) throw new RuntimeException('Format snapshot Pool tidak valid.');
    $hash=(string)($a[0]['hasil_hash']??'');
    $reencoded=json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    if($hash==='' || (!hash_equals($hash,hash('sha256',$raw)) && !hash_equals($hash,hash('sha256',(string)$reencoded)))) throw new RuntimeException('Hash audit Drawing tidak cocok.');
    $map=[];$ids=[];
    foreach($payload['pools'] as $p=>$list){
        if(!preg_match('/^POOL_([A-I])$/',(string)$p)||!is_array($list)) throw new RuntimeException('Label Pool audit tidak valid.');
        foreach($list as $v){
            $id=(int)($v['id']??0);$no=(int)($v['nomor_undian']??0);$n1=trim((string)($v['nama']??''));$n2=trim((string)($v['nama_atlet_2']??''));$k=trim((string)($v['kontingen']??''));$slot=$p.':'.$no;
            if($id<=0||$no<=0||$n1===''||$n2===''||$k===''||$k==='-'||$n1==='-'||$n2==='-'||stripos($n2,'belum lengkap')!==false||isset($map[$slot])||isset($ids[$id])||mk5037Norm($n1)===mk5037Norm($n2)) throw new RuntimeException('Identitas/nomor undian audit tidak lengkap atau duplikat.');
            $ids[$id]=true;$map[$slot]=['pid'=>$id,'n1'=>$n1,'n2'=>$n2,'name'=>$n1.' & '.$n2,'kontingen'=>$k];
        }
    }
    $db=[];
    foreach(mk5037Query($pdo,"SELECT peserta_id,nomor_undian,babak FROM hasil_drawing WHERE kelas_id=?",[$kid]) as $r){
        $b=strtoupper(trim((string)$r['babak']));if(!preg_match('/^POOL_[A-I]$/',$b))continue;
        $key=$b.':'.(int)$r['nomor_undian'];if(isset($db[$key]))throw new RuntimeException('Slot hasil_drawing duplikat.');$db[$key]=(int)$r['peserta_id'];
    }
    if(!$map||count($map)!==count($db))throw new RuntimeException('Jumlah slot snapshot dan hasil_drawing tidak sama.');
    foreach($map as $key=>$p)if(($db[$key]??0)!==$p['pid'])throw new RuntimeException('Snapshot dan hasil_drawing berbeda di '.$key.'.');
    return $map;
}
function mk5037NameMatches(string $raw,array $p): bool {
    $raw=trim($raw);
    if(preg_match('/^(.*?)\s*\(([^()]*)\)\s*$/u',$raw,$m)){
        if(mk5037Norm($m[2])!==mk5037Norm($p['kontingen']))return false;$raw=$m[1];
    }
    $parts=strpos($raw,'&')!==false ? preg_split('/\s*&\s*/u',$raw,-1,PREG_SPLIT_NO_EMPTY) : preg_split('/\s+dan\s+/iu',$raw,-1,PREG_SPLIT_NO_EMPTY);
    if(count($parts)!==2)return false;
    $a=array_map('mk5037Norm',$parts);$b=[mk5037Norm($p['n1']),mk5037Norm($p['n2'])];sort($a);sort($b);return $a===$b;
}
function mk5037Identity(PDO $pdo,array $p): array {
    $ids=[];$photos=[];
    foreach([$p['n1'],$p['n2']] as $n){
        $r=mk5037Query($pdo,"SELECT a.id,a.foto_atlet FROM atlet a JOIN kontingen k ON k.id=a.kontingen_id WHERE LOWER(TRIM(a.nama_lengkap))=LOWER(TRIM(?)) AND LOWER(TRIM(k.nama_kontingen))=LOWER(TRIM(?))",[$n,$p['kontingen']]);
        if(count($r)!==1||(int)$r[0]['id']<=0)throw new RuntimeException('Master atlet tidak unik: '.$n);
        $ids[]=(int)$r[0]['id'];$photos[]=trim((string)($r[0]['foto_atlet']??''));
    }
    if(count(array_unique($ids))!==2)throw new RuntimeException('ID atlet pasangan duplikat.');
    return ['ids'=>$ids,'photos'=>$photos];
}
function mk5037Ids($raw): array {
    $a=json_decode((string)$raw,true);if(!is_array($a))return []; $a=array_values(array_unique(array_map('intval',$a)));sort($a);return $a;
}
function mk5037Diff(array $row,array $p,array $identity): string {
    if(!mk5037NameMatches((string)($row['atlet_merah']??''),$p))return 'Nama/ID pasangan rundown berbeda atau masih placeholder.';
    $k=mk5037Norm($row['kontingen_merah']??'');if($k!==mk5037Norm($p['kontingen']))return 'Kontingen rundown belum sesuai.';
    if(!in_array(trim((string)($row['atlet_putih']??'')),['','-'],true))return 'Sudut putih tidak kosong (bukan penampilan satu sisi).';
    $ids=$identity['ids'];sort($ids);
    if(array_key_exists('athlete_ids_merah',$row)&&mk5037Ids($row['athlete_ids_merah'])!==$ids)return 'ID atlet merah berbeda.';
    if(array_key_exists('potential_athlete_ids',$row)&&mk5037Ids($row['potential_athlete_ids'])!==$ids)return 'ID potensi atlet berbeda.';
    if(array_key_exists('athlete_ids_putih',$row)&&mk5037Ids($row['athlete_ids_putih']))return 'ID atlet putih tidak kosong.';
    return '';
}
function mk5037Expected(PDO $pdo,array $row): ?array {
    $slot=mk5037Slot($row);if($slot===null)return null;
    if($slot==='INVALID')throw new RuntimeException('Nomor tampil Pool tidak terbaca.');
    static $cache=[],$identities=[];$kid=(int)$row['master_kelas_id'];
    if(!isset($cache[$kid]))$cache[$kid]=mk5037Load($pdo,$kid);
    if(!isset($cache[$kid][$slot]))throw new RuntimeException('Slot '.$slot.' tidak ada di Drawing terkunci.');
    $p=$cache[$kid][$slot];if(!isset($identities[$kid][$slot]))$identities[$kid][$slot]=mk5037Identity($pdo,$p);$identity=$identities[$kid][$slot];
    return ['p'=>$p,'identity'=>$identity,'slot'=>$slot,'diff'=>mk5037Diff($row,$p,$identity)];
}
function mk5037Guard(PDO $pdo,int $rid): ?array {
    $r=mk5037Query($pdo,'SELECT rd.*,mk.nama_kategori,mk.jenis_lomba FROM rundown_detail rd JOIN master_kelas mk ON mk.id=rd.master_kelas_id WHERE rd.id=?',[$rid]);
    if(count($r)!==1)return null;
    $e=mk5037Expected($pdo,$r[0]);
    if($e&&$e['diff']!=='')throw new RuntimeException('V50.37: '.$e['slot'].' tidak sinkron dengan Drawing. '.$e['diff'].' Buka Audit Pool V50.37 sebelum menilai.');
    return $e;
}

function mk5037HistoricalConflict(array $v): bool {
    $r=$v['row'];$p=$v['p'];$ids=$v['identity']['ids'];sort($ids);
    if(!mk5037NameMatches((string)($r['atlet_merah']??''),$p))return true;
    $k=mk5037Norm($r['kontingen_merah']??'');if($k!==''&&$k!=='-'&&$k!==mk5037Norm($p['kontingen']))return true;
    foreach(['athlete_ids_merah','potential_athlete_ids'] as $c){$a=mk5037Ids($r[$c]??'');if($a&&$a!==$ids)return true;}
    return !in_array(trim((string)($r['atlet_putih']??'')),['','-'],true)||!empty(mk5037Ids($r['athlete_ids_putih']??''));
}
