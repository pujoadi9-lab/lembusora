<?php
// download_jadwal_official_pdf.php
// PDF ALL COURT V1 - Download 1 PDF seluruh Court untuk Hari Official yang sudah dipublikasikan.
// READ ONLY: tidak melakukan INSERT/UPDATE/DELETE.

require_once __DIR__ . '/config.php';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

function pdfAscii(string $s): string {
    $s = str_replace(["\r", "\n", "\t"], ' ', $s);
    $s = str_replace(['≤','≥','–','—','−','•','→','←','“','”','‘','’','…'], ['<=','>=','-','-','-','-','->','<-','"','"',"'","'",'...'], $s);
    $s = preg_replace('/\s+/u', ' ', trim($s)) ?? trim($s);
    if (function_exists('iconv')) {
        $t = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $s);
        if ($t !== false) $s = $t;
    }
    return $s;
}

function pdfEsc(string $s): string {
    $s = pdfAscii($s);
    return str_replace(['\\','(',')'], ['\\\\','\\(','\\)'], $s);
}

function wrapPdf(string $text, int $maxChars): array {
    $text = pdfAscii($text);
    if ($text === '') return [''];
    $words = preg_split('/\s+/', $text) ?: [$text];
    $lines = []; $line = '';
    foreach ($words as $word) {
        if (strlen($word) > $maxChars) {
            if ($line !== '') { $lines[] = $line; $line = ''; }
            while (strlen($word) > $maxChars) {
                $lines[] = substr($word, 0, $maxChars);
                $word = substr($word, $maxChars);
            }
            $line = $word;
            continue;
        }
        $test = $line === '' ? $word : $line . ' ' . $word;
        if (strlen($test) <= $maxChars) $line = $test;
        else { if ($line !== '') $lines[] = $line; $line = $word; }
    }
    if ($line !== '') $lines[] = $line;
    return $lines ?: [''];
}

function pdfMm(float $mm): float { return $mm * 72.0 / 25.4; }

class SimpleSchedulePdf {
    private array $pages = [];
    private string $content = '';
    private float $pageW;
    private float $pageH;

    public function __construct() {
        // A4 landscape 297 x 210 mm
        $this->pageW = pdfMm(297);
        $this->pageH = pdfMm(210);
    }

    public function newPage(): void {
        if ($this->content !== '') $this->pages[] = $this->content;
        $this->content = '';
    }

    private function y(float $topMm): float { return $this->pageH - pdfMm($topMm); }

    public function text(float $xMm, float $topMm, string $text, float $size=8, bool $bold=false): void {
        $font = $bold ? '/F2' : '/F1';
        $x = pdfMm($xMm); $y = $this->y($topMm);
        $this->content .= sprintf("BT %s %.2f Tf %.2f %.2f Td (%s) Tj ET\n", $font, $size, $x, $y, pdfEsc($text));
    }

    public function line(float $x1, float $y1, float $x2, float $y2, float $width=0.2): void {
        $this->content .= sprintf("%.2f w %.2f %.2f m %.2f %.2f l S\n", pdfMm($width), pdfMm($x1), $this->y($y1), pdfMm($x2), $this->y($y2));
    }

    public function rect(float $x, float $y, float $w, float $h, float $width=0.2): void {
        // PDF rect origin is bottom-left
        $this->content .= sprintf("%.2f w %.2f %.2f %.2f %.2f re S\n", pdfMm($width), pdfMm($x), $this->y($y+$h), pdfMm($w), pdfMm($h));
    }

    public function output(string $filename): void {
        if ($this->content !== '') $this->pages[] = $this->content;
        if (!$this->pages) $this->pages[] = '';

        $objects = [];
        // 1 catalog, 2 pages, 3 font regular, 4 font bold, then page/content pairs.
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $kids = [];
        $objNo = 5;
        foreach ($this->pages as $i => $content) {
            $pageObj = $objNo++;
            $contentObj = $objNo++;
            $kids[] = $pageObj . ' 0 R';
            $objects[$pageObj] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 '.sprintf('%.2f',$this->pageW).' '.sprintf('%.2f',$this->pageH).'] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents '.$contentObj.' 0 R >>';
            $objects[$contentObj] = "<< /Length ".strlen($content)." >>\nstream\n".$content."endstream";
        }
        $objects[2] = '<< /Type /Pages /Kids ['.implode(' ', $kids).'] /Count '.count($kids).' >>';
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>';
        $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>';
        ksort($objects);

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [0 => 0];
        foreach ($objects as $n => $obj) {
            $offsets[$n] = strlen($pdf);
            $pdf .= $n." 0 obj\n".$obj."\nendobj\n";
        }
        $xref = strlen($pdf);
        $maxObj = max(array_keys($objects));
        $pdf .= "xref\n0 ".($maxObj+1)."\n";
        $pdf .= "0000000000 65535 f \n";
        for ($i=1; $i<=$maxObj; $i++) {
            $off = $offsets[$i] ?? 0;
            $pdf .= sprintf("%010d 00000 n \n", $off);
        }
        $pdf .= "trailer\n<< /Size ".($maxObj+1)." /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF";

        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="'.str_replace('"','',$filename).'"');
        header('Content-Length: '.strlen($pdf));
        echo $pdf;
        exit;
    }
}

function isByeMatchPdf($atletMerah, $atletPutih, $jenisLomba='', $namaKategori=''): bool {
    $m = strtoupper(trim((string)$atletMerah));
    $p = strtoupper(trim((string)$atletPutih));
    $jenis = strtolower(trim((string)$jenisLomba));
    $kategori = strtolower(trim((string)$namaKategori));
    if (strpos($m,'BYE') !== false || strpos($p,'BYE') !== false) return true;
    $isEmbu = strpos($jenis,'embu') !== false || strpos($kategori,'embu') !== false;
    if ($isEmbu) return ($m === '' || $m === '-');
    return ($m === '' || $m === '-' || $p === '' || $p === '-');
}

function isByeRowPdf(array $row): bool {
    if (isByeMatchPdf($row['atlet_merah']??'', $row['atlet_putih']??'', $row['jenis_lomba']??'', $row['nama_kategori']??'')) return true;
    $km = strtoupper(trim((string)($row['kontingen_merah']??'')));
    $kp = strtoupper(trim((string)($row['kontingen_putih']??'')));
    return strpos($km,'BYE') !== false || strpos($kp,'BYE') !== false;
}

function buildG15NotRequiredMapPdf(PDO $pdo, array $rows): array {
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
        $isRandori = strpos((string)($jenis[$kid]??''),'randori') !== false;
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

// Hari resmi yang sudah dipublikasikan.
$officialDay = 1;
try {
    $st=$pdo->prepare("SELECT setting_value FROM pengaturan_sistem WHERE setting_key='official_generated_day' LIMIT 1");
    $st->execute();
    $v=$st->fetchColumn();
    if ($v !== false && (int)$v > 0) $officialDay=max(1,(int)$v);
} catch (Throwable $e) {}

$jumlahCourt=4;
try {
    $jumlahCourt=max(1,(int)($pdo->query("SELECT jumlah_court FROM config_jadwal WHERE id=1 LIMIT 1")->fetchColumn() ?: 4));
} catch (Throwable $e) {}

// Ambil seluruh Court pada hari resmi.
$sql="SELECT rd.id,rd.court,rd.hari,rd.urutan,rd.master_kelas_id,
             COALESCE(mk.nama_kategori,'') AS nama_kategori,
             COALESCE(mk.jenis_lomba,'') AS jenis_lomba,
             rd.keterangan_partai,rd.atlet_merah,rd.atlet_putih,
             rd.kontingen_merah,rd.kontingen_putih,
             COALESCE(rd.durasi_menit,2) AS durasi_menit,
             rd.waktu_mulai_rencana,rd.waktu_selesai_rencana,
             COALESCE(ps.status,'queued') AS assignment_status
      FROM rundown_detail rd
      LEFT JOIN master_kelas mk ON mk.id=rd.master_kelas_id
      LEFT JOIN panitera_assignment_state ps ON ps.court_id=rd.court AND ps.rundown_id=rd.id
      WHERE rd.hari=?
      ORDER BY rd.court ASC,rd.urutan ASC,rd.id ASC";
try {
    $st=$pdo->prepare($sql); $st->execute([$officialDay]); $rows=$st->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $sql="SELECT rd.id,rd.court,rd.hari,rd.urutan,rd.master_kelas_id,
                 COALESCE(mk.nama_kategori,'') AS nama_kategori,
                 COALESCE(mk.jenis_lomba,'') AS jenis_lomba,
                 rd.keterangan_partai,rd.atlet_merah,rd.atlet_putih,
                 rd.kontingen_merah,rd.kontingen_putih,
                 COALESCE(rd.durasi_menit,2) AS durasi_menit,
                 rd.waktu_mulai_rencana,rd.waktu_selesai_rencana,
                 'queued' AS assignment_status
          FROM rundown_detail rd
          LEFT JOIN master_kelas mk ON mk.id=rd.master_kelas_id
          WHERE rd.hari=?
          ORDER BY rd.court ASC,rd.urutan ASC,rd.id ASC";
    $st=$pdo->prepare($sql); $st->execute([$officialDay]); $rows=$st->fetchAll(PDO::FETCH_ASSOC);
}

$g15NR=buildG15NotRequiredMapPdf($pdo,$rows);
$byCourt=[];
for($c=1;$c<=$jumlahCourt;$c++) $byCourt[$c]=[];
foreach($rows as $r){
    $c=max(1,(int)($r['court']??1));
    if(!isset($byCourt[$c])) $byCourt[$c]=[];
    if(isByeRowPdf($r)) continue;
    $byCourt[$c][]=$r;
}

// Tentukan BERTANDING / BERIKUTNYA per Court dari pending pertama dan kedua.
$positionState=[];
foreach($byCourt as $c=>$items){
    $pending=[];
    foreach($items as $r){
        $status=strtolower(trim((string)($r['assignment_status']??'queued')));
        $nr=preg_match('/\\bG-?\\s*15\\b/i',(string)($r['keterangan_partai']??'')) && !empty($g15NR[(int)($r['master_kelas_id']??0)]);
        if($status==='done'||$status==='skipped'||$nr) continue;
        $pending[]=(int)$r['id'];
    }
    if(isset($pending[0])) $positionState[$pending[0]]='BERTANDING';
    if(isset($pending[1])) $positionState[$pending[1]]='BERIKUTNYA';
}

$pdf=new SimpleSchedulePdf();
$ishomaStart='12:00'; $ishomaEnd='13:00';
$cols=[
    ['x'=>8,'w'=>12,'label'=>'Urut','chars'=>5],
    ['x'=>20,'w'=>28,'label'=>'Jam','chars'=>15],
    ['x'=>48,'w'=>66,'label'=>'Kategori','chars'=>42],
    ['x'=>114,'w'=>48,'label'=>'Partai','chars'=>28],
    ['x'=>162,'w'=>90,'label'=>'Peserta','chars'=>57],
    ['x'=>252,'w'=>37,'label'=>'Status','chars'=>20],
];

foreach($byCourt as $court=>$items){
    $pageStarted=false; $y=0; $ishomaShown=false;
    $newCourtPage=function() use (&$pdf,&$y,&$pageStarted,$officialDay,$court,$cols){
        $pdf->newPage(); $pageStarted=true; $y=12;
        $pdf->text(8,$y,'MASS KENSHI - JADWAL RESMI HARI '.$officialDay.' - COURT '.$court,13,true); $y+=7;
        $pdf->text(8,$y,'Semua data bersifat read-only / sesuai rundown Official saat PDF diunduh.',7,false); $y+=5;
        foreach($cols as $col){ $pdf->rect($col['x'],$y,$col['w'],7,0.25); $pdf->text($col['x']+1.5,$y+4.8,$col['label'],7.5,true); }
        $y+=7;
    };
    $newCourtPage();
    if(!$items){
        $pdf->text(10,$y+8,'Belum ada partai terjadwal pada Court ini.',9,false);
        continue;
    }
    foreach($items as $r){
        $jamMulai=substr(trim((string)($r['waktu_mulai_rencana']??'')),0,5);
        if(!$ishomaShown && $jamMulai!=='' && $jamMulai >= $ishomaEnd){
            $h=8;
            if($y+$h>198){ $newCourtPage(); }
            $pdf->rect(8,$y,281,$h,0.25);
            $pdf->text(10,$y+5.4,'ISHOMA / ISTIRAHAT 12:00 - 13:00',8,true);
            $y+=$h; $ishomaShown=true;
        }
        $merah=trim((string)($r['atlet_merah']??'-'));
        $putih=trim((string)($r['atlet_putih']??'-'));
        $km=trim((string)($r['kontingen_merah']??''));
        $kp=trim((string)($r['kontingen_putih']??''));
        if($km!==''&&$km!=='-'&&stripos($merah,'Pemenang G-')===false&&stripos($merah,'Kalah G-')===false&&stripos($merah,'BYE')===false&&strpos($merah,'('.$km.')')===false) $merah.=' ('.$km.')';
        if($kp!==''&&$kp!=='-'&&stripos($putih,'Pemenang G-')===false&&stripos($putih,'Kalah G-')===false&&stripos($putih,'BYE')===false&&strpos($putih,'('.$kp.')')===false) $putih.=' ('.$kp.')';
        $peserta=$merah.(($putih!==''&&$putih!=='-')?' VS '.$putih:'');
        $status=strtolower(trim((string)($r['assignment_status']??'queued')));
        $isNR=preg_match('/\\bG-?\\s*15\\b/i',(string)($r['keterangan_partai']??'')) && !empty($g15NR[(int)($r['master_kelas_id']??0)]);
        if($isNR) $statusTxt='TIDAK PERLU';
        elseif($status==='done') $statusTxt='SELESAI';
        elseif($status==='skipped') $statusTxt='DILEWATI';
        else $statusTxt=$positionState[(int)$r['id']]??'MENUNGGU';
        $jam=($jamMulai!==''?$jamMulai:'--:--').' - '.(substr(trim((string)($r['waktu_selesai_rencana']??'')),0,5)?:'--:--');
        $vals=[(string)($r['urutan']??''),$jam,(string)($r['nama_kategori']??''),(string)($r['keterangan_partai']??''),$peserta,$statusTxt];
        $wrapped=[]; $maxLines=1;
        foreach($cols as $i=>$col){ $wrapped[$i]=wrapPdf($vals[$i],$col['chars']); $maxLines=max($maxLines,count($wrapped[$i])); }
        $rowH=max(8,3.6*$maxLines+3);
        if($y+$rowH>198){ $newCourtPage(); }
        foreach($cols as $i=>$col){
            $pdf->rect($col['x'],$y,$col['w'],$rowH,0.18);
            foreach($wrapped[$i] as $li=>$line){ $pdf->text($col['x']+1.2,$y+4.2+$li*3.5,$line,6.7,$i===0||$i===5); }
        }
        $y+=$rowH;
    }
    if(!$ishomaShown){
        if($y+8>198) $newCourtPage();
        $pdf->rect(8,$y,281,8,0.25);
        $pdf->text(10,$y+5.4,'ISHOMA / ISTIRAHAT 12:00 - 13:00',8,true);
        $y+=8;
    }
}

$filename='Jadwal_Official_Hari_'.$officialDay.'_Semua_Court.pdf';
$pdf->output($filename);
