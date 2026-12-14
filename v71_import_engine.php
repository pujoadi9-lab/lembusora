<?php
// MassKenshi V72 - Unified Competition Registration Import Engine
// COMPATIBILITY + DIAGNOSTIC FIX
// - Dynamic schema compatibility untuk kontingen/atlet/pemetaan_by_name.
// - Gender menerima L/P, M/F, Male/Female, Putra/Putri.
// - Error commit diberi STEP agar akar gagal 0/N langsung terlihat.
// - Return top_errors untuk ditampilkan halaman import.
if (!function_exists('v71EnsureSchema')) {
function v71EnsureSchema(PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS v71_import_batch (
        id INT AUTO_INCREMENT PRIMARY KEY,
        file_name VARCHAR(255) NOT NULL,
        file_sha256 CHAR(64) NOT NULL,
        total_rows INT NOT NULL DEFAULT 0,
        completed_rows INT NOT NULL DEFAULT 0,
        incomplete_rows INT NOT NULL DEFAULT 0,
        status VARCHAR(30) NOT NULL DEFAULT 'STAGED',
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        confirmed_at DATETIME NULL,
        INDEX idx_v71_batch_status(status), INDEX idx_v71_batch_sha(file_sha256)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS v71_class_alias (
        id INT AUTO_INCREMENT PRIMARY KEY,
        source_name VARCHAR(255) NOT NULL,
        master_kelas_id INT NOT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_v71_alias_source(source_name(191)), INDEX idx_v71_alias_kelas(master_kelas_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS v71_import_row (
        id INT AUTO_INCREMENT PRIMARY KEY,
        batch_id INT NOT NULL,
        row_no INT NOT NULL,
        source_no VARCHAR(50) NULL,
        nomor_pertandingan VARCHAR(255) NOT NULL,
        kontingen VARCHAR(255) NOT NULL,
        nama_atlet_raw TEXT NULL,
        tingkatan_raw TEXT NULL,
        waza_raw TEXT NULL,
        status_source VARCHAR(40) NOT NULL DEFAULT '',
        jenis_kelamin_raw TEXT NULL,
        kelas_id INT NULL,
        mapping_status VARCHAR(50) NOT NULL DEFAULT 'PENDING',
        import_status VARCHAR(50) NOT NULL DEFAULT 'PENDING',
        message TEXT NULL,
        row_hash CHAR(64) NOT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_v71_batch_row(batch_id,row_no), INDEX idx_v71_row_batch(batch_id),
        INDEX idx_v71_row_status(import_status), INDEX idx_v71_row_class(kelas_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS v71_import_link (
        id INT AUTO_INCREMENT PRIMARY KEY,
        row_id INT NOT NULL,
        kontingen_id INT NULL,
        kelas_id INT NULL,
        nama_komposisi VARCHAR(100) NULL,
        imported_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_v71_link_row(row_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    try {
        $c=$pdo->query("SHOW COLUMNS FROM pemetaan_by_name LIKE 'nama_komposisi'");
        if(!$c || !$c->fetch(PDO::FETCH_ASSOC)) $pdo->exec("ALTER TABLE pemetaan_by_name ADD COLUMN nama_komposisi VARCHAR(100) NULL AFTER kategori_tanding");
    } catch(Throwable $e) {}
    try {
        $c=$pdo->query("SHOW COLUMNS FROM pemetaan_by_name LIKE 'kelas_id'");
        if(!$c || !$c->fetch(PDO::FETCH_ASSOC)) $pdo->exec("ALTER TABLE pemetaan_by_name ADD COLUMN kelas_id INT NULL");
    } catch(Throwable $e) {}
}

function v72Columns(PDO $pdo,string $table): array {
    static $cache=[];
    if(isset($cache[$table])) return $cache[$table];
    $safe=str_replace('`','``',$table);
    $rows=$pdo->query("SHOW COLUMNS FROM `{$safe}`")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $out=[];
    foreach($rows as $r) $out[(string)$r['Field']]=$r;
    return $cache[$table]=$out;
}
function v72EnumValues(?array $col): array {
    $type=(string)($col['Type']??'');
    if(!preg_match('/^enum\((.*)\)$/i',$type,$m)) return [];
    $vals=str_getcsv($m[1],',',"'","\\");
    return array_map('strval',$vals);
}
function v72GenderForStorage(PDO $pdo,string $gender): string {
    $g=v71GenderNorm($gender) ?: $gender;
    $cols=v72Columns($pdo,'atlet');
    $vals=v72EnumValues($cols['jenis_kelamin']??null);
    if(!$vals) return $g;

    if($g==='Putra'){
        foreach(['Putra','L','M','Male','MALE'] as $v) if(in_array($v,$vals,true)) return $v;
    } else {
        foreach(['Putri','P','F','Female','FEMALE'] as $v) if(in_array($v,$vals,true)) return $v;
    }
    return $g;
}
function v72Insert(PDO $pdo,string $table,array $data): int {
    $cols=v72Columns($pdo,$table);
    $filtered=[];
    foreach($data as $k=>$v) if(isset($cols[$k])) $filtered[$k]=$v;
    if(!$filtered) throw new RuntimeException("Tidak ada kolom kompatibel untuk tabel {$table}.");

    $names=array_keys($filtered);
    $qcols=implode(',',array_map(fn($c)=>'`'.str_replace('`','``',$c).'`',$names));
    $ph=implode(',',array_fill(0,count($names),'?'));
    $sql="INSERT INTO `".str_replace('`','``',$table)."` ({$qcols}) VALUES ({$ph})";
    $st=$pdo->prepare($sql);
    $st->execute(array_values($filtered));
    return (int)$pdo->lastInsertId();
}

function v71Norm(string $s): string {
    $s=strtoupper(trim($s));
    $s=str_replace(['≤','≥','–','—'],['<=','>=','-','-'],$s);
    $s=preg_replace('/\bKELAS\b/u',' ',$s) ?? $s;
    $s=preg_replace('/\bKG\b/u',' KG ',$s) ?? $s;
    $s=preg_replace('/[^A-Z0-9<>\/=+-]+/u',' ',$s) ?? $s;
    return trim(preg_replace('/\s+/',' ',$s) ?? $s);
}
function v71ParseList(?string $s): array {
    $out=[];
    foreach(explode('|',(string)$s) as $p){
        $p=trim($p);
        $p=preg_replace('/^\s*\d+\s*[\.\)\-:]\s*/u','',$p) ?? $p;
        if($p!=='') $out[]=$p;
    }
    return $out;
}
function v71ParseWaza(?string $s): array {
    $a=v71ParseList($s); $o=[];
    for($i=1;$i<=6;$i++) $o[$i]=$a[$i-1]??'';
    return $o;
}
// V71_TINGKATAN_NORMALIZATION_FIX
function v71NormalizeTingkatan(string $s): string {
    $raw=trim($s);
    if($raw==='') return '';
    $u=strtoupper($raw);
    $u=str_replace(['-','_'],' ',$u);
    $u=trim(preg_replace('/\s+/',' ',$u) ?? $u);
    if($u==='MINARAI') return 'Minarai';
    if(preg_match('/^(?:KYU\s*([1-8])|([1-8])\s*KYU)$/',$u,$m)){
        $n=$m[1]!==''?$m[1]:$m[2];
        return 'Kyu '.$n;
    }
    if(preg_match('/^(?:DAN\s*([1-3])|([1-3])\s*DAN)$/',$u,$m)){
        $n=$m[1]!==''?$m[1]:$m[2];
        return $n.' Dan';
    }
    return $raw;
}
function v71GenderNorm(string $s): ?string {
    $x=strtoupper(trim($s));
    if(in_array($x,['PUTRA','L','M','LAKI-LAKI','PRIA','MALE'],true)) return 'Putra';
    if(in_array($x,['PUTRI','P','F','PEREMPUAN','WANITA','FEMALE'],true)) return 'Putri';
    return null;
}
function v71InferGender(string $kelas, int $idx, array $genderList=[]): ?string {
    if(isset($genderList[$idx])) { $g=v71GenderNorm($genderList[$idx]); if($g) return $g; }
    $u=strtoupper($kelas);
    if(strpos($u,'CAMPURAN')!==false) return null;
    if(strpos($u,'PUTRI')!==false) return 'Putri';
    if(strpos($u,'PUTRA')!==false) return 'Putra';
    return null;
}
function v71DetectDelimiter(string $file): string {
    $fh=fopen($file,'rb'); $line=$fh?fgets($fh):''; if($fh) fclose($fh);
    return substr_count((string)$line,';')>substr_count((string)$line,',')?';':',';
}
function v71HeaderKey(string $s): string {
    $s=strtolower(trim($s));
    $s=preg_replace('/[^a-z0-9]+/','_',$s) ?? $s;
    return trim($s,'_');
}
function v71ClassMap(PDO $pdo, string $source): ?int {
    $st=$pdo->prepare("SELECT master_kelas_id FROM v71_class_alias WHERE LOWER(TRIM(source_name))=LOWER(TRIM(?)) LIMIT 1");
    $st->execute([$source]); $x=$st->fetchColumn(); if($x) return (int)$x;
    $st=$pdo->prepare("SELECT id FROM master_kelas WHERE LOWER(TRIM(nama_kategori))=LOWER(TRIM(?)) LIMIT 1");
    $st->execute([$source]); $x=$st->fetchColumn(); if($x) return (int)$x;
    $all=$pdo->query("SELECT id,nama_kategori FROM master_kelas WHERE COALESCE(status_aktif,1)=1 ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
    $n=v71Norm($source); $hits=[];
    foreach($all as $r) if(v71Norm((string)$r['nama_kategori'])===$n) $hits[]=(int)$r['id'];
    return count($hits)===1?$hits[0]:null;
}
function v71FindKontingen(PDO $pdo,string $name): ?array {
    $st=$pdo->prepare("SELECT * FROM kontingen WHERE LOWER(TRIM(nama_kontingen))=LOWER(TRIM(?)) LIMIT 1"); $st->execute([$name]); $r=$st->fetch(PDO::FETCH_ASSOC); return $r?:null;
}
function v71FindAtlet(PDO $pdo,int $kid,string $name): ?array {
    $st=$pdo->prepare("SELECT * FROM atlet WHERE kontingen_id=? AND LOWER(TRIM(nama_lengkap))=LOWER(TRIM(?)) LIMIT 1"); $st->execute([$kid,$name]); $r=$st->fetch(PDO::FETCH_ASSOC); return $r?:null;
}
function v71RevalidateRow(PDO $pdo,array $r): array {
    $status=strtolower(trim((string)$r['status_source']));
    if($status!=='completed') return ['SOURCE_INCOMPLETE','INCOMPLETE','Status sumber Not Completed. Lengkapi data lalu upload ulang atau koreksi sumber.'];
    $kelasId=v71ClassMap($pdo,(string)$r['nomor_pertandingan']);
    if(!$kelasId) return ['NEED_CLASS_MAPPING','NEED_REVIEW','Kelas sumber belum dipetakan ke master_kelas.'];
    $names=v71ParseList((string)$r['nama_atlet_raw']); $levels=v71ParseList((string)$r['tingkatan_raw']); $genders=v71ParseList((string)($r['jenis_kelamin_raw']??''));
    if(!$names) return ['NEED_ATHLETE','NEED_REVIEW','Nama atlet kosong.'];
    if(count($levels)<count($names)) return ['NEED_LEVEL','NEED_REVIEW','Tingkatan belum lengkap untuk seluruh atlet.'];
    $kont=v71FindKontingen($pdo,(string)$r['kontingen']);
    foreach($names as $i=>$nm){
        $existing=$kont?v71FindAtlet($pdo,(int)$kont['id'],$nm):null;
        if(!$existing && !v71InferGender((string)$r['nomor_pertandingan'],$i,$genders)) return ['NEED_GENDER','NEED_REVIEW','Jenis kelamin atlet baru tidak dapat diinferensikan (umumnya kelas Campuran). Isi kolom Jenis Kelamin pada template.'];
    }
    return ['READY','PENDING','Siap diimpor.'];
}
function v71StageCsv(PDO $pdo,string $tmp,string $name): int {
    v71EnsureSchema($pdo); $sha=hash_file('sha256',$tmp)?:hash('sha256',$name.microtime(true));
    $del=v71DetectDelimiter($tmp); $fh=fopen($tmp,'rb'); if(!$fh) throw new RuntimeException('File CSV tidak dapat dibuka.');
    $hdr=fgetcsv($fh,0,$del); if(!$hdr) throw new RuntimeException('Header CSV tidak ditemukan.');
    if(isset($hdr[0])) $hdr[0]=preg_replace('/^\xEF\xBB\xBF/','',(string)$hdr[0]);
    $keys=array_map('v71HeaderKey',$hdr); $map=array_flip($keys);
    $aliases=[
      'nomor_pertandingan'=>['nomor_pertandingan'], 'no'=>['no'], 'kontingen'=>['kontingen'], 'nama_atlet'=>['nama_atlet'],
      'tingkatan'=>['tingkatan'], 'waza'=>['waza'], 'status'=>['status'], 'jenis_kelamin'=>['jenis_kelamin','gender']
    ];
    $idx=[]; foreach($aliases as $k=>$alts){$idx[$k]=null; foreach($alts as $a) if(isset($map[$a])){$idx[$k]=$map[$a];break;}}
    foreach(['nomor_pertandingan','kontingen','nama_atlet','tingkatan','waza','status'] as $req) if($idx[$req]===null) throw new RuntimeException('Kolom wajib tidak ditemukan: '.str_replace('_',' ',ucwords($req,'_')));
    $pdo->prepare("INSERT INTO v71_import_batch(file_name,file_sha256,status) VALUES(?,?,'STAGED')")->execute([$name,$sha]); $batch=(int)$pdo->lastInsertId();
    $ins=$pdo->prepare("INSERT INTO v71_import_row(batch_id,row_no,source_no,nomor_pertandingan,kontingen,nama_atlet_raw,tingkatan_raw,waza_raw,status_source,jenis_kelamin_raw,kelas_id,mapping_status,import_status,message,row_hash) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
    $rn=0;$comp=0;$inc=0;
    while(($row=fgetcsv($fh,0,$del))!==false){
        if(!array_filter($row,fn($v)=>trim((string)$v)!=='')) continue; $rn++;
        $get=fn($k)=>$idx[$k]!==null?(string)($row[$idx[$k]]??''):'';
        $data=['status_source'=>$get('status'),'nomor_pertandingan'=>$get('nomor_pertandingan'),'kontingen'=>$get('kontingen'),'nama_atlet_raw'=>$get('nama_atlet'),'tingkatan_raw'=>$get('tingkatan'),'jenis_kelamin_raw'=>$get('jenis_kelamin')];
        [$ms,$is,$msg]=v71RevalidateRow($pdo,$data); $kelas=v71ClassMap($pdo,$data['nomor_pertandingan']);
        if(strtolower(trim($data['status_source']))==='completed')$comp++;else$inc++;
        $hash=hash('sha256',implode('|',[$data['nomor_pertandingan'],$get('no'),$data['kontingen'],$data['nama_atlet_raw'],$data['tingkatan_raw'],$get('waza'),$data['status_source']]));
        $ins->execute([$batch,$rn,$get('no'),$data['nomor_pertandingan'],$data['kontingen'],$data['nama_atlet_raw'],$data['tingkatan_raw'],$get('waza'),$data['status_source'],$data['jenis_kelamin_raw'],$kelas,$ms,$is,$msg,$hash]);
    }
    fclose($fh); $pdo->prepare("UPDATE v71_import_batch SET total_rows=?,completed_rows=?,incomplete_rows=? WHERE id=?")->execute([$rn,$comp,$inc,$batch]);
    return $batch;
}
function v71RefreshBatch(PDO $pdo,int $batch): void {
    $st=$pdo->prepare("SELECT * FROM v71_import_row WHERE batch_id=? ORDER BY id");$st->execute([$batch]);$rows=$st->fetchAll(PDO::FETCH_ASSOC);
    $up=$pdo->prepare("UPDATE v71_import_row SET kelas_id=?,mapping_status=?,import_status=CASE WHEN import_status='IMPORTED' THEN 'IMPORTED' ELSE ? END,message=? WHERE id=?");
    foreach($rows as $r){[$ms,$is,$msg]=v71RevalidateRow($pdo,$r);$kid=v71ClassMap($pdo,(string)$r['nomor_pertandingan']);$up->execute([$kid,$ms,$is,$msg,(int)$r['id']]);}
}
function v71EnsureKontingen(PDO $pdo,string $name): int {
    if($r=v71FindKontingen($pdo,$name)) return (int)$r['id'];

    $pin='';
    for($i=0;$i<50;$i++){
        $pin='IMP'.random_int(100000,999999);
        $s=$pdo->prepare("SELECT COUNT(*) FROM kontingen WHERE pin_akses=?");
        $s->execute([$pin]);
        if(!(int)$s->fetchColumn()) break;
    }

    $cols=v72Columns($pdo,'kontingen');
    $data=[
        'nama_kontingen'=>strtoupper(trim($name)),
        'pin_akses'=>$pin,
    ];

    // Jangan memaksa enum bila kolom sudah punya DEFAULT.
    if(isset($cols['status_verifikasi'])){
        $default=$cols['status_verifikasi']['Default'] ?? null;
        if($default===null || $default===''){
            $vals=v72EnumValues($cols['status_verifikasi']);
            if(in_array('pending',$vals,true)) $data['status_verifikasi']='pending';
            elseif($vals) $data['status_verifikasi']=$vals[0];
        }
    }

    return v72Insert($pdo,'kontingen',$data);
}
function v71EnsureAtlet(PDO $pdo,int $kid,string $name,string $level,string $gender): int {
    $level=v71NormalizeTingkatan($level);
    $genderStore=v72GenderForStorage($pdo,$gender);

    if($a=v71FindAtlet($pdo,$kid,$name)){
        $cols=v72Columns($pdo,'atlet');
        $sets=[];$vals=[];

        $levelCol=isset($cols['tingkatan_sabuk'])?'tingkatan_sabuk':(isset($cols['tingkatan'])?'tingkatan':null);
        if($levelCol && $level!==''){
            $current=v71NormalizeTingkatan((string)($a[$levelCol]??''));
            if($current!==$level){
                $sets[]="`{$levelCol}`=?";
                $vals[]=$level;
            }
        }

        if(isset($cols['jenis_kelamin']) && $genderStore!=='' && (string)($a['jenis_kelamin']??'')!==$genderStore){
            $sets[]="`jenis_kelamin`=?";
            $vals[]=$genderStore;
        }

        if($sets){
            $vals[]=(int)$a['id'];
            $pdo->prepare("UPDATE atlet SET ".implode(',',$sets)." WHERE id=?")->execute($vals);
        }
        return (int)$a['id'];
    }

    $cols=v72Columns($pdo,'atlet');
    $data=[
        'kontingen_id'=>$kid,
        'asal_dojo'=>'INDUK',
        'nama_lengkap'=>trim($name),
        'jenis_kelamin'=>$genderStore,
    ];

    if(isset($cols['tingkatan_sabuk'])) $data['tingkatan_sabuk']=$level;
    elseif(isset($cols['tingkatan'])) $data['tingkatan']=$level;

    return v72Insert($pdo,'atlet',$data);
}
function v71ConfirmBatch(PDO $pdo,int $batch): array {
    // Semua DDL/schema check dilakukan SEBELUM transaksi per baris.
    v71EnsureSchema($pdo);
    v71RefreshBatch($pdo,$batch);

    $st=$pdo->prepare("
        SELECT r.*,mk.nama_kategori
        FROM v71_import_row r
        LEFT JOIN master_kelas mk ON mk.id=r.kelas_id
        WHERE r.batch_id=?
          AND r.mapping_status='READY'
          AND r.import_status<>'IMPORTED'
        ORDER BY r.id
    ");
    $st->execute([$batch]);
    $rows=$st->fetchAll(PDO::FETCH_ASSOC);

    $ok=0;
    $err=[];
    $errorCounts=[];

    $mapCols=v72Columns($pdo,'pemetaan_by_name');
    $pbnCols=v72Columns($pdo,'pendaftaran_by_number');

    foreach($rows as $r){
        $step='MULAI';
        try{
            if($pdo->inTransaction()) $pdo->rollBack();
            $pdo->beginTransaction();

            $step='KONTINGEN';
            $kid=v71EnsureKontingen($pdo,(string)$r['kontingen']);

            $kelasId=(int)$r['kelas_id'];
            $kat=trim((string)$r['nama_kategori']);
            if($kelasId<=0 || $kat==='') throw new RuntimeException('Master kelas hasil mapping tidak valid.');

            $step='PARSE PESERTA';
            $names=v71ParseList((string)$r['nama_atlet_raw']);
            $lev=v71ParseList((string)$r['tingkatan_raw']);
            $gen=v71ParseList((string)$r['jenis_kelamin_raw']);
            $w=v71ParseWaza((string)$r['waza_raw']);

            if(!$names) throw new RuntimeException('Nama atlet kosong.');

            $step='ATLET';
            $aids=[];
            foreach($names as $i=>$nm){
                $g=v71InferGender((string)$r['nomor_pertandingan'],$i,$gen);
                if(!$g) throw new RuntimeException('Jenis kelamin belum tersedia untuk '.$nm);
                $aids[]=v71EnsureAtlet($pdo,$kid,$nm,$lev[$i]??'',$g);
            }

            $step='BY NUMBER';
            $q=$pdo->prepare("
                SELECT id,jumlah_kuota
                FROM pendaftaran_by_number
                WHERE kontingen_id=?
                  AND LOWER(TRIM(kategori_tanding))=LOWER(TRIM(?))
                LIMIT 1
            ");
            $q->execute([$kid,$kat]);
            $pb=$q->fetch(PDO::FETCH_ASSOC);

            if($pb){
                $pdo->prepare("
                    UPDATE pendaftaran_by_number
                    SET is_active=1,
                        jumlah_kuota=GREATEST(COALESCE(jumlah_kuota,1),1)
                    WHERE id=?
                ")->execute([(int)$pb['id']]);
            } else {
                $dataPbn=[
                    'kontingen_id'=>$kid,
                    'kategori_tanding'=>$kat,
                    'jumlah_kuota'=>1,
                    'is_active'=>1,
                ];
                if(isset($pbnCols['kelas_id'])) $dataPbn['kelas_id']=$kelasId;
                v72Insert($pdo,'pendaftaran_by_number',$dataPbn);
            }

            $step='BY NAME';
            $entry='V72-B'.$batch.'-R'.(int)$r['row_no'];

            // Cek idempotensi berdasarkan komposisi bila kolom tersedia.
            $already=false;
            if(isset($mapCols['nama_komposisi'])){
                $chk=$pdo->prepare("
                    SELECT COUNT(*)
                    FROM pemetaan_by_name
                    WHERE kontingen_id=?
                      AND LOWER(TRIM(kategori_tanding))=LOWER(TRIM(?))
                      AND nama_komposisi=?
                ");
                $chk->execute([$kid,$kat,$entry]);
                $already=(int)$chk->fetchColumn()>0;
            }

            if(!$already){
                foreach($aids as $aid){
                    // Hindari duplicate key kontingen+kategori+atlet.
                    $dup=$pdo->prepare("
                        SELECT COUNT(*)
                        FROM pemetaan_by_name
                        WHERE kontingen_id=?
                          AND atlet_id=?
                          AND LOWER(TRIM(kategori_tanding))=LOWER(TRIM(?))
                    ");
                    $dup->execute([$kid,$aid,$kat]);
                    if((int)$dup->fetchColumn()>0) continue;

                    $dataMap=[
                        'kontingen_id'=>$kid,
                        'kategori_tanding'=>$kat,
                        'atlet_id'=>$aid,
                    ];
                    if(isset($mapCols['nama_komposisi'])) $dataMap['nama_komposisi']=$entry;
                    for($i=1;$i<=6;$i++){
                        $col='waza_'.$i;
                        if(isset($mapCols[$col])) $dataMap[$col]=$w[$i]??'';
                    }
                    if(isset($mapCols['kelas_id'])) $dataMap['kelas_id']=$kelasId;

                    v72Insert($pdo,'pemetaan_by_name',$dataMap);
                }
            }

            $step='LINK IMPORT';
            $pdo->prepare("
                INSERT IGNORE INTO v71_import_link(row_id,kontingen_id,kelas_id,nama_komposisi)
                VALUES(?,?,?,?)
            ")->execute([(int)$r['id'],$kid,$kelasId,$entry]);

            $step='STATUS IMPORT';
            $pdo->prepare("
                UPDATE v71_import_row
                SET import_status='IMPORTED',
                    message='Berhasil masuk Kontingen, Atlet, By Number, dan By Name.'
                WHERE id=?
            ")->execute([(int)$r['id']]);

            $step='COMMIT';
            if(!$pdo->inTransaction()){
                throw new RuntimeException('Transaksi tidak aktif sebelum commit.');
            }
            $pdo->commit();
            $ok++;

        }catch(Throwable $e){
            if($pdo->inTransaction()) $pdo->rollBack();

            $msg='['.$step.'] '.$e->getMessage();
            try{
                $pdo->prepare("
                    UPDATE v71_import_row
                    SET import_status='NEED_REVIEW',message=?
                    WHERE id=?
                ")->execute([$msg,(int)$r['id']]);
            }catch(Throwable $ignore){}

            $err[]='Baris '.(int)$r['row_no'].': '.$msg;
            $key=$msg;
            if(strlen($key)>180) $key=substr($key,0,180).'…';
            $errorCounts[$key]=($errorCounts[$key]??0)+1;
        }
    }

    $pdo->prepare("
        UPDATE v71_import_batch
        SET status='CONFIRMED',confirmed_at=NOW()
        WHERE id=?
    ")->execute([$batch]);

    arsort($errorCounts);
    $top=[];
    foreach(array_slice($errorCounts,0,5,true) as $message=>$count){
        $top[]=['count'=>$count,'message'=>$message];
    }

    return [
        'imported'=>$ok,
        'errors'=>$err,
        'top_errors'=>$top,
        'processed'=>count($rows),
    ];
}
}