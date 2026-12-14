<?php
// URUTAN MAIN V20 - KONTINGEN PESERTA LOLOS (DISPLAY ONLY)
// URUTAN MAIN V19 SYNC STATUS PANITERA
// - Polling grouped-card tidak lagi bergantung pada <tr> lama.
// - Status DONE/SKIPPED/ACTIVE mengikuti panitera_assignment_state.
// - Menggunakan api_urutanmain_official.php?scope=panitera agar seluruh rundown Court terbaca.

// URUTAN MAIN V18 DRAWING AUTHORITATIVE FULL AUDIT
// - Randori Pool: GAME visual mengikuti Drawing V72/V75.1, reset dari 1 per Pool.
// - Crossover: QF/Semifinal/Grand Final dipertahankan lengkap.
// - Embu Pool: dikelompokkan per kelas+Pool, bukan Game per peserta.
// - Embu non-pool/final: label Game/Final dipertahankan.
// - Pemanggilan Panitera ikut hilang/bergeser otomatis saat partai selesai tanpa refresh.
// - Nama current/next pada panel pemanggilan ikut diperbarui oleh polling API.
// Embu Pool dikelompokkan per kelas+pool, bukan dipecah per Game peserta.

// URUTAN MAIN V17 PANITERA GROUPED CALL
// Pengelompokan bacaan Panitera mengikuti urutan main tanpa mengacak rundown.

// URUTAN MAIN V16 GAME X CONSISTENT
// Pool Embu/Randori selalu menampilkan Game X lokal; nomor tidak berubah saat baris selesai disembunyikan.

// urutanmain_official.php
// Portal publik/read-only untuk Manager Official memantau urutan main per Court.
// TIDAK memakai login/password dan TIDAK melakukan INSERT/UPDATE/DELETE.
// URUTAN MAIN V15: sinkron display Drawing V72 + antrian selesai otomatis hilang/naik.

require_once __DIR__ . '/config.php';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

$system_errors = [];

function courtCodeOfficial(int $id): string {
    return chr(64 + max(1, min(26, $id)));
}

function getNamaAtletOfficial($teks): string {
    return trim((string)($teks ?? ''));
}


// URUTAN OPERASIONAL V8 — resolver peserta mengikuti source authoritative Drawing V58.
function opPlaceholder(string $value): array {
    if (preg_match('/\b(PASANGAN|PESERTA|ATLET|REGU)\s*#\s*(\d+)\b/i', trim($value), $m)) {
        return ['type'=>strtoupper($m[1]),'id'=>(int)$m[2]];
    }
    return ['type'=>'','id'=>0];
}

function opResolvePair(PDO $pdo, int $kelasId, string $raw): array {
    $ph=opPlaceholder($raw); $id=(int)($ph['id']??0);
    if ($id<=0 || ($ph['type']??'')!=='PASANGAN') return [];

    // 1) Sumber utama V58: pendaftaran_atlet.id
    try {
        $st=$pdo->prepare("SELECT pa.id AS pa_id,COALESCE(pa.kelas_id,0) AS kelas_id,COALESCE(pa.nama_kategori,'') AS nama_kategori,
                                  a.id AS atlet_id,a.nama_lengkap,a.kontingen_id,k.nama_kontingen
                           FROM pendaftaran_atlet pa JOIN atlet a ON a.id=pa.atlet_id
                           LEFT JOIN kontingen k ON k.id=a.kontingen_id WHERE pa.id=? LIMIT 1");
        $st->execute([$id]); $seed=$st->fetch(PDO::FETCH_ASSOC)?:null;
        if ($seed) {
            $cid=(int)($seed['kontingen_id']??0); $paClass=(int)($seed['kelas_id']??0); $kat=trim((string)($seed['nama_kategori']??''));
            $rows=[];
            if ($cid>0 && $paClass>0) {
                $q=$pdo->prepare("SELECT pa.id AS pid,a.nama_lengkap FROM pendaftaran_atlet pa JOIN atlet a ON a.id=pa.atlet_id WHERE pa.kelas_id=? AND a.kontingen_id=? ORDER BY pa.id ASC");
                $q->execute([$paClass,$cid]); $rows=$q->fetchAll(PDO::FETCH_ASSOC)?:[];
            } elseif ($cid>0 && $kat!=='') {
                $q=$pdo->prepare("SELECT pa.id AS pid,a.nama_lengkap FROM pendaftaran_atlet pa JOIN atlet a ON a.id=pa.atlet_id WHERE LOWER(TRIM(COALESCE(pa.nama_kategori,'')))=LOWER(TRIM(?)) AND a.kontingen_id=? ORDER BY pa.id ASC");
                $q->execute([$kat,$cid]); $rows=$q->fetchAll(PDO::FETCH_ASSOC)?:[];
            }
            $ix=-1; foreach($rows as $i=>$r) if((int)($r['pid']??0)===$id){$ix=$i;break;}
            if($ix>=0){$start=intdiv($ix,2)*2;$a=$rows[$start]??null;$b=$rows[$start+1]??null;if($a){$name=trim((string)$a['nama_lengkap']);if($b&&trim((string)$b['nama_lengkap'])!=='')$name.=' & '.trim((string)$b['nama_lengkap']);if($name!=='')return ['name'=>$name,'kontingen'=>trim((string)($seed['nama_kontingen']??''))];}}
        }
    } catch(Throwable $e) {}

    // 2) Fallback data lama: pemetaan_by_name.id
    try {
        $st=$pdo->prepare("SELECT pbn.id AS pbn_id,pbn.kategori_tanding,a.kontingen_id,a.nama_lengkap,k.nama_kontingen
                           FROM pemetaan_by_name pbn JOIN atlet a ON a.id=pbn.atlet_id
                           LEFT JOIN kontingen k ON k.id=a.kontingen_id WHERE pbn.id=? LIMIT 1");
        $st->execute([$id]); $seed=$st->fetch(PDO::FETCH_ASSOC)?:null;
        if($seed){$cid=(int)($seed['kontingen_id']??0);$kat=trim((string)($seed['kategori_tanding']??''));$q=$pdo->prepare("SELECT pbn.id AS pid,a.nama_lengkap FROM pemetaan_by_name pbn JOIN atlet a ON a.id=pbn.atlet_id WHERE a.kontingen_id=? AND LOWER(TRIM(pbn.kategori_tanding))=LOWER(TRIM(?)) ORDER BY pbn.id ASC");$q->execute([$cid,$kat]);$rows=$q->fetchAll(PDO::FETCH_ASSOC)?:[];$ix=-1;foreach($rows as $i=>$r)if((int)($r['pid']??0)===$id){$ix=$i;break;}if($ix>=0){$start=intdiv($ix,2)*2;$a=$rows[$start]??null;$b=$rows[$start+1]??null;if($a){$name=trim((string)$a['nama_lengkap']);if($b&&trim((string)$b['nama_lengkap'])!=='')$name.=' & '.trim((string)$b['nama_lengkap']);if($name!=='')return ['name'=>$name,'kontingen'=>trim((string)($seed['nama_kontingen']??''))];}}}
    } catch(Throwable $e) {}
    return [];
}

function opResolveName(PDO $pdo, array $row, string $raw, string $kont=''): string {
    $ph=opPlaceholder($raw);
    if (($ph['type']??'')==='PASANGAN') {
        $r=opResolvePair($pdo,(int)($row['master_kelas_id']??0),$raw);
        if($r) return (string)$r['name'];
    }
    return trim($raw)!=='' ? trim($raw) : '-';
}


// OPV9 BERPASANGAN V9 — tampilkan dua atlet untuk kelas Embu Berpasangan.
function opV9IsPairCategory(array $row): bool {
    $k = function_exists('mb_strtolower') ? mb_strtolower(trim((string)($row['nama_kategori'] ?? '')), 'UTF-8') : strtolower(trim((string)($row['nama_kategori'] ?? '')));
    return (strpos($k, 'berpasangan') !== false || strpos($k, 'pasangan') !== false) && strpos($k, 'beregu') === false;
}

function opV9CleanAthleteName(string $name): string {
    $name = preg_replace('/\s*\([^)]*\)\s*$/u', '', trim($name)) ?? trim($name);
    return preg_replace('/\s+/u', ' ', $name) ?? $name;
}

function opV9DirectDrawingPair(PDO $pdo, array $row, string $raw): string {
    if (!preg_match('/\bPASANGAN\s*#\s*(\d+)\b/i', $raw, $m)) return '';
    $id=(int)$m[1]; $kelasId=(int)($row['master_kelas_id'] ?? 0);
    if($id<=0 || $kelasId<=0) return '';
    try {
        $st=$pdo->prepare("SELECT peserta_id,atlet_2_id FROM hasil_drawing WHERE kelas_id=? AND (id=? OR peserta_id=?) ORDER BY (id=?) DESC,id ASC LIMIT 1");
        $st->execute([$kelasId,$id,$id,$id]);
        $hd=$st->fetch(PDO::FETCH_ASSOC)?:null;
        if($hd) {
            $pid=(int)($hd['peserta_id']??0); $a2=(int)($hd['atlet_2_id']??0); $a1=0;
            foreach ([
                "SELECT atlet_id FROM pendaftaran_atlet WHERE id=? LIMIT 1",
                "SELECT atlet_id FROM pemetaan_by_name WHERE id=? LIMIT 1"
            ] as $sql) {
                if($a1>0) break;
                try { $q=$pdo->prepare($sql); $q->execute([$pid]); $a1=(int)($q->fetchColumn()?:0); } catch(Throwable $e) {}
            }
            if($a1<=0) $a1=$pid;
            $names=[];
            foreach ([$a1,$a2] as $aid) {
                if($aid<=0) continue;
                try { $q=$pdo->prepare("SELECT nama_lengkap FROM atlet WHERE id=? LIMIT 1"); $q->execute([$aid]); $n=trim((string)($q->fetchColumn()?:'')); if($n!==''&&!in_array($n,$names,true))$names[]=$n; } catch(Throwable $e) {}
            }
            if(count($names)>=2) return implode(' & ',array_slice($names,0,2));
        }
    } catch(Throwable $e) {}
    return '';
}


// OPV10 — sumber pasangan authoritative: hasil_drawing.peserta_id + atlet_2_id.
// Mendukung raw berupa PASANGAN #ID maupun nama atlet pertama yang sudah terlanjur tersimpan di rundown.
function opV10DrawingPair(PDO $pdo, array $row, string $raw): string {
    if (!opV9IsPairCategory($row)) return '';
    $kelasId=(int)($row['master_kelas_id'] ?? 0);
    if($kelasId<=0) return '';
    $rawClean=opV9CleanAthleteName(trim($raw));
    $placeholderId=0;
    if(preg_match('/\b(?:PASANGAN|PESERTA|ATLET)\s*#\s*(\d+)\b/i',$raw,$m)) $placeholderId=(int)$m[1];
    try {
        $st=$pdo->prepare("SELECT hd.id,hd.peserta_id,hd.atlet_2_id,
                                  apa.id AS pa_atlet_id,apa.nama_lengkap AS pa_nama,
                                  apb.id AS pbn_atlet_id,apb.nama_lengkap AS pbn_nama,
                                  aid.id AS direct_atlet_id,aid.nama_lengkap AS direct_nama,
                                  a2.nama_lengkap AS nama_2
                           FROM hasil_drawing hd
                           LEFT JOIN pendaftaran_atlet pa ON pa.id=hd.peserta_id
                           LEFT JOIN atlet apa ON apa.id=pa.atlet_id
                           LEFT JOIN pemetaan_by_name pbn ON pbn.id=hd.peserta_id
                           LEFT JOIN atlet apb ON apb.id=pbn.atlet_id
                           LEFT JOIN atlet aid ON aid.id=hd.peserta_id
                           LEFT JOIN atlet a2 ON a2.id=hd.atlet_2_id
                           WHERE hd.kelas_id=?
                           ORDER BY hd.nomor_undian ASC,hd.id ASC");
        $st->execute([$kelasId]);
        foreach($st->fetchAll(PDO::FETCH_ASSOC)?:[] as $hd) {
            $first='';
            foreach(['pa_nama','pbn_nama','direct_nama'] as $f) {
                $v=trim((string)($hd[$f]??'')); if($v!==''){$first=$v;break;}
            }
            $match=false;
            if($placeholderId>0 && ($placeholderId===(int)($hd['id']??0) || $placeholderId===(int)($hd['peserta_id']??0))) $match=true;
            if(!$match && $rawClean!=='' && !preg_match('/^(?:Pemenang|Kalah|Loser)\s+G-/i',$rawClean)) {
                $a=opV9CleanAthleteName($first);
                if($a!=='' && strcasecmp($a,$rawClean)===0) $match=true;
            }
            if(!$match) continue;
            $n1=trim($first); $n2=trim((string)($hd['nama_2']??''));
            if($n1!=='' && $n2!=='' && strcasecmp($n1,$n2)!==0) return $n1.' & '.$n2;
        }
    } catch(Throwable $e) {}
    return '';
}

// V11 EXACT DRAWING PAIR RESOLVER
// Meniru algoritma drawing_bagan V58: sumber utama pendaftaran_atlet, fallback pemetaan_by_name,
// group per kontingen lalu pasangan dua-dua sesuai urutan sumber Drawing.
function opV11PairData(PDO $pdo, array $row, string $raw): array {
    $kategori = trim((string)($row['nama_kategori'] ?? ''));
    $kelasId = (int)($row['master_kelas_id'] ?? 0);
    $k = function_exists('mb_strtolower') ? mb_strtolower($kategori,'UTF-8') : strtolower($kategori);
    if ($kelasId <= 0 || (strpos($k,'berpasangan')===false && strpos($k,'pasangan')===false) || strpos($k,'beregu')!==false) return [];

    $raw0 = trim($raw);
    $rawClean = preg_replace('/\\s*\\([^)]*\\)\\s*$/u','',$raw0) ?? $raw0;
    $rawClean = preg_replace('/\\s+/u',' ',trim($rawClean)) ?? trim($rawClean);
    $placeholderId = 0;
    if (preg_match('/\\b(?:PASANGAN|PESERTA|ATLET)\\s*#\\s*(\\d+)\\b/i',$raw0,$m)) $placeholderId=(int)$m[1];

    // peserta_id resmi dari hasil drawing bila raw/placeholder dapat dipetakan.
    $drawingPid = 0;
    try {
        $st=$pdo->prepare("SELECT id,peserta_id FROM hasil_drawing WHERE kelas_id=? ORDER BY nomor_undian ASC,id ASC");
        $st->execute([$kelasId]);
        foreach($st->fetchAll(PDO::FETCH_ASSOC)?:[] as $hd){
            $pid=(int)($hd['peserta_id']??0);
            if($placeholderId>0 && ($placeholderId===(int)($hd['id']??0) || $placeholderId===$pid)){ $drawingPid=$pid; break; }
            if($rawClean!=='' && $drawingPid===0){
                foreach ([
                    "SELECT a.nama_lengkap FROM pendaftaran_atlet x JOIN atlet a ON a.id=x.atlet_id WHERE x.id=? LIMIT 1",
                    "SELECT a.nama_lengkap FROM pemetaan_by_name x JOIN atlet a ON a.id=x.atlet_id WHERE x.id=? LIMIT 1",
                    "SELECT nama_lengkap FROM atlet WHERE id=? LIMIT 1"
                ] as $sql){
                    try { $q=$pdo->prepare($sql);$q->execute([$pid]);$n=trim((string)($q->fetchColumn()?:'')); if($n!=='' && strcasecmp($n,$rawClean)===0){$drawingPid=$pid;break 2;} } catch(Throwable $e) {}
                }
            }
        }
    } catch(Throwable $e) {}

    $sources = ['pa','pbn'];
    foreach ($sources as $src) {
        try {
            if ($src==='pa') {
                $sql="SELECT pa.id AS mapping_id,COALESCE(pa.kelas_id,0) AS kelas_id,COALESCE(pa.nama_kategori,'') AS kategori_tanding,
                             pa.atlet_id,a.kontingen_id,a.nama_lengkap,a.foto_atlet,k.nama_kontingen,k.logo_kontingen
                      FROM pendaftaran_atlet pa
                      JOIN atlet a ON a.id=pa.atlet_id
                      LEFT JOIN kontingen k ON k.id=a.kontingen_id
                      WHERE pa.atlet_id IS NOT NULL AND pa.atlet_id>0
                        AND (pa.kelas_id=? OR LOWER(TRIM(COALESCE(pa.nama_kategori,'')))=LOWER(TRIM(?)))
                      ORDER BY k.nama_kontingen ASC,a.nama_lengkap ASC,pa.id ASC";
                $q=$pdo->prepare($sql); $q->execute([$kelasId,$kategori]);
            } else {
                $sql="SELECT pbn.id AS mapping_id,COALESCE(pbn.kelas_id,0) AS kelas_id,COALESCE(pbn.kategori_tanding,'') AS kategori_tanding,
                             pbn.atlet_id,COALESCE(NULLIF(pbn.kontingen_id,0),a.kontingen_id) AS kontingen_id,
                             a.nama_lengkap,a.foto_atlet,k.nama_kontingen,k.logo_kontingen
                      FROM pemetaan_by_name pbn
                      JOIN atlet a ON a.id=pbn.atlet_id
                      LEFT JOIN kontingen k ON k.id=COALESCE(NULLIF(pbn.kontingen_id,0),a.kontingen_id)
                      WHERE pbn.atlet_id IS NOT NULL AND pbn.atlet_id>0
                        AND (COALESCE(pbn.kelas_id,0)=? OR LOWER(TRIM(COALESCE(pbn.kategori_tanding,'')))=LOWER(TRIM(?)))
                      ORDER BY k.nama_kontingen ASC,pbn.id ASC";
                $q=$pdo->prepare($sql); $q->execute([$kelasId,$kategori]);
            }
            $rows=$q->fetchAll(PDO::FETCH_ASSOC)?:[];
            if(!$rows) continue;

            // de-duplicate atlet seperti drawingLoadMappingRowsV58.
            $seen=[];$uniq=[];
            foreach($rows as $r){$aid=(int)($r['atlet_id']??0);if($aid<=0||isset($seen[$aid]))continue;$seen[$aid]=1;$uniq[]=$r;}
            if(!$uniq) continue;

            $groups=[];
            foreach($uniq as $r){$cid=(int)($r['kontingen_id']??0);$cn=trim((string)($r['nama_kontingen']??''));$gk=$cid>0?'ID'.$cid:'N'.strtoupper($cn);$groups[$gk][]=$r;}

            foreach($groups as $gr){
                for($i=0;$i<count($gr);$i+=2){
                    $a=$gr[$i]??null; $b=$gr[$i+1]??null; if(!$a) continue;
                    $mapId=(int)($a['mapping_id']??0);
                    $n1=trim((string)($a['nama_lengkap']??'')); $n2=trim((string)($b['nama_lengkap']??''));
                    $match=false;
                    if($drawingPid>0 && $mapId===$drawingPid) $match=true;
                    if(!$match && $placeholderId>0 && $mapId===$placeholderId) $match=true;
                    if(!$match && $rawClean!=='' && ($n1!=='' && strcasecmp($n1,$rawClean)===0 || $n2!=='' && strcasecmp($n2,$rawClean)===0)) $match=true;
                    if(!$match) continue;

                    // pertahankan atlet yang sedang disebut rundown sebagai nama pertama bila diketahui.
                    if($rawClean!=='' && $n2!=='' && strcasecmp($n2,$rawClean)===0){$tmp=$a;$a=$b;$b=$tmp;$n1=trim((string)$a['nama_lengkap']);$n2=trim((string)$b['nama_lengkap']);}
                    $name=$n1; if($n2!=='') $name .= ' & '.$n2;
                    return [
                        'name'=>$name,
                        'name_1'=>$n1,
                        'name_2'=>$n2,
                        'kontingen'=>trim((string)($a['nama_kontingen']??$b['nama_kontingen']??'')),
                        'foto_1'=>trim((string)($a['foto_atlet']??'')),
                        'foto_2'=>trim((string)($b['foto_atlet']??'')),
                        'logo'=>trim((string)($a['logo_kontingen']??$b['logo_kontingen']??'')),
                        'source'=>$src
                    ];
                }
            }
            // Sama seperti Drawing: bila sumber utama pendaftaran menemukan data kelas, jangan campur dengan fallback.
            if($src==='pa' && $uniq) break;
        } catch(Throwable $e) {}
    }
    return [];
}


// OP V12 — resolver Embu Berpasangan mengikuti pola layar_tv.php yang terbukti bekerja.
function opV12TvPairData(PDO $pdo, array $row, string $raw, string $kontingen=''): array {
    $kategori = trim((string)($row['nama_kategori'] ?? ''));
    $kLower = function_exists('mb_strtolower') ? mb_strtolower($kategori,'UTF-8') : strtolower($kategori);
    if ((strpos($kLower,'berpasangan')===false && strpos($kLower,'pasangan')===false) || strpos($kLower,'beregu')!==false) return [];

    $norm = static function(string $v): string {
        $v = function_exists('mb_strtolower') ? mb_strtolower(trim($v),'UTF-8') : strtolower(trim($v));
        $v = preg_replace('/\\s+/u',' ',$v) ?? $v;
        return preg_replace('/[^\\p{L}\\p{N}]+/u','',$v) ?? $v;
    };
    $clean = static function(string $v): string {
        $v = preg_replace('/\\s*\\([^)]*\\)\\s*$/u','',trim($v)) ?? trim($v);
        $parts = preg_split('/\\s*(?:\\/|,|&|\\bdan\\b)\\s*/iu',$v,-1,PREG_SPLIT_NO_EMPTY);
        return trim((string)($parts[0] ?? $v));
    };

    $raw0 = trim($raw);
    $firstName = $clean($raw0);
    $kontId = 0; $kontName = trim($kontingen); $logo='';

    // 1) Kontingen dari kolom rundown.
    if ($kontName!=='' && $kontName!=='-') {
        try {
            $q=$pdo->prepare("SELECT id,nama_kontingen,logo_kontingen FROM kontingen WHERE LOWER(TRIM(nama_kontingen))=LOWER(TRIM(?)) LIMIT 1");
            $q->execute([$kontName]); if($r=$q->fetch(PDO::FETCH_ASSOC)){ $kontId=(int)$r['id'];$kontName=trim((string)$r['nama_kontingen']);$logo=trim((string)($r['logo_kontingen']??'')); }
        } catch(Throwable $e) {}
    }

    // 2) Placeholder dapat menunjukkan pendaftaran_atlet / pemetaan_by_name.
    if ($kontId<=0 && preg_match('/\\b(?:PASANGAN|PESERTA|ATLET)\\s*#\\s*(\\d+)\\b/i',$raw0,$m)) {
        $rid=(int)$m[1];
        foreach ([
            "SELECT a.nama_lengkap,a.kontingen_id,k.nama_kontingen,k.logo_kontingen FROM pendaftaran_atlet x JOIN atlet a ON a.id=x.atlet_id LEFT JOIN kontingen k ON k.id=a.kontingen_id WHERE x.id=? LIMIT 1",
            "SELECT a.nama_lengkap,a.kontingen_id,k.nama_kontingen,k.logo_kontingen FROM pemetaan_by_name x JOIN atlet a ON a.id=x.atlet_id LEFT JOIN kontingen k ON k.id=a.kontingen_id WHERE x.id=? LIMIT 1"
        ] as $sql) {
            try { $q=$pdo->prepare($sql);$q->execute([$rid]);if($r=$q->fetch(PDO::FETCH_ASSOC)){ $firstName=trim((string)$r['nama_lengkap']);$kontId=(int)$r['kontingen_id'];$kontName=trim((string)($r['nama_kontingen']??''));$logo=trim((string)($r['logo_kontingen']??'')); break; } } catch(Throwable $e) {}
        }
    }

    // 3) Sama seperti layar TV: jika nama adalah atlet, temukan kontingen dari atlet pertama.
    if ($kontId<=0 && $firstName!=='' && $firstName!=='-') {
        try {
            $q=$pdo->prepare("SELECT a.kontingen_id,k.nama_kontingen,k.logo_kontingen FROM atlet a JOIN kontingen k ON k.id=a.kontingen_id WHERE LOWER(TRIM(a.nama_lengkap))=LOWER(TRIM(?)) LIMIT 1");
            $q->execute([$firstName]); if($r=$q->fetch(PDO::FETCH_ASSOC)){ $kontId=(int)$r['kontingen_id'];$kontName=trim((string)$r['nama_kontingen']);$logo=trim((string)($r['logo_kontingen']??'')); }
        } catch(Throwable $e) {}
    }
    if ($kontId<=0) return [];

    $kategoriKey=$norm($kategori);
    $sources=[
        ['pbn', "SELECT x.id AS mapping_id,x.atlet_id,x.kategori_tanding AS kategori,a.nama_lengkap,a.foto_atlet FROM pemetaan_by_name x JOIN atlet a ON a.id=x.atlet_id WHERE a.kontingen_id=? ORDER BY x.id ASC"],
        ['pa',  "SELECT x.id AS mapping_id,x.atlet_id,COALESCE(x.nama_kategori,'') AS kategori,a.nama_lengkap,a.foto_atlet FROM pendaftaran_atlet x JOIN atlet a ON a.id=x.atlet_id WHERE a.kontingen_id=? ORDER BY x.id ASC"]
    ];
    foreach($sources as [$src,$sql]) {
        try {
            $q=$pdo->prepare($sql);$q->execute([$kontId]);$all=$q->fetchAll(PDO::FETCH_ASSOC)?:[];
            $rows=[];$seen=[];
            foreach($all as $r){
                if($kategoriKey!=='' && $norm((string)($r['kategori']??''))!==$kategoriKey) continue;
                $aid=(int)($r['atlet_id']??0); if($aid<=0||isset($seen[$aid]))continue; $seen[$aid]=1;$rows[]=$r;
            }
            if(count($rows)<2) continue;

            $idx=-1;
            if($firstName!=='' && $firstName!=='-') {
                $fk=$norm($firstName);
                foreach($rows as $i=>$r){ if($norm((string)($r['nama_lengkap']??''))===$fk){$idx=$i;break;} }
            }
            // Bila satu kontingen punya lebih dari satu pasangan pada kategori sama,
            // pilih blok dua atlet yang memuat atlet rundown.
            $start=$idx>=0 ? intdiv($idx,2)*2 : 0;
            $a=$rows[$start]??null; $b=$rows[$start+1]??null;
            if(!$a || !$b) continue;
            // Pertahankan atlet yang disebut rundown sebagai nama pertama.
            if($idx>=0 && $idx===$start+1){ $tmp=$a;$a=$b;$b=$tmp; }
            $n1=trim((string)($a['nama_lengkap']??''));$n2=trim((string)($b['nama_lengkap']??''));
            if($n1===''||$n2==='') continue;
            return [
                'name'=>$n1.' & '.$n2,'name_1'=>$n1,'name_2'=>$n2,
                'kontingen'=>$kontName,'foto_1'=>trim((string)($a['foto_atlet']??'')),
                'foto_2'=>trim((string)($b['foto_atlet']??'')),'logo'=>$logo,'source'=>$src.'_tv_pattern'
            ];
        } catch(Throwable $e) {}
    }
    return [];
}

function opV9PairDisplay(PDO $pdo, array $row, string $raw, string $kontingen=''): string {
    $raw=trim($raw); if($raw===''||$raw==='-') return $raw;
    if(!opV9IsPairCategory($row)) return $raw;
    if(strpos($raw,' & ')!==false || stripos($raw,' dan ')!==false) return $raw;

    $tv=opV12TvPairData($pdo,$row,$raw,$kontingen);
    if(!empty($tv['name'])) return (string)$tv['name'];

    $v11=opV11PairData($pdo,$row,$raw);
    if(!empty($v11['name'])) return (string)$v11['name'];

    $drawingPair=opV10DrawingPair($pdo,$row,$raw);
    if($drawingPair!=='') return $drawingPair;

    $direct=opV9DirectDrawingPair($pdo,$row,$raw);
    if($direct!=='') return $direct;

    $kelasId=(int)($row['master_kelas_id']??0); $kategori=trim((string)($row['nama_kategori']??''));
    $anchorId=0; $kontId=0; $clean=opV9CleanAthleteName($raw);

    // Placeholder: coba pendaftaran_atlet / pemetaan_by_name sebagai anchor.
    if(preg_match('/\b(?:PASANGAN|PESERTA|ATLET)\s*#\s*(\d+)\b/i',$raw,$m)) {
        $rid=(int)$m[1];
        foreach ([
            "SELECT a.id,a.kontingen_id,a.nama_lengkap FROM pendaftaran_atlet x JOIN atlet a ON a.id=x.atlet_id WHERE x.id=? LIMIT 1",
            "SELECT a.id,a.kontingen_id,a.nama_lengkap FROM pemetaan_by_name x JOIN atlet a ON a.id=x.atlet_id WHERE x.id=? LIMIT 1"
        ] as $sql) {
            try { $q=$pdo->prepare($sql);$q->execute([$rid]);if($a=$q->fetch(PDO::FETCH_ASSOC)){$anchorId=(int)$a['id'];$kontId=(int)$a['kontingen_id'];$clean=trim((string)$a['nama_lengkap']);break;} } catch(Throwable $e) {}
        }
    }

    if($anchorId<=0 && $clean!=='' && !preg_match('/^(?:Pemenang|Kalah|Loser)\s+G-/i',$clean)) {
        try {
            if(trim($kontingen)!=='' && trim($kontingen)!=='-') {
                $q=$pdo->prepare("SELECT a.id,a.kontingen_id FROM atlet a LEFT JOIN kontingen k ON k.id=a.kontingen_id WHERE LOWER(TRIM(a.nama_lengkap))=LOWER(TRIM(?)) AND LOWER(TRIM(k.nama_kontingen))=LOWER(TRIM(?)) LIMIT 1");
                $q->execute([$clean,trim($kontingen)]);
            } else {
                $q=$pdo->prepare("SELECT id,kontingen_id FROM atlet WHERE LOWER(TRIM(nama_lengkap))=LOWER(TRIM(?)) LIMIT 1"); $q->execute([$clean]);
            }
            if($a=$q->fetch(PDO::FETCH_ASSOC)){$anchorId=(int)$a['id'];$kontId=(int)$a['kontingen_id'];}
        } catch(Throwable $e) {}
    }
    if($anchorId<=0 || $kontId<=0) return $raw;

    // Sumber utama V58: pendaftaran_atlet. Pasangan = dua row berurutan dalam kelas + kontingen yang sama.
    try {
        $q=$pdo->prepare("SELECT pa.id,a.id AS atlet_id,a.nama_lengkap FROM pendaftaran_atlet pa JOIN atlet a ON a.id=pa.atlet_id WHERE a.kontingen_id=? AND (pa.kelas_id=? OR LOWER(TRIM(COALESCE(pa.nama_kategori,'')))=LOWER(TRIM(?))) ORDER BY CASE WHEN pa.kelas_id=? THEN 0 ELSE 1 END,pa.id ASC");
        $q->execute([$kontId,$kelasId,$kategori,$kelasId]); $rows=$q->fetchAll(PDO::FETCH_ASSOC)?:[];
        $seen=[];$uniq=[];foreach($rows as $r){$aid=(int)($r['atlet_id']??0);if($aid<=0||isset($seen[$aid]))continue;$seen[$aid]=1;$uniq[]=$r;}
        $ix=-1;foreach($uniq as $i=>$r)if((int)$r['atlet_id']===$anchorId){$ix=$i;break;}
        if($ix>=0){$start=intdiv($ix,2)*2;$n1=trim((string)($uniq[$start]['nama_lengkap']??''));$n2=trim((string)($uniq[$start+1]['nama_lengkap']??''));if($n1!==''&&$n2!=='')return $n1.' & '.$n2;}
    } catch(Throwable $e) {}

    // Fallback data lama: pemetaan_by_name kategori + kontingen.
    try {
        $q=$pdo->prepare("SELECT pbn.id,a.id AS atlet_id,a.nama_lengkap FROM pemetaan_by_name pbn JOIN atlet a ON a.id=pbn.atlet_id WHERE a.kontingen_id=? AND LOWER(TRIM(pbn.kategori_tanding))=LOWER(TRIM(?)) ORDER BY pbn.id ASC");
        $q->execute([$kontId,$kategori]); $rows=$q->fetchAll(PDO::FETCH_ASSOC)?:[];
        $seen=[];$uniq=[];foreach($rows as $r){$aid=(int)($r['atlet_id']??0);if($aid<=0||isset($seen[$aid]))continue;$seen[$aid]=1;$uniq[]=$r;}
        $ix=-1;foreach($uniq as $i=>$r)if((int)$r['atlet_id']===$anchorId){$ix=$i;break;}
        if($ix>=0){$start=intdiv($ix,2)*2;$n1=trim((string)($uniq[$start]['nama_lengkap']??''));$n2=trim((string)($uniq[$start+1]['nama_lengkap']??''));if($n1!==''&&$n2!=='')return $n1.' & '.$n2;}
    } catch(Throwable $e) {}
    return $raw;
}

function opDrawingStageLabel(array $row): string {
    $ket = trim((string)($row['keterangan_partai'] ?? ''));
    $sys = strtolower(trim((string)($row['sistem_pertandingan'] ?? '')));
    $jenis = strtolower(trim((string)($row['jenis_lomba'] ?? '')));
    $kat = strtolower(trim((string)($row['nama_kategori'] ?? '')));
    $isRandori = ($jenis === 'randori' || strpos($jenis,'randori') !== false || strpos($kat, 'randori') !== false);

    $pool = '';
    if (preg_match('/\bPOOL[_\s-]*([A-Z])\b/i', $ket, $m)) $pool = strtoupper($m[1]);

    if (!$isRandori && preg_match('/\b(?:GAME|PENAMPILAN|BABAK)[_\s-]*(\d+)\b/i', $ket, $m)) {
        return 'Game ' . max(1, (int)$m[1]);
    }
    if (!$isRandori && $pool !== '') return 'Pool ' . $pool;
    if (!$isRandori && preg_match('/\bFINAL\b/i', $ket)) return 'Final';

    if ($isRandori && preg_match('/\b(QF\s*\d+|SEMIFINAL\s*\d+|GRAND\s+FINAL(?:\s*\(JIKA\s+PERLU\))?)\b/i', $ket)) {
        $stage = preg_replace('/^\s*G-?\s*\d+\s*-\s*/i', '', $ket);
        return trim((string)$stage);
    }

    if (strpos($sys, '2 kali') !== false || strpos($sys, 'dua kali') !== false || strpos($sys, '2 x') !== false || strpos($sys, 'non pool') !== false) {
        return 'Game -';
    }
    return !empty($row['urutan']) ? 'Partai #'.(int)$row['urutan'] : '-';
}

function opV18BuildRandoriMaps(PDO $pdo, array $rows): array {
    $targetClasses = [];
    foreach ($rows as $row) {
        $jenis = strtolower(trim((string)($row['jenis_lomba'] ?? '')));
        $kat = strtolower(trim((string)($row['nama_kategori'] ?? '')));
        if ($jenis === 'randori' || strpos($jenis,'randori') !== false || strpos($kat,'randori') !== false) {
            $kid = (int)($row['master_kelas_id'] ?? 0);
            if ($kid > 0) $targetClasses[$kid] = true;
        }
    }
    $poolMap = [];
    $localMap = [];
    if (!$targetClasses) return ['pool'=>$poolMap,'local'=>$localMap];

    $buildMap = static function(array $poolCounts): array {
        $out = [];
        $gStart = 1;
        foreach (['A','B','C','D'] as $letter) {
            $cnt = max(0,(int)($poolCounts[$letter] ?? 0));
            if ($cnt <= 0) continue;
            $size = 2;
            while ($size < max(2,$cnt)) $size *= 2;
            $matches = max(1,$size - 1);
            $gEnd = $gStart + $matches - 1;
            for ($g=$gStart; $g<=$gEnd; $g++) $out[$g] = 'POOL '.$letter;
            $gStart = $gEnd + 1;
        }
        return $out;
    };

    try {
        $st = $pdo->query("SELECT a.kelas_id,a.hasil_json
            FROM drawing_audit_log_v2 a
            INNER JOIN drawing_protocol_state s
                ON s.kelas_id=a.kelas_id AND s.run_id=a.run_id
            INNER JOIN master_kelas mk ON mk.id=a.kelas_id
            WHERE a.drawing_key='main'
              AND a.round_no=3
              AND LOWER(TRIM(COALESCE(mk.jenis_lomba,'')))='randori'");
        foreach (($st ? $st->fetchAll(PDO::FETCH_ASSOC) : []) as $ar) {
            $kid=(int)($ar['kelas_id']??0);
            if ($kid<=0 || empty($targetClasses[$kid])) continue;
            $payload=json_decode((string)($ar['hasil_json']??''),true);
            if (!is_array($payload) || strtolower(trim((string)($payload['type']??'')))!=='randori_pool_v60') continue;
            $pools=$payload['pools']??null;
            if (!is_array($pools) || count($pools)<2) continue;
            $counts=[];
            foreach ($pools as $poolKey=>$rowsPool) {
                $key=strtoupper(trim((string)$poolKey));
                $key=(string)preg_replace('/^POOL[_\s-]*/','',$key);
                if (!in_array($key,['A','B','C','D'],true) || !is_array($rowsPool)) continue;
                $counts[$key]=count($rowsPool);
            }
            if (count($counts)>=2) $poolMap[$kid]=$buildMap($counts);
        }
    } catch (Throwable $e) {}

    try {
        $ids=array_keys($targetClasses);
        $ph=implode(',',array_fill(0,count($ids),'?'));
        $st=$pdo->prepare("SELECT hd.kelas_id,COUNT(DISTINCT hd.peserta_id) AS jumlah
                           FROM hasil_drawing hd
                           INNER JOIN master_kelas mk ON mk.id=hd.kelas_id
                           WHERE hd.kelas_id IN ($ph)
                             AND LOWER(TRIM(COALESCE(mk.jenis_lomba,'')))='randori'
                           GROUP BY hd.kelas_id");
        $st->execute($ids);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $fr) {
            $kid=(int)($fr['kelas_id']??0);
            $n=(int)($fr['jumlah']??0);
            if ($kid<=0 || isset($poolMap[$kid])) continue;
            $poolCount=($n>=17 && $n<=32)?4:(($n>=9 && $n<=16)?2:0);
            if ($poolCount<2) continue;
            $counts=[];
            for ($i=0;$i<$n;$i++) {
                $letter=chr(65+($i%$poolCount));
                $counts[$letter]=(int)($counts[$letter]??0)+1;
            }
            $poolMap[$kid]=$buildMap($counts);
        }
    } catch (Throwable $e) {}

    foreach ($poolMap as $kid=>$gPoolMap) {
        $counter=[];
        ksort($gPoolMap,SORT_NUMERIC);
        foreach ($gPoolMap as $g=>$poolLabel) {
            $poolKey=strtoupper(trim((string)$poolLabel));
            $counter[$poolKey]=(int)($counter[$poolKey]??0)+1;
            $localMap[(int)$kid][(int)$g]=$counter[$poolKey];
        }
    }
    return ['pool'=>$poolMap,'local'=>$localMap];
}

function opApplyDrawingV72Labels(PDO $pdo, array &$rows): void {
    $maps = opV18BuildRandoriMaps($pdo,$rows);
    $poolMap = $maps['pool'] ?? [];
    $localMap = $maps['local'] ?? [];

    foreach ($rows as &$row) {
        $ket = trim((string)($row['keterangan_partai'] ?? ''));
        $jenis = strtolower(trim((string)($row['jenis_lomba'] ?? '')));
        $kat = strtolower(trim((string)($row['nama_kategori'] ?? '')));
        $isRandori = ($jenis === 'randori' || strpos($jenis,'randori') !== false || strpos($kat,'randori') !== false);
        $kid=(int)($row['master_kelas_id']??0);

        $g=0;
        if (preg_match('/\bG-?\s*(\d+)\b/i',$ket,$gm)) $g=(int)$gm[1];

        $pool='';
        if (preg_match('/\bPOOL[_\s-]*([A-D])\b/i',$ket,$pm)) $pool=strtoupper($pm[1]);
        if ($isRandori && $kid>0 && $g>0 && !empty($poolMap[$kid][$g])) {
            $pool = strtoupper(trim((string)preg_replace('/^POOL\s*/i','',(string)$poolMap[$kid][$g])));
        }

        if ($isRandori) {
            if ($pool!=='' && $g>0) {
                $local=(int)($localMap[$kid][$g]??0);
                if ($local<=0) {
                    $poolGs=[];
                    foreach ($rows as $rr) {
                        if ((int)($rr['master_kelas_id']??0)!==$kid) continue;
                        $rk=trim((string)($rr['keterangan_partai']??''));
                        if (!preg_match('/\bG-?\s*(\d+)\b/i',$rk,$rgm)) continue;
                        $rg=(int)$rgm[1];
                        $rp='';
                        if (!empty($poolMap[$kid][$rg])) $rp=strtoupper(trim((string)preg_replace('/^POOL\s*/i','',(string)$poolMap[$kid][$rg])));
                        elseif (preg_match('/\bPOOL[_\s-]*([A-D])\b/i',$rk,$rpm)) $rp=strtoupper($rpm[1]);
                        if ($rp===$pool) $poolGs[$rg]=true;
                    }
                    $poolGs=array_keys($poolGs); sort($poolGs,SORT_NUMERIC);
                    $pos=array_search($g,$poolGs,true);
                    $local=($pos===false)?$g:($pos+1);
                }

                $stage=$ket;
                $stage=preg_replace('/^\s*G-?\s*\d+\s*-\s*/i','',$stage);
                $stage=preg_replace('/^\s*POOL\s+[A-D]\s*-\s*/i','',$stage);
                $stage=trim((string)$stage);
                $row['display_game']='Pool '.$pool.' · Game '.$local;
                if ($stage!=='' && !preg_match('/^POOL\s+[A-D]$/i',$stage)) $row['display_game'].=' · '.$stage;
                continue;
            }

            if (preg_match('/\b(QF\s*\d+|SEMIFINAL\s*\d+|GRAND\s+FINAL(?:\s*\(JIKA\s+PERLU\))?)\b/i',$ket)) {
                $stage=preg_replace('/^\s*G-?\s*\d+\s*-\s*/i','',$ket);
                $row['display_game']=trim((string)$stage);
                continue;
            }

            if ($g>0) {
                $stage=preg_replace('/^\s*G-?\s*\d+\s*-\s*/i','',$ket);
                $stage=trim((string)$stage);
                $row['display_game']='Game '.$g.($stage!=='' ? ' · '.$stage : '');
                continue;
            }

            $row['display_game']=opDrawingStageLabel($row);
            continue;
        }

        if (preg_match('/\b(?:GAME|PENAMPILAN|BABAK)[_\s-]*(\d+)\b/i',$ket,$m)) {
            $row['display_game']='Game '.max(1,(int)$m[1]);
            continue;
        }
        if ($pool!=='') {
            $row['display_game']='Pool '.$pool;
            continue;
        }
        if (preg_match('/\bFINAL\b/i',$ket)) {
            $row['display_game']='Final';
            continue;
        }
        $row['display_game']=opDrawingStageLabel($row);
    }
    unset($row);
}

function opGameLabel(array $row): string {
    return trim((string)($row['display_game'] ?? '')) !== ''
        ? (string)$row['display_game']
        : opDrawingStageLabel($row);
}

function isByeMatchOfficial($atlet_merah, $atlet_putih, $jenis_lomba = '', $nama_kategori = ''): bool {
    $m = strtoupper(trim((string)$atlet_merah));
    $p = strtoupper(trim((string)$atlet_putih));
    $jenis = strtolower(trim((string)$jenis_lomba));
    $kategori = strtolower(trim((string)$nama_kategori));

    // BYE eksplisit selalu dilewati.
    if (strpos($m, 'BYE') !== false || strpos($p, 'BYE') !== false) {
        return true;
    }

    // Untuk Embu/Tandoku, sisi putih kosong bukan otomatis BYE.
    $is_embu = (strpos($jenis, 'embu') !== false || strpos($kategori, 'embu') !== false);
    if ($is_embu) {
        return ($m === '' || $m === '-');
    }

    // Randori/head-to-head memerlukan dua sisi.
    return ($m === '' || $m === '-' || $p === '' || $p === '-');
}


// ============================================================================
// G-15 STATUS V6 (READ ONLY)
// G-15 hanya dimainkan bila pihak Loser Bracket (PUTIH) menang G-14.
// Sisi MERAH G-14 adalah Juara Winner Bracket. Bila MERAH menang, final selesai
// di G-14 dan G-15 ditampilkan sebagai TIDAK PERLU MAIN.
// ============================================================================
function buildG15NotRequiredMapOfficial(PDO $pdo, array $rows): array {
    $kelas=[]; $jenis=[];
    foreach ($rows as $r) {
        $kid=(int)($r['master_kelas_id']??0);
        if ($kid<=0) continue;
        $jenis[$kid]=strtolower(trim((string)($r['jenis_lomba']??'')));
        if (preg_match('/\\bG-?\\s*15\\b/i',(string)($r['keterangan_partai']??''))) $kelas[$kid]=true;
    }
    $out=[];
    foreach (array_keys($kelas) as $kid) {
        $g14Id=0;
        try {
            $st=$pdo->prepare("SELECT id,keterangan_partai FROM rundown_detail WHERE master_kelas_id=? ORDER BY id ASC");
            $st->execute([$kid]);
            while ($r=$st->fetch(PDO::FETCH_ASSOC)) {
                if (preg_match('/\\bG-?\\s*14\\b/i',(string)($r['keterangan_partai']??''))) { $g14Id=(int)$r['id']; break; }
            }
        } catch (Throwable $e) {}
        if ($g14Id<=0) continue;

        $winner='';
        try {
            $st=$pdo->prepare("SELECT pemenang FROM hasil_embu WHERE peserta_id=? ORDER BY id DESC LIMIT 1");
            $st->execute([$g14Id]);
            $w=strtolower(trim((string)$st->fetchColumn()));
            if ($w==='merah'||$w==='putih') $winner=$w;
        } catch (Throwable $e) {}

        if ($winner==='') {
            try {
                $st=$pdo->prepare("SELECT skor_merah,skor_putih FROM log_skor_bagan WHERE kelas_id=? AND match_id='G-14' LIMIT 1");
                $st->execute([$kid]);
                if ($sc=$st->fetch(PDO::FETCH_ASSOC)) {
                    $m=(float)($sc['skor_merah']??0); $p=(float)($sc['skor_putih']??0);
                    if ($m!==$p) $winner=($m>$p)?'merah':'putih';
                }
            } catch (Throwable $e) {}
        }

        $isRandori=(strpos((string)($jenis[$kid]??''),'randori')!==false);
        if ($winner==='' && $isRandori) {
            try {
                $st=$pdo->prepare("SELECT skor_merah,skor_putih,status FROM hasil_drawing WHERE kelas_id=? ORDER BY id ASC LIMIT 1 OFFSET 13");
                $st->execute([$kid]);
                if ($sc=$st->fetch(PDO::FETCH_ASSOC)) {
                    $m=(float)($sc['skor_merah']??0); $p=(float)($sc['skor_putih']??0);
                    $status=strtolower(trim((string)($sc['status']??'')));
                    if (($status==='selesai'||$m!=0.0||$p!=0.0) && $m!==$p) $winner=($m>$p)?'merah':'putih';
                }
            } catch (Throwable $e) {}
        }
        if ($winner==='merah') $out[$kid]=true;
    }
    return $out;
}

// V20: kontingen untuk peserta yang sudah ditetapkan; READ ONLY, tanpa menebak pemenang.
function opV20Key(string $s): string {
    $s = html_entity_decode(trim($s), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $s = preg_replace('/\s+/u', ' ', $s) ?? $s;
    return function_exists('mb_strtolower') ? mb_strtolower($s, 'UTF-8') : strtolower($s);
}
function opV20Actual(string $s): bool {
    $s = trim($s);
    return $s !== '' && $s !== '-' && !preg_match('/^(?:BYE\b|TBD\b|(?:Pemenang|Kalah|Winner|Loser|Juara|Runner[ -]?up|Peringkat|Lolos)\s+(?:G[ -]*\d|POOL\b|GROUP\b|BABAK\b|SEMIFINAL\b|FINAL\b)|(?:PASANGAN|PESERTA|ATLET|REGU)\s*#\s*\d+)/iu', $s);
}
function opV20TeamValid(string $s): bool {
    return !in_array(opV20Key($s), ['', '-', '—', 'null', 'bye', 'kontingen belum tercatat', 'belum tercatat', 'perlu verifikasi'], true);
}
function opV20Roster(PDO $pdo, array $row): array {
    static $cache = [];
    $kid = (int)($row['master_kelas_id'] ?? 0);
    $kat = trim((string)($row['nama_kategori'] ?? ''));
    if ($kid <= 0) return [];
    if (isset($cache[$kid])) return $cache[$kid];
    $map = [];
    $add = static function(string $name, string $team) use (&$map): void {
        if (!opV20Actual($name) || !opV20TeamValid($team)) return;
        $n = opV20Key($name); $t = opV20Key($team);
        $map[$n][$t] = trim($team);
        // Jika label rundown sudah berisi kontingen, indeks nama tanpa suffix yang sama.
        $suffix = ' (' . $t . ')';
        if (substr($n, -strlen($suffix)) === $suffix) $map[substr($n, 0, -strlen($suffix))][$t] = trim($team);
    };
    // Pendaftaran kelas: dua sumber yang telah digunakan V19, tanpa memilih LIMIT 1 saat nama ambigu.
    foreach ([['pendaftaran_atlet','nama_kategori'], ['pemetaan_by_name','kategori_tanding']] as [$table,$col]) {
        $base = "SELECT DISTINCT a.nama_lengkap,k.nama_kontingen FROM {$table} x JOIN atlet a ON a.id=x.atlet_id JOIN kontingen k ON k.id=a.kontingen_id WHERE ";
        try {
            $q=$pdo->prepare($base."(x.kelas_id=? OR ((x.kelas_id IS NULL OR x.kelas_id=0) AND LOWER(TRIM(x.{$col}))=LOWER(TRIM(?))))");
            $q->execute([$kid,$kat]);
            foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r) $add((string)$r['nama_lengkap'],(string)$r['nama_kontingen']);
        } catch(Throwable $e) {
            if ($kat === '') continue;
            try {
                $q=$pdo->prepare($base."LOWER(TRIM(x.{$col}))=LOWER(TRIM(?))"); $q->execute([$kat]);
                foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r) $add((string)$r['nama_lengkap'],(string)$r['nama_kontingen']);
            } catch(Throwable $e2) {}
        }
    }
    // Nama/kontingen yang sudah ada di partai kelas yang sama, termasuk Court berbeda.
    try {
        $q=$pdo->prepare('SELECT atlet_merah,kontingen_merah,atlet_putih,kontingen_putih FROM rundown_detail WHERE master_kelas_id=?');
        $q->execute([$kid]);
        foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r) foreach(['merah','putih'] as $s) $add((string)($r['atlet_'.$s]??''),(string)($r['kontingen_'.$s]??''));
    } catch(Throwable $e) {}
    return $cache[$kid]=$map;
}
function opV20MatchTeam(array $map, string $name, bool $multi): string {
    $key=opV20Key($name);
    if (isset($map[$key])) return count($map[$key])===1 ? (string)reset($map[$key]) : '';
    // Label yang sudah mengandung kontingen: cocokkan dengan sumber, jangan menambah dua kali.
    if (preg_match('/^(.*?)\s*\(([^()]*)\)\s*$/u',$name,$m)) {
        $team=opV20MatchTeam($map,trim($m[1]),$multi);
        return opV20Key($team)===opV20Key($m[2]) ? $team : '';
    }
    if (!$multi) return '';
    $parts=preg_split('/\s*(?:&|\bdan\b|\/)\s*/iu',$name,-1,PREG_SPLIT_NO_EMPTY);
    if (count($parts ?: [])<2) return '';
    $team='';
    foreach($parts as $part) {
        $c=$map[opV20Key($part)]??[];
        if(count($c)!==1) return '';
        $v=(string)reset($c);
        if($team!=='' && opV20Key($team)!==opV20Key($v)) return '';
        $team=$v;
    }
    return $team;
}
function opV20FillTeam(PDO $pdo,array &$row): void {
    foreach(['merah','putih'] as $s) {
        $name=(string)($row['display_'.$s]??$row['atlet_'.$s]??'');
        $team=(string)($row['display_kontingen_'.$s]??$row['kontingen_'.$s]??'');
        if (!opV20Actual($name) || opV20TeamValid($team)) continue;
        $multi=opV9IsPairCategory($row) || stripos((string)($row['nama_kategori']??''),'beregu')!==false;
        $team=opV20MatchTeam(opV20Roster($pdo,$row),$name,$multi);
        if ($team!=='') $row['display_kontingen_'.$s]=$team;
    }
}

// Jumlah Court mengikuti konfigurasi aktif.
$jumlah_court = 4;
try {
    $stmtCourt = $pdo->query("SELECT jumlah_court FROM config_jadwal WHERE id = 1 LIMIT 1");
    $jumlah_court = max(1, (int)($stmtCourt->fetchColumn() ?: 4));
} catch (Throwable $e) {
    $system_errors[] = 'Konfigurasi Court tidak dapat dibaca.';
}

// Court dipilih lewat URL dan selalu dibatasi sesuai jumlah Court aktif.
$court_id_terpilih = isset($_GET['court']) ? (int)$_GET['court'] : 1;
if ($court_id_terpilih < 1) $court_id_terpilih = 1;
if ($court_id_terpilih > $jumlah_court) $court_id_terpilih = $jumlah_court;
$court_code = courtCodeOfficial($court_id_terpilih);

// V20: endpoint identitas ringan untuk baris yang belum lengkap; API status V19 tetap dipakai.
if (($_GET['op_v20_identity'] ?? '') === '1') {
    header('Content-Type: application/json; charset=UTF-8');
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    try {
        $ids=array_slice(array_values(array_unique(array_filter(array_map('intval',explode(',',substr((string)($_GET['ids']??''),0,4000))),static fn($v)=>$v>0))),0,150);
        $items=[];
        if ($ids) {
            $ph=implode(',',array_fill(0,count($ids),'?'));
            $q=$pdo->prepare("SELECT rd.id,rd.master_kelas_id,rd.atlet_merah,rd.atlet_putih,rd.kontingen_merah,rd.kontingen_putih,COALESCE(mk.nama_kategori,'') AS nama_kategori FROM rundown_detail rd LEFT JOIN master_kelas mk ON mk.id=rd.master_kelas_id WHERE rd.court=? AND rd.id IN ($ph)");
            $q->execute(array_merge([$court_id_terpilih],$ids));
            foreach($q->fetchAll(PDO::FETCH_ASSOC) as $row) {
                // Jangan menentukan identitas dari placeholder Pemenang/Kalah yang belum terisi.
                foreach(['merah','putih'] as $s) {
                    $raw=(string)($row['atlet_'.$s]??'');
                    if (!opV20Actual($raw)) continue;
                    $row['display_'.$s]=opV9PairDisplay($pdo,$row,$raw,(string)($row['kontingen_'.$s]??''));
                    $row['display_kontingen_'.$s]=(string)($row['kontingen_'.$s]??'');
                }
                opV20FillTeam($pdo,$row);
                $item=['id'=>(int)$row['id']];
                foreach(['merah','putih'] as $s) {
                    $raw=(string)($row['atlet_'.$s]??'');
                    if(!opV20Actual($raw)) continue;
                    $n=(string)($row['display_'.$s]??$raw);
                    $k=(string)($row['display_kontingen_'.$s]??'');
                    $item[$s]=opV17ParticipantLabel($n,opV20TeamValid($k)?$k:'');
                }
                $items[]=$item;
            }
        }
        echo json_encode(['status'=>'success','items'=>$items],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
    } catch(Throwable $e) { http_response_code(503); echo '{"status":"error"}'; }
    exit;
}

$penugasan_paniteras = [];
$penugasan_aktif = null;

try {
    // READ ONLY: tidak membuat assignment baru dan tidak menyentuh session_matras.
    $stmt = $pdo->prepare("SELECT rd.id, rd.court, rd.hari, rd.urutan, rd.master_kelas_id,
                                 COALESCE(mk.nama_kategori, '') AS nama_kategori,
                                 COALESCE(mk.jenis_lomba, '') AS jenis_lomba,
                                 COALESCE(mk.sistem_pertandingan, '') AS sistem_pertandingan,
                                 rd.keterangan_partai, rd.atlet_merah, rd.atlet_putih,
                                 rd.kontingen_merah, rd.kontingen_putih,
                                 COALESCE(rd.durasi_menit, 2) AS durasi_menit,
                                 COALESCE(ps.status,'queued') AS assignment_status
                          FROM rundown_detail rd
                          LEFT JOIN master_kelas mk ON mk.id = rd.master_kelas_id
                          LEFT JOIN panitera_assignment_state ps
                            ON ps.court_id = rd.court AND ps.rundown_id = rd.id
                          WHERE rd.court = ?
                          ORDER BY rd.hari ASC, rd.urutan ASC, rd.id ASC");
    $stmt->execute([$court_id_terpilih]);
    $penugasan_paniteras = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    // Fallback tetap READ ONLY jika tabel panitera_assignment_state belum tersedia.
    try {
        $stmt = $pdo->prepare("SELECT rd.id, rd.court, rd.hari, rd.urutan, rd.master_kelas_id,
                                     COALESCE(mk.nama_kategori, '') AS nama_kategori,
                                     COALESCE(mk.jenis_lomba, '') AS jenis_lomba,
                                     COALESCE(mk.sistem_pertandingan, '') AS sistem_pertandingan,
                                     rd.keterangan_partai, rd.atlet_merah, rd.atlet_putih,
                                     rd.kontingen_merah, rd.kontingen_putih,
                                     COALESCE(rd.durasi_menit, 2) AS durasi_menit,
                                     'queued' AS assignment_status
                              FROM rundown_detail rd
                              LEFT JOIN master_kelas mk ON mk.id = rd.master_kelas_id
                              WHERE rd.court = ?
                              ORDER BY rd.hari ASC, rd.urutan ASC, rd.id ASC");
        $stmt->execute([$court_id_terpilih]);
        $penugasan_paniteras = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $fallbackError) {
        $system_errors[] = 'Jadwal Court tidak dapat dibaca.';
        $penugasan_paniteras = [];
    }
}


// OPV13 — PASANGAN #ID authoritative dari pendaftaran_atlet.id.
// Jangan menafsirkan angka placeholder sebagai pemetaan_by_name.id karena namespace ID dapat bentrok.
function opV13AuthoritativePlaceholderPair(PDO $pdo, array $row, string $raw): array {
    if (!opV9IsPairCategory($row)) return [];
    if (!preg_match('/\bPASANGAN\s*#\s*(\d+)\b/i', trim($raw), $m)) return [];
    $paId = (int)$m[1];
    if ($paId <= 0) return [];

    $kategori = trim((string)($row['nama_kategori'] ?? ''));
    $norm = static function(string $v): string {
        $v = function_exists('mb_strtolower') ? mb_strtolower(trim($v), 'UTF-8') : strtolower(trim($v));
        $v = preg_replace('/\s+/u', ' ', $v) ?? $v;
        return preg_replace('/[^\p{L}\p{N}]+/u', '', $v) ?? $v;
    };

    try {
        $q = $pdo->prepare("SELECT pa.id, pa.atlet_id, COALESCE(pa.nama_kategori,'') AS nama_kategori,
                                   a.nama_lengkap, a.kontingen_id, k.nama_kontingen
                            FROM pendaftaran_atlet pa
                            JOIN atlet a ON a.id=pa.atlet_id
                            LEFT JOIN kontingen k ON k.id=a.kontingen_id
                            WHERE pa.id=? LIMIT 1");
        $q->execute([$paId]);
        $seed = $q->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!$seed) return [];

        $firstAthleteId = (int)($seed['atlet_id'] ?? 0);
        $firstName = trim((string)($seed['nama_lengkap'] ?? ''));
        $kontId = (int)($seed['kontingen_id'] ?? 0);
        $kontName = trim((string)($seed['nama_kontingen'] ?? ''));
        if ($firstAthleteId <= 0 || $firstName === '') return [];

        $kategoriKey = $norm($kategori !== '' ? $kategori : (string)($seed['nama_kategori'] ?? ''));

        // Cari komposisi By Name milik atlet pertama pada kategori yang sama.
        $q = $pdo->prepare("SELECT pbn.id,pbn.kontingen_id,pbn.kategori_tanding,pbn.atlet_id,
                                   COALESCE(pbn.nama_komposisi,'') AS nama_komposisi
                            FROM pemetaan_by_name pbn
                            WHERE pbn.atlet_id=?
                            ORDER BY pbn.id ASC");
        $q->execute([$firstAthleteId]);
        $anchor = null;
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
            if ($kategoriKey !== '' && $norm((string)($r['kategori_tanding'] ?? '')) !== $kategoriKey) continue;
            if ($kontId > 0 && (int)($r['kontingen_id'] ?? 0) > 0 && (int)$r['kontingen_id'] !== $kontId) continue;
            if (trim((string)($r['nama_komposisi'] ?? '')) === '') continue;
            $anchor = $r;
            break;
        }

        if ($anchor) {
            $q2 = $pdo->prepare("SELECT pbn.id,pbn.atlet_id,a.nama_lengkap
                                 FROM pemetaan_by_name pbn
                                 JOIN atlet a ON a.id=pbn.atlet_id
                                 WHERE pbn.kontingen_id=?
                                   AND LOWER(TRIM(pbn.kategori_tanding))=LOWER(TRIM(?))
                                   AND COALESCE(pbn.nama_komposisi,'')=?
                                 ORDER BY pbn.id ASC");
            $q2->execute([$kontId,(string)$anchor['kategori_tanding'],(string)$anchor['nama_komposisi']]);
            $members = $q2->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $uniq=[]; $rows=[];
            foreach ($members as $r) {
                $aid=(int)($r['atlet_id'] ?? 0);
                if ($aid<=0 || isset($uniq[$aid])) continue;
                $uniq[$aid]=1; $rows[]=$r;
            }
            if (count($rows) >= 2) {
                usort($rows, function($a,$b) use($firstAthleteId) {
                    $aa=((int)($a['atlet_id']??0)===$firstAthleteId)?0:1;
                    $bb=((int)($b['atlet_id']??0)===$firstAthleteId)?0:1;
                    if($aa!==$bb) return $aa<=>$bb;
                    return ((int)($a['id']??0))<=>((int)($b['id']??0));
                });
                $n1=trim((string)($rows[0]['nama_lengkap'] ?? ''));
                $n2=trim((string)($rows[1]['nama_lengkap'] ?? ''));
                if ($n1!=='' && $n2!=='') {
                    return [
                        'name'=>$n1.' & '.$n2,
                        'kontingen'=>$kontName,
                        'atlet_id_1'=>(int)$rows[0]['atlet_id'],
                        'atlet_id_2'=>(int)$rows[1]['atlet_id'],
                        'source'=>'pendaftaran_atlet_placeholder'
                    ];
                }
            }
        }

        // Fallback aman: tetap gunakan atlet pertama + kontingen authoritative.
        return [
            'name'=>$firstName,
            'kontingen'=>$kontName,
            'atlet_id_1'=>$firstAthleteId,
            'atlet_id_2'=>0,
            'source'=>'pendaftaran_atlet_placeholder_single'
        ];
    } catch (Throwable $e) {
        return [];
    }
}


// Resolver display operasional: tidak mengubah rundown/database.
// Label Pool/Game mengikuti Drawing V72; internal G-x tetap tersimpan di rundown.
opApplyDrawingV72Labels($pdo, $penugasan_paniteras);

foreach ($penugasan_paniteras as &$opRow) {

    // V13: placeholder PASANGAN #xxx authoritative dari pendaftaran_atlet.id.
    $authM = opV13AuthoritativePlaceholderPair($pdo,$opRow,(string)($opRow['atlet_merah']??''));
    $authP = opV13AuthoritativePlaceholderPair($pdo,$opRow,(string)($opRow['atlet_putih']??''));

    if ($authM) {
        $opRow['display_merah'] = (string)$authM['name'];
        $opRow['display_kontingen_merah'] = (string)$authM['kontingen'];
    } else {
        $opRow['display_merah'] = opResolveName($pdo,$opRow,(string)($opRow['atlet_merah']??'-'),(string)($opRow['kontingen_merah']??''));
        $opRow['display_merah'] = opV9PairDisplay($pdo,$opRow,(string)$opRow['display_merah'],(string)($opRow['kontingen_merah']??''));
        $opRow['display_kontingen_merah'] = (string)($opRow['kontingen_merah']??'');
    }

    if ($authP) {
        $opRow['display_putih'] = (string)$authP['name'];
        $opRow['display_kontingen_putih'] = (string)$authP['kontingen'];
    } else {
        $opRow['display_putih'] = opResolveName($pdo,$opRow,(string)($opRow['atlet_putih']??'-'),(string)($opRow['kontingen_putih']??''));
        $opRow['display_putih'] = opV9PairDisplay($pdo,$opRow,(string)$opRow['display_putih'],(string)($opRow['kontingen_putih']??''));
        $opRow['display_kontingen_putih'] = (string)($opRow['kontingen_putih']??'');
    }
    opV20FillTeam($pdo,$opRow);
}
unset($opRow);

$g15_not_required_map = buildG15NotRequiredMapOfficial($pdo, $penugasan_paniteras);

$penugasan_bertanding = null;
$penugasan_berikutnya = null;
$pending_ke = 0;

// Final logic:
// pending pertama yang bukan DONE/SKIPPED = BERTANDING
// pending kedua = BERIKUTNYA
// sisanya = MENUNGGU
foreach ($penugasan_paniteras as $row) {
    $status = strtolower(trim((string)($row['assignment_status'] ?? 'queued')));
    $is_bye = isByeMatchOfficial(
        $row['atlet_merah'] ?? '',
        $row['atlet_putih'] ?? '',
        $row['jenis_lomba'] ?? '',
        $row['nama_kategori'] ?? ''
    );
    $is_g15_not_required = preg_match('/\bG-?\s*15\b/i',(string)($row['keterangan_partai']??''))
        && !empty($g15_not_required_map[(int)($row['master_kelas_id']??0)]);

    // BYE tidak boleh menghabiskan slot BERTANDING/BERIKUTNYA,
    // walaupun status database-nya masih queued.
    if ($status === 'done' || $status === 'skipped' || $is_bye || $is_g15_not_required) {
        continue;
    }

    if ($pending_ke === 0) {
        $penugasan_bertanding = $row;
    } elseif ($pending_ke === 1) {
        $penugasan_berikutnya = $row;
        break;
    }

    $pending_ke++;
}

$penugasan_aktif = $penugasan_bertanding;

$total_selesai = 0;
foreach ($penugasan_paniteras as $row) {
    $isG15NR = preg_match('/\bG-?\s*15\b/i',(string)($row['keterangan_partai']??''))
        && !empty($g15_not_required_map[(int)($row['master_kelas_id']??0)]);
    if (strtolower((string)($row['assignment_status'] ?? '')) === 'done' || $isG15NR) $total_selesai++;
}
$total_partai = count($penugasan_paniteras);

// ============================================================================
// V17 PANITERA GROUPED CALL
// - Hanya partai yang masih harus dimainkan.
// - Group hanya jika kelas yang sama BERURUTAN.
// - Randori: satu blok kelas, tiap match tetap punya GAME/POOL + Pita Merah/Putih.
// - Embu: group per kelas + stage/game/pool yang sama, peserta bernomor di bawahnya.
// ============================================================================
function opV17IsRandoriRow(array $row): bool {
    $jenis = strtolower(trim((string)($row['jenis_lomba'] ?? '')));
    $kat = strtolower(trim((string)($row['nama_kategori'] ?? '')));
    return $jenis === 'randori' || strpos($jenis,'randori') !== false || strpos($kat,'randori') !== false;
}

function opV17ParticipantLabel(string $nama, string $kontingen): string {
    $nama = trim($nama);
    $kontingen = trim($kontingen);
    if ($nama === '') $nama = '-';
    if ($kontingen !== '' && $kontingen !== '-' && stripos($nama, '(' . $kontingen . ')') === false) {
        $nama .= ' (' . $kontingen . ')';
    }
    return $nama;
}

function opV17BuildCallGroups(array $rows, array $g15NotRequiredMap): array {
    $groups = [];
    $lastKey = null;
    $groupIndex = -1;

    foreach ($rows as $row) {
        $status = strtolower(trim((string)($row['assignment_status'] ?? 'queued')));
        $isBye = isByeMatchOfficial(
            $row['atlet_merah'] ?? '',
            $row['atlet_putih'] ?? '',
            $row['jenis_lomba'] ?? '',
            $row['nama_kategori'] ?? ''
        );
        $isG15NotRequired = preg_match('/\bG-?\s*15\b/i',(string)($row['keterangan_partai']??''))
            && !empty($g15NotRequiredMap[(int)($row['master_kelas_id']??0)]);

        if ($status === 'done' || $status === 'skipped' || $isBye || $isG15NotRequired) continue;

        $kid = (int)($row['master_kelas_id'] ?? 0);
        $isRandori = opV17IsRandoriRow($row);
        $gameLabel = trim((string)($row['display_game'] ?? opGameLabel($row)));
        $className = trim((string)($row['nama_kategori'] ?? 'Kelas Pertandingan'));

        // RANDORI: seluruh match berurutan dalam kelas yang sama menjadi satu blok.
        //
        // EMBU:
        // - Jika Pool: group berdasarkan KELAS + POOL, abaikan Game 1/2/3 karena itu
        //   adalah urutan peserta di dalam pool, bukan babak terpisah untuk bacaan Panitera.
        // - Jika non-Pool: group berdasarkan KELAS + label Game/Babak yang sama.
        $embuStageKey = strtoupper($gameLabel);
        $embuStageDisplay = $gameLabel;

        if (!$isRandori && preg_match('/\bPOOL\s*([A-Z])\b/i', $gameLabel, $pm)) {
            $poolLetter = strtoupper($pm[1]);
            $embuStageKey = 'POOL ' . $poolLetter;
            $embuStageDisplay = 'Pool ' . $poolLetter;
        }

        $groupKey = $isRandori
            ? ('R|' . $kid)
            : ('E|' . $kid . '|' . $embuStageKey);

        if ($groupKey !== $lastKey) {
            $groups[] = [
                'key' => $groupKey,
                'is_randori' => $isRandori,
                'kelas_id' => $kid,
                'kelas' => $className,
                'jenis' => trim((string)($row['jenis_lomba'] ?? '')),
                'stage' => $isRandori ? '' : $embuStageDisplay,
                'items' => [],
            ];
            $groupIndex++;
            $lastKey = $groupKey;
        }

        $merah = getNamaAtletOfficial($row['display_merah'] ?? ($row['atlet_merah'] ?? '-'));
        $putih = getNamaAtletOfficial($row['display_putih'] ?? ($row['atlet_putih'] ?? '-'));
        $km = trim((string)($row['display_kontingen_merah'] ?? ($row['kontingen_merah'] ?? '')));
        $kp = trim((string)($row['display_kontingen_putih'] ?? ($row['kontingen_putih'] ?? '')));

        $groups[$groupIndex]['items'][] = [
            'id' => (int)($row['id'] ?? 0),
            'urutan' => (int)($row['urutan'] ?? 0),
            'game' => $gameLabel,
            'merah' => opV17ParticipantLabel($merah, $km),
            'putih' => opV17ParticipantLabel($putih, $kp),
        ];
    }

    return $groups;
}

$opV17CallGroups = opV17BuildCallGroups($penugasan_paniteras, $g15_not_required_map);

?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Urutan Main - Court <?= (int)$court_id_terpilih ?> - MASS KENSHI</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;800;900&display=swap" rel="stylesheet">
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: { sans: ['Inter', 'sans-serif'] },
                    colors: { bg_dark: '#0f172a', bg_panel: '#1e293b', border_dark: '#334155', accent_blue: '#2563eb' }
                }
            }
        }
    </script>

    <style>
    .status-badge{
        display:inline-flex;align-items:center;justify-content:center;gap:7px;
        min-width:108px;padding:7px 12px;border-radius:10px;border:1px solid;
        font-size:10px;font-weight:900;letter-spacing:.04em;text-transform:uppercase;
        box-shadow:0 4px 12px rgba(0,0,0,.18)
    }
    .status-dot{width:8px;height:8px;border-radius:999px;flex:0 0 auto}

    .row-bertanding{background:rgba(127,29,29,.34)!important;box-shadow:inset 5px 0 0 #ef4444}
    .badge-bertanding{background:rgba(239,68,68,.20);color:#fecaca;border-color:rgba(248,113,113,.78);box-shadow:0 0 18px rgba(239,68,68,.18)}
    .badge-bertanding .status-dot{background:#f87171;box-shadow:0 0 0 4px rgba(248,113,113,.12)}

    .row-berikutnya{background:rgba(30,64,175,.24)!important;box-shadow:inset 5px 0 0 #3b82f6}
    .badge-berikutnya{background:rgba(59,130,246,.20);color:#dbeafe;border-color:rgba(96,165,250,.70)}
    .badge-berikutnya .status-dot{background:#60a5fa}

    .row-menunggu{background:rgba(30,41,59,.15)}
    .badge-menunggu{background:rgba(71,85,105,.35);color:#cbd5e1;border-color:rgba(100,116,139,.62)}
    .badge-menunggu .status-dot{background:#94a3b8}

    .badge-selesai{background:rgba(16,185,129,.14);color:#a7f3d0;border-color:rgba(52,211,153,.48)}
    .badge-selesai .status-dot{background:#34d399}

    .badge-dilewati{background:rgba(245,158,11,.15);color:#fde68a;border-color:rgba(251,191,36,.52)}
    .badge-dilewati .status-dot{background:#fbbf24}

    .badge-tidak-perlu{background:rgba(127,29,29,.72);color:#fee2e2;border-color:rgba(248,113,113,.88);box-shadow:0 0 14px rgba(127,29,29,.28)}
    .badge-tidak-perlu .status-dot{background:#ef4444;box-shadow:0 0 0 4px rgba(239,68,68,.14)}

    @media(max-width:768px){
        .status-badge{min-width:94px;padding:6px 9px;font-size:9px}
    }
    </style>

</head>
<body class="p-4 md:p-6 min-h-screen flex flex-col bg-bg_dark text-slate-100 font-sans">
    <header class="max-w-[1400px] mx-auto w-full bg-bg_panel border border-border_dark rounded-2xl p-4 mb-6 shadow-xl">
        <div class="flex flex-col xl:flex-row xl:items-center xl:justify-between gap-4">
            <div class="flex flex-col sm:flex-row sm:items-center gap-4 flex-wrap">
                <div>
                    <div class="flex items-center gap-2 mb-1">
                        <span class="text-[9px] font-black uppercase tracking-widest text-emerald-300 bg-emerald-500/10 border border-emerald-500/30 rounded-full px-2 py-1">Tanpa Login · Read Only</span>
                    </div>
                    <h1 class="text-lg sm:text-xl font-black text-white uppercase tracking-wider">Urutan Main / Panitera</h1>
                    <p class="text-xs text-slate-400 mt-1">Antrian pertandingan mengikuti rundown dan tampilan Drawing terbaru.</p>
                </div>
            </div>

            <div class="flex flex-wrap items-end gap-2">
                <div class="flex flex-col">
                    <label for="courtSelector" class="block text-[9px] font-bold text-slate-400 uppercase tracking-widest mb-1">Gelanggang Aktif</label>
                    <select id="courtSelector" onchange="gantiCourt(this.value)" class="bg-slate-950 text-white border border-blue-500/60 rounded-xl px-3 py-2.5 text-xs font-black outline-none min-w-[210px]">
                        <?php for ($i = 1; $i <= $jumlah_court; $i++): $label = courtCodeOfficial($i); ?>
                            <option value="<?= $i ?>" <?= $i === $court_id_terpilih ? 'selected' : '' ?>>COURT <?= $i ?> · MATRAS <?= htmlspecialchars($label) ?></option>
                        <?php endfor; ?>
                    </select>
                </div>
                <button type="button" onclick="window.location.reload()" class="bg-slate-800 hover:bg-slate-700 border border-slate-700 text-slate-200 text-xs font-black px-4 py-2.5 rounded-xl transition">↻ Refresh</button>
                <a href="dashboard_pantau_jadwal.php" class="bg-slate-800 hover:bg-slate-700 border border-slate-700 text-slate-300 text-xs font-bold px-4 py-2.5 rounded-xl transition">Pilih Court</a>
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 mt-5">
            <div class="rounded-xl border border-blue-500/30 bg-blue-500/10 p-3">
                <div class="text-[9px] uppercase tracking-widest font-black text-blue-300">Gelanggang</div>
                <div class="text-lg font-black text-white mt-1">COURT <?= (int)$court_id_terpilih ?> · MATRAS <?= htmlspecialchars($court_code) ?></div>
            </div>
            <div class="rounded-xl border border-slate-700 bg-slate-900/70 p-3">
                <div class="text-[9px] uppercase tracking-widest font-black text-slate-500">Progress Jadwal</div>
                <div id="official-progress" class="text-lg font-black text-white mt-1"><?= (int)$total_selesai ?> / <?= (int)$total_partai ?> selesai</div>
            </div>
            <div class="rounded-xl border border-emerald-500/30 bg-emerald-500/10 p-3">
                <div class="text-[9px] uppercase tracking-widest font-black text-emerald-300">Bertanding</div>
                <div id="official-current-summary" class="text-sm font-black text-white mt-1">
                    <?= $penugasan_bertanding ? '#'.(int)$penugasan_bertanding['urutan'].' · '.htmlspecialchars($penugasan_bertanding['nama_kategori']) : 'Semua penugasan selesai' ?>
                </div>
                <div id="official-next-summary" class="text-[9px] text-blue-300 mt-1.5 <?= $penugasan_berikutnya ? '' : 'hidden' ?>">
                    <?= $penugasan_berikutnya ? 'Berikutnya: #'.(int)$penugasan_berikutnya['urutan'].' · '.htmlspecialchars($penugasan_berikutnya['nama_kategori']) : '' ?>
                </div>
            </div>
        </div>
    </header>

    <?php if (!empty($system_errors)): ?>
    <div class="max-w-[1400px] mx-auto w-full mb-4 rounded-xl border border-amber-500/30 bg-amber-500/10 p-3 text-xs text-amber-200">
        <?= htmlspecialchars(implode(' | ', $system_errors)) ?>
    </div>
    <?php endif; ?>

    <main class="max-w-[1400px] mx-auto w-full flex-1">
        <section class="bg-bg_panel border border-border_dark rounded-2xl p-4 sm:p-5 shadow-xl">
            <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                <div>
                    <h2 class="text-sm font-black text-white uppercase tracking-widest">Pemanggilan Panitera · Court <?= (int)$court_id_terpilih ?> · Matras <?= htmlspecialchars($court_code) ?></h2>
                    <p class="text-[10px] text-slate-500 mt-1">Sumber: urutan main/rundown aktif. Kelas yang sama digabung hanya bila berurutan; urutan pertandingan tidak diubah.</p>
                </div>
                <div class="flex items-center gap-2 flex-wrap"><span class="px-2 py-1 rounded-full bg-emerald-500/10 border border-emerald-500/30 text-emerald-300 text-[9px] font-black uppercase">D2.4C</span><span class="px-3 py-1.5 rounded-full bg-cyan-500/10 border border-cyan-500/30 text-cyan-300 text-[10px] font-black uppercase">Jumlah Court aktif: <?= (int)$jumlah_court ?></span><span id="official-live-state" class="px-3 py-1.5 rounded-full bg-emerald-500/10 border border-emerald-500/30 text-emerald-300 text-[9px] font-black uppercase">● LIVE</span></div>
            </div>

            <div id="panitera-call-list" class="space-y-4">
                <?php if (empty($opV17CallGroups)): ?>
                    <div id="panitera-call-empty" class="rounded-2xl border border-emerald-500/25 bg-emerald-500/10 px-5 py-8 text-center">
                        <div class="text-lg font-black text-emerald-300">✅ SEMUA PARTAI PADA COURT INI SELESAI</div>
                        <div class="mt-1 text-xs text-emerald-200/70">Tidak ada peserta yang perlu dipanggil.</div>
                    </div>
                <?php else: ?>
                    <div id="panitera-call-empty" class="hidden rounded-2xl border border-emerald-500/25 bg-emerald-500/10 px-5 py-8 text-center">
                        <div class="text-lg font-black text-emerald-300">✅ SEMUA PARTAI PADA COURT INI SELESAI</div>
                        <div class="mt-1 text-xs text-emerald-200/70">Tidak ada peserta yang perlu dipanggil.</div>
                    </div>
                    <?php $nomorBlok = 0; foreach ($opV17CallGroups as $group): $nomorBlok++; ?>
                        <article data-call-group="1" class="rounded-2xl border <?= $group['is_randori'] ? 'border-red-900/50 bg-red-950/10' : 'border-indigo-900/50 bg-indigo-950/10' ?> overflow-hidden shadow-lg">
                            <div class="px-4 sm:px-5 py-4 border-b border-slate-800 bg-slate-950/45">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="call-group-number flex h-7 min-w-7 items-center justify-center rounded-lg bg-slate-800 px-2 text-xs font-black text-white"><?= $nomorBlok ?></span>
                                    <span class="text-[10px] font-black uppercase tracking-[0.16em] <?= $group['is_randori'] ? 'text-red-300' : 'text-indigo-300' ?>">
                                        <?= htmlspecialchars(strtoupper((string)$group['jenis'])) ?>
                                    </span>
                                </div>
                                <div class="mt-1.5 flex flex-wrap items-center gap-2">
                                    <h3 class="text-base sm:text-lg font-black uppercase text-white"><?= htmlspecialchars($group['kelas']) ?></h3>
                                    <?php if (!$group['is_randori'] && trim((string)$group['stage']) !== ''): ?>
                                        <span class="inline-flex rounded-lg border border-amber-500/40 bg-amber-500/10 px-2.5 py-1 text-[10px] font-black uppercase tracking-wide text-amber-300">
                                            <?= htmlspecialchars($group['stage']) ?>
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <div class="divide-y divide-slate-800/80">
                                <?php foreach ($group['items'] as $idxItem => $it): ?>
                                    <?php if ($group['is_randori']): ?>
                                        <div data-call-item-id="<?= (int)$it['id'] ?>" class="call-item px-4 sm:px-5 py-4">
                                            <div class="flex flex-wrap items-center gap-2 mb-2">
                                                <span class="call-item-number text-xs font-black text-slate-500"><?= ($idxItem + 1) ?>.</span>
                                                <span class="inline-flex rounded-lg border border-amber-500/40 bg-amber-500/10 px-2.5 py-1 text-[10px] font-black uppercase tracking-wide text-amber-300">
                                                    <?= htmlspecialchars($it['game']) ?>
                                                </span>
                                            </div>
                                            <div class="grid grid-cols-1 md:grid-cols-[1fr_auto_1fr] gap-2 md:gap-4 items-center">
                                                <div class="rounded-xl border border-red-900/50 bg-red-950/20 px-3 py-3">
                                                    <div class="text-[9px] font-black uppercase tracking-widest text-red-400">Pita Merah</div>
                                                    <div id="call-merah-<?= (int)$it['id'] ?>" class="mt-1 text-sm font-black uppercase text-white"><?= htmlspecialchars($it['merah']) ?></div>
                                                </div>
                                                <div class="text-center text-xs font-black text-slate-500">VS</div>
                                                <div class="rounded-xl border border-slate-700 bg-slate-900/70 px-3 py-3">
                                                    <div class="text-[9px] font-black uppercase tracking-widest text-slate-400">Pita Putih</div>
                                                    <div id="call-putih-<?= (int)$it['id'] ?>" class="mt-1 text-sm font-black uppercase text-white"><?= htmlspecialchars($it['putih']) ?></div>
                                                </div>
                                            </div>
                                        </div>
                                    <?php else: ?>
                                        <div data-call-item-id="<?= (int)$it['id'] ?>" class="call-item flex items-start gap-3 px-4 sm:px-5 py-3">
                                            <span class="call-item-number mt-0.5 flex h-7 min-w-7 items-center justify-center rounded-full border border-indigo-700/60 bg-indigo-950/50 px-2 text-xs font-black text-indigo-300">
                                                <?= ($idxItem + 1) ?>
                                            </span>
                                            <div class="min-w-0 flex-1">
                                                <div id="call-merah-<?= (int)$it['id'] ?>" class="text-sm sm:text-base font-black uppercase leading-snug text-white"><?= htmlspecialchars($it['merah']) ?></div>
                                                <?php if (trim((string)$it['putih']) !== '' && trim((string)$it['putih']) !== '-'): ?>
                                                    <div class="mt-1 text-xs font-bold text-slate-400">VS <span id="call-putih-<?= (int)$it['id'] ?>"><?= htmlspecialchars($it['putih']) ?></span></div>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </div>
                        </article>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
            </div>
        </section>

        <div class="mt-4 rounded-xl border border-emerald-500/20 bg-emerald-500/5 p-3 text-[10px] sm:text-xs text-emerald-200/80">
            📣 <strong>Mode Pemanggilan Panitera:</strong> daftar hanya menampilkan partai yang belum selesai dan mengikuti urutan main aktif. Halaman ini tidak mengubah data pertandingan.
        </div>
    </main>

<script>
function gantiCourt(court) {
    const n = parseInt(court || '1', 10);
    const url = new URL(window.location.href);
    url.searchParams.set('court', Number.isFinite(n) && n > 0 ? n : 1);
    window.location.href = url.toString();
}

// ============================================================
// OPTIMASI OFFICIAL V2 - AJAX POLLING RINGAN, TANPA FULL RELOAD
// ============================================================
const OFFICIAL_COURT = <?= (int)$court_id_terpilih ?>;
const OFFICIAL_BASE_MS = 3500;
const OFFICIAL_MAX_BACKOFF_MS = 15000;
let officialPollTimer = null;
let officialAbort = null;
let officialFailCount = 0;

function officialEsc(v) {
    return String(v ?? '').replace(/[&<>'"]/g, ch => ({'&':'&amp;','<':'&lt;','>':'&gt;',"'":'&#039;','"':'&quot;'}[ch]));
}

function officialSetLiveState(mode, text) {
    const el = document.getElementById('official-live-state');
    if (!el) return;
    el.textContent = text;
    el.className = 'px-3 py-1.5 rounded-full text-[9px] font-black uppercase border ' + (
        mode === 'ok'
            ? 'bg-emerald-500/10 border-emerald-500/30 text-emerald-300'
            : mode === 'wait'
                ? 'bg-amber-500/10 border-amber-500/30 text-amber-300'
                : 'bg-red-500/10 border-red-500/30 text-red-300'
    );
}

function officialApplyRowStatus(id, state) {
    const row = document.getElementById('official-row-' + id);
    const badge = document.getElementById('official-status-' + id);
    if (!row || !badge) return;

    row.classList.remove('row-bertanding','row-berikutnya','row-menunggu');
    badge.classList.remove('badge-bertanding','badge-berikutnya','badge-menunggu','badge-selesai','badge-dilewati','badge-tidak-perlu');

    let label = 'MENUNGGU';
    let badgeClass = 'badge-menunggu';
    let rowClass = 'row-menunggu';
    if (state === 'not_required') { label = 'TIDAK PERLU MAIN'; badgeClass = 'badge-tidak-perlu'; rowClass = ''; }
    else if (state === 'done') { label = 'SELESAI'; badgeClass = 'badge-selesai'; rowClass = ''; }
    else if (state === 'skipped') { label = 'DILEWATI'; badgeClass = 'badge-dilewati'; rowClass = ''; }
    else if (state === 'current') { label = 'BERTANDING'; badgeClass = 'badge-bertanding'; rowClass = 'row-bertanding'; }
    else if (state === 'next') { label = 'BERIKUTNYA'; badgeClass = 'badge-berikutnya'; rowClass = 'row-berikutnya'; }

    badge.classList.add(badgeClass);
    if (rowClass) row.classList.add(rowClass);
    const labelEl = badge.querySelector('.official-status-label');
    if (labelEl) labelEl.textContent = label;
}

// V20: pertahankan kontingen yang sudah lengkap jika API mengirim nama yang sama tanpa suffix.
function opV20LabelParts(v) {
    const s=String(v||'').trim();
    const m=s.match(/^(.*?)\s+\(([^()]*)\)$/);
    return {name:m?m[1].trim():s,team:m?m[2].trim():''};
}
function opV20Norm(v) { return String(v||'').trim().replace(/\s+/g,' ').toLowerCase(); }
function opV20Pending(v) {
    const s=String(v||'').trim();
    if (!s || s==='-' || /^BYE\b/i.test(s)) return false;
    const p=opV20LabelParts(s);
    return /^(?:Pemenang|Kalah|Winner|Loser|Juara|Runner[ -]?up|Peringkat|Lolos)\s|^(?:PASANGAN|PESERTA|ATLET|REGU)\s*#|^TBD\b/i.test(s) || !p.team || ['-','—','kontingen belum tercatat','belum tercatat','perlu verifikasi'].includes(opV20Norm(p.team));
}
function opV20KeepTeam(oldValue,newValue) {
    const old=opV20LabelParts(oldValue), next=opV20LabelParts(newValue);
    if (!opV20Pending(oldValue) && opV20Pending(newValue) && opV20Norm(old.name)===opV20Norm(next.name)) return oldValue;
    return newValue;
}
let opV20LastIdentity=0, opV20IdentityBusy=false, opV20Cursor=0;
async function opV20SyncIdentity(done,skipped) {
    if (document.hidden || opV20IdentityBusy || Date.now()-opV20LastIdentity<9000) return;
    const ids=[];
    document.querySelectorAll('[data-call-item-id]').forEach(row=>{
        const id=Number(row.getAttribute('data-call-item-id'));
        if(!id || done.has(id)||skipped.has(id)) return;
        const m=document.getElementById('call-merah-'+id), p=document.getElementById('call-putih-'+id);
        if ((m && opV20Pending(m.textContent)) || (p && opV20Pending(p.textContent))) ids.push(id);
    });
    if(!ids.length) return;
    if(opV20Cursor>=ids.length) opV20Cursor=0;
    const batch=ids.slice(opV20Cursor,opV20Cursor+150); opV20Cursor+=batch.length;
    // Jangan memblokir polling status atau menambah query jika identitas sudah lengkap.
    opV20IdentityBusy=true; opV20LastIdentity=Date.now();
    const controller=new AbortController(), timeout=setTimeout(()=>controller.abort(),6000);
    try {
        const url=new URL(window.location.href); url.searchParams.set('op_v20_identity','1'); url.searchParams.set('ids',batch.join(','));
        const res=await fetch(url.toString(),{cache:'no-store',signal:controller.signal,headers:{Accept:'application/json'}});
        if(!res.ok) return;
        const data=await res.json(); if(data.status!=='success') return;
        for(const item of (data.items||[])) {
            for(const side of ['merah','putih']) {
                const el=document.getElementById('call-'+side+'-'+item.id);
                if(!el || !item[side] || !opV20Pending(el.textContent)) continue;
                // Sumber rundown terbaru; tidak mengganti nama yang sudah lengkap akibat respons terlambat.
                el.textContent=opV20KeepTeam(el.textContent,String(item[side]));
            }
        }
    } catch(e) { /* kegagalan identitas tidak mengganggu status V19 */ }
    finally { clearTimeout(timeout);opV20IdentityBusy=false; }
}

function officialUpdateParticipant(item) {
    if (!item || !item.id) return;
    const rawMerah = String(item.merah || '-');
    const rawPutih = String(item.putih || '-');
    const isPlaceholder = (v) => /\b(?:PASANGAN|PESERTA|ATLET|REGU)\s*#\s*\d+\b/i.test(String(v || ''));
    if (isPlaceholder(rawMerah) || isPlaceholder(rawPutih)) return;
    const merah = officialEsc(rawMerah);
    const putih = officialEsc(rawPutih);
    const el = document.getElementById('official-participant-' + item.id);
    if (el) el.innerHTML = merah + ((putih && putih !== '-') ? '<span class="text-slate-500 font-bold mx-1">VS</span>' + putih : '');
    const callM = document.getElementById('call-merah-' + item.id);
    const callP = document.getElementById('call-putih-' + item.id);
    if (callM) callM.textContent = opV20KeepTeam(callM.textContent,rawMerah);
    if (callP) callP.textContent = opV20KeepTeam(callP.textContent,rawPutih);
}

function officialSyncPaniteraCall(done, skipped) {
    const groups = Array.from(document.querySelectorAll('[data-call-group="1"]'));
    groups.forEach(group => {
        const items = Array.from(group.querySelectorAll('[data-call-item-id]'));
        let visibleIndex = 0;
        items.forEach(item => {
            const id = Number(item.getAttribute('data-call-item-id') || 0);
            const hidden = !id || done.has(id) || skipped.has(id);
            item.style.display = hidden ? 'none' : '';
            if (!hidden) {
                visibleIndex++;
                const no = item.querySelector('.call-item-number');
                if (no) no.textContent = no.classList.contains('rounded-full') ? String(visibleIndex) : (visibleIndex + '.');
            }
        });
        group.style.display = visibleIndex > 0 ? '' : 'none';
    });
    let groupNo = 0;
    groups.forEach(group => {
        if (group.style.display === 'none') return;
        groupNo++;
        const no = group.querySelector('.call-group-number');
        if (no) no.textContent = String(groupNo);
    });
    const empty = document.getElementById('panitera-call-empty');
    if (empty) empty.classList.toggle('hidden', groupNo > 0);
}

function officialApplyPayload(data) {
    if (!data || data.status !== 'success') {
        throw new Error(data?.message || 'Status tidak valid');
    }

    const done = new Set((data.done_ids || []).map(Number));
    const skipped = new Set((data.skipped_ids || []).map(Number));

    // V19:
    // Tampilan Panitera V17/V18 memakai grouped cards, bukan tabel <tr>.
    // Karena itu progress/current/next wajib memakai payload API,
    // sedangkan grouped cards cukup disembunyikan berdasarkan done/skipped.
    officialSyncPaniteraCall(done, skipped);

    const currentId = Number(data.current?.id || 0);
    const nextId = Number(data.next?.id || 0);

    if (data.current) officialUpdateParticipant(data.current);
    if (data.next) officialUpdateParticipant(data.next);
    opV20SyncIdentity(done,skipped);

    const total = Math.max(0, Number(data.total_partai || 0));
    const selesai = Math.max(0, Number(data.total_selesai || 0));

    const progress = document.getElementById('official-progress');
    if (progress) progress.textContent = `${selesai} / ${total} selesai`;

    const currentSummary = document.getElementById('official-current-summary');
    if (currentSummary) {
        if (data.current && currentId > 0) {
            currentSummary.textContent =
                `#${Number(data.current.urutan || 0)} · ${String(data.current.nama_kategori || '')}`;
        } else if (total > 0 && selesai >= total) {
            currentSummary.textContent = 'Semua penugasan selesai';
        } else {
            currentSummary.textContent = 'Menunggu partai berikutnya';
        }
    }

    const nextSummary = document.getElementById('official-next-summary');
    if (nextSummary) {
        if (data.next && nextId > 0) {
            nextSummary.textContent =
                `Berikutnya: #${Number(data.next.urutan || 0)} · ${String(data.next.nama_kategori || '')}`;
            nextSummary.classList.remove('hidden');
        } else {
            nextSummary.textContent = '';
            nextSummary.classList.add('hidden');
        }
    }

    officialSetLiveState('ok', '● LIVE');
}

async function officialPollNow() {
    if (document.hidden) return;
    if (officialAbort) officialAbort.abort();
    officialAbort = new AbortController();
    const timeout = setTimeout(() => officialAbort.abort(), 6000);

    try {
        const res = await fetch(`api_urutanmain_official.php?scope=panitera&court=${encodeURIComponent(OFFICIAL_COURT)}&_=${Date.now()}`, {
            method: 'GET',
            cache: 'no-store',
            signal: officialAbort.signal,
            headers: { 'Accept': 'application/json' }
        });
        if (!res.ok) throw new Error('HTTP ' + res.status);
        const data = await res.json();
        officialApplyPayload(data);
        officialFailCount = 0;
    } catch (err) {
        if (err?.name !== 'AbortError') officialFailCount++;
        officialSetLiveState(officialFailCount >= 2 ? 'error' : 'wait', officialFailCount >= 2 ? '● KONEKSI TERGANGGU' : '● MENYAMBUNG');
    } finally {
        clearTimeout(timeout);
        officialAbort = null;
        officialScheduleNext();
    }
}

function officialScheduleNext(immediate = false) {
    if (officialPollTimer) clearTimeout(officialPollTimer);
    if (document.hidden) return;
    const backoff = Math.min(OFFICIAL_MAX_BACKOFF_MS, OFFICIAL_BASE_MS * Math.max(1, officialFailCount + 1));
    // Jitter mencegah ratusan HP menembak server pada milidetik yang sama.
    const jitter = Math.floor(Math.random() * 1200);
    officialPollTimer = setTimeout(officialPollNow, immediate ? 150 : backoff + jitter);
}

document.addEventListener('visibilitychange', () => {
    if (document.hidden) {
        if (officialPollTimer) clearTimeout(officialPollTimer);
        if (officialAbort) officialAbort.abort();
    } else {
        officialScheduleNext(true);
    }
});

officialScheduleNext(true);
</script>
</body>
</html>
