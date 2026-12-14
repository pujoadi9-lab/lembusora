<?php
// PDF ALL CLASSES V8 - MASSKENSHI - V58/V82.1 PARTICIPANT SOURCE / READ ONLY
// Bagan PDF mengikuti struktur dan pasangan pertandingan pada drawing_bagan.php.
// FIX utama: Single Elimination memakai pasangan first-half vs second-half seperti halaman Drawing.
// Pool mendukung POOL_A s.d. POOL_I sesuai hasil_drawing.
// Read-only: tidak melakukan INSERT/UPDATE/DELETE.

require_once 'auth_check.php';
if (session_status() === PHP_SESSION_NONE) session_start();
require_once 'config.php';
if (is_file(__DIR__ . '/aturan_pool.php')) require_once __DIR__ . '/aturan_pool.php';
if (is_file(__DIR__ . '/aturan_sistem_aktif.php')) require_once __DIR__ . '/aturan_sistem_aktif.php';

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: login_admin.php');
    exit;
}
if (session_status() === PHP_SESSION_ACTIVE) session_write_close();

function pdfSafe(string $s): string {
    $s = trim(preg_replace('/\s+/u', ' ', html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? $s);
    $s = str_replace(['≤','≥','–','—','→','•','×','’','“','”'], ['<=','>=','-','-','->','-','x',"'",'"','"'], $s);
    if (function_exists('iconv')) {
        $v = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $s);
        if ($v !== false) return $v;
    }
    return preg_replace('/[^\x20-\x7E]/', '?', $s) ?? $s;
}

final class MiniPdf {
    private array $pages = [];
    private int $page = -1;
    private float $w = 842.0; // A4 landscape
    private float $h = 595.0;
    private float $margin = 28.0;

    public function addPage(): void { $this->pages[] = ''; $this->page = count($this->pages)-1; }
    private function out(string $s): void { if ($this->page < 0) $this->addPage(); $this->pages[$this->page] .= $s . "\n"; }
    private function esc(string $s): string { return str_replace(['\\','(',')'], ['\\\\','\\(','\\)'], pdfSafe($s)); }
    public function pageWidth(): float { return $this->w; }
    public function pageHeight(): float { return $this->h; }
    public function text(float $x, float $yTop, string $txt, float $size=9, bool $bold=false): void {
        $font = $bold ? '/F2' : '/F1';
        $y = $this->h - $yTop;
        $this->out("BT $font {$size} Tf 1 0 0 1 {$x} {$y} Tm (".$this->esc($txt).") Tj ET");
    }
    public function textCenter(float $x,float $yTop,float $w,string $txt,float $size=9,bool $bold=false): void {
        $avg = max(1.0, $size * 0.50);
        $textWidth = strlen(pdfSafe($txt)) * $avg;
        $tx = $x + max(0.0, ($w - $textWidth) / 2.0);
        $this->text($tx, $yTop, $txt, $size, $bold);
    }
    public function line(float $x1,float $y1Top,float $x2,float $y2Top,float $gray=0.65,float $lw=0.6): void {
        $y1=$this->h-$y1Top; $y2=$this->h-$y2Top;
        $this->out("q {$gray} G {$lw} w {$x1} {$y1} m {$x2} {$y2} l S Q");
    }
    public function rect(float $x,float $yTop,float $w,float $h,float $gray=0.75,float $lw=0.7): void {
        $y=$this->h-$yTop-$h;
        $this->out("q {$gray} G {$lw} w {$x} {$y} {$w} {$h} re S Q");
    }
    public function fillRect(float $x,float $yTop,float $w,float $h,float $gray=0.95): void {
        $y=$this->h-$yTop-$h;
        $this->out("q {$gray} g {$x} {$y} {$w} {$h} re f Q");
    }
    public function wrap(string $txt, int $maxChars): array {
        $txt = trim($txt); if ($txt==='') return ['-'];
        $words=preg_split('/\s+/', $txt) ?: [];
        $lines=[]; $cur='';
        foreach ($words as $word) {
            $try=$cur===''?$word:$cur.' '.$word;
            if (strlen(pdfSafe($try)) <= $maxChars) $cur=$try;
            else { if ($cur!=='') $lines[]=$cur; $cur=$word; }
        }
        if ($cur!=='') $lines[]=$cur;
        return $lines ?: ['-'];
    }
    public function pageHeader(string $title, string $subtitle=''): float {
        $this->fillRect(0,0,$this->w,48,0.94);
        $this->text($this->margin,22,$title,15,true);
        if ($subtitle!=='') $this->text($this->margin,38,$subtitle,8,false);
        $this->line($this->margin,50,$this->w-$this->margin,50,0.45,0.8);
        return 64.0;
    }
    public function footer(string $label): void {
        $this->line($this->margin,566,$this->w-$this->margin,566,0.75,0.5);
        $this->text($this->margin,580,$label,7,false);
    }
    public function tableRowHeight(array $cells,array $widths,bool $header=false): float {
        $n=1;foreach($cells as $i=>$cell){$cw=$widths[$i]??80;$n=max($n,count($this->wrap((string)$cell,max(6,(int)(($cw-8)/5.2)))));}
        return max(25,10+$n*11);
    }
    public function tableRow(float $x,float $y,array $cells,array $widths,bool $header=false,float $h=24): void {
        $cx=$x;
        foreach ($cells as $i=>$cell) {
            $cw=$widths[$i] ?? 80;
            if ($header) $this->fillRect($cx,$y,$cw,$h,0.93);
            $this->rect($cx,$y,$cw,$h,0.72,0.45);
            $lines=$this->wrap((string)$cell,max(6,(int)(($cw-8)/5.2)));
            foreach($lines as $n=>$line)$this->text($cx+4,$y+13+$n*11,$line,$header?7.5:8,$header);
            $cx += $cw;
        }
    }
    public function output(string $filename): void {
        $objects=[];
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $kids=[]; $objNo=5;
        $pageObjs=[];
        foreach ($this->pages as $content) {
            $pageObj=$objNo++; $streamObj=$objNo++;
            $pageObjs[] = [$pageObj,$streamObj,$content];
            $kids[] = $pageObj.' 0 R';
        }
        $objects[2] = '<< /Type /Pages /Kids ['.implode(' ',$kids).'] /Count '.count($kids).' >>';
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        foreach ($pageObjs as [$pageObj,$streamObj,$content]) {
            $objects[$pageObj] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 842 595] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents '.$streamObj.' 0 R >>';
            $objects[$streamObj] = "<< /Length ".strlen($content)." >>\nstream\n".$content."endstream";
        }
        ksort($objects);
        $pdf="%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets=[0];
        $max=max(array_keys($objects));
        for ($i=1;$i<=$max;$i++) {
            $offsets[$i]=strlen($pdf);
            $body=$objects[$i] ?? '<<>>';
            $pdf.=$i." 0 obj\n".$body."\nendobj\n";
        }
        $xref=strlen($pdf);
        $pdf.="xref\n0 ".($max+1)."\n0000000000 65535 f \n";
        for ($i=1;$i<=$max;$i++) $pdf.=sprintf("%010d 00000 n \n",$offsets[$i]);
        $pdf.="trailer\n<< /Size ".($max+1)." /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF";
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="'.$filename.'"');
        header('Content-Length: '.strlen($pdf));
        header('Cache-Control: private, no-store, max-age=0');
        echo $pdf;
        exit;
    }
}

function mapSystemCode(string $text, string $jenis): string {
    $t=strtolower(trim($text));
    if (str_contains($t,'double')) return 'double_elim';
    if (str_contains($t,'gugur') || str_contains($t,'single')) return 'gugur';
    if (str_contains($t,'pool')) return 'pool';
    if (str_contains($t,'babak 1') || str_contains($t,'non pool') || str_contains($t,'2 kali')) return 'dua_kali';
    if (str_contains($t,'1 x main') || str_contains($t,'final langsung')) return 'final_langsung';
    return strtolower($jenis)==='randori' ? 'gugur' : 'pool';
}
function flagsForClass(array $k): array {
    $cat=strtolower(trim((string)$k['nama_kategori'].' '.(string)($k['kelompok_tanding']??'')));
    $jenis=strtolower(trim((string)$k['jenis_lomba']));
    return [
        'randori'=>$jenis==='randori',
        'tandoku'=>str_contains($cat,'tandoku')||str_contains($cat,'solo')||str_contains($cat,'perorangan'),
        'pair'=>str_contains($cat,'berpasangan')||str_contains($cat,'pair'),
        'team'=>str_contains($cat,'beregu')||str_contains($cat,'team')||str_contains($cat,'group'),
    ];
}
// V8: mirror the V58 participant resolver in Drawing V82.1.
// Primary IDs for pairs are pendaftaran_atlet.id, NOT pemetaan_by_name.id.
function baganNormV8(string $s): string {
    $s=strtoupper(trim($s));
    $s=str_replace(['≤','≥','–','—','−','_','/','\\','(',')','[',']','{','}',',','.',':',';'],[' <= ',' >= ','-','-','-',' ',' ',' ',' ',' ',' ',' ',' ',' ',' ',' ',' '],$s);
    return trim(preg_replace('/\s+/u',' ',$s)??$s);
}
function baganTypeV8(string $s): string {
    $n=baganNormV8($s);
    if(str_contains($n,'TANDOKU')||str_contains($n,'SOLO')||str_contains($n,'PERORANGAN'))return 'TANDOKU';
    if(str_contains($n,'BERPASANGAN')||str_contains($n,'PAIR'))return 'BERPASANGAN';
    if(str_contains($n,'BEREGU')||str_contains($n,'TEAM')||str_contains($n,'GROUP'))return 'BEREGU';
    return '';
}
function baganGenderV8(string $s): string {
    $n=baganNormV8($s);
    if(str_contains($n,'CAMPURAN')||str_contains($n,'MIX'))return 'CAMPURAN';
    if(str_contains($n,'PUTRI')||str_contains($n,'WOMEN')||str_contains($n,'FEMALE'))return 'PUTRI';
    if(str_contains($n,'PUTRA')||str_contains($n,'MEN')||str_contains($n,'MALE'))return 'PUTRA';
    return '';
}
function baganLevelV8(string $s): string {
    $n=baganNormV8($s);
    if(str_contains($n,'YUDANSHA')||preg_match('/\bDAN\b/u',$n))return 'YUDANSHA';
    if(str_contains($n,'KYUKENSHI')||str_contains($n,'KYU KENSHI')||preg_match('/\bKYU\b/u',$n)){
        preg_match_all('/\bKYU\s*([0-9]+)\b/u',$n,$m);
        if(!empty($m[1])){$nums=array_values(array_unique(array_map('intval',$m[1])));sort($nums);return 'KYU:'.implode(',',$nums);}
        return 'KYU';
    }return '';
}
function baganRandoriSignatureV8(string $s): string {
    $n=baganNormV8($s);if(!str_contains($n,'RANDORI'))return '';
    $g=baganGenderV8($n);if($g==='')return '';
    preg_match_all('/\d+(?:[.,]\d+)?/u',$n,$m);$nums=[];
    foreach($m[0]??[] as $v){$num=(float)str_replace(',','.',$v);if($num>0&&$num<200)$nums[(string)$num]=$num;}
    $nums=array_values($nums);sort($nums,SORT_NUMERIC);
    if(count($nums)>=2){$shape='RANGE';$key=[reset($nums),end($nums)];}
    elseif(count($nums)===1){$shape=(str_contains($n,'<=')||str_contains($n,'< =')||str_contains($n,'MAKS')||str_contains($n,'SAMPAI'))?'LE':((str_contains($n,'>')||str_contains($n,'DI ATAS')||str_contains($n,'PLUS'))?'GT':'ONE');$key=$nums;}
    else return '';
    return $g.'|'.$shape.'|'.implode('-',array_map(static fn($x)=>rtrim(rtrim(number_format((float)$x,2,'.',''),'0'),'.'),$key));
}
function baganEquivalentV8(string $cat,string $group,string $other,string $jenis,bool $registration): bool {
    $a=baganNormV8($cat);$b=baganNormV8($other);if($b===''||($registration&&$a===''))return false;if($a===$b)return true;
    if(strtoupper(trim($jenis))==='RANDORI'){
        if(!$registration)return false;
        $sa=baganRandoriSignatureV8($cat);$sb=baganRandoriSignatureV8($other);if($sa===''||$sb==='')return false;if($sa===$sb)return true;
        $pa=explode('|',$sa);$pb=explode('|',$sb);return count($pa)===3&&count($pb)===3&&$pa[0]===$pb[0]&&$pa[2]===$pb[2]&&($pa[1]==='ONE'||$pb[1]==='ONE');
    }
    $ta=baganTypeV8($a.' '.baganNormV8($group));$tb=baganTypeV8($b);
    if($ta!==''&&$tb!==''&&$ta!==$tb)return false;
    $ga=baganGenderV8($a.' '.baganNormV8($group));$gb=baganGenderV8($b);
    if($ga!==''&&$gb!==''&&$ga!==$gb)return false;
    $la=baganLevelV8($a);$lb=baganLevelV8($b);
    if($la!==''&&$lb!==''){
        if($la==='YUDANSHA'||$lb==='YUDANSHA'){if($la!==$lb)return false;}
        elseif(str_starts_with($la,'KYU:')&&str_starts_with($lb,'KYU:')&&$la!==$lb)return false;
    }
    return $ta!==''&&$tb===$ta;
}
function baganFilterRowsV8(array $rows,array $k,bool $registration): array {
    $out=[];$seen=[];$kid=(int)$k['id'];$cat=(string)$k['nama_kategori'];$group=(string)($k['kelompok_tanding']??'');$jenis=(string)$k['jenis_lomba'];
    foreach($rows as $r){
        $aid=(int)($r['atlet_id']??0);if($aid<=0||isset($seen[$aid]))continue;
        $other=trim((string)($r['kategori_tanding']??''));
        if(!(($kid>0&&(int)($r['kelas_id']??0)===$kid)||($other!==''&&strcasecmp(trim($cat),$other)===0)||baganEquivalentV8($cat,$group,$other,$jenis,$registration)))continue;
        if(strcasecmp(trim($jenis),'Randori')===0&&strcasecmp(trim((string)($r['status_timbang']??'')),'Lulus')!==0)continue;
        $seen[$aid]=true;$out[]=$r;
    }return $out;
}
function baganRosterV8(array $raw,array $f): array {
    $out=[];$groups=[];
    foreach($raw as $r){
        $aid=(int)$r['atlet_id'];$tid=(int)($r['kontingen_id']??0);$dojo=trim((string)($r['nama_kontingen']??'-'));
        if($f['randori']||$f['tandoku']||(!$f['pair']&&!$f['team'])){
            $out[]=['id'=>$aid,'nama'=>(string)$r['nama_lengkap'],'dojo'=>$dojo,'nomor_undian'=>0,'nama_atlet_2'=>'-','anggota_regu'=>''];
        }else{$key=$tid>0?'ID'.$tid:'N'.strtoupper($dojo);$groups[$key][]=$r;}
    }
    foreach($groups as $rows){
        if($f['pair']){
            for($i=0;$i<count($rows);$i+=2){$a=$rows[$i];$b=$rows[$i+1]??null;
                $out[]=['id'=>(int)($a['mapping_id']??$a['atlet_id']),'nama'=>(string)$a['nama_lengkap'],'nama_atlet_2'=>(string)($b['nama_lengkap']??'(Belum Lengkap / 1 Orang)'),'dojo'=>(string)($a['nama_kontingen']??'-'),'nomor_undian'=>0,'anggota_regu'=>''];
            }
        }elseif($f['team']){
            $tid=(int)($rows[0]['kontingen_id']??0);$dojo=trim((string)($rows[0]['nama_kontingen']??'-'));
            $out[]=['id'=>$tid>0?$tid:(int)end($rows)['mapping_id'],'nama'=>$dojo,'dojo'=>$dojo,'nomor_undian'=>0,'nama_atlet_2'=>'Regu Resmi','anggota_regu'=>implode(', ',array_column($rows,'nama_lengkap'))];
        }
    }return $out;
}
function fetchParticipants(PDO $pdo,array $k,array $saved): array {
    // Cache raw rows once per export. SQL ordering matches Drawing V82.1.
    static $registration=null,$mapping=null;
    if($registration===null){
        try{$registration=$pdo->query("SELECT pa.id AS mapping_id,COALESCE(pa.kelas_id,0) AS kelas_id,COALESCE(pa.nama_kategori,'') AS kategori_tanding,pa.atlet_id,a.kontingen_id,a.nama_lengkap,COALESCE(a.status_timbang,'') AS status_timbang,k.nama_kontingen FROM pendaftaran_atlet pa JOIN atlet a ON a.id=pa.atlet_id LEFT JOIN kontingen k ON k.id=a.kontingen_id WHERE pa.atlet_id IS NOT NULL AND pa.atlet_id>0 ORDER BY k.nama_kontingen ASC,a.nama_lengkap ASC,pa.id ASC")->fetchAll(PDO::FETCH_ASSOC)?:[];}catch(Throwable $e){$registration=[];error_log('[Bagan V8] pendaftaran_atlet: '.$e->getMessage());}
    }
    $raw=baganFilterRowsV8($registration,$k,true);
    if($raw)return baganRosterV8($raw,flagsForClass($k));
    // Fallback only when primary has no eligible rows. Never merge ID namespaces.
    if($mapping===null){
        try{$mapping=$pdo->query("SELECT pbn.id AS mapping_id,COALESCE(pbn.kelas_id,0) AS kelas_id,COALESCE(pbn.kategori_tanding,'') AS kategori_tanding,pbn.atlet_id,COALESCE(NULLIF(pbn.kontingen_id,0),a.kontingen_id) AS kontingen_id,a.nama_lengkap,COALESCE(a.status_timbang,'') AS status_timbang,k.nama_kontingen FROM pemetaan_by_name pbn JOIN atlet a ON a.id=pbn.atlet_id LEFT JOIN kontingen k ON k.id=COALESCE(NULLIF(pbn.kontingen_id,0),a.kontingen_id) WHERE pbn.atlet_id IS NOT NULL AND pbn.atlet_id>0 ORDER BY k.nama_kontingen ASC,pbn.id ASC")->fetchAll(PDO::FETCH_ASSOC)?:[];}
        catch(Throwable $e){try{$mapping=$pdo->query("SELECT pbn.id AS mapping_id,0 AS kelas_id,COALESCE(pbn.kategori_tanding,'') AS kategori_tanding,pbn.atlet_id,a.kontingen_id,a.nama_lengkap,COALESCE(a.status_timbang,'') AS status_timbang,k.nama_kontingen FROM pemetaan_by_name pbn JOIN atlet a ON a.id=pbn.atlet_id LEFT JOIN kontingen k ON k.id=a.kontingen_id WHERE pbn.atlet_id IS NOT NULL AND pbn.atlet_id>0 ORDER BY k.nama_kontingen ASC,pbn.id ASC")->fetchAll(PDO::FETCH_ASSOC)?:[];}catch(Throwable $e2){$mapping=[];error_log('[Bagan V8] pemetaan_by_name: '.$e2->getMessage());}}
    }
    return baganRosterV8(baganFilterRowsV8($mapping,$k,false),flagsForClass($k));
}
function participantLabel(array $p,array $flags): string {
    if (!empty($p['_unresolved']) || !empty($p['_slot_fallback'])) return (string)$p['nama'];
    if ($flags['pair']) return trim((string)($p['nama']??'-')).' & '.trim((string)($p['nama_atlet_2']??'-'));
    if ($flags['team']) return trim((string)($p['anggota_regu']??'')) ?: trim((string)($p['nama']??'-'));
    return trim((string)($p['nama']??'-'));
}
function savedRows(PDO $pdo,int $kid): array {
    $st=$pdo->prepare("SELECT id,peserta_id,nomor_undian,babak FROM hasil_drawing WHERE kelas_id=? ORDER BY nomor_undian ASC,id ASC");
    $st->execute([$kid]); $rows=$st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    foreach($rows as &$r) $r['babak']=preg_replace('/[\s-]+/','_',strtoupper(trim((string)($r['babak']??''))));unset($r);
    return $rows;
}
function orderedParticipants(array $participants,array $saved,?string $babak=null,array $slots=[]): array {
    $map=[];foreach($participants as $p)$map[(string)$p['id']]=$p;
    $out=[];$seen=[];
    foreach($saved as $r){
        if($babak!==null && $r['babak']!==$babak)continue;
        $id=(string)($r['peserta_id']??'');
        // Jangan deduplikasi satu babak: setiap baris undian wajib ditampilkan untuk audit.
        if($babak===null && isset($seen[$id]))continue;
        $p=$map[$id]??['id'=>$id,'nama'=>'[ID '.$id.' - identitas belum terpetakan]','dojo'=>'PERLU VERIFIKASI','nama_atlet_2'=>'','anggota_regu'=>'','_unresolved'=>true];
        $p['id']=$id;$p['nomor_undian']=(int)($r['nomor_undian']??0);$out[]=$p;$seen[$id]=true;
    }
    // Tidak memasukkan peserta yang belum ada di drawing resmi.
    return $out;
}
function inferSystem(array $k,array $saved): string {
    $babaks=array_map(fn($r)=>(string)($r['babak']??''),$saved);
    if(in_array('ROUND_ROBIN_3',$babaks,true))return 'round_robin_3';
    if(in_array('DOUBLE_ELIM',$babaks,true))return 'double_elim';
    if(in_array('GUGUR',$babaks,true))return 'gugur';
    foreach($babaks as $b) if(preg_match('/^POOL_[A-Z]$/',$b))return 'pool';
    if(in_array('GAME_1',$babaks,true)||in_array('GAME_2',$babaks,true))return 'dua_kali';
    if(in_array('FINAL_LANGSUNG',$babaks,true)||in_array('FINAL',$babaks,true))return 'final_langsung';
    return mapSystemCode((string)($k['sistem_pertandingan']??''),(string)($k['jenis_lomba']??''));
}

// V4 RANDORI MULTI-POOL — mengikuti engine V60 drawing_bagan.php.
// Penting: hasil_drawing Randori multi-pool tetap ber-babak GUGUR/DOUBLE_ELIM.
// Pool dibentuk ulang dari URUTAN DRAWING + jumlah_pool snapshot aturan,
// dengan distribusi round-robin A-B-C-D-A-B-C-D.
function randoriPoolRule(PDO $pdo,int $kid,int $jumlahPeserta): array {
    $rule=['jumlah_pool'=>1,'pool_advance_mode'=>'crossover','sumber'=>'fallback']; $hasPool=false; $hasMode=false;

    // 1) Snapshot saat drawing adalah sumber utama.
    try {
        $st=$pdo->prepare("SELECT config_json,resolved_rule_json FROM drawing_rule_snapshot WHERE kelas_id=? LIMIT 1");
        $st->execute([$kid]);
        $row=$st->fetch(PDO::FETCH_ASSOC);
        if($row){
            $cfg=json_decode((string)($row['config_json']??''),true);
            $res=json_decode((string)($row['resolved_rule_json']??''),true);

            if(is_array($res)){
                $n=(int)($res['jumlah_pool']??0);
                if(in_array($n,[1,2,4],true)){$rule['jumlah_pool']=$n;$rule['sumber']='snapshot_resolved';$hasPool=true;}
                $m=strtolower(trim((string)($res['pool_advance_mode']??'')));
                if(in_array($m,['crossover','juara_pool'],true)){$rule['pool_advance_mode']=$m;$hasMode=true;}
            }
            if(is_array($cfg)){
                // Bentuk config dapat berbeda antar versi; cek beberapa lokasi yang lazim.
                $cands=[
                    $cfg['randori']['jumlah_pool']??null,
                    $cfg['Randori']['jumlah_pool']??null,
                    $cfg['jumlah_pool']??null
                ];
                if(!$hasPool){
                    foreach($cands as $v){$n=(int)$v;if(in_array($n,[2,4],true)){$rule['jumlah_pool']=$n;$rule['sumber']='snapshot_config';$hasPool=true;break;}}
                }
                $m=strtolower(trim((string)(
                    $cfg['randori']['pool_advance_mode']
                    ?? $cfg['Randori']['pool_advance_mode']
                    ?? $cfg['pool_advance_mode']
                    ?? ''
                )));
                if(!$hasMode && in_array($m,['crossover','juara_pool'],true)){$rule['pool_advance_mode']=$m;$hasMode=true;}
            }
        }
    } catch(Throwable $e){}

    // 2) Bila snapshot lama tidak menyimpan jumlah_pool, pakai resolver aturan aktif existing.
    if(!$hasPool && function_exists('mkLoadAturanAktif') && function_exists('mkAturanPool')){
        try{
            $cfg=mkLoadAturanAktif($pdo);
            $r=mkAturanPool('Randori',$jumlahPeserta,$cfg);
            $n=(int)($r['jumlah_pool']??0);
            if(in_array($n,[1,2,4],true)){
                $rule['jumlah_pool']=$n;
                $rule['sumber']='aturan_pool';
            }
            $m=strtolower(trim((string)($r['pool_advance_mode']??'')));
            if(!$hasMode && in_array($m,['crossover','juara_pool'],true)){$rule['pool_advance_mode']=$m;$hasMode=true;}
        }catch(Throwable $e){}
    }

    return $rule;
}

function splitRandoriPools(array $ordered,int $jumlahPool): array {
    $jumlahPool=in_array($jumlahPool,[2,4],true)?$jumlahPool:1;
    $pools=[];
    for($i=0;$i<$jumlahPool;$i++)$pools[chr(65+$i)]=[];
    foreach(array_values($ordered) as $i=>$p){
        $label=chr(65+($i%$jumlahPool));
        $pools[$label][]=$p;
    }
    return $pools;
}

// Bangun bracket satu Pool persis prinsip v60BuildPoolBracket:
// slot R1 = separuh pertama vs separuh kedua, ID G-x global terus berjalan.
function buildRandoriPoolBracket(array $peserta,array $flags,array $gm,int &$game,string $label): array {
    $jumlah=count($peserta);
    $size=2; while($size<max(2,$jumlah))$size*=2;
    $names=array_map(fn($p)=>participantLabel($p,$flags),$peserta);
    while(count($names)<$size)$names[]='BYE';

    $rounds=[]; $games=[]; $current=[];
    $firstCount=(int)($size/2);
    $r1=[];
    for($i=0;$i<$firstCount;$i++){
        $id=$game++;
        $a=$names[$i]??'BYE';
        $b=$names[$i+$firstCount]??'BYE';
        [$a,$b]=gamePair($gm,$id,$a,$b);
        $games[$id]=[$a,$b];
        $r1[]=$id;
        $current[]=$id;
    }
    $rounds[]=$r1;

    while(count($current)>1){
        $prev=$current; $current=[]; $rr=[];
        for($i=0;$i<count($prev);$i+=2){
            $id=$game++;
            $ga=$prev[$i]??null; $gb=$prev[$i+1]??null;
            $fa=$ga!==null?'Pemenang G-'.$ga:'BYE';
            $fb=$gb!==null?'Pemenang G-'.$gb:'BYE';
            [$a,$b]=gamePair($gm,$id,$fa,$fb);
            $games[$id]=[$a,$b];
            $rr[]=$id; $current[]=$id;
        }
        $rounds[]=$rr;
    }

    $finalGame=$current[0]??($rounds[0][0]??null);
    return [
        'label'=>$label,
        'rounds'=>$rounds,
        'games'=>$games,
        'final_game'=>$finalGame,
        'winner'=>$finalGame?'Pemenang G-'.$finalGame:'BYE',
        'runner_up'=>$finalGame?'Kalah G-'.$finalGame:'BYE',
        'jumlah'=>$jumlah
    ];
}

function buildRandoriFinalStage(array $poolResult,string $mode,string $system,array $gm,int &$game): array {
    // Gunakan mode snapshot, sesuai scheduler V117.

    $games=[];$rounds=[];
    $add=function(string $a,string $b) use (&$game,&$games,$gm): int {
        $id=$game++;
        [$aa,$bb]=gamePair($gm,$id,$a,$b);
        $games[$id]=[$aa,$bb];
        return $id;
    };

    if(count($poolResult)===2 && isset($poolResult['A'],$poolResult['B'])){
        if($mode==='juara_pool'){
            $gf=$add($poolResult['A']['winner'],$poolResult['B']['winner']);
            $rounds=[[$gf]];
        }else{
            $sf1=$add($poolResult['A']['winner'],$poolResult['B']['runner_up']); // A1 vs B2
            $sf2=$add($poolResult['B']['winner'],$poolResult['A']['runner_up']); // B1 vs A2
            $gf=$add('Pemenang G-'.$sf1,'Pemenang G-'.$sf2);
            $rounds=[[$sf1,$sf2],[$gf]];
        }
    } elseif(count($poolResult)===4 && isset($poolResult['A'],$poolResult['B'],$poolResult['C'],$poolResult['D'])){
        if($mode==='juara_pool'){
            $sf1=$add($poolResult['A']['winner'],$poolResult['D']['winner']); // A1 vs D1
            $sf2=$add($poolResult['B']['winner'],$poolResult['C']['winner']); // B1 vs C1
            $gf=$add('Pemenang G-'.$sf1,'Pemenang G-'.$sf2);
            $rounds=[[$sf1,$sf2],[$gf]];
        }else{
            $q1=$add($poolResult['A']['winner'],$poolResult['D']['runner_up']); // A1 vs D2
            $q2=$add($poolResult['B']['winner'],$poolResult['C']['runner_up']); // B1 vs C2
            $q3=$add($poolResult['C']['winner'],$poolResult['B']['runner_up']); // C1 vs B2
            $q4=$add($poolResult['D']['winner'],$poolResult['A']['runner_up']); // D1 vs A2
            $sf1=$add('Pemenang G-'.$q1,'Pemenang G-'.$q2);
            $sf2=$add('Pemenang G-'.$q3,'Pemenang G-'.$q4);
            $gf=$add('Pemenang G-'.$sf1,'Pemenang G-'.$sf2);
            $rounds=[[$q1,$q2,$q3,$q4],[$sf1,$sf2],[$gf]];
        }
    }
    return ['rounds'=>$rounds,'games'=>$games,'mode'=>$mode];
}


function gameMap(PDO $pdo,int $kid): array {
    $out=[];
    try {
        $st=$pdo->prepare("SELECT * FROM rundown_detail WHERE master_kelas_id=? ORDER BY id DESC");
        $st->execute([$kid]);
        foreach($st->fetchAll(PDO::FETCH_ASSOC) as $r){ if(!preg_match('/\\bG-?\\s*(\\d+)\\b/i',(string)$r['keterangan_partai'],$m))continue; $g=(int)$m[1]; if(!isset($out[$g]))$out[$g]=$r; }
    } catch(Throwable $e){}
    return $out;
}
function scoreMap(PDO $pdo,int $kid): array {
    $out=[]; try{$st=$pdo->prepare("SELECT match_id,skor_merah,skor_putih FROM log_skor_bagan WHERE kelas_id=?");$st->execute([$kid]);foreach($st->fetchAll(PDO::FETCH_ASSOC) as $r){if(preg_match('/G-?(\\d+)/i',(string)$r['match_id'],$m))$out[(int)$m[1]]=[$r['skor_merah'],$r['skor_putih']];}}catch(Throwable $e){} return $out;
}
function gamePair(array $gm,int $g,string $fallbackR,string $fallbackB): array {
    $r=$gm[$g]??[]; $a=trim((string)($r['atlet_merah']??''));$b=trim((string)($r['atlet_putih']??'')); return [$a!=='' && $a!=='-'?$a:$fallbackR,$b!=='' && $b!=='-'?$b:$fallbackB];
}
function labelSystem(string $s): string { return match($s){'double_elim'=>'Double Elimination','gugur'=>'Single Elimination','pool'=>'Pool','dua_kali'=>'2 Kali Main','round_robin_3'=>'1/2 Kompetisi','final_langsung'=>'Final Langsung',default=>strtoupper($s)}; }

function bracketBox(MiniPdf $pdf,float $x,float $y,float $w,float $h,string $game,string $p1,string $p2,string $score1='',string $score2=''): array {
    $pdf->rect($x,$y,$w,$h,0.38,0.75);
    $mid = $y + ($h / 2.0);
    $pdf->line($x,$mid,$x+$w,$mid,0.78,0.35);
    // Satu label game saja di atas box agar tidak terlihat dobel.
    $pdf->text($x+1,$y-4,$game,6.4,true);
    $max = max(10, (int)(($w - 24) / 4.7));
    $l1 = $pdf->wrap($p1,$max)[0] ?? '-';
    $l2 = $pdf->wrap($p2,$max)[0] ?? '-';
    $pdf->text($x+5,$y+14,$l1,6.6,false);
    $pdf->text($x+5,$y+32,$l2,6.6,false);
    if ($score1 !== '') $pdf->text($x+$w-22,$y+14,$score1,6.2,true);
    if ($score2 !== '') $pdf->text($x+$w-22,$y+32,$score2,6.2,true);
    return ['x'=>$x,'y'=>$y,'w'=>$w,'h'=>$h,'mid'=>$mid];
}

function connectBracket(MiniPdf $pdf,array $fromA,array $fromB,array $to,float $gray=0.55): void {
    $x1 = $fromA['x'] + $fromA['w'];
    $y1 = $fromA['mid'];
    $x2 = $fromB['x'] + $fromB['w'];
    $y2 = $fromB['mid'];
    $joinX = min($to['x'] - 10, max($x1, $x2) + 12);
    $toX = $to['x'];
    $toY = $to['mid'];
    $pdf->line($x1,$y1,$joinX,$y1,$gray,0.7);
    $pdf->line($x2,$y2,$joinX,$y2,$gray,0.7);
    $pdf->line($joinX,min($y1,$y2),$joinX,max($y1,$y2),$gray,0.7);
    $pdf->line($joinX,$toY,$toX,$toY,$gray,0.7);
}

function renderDoubleElimReference(MiniPdf $pdf,string $title,string $sub,array $defs,array $scores): void {
    $pdf->addPage();
    $yTop = $pdf->pageHeader($title,$sub.' - BAGAN DOUBLE ELIMINATION');

    // Section titles dibuat jauh dari box agar tidak menabrak isi.
    $pdf->text(22,$yTop-3,'WINNER BRACKET',9.5,true);
    $pdf->text(22,350,'LOSER BRACKET',9.5,true);

    $bw = 124; $bh = 38;
    $xW1=18;  $xW2=190; $xW3=362; $xW4=540; $xW5=675;

    // ----- WINNER BRACKET -----
    $wPos = [
        1=>[$xW1,86],  2=>[$xW1,151],
        3=>[$xW1,236], 4=>[$xW1,301],
        7=>[$xW2,118], 8=>[$xW2,268],
        11=>[$xW3,193],
        14=>[$xW4,313],
        15=>[$xW5,313],
    ];
    $wBoxes=[];
    foreach ([1,2,3,4,7,8,11,14,15] as $g) {
        [$x,$y]=$wPos[$g];
        $sc=$scores[$g]??['',''];
        $wBoxes[$g]=bracketBox($pdf,$x,$y,$bw,$bh,'G-'.$g,$defs[$g][1],$defs[$g][2],(string)$sc[0],(string)$sc[1]);
    }

    $pdf->text($xW1,74,'ROUND 1',7.2,true);
    $pdf->text($xW2,106,'SEMI FINAL',7.2,true);
    $pdf->text($xW3,181,'WINNER FINAL',7.2,true);
    $pdf->text($xW4,301,'GRAND FINAL',7.2,true);
    $pdf->text($xW5,301,'JIKA PERLU',7.2,true);

    connectBracket($pdf,$wBoxes[1],$wBoxes[2],$wBoxes[7],0.46);
    connectBracket($pdf,$wBoxes[3],$wBoxes[4],$wBoxes[8],0.46);
    connectBracket($pdf,$wBoxes[7],$wBoxes[8],$wBoxes[11],0.46);

    // ----- LOSER BRACKET -----
    // Kolom loser sedikit lebih rapat agar G-13 bisa naik mendekati G-14.
    $lbw=110;
    $xL1=18; $xL2=150; $xL3=282; $xL4=414;
    $lPos=[
        5=>[$xL1,390], 6=>[$xL1,480],
        9=>[$xL2,410], 10=>[$xL2,500],
        12=>[$xL3,455],
        13=>[$xL4,455],
    ];
    $lBoxes=[];
    foreach ([5,6,9,10,12,13] as $g) {
        [$x,$y]=$lPos[$g];
        $sc=$scores[$g]??['',''];
        $lBoxes[$g]=bracketBox($pdf,$x,$y,$lbw,$bh,'G-'.$g,$defs[$g][1],$defs[$g][2],(string)$sc[0],(string)$sc[1]);
    }

    $pdf->text($xL1,378,'LB ROUND 1',7.2,true);
    $pdf->text($xL2,398,'LB ROUND 2',7.2,true);
    $pdf->text($xL3,443,'LB ROUND 3',7.2,true);
    $pdf->text($xL4,443,'LOSER FINAL',7.2,true);

    // G5 -> G9
    $join=$lBoxes[9]['x']-10;
    $pdf->line($lBoxes[5]['x']+$lBoxes[5]['w'],$lBoxes[5]['mid'],$join,$lBoxes[5]['mid'],0.46,0.75);
    $pdf->line($join,$lBoxes[5]['mid'],$join,$lBoxes[9]['mid'],0.46,0.75);
    $pdf->line($join,$lBoxes[9]['mid'],$lBoxes[9]['x'],$lBoxes[9]['mid'],0.46,0.75);

    // G6 -> G10
    $join=$lBoxes[10]['x']-10;
    $pdf->line($lBoxes[6]['x']+$lBoxes[6]['w'],$lBoxes[6]['mid'],$join,$lBoxes[6]['mid'],0.46,0.75);
    $pdf->line($join,$lBoxes[6]['mid'],$join,$lBoxes[10]['mid'],0.46,0.75);
    $pdf->line($join,$lBoxes[10]['mid'],$lBoxes[10]['x'],$lBoxes[10]['mid'],0.46,0.75);

    // G9 + G10 -> G12
    connectBracket($pdf,$lBoxes[9],$lBoxes[10],$lBoxes[12],0.46);

    // G12 -> G13. Sumber lain (Loser G-11) sudah tertulis di box G13,
    // sehingga tidak perlu catatan kecil tambahan yang membuat bagan penuh.
    $pdf->line($lBoxes[12]['x']+$lBoxes[12]['w'],$lBoxes[12]['mid'],$lBoxes[13]['x'],$lBoxes[13]['mid'],0.46,0.75);

    // ----- MERGE KE GRAND FINAL -----
    // G11 dan G13 bertemu pada satu garis vertikal sebelum G14.
    $mergeX=$wBoxes[14]['x']-14;
    $pdf->line($wBoxes[11]['x']+$wBoxes[11]['w'],$wBoxes[11]['mid'],$mergeX,$wBoxes[11]['mid'],0.40,0.85);
    $pdf->line($lBoxes[13]['x']+$lBoxes[13]['w'],$lBoxes[13]['mid'],$mergeX,$lBoxes[13]['mid'],0.40,0.85);
    $pdf->line($mergeX,$wBoxes[11]['mid'],$mergeX,$lBoxes[13]['mid'],0.40,0.85);
    $pdf->line($mergeX,$wBoxes[14]['mid'],$wBoxes[14]['x'],$wBoxes[14]['mid'],0.40,0.85);

    // G14 -> G15 -> Juara
    $pdf->line($wBoxes[14]['x']+$wBoxes[14]['w'],$wBoxes[14]['mid'],$wBoxes[15]['x'],$wBoxes[15]['mid'],0.40,0.85);
    $champX=$wBoxes[15]['x']+$wBoxes[15]['w']+10;
    $pdf->line($wBoxes[15]['x']+$wBoxes[15]['w'],$wBoxes[15]['mid'],$champX,$wBoxes[15]['mid'],0.40,0.85);
    $pdf->text($champX+4,$wBoxes[15]['mid']+2,'JUARA',7.2,true);

    $pdf->footer('MASSKENSHI - '.$title.' - Double Elimination');
}

function renderSingleElimReference(MiniPdf $pdf,string $title,string $sub,array $rounds,array $games,array $scores): void {
    $pdf->addPage();
    $yHeader=$pdf->pageHeader($title,$sub.' - MODEL BAGAN');
    $pdf->text(30,$yHeader-4,'SINGLE ELIMINATION',9,true);

    $roundCount=max(1,count($rounds));

    // V5 COMPACT SYMMETRIC BRACKET
    // Lebar kolom menyesuaikan jumlah ronde agar seluruh bagan tetap muat A4 landscape.
    if($roundCount<=3){ $boxW=170; $gapX=52; }
    elseif($roundCount===4){ $boxW=135; $gapX=38; }
    else { $boxW=108; $gapX=28; }

    $boxH=34;
    $x0=30;
    $topY=104;
    $bottomY=510;

    $boxes=[];
    $roundCenters=[];

    // ROUND 1: dibagi merata secara vertikal.
    $first=$rounds[0]??[];
    $nFirst=max(1,count($first));
    $usable=max(1,$bottomY-$topY-$boxH);

    if($nFirst===1){
        $centers=[($topY+$bottomY)/2];
    }else{
        $step=$usable/($nFirst-1);
        $centers=[];
        for($i=0;$i<$nFirst;$i++) $centers[]=$topY+($i*$step)+($boxH/2);
    }

    $roundCenters[0]=[];
    foreach($first as $idx=>$g){
        $roundCenters[0][$idx]=$centers[$idx]??(($topY+$bottomY)/2);
    }

    // Ronde berikutnya selalu tepat di midpoint dua feeder sebelumnya.
    for($ri=1;$ri<$roundCount;$ri++){
        $roundCenters[$ri]=[];
        $prev=$roundCenters[$ri-1]??[];
        foreach(($rounds[$ri]??[]) as $idx=>$g){
            $c1=$prev[$idx*2]??(($topY+$bottomY)/2);
            $c2=$prev[$idx*2+1]??$c1;
            $roundCenters[$ri][$idx]=($c1+$c2)/2;
        }
    }

    // Header ronde: gunakan nama tahap pertandingan yang lebih natural.
    for($ri=0;$ri<$roundCount;$ri++){
        $x=$x0+$ri*($boxW+$gapX);
        $matchCount=count($rounds[$ri]??[]);
        if($ri===$roundCount-1){
            $roundTitle='FINAL';
        } elseif($matchCount===2){
            $roundTitle='SEMIFINAL';
        } elseif($matchCount===4 && $roundCount>=4){
            $roundTitle='QUARTER FINAL';
        } else {
            $roundTitle='ROUND '.($ri+1);
        }
        $pdf->text($x,88,$roundTitle,8.2,true);
    }

    // Gambar seluruh box.
    foreach($rounds as $ri=>$arr){
        $x=$x0+$ri*($boxW+$gapX);
        foreach($arr as $idx=>$g){
            $center=$roundCenters[$ri][$idx]??(($topY+$bottomY)/2);
            $yPos=$center-($boxH/2);
            $pair=$games[$g]??['-','-'];
            $sc=$scores[$g]??['',''];
            $boxes[$g]=bracketBox(
                $pdf,$x,$yPos,$boxW,$boxH,'Game '.$g,
                (string)($pair[0]??'-'),
                (string)($pair[1]??'-'),
                (string)($sc[0]??''),
                (string)($sc[1]??'')
            );
        }
    }

    // Konektor: dari dua feeder ke midpoint box tujuan.
    for($ri=1;$ri<$roundCount;$ri++){
        $curr=$rounds[$ri]??[];
        $prev=$rounds[$ri-1]??[];
        foreach($curr as $idx=>$g){
            $a=$prev[$idx*2]??null;
            $b=$prev[$idx*2+1]??null;
            if($a!==null && $b!==null && isset($boxes[$a],$boxes[$b],$boxes[$g])){
                connectBracket($pdf,$boxes[$a],$boxes[$b],$boxes[$g],0.48);
            } elseif($a!==null && isset($boxes[$a],$boxes[$g])) {
                $x1=$boxes[$a]['x']+$boxes[$a]['w'];
                $y1=$boxes[$a]['mid'];
                $x2=$boxes[$g]['x'];
                $y2=$boxes[$g]['mid'];
                $midX=($x1+$x2)/2;
                $pdf->line($x1,$y1,$midX,$y1,0.48,0.7);
                $pdf->line($midX,$y1,$midX,$y2,0.48,0.7);
                $pdf->line($midX,$y2,$x2,$y2,0.48,0.7);
            }
        }
    }

    // Label juara dibuat dekat Final agar tidak menyisakan ruang kosong berlebihan.
    $lastRound=$rounds[$roundCount-1]??[];
    if($lastRound){
        $gf=$lastRound[0];
        if(isset($boxes[$gf])){
            $startX=$boxes[$gf]['x']+$boxes[$gf]['w'];
            $champX=min($pdf->pageWidth()-82,$startX+28);
            $pdf->line($startX,$boxes[$gf]['mid'],$champX,$boxes[$gf]['mid'],0.45,0.75);
            $pdf->text($champX+5,$boxes[$gf]['mid']+2,'JUARA',7.2,true);
        }
    }

    $pdf->footer('MASSKENSHI - '.$title.' - Bracket');
}

function renderRowsV6(MiniPdf $pdf,string $title,string $sub,string $groupName,array $rows,array $headers,array $widths): void {
    if(!$rows)return;
    $start=function(bool $continued=false)use($pdf,$title,$sub,$groupName,$headers,$widths){
        $pdf->addPage();$y=$pdf->pageHeader($title,$sub.' - '.$groupName.($continued?' (lanjutan)':''));
        $pdf->text(34,$y+4,$groupName.' | '.($continued?'Lanjutan':'Data drawing tersimpan'),10,true);$y+=14;
        $h=$pdf->tableRowHeight($headers,$widths,true);$pdf->tableRow(34,$y,$headers,$widths,true,$h);return $y+$h;
    };
    $y=$start();foreach($rows as $cells){$h=$pdf->tableRowHeight($cells,$widths);if($y+$h>558){$pdf->footer('MASSKENSHI - '.$groupName);$y=$start(true);}$pdf->tableRow(34,$y,$cells,$widths,false,$h);$y+=$h;}
    $pdf->footer('MASSKENSHI - '.$groupName);
}

$pdf=new MiniPdf();
try {
    $st=$pdo->query("SELECT * FROM master_kelas WHERE LOWER(TRIM(COALESCE(status_drawing,'')))='sudah diundi' ORDER BY CASE WHEN LOWER(TRIM(jenis_lomba))='randori' THEN 0 ELSE 1 END,nama_kategori ASC");
    $classes=$st->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch(Throwable $e){ $classes=[]; }

if(!$classes){
    $pdf->addPage(); $pdf->pageHeader('BAGAN PERTANDINGAN - SEMUA KELAS','Belum ada kelas dengan status Sudah Diundi.'); $pdf->text(40,100,'Belum ada hasil drawing resmi yang dapat diekspor.',12,true); $pdf->footer('MASSKENSHI - Read Only');
    $pdf->output('Bagan_Semua_Kelas.pdf');
}

$total=count($classes); $idx=0;
foreach($classes as $k){
    $idx++; $kid=(int)$k['id']; $flags=flagsForClass($k); $saved=savedRows($pdo,$kid); $participants=fetchParticipants($pdo,$k,$saved); $slots=[]; $system=inferSystem($k,$saved); $ordered=orderedParticipants($participants,$saved,null,$slots); $gm=gameMap($pdo,$kid); $scores=scoreMap($pdo,$kid);
    $title=(string)$k['nama_kategori']; $sub=strtoupper((string)$k['jenis_lomba']).' - '.labelSystem($system).' - Kelas '.$idx.' dari '.$total;


    $missing=[];foreach($ordered as $p)if(!empty($p['_unresolved']))$missing[]=[(string)$p['id'],(string)$p['nama'],'Periksa pemetaan peserta di kelas ini'];
    if($missing)renderRowsV6($pdf,$title,$sub,'PERLU VERIFIKASI IDENTITAS',$missing,['ID','Identitas','Keterangan'],[65,365,332]);
    if(!$saved){$pdf->addPage();$pdf->pageHeader($title,'PERLU VERIFIKASI: tidak ada baris hasil_drawing');$pdf->footer('MASSKENSHI - Read Only');continue;}
    if($system==='round_robin_3'){
        $p=orderedParticipants($participants,$saved,'ROUND_ROBIN_3');$rows=[];
        if(count($p)===3){foreach([[0,1],[0,2],[1,2]] as $i=>$pair){$a=$p[$pair[0]];$b=$p[$pair[1]];$rows[]=['G-'.($i+1),participantLabel($a,$flags).' / '.$a['dojo'],participantLabel($b,$flags).' / '.$b['dojo']];}}
        else{$rows[]=['PERIKSA','Jumlah peserta drawing: '.count($p),'Seharusnya 3 peserta'];}
        renderRowsV6($pdf,$title,$sub,'1/2 KOMPETISI',$rows,['Partai','Merah','Putih'],[80,341,341]);continue;
    }

    // V4: RANDORI MULTI-POOL harus ditangani SEBELUM cabang gugur/double biasa.
    // Sistem authoritative tetap GUGUR/DOUBLE_ELIM, tetapi struktur Drawing dapat 2/4 Pool.
    if($flags['randori']){
        $rpRule=randoriPoolRule($pdo,$kid,count($ordered));
        $rpCount=(int)($rpRule['jumlah_pool']??1);
        if(in_array($rpCount,[2,4],true)){
            $pools=splitRandoriPools($ordered,$rpCount);
            $game=1;
            $poolResult=[];

            foreach($pools as $pl=>$pp){
                $res=buildRandoriPoolBracket($pp,$flags,$gm,$game,$pl);
                $poolResult[$pl]=$res;
                $poolSub=$sub.' - RANDORI POOL '.$pl.' ('.$res['jumlah'].' peserta)';
                renderSingleElimReference(
                    $pdf,
                    $title.' - POOL '.$pl,
                    $poolSub,
                    $res['rounds'],
                    $res['games'],
                    $scores
                );
            }

            $final=buildRandoriFinalStage(
                $poolResult,
                (string)($rpRule['pool_advance_mode']??'crossover'),
                $system,
                $gm,
                $game
            );
            if(!empty($final['rounds'])){
                $modeLabel=($final['mode']==='juara_pool')
                    ? 'TANPA CROSSOVER - JUARA POOL SAJA'
                    : 'CROSSOVER ANTAR POOL';
                renderSingleElimReference(
                    $pdf,
                    $title.' - FINAL STAGE',
                    $sub.' - '.$rpCount.' POOL - '.$modeLabel,
                    $final['rounds'],
                    $final['games'],
                    $scores
                );
            }
            continue;
        }
    }

    if($flags['randori'] && $system==='double_elim'){
        while(count($ordered)<8)$ordered[]=['nama'=>'BYE','dojo'=>'','id'=>0,'nama_atlet_2'=>'','anggota_regu'=>''];
        $names=array_map(fn($p)=>participantLabel($p,$flags),$ordered);
        [$g1r,$g1b]=gamePair($gm,1,$names[0]??'BYE',$names[7]??'BYE');
        [$g2r,$g2b]=gamePair($gm,2,$names[3]??'BYE',$names[4]??'BYE');
        [$g3r,$g3b]=gamePair($gm,3,$names[2]??'BYE',$names[5]??'BYE');
        [$g4r,$g4b]=gamePair($gm,4,$names[1]??'BYE',$names[6]??'BYE');
        $defs=[
            1=>['R1',$g1r,$g1b],2=>['R1',$g2r,$g2b],3=>['R1',$g3r,$g3b],4=>['R1',$g4r,$g4b],
            5=>['LB R1','Kalah G-1','Kalah G-3'],6=>['LB R1','Kalah G-2','Kalah G-4'],7=>['SF','Pemenang G-1','Pemenang G-2'],8=>['SF','Pemenang G-3','Pemenang G-4'],
            9=>['LB R2','Kalah G-7','Pemenang G-5'],10=>['LB R2','Pemenang G-6','Kalah G-8'],11=>['WB FINAL','Pemenang G-7','Pemenang G-8'],12=>['LB R3','Pemenang G-9','Pemenang G-10'],13=>['LB FINAL','Pemenang G-12','Kalah G-11'],14=>['FINAL','Pemenang G-11','Pemenang G-13'],15=>['IF NECESSARY','Pemenang G-14','Kalah G-14']
        ];
        foreach(range(5,15) as $g){[$a,$b]=gamePair($gm,$g,$defs[$g][1],$defs[$g][2]);$defs[$g][1]=$a;$defs[$g][2]=$b;}
        renderDoubleElimReference($pdf,$title,$sub,$defs,$scores);
        continue;
    }

    if($flags['randori'] && $system==='gugur'){
        $n=max(2,count($ordered)); $size=1;while($size<$n)$size*=2; $r1=(int)($size/2); $games=[];
        $names=array_map(fn($p)=>participantLabel($p,$flags),$ordered); while(count($names)<$size)$names[]='BYE';

        // V3 MATCH DRAWING_BAGAN:
        // drawing_bagan.php mengisi seluruh p1 lebih dahulu dari separuh pertama
        // peserta, lalu seluruh p2 dari separuh kedua peserta. Jadi pasangan R1:
        // G-1 = urutan 1 vs (r1+1), G-2 = urutan 2 vs (r1+2), dst.
        // JANGAN dipasangkan berurutan 1-vs-2, 3-vs-4 karena hasil PDF akan
        // berbeda dari bagan Drawing di layar.
        for($i=0,$g=1;$g<=$r1;$g++,$i++){
            $a=$names[$i]??'BYE';
            $b=$names[$i+$r1]??'BYE';
            [$a,$b]=gamePair($gm,$g,$a,$b);
            $games[$g]=[$a,$b];
        }
        $gno=$r1+1; $prevStart=1;
        $roundCounts=[]; $c=$r1; while($c>=1){ $roundCounts[]=$c; $c=(int)($c/2); }
        for($round=1;$round<count($roundCounts);$round++){
            for($j=0;$j<$roundCounts[$round];$j++){
                [$a,$b]=gamePair($gm,$gno,'Pemenang G-'.($prevStart+$j*2),'Pemenang G-'.($prevStart+$j*2+1));
                $games[$gno]=[$a,$b]; $gno++;
            }
            $prevStart=$gno-$roundCounts[$round];
        }
        $rounds=[];$start=1;$cnt=$r1;while($cnt>=1){$arr=[];for($i=0;$i<$cnt;$i++)$arr[]=$start+$i;$rounds[]=$arr;$start+=$cnt;$cnt=(int)($cnt/2);} 
        renderSingleElimReference($pdf,$title,$sub,$rounds,$games,$scores);
        continue;
    }

    // Satu baris PDF untuk setiap baris drawing yang tersimpan, termasuk Final.
    $groups=[];$stageKeys=array_values(array_unique(array_column($saved,'babak')));
    usort($stageKeys,static function($a,$b){$rank=static function($x){if(preg_match('/^GAME_(\d+)$/',$x,$m))return (int)$m[1];if(preg_match('/^POOL_([A-Z])$/',$x,$m))return 10+ord($m[1])-65;if(in_array($x,['FINAL','FINAL_LANGSUNG'],true))return 100;return 80;};return ($rank($a)<=>$rank($b))?:strcmp($a,$b);});
    foreach($stageKeys as $stage){
        $rows=orderedParticipants($participants,$saved,$stage,$slots);$groupName=str_replace('_',' ',$stage)?:'BABAK BELUM DIISI';
        $cells=[];foreach($rows as $p){$cells[]=[(string)$p['nomor_undian'],participantLabel($p,$flags),(string)($p['dojo']??'-'),$groupName.(!empty($p['_slot_fallback'])?' / RUNDOWN*':'')];}
        renderRowsV6($pdf,$title,$sub,$groupName.' ('.count($rows).' peserta)'.(array_filter($rows,fn($p)=>!empty($p['_slot_fallback']))?' - *RUNDOWN: cocokkan identitas dengan drawing':''),$cells,['No Tampil','Peserta / Regu','Kontingen','Babak'],[52,330,230,150]);
    }

}

$pdf->output('Bagan_Semua_Kelas_'.date('Ymd_His').'.pdf');
