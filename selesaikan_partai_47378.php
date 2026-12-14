<?php
// MassKenshi emergency recovery: one known, already approved Embu match only.
// GET is read-only; POST changes only status and finished_at of the exact assignment.
function mk39Rows(PDO $pdo,string $sql,array $args=[]): array {
    $st=$pdo->prepare($sql);$st->execute($args);return $st->fetchAll(PDO::FETCH_ASSOC);
}
function mk39Norm($s): string {return strtoupper(trim(preg_replace('/\s+/u',' ',(string)$s)??(string)$s));}
function mk39NameMatches(array $x): bool {
    $name=mk39Norm(html_entity_decode((string)$x['atlet_merah'],ENT_QUOTES|ENT_HTML5,'UTF-8'));
    $kont=mk39Norm($x['kontingen_merah']??'');
    $want='UNIVERSITAS MULAWARMAN';
    $inline='';
    if(preg_match('/^(.*?)\s*\(([^()]*)\)$/u',$name,$m)){$name=trim($m[1]);$inline=trim($m[2]);}
    if(($kont!==''&&$kont!=='-'&&$kont!==$want)||($inline!==''&&$inline!==$want)||($kont!==$want&&$inline!==$want))return false;
    $names=preg_split('/\s*(?:&|\bDAN\b)\s*/u',$name,-1,PREG_SPLIT_NO_EMPTY);sort($names);
    return $names===['INDRIYANA SARI','NAURAH AZARINE'];
}
function mk39Check(array $r,array $scores,array $states): void {
    if(count($r)!==1)throw new RuntimeException('Rundown tidak ditemukan atau tidak unik.');
    $x=$r[0];
    if((int)$x['id']!==47378||(int)$x['court']!==2||(int)$x['master_kelas_id']!==104||(int)$x['urutan']!==39||mk39Norm($x['nama_kategori'])!=='EMBU BERPASANGAN KYU KENSHI PUTRI'||!mk39NameMatches($x)||!in_array(trim((string)$x['atlet_putih']),['','-'],true)||preg_match('/double|ganda/i',(string)$x['sistem_pertandingan']))throw new RuntimeException('Identitas partai berbeda. Tidak ada perubahan.');
    if(count($scores)!==1)throw new RuntimeException('Snapshot nilai sah tidak ditemukan atau tidak unik. Tidak boleh sahkan ulang.');
    $s=$scores[0];
    if((int)$s['court_id']!==2||(int)$s['peserta_id']!==47378||(int)$s['kelas_id']!==104||strtolower(trim((string)$s['sudut']))!=='merah'||!is_numeric($s['total_nilai'])||!is_finite((float)$s['total_nilai'])|| (float)$s['total_nilai']<0)throw new RuntimeException('Nilai sah / konteks tidak valid. Tidak ada perubahan.');
    if(count($states)!==1)throw new RuntimeException('Baris penugasan tidak ditemukan atau ganda.');
    $a=$states[0];
    if((int)$a['court_id']!==2||(int)$a['rundown_id']!==47378||!in_array(strtolower(trim((string)$a['status'])),['active','queued','done'],true))throw new RuntimeException('Status penugasan tidak valid.');
}
function mk39Snapshot(PDO $pdo,bool $lock=false): array {
    $suffix=$lock?' FOR UPDATE':'';
    $r=mk39Rows($pdo,'SELECT rd.id,rd.court,rd.master_kelas_id,rd.urutan,rd.atlet_merah,rd.atlet_putih,rd.kontingen_merah,rd.keterangan_partai,mk.nama_kategori,mk.sistem_pertandingan FROM rundown_detail rd JOIN master_kelas mk ON mk.id=rd.master_kelas_id WHERE rd.id=?'.$suffix,[47378]);
    if(mk39Rows($pdo,"SELECT 1 FROM hasil_drawing WHERE kelas_id=? AND UPPER(TRIM(COALESCE(babak,'')))='DOUBLE_ELIM' LIMIT 1".$suffix,[104]))throw new RuntimeException('Kelas Double Elimination tidak didukung.');
    $s=mk39Rows($pdo,'SELECT * FROM penilaian_embu_disahkan WHERE peserta_id=?'.$suffix,[47378]);
    $a=mk39Rows($pdo,'SELECT * FROM panitera_assignment_state WHERE rundown_id=?'.$suffix,[47378]);
    mk39Check($r,$s,$a);
    return ['rundown'=>$r,'scores'=>$s,'assignment'=>$a];
}
function mk39Fingerprint(array $v): string {return hash('sha256',serialize($v));}
function mk39h($s): string {return htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
if(session_status()===PHP_SESSION_NONE)session_start();
require_once __DIR__.'/config.php';
$admin=!empty($_SESSION['admin_logged_in']);
$panitera=!empty($_SESSION['panitera_logged_in'])&&isset($_SESSION['court'])&&(int)$_SESSION['court']===2;
if(!$admin&&!$panitera){http_response_code(403);exit('Login Admin atau Panitera Court B terlebih dahulu.');}
if(empty($_SESSION['mk39_47378_csrf']))$_SESSION['mk39_47378_csrf']=bin2hex(random_bytes(32));
$csrf=(string)$_SESSION['mk39_47378_csrf'];session_write_close();
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Content-Type: text/html; charset=UTF-8');
$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$err='';$ok='';$snapshot=null;
try {
    if($_SERVER['REQUEST_METHOD']==='POST'){
        if(!hash_equals($csrf,(string)($_POST['csrf']??''))||($_POST['confirm']??'')!=='yes')throw new RuntimeException('Konfirmasi/token belum valid.');
        // Refuse non-transactional status storage and any visible UPDATE trigger.
        $engine=mk39Rows($pdo,"SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='panitera_assignment_state'");
        if(count($engine)!==1||strtoupper((string)$engine[0]['ENGINE'])!=='INNODB')throw new RuntimeException('Tabel status tidak terverifikasi sebagai InnoDB.');
        if(mk39Rows($pdo,"SELECT TRIGGER_NAME FROM information_schema.TRIGGERS WHERE EVENT_OBJECT_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE='panitera_assignment_state' AND EVENT_MANIPULATION='UPDATE'"))throw new RuntimeException('Trigger UPDATE ditemukan; perlu telaah manual.');
        $pdo->beginTransaction();
        $before=mk39Snapshot($pdo,true);
        if(!hash_equals(mk39Fingerprint($before),(string)($_POST['fingerprint']??'')))throw new RuntimeException('Data berubah sejak pemeriksaan. Buka kembali halaman ini.');
        if(strtolower(trim((string)$before['assignment'][0]['status']))!=='done'||empty($before['assignment'][0]['finished_at'])){
            $st=$pdo->prepare("UPDATE panitera_assignment_state SET status='done',finished_at=COALESCE(finished_at,NOW()) WHERE court_id=? AND rundown_id=? AND status IN ('active','queued','done')");
            $st->execute([2,47378]);
        }
        $after=mk39Snapshot($pdo,true);
        if($after['scores']!==$before['scores']||$after['rundown']!==$before['rundown']||strtolower((string)$after['assignment'][0]['status'])!=='done'||empty($after['assignment'][0]['finished_at']))throw new RuntimeException('Verifikasi gagal; transaksi dibatalkan.');
        foreach($before['assignment'][0] as $col=>$value){if(!in_array($col,['status','finished_at','updated_at'],true)&&$after['assignment'][0][$col]!==$value)throw new RuntimeException('Kolom status lain berubah; dibatalkan.');}
        $pdo->commit();$ok='BERHASIL: Partai #39 berstatus DONE; nilai resmi '.number_format((float)$before['scores'][0]['total_nilai'],2,'.','').' dan identitas rundown tetap.';
    }
    $snapshot=mk39Snapshot($pdo);
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();$err=$e->getMessage();error_log('MassKenshi pemulihan 47378: '.$err);}
?>
<!doctype html><html lang="id"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Pemulihan Partai #39</title><style>body{background:#0f172a;color:#e2e8f0;font:16px system-ui;margin:24px}main{max-width:680px;margin:auto;background:#172337;padding:24px;border-radius:16px}h1{font-size:24px}a{color:#7dd3fc}button{background:#047857;color:white;border:0;border-radius:8px;padding:14px;font-weight:bold;cursor:pointer}input{width:20px;height:20px;vertical-align:middle}.ok{color:#86efac}.err{color:#fca5a5}.score{font-size:38px;font-weight:bold;color:#86efac}</style><main><h1>Pemulihan status Partai #39</h1><p>COURT B · ID 47378 · Kelas 104 · Pool A / Game 6<br>EMBU BERPASANGAN KYU KENSHI PUTRI<br>Indriyana Sari & Naurah Azarine (Universitas Mulawarman)</p>
<?php if($ok):?><p class="ok"><?=mk39h($ok)?></p><?php endif;?>
<?php if($err):?><p class="err"><?=mk39h($err)?></p><p>Jangan panggil ulang, reset, atau sahkan ulang nilai.</p><?php endif;?>
<?php if($snapshot):$state=$snapshot['assignment'][0];?><p>Nilai resmi terverifikasi:</p><div class="score"><?=mk39h(number_format((float)$snapshot['scores'][0]['total_nilai'],2,'.',''))?></div><p>Status database: <strong><?=mk39h(strtoupper((string)$state['status']))?></strong></p>
<?php if(strtolower((string)$state['status'])!=='done'||empty($state['finished_at'])):?><form method="post"><input type="hidden" name="csrf" value="<?=mk39h($csrf)?>"><input type="hidden" name="fingerprint" value="<?=mk39h(mk39Fingerprint($snapshot))?>"><p><label><input type="checkbox" name="confirm" value="yes" required> Backup sudah dibuat. Panitera memastikan partai #39 selesai dan nilai resmi yang ditampilkan sah; tidak ada proses penilaian/pengesahan yang masih berjalan.</label></p><button type="submit">SELESAIKAN PARTAI #39</button></form><?php else:?><p class="ok">Status DONE sudah tersimpan. Tidak perlu koreksi lagi.</p><?php endif;?><?php endif;?>
<p><a href="input_penilaian.php?court_id=2">Kembali ke Input Penilaian Court B</a></p><p>Halaman ini tidak memanggil peserta, tidak mengubah skor, tidak memublikasikan peringkat, dan tidak mengubah jadwal.</p></main></html>
