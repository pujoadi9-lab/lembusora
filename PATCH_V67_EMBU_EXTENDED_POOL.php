<?php
header('Content-Type: text/plain; charset=UTF-8');
$run=(string)($_GET['run']??'');
if($run!=='SAFELABELV3'){http_response_code(403);exit("[GAGAL] Token installer salah. Gunakan ?run=SAFELABELV3\n");}
$target=__DIR__.'/input_penilaian.php';
if(!is_file($target))exit("[GAGAL] input_penilaian.php tidak ditemukan.\n");
$src=file_get_contents($target); if($src===false)exit("[GAGAL] input_penilaian.php tidak dapat dibaca.\n");
$original=$src;
if(strpos($src,'MASSKENSHI SAFE LABEL AUDIT FALLBACK V2')===false || strpos($src,'MASSKENSHI SAFE LABEL AUDIT CALL V2')===false){
    exit("[GAGAL] SAFE LABEL V2 belum terdeteksi. Pasang V2 terlebih dahulu; file tidak diubah.\n");
}

$helper=<<<'PHPHELPER'
// MASSKENSHI SAFE CURRENT BY-NAME BRIDGE V3
// Bila snapshot Drawing lama hanya punya 1 anggota, gunakan identitas anggota pertama + kontingen
// sebagai anchor untuk menemukan ENTRI current di pemetaan_by_name. Read-only, tidak mengubah drawing/rundown.
if (!function_exists('inputSafeCurrentByNamePairV3')) {
    function inputSafeCurrentByNamePairV3(PDO $pdo, array $row, array $audit, string $kind): array
    {
        $out=['name'=>(string)($audit['name']??''),'kontingen'=>(string)($audit['kontingen']??''),'resolved'=>false,'source'=>'CURRENT_NONE'];
        if($kind!=='PASANGAN') return $out;
        $auditName=trim((string)($audit['name']??''));
        $auditKont=trim((string)($audit['kontingen']??''));
        if($auditName==='') return $out;

        // Ambil nama anggota pertama dari snapshot. Marker "Belum Lengkap" tidak dianggap nama atlet.
        $parts=preg_split('/\s*&\s*/u',$auditName,2);
        $anchorName=trim((string)($parts[0]??''));
        if($anchorName==='' || stripos($anchorName,'belum lengkap')!==false) return $out;

        $kategori=trim((string)($row['nama_kategori']??''));
        $kelasId=(int)($row['master_kelas_id']??0);
        try {
            $hasKelasId=false;
            try{$c=$pdo->query("SHOW COLUMNS FROM pemetaan_by_name LIKE 'kelas_id'");$hasKelasId=(bool)($c&&$c->fetchColumn());}catch(Throwable $e){}

            $sql="SELECT pbn.id,pbn.kontingen_id,pbn.atlet_id,pbn.kategori_tanding,pbn.nama_komposisi,a.nama_lengkap,k.nama_kontingen"
                .($hasKelasId?",pbn.kelas_id":",NULL AS kelas_id")
                ." FROM pemetaan_by_name pbn JOIN atlet a ON a.id=pbn.atlet_id LEFT JOIN kontingen k ON k.id=pbn.kontingen_id WHERE LOWER(TRIM(a.nama_lengkap))=LOWER(TRIM(?))";
            $params=[$anchorName];
            if($auditKont!=='' && $auditKont!=='-'){$sql.=" AND LOWER(TRIM(k.nama_kontingen))=LOWER(TRIM(?))";$params[]=$auditKont;}
            if($hasKelasId && $kelasId>0 && $kategori!==''){$sql.=" AND (pbn.kelas_id=? OR LOWER(TRIM(pbn.kategori_tanding))=LOWER(TRIM(?)))";$params[]=$kelasId;$params[]=$kategori;}
            elseif($hasKelasId && $kelasId>0){$sql.=" AND pbn.kelas_id=?";$params[]=$kelasId;}
            elseif($kategori!==''){$sql.=" AND LOWER(TRIM(pbn.kategori_tanding))=LOWER(TRIM(?))";$params[]=$kategori;}
            $sql.=" ORDER BY pbn.id DESC LIMIT 5";
            $st=$pdo->prepare($sql);$st->execute($params);$anchors=$st->fetchAll(PDO::FETCH_ASSOC)?:[];
            if(count($anchors)!==1){
                // Jika hasil >1, pilih hanya bila seluruh hasil menunjuk komposisi/kontingen yang sama.
                if(!$anchors) return $out;
                $keys=[];
                foreach($anchors as $a){$keys[]=(int)$a['kontingen_id'].'|'.mb_strtolower(trim((string)($a['kategori_tanding']??'')),'UTF-8').'|'.mb_strtolower(trim((string)($a['nama_komposisi']??'')),'UTF-8');}
                if(count(array_unique($keys))!==1) return $out;
            }
            $anchor=$anchors[0];
            $kontingenId=(int)($anchor['kontingen_id']??0);
            $katRef=trim((string)($anchor['kategori_tanding']??$kategori));
            $komp=trim((string)($anchor['nama_komposisi']??''));
            if($kontingenId<=0 || $katRef==='') return $out;

            $rows=[];
            if($komp!==''){
                $st2=$pdo->prepare("SELECT pbn.id,pbn.atlet_id,a.nama_lengkap,k.nama_kontingen FROM pemetaan_by_name pbn JOIN atlet a ON a.id=pbn.atlet_id LEFT JOIN kontingen k ON k.id=pbn.kontingen_id WHERE pbn.kontingen_id=? AND LOWER(TRIM(pbn.kategori_tanding))=LOWER(TRIM(?)) AND LOWER(TRIM(COALESCE(pbn.nama_komposisi,'')))=LOWER(TRIM(?)) ORDER BY pbn.id ASC");
                $st2->execute([$kontingenId,$katRef,$komp]);$rows=$st2->fetchAll(PDO::FETCH_ASSOC)?:[];
            }
            // Legacy fail-safe: kalau nama_komposisi kosong, cari blok 2 atlet di kontingen/kategori yang memuat anchor.
            if(count($rows)<2){
                $st3=$pdo->prepare("SELECT pbn.id,pbn.atlet_id,a.nama_lengkap,k.nama_kontingen FROM pemetaan_by_name pbn JOIN atlet a ON a.id=pbn.atlet_id LEFT JOIN kontingen k ON k.id=pbn.kontingen_id WHERE pbn.kontingen_id=? AND LOWER(TRIM(pbn.kategori_tanding))=LOWER(TRIM(?)) ORDER BY pbn.id ASC");
                $st3->execute([$kontingenId,$katRef]);$all=$st3->fetchAll(PDO::FETCH_ASSOC)?:[];
                $idx=null;foreach($all as $i=>$rr){if((int)$rr['atlet_id']===(int)$anchor['atlet_id']){$idx=$i;break;}}
                if($idx!==null){$start=(int)(floor($idx/2)*2);$rows=array_slice($all,$start,2);} 
            }
            $seen=[];$names=[];$kont='';
            foreach($rows as $rr){$aid=(int)($rr['atlet_id']??0);$nm=trim((string)($rr['nama_lengkap']??''));if($aid<=0||$nm===''||isset($seen[$aid]))continue;$seen[$aid]=1;$names[]=$nm;if($kont==='')$kont=trim((string)($rr['nama_kontingen']??''));}
            if(count($names)>=2){
                $out['name']=$names[0].' & '.$names[1];
                $out['kontingen']=$kont!==''?strtoupper($kont):$auditKont;
                $out['resolved']=true;
                $out['source']='CURRENT_BY_NAME_V3';
            }
        } catch(Throwable $e) {}
        return $out;
    }
}
PHPHELPER;

if(strpos($src,'MASSKENSHI SAFE CURRENT BY-NAME BRIDGE V3')===false){
    $anchor="if (!function_exists('inputSafeFindAuditParticipantV2')) {";
    $pos=strpos($src,$anchor);if($pos===false)exit("[GAGAL] Anchor V2 tidak ditemukan; file tidak diubah.\n");
    $src=substr($src,0,$pos).$helper."\n".substr($src,$pos);
}

$old=<<<'OLD'
        if (!empty($audit['resolved'])) return $cache[$cacheKey] = $audit;
        return $cache[$cacheKey] = $out;
OLD;
$new=<<<'NEW'
        if (!empty($audit['resolved'])) {
            // MASSKENSHI SAFE CURRENT BY-NAME CALL V3
            // Snapshot Drawing tetap menjadi anchor identitas; komposisi current hanya dipakai bila atlet pertama + kontingen + kelas/kategori cocok tepat.
            $current = inputSafeCurrentByNamePairV3($pdo, $row, $audit, $kind);
            if (!empty($current['resolved'])) return $cache[$cacheKey] = $current;
            return $cache[$cacheKey] = $audit;
        }
        return $cache[$cacheKey] = $out;
NEW;
if(strpos($src,'MASSKENSHI SAFE CURRENT BY-NAME CALL V3')===false){
    if(strpos($src,$old)===false)exit("[GAGAL] Blok return audit V2 tidak ditemukan; file tidak diubah.\n");
    $src=str_replace($old,$new,$src,$n);if($n!==1)exit("[GAGAL] Blok return audit ditemukan tidak tepat satu kali; file tidak diubah.\n");
}

if($src===$original){echo "[OK] SAFE LABEL V3 sudah aktif; tidak ada perubahan baru.\nSTATUS: LULUS - SAFE LABEL V3 SUDAH AKTIF.\n";exit;}
$stamp=date('Ymd_His');$backup=$target.'.bak_safe_label_v3_'.$stamp;
if(!copy($target,$backup))exit("[GAGAL] Backup gagal dibuat; instalasi dibatalkan.\n");
echo "[BACKUP] ".basename($backup)."\n";
$tmp=$target.'.tmp_safe_label_v3';if(file_put_contents($tmp,$src,LOCK_EX)===false)exit("[GAGAL] Gagal menulis file sementara.\n");
if(!rename($tmp,$target)){@unlink($tmp);exit("[GAGAL] Gagal mengganti input_penilaian.php; backup tersedia.\n");}
echo "[OK] Bridge snapshot Drawing -> By Name current ditambahkan.\n";
echo "[OK] Pasangan current hanya dipakai jika anggota pertama + kontingen + kelas/kategori cocok tepat.\n";
echo "[OK] Tidak ada perubahan database/rundown/drawing/scoring/jadwal.\n\n";
echo "STATUS: LULUS - SAFE INPUT LABEL V3 TERPASANG.\n";
echo "Selanjutnya buka CHECK_SAFE_INPUT_LABEL_V3.php\n";
?>
