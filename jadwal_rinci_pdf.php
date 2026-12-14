<?php
// MassKenshi V138.4 - PDF jadwal rinci (identity resolver V82.1). Helper ini tidak boleh diakses langsung.
if (!defined('MK_JADWAL_RINCI_INTERNAL')) { http_response_code(403); exit; }

function mkRinciBuildRows1383(array $config, array $daftar_partai_per_court, bool $excelDay3FixedActive): array {
    $parts_jam = explode(':', $config['jam_mulai']);
    $start_min = ((int)($parts_jam[0] ?? 8) * 60) + (int)($parts_jam[1] ?? 0);
    
    $parts_selesai = explode(':', $config['jam_selesai']);
    $end_min = ((int)($parts_selesai[0] ?? 17) * 60) + (int)($parts_selesai[1] ?? 0);
    
    $display_time_blocks = scheduleTimeBlocks($config);
    
    $days_courts_data = [];
    for ($c = 1; $c <= (int)$config['jumlah_court']; $c++) {
        $counter = 1;
        $court_items = $daftar_partai_per_court[$c] ?? [];
        $items_by_saved_day = [];
    
        // Kolom `hari` yang tersimpan menjadi sumber kebenaran.
        // Ini membuat pemindahan manual Hari/Court tetap berada di tempat yang dipilih setelah reload.
        foreach ($court_items as $item) {
            $saved_day = max(1, (int)($item['hari'] ?? 1));
            $items_by_saved_day[$saved_day][] = $item;
        }
        ksort($items_by_saved_day);
    
        foreach ($items_by_saved_day as $saved_day => $items_day) {
            $curr_min = $start_min;
    
            $inserted_time_blocks = [];
            foreach ($items_day as $item) {
                $is_bye_item = isExplicitByeMatch($item);
                $is_conditional_g15 = rollingIsConditionalResetFinalRow($item);
                $durasi_match = $is_bye_item ? 0 : max(0, (int)($item['durasi_menit'] ?? 3));
    
                // V4: prioritaskan jam rencana authoritative dari generator/recalculate.
                // Dengan ini jeda recovery 30 menit tidak hilang saat halaman direload.
                $stored_start = scheduleParseClock((string)($item['waktu_mulai_rencana'] ?? ''), -1);
                $stored_end = scheduleParseClock((string)($item['waktu_selesai_rencana'] ?? ''), -1);
                if ($is_conditional_g15 && !($excelDay3FixedActive && $saved_day === 3)) {
                    // Di luar mode Excel Fixed, slot kondisional tidak menggeser jam partai wajib di rundown.
                    $match_start = $curr_min;
                    $match_end = $curr_min;
                } elseif ($stored_start >= 0 && $stored_end >= 0) {
                    $match_start = $stored_start;
                    $match_end = $stored_end;
                    $curr_min = max($curr_min, $match_end);
                } else {
                    $match_start = scheduleAdjustForTimeBlocks($curr_min,$durasi_match,$display_time_blocks);
                    $match_end = $match_start + $durasi_match;
                }
    
                // V76: sisipkan seluruh blok waktu yang sudah terlewati sebelum partai ini.
                foreach ($display_time_blocks as $tbDisp) {
                    $tbKey=(string)$tbDisp['key'];
                    if (!empty($inserted_time_blocks[$tbKey])) continue;
                    if ($match_start >= (int)$tbDisp['end']) {
                        $days_courts_data[$saved_day][$c][] = [
                            'is_ishoma' => true, // marker kompatibilitas grouping lama
                            'is_time_block' => true,
                            'time_block_key' => $tbKey,
                            'time_block_label' => (string)$tbDisp['label'],
                            'time_start' => (string)$tbDisp['start_text'],
                            'time_end' => (string)$tbDisp['end_text'],
                        ];
                        $inserted_time_blocks[$tbKey]=true;
                    }
                }
    
                if ($is_conditional_g15 && !($excelDay3FixedActive && $saved_day === 3)) {
                    // Di luar mode Excel Fixed, waktu G-15 belum authoritative sampai G-14 selesai.
                    $time_start_str = 'KONDISIONAL';
                    $time_end_str = 'SETELAH G-14';
                    $item['is_conditional_g15'] = true;
                } else {
                    $time_start_str = sprintf('%02d:%02d', floor($match_start / 60) % 24, $match_start % 60);
                    $curr_min = $match_end;
                    $time_end_str = sprintf('%02d:%02d', floor($curr_min / 60) % 24, $curr_min % 60);
                }
    
                $item['computed_index'] = ($excelDay3FixedActive && $saved_day === 3) ? (int)($item['urutan'] ?? $counter) : $counter;
                $counter++;
                $item['time_start'] = $time_start_str;
                $item['time_end'] = $time_end_str;
                $item['is_bye'] = $is_bye_item;
    
                $days_courts_data[$saved_day][$c][] = $item;
            }
    
            // Tambahkan blok waktu lain yang belum tersisip agar rundown/cetak tetap menampilkan agenda.
            foreach ($display_time_blocks as $tbDisp) {
                $tbKey=(string)$tbDisp['key'];
                if (!empty($inserted_time_blocks[$tbKey])) continue;
                $days_courts_data[$saved_day][$c][] = [
                    'is_ishoma' => true,
                    'is_time_block' => true,
                    'time_block_key' => $tbKey,
                    'time_block_label' => (string)$tbDisp['label'],
                    'time_start' => (string)$tbDisp['start_text'],
                    'time_end' => (string)$tbDisp['end_text'],
                ];
                $inserted_time_blocks[$tbKey]=true;
            }
        }
    }
    
    
    return $days_courts_data;
}

function mkRinci_flagsForClass1384(array $k): array {
    $cat=strtolower(trim((string)$k['nama_kategori'].' '.(string)($k['kelompok_tanding']??'')));
    $jenis=strtolower(trim((string)$k['jenis_lomba']));
    return [
        'randori'=>$jenis==='randori',
        'tandoku'=>str_contains($cat,'tandoku')||str_contains($cat,'solo')||str_contains($cat,'perorangan'),
        'pair'=>str_contains($cat,'berpasangan')||str_contains($cat,'pair'),
        'team'=>str_contains($cat,'beregu')||str_contains($cat,'team')||str_contains($cat,'group'),
    ];
}
// V8: mirror the V58 participant resolver in Drawing V82.1.
// Primary IDs for pairs are pendaftaran_atlet.id, NOT pemetaan_by_name.id.
function mkRinci_baganNormV81384(string $s): string {
    $s=strtoupper(trim($s));
    $s=str_replace(['≤','≥','–','—','−','_','/','\\','(',')','[',']','{','}',',','.',':',';'],[' <= ',' >= ','-','-','-',' ',' ',' ',' ',' ',' ',' ',' ',' ',' ',' ',' '],$s);
    return trim(preg_replace('/\s+/u',' ',$s)??$s);
}
function mkRinci_baganTypeV81384(string $s): string {
    $n=mkRinci_baganNormV81384($s);
    if(str_contains($n,'TANDOKU')||str_contains($n,'SOLO')||str_contains($n,'PERORANGAN'))return 'TANDOKU';
    if(str_contains($n,'BERPASANGAN')||str_contains($n,'PAIR'))return 'BERPASANGAN';
    if(str_contains($n,'BEREGU')||str_contains($n,'TEAM')||str_contains($n,'GROUP'))return 'BEREGU';
    return '';
}
function mkRinci_baganGenderV81384(string $s): string {
    $n=mkRinci_baganNormV81384($s);
    if(str_contains($n,'CAMPURAN')||str_contains($n,'MIX'))return 'CAMPURAN';
    if(str_contains($n,'PUTRI')||str_contains($n,'WOMEN')||str_contains($n,'FEMALE'))return 'PUTRI';
    if(str_contains($n,'PUTRA')||str_contains($n,'MEN')||str_contains($n,'MALE'))return 'PUTRA';
    return '';
}
function mkRinci_baganLevelV81384(string $s): string {
    $n=mkRinci_baganNormV81384($s);
    if(str_contains($n,'YUDANSHA')||preg_match('/\bDAN\b/u',$n))return 'YUDANSHA';
    if(str_contains($n,'KYUKENSHI')||str_contains($n,'KYU KENSHI')||preg_match('/\bKYU\b/u',$n)){
        preg_match_all('/\bKYU\s*([0-9]+)\b/u',$n,$m);
        if(!empty($m[1])){$nums=array_values(array_unique(array_map('intval',$m[1])));sort($nums);return 'KYU:'.implode(',',$nums);}
        return 'KYU';
    }return '';
}
function mkRinci_baganRandoriSignatureV81384(string $s): string {
    $n=mkRinci_baganNormV81384($s);if(!str_contains($n,'RANDORI'))return '';
    $g=mkRinci_baganGenderV81384($n);if($g==='')return '';
    preg_match_all('/\d+(?:[.,]\d+)?/u',$n,$m);$nums=[];
    foreach($m[0]??[] as $v){$num=(float)str_replace(',','.',$v);if($num>0&&$num<200)$nums[(string)$num]=$num;}
    $nums=array_values($nums);sort($nums,SORT_NUMERIC);
    if(count($nums)>=2){$shape='RANGE';$key=[reset($nums),end($nums)];}
    elseif(count($nums)===1){$shape=(str_contains($n,'<=')||str_contains($n,'< =')||str_contains($n,'MAKS')||str_contains($n,'SAMPAI'))?'LE':((str_contains($n,'>')||str_contains($n,'DI ATAS')||str_contains($n,'PLUS'))?'GT':'ONE');$key=$nums;}
    else return '';
    return $g.'|'.$shape.'|'.implode('-',array_map(static fn($x)=>rtrim(rtrim(number_format((float)$x,2,'.',''),'0'),'.'),$key));
}
function mkRinci_baganEquivalentV81384(string $cat,string $group,string $other,string $jenis,bool $registration): bool {
    $a=mkRinci_baganNormV81384($cat);$b=mkRinci_baganNormV81384($other);if($b===''||($registration&&$a===''))return false;if($a===$b)return true;
    if(strtoupper(trim($jenis))==='RANDORI'){
        if(!$registration)return false;
        $sa=mkRinci_baganRandoriSignatureV81384($cat);$sb=mkRinci_baganRandoriSignatureV81384($other);if($sa===''||$sb==='')return false;if($sa===$sb)return true;
        $pa=explode('|',$sa);$pb=explode('|',$sb);return count($pa)===3&&count($pb)===3&&$pa[0]===$pb[0]&&$pa[2]===$pb[2]&&($pa[1]==='ONE'||$pb[1]==='ONE');
    }
    $ta=mkRinci_baganTypeV81384($a.' '.mkRinci_baganNormV81384($group));$tb=mkRinci_baganTypeV81384($b);
    if($ta!==''&&$tb!==''&&$ta!==$tb)return false;
    $ga=mkRinci_baganGenderV81384($a.' '.mkRinci_baganNormV81384($group));$gb=mkRinci_baganGenderV81384($b);
    if($ga!==''&&$gb!==''&&$ga!==$gb)return false;
    $la=mkRinci_baganLevelV81384($a);$lb=mkRinci_baganLevelV81384($b);
    if($la!==''&&$lb!==''){
        if($la==='YUDANSHA'||$lb==='YUDANSHA'){if($la!==$lb)return false;}
        elseif(str_starts_with($la,'KYU:')&&str_starts_with($lb,'KYU:')&&$la!==$lb)return false;
    }
    return $ta!==''&&$tb===$ta;
}
function mkRinci_baganFilterRowsV81384(array $rows,array $k,bool $registration): array {
    $out=[];$seen=[];$kid=(int)$k['id'];$cat=(string)$k['nama_kategori'];$group=(string)($k['kelompok_tanding']??'');$jenis=(string)$k['jenis_lomba'];
    foreach($rows as $r){
        $aid=(int)($r['atlet_id']??0);if($aid<=0||isset($seen[$aid]))continue;
        $other=trim((string)($r['kategori_tanding']??''));
        if(!(($kid>0&&(int)($r['kelas_id']??0)===$kid)||($other!==''&&strcasecmp(trim($cat),$other)===0)||mkRinci_baganEquivalentV81384($cat,$group,$other,$jenis,$registration)))continue;
        if(strcasecmp(trim($jenis),'Randori')===0&&strcasecmp(trim((string)($r['status_timbang']??'')),'Lulus')!==0)continue;
        $seen[$aid]=true;$out[]=$r;
    }return $out;
}
function mkRinci_baganRosterV81384(array $raw,array $f): array {
    $out=[];$groups=[];
    foreach($raw as $r){
        $aid=(int)$r['atlet_id'];$tid=(int)($r['kontingen_id']??0);$dojo=trim((string)($r['nama_kontingen']??'-'));
        if($f['randori']||$f['tandoku']||(!$f['pair']&&!$f['team'])){
            $out[]=['id'=>$aid,'nama'=>(string)$r['nama_lengkap'],'dojo'=>$dojo,'nomor_undian'=>0,'nama_atlet_2'=>'-','anggota_regu'=>''];
        }else{$key=$tid>0?'ID'.$tid:'N'.strtoupper($dojo);$groups[$key][]=$r;}
    }
    foreach($groups as $rows){
        if($f['pair']){
            for($i=0;$i<count($rows);$i+=2){$a=$rows[$i];$b=$rows[$i+1]??null;
                $out[]=['id'=>(int)($a['mapping_id']??$a['atlet_id']),'nama'=>(string)$a['nama_lengkap'],'nama_atlet_2'=>(string)($b['nama_lengkap']??'(Belum Lengkap / 1 Orang)'),'dojo'=>(string)($a['nama_kontingen']??'-'),'nomor_undian'=>0,'anggota_regu'=>''];
            }
        }elseif($f['team']){
            $tid=(int)($rows[0]['kontingen_id']??0);$dojo=trim((string)($rows[0]['nama_kontingen']??'-'));
            $out[]=['id'=>$tid>0?$tid:(int)end($rows)['mapping_id'],'nama'=>$dojo,'dojo'=>$dojo,'nomor_undian'=>0,'nama_atlet_2'=>'Regu Resmi','anggota_regu'=>implode(', ',array_column($rows,'nama_lengkap'))];
        }
    }return $out;
}
function mkRinci_fetchParticipants1384(PDO $pdo,array $k,array $saved): array {
    // Cache raw rows once per export. SQL ordering matches Drawing V82.1.
    static $registration=null,$mapping=null;
    if($registration===null){
        try{$registration=$pdo->query("SELECT pa.id AS mapping_id,COALESCE(pa.kelas_id,0) AS kelas_id,COALESCE(pa.nama_kategori,'') AS kategori_tanding,pa.atlet_id,a.kontingen_id,a.nama_lengkap,COALESCE(a.status_timbang,'') AS status_timbang,k.nama_kontingen FROM pendaftaran_atlet pa JOIN atlet a ON a.id=pa.atlet_id LEFT JOIN kontingen k ON k.id=a.kontingen_id WHERE pa.atlet_id IS NOT NULL AND pa.atlet_id>0 ORDER BY k.nama_kontingen ASC,a.nama_lengkap ASC,pa.id ASC")->fetchAll(PDO::FETCH_ASSOC)?:[];}catch(Throwable $e){$registration=[];error_log('[Bagan V8] pendaftaran_atlet: '.$e->getMessage());}
    }
    $raw=mkRinci_baganFilterRowsV81384($registration,$k,true);
    if($raw)return mkRinci_baganRosterV81384($raw,mkRinci_flagsForClass1384($k));
    // Fallback only when primary has no eligible rows. Never merge ID namespaces.
    if($mapping===null){
        try{$mapping=$pdo->query("SELECT pbn.id AS mapping_id,COALESCE(pbn.kelas_id,0) AS kelas_id,COALESCE(pbn.kategori_tanding,'') AS kategori_tanding,pbn.atlet_id,COALESCE(NULLIF(pbn.kontingen_id,0),a.kontingen_id) AS kontingen_id,a.nama_lengkap,COALESCE(a.status_timbang,'') AS status_timbang,k.nama_kontingen FROM pemetaan_by_name pbn JOIN atlet a ON a.id=pbn.atlet_id LEFT JOIN kontingen k ON k.id=COALESCE(NULLIF(pbn.kontingen_id,0),a.kontingen_id) WHERE pbn.atlet_id IS NOT NULL AND pbn.atlet_id>0 ORDER BY k.nama_kontingen ASC,pbn.id ASC")->fetchAll(PDO::FETCH_ASSOC)?:[];}
        catch(Throwable $e){try{$mapping=$pdo->query("SELECT pbn.id AS mapping_id,0 AS kelas_id,COALESCE(pbn.kategori_tanding,'') AS kategori_tanding,pbn.atlet_id,a.kontingen_id,a.nama_lengkap,COALESCE(a.status_timbang,'') AS status_timbang,k.nama_kontingen FROM pemetaan_by_name pbn JOIN atlet a ON a.id=pbn.atlet_id LEFT JOIN kontingen k ON k.id=a.kontingen_id WHERE pbn.atlet_id IS NOT NULL AND pbn.atlet_id>0 ORDER BY k.nama_kontingen ASC,pbn.id ASC")->fetchAll(PDO::FETCH_ASSOC)?:[];}catch(Throwable $e2){$mapping=[];error_log('[Bagan V8] pemetaan_by_name: '.$e2->getMessage());}}
    }
    return mkRinci_baganRosterV81384(mkRinci_baganFilterRowsV81384($mapping,$k,false),mkRinci_flagsForClass1384($k));
}


// V138.4: resolve every scheduled Embu slot against the same participant
// source as Drawing V82.1 / Download Bagan V8. No writes to rundown or drawing.
function mkRinciSlot1384(string $text): ?array {
    if (!preg_match('/^\s*(GAME[ _-]*[12]|POOL[ _-]*[A-I]|FINAL(?:[ _-]+LANGSUNG)?)\s*(?:[•·:\-]\s*)?TAMPIL\s*(?:NO\.?\s*)?(\d+)\s*$/iu', $text, $m)) return null;
    $stage=preg_replace('/[\s-]+/','_',strtoupper(trim($m[1])));
    if (preg_match('/^(GAME|POOL)([12A-I])$/',$stage,$n)) $stage=$n[1].'_'.$n[2];
    $no=(int)$m[2];
    return $no>0?[$stage,$no]:null;
}
function mkRinciStage1384(string $s): string {return preg_replace('/[\s-]+/','_',strtoupper(trim($s)));}
function mkRinciParticipantText1384(array $p,array $f): ?string {
    $name=trim((string)($p['nama']??''));$dojo=trim((string)($p['dojo']??''));
    if($name===''||$name==='-'||$dojo===''||$dojo==='-')return null;
    if($f['team']) {
        $members=trim((string)($p['anggota_regu']??''));
        if($members==='')return null;
        $name=implode("\n",preg_split('/\s*,\s*/u',$members,-1,PREG_SPLIT_NO_EMPTY));
    } elseif($f['pair']) {
        $second=trim((string)($p['nama_atlet_2']??''));
        if($second===''||$second==='-'||stripos($second,'Belum Lengkap')!==false)return null;
        $name.="\n& ".$second;
    }
    return $name."\n(".$dojo.')';
}
function mkRinciPending1384(string $s): bool {
    return (bool)preg_match('/^(?:PEMENANG|KALAH|LOSER|FINALIS\s+\d+|JUARA\s+POOL|RUNNER[ -]?UP\s+POOL)\b|^\s*[A-Z][12]$/iu',trim($s))||stripos($s,'MENUNGGU HASIL')!==false||stripos($s,'MENUNGGU DRAWING')!==false;
}
function mkRinciVerifyText1384(string $old,string $reason): string {
    return 'PERLU VERIFIKASI: '.$reason.($old!==''&&$old!=='-'?"\nRundown: ".$old:'');
}
function mkRinciApplyIdentity1384(array $r,array $k,array $draw,array $roster): array {
    $slot=mkRinciSlot1384((string)($r['keterangan_partai']??''));
    if(!$slot)return $r;
    $old=trim((string)($r['atlet_merah']??''));
    if(strtoupper($old)==='BYE'||mkRinciPending1384($old))return $r;
    [$stage,$no]=$slot;
    $hits=[];
    foreach($draw as $d){
        $b=mkRinciStage1384((string)($d['babak']??''));
        if($b===$stage&&(int)($d['nomor_undian']??0)===$no)$hits[]=$d;
    }
    // Legacy FINAL and FINAL_LANGSUNG can be synonyms only if no exact slot.
    if(!$hits&&in_array($stage,['FINAL','FINAL_LANGSUNG'],true)){
        foreach($draw as $d)if(in_array(mkRinciStage1384((string)($d['babak']??'')),['FINAL','FINAL_LANGSUNG'],true)&&(int)($d['nomor_undian']??0)===$no)$hits[]=$d;
    }
    // Pool finals with a pending slot are never promoted by this exporter.
    // For already populated final slots, preserve only if a unique saved final identity exists.
    $fail=static function(string $why) use($r,$old):array{
        $r['_mk_rinci_merah1384']=mkRinciVerifyText1384($old,$why);
        return $r;
    };
    if(count($hits)!==1)return $fail(count($hits)>1?'Nomor tampil ganda pada drawing':'Slot drawing tidak ditemukan');
    $pid=(int)($hits[0]['peserta_id']??0);
    if(preg_match('/^(?:PASANGAN|REGU|KONTINGEN|ATLET)\s*#\s*(\d+)\b/iu',$old,$m)&&(int)$m[1]!==$pid)return $fail('ID rundown berbeda dari drawing');
    $matches=array_values(array_filter($roster,static fn($p)=>(int)($p['id']??0)===$pid));
    if($pid<=0||count($matches)!==1)return $fail('Identitas drawing #'.$pid.' belum dapat dipastikan');
    $label=mkRinciParticipantText1384($matches[0],mkRinci_flagsForClass1384($k));
    if($label===null)return $fail('Nama anggota atau kontingen belum lengkap');
    $r['_mk_rinci_merah1384']=$label;
    return $r;
}
// Keep the V138.3 call signature: the existing Manajemen Jadwal endpoint needs no edit.
function mkRinciFillReguIds1383(PDO $pdo, array $days): array {
    $classIds=[];
    foreach($days as $courts)foreach($courts as $rows)foreach($rows as $r){
        $kid=(int)($r['master_kelas_id']??0);
        if($kid>0&&stripos((string)($r['jenis_lomba']??''),'embu')!==false&&mkRinciSlot1384((string)($r['keterangan_partai']??'')))$classIds[$kid]=true;
    }
    $classes=[];$drawing=[];$rosters=[];
    foreach(array_chunk(array_keys($classIds),200) as $ids){
        $ph=implode(',',array_fill(0,count($ids),'?'));
        $st=$pdo->prepare("SELECT * FROM master_kelas WHERE id IN ($ph)");$st->execute($ids);
        foreach($st->fetchAll(PDO::FETCH_ASSOC) as $k)$classes[(int)$k['id']]=$k;
        $st=$pdo->prepare("SELECT kelas_id,peserta_id,nomor_undian,babak FROM hasil_drawing WHERE kelas_id IN ($ph) ORDER BY kelas_id,babak,nomor_undian,id");$st->execute($ids);
        foreach($st->fetchAll(PDO::FETCH_ASSOC) as $d)$drawing[(int)$d['kelas_id']][]=$d;
    }
    foreach($classes as $kid=>$k)$rosters[$kid]=mkRinci_fetchParticipants1384($pdo,$k,$drawing[$kid]??[]);
    foreach($days as &$courts)foreach($courts as &$rows)foreach($rows as &$r){
        $kid=(int)($r['master_kelas_id']??0);
        if(!isset($classIds[$kid])||!mkRinciSlot1384((string)($r['keterangan_partai']??'')))continue;
        $old=trim((string)($r['atlet_merah']??''));
        if(mkRinciPending1384($old)||strtoupper($old)==='BYE')continue;
        if(!isset($classes[$kid])||mkRinci_baganNormV81384((string)($classes[$kid]['nama_kategori']??''))!==mkRinci_baganNormV81384((string)($r['nama_kategori']??''))){
            $r['_mk_rinci_merah1384']=mkRinciVerifyText1384($old,'Kelas rundown tidak cocok dengan master kelas');continue;
        }
        $r=mkRinciApplyIdentity1384($r,$classes[$kid],$drawing[$kid]??[],$rosters[$kid]??[]);
    }
    unset($r,$rows,$courts);
    return $days;
}

// ID atlet pasti saja, tidak menggunakan potential_athlete_ids untuk nama finalis.
function mkRinciLoadAthletes1383(PDO $pdo, array $days): array {
    $ids=[];
    foreach ($days as $courts) foreach ($courts as $rows) foreach ($rows as $r) {
        foreach (['merah','putih'] as $side) {
            if ($side==='merah' && isset($r['_mk_rinci_merah1384'])) continue;
            foreach (scheduleDecodeIds($r['athlete_ids_'.$side]??'') as $id) $ids[$id]=true;
        }
    }
    $out=[];
    foreach (array_chunk(array_keys($ids),400) as $chunk) {
        $ph=implode(',',array_fill(0,count($chunk),'?'));
        try {
            $st=$pdo->prepare("SELECT a.id,a.nama_lengkap,COALESCE(NULLIF(k.nama_kontingen,''),NULLIF(a.asal_dojo,''),'-') AS kontingen FROM atlet a LEFT JOIN kontingen k ON k.id=a.kontingen_id WHERE a.id IN ($ph)");
            $st->execute($chunk);
        } catch (Throwable $e) {
            $st=$pdo->prepare("SELECT a.id,a.nama_lengkap,COALESCE(k.nama_kontingen,'-') AS kontingen FROM atlet a LEFT JOIN kontingen k ON k.id=a.kontingen_id WHERE a.id IN ($ph)");
            $st->execute($chunk);
        }
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $a) $out[(int)$a['id']]=['nama'=>trim((string)$a['nama_lengkap']),'kontingen'=>trim((string)$a['kontingen'])];
    }
    return $out;
}
function mkRinciSide1383(array $r, string $side, array $meta): string {
    if ($side==='merah' && isset($r['_mk_rinci_merah1384'])) return (string)$r['_mk_rinci_merah1384'];
    $name=trim((string)($r['atlet_'.$side]??''));
    $kont=trim((string)($r['kontingen_'.$side]??''));
    // Placeholder tidak boleh tertukar dengan kandidat potensial.
    if (preg_match('/^(?:PEMENANG|KALAH|LOSER|FINALIS\s+\d+|JUARA\s+POOL|RUNNER[ -]?UP\s+POOL)\b|^\s*[A-Z][12]$/iu',$name) || stripos($name,'MENUNGGU HASIL')!==false) return $name."\n(Kontingen menunggu hasil)";
    if (strtoupper($name)==='BYE') return 'BYE';
    $ids=scheduleDecodeIds($r['athlete_ids_'.$side]??'');
    if ($ids) {
        $lines=[];$missing=[];
        foreach ($ids as $id) {
            if (empty($meta[$id]['nama'])) { $missing[]=$id; continue; }
            $k=$meta[$id]['kontingen']??'';
            if ($k===''||$k==='-') $k=$kont;
            $lines[]=$meta[$id]['nama'].' ('.(($k!==''&&$k!=='-')?$k:'Kontingen belum tercatat').')';
        }
        if ($lines) {
            if ($missing) { $lines[]='Data anggota belum lengkap: '.count($missing); if ($name!==''&&$name!=='-') $lines[]='Rundown: '.$name; }
            return implode("\n",$lines);
        }
    }
    if ($name===''||$name==='-') return '-';
    // Rundown legacy menyimpan nama berikut kontingen dalam tanda kurung.
    if ($kont===''||$kont==='-') {
        if (preg_match('/^(.+?)\s*\(([^()]+)\)\s*$/u',$name,$m)) { $name=trim($m[1]); $kont=trim($m[2]); }
        elseif (stripos((string)($r['nama_kategori']??''),'beregu')!==false) { $kont=$name; return 'Anggota regu belum tercatat' . "\n(".$kont.')'; }
    }
    if ($kont!==''&&$kont!=='-') {
        if (substr($name,-strlen(' ('.$kont.')'))===' ('.$kont.')') $name=substr($name,0,-strlen(' ('.$kont.')'));
        return $name."\n(".$kont.')';
    }
    return $name."\n(Kontingen belum tercatat)";
}

// PDF A4 native, tanpa Composer/CDN/GD. Font standar PDF (Latin/WinAnsi).
class MkRinciPdf1383 {
    private array $pages=[];
    private string $stream='';
    private float $y=0;
    private string $title;
    private string $location;
    private int $day=0;
    private int $court=0;
    private array $widths=[83,164,149,143];
    private const W=595.28;
    private const H=841.89;
    private const X=28;
    private const BOTTOM=790;
    public function __construct(string $title,string $location) { $this->title=$title; $this->location=$location; }
    private function n(float $v): string { return number_format($v,2,'.',''); }
    private function enc(string $s): string {
        $s=html_entity_decode($s,ENT_QUOTES|ENT_HTML5,'UTF-8');
        if (function_exists('iconv')) { $c=@iconv('UTF-8','Windows-1252//TRANSLIT',$s); if ($c!==false) return $c; }
        return preg_replace('/[^\x20-\x7E\r\n]/','?',$s)??$s;
    }
    private function len(string $s,float $size,bool $bold=false): float {
        $m=$bold?self::BOLD_WIDTH:self::NORMAL_WIDTH; $sum=0;
        for ($i=0,$n=strlen($s);$i<$n;$i++) $sum+=$m[ord($s[$i])]??600;
        return $sum*$size/1000;
    }
    private function wrap(string $s,float $max,float $size,bool $bold=false): array {
        $lines=[];
        foreach (preg_split('/\r\n|\r|\n/',$this->enc($s)) as $para) {
            $line='';
            foreach (preg_split('/\s+/',trim($para),-1,PREG_SPLIT_NO_EMPTY) as $word) {
                $next=$line===''?$word:$line.' '.$word;
                if ($this->len($next,$size,$bold)<=$max) { $line=$next; continue; }
                if ($line!=='') { $lines[]=$line; $line=''; }
                while ($this->len($word,$size,$bold)>$max && strlen($word)>1) {
                    $take=1; while ($take<strlen($word)&&$this->len(substr($word,0,$take+1),$size,$bold)<=$max) $take++;
                    $lines[]=substr($word,0,$take);$word=substr($word,$take);
                }
                $line=$word;
            }
            $lines[]=$line;
        }
        return $lines?:[''];
    }
    private function text(float $x,float $y,string $encoded,float $size=9,bool $bold=false,string $color='0.10 0.15 0.21'): void {
        $encoded=str_replace(['\\','(',')',"\r","\n"],['\\\\','\\(','\\)',' ',' '],$encoded);
        $this->stream.='BT /'.($bold?'F2':'F1').' '.$this->n($size).' Tf '.$color.' rg 1 0 0 1 '.$this->n($x).' '.$this->n(self::H-$y).' Tm ('.$encoded.") Tj ET\n";
    }
    private function rect(float $x,float $y,float $w,float $h,string $fill='1 1 1',bool $border=true): void {
        $this->stream.="q $fill rg 0.76 0.80 0.85 RG 0.45 w ".$this->n($x).' '.$this->n(self::H-$y-$h).' '.$this->n($w).' '.$this->n($h).' re '.($border?'B':'f')." Q\n";
    }
    private function center(string $s,float $y,float $size,bool $bold=false,string $color='0.10 0.15 0.21'): void {
        foreach ($this->wrap($s,539,$size,$bold) as $line) { $this->text((self::W-$this->len($line,$size,$bold))/2,$y,$line,$size,$bold,$color);$y+=$size+3; }
    }
    private function finishPage(): void {
        if ($this->stream==='') return;
        $this->text(self::X,816,$this->enc('MassKenshi | Jadwal rencana - identitas Embu mengikuti drawing resmi'),8,false,'0.35 0.40 0.48');
        $this->text(520,816,'Hal. '.(count($this->pages)+1),8,false,'0.35 0.40 0.48');
        $this->pages[]=$this->stream;$this->stream='';
    }
    public function page(int $day,int $court): void {
        $this->finishPage();$this->day=$day;$this->court=$court;
        $this->center('KEJUARAAN SHORINJI KEMPO',34,12,true);
        $yy=50; foreach ($this->wrap($this->title,539,11,true) as $line) { $this->text((self::W-$this->len($line,11,true))/2,$yy,$line,11,true);$yy+=14; }
        foreach ($this->wrap($this->location,539,9) as $line) { $this->text((self::W-$this->len($line,9))/2,$yy,$line,9);$yy+=12; }
        $this->center('JADWAL RINCI PERTANDINGAN', $yy+7,12,true);
        $this->y=$yy+16;
        $this->rect(self::X,$this->y,539,23,'0.12 0.23 0.52',false);
        $this->text(self::X+8,$this->y+15,$this->enc('HARI KE-'.$day.'  |  COURT / GELANGGANG '.$court),10,true,'1 1 1');$this->y+=23;
        $this->rowInternal(['Jam','Kelas / Partai / No. Tampil','Peserta / Sudut Merah','Sudut Putih (Randori)'],true,'0.91 0.93 0.96',false);
    }
    private function rowInternal(array $cells,bool $bold,string $fill,bool $allowBreak=true): void {
        $size=8.5;$lh=11.2;$pad=6;
        $wrapped=[];$max=0;
        foreach ($this->widths as $i=>$w) { $wrapped[$i]=$this->wrap((string)($cells[$i]??''),$w-2*$pad,$size,$bold);$max=max($max,count($wrapped[$i])); }
        // Split exceptionally long teams across pages; keep normal rows together.
        $rowH=$max*$lh+2*$pad;
        if ($allowBreak && $this->y+$rowH>self::BOTTOM && $this->y>190) $this->page($this->day,$this->court);
        $offset=0;
        while ($offset<$max) {
            $capacity=max(1,(int)floor((self::BOTTOM-$this->y-2*$pad)/$lh));
            $take=min($capacity,$max-$offset);$h=$take*$lh+2*$pad;$x=self::X;
            foreach ($this->widths as $i=>$w) {
                $this->rect($x,$this->y,$w,$h,$fill);
                $lines=array_slice($wrapped[$i],$offset,$take);
                foreach ($lines as $j=>$line) $this->text($x+$pad,$this->y+$pad+$size+$j*$lh,$line,$size,$bold);
                $x+=$w;
            }
            $this->y+=$h;$offset+=$take;
            if ($offset<$max) $this->page($this->day,$this->court);
        }
    }
    public function row(array $cells,string $fill='1 1 1'): void { $this->rowInternal($cells,false,$fill); }
    public function agenda(string $time,string $label): void { $this->rowInternal([$time,$label,'Agenda non-pertandingan',''],true,'1 0.96 0.79'); }
    public function bytes(): string {
        $this->finishPage(); if (!$this->pages) $this->page(1,1); $this->finishPage();
        $objects=[1=>'<< /Type /Catalog /Pages 2 0 R >>',3=>'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',4=>'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>'];
        $kids=[];
        foreach ($this->pages as $i=>$content) {
            $p=5+2*$i;$c=$p+1;$kids[]=$p.' 0 R';
            $objects[$p]='<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595.28 841.89] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents '.$c.' 0 R >>';
            $objects[$c]='<< /Length '.strlen($content)." >>\nstream\n".$content.'endstream';
        }
        $objects[2]='<< /Type /Pages /Count '.count($kids).' /Kids ['.implode(' ',$kids).'] >>';ksort($objects);
        $pdf="%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";$offsets=[0];
        foreach ($objects as $i=>$obj) { $offsets[$i]=strlen($pdf);$pdf.=$i." 0 obj\n".$obj."\nendobj\n"; }
        $xref=strlen($pdf);$n=count($objects)+1;$pdf.="xref\n0 $n\n0000000000 65535 f \n";
        for ($i=1;$i<$n;$i++) $pdf.=sprintf("%010d 00000 n \n",$offsets[$i]);
        return $pdf."trailer\n<< /Size $n /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";
    }
    private const NORMAL_WIDTH = [761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,278,278,355,556,556,889,667,191,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,278,278,584,584,584,556,1015,667,667,722,722,667,611,778,722,278,500,667,556,833,722,778,667,778,722,667,611,722,667,944,667,667,611,278,278,278,469,556,333,556,556,500,556,556,278,556,556,222,222,500,222,833,556,556,556,556,333,500,278,556,500,722,500,500,500,334,260,334,584,761,556,600,222,556,333,1000,556,556,333,1000,667,333,1000,600,611,600,600,222,222,333,333,350,556,1000,333,1000,500,333,944,600,500,667,278,333,556,556,556,556,260,556,333,737,370,556,584,333,737,333,400,584,333,333,333,556,537,278,333,333,365,556,834,834,834,611,667,667,667,667,667,667,1000,722,667,667,667,667,278,278,278,278,722,722,778,778,778,778,778,584,778,722,722,722,722,667,667,611,556,556,556,556,556,556,889,500,556,556,556,556,278,278,278,278,556,556,556,556,556,556,556,584,611,556,556,556,556,500,556,500];
    private const BOLD_WIDTH = [761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,278,333,474,556,556,889,722,238,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,333,333,584,584,584,611,975,722,722,722,722,667,611,778,722,278,556,722,611,833,722,778,667,778,722,667,611,722,667,944,667,667,611,333,278,333,584,556,333,556,611,556,611,556,333,611,611,278,278,556,278,889,611,611,611,611,389,556,333,611,556,778,556,556,500,389,280,389,584,761,556,600,278,556,500,1000,556,556,333,1000,667,333,1000,600,611,600,600,278,278,500,500,350,556,1000,333,1000,556,333,944,600,500,667,278,333,556,556,556,556,280,556,333,737,370,556,584,333,737,333,400,584,333,333,333,611,556,278,333,333,365,556,834,834,834,611,722,722,722,722,722,722,1000,722,667,667,667,667,278,278,278,278,722,722,778,778,778,778,778,584,778,722,722,722,722,667,667,611,556,556,556,556,556,556,889,556,556,556,556,556,278,278,278,278,611,611,611,611,611,611,611,584,611,611,611,611,611,556,611,556];
}

function mkRinciRender1383(array $days,array $meta,string $title,string $location): string {
    $pdf=new MkRinciPdf1383($title,$location);
    ksort($days);
    if (!$days) { $pdf->page(1,1);$pdf->row(['-','Belum ada jadwal tersimpan.','-','-']);return $pdf->bytes(); }
    foreach ($days as $day=>$courts) {
        ksort($courts);
        foreach ($courts as $court=>$rows) {
            $pdf->page((int)$day,(int)$court);
            // UPP hanya pada PDF rinci, mengikuti revisi PDF sebelumnya. Jam pertandingan tidak diubah.
            $last=-1;$upp=null;$lastEnd=-1;
            foreach ($rows as $i=>$r) {
                if (!empty($r['is_ishoma'])) { if (($r['time_block_key']??'')==='upp') $upp=$r; continue; }
                if (!empty($r['is_bye'])||!empty($r['is_conditional_g15'])||isExplicitByeMatch($r)) continue;
                $e=scheduleParseClock((string)($r['time_end']??''),-1);
                if ($e>=$lastEnd && $e>=0) { $lastEnd=$e;$last=$i; }
            }
            $uppMoved=$upp!==null&&$last>=0;
            $uppDuration=$uppMoved?max(1,scheduleParseClock((string)$upp['time_end'],0)-scheduleParseClock((string)$upp['time_start'],0)):0;
            foreach ($rows as $i=>$r) {
                $time=(string)($r['time_start']??'-').' - '.(string)($r['time_end']??'-');
                if (!empty($r['is_ishoma'])||!empty($r['is_recovery_gap'])) {
                    if ($uppMoved&&($r['time_block_key']??'')==='upp') continue;
                    $label=(string)($r['time_block_label']??$r['recovery_gap_label']??'AGENDA');
                    if ($label==='TRADISI KEMPO') $label='TRADISI SHORINJI KEMPO';
                    $pdf->agenda($time,$label);continue;
                }
                if (!empty($r['is_bye'])||isExplicitByeMatch($r)) continue;
                $kelas=trim((string)($r['nama_kategori']??'-'));
                $ket=trim((string)($r['_display_keterangan_v75']??$r['keterangan_partai']??'-'));
                if (!empty($r['operational_override'])) $time="SESUAI LAPANGAN\n(Rencana: $time)";
                if (!empty($r['is_conditional_g15'])) $ket.="\nHanya jika diperlukan";
                $m=mkRinciSide1383($r,'merah',$meta);$p=mkRinciSide1383($r,'putih',$meta);
                $pdf->row([$time,$kelas."\n".$ket,$m,$p],($i%2===0?'1 1 1':'0.97 0.98 0.99'));
                // Bila ada reset final kondisional, tetap dicatat terpisah; UPP bersifat rencana.
                if ($uppMoved&&$i===$last) $pdf->agenda(scheduleFmtClock($lastEnd).' - '.scheduleFmtClock($lastEnd+$uppDuration),'UPP (rencana)');
            }
        }
    }
    return $pdf->bytes();
}
