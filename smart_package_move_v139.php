<?php
// V139.3 LIVE - manual package move: planning constraints are advisory; history and physical integrity remain protected.
// V139.2 - warnings require explicit server-side confirmation.
// V139 - standalone helpers; called only by authenticated Manajemen Jadwal.
// No schema changes, no scoring writes. A preview is computed in memory.
function mk139q(PDO $pdo,string $sql,array $args=[]):array {
    $s=$pdo->prepare($sql); if(!$s||!$s->execute($args)) throw new RuntimeException('Pembacaan/penyimpanan database gagal.'); return $s->fetchAll(PDO::FETCH_ASSOC)?:[];
}
function mk139clock($v):int { $v=trim((string)$v); return preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D',$v)?((int)substr($v,0,2)*60+(int)substr($v,3,2)):-1; }
function mk139lane(array $r):string {return (int)$r['hari'].'|'.(int)$r['court'];}
function mk139pos(array $r):array {return [(int)$r['hari'],(int)$r['court'],(int)$r['urutan'],(string)($r['waktu_mulai_rencana']??''),(string)($r['waktu_selesai_rencana']??'')];}
function mk139pkg(array $r):string {
    $label=scheduleEmbuBlockLabel($r);
    if($label!==null)return (int)$r['master_kelas_id'].'|EMBU|'.strtoupper(trim($label));
    $p=trim((string)($r['package_key_v106']??''));
    return $p!==''?(int)$r['master_kelas_id'].'|STORED|'.$p:'';
}
function mk139protect(array $r,array $states):string {
    $list=$states[(int)$r['id']]??[];
    if(count($list)>1)return 'penugasan ganda';
    foreach($list as $s)if((int)$s['court_id']!==(int)$r['court']||strtolower(trim((string)$s['status']))!=='queued'||!empty($s['started_at'])||!empty($s['finished_at']))return 'status/riwayat penugasan sudah aktif atau tidak konsisten';
    if(!empty($r['operational_override']))return 'memiliki override operasional';
    return '';
}
function mk139plan(array $rows,array $states,array $cfg,int $published,array $req):array {
    $rid=(int)($req['source_rundown_id']??0);$tc=(int)($req['target_court']??0);$td=(int)($req['target_day']??0);$before=(int)($req['before_id']??0);
    if($tc<1||$tc>(int)($cfg['jumlah_court']??0)||$td<$published||$td>(int)($cfg['jumlah_hari']??0))throw new RuntimeException('Court/hari tujuan tidak valid atau hari sudah dikunci.');
    $old=[];$lanes=[];foreach($rows as $r){$id=(int)$r['id'];if($id<=0||isset($old[$id]))throw new RuntimeException('ID rundown tidak unik.');$old[$id]=$r;$lanes[mk139lane($r)][]=$id;}
    foreach($lanes as &$ids)usort($ids,fn($a,$b)=>((int)$old[$a]['urutan']<=>(int)$old[$b]['urutan'])?:($a<=>$b));unset($ids);
    $source=$old[$rid]??null;if(!$source||!scheduleIsEmbuRowV121($source)||scheduleEmbuBlockLabel($source)===null)throw new RuntimeException('Pilih blok Embu GAME/POOL/FINAL yang ditampilkan dengan gembok.');
    if((int)$source['hari']<$published)throw new RuntimeException('Hari sumber sudah dikunci.');
    $sk=mk139lane($source);$tk=$td.'|'.$tc;$key=mk139pkg($source);
    if($td!==(int)$source['hari']&&!array_filter($old,fn($r)=>(int)$r['hari']===$td))throw new RuntimeException('Hari tujuan belum memiliki jadwal resmi.');
    $members=[];foreach($old as $id=>$r){if(mk139pkg($r)!==$key)continue;if(mk139lane($r)!==$sk)throw new RuntimeException('Paket fisik sudah terpecah antar Court/hari. Perlu verifikasi manual.');$members[$id]=true;}
    $move=array_values(array_filter($lanes[$sk],fn($id)=>isset($members[$id])));
    if(count($move)<1||$move[0]!==$rid)throw new RuntimeException('Pilih awal paket, bukan partai di tengah.');
    $i=array_search($rid,$lanes[$sk],true);if(array_slice($lanes[$sk],$i,count($move))!==$move)throw new RuntimeException('Paket tidak berurutan dalam rundown.');
    $planWarnings=[];
    foreach($move as $id){$reason=mk139protect($old[$id],$states);if($reason!=='')throw new RuntimeException('Partai #'.$old[$id]['urutan'].' dilindungi: '.$reason.'.');if(!scheduleCourtAllowsRowV1366($cfg,$tc,$old[$id]))$planWarnings[]='Mode Court: Court '.$tc.' tidak disetel untuk jenis pertandingan paket ini. Pastikan kesiapan perangkat dan petugas sebelum memanggil partai.';}
    $newLanes=$lanes;$newLanes[$sk]=array_values(array_filter($lanes[$sk],fn($id)=>!isset($members[$id])));$dest=$newLanes[$tk]??[];
    if($before){$at=array_search($before,$dest,true);if($at===false)throw new RuntimeException('Posisi tujuan berubah atau menunjuk anggota paket sumber.');
        $pk=mk139pkg($old[$before]);if($at>0&&$pk!==''&&mk139pkg($old[$dest[$at-1]])===$pk)throw new RuntimeException('Tidak boleh menyisipkan paket di tengah paket lain.');
    }else $at=count($dest);
    array_splice($dest,$at,0,$move);$newLanes[$tk]=$dest;
    if(($newLanes[$sk]??[])===($lanes[$sk]??[])&&($newLanes[$tk]??[])===($lanes[$tk]??[]))throw new RuntimeException('Posisi paket tidak berubah.');
    $next=$old;foreach($move as $id){$next[$id]['court']=$tc;$next[$id]['hari']=$td;}
    $start=mk139clock($cfg['jam_mulai']??'');$end=mk139clock($cfg['jam_selesai']??'');if($start<0||$end<=$start)throw new RuntimeException('Jam operasional tidak valid.');
    // Reflow affected suffixes only, not historical or unaffected courts.
    foreach(array_unique([$sk,$tk]) as $lane){
        $blocks=scheduleTimeBlocks($cfg,(int)explode('|',$lane,2)[0]);
        $a=$lanes[$lane]??[];$b=$newLanes[$lane]??[];$j=0;while(isset($a[$j],$b[$j])&&$a[$j]===$b[$j])$j++;
        $cursor=$start;if($j>0){$cursor=mk139clock($old[$b[$j-1]]['waktu_selesai_rencana']??'');if($cursor<0)throw new RuntimeException('Jam rencana sebelum posisi tujuan tidak tersedia.');}
        if(isset($a[$j])){$t=mk139clock($old[$a[$j]]['waktu_mulai_rencana']??'');if($t<0)throw new RuntimeException('Jam rencana awal belum tersedia; paket tidak dapat dipindahkan dengan aman.');$cursor=max($cursor,$t);}
        for($n=$j;$n<count($b);$n++){
            $id=$b[$n];$r=$next[$id];if(!isset($members[$id])&&(mk139clock($old[$id]['waktu_mulai_rencana']??'')<0||mk139clock($old[$id]['waktu_selesai_rencana']??'')<0))throw new RuntimeException('Jadwal terdampak mempunyai jam kosong/override.');
            $dur=isExplicitByeMatch($r)?0:(int)($r['durasi_menit']??0);if($dur<0||($dur===0&&!isExplicitByeMatch($r)))throw new RuntimeException('Durasi tidak valid pada ID '.$id.'.');
            $s=scheduleAdjustForTimeBlocks($cursor,$dur,$blocks);$e=$s+$dur;if($e>=1440)throw new RuntimeException('Jadwal melewati tengah malam; pilih hari/posisi lain agar jam tidak berputar ke 00:00.');if($e>$end)$planWarnings[]='Court '.$r['court'].' Hari '.$r['hari'].' melewati jam selesai konfigurasi.';
            $next[$id]['waktu_mulai_rencana']=scheduleFmtClock($s);$next[$id]['waktu_selesai_rencana']=scheduleFmtClock($e);$cursor=$e;
        }
    }
    // Maintain global court numbering, preserving earlier days and every protected row.
    foreach(array_unique([(int)$source['court'],$tc]) as $c){
        $first=(int)$source['court']===$c?(int)$source['hari']:$td;if($tc===$c)$first=min($first,$td);
        $seq=0;foreach($old as $r)if((int)$r['court']===$c&&(int)$r['hari']<$first)$seq=max($seq,(int)$r['urutan']);
        for($d=$first;$d<=(int)$cfg['jumlah_hari'];$d++)foreach($newLanes[$d.'|'.$c]??[] as $id)$next[$id]['urutan']=++$seq;
    }
    $changed=[];foreach($next as $id=>$r){if(mk139pos($r)===mk139pos($old[$id]))continue;$reason=mk139protect($old[$id],$states);if($reason!=='')throw new RuntimeException('Perubahan akan menyentuh partai #'.$old[$id]['urutan'].' (ID '.$id.'): '.$reason.'. Pilih posisi setelah partai yang sudah berjalan.');$changed[$id]=$r;}
    if(!$changed)throw new RuntimeException('Tidak ada perubahan.');
    return ['old'=>$old,'next'=>$next,'changed'=>$changed,'move'=>$move,'source'=>$source,'label'=>scheduleEmbuBlockLabel($source),'target_court'=>$tc,'target_day'=>$td,'plan_warnings'=>array_values(array_unique($planWarnings))];
}
function mk139time(array $r,bool $end=false):int { $t=mk139clock($r[$end?'waktu_selesai_rencana':'waktu_mulai_rencana']??'');return $t<0?-1:((int)$r['hari']*1440+$t); }
// Only the exact Randori separator message from the existing audit is advisory.
// Unknown messages, physical package splits and continuity issues remain hard errors.
function mk1392AuditSplit(array $issues):array {
    $warnings=[];$hard=[];
    foreach($issues as $issue){
        $issue=(string)$issue;
        if(preg_match('/^.+ berpindah RANDORI_[A-Z0-9_]+ → RANDORI_[A-Z0-9_]+ tanpa 1 package\/pool Embu yang selesai UTUH sebagai separator\.$/uD',$issue))$warnings[]='Separator Randori: '.$issue;
        else $hard[]=$issue;
    }
    return ['warnings'=>$warnings,'hard'=>$hard];
}
function mk1392RequireWarningAck(array $v,array $req):void {
    if(!empty($v['warnings'])&&($req['confirm_warnings']??'')!=='yes')throw new RuntimeException('Peringatan jadwal wajib dibaca dan dikonfirmasi. Klik Pratinjau kembali.');
}
function mk139validate(array $p,array $cfg):array {
    $old=$p['old'];$next=$p['next'];$changed=$p['changed'];$new=array_values($next);$orig=array_values($old);
    // Use existing separator and continuity validator. Do not claim to repair baseline issues.
    $base=scheduleValidatePackageInterleaveRows($orig);$issues=array_values(array_diff(scheduleValidatePackageInterleaveRows($new),$base));
    $audit=mk1392AuditSplit($issues);
    if($audit['hard'])throw new RuntimeException('Audit paket: '.implode(' | ',array_slice($audit['hard'],0,4)));
    $warn=array_merge($audit['warnings'],$p['plan_warnings']??[]);
    $ids=[];$names=[];$potential=[];$stages=[];$games=[];
    foreach($next as $id=>$r){
        if(isExplicitByeMatch($r)||rollingIsConditionalResetFinalRow($r))continue;
        $s=mk139time($r);$e=mk139time($r,true);$kid=(int)$r['master_kelas_id'];
        $known=scheduleUniqueIds(array_merge(scheduleDecodeIds($r['athlete_ids_merah']??''),scheduleDecodeIds($r['athlete_ids_putih']??'')));
        $ids[$id]=$known;$potential[$id]=scheduleUniqueIds(array_merge($known,scheduleDecodeIds($r['potential_athlete_ids']??'')));
        $names[$id]=array_keys(scheduleHumanIdentityMapsForRow($r,[])['known']);
        $g=rollingGameNumber($r);if($g>0&&scheduleIsRandoriRowV121($r))$games[$kid][$g][]=$id;
        $label=scheduleEmbuBlockLabel($r);if($label!==null)$stages[$kid][strtoupper($label)][]=$id;
        if(isset($changed[$id])&&($s<0||$e<$s))throw new RuntimeException('Waktu partai terdampak tidak valid.');
    }
    $seen=[];
    foreach($changed as $id=>$r){
        if(!isset($ids[$id]))continue;$s=mk139time($r);$e=mk139time($r,true);
        foreach($next as $oid=>$o){if($id===$oid||!isset($ids[$oid])||(int)$r['hari']!==(int)$o['hari'])continue;
            $pair=min($id,$oid).'|'.max($id,$oid);if(isset($seen[$pair]))continue;$seen[$pair]=true;
            $os=mk139time($o);$oe=mk139time($o,true);
            $sameCourt=(int)$r['court']===(int)$o['court'];$known=array_intersect($ids[$id],$ids[$oid])||array_intersect($names[$id],$names[$oid]);$pot=array_intersect($potential[$id],$potential[$oid]);
            if($os<0||$oe<$os){if($sameCourt)throw new RuntimeException('Waktu partai terkait pada Court sama ID '.$oid.' kosong; konflik tidak dapat diperiksa.');if($known||$pot)$warn[]='Waktu partai terkait ID '.$oid.' kosong; konflik atlet tidak dapat diperiksa.';continue;}
            if($s<$oe&&$os<$e){if($sameCourt)throw new RuntimeException('Bentrok waktu partai ID '.$id.' dengan '.$oid.' (Court sama).');if($known)$warn[]='Bentrok waktu atlet ID partai '.$id.' dan '.$oid.'; koordinasikan urutan panggilan antar Court.';elseif($pot)$warn[]='Potensi bentrok atlet ID partai '.$id.' dan '.$oid.'; koordinasikan urutan panggilan antar Court.';}
        }
    }
    // EMBU: Game 1 must finish before Game 2; all pools before the final.
    foreach($stages as $kid=>$by){foreach($by as $a=>$aa)foreach($by as $b=>$bb){
        if(!(($a==='GAME 1'&&$b==='GAME 2')||(strpos($a,'POOL ')===0&&$b==='FINAL')))continue;
        foreach($aa as $x)foreach($bb as $y){if(!isset($changed[$x])&&!isset($changed[$y]))continue;$xe=mk139time($next[$x],true);$ys=mk139time($next[$y]);if($xe<0||$ys<0||$xe>$ys)$warn[]='Urutan babak Embu '.$a.' → '.$b.' tidak terpenuhi (kelas '.$kid.'). Jangan panggil babak lanjutan sebelum prasyarat selesai.';}
    }}
    foreach($next as $id=>$r){if(!scheduleIsRandoriRowV121($r)||isExplicitByeMatch($r)||rollingIsConditionalResetFinalRow($r))continue;$kid=(int)$r['master_kelas_id'];foreach(scheduleDependencyGames($r) as $g){$src=$games[$kid][$g]??[];if(count($src)!==1){if(isset($changed[$id]))$warn[]='Dependency G-'.$g.' tidak dapat diverifikasi untuk ID '.$id.'.';continue;}$x=$src[0];if(!isset($changed[$id])&&!isset($changed[$x]))continue;$xe=mk139time($next[$x],true);$ys=mk139time($r);if($xe<0||$ys<0||$xe>$ys)$warn[]='Dependency Randori G-'.$g.' belum selesai menurut jam rencana sebelum ID '.$id.'. Jangan panggil partai lanjutan sebelum hasil prasyarat sah.';}}
    // Additional check when resolved athlete names hide former bracket references:
    // preserve order of previously non-overlapping distinct Randori stages of the same class.
    $sm=scheduleAuditStoredStageMapV105($new);$om=scheduleAuditStoredStageMapV105($orig);$groups=[];
    foreach($new as $i=>$r){if(!scheduleIsRandoriRowV121($r)||isExplicitByeMatch($r)||rollingIsConditionalResetFinalRow($r))continue;$id=(int)$r['id'];$stage=$sm[$i]??'';if($stage==='')continue;$groups[(int)$r['master_kelas_id']][$stage][]=$id;}
    foreach($groups as $by)foreach($by as $a=>$aa)foreach($by as $b=>$bb){if($a===$b)continue;foreach($aa as $x)foreach($bb as $y){if(!isset($changed[$x])&&!isset($changed[$y]))continue;$oe=mk139time($old[$x],true);$os=mk139time($old[$y]);if($oe>=0&&$os>=0&&$oe<=$os){$ne=mk139time($next[$x],true);$ns=mk139time($next[$y]);if($ne<0||$ns<0||$ne>$ns)$warn[]='Urutan babak Randori '.$a.' → '.$b.' terganggu. Koordinasikan pelaksanaan aktual.';}}}
    // V139.3 LIVE: report inversions even when names are resolved; scheduling only.
    // No changes to calling, official result, scoring or drawing guards.
    foreach($groups as $kid=>$by){
        foreach($by as $stage=>$earlier){
            if(!preg_match('/^RANDORI_(?:(?:WINNER_|LB_)?ROUND_[0-9]+|QF|SF|POOL_FINAL|WINNER_FINAL|LOSER_FINAL)$/D',$stage))continue;
            foreach($earlier as $x)foreach($by['RANDORI_FINAL']??[] as $y){
                if(!isset($changed[$x])&&!isset($changed[$y]))continue;
                $oe=mk139time($old[$x],true);$os=mk139time($old[$y]);$ne=mk139time($next[$x],true);$ns=mk139time($next[$y]);
                if(min($oe,$os,$ne,$ns)<0||($ne>$ns&&($oe<=$os||$ne-$ns>$oe-$os)))$warn[]='Urutan babak Randori '.$stage.' → RANDORI_FINAL tidak terpenuhi (kelas '.$kid.'). Jangan panggil Final sebelum hasil prasyarat sah.';
            }
        }
    }
    // Existing recovery proof: no new hard recovery issues beyond baseline. Generator V136.8 uses zero recovery;
    // do not silently change its policy, but flag configured recovery findings to the operator.
    $from=min((int)$p['source']['hari'],(int)$p['target_day']);
    $proof=scheduleRecoveryProof($cfg,$new,$from);$baseProof=scheduleRecoveryProof($cfg,$orig,$from);
    foreach(array_diff($proof['issues']??[],$baseProof['issues']??[]) as $v)$warn[]='Recovery: '.$v;
    return ['warnings'=>array_values(array_unique($warn)),'baseline_issues'=>count($base)];
}
function mk139schema(PDO $pdo):array {
    $out=[];foreach(mk139q($pdo,'SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()') as $r)$out[$r['TABLE_NAME']]=strtoupper((string)$r['ENGINE']);return $out;
}
function mk139evidence(PDO $pdo,array $p,array $schema,bool $lock):void {
    $ids=array_map('intval',array_keys($p['changed']));$ph=implode(',',array_fill(0,count($ids),'?'));$suffix=$lock?' FOR UPDATE':'';
    $required=['session_matras','penilaian_sementara','penilaian_embu_disahkan','hasil_embu','pengesahan_pertandingan','log_skor_bagan'];
    foreach($required as $t)if(!isset($schema[$t]))throw new RuntimeException('Tabel bukti '.$t.' tidak tersedia.');
    foreach(['session_matras','penilaian_sementara','penilaian_embu_disahkan','hasil_embu','pengesahan_pertandingan','embu_denda_state','audit_juri_snapshot','tv_presensi_state','var_recordings','randori_warning_log','tv_embu_ranking_publish'] as $t){
        if(!isset($schema[$t]))continue;
        if($lock&&$schema[$t]!=='INNODB')throw new RuntimeException('Tabel bukti '.$t.' bukan InnoDB.');
        // Fail closed on incompatible schema instead of swallowing SQL errors.
        if(mk139q($pdo,"SELECT peserta_id FROM `$t` WHERE peserta_id IN ($ph) LIMIT 1".$suffix,$ids))throw new RuntimeException('Partai terdampak memiliki riwayat pada '.$t.'. Tidak ada perubahan yang disimpan.');
    }
    foreach($p['changed'] as $id=>$r)if(scheduleIsRandoriRowV121($r)){$g=rollingGameNumber($r);if($g>0){$sc=mk139q($pdo,'SELECT skor_merah,skor_putih FROM log_skor_bagan WHERE kelas_id=? AND match_id=?'.$suffix,[(int)$r['master_kelas_id'],'G-'.$g]);foreach($sc as $v)if((float)$v['skor_merah']!=0.0||(float)$v['skor_putih']!=0.0)throw new RuntimeException('Partai Randori terdampak sudah memiliki skor resmi.');}if(rollingHasOfficialMatchEvidence($pdo,$p['old'][$id]))throw new RuntimeException('Partai Randori terdampak memiliki bukti hasil.');}
}
function mk139fingerprint(array $p,array $states,array $cfg,int $published):string {
    return hash('sha256',serialize([$p['old'],$states,$cfg,$published,$p['move'],$p['target_court'],$p['target_day'],array_map('mk139pos',$p['next'])]));
}
function mk139endpoint(PDO $pdo,array $req):void {
    header('Content-Type: application/json; charset=UTF-8');header('Cache-Control: no-store');$held=false;$apply=($req['action']??'')==='package_move_commit_v139';
    try{
        if(empty($_SESSION['admin_logged_in'])||!is_string($req['csrf_token']??null)||!hash_equals((string)($_SESSION['csrf_token']??''),$req['csrf_token'])||empty($_SESSION['csrf_token']))throw new RuntimeException('Sesi Admin atau CSRF tidak valid.');
        if($apply&&(($req['confirm']??'')!=='yes'||!is_string($req['fingerprint']??null)))throw new RuntimeException('Konfirmasi dan pratinjau wajib.');
        $pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);$schema=mk139schema($pdo);
        foreach(['rundown_detail','panitera_assignment_state','jadwal_court_transfer_log'] as $t){if(($schema[$t]??'')!=='INNODB')throw new RuntimeException('Tabel '.$t.' wajib InnoDB.');if(mk139q($pdo,'SELECT TRIGGER_NAME FROM information_schema.TRIGGERS WHERE EVENT_OBJECT_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE=?',[$t]))throw new RuntimeException('Trigger pada '.$t.' perlu ditelaah sebelum menggunakan patch.');}
        if($apply){$lock=mk139q($pdo,"SELECT GET_LOCK(CONCAT('mk139:',SHA1(DATABASE())),5) AS ok");if((int)($lock[0]['ok']??0)!==1)throw new RuntimeException('Sistem sedang memproses pemanggilan/penilaian. Coba lagi setelah Court siap.');$held=true;$pdo->beginTransaction();}
        $suffix=$apply?' FOR UPDATE':'';
        $cfg=mk139q($pdo,'SELECT * FROM config_jadwal WHERE id=1'.$suffix)[0]??[];$cfg=scheduleApplyCourtModesV1366($pdo,$cfg);
        $published=scheduleOfficialGeneratedDay($pdo);$rows=mk139q($pdo,'SELECT * FROM rundown_detail ORDER BY id'.$suffix);
        $states=[];foreach(mk139q($pdo,'SELECT rundown_id,court_id,status,started_at,finished_at FROM panitera_assignment_state ORDER BY rundown_id,court_id,id'.$suffix) as $r)$states[(int)$r['rundown_id']][]=$r;
        $p=mk139plan($rows,$states,$cfg,$published,$req);$v=mk139validate($p,$cfg);mk139evidence($pdo,$p,$schema,$apply);$fp=hash('sha256',serialize(['v1393_live',mk139fingerprint($p,$states,$cfg,$published),$v['warnings']]));
        $detail=[];foreach($p['move'] as $id){$a=$p['old'][$id];$b=$p['next'][$id];$detail[]=['id'=>$id,'nama'=>(string)$a['atlet_merah'],'before'=>mk139pos($a),'after'=>mk139pos($b)];}
        if($apply){
            if(!hash_equals($fp,$req['fingerprint']))throw new RuntimeException('Jadwal/status/peringatan berubah setelah pratinjau. Buka pratinjau ulang.');
            mk1392RequireWarningAck($v,$req);
            $up=$pdo->prepare('UPDATE rundown_detail SET court=?,hari=?,urutan=?,waktu_mulai_rencana=?,waktu_selesai_rencana=? WHERE id=?');
            // Temporary unique positions avoid clashes if the installation has unique court/sequence indexes.
            $max=0;foreach($p['old'] as $r)$max=max($max,(int)$r['urutan']);if($max+count($p['changed'])+100>=2147483647)throw new RuntimeException('Batas nomor urut terlampaui.');
            $tmp=$pdo->prepare('UPDATE rundown_detail SET urutan=? WHERE id=?');$i=$max+100;foreach($p['changed'] as $id=>$r)$tmp->execute([++$i,$id]);
            foreach($p['changed'] as $id=>$r)$up->execute([(int)$r['court'],(int)$r['hari'],(int)$r['urutan'],$r['waktu_mulai_rencana'],$r['waktu_selesai_rencana'],$id]);
            foreach($p['move'] as $id){$a=$p['old'][$id];$b=$p['next'][$id];if((int)$a['court']!==(int)$b['court']){
                if(isset($states[$id])&&$states[$id]){$u=$pdo->prepare("UPDATE panitera_assignment_state SET court_id=? WHERE rundown_id=? AND court_id=? AND status='queued' AND started_at IS NULL AND finished_at IS NULL");$u->execute([(int)$b['court'],$id,(int)$a['court']]);if($u->rowCount()!==1)throw new RuntimeException('Sinkron penugasan gagal ID '.$id.'.');}
                else{$u=$pdo->prepare("INSERT INTO panitera_assignment_state (court_id,rundown_id,status) VALUES (?,?,'queued')");$u->execute([(int)$b['court'],$id]);}
                $chk=mk139q($pdo,'SELECT court_id,status,started_at,finished_at FROM panitera_assignment_state WHERE rundown_id=?',[$id]);if(count($chk)!==1||(int)$chk[0]['court_id']!==(int)$b['court']||$chk[0]['status']!=='queued'||!empty($chk[0]['started_at'])||!empty($chk[0]['finished_at']))throw new RuntimeException('Verifikasi Court penugasan gagal.');
            }}
            $audit=$pdo->prepare('INSERT INTO jadwal_court_transfer_log (rundown_id,master_kelas_id,nama_kategori,keterangan_partai,source_court,target_court,source_hari,target_hari,move_mode,move_source,approved_by,planned_start_before,planned_end_before,planned_start_after,planned_end_after,minimum_recovery,overrun_minutes) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
            foreach($p['move'] as $id){$a=$p['old'][$id];$b=$p['next'][$id];$audit->execute([$id,(int)$a['master_kelas_id'],$a['nama_kategori'],$a['keterangan_partai'],(int)$a['court'],(int)$b['court'],(int)$a['hari'],(int)$b['hari'],'package',($v['warnings']?'smart_v1393_ack':'smart_v1393'),substr((string)($_SESSION['admin_username']??$_SESSION['username']??'Admin'),0,100),$a['waktu_mulai_rencana'],$a['waktu_selesai_rencana'],$b['waktu_mulai_rencana'],$b['waktu_selesai_rencana'],null,0]);}
            $actual=mk139q($pdo,'SELECT * FROM rundown_detail ORDER BY id');if(count($actual)!==count($p['next']))throw new RuntimeException('Jumlah rundown berubah.');
            foreach($actual as $r){$id=(int)$r['id'];if(!isset($p['next'][$id])||mk139pos($r)!==mk139pos($p['next'][$id]))throw new RuntimeException('Verifikasi jadwal gagal ID '.$id.'.');foreach($p['old'][$id] as $k=>$val)if(!in_array($k,['court','hari','urutan','waktu_mulai_rencana','waktu_selesai_rencana'],true)&&$r[$k]!==$val)throw new RuntimeException('Kolom lain ikut berubah: '.$k);}
            $pdo->commit();
        }
        echo json_encode(['status'=>'success','committed'=>$apply,'fingerprint'=>$fp,'count'=>count($p['move']),'affected'=>count($p['changed']),'label'=>$p['source']['nama_kategori'].' · '.$p['label'],'rows'=>$detail,'affected_rows'=>array_map(function($r)use($p){$id=(int)$r['id'];return ['id'=>$id,'nama'=>(string)$r['nama_kategori'],'before'=>mk139pos($p['old'][$id]),'after'=>mk139pos($r)];},array_values($p['changed'])),'warnings'=>$v['warnings'],'baseline_issues'=>$v['baseline_issues']],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();echo json_encode(['status'=>'error','message'=>$e->getMessage()],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);}
    finally{if($held)try{$pdo->query("SELECT RELEASE_LOCK(CONCAT('mk139:',SHA1(DATABASE())))");}catch(Throwable $ignored){}}
}
