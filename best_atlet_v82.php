<?php
// Best Atlet V82.2. Category view only; V82 medal aggregation and original rules unchanged.
if (!defined('MK_BEST_ATLET_V82') || MK_BEST_ATLET_V82 !== true) { http_response_code(403); exit('Akses melalui Catatan Pertandingan.'); }
function ba82norm($v): string {
    $s=html_entity_decode(trim((string)$v),ENT_QUOTES|ENT_HTML5,'UTF-8');
    $s=preg_replace('/[\s\x{00a0}]+/u',' ',$s)??$s;
    return function_exists('mb_strtolower')?mb_strtolower($s,'UTF-8'):strtolower($s);
}
function ba82h($v): string {return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function ba82blank($v): bool {return in_array(ba82norm($v),['','-','—','–'],true);}
function ba82rows(PDO $pdo,string $sql): array {
    if(!preg_match('/^\s*SELECT\b/i',$sql))throw new RuntimeException('Best Atlet hanya mengizinkan SELECT.');
    $q=$pdo->query($sql);if(!$q)throw new RuntimeException('Sumber data tidak terbaca.');return $q->fetchAll(PDO::FETCH_ASSOC);
}
function ba82type(array $c): string {
    if(ba82norm($c['jenis_lomba']??'')==='randori')return 'Randori';
    $s=ba82norm($c['nama_kategori']??'');
    if(preg_match('/\b(?:beregu|team|group)\b/u',$s))return 'Beregu';
    if(preg_match('/\b(?:berpasangan|pair)\b/u',$s))return 'Berpasangan';
    if(preg_match('/\b(?:tandoku|solo|perorangan)\b/u',$s))return 'Tandoku';
    return '';
}
function ba82registered(array $all,array $c): array {
    $id=(int)$c['id'];$name=ba82norm($c['nama_kategori']);$out=[];
    foreach($all as $r){
        $kid=(int)($r['kelas_id']??0);$aid=(int)($r['atlet_id']??0);
        // Exact class id or exact legacy category only, never match another class by fuzzy name.
        if($aid>0 && ($kid===$id || ($kid===0 && ba82norm($r['kategori']??'')===$name)))$out[$aid]=true;
    }
    return $out;
}
function ba82resolve(array $p,string $type,array $members,array $master,array $teams): array {
    $n=trim((string)($p['nama']??''));$t=trim((string)($p['kontingen']??''));
    if(preg_match('/^(.*?)\s*\(([^()]+)\)\s*$/u',$n,$m)){
        if(isset($teams[ba82norm($m[2])])){
            if(!ba82blank($t)&&ba82norm($t)!==ba82norm($m[2]))throw new RuntimeException('Kontingen pada nama berbeda dari podium.');
            $t=$m[2];$n=trim($m[1]);
        }
    }
    if(ba82blank($n)||ba82blank($t)||preg_match('/^(?:BYE|FINALIS|MENUNGGU|PEMENANG|KALAH|WINNER|LOSER|(?:ATLET|PESERTA|PASANGAN|REGU|TEAM)\s*#)\b/i',$n))throw new RuntimeException('Identitas podium belum lengkap.');
    $cids=$teams[ba82norm($t)]??[];
    if(count($cids)!==1)throw new RuntimeException('Kontingen tidak ditemukan atau tidak unik.');
    $cid=(int)reset($cids);$roster=[];$index=[];
    foreach($members as $aid=>$_){$a=$master[$aid]??null;if(!$a||(int)$a['kontingen_id']!==$cid||ba82blank($a['nama_lengkap']))continue;$roster[$aid]=$a;$index[ba82norm($a['nama_lengkap'])][]=$aid;}
    if(!$roster)throw new RuntimeException('Pendaftaran atlet pada kelas dan kontingen ini belum terverifikasi.');
    if($type==='Beregu' && ba82norm($n)===ba82norm($t)){
        if(count($roster)<2)throw new RuntimeException('Daftar anggota regu belum lengkap.');
        foreach($index as $ids)if(count($ids)!==1)throw new RuntimeException('Nama anggota regu ambigu.');
        return ['ids'=>array_keys($roster),'basis'=>'Anggota regu terdaftar (perlu konfirmasi roster aktual)'];
    }
    $parts=$type==='Berpasangan'?preg_split('/\s*(?:&|\bdan\b)\s*/iu',$n,-1,PREG_SPLIT_NO_EMPTY):($type==='Beregu'?preg_split('/\s*(?:,|;|&|\bdan\b)\s*/iu',$n,-1,PREG_SPLIT_NO_EMPTY):[$n]);
    if(($type==='Berpasangan'&&count($parts)!==2)||($type==='Beregu'&&count($parts)<2))throw new RuntimeException('Nama pasangan/regu belum lengkap.');
    $ids=[];foreach($parts as $part){$match=$index[ba82norm($part)]??[];if(count($match)!==1)throw new RuntimeException('Nama tidak cocok atau ambigu dalam pendaftaran: '.$part);$id=(int)$match[0];if(isset($ids[$id]))throw new RuntimeException('Atlet duplikat pada satu podium.');$ids[$id]=true;}
    if($type==='Beregu'&&array_diff_key($roster,$ids))throw new RuntimeException('Daftar nama podium berbeda dari anggota regu terdaftar.');
    return ['ids'=>array_keys($ids),'basis'=>$type==='Beregu'?'Nama regu pada podium + pendaftaran':'Nama podium + pendaftaran kelas'];
}
function ba82aggregate(array $active,array $podiums,array $masterRows,array $registration,array $mapping): array {
    $master=[];$teams=[];$athletes=[];$issues=[];$pending=[];$done=0;$eligible=0;$excluded=0;$medalRows=0;$teamRosterNotes=0;
    foreach($masterRows as $a){$id=(int)$a['atlet_id'];$cid=(int)$a['kontingen_id'];if($id<1||$cid<1)continue;$master[$id]=$a;$teams[ba82norm($a['nama_kontingen'])][$cid]=$cid;}
    foreach($active as $c){$kid=(int)$c['id'];if(($c['status']??'')!=='PRESTASI'||empty($c['hitung_juara_umum'])){$excluded++;continue;}$eligible++;
        $label=(string)$c['nama_kategori'];$p=$podiums[$kid]??[];
        if(($p['sumber']??'')!=='bagan_resmi'||empty($p['lengkap'])||empty($p['pemenang'])){$pending[]=['kelas'=>$label,'reason'=>(string)($p['catatan']??'Podium belum lengkap.')];continue;}
        $type=ba82type($c);$members=ba82registered($registration,$c);$source='pendaftaran_atlet';
        if(!$members){$members=ba82registered($mapping,$c);$source='pemetaan_by_name';}
        $entries=[];$seen=[];$classNotes=0;
        try{
            if($type==='')throw new RuntimeException('Jenis kelas belum didukung.');
            $counts=['Emas'=>0,'Perak'=>0,'Perunggu'=>0];
            foreach($p['pemenang'] as $r){$med=(string)($r['medali']??'');if(!isset($counts[$med]))throw new RuntimeException('Jenis medali tidak valid.');$counts[$med]++;
                $resolved=ba82resolve($r,$type,$members,$master,$teams);
                foreach($resolved['ids'] as $id){if(isset($seen[$id]))throw new RuntimeException('Atlet muncul pada dua posisi podium kelas yang sama: '.$master[$id]['nama_lengkap']);$seen[$id]=true;
                    $entries[]=[$id,['kelas'=>$label,'kelas_id'=>$kid,'jenis'=>$type,'medali'=>$med,'podium'=>(string)$r['nama'],'basis'=>$resolved['basis'].' · '.$source]];}
                if($type==='Beregu'&&str_contains($resolved['basis'],'perlu konfirmasi'))$classNotes++;
            }
            if($counts['Emas']!==1||$counts['Perak']>1||$counts['Perunggu']>2)throw new RuntimeException('Jumlah posisi podium tidak valid.');
        }catch(Throwable $e){$issues[]=['kelas'=>$label,'reason'=>$e->getMessage()];continue;}
        // Commit to in-memory totals only when the entire class has resolved without ambiguity.
        $done++;$medalRows+=count($p['pemenang']);$teamRosterNotes+=$classNotes;
        foreach($entries as [$id,$e]){
            if(!isset($athletes[$id]))$athletes[$id]=['id'=>$id,'nama'=>$master[$id]['nama_lengkap'],'kontingen'=>$master[$id]['nama_kontingen'],'Emas'=>0,'Perak'=>0,'Perunggu'=>0,'total'=>0,'detail'=>[]];
            $athletes[$id][$e['medali']]++;$athletes[$id]['total']++;$athletes[$id]['detail'][]=$e;
        }
    }
    $rows=array_values($athletes);usort($rows,static function($a,$b){foreach(['Emas','Perak','Perunggu'] as $k){$x=$b[$k]<=>$a[$k];if($x)return $x;}return strcasecmp($a['nama'],$b['nama'])?:strcasecmp($a['kontingen'],$b['kontingen'])?:($a['id']<=>$b['id']);});
    $prev=null;$rank=0;$total=0;foreach($rows as $i=>&$a){$key=[$a['Emas'],$a['Perak'],$a['Perunggu']];if($key!==$prev)$rank=$i+1;$a['rank']=$rank;$prev=$key;$total+=$a['total'];}unset($a);
    return compact('rows','issues','pending','done','eligible','excluded','medalRows','total','teamRosterNotes');
}
// V82.2: filters operate on a copy; no changes to official medals or stored results.
function ba822mode($value): string {
    return is_string($value)&&in_array($value,['semua','randori','embu','keduanya'],true)?$value:'semua';
}
function ba822classes(array $active,string $mode): array {
    if(!in_array($mode,['randori','embu'],true))return $active;
    return array_values(array_filter($active,static fn($c)=>ba82norm($c['jenis_lomba']??'')===$mode));
}
function ba822view(array $result,string $mode): array {
    if($mode!=='keduanya')return $result;
    $result['rows']=array_values(array_filter($result['rows'],static function($a){
        $randori=false;$embu=false;
        foreach($a['detail'] as $d){
            if($d['jenis']==='Randori')$randori=true;
            elseif(in_array($d['jenis'],['Tandoku','Berpasangan','Beregu'],true))$embu=true;
        }
        return $randori&&$embu;
    }));
    // Existing order is already Emas/Perak/Perunggu. Re-rank only the displayed candidates.
    $prev=null;$rank=0;$total=0;
    foreach($result['rows'] as $i=>&$a){$key=[$a['Emas'],$a['Perak'],$a['Perunggu']];if($key!==$prev)$rank=$i+1;$a['rank']=$rank;$prev=$key;$total+=$a['total'];}unset($a);
    $result['total']=$total;
    return $result;
}
function ba82page(PDO $pdo,array $active,array $podiums): void {
    $mode=ba822mode($_GET['kategori']??'semua');
    $modes=['semua'=>'SEMUA KELAS','randori'=>'RANDORI SAJA','embu'=>'EMBU SAJA','keduanya'=>'RANDORI + EMBU'];
    $explanations=['semua'=>'Seluruh medali Randori dan Embu.','randori'=>'Hanya medali dari kelas Randori; medali Embu tidak dihitung.','embu'=>'Hanya medali dari kelas Embu; medali Randori tidak dihitung.','keduanya'=>'Hanya atlet yang sudah meraih minimal satu medali Randori dan satu medali Embu. Seluruh medali dari kedua jenis dihitung.'];

    $warnings=[];$result=null;
    try{
        if(!$active)throw new RuntimeException('Daftar kelas aktif belum terbaca.');
        $active=ba822classes($active,$mode);
        foreach($active as &$c){$c=array_merge($c,catatanClassPolicy($pdo,(int)$c['id']));}unset($c);
        $master=ba82rows($pdo,'SELECT a.id AS atlet_id,a.nama_lengkap,a.kontingen_id,k.nama_kontingen FROM atlet a JOIN kontingen k ON k.id=a.kontingen_id');
        if(!$master)throw new RuntimeException('Master atlet/kontingen kosong.');
        $reg=[];$map=[];
        try{$reg=ba82rows($pdo,'SELECT atlet_id,COALESCE(kelas_id,0) AS kelas_id,nama_kategori AS kategori FROM pendaftaran_atlet WHERE atlet_id>0');}catch(Throwable $e){$warnings[]='Pendaftaran utama tidak terbaca; sumber kompatibilitas akan digunakan bila tersedia.';}
        try{$map=ba82rows($pdo,'SELECT atlet_id,COALESCE(kelas_id,0) AS kelas_id,kategori_tanding AS kategori FROM pemetaan_by_name WHERE atlet_id>0');}catch(Throwable $e){try{$map=ba82rows($pdo,'SELECT atlet_id,0 AS kelas_id,kategori_tanding AS kategori FROM pemetaan_by_name WHERE atlet_id>0');}catch(Throwable $e2){$warnings[]='Sumber pemetaan_by_name tidak terbaca.';}}
        $result=ba822view(ba82aggregate($active,$podiums,$master,$reg,$map),$mode);
    }catch(Throwable $e){error_log('[Best Atlet V82] '.$e->getMessage());$warnings[]='Best Atlet belum dapat dihitung. Periksa sumber data dan error log server.';}
    $h='ba82h';$rows=$result['rows']??[];$leaders=array_values(array_filter($rows,static fn($r)=>$r['rank']===1));
    $provisional=!$result||!empty($result['pending'])||!empty($result['issues'])||!empty($result['teamRosterNotes'])||!empty($warnings);
    header('Content-Type: text/html; charset=UTF-8');header('Cache-Control: no-store');
    ?>
<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Best Atlet · MassKenshi</title><style>
:root{color-scheme:dark;--bg:#0b1220;--panel:#152133;--line:#2c3e53;--muted:#9caec4;--gold:#f9cb64}*{box-sizing:border-box}body{margin:0;background:var(--bg);color:#eef4ff;font:15px system-ui,Arial}main{max-width:1440px;margin:auto;padding:24px}header{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px}h1{font-size:32px;margin:4px 0}h2{font-size:19px;margin:0 0 12px}.muted,small{color:var(--muted)}.eyebrow{letter-spacing:3px;font-size:11px;color:#5eead4;font-weight:800}a,button{display:inline-block;background:#253950;color:#f1f5f9;border:1px solid var(--line);border-radius:9px;padding:10px 15px;text-decoration:none;font:600 13px system-ui;cursor:pointer}section{margin:18px 0;padding:18px;background:var(--panel);border:1px solid var(--line);border-radius:14px}.stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(155px,1fr));gap:12px}.stat{padding:14px;border:1px solid var(--line);border-radius:10px}.stat b{display:block;font-size:27px}.gold{color:var(--gold)}.silver{color:#d3e1f1}.bronze{color:#e9a476}.warn{color:#fcd34d}.leader{border-left:4px solid var(--gold);padding:12px 16px;margin:8px 0;background:#202b3b;border-radius:8px}.leader b{font-size:22px}table{width:100%;border-collapse:collapse}th,td{text-align:left;padding:12px;border-bottom:1px solid var(--line);vertical-align:top}th{font-size:12px;color:#a7bbd2;white-space:nowrap}.num{text-align:center;font-variant-numeric:tabular-nums;font-weight:800}.scroll{overflow:auto}.name{font-weight:750;font-size:16px}summary{cursor:pointer;color:#7dd3fc;margin:6px 0}input,select{padding:10px;background:#0b1220;border:1px solid var(--line);color:#fff;border-radius:8px;font:inherit}input{width:min(100%,400px)}.controls{display:flex;gap:10px;flex-wrap:wrap;margin-bottom:14px}ul{padding-left:21px}li{margin:5px 0}p{line-height:1.5} @media(max-width:650px){main{padding:12px}h1{font-size:26px}th,td{padding:8px}}@media print{body,section,.leader{background:white;color:black}.muted,small,.gold,.silver,.bronze,.warn,summary,th{color:black}.no-print{display:none}main{max-width:none;padding:0}section{border:1px solid #bbb;break-inside:auto}tr{break-inside:avoid}details>*{display:block}th,td{border-color:#ccc}}

.ba-notes{min-width:280px;width:42%}.ba-medal-line{display:grid;grid-template-columns:74px minmax(0,1fr);gap:10px;align-items:start;padding:4px 0;line-height:1.4}.ba-medal-label{font-weight:800;font-size:12px}.ba-roster-note{display:block;font-size:11px}.ba-medals{display:block}#ba-body tr:nth-child(even){background:rgba(255,255,255,.025)}@media print{.ba-notes{min-width:0}.ba-medal-line{grid-template-columns:62px minmax(0,1fr);gap:5px}table{font-size:10px}td,th{padding:5px}.name{font-size:11px}thead{display:table-header-group}.scroll{overflow:visible}tr[hidden]{display:none!important}@page{size:landscape;margin:10mm}}
</style></head><body><main><header><div><div class="eyebrow">MASSKENSHI · CATATAN PERTANDINGAN</div><h1>Best Atlet</h1><div class="muted">Rekap perolehan medali individu · Read only</div></div><div class="no-print"><a href="catatan_pertandingan.php">← Catatan Pertandingan</a> <a href="catatan_pertandingan.php?best_atlet=1&amp;kategori=<?= $h($mode) ?>">Muat ulang</a> <button type="button" onclick="window.print()">Cetak</button></div></header>
<section><h2>Pilihan kategori pertandingan</h2><form method="get" action="catatan_pertandingan.php" class="controls no-print"><input type="hidden" name="best_atlet" value="1"><label for="ba-category">Kategori kelas</label><select id="ba-category" name="kategori" aria-label="Kategori kelas pertandingan" onchange="this.form.submit()"> <?php foreach($modes as $key=>$label):?><option value="<?= $h($key) ?>" <?= $key===$mode?'selected':'' ?>><?= $h($label) ?></option><?php endforeach;?></select><button type="submit">Tampilkan</button></form><p><b><?= $h($modes[$mode]) ?></b> — <?= $h($explanations[$mode]) ?></p></section>
<section><h2 class="<?= $provisional?'warn':'gold' ?>"><?= $provisional?'REKAP SEMENTARA':'REKAP MEDALI INDIVIDU' ?></h2><p>Urutan: Emas → Perak → Perunggu. Perolehan sama mendapat peringkat bersama. Keterangan menunjukkan kelas pertandingan dan jenis medali setiap atlet. Penetapan Best Atlet tetap oleh panitia.</p>
<?php foreach($warnings as $w):?><p class="warn"><?= $h($w) ?></p><?php endforeach;?></section>
<div class="stats"><?php foreach([['Kelas dihitung',($result['done']??0).' / '.($result['eligible']??0)],['Atlet peraih medali',count($rows)],['Medali individu',$result['total']??0],['Kelas belum lengkap',count($result['pending']??[])],['Kelas perlu verifikasi',count($result['issues']??[])]] as [$label,$value]):?><div class="stat"><small><?= $h($label) ?></small><b><?= $h($value) ?></b></div><?php endforeach;?></div>
<section><h2>Perolehan medali by name</h2><div class="controls no-print"><input id="ba-search" placeholder="Cari atlet atau kontingen…" aria-label="Cari atlet atau kontingen"><select id="ba-team" aria-label="Filter kontingen"><option value="">Semua kontingen</option><?php $names=array_values(array_unique(array_column($rows,'kontingen')));natcasesort($names);foreach($names as $n):?><option value="<?= $h($n) ?>"><?= $h($n) ?></option><?php endforeach;?></select></div><div class="scroll"><table><thead><tr><th>Peringkat</th><th>Nama Atlet</th><th>Kontingen</th><th class="num gold">Emas</th><th class="num silver">Perak</th><th class="num bronze">Perunggu</th><th class="num">Total</th><th>Keterangan (Kelas Pertandingan)</th></tr></thead><tbody id="ba-body">
<?php foreach($rows as $a):?><tr data-athlete="<?= $h($a['nama']) ?>" data-team="<?= $h($a['kontingen']) ?>"><td class="num"><?= $a['rank'] ?></td><td><div class="name"><?= $h($a['nama']) ?></div></td><td><?= $h($a['kontingen']) ?></td><td class="num gold"><?= $a['Emas'] ?></td><td class="num silver"><?= $a['Perak'] ?></td><td class="num bronze"><?= $a['Perunggu'] ?></td><td class="num"><?= $a['total'] ?></td><td class="ba-notes"><div class="ba-medals"><?php foreach(['Emas'=>'gold','Perak'=>'silver','Perunggu'=>'bronze'] as $medal=>$color):foreach($a['detail'] as $d):if($d['medali']!==$medal)continue;?><div class="ba-medal-line"><span class="ba-medal-label <?= $color ?>"><?= $h($medal) ?></span><span><?= $h($d['kelas']) ?><?php if(str_contains($d['basis'],'perlu konfirmasi')):?><small class="warn ba-roster-note">* Roster regu perlu konfirmasi</small><?php endif;?></span></div><?php endforeach;endforeach;?></div></td></tr><?php endforeach;?><?php if(!$rows):?><tr><td colspan="8"><?= $mode==='keduanya'?'Belum ada atlet dengan medali Randori dan Embu yang terverifikasi.':'Belum ada data medali individu terverifikasi untuk kategori ini.' ?></td></tr><?php endif;?></tbody></table></div><p class="muted" id="ba-count"><?=count($rows)?> atlet · peringkat dihitung per kategori; pencarian dan filter kontingen tidak mengubah peringkat.</p></section>
<section><h2>Kontrol kelengkapan</h2><p class="muted">Cakupan pemeriksaan kelas: <?= $mode==='keduanya'?'seluruh Randori dan Embu':$h($modes[$mode]) ?>. Kelas non-Prestasi / tidak masuk Juara Umum: <?= (int)($result['excluded']??0) ?>. Jumlah posisi podium kontingen yang diproses: <?= (int)($result['medalRows']??0) ?>; jumlah medali individu dapat lebih besar karena pasangan dan regu. Untuk pilihan Randori + Embu, statistik kelas mencakup kedua jenis, sedangkan jumlah atlet dan medali individu hanya mencakup atlet yang memenuhi syarat.</p><?php if(!empty($result['teamRosterNotes'])):?><p class="warn">Ada <?= (int)$result['teamRosterNotes'] ?> podium regu dihitung dari anggota terdaftar. Panitia harus memastikan anggota tersebut benar-benar berhak menerima medali (termasuk ketentuan cadangan).</p><?php endif;?><?php foreach(['issues'=>'Kelas perlu verifikasi — seluruh kelas belum dihitung','pending'=>'Kelas belum memiliki podium lengkap'] as $k=>$label):?><details <?= !empty($result[$k])?'open':'' ?>><summary><?= $h($label) ?> (<?=count($result[$k]??[])?>)</summary><ul><?php foreach($result[$k]??[] as $v):?><li><b><?= $h($v['kelas']) ?></b> — <?= $h($v['reason']) ?></li><?php endforeach;?></ul></details><?php endforeach;?><p class="muted">Dibaca <?= $h(date('d-m-Y H:i:s')) ?> (waktu server). Data sumber: podium Catatan V81 dan pendaftaran kelas. Tidak menulis nilai, status, atau medali.</p></section>
</main><script>(()=>{const search=document.getElementById('ba-search'),team=document.getElementById('ba-team'),rows=[...document.querySelectorAll('#ba-body tr[data-athlete]')],count=document.getElementById('ba-count');function filter(){let n=0;for(const r of rows){const ok=(!team.value||r.dataset.team===team.value)&&(r.dataset.athlete+' '+r.dataset.team).toLocaleLowerCase().includes(search.value.trim().toLocaleLowerCase());r.hidden=!ok;if(ok)n++;}count.textContent=n+' dari '+rows.length+' atlet · peringkat kategori tetap.';}search.addEventListener('input',filter);team.addEventListener('change',filter);})();</script></body></html>
<?php
}
