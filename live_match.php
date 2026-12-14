<?php
require_once 'config.php';
$court=(int)($_GET['court_id']??0);
$nama=getNamaKejuaraan($pdo);
?>
<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>LIVE MATCH</title>
<script src="https://cdn.tailwindcss.com"></script><style>body{background:#020617;color:#fff;font-family:Arial;overflow:hidden}.pulse{animation:p 1.2s infinite}@keyframes p{50%{opacity:.45}}</style></head>
<body class="h-screen flex flex-col">
<header class="p-5 flex justify-between border-b border-slate-800"><div><div class="text-3xl font-black"><?=nl2br(htmlspecialchars($nama))?></div><div class="text-slate-400 font-bold">LIVE MATCH DISPLAY</div></div><div id="clock" class="text-3xl font-black"></div></header>
<main class="flex-1 p-8"><div id="content" class="max-w-6xl mx-auto h-full flex flex-col justify-center"></div></main>
<script>
const esc=s=>String(s??'').replace(/[&<>"']/g,m=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[m]));
async function load(){let u='api_pertandingan.php?court_id=<?=$court?>',r=await fetch(u),j=await r.json(),m=(j.data||[]).filter(x=>['called','running'].includes(x.status)).sort((a,b)=>b.updated_at.localeCompare(a.updated_at))[0];
if(!m){content.innerHTML='<div class="text-center"><div class="text-7xl font-black text-slate-700">MENUNGGU</div><div class="text-2xl text-slate-500 mt-4">Belum ada pertandingan aktif</div></div>';return}
content.innerHTML=`<div class="text-center mb-8"><div class="text-2xl text-emerald-400 font-black">${esc(m.nama_kategori)}</div><div class="text-lg text-slate-400 mt-2">${esc(m.court_nama||'COURT')}</div><div class="mt-3 inline-block px-5 py-2 rounded-full bg-red-600 font-black">${esc(m.status)}</div></div>
<div class="grid md:grid-cols-2 gap-6"><div class="bg-red-950/40 border-2 border-red-600 rounded-3xl p-8 text-center"><div class="text-xl font-black text-red-400">AKA MERAH</div><div class="text-5xl font-black mt-6">${esc(m.red_nama)||'—'}</div><div class="text-slate-400 text-xl mt-3">${esc(m.red_kontingen)||''}</div><div class="text-8xl font-black mt-5">${m.score_red}</div></div>
<div class="bg-slate-800 border-2 border-slate-500 rounded-3xl p-8 text-center"><div class="text-xl font-black text-slate-300">AKA PUTIH</div><div class="text-5xl font-black mt-6">${esc(m.white_nama)||'—'}</div><div class="text-slate-400 text-xl mt-3">${esc(m.white_kontingen)||''}</div><div class="text-8xl font-black mt-5">${m.score_white}</div></div></div>
<div class="text-center text-slate-500 mt-8 text-lg">Babak ${m.round_no} • Match ${m.match_no}</div>`}
setInterval(()=>clock.textContent=new Date().toLocaleTimeString('id-ID'),1000);load();setInterval(load,1000);
</script></body></html>