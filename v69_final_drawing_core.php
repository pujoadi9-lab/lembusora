<?php
/**
 * MassKenshi V69.1 - Final Drawing Core + Global Ready Notification
 * Finalis Embu Pool yang sudah terkunci wajib menjalani Drawing Final 3 putaran
 * sebelum baris FINAL dibuat di hasil_drawing.
 */
declare(strict_types=1);

if (!function_exists('mkV69EnsureSchema')) {
    function mkV69EnsureSchema(PDO $pdo): void
    {
        $pdo->exec("CREATE TABLE IF NOT EXISTS embu_final_drawing_state (
            kelas_id INT NOT NULL PRIMARY KEY,
            status VARCHAR(30) NOT NULL DEFAULT 'READY',
            current_round TINYINT NOT NULL DEFAULT 0,
            final_count INT NOT NULL DEFAULT 0,
            final_hash CHAR(64) NULL,
            locked_at DATETIME NULL,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $pdo->exec("CREATE TABLE IF NOT EXISTS embu_final_drawing_audit (
            id INT AUTO_INCREMENT PRIMARY KEY,
            kelas_id INT NOT NULL,
            round_no TINYINT NOT NULL,
            hasil_json LONGTEXT NOT NULL,
            hasil_hash CHAR(64) NOT NULL,
            admin_id INT NULL,
            admin_nama VARCHAR(150) NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_embu_final_draw_round (kelas_id,round_no),
            KEY idx_embu_final_draw_kelas (kelas_id,round_no)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
}

if (!function_exists('mkV69FinalDrawingIsLocked')) {
    function mkV69FinalDrawingIsLocked(PDO $pdo, int $kelasId): bool
    {
        if ($kelasId <= 0) return false;
        try {
            mkV69EnsureSchema($pdo);
            $st=$pdo->prepare("SELECT status FROM embu_final_drawing_state WHERE kelas_id=? LIMIT 1");
            $st->execute([$kelasId]);
            return strtoupper(trim((string)$st->fetchColumn())) === 'LOCKED';
        } catch (Throwable $e) { return false; }
    }
}

if (!function_exists('mkV69ReadyFinalDrawingClasses')) {
    function mkV69ReadyFinalDrawingClasses(PDO $pdo): array
    {
        mkV69EnsureSchema($pdo);
        try {
            $sql="SELECT s.kelas_id,mk.nama_kategori,s.jumlah_pool,s.jumlah_finalis,s.updated_at,
                        COUNT(f.id) AS finalis_count,
                        COALESCE(ds.status,'READY') AS drawing_status,
                        COALESCE(ds.current_round,0) AS current_round
                 FROM embu_pool_final_state s
                 JOIN master_kelas mk ON mk.id=s.kelas_id
                 LEFT JOIN embu_pool_finalis f ON f.kelas_id=s.kelas_id
                 LEFT JOIN embu_final_drawing_state ds ON ds.kelas_id=s.kelas_id
                 WHERE s.status IN ('FINALIST_READY','READY')
                   AND COALESCE(ds.status,'READY') <> 'LOCKED'
                 GROUP BY s.kelas_id,mk.nama_kategori,s.jumlah_pool,s.jumlah_finalis,s.updated_at,ds.status,ds.current_round
                 HAVING COUNT(f.id) > 0
                 ORDER BY s.updated_at ASC, mk.nama_kategori ASC";
            return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) { return []; }
    }
}

if (!function_exists('mkV69Finalists')) {
    function mkV69Finalists(PDO $pdo, int $kelasId): array
    {
        $st=$pdo->prepare("SELECT peserta_id,nama_peserta,pool_label,pool_rank,qualification_type,selection_order,
                                  total_nilai,teknik_3,juri1_total,juri1_teknik
                           FROM embu_pool_finalis WHERE kelas_id=? ORDER BY selection_order,id");
        $st->execute([$kelasId]);
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
}

if (!function_exists('mkV69ShuffleFinalists')) {
    function mkV69ShuffleFinalists(array $rows): array
    {
        $out=array_values($rows);
        for($i=count($out)-1;$i>0;$i--){
            $j=random_int(0,$i);
            [$out[$i],$out[$j]]=[$out[$j],$out[$i]];
        }
        return $out;
    }
}

if (!function_exists('mkV69DrawingState')) {
    function mkV69DrawingState(PDO $pdo, int $kelasId): array
    {
        mkV69EnsureSchema($pdo);
        $st=$pdo->prepare("SELECT * FROM embu_final_drawing_state WHERE kelas_id=? LIMIT 1");
        $st->execute([$kelasId]);
        $r=$st->fetch(PDO::FETCH_ASSOC);
        return $r ?: ['kelas_id'=>$kelasId,'status'=>'READY','current_round'=>0,'final_count'=>0,'final_hash'=>null,'locked_at'=>null];
    }
}

if (!function_exists('mkV69LatestRound')) {
    function mkV69LatestRound(PDO $pdo, int $kelasId): array
    {
        mkV69EnsureSchema($pdo);
        $st=$pdo->prepare("SELECT a.round_no,a.hasil_json,a.hasil_hash,a.created_at FROM embu_final_drawing_audit a JOIN embu_final_drawing_state s ON s.kelas_id=a.kelas_id WHERE a.kelas_id=? AND a.round_no=s.current_round AND a.created_at >= (SELECT MAX(created_at) FROM hasil_drawing WHERE kelas_id=a.kelas_id AND UPPER(TRIM(babak)) REGEXP '^POOL_[A-I]$') LIMIT 1");
        $st->execute([$kelasId]);
        $r=$st->fetch(PDO::FETCH_ASSOC);
        if(!$r) return [];
        $j=json_decode((string)$r['hasil_json'],true);
        $r['hasil']=is_array($j)?$j:[];
        return $r;
    }
}

if (!function_exists('mkV69RunFinalDrawingRound')) {
    function mkV69RunFinalDrawingRound(PDO $pdo, int $kelasId, ?int $adminId=null, ?string $adminNama=null): array
    {
        if($kelasId<=0) throw new RuntimeException('Kelas tidak valid.');
        if($pdo->inTransaction())throw new RuntimeException('Drawing Final harus dijalankan di luar transaksi lain.');
        if($pdo->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION)throw new RuntimeException('PDO harus memakai ERRMODE_EXCEPTION.');
        mkV69EnsureSchema($pdo);

        $pdo->beginTransaction();
        try {
            $qClass=$pdo->prepare('SELECT id FROM master_kelas WHERE id=? FOR UPDATE');$qClass->execute([$kelasId]);
            if(!$qClass->fetchColumn())throw new RuntimeException('Kelas tidak ditemukan.');
            $qPool=$pdo->prepare("SELECT MAX(created_at) FROM hasil_drawing WHERE kelas_id=? AND UPPER(TRIM(babak)) REGEXP '^POOL_[A-I]$'");$qPool->execute([$kelasId]);
            $poolAt=strtotime((string)$qPool->fetchColumn());
            $stReady=$pdo->prepare("SELECT status,jumlah_finalis,updated_at FROM embu_pool_final_state WHERE kelas_id=? LIMIT 1 FOR UPDATE");
            $stReady->execute([$kelasId]);
            $ready=$stReady->fetch(PDO::FETCH_ASSOC);
            if(!$ready || !in_array(strtoupper((string)$ready['status']),['FINALIST_READY','READY'],true)) {
                throw new RuntimeException('Kelas belum berstatus siap Drawing Final.');
            }

            $finalists=mkV69Finalists($pdo,$kelasId);
            if(!$finalists) throw new RuntimeException('Daftar finalis belum terbentuk.');
            $expected=(int)($ready['jumlah_finalis']??count($finalists));
            if($expected>0 && count($finalists)!==$expected) throw new RuntimeException('Jumlah finalis belum konsisten dengan rule engine.');

            if(!$poolAt||strtotime((string)$ready['updated_at'])<$poolAt)throw new RuntimeException('Finalis dari siklus lama. Buka Drawing Bagan slot FINAL untuk sinkron ulang.');
            $st=$pdo->prepare("SELECT * FROM embu_final_drawing_state WHERE kelas_id=? FOR UPDATE");
            $st->execute([$kelasId]);
            $state=$st->fetch(PDO::FETCH_ASSOC);
            $current=(int)($state['current_round']??0);
            $status=strtoupper(trim((string)($state['status']??'READY')));
            if($current>0 && strtotime((string)(($state['locked_at']??'')?:($state['updated_at']??'')))<$poolAt)throw new RuntimeException('Drawing Final dari siklus lama. Buka slot FINAL untuk sinkron ulang.');
            if($status==='LOCKED' || $current>=3) throw new RuntimeException('Drawing Final sudah dikunci.');
            $round=$current+1;

            $shuffled=mkV69ShuffleFinalists($finalists);
            $snapshot=[];
            foreach($shuffled as $i=>$f){
                $snapshot[]=[
                    'no_tampil'=>$i+1,
                    'peserta_id'=>(int)$f['peserta_id'],
                    'nama'=>(string)$f['nama_peserta'],
                    'asal_pool'=>(string)$f['pool_label'],
                    'pool_rank'=>(int)$f['pool_rank'],
                    'qualification_type'=>(string)$f['qualification_type'],
                ];
            }
            $json=json_encode($snapshot,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
            if($json===false) throw new RuntimeException('Gagal membentuk snapshot Drawing Final.');
            $hash=hash('sha256',$json);

            $ins=$pdo->prepare("INSERT INTO embu_final_drawing_audit (kelas_id,round_no,hasil_json,hasil_hash,admin_id,admin_nama)
                                VALUES (?,?,?,?,?,?)
                                ON DUPLICATE KEY UPDATE hasil_json=VALUES(hasil_json),hasil_hash=VALUES(hasil_hash),admin_id=VALUES(admin_id),admin_nama=VALUES(admin_nama),created_at=CURRENT_TIMESTAMP");
            $ins->execute([$kelasId,$round,$json,$hash,$adminId,$adminNama]);

            if($round<3){
                $up=$pdo->prepare("INSERT INTO embu_final_drawing_state (kelas_id,status,current_round,final_count,final_hash,locked_at)
                                   VALUES (?,'DRAWING',?,?,NULL,NULL)
                                   ON DUPLICATE KEY UPDATE status='DRAWING',current_round=VALUES(current_round),final_count=VALUES(final_count),final_hash=NULL,locked_at=NULL");
                $up->execute([$kelasId,$round,count($snapshot)]);
                $pdo->prepare("UPDATE embu_pool_final_state SET status='FINALIST_READY', message=? WHERE kelas_id=?")
                    ->execute(["Finalis terkunci. Drawing Final putaran {$round}/3 sudah dilakukan; lanjutkan sampai putaran ke-3.",$kelasId]);
                $pdo->commit();
                return ['status'=>'DRAWING','round'=>$round,'hash'=>$hash,'hasil'=>$snapshot,'message'=>"Drawing Final putaran {$round}/3 tersimpan."];
            }

            // Putaran ke-3 menjadi urutan tampil FINAL resmi.
            $pdo->prepare("DELETE FROM hasil_drawing WHERE kelas_id=? AND UPPER(TRIM(babak))='FINAL'")->execute([$kelasId]);
            $insD=$pdo->prepare("INSERT INTO hasil_drawing (kelas_id,peserta_id,nomor_undian,babak) VALUES (?,?,?,'FINAL')");
            $upF=$pdo->prepare("UPDATE embu_pool_finalis SET selection_order=? WHERE kelas_id=? AND peserta_id=?");
            foreach($snapshot as $x){
                $no=(int)$x['no_tampil'];$pid=(int)$x['peserta_id'];
                $insD->execute([$kelasId,$pid,$no]);
                $upF->execute([$no,$kelasId,$pid]);
            }
            $up=$pdo->prepare("INSERT INTO embu_final_drawing_state (kelas_id,status,current_round,final_count,final_hash,locked_at)
                               VALUES (?,'LOCKED',3,?,?,NOW())
                               ON DUPLICATE KEY UPDATE status='LOCKED',current_round=3,final_count=VALUES(final_count),final_hash=VALUES(final_hash),locked_at=NOW()");
            $up->execute([$kelasId,count($snapshot),$hash]);
            $pdo->prepare("UPDATE embu_pool_final_state SET status='FINAL_DRAWING_DONE', message=? WHERE kelas_id=?")
                ->execute(['Drawing Final 3/3 selesai dan urutan tampil FINAL resmi telah dikunci.',$kelasId]);
            $pdo->commit();
            return ['status'=>'LOCKED','round'=>3,'hash'=>$hash,'hasil'=>$snapshot,'message'=>'Drawing Final putaran 3/3 selesai. Urutan tampil FINAL resmi telah dikunci.'];
        } catch(Throwable $e){
            if($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }
}
