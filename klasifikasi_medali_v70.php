<?php
// MASSKENSHI V70 - AUTO EKSHIBISI & MEDAL CLASSIFICATION
if (!function_exists('v70DefaultConfig')) {
    function v70DefaultConfig(): array {
        return [
            'auto_eksibisi' => 1,
            'min_resmi' => [
                'randori' => 5,
                'embu_tandoku' => 1,
                'embu_berpasangan' => 5,
                'embu_beregu' => 5,
                'embu_lainnya' => 1,
            ],
        ];
    }
}

if (!function_exists('v70EnsureSchema')) {
    function v70EnsureSchema(PDO $pdo): void {
        $cols = [];
        try {
            foreach ($pdo->query("SHOW COLUMNS FROM master_kelas")->fetchAll(PDO::FETCH_ASSOC) as $c) {
                $cols[strtolower((string)$c['Field'])] = true;
            }
        } catch (Throwable $e) { return; }
        $defs = [
            'status_medali' => "VARCHAR(20) NOT NULL DEFAULT 'MEDALI'",
            'status_medali_source' => "VARCHAR(20) NOT NULL DEFAULT 'AUTO'",
            'status_medali_reason' => "VARCHAR(255) NULL DEFAULT NULL",
            'status_medali_locked' => "TINYINT(1) NOT NULL DEFAULT 0",
            'status_medali_override' => "VARCHAR(20) NULL DEFAULT NULL",
            'status_medali_peserta_count' => "INT NOT NULL DEFAULT 0",
            'status_medali_minimum' => "INT NOT NULL DEFAULT 0",
        ];
        foreach ($defs as $col=>$def) {
            if (!isset($cols[$col])) {
                try { $pdo->exec("ALTER TABLE master_kelas ADD COLUMN {$col} {$def}"); } catch (Throwable $ignore) {}
            }
        }
        $pdo->exec("CREATE TABLE IF NOT EXISTS config_eksibisi_v70 (
            id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
            config_json LONGTEXT NOT NULL,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS kelas_status_medali_audit (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            kelas_id INT NOT NULL,
            status_lama VARCHAR(20) NULL,
            status_baru VARCHAR(20) NOT NULL,
            sumber VARCHAR(20) NOT NULL DEFAULT 'AUTO',
            jumlah_peserta INT NOT NULL DEFAULT 0,
            minimum_resmi INT NOT NULL DEFAULT 0,
            alasan VARCHAR(255) NULL,
            actor VARCHAR(100) NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_v70_kelas (kelas_id), INDEX idx_v70_status (status_baru)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        try {
            $n=(int)$pdo->query("SELECT COUNT(*) FROM config_eksibisi_v70 WHERE id=1")->fetchColumn();
            if ($n===0) {
                $st=$pdo->prepare("INSERT INTO config_eksibisi_v70(id,config_json) VALUES(1,?)");
                $st->execute([json_encode(v70DefaultConfig(), JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)]);
            }
        } catch (Throwable $ignore) {}
    }
}

if (!function_exists('v70LoadConfig')) {
    function v70LoadConfig(PDO $pdo): array {
        v70EnsureSchema($pdo);
        $d=v70DefaultConfig();
        try {
            $raw=$pdo->query("SELECT config_json FROM config_eksibisi_v70 WHERE id=1")->fetchColumn();
            $j=json_decode((string)$raw,true);
            if (is_array($j)) {
                $d['auto_eksibisi']=!empty($j['auto_eksibisi'])?1:0;
                foreach ($d['min_resmi'] as $k=>$v) {
                    if (isset($j['min_resmi'][$k])) $d['min_resmi'][$k]=max(1,min(999,(int)$j['min_resmi'][$k]));
                }
            }
        } catch (Throwable $ignore) {}
        return $d;
    }
}

if (!function_exists('v70SaveConfig')) {
    function v70SaveConfig(PDO $pdo, array $cfg): void {
        v70EnsureSchema($pdo);
        $base=v70DefaultConfig();
        $out=['auto_eksibisi'=>!empty($cfg['auto_eksibisi'])?1:0,'min_resmi'=>[]];
        foreach ($base['min_resmi'] as $k=>$v) $out['min_resmi'][$k]=max(1,min(999,(int)($cfg['min_resmi'][$k]??$v)));
        $st=$pdo->prepare("INSERT INTO config_eksibisi_v70(id,config_json) VALUES(1,?) ON DUPLICATE KEY UPDATE config_json=VALUES(config_json),updated_at=CURRENT_TIMESTAMP");
        $st->execute([json_encode($out,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)]);
    }
}

if (!function_exists('v70ClassSubtype')) {
    function v70ClassSubtype(array $kelas): string {
        $jenis=strtoupper(trim((string)($kelas['jenis_lomba']??'')));
        $txt=strtoupper(trim((string)($kelas['kelompok_tanding']??'').' '.(string)($kelas['nama_kategori']??'')));
        if ($jenis==='RANDORI') return 'randori';
        if (strpos($txt,'TANDOKU')!==false) return 'embu_tandoku';
        if (strpos($txt,'BERPASANGAN')!==false || strpos($txt,'PASANGAN')!==false) return 'embu_berpasangan';
        if (strpos($txt,'BEREGU')!==false) return 'embu_beregu';
        return 'embu_lainnya';
    }
}

if (!function_exists('v70IsFestival')) {
    function v70IsFestival(array $kelas): bool {
        $txt=strtoupper(trim((string)($kelas['kelompok_tanding']??'').' '.(string)($kelas['nama_kategori']??'')));
        return strpos($txt,'FESTIVAL')!==false;
    }
}

if (!function_exists('v70AuditStatus')) {
    function v70AuditStatus(PDO $pdo,int $kelasId,string $old,string $new,string $source,int $n,int $min,string $reason,string $actor='SYSTEM'): void {
        if ($old===$new && $source==='AUTO') return;
        try {
            $st=$pdo->prepare("INSERT INTO kelas_status_medali_audit(kelas_id,status_lama,status_baru,sumber,jumlah_peserta,minimum_resmi,alasan,actor) VALUES(?,?,?,?,?,?,?,?)");
            $st->execute([$kelasId,$old,$new,$source,$n,$min,$reason,$actor]);
        } catch (Throwable $ignore) {}
    }
}

if (!function_exists('v70SyncClassStatus')) {
    function v70SyncClassStatus(PDO $pdo, array $kelas, int $jumlahPeserta, bool $lockAfter=false, bool $force=false): array {
        v70EnsureSchema($pdo);
        $kelasId=(int)($kelas['id']??0);
        if ($kelasId<=0) return ['status'=>'MEDALI','reason'=>'Kelas tidak valid','minimum'=>0,'count'=>$jumlahPeserta];
        try {
            $st=$pdo->prepare("SELECT * FROM master_kelas WHERE id=? LIMIT 1"); $st->execute([$kelasId]);
            $db=$st->fetch(PDO::FETCH_ASSOC); if ($db) $kelas=array_merge($kelas,$db);
        } catch (Throwable $ignore) {}
        $old=strtoupper(trim((string)($kelas['status_medali']??'MEDALI'))); if(!in_array($old,['MEDALI','EKSHIBISI','FESTIVAL'],true))$old='MEDALI';
        $locked=!empty($kelas['status_medali_locked']);
        if ($locked && !$force) return ['status'=>$old,'reason'=>(string)($kelas['status_medali_reason']??''),'minimum'=>(int)($kelas['status_medali_minimum']??0),'count'=>(int)($kelas['status_medali_peserta_count']??$jumlahPeserta),'locked'=>1];
        $override=strtoupper(trim((string)($kelas['status_medali_override']??'')));
        $cfg=v70LoadConfig($pdo); $sub=v70ClassSubtype($kelas); $min=(int)($cfg['min_resmi'][$sub]??1);
        $status='MEDALI'; $source='AUTO'; $reason='Memenuhi kuota minimum kelas resmi.';
        if (v70IsFestival($kelas)) {
            $status='FESTIVAL'; $source='AUTO'; $reason='Kelas Festival: medali tidak diperhitungkan dalam Juara Umum.';
        } elseif (in_array($override,['MEDALI','EKSHIBISI','FESTIVAL'],true)) {
            $status=$override; $source='OVERRIDE'; $reason='Status ditetapkan melalui override admin.';
        } elseif (!empty($cfg['auto_eksibisi']) && $jumlahPeserta>0 && $jumlahPeserta<$min) {
            $status='EKSHIBISI'; $reason="Peserta sah {$jumlahPeserta}, minimum kelas resmi {$min}.";
        } elseif ($jumlahPeserta<=0) {
            $status='MEDALI'; $reason='Belum ada peserta sah; status belum difinalkan.';
        }
        try {
            $st=$pdo->prepare("UPDATE master_kelas SET status_medali=?,status_medali_source=?,status_medali_reason=?,status_medali_peserta_count=?,status_medali_minimum=?,status_medali_locked=? WHERE id=?");
            $st->execute([$status,$source,$reason,$jumlahPeserta,$min,$lockAfter?1:0,$kelasId]);
            v70AuditStatus($pdo,$kelasId,$old,$status,$source,$jumlahPeserta,$min,$reason,'SYSTEM');
        } catch (Throwable $ignore) {}
        return ['status'=>$status,'reason'=>$reason,'minimum'=>$min,'count'=>$jumlahPeserta,'locked'=>$lockAfter?1:0,'subtype'=>$sub];
    }
}

if (!function_exists('v70SetOverride')) {
    function v70SetOverride(PDO $pdo,int $kelasId,string $status,string $alasan,string $actor='ADMIN'): array {
        v70EnsureSchema($pdo); $status=strtoupper(trim($status));
        $allowed=['AUTO','MEDALI','EKSHIBISI','FESTIVAL']; if(!in_array($status,$allowed,true))throw new RuntimeException('Status override tidak valid.');
        $st=$pdo->prepare("SELECT * FROM master_kelas WHERE id=? LIMIT 1");$st->execute([$kelasId]);$kelas=$st->fetch(PDO::FETCH_ASSOC);if(!$kelas)throw new RuntimeException('Kelas tidak ditemukan.');
        $old=strtoupper((string)($kelas['status_medali']??'MEDALI'));
        if($status==='AUTO'){
            $pdo->prepare("UPDATE master_kelas SET status_medali_override=NULL,status_medali_locked=0 WHERE id=?")->execute([$kelasId]);
            $res=v70SyncClassStatus($pdo,$kelas,(int)($kelas['status_medali_peserta_count']??0),!empty($kelas['aturan_snapshot_locked']),true);
            v70AuditStatus($pdo,$kelasId,$old,$res['status'],'OVERRIDE',(int)$res['count'],(int)$res['minimum'],'Override dikembalikan ke AUTO. '.$alasan,$actor);
            return $res;
        }
        $reason='Override admin'.($alasan!==''?': '.$alasan:'');
        $pdo->prepare("UPDATE master_kelas SET status_medali=?,status_medali_override=?,status_medali_source='OVERRIDE',status_medali_reason=? WHERE id=?")->execute([$status,$status,$reason,$kelasId]);
        v70AuditStatus($pdo,$kelasId,$old,$status,'OVERRIDE',(int)($kelas['status_medali_peserta_count']??0),(int)($kelas['status_medali_minimum']??0),$reason,$actor);
        return ['status'=>$status,'reason'=>$reason];
    }
}

if (!function_exists('v70SidebarCounts')) {
    function v70SidebarCounts(PDO $pdo): array {
        v70EnsureSchema($pdo); $out=['eksibisi'=>0,'festival'=>0,'total'=>0];
        try {
            $rows=$pdo->query("SELECT status_medali,COUNT(*) jml FROM master_kelas WHERE status_medali IN('EKSHIBISI','FESTIVAL') GROUP BY status_medali")->fetchAll(PDO::FETCH_ASSOC);
            foreach($rows as $r){$k=strtolower((string)$r['status_medali']);$out[$k]=(int)$r['jml'];$out['total']+=(int)$r['jml'];}
        }catch(Throwable $ignore){}
        return $out;
    }
}

if (!function_exists('v70KlasemenMedaliResmi')) {
    function v70KlasemenMedaliResmi(PDO $pdo,array $fallback=[]): array {
        v70EnsureSchema($pdo);
        try {
            $cols=[];foreach($pdo->query("SHOW COLUMNS FROM perolehan_medali")->fetchAll(PDO::FETCH_ASSOC) as $c)$cols[strtolower((string)$c['Field'])]=true;
            if(!isset($cols['kontingen_id'],$cols['jenis_medali']))return $fallback;
            $joinHd='';$classExpr='NULL';
            if(isset($cols['kelas_id']))$classExpr='m.kelas_id';
            elseif(isset($cols['hasil_drawing_id'])){$joinHd=' LEFT JOIN hasil_drawing hdv70 ON hdv70.id=m.hasil_drawing_id ';$classExpr='hdv70.kelas_id';}
            else return $fallback;
            $sql="SELECT k.nama_kontingen,k.logo_kontingen,
                SUM(CASE WHEN mkv70.id IS NOT NULL AND COALESCE(mkv70.status_medali,'MEDALI')='MEDALI' AND m.jenis_medali='Emas' THEN 1 ELSE 0 END) emas,
                SUM(CASE WHEN mkv70.id IS NOT NULL AND COALESCE(mkv70.status_medali,'MEDALI')='MEDALI' AND m.jenis_medali='Perak' THEN 1 ELSE 0 END) perak,
                SUM(CASE WHEN mkv70.id IS NOT NULL AND COALESCE(mkv70.status_medali,'MEDALI')='MEDALI' AND m.jenis_medali='Perunggu' THEN 1 ELSE 0 END) perunggu
                FROM kontingen k
                LEFT JOIN perolehan_medali m ON k.id=m.kontingen_id
                {$joinHd}
                LEFT JOIN master_kelas mkv70 ON mkv70.id={$classExpr}
                AND COALESCE(mkv70.status_medali,'MEDALI')='MEDALI'
                GROUP BY k.id,k.nama_kontingen,k.logo_kontingen
                ORDER BY emas DESC,perak DESC,perunggu DESC,k.nama_kontingen ASC";
            return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
        } catch(Throwable $e){return $fallback;}
    }
}



if (!function_exists('v70ReclassifyExisting')) {
    function v70ReclassifyExisting(PDO $pdo): array {
        v70EnsureSchema($pdo);
        $out=['checked'=>0,'updated'=>0,'skipped'=>0];
        try {
            $rows=$pdo->query("SELECT * FROM master_kelas ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
            $stCount=$pdo->prepare("SELECT COUNT(DISTINCT peserta_id) FROM hasil_drawing WHERE kelas_id=?");
            foreach($rows as $kelas){
                $out['checked']++;
                $n=(int)($kelas['status_medali_peserta_count']??0);
                $drawn=strtolower(trim((string)($kelas['status_drawing']??'')))==='sudah diundi' || !empty($kelas['aturan_snapshot_locked']);
                if($drawn){ try{$stCount->execute([(int)$kelas['id']]);$n=(int)$stCount->fetchColumn();}catch(Throwable $ignore){} }
                if(v70IsFestival($kelas) || $n>0){
                    $before=strtoupper((string)($kelas['status_medali']??'MEDALI'));
                    $r=v70SyncClassStatus($pdo,$kelas,$n,$drawn,true);
                    if(($r['status']??'')!==$before)$out['updated']++; else $out['skipped']++;
                } else $out['skipped']++;
            }
        }catch(Throwable $ignore){}
        return $out;
    }
}

if (!function_exists('v70Badge')) {
    function v70Badge(string $status): string {
        $s=strtoupper(trim($status));
        if($s==='EKSHIBISI')return '<span style="display:inline-block;padding:3px 8px;border-radius:999px;background:#78350f;color:#fde68a;font-size:10px;font-weight:900">EKSHIBISI</span>';
        if($s==='FESTIVAL')return '<span style="display:inline-block;padding:3px 8px;border-radius:999px;background:#164e63;color:#a5f3fc;font-size:10px;font-weight:900">FESTIVAL</span>';
        return '<span style="display:inline-block;padding:3px 8px;border-radius:999px;background:#064e3b;color:#a7f3d0;font-size:10px;font-weight:900">MEDALI</span>';
    }
}
