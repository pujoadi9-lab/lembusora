<?php
// V21 — penyegaran UI Official; mesin hasil, PIN, polling, dan routing V20 dipertahankan.
// V20 — tautan Rekap Hasil membawa Court asal untuk navigasi kembali.
// V19 — tambah menu Rekap Hasil Official; penghapusan tombol Refresh dan Pilih Court V18 dipertahankan.
// V17 — hanya tambah navigasi Klasemen Medali Official.
// URUTAN MAIN OFFICIAL V16 — NILAI RESMI READ ONLY
// URUTAN MAIN OFFICIAL V15 GAME X CONSISTENT
// GAME X selalu tampil; Pool Embu/Randori memakai nomor lokal stabil dari urutan asli.

// urutanmain_official.php
// Portal publik/read-only untuk Manager Official memantau urutan main per Court.
// Akses memakai PIN kontingen; halaman pertandingan tetap READ ONLY dan tidak mengubah data pertandingan.
// PANTAU JADWAL V5 + STATUS SYNC V6 + G15 STATUS V6 + BEREGU DETAIL V7 + GAME/PESERTA V8.
// V8: label GAME mengikuti Game 1/Game 2/Pool/G-x dan placeholder peserta legacy di-resolve read-only.

require_once __DIR__ . '/config.php';
// OFFICIAL MONITOR ACCESS V1: PIN kontingen + maksimal 2 perangkat aktif.
require_once __DIR__ . '/official_monitor_access.php';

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


// ============================================================================
// GAME / PESERTA V8 (READ ONLY)
// ============================================================================
function officialGameLabel(array $row): string {
    $ket = trim((string)($row['keterangan_partai'] ?? ''));
    $sistem = strtoupper(trim((string)($row['sistem_pertandingan'] ?? '')));

    if (preg_match('/\b(?:GAME|PENAMPILAN|BABAK)\s*[_-]?\s*1\b/i', $ket)) return 'Game 1';
    if (preg_match('/\b(?:GAME|PENAMPILAN|BABAK)\s*[_-]?\s*2\b/i', $ket)) return 'Game 2';
    if (preg_match('/\bPOOL\s*[_-]?\s*([A-D])\b/i', $ket, $m)) return 'Pool ' . strtoupper($m[1]);
    if (preg_match('/\bG-?\s*(\d+)\b/i', $ket, $m)) return 'G-' . (int)$m[1];

    // Fallback dari sistem kelas. Jangan mengarang nomor Game/Pool bila rundown
    // tidak menyimpan detail tahapnya; tanda "-" membuat data yang belum lengkap terlihat.
    if (strpos($sistem, '2 KALI') !== false || strpos($sistem, 'DUA KALI') !== false || strpos($sistem, 'NON POOL') !== false) return 'Game -';
    if (strpos($sistem, 'POOL') !== false) return 'Pool -';

    return $ket !== '' ? $ket : '-';
}


// ============================================================================
// OFFICIAL V15 GAME X CONSISTENT
// Menghasilkan label yang sama untuk Manager Official dan Panitera.
// ============================================================================
function officialExtractPoolLabel(array $row): string {
    $ket = trim((string)($row['keterangan_partai'] ?? ''));
    if (preg_match('/\bPOOL[_\s-]*([A-Z])\b/i', $ket, $m)) return strtoupper($m[1]);
    return '';
}

function officialApplyReadableGameLabels(array &$rows): void {
    $counter = [];
    foreach ($rows as &$row) {
        $kid = (int)($row['master_kelas_id'] ?? 0);
        $ket = trim((string)($row['keterangan_partai'] ?? ''));
        $pool = officialExtractPoolLabel($row);

        if (preg_match('/\bGAME[_\s-]*(\d+)\b/i', $ket, $m)) {
            $game = max(1,(int)$m[1]);
            $row['display_game'] = $pool !== ''
                ? 'Pool '.$pool.' · Game '.$game
                : 'Game '.$game;
            continue;
        }

        if ($pool !== '') {
            $key = $kid.'|POOL|'.$pool;
            $counter[$key] = ($counter[$key] ?? 0) + 1;
            $row['display_game'] = 'Pool '.$pool.' · Game '.$counter[$key];
            continue;
        }

        if (preg_match('/\bG-?\s*(\d+)\b/i', $ket, $m)) {
            $row['display_game'] = 'Game '.(int)$m[1];
            continue;
        }

        $key = $kid.'|CLASS';
        $counter[$key] = ($counter[$key] ?? 0) + 1;
        $legacy = officialGameLabel($row);
        $row['display_game'] = ($legacy !== '' && $legacy !== '-' && stripos($legacy,'Pool ') !== 0)
            ? $legacy
            : 'Game '.$counter[$key];
    }
    unset($row);
}

function officialResolveLegacyParticipant(PDO $pdo, string $label, int $kelasId): string {
    $label = trim($label);
    if ($label === '' || $label === '-') return $label;
    if (!preg_match('/^(?:PASANGAN|PESERTA|ATLET|REGU)\s*#\s*(\d+)$/i', $label, $m)) return $label;

    $pesertaId = (int)$m[1];
    if ($pesertaId <= 0) return $label;

    static $cache = [];
    $key = $kelasId . ':' . $pesertaId . ':' . strtoupper($label);
    if (array_key_exists($key, $cache)) return $cache[$key];

    // 1) Hasil drawing adalah sumber paling dekat dengan peserta yang benar-benar masuk bagan.
    if ($kelasId > 0) {
        try {
            $st = $pdo->prepare("SELECT hd.peserta_id,hd.atlet_2_id,
                                       pbn.atlet_id AS pbn_atlet_id,
                                       a1.nama_lengkap AS nama_1,
                                       a2.nama_lengkap AS nama_2
                                FROM hasil_drawing hd
                                LEFT JOIN pemetaan_by_name pbn ON pbn.id=hd.peserta_id
                                LEFT JOIN atlet a1 ON a1.id=pbn.atlet_id
                                LEFT JOIN atlet a2 ON a2.id=hd.atlet_2_id
                                WHERE hd.kelas_id=? AND hd.peserta_id=?
                                ORDER BY hd.id ASC LIMIT 1");
            $st->execute([$kelasId,$pesertaId]);
            if ($r=$st->fetch(PDO::FETCH_ASSOC)) {
                $n1=trim((string)($r['nama_1']??''));
                $n2=trim((string)($r['nama_2']??''));
                if ($n1!=='' && $n2!=='') return $cache[$key]=$n1.' & '.$n2;
                if ($n1!=='') return $cache[$key]=$n1;
            }
        } catch (Throwable $e) {}
    }

    // 2) Legacy Embu: peserta_id biasanya id pemetaan_by_name.
    try {
        $st=$pdo->prepare("SELECT a.nama_lengkap FROM pemetaan_by_name pbn JOIN atlet a ON a.id=pbn.atlet_id WHERE pbn.id=? LIMIT 1");
        $st->execute([$pesertaId]);
        $n=trim((string)$st->fetchColumn());
        if ($n!=='') return $cache[$key]=$n;
    } catch (Throwable $e) {}

    // 3) V58 Randori: sumber utama pendaftaran_atlet; peserta bisa berupa atlet_id atau id pendaftaran.
    try {
        $st=$pdo->prepare("SELECT a.nama_lengkap FROM pendaftaran_atlet pa JOIN atlet a ON a.id=pa.atlet_id WHERE pa.id=? OR pa.atlet_id=? ORDER BY (pa.atlet_id=? ) DESC LIMIT 1");
        $st->execute([$pesertaId,$pesertaId,$pesertaId]);
        $n=trim((string)$st->fetchColumn());
        if ($n!=='') return $cache[$key]=$n;
    } catch (Throwable $e) {}

    // 4) Fallback terakhir bila angka memang atlet.id.
    try {
        $st=$pdo->prepare("SELECT nama_lengkap FROM atlet WHERE id=? LIMIT 1");
        $st->execute([$pesertaId]);
        $n=trim((string)$st->fetchColumn());
        if ($n!=='') return $cache[$key]=$n;
    } catch (Throwable $e) {}

    return $cache[$key]=$label;
}


// OFFICIALV9 BERPASANGAN V9 — tampilkan dua atlet untuk kelas Embu Berpasangan.
function officialV9IsPairCategory(array $row): bool {
    $k = function_exists('mb_strtolower') ? mb_strtolower(trim((string)($row['nama_kategori'] ?? '')), 'UTF-8') : strtolower(trim((string)($row['nama_kategori'] ?? '')));
    return (strpos($k, 'berpasangan') !== false || strpos($k, 'pasangan') !== false) && strpos($k, 'beregu') === false;
}

function officialV9CleanAthleteName(string $name): string {
    $name = preg_replace('/\s*\([^)]*\)\s*$/u', '', trim($name)) ?? trim($name);
    return preg_replace('/\s+/u', ' ', $name) ?? $name;
}

function officialV9DirectDrawingPair(PDO $pdo, array $row, string $raw): string {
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


// OFFICIALV10 — sumber pasangan authoritative: hasil_drawing.peserta_id + atlet_2_id.
// Mendukung raw berupa PASANGAN #ID maupun nama atlet pertama yang sudah terlanjur tersimpan di rundown.
function officialV10DrawingPair(PDO $pdo, array $row, string $raw): string {
    if (!officialV9IsPairCategory($row)) return '';
    $kelasId=(int)($row['master_kelas_id'] ?? 0);
    if($kelasId<=0) return '';
    $rawClean=officialV9CleanAthleteName(trim($raw));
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
                $a=officialV9CleanAthleteName($first);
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
function officialV11PairData(PDO $pdo, array $row, string $raw): array {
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


// OFFICIAL V12 — resolver Embu Berpasangan mengikuti pola layar_tv.php yang terbukti bekerja.
function officialV12TvPairData(PDO $pdo, array $row, string $raw, string $kontingen=''): array {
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
function officialV13AuthoritativePlaceholderPair(PDO $pdo, array $row, string $raw): array {
    if (!officialV9IsPairCategory($row)) return [];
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


function officialV9PairDisplay(PDO $pdo, array $row, string $raw, string $kontingen=''): string {
    $raw=trim($raw); if($raw===''||$raw==='-') return $raw;
    if(!officialV9IsPairCategory($row)) return $raw;
    if(strpos($raw,' & ')!==false || stripos($raw,' dan ')!==false) return $raw;

    $tv=officialV12TvPairData($pdo,$row,$raw,$kontingen);
    if(!empty($tv['name'])) return (string)$tv['name'];

    $v11=officialV11PairData($pdo,$row,$raw);
    if(!empty($v11['name'])) return (string)$v11['name'];

    $drawingPair=officialV10DrawingPair($pdo,$row,$raw);
    if($drawingPair!=='') return $drawingPair;

    $direct=officialV9DirectDrawingPair($pdo,$row,$raw);
    if($direct!=='') return $direct;

    $kelasId=(int)($row['master_kelas_id']??0); $kategori=trim((string)($row['nama_kategori']??''));
    $anchorId=0; $kontId=0; $clean=officialV9CleanAthleteName($raw);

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

// ============================================================================
// BEREGU DETAIL V7 (READ ONLY)
// Menampilkan daftar anggota regu berdasarkan kategori + kontingen.
// Sumber sama dengan data peserta: pemetaan_by_name -> atlet -> kontingen.
// ============================================================================
function officialNormKey(string $value): string {
    $value = preg_replace('/\s+/u', ' ', trim($value));
    return function_exists('mb_strtoupper')
        ? mb_strtoupper((string)$value, 'UTF-8')
        : strtoupper((string)$value);
}

function isBereguCategoryOfficial(string $namaKategori): bool {
    $k = function_exists('mb_strtolower')
        ? mb_strtolower(trim($namaKategori), 'UTF-8')
        : strtolower(trim($namaKategori));
    return strpos($k, 'beregu') !== false || strpos($k, 'team') !== false || strpos($k, 'group') !== false;
}

function officialBereguDetailKey(string $kategori, string $kontingen): string {
    return officialNormKey($kategori) . '||' . officialNormKey($kontingen);
}

function loadBereguMemberMapOfficial(PDO $pdo, array $rows): array {
    $kategoriMap = [];
    foreach ($rows as $row) {
        $kategori = trim((string)($row['nama_kategori'] ?? ''));
        if ($kategori === '' || !isBereguCategoryOfficial($kategori)) continue;
        $kategoriMap[officialNormKey($kategori)] = $kategori;
    }
    if (!$kategoriMap) return [];

    $out = [];
    try {
        // Query per kategori sengaja sederhana dan read-only. Jumlah kelas beregu pada satu Court kecil,
        // sehingga lebih kompatibel dengan instalasi MySQL lama daripada membangun dynamic IN yang kompleks.
        $st = $pdo->prepare("SELECT DISTINCT a.nama_lengkap, k.nama_kontingen
                              FROM pemetaan_by_name pbn
                              INNER JOIN atlet a ON a.id = pbn.atlet_id
                              INNER JOIN kontingen k ON k.id = a.kontingen_id
                              WHERE LOWER(TRIM(pbn.kategori_tanding)) = LOWER(TRIM(?))
                              ORDER BY k.nama_kontingen ASC, a.nama_lengkap ASC");

        foreach ($kategoriMap as $kategori) {
            $st->execute([$kategori]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $nama = trim((string)($r['nama_lengkap'] ?? ''));
                $kontingen = trim((string)($r['nama_kontingen'] ?? ''));
                if ($nama === '' || $kontingen === '') continue;
                $key = officialBereguDetailKey($kategori, $kontingen);
                if (!isset($out[$key])) $out[$key] = [];
                if (!in_array($nama, $out[$key], true)) $out[$key][] = $nama;
            }
        }
    } catch (Throwable $e) {
        // Detail anggota bersifat tambahan; kegagalan query tidak boleh menggagalkan portal Official.
        return [];
    }
    return $out;
}

function officialBereguDetailHtml(string $kategori, string $kontingen, array $detailMap): string {
    $kontingen = trim($kontingen);
    if ($kontingen === '' || $kontingen === '-' || !isBereguCategoryOfficial($kategori)) return '';
    $key = officialBereguDetailKey($kategori, $kontingen);
    $names = $detailMap[$key] ?? [];
    if (!$names) return '';

    $html = '<details class="mt-1.5 group">';
    $html .= '<summary class="inline-flex cursor-pointer list-none items-center gap-1 rounded-md border border-emerald-500/30 bg-emerald-500/10 px-2 py-1 text-[9px] font-black uppercase tracking-wide text-emerald-300 hover:bg-emerald-500/20">👥 Detail Atlet</summary>';
    $html .= '<div class="mt-1.5 max-w-sm rounded-lg border border-slate-700 bg-slate-950/80 p-2 shadow-lg">';
    $html .= '<div class="mb-1.5 text-[9px] font-black uppercase tracking-widest text-emerald-300">Anggota Regu · '.htmlspecialchars($kontingen, ENT_QUOTES, 'UTF-8').'</div>';
    $html .= '<ol class="list-decimal space-y-1 pl-4 text-[10px] text-slate-200">';
    foreach ($names as $name) {
        $html .= '<li>'.htmlspecialchars((string)$name, ENT_QUOTES, 'UTF-8').'</li>';
    }
    $html .= '</ol></div></details>';
    return $html;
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


// Official tidak menampilkan partai BYE sama sekali.
// Cek juga kolom kontingen karena pada sebagian hasil drawing label BYE dapat tersimpan di sana.
function isByeRowOfficial(array $row): bool {
    if (isByeMatchOfficial(
        $row['atlet_merah'] ?? '',
        $row['atlet_putih'] ?? '',
        $row['jenis_lomba'] ?? '',
        $row['nama_kategori'] ?? ''
    )) {
        return true;
    }

    $km = strtoupper(trim((string)($row['kontingen_merah'] ?? '')));
    $kp = strtoupper(trim((string)($row['kontingen_putih'] ?? '')));
    return strpos($km, 'BYE') !== false || strpos($kp, 'BYE') !== false;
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

// V16: NILAI RESMI DISPLAY ONLY. Tidak menyimpan/menghitung ulang nilai.
function officialV16Numeric($v): ?float {
    return $v !== null && $v !== '' && is_numeric($v) && is_finite((float)$v) ? (float)$v : null;
}
function officialV16Actual($v): bool {
    $v=trim((string)$v);
    return $v!=='' && $v!=='-' && !preg_match('/^(?:BYE\b|TBD\b|(?:Pemenang|Kalah|Winner|Loser|Juara|Runner[ -]?up|Peringkat|Lolos)\s+(?:G[ -]*\d|POOL\b|GROUP\b|BABAK\b|SEMIFINAL\b|FINAL\b))/iu',$v);
}
function officialV16Game($v): int {
    return preg_match('/\bG-?\s*(\d+)\b/i',(string)$v,$m) ? (int)$m[1] : 0;
}
function officialV16IsRandori(array $r): bool {
    return stripos((string)($r['jenis_lomba']??''),'randori')!==false || stripos((string)($r['nama_kategori']??''),'randori')!==false;
}
function officialV16Derive(array $rows,array $final,array $logs,array $sessions,array $counts,array $g15): array {
    $out=[];
    foreach($rows as $r){
        $id=(int)$r['id']; $kid=(int)$r['master_kelas_id']; $court=(int)$r['court'];
        $status=strtolower(trim((string)($r['assignment_status']??'')));
        $game=officialV16Game($r['keterangan_partai']??'');
        $randori=officialV16IsRandori($r);
        $red=officialV16Actual($r['atlet_merah']??''); $white=officialV16Actual($r['atlet_putih']??'');
        $m=null; $p=null;
        if(isByeRowOfficial($r) || $status==='skipped' || ($game===15 && !empty($g15[$kid]))) continue;
        if($randori){
            // Simpan hasil Randori mengubah assignment menjadi DONE dalam transaksi yang sama.
            if($status==='done' && $red && $white){
                $s=($game>0 && ($counts[$kid][$game]??0)===1) ? ($logs[$kid][$game]??null) : null;
                if($s){ $m=officialV16Numeric($s['skor_merah']??null); $p=officialV16Numeric($s['skor_putih']??null); }
                // Fallback session harus persis Court + rundown_id, dengan keputusan tersimpan.
                if($m===null || $p===null){
                    $ss=$sessions[$court][$id]??null;
                    if($ss && in_array(strtolower(trim((string)($ss['pemenang']??''))),['merah','putih','imbang'],true)){
                        $m=officialV16Numeric($ss['total_nilai_merah']??null); $p=officialV16Numeric($ss['total_nilai_putih']??null);
                    }
                }
                if($m===null || $p===null) $m=$p=null;
            }
        } elseif(stripos((string)($r['jenis_lomba']??''),'embu')!==false || stripos((string)($r['nama_kategori']??''),'embu')!==false){
            // Snapshot SAHKAN NILAI, bukan hasil_embu yang juga dapat berisi nilai sementara.
            // Aktif boleh tampil: SAHKAN Embu mempertahankan assignment ACTIVE sampai SELESAI.
            $f=$final[$court][$kid][$id]??[];
            if($red) $m=officialV16Numeric($f['merah']['total_nilai']??null);
            if($white) $p=officialV16Numeric($f['putih']['total_nilai']??null);
        }
        if($m!==null || $p!==null) $out[$id]=['merah'=>$m,'putih'=>$p,'duel'=>$randori||($red&&$white),'randori'=>$randori];
    }
    return $out;
}
function officialV16LoadScores(PDO $pdo,array $rows,array $g15): array {
    $ids=[]; $kids=[]; $randKids=[]; $courts=[]; $final=[]; $logs=[]; $sessions=[]; $counts=[];
    foreach($rows as $r){
        if(isByeRowOfficial($r)) continue;
        $ids[(int)$r['id']]=true; $kids[(int)$r['master_kelas_id']]=true; $courts[(int)$r['court']]=true;
        if(officialV16IsRandori($r)) $randKids[(int)$r['master_kelas_id']]=true;
    }
    if(!$ids) return [];
    $ph=implode(',',array_fill(0,count($ids),'?'));
    $q=$pdo->prepare("SELECT court_id,kelas_id,peserta_id,sudut,total_nilai FROM penilaian_embu_disahkan WHERE peserta_id IN ($ph) ORDER BY disahkan_at DESC,id DESC");
    $q->execute(array_keys($ids));
    foreach($q->fetchAll(PDO::FETCH_ASSOC) as $v){
        $side=strtolower(trim((string)$v['sudut']));
        if(!in_array($side,['merah','putih'],true)) continue;
        $c=(int)$v['court_id'];$k=(int)$v['kelas_id'];$i=(int)$v['peserta_id'];
        if(!isset($final[$c][$k][$i][$side])) $final[$c][$k][$i][$side]=$v;
    }
    if($randKids){
        $pk=implode(',',array_fill(0,count($randKids),'?'));
        // Hitung keunikan G-x di seluruh kelas, termasuk Court/Hari lain.
        $q=$pdo->prepare("SELECT master_kelas_id,keterangan_partai FROM rundown_detail WHERE master_kelas_id IN ($pk)");
        $q->execute(array_keys($randKids));
        foreach($q->fetchAll(PDO::FETCH_ASSOC) as $v){$k=(int)$v['master_kelas_id'];$g=officialV16Game($v['keterangan_partai']);if($g>0)$counts[$k][$g]=($counts[$k][$g]??0)+1;}
        $q=$pdo->prepare("SELECT kelas_id,match_id,skor_merah,skor_putih FROM log_skor_bagan WHERE kelas_id IN ($pk)");
        $q->execute(array_keys($randKids));
        $seen=[];
        foreach($q->fetchAll(PDO::FETCH_ASSOC) as $v){
            $k=(int)$v['kelas_id'];$g=officialV16Game($v['match_id']);if($g<=0)continue;
            if(isset($seen[$k][$g])){unset($logs[$k][$g]);continue;}
            $seen[$k][$g]=true;$logs[$k][$g]=$v;
        }
        $q=$pdo->prepare("SELECT court_id,peserta_id,total_nilai_merah,total_nilai_putih,pemenang FROM session_matras WHERE is_randori=1 AND peserta_id IN ($ph)");
        $q->execute(array_keys($ids));
        foreach($q->fetchAll(PDO::FETCH_ASSOC) as $v) $sessions[(int)$v['court_id']][(int)$v['peserta_id']]=$v;
    }
    return officialV16Derive($rows,$final,$logs,$sessions,$counts,$g15);
}
function officialV16ScoreText(?array $s): string {
    if(!$s) return '—';
    $fmt=static function($v)use($s){return $v===null?'—':number_format((float)$v,!empty($s['randori'])?0:2,'.','');};
    if($s['duel']) return 'M '.$fmt($s['merah']).' : P '.$fmt($s['putih']);
    return $fmt($s['merah']??$s['putih']);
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

// ============================================================================
// ISHOMA / ISTIRAHAT - TAMPILAN OFFICIAL (READ ONLY)
// Tidak mengubah rundown_detail / jadwal_pertandingan. Hanya menyisipkan baris visual
// pada urutan main agar Manager/Official mengetahui jeda resmi pertandingan.
// ============================================================================
$ishoma_mulai = '12:00';
$ishoma_selesai = '13:00';
$ishoma_label = 'ISHOMA / ISTIRAHAT';

// ============================================================================
// PANTAU JADWAL OFFICIAL V4 - HANYA HARI TERAKHIR YANG SUDAH DI-GENERATE
// ---------------------------------------------------------------------------
// Generate Awal memang membentuk seluruh rundown Hari 1..N untuk kebutuhan mesin,
// tetapi Official hanya boleh melihat hari yang sudah benar-benar dipublikasikan:
//   Generate Awal berhasil  -> Hari 1
//   Generate Hari 2 berhasil -> Hari 2
//   Generate Hari 3 berhasil -> Hari 3
// Nilai disimpan oleh manajemen_jadwal.php pada pengaturan_sistem.
// Halaman ini tetap 100% READ ONLY.
// ============================================================================
$official_published_day = 1;
try {
    $stPublished = $pdo->prepare("SELECT setting_value FROM pengaturan_sistem WHERE setting_key='official_generated_day' LIMIT 1");
    $stPublished->execute();
    $publishedRaw = $stPublished->fetchColumn();
    if ($publishedRaw !== false && (int)$publishedRaw > 0) {
        $official_published_day = max(1, (int)$publishedRaw);
    }
} catch (Throwable $e) {
    // Instalasi lama / sebelum patch: aman default ke Hari 1.
    $official_published_day = 1;
}

// Opsi visual lama tetap boleh dipakai, tetapi HARI tidak lagi boleh dioverride manual.
$official_display = [
    'managed' => true,
    'active_day' => $official_published_day,
    'preview_day' => 0,
    'preview_enabled' => false,
    'hide_done' => false,
    'max_queue' => 0,
];
try {
    $stDisp = $pdo->prepare("SELECT hide_selesai,max_antrian FROM official_schedule_display WHERE court_id=? LIMIT 1");
    $stDisp->execute([$court_id_terpilih]);
    if ($dDisp = $stDisp->fetch(PDO::FETCH_ASSOC)) {
        $official_display['hide_done'] = !empty($dDisp['hide_selesai']);
        $official_display['max_queue'] = max(0,(int)($dDisp['max_antrian'] ?? 0));
    }
} catch (Throwable $e) {
    // Tabel opsional tidak tersedia: tampilkan seluruh jadwal Hari resmi.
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
                                 rd.waktu_mulai_rencana, rd.waktu_selesai_rencana,
                                 COALESCE(ps.status,'queued') AS assignment_status
                          FROM rundown_detail rd
                          LEFT JOIN master_kelas mk ON mk.id = rd.master_kelas_id
                          LEFT JOIN panitera_assignment_state ps
                            ON ps.court_id = rd.court AND ps.rundown_id = rd.id
                          WHERE rd.court = ? AND rd.hari = ?
                          ORDER BY rd.urutan ASC, rd.id ASC");
    $stmt->execute([$court_id_terpilih, $official_published_day]);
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
                                     rd.waktu_mulai_rencana, rd.waktu_selesai_rencana,
                                     'queued' AS assignment_status
                              FROM rundown_detail rd
                              LEFT JOIN master_kelas mk ON mk.id = rd.master_kelas_id
                              WHERE rd.court = ? AND rd.hari = ?
                              ORDER BY rd.urutan ASC, rd.id ASC");
        $stmt->execute([$court_id_terpilih, $official_published_day]);
        $penugasan_paniteras = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $fallbackError) {
        $system_errors[] = 'Jadwal Court tidak dapat dibaca.';
        $penugasan_paniteras = [];
    }
}

// Preload anggota regu hanya untuk kelas beregu yang tampil pada Court/Hari ini.
// V15: tetapkan GAME X dari SELURUH urutan asli sebelum status selesai/BYE difilter.
officialApplyReadableGameLabels($penugasan_paniteras);

$g15_not_required_map = buildG15NotRequiredMapOfficial($pdo, $penugasan_paniteras);
$official_v16_scores = [];
$official_v16_error = false;
try {
    if (!empty($system_errors) && !$penugasan_paniteras) throw new RuntimeException('Jadwal belum terbaca');
    $official_v16_scores = officialV16LoadScores($pdo, $penugasan_paniteras, $g15_not_required_map);
} catch (Throwable $e) {
    $official_v16_error = true;
    error_log('Official V16 score read: '.$e->getMessage());
}
// Endpoint tetap melewati PIN kontingen yang sama. Scope Court + Hari publikasi dari server.
if (($_GET['official_scores_v16'] ?? '') === '1') {
    header('Content-Type: application/json; charset=UTF-8');
    if ($official_v16_error) http_response_code(503);
    echo json_encode(['status'=>$official_v16_error?'error':'success','day'=>$official_published_day,'court'=>$court_id_terpilih,'scores'=>(object)$official_v16_scores], JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
$official_beregu_details = loadBereguMemberMapOfficial($pdo, $penugasan_paniteras);

$penugasan_bertanding = null;
$penugasan_berikutnya = null;
$active_ditemukan = false;

// Final logic V5:
// - BERTANDING hanya partai dengan panitera_assignment_state.status = active.
// - BERIKUTNYA hanya partai playable pertama SETELAH partai active.
// - Jika belum ada status active, semua partai queued tetap MENUNGGU.
foreach ($penugasan_paniteras as $row) {
    if (!empty($official_display['managed']) && (int)$official_display['active_day'] > 0
        && (int)($row['hari'] ?? 1) !== (int)$official_display['active_day']) {
        continue;
    }
    $status = strtolower(trim((string)($row['assignment_status'] ?? 'queued')));
    $is_bye = isByeRowOfficial($row);
    $is_g15_not_required = preg_match('/\bG-?\s*15\b/i',(string)($row['keterangan_partai']??''))
        && !empty($g15_not_required_map[(int)($row['master_kelas_id']??0)]);

    if ($status === 'done' || $status === 'skipped' || $is_bye || $is_g15_not_required) continue;

    if (!$active_ditemukan) {
        if ($status === 'active') {
            $penugasan_bertanding = $row;
            $active_ditemukan = true;
        }
        continue;
    }

    if ($status !== 'active') {
        $penugasan_berikutnya = $row;
        break;
    }
}

$penugasan_aktif = $penugasan_bertanding;

// PANTAU BAGAN V4: kelas default mengikuti partai yang sedang bertanding,
// lalu partai berikutnya, lalu baris rundown pertama sebagai fallback.
$bagan_kelas_aktif = (int)(
    $penugasan_bertanding['master_kelas_id']
    ?? $penugasan_berikutnya['master_kelas_id']
    ?? ($penugasan_paniteras[0]['master_kelas_id'] ?? 0)
);

$total_selesai = 0;
$total_partai = 0;
foreach ($penugasan_paniteras as $row) {
    if (!empty($official_display['managed']) && (int)$official_display['active_day'] > 0
        && (int)($row['hari'] ?? 1) !== (int)$official_display['active_day']) {
        continue;
    }
    // BYE tidak tampil di portal Official dan tidak dihitung sebagai partai yang harus dimainkan.
    if (isByeRowOfficial($row)) continue;

    $total_partai++;
    $isG15NR = preg_match('/\bG-?\s*15\b/i',(string)($row['keterangan_partai']??''))
        && !empty($g15_not_required_map[(int)($row['master_kelas_id']??0)]);
    if (strtolower((string)($row['assignment_status'] ?? '')) === 'done' || $isG15NR) $total_selesai++;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Urutan Main Official - Court <?= (int)$court_id_terpilih ?> - MASS KENSHI</title>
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
    .official-row-hidden{display:none!important}
    .official-day-tab-active{background:rgba(37,99,235,.30);border-color:rgba(96,165,250,.75);color:#dbeafe}
    .official-day-tab-preview{background:rgba(245,158,11,.15);border-color:rgba(251,191,36,.50);color:#fde68a}
    .row-ishoma{background:linear-gradient(90deg,rgba(180,83,9,.30),rgba(120,53,15,.16))!important;box-shadow:inset 5px 0 0 #f59e0b}
    .ishoma-time{color:#fde68a;font-weight:900;letter-spacing:.04em}
    .ishoma-title{color:#fbbf24;font-weight:1000;letter-spacing:.08em;text-transform:uppercase}
    .ishoma-note{color:#d6d3d1;font-size:10px;margin-top:2px}
    .badge-ishoma{background:rgba(245,158,11,.16);color:#fde68a;border-color:rgba(251,191,36,.55)}
    .badge-ishoma .status-dot{background:#f59e0b;box-shadow:0 0 0 4px rgba(245,158,11,.12)}
    .participant-side{min-width:0}
    .participant-vs{display:inline-flex;align-items:center;justify-content:center;margin:.25rem .35rem;color:#64748b;font-weight:900}
    details > summary::-webkit-details-marker{display:none}

    @media(max-width:768px){
        .status-badge{min-width:94px;padding:6px 9px;font-size:9px}
    }

    /* V21: compact dark theme. No new dependencies or polling endpoints. */
    body.om-v21{background:#101214;color:#e6edf3;font-family:Inter,system-ui,sans-serif;padding:16px 24px;line-height:1.45}
    .om-v21 .hidden{display:none!important}
    .om-header,.om-v21 main{width:100%;max-width:1600px;margin:0 auto}
    .om-header{margin-bottom:16px}
    .om-top{display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;padding:8px 0 14px;border-bottom:1px solid #292e34}
    .om-top-left,.om-top-right{display:flex;align-items:center;gap:7px;flex-wrap:wrap;min-width:0}
    .om-identity{font-size:12px;font-weight:750;color:#e9edf2;overflow-wrap:anywhere;margin-right:5px}
    .om-chip,.om-nav{display:inline-flex;align-items:center;gap:5px;white-space:nowrap;border:1px solid;border-radius:999px;font-weight:700;text-decoration:none;font-size:11px;padding:5px 10px;line-height:1.25}
    .om-chip{font-size:10px;padding:4px 8px}
    .om-green{color:#6ee7b7;background:#0c2b22;border-color:#18523e}
    .om-purple{color:#c4b5fd;background:#241e40;border-color:#493779}
    .om-blue{color:#7dd3fc;background:#132b3b;border-color:#24526c}
    .om-gold{color:#f8d36f;background:#31260e;border-color:#594515}
    .om-red{color:#fda4af;background:#391b23;border-color:#713044}
    .om-nav:hover,.om-top a:hover{filter:brightness(1.28)}
    .om-intro{display:grid;grid-template-columns:minmax(220px,.9fr) minmax(0,1.45fr);align-items:center;gap:18px;padding:18px 0}
    .om-title-block h1{font-size:clamp(22px,2.5vw,36px);font-weight:800;line-height:1.1;letter-spacing:-.035em;margin:0 0 8px;color:#f5f7fa}
    .om-title-block p,.om-stat p{font-size:12px;color:#99a6b3;margin:0;line-height:1.45}
    .om-nav-wrap{display:flex;align-items:center;gap:8px;flex-wrap:wrap;justify-content:flex-start}
    .om-nav{padding:8px 13px;font-size:12px;min-height:34px}
    .om-court-select{display:flex;align-items:center;gap:6px;padding:5px 9px;border:1px solid #2f363d;background:#1b2024;border-radius:999px;max-width:100%;min-height:34px}
    .om-court-select label{font-size:9px;font-weight:800;color:#9aabbc}
    .om-select{background:#242a30;border:1px solid #383f47;border-radius:999px;color:#edf2f7;font-size:11px;font-weight:800;padding:4px 8px;max-width:100%;min-width:0}
    .om-summary{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px}
    .om-stat{background:#181c1f;border:1px solid #30373c;border-radius:12px;padding:14px 16px;min-width:0;min-height:105px}
    .om-stat-top{font-size:10px;font-weight:800;letter-spacing:.05em;display:flex;justify-content:space-between;gap:6px;align-items:center;margin-bottom:8px}
    .om-blue-text{color:#7dd3fc}.om-gold-text{color:#f8d36f}.om-green-text{color:#6ee7b7}
    .om-stat-value{font-size:clamp(17px,1.7vw,24px);font-weight:800;color:#f2f5f7;line-height:1.25;margin-bottom:5px;overflow-wrap:anywhere}
    .om-current{font-size:clamp(16px,1.5vw,21px)}
    .om-next{font-size:11px;color:#93c5fd;margin-top:4px}
    #om-progress-bar{display:block;width:100%;height:6px;border:0;border-radius:20px;background:#333a41;overflow:hidden;accent-color:#f2c04b;margin-top:10px}
    #om-progress-bar::-webkit-progress-bar{background:#333a41;border-radius:20px}#om-progress-bar::-webkit-progress-value{background:#f2c04b;border-radius:20px}#om-progress-bar::-moz-progress-bar{background:#f2c04b;border-radius:20px}
    .om-v21 main>section{background:#181b1e;border:1px solid #30363d;border-radius:15px;box-shadow:none;padding:16px}
    .om-v21 main>section>div:first-child{margin-bottom:12px}
    .om-v21 main h2{font-size:14px;letter-spacing:0;text-transform:none}
    .om-v21 #official-display-caption{color:#a1acb8;font-size:11px}
    .om-v21 #official-day-tabs{margin-top:8px;gap:6px}
    .om-v21 #official-day-tabs span{border-radius:999px;font-size:10px;padding:4px 9px}
    .om-v21 .overflow-x-auto{overflow-x:auto;border-radius:8px}
    .om-v21 table{width:100%;min-width:790px;table-layout:auto;border-collapse:collapse;font-size:12px;line-height:1.4}
    .om-v21 thead{background:#22272b;color:#a7b6c3;font-size:10px;letter-spacing:.03em}
    .om-v21 th{padding:10px 8px;text-align:left;white-space:nowrap}
    .om-v21 th:nth-child(6),.om-v21 th:nth-child(7){text-align:center}
    .om-v21 tbody tr{border-top:1px solid #2a3035}
    .om-v21 tbody td{padding:10px 8px;vertical-align:middle}
    .om-v21 tbody td:nth-child(6),.om-v21 tbody td:nth-child(7){text-align:center}
    .om-v21 tbody tr:hover{background-color:#242a2e}
    .om-v21 .row-menunggu{background:#161a1c}
    .om-v21 .status-badge{min-width:88px;padding:4px 8px;font-size:9px;gap:5px;border-radius:999px;box-shadow:none}
    .om-v21 .status-dot{width:6px;height:6px}
    .om-v21 .badge-menunggu{background:#272d32;border-color:#3a444e;color:#c1ccd5}
    .om-category-meta{display:flex;align-items:center;gap:5px;flex-wrap:wrap;margin-top:3px;color:#a3afbb;font-size:10px}
    .om-category-meta a{margin-top:0!important;border-radius:999px!important;padding:2px 7px!important;font-size:9px!important;letter-spacing:0!important;text-transform:none!important}
    .om-gender{font-size:9px;border-radius:999px;padding:2px 6px;font-weight:700;border:1px solid}
    .om-person-name{font-size:12px;color:#f2f5f7;font-weight:700;overflow-wrap:anywhere}
    .om-team-name{font-size:10px;color:#a8b4bf;margin-top:3px;overflow-wrap:anywhere}
    .om-own-tag{display:inline-block;font-size:9px;font-weight:750;color:#86efac;background:#123c2b;border:1px solid #1e6344;border-radius:999px;padding:1px 6px;margin-left:5px;vertical-align:middle}
    .om-v21 tr.om-own-row:not(.row-bertanding):not(.row-berikutnya):not(.row-ishoma){background:#102920;box-shadow:inset 3px 0 0 #34d399}
    .om-v21 .participant-vs{font-size:10px;margin:4px 0}
    .om-v21 a:focus-visible,.om-v21 select:focus-visible{outline:2px solid #7dd3fc;outline-offset:3px}
    @media(min-width:1050px){.om-v21 th:nth-child(3){width:28%}.om-v21 th:nth-child(5){width:32%}}
    @media(max-width:850px){body.om-v21{padding:12px}.om-intro{grid-template-columns:1fr;gap:12px;padding:15px 0}.om-title-break{display:none}.om-stat{padding:12px}.om-v21 main>section{padding:12px}.om-top{align-items:flex-start}}
    @media(max-width:550px){.om-summary{grid-template-columns:1fr 1fr;gap:8px}.om-stat:last-child{grid-column:1/-1}.om-stat{min-height:88px}.om-top-left,.om-top-right{gap:5px}.om-nav-wrap{gap:6px}.om-nav{font-size:11px;padding:7px 10px}.om-title-block h1{font-size:25px}.om-identity{width:100%}}
    </style>

</head>
<body class="om-v21 p-4 md:p-6 min-h-screen flex flex-col bg-bg_dark text-slate-100 font-sans">
    <header class="om-header">
        <div class="om-top">
            <div class="om-top-left">
                <span class="om-identity">🏢 <?= htmlspecialchars($mk_official_monitor_kontingen_nama) ?></span>
                <span class="om-chip om-green">🔒 PIN KONTINGEN · READ ONLY</span>
                <span class="om-chip om-purple">▣ <?= (int)$mk_official_monitor_active_devices ?>/<?= (int)MK_OFFICIAL_MAX_DEVICES ?> Perangkat</span>
            </div>
            <div class="om-top-right">
                <span class="om-chip om-blue">▣ JADWAL RESMI HARI <?= (int)$official_published_day ?></span>
                <a href="?official_logout=1" class="om-chip om-red" title="Keluar dan langsung membebaskan slot perangkat ini">🔓 Logout PIN</a>
            </div>
        </div>
        <div class="om-intro">
            <div class="om-title-block">
                <h1>Urutan Main /<br class="om-title-break"> Manager Official</h1>
                <p>Pantau urutan main dan jadwal resmi Hari <?= (int)$official_published_day ?> secara langsung tanpa mengubah data pertandingan.</p>
            </div>
            <nav class="om-nav-wrap" aria-label="Navigasi Official">
                <div class="om-court-select"><label for="courtSelector">GELANGGANG</label>
                    <select id="courtSelector" onchange="gantiCourt(this.value)" class="om-select">
                        <?php for ($i = 1; $i <= $jumlah_court; $i++): $label = courtCodeOfficial($i); ?>
                            <option value="<?= $i ?>" <?= $i === $court_id_terpilih ? 'selected' : '' ?>>Court <?= $i ?> · Matras <?= htmlspecialchars($label) ?></option>
                        <?php endfor; ?>
                    </select>
                </div>
                <a id="official-bracket-main" href="pantau_bagan_official.php<?= $bagan_kelas_aktif > 0 ? '?kelas_id='.(int)$bagan_kelas_aktif.'&court='.(int)$court_id_terpilih : '?court='.(int)$court_id_terpilih ?>" class="om-nav om-purple">🏆 Pantau Bagan</a>
                <a href="klasemen_medali_official.php" class="om-nav om-gold" title="Klasemen Juara Umum read only">🏅 Klasemen Medali</a>
                <a href="rekap_hasil_official.php?return_court=<?= (int)$court_id_terpilih ?>" class="om-nav om-green" title="Lihat rekap hasil pertandingan Official (read only)">📋 Rekap Hasil</a>
                <a href="download_jadwal_official_pdf.php" class="om-nav om-red" title="Download satu PDF berisi seluruh Court pada Hari resmi yang sedang dipublikasikan">📄 PDF Semua Court</a>

            </nav>
        </div>
        <div class="om-summary">
            <div class="om-stat">
                <div class="om-stat-top om-blue-text">GELANGGANG AKTIF <span aria-hidden="true">▣</span></div>
                <div class="om-stat-value">Court <?= (int)$court_id_terpilih ?> · Matras <?= htmlspecialchars($court_code) ?></div>
                <p><?= (int)$jumlah_court ?> court aktif hari ini</p>
            </div>
            <div class="om-stat">
                <div class="om-stat-top om-gold-text">PROGRESS JADWAL <span id="om-progress-percent"><?= $total_partai > 0 ? (int)round(100*$total_selesai/$total_partai) : 0 ?>%</span></div>
                <div id="official-progress" class="om-stat-value"><?= (int)$total_selesai ?> / <?= (int)$total_partai ?> selesai</div>
                <progress id="om-progress-bar" max="<?= max(1,(int)$total_partai) ?>" value="<?= (int)$total_selesai ?>" aria-label="Progress jadwal"></progress>
            </div>
            <div class="om-stat">
                <div class="om-stat-top om-green-text">SEDANG BERTANDING</div>
                <div id="official-current-summary" class="om-stat-value om-current">
                    <?= $penugasan_bertanding ? '#'.(int)$penugasan_bertanding['urutan'].' · '.htmlspecialchars($penugasan_bertanding['nama_kategori']) : (($total_partai > $total_selesai) ? 'Belum ada partai aktif' : 'Semua penugasan selesai') ?>
                </div>
                <div id="official-next-summary" class="om-next <?= $penugasan_berikutnya ? '' : 'hidden' ?>">
                    <?= $penugasan_berikutnya ? 'Berikutnya: #'.(int)$penugasan_berikutnya['urutan'].' · '.htmlspecialchars($penugasan_berikutnya['nama_kategori']) : '' ?>
                </div>
                <p id="om-idle-note" <?= $penugasan_bertanding ? 'hidden' : '' ?>><?= $total_selesai < $total_partai ? 'Menunggu pemanggilan partai.' : 'Tidak ada partai tersisa.' ?></p>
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
                    <h2 class="text-sm font-black text-white uppercase tracking-widest">Pantau Jadwal Resmi Hari <?= (int)$official_published_day ?> · Court <?= (int)$court_id_terpilih ?> · Matras <?= htmlspecialchars($court_code) ?></h2>
                    <p id="official-display-caption" class="text-[10px] text-slate-500 mt-1">Hanya Hari <?= (int)$official_published_day ?> yang ditampilkan karena merupakan hari terakhir yang sudah berhasil di-generate. Hari berikutnya baru terbuka setelah Generate Hari berikutnya berhasil.</p>
                    <div id="official-day-tabs" class="mt-3 flex flex-wrap gap-2">
                        <span id="official-tab-active" class="rounded-lg border px-3 py-1.5 text-[10px] font-black official-day-tab-active">✓ HARI <?= (int)$official_published_day ?> · SIAP DIPANTAU</span>
                        <span class="rounded-lg border border-slate-700 bg-slate-950/70 px-3 py-1.5 text-[10px] font-bold text-slate-400">READ ONLY · HARI LAIN DIKUNCI</span>
                    </div>
                </div>
                <div class="flex items-center gap-2 flex-wrap"><span class="px-2 py-1 rounded-full bg-emerald-500/10 border border-emerald-500/30 text-emerald-300 text-[9px] font-black uppercase">D2.4C</span><span class="px-3 py-1.5 rounded-full bg-cyan-500/10 border border-cyan-500/30 text-cyan-300 text-[10px] font-black uppercase">Jumlah Court aktif: <?= (int)$jumlah_court ?></span><span id="official-active-day-badge" class="<?= !empty($official_display['managed']) ? '' : 'hidden' ?> px-3 py-1.5 rounded-full bg-blue-500/10 border border-blue-500/30 text-blue-300 text-[9px] font-black uppercase">Jadwal Hari <?= (int)$official_published_day ?></span><span id="official-live-state" class="px-3 py-1.5 rounded-full bg-emerald-500/10 border border-emerald-500/30 text-emerald-300 text-[9px] font-black uppercase">● LIVE</span></div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs min-w-[820px]">
                    <thead class="text-[9px] uppercase tracking-widest text-slate-500">
                        <tr>
                            <th class="p-2 w-16">Urut</th>
                            <th class="p-2 w-28">Jam Rencana</th>
                            <th class="p-2">Kategori</th>
                            <th class="p-2 w-28">Game</th>
                            <th class="p-2">Peserta</th>
                            <th class="p-2 w-28 text-center">Nilai Resmi</th>
                            <th class="p-2 w-28">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($penugasan_paniteras)): ?>
                        <tr class="border-t border-slate-700/50">
                            <td colspan="7" class="p-8 text-center text-slate-500 italic">Belum ada partai terjadwal untuk Hari <?= (int)$official_published_day ?> pada Court ini.</td>
                        </tr>
                    <?php else: ?>
                        <?php
                        $ishomaSudahDitampilkan = false;
                        $adaPartaiTampil = false;
                        foreach ($penugasan_paniteras as $row):
                            $status = strtolower(trim((string)($row['assignment_status'] ?? 'queued')));
                            $is_bye = isByeRowOfficial($row);

                            // Jangan tampilkan Kontingen/Atlet VS BYE, BYE VS Kontingen/Atlet, maupun BYE VS BYE.
                            if ($is_bye) continue;
                            $adaPartaiTampil = true;

                            $jamMulaiRow = trim((string)($row['waktu_mulai_rencana'] ?? ''));
                            $jamMulaiNorm = $jamMulaiRow !== '' ? substr($jamMulaiRow, 0, 5) : '';

                            // Sisipkan ISHOMA sebelum partai pertama yang dimulai pukul 13.00 atau sesudahnya.
                            // Jika seluruh partai selesai sebelum 13.00, fallback baris ISHOMA ditambahkan setelah loop.
                            if (!$ishomaSudahDitampilkan && $jamMulaiNorm !== '' && $jamMulaiNorm >= $ishoma_selesai):
                                $ishomaSudahDitampilkan = true;
                        ?>
                        <tr class="border-t border-amber-500/30 row-ishoma" data-ishoma-row="1">
                            <td class="p-3 font-black text-amber-300">☕</td>
                            <td class="p-3 whitespace-nowrap">
                                <div class="ishoma-time"><?= htmlspecialchars($ishoma_mulai) ?> - <?= htmlspecialchars($ishoma_selesai) ?></div>
                                <div class="text-[9px] text-amber-200/60">Jeda resmi</div>
                            </td>
                            <td class="p-3" colspan="4">
                                <div class="ishoma-title">🍽️ <?= htmlspecialchars($ishoma_label) ?></div>
                                <div class="ishoma-note">Pertandingan dilanjutkan kembali setelah waktu istirahat selesai.</div>
                            </td>
                            <td class="p-3">
                                <span class="status-badge badge-ishoma"><span class="status-dot"></span><span>ISTIRAHAT</span></span>
                            </td>
                        </tr>
                        <?php endif; ?>
                        <?php
                            $is_g15_not_required = preg_match('/\bG-?\s*15\b/i',(string)($row['keterangan_partai']??''))
                                && !empty($g15_not_required_map[(int)($row['master_kelas_id']??0)]);
                            $is_bertanding = ($penugasan_bertanding && (int)$row['id'] === (int)$penugasan_bertanding['id']);
                            $is_berikutnya = ($penugasan_berikutnya && (int)$row['id'] === (int)$penugasan_berikutnya['id']);
                            $rawMerah = getNamaAtletOfficial($row['atlet_merah'] ?? '-');
                            $rawPutih = getNamaAtletOfficial($row['atlet_putih'] ?? '-');
                            $kelasIdRow = (int)($row['master_kelas_id'] ?? 0);

                            $authM = officialV13AuthoritativePlaceholderPair($pdo,$row,$rawMerah);
                            $authP = officialV13AuthoritativePlaceholderPair($pdo,$row,$rawPutih);

                            if ($authM) {
                                $merah_tampil = (string)$authM['name'];
                                $km = trim((string)$authM['kontingen']);
                            } else {
                                $merah_tampil = officialResolveLegacyParticipant($pdo, $rawMerah, $kelasIdRow);
                                $merah_tampil = officialV9PairDisplay($pdo,$row,$merah_tampil,(string)($row['kontingen_merah']??''));
                                $km = trim((string)($row['kontingen_merah'] ?? ''));
                            }

                            if ($authP) {
                                $putih_tampil = (string)$authP['name'];
                                $kp = trim((string)$authP['kontingen']);
                            } else {
                                $putih_tampil = officialResolveLegacyParticipant($pdo, $rawPutih, $kelasIdRow);
                                $putih_tampil = officialV9PairDisplay($pdo,$row,$putih_tampil,(string)($row['kontingen_putih']??''));
                                $kp = trim((string)($row['kontingen_putih'] ?? ''));
                            }

                            $game_tampil = trim((string)($row['display_game'] ?? '')) !== '' ? (string)$row['display_game'] : officialGameLabel($row);
                            $is_beregu_row = isBereguCategoryOfficial((string)($row['nama_kategori'] ?? ''));
                            // Fallback untuk data legacy: pada kelas beregu nama kontingen kadang tersimpan di kolom atlet.
                            $km_detail = $km !== '' && $km !== '-' ? $km : ($is_beregu_row ? trim((string)($row['atlet_merah'] ?? '')) : '');
                            $kp_detail = $kp !== '' && $kp !== '-' ? $kp : ($is_beregu_row ? trim((string)($row['atlet_putih'] ?? '')) : '');

                            if ($km !== '' && $km !== '-' && strpos($merah_tampil, '(' . $km . ')') === false
                                && officialNormKey($merah_tampil) !== officialNormKey($km)
                                && stripos($merah_tampil, 'Pemenang G-') === false && stripos($merah_tampil, 'Kalah G-') === false
                                && stripos($merah_tampil, 'BYE') === false) {
                                $merah_tampil .= ' (' . $km . ')';
                            }
                            if ($kp !== '' && $kp !== '-' && strpos($putih_tampil, '(' . $kp . ')') === false
                                && officialNormKey($putih_tampil) !== officialNormKey($kp)
                                && stripos($putih_tampil, 'Pemenang G-') === false && stripos($putih_tampil, 'Kalah G-') === false
                                && stripos($putih_tampil, 'BYE') === false) {
                                $putih_tampil .= ' (' . $kp . ')';
                            }

                            $statusLabel = 'MENUNGGU';
                            $statusClass = 'badge-menunggu';
                            $rowClass = 'row-menunggu';

                            if ($is_g15_not_required) {
                                $statusLabel = 'TIDAK PERLU MAIN';
                                $statusClass = 'badge-tidak-perlu';
                                $rowClass = '';
                            } elseif ($status === 'done') {
                                $statusLabel = 'SELESAI';
                                $statusClass = 'badge-selesai';
                                $rowClass = '';
                            } elseif ($status === 'skipped') {
                                $statusLabel = 'DILEWATI';
                                $statusClass = 'badge-dilewati';
                                $rowClass = '';
                            } elseif ($is_bertanding) {
                                $statusLabel = 'BERTANDING';
                                $statusClass = 'badge-bertanding';
                                $rowClass = 'row-bertanding';
                            } elseif ($is_berikutnya) {
                                $statusLabel = 'BERIKUTNYA';
                                $statusClass = 'badge-berikutnya';
                                $rowClass = 'row-berikutnya';
                            }
                        ?>
                        <tr id="official-row-<?= (int)$row['id'] ?>" data-rundown-id="<?= (int)$row['id'] ?>" data-day="<?= max(1,(int)($row['hari'] ?? 1)) ?>" data-is-bye="0" data-g15-not-required="<?= $is_g15_not_required ? '1' : '0' ?>" data-db-status="<?= htmlspecialchars($status, ENT_QUOTES, 'UTF-8') ?>" data-urutan="<?= (int)$row['urutan'] ?>" data-category="<?= htmlspecialchars($row['nama_kategori'], ENT_QUOTES, 'UTF-8') ?>" data-is-beregu="<?= $is_beregu_row ? '1' : '0' ?>" data-km="<?= htmlspecialchars($km_detail, ENT_QUOTES, 'UTF-8') ?>" data-kp="<?= htmlspecialchars($kp_detail, ENT_QUOTES, 'UTF-8') ?>" class="border-t border-slate-700/50 <?= $rowClass ?>">
                            <td class="p-2 font-black text-white">#<?= (int)$row['urutan'] ?></td>
                            <td class="p-2">
                                <?php $jamMulai = trim((string)($row['waktu_mulai_rencana'] ?? '')); $jamSelesai = trim((string)($row['waktu_selesai_rencana'] ?? '')); ?>
                                <div class="font-black text-cyan-300"><?= htmlspecialchars($jamMulai !== '' ? $jamMulai : '--:--') ?></div>
                                <div class="text-[9px] text-slate-500"><?= htmlspecialchars($jamSelesai !== '' ? 's.d. '.$jamSelesai : 'estimasi') ?></div>
                            </td>
                            <td class="p-2">
                                <div class="font-bold text-slate-200"><?= htmlspecialchars($row['nama_kategori']) ?></div>
                                <div class="om-category-meta">
                                <?php $omGender = preg_match('/\b(campuran|putri|putra)\b/iu', (string)$row['nama_kategori'], $omGenderMatch) ? strtolower($omGenderMatch[1]) : ''; ?>
                                <?php if ($omGender !== ''): ?><span class="om-gender <?= $omGender === 'putri' ? 'om-red' : ($omGender === 'putra' ? 'om-blue' : 'om-purple') ?>"><?= htmlspecialchars(ucfirst($omGender)) ?></span><?php endif; ?>
                                <span><?= htmlspecialchars($row['jenis_lomba']) ?> · <?= (int)$row['durasi_menit'] ?> menit</span>
                                <?php if ((int)($row['master_kelas_id'] ?? 0) > 0): ?>
                                    <a href="pantau_bagan_official.php?kelas_id=<?= (int)$row['master_kelas_id'] ?>&court=<?= (int)$court_id_terpilih ?>" class="mt-1.5 inline-flex items-center gap-1 rounded-md border border-indigo-500/30 bg-indigo-500/10 px-2 py-1 text-[9px] font-black uppercase tracking-wide text-indigo-300 hover:bg-indigo-500/20">🏆 Pantau Bagan</a>
                                <?php endif; ?>
                                </div>
                            </td>
                            <td class="p-2 font-black text-cyan-300 whitespace-nowrap"><?= htmlspecialchars($game_tampil) ?></td>
                            <td id="official-participant-<?= (int)$row['id'] ?>" class="p-2 text-slate-300">
                                <div class="participant-side">
                                    <div><?= htmlspecialchars($merah_tampil) ?></div>
                                    <?php if ($is_beregu_row): ?>
                                        <?= officialBereguDetailHtml((string)$row['nama_kategori'], $km_detail, $official_beregu_details) ?>
                                    <?php endif; ?>
                                </div>
                                <?php if ($putih_tampil && $putih_tampil !== '-'): ?>
                                    <span class="participant-vs">VS</span>
                                    <div class="participant-side">
                                        <div><?= htmlspecialchars($putih_tampil) ?></div>
                                        <?php if ($is_beregu_row): ?>
                                            <?= officialBereguDetailHtml((string)$row['nama_kategori'], $kp_detail, $official_beregu_details) ?>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="p-2 text-center whitespace-nowrap">
                                <span id="official-score-<?= (int)$row['id'] ?>" class="font-black <?= isset($official_v16_scores[(int)$row['id']]) ? 'text-amber-300' : 'text-slate-500' ?>" title="Nilai resmi per partai; M = Merah, P = Putih"><?= htmlspecialchars(officialV16ScoreText($official_v16_scores[(int)$row['id']] ?? null), ENT_QUOTES, 'UTF-8') ?></span>
                            </td>
                            <td class="p-2">
                                <span id="official-status-<?= (int)$row['id'] ?>" class="status-badge <?= $statusClass ?>">
                                    <span class="status-dot"></span>
                                    <span class="official-status-label"><?= $statusLabel ?></span>
                                </span>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if ($adaPartaiTampil && !$ishomaSudahDitampilkan): ?>
                        <tr class="border-t border-amber-500/30 row-ishoma" data-ishoma-row="1">
                            <td class="p-3 font-black text-amber-300">☕</td>
                            <td class="p-3 whitespace-nowrap">
                                <div class="ishoma-time"><?= htmlspecialchars($ishoma_mulai) ?> - <?= htmlspecialchars($ishoma_selesai) ?></div>
                                <div class="text-[9px] text-amber-200/60">Jeda resmi</div>
                            </td>
                            <td class="p-3" colspan="4">
                                <div class="ishoma-title">🍽️ <?= htmlspecialchars($ishoma_label) ?></div>
                                <div class="ishoma-note">Pertandingan dilanjutkan kembali setelah waktu istirahat selesai.</div>
                            </td>
                            <td class="p-3">
                                <span class="status-badge badge-ishoma"><span class="status-dot"></span><span>ISTIRAHAT</span></span>
                            </td>
                        </tr>
                        <?php endif; ?>
                        <?php if (!$adaPartaiTampil): ?>
                        <tr class="border-t border-slate-700/50">
                            <td colspan="7" class="p-8 text-center text-slate-500 italic">Tidak ada partai yang perlu dimainkan pada Court ini. Partai BYE tidak ditampilkan.</td>
                        </tr>
                        <?php endif; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <?php if ($official_v16_error): ?><p class="mt-3 text-xs text-amber-300">Pembacaan nilai resmi belum berhasil. Refresh halaman; status pertandingan tetap berjalan.</p><?php endif; ?>
        <p class="mt-3 text-xs text-slate-400">Nilai Resmi: Embu per penampilan setelah SAHKAN NILAI; Randori setelah SIMPAN HASIL. M = Merah, P = Putih. Tanda — berarti nilai resmi belum terbaca. Pengaturan sembunyikan partai selesai tetap berlaku.</p>
        <div class="mt-4 rounded-xl border border-emerald-500/20 bg-emerald-500/5 p-3 text-[10px] sm:text-xs text-emerald-200/80">
            🔒 <strong>Mode Manager Official:</strong> halaman ini tidak memiliki fungsi ubah status, simpan nilai, panggil matras, atau perubahan database.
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
const OFFICIAL_PUBLISHED_DAY = <?= (int)$official_published_day ?>;
const OFFICIAL_BEREGU_DETAILS = <?= json_encode($official_beregu_details, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;
let officialDisplay = <?= json_encode($official_display, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;
let officialViewMode = 'active';
const officialRowState = new Map();
const OFFICIAL_BASE_MS = 12000;
const OFFICIAL_MAX_BACKOFF_MS = 60000;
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
    officialRowState.set(Number(id), state);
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

function officialNormBereguKey(v) {
    return String(v || '').trim().replace(/\s+/g, ' ').toUpperCase();
}

function officialBereguKeyJs(kategori, kontingen) {
    return officialNormBereguKey(kategori) + '||' + officialNormBereguKey(kontingen);
}

function officialBereguDetailHtmlJs(kategori, kontingen) {
    kontingen = String(kontingen || '').trim();
    if (!kontingen || kontingen === '-') return '';
    const names = OFFICIAL_BEREGU_DETAILS[officialBereguKeyJs(kategori, kontingen)] || [];
    if (!Array.isArray(names) || names.length === 0) return '';
    return `<details class="mt-1.5 group">
        <summary class="inline-flex cursor-pointer list-none items-center gap-1 rounded-md border border-emerald-500/30 bg-emerald-500/10 px-2 py-1 text-[9px] font-black uppercase tracking-wide text-emerald-300 hover:bg-emerald-500/20">👥 Detail Atlet</summary>
        <div class="mt-1.5 max-w-sm rounded-lg border border-slate-700 bg-slate-950/80 p-2 shadow-lg">
            <div class="mb-1.5 text-[9px] font-black uppercase tracking-widest text-emerald-300">Anggota Regu · ${officialEsc(kontingen)}</div>
            <ol class="list-decimal space-y-1 pl-4 text-[10px] text-slate-200">${names.map(n => `<li>${officialEsc(n)}</li>`).join('')}</ol>
        </div>
    </details>`;
}


// V21: presentational participant decoration. Exact team label only; do not guess from athlete names.
const OM_V21_TEAM = <?= json_encode((string)$mk_official_monitor_kontingen_nama, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_INVALID_UTF8_SUBSTITUTE) ?>;
function omV21Norm(v) { return String(v || '').trim().replace(/\s+/g,' ').toUpperCase(); }
function omV21DecorateRow(row) {
    if (!row) return;
    const own=omV21Norm(OM_V21_TEAM);
    let ownRow=false;
    const sides=row.querySelectorAll('.participant-side');
    sides.forEach((side,i)=>{
        const node=side.firstElementChild;
        if(!node || node.classList.contains('om-person-name')) { if(node?.querySelector('.om-own-tag')) ownRow=true; return; }
        const raw=node.textContent.trim();
        if (!raw || raw==='-') return;
        const hint=String(row.getAttribute(i===0?'data-km':'data-kp')||'').trim();
        const match=raw.match(/^(.*?)\s*\(([^()]*)\)\s*$/u);
        let name=raw, team='';
        // Existing render includes team suffix. Confirm it against known team or logged-in team.
        if(match && (omV21Norm(match[2])===omV21Norm(hint) || (own && omV21Norm(match[2])===own))) { name=match[1].trim();team=match[2].trim(); }
        else if(hint && omV21Norm(raw)===omV21Norm(hint)) team=hint;
        const actual=!/^(?:BYE\b|TBD\b|FINALIS\b|(?:PASANGAN|ATLET|REGU|PESERTA)\s*#|(?:Pemenang|Kalah|Winner|Loser|Juara|Runner[ -]?up|Peringkat|Lolos)\s+(?:G[ -]*\d|POOL\b|GROUP\b|BABAK\b|SEMIFINAL\b|FINAL\b))/iu.test(name);
        const isOwn=!!(own && actual && (omV21Norm(team)===own || omV21Norm(raw)===own));
        node.classList.add('om-person-name');node.textContent=name;
        if(isOwn){const tag=document.createElement('span');tag.className='om-own-tag';tag.textContent='Kontingen Anda';node.appendChild(tag);ownRow=true;}
        if(team && omV21Norm(team)!==omV21Norm(name)){const sub=document.createElement('div');sub.className='om-team-name';sub.textContent=team;node.after(sub);}
    });
    row.classList.toggle('om-own-row',ownRow);
}

function officialParticipantSideHtml(text, kategori, kontingen, isBeregu) {
    const detail = isBeregu ? officialBereguDetailHtmlJs(kategori, kontingen) : '';
    return `<div class="participant-side"><div>${officialEsc(text || '-')}</div>${detail}</div>`;
}

function officialUpdateParticipant(item) {
    if (!item || !item.id) return;
    const el = document.getElementById('official-participant-' + item.id);
    const row = document.getElementById('official-row-' + item.id);
    if (!el || !row) return;
    const merah = String(item.merah || '-');
    const putih = String(item.putih || '-');
    const kategori = row.getAttribute('data-category') || '';
    const isBeregu = row.getAttribute('data-is-beregu') === '1';
    const km = row.getAttribute('data-km') || '';
    const kp = row.getAttribute('data-kp') || '';
    el.innerHTML = officialParticipantSideHtml(merah, kategori, km, isBeregu)
        + ((putih && putih !== '-') ? '<span class="participant-vs">VS</span>' + officialParticipantSideHtml(putih, kategori, kp, isBeregu) : '');
    omV21DecorateRow(row);
}

function officialUpdateDayControls() {
    const managed = !!officialDisplay?.managed;
    const activeDay = OFFICIAL_PUBLISHED_DAY;
    const previewDay = 0;
    const previewEnabled = false;

    const tabs = document.getElementById('official-day-tabs');
    if (tabs) tabs.classList.toggle('hidden', !managed);
    const activeBtn = document.getElementById('official-tab-active');
    if (activeBtn) activeBtn.textContent = `✓ HARI ${activeDay || 1} · SIAP DIPANTAU`;
    const previewBtn = document.getElementById('official-tab-preview');
    if (previewBtn) {
        previewBtn.textContent = `HARI ${previewDay || 0} · PREVIEW`;
        previewBtn.classList.toggle('hidden', !previewEnabled);
    }
    const badge = document.getElementById('official-active-day-badge');
    if (badge) {
        badge.textContent = `Jadwal Hari ${activeDay || 1}`;
        badge.classList.toggle('hidden', !managed);
    }
    if (officialViewMode === 'preview' && !previewEnabled) officialViewMode = 'active';
}

function officialSetViewMode(mode) {
    officialViewMode = 'active';
    officialApplyDisplayFilter();
}

function officialApplyDisplayFilter() {
    officialUpdateDayControls();
    const managed = !!officialDisplay?.managed;
    const targetDay = OFFICIAL_PUBLISHED_DAY;
    const hideDone = managed && !!officialDisplay?.hide_done && officialViewMode === 'active';
    const maxQueue = managed ? Math.max(0, Number(officialDisplay?.max_queue || 0)) : 0;
    let shownPlayable = 0;

    document.querySelectorAll('tr[data-rundown-id]').forEach(row => {
        const id = Number(row.getAttribute('data-rundown-id') || 0);
        const day = Number(row.getAttribute('data-day') || 1);
        const isBye = row.getAttribute('data-is-bye') === '1';
        const state = officialRowState.get(id) || (isBye ? 'skipped' : 'waiting');

        let visible = targetDay <= 0 || day === targetDay;
        if (visible && hideDone && (state === 'done' || state === 'skipped' || state === 'not_required')) visible = false;

        if (visible && maxQueue > 0 && !isBye && state !== 'done' && state !== 'skipped' && state !== 'not_required') {
            shownPlayable++;
            if (shownPlayable > maxQueue) visible = false;
        }
        row.classList.toggle('official-row-hidden', !visible);
    });

    const activeBtn = document.getElementById('official-tab-active');
    const previewBtn = document.getElementById('official-tab-preview');
    if (activeBtn) activeBtn.style.opacity = officialViewMode === 'active' ? '1' : '.55';
    if (previewBtn) previewBtn.style.opacity = officialViewMode === 'preview' ? '1' : '.55';
    const caption = document.getElementById('official-display-caption');
    if (caption) {
        caption.textContent = `Jadwal resmi Hari ke-${targetDay}. Hari lain dikunci sampai proses Generate Hari berikutnya berhasil.`;
    }
}

function officialRowIsPublished(id) {
    const row = document.getElementById('official-row-' + Number(id || 0));
    return !!row && Number(row.getAttribute('data-day') || 0) === OFFICIAL_PUBLISHED_DAY;
}

function officialQueueFromRows(doneSet, skippedSet) {
    const pending = [];
    document.querySelectorAll('tr[data-rundown-id]').forEach(row => {
        const id = Number(row.getAttribute('data-rundown-id') || 0);
        if (!id || Number(row.getAttribute('data-day') || 0) !== OFFICIAL_PUBLISHED_DAY) return;
        const dbStatus = String(row.getAttribute('data-db-status') || '').toLowerCase();
        const isNotRequired = row.getAttribute('data-g15-not-required') === '1';
        if (row.getAttribute('data-is-bye') === '1' || isNotRequired || dbStatus === 'done' || dbStatus === 'skipped' || doneSet.has(id) || skippedSet.has(id)) return;
        pending.push(id);
    });
    return pending;
}

function officialLocalMeta(id) {
    const row = document.getElementById('official-row-' + Number(id || 0));
    if (!row) return null;
    return {
        id: Number(id || 0),
        urutan: Number(row.getAttribute('data-urutan') || 0),
        nama_kategori: row.getAttribute('data-category') || ''
    };
}

function officialRefreshLocalSummary(currentId, nextId) {
    let total = 0, selesai = 0, masihMenunggu = 0;
    document.querySelectorAll('tr[data-rundown-id]').forEach(row => {
        if (Number(row.getAttribute('data-day') || 0) !== OFFICIAL_PUBLISHED_DAY) return;
        total++;
        const id = Number(row.getAttribute('data-rundown-id') || 0);
        const state = officialRowState.get(id) || 'waiting';
        if (state === 'done' || state === 'not_required') selesai++;
        else if (state !== 'skipped') masihMenunggu++;
    });
    const progress = document.getElementById('official-progress');
    if (progress) progress.textContent = `${selesai} / ${total} selesai`;
    const bar=document.getElementById('om-progress-bar');
    if(bar){bar.max=Math.max(1,total);bar.value=selesai;}
    const pct=document.getElementById('om-progress-percent');
    if(pct) pct.textContent=(total>0?Math.round(100*selesai/total):0)+'%';
    const idle=document.getElementById('om-idle-note');
    if(idle){idle.hidden=!!currentId;idle.textContent=masihMenunggu>0?'Menunggu pemanggilan partai.':'Tidak ada partai tersisa.';}

    const cur = officialLocalMeta(currentId);
    const nxt = officialLocalMeta(nextId);
    const currentSummary = document.getElementById('official-current-summary');
    if (currentSummary) currentSummary.textContent = cur
        ? `#${cur.urutan} · ${cur.nama_kategori}`
        : (masihMenunggu > 0 ? 'Belum ada partai aktif' : 'Semua penugasan Hari ' + OFFICIAL_PUBLISHED_DAY + ' selesai');
    const nextSummary = document.getElementById('official-next-summary');
    if (nextSummary) {
        if (nxt) {
            nextSummary.textContent = `Berikutnya: #${nxt.urutan} · ${nxt.nama_kategori}`;
            nextSummary.classList.remove('hidden');
        } else {
            nextSummary.textContent = '';
            nextSummary.classList.add('hidden');
        }
    }
}

function officialApplyPayload(data) {
    if (!data || data.status !== 'success') throw new Error(data?.message || 'Status tidak valid');
    // Hari Official dikunci oleh Generate Jadwal; response API tidak boleh mengubahnya.
    officialDisplay = { ...officialDisplay, managed: true, active_day: OFFICIAL_PUBLISHED_DAY, preview_day: 0, preview_enabled: false };

    const done = new Set((data.done_ids || []).map(Number));
    const skipped = new Set((data.skipped_ids || []).map(Number));

    // STATUS SYNC V5: status final dari panitera_assignment_state tidak boleh
    // diturunkan lagi menjadi MAIN/BERIKUTNYA hanya karena payload API terlambat.
    document.querySelectorAll('tr[data-rundown-id]').forEach(row => {
        const id = Number(row.getAttribute('data-rundown-id') || 0);
        const dbStatus = String(row.getAttribute('data-db-status') || '').toLowerCase();
        if (!id) return;
        if (dbStatus === 'done') done.add(id);
        if (dbStatus === 'skipped') skipped.add(id);
    });

    const apiCurrentId = Number(data.current?.id || 0);
    const apiNextId = Number(data.next?.id || 0);
    const active = new Set((data.active_ids || []).map(Number));
    const isNotRequiredId = (id) => {
        const r = document.getElementById('official-row-' + Number(id || 0));
        return !!r && r.getAttribute('data-g15-not-required') === '1';
    };
    const pendingLocal = officialQueueFromRows(done, skipped);

    // BERTANDING hanya boleh berasal dari status active. API dan snapshot halaman
    // saling menjadi fallback, tetapi queued pertama tidak pernah dipromosikan menjadi current.
    const dbActiveRow = Array.from(document.querySelectorAll('tr[data-rundown-id]')).find(row => {
        const id = Number(row.getAttribute('data-rundown-id') || 0);
        const day = Number(row.getAttribute('data-day') || 0);
        const dbStatus = String(row.getAttribute('data-db-status') || '').toLowerCase();
        const isNotRequired = row.getAttribute('data-g15-not-required') === '1';
        return id > 0 && day === OFFICIAL_PUBLISHED_DAY && !isNotRequired && dbStatus === 'active' && !done.has(id) && !skipped.has(id);
    });
    const dbActiveId = Number(dbActiveRow?.getAttribute('data-rundown-id') || 0);

    let currentId = 0;
    for (const id of pendingLocal) {
        if (active.has(id) && officialRowIsPublished(id) && !isNotRequiredId(id)) { currentId = id; break; }
    }
    if (!currentId && dbActiveId && !done.has(dbActiveId) && !skipped.has(dbActiveId)) currentId = dbActiveId;

    let nextId = 0;
    if (currentId) {
        const idx = pendingLocal.indexOf(currentId);
        if (idx >= 0) nextId = Number(pendingLocal.slice(idx + 1).find(id => !active.has(id) && !isNotRequiredId(id)) || 0);
        if (!nextId && officialRowIsPublished(apiNextId) && apiNextId !== currentId && !done.has(apiNextId) && !skipped.has(apiNextId) && !isNotRequiredId(apiNextId)) nextId = apiNextId;
    }

    document.querySelectorAll('tr[data-rundown-id]').forEach(row => {
        const id = Number(row.getAttribute('data-rundown-id') || 0);
        if (!id) return;
        const isBye = row.getAttribute('data-is-bye') === '1';
        const isNotRequired = row.getAttribute('data-g15-not-required') === '1';
        if (isNotRequired) {
            officialApplyRowStatus(id, 'not_required');
        } else if (isBye) {
            row.setAttribute('data-db-status','skipped');
            officialApplyRowStatus(id, 'skipped');
        } else if (done.has(id)) {
            row.setAttribute('data-db-status','done');
            officialApplyRowStatus(id, 'done');
        } else if (skipped.has(id)) {
            row.setAttribute('data-db-status','skipped');
            officialApplyRowStatus(id, 'skipped');
        } else if (id === currentId) {
            officialApplyRowStatus(id, 'current');
        } else if (id === nextId) {
            officialApplyRowStatus(id, 'next');
        } else {
            officialApplyRowStatus(id, 'waiting');
        }
    });

    officialApplyDisplayFilter();
    if (apiCurrentId === currentId) officialUpdateParticipant(data.current);
    if (apiNextId === nextId) officialUpdateParticipant(data.next);
    officialRefreshLocalSummary(currentId, nextId);

    officialSetLiveState('ok', '● LIVE');
}

// V16: nilai tidak berada di cell peserta, sehingga polling nama tidak menimpanya.
let officialV16ScoreBusy = false;
async function officialV16RefreshScores() {
    if (document.hidden || officialV16ScoreBusy) return;
    officialV16ScoreBusy = true;
    const ac = new AbortController();
    const timer = setTimeout(() => ac.abort(), 6000);
    try {
        const u = new URL(window.location.href);
        u.search = '';
        u.searchParams.set('court', String(OFFICIAL_COURT));
        u.searchParams.set('official_scores_v16', '1');
        u.searchParams.set('_', String(Date.now()));
        const res = await fetch(u.toString(), {cache:'no-store', credentials:'same-origin', signal:ac.signal, headers:{Accept:'application/json'}});
        if (!res.ok) return;
        const data = await res.json();
        if (data.status !== 'success' || Number(data.day) !== OFFICIAL_PUBLISHED_DAY || Number(data.court) !== OFFICIAL_COURT || !data.scores || typeof data.scores !== 'object') return;
        document.querySelectorAll('tr[data-rundown-id]').forEach(row => {
            const id = Number(row.getAttribute('data-rundown-id') || 0);
            const el = document.getElementById('official-score-' + id);
            if (!el || !officialRowIsPublished(id)) return;
            const s = data.scores[id];
            const fmt = v => typeof v === 'number' && Number.isFinite(v) ? v.toFixed(s?.randori ? 0 : 2) : '—';
            el.textContent = !s ? '—' : (s.duel ? 'M '+fmt(s.merah)+' : P '+fmt(s.putih) : fmt(s.merah ?? s.putih));
            el.classList.toggle('text-amber-300', !!s);
            el.classList.toggle('text-slate-500', !s);
        });
    } catch (err) { /* Koneksi skor gagal: pertahankan tampilan terakhir, jangan ganggu polling status. */ }
    finally { clearTimeout(timer); officialV16ScoreBusy = false; }
}

async function officialPollNow() {
    if (document.hidden) return;
    if (officialAbort) officialAbort.abort();
    officialAbort = new AbortController();
    const timeout = setTimeout(() => officialAbort.abort(), 6000);

    try {
        const res = await fetch(`api_urutanmain_official.php?court=${encodeURIComponent(OFFICIAL_COURT)}&_=${Date.now()}`, {
            method: 'GET',
            cache: 'no-store',
            signal: officialAbort.signal,
            headers: { 'Accept': 'application/json' }
        });
        if (!res.ok) throw new Error('HTTP ' + res.status);
        const data = await res.json();
        officialApplyPayload(data);
        void officialV16RefreshScores();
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
    const jitter = Math.floor(Math.random() * 2500);
    officialPollTimer = setTimeout(officialPollNow, immediate ? 500 : backoff + jitter);
}

document.addEventListener('visibilitychange', () => {
    if (document.hidden) {
        if (officialPollTimer) clearTimeout(officialPollTimer);
        if (officialAbort) officialAbort.abort();
    } else {
        officialScheduleNext(true);
    }
});

document.querySelectorAll('tr[data-rundown-id]').forEach(row => {
    const id = Number(row.getAttribute('data-rundown-id') || 0);
    const isBye = row.getAttribute('data-is-bye') === '1';
    const isNotRequired = row.getAttribute('data-g15-not-required') === '1';
    const dbStatus = String(row.getAttribute('data-db-status') || '').toLowerCase();
    if (!id || officialRowState.has(id)) return;
    if (isNotRequired) officialRowState.set(id, 'not_required');
    else if (isBye || dbStatus === 'skipped') officialRowState.set(id, 'skipped');
    else if (dbStatus === 'done') officialRowState.set(id, 'done');
    else officialRowState.set(id, 'waiting');
});
document.querySelectorAll('tr[data-rundown-id]').forEach(omV21DecorateRow);
officialApplyDisplayFilter();
officialScheduleNext(false);

// OFFICIAL MONITOR ACCESS V1 — heartbeat perangkat.
// Menjaga slot tetap aktif selama halaman benar-benar terbuka.
let mkOfficialDeviceHeartbeatTimer = null;
async function mkOfficialDeviceHeartbeat() {
    if (document.hidden) return;
    try {
        const u = new URL(window.location.href);
        u.searchParams.set('action', 'official_device_heartbeat');
        u.searchParams.set('_', String(Date.now()));
        const r = await fetch(u.toString(), {cache:'no-store', credentials:'same-origin'});
        if (r.status === 401) {
            window.location.reload();
            return;
        }
    } catch (e) {}
}
mkOfficialDeviceHeartbeatTimer = window.setInterval(mkOfficialDeviceHeartbeat, 5 * 60 * 1000);
document.addEventListener('visibilitychange', () => {
    if (!document.hidden) mkOfficialDeviceHeartbeat();
});

</script>
</body>
</html>
