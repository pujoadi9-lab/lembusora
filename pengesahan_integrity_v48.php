<?php
// PENGESAHAN INTEGRITY V48 - shared resolver
// Tujuan: kunci scan ke kombinasi KELAS + G-x + rundown yang benar, dan
// pulihkan identitas kontingen dari sebanyak mungkin sumber tanpa SQL migrasi.

if (!function_exists('pg48_upper')) {
    function pg48_upper(string $v): string {
        return function_exists('mb_strtoupper') ? mb_strtoupper($v, 'UTF-8') : strtoupper($v);
    }
}

if (!function_exists('pg48_norm')) {
    function pg48_norm(string $v): string {
        $v = html_entity_decode(trim($v), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $v = pg48_upper($v);
        $v = preg_replace('/\bKAB\.?\s+/u', 'KABUPATEN ', $v);
        $v = preg_replace('/\bKABUPATEN\s+KABUPATEN\b/u', 'KABUPATEN', $v);
        $v = preg_replace('/\s+/u', ' ', $v);
        $v = preg_replace('/[^A-Z0-9 ]/u', '', $v);
        return trim((string)$v);
    }
}

if (!function_exists('pg48_eq')) {
    function pg48_eq(string $a, string $b): bool {
        $a = pg48_norm($a); $b = pg48_norm($b);
        return $a !== '' && $b !== '' && $a === $b;
    }
}

if (!function_exists('pg48_game_no')) {
    function pg48_game_no(string $v): int {
        return preg_match('/\bG-?\s*(\d+)\b/i', $v, $m) ? (int)$m[1] : 0;
    }
}

if (!function_exists('pg48_clean_barcode')) {
    function pg48_clean_barcode(string $raw): string {
        $v = trim(html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($v === '') return '';
        // Scanner tertentu mengembalikan URL yang memuat kode barcode.
        if (preg_match('~^https?://~i', $v)) {
            $parts = @parse_url($v);
            if (is_array($parts)) {
                $q = [];
                if (!empty($parts['query'])) parse_str((string)$parts['query'], $q);
                foreach (['barcode','kode_barcode','code','kode','qr'] as $k) {
                    if (!empty($q[$k]) && is_scalar($q[$k])) return trim((string)$q[$k]);
                }
                $path = trim((string)($parts['path'] ?? ''), '/');
                if ($path !== '') {
                    $last = basename($path);
                    if ($last !== '' && $last !== '.' && $last !== '/') return rawurldecode($last);
                }
            }
        }
        return rawurldecode($v);
    }
}

if (!function_exists('pg48_load_rundown')) {
    function pg48_load_rundown(PDO $pdo, int $id): ?array {
        if ($id <= 0) return null;
        $st = $pdo->prepare("SELECT rd.*, COALESCE(mk.nama_kategori,rd.nama_kategori) AS nama_kategori_resolved,
                                    COALESCE(mk.jenis_lomba,rd.jenis_lomba) AS jenis_lomba_resolved
                             FROM rundown_detail rd
                             LEFT JOIN master_kelas mk ON mk.id=rd.master_kelas_id
                             WHERE rd.id=? LIMIT 1");
        $st->execute([$id]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        return $r ?: null;
    }
}

if (!function_exists('pg48_row_matches_context')) {
    function pg48_row_matches_context(array $row, int $kelasId, int $gameNo): bool {
        if ($kelasId > 0 && (int)($row['master_kelas_id'] ?? 0) !== $kelasId) return false;
        if ($gameNo > 0 && pg48_game_no((string)($row['keterangan_partai'] ?? '')) !== $gameNo) return false;
        return true;
    }
}

if (!function_exists('pg48_resolve_rundown')) {
    function pg48_resolve_rundown(PDO $pdo, int $postedId, int $postedCourt, int $kelasId, string $matchLabel): array {
        $gameNo = pg48_game_no($matchLabel);
        $posted = pg48_load_rundown($pdo, $postedId);

        // 1) ID dari halaman valid dan konteks kelas/G-x cocok -> pakai langsung.
        if ($posted && pg48_row_matches_context($posted, $kelasId, $gameNo)) {
            return ['row'=>$posted,'source'=>'posted_id','requested_id'=>$postedId];
        }

        // 2) Session matras adalah bukti operasional partai yang benar-benar dipanggil.
        if ($postedCourt > 0) {
            try {
                $st = $pdo->prepare("SELECT peserta_id FROM session_matras WHERE court_id=? LIMIT 1");
                $st->execute([$postedCourt]);
                $sid = (int)$st->fetchColumn();
                $sessionRow = pg48_load_rundown($pdo, $sid);
                if ($sessionRow && pg48_row_matches_context($sessionRow, $kelasId, $gameNo)) {
                    return ['row'=>$sessionRow,'source'=>'session_matras','requested_id'=>$postedId];
                }
            } catch (Throwable $e) {}
        }

        // 3) Cari authoritative berdasarkan kelas + nomor G-x. Court bukan kunci karena partai dapat dipindah.
        if ($kelasId > 0) {
            $st = $pdo->prepare("SELECT rd.*, COALESCE(mk.nama_kategori,rd.nama_kategori) AS nama_kategori_resolved,
                                        COALESCE(mk.jenis_lomba,rd.jenis_lomba) AS jenis_lomba_resolved
                                 FROM rundown_detail rd
                                 LEFT JOIN master_kelas mk ON mk.id=rd.master_kelas_id
                                 WHERE rd.master_kelas_id=?
                                 ORDER BY CASE WHEN rd.court=? THEN 0 ELSE 1 END, rd.hari ASC, rd.urutan ASC, rd.id ASC");
            $st->execute([$kelasId, max(1,$postedCourt)]);
            $fallback = null;
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                if ($fallback === null) $fallback = $r;
                if ($gameNo > 0 && pg48_game_no((string)($r['keterangan_partai'] ?? '')) === $gameNo) {
                    return ['row'=>$r,'source'=>'kelas_game','requested_id'=>$postedId];
                }
            }
            // Jika hanya kelas yang diketahui dan posted ID salah, jangan lompat ke kelas lain.
            if ($gameNo <= 0 && $fallback) return ['row'=>$fallback,'source'=>'kelas_only','requested_id'=>$postedId];
        }

        // 4) Kompatibilitas: bila tidak ada konteks kelas/G-x, posted ID masih boleh dipakai.
        if ($posted && $kelasId <= 0 && $gameNo <= 0) return ['row'=>$posted,'source'=>'posted_legacy','requested_id'=>$postedId];

        throw new RuntimeException('Konteks partai tidak dapat dicocokkan. Muat ulang Input Penilaian dan pilih partai yang akan disahkan.');
    }
}

if (!function_exists('pg48_suffix_kontingen')) {
    function pg48_suffix_kontingen(string $name): string {
        return preg_match('/\(([^()]+)\)\s*$/u', trim($name), $m) ? trim((string)$m[1]) : '';
    }
}

if (!function_exists('pg48_split_names')) {
    function pg48_split_names(string $raw): array {
        $raw = preg_replace('/\s*\([^()]+\)\s*$/u', '', trim($raw));
        if ($raw === '' || preg_match('/^(?:BYE|Pemenang|Kalah)\b/i', $raw)) return [];
        $parts = preg_split('/\s*(?:&|\/|\bDAN\b)\s*/iu', $raw) ?: [];
        return array_values(array_filter(array_map('trim',$parts), static fn($v)=>$v!==''));
    }
}

if (!function_exists('pg48_kontingen_by_name')) {
    function pg48_kontingen_by_name(PDO $pdo, string $name): array {
        $out=['id'=>0,'name'=>''];
        $name=trim($name); if($name===''||$name==='-') return $out;
        try {
            $st=$pdo->prepare("SELECT id,nama_kontingen FROM kontingen WHERE UPPER(TRIM(nama_kontingen))=UPPER(TRIM(?)) LIMIT 1");
            $st->execute([$name]);
            if($r=$st->fetch(PDO::FETCH_ASSOC)) return ['id'=>(int)$r['id'],'name'=>trim((string)$r['nama_kontingen'])];
        } catch(Throwable $e) {}
        return $out;
    }
}

if (!function_exists('pg48_side_identity')) {
    function pg48_side_identity(PDO $pdo, array $rd, string $side, int $courtId=0): array {
        $side = $side==='putih'?'putih':'merah';
        $kc='kontingen_'.$side; $ac='atlet_'.$side; $ic='athlete_ids_'.$side;

        $direct=trim((string)($rd[$kc]??''));
        if($direct!==''&&$direct!=='-') {
            $k=pg48_kontingen_by_name($pdo,$direct); if($k['name']==='')$k['name']=$direct; return $k;
        }

        $athleteRaw=trim((string)($rd[$ac]??''));
        $suffix=pg48_suffix_kontingen($athleteRaw);
        if($suffix!=='') { $k=pg48_kontingen_by_name($pdo,$suffix); if($k['name']==='')$k['name']=$suffix; return $k; }

        // athlete_ids adalah sumber paling kuat bila tersedia.
        $idsRaw=$rd[$ic]??null; $ids=[];
        if(is_string($idsRaw)&&trim($idsRaw)!=='') { $tmp=json_decode($idsRaw,true); if(is_array($tmp))$ids=$tmp; }
        elseif(is_array($idsRaw)) $ids=$idsRaw;
        $found=[];
        foreach($ids as $aid){
            $aid=(int)$aid; if($aid<=0)continue;
            try{$st=$pdo->prepare("SELECT k.id,k.nama_kontingen FROM atlet a LEFT JOIN kontingen k ON k.id=a.kontingen_id WHERE a.id=? LIMIT 1");$st->execute([$aid]);if($r=$st->fetch(PDO::FETCH_ASSOC)){ $kid=(int)($r['id']??0);$kn=trim((string)($r['nama_kontingen']??''));if($kid>0||$kn!=='')$found[$kid>0?'id'.$kid:'n'.pg48_norm($kn)]=['id'=>$kid,'name'=>$kn];}}catch(Throwable $e){}
        }
        if(count($found)===1) return (array)reset($found);

        // Beregu dapat menyimpan nama kontingen langsung pada kolom atlet.
        $k=pg48_kontingen_by_name($pdo,$athleteRaw); if($k['id']>0||$k['name']!=='') return $k;

        // Berpasangan/Tandoku: cari dari nama atlet.
        $found=[];
        foreach(pg48_split_names($athleteRaw) as $name){
            try{
                $st=$pdo->prepare("SELECT k.id,k.nama_kontingen FROM atlet a LEFT JOIN kontingen k ON k.id=a.kontingen_id WHERE UPPER(TRIM(a.nama_lengkap))=UPPER(TRIM(?)) LIMIT 1");
                $st->execute([$name]);
                if($r=$st->fetch(PDO::FETCH_ASSOC)){
                    $kid=(int)($r['id']??0);$kn=trim((string)($r['nama_kontingen']??''));
                    if($kid>0||$kn!=='')$found[$kid>0?'id'.$kid:'n'.pg48_norm($kn)]=['id'=>$kid,'name'=>$kn];
                }
            }catch(Throwable $e){}
        }
        if(count($found)===1) return (array)reset($found);

        // Last operational fallback: session_matras yang sama dengan rundown ini.
        if($courtId>0){
            try{
                $st=$pdo->prepare("SELECT kontingen_{$side} FROM session_matras WHERE court_id=? AND peserta_id=? LIMIT 1");
                $st->execute([$courtId,(int)($rd['id']??0)]); $v=trim((string)($st->fetchColumn()?:''));
                if($v!==''){ $k=pg48_kontingen_by_name($pdo,$v); if($k['name']==='')$k['name']=$v; return $k; }
            }catch(Throwable $e){}
        }
        return ['id'=>0,'name'=>''];
    }
}

if (!function_exists('pg48_side_match')) {
    function pg48_side_match(int $officialKontingenId, string $officialKontingenName, array $side): bool {
        $sid=(int)($side['id']??0); $sn=trim((string)($side['name']??''));
        if($officialKontingenId>0 && $sid>0) return $officialKontingenId===$sid;
        return pg48_eq($officialKontingenName,$sn);
    }
}

if (!function_exists('pg48_identifier_kontingen')) {
    function pg48_identifier_kontingen(string $identifier): string {
        return preg_match('/\((?:[^()]*)-\s*([^()]+)\)\s*$/u',$identifier,$m) ? trim((string)$m[1]) : '';
    }
}
