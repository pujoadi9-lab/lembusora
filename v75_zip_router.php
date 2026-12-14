<?php
/**
 * MASSKENSHI V75.7 - FULL ZIP ROUTER + ROBUST LOGO KONTINGEN
 * Supports ZIP containing:
 * - Master_Data_*.xlsx with sheets: Kontingen, Peserta, Nomor_Pertandingan, Entri, Anggota_Entri
 * - foto_atlet/*
 * - foto_official/*
 * - logo/* -> kontingen.logo_kontingen
 *
 * No Composer / PhpSpreadsheet required. Uses ZipArchive + SimpleXML.
 */

if (!function_exists('mk75_norm')) {
function mk75_norm($s) {
    $s = trim((string)$s);
    if ($s === '') return '';
    if (function_exists('iconv')) {
        $x = @iconv('UTF-8','ASCII//TRANSLIT//IGNORE',$s);
        if ($x !== false) $s = $x;
    }
    $s = strtolower($s);
    $s = preg_replace('/[^a-z0-9]+/',' ', $s);
    return trim(preg_replace('/\s+/',' ', $s));
}

function mk75_safe_name($s) {
    $s = preg_replace('/[^A-Za-z0-9._-]+/','_', (string)$s);
    $s = trim($s,'._-');
    return $s !== '' ? $s : 'file';
}

function mk75_cols(PDO $pdo, $table) {
    static $cache=[];
    if (isset($cache[$table])) return $cache[$table];
    $q=$pdo->query("SHOW COLUMNS FROM `".str_replace('`','',$table)."`");
    $out=[];
    foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r) $out[$r['Field']]=$r;
    return $cache[$table]=$out;
}

function mk75_table_exists(PDO $pdo, $table) {
    try { $pdo->query("SELECT 1 FROM `".str_replace('`','',$table)."` LIMIT 1"); return true; }
    catch(Throwable $e){ return false; }
}

function mk75_pick_existing_cols(PDO $pdo, $table, array $data) {
    $cols=mk75_cols($pdo,$table); $out=[];
    foreach($data as $k=>$v) if(isset($cols[$k])) $out[$k]=$v;
    return $out;
}

function mk75_insert(PDO $pdo, $table, array $data) {
    $data=mk75_pick_existing_cols($pdo,$table,$data);
    if(!$data) throw new RuntimeException("Tidak ada kolom cocok untuk INSERT $table");
    $ks=array_keys($data);
    $sql="INSERT INTO `$table` (`".implode('`,`',$ks)."`) VALUES (".implode(',',array_fill(0,count($ks),'?')).")";
    $st=$pdo->prepare($sql); $st->execute(array_values($data));
    return (int)$pdo->lastInsertId();
}

function mk75_update(PDO $pdo, $table, array $data, $whereSql, array $whereParams) {
    $data=mk75_pick_existing_cols($pdo,$table,$data); if(!$data) return 0;
    $set=[]; foreach(array_keys($data) as $k) $set[]="`$k`=?";
    $st=$pdo->prepare("UPDATE `$table` SET ".implode(',',$set)." WHERE $whereSql");
    $st->execute(array_merge(array_values($data),$whereParams)); return $st->rowCount();
}

function mk75_excel_date($v) {
    if ($v===null || $v==='') return null;
    if (is_numeric($v)) {
        $n=(float)$v;
        if ($n>1000 && $n<100000) {
            $ts=(int)round(($n-25569)*86400);
            return gmdate('Y-m-d',$ts);
        }
    }
    $t=strtotime((string)$v); return $t ? date('Y-m-d',$t) : null;
}

function mk75_find_xlsx($root) {
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS));
    foreach($it as $f) if($f->isFile() && strtolower($f->getExtension())==='xlsx') return $f->getPathname();
    return null;
}

function mk75_find_dir($root,$basename) {
    $want=mk75_norm($basename);
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::SELF_FIRST);
    foreach($it as $f) if($f->isDir() && mk75_norm($f->getBasename())===$want) return $f->getPathname();
    return null;
}

function mk75_safe_extract_zip($zipFile,$dest) {
    if(class_exists('ZipArchive')){
        $z=new ZipArchive();
        if($z->open($zipFile)!==true) throw new RuntimeException('ZIP tidak dapat dibuka.');
        for($i=0;$i<$z->numFiles;$i++){
            $n=$z->getNameIndex($i);
            if($n===false) continue;
            $n=str_replace('\\','/',$n);
            if(strpos($n,'../')!==false || preg_match('#^/#',$n)) { $z->close(); throw new RuntimeException('ZIP mengandung path tidak aman.'); }
        }
        if(!$z->extractTo($dest)){ $z->close(); throw new RuntimeException('ZIP gagal diekstrak.'); }
        $z->close(); return;
    }
    if(!class_exists('PharData')) throw new RuntimeException('Server membutuhkan ZipArchive atau PharData untuk membaca ZIP.');
    try{
        $p=new PharData($zipFile);
        $prefix='phar://'.str_replace('\\','/',$zipFile).'/';
        foreach(new RecursiveIteratorIterator($p) as $f){
            $n=str_replace('\\','/',(string)$f->getPathname());
            if(strpos($n,$prefix)===0)$n=substr($n,strlen($prefix));
            if(strpos($n,'../')!==false || preg_match('#^/#',$n)) throw new RuntimeException('ZIP mengandung path tidak aman.');
        }
        $p->extractTo($dest,null,true);
    }catch(Throwable $e){ throw new RuntimeException('ZIP gagal dibaca/diekstrak: '.$e->getMessage()); }
}

function mk75_xlsx_read($file) {
    $zip=null; $phar=null;
    if(class_exists('ZipArchive')){
        $zip=new ZipArchive(); if($zip->open($file)!==true) throw new RuntimeException('XLSX di ZIP tidak dapat dibuka.');
        $get=function($name) use ($zip){ return $zip->getFromName($name); };
    }elseif(class_exists('PharData')){
        try{$phar=new PharData($file);}catch(Throwable $e){throw new RuntimeException('XLSX di ZIP tidak dapat dibuka: '.$e->getMessage());}
        $get=function($name) use ($phar){
            try{ if(!isset($phar[$name])) return false; return file_get_contents($phar[$name]->getPathname()); }
            catch(Throwable $e){ return false; }
        };
    }else throw new RuntimeException('Server membutuhkan ZipArchive atau PharData untuk membaca XLSX.');

    $shared=[];
    $ss=$get('xl/sharedStrings.xml');
    if($ss!==false){
        $xml=simplexml_load_string($ss);
        if($xml){ foreach($xml->si as $si){ $txt=''; if(isset($si->t)) $txt=(string)$si->t; else foreach($si->r as $r) $txt.=(string)$r->t; $shared[]=$txt; } }
    }
    $wbRaw=$get('xl/workbook.xml'); $relRaw=$get('xl/_rels/workbook.xml.rels');
    $wb=$wbRaw!==false?simplexml_load_string($wbRaw):false;
    $rels=$relRaw!==false?simplexml_load_string($relRaw):false;
    if(!$wb||!$rels){if($zip)$zip->close(); throw new RuntimeException('Struktur XLSX tidak valid.');}
    $relMap=[];
    foreach($rels->Relationship as $r) $relMap[(string)$r['Id']]=(string)$r['Target'];
    $wb->registerXPathNamespace('r','http://schemas.openxmlformats.org/officeDocument/2006/relationships');
    $out=[];
    foreach($wb->sheets->sheet as $sh){
        $name=(string)$sh['name'];
        $attrs=$sh->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships');
        $rid=(string)$attrs['id']; $target=$relMap[$rid]??'';
        if($target==='') continue;
        if(strpos($target,'/')===0) $path=ltrim($target,'/');
        else $path='xl/'.preg_replace('#^\./#','',$target);
        $sx=$get($path); if($sx===false) continue;
        $xml=simplexml_load_string($sx); if(!$xml) continue;
        $rows=[];
        foreach($xml->sheetData->row as $row){
            $arr=[];
            foreach($row->c as $c){
                $ref=(string)$c['r']; preg_match('/([A-Z]+)(\d+)/',$ref,$m);
                $letters=$m[1]??'A'; $idx=0; for($j=0;$j<strlen($letters);$j++) $idx=$idx*26+(ord($letters[$j])-64); $idx--;
                $type=(string)$c['t']; $v='';
                if($type==='inlineStr') {
                    if(isset($c->is->t)) $v=(string)$c->is->t;
                    else { foreach($c->is->r as $rr) $v.=(string)$rr->t; }
                }
                else { $raw=(string)$c->v; $v=($type==='s')?($shared[(int)$raw]??''):$raw; }
                $arr[$idx]=$v;
            }
            if($arr){ ksort($arr); $max=max(array_keys($arr)); $dense=array_fill(0,$max+1,null); foreach($arr as $k=>$v)$dense[$k]=$v; $rows[]=$dense; }
        }
        $out[$name]=$rows;
    }
    if($zip)$zip->close(); return $out;
}

function mk75_rows_assoc(array $rows) {
    if(!$rows) return [];
    $headers=[]; foreach($rows[0] as $i=>$h) $headers[$i]=trim((string)$h);
    $out=[];
    for($r=1;$r<count($rows);$r++){
        $row=$rows[$r]; $a=[]; $non=false;
        foreach($headers as $i=>$h){ if($h==='')continue; $v=$row[$i]??null; if($v!==null && trim((string)$v)!=='')$non=true; $a[$h]=$v; }
        if($non)$out[]=$a;
    }
    return $out;
}

function mk75_photo_map($dir) {
    $out=[]; if(!$dir||!is_dir($dir))return $out;
    foreach(scandir($dir) as $f){
        if($f==='.'||$f==='..')continue; $p=$dir.DIRECTORY_SEPARATOR.$f; if(!is_file($p))continue;
        $ext=strtolower(pathinfo($f,PATHINFO_EXTENSION)); if(!in_array($ext,['jpg','jpeg','png','webp']))continue;
        $base=pathinfo($f,PATHINFO_FILENAME); $base=preg_replace('/^\d+[\s_-]*/','',$base); $base=str_replace('_',' ',$base);
        $key=mk75_norm($base); if($key!=='')$out[$key]=$p;
    }
    return $out;
}

function mk75_photo_lookup(array $map,$name) {
    $k=mk75_norm($name); if(isset($map[$k]))return $map[$k];
    foreach($map as $mk=>$p) if($mk!=='' && ($mk===$k || strpos($mk,$k)!==false || strpos($k,$mk)!==false)) return $p;
    return null;
}

// V75.7: mapping tambahan berdasarkan awalan nomor file (001_, 002_, dst.).
// Dipakai sebagai fallback bila nama kontingen memiliki variasi ejaan/spasi.
function mk75_numbered_file_map($dir) {
    $out=[]; if(!$dir||!is_dir($dir)) return $out;
    foreach(scandir($dir) as $f){
        if($f==='.'||$f==='..') continue;
        $p=$dir.DIRECTORY_SEPARATOR.$f; if(!is_file($p)) continue;
        $ext=strtolower(pathinfo($f,PATHINFO_EXTENSION));
        if(!in_array($ext,['jpg','jpeg','png','webp'],true)) continue;
        if(preg_match('/^(\d{1,5})[\s_-]+/',pathinfo($f,PATHINFO_FILENAME),$m)){
            $out[(int)$m[1]]=$p;
        }
    }
    ksort($out,SORT_NUMERIC);
    return $out;
}

function mk75_copy_photo($src,$rootDir,$subdir,$prefix='') {
    if(!$src||!is_file($src))return null;
    $ext=strtolower(pathinfo($src,PATHINFO_EXTENSION)); if(!in_array($ext,['jpg','jpeg','png','webp']))return null;
    $dir=rtrim($rootDir,'/\\').DIRECTORY_SEPARATOR.'uploads'.DIRECTORY_SEPARATOR.$subdir;
    if(!is_dir($dir) && !@mkdir($dir,0775,true) && !is_dir($dir)) throw new RuntimeException("Folder upload tidak bisa dibuat: $dir");
    $name=($prefix?mk75_safe_name($prefix).'_':'').mk75_safe_name(basename($src));
    $target=$dir.DIRECTORY_SEPARATOR.$name;
    if(!is_file($target)) @copy($src,$target);
    return $subdir.'/'.$name;
}

function mk75_pin(PDO $pdo) {
    $cols=mk75_cols($pdo,'kontingen'); if(!isset($cols['pin_akses'])) return null;
    do { $pin='IMP'.strtoupper(bin2hex(random_bytes(4))); $st=$pdo->prepare('SELECT id FROM kontingen WHERE pin_akses=? LIMIT 1'); $st->execute([$pin]); } while($st->fetchColumn());
    return $pin;
}

function mk75_get_contingen(PDO $pdo,$name,array &$stats) {
    $name=trim((string)$name); if($name==='') throw new RuntimeException('Nama kontingen kosong.');
    $st=$pdo->prepare('SELECT id FROM kontingen WHERE LOWER(TRIM(nama_kontingen))=LOWER(TRIM(?)) LIMIT 1'); $st->execute([$name]);
    $id=(int)$st->fetchColumn(); if($id>0){$stats['kontingen_existing']++; return $id;}
    $data=['nama_kontingen'=>$name,'pin_akses'=>mk75_pin($pdo),'status_verifikasi'=>'pending'];
    $id=mk75_insert($pdo,'kontingen',$data); $stats['kontingen_baru']++; return $id;
}

function mk75_gender($v){$x=strtoupper(trim((string)$v)); return in_array($x,['P','F','PUTRI','PEREMPUAN','WANITA'])?'Putri':'Putra';}

function mk75_get_atlet(PDO $pdo,$kontingenId,$name,array &$stats) {
    $st=$pdo->prepare('SELECT id FROM atlet WHERE kontingen_id=? AND LOWER(TRIM(nama_lengkap))=LOWER(TRIM(?)) LIMIT 1');
    $st->execute([$kontingenId,trim($name)]); return (int)$st->fetchColumn();
}

function mk75_upsert_atlet(PDO $pdo,$kontingenId,array $p,$photo,array &$stats) {
    $name=trim((string)($p['nama_lengkap']??'')); if($name==='')return 0;
    $id=mk75_get_atlet($pdo,$kontingenId,$name,$stats);
    $date=mk75_excel_date($p['tanggal_lahir']??null); $ting=trim((string)($p['tingkatan']??''));
    $data=['kontingen_id'=>$kontingenId,'nama_lengkap'=>$name,'jenis_kelamin'=>mk75_gender($p['jenis_kelamin']??''),'tanggal_lahir'=>$date,'tingkatan'=>$ting?:null,'tingkatan_sabuk'=>$ting?:'-','kenshi_id'=>$p['kenshi_id']??null,'id_kenshi'=>$p['kenshi_id']??null,'status_verifikasi'=>'pending','asal_dojo'=>'INDUK'];
    if($photo)$data['foto_atlet']=$photo;
    if($id){
        // Non-destruktif: update identity fields; photo only if provided.
        mk75_update($pdo,'atlet',$data,'id=?',[$id]); $stats['atlet_existing']++; return $id;
    }
    $id=mk75_insert($pdo,'atlet',$data); $stats['atlet_baru']++; return $id;
}

function mk75_upsert_official(PDO $pdo,$kontingenId,array $p,$photo,array &$stats) {
    if(!mk75_table_exists($pdo,'manajer_official')) return 0;
    $name=trim((string)($p['nama_lengkap']??'')); if($name==='')return 0;
    $st=$pdo->prepare('SELECT id FROM manajer_official WHERE kontingen_id=? AND LOWER(TRIM(nama))=LOWER(TRIM(?)) LIMIT 1'); $st->execute([$kontingenId,$name]);
    $id=(int)$st->fetchColumn();
    $jab=trim((string)($p['peran']??'Official'))?:'Official';
    $data=['kontingen_id'=>$kontingenId,'nama'=>$name,'jabatan'=>$jab,'foto_profil'=>$photo,'kenshi_id'=>$p['kenshi_id']??null,'id_kenshi'=>$p['kenshi_id']??null];
    if(!$id){ $data['kode_barcode']='OFF-'.strtoupper(substr(hash('sha256',$kontingenId.'|'.$name),0,14)); $id=mk75_insert($pdo,'manajer_official',$data); $stats['official_baru']++; }
    else { if($photo)mk75_update($pdo,'manajer_official',$data,'id=?',[$id]); $stats['official_existing']++; }
    return $id;
}

function mk75_get_or_create_class(PDO $pdo,array $n,array &$stats) {
    $name=trim((string)($n['nama_nomor']??'')); if($name==='')return 0;
    $st=$pdo->prepare('SELECT id FROM master_kelas WHERE LOWER(TRIM(nama_kategori))=LOWER(TRIM(?)) LIMIT 1'); $st->execute([$name]);
    $id=(int)$st->fetchColumn(); if($id){$stats['kelas_existing']++; return $id;}
    $bentuk=strtolower(trim((string)($n['bentuk']??''))); $jumlah=$bentuk==='berpasangan'?2:($bentuk==='beregu'?4:1);
    $jenis=ucfirst(strtolower(trim((string)($n['jenis']??'Embu')))); if(!in_array($jenis,['Randori','Embu']))$jenis='Embu';
    $kel=trim((string)($n['kelompok']??''));
    $data=['nama_kategori'=>$name,'kelompok_tanding'=>$kel?:'Campuran','jumlah_atlet'=>$jumlah,'sistem_pertandingan'=>$jenis==='Randori'?'Gugur':'Festival','max_peserta_pool'=>8,'jenis_lomba'=>$jenis,'status_aktif'=>1,'status_drawing'=>'Belum Diundi'];
    $id=mk75_insert($pdo,'master_kelas',$data); $stats['kelas_baru']++; return $id;
}

function mk75_upsert_by_number(PDO $pdo,$kontingenId,$kategori,$qty,array &$stats) {
    if(!mk75_table_exists($pdo,'pendaftaran_by_number'))return;
    $st=$pdo->prepare('SELECT id FROM pendaftaran_by_number WHERE kontingen_id=? AND kategori_tanding=? LIMIT 1');$st->execute([$kontingenId,$kategori]);$id=(int)$st->fetchColumn();
    $data=['jumlah_kuota'=>$qty,'is_active'=>1];
    if($id){mk75_update($pdo,'pendaftaran_by_number',$data,'id=?',[$id]);$stats['by_number_update']++;}
    else {mk75_insert($pdo,'pendaftaran_by_number',array_merge(['kontingen_id'=>$kontingenId,'kategori_tanding'=>$kategori],$data));$stats['by_number_baru']++;}
}

function mk75_upsert_by_name(PDO $pdo,$kontingenId,$atletId,$kategori,$kelasId,array $waza,array &$stats) {
    if(!$atletId || !mk75_table_exists($pdo,'pemetaan_by_name'))return;
    $st=$pdo->prepare('SELECT id FROM pemetaan_by_name WHERE kontingen_id=? AND atlet_id=? AND kategori_tanding=? LIMIT 1');$st->execute([$kontingenId,$atletId,$kategori]);$id=(int)$st->fetchColumn();
    $data=['kelas_id'=>$kelasId]; for($i=1;$i<=6;$i++)$data['waza_'.$i]=trim((string)($waza[$i-1]??''))?:null;
    if($id){mk75_update($pdo,'pemetaan_by_name',$data,'id=?',[$id]);$stats['by_name_update']++;}
    else {mk75_insert($pdo,'pemetaan_by_name',array_merge(['kontingen_id'=>$kontingenId,'atlet_id'=>$atletId,'kategori_tanding'=>$kategori],$data));$stats['by_name_baru']++;}
}

function mk75_upsert_pendaftaran_atlet(PDO $pdo,$kontingenId,$atletId,$kelasId,$kategori,array &$stats) {
    if(!$atletId||!$kelasId||!mk75_table_exists($pdo,'pendaftaran_atlet'))return;
    $cols=mk75_cols($pdo,'pendaftaran_atlet');
    $where='atlet_id=? AND kelas_id=?';$par=[$atletId,$kelasId];
    $st=$pdo->prepare("SELECT id FROM pendaftaran_atlet WHERE $where LIMIT 1");$st->execute($par);
    if($st->fetchColumn()){$stats['pendaftaran_existing']++;return;}
    mk75_insert($pdo,'pendaftaran_atlet',['kontingen_id'=>$kontingenId,'atlet_id'=>$atletId,'kelas_id'=>$kelasId,'nama_kategori'=>$kategori]);$stats['pendaftaran_baru']++;
}

function mk75_import_zip(PDO $pdo,$zipFile,$appRoot) {
    foreach(['kontingen','atlet','master_kelas'] as $t) if(!mk75_table_exists($pdo,$t)) throw new RuntimeException("Tabel wajib `$t` tidak ditemukan.");
    if(!class_exists('ZipArchive') && !class_exists('PharData')) throw new RuntimeException('Server membutuhkan ZipArchive atau PharData.');
    if(!function_exists('simplexml_load_string')) throw new RuntimeException('PHP extension SimpleXML belum aktif.');

    $tmp=sys_get_temp_dir().DIRECTORY_SEPARATOR.'mk75_'.bin2hex(random_bytes(6));
    if(!mkdir($tmp,0700,true))throw new RuntimeException('Gagal membuat folder sementara.');
    $stats=[
      'kontingen_baru'=>0,'kontingen_existing'=>0,'atlet_baru'=>0,'atlet_existing'=>0,
      'official_baru'=>0,'official_existing'=>0,'kelas_baru'=>0,'kelas_existing'=>0,
      'by_number_baru'=>0,'by_number_update'=>0,'by_name_baru'=>0,'by_name_update'=>0,
      'pendaftaran_baru'=>0,'pendaftaran_existing'=>0,'foto_atlet'=>0,'foto_official'=>0,'logo_kontingen'=>0,'warning'=>[]
    ];
    try{
        mk75_safe_extract_zip($zipFile,$tmp);
        $xlsx=mk75_find_xlsx($tmp); if(!$xlsx)throw new RuntimeException('File XLSX master tidak ditemukan di dalam ZIP.');
        $book=mk75_xlsx_read($xlsx);
        foreach(['Kontingen','Peserta','Nomor_Pertandingan','Entri'] as $s) if(empty($book[$s]))throw new RuntimeException("Sheet `$s` tidak ditemukan/kosong.");
        $kontingenRows=mk75_rows_assoc($book['Kontingen']);
        $pesertaRows=mk75_rows_assoc($book['Peserta']);
        $nomorRows=mk75_rows_assoc($book['Nomor_Pertandingan']);
        $entriRows=mk75_rows_assoc($book['Entri']);
        $photoAtlet=mk75_photo_map(mk75_find_dir($tmp,'foto_atlet'));
        $photoOff=mk75_photo_map(mk75_find_dir($tmp,'foto_official'));
        // V75.6: folder logo/ memakai pola nama yang sama dengan kontingen.
        // Contoh: 016_Universitas_Diponegoro.png -> Universitas Diponegoro.
        $logoDir=mk75_find_dir($tmp,'logo');
        $logoKontingen=mk75_photo_map($logoDir);
        $logoKontingenNo=mk75_numbered_file_map($logoDir);

        $pdo->beginTransaction();
        $kontMap=[]; $classMap=[]; $athleteMap=[];
        $kontCols=mk75_cols($pdo,'kontingen');
        foreach($kontingenRows as $kontIndex=>$r){
            $nm=trim((string)($r['nama_kontingen']??''));
            if($nm==='')continue;
            $kontId=mk75_get_contingen($pdo,$nm,$stats);
            $kontMap[mk75_norm($nm)]=$kontId;

            // V75.6 — logo kontingen bersifat NON-DESTRUKTIF:
            // - hanya update bila file logo benar-benar ditemukan di ZIP;
            // - bila tidak ada logo, nilai logo_kontingen existing TIDAK diubah/dikosongkan.
            if(isset($kontCols['logo_kontingen']) && $logoKontingen){
                $srcLogo=mk75_photo_lookup($logoKontingen,$nm);
                if(!$srcLogo && isset($logoKontingenNo[$kontIndex+1])) $srcLogo=$logoKontingenNo[$kontIndex+1];
                if($srcLogo){
                    $savedLogo=mk75_copy_photo($srcLogo,$appRoot,'logo_kontingen',(string)$kontId);
                    if($savedLogo){
                        $absoluteLogo=rtrim($appRoot, "/\\").DIRECTORY_SEPARATOR.'uploads'.DIRECTORY_SEPARATOR.str_replace('/',DIRECTORY_SEPARATOR,$savedLogo);
                        if(is_file($absoluteLogo)){
                            mk75_update($pdo,'kontingen',['logo_kontingen'=>$savedLogo],'id=?',[$kontId]);
                            $stats['logo_kontingen']++;
                        }else{
                            $stats['warning'][]='Logo gagal disalin untuk kontingen: '.$nm;
                        }
                    }
                } elseif($logoDir) {
                    $stats['warning'][]='Logo tidak ditemukan untuk kontingen: '.$nm;
                }
            }
        }

        foreach($pesertaRows as $p){
            $kn=trim((string)($p['nama_kontingen']??'')); $name=trim((string)($p['nama_lengkap']??'')); if($kn===''||$name==='')continue;
            $kid=$kontMap[mk75_norm($kn)]??mk75_get_contingen($pdo,$kn,$stats); $kontMap[mk75_norm($kn)]=$kid;
            $role=strtolower(trim((string)($p['peran']??'Atlet')));
            if(in_array($role,['atlet','participant','peserta'])){
                $src=mk75_photo_lookup($photoAtlet,$name); $photo=$src?mk75_copy_photo($src,$appRoot,'foto_atlet',(string)$kid):null; if($photo)$stats['foto_atlet']++;
                $aid=mk75_upsert_atlet($pdo,$kid,$p,$photo,$stats); if($aid)$athleteMap[mk75_norm($kn).'|'.mk75_norm($name)]=$aid;
            }else{
                $src=mk75_photo_lookup($photoOff,$name); $photo=$src?mk75_copy_photo($src,$appRoot,'official',(string)$kid):null; if($photo)$stats['foto_official']++;
                mk75_upsert_official($pdo,$kid,$p,$photo,$stats);
            }
        }

        foreach($nomorRows as $n){$name=trim((string)($n['nama_nomor']??''));if($name==='')continue;$classMap[mk75_norm($name)]=mk75_get_or_create_class($pdo,$n,$stats);}

        // Count one quota per entry row (important for multiple Tandoku entries from same contingent).
        $quota=[];
        foreach($entriRows as $e){$kn=trim((string)($e['nama_kontingen']??''));$kat=trim((string)($e['nama_nomor']??''));if($kn&&$kat){$qk=mk75_norm($kn).'|'.mk75_norm($kat);$quota[$qk]=($quota[$qk]??0)+1;}}
        foreach($quota as $qk=>$qty){[$knorm,$katnorm]=explode('|',$qk,2);$kid=$kontMap[$knorm]??0;$kelas=$classMap[$katnorm]??0;if(!$kid||!$kelas)continue; $kat='';foreach($nomorRows as $n)if(mk75_norm($n['nama_nomor']??'')===$katnorm){$kat=trim((string)$n['nama_nomor']);break;}if($kat)mk75_upsert_by_number($pdo,$kid,$kat,$qty,$stats);}

        foreach($entriRows as $e){
            $kn=trim((string)($e['nama_kontingen']??''));$kat=trim((string)($e['nama_nomor']??''));if($kn===''||$kat==='')continue;
            $kid=$kontMap[mk75_norm($kn)]??0;$kelas=$classMap[mk75_norm($kat)]??0; if(!$kid||!$kelas){$stats['warning'][]="Lewati entri: $kn / $kat (kontingen/kelas tidak ditemukan)";continue;}
            $waza=[];for($w=1;$w<=6;$w++)$waza[]=$e['komposisi_'.$w]??null;
            for($i=1;$i<=4;$i++){
                $name=trim((string)($e['nama_atlet_'.$i]??''));if($name==='')continue;
                $key=mk75_norm($kn).'|'.mk75_norm($name);$aid=$athleteMap[$key]??mk75_get_atlet($pdo,$kid,$name,$stats);
                if(!$aid){$stats['warning'][]="Atlet tidak ditemukan untuk entri: $name ($kn)";continue;}
                mk75_upsert_by_name($pdo,$kid,$aid,$kat,$kelas,$waza,$stats);
                mk75_upsert_pendaftaran_atlet($pdo,$kid,$aid,$kelas,$kat,$stats);
            }
        }
        $pdo->commit();
        $stats['xlsx']=basename($xlsx); $stats['peserta_rows']=count($pesertaRows); $stats['nomor_rows']=count($nomorRows); $stats['entri_rows']=count($entriRows);
        return $stats;
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    finally{
        if(is_dir($tmp)){
            $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmp,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
            foreach($it as $f){$f->isDir()?@rmdir($f->getPathname()):@unlink($f->getPathname());}@rmdir($tmp);
        }
    }
}
}
