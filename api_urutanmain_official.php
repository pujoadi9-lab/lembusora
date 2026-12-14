<?php
// api_urutanmain_official.php
// V7 DUAL SCOPE
// - Default: mode Manager Official, tetap official_generated_day + cache 4 detik.
// - scope=panitera: seluruh rundown Court, tanpa filter hari dan tanpa cache 4 detik.
//   Dipakai khusus urutanmain.php grouped-call.
// HEMAT SERVER V6 - endpoint polling read-only Manager Official; hari resmi sinkron dengan official_generated_day.
// V14 DRAWING V72 SYNC: label Game/Pool/Final Stage mengikuti Drawing terbaru; G-x tetap internal.
// V6: resolver placeholder peserta legacy agar polling tidak mengembalikan PASANGAN #xxx.
// Cache 4 detik per Court agar banyak HP tidak menembak MySQL bersamaan.

declare(strict_types=1);
require_once __DIR__ . '/config.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    http_response_code(405);
    echo json_encode(['status'=>'error','message'=>'Method tidak diizinkan.']);
    exit;
}
if (session_status() === PHP_SESSION_ACTIVE) @session_write_close();

function officialApiIsBye(array $row): bool {
    $m = strtoupper(trim((string)($row['atlet_merah'] ?? '')));
    $p = strtoupper(trim((string)($row['atlet_putih'] ?? '')));
    $km = strtoupper(trim((string)($row['kontingen_merah'] ?? '')));
    $kp = strtoupper(trim((string)($row['kontingen_putih'] ?? '')));
    $jenis = strtolower(trim((string)($row['jenis_lomba'] ?? '')));
    $kategori = strtolower(trim((string)($row['nama_kategori'] ?? '')));
    if (strpos($m, 'BYE') !== false || strpos($p, 'BYE') !== false
        || strpos($km, 'BYE') !== false || strpos($kp, 'BYE') !== false) return true;
    $isEmbu = (strpos($jenis, 'embu') !== false || strpos($kategori, 'embu') !== false);
    if ($isEmbu) return ($m === '' || $m === '-');
    return ($m === '' || $m === '-' || $p === '' || $p === '-');
}

// ============================================================================
// DRAWING V72 SYNC V14
// Tampilan Urutan Main mengikuti label visual Drawing terbaru.
// - Randori multi-pool: Game visual reset mulai 1 di tiap Pool.
// - G-x tetap ID internal global dan tidak diubah.
// - Final crossover: QF / Semifinal / Grand Final mengikuti Drawing V72.
// - Embu: Pool / Game / Urutan Tampil dibaca dari hasil_drawing bila dapat dipetakan.
// ============================================================================
function officialApiDrawingV72CleanName(string $raw): string {
    $raw = trim($raw);
    if ($raw === '' || $raw === '-') return '';
    $raw = preg_replace('/\s*\([^)]*\)\s*$/u', '', $raw) ?? $raw;
    $parts = preg_split('/\s*(?:&|\bdan\b)\s*/iu', $raw, 2, PREG_SPLIT_NO_EMPTY);
    return trim((string)($parts[0] ?? $raw));
}

function officialApiDrawingV72ParticipantCount(PDO $pdo, int $kelasId): int {
    static $cache = [];
    if ($kelasId <= 0) return 0;
    if (array_key_exists($kelasId, $cache)) return $cache[$kelasId];
    try {
        $st = $pdo->prepare("SELECT COUNT(*) FROM hasil_drawing WHERE kelas_id=?");
        $st->execute([$kelasId]);
        return $cache[$kelasId] = (int)$st->fetchColumn();
    } catch (Throwable $e) {
        return $cache[$kelasId] = 0;
    }
}

function officialApiDrawingV72EmbuMeta(PDO $pdo, array $row): array {
    $kelasId = (int)($row['master_kelas_id'] ?? 0);
    if ($kelasId <= 0) return [];

    $raw = officialApiDrawingV72CleanName((string)($row['atlet_merah'] ?? ''));
    if ($raw === '' || preg_match('/^(?:Pemenang|Kalah|Loser)\s+G-/i', $raw)) return [];

    static $cache = [];
    $key = $kelasId . '|' . (function_exists('mb_strtoupper') ? mb_strtoupper($raw,'UTF-8') : strtoupper($raw));
    if (array_key_exists($key, $cache)) return $cache[$key];

    $queries = [
        "SELECT hd.babak,hd.nomor_undian
         FROM hasil_drawing hd
         JOIN pendaftaran_atlet pa ON pa.id=hd.peserta_id
         JOIN atlet a ON a.id=pa.atlet_id
         WHERE hd.kelas_id=? AND LOWER(TRIM(a.nama_lengkap))=LOWER(TRIM(?))
         ORDER BY hd.id ASC LIMIT 1",
        "SELECT hd.babak,hd.nomor_undian
         FROM hasil_drawing hd
         JOIN pemetaan_by_name pbn ON pbn.id=hd.peserta_id
         JOIN atlet a ON a.id=pbn.atlet_id
         WHERE hd.kelas_id=? AND LOWER(TRIM(a.nama_lengkap))=LOWER(TRIM(?))
         ORDER BY hd.id ASC LIMIT 1",
        "SELECT hd.babak,hd.nomor_undian
         FROM hasil_drawing hd
         JOIN atlet a ON a.id=hd.peserta_id
         WHERE hd.kelas_id=? AND LOWER(TRIM(a.nama_lengkap))=LOWER(TRIM(?))
         ORDER BY hd.id ASC LIMIT 1"
    ];
    foreach ($queries as $sql) {
        try {
            $st = $pdo->prepare($sql);
            $st->execute([$kelasId,$raw]);
            if ($r = $st->fetch(PDO::FETCH_ASSOC)) {
                return $cache[$key] = [
                    'babak' => strtoupper(trim((string)($r['babak'] ?? ''))),
                    'nomor' => max(0,(int)($r['nomor_undian'] ?? 0))
                ];
            }
        } catch (Throwable $e) {}
    }
    return $cache[$key] = [];
}

function officialApiDrawingV72GameLabel(PDO $pdo, array $row): string {
    $ket = trim((string)($row['keterangan_partai'] ?? ''));
    $jenis = strtolower(trim((string)($row['jenis_lomba'] ?? '')));
    $kategori = strtolower(trim((string)($row['nama_kategori'] ?? '')));
    $isRandori = (strpos($jenis,'randori') !== false || strpos($kategori,'randori') !== false);
    $isEmbu = (strpos($jenis,'embu') !== false || strpos($kategori,'embu') !== false);
    $kelasId = (int)($row['master_kelas_id'] ?? 0);

    // 1) Randori V72: G-x internal -> Pool/Game visual lokal.
    if ($isRandori && preg_match('/\bG-?\s*(\d+)\b/i', $ket, $gm)) {
        $g = (int)$gm[1];
        $n = officialApiDrawingV72ParticipantCount($pdo,$kelasId);
        $poolCount = ($n >= 17 && $n <= 32) ? 4 : (($n >= 9 && $n <= 16) ? 2 : 1);

        if ($poolCount > 1 && $g > 0) {
            $counts = array_fill(0,$poolCount,0);
            for ($i=0; $i<$n; $i++) $counts[$i % $poolCount]++;

            $cursor = 1;
            for ($p=0; $p<$poolCount; $p++) {
                $size = 2;
                while ($size < max(2,$counts[$p])) $size *= 2;
                $games = $size - 1;
                if ($g >= $cursor && $g < $cursor + $games) {
                    $local = $g - $cursor + 1;
                    $pool = chr(65 + $p);
                    return 'Pool ' . $pool . ' · Game ' . $local;
                }
                $cursor += $games;
            }

            $offset = $g - $cursor + 1;
            if ($poolCount === 2) {
                if ($offset === 1 || $offset === 2) return 'Semifinal ' . $offset;
                if ($offset === 3) return 'Grand Final';
            } elseif ($poolCount === 4) {
                if ($offset >= 1 && $offset <= 4) return 'QF ' . $offset;
                if ($offset === 5 || $offset === 6) return 'Semifinal ' . ($offset - 4);
                if ($offset === 7) return 'Grand Final';
            }
        }
    }

    // 2) Embu: utamakan hasil drawing resmi.
    if ($isEmbu) {
        $meta = officialApiDrawingV72EmbuMeta($pdo,$row);
        $babak = (string)($meta['babak'] ?? '');
        $nomor = (int)($meta['nomor'] ?? 0);
        if (preg_match('/^POOL_([A-I])$/', $babak, $m)) {
            return 'Pool ' . $m[1] . ($nomor > 0 ? ' · Urutan ' . $nomor : '');
        }
        if ($babak === 'GAME_1') return 'Game 1' . ($nomor > 0 ? ' · Urutan ' . $nomor : '');
        if ($babak === 'GAME_2') return 'Game 2' . ($nomor > 0 ? ' · Urutan ' . $nomor : '');
        if ($babak === 'FINAL_LANGSUNG') return $nomor > 0 ? 'Urutan Tampil ' . $nomor : 'Final Langsung';
    }

    // 3) Bila keterangan rundown sudah menyimpan label Pool/Game, gunakan itu.
    if (preg_match('/\bPOOL[_\s-]*([A-I])\b/i',$ket,$m)) return 'Pool ' . strtoupper($m[1]);
    if (preg_match('/\b(?:GAME|PENAMPILAN|BABAK)[_\s-]*([12])\b/i',$ket,$m)) return 'Game ' . (int)$m[1];

    // 4) Fallback lama tetap dipertahankan.
    $ket0 = trim((string)($row['keterangan_partai'] ?? ''));
    if (preg_match('/\bG-?\s*(\d+)\b/i',$ket0,$m)) return 'G-'.(int)$m[1];
    return !empty($row['urutan']) ? 'Partai #'.(int)$row['urutan'] : '-';
}

function officialApiDisplayName(string $name, string $kontingen): string {
    $name = trim($name); $kontingen = trim($kontingen);
    if ($name === '') $name = '-';
    if ($kontingen !== '' && $kontingen !== '-'
        && strpos($name, '(' . $kontingen . ')') === false
        && stripos($name, 'Pemenang G-') === false
        && stripos($name, 'Kalah G-') === false
        && stripos($name, 'Loser G-') === false
        && stripos($name, 'BYE') === false) {
        $name .= ' (' . $kontingen . ')';
    }
    return $name;
}

function officialApiResolveLegacyParticipant(PDO $pdo, string $label, int $kelasId): string {
    $label=trim($label);
    if($label===''||$label==='-') return $label;
    if(!preg_match('/^(?:PASANGAN|PESERTA|ATLET|REGU)\s*#\s*(\d+)$/i',$label,$m)) return $label;
    $pesertaId=(int)$m[1]; if($pesertaId<=0) return $label;
    static $cache=[]; $key=$kelasId.':'.$pesertaId.':'.strtoupper($label);
    if(array_key_exists($key,$cache)) return $cache[$key];

    if($kelasId>0){
        try{
            $st=$pdo->prepare("SELECT a1.nama_lengkap AS nama_1,a2.nama_lengkap AS nama_2
                              FROM hasil_drawing hd
                              LEFT JOIN pemetaan_by_name pbn ON pbn.id=hd.peserta_id
                              LEFT JOIN atlet a1 ON a1.id=pbn.atlet_id
                              LEFT JOIN atlet a2 ON a2.id=hd.atlet_2_id
                              WHERE hd.kelas_id=? AND hd.peserta_id=? ORDER BY hd.id ASC LIMIT 1");
            $st->execute([$kelasId,$pesertaId]);
            if($r=$st->fetch(PDO::FETCH_ASSOC)){
                $n1=trim((string)($r['nama_1']??'')); $n2=trim((string)($r['nama_2']??''));
                if($n1!==''&&$n2!=='') return $cache[$key]=$n1.' & '.$n2;
                if($n1!=='') return $cache[$key]=$n1;
            }
        }catch(Throwable $e){}
    }
    try{
        $st=$pdo->prepare("SELECT a.nama_lengkap FROM pemetaan_by_name pbn JOIN atlet a ON a.id=pbn.atlet_id WHERE pbn.id=? LIMIT 1");
        $st->execute([$pesertaId]); $n=trim((string)$st->fetchColumn()); if($n!=='') return $cache[$key]=$n;
    }catch(Throwable $e){}
    try{
        $st=$pdo->prepare("SELECT a.nama_lengkap FROM pendaftaran_atlet pa JOIN atlet a ON a.id=pa.atlet_id WHERE pa.id=? OR pa.atlet_id=? ORDER BY (pa.atlet_id=?) DESC LIMIT 1");
        $st->execute([$pesertaId,$pesertaId,$pesertaId]); $n=trim((string)$st->fetchColumn()); if($n!=='') return $cache[$key]=$n;
    }catch(Throwable $e){}
    try{
        $st=$pdo->prepare("SELECT nama_lengkap FROM atlet WHERE id=? LIMIT 1"); $st->execute([$pesertaId]);
        $n=trim((string)$st->fetchColumn()); if($n!=='') return $cache[$key]=$n;
    }catch(Throwable $e){}
    return $cache[$key]=$label;
}


// OFFICIALAPIV7 BERPASANGAN V9 — tampilkan dua atlet untuk kelas Embu Berpasangan.
function officialApiV7IsPairCategory(array $row): bool {
    $k = function_exists('mb_strtolower') ? mb_strtolower(trim((string)($row['nama_kategori'] ?? '')), 'UTF-8') : strtolower(trim((string)($row['nama_kategori'] ?? '')));
    return (strpos($k, 'berpasangan') !== false || strpos($k, 'pasangan') !== false) && strpos($k, 'beregu') === false;
}

function officialApiV7CleanAthleteName(string $name): string {
    $name = preg_replace('/\s*\([^)]*\)\s*$/u', '', trim($name)) ?? trim($name);
    return preg_replace('/\s+/u', ' ', $name) ?? $name;
}

function officialApiV7DirectDrawingPair(PDO $pdo, array $row, string $raw): string {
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


// OFFICIAL API V8 — pasangan authoritative dari hasil_drawing, juga untuk raw yang sudah berupa nama atlet pertama.
function officialApiV8DrawingPair(PDO $pdo, array $row, string $raw): string {
    if(!officialApiV7IsPairCategory($row)) return '';
    $kelasId=(int)($row['master_kelas_id']??0); if($kelasId<=0) return '';
    $rawClean=officialApiV7CleanAthleteName(trim($raw));
    $placeholderId=0;
    if(preg_match('/\b(?:PASANGAN|PESERTA|ATLET)\s*#\s*(\d+)\b/i',$raw,$m)) $placeholderId=(int)$m[1];
    try {
        $st=$pdo->prepare("SELECT hd.id,hd.peserta_id,hd.atlet_2_id,
                                  apa.nama_lengkap AS pa_nama,apb.nama_lengkap AS pbn_nama,aid.nama_lengkap AS direct_nama,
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
        foreach($st->fetchAll(PDO::FETCH_ASSOC)?:[] as $hd){
            $first=''; foreach(['pa_nama','pbn_nama','direct_nama'] as $f){$v=trim((string)($hd[$f]??''));if($v!==''){$first=$v;break;}}
            $match=false;
            if($placeholderId>0 && ($placeholderId===(int)($hd['id']??0) || $placeholderId===(int)($hd['peserta_id']??0))) $match=true;
            if(!$match && $rawClean!=='' && !preg_match('/^(?:Pemenang|Kalah|Loser)\s+G-/i',$rawClean)){
                $a=officialApiV7CleanAthleteName($first); if($a!=='' && strcasecmp($a,$rawClean)===0) $match=true;
            }
            if(!$match) continue;
            $n1=trim($first);$n2=trim((string)($hd['nama_2']??''));
            if($n1!==''&&$n2!==''&&strcasecmp($n1,$n2)!==0) return $n1.' & '.$n2;
        }
    } catch(Throwable $e) {}
    return '';
}


// V11 EXACT DRAWING PAIR RESOLVER
// Meniru algoritma drawing_bagan V58: sumber utama pendaftaran_atlet, fallback pemetaan_by_name,
// group per kontingen lalu pasangan dua-dua sesuai urutan sumber Drawing.
function officialApiV11PairData(PDO $pdo, array $row, string $raw): array {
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


// API V12 — resolver Embu Berpasangan mengikuti pola layar_tv.php yang terbukti bekerja.
function officialApiV10TvPairData(PDO $pdo, array $row, string $raw, string $kontingen=''): array {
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


// OPV13 — PASANGAN #ID authoritative dari pendaftaran_atlet.id.
// Jangan menafsirkan angka placeholder sebagai pemetaan_by_name.id karena namespace ID dapat bentrok.
function officialApiV13AuthoritativePlaceholderPair(PDO $pdo, array $row, string $raw): array {
    if (!officialApiV7IsPairCategory($row)) return [];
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


function officialApiV7PairDisplay(PDO $pdo, array $row, string $raw, string $kontingen=''): string {
    $raw=trim($raw); if($raw===''||$raw==='-') return $raw;
    if(!officialApiV7IsPairCategory($row)) return $raw;
    if(strpos($raw,' & ')!==false || stripos($raw,' dan ')!==false) return $raw;

    $tv=officialApiV10TvPairData($pdo,$row,$raw,$kontingen);
    if(!empty($tv['name'])) return (string)$tv['name'];

    $v11=officialApiV11PairData($pdo,$row,$raw);
    if(!empty($v11['name'])) return (string)$v11['name'];

    $drawingPair=officialApiV8DrawingPair($pdo,$row,$raw);
    if($drawingPair!=='') return $drawingPair;

    $direct=officialApiV7DirectDrawingPair($pdo,$row,$raw);
    if($direct!=='') return $direct;

    $kelasId=(int)($row['master_kelas_id']??0); $kategori=trim((string)($row['nama_kategori']??''));
    $anchorId=0; $kontId=0; $clean=officialApiV7CleanAthleteName($raw);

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

function officialApiGetPublishedDay(PDO $pdo): int {
    try {
        $st = $pdo->prepare("SELECT setting_value FROM pengaturan_sistem WHERE setting_key='official_generated_day' LIMIT 1");
        $st->execute();
        $raw = $st->fetchColumn();
        if ($raw !== false && (int)$raw > 0) return max(1, (int)$raw);
    } catch (Throwable $e) {}
    return 1;
}
function officialApiCacheFile(int $court, int $day): string {
    $base = rtrim((string)sys_get_temp_dir(), DIRECTORY_SEPARATOR);
    return $base . DIRECTORY_SEPARATOR . 'masskenshi_' . substr(sha1(__DIR__), 0, 10) . '_official_schedule_v14_drawing_v72_c' . $court . '_d' . $day . '.json';
}
function officialApiReadCache(string $file, float $ttlSeconds): ?string {
    if (!is_file($file)) return null;
    clearstatcache(true, $file);
    $mtime = @filemtime($file);
    if (!$mtime || (microtime(true) - (float)$mtime) > $ttlSeconds) return null;
    $raw = @file_get_contents($file);
    if (!is_string($raw) || $raw === '') return null;
    $decoded = json_decode($raw, true);
    if (!is_array($decoded) || ($decoded['status'] ?? '') !== 'success') return null;
    $decoded['cache'] = 'hit';
    $decoded['server_ms'] = (int)round(microtime(true) * 1000);
    return json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}
function officialApiWriteCache(string $file, string $json): void {
    $dir = dirname($file);
    if (is_dir($dir) && is_writable($dir)) @file_put_contents($file, $json, LOCK_EX);
}

try {
    $court = max(1, min(26, (int)($_GET['court'] ?? 1)));
    $scope = strtolower(trim((string)($_GET['scope'] ?? 'official')));
    $isPaniteraScope = ($scope === 'panitera');
    $activeDay = officialApiGetPublishedDay($pdo);
    $cacheFile = officialApiCacheFile($court, $activeDay);
    if (!$isPaniteraScope) {
        $cached = officialApiReadCache($cacheFile, 4.0);
        if ($cached !== null) { echo $cached; exit; }
    }

    // Satu sumber kebenaran hari Official: official_generated_day dari proses Generate Jadwal.
    // Tabel official_schedule_display hanya mengatur opsi visual per Court.
    $display = [
        'managed'=>true,'active_day'=>$activeDay,'preview_day'=>0,'preview_enabled'=>false,
        'hide_done'=>false,'max_queue'=>0,'updated_at'=>null,
    ];
    try {
        $stDisp = $pdo->prepare("SELECT hide_selesai,max_antrian,updated_at FROM official_schedule_display WHERE court_id=? LIMIT 1");
        $stDisp->execute([$court]);
        if ($d = $stDisp->fetch(PDO::FETCH_ASSOC)) {
            $display['hide_done'] = !empty($d['hide_selesai']);
            $display['max_queue'] = max(0,(int)($d['max_antrian'] ?? 0));
            $display['updated_at'] = (string)($d['updated_at'] ?? '');
        }
    } catch (Throwable $e) {}

    $dayParams = [$court,$activeDay];
    $courtParams = [$court];

    $stateRows=[];
    $stateAvailable=true;
    try {
        if ($isPaniteraScope) {
            $sql="SELECT ps.rundown_id,ps.status
                  FROM panitera_assignment_state ps
                  INNER JOIN rundown_detail rd ON rd.id=ps.rundown_id AND rd.court=ps.court_id
                  WHERE ps.court_id=?
                    AND ps.status IN ('active','done','skipped')";
            $st=$pdo->prepare($sql); $st->execute($courtParams);
        } else {
            $sql="SELECT ps.rundown_id,ps.status
                  FROM panitera_assignment_state ps
                  INNER JOIN rundown_detail rd ON rd.id=ps.rundown_id AND rd.court=ps.court_id
                  WHERE ps.court_id=? AND rd.hari=?
                    AND ps.status IN ('active','done','skipped')";
            $st=$pdo->prepare($sql); $st->execute($dayParams);
        }
        $stateRows=$st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        $stateAvailable=false;
    }

    $doneIds=[]; $skippedIds=[]; $activeIds=[];
    foreach ($stateRows as $s) {
        $rid=(int)($s['rundown_id']??0); if($rid<=0) continue;
        $status=strtolower(trim((string)($s['status']??'')));
        if($status==='done') $doneIds[]=$rid;
        elseif($status==='skipped') $skippedIds[]=$rid;
        elseif($status==='active') $activeIds[]=$rid;
    }

    $frontRows=[];
    $limit=$display['max_queue']>0 ? min(160,max(30,(int)$display['max_queue']+8)) : 60;
    try {
        if ($isPaniteraScope) {
            $sql="SELECT rd.id,rd.hari,rd.urutan,rd.master_kelas_id,rd.nama_kategori,rd.jenis_lomba,
                        rd.keterangan_partai,rd.atlet_merah,rd.atlet_putih,
                        rd.kontingen_merah,rd.kontingen_putih,rd.durasi_menit,
                        COALESCE(ps.status,'queued') AS assignment_status
                  FROM rundown_detail rd
                  LEFT JOIN panitera_assignment_state ps ON ps.court_id=rd.court AND ps.rundown_id=rd.id
                  WHERE rd.court=?
                    AND COALESCE(ps.status,'queued') NOT IN ('done','skipped')
                  ORDER BY rd.hari ASC,rd.urutan ASC,rd.id ASC
                  LIMIT " . (int)$limit;
            $st=$pdo->prepare($sql); $st->execute($courtParams);
        } else {
            $sql="SELECT rd.id,rd.hari,rd.urutan,rd.master_kelas_id,rd.nama_kategori,rd.jenis_lomba,
                        rd.keterangan_partai,rd.atlet_merah,rd.atlet_putih,
                        rd.kontingen_merah,rd.kontingen_putih,rd.durasi_menit,
                        COALESCE(ps.status,'queued') AS assignment_status
                  FROM rundown_detail rd
                  LEFT JOIN panitera_assignment_state ps ON ps.court_id=rd.court AND ps.rundown_id=rd.id
                  WHERE rd.court=? AND rd.hari=?
                    AND COALESCE(ps.status,'queued') NOT IN ('done','skipped')
                  ORDER BY rd.hari ASC,rd.urutan ASC,rd.id ASC
                  LIMIT " . (int)$limit;
            $st=$pdo->prepare($sql); $st->execute($dayParams);
        }
        $frontRows=$st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        if ($isPaniteraScope) {
            $sql="SELECT rd.id,rd.hari,rd.urutan,rd.master_kelas_id,rd.nama_kategori,rd.jenis_lomba,
                        rd.keterangan_partai,rd.atlet_merah,rd.atlet_putih,
                        rd.kontingen_merah,rd.kontingen_putih,rd.durasi_menit,
                        'queued' AS assignment_status
                  FROM rundown_detail rd
                  WHERE rd.court=?
                  ORDER BY rd.hari ASC,rd.urutan ASC,rd.id ASC
                  LIMIT " . (int)$limit;
            $st=$pdo->prepare($sql); $st->execute($courtParams);
        } else {
            $sql="SELECT rd.id,rd.hari,rd.urutan,rd.master_kelas_id,rd.nama_kategori,rd.jenis_lomba,
                        rd.keterangan_partai,rd.atlet_merah,rd.atlet_putih,
                        rd.kontingen_merah,rd.kontingen_putih,rd.durasi_menit,
                        'queued' AS assignment_status
                  FROM rundown_detail rd
                  WHERE rd.court=? AND rd.hari=?
                  ORDER BY rd.hari ASC,rd.urutan ASC,rd.id ASC
                  LIMIT " . (int)$limit;
            $st=$pdo->prepare($sql); $st->execute($dayParams);
        }
        $frontRows=$st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    $current=null; $next=null; $currentIndex=-1;

    // Default Manager Official: current hanya status ACTIVE.
    // scope=panitera: jika belum ada ACTIVE, pending pertama menjadi posisi baca Panitera.
    foreach($frontRows as $idx=>$row){
        if(officialApiIsBye($row)) continue;
        $status=strtolower(trim((string)($row['assignment_status'] ?? 'queued')));
        if($stateAvailable && $status==='active') {
            $current=$row; $currentIndex=(int)$idx; break;
        }
    }

    if($current===null && $isPaniteraScope){
        foreach($frontRows as $idx=>$row){
            if(officialApiIsBye($row)) continue;
            $status=strtolower(trim((string)($row['assignment_status'] ?? 'queued')));
            if($status==='done' || $status==='skipped') continue;
            $current=$row; $currentIndex=(int)$idx; break;
        }
    }

    if($current!==null){
        for($i=$currentIndex+1, $n=count($frontRows); $i<$n; $i++){
            if(officialApiIsBye($frontRows[$i])) continue;
            $status=strtolower(trim((string)($frontRows[$i]['assignment_status'] ?? 'queued')));
            if($status==='done' || $status==='skipped' || $status==='active') continue;
            $next=$frontRows[$i];
            break;
        }
    }

    $formatRow=function(?array $row) use ($pdo): ?array {
        if(!$row) return null;
        $kelasId=(int)($row['master_kelas_id']??0);

        $rawM=(string)($row['atlet_merah']??'-');
        $rawP=(string)($row['atlet_putih']??'-');
        $authM=officialApiV13AuthoritativePlaceholderPair($pdo,$row,$rawM);
        $authP=officialApiV13AuthoritativePlaceholderPair($pdo,$row,$rawP);

        if($authM){
            $merah=(string)$authM['name'];
            $km=(string)$authM['kontingen'];
        }else{
            $merah=officialApiResolveLegacyParticipant($pdo,$rawM,$kelasId);
            $merah=officialApiV7PairDisplay($pdo,$row,$merah,(string)($row['kontingen_merah']??''));
            $km=(string)($row['kontingen_merah']??'');
        }

        if($authP){
            $putih=(string)$authP['name'];
            $kp=(string)$authP['kontingen'];
        }else{
            $putih=officialApiResolveLegacyParticipant($pdo,$rawP,$kelasId);
            $putih=officialApiV7PairDisplay($pdo,$row,$putih,(string)($row['kontingen_putih']??''));
            $kp=(string)($row['kontingen_putih']??'');
        }

        return [
            'id'=>(int)$row['id'],'hari'=>max(1,(int)($row['hari']??1)),'urutan'=>(int)($row['urutan']??0),
            'master_kelas_id'=>$kelasId,
            'nama_kategori'=>(string)($row['nama_kategori']??''),'jenis_lomba'=>(string)($row['jenis_lomba']??''),
            'keterangan_partai'=>(string)($row['keterangan_partai']??''),'durasi_menit'=>(int)($row['durasi_menit']??0),
            'game_label'=>officialApiDrawingV72GameLabel($pdo,$row),
            'merah'=>officialApiDisplayName($merah,$km),
            'putih'=>officialApiDisplayName($putih,$kp),
        ];
    };

    $totalPartai=0;
    try {
        if ($isPaniteraScope) {
            $sql="SELECT COUNT(*) FROM rundown_detail rd WHERE rd.court=?";
            $st=$pdo->prepare($sql); $st->execute($courtParams);
        } else {
            $sql="SELECT COUNT(*) FROM rundown_detail rd WHERE rd.court=? AND rd.hari=?";
            $st=$pdo->prepare($sql); $st->execute($dayParams);
        }
        $totalPartai=(int)$st->fetchColumn();
    } catch(Throwable $e) {}

    $payload=[
        'status'=>'success','court'=>$court,'scope'=>$isPaniteraScope?'panitera':'official','server_ms'=>(int)round(microtime(true)*1000),'cache'=>'miss',
        'display'=>$display,'total_partai'=>$totalPartai,'total_selesai'=>count(array_unique($doneIds)),
        'done_ids'=>array_values(array_unique($doneIds)),'skipped_ids'=>array_values(array_unique($skippedIds)),
        'active_ids'=>array_values(array_unique($activeIds)),'state_available'=>$stateAvailable,'current'=>$formatRow($current),'next'=>$formatRow($next),
    ];
    $json=json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    if($json===false) throw new RuntimeException('Gagal membentuk response.');
    if (!$isPaniteraScope) officialApiWriteCache($cacheFile,$json);
    echo $json;
} catch(Throwable $e) {
    http_response_code(500);
    echo json_encode(['status'=>'error','message'=>'Status jadwal belum dapat dibaca.'],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
}
