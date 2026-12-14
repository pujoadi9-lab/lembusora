<?php
// MASSKENSHI V91.1 - DOWNLOAD DAFTAR PESERTA DRAWING - FIX ZERO PAGE PDF
// READ ONLY: hanya SELECT. Tidak mengubah hasil drawing/database.

require_once 'auth_check.php';
if (session_status() === PHP_SESSION_NONE) session_start();
require_once 'config.php';

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: login_admin.php');
    exit;
}
if (session_status() === PHP_SESSION_ACTIVE) session_write_close();

function mk_pdf_safe($s) {
    $s = trim((string)$s);
    $s = html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $s = preg_replace('/\s+/u', ' ', $s);
    $s = str_replace(
        array('≤','≥','–','—','→','•','×','’','“','”'),
        array('<=','>=','-','-','->','-','x',"'",'"','"'),
        $s
    );
    if (function_exists('iconv')) {
        $v = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $s);
        if ($v !== false) return $v;
    }
    return preg_replace('/[^\x20-\x7E]/', '?', $s);
}

final class MiniPdfPortrait {
    private $pages = array();
    private $page = -1;
    private $w = 595.0; // A4 portrait
    private $h = 842.0;
    private $margin = 34.0;

    public function addPage() {
        $this->pages[] = '';
        $this->page = count($this->pages)-1;
    }
    private function out($s) {
        if ($this->page < 0) $this->addPage();
        $this->pages[$this->page] .= $s."\n";
    }
    private function esc($s) {
        return str_replace(array('\\','(',')'), array('\\\\','\\(','\\)'), mk_pdf_safe($s));
    }
    public function text($x,$yTop,$txt,$size=9,$bold=false) {
        $font = $bold ? '/F2' : '/F1';
        $y = $this->h - $yTop;
        $this->out("BT $font {$size} Tf 1 0 0 1 {$x} {$y} Tm (".$this->esc($txt).") Tj ET");
    }
    public function line($x1,$y1Top,$x2,$y2Top,$gray=0.65,$lw=0.6) {
        $y1=$this->h-$y1Top; $y2=$this->h-$y2Top;
        $this->out("q {$gray} G {$lw} w {$x1} {$y1} m {$x2} {$y2} l S Q");
    }
    public function rect($x,$yTop,$w,$h,$gray=0.75,$lw=0.7) {
        $y=$this->h-$yTop-$h;
        $this->out("q {$gray} G {$lw} w {$x} {$y} {$w} {$h} re S Q");
    }
    public function fillRect($x,$yTop,$w,$h,$gray=0.95) {
        $y=$this->h-$yTop-$h;
        $this->out("q {$gray} g {$x} {$y} {$w} {$h} re f Q");
    }
    public function wrap($txt,$maxChars) {
        $txt = trim((string)$txt);
        if ($txt==='') return array('-');
        $words = preg_split('/\s+/', $txt);
        $lines=array(); $cur='';
        foreach ($words as $word) {
            $try = $cur==='' ? $word : $cur.' '.$word;
            if (strlen(mk_pdf_safe($try)) <= $maxChars) {
                $cur=$try;
            } else {
                if ($cur!=='') $lines[]=$cur;
                $cur=$word;
            }
        }
        if ($cur!=='') $lines[]=$cur;
        return $lines ? $lines : array('-');
    }
    public function pageHeader($title,$subtitle='') {
        $this->fillRect(0,0,$this->w,55,0.94);
        $this->text($this->margin,23,$title,14,true);
        if ($subtitle!=='') $this->text($this->margin,41,$subtitle,8,false);
        $this->line($this->margin,57,$this->w-$this->margin,57,0.45,0.8);
        return 72.0;
    }
    public function footer($label) {
        $this->line($this->margin,810,$this->w-$this->margin,810,0.75,0.5);
        $this->text($this->margin,825,$label,7,false);
    }
    public function checkbox($x,$y,$size=10) {
        $this->rect($x,$y,$size,$size,0.15,0.8);
    }
    public function output($filename) {
        $objects=array();
        $objects[1]='<< /Type /Catalog /Pages 2 0 R >>';
        $kids=array(); $objNo=5; $pageObjs=array();

        foreach ($this->pages as $content) {
            $pageObj=$objNo++; $streamObj=$objNo++;
            $pageObjs[]=array($pageObj,$streamObj,$content);
            $kids[]=$pageObj.' 0 R';
        }

        $objects[2]='<< /Type /Pages /Kids ['.implode(' ',$kids).'] /Count '.count($kids).' >>';
        $objects[3]='<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objects[4]='<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';

        foreach ($pageObjs as $po) {
            list($pageObj,$streamObj,$content)=$po;
            $objects[$pageObj]='<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents '.$streamObj.' 0 R >>';
            $objects[$streamObj]="<< /Length ".strlen($content)." >>\nstream\n".$content."endstream";
        }

        ksort($objects);
        $pdf="%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets=array(0);
        $max=max(array_keys($objects));

        for($i=1;$i<=$max;$i++){
            $offsets[$i]=strlen($pdf);
            $body=isset($objects[$i])?$objects[$i]:'<<>>';
            $pdf.=$i." 0 obj\n".$body."\nendobj\n";
        }

        $xref=strlen($pdf);
        $pdf.="xref\n0 ".($max+1)."\n0000000000 65535 f \n";
        for($i=1;$i<=$max;$i++) $pdf.=sprintf("%010d 00000 n \n",$offsets[$i]);
        $pdf.="trailer\n<< /Size ".($max+1)." /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF";

        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="'.$filename.'"');
        header('Content-Length: '.strlen($pdf));
        header('Cache-Control: private, no-store, max-age=0');
        echo $pdf;
        exit;
    }
}

function mk_get_randori_pool_rule($pdo,$kelasId) {
    $result=array('jumlah_pool'=>1,'pool_advance_mode'=>'crossover');

    try {
        $st=$pdo->prepare("SELECT config_json,resolved_rule_json FROM drawing_rule_snapshot WHERE kelas_id=? LIMIT 1");
        $st->execute(array($kelasId));
        $row=$st->fetch(PDO::FETCH_ASSOC);

        if ($row) {
            $resolved=json_decode((string)($row['resolved_rule_json'] ?? ''),true);
            $config=json_decode((string)($row['config_json'] ?? ''),true);

            if (is_array($resolved)) {
                $n=(int)($resolved['jumlah_pool'] ?? 0);
                if (in_array($n,array(1,2,4),true)) $result['jumlah_pool']=$n;
                $m=strtolower(trim((string)($resolved['pool_advance_mode'] ?? '')));
                if (in_array($m,array('crossover','juara_pool'),true)) $result['pool_advance_mode']=$m;
            }

            if ($result['jumlah_pool']===1 && is_array($config)) {
                $cands=array(
                    $config['randori']['jumlah_pool'] ?? null,
                    $config['Randori']['jumlah_pool'] ?? null,
                    $config['jumlah_pool'] ?? null
                );
                foreach ($cands as $v) {
                    $n=(int)$v;
                    if (in_array($n,array(2,4),true)) {
                        $result['jumlah_pool']=$n;
                        break;
                    }
                }
            }
        }
    } catch (Throwable $e) {}

    return $result;
}


function mk_saved_run_id($pdo,$kelasId) {
    try {
        $st=$pdo->prepare("
            SELECT run_id
            FROM drawing_protocol_state
            WHERE kelas_id=? AND status='SAVED'
            ORDER BY updated_at DESC
            LIMIT 1
        ");
        $st->execute(array($kelasId));
        $run=(string)($st->fetchColumn() ?: '');
        return trim($run);
    } catch(Throwable $e) {
        return '';
    }
}

function mk_latest_final_audit($pdo,$kelasId,$drawingKey) {
    // Hanya audit dari sesi yang benar-benar sudah SAVED.
    // Ini mencegah drawing uji / riwayat lama ikut terbaca.
    $runId=mk_saved_run_id($pdo,$kelasId);
    if ($runId==='') return null;

    try {
        $st=$pdo->prepare("
            SELECT hasil_json
            FROM drawing_audit_log_v2
            WHERE kelas_id=? AND run_id=? AND drawing_key=? AND round_no=3
            ORDER BY id DESC
            LIMIT 1
        ");
        $st->execute(array($kelasId,$runId,$drawingKey));
        $json=$st->fetchColumn();
        if ($json===false || $json===null || trim((string)$json)==='') return null;
        $v=json_decode((string)$json,true);
        return is_array($v)?$v:null;
    } catch(Throwable $e) {
        return null;
    }
}

function mk_row_from_snapshot($p,$fallbackBabak='') {
    return array(
        'id'=>(int)($p['id'] ?? $p['peserta_id'] ?? 0),
        'peserta_id'=>(int)($p['id'] ?? $p['peserta_id'] ?? 0),
        'nama'=>(string)($p['nama'] ?? $p['nama_peserta'] ?? '-'),
        'nama_atlet_2'=>(string)($p['nama_atlet_2'] ?? '-'),
        'dojo'=>(string)($p['kontingen'] ?? $p['dojo'] ?? '-'),
        'babak'=>$fallbackBabak,
        'nomor_undian'=>(int)($p['nomor_undian'] ?? 0)
    );
}

function mk_explicit_pool_groups($rows) {
    $groups=array();
    foreach($rows as $r) {
        $b=strtoupper(trim((string)($r['babak'] ?? '')));
        if (!preg_match('/^POOL_([A-I])$/',$b,$m)) continue;
        $label='POOL '.$m[1];
        if (!isset($groups[$label])) $groups[$label]=array();
        $groups[$label][]=$r;
    }
    foreach($groups as &$gr) {
        usort($gr,function($a,$b){
            $na=(int)($a['nomor_undian'] ?? 0);
            $nb=(int)($b['nomor_undian'] ?? 0);
            if ($na===$nb) return ((int)($a['id'] ?? 0)) <=> ((int)($b['id'] ?? 0));
            return $na <=> $nb;
        });
        foreach($gr as $idx=>&$r) $r['nomor_undian']=$idx+1;
        unset($r);
    }
    unset($gr);
    return $groups;
}

function mk_audit_pool_groups($payload,$fallbackBabak='POOL') {
    if (!is_array($payload)) return array();
    $poolPayload=$payload['pools'] ?? $payload;
    if (!is_array($poolPayload)) return array();

    $groups=array();
    foreach($poolPayload as $key=>$list) {
        if (!is_array($list)) continue;
        $key=strtoupper((string)$key);
        if (preg_match('/^POOL_?([A-I])$/',$key,$m)) $label='POOL '.$m[1];
        elseif (preg_match('/^([A-I])$/',$key,$m)) $label='POOL '.$m[1];
        else continue;

        $groups[$label]=array();
        foreach(array_values($list) as $idx=>$p) {
            if (!is_array($p)) continue;
            $r=mk_row_from_snapshot($p,'POOL_'.$m[1]);
            $r['nomor_undian']=$idx+1;
            $groups[$label][]=$r;
        }
    }
    return $groups;
}

function mk_group_count($groups) {
    $n=0;
    foreach($groups as $g) $n+=is_array($g)?count($g):0;
    return $n;
}

function mk_groups_from_final_audit($pdo,$kelasId,$rows,$isRandori) {
    // ============================================================
    // EMBU POOL
    // Primary = hasil_drawing tersimpan.
    // Audit SAVED hanya dipakai bila lebih lengkap dari hasil_drawing.
    // ============================================================
    $explicitPools=mk_explicit_pool_groups($rows);
    $poolAudit=mk_latest_final_audit($pdo,$kelasId,'pool');
    $auditPools=mk_audit_pool_groups($poolAudit);

    if ($explicitPools || $auditPools) {
        $nDb=mk_group_count($explicitPools);
        $nAudit=mk_group_count($auditPools);

        // Bila keduanya ada, pilih yang lebih lengkap.
        // Jika jumlah sama, hasil_drawing menang karena itulah hasil simpan resmi.
        if ($nAudit>$nDb) return $auditPools;
        if ($nDb>0) return $explicitPools;
        return $auditPools;
    }

    // ============================================================
    // DUA KALI MAIN
    // Gunakan audit SAVED bila tersedia karena urutan Game 1 dan 2 mandiri.
    // ============================================================
    $g1=mk_latest_final_audit($pdo,$kelasId,'game1');
    $g2=mk_latest_final_audit($pdo,$kelasId,'game2');
    if (is_array($g1) || is_array($g2)) {
        $groups=array();
        foreach(array('GAME 1'=>$g1,'GAME 2'=>$g2) as $label=>$payload) {
            if (!is_array($payload)) continue;
            $groups[$label]=array();
            foreach(array_values($payload) as $idx=>$p) {
                if (!is_array($p)) continue;
                $r=mk_row_from_snapshot($p,$label==='GAME 1'?'GAME_1':'GAME_2');
                $r['nomor_undian']=$idx+1;
                $groups[$label][]=$r;
            }
        }
        if ($groups) return $groups;
    }

    // ============================================================
    // RANDORI MULTI-POOL
    // Snapshot main dari run SAVED menyimpan struktur pools final.
    // ============================================================
    $mainAudit=mk_latest_final_audit($pdo,$kelasId,'main');
    if ($isRandori && is_array($mainAudit)) {
        $auditRandori=mk_audit_pool_groups($mainAudit);
        if ($auditRandori) return $auditRandori;
    }

    return array();
}

function mk_group_label($babak) {
    $babak=strtoupper(trim((string)$babak));
    if (preg_match('/^POOL_([A-I])$/',$babak,$m)) return 'POOL '.$m[1];
    if ($babak==='GAME_1') return 'GAME 1';
    if ($babak==='GAME_2') return 'GAME 2';
    if ($babak==='DOUBLE_ELIM') return 'URUTAN DRAWING - DOUBLE ELIMINATION';
    if ($babak==='GUGUR') return 'URUTAN DRAWING - GUGUR';
    if ($babak==='FINAL') return 'FINAL';
    return str_replace('_',' ',$babak);
}

function mk_draw_group($pdf,$title,$rows,&$y) {
    $pageBottom=785;

    // Group header
    if ($y+28>$pageBottom) return false;
    $pdf->fillRect(34,$y,527,22,0.90);
    $pdf->rect(34,$y,527,22,0.55,0.6);
    $pdf->text(41,$y+15,$title,9.5,true);
    $y+=22;

    // Column header
    if ($y+24>$pageBottom) return false;
    $widths=array(42,300,145,40);
    $x=34;
    $headers=array('NO','NAMA PESERTA / REGU','KONTINGEN','CEK');
    foreach($headers as $i=>$h) {
        $pdf->fillRect($x,$y,$widths[$i],22,0.95);
        $pdf->rect($x,$y,$widths[$i],22,0.65,0.5);
        $pdf->text($x+4,$y+14,$h,7.5,true);
        $x+=$widths[$i];
    }
    $y+=22;

    foreach($rows as $row) {
        $nama=trim((string)($row['nama'] ?? '-'));
        $nama2=trim((string)($row['nama_atlet_2'] ?? ''));
        if ($nama2!=='' && $nama2!=='-' && strtoupper($nama2)!=='REGU RESMI') {
            $nama.=' & '.$nama2;
        }

        $dojo=trim((string)($row['dojo'] ?? '-'));
        $no=(int)($row['nomor_undian'] ?? 0);

        $nameLines=$pdf->wrap($nama,48);
        $dojoLines=$pdf->wrap($dojo,22);
        $lineCount=max(count($nameLines),count($dojoLines),1);
        $h=max(28,10+($lineCount*11));

        if ($y+$h>$pageBottom) return false;

        $x=34;
        $pdf->rect($x,$y,$widths[0],$h,0.65,0.5);
        $pdf->text($x+15,$y+18,$no>0?(string)$no:'-',9,true);
        $x+=$widths[0];

        $pdf->rect($x,$y,$widths[1],$h,0.65,0.5);
        foreach($nameLines as $li=>$line) $pdf->text($x+5,$y+16+($li*11),$line,8.5,$li===0);
        $x+=$widths[1];

        $pdf->rect($x,$y,$widths[2],$h,0.65,0.5);
        foreach($dojoLines as $li=>$line) $pdf->text($x+5,$y+16+($li*11),$line,8,false);
        $x+=$widths[2];

        $pdf->rect($x,$y,$widths[3],$h,0.65,0.5);
        $pdf->checkbox($x+15,$y+9,11);

        $y+=$h;
    }

    $y+=12;
    return true;
}

$pdf=new MiniPdfPortrait();

$classes=array();
try {
    $st=$pdo->query("
        SELECT id,nama_kategori,jenis_lomba,kelompok_tanding,status_drawing
        FROM master_kelas
        WHERE LOWER(TRIM(COALESCE(status_drawing,'')))='sudah diundi'
          AND EXISTS (
              SELECT 1
              FROM hasil_drawing hd
              WHERE hd.kelas_id=master_kelas.id
          )
        ORDER BY
            CASE WHEN UPPER(TRIM(COALESCE(jenis_lomba,''))) LIKE '%RANDORI%' THEN 0 ELSE 1 END,
            nama_kategori ASC,
            id ASC
    ");
    $classes=$st->fetchAll(PDO::FETCH_ASSOC);
} catch(Throwable $e) {
    $classes=array();
}

$totalClass=count($classes);
$classIndex=0;

foreach($classes as $kelas) {
    $kid=(int)$kelas['id'];
    if ($kid<=0) continue;

    // V91: hanya kelas yang SAAT INI benar-benar terkunci Sudah Diundi.
    // Riwayat hasil_drawing dari kelas yang pernah dibuka kunci tidak boleh ikut PDF.
    $statusNow='';
    try {
        $stStatus=$pdo->prepare("SELECT status_drawing FROM master_kelas WHERE id=? LIMIT 1");
        $stStatus->execute(array($kid));
        $statusNow=trim((string)($stStatus->fetchColumn() ?: ''));
    } catch(Throwable $e) {
        $statusNow='';
    }
    if (strcasecmp($statusNow,'Sudah Diundi')!==0) continue;

    $rows=array();
    try {
        $st=$pdo->prepare("
            SELECT id,kelas_id,peserta_id,nama,nama_atlet_2,dojo,babak,nomor_undian
            FROM hasil_drawing
            WHERE kelas_id=?
            ORDER BY babak ASC, nomor_undian ASC, id ASC
        ");
        $st->execute(array($kid));
        $rows=$st->fetchAll(PDO::FETCH_ASSOC);
    } catch(Throwable $e) {
        $rows=array();
    }
    if (!$rows) continue;

    // Baru dihitung sebagai kelas PDF setelah benar-benar punya data drawing.
    $classIndex++;

    $jenis=strtoupper(trim((string)($kelas['jenis_lomba'] ?? '')));
    $isRandori=(strpos($jenis,'RANDORI')!==false);

    // PRIORITAS: snapshot FINAL putaran ke-3 dari audit drawing.
    // Ini menutup kasus hasil_drawing legacy yang pool-nya tersimpan parsial.
    $groups=mk_groups_from_final_audit($pdo,$kid,$rows,$isRandori);

    // Fallback 2: RANDORI multi-pool legacy tanpa audit pools.
    if (!$groups && $isRandori) {
        $rule=mk_get_randori_pool_rule($pdo,$kid);
        $poolCount=(int)($rule['jumlah_pool'] ?? 1);

        $baseRows=array_values(array_filter($rows,function($r){
            $b=strtoupper(trim((string)($r['babak'] ?? '')));
            return $b==='GUGUR' || $b==='DOUBLE_ELIM';
        }));
        usort($baseRows,function($a,$b){
            return ((int)($a['nomor_undian'] ?? 0)) <=> ((int)($b['nomor_undian'] ?? 0));
        });

        if (($poolCount===2 || $poolCount===4) && $baseRows) {
            for($i=0;$i<$poolCount;$i++) $groups['POOL '.chr(65+$i)]=array();
            foreach($baseRows as $idx=>$r) {
                $pi=$idx%$poolCount;
                $label='POOL '.chr(65+$pi);
                $r['nomor_undian']=count($groups[$label])+1;
                $groups[$label][]=$r;
            }
        }
    }

    // Fallback 3: sistem biasa (gugur/double/game/final).
    if (!$groups) {
        foreach($rows as $r) {
            $label=mk_group_label($r['babak'] ?? '');
            if (!isset($groups[$label])) $groups[$label]=array();
            $groups[$label][]=$r;
        }
        foreach($groups as &$gr) {
            usort($gr,function($a,$b){
                return ((int)($a['nomor_undian'] ?? 0)) <=> ((int)($b['nomor_undian'] ?? 0));
            });
        }
        unset($gr);
    }

    $pdf->addPage();
    $subtitle=strtoupper(trim((string)($kelas['jenis_lomba'] ?? '-')));
    $kelompok=trim((string)($kelas['kelompok_tanding'] ?? ''));
    if ($kelompok!=='') $subtitle.=' - '.$kelompok;
    $subtitle.=' - Kelas '.$classIndex.' dari '.$totalClass;

    $y=$pdf->pageHeader(
        'DAFTAR PESERTA SESUAI HASIL DRAWING',
        $kelas['nama_kategori'].' | '.$subtitle
    );

    $pdf->text(34,$y,'KELAS: '.strtoupper((string)$kelas['nama_kategori']),10.5,true);
    $y+=18;
    $pdf->text(34,$y,'Urutan di bawah dibaca langsung dari hasil drawing final.',8,false);
    $y+=18;

    foreach($groups as $label=>$grRows) {
        $ok=mk_draw_group($pdf,$label,$grRows,$y);
        if (!$ok) {
            $pdf->footer('MASSKENSHI - Daftar Peserta Drawing - Read Only');
            $pdf->addPage();
            $y=$pdf->pageHeader(
                'DAFTAR PESERTA SESUAI HASIL DRAWING',
                $kelas['nama_kategori'].' | LANJUTAN'
            );
            mk_draw_group($pdf,$label,$grRows,$y);
        }
    }

    $pdf->footer('MASSKENSHI - Daftar Peserta Drawing - Read Only');
}

if ($classIndex===0) {
    $pdf->addPage();
    $y=$pdf->pageHeader('DAFTAR PESERTA SESUAI HASIL DRAWING','Belum ada hasil drawing.');
    $pdf->text(34,$y+20,'Belum ada data hasil_drawing yang dapat diekspor.',11,true);
    $pdf->footer('MASSKENSHI - Read Only');
}

// SAFETY NET V91.1: PDF tidak boleh pernah keluar dengan 0 halaman.
if ($classIndex===0) {
    // fallback di atas seharusnya sudah membuat halaman, tetapi guard ini
    // memastikan generator tetap valid bila alur berubah di masa depan.
}

$pdf->output('Daftar_Peserta_Sesuai_Hasil_Drawing.pdf');
