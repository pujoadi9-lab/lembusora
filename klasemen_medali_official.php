<?php
// MASS KENSHI — KLASEMEN MEDALI OFFICIAL V1 / Catatan V81.
// Akses PIN mengikuti portal existing; tidak membuat session Admin.
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/official_monitor_access.php';
header('Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405); header('Allow: GET'); exit('Metode tidak diizinkan.');
}
// Gate existing harus menghasilkan identitas kontingen. Jangan lanjut jika belum autentikasi.
if (trim((string)($mk_official_monitor_kontingen_nama ?? '')) === '') {
    http_response_code(403); exit('Akses PIN kontingen diperlukan.');
}
function mkMedalOfficialLogoV1(string $path): string {
    $path=str_replace('\\','/',trim($path));
    // Hanya aset gambar lokal di folder aplikasi; tidak expose path server atau URL eksternal.
    if ($path==='' || preg_match('~^(?:/|[a-z][a-z0-9+.-]*:)|[\x00-\x1f?#]~i',$path)) return '';
    $parts=explode('/',$path);
    if (in_array('..',$parts,true) || in_array('',$parts,true)) return '';
    $base=realpath(__DIR__); $full=realpath(__DIR__.'/'.$path);
    if (!$full || !$base || strpos($full,$base.DIRECTORY_SEPARATOR)!==0 || !is_file($full)) return '';
    if (!in_array(strtolower(pathinfo($full,PATHINFO_EXTENSION)),['png','jpg','jpeg','gif','webp','svg'],true)) return '';
    return implode('/',array_map('rawurlencode',$parts));
}
if (($_GET['data'] ?? '') === '1') {
    // Lepas lock sesi supaya polling tidak menghambat halaman Official lainnya.
    if (session_status()===PHP_SESSION_ACTIVE) session_write_close();
    header('Content-Type: application/json; charset=UTF-8');
    $bufferLevel=ob_get_level(); ob_start();
    $started=false;
    try {
        $source=__DIR__.'/catatan_pertandingan.php';
        $code=@file_get_contents($source);
        if ($code===false || strpos($code,'MK_CATATAN_KLASEMEN_OFFICIAL_V81')===false) {
            throw new RuntimeException('Catatan V81 belum terpasang.');
        }
        unset($code);
        // Jangan teruskan parameter tindakan Admin, download, trace, audit, atau POST.
        $_GET=[]; $_POST=[]; $_REQUEST=[];
        // Transaksi READ ONLY untuk kalkulasi; autentikasi PIN sudah selesai sebelum ini.
        // Fail closed bila server tidak mendukung mode read-only atau koneksi sedang bertransaksi.
        if ($pdo->inTransaction()) throw new RuntimeException('Koneksi sedang bertransaksi.');
        if ($pdo->exec('SET TRANSACTION READ ONLY')===false || !$pdo->beginTransaction()) {
            throw new RuntimeException('Tidak dapat memulai transaksi read-only.');
        }
        $started=true;
        define('MK_CATATAN_KLASEMEN_OFFICIAL_V81',true);
        $result=require $source;
        if (!$pdo->inTransaction()) throw new RuntimeException('Transaksi read-only terputus.');
        $pdo->rollBack(); $started=false;
        if (!is_array($result) || !isset($result['rows'],$result['totals']) || !is_array($result['rows'])) throw new RuntimeException('Format sumber klasemen tidak sesuai.');
        $rows=[]; $rank=0;
        foreach ($result['rows'] as $row) {
            $e=(int)$row['emas']; $p=(int)$row['perak']; $b=(int)$row['perunggu'];
            $rows[]=['no'=>++$rank,'nama'=>(string)$row['nama_kontingen'],'logo'=>mkMedalOfficialLogoV1((string)($row['logo_kontingen']??'')), 'emas'=>$e,'perak'=>$p,'perunggu'=>$b,'total'=>$e+$p+$b];
        }
        $payload=['status'=>'success','rows'=>$rows,'totals'=>$result['totals'], 'nama_kejuaraan'=>$result['nama_kejuaraan'], 'sementara'=>(bool)$result['sementara'], 'kelas_selesai'=>(int)$result['kelas_selesai'],'total_kelas'=>(int)$result['total_kelas'], 'updated_at'=>(new DateTimeImmutable('now',new DateTimeZone('Asia/Jakarta')))->format('d-m-Y H:i:s').' WIB'];
        $json=json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR);
        while(ob_get_level()>$bufferLevel) ob_end_clean();
        echo $json;
    } catch (Throwable $e) {
        if ($started && $pdo->inTransaction()) {try{$pdo->rollBack();}catch(Throwable $ignored){}}
        while(ob_get_level()>$bufferLevel) ob_end_clean();
        error_log('[Klasemen Official V1] '.$e->getMessage());
        http_response_code(503);
        echo json_encode(['status'=>'error','message'=>'Klasemen belum dapat dibaca. Pastikan Catatan V81 terpasang, lalu muat ulang.'],JSON_UNESCAPED_UNICODE);
    }
    exit;
}
function mkMedalOfficialH($v): string {return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
?>
<!doctype html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Klasemen Medali Official · MassKenshi</title>
<style>
:root{color-scheme:dark;--bg:#0f172a;--panel:#1b2638;--line:#334155;--muted:#94a3b8;--gold:#facc15;--silver:#cbd5e1;--bronze:#df943c}*{box-sizing:border-box}body{margin:0;background:var(--bg);color:#f8fafc;font:14px system-ui,-apple-system,Segoe UI,sans-serif}main{max-width:1360px;margin:auto;padding:24px}header,.panel{background:var(--panel);border:1px solid var(--line);border-radius:18px;padding:24px;margin-bottom:16px}.top{display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap}h1{font-size:clamp(22px,3vw,34px);margin:6px 0 8px;letter-spacing:-.03em}h2{font-size:17px;margin:0 0 12px;text-transform:uppercase}.muted{color:var(--muted)}.eyebrow{font-size:11px;letter-spacing:.16em;font-weight:800;color:#7dd3fc}.controls{display:flex;gap:8px;flex-wrap:wrap}a,button{font:inherit;font-weight:750;text-decoration:none;padding:11px 15px;border:1px solid #475569;border-radius:10px;background:#263449;color:white;cursor:pointer}button{background:#155e75;border-color:#0e7490}button:disabled{opacity:.6;cursor:wait}.notice{font-size:13px;color:#fde68a;margin:0 0 16px}.meta{display:flex;gap:12px;align-items:center;flex-wrap:wrap;margin-top:14px;color:#cbd5e1;font-size:12px}#state{font-weight:800;color:#86efac}#state[data-kind=warn]{color:#fcd34d}.stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin:16px 0}.stat{background:#101a2a;border:1px solid var(--line);border-radius:12px;padding:14px}.stat small{display:block;font-size:11px;font-weight:800;letter-spacing:.08em}.stat b{display:block;font-size:26px;margin-top:5px;font-variant-numeric:tabular-nums}.gold{color:var(--gold)}.silver{color:var(--silver)}.bronze{color:var(--bronze)}.scroll{overflow-x:auto}table{width:100%;border-collapse:collapse;table-layout:auto;font-variant-numeric:tabular-nums}th{background:#101214;color:var(--muted);font-size:11px;text-transform:uppercase;letter-spacing:.03em}th,td{padding:15px 12px;border-bottom:1px solid #2d3b4d;text-align:center}td{font-weight:800;font-size:17px}th.name,td.name{text-align:left}td.name{font-size:16px;text-transform:uppercase}td.num{color:var(--muted)}td.logo{width:65px}td.logo img{width:42px;height:42px;object-fit:contain;border-radius:9px;background:#fff;padding:2px}tfoot th{font-size:14px;background:#101a2a}.empty{color:var(--muted);padding:30px;font-size:14px;font-weight:500}footer{color:var(--muted);font-size:12px;line-height:1.6;padding:4px 2px}.error{color:#fbbf24} @media(max-width:650px){main{padding:10px}header,.panel{padding:13px;border-radius:12px}.stats{gap:6px}.stat{padding:9px 6px}.stat b{font-size:20px}.stat small{font-size:9px}th,td{padding:10px 5px}th{font-size:9px}td{font-size:14px}td.name{font-size:12px;min-width:110px;overflow-wrap:anywhere}td.logo{width:35px}td.logo img{width:28px;height:28px}h2{font-size:14px}.notice{font-size:11px}a,button{font-size:12px;padding:9px 10px}} @media print{body{background:white;color:black}header,.panel,.stat,th,tfoot th{background:white;color:black;border-color:#bbb}.controls,footer{display:none}.gold,.silver,.bronze,.muted,.notice,td.num,#state{color:black}td,th{border-color:#ccc}main{padding:0}tr{break-inside:avoid}}
</style></head><body><main>
<header><div class="top"><div><div class="eyebrow">MASS KENSHI / MANAGER OFFICIAL</div><h1>Klasemen Perolehan Medali</h1><div id="event" class="muted">Kejuaraan Shorinji Kempo</div></div><div class="controls"><a href="urutanmain_official.php">← Urutan Main</a><button id="refresh" type="button">↻ Muat ulang</button></div></div><div class="meta"><span>🔒 PIN Kontingen · Read Only</span><span><?=mkMedalOfficialH($mk_official_monitor_kontingen_nama)?></span><span id="state" data-kind="warn" role="status" aria-live="polite">Membaca klasemen…</span><span id="time">Belum diperbarui</span></div></header>
<section class="panel"><h2>Prestasi / Juara Umum</h2><p class="notice">Eksibisi dan Festival tidak dihitung dalam pemeringkatan Juara Umum.</p><div class="meta" id="progress">Status hasil: menunggu data.</div>
<div class="stats"><div class="stat gold"><small>EMAS</small><b id="sum-emas">—</b></div><div class="stat silver"><small>PERAK</small><b id="sum-perak">—</b></div><div class="stat bronze"><small>PERUNGGU</small><b id="sum-perunggu">—</b></div><div class="stat"><small>TOTAL MEDALI</small><b id="sum-total">—</b></div></div>
<div class="scroll"><table><thead><tr><th>No</th><th>Logo</th><th class="name">Nama Kontingen / Dojo</th><th class="gold">Emas</th><th class="silver">Perak</th><th class="bronze">Perunggu</th><th>Total</th></tr></thead><tbody id="rows"><tr><td colspan="7" class="empty">Sedang membaca hasil Catatan Pertandingan…</td></tr></tbody><tfoot id="foot" hidden><tr><th colspan="3">Total Medali</th><th class="gold" id="foot-emas"></th><th class="silver" id="foot-perak"></th><th class="bronze" id="foot-perunggu"></th><th id="foot-total"></th></tr></tfoot></table></div></section>
<footer>Sumber: klasemen Catatan Pertandingan. Urutan dan jumlah medali mengikuti sumber tersebut, tanpa perhitungan podium tambahan. Pembaruan otomatis sekitar 60–75 detik selama halaman aktif. Tidak ada tombol pengubahan nilai, medali, atau hasil pertandingan.</footer>
</main><script>
'use strict';
const $=id=>document.getElementById(id);let busy=false,timer=null,failures=0,lastSuccess=false;
const keys=['emas','perak','perunggu','total'];
function status(text,kind){$('state').textContent=text;$('state').dataset.kind=kind;}
function cell(text,cls){const e=document.createElement('td');e.textContent=String(text);if(cls)e.className=cls;return e;}
function show(data){
 if(!data||data.status!=='success'||!Array.isArray(data.rows)||!data.totals||!keys.every(k=>Number.isInteger(data.totals[k])&&data.totals[k]>=0))throw Error('Payload tidak valid');
 const sums={emas:0,perak:0,perunggu:0,total:0};const frag=document.createDocumentFragment();
 for(const [i,r] of data.rows.entries()){
  if(!r||r.no!==i+1||typeof r.nama!=='string'||!keys.every(k=>Number.isInteger(r[k])&&r[k]>=0)||r.total!==r.emas+r.perak+r.perunggu)throw Error('Baris tidak valid');
  for(const k of keys)sums[k]+=r[k];
  const tr=document.createElement('tr');tr.append(cell(r.no,'num'));const logo=cell('—','logo');
  if(typeof r.logo==='string'&&r.logo&& !/^(?:\/|[a-z][a-z\d+.-]*:)/i.test(r.logo)){const img=document.createElement('img');img.src=r.logo;img.alt='Logo';img.loading='lazy';img.addEventListener('error',()=>{logo.textContent='—';},{once:true});logo.replaceChildren(img);}tr.append(logo,cell(r.nama,'name'),cell(r.emas,'gold'),cell(r.perak,'silver'),cell(r.perunggu,'bronze'),cell(r.total));frag.append(tr);
 }
 if(!keys.every(k=>sums[k]===data.totals[k]))throw Error('Total tidak cocok');
 if(!data.rows.length){const tr=document.createElement('tr');const td=cell('Belum ada data klasemen.','empty');td.colSpan=7;tr.append(td);frag.append(tr);}
 $('rows').replaceChildren(frag);for(const k of keys){$('sum-'+k).textContent=data.totals[k];$('foot-'+k).textContent=data.totals[k];}$('foot').hidden=!data.rows.length;
 $('event').textContent=data.nama_kejuaraan||'Kejuaraan Shorinji Kempo';$('time').textContent='Dibaca: '+data.updated_at;$('progress').textContent=(data.sementara?'Klasemen sementara':'Seluruh kelas aktif lengkap')+' · '+data.kelas_selesai+' / '+data.total_kelas+' kelas lengkap';lastSuccess=true;status('● TERHUBUNG','ok');
}
function schedule(){clearTimeout(timer);if(!document.hidden)timer=setTimeout(refresh,Math.min(180000,60000*Math.max(1,failures))+Math.random()*15000);}
async function refresh(){if(busy||document.hidden)return;clearTimeout(timer);busy=true;$('refresh').disabled=true;const ac=new AbortController();const timeout=setTimeout(()=>ac.abort(),25000);try{const url=new URL(location.href);url.search='?data=1';const res=await fetch(url,{credentials:'same-origin',cache:'no-store',signal:ac.signal,headers:{Accept:'application/json'}});if(!res.ok)throw Error('HTTP '+res.status);show(await res.json());failures=0;}catch(e){failures++;status(lastSuccess?'⚠ Data terakhir — pembaruan gagal':'⚠ Klasemen belum terbaca','warn');if(!lastSuccess){$('progress').textContent='Coba muat ulang. Bila PIN kedaluwarsa, buka ulang halaman.';}}finally{clearTimeout(timeout);busy=false;$('refresh').disabled=false;schedule();}}
$('refresh').addEventListener('click',refresh);document.addEventListener('visibilitychange',()=>{if(document.hidden)clearTimeout(timer);else refresh();});refresh();
// Heartbeat existing menjaga sesi PIN, bukan hasil pertandingan.
setInterval(async()=>{if(document.hidden)return;try{const url=new URL(location.href);url.search='?action=official_device_heartbeat';const res=await fetch(url,{credentials:'same-origin',cache:'no-store'});if(res.status===401)location.reload();}catch(e){}},300000);
</script></body></html>
