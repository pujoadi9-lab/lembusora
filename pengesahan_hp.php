<?php
// MASSKENSHI PENGESAHAN HP COURT V1.11 - SCAN RESPONSE DIAGNOSTIC (basis V1.6)
// Hanya feedback getaran pada HP; pairing, scan API, dan validasi tetap.
// Scanner khusus HP Panitera. Pairing per Court, satu HP aktif, mendukung takeover.

declare(strict_types=1);
require_once __DIR__.'/config.php';
require_once __DIR__.'/pengesahan_hp_core.php';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

$pairToken=strtolower(trim((string)($_GET['pair']??'')));
$pair=mkPhPairByToken($pdo,$pairToken);
$invalid=!$pair;
$deviceHash=mkPhDeviceHash();
$claim=null;
if(!$invalid){
    try{$claim=mkPhClaimDevice($pdo,$pairToken,$deviceHash,mkPhDeviceLabel(),false);}catch(Throwable $e){$invalid=true;}
}
$busy=!$invalid && $claim && empty($claim['claimed']) && !empty($claim['busy']);
$courtId=$pair?(int)$pair['court_id']:0;
$courtLabel=$courtId>0?chr(64+max(1,min(26,$courtId))):'-';
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,maximum-scale=1,user-scalable=no">
<title>Pengesahan HP Panitera</title>
<script src="https://cdn.tailwindcss.com"></script>
<style>
html,body{background:#07101d;color:#e5e7eb;min-height:100%}#reader video{object-fit:cover!important;border-radius:16px}.scan-card{background:rgba(15,23,42,.94);border:1px solid #334155}.pulse-dot{box-shadow:0 0 0 0 rgba(52,211,153,.5);animation:pulse 1.8s infinite}@keyframes pulse{70%{box-shadow:0 0 0 10px rgba(52,211,153,0)}100%{box-shadow:0 0 0 0 rgba(52,211,153,0)}}.scan-toast{position:fixed;left:12px;right:12px;top:12px;z-index:9999;max-width:520px;margin:0 auto;padding:14px 16px;border-radius:16px;font-weight:900;font-size:13px;line-height:1.45;box-shadow:0 18px 50px rgba(0,0,0,.45);transform:translateY(-140%);opacity:0;transition:.22s ease;pointer-events:none}.scan-toast.show{transform:translateY(0);opacity:1}.scan-toast.ok{background:#064e3b;border:1px solid #10b981;color:#d1fae5}.scan-toast.err{background:#7f1d1d;border:1px solid #ef4444;color:#fee2e2}.scan-toast small{display:block;font-weight:700;opacity:.9;margin-top:3px}
</style>
</head>
<body class="min-h-screen p-3 sm:p-4">
<div id="scanToast" class="scan-toast" aria-live="assertive"></div>
<div class="max-w-xl mx-auto space-y-3">
<header class="scan-card rounded-2xl p-4 shadow-xl">
  <div class="flex items-center justify-between gap-3">
    <div>
      <div class="text-[10px] text-cyan-400 font-black tracking-[.18em] uppercase">MASSKENSHI · Pengesahan Mobile</div>
      <h1 class="text-xl font-black text-white mt-1">COURT <?=htmlspecialchars((string)$courtLabel)?> · HP PANITERA</h1>
    </div>
    <span id="liveBadge" class="text-[10px] font-black px-2.5 py-1 rounded-full bg-slate-800 text-slate-400">● STANDBY</span>
  </div>
</header>

<?php if($invalid): ?>
<section class="scan-card rounded-2xl p-6 text-center border-red-800">
  <div class="text-5xl mb-3">⚠️</div><h2 class="font-black text-red-300">QR TIDAK BERLAKU</h2>
  <p class="text-sm text-slate-400 mt-2">Minta QR pairing baru dari Panel Pengesahan pada Input Penilaian.</p>
</section>
<?php elseif($busy): ?>
<section class="scan-card rounded-2xl p-6 text-center border-amber-700">
  <div class="text-5xl mb-3">📱</div><h2 class="font-black text-amber-300">COURT SEDANG TERHUBUNG KE HP LAIN</h2>
  <p class="text-sm text-slate-400 mt-2">Jika HP lama bermasalah, tekan tombol di bawah. HP lama akan langsung kehilangan akses scanner Court ini.</p>
  <button id="takeoverBtn" class="w-full mt-5 rounded-xl bg-amber-500 hover:bg-amber-400 text-slate-950 font-black py-4">AMBIL ALIH COURT <?=htmlspecialchars((string)$courtLabel)?></button>
  <div id="takeoverInfo" class="text-xs text-slate-500 mt-3"></div>
</section>
<script>
document.getElementById('takeoverBtn').addEventListener('click',async()=>{
 const b=document.getElementById('takeoverBtn'),i=document.getElementById('takeoverInfo'); b.disabled=true;i.textContent='Mengambil alih...';
 try{const f=new FormData();f.append('action','takeover');f.append('pair',<?=json_encode($pairToken)?>);const r=await fetch('pengesahan_hp_api.php',{method:'POST',body:f,cache:'no-store'});const d=await r.json();if(!r.ok||d.status!=='success')throw new Error(d.message||'Gagal');location.reload();}catch(e){i.textContent=e.message||'Gagal mengambil alih.';b.disabled=false;}
});
</script>
<?php else: ?>
<section class="scan-card rounded-2xl p-4">
  <div class="flex items-center gap-2 mb-3"><span class="w-2.5 h-2.5 bg-emerald-400 rounded-full pulse-dot"></span><span class="text-xs font-black text-emerald-300 uppercase">Perangkat Aktif</span></div>
  <div id="matchBox" class="rounded-xl border border-slate-700 bg-slate-950/70 p-3">
    <div id="matchTitle" class="text-sm font-black text-white">Menunggu partai aktif...</div>
    <div id="matchStage" class="text-[11px] text-cyan-300 mt-1"></div>
    <div class="grid grid-cols-2 gap-2 mt-3">
      <div class="rounded-lg bg-red-950/50 border border-red-900 p-2"><div class="text-[9px] text-red-300 font-black">MERAH</div><div id="redName" class="text-xs font-bold text-white mt-1">-</div><div id="redTeam" class="text-[10px] text-slate-400">-</div></div>
      <div class="rounded-lg bg-slate-800/70 border border-slate-600 p-2"><div class="text-[9px] text-slate-300 font-black">PUTIH</div><div id="whiteName" class="text-xs font-bold text-white mt-1">-</div><div id="whiteTeam" class="text-[10px] text-slate-400">-</div></div>
    </div>
  </div>
</section>

<section class="scan-card rounded-2xl p-4">
  <div class="flex items-center justify-between mb-3"><h2 class="text-xs font-black text-amber-300 uppercase">📷 Scan ID Card</h2><span id="cameraStatus" class="text-[10px] text-slate-400">Standby</span></div>
  <div id="reader" class="w-full min-h-[300px] bg-black rounded-2xl overflow-hidden border border-slate-700"></div>
  <div class="grid grid-cols-2 gap-2 mt-3">
    <button id="startCam" class="rounded-xl bg-emerald-600 text-white font-black py-3 text-xs">NYALAKAN KAMERA</button>
    <button id="stopCam" class="rounded-xl bg-slate-800 text-slate-300 font-black py-3 text-xs">MATIKAN</button>
  </div>
  <div class="mt-2 flex items-center gap-2">
    <button type="button" id="testVibration" class="rounded-xl border border-slate-600 bg-slate-800 text-slate-200 font-black px-4 py-2 text-xs">AKTIFKAN / UJI GETARAN</button>
    <span id="vibrationInfo" class="text-[10px] text-slate-400" aria-live="polite">V1.11: tekan tombol ini sekali setiap membuka halaman, sebelum scan.</span>
  </div>
  <div id="scanMessage" class="mt-3 rounded-xl bg-slate-950/60 border border-slate-800 p-3 text-xs text-slate-400">Scan Official/Manager Merah, Official/Manager Putih, lalu Wasit.</div>
</section>

<section class="scan-card rounded-2xl p-4">
  <h2 class="text-xs font-black uppercase text-white mb-3">Status Pengesahan Partai Aktif</h2>
  <div class="grid grid-cols-3 gap-2 mb-3">
    <div id="sRed" class="rounded-lg bg-slate-900 p-2 text-center text-[10px] font-black">🔴 MERAH<br><span class="text-slate-500">BELUM</span></div>
    <div id="sWhite" class="rounded-lg bg-slate-900 p-2 text-center text-[10px] font-black">⚪ PUTIH<br><span class="text-slate-500">BELUM</span></div>
    <div id="sRef" class="rounded-lg bg-slate-900 p-2 text-center text-[10px] font-black">⚖️ WASIT<br><span class="text-slate-500">BELUM</span></div>
  </div>
  <div id="approvalList" class="space-y-2 text-xs"></div>
</section>

<script src="https://cdnjs.cloudflare.com/ajax/libs/html5-qrcode/2.3.8/html5-qrcode.min.js"></script>
<script>
const PAIR=<?=json_encode($pairToken,JSON_UNESCAPED_SLASHES)?>;
let scanner=null,scanning=false,startBusy=false,scanBusy=false,lastText='',lastAt=0,currentRid=0,statusTimer=null,hbTimer=null;
const esc=s=>String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[c]));
function setMsg(t,kind='normal'){const e=document.getElementById('scanMessage');e.textContent=t;e.className='mt-3 rounded-xl border p-3 text-xs '+(kind==='ok'?'bg-emerald-950/50 border-emerald-800 text-emerald-200':kind==='err'?'bg-red-950/50 border-red-800 text-red-200':'bg-slate-950/60 border-slate-800 text-slate-400');}
let scanToastTimer=null;
function showScanToast(title,message,kind='ok'){
 const e=document.getElementById('scanToast'); if(!e)return;
 e.className='scan-toast '+(kind==='err'?'err':'ok');
 e.innerHTML='<div>'+esc(title)+'</div><small>'+esc(message||'')+'</small>';
 requestAnimationFrame(()=>e.classList.add('show'));
 if(scanToastTimer)clearTimeout(scanToastTimer);
 scanToastTimer=setTimeout(()=>e.classList.remove('show'),3200);
}
// V1.11: diagnostik getaran, hanya sisi browser. Tidak menyentuh validasi scan.
function vibrateSuccess(isTest=false){
 let message, ok=false;
 try {
  if(typeof navigator.vibrate !== 'function') {
   message='Browser tidak mendukung getaran. Gunakan Chrome di Android.';
  } else if(document.visibilityState === 'hidden') {
   message='Halaman tidak aktif. Buka halaman scanner di depan layar.';
  } else if(navigator.userActivation && !navigator.userActivation.hasBeenActive) {
   message='Getaran belum aktif. Tekan AKTIFKAN / UJI GETARAN terlebih dahulu.';
  } else {
   ok=navigator.vibrate(isTest ? 700 : 120) === true;
   message=ok ? (isTest ? 'Uji: perintah getar diterima. Jika tidak terasa, cek pengaturan HP.' : 'Scan sukses: perintah getar diterima browser.') : 'Perintah getar ditolak browser. Tekan UJI GETARAN dan periksa pengaturan HP.';
  }
 } catch(e) { message='Getaran tidak tersedia atau diblokir browser.'; }
 const info=document.getElementById('vibrationInfo');
 if(info){info.textContent=message;info.className='text-[10px] '+(ok?'text-emerald-300':'text-amber-300');}
 return ok;
}
function successFeedback(){
 vibrateSuccess();
 try{
  const C=window.AudioContext||window.webkitAudioContext;if(!C)return;
  const ctx=new C(),o=ctx.createOscillator(),g=ctx.createGain();o.type='sine';o.frequency.value=880;g.gain.value=.06;o.connect(g);g.connect(ctx.destination);o.start();o.stop(ctx.currentTime+.11);
 }catch(e){}
}
function mark(id,label,count){const e=document.getElementById(id);const ok=Number(count||0)>0;e.innerHTML=label+'<br><span class="'+(ok?'text-emerald-400':'text-slate-500')+'">'+(ok?'✅ SUDAH':'BELUM')+'</span>';}
function render(d){
 const c=d.current||null; currentRid=Number(c?.rundown_id||0); document.getElementById('liveBadge').textContent='● LIVE';document.getElementById('liveBadge').className='text-[10px] font-black px-2.5 py-1 rounded-full bg-emerald-950 text-emerald-300';
 document.getElementById('matchTitle').textContent=c?(('#'+Number(c.urutan||0)+' · '+String(c.kategori||''))):'Menunggu partai aktif...';
 document.getElementById('matchStage').textContent=c?String(c.keterangan_partai||''):'';document.getElementById('redName').textContent=c?String(c.merah||'-'):'-';document.getElementById('redTeam').textContent=c?String(c.kontingen_merah||'-'):'-';document.getElementById('whiteName').textContent=c?String(c.putih||'-'):'-';document.getElementById('whiteTeam').textContent=c?String(c.kontingen_putih||'-'):'-';
 const cnt=d.counts||{};mark('sRed','🔴 MERAH',cnt.merah);mark('sWhite','⚪ PUTIH',cnt.putih);mark('sRef','⚖️ WASIT',cnt.wasit);
 const list=document.getElementById('approvalList'),items=Array.isArray(d.items)?d.items:[];list.innerHTML=items.length?items.map(x=>'<div class="rounded-lg border border-slate-800 bg-slate-950/60 p-2"><span class="text-emerald-400 font-black">✅</span> <span class="text-white font-bold">'+esc(x.identifier||'-')+'</span><div class="text-[9px] text-slate-500 mt-1">'+esc(x.role||'')+'</div></div>').join(''):'<div class="text-slate-500 italic">Belum ada barcode yang disahkan.</div>';
 if(c && Number(cnt.merah||0)>0 && (Number(cnt.putih||0)>0 || !String(c.putih||'').trim() || String(c.putih||'').trim()==='-') && Number(cnt.wasit||0)>0) setMsg('✅ Pengesahan partai aktif lengkap.','ok');
}
async function api(action,method='GET',extra={}){let u='pengesahan_hp_api.php?action='+encodeURIComponent(action)+'&pair='+encodeURIComponent(PAIR)+'&_='+Date.now(),opt={method,cache:'no-store',credentials:'same-origin',headers:{'Accept':'application/json'}};if(method==='POST'){const f=new URLSearchParams();f.set('action',action);f.set('pair',PAIR);Object.entries(extra).forEach(([k,v])=>f.set(k,String(v)));opt.headers['Content-Type']='application/x-www-form-urlencoded;charset=UTF-8';opt.body=f.toString();}let r;try{r=await fetch(u,opt);}catch(e){const err=new Error('Koneksi ke server gagal. Periksa jaringan dan daftar pengesahan sebelum mengulang scan.');err.uncertain=true;throw err;}let d;try{d=await r.json();}catch(e){const err=new Error('Respons API bukan JSON (HTTP '+r.status+'). Periksa daftar pengesahan; kirim kode HTTP ini ke Admin.');err.uncertain=true;throw err;}if(!d||typeof d!=='object'||!['success','error'].includes(d.status)){const err=new Error('Format respons API tidak sesuai (HTTP '+r.status+'). Periksa daftar pengesahan sebelum mengulang scan.');err.uncertain=true;throw err;}if(r.status===409&&d.code==='DEVICE_REPLACED'){await stopCamera();document.body.innerHTML='<div style="font-family:Arial;background:#07101d;color:white;min-height:100vh;display:grid;place-items:center;padding:20px;text-align:center"><div><div style="font-size:54px">📵</div><h2>SESI DIPINDAHKAN</h2><p style="color:#94a3b8">Court ini sudah diambil alih oleh HP lain. Scan QR Court lagi jika perangkat ini akan dipakai kembali.</p></div></div>';throw new Error('DEVICE_REPLACED');}if(!r.ok||d.status!=='success'){const err=new Error((d.message||'Request gagal')+' [HTTP '+r.status+(d.code?' / '+d.code:'')+(d.ref?' / Ref '+d.ref:'')+']');err.uncertain=r.status>=500||d.code==='SERVER_ABORTED'||d.code==='RESPONSE_ENCODING';throw err;}return d;}
async function refreshStatus(){try{render(await api('status'));}catch(e){if(e.message!=='DEVICE_REPLACED')document.getElementById('liveBadge').textContent='● OFFLINE';}}
async function heartbeat(){try{await api('heartbeat');}catch(e){}}
function pickRear(cams){if(!Array.isArray(cams)||!cams.length)return null;const front=/(front|user|selfie|depan)/i,back=/(back|rear|environment|belakang|utama|main|wide)/i;return cams.find(c=>back.test(c.label||'')&&!front.test(c.label||''))||cams.find(c=>!front.test(c.label||''))||cams[cams.length-1];}
async function startCamera(){if(scanning||startBusy)return;startBusy=true;try{if(!window.isSecureContext&&location.hostname!=='localhost')throw new Error('Kamera membutuhkan HTTPS.');if(typeof Html5Qrcode==='undefined')throw new Error('Library kamera belum termuat.');if(!scanner){const so={verbose:false,experimentalFeatures:{useBarCodeDetectorIfSupported:true}};if(typeof Html5QrcodeSupportedFormats!=='undefined')so.formatsToSupport=[Html5QrcodeSupportedFormats.QR_CODE];scanner=new Html5Qrcode('reader',so);}document.getElementById('cameraStatus').textContent='Membuka kamera...';let target={facingMode:'environment'};try{const cams=await Html5Qrcode.getCameras();const rear=pickRear(cams);if(rear?.id)target=rear.id;}catch(e){}const config={fps:30,qrbox:(w,h)=>{const s=Math.max(200,Math.min(330,Math.floor(Math.min(w,h)*.80)));return{width:s,height:s}},aspectRatio:1,disableFlip:true};await scanner.start(target,config,onScan,()=>{});scanning=true;document.getElementById('cameraStatus').textContent='Kamera belakang aktif · FAST SCAN';}catch(e){document.getElementById('cameraStatus').textContent='Kamera gagal';setMsg(e.message||'Kamera tidak dapat dibuka.','err');}finally{startBusy=false;}}
async function stopCamera(){if(!scanner)return;try{if(scanning||scanner.isScanning)await scanner.stop();}catch(e){}try{await scanner.clear();}catch(e){}scanner=null;scanning=false;document.getElementById('cameraStatus').textContent='Standby';}
async function onScan(text){const now=Date.now();text=String(text||'').trim();if(scanBusy||!text||(text===lastText&&now-lastAt<900))return;lastText=text;lastAt=now;if(!currentRid){const m='Belum ada partai aktif. Panggil peserta ke matras terlebih dahulu.';setMsg(m,'err');showScanToast('SCAN DITOLAK',m,'err');return;}scanBusy=true;setMsg('⚡ Memvalidasi barcode...');try{const d=await api('scan','POST',{barcode:text});successFeedback();if(!d.summary_stale)render(d);else refreshStatus();const m=String(d.message||'Pengesahan berhasil.');setMsg('✅ '+m,'ok');showScanToast('✅ SCAN BERHASIL',m,'ok');}catch(e){if(e.message!=='DEVICE_REPLACED'){const m=String(e.message||'Scan ditolak.');setMsg('⚠ '+m,'err');showScanToast(e.uncertain?'⚠ KONFIRMASI SCAN GAGAL':'⛔ SCAN DITOLAK',m,'err');}}finally{setTimeout(()=>{scanBusy=false;},120);}}
document.getElementById('testVibration').addEventListener('click',()=>{
 // Langsung di dalam event sentuhan asli, tanpa await atau reload.
 vibrateSuccess(true);
});
if(typeof navigator.vibrate !== 'function'){
 document.getElementById('vibrationInfo').textContent='V1.11: browser tidak mendukung getaran. Scan tetap bisa digunakan.';
}
document.getElementById('startCam').addEventListener('click',startCamera);document.getElementById('stopCam').addEventListener('click',stopCamera);statusTimer=setInterval(refreshStatus,3000);hbTimer=setInterval(heartbeat,15000);refreshStatus();heartbeat();setTimeout(startCamera,180);window.addEventListener('pagehide',()=>{clearInterval(statusTimer);clearInterval(hbTimer);stopCamera();});
</script>
<?php endif; ?>
</div>
</body></html>