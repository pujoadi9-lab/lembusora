<?php
// MASSKENSHI PENGESAHAN HP COURT V1.10 OFFICIAL VERIFICATION + DIAGNOSTICS - CORE
// V1.3 context hold retained. Only Official team resolution adjusted.
// Helper pairing perangkat + context lock pengesahan.
// Tidak mengubah scoring, drawing, jadwal, timer, denda, TV, atau hasil pertandingan.

declare(strict_types=1);

const MK_PH_DEVICE_COOKIE = 'mk_pengesahan_hp_device';
const MK_PH_DEVICE_STALE_SECONDS = 60;
const MK_PH_PAIR_HOURS = 16;

function mkPhNow(): int { return time(); }

function mkPhHttps(): bool {
    if (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') return true;
    return strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
}

function mkPhCookieOptions(int $expires): array {
    return [
        'expires'=>$expires,
        'path'=>'/',
        'secure'=>mkPhHttps(),
        'httponly'=>true,
        'samesite'=>'Lax',
    ];
}

function mkPhDeviceRaw(): string {
    $raw = strtolower(trim((string)($_COOKIE[MK_PH_DEVICE_COOKIE] ?? '')));
    return preg_match('/^[a-f0-9]{64}$/', $raw) ? $raw : '';
}

function mkPhEnsureDeviceRaw(): string {
    $raw = mkPhDeviceRaw();
    if ($raw !== '') return $raw;
    $raw = bin2hex(random_bytes(32));
    setcookie(MK_PH_DEVICE_COOKIE, $raw, mkPhCookieOptions(time() + 60*60*24*90));
    $_COOKIE[MK_PH_DEVICE_COOKIE] = $raw;
    return $raw;
}

function mkPhDeviceHash(): string {
    $raw = mkPhEnsureDeviceRaw();
    return hash('sha256', $raw);
}

function mkPhDeviceLabel(): string {
    $ua = trim((string)($_SERVER['HTTP_USER_AGENT'] ?? 'HP Panitera'));
    if ($ua === '') return 'HP Panitera';
    $label = 'HP Panitera';
    if (stripos($ua,'Android') !== false) $label = 'Android';
    elseif (stripos($ua,'iPhone') !== false) $label = 'iPhone';
    elseif (stripos($ua,'iPad') !== false) $label = 'iPad';
    elseif (stripos($ua,'Windows') !== false) $label = 'Windows';
    return substr($label.' · '.preg_replace('/\s+/',' ', $ua),0,190);
}

function mkPhPairByToken(PDO $pdo, string $token): ?array {
    $token = strtolower(trim($token));
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) return null;
    $st = $pdo->prepare("SELECT * FROM pengesahan_hp_court_session WHERE pair_token=? LIMIT 1");
    $st->execute([$token]);
    $row = $st->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$row) return null;
    if (strtotime((string)$row['expires_at']) <= time()) return null;
    return $row;
}

function mkPhPairByCourt(PDO $pdo, int $courtId): ?array {
    if ($courtId <= 0) return null;
    $st = $pdo->prepare("SELECT * FROM pengesahan_hp_court_session WHERE court_id=? LIMIT 1");
    $st->execute([$courtId]);
    return $st->fetch(PDO::FETCH_ASSOC) ?: null;
}

function mkPhDeviceIsFresh(?string $seenAt): bool {
    if (!$seenAt) return false;
    $ts = strtotime($seenAt);
    return $ts > 0 && (time() - $ts) <= MK_PH_DEVICE_STALE_SECONDS;
}

function mkPhClaimDevice(PDO $pdo, string $token, string $deviceHash, string $deviceLabel, bool $force=false): array {
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare("SELECT * FROM pengesahan_hp_court_session WHERE pair_token=? FOR UPDATE");
        $st->execute([$token]);
        $pair = $st->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!$pair || strtotime((string)$pair['expires_at']) <= time()) {
            throw new RuntimeException('QR pairing sudah tidak berlaku. Minta QR baru dari Input Penilaian.');
        }

        $oldHash = trim((string)($pair['active_device_hash'] ?? ''));
        $oldFresh = mkPhDeviceIsFresh($pair['active_seen_at'] ?? null);
        $same = ($oldHash !== '' && hash_equals($oldHash,$deviceHash));

        if ($oldHash !== '' && $oldFresh && !$same && !$force) {
            $pdo->commit();
            return [
                'claimed'=>false,
                'busy'=>true,
                'pair'=>$pair,
                'message'=>'Court masih terhubung ke HP lain yang aktif.'
            ];
        }

        $up = $pdo->prepare("UPDATE pengesahan_hp_court_session
                             SET active_device_hash=?,active_device_label=?,active_seen_at=NOW()
                             WHERE id=?");
        $up->execute([$deviceHash,$deviceLabel,(int)$pair['id']]);
        $pdo->commit();
        $pair['active_device_hash']=$deviceHash;
        $pair['active_device_label']=$deviceLabel;
        $pair['active_seen_at']=date('Y-m-d H:i:s');
        return ['claimed'=>true,'busy'=>false,'pair'=>$pair,'message'=>$same?'Perangkat tetap aktif.':'HP berhasil terhubung ke Court.'];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function mkPhVerifyActiveDevice(PDO $pdo, array $pair, string $deviceHash, bool $touch=true): array {
    $dbHash = trim((string)($pair['active_device_hash'] ?? ''));
    if ($dbHash === '' || !hash_equals($dbHash,$deviceHash)) {
        throw new RuntimeException('DEVICE_REPLACED');
    }
    if ($touch) {
        $st = $pdo->prepare("UPDATE pengesahan_hp_court_session SET active_seen_at=NOW() WHERE id=? AND active_device_hash=?");
        $st->execute([(int)$pair['id'],$deviceHash]);
        $pair['active_seen_at']=date('Y-m-d H:i:s');
    }
    return $pair;
}

function mkPhCurrentRundown(PDO $pdo, array $pair): ?array {
    $courtId = (int)($pair['court_id'] ?? 0);
    if ($courtId <= 0) return null;

    // Sumber utama: partai yang benar-benar ACTIVE dari PANGGIL KE MATRAS.
    try {
        $st = $pdo->prepare("SELECT rd.*,mk.nama_kategori,mk.jenis_lomba,mk.sistem_pertandingan,
                                    'active' AS context_source
                             FROM panitera_assignment_state ps
                             INNER JOIN rundown_detail rd ON rd.id=ps.rundown_id AND rd.court=ps.court_id
                             LEFT JOIN master_kelas mk ON mk.id=rd.master_kelas_id
                             WHERE ps.court_id=? AND LOWER(TRIM(ps.status))='active'
                             ORDER BY rd.hari ASC,rd.urutan ASC,rd.id ASC
                             LIMIT 1");
        $st->execute([$courtId]);
        if ($row=$st->fetch(PDO::FETCH_ASSOC)) return $row;
    } catch (Throwable $e) {}

    // V1.3: pertahankan konteks partai terakhir yang dipanggil, termasuk DONE.
    // SIMPAN HASIL Randori mengubah assignment menjadi DONE, tetapi pengesahan
    // barcode masih diperlukan. session_matras.peserta_id tetap menunjuk partai
    // tersebut sampai PANGGIL KE MATRAS berikutnya. SKIPPED tetap ditolak.
    try {
        $st = $pdo->prepare("SELECT rd.*,mk.nama_kategori,mk.jenis_lomba,mk.sistem_pertandingan,
                                    'session_matras' AS context_source
                             FROM session_matras sm
                             INNER JOIN rundown_detail rd ON rd.id=sm.peserta_id AND rd.court=sm.court_id
                             LEFT JOIN master_kelas mk ON mk.id=rd.master_kelas_id
                             LEFT JOIN panitera_assignment_state ps ON ps.court_id=sm.court_id AND ps.rundown_id=sm.peserta_id
                             WHERE sm.court_id=? AND sm.peserta_id>0
                               AND LOWER(TRIM(COALESCE(ps.status,'queued'))) <> 'skipped'
                             LIMIT 1");
        $st->execute([$courtId]);
        if ($row=$st->fetch(PDO::FETCH_ASSOC)) return $row;
    } catch (Throwable $e) {}

    // Fallback terakhir: partai saat QR dibuat. Ini menjaga kompatibilitas sebelum PANGGIL.
    $seed = (int)($pair['seed_rundown_id'] ?? 0);
    if ($seed > 0) {
        try {
            $st = $pdo->prepare("SELECT rd.*,mk.nama_kategori,mk.jenis_lomba,mk.sistem_pertandingan,
                                        'pair_seed' AS context_source
                                 FROM rundown_detail rd
                                 LEFT JOIN master_kelas mk ON mk.id=rd.master_kelas_id
                                 LEFT JOIN panitera_assignment_state ps ON ps.court_id=rd.court AND ps.rundown_id=rd.id
                                 WHERE rd.id=? AND rd.court=?
                                   AND LOWER(TRIM(COALESCE(ps.status,'queued'))) NOT IN ('done','skipped')
                                 LIMIT 1");
            $st->execute([$seed,$courtId]);
            if ($row=$st->fetch(PDO::FETCH_ASSOC)) return $row;
        } catch (Throwable $e) {}
    }
    return null;
}

function mkPhPengesahanItems(PDO $pdo, int $rundownId, int $courtId): array {
    if ($rundownId<=0 || $courtId<=0) return [];
    $st=$pdo->prepare("SELECT id,peserta_id,court_id,role,identifier,status_setuju,created_at
                       FROM pengesahan_pertandingan
                       WHERE peserta_id=? AND court_id=? AND status_setuju=1
                       ORDER BY created_at ASC,id ASC");
    $st->execute([$rundownId,$courtId]);
    return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

function mkPhNormalize(string $v): string {
    $v=trim(preg_replace('/\s+/u',' ',$v) ?? $v);
    return function_exists('mb_strtolower') ? mb_strtolower($v,'UTF-8') : strtolower($v);
}

function mkPhCategoryCounts(array $items): array {
    $out=['merah'=>0,'putih'=>0,'wasit'=>0];
    foreach($items as $it){
        $role=strtolower(trim((string)($it['role']??'')));
        $cat=explode('|',$role,2)[0]??'';
        if(isset($out[$cat])) $out[$cat]++;
    }
    return $out;
}

function mkPhWasitAssignmentAllows(PDO $pdo,int $courtId,int $wasitId): bool {
    if($courtId<=0||$wasitId<=0) return false;
    // V1.2 FAST SCAN: satu query saja.
    // Jika Court sudah mempunyai Panel Wasit, wajib Juri 1. Jika belum, master Wasit aktif tetap diterima.
    try {
        $st=$pdo->prepare("SELECT CASE
            WHEN EXISTS(SELECT 1 FROM wasit_panel_assignment WHERE court_id=? LIMIT 1)
            THEN EXISTS(SELECT 1 FROM wasit_panel_assignment WHERE court_id=? AND posisi_juri=1 AND wasit_id=? LIMIT 1)
            ELSE 1 END AS allowed");
        $st->execute([$courtId,$courtId,$wasitId]);
        return (bool)$st->fetchColumn();
    }catch(Throwable $e){
        // Kompatibilitas instalasi lama tanpa tabel Panel Wasit.
        return true;
    }
}

function mkPhResolveKontingenId(PDO $pdo,string $label): int {
    $label=trim($label);
    if($label==='') return 0;
    try{
        $st=$pdo->prepare("SELECT id FROM kontingen WHERE UPPER(TRIM(nama_kontingen))=UPPER(TRIM(?)) LIMIT 1");
        $st->execute([$label]);
        return (int)($st->fetchColumn()?:0);
    }catch(Throwable $e){
        return 0;
    }
}

// V1.9: resolve missing participant team from official registration/drawing.
// Read-only. No browser/session snapshot or scanned Official may choose the team.
function mkPh19ResolveTeam(PDO $pdo,array $row,string $side,array &$cache,int $knownTeamId): array {
    $name=trim((string)($row['atlet_'.$side]??''));
    $team=trim((string)($row['kontingen_'.$side]??''));
    $unknown=static function(string $s): bool {
        return $s==='' || $s==='-' || in_array(mkPhNormalize($s),['kontingen belum tercatat','belum tercatat','tidak diketahui','perlu verifikasi'],true) || preg_match('/^(?:BYE|PEMENANG|KALAH|LOSER|FINALIS|JUARA POOL|RUNNER[ -]?UP|MENUNGGU)\b/iu',$s)===1;
    };
    $none=['id'=>0,'name'=>''];
    if($unknown($name)) return $none;
    $ph=preg_match('/^(PASANGAN|ATLET|PESERTA|REGU)\s*#\s*(\d+)\s*$/iu',$name,$m)===1;
    // Normal rundown retains the existing path (no additional read).
    if(!$ph && $knownTeamId>0 && !$unknown($team) && !preg_match('/^(?:KONTINGEN|REGU|PESERTA)\s*#/iu',$team)) return ['id'=>$knownTeamId,'name'=>$team];
    $kid=(int)($row['master_kelas_id']??0);$cat=trim((string)($row['nama_kategori']??''));
    if($kid<=0)return $none;
    try {
        if(!array_key_exists('roster',$cache)) {
            $cache['roster']=[];
            $base="SELECT pa.id AS mapping_id,a.id AS atlet_id,a.nama_lengkap,a.kontingen_id,k.nama_kontingen
                FROM pendaftaran_atlet pa JOIN atlet a ON a.id=pa.atlet_id JOIN kontingen k ON k.id=a.kontingen_id";
            try {
                $st=$pdo->prepare($base." WHERE pa.kelas_id=? OR (?<>'' AND LOWER(TRIM(COALESCE(pa.nama_kategori,'')))=LOWER(TRIM(?)))");
                if(!$st->execute([$kid,$cat,$cat]))throw new RuntimeException('roster query failed');
                $cache['roster']=$st->fetchAll(PDO::FETCH_ASSOC)?:[];
            } catch(Throwable $e) {
                $st=$pdo->prepare($base." WHERE pa.kelas_id=?");
                if(!$st->execute([$kid]))throw new RuntimeException('roster class query failed');
                $cache['roster']=$st->fetchAll(PDO::FETCH_ASSOC)?:[];
            }
        }
        $roster=$cache['roster'];
        $teams=[];
        $add=static function(array $r) use (&$teams): void {
            $id=(int)($r['kontingen_id']??0);$n=trim((string)($r['nama_kontingen']??''));
            if($id>0 && $n!=='' && $n!=='-')$teams[$id]=['id'=>$id,'name'=>$n];
        };
        $isPair=stripos($cat,'pasangan')!==false;
        $isRegu=stripos($cat,'beregu')!==false;
        $isRandori=stripos($cat,'randori')!==false || strtolower((string)($row['jenis_lomba']??''))==='randori';
        if($ph) {
            $type=strtoupper($m[1]);$pid=(int)$m[2];
            if($pid<=0)return $none;
            if(!array_key_exists('drawing',$cache)){
                $cache['drawing']=[];
                $st=$pdo->prepare('SELECT * FROM hasil_drawing WHERE kelas_id=?');
                if(!$st->execute([$kid]))return $none;
                $cache['drawing']=$st->fetchAll(PDO::FETCH_ASSOC)?:[];
            }
            $draw=$cache['drawing'];$hits=[];
            $stageNorm=static function(string $s):string {return (string)preg_replace('/[\s-]+/','_',strtoupper(trim($s)));};
            $slot=(string)($row['keterangan_partai']??'');
            if(!$isRandori && preg_match('/^\s*(GAME[ _-]*[12]|POOL[ _-]*[A-Z]|FINAL(?:[ _-]+LANGSUNG)?)\s*(?:[•·:\-]\s*)?TAMPIL\s*(?:NO\.?\s*)?(\d+)\s*$/iu',$slot,$sm)) {
                $stage=$stageNorm($sm[1]);$stage=(string)preg_replace('/^(GAME|POOL)([12A-Z])$/','$1_$2',$stage);$no=(int)$sm[2];
                foreach($draw as $d)if($stageNorm((string)($d['babak']??''))===$stage && (int)($d['nomor_undian']??0)===$no)$hits[]=$d;
                // Never replace the slot with a guessed participant from another pool.
                if(count($hits)!==1 || (int)($hits[0]['peserta_id']??0)!==$pid){$cache['reason_'.$side]='ID peserta dan slot drawing tidak cocok';return $none;}
            } else {
                foreach($draw as $d)if((int)($d['peserta_id']??0)===$pid)$hits[]=$d;
                if(!$hits){$cache['reason_'.$side]='ID peserta tidak ditemukan dalam drawing kelas aktif';return $none;}
            }
            foreach($roster as $r){
                if($type==='PASANGAN' || ($type==='PESERTA' && $isPair)) {
                    if((int)$r['mapping_id']===$pid)$add($r);
                } elseif($type==='REGU' || ($type==='PESERTA' && $isRegu)) {
                    if((int)$r['kontingen_id']===$pid)$add($r);
                } else {
                    // Single-athlete Drawing uses athlete ID, not pair registration ID.
                    if((int)$r['atlet_id']===$pid)$add($r);
                }
            }
            // V1.10: exact official drawing slot can point to a registration whose
            // legacy class label differs. Resolve its primary key directly, not by name.
            // Require independent corroboration from the second drawn athlete AND the
            // same Court/partai session name and team. Never use scanned Official as evidence.
            if(!$teams && ($type==='PASANGAN' || ($type==='PESERTA' && $isPair))) {
                $direct=mkPh110DirectPair($pdo,$row,$side,$pid,$hits);
                if($direct['id']>0)$teams[$direct['id']]=$direct;
            }
            if(count($teams)!==1){$cache['reason_'.$side]='ID peserta tidak terpetakan secara unik';return $none;}
            $resolved=reset($teams);
            if($type==='PASANGAN' || ($type==='PESERTA' && $isPair)) {
                foreach($hits as $d){
                    $second=(int)($d['atlet_2_id']??0);
                    if($second<=0)continue;
                    $secondOk=false;
                    foreach($roster as $r)if((int)$r['atlet_id']===$second && (int)$r['kontingen_id']===$resolved['id'])$secondOk=true;
                    if(!$secondOk){
                        // Drawing stores the second athlete master ID. It may be absent
                        // from the legacy class-filtered roster, so verify master directly.
                        if(!mkPh110SecondTeam($pdo,$second,(int)$resolved['id'])){
                            $cache['reason_'.$side]='kontingen atlet kedua belum cocok';return $none;
                        }
                    }
                }
            }
            return $resolved;
        }
        // Names in rundown must match actual registered athletes, not an Official's input.
        // Full-name match first, then split a composed name; all members must agree on one team.
        $find=static function(string $n) use($roster): array {
            $found=[];$n=mkPhNormalize($n);
            foreach($roster as $r)if(mkPhNormalize((string)$r['nama_lengkap'])===$n && (int)$r['kontingen_id']>0)$found[(int)$r['kontingen_id']]=['id'=>(int)$r['kontingen_id'],'name'=>(string)$r['nama_kontingen']];
            return $found;
        };
        $teams=$find($name);
        if(!$teams && ($isPair||$isRegu)){
            $parts=preg_split('/\s*(?:&|\/|\bdan\b|\n)\s*/iu',$name,-1,PREG_SPLIT_NO_EMPTY)?:[];
            if(count($parts)>1){$teams=$find(array_shift($parts));foreach($parts as $n)$teams=array_intersect_key($teams,$find($n));}
        }
        if(!$teams && $isRegu)foreach($roster as $r)if(mkPhNormalize((string)$r['nama_kontingen'])===mkPhNormalize($name))$add($r);
        return count($teams)===1 ? reset($teams) : $none;
    }catch(Throwable $e){$cache['reason_'.$side]='pembacaan database peserta gagal';error_log('[PENGESAHAN HP V1.10] resolver: '.$e->getMessage());return $none;}
}

// V1.10: read-only verification of the saved athlete ID, no name guessing.
function mkPh110SecondTeam(PDO $pdo,int $athlete,int $team): bool {
    if($athlete<=0||$team<=0)return false;
    try {
        $st=$pdo->prepare('SELECT kontingen_id FROM atlet WHERE id=? LIMIT 1');
        return $st->execute([$athlete]) && (int)$st->fetchColumn()===$team;
    } catch(Throwable $e){return false;}
}
function mkPh110DirectPair(PDO $pdo,array $row,string $side,int $pid,array $hits): array {
    $none=['id'=>0,'name'=>''];
    if($pid<=0||!$hits)return $none;
    try {
        // PA is the authoritative pair ID namespace in Drawing V82.1.
        $st=$pdo->prepare('SELECT pa.id AS mapping_id,a.id AS atlet_id,a.nama_lengkap,a.kontingen_id,k.nama_kontingen FROM pendaftaran_atlet pa JOIN atlet a ON a.id=pa.atlet_id JOIN kontingen k ON k.id=a.kontingen_id WHERE pa.id=? LIMIT 1');
        if(!$st->execute([$pid])||!($r=$st->fetch(PDO::FETCH_ASSOC)))return $none;
        $team=(int)$r['kontingen_id'];$aid=(int)$r['atlet_id'];$first=mkPhNormalize((string)$r['nama_lengkap']);$label=trim((string)$r['nama_kontingen']);
        if($team<=0||$aid<=0||$first===''||$label==='')return $none;
        $secondEvidence=false;
        foreach($hits as $d){
            if((int)($d['peserta_id']??0)!==$pid)return $none;
            $second=(int)($d['atlet_2_id']??0);
            if($second>0){
                if($second===$aid||!mkPh110SecondTeam($pdo,$second,$team))return $none;
                $secondEvidence=true;
            }
        }
        if(!$secondEvidence)return $none;
        // Even with a matching second athlete, a legacy ID could collide with a
        // different registration. Corroborate the first name from the exact called match.
        $rid=(int)($row['id']??0);$court=(int)($row['court']??0);
        if($rid<=0||$court<=0)return $none;
        $st=$pdo->prepare('SELECT nama_merah,kontingen_merah,nama_putih,kontingen_putih,nama,kontingen,is_randori,active_corner FROM session_matras WHERE court_id=? AND peserta_id=? LIMIT 1');
        if(!$st->execute([$court,$rid])||!($sm=$st->fetch(PDO::FETCH_ASSOC)))return $none;
        $candidates=[[(string)($sm['nama_'.$side]??''),(string)($sm['kontingen_'.$side]??'')]];
        // Single performer may have been written to generic nama/kontingen.
        if($side==='merah' && (int)($sm['is_randori']??0)===0 && in_array(trim((string)($row['atlet_putih']??'')),['','-'],true))$candidates[]=[(string)($sm['nama']??''),(string)($sm['kontingen']??'')];
        foreach($candidates as [$names,$kont]){
            if(mkPhNormalize($kont)!==mkPhNormalize($label))continue;
            $parts=preg_split('/\s*(?:&|\/|\bdan\b|\n)\s*/iu',trim($names),-1,PREG_SPLIT_NO_EMPTY)?:[];
            if(count($parts)!==2)continue;
            $parts=array_map('mkPhNormalize',$parts);
            if(!in_array($first,$parts,true))continue;
            $other=$parts[0]===$first?$parts[1]:$parts[0];
            if($other===''||$other===$first)continue;
            // Check the second displayed name against master, not merely team label.
            $q=$pdo->prepare('SELECT id,nama_lengkap FROM atlet WHERE kontingen_id=? AND LOWER(TRIM(nama_lengkap))=LOWER(TRIM(?)) LIMIT 2');
            if(!$q->execute([$team,$other]))continue;
            $matches=$q->fetchAll(PDO::FETCH_ASSOC)?:[];
            if(count($matches)!==1)continue;
            $otherId=(int)$matches[0]['id'];
            if($otherId<=0||$otherId===$aid)continue;
            $consistent=true;
            foreach($hits as $d){$b=(int)($d['atlet_2_id']??0);if($b>0&&$b!==$otherId)$consistent=false;}
            if(!$consistent)continue;
            return ['id'=>$team,'name'=>$label];
        }
    }catch(Throwable $e){error_log('[PENGESAHAN HP V1.10] direct pair: '.$e->getMessage());}
    return $none;
}

function mkPhProcessBarcode(PDO $pdo,array $row,string $barcode): array {
    $barcode=trim($barcode);
    if($barcode===''||strlen($barcode)>190) throw new RuntimeException('Barcode tidak valid.');

    $rundownId=(int)($row['id']??0);
    $courtId=(int)($row['court']??0);
    if($rundownId<=0||$courtId<=0) throw new RuntimeException('Konteks pertandingan aktif tidak valid.');

    $redKont=trim((string)($row['kontingen_merah']??''));
    $whiteKont=trim((string)($row['kontingen_putih']??''));

    // 1) Manager / Official / Pelatih.
    // V1.2 FAST SCAN: Official + ID kontingen Merah/Putih diselesaikan dalam SATU query.
    try {
    $st=$pdo->prepare("SELECT o.id,o.nama,o.jabatan,o.kontingen_id,o.kode_barcode,k.nama_kontingen,
                              (SELECT kr.id FROM kontingen kr
                               WHERE UPPER(TRIM(kr.nama_kontingen))=UPPER(TRIM(?)) LIMIT 1) AS red_kontingen_id,
                              (SELECT kw.id FROM kontingen kw
                               WHERE UPPER(TRIM(kw.nama_kontingen))=UPPER(TRIM(?)) LIMIT 1) AS white_kontingen_id
                       FROM manajer_official o
                       LEFT JOIN kontingen k ON k.id=o.kontingen_id
                       WHERE o.kode_barcode=? OR CONCAT('OFF-',o.id)=?
                       LIMIT 1");
    $st->execute([$redKont,$whiteKont,$barcode,$barcode]);
    $official=$st->fetch(PDO::FETCH_ASSOC)?:null;
    } catch(Throwable $e){
        error_log('[PENGESAHAN HP V1.10] official lookup: '.$e->getMessage());
        throw new RuntimeException('Database identitas Official gagal dibaca. [V1.10 | Court '.$courtId.' / partai #'.$rundownId.']');
    }
    if($official){
        $kont=trim((string)($official['nama_kontingen']??''));
        $officialKontingenId=(int)($official['kontingen_id']??0);
        $redKontingenId=(int)($official['red_kontingen_id']??0);
        $whiteKontingenId=(int)($official['white_kontingen_id']??0);

        // V1.9: only on Official scans; use authoritative participant team
        // when rundown has a placeholder or incomplete team. Never trust client input.
        $cache19=[];
        $red19=mkPh19ResolveTeam($pdo,$row,'merah',$cache19,$redKontingenId);
        $white19=mkPh19ResolveTeam($pdo,$row,'putih',$cache19,$whiteKontingenId);
        if ($red19['id']>0 || $red19['name']!==$redKont) {
            $redKont=$red19['name'];
            $redKontingenId=(int)$red19['id'];
        }
        if ($white19['id']>0 || $white19['name']!==$whiteKont) {
            $whiteKont=$white19['name'];
            $whiteKontingenId=(int)$white19['id'];
        }


        // V1.1: utamakan ID kontingen resmi. Fallback hanya exact normalized name,
        // TIDAK memakai substring agar nama kontingen mirip tidak salah diterima.
        $cat='';
        if($officialKontingenId>0 && $redKontingenId>0 && $officialKontingenId===$redKontingenId) {
            $cat='merah';
        } elseif($officialKontingenId>0 && $whiteKontingenId>0 && $officialKontingenId===$whiteKontingenId) {
            $cat='putih';
        } else {
            $nr=mkPhNormalize($redKont);
            $nw=mkPhNormalize($whiteKont);
            $no=mkPhNormalize($kont);
            if($officialKontingenId>0 && $redKontingenId===0 && $no!=='' && $nr!=='' && $no===$nr) $cat='merah';
            elseif($officialKontingenId>0 && $whiteKontingenId===0 && $no!=='' && $nw!=='' && $no===$nw) $cat='putih';
        }

        if($cat==='') {
            $context='Court '.$courtId.' / partai #'.$rundownId;
            $redRequired=!in_array(trim((string)($row['atlet_merah']??'')),['','-'],true);
            $whiteRequired=!in_array(trim((string)($row['atlet_putih']??'')),['','-'],true);
            $reasons=[];
            if($redRequired && $redKontingenId<=0)$reasons[]='Merah: '.($cache19['reason_merah']??'kontingen belum terverifikasi');
            if($whiteRequired && $whiteKontingenId<=0)$reasons[]='Putih: '.($cache19['reason_putih']??'kontingen belum terverifikasi');
            $diag=' [V1.10 | '.$context.']';
            if($officialKontingenId<=0||$kont==='')throw new RuntimeException('Barcode Official dikenali, tetapi data kontingen Official belum valid.'.$diag);
            if($reasons)throw new RuntimeException('Barcode Official dikenali ('.$kont.'). '.implode('; ',$reasons).'.'.$diag);
            throw new RuntimeException('Kontingen Official ('.$kont.') berbeda dari peserta aktif (Merah: '.($redKont?:'-').'; Putih: '.($whiteKont?:'-').').'.$diag);
        }

        $jab=trim((string)($official['jabatan']??'Official')) ?: 'Official';
        $namaOfficial=trim((string)($official['nama']??'Official')) ?: 'Official';
        $identifier=$namaOfficial.' ('.$jab.' - '.$kont.')';
        $role=$cat.'|'.$jab;
        $ins=$pdo->prepare("INSERT INTO pengesahan_pertandingan(peserta_id,court_id,role,identifier,status_setuju)
                            VALUES(?,?,?,?,1)
                            ON DUPLICATE KEY UPDATE status_setuju=1,created_at=CURRENT_TIMESTAMP");
        try {
            if(!$ins->execute([$rundownId,$courtId,$role,$identifier]))throw new RuntimeException('insert failed');
        } catch(Throwable $e){
            error_log('[PENGESAHAN HP V1.10] official write: '.$e->getMessage());
            throw new RuntimeException('Official dan kontingen sesuai, tetapi penyimpanan pengesahan gagal. [V1.10 | Court '.$courtId.' / partai #'.$rundownId.']');
        }
        return [
            'kategori'=>$cat,
            'identifier'=>$identifier,
            'role'=>$jab,
            'source'=>'manajer_official',
            'message'=>'Scan berhasil: '.$namaOfficial.' · '.$jab.' · '.$kont.' ('.strtoupper($cat).').'
        ];
    }

    // 2) Wasit dari master daftar_wasit.
    try{
        $st=$pdo->prepare("SELECT id,nama,kode_barcode,status_aktif FROM daftar_wasit WHERE kode_barcode=? LIMIT 1");
        $st->execute([$barcode]);
        $wasit=$st->fetch(PDO::FETCH_ASSOC)?:null;
        if($wasit){
            if((int)($wasit['status_aktif']??1)!==1) throw new RuntimeException('Wasit tidak aktif.');
            $wid=(int)$wasit['id'];
            if(!mkPhWasitAssignmentAllows($pdo,$courtId,$wid)) throw new RuntimeException('Bukan Wasit/Juri sah untuk Court aktif. Barcode Wasit tidak sesuai penugasan.');
            $identifier=trim((string)$wasit['nama']).' (Wasit)';
            $role='wasit|Wasit Pertandingan';
            $ins=$pdo->prepare("INSERT INTO pengesahan_pertandingan(peserta_id,court_id,role,identifier,status_setuju)
                                VALUES(?,?,?,?,1)
                                ON DUPLICATE KEY UPDATE status_setuju=1,created_at=CURRENT_TIMESTAMP");
            $ins->execute([$rundownId,$courtId,$role,$identifier]);
            return ['kategori'=>'wasit','identifier'=>$identifier,'role'=>'Wasit Pertandingan','source'=>'daftar_wasit','message'=>'Scan berhasil: '.trim((string)$wasit['nama']).' · Wasit/Juri sah Court aktif.'];
        }
    }catch(RuntimeException $e){throw $e;}catch(Throwable $e){}

    throw new RuntimeException('Barcode tidak dikenal di master Official/Wasit. Pastikan menggunakan ID Card resmi. [V1.10 | Court '.$courtId.' / partai #'.$rundownId.']');
}

function mkPhPublicBaseUrl(): string {
    $scheme=mkPhHttps()?'https':'http';
    $host=(string)($_SERVER['HTTP_HOST']??'');
    $script=(string)($_SERVER['SCRIPT_NAME']??'/pengesahan_hp_api.php');
    $dir=rtrim(str_replace('\\','/',dirname($script)),'/');
    if($dir==='.'||$dir==='/') $dir='';
    return $scheme.'://'.$host.$dir;
}
