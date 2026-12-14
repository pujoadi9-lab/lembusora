<?php
// proses_pemenang.php
// Sinkronisasi medali otomatis MASS KENSHI.
// RANDORI Double Elimination: Juara 3 Bersama = Kalah G-13 + Kalah G-12.
// EMBU Prestasi: hanya SATU Juara 3. Pada Double Elimination = Kalah G-13.
// Festival/Eksibisi tidak masuk perolehan medali juara umum.
// PATCH V5: kompatibilitas medali Embu Beregu/Berpasangan pada skema perolehan_medali legacy.
// PATCH V6: Randori official outcome mendukung tie-break Waza-ari saat skor total sama.

if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/config.php';

if (!function_exists('pmGameId')) {
    function pmGameId(string $text): int {
        return preg_match('/\bG-?\s*(\d+)\b/i', $text, $m) ? (int)$m[1] : 0;
    }
}
if (!function_exists('pmIsPlaceholder')) {
    function pmIsPlaceholder($name): bool {
        return (bool)preg_match('/^(?:Pemenang|Kalah)\s+G-?\s*\d+$/i', trim((string)$name));
    }
}
if (!function_exists('pmIsBye')) {
    function pmIsBye($name): bool {
        $s = trim((string)$name);
        return $s === '' || $s === '-' || stripos($s, 'BYE') !== false;
    }
}
if (!function_exists('pmTableColumns')) {
    function pmTableColumns(PDO $pdo, string $table): array {
        $out=[];
        try {
            $st=$pdo->query("SHOW COLUMNS FROM `".str_replace('`','',$table)."`");
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $c) $out[strtolower((string)$c['Field'])]=$c;
        } catch (Throwable $e) {}
        return $out;
    }
}
if (!function_exists('pmTableExists')) {
    function pmTableExists(PDO $pdo,string $table): bool {
        try { $st=$pdo->prepare('SHOW TABLES LIKE ?'); $st->execute([$table]); return (bool)$st->fetchColumn(); }
        catch (Throwable $e) { return false; }
    }
}
if (!function_exists('pmEnsurePerolehanMedali')) {
    function pmEnsurePerolehanMedali(PDO $pdo): bool {
        try {
            $pdo->exec("CREATE TABLE IF NOT EXISTS perolehan_medali (
                id INT AUTO_INCREMENT PRIMARY KEY,
                kontingen_id INT NOT NULL,
                kelas_id INT NULL,
                jenis_medali VARCHAR(20) NOT NULL,
                peserta_id INT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                KEY idx_pm_kelas (kelas_id), KEY idx_pm_kontingen (kontingen_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        } catch (Throwable $e) { return false; }

        $adds=[
            'kelas_id'=>"ALTER TABLE perolehan_medali ADD COLUMN kelas_id INT NULL",
            'nama_peserta'=>"ALTER TABLE perolehan_medali ADD COLUMN nama_peserta VARCHAR(500) NULL",
            'nama_kontingen'=>"ALTER TABLE perolehan_medali ADD COLUMN nama_kontingen VARCHAR(255) NULL",
            'peringkat'=>"ALTER TABLE perolehan_medali ADD COLUMN peringkat INT NULL",
            'jenis_lomba'=>"ALTER TABLE perolehan_medali ADD COLUMN jenis_lomba VARCHAR(30) NULL",
        ];
        foreach($adds as $col=>$sql){
            try { $cols=pmTableColumns($pdo,'perolehan_medali'); if(!isset($cols[$col])) $pdo->exec($sql); }
            catch(Throwable $e){}
        }
        $cols=pmTableColumns($pdo,'perolehan_medali');
        return isset($cols['kontingen_id'],$cols['jenis_medali'],$cols['kelas_id']);
    }
}
if (!function_exists('pmNorm')) {
    function pmNorm(string $s): string { return mb_strtolower(preg_replace('/\s+/u',' ',trim(html_entity_decode($s,ENT_QUOTES|ENT_HTML5,'UTF-8'))),'UTF-8'); }
}
if (!function_exists('pmKontingenSuffix')) {
    function pmKontingenSuffix(string $s): string { return preg_match('/\(([^()]+)\)\s*$/u',$s,$m)?trim($m[1]):''; }
}
if (!function_exists('pmStripSuffix')) {
    function pmStripSuffix(string $s): string { return trim((string)preg_replace('/\s*\([^()]+\)\s*$/u','',trim($s))); }
}
if (!function_exists('pmResolveKontingen')) {
    function pmResolveKontingen(PDO $pdo,string $nama): int {
        $nama=trim($nama); if($nama===''||$nama==='-') return 0;
        try { $st=$pdo->prepare('SELECT id FROM kontingen WHERE LOWER(TRIM(nama_kontingen))=LOWER(TRIM(?)) LIMIT 1'); $st->execute([$nama]); return (int)$st->fetchColumn(); }
        catch(Throwable $e){ return 0; }
    }
}
if (!function_exists('pmResolveRepresentativeAtlet')) {
    function pmResolveRepresentativeAtlet(PDO $pdo,int $kelasId,string $display,int $kontingenId): int {
        if($kontingenId<=0) return 0;
        $base=pmStripSuffix($display);
        $parts=preg_split('/\s*(?:&|\/|\bDAN\b)\s*/iu',$base)?:[];
        array_unshift($parts,$base);

        // 1) Atlet tunggal / pasangan: cocokkan nama persis seperti sebelumnya.
        foreach(array_unique($parts) as $p){
            $p=trim($p); if($p==='') continue;
            try {
                $st=$pdo->prepare('SELECT id FROM atlet WHERE kontingen_id=? AND LOWER(TRIM(nama_lengkap))=LOWER(TRIM(?)) LIMIT 1');
                $st->execute([$kontingenId,$p]);
                $id=(int)$st->fetchColumn();
                if($id>0) return $id;
            } catch(Throwable $e){}
        }

        // 2) Cari representatif dari hasil drawing kelas yang sama.
        try {
            $st=$pdo->prepare("SELECT hd.peserta_id,hd.atlet_2_id,
                                      a1.nama_lengkap AS nama1,a2.nama_lengkap AS nama2,
                                      a1.kontingen_id AS kontingen1,a2.kontingen_id AS kontingen2
                               FROM hasil_drawing hd
                               LEFT JOIN atlet a1 ON a1.id=hd.peserta_id
                               LEFT JOIN atlet a2 ON a2.id=hd.atlet_2_id
                               WHERE hd.kelas_id=?
                               ORDER BY hd.nomor_undian,hd.id");
            $st->execute([$kelasId]);
            $dn=pmNorm($base); $fallback=0;
            foreach($st->fetchAll(PDO::FETCH_ASSOC) as $r){
                $id1=(int)($r['peserta_id']??0); $id2=(int)($r['atlet_2_id']??0);
                $k1=(int)($r['kontingen1']??0); $k2=(int)($r['kontingen2']??0);
                if($fallback<=0){
                    if($id1>0 && $k1===$kontingenId) $fallback=$id1;
                    elseif($id2>0 && $k2===$kontingenId) $fallback=$id2;
                }
                $n1=pmNorm((string)($r['nama1']??'')); $n2=pmNorm((string)($r['nama2']??''));
                if($id1>0 && $k1===$kontingenId && $n1!=='' && mb_strpos($dn,$n1,0,'UTF-8')!==false) return $id1;
                if($id2>0 && $k2===$kontingenId && $n2!=='' && mb_strpos($dn,$n2,0,'UTF-8')!==false) return $id2;
            }
            if($fallback>0) return $fallback;
        } catch(Throwable $e){}

        // 3) EMBU BEREGU: cari salah satu atlet kontingen yang memang terdaftar di kelas.
        // Ini hanya representative peserta_id untuk kompatibilitas skema legacy.
        try {
            if(pmTableExists($pdo,'pendaftaran_atlet')){
                $st=$pdo->prepare("SELECT pa.atlet_id
                                   FROM pendaftaran_atlet pa
                                   INNER JOIN atlet a ON a.id=pa.atlet_id
                                   WHERE pa.kelas_id=? AND a.kontingen_id=?
                                   ORDER BY pa.id ASC LIMIT 1");
                $st->execute([$kelasId,$kontingenId]);
                $id=(int)$st->fetchColumn();
                if($id>0) return $id;
            }
        } catch(Throwable $e){}

        // 4) Fallback terakhir Beregu: satu atlet dari kontingen yang sama.
        // Nama juara/regu tetap disimpan di nama_peserta; ID ini tidak mengubah hasil.
        try {
            $st=$pdo->prepare('SELECT id FROM atlet WHERE kontingen_id=? ORDER BY id ASC LIMIT 1');
            $st->execute([$kontingenId]);
            $id=(int)$st->fetchColumn();
            if($id>0) return $id;
        } catch(Throwable $e){}

        return 0;
    }
}
if (!function_exists('pmInsertMedal')) {
    function pmInsertMedal(PDO $pdo,int $kelasId,array $item,string $jenis,int $peringkat,string $jenisLomba): bool {
        $nama=trim((string)($item['name']??'')); if($nama===''||pmIsBye($nama)||pmIsPlaceholder($nama)) return false;
        $kont=trim((string)($item['kontingen']??'')); if($kont==='') $kont=pmKontingenSuffix($nama);
        $kid=pmResolveKontingen($pdo,$kont);
        if($kid<=0){ $kid=pmResolveKontingen($pdo,$nama); if($kid>0)$kont=$nama; }
        if($kid<=0) return false;
        $aid=pmResolveRepresentativeAtlet($pdo,$kelasId,$nama,$kid);
        $cols=pmTableColumns($pdo,'perolehan_medali');
        // Skema legacy perolehan_medali dapat mewajibkan peserta_id/atlet_id.
        // Untuk Embu Beregu resolver di atas memakai atlet representatif kontingen,
        // sedangkan nama regu yang sebenarnya tetap tersimpan di nama_peserta/nama_atlet.
        if($aid<=0 && (isset($cols['peserta_id']) || isset($cols['atlet_id']))) return false;
        $v=[]; if(isset($cols['kelas_id']))$v['kelas_id']=$kelasId; $v['kontingen_id']=$kid; $v['jenis_medali']=$jenis;
        if(isset($cols['peserta_id']))$v['peserta_id']=$aid; if(isset($cols['atlet_id']))$v['atlet_id']=$aid;
        if(isset($cols['nama_peserta']))$v['nama_peserta']=$nama; if(isset($cols['nama_atlet']))$v['nama_atlet']=$nama;
        if(isset($cols['nama_kontingen']))$v['nama_kontingen']=$kont; if(isset($cols['peringkat']))$v['peringkat']=$peringkat;
        if(isset($cols['jenis_lomba']))$v['jenis_lomba']=$jenisLomba;
        $fields=array_keys($v); $sql="INSERT INTO perolehan_medali (`".implode('`,`',$fields)."`) VALUES (".implode(',',array_fill(0,count($fields),'?')).")";
        try { return $pdo->prepare($sql)->execute(array_values($v)); } catch(Throwable $e){ return false; }
    }
}
if (!function_exists('pmDeleteClassMedals')) {
    function pmDeleteClassMedals(PDO $pdo,int $kelasId): void { try{$pdo->prepare('DELETE FROM perolehan_medali WHERE kelas_id=?')->execute([$kelasId]);}catch(Throwable $e){} }
}
if (!function_exists('pmEligibility')) {
    function pmEligibility(PDO $pdo,int $kelasId): array {
        if(!pmTableExists($pdo,'kelas_format_config')) return ['eligible'=>true,'reason'=>'legacy'];
        try{
            $st=$pdo->prepare('SELECT aktifkan_format_baru,status_kelas,hitung_juara_umum FROM kelas_format_config WHERE kelas_id=? LIMIT 1'); $st->execute([$kelasId]); $c=$st->fetch(PDO::FETCH_ASSOC);
            if(!$c||(int)($c['aktifkan_format_baru']??0)!==1) return ['eligible'=>true,'reason'=>'legacy'];
            $status=strtoupper(trim((string)($c['status_kelas']??'PRESTASI'))); $h=(int)($c['hitung_juara_umum']??1);
            return ($status==='PRESTASI'&&$h===1)?['eligible'=>true,'reason'=>'prestasi']:['eligible'=>false,'reason'=>strtolower($status)];
        }catch(Throwable $e){return ['eligible'=>true,'reason'=>'legacy'];}
    }
}

if (!function_exists('pmRandoriDqMap')) {
    function pmRandoriDqMap(PDO $pdo,int $kelasId): array {
        $out=[];
        if($kelasId<=0||!pmTableExists($pdo,'randori_disqualification')) return $out;
        try{
            $st=$pdo->prepare("SELECT match_id,sudut_dq,winner_sudut,nama_atlet,kontingen,rundown_id
                               FROM randori_disqualification
                               WHERE kelas_id=?
                               ORDER BY id ASC");
            $st->execute([$kelasId]);
            foreach($st->fetchAll(PDO::FETCH_ASSOC) as $r){
                $g=pmGameId((string)($r['match_id']??''));
                $w=strtolower(trim((string)($r['winner_sudut']??'')));
                $dq=strtolower(trim((string)($r['sudut_dq']??'')));
                if($g>0&&in_array($w,['merah','putih'],true)&&in_array($dq,['merah','putih'],true)){
                    $out[$g]=['winner'=>$w,'dq'=>$dq,'nama'=>trim((string)($r['nama_atlet']??'')),'kontingen'=>trim((string)($r['kontingen']??'')),'rundown_id'=>(int)($r['rundown_id']??0)];
                }
            }
        }catch(Throwable $e){}
        return $out;
    }
}

if (!function_exists('pmRandoriDqKey')) {
    function pmRandoriDqKey($name): string {
        $name=html_entity_decode(trim((string)$name),ENT_QUOTES|ENT_HTML5,'UTF-8');
        $name=preg_replace('/\s+/u',' ',$name);
        return function_exists('mb_strtoupper')?mb_strtoupper((string)$name,'UTF-8'):strtoupper((string)$name);
    }
}
if (!function_exists('pmRandoriDqAthleteSet')) {
    function pmRandoriDqAthleteSet(array $dqMap): array {
        $set=[];
        foreach($dqMap as $r){$k=pmRandoriDqKey((string)($r['nama']??''));if($k!=='')$set[$k]=true;}
        return $set;
    }
}

if (!function_exists('pmRandoriOfficialOutcomeMap')) {
    function pmRandoriOfficialOutcomeMap(PDO $pdo,int $kelasId): array {
        $out=[];
        if($kelasId<=0||!pmTableExists($pdo,'randori_match_outcome')) return $out;
        try{
            $st=$pdo->prepare("SELECT match_id,winner_sudut,loser_sudut,decision_reason,skor_merah,skor_putih,waza_ari_merah,waza_ari_putih,rundown_id
                               FROM randori_match_outcome WHERE kelas_id=? AND is_final=1 ORDER BY id ASC");
            $st->execute([$kelasId]);
            foreach($st->fetchAll(PDO::FETCH_ASSOC) as $r){
                $g=pmGameId((string)($r['match_id']??''));
                $w=strtolower(trim((string)($r['winner_sudut']??'')));
                if($g>0&&in_array($w,['merah','putih'],true)){
                    $out[$g]=[
                        'winner'=>$w,
                        'loser'=>strtolower(trim((string)($r['loser_sudut']??''))),
                        'reason'=>trim((string)($r['decision_reason']??'')),
                        'skor_merah'=>(int)($r['skor_merah']??0),
                        'skor_putih'=>(int)($r['skor_putih']??0),
                        'waza_ari_merah'=>(int)($r['waza_ari_merah']??0),
                        'waza_ari_putih'=>(int)($r['waza_ari_putih']??0),
                        'rundown_id'=>(int)($r['rundown_id']??0)
                    ];
                }
            }
        }catch(Throwable $e){}
        return $out;
    }
}

// --------------------------- RANDORI ---------------------------
if (!function_exists('hitungMedaliRandoriDouble')) {
    function hitungMedaliRandoriDouble(PDO $pdo,int $kelasId): array {
        $elig=pmEligibility($pdo,$kelasId); if(empty($elig['eligible'])) return ['eligible'=>false,'complete'=>false,'reason'=>$elig['reason']];
        try{$st=$pdo->prepare('SELECT jenis_lomba,sistem_pertandingan FROM master_kelas WHERE id=?');$st->execute([$kelasId]);$mk=$st->fetch(PDO::FETCH_ASSOC)?:[];}catch(Throwable $e){return ['eligible'=>false,'complete'=>false,'reason'=>'kelas_tidak_terbaca'];}
        if(strtolower(trim((string)($mk['jenis_lomba']??'')))!=='randori') return ['eligible'=>false,'complete'=>false,'reason'=>'bukan_randori'];
        $sys=strtolower((string)($mk['sistem_pertandingan']??'')); $isDouble=strpos($sys,'double')!==false||strpos($sys,'ganda')!==false;
        if(!$isDouble){try{$q=$pdo->prepare("SELECT 1 FROM hasil_drawing WHERE kelas_id=? AND UPPER(COALESCE(babak,''))='DOUBLE_ELIM' LIMIT 1");$q->execute([$kelasId]);$isDouble=(bool)$q->fetchColumn();}catch(Throwable $e){}}
        if(!$isDouble)return ['eligible'=>false,'complete'=>false,'reason'=>'bukan_double_elimination'];
        $pair=[];$scores=[];$dqMap=pmRandoriDqMap($pdo,$kelasId);$dqAthletes=pmRandoriDqAthleteSet($dqMap);$official=pmRandoriOfficialOutcomeMap($pdo,$kelasId);
        try{$st=$pdo->prepare('SELECT keterangan_partai,atlet_merah,atlet_putih,kontingen_merah,kontingen_putih FROM rundown_detail WHERE master_kelas_id=? ORDER BY urutan,id');$st->execute([$kelasId]);foreach($st->fetchAll(PDO::FETCH_ASSOC) as $r){$g=pmGameId((string)$r['keterangan_partai']);if($g>0&&!isset($pair[$g]))$pair[$g]=['r'=>trim((string)$r['atlet_merah']),'rk'=>trim((string)$r['kontingen_merah']),'b'=>trim((string)$r['atlet_putih']),'bk'=>trim((string)$r['kontingen_putih'])];}}catch(Throwable $e){}
        try{$st=$pdo->prepare('SELECT match_id,skor_merah,skor_putih FROM log_skor_bagan WHERE kelas_id=?');$st->execute([$kelasId]);foreach($st->fetchAll(PDO::FETCH_ASSOC) as $r){$g=pmGameId((string)$r['match_id']);if($g>0)$scores[$g]=['r'=>(float)$r['skor_merah'],'b'=>(float)$r['skor_putih']];}}catch(Throwable $e){}
        $out=function(int $g)use(&$pair,&$scores,&$dqMap,&$dqAthletes,&$official){$p=$pair[$g]??null;if(!$p)return ['valid'=>false];$r=$p['r'];$b=$p['b'];if(pmIsPlaceholder($r)||pmIsPlaceholder($b))return ['valid'=>false];if(!pmIsBye($r)&&pmIsBye($b))return ['valid'=>true,'w'=>$r,'wk'=>$p['rk'],'l'=>'BYE','lk'=>'','winner_side'=>'merah'];if(pmIsBye($r)&&!pmIsBye($b))return ['valid'=>true,'w'=>$b,'wk'=>$p['bk'],'l'=>'BYE','lk'=>'','winner_side'=>'putih'];$dq=$dqMap[$g]??null;if(is_array($dq)){if(($dq['winner']??'')==='merah')return ['valid'=>true,'w'=>$r,'wk'=>$p['rk'],'l'=>$b,'lk'=>$p['bk'],'winner_side'=>'merah','dq'=>true];if(($dq['winner']??'')==='putih')return ['valid'=>true,'w'=>$b,'wk'=>$p['bk'],'l'=>$r,'lk'=>$p['rk'],'winner_side'=>'putih','dq'=>true];}$rDq=!empty($dqAthletes[pmRandoriDqKey($r)]);$bDq=!empty($dqAthletes[pmRandoriDqKey($b)]);if($rDq&&!$bDq)return ['valid'=>true,'w'=>$b,'wk'=>$p['bk'],'l'=>$r,'lk'=>$p['rk'],'winner_side'=>'putih','dq_inherited'=>true];if($bDq&&!$rDq)return ['valid'=>true,'w'=>$r,'wk'=>$p['rk'],'l'=>$b,'lk'=>$p['bk'],'winner_side'=>'merah','dq_inherited'=>true];if($rDq&&$bDq)return ['valid'=>false];$ow=$official[$g]??null;if(is_array($ow)){if(($ow['winner']??'')==='merah')return ['valid'=>true,'w'=>$r,'wk'=>$p['rk'],'l'=>$b,'lk'=>$p['bk'],'winner_side'=>'merah','official'=>true,'reason'=>$ow['reason']??''];if(($ow['winner']??'')==='putih')return ['valid'=>true,'w'=>$b,'wk'=>$p['bk'],'l'=>$r,'lk'=>$p['rk'],'winner_side'=>'putih','official'=>true,'reason'=>$ow['reason']??''];}$s=$scores[$g]??null;if(!$s||$s['r']==$s['b'])return ['valid'=>false];return $s['r']>$s['b']?['valid'=>true,'w'=>$r,'wk'=>$p['rk'],'l'=>$b,'lk'=>$p['bk'],'winner_side'=>'merah']:['valid'=>true,'w'=>$b,'wk'=>$p['bk'],'l'=>$r,'lk'=>$p['rk'],'winner_side'=>'putih'];};
        $g12=$out(12);$g13=$out(13);$g14=$out(14);if(empty($g12['valid'])||empty($g13['valid'])||empty($g14['valid']))return ['eligible'=>true,'complete'=>false,'reason'=>'belum_sampai_final'];
        $bronze=[['name'=>$g13['l'],'kontingen'=>$g13['lk']],['name'=>$g12['l'],'kontingen'=>$g12['lk']]];
        if($g14['winner_side']==='merah')return ['eligible'=>true,'complete'=>true,'gold'=>['name'=>$g14['w'],'kontingen'=>$g14['wk']],'silver'=>['name'=>$g14['l'],'kontingen'=>$g14['lk']],'bronze'=>$bronze,'decided_at'=>'G-14'];
        $g15=$out(15);if(empty($g15['valid']))return ['eligible'=>true,'complete'=>false,'reason'=>'menunggu_reset_final_G15'];
        return ['eligible'=>true,'complete'=>true,'gold'=>['name'=>$g15['w'],'kontingen'=>$g15['wk']],'silver'=>['name'=>$g15['l'],'kontingen'=>$g15['lk']],'bronze'=>$bronze,'decided_at'=>'G-15'];
    }
}
if (!function_exists('sinkronMedaliRandoriDouble')) {
    function sinkronMedaliRandoriDouble(PDO $pdo,int $kelasId): array {
        $c=hitungMedaliRandoriDouble($pdo,$kelasId); if(($c['reason']??'')==='bukan_randori'||($c['reason']??'')==='bukan_double_elimination'){ $c['synced']=false; return $c; }
        if(!pmEnsurePerolehanMedali($pdo)){ $c['synced']=false;$c['reason']='schema_perolehan_medali_tidak_kompatibel';return $c; }
        pmDeleteClassMedals($pdo,$kelasId); if(empty($c['eligible'])||empty($c['complete'])){$c['synced']=true;return $c;}
        $items=[[$c['gold'],'Emas',1],[$c['silver'],'Perak',2],[$c['bronze'][0],'Perunggu',3],[$c['bronze'][1],'Perunggu',3]];
        foreach($items as $it){if(!pmInsertMedal($pdo,$kelasId,$it[0],$it[1],$it[2],'Randori')){pmDeleteClassMedals($pdo,$kelasId);$c['synced']=false;$c['reason']='gagal_menyimpan_medali';return $c;}}
        $c['synced']=true;return $c;
    }
}

// ----------------------------- EMBU ----------------------------
if (!function_exists('pmEmbuRows')) {
    function pmEmbuRows(PDO $pdo,int $kelasId): array {
        try{$st=$pdo->prepare("SELECT rd.id rundown_id,rd.urutan,rd.keterangan_partai,rd.atlet_merah,rd.atlet_putih,rd.kontingen_merah,rd.kontingen_putih,
            he.id hasil_id,he.total_nilai,he.total_nilai_merah,he.total_nilai_putih,he.pemenang,he.detail_juri,he.detail_juri_merah,he.detail_juri_putih
            FROM rundown_detail rd LEFT JOIN hasil_embu he ON he.id=(SELECT he2.id FROM hasil_embu he2 WHERE he2.peserta_id=rd.id AND he2.kelas_id=? ORDER BY he2.id DESC LIMIT 1)
            WHERE rd.master_kelas_id=? ORDER BY rd.urutan,rd.id");$st->execute([$kelasId,$kelasId]);return $st->fetchAll(PDO::FETCH_ASSOC)?:[];}catch(Throwable $e){return [];}
    }
}
if (!function_exists('pmEmbuOutcome')) {
    function pmEmbuOutcome(array $r): array {
        $a=trim((string)($r['atlet_merah']??''));$b=trim((string)($r['atlet_putih']??''));$ak=trim((string)($r['kontingen_merah']??''));$bk=trim((string)($r['kontingen_putih']??''));
        if($ak==='')$ak=pmKontingenSuffix($a);if($bk==='')$bk=pmKontingenSuffix($b);
        if($a===''||pmIsPlaceholder($a)||pmIsPlaceholder($b))return ['valid'=>false];

        // BYE adalah hasil bracket yang sah dan tidak memerlukan nilai pertandingan.
        if(!pmIsBye($a)&&pmIsBye($b)) return ['valid'=>true,'w'=>$a,'wk'=>$ak,'l'=>'BYE','lk'=>'','winner_side'=>'merah'];
        if(pmIsBye($a)&&!pmIsBye($b)) return ['valid'=>true,'w'=>$b,'wk'=>$bk,'l'=>'BYE','lk'=>'','winner_side'=>'putih'];
        if(pmIsBye($a)&&pmIsBye($b)) return ['valid'=>false];

        // PRIORITAS 1: pemenang resmi hasil_embu (wajib untuk tie-break Embu).
        $p=strtolower(trim((string)($r['pemenang']??($r['bagan_pemenang']??''))));
        if($p==='merah')return ['valid'=>true,'w'=>$a,'wk'=>$ak,'l'=>$b,'lk'=>$bk,'winner_side'=>'merah'];
        if($p==='putih')return ['valid'=>true,'w'=>$b,'wk'=>$bk,'l'=>$a,'lk'=>$ak,'winner_side'=>'putih'];

        // PRIORITAS 2: nilai yang benar-benar tampil di drawing_bagan / log_skor_bagan.
        // Ini membuat Catatan Pertandingan men-trace sumber yang sama dengan bagan.
        $hasBagan = array_key_exists('bagan_skor_merah',$r) && array_key_exists('bagan_skor_putih',$r)
            && $r['bagan_skor_merah'] !== null && $r['bagan_skor_putih'] !== null;
        if($hasBagan){
            $sm=(float)$r['bagan_skor_merah'];$sp=(float)$r['bagan_skor_putih'];
            if($sm!=$sp)return $sm>$sp?['valid'=>true,'w'=>$a,'wk'=>$ak,'l'=>$b,'lk'=>$bk,'winner_side'=>'merah']:['valid'=>true,'w'=>$b,'wk'=>$bk,'l'=>$a,'lk'=>$ak,'winner_side'=>'putih'];
            // Nilai sama tanpa pemenang resmi tidak boleh ditebak.
            return ['valid'=>false];
        }

        // PRIORITAS 3: kompatibilitas histori hasil_embu.
        $sm=(float)($r['total_nilai_merah']??0);$sp=(float)($r['total_nilai_putih']??0);
        if(($sm!=0.0||$sp!=0.0)&&$sm!=$sp)return $sm>$sp?['valid'=>true,'w'=>$a,'wk'=>$ak,'l'=>$b,'lk'=>$bk,'winner_side'=>'merah']:['valid'=>true,'w'=>$b,'wk'=>$bk,'l'=>$a,'lk'=>$ak,'winner_side'=>'putih'];
        return ['valid'=>false];
    }
}
if (!function_exists('pmEmbuTech')) {
    function pmEmbuTech($json,bool $juri1=false): float {
        $a=is_array($json)?$json:json_decode((string)$json,true);if(!is_array($a))return 0.0;$sum=0.0;
        foreach($a as $i=>$r){
            if(!is_array($r))continue;
            $pos=(int)($r['juri']??$r['posisi']??$r['posisi_juri']??($i+1));
            if($juri1&&$pos!==1)continue;
            if(!$juri1&&!empty($r['dianulir']))continue;
            $t=0.0;
            foreach(['t_teknik','nilai_teknik','teknik','t'] as $k)if(isset($r[$k])&&is_numeric($r[$k])){$t=(float)$r[$k];break;}
            $sum+=$t;
            if($juri1)break;
        }
        return $sum;
    }
}
if (!function_exists('pmEmbuJudge1KPlusT')) {
    function pmEmbuJudge1KPlusT($json): float {
        $a=is_array($json)?$json:json_decode((string)$json,true);if(!is_array($a))return 0.0;
        foreach($a as $i=>$r){
            if(!is_array($r))continue;
            $pos=(int)($r['juri']??$r['posisi']??$r['posisi_juri']??($i+1));
            if($pos!==1)continue;
            $k=0.0;$t=0.0;
            foreach(['k_total','nilai_komposisi','komposisi','subtotal','k'] as $key)if(isset($r[$key])&&is_numeric($r[$key])){$k=(float)$r[$key];break;}
            foreach(['t_teknik','nilai_teknik','teknik','t'] as $key)if(isset($r[$key])&&is_numeric($r[$key])){$t=(float)$r[$key];break;}
            return $k+$t;
        }
        return 0.0;
    }
}
if (!function_exists('hitungMedaliEmbuPrestasi')) {
    function hitungMedaliEmbuPrestasi(PDO $pdo,int $kelasId): array {
        $elig=pmEligibility($pdo,$kelasId);if(empty($elig['eligible']))return ['eligible'=>false,'complete'=>false,'reason'=>$elig['reason']];
        try{$st=$pdo->prepare('SELECT jenis_lomba,sistem_pertandingan FROM master_kelas WHERE id=?');$st->execute([$kelasId]);$mk=$st->fetch(PDO::FETCH_ASSOC)?:[];}catch(Throwable $e){return ['eligible'=>true,'complete'=>false,'reason'=>'kelas_tidak_terbaca'];}
        if(strtolower(trim((string)($mk['jenis_lomba']??'')))!=='embu')return ['eligible'=>false,'complete'=>false,'reason'=>'bukan_embu'];
        $rows=pmEmbuRows($pdo,$kelasId);if(!$rows)return ['eligible'=>true,'complete'=>false,'reason'=>'rundown_tidak_tersedia'];
        $sys=strtolower((string)($mk['sistem_pertandingan']??''));$isDouble=strpos($sys,'double')!==false||strpos($sys,'ganda')!==false;$isDirect=strpos($sys,'final langsung')!==false||strpos($sys,'ranking')!==false||strpos($sys,'urutan')!==false;
        try{$q=$pdo->prepare("SELECT babak FROM hasil_drawing WHERE kelas_id=? LIMIT 1");$q->execute([$kelasId]);$babak=strtoupper((string)$q->fetchColumn());if($babak==='DOUBLE_ELIM')$isDouble=true;if(strpos($babak,'FINAL_LANGSUNG')!==false)$isDirect=true;}catch(Throwable $e){}
        $game=[];$hasG=false;foreach($rows as $r){$g=pmGameId((string)$r['keterangan_partai']);if($g>0){$hasG=true;if(!isset($game[$g]))$game[$g]=$r;}}

        // TRACE BAGAN V3: tempelkan skor FINAL yang dipakai drawing_bagan ke setiap G-x.
        // Dengan demikian penelusuran juara tidak tergantung pada kecocokan rundown_id hasil_embu.
        if($hasG){
            try{
                $stSc=$pdo->prepare('SELECT match_id,skor_merah,skor_putih FROM log_skor_bagan WHERE kelas_id=?');
                $stSc->execute([$kelasId]);
                foreach($stSc->fetchAll(PDO::FETCH_ASSOC) as $sc){
                    $gg=pmGameId((string)($sc['match_id']??''));
                    if($gg<=0||!isset($game[$gg]))continue;
                    $game[$gg]['bagan_skor_merah']=($sc['skor_merah']===null||$sc['skor_merah']==='')?null:(float)$sc['skor_merah'];
                    $game[$gg]['bagan_skor_putih']=($sc['skor_putih']===null||$sc['skor_putih']==='')?null:(float)$sc['skor_putih'];
                }
            }catch(Throwable $e){}

            // Pemenang resmi tetap lebih tinggi prioritasnya, khususnya saat nilai sama.
            // Ambil per G-x melalui hubungan hasil_embu -> rundown_detail yang juga dipakai drawing_bagan.
            try{
                $stOw=$pdo->prepare("SELECT he.id,he.pemenang,rd.keterangan_partai FROM hasil_embu he INNER JOIN rundown_detail rd ON rd.id=he.peserta_id WHERE he.kelas_id=? AND rd.master_kelas_id=? ORDER BY he.id DESC");
                $stOw->execute([$kelasId,$kelasId]);
                $seenOw=[];
                foreach($stOw->fetchAll(PDO::FETCH_ASSOC) as $ow){
                    $gg=pmGameId((string)($ow['keterangan_partai']??''));
                    if($gg<=0||isset($seenOw[$gg])||!isset($game[$gg]))continue;
                    $seenOw[$gg]=true;
                    $pw=strtolower(trim((string)($ow['pemenang']??'')));
                    if(in_array($pw,['merah','putih'],true))$game[$gg]['bagan_pemenang']=$pw;
                }
            }catch(Throwable $e){}
        }
        if(!$hasG)$isDirect=true;

        if($isDouble){
            $out=function($g)use(&$game){return isset($game[$g])?pmEmbuOutcome($game[$g]):['valid'=>false];};

            // Kelas sangat kecil (2 peserta) kadang disimpan sebagai DOUBLE_ELIM,
            // tetapi rundown praktis hanya mempunyai satu final nyata, bukan G-13/G-14.
            // Dalam kondisi ini tetap bentuk Emas/Perak dari game selesai terakhir.
            $jumlahPesertaAwal=0;
            try{$qc=$pdo->prepare('SELECT COUNT(*) FROM hasil_drawing WHERE kelas_id=?');$qc->execute([$kelasId]);$jumlahPesertaAwal=(int)$qc->fetchColumn();}catch(Throwable $e){}
            if($jumlahPesertaAwal>0&&$jumlahPesertaAwal<=2&&!isset($game[14])){
                $done=[];foreach($game as $gg=>$rr){$oo=pmEmbuOutcome($rr);if(!empty($oo['valid'])&&!pmIsBye($oo['l']??''))$done[$gg]=$oo;}
                if($done){ksort($done);$f=end($done);return ['eligible'=>true,'complete'=>true,'reason'=>'double_elim_2_peserta','medals'=>[
                    ['data'=>['name'=>$f['w'],'kontingen'=>$f['wk']],'jenis'=>'Emas','peringkat'=>1],
                    ['data'=>['name'=>$f['l'],'kontingen'=>$f['lk']],'jenis'=>'Perak','peringkat'=>2]
                ]];}
            }

            $g13=$out(13);$g14=$out(14);if(empty($g13['valid'])||empty($g14['valid']))return ['eligible'=>true,'complete'=>false,'reason'=>'belum_sampai_final'];
            $bronze=['name'=>$g13['l'],'kontingen'=>$g13['lk']]; // EMBU: hanya satu Juara 3.
            if($g14['winner_side']==='merah')$final=$g14;else{$g15=$out(15);if(empty($g15['valid']))return ['eligible'=>true,'complete'=>false,'reason'=>'menunggu_reset_final_G15'];$final=$g15;}
            return ['eligible'=>true,'complete'=>true,'reason'=>'double_elim_selesai','medals'=>[
                ['data'=>['name'=>$final['w'],'kontingen'=>$final['wk']],'jenis'=>'Emas','peringkat'=>1],
                ['data'=>['name'=>$final['l'],'kontingen'=>$final['lk']],'jenis'=>'Perak','peringkat'=>2],
                ['data'=>$bronze,'jenis'=>'Perunggu','peringkat'=>3]
            ]];
        }

        if($isDirect){
            $expected=0;$rank=[];
            foreach($rows as $r){
                $a=trim((string)$r['atlet_merah']);$b=trim((string)$r['atlet_putih']);
                if($a===''||pmIsBye($a)||pmIsPlaceholder($a)||!pmIsBye($b))continue;
                $expected++;if(empty($r['hasil_id']))continue;
                $score=(float)($r['total_nilai_merah']??0);if($score<=0)$score=(float)($r['total_nilai']??0);
                $kont=trim((string)$r['kontingen_merah']);if($kont==='')$kont=pmKontingenSuffix($a);
                $detail=$r['detail_juri_merah']??$r['detail_juri']??'';
                $rank[]=[
                    'name'=>$a,'kontingen'=>$kont,'score'=>$score,
                    'tech'=>pmEmbuTech($detail,false),
                    'j1kt'=>pmEmbuJudge1KPlusT($detail),
                    'j1t'=>pmEmbuTech($detail,true),
                    'urutan'=>(int)$r['urutan']
                ];
            }
            if($expected<=0)return ['eligible'=>true,'complete'=>false,'reason'=>'peserta_final_langsung_tidak_terbaca'];
            if(count($rank)<$expected)return ['eligible'=>true,'complete'=>false,'reason'=>'masih_ada_peserta_belum_dinilai'];

            usort($rank,function($a,$b){
                foreach(['score','tech','j1kt','j1t'] as $k){
                    if(abs((float)$a[$k]-(float)$b[$k])>0.00001)return (float)$a[$k]<(float)$b[$k]?1:-1;
                }
                return $a['urutan']<=>$b['urutan'];
            });

            // Jika kandidat medali masih sama persis sampai T Juri 1, jangan tentukan
            // peringkat dari nomor urut. Wasit Utama harus memutuskan manual dengan
            // koreksi T Juri 1, lalu data disahkan ulang.
            $cekSama=function($x,$y){
                foreach(['score','tech','j1kt','j1t'] as $k)if(abs((float)$x[$k]-(float)$y[$k])>0.00001)return false;
                return true;
            };
            for($i=0;$i<min(3,count($rank)-1);$i++){
                if($cekSama($rank[$i],$rank[$i+1]))return ['eligible'=>true,'complete'=>false,'reason'=>'imbang_perlu_keputusan_wasit_utama'];
            }

            $m=[];
            if(isset($rank[0]))$m[]=['data'=>$rank[0],'jenis'=>'Emas','peringkat'=>1];
            if(isset($rank[1]))$m[]=['data'=>$rank[1],'jenis'=>'Perak','peringkat'=>2];
            if(isset($rank[2]))$m[]=['data'=>$rank[2],'jenis'=>'Perunggu','peringkat'=>3];
            return ['eligible'=>true,'complete'=>!empty($m),'reason'=>'final_langsung_selesai','medals'=>$m];
        }

        // Single elimination / bracket umum.
        $final=null;$third=null;$semis=[];$completed=[];foreach($game as $g=>$r){$o=pmEmbuOutcome($r);if(!empty($o['valid']))$completed[$g]=$o;$ket=strtoupper((string)$r['keterangan_partai']);if(preg_match('/(?:PEREBUTAN.*(?:JUARA|TEMPAT).?3|TEMPAT.?KETIGA|JUARA.?3|BRONZE|THIRD)/i',$ket)){if(!empty($o['valid']))$third=$o;}elseif(strpos($ket,'SEMIFINAL')!==false||strpos($ket,'SEMI FINAL')!==false){if(!empty($o['valid']))$semis[]=$o;}elseif(strpos($ket,'FINAL')!==false){if(!empty($o['valid']))$final=$o;}}
        if(!$final&&$completed){ksort($completed);$final=end($completed);}if(!$final||empty($final['valid']))return ['eligible'=>true,'complete'=>false,'reason'=>'final_belum_selesai'];
        $m=[['data'=>['name'=>$final['w'],'kontingen'=>$final['wk']],'jenis'=>'Emas','peringkat'=>1],['data'=>['name'=>$final['l'],'kontingen'=>$final['lk']],'jenis'=>'Perak','peringkat'=>2]];
        if($third&&!empty($third['valid']))$m[]=['data'=>['name'=>$third['w'],'kontingen'=>$third['wk']],'jenis'=>'Perunggu','peringkat'=>3];elseif(count($semis)===1)$m[]=['data'=>['name'=>$semis[0]['l'],'kontingen'=>$semis[0]['lk']],'jenis'=>'Perunggu','peringkat'=>3];elseif(count($semis)>=2)return ['eligible'=>true,'complete'=>false,'reason'=>'menunggu_perebutan_juara_3_embu'];
        return ['eligible'=>true,'complete'=>true,'reason'=>'single_elim_selesai','medals'=>$m];
    }
}
if (!function_exists('sinkronMedaliEmbuPrestasi')) {
    function sinkronMedaliEmbuPrestasi(PDO $pdo,int $kelasId): array {
        $c=hitungMedaliEmbuPrestasi($pdo,$kelasId);if(($c['reason']??'')==='bukan_embu'){$c['synced']=false;return $c;}if(!pmEnsurePerolehanMedali($pdo)){$c['synced']=false;$c['reason']='schema_perolehan_medali_tidak_kompatibel';return $c;}pmDeleteClassMedals($pdo,$kelasId);if(empty($c['eligible'])||empty($c['complete'])){$c['synced']=true;return $c;}foreach(($c['medals']??[]) as $it){if(!pmInsertMedal($pdo,$kelasId,$it['data'],$it['jenis'],(int)$it['peringkat'],'Embu')){pmDeleteClassMedals($pdo,$kelasId);$c['synced']=false;$c['reason']='gagal_menyimpan_medali_embu';return $c;}}$c['synced']=true;return $c;
    }
}

if (!function_exists('sinkronSemuaMedaliRandoriDouble')) {
    function sinkronSemuaMedaliRandoriDouble(PDO $pdo): array {$o=['checked'=>0,'complete'=>0,'synced'=>0,'errors'=>[]];try{$st=$pdo->query("SELECT id FROM master_kelas WHERE LOWER(TRIM(jenis_lomba))='randori'");foreach($st->fetchAll(PDO::FETCH_COLUMN) as $id){$id=(int)$id;$o['checked']++;$r=sinkronMedaliRandoriDouble($pdo,$id);if(!empty($r['complete']))$o['complete']++;if(!empty($r['synced']))$o['synced']++;if(empty($r['synced'])&&!in_array(($r['reason']??''),['bukan_double_elimination','bukan_randori'],true))$o['errors'][$id]=$r['reason']??'unknown';}}catch(Throwable $e){$o['errors']['global']=$e->getMessage();}return $o;}
}
if (!function_exists('sinkronSemuaMedaliEmbuPrestasi')) {
    function sinkronSemuaMedaliEmbuPrestasi(PDO $pdo): array {$o=['checked'=>0,'complete'=>0,'synced'=>0,'errors'=>[]];try{$st=$pdo->query("SELECT id FROM master_kelas WHERE LOWER(TRIM(jenis_lomba))='embu'");foreach($st->fetchAll(PDO::FETCH_COLUMN) as $id){$id=(int)$id;$o['checked']++;$r=sinkronMedaliEmbuPrestasi($pdo,$id);if(!empty($r['complete']))$o['complete']++;if(!empty($r['synced']))$o['synced']++;if(empty($r['synced']))$o['errors'][$id]=$r['reason']??'unknown';}}catch(Throwable $e){$o['errors']['global']=$e->getMessage();}return $o;}
}
if (!function_exists('sinkronSemuaMedaliPrestasi')) {
    function sinkronSemuaMedaliPrestasi(PDO $pdo): array { return ['randori'=>sinkronSemuaMedaliRandoriDouble($pdo),'embu'=>sinkronSemuaMedaliEmbuPrestasi($pdo)]; }
}

// Endpoint lama tetap dipertahankan.
$pmDirect=isset($_SERVER['SCRIPT_FILENAME'])&&realpath((string)$_SERVER['SCRIPT_FILENAME'])===realpath(__FILE__);
if($pmDirect&&$_SERVER['REQUEST_METHOD']==='POST'){
    $kelasId=(int)($_POST['kelas_id']??0);
    try{
        if($kelasId<=0)throw new Exception('Kelas pertandingan tidak valid.');$st=$pdo->prepare('SELECT jenis_lomba FROM master_kelas WHERE id=?');$st->execute([$kelasId]);$jenis=strtolower(trim((string)$st->fetchColumn()));
        $r=$jenis==='randori'?sinkronMedaliRandoriDouble($pdo,$kelasId):sinkronMedaliEmbuPrestasi($pdo,$kelasId);
        if(empty($r['synced']))throw new Exception('Perolehan medali belum dapat disinkronkan: '.($r['reason']??'unknown'));
        $_SESSION['sukses']='Hasil pertandingan dan medali berhasil disahkan!';header('Location: drawing_bagan.php?kelas_id='.$kelasId);exit;
    }catch(Throwable $e){http_response_code(500);die('Gagal memproses medali: '.htmlspecialchars($e->getMessage(),ENT_QUOTES,'UTF-8'));}
}
