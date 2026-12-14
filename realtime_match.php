<?php
session_start();
if(empty($_SESSION['masskenshi_api_csrf'])) $_SESSION['masskenshi_api_csrf']=bin2hex(random_bytes(32)); require_once 'config.php';
if(empty($_SESSION['admin_logged_in'])){header('Location: login_admin.php');exit;}
$kelas=$pdo->query("SELECT id,nama_kategori FROM master_kelas WHERE jenis_lomba='Randori' AND status_aktif=1 ORDER BY nama_kategori")->fetchAll();
$courts=$pdo->query("SELECT * FROM courts ORDER BY id")->fetchAll();
?>
<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Real-time Pertandingan Kempo</title><script src="https://cdn.tailwindcss.com"></script></head>
<body class="bg-slate-950 text-white min-h-screen"><div class="max-w-7xl mx-auto p-6">
<div class="flex flex-wrap justify-between gap-4 items-center mb-6"><div><h1 class="text-3xl font-black">LIVE MATCH CONTROL</h1><p class="text-slate-400">Bracket Randori • sinkronisasi otomatis setiap 2 detik</p></div><a href="dashboard_admin.php" class="px-4 py-2 rounded-lg bg-slate-800">Dashboard</a></div>
<div class="flex flex-wrap gap-3 mb-6"><select id="kelas" class="bg-slate-800 rounded-lg px-4 py-3"><?php foreach($kelas as $k):?><option value="<?=$k['id']?>"><?=htmlspecialchars($k['nama_kategori'])?></option><?php endforeach;?></select><button onclick="generate()" class="bg-red-600 px-5 py-3 rounded-lg font-bold">GENERATE / RESET BRACKET</button></div>
<div id="courts" class="grid md:grid-cols-2 gap-4 mb-8"></div><div id="matches" class="space-y-4"></div></div>
<script>
const MASSKENSHI_CSRF = <?=json_encode($_SESSION['masskenshi_api_csrf'])?>;
const esc=s=>String(s??'').replace(/[&<>"']/g,m=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[m]));
async function api(body){let r=await fetch('api_pertandingan.php',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({...body,csrf_token:MASSKENSHI_CSRF})});return r.json();}
async function load(){const k=document.getElementById('kelas').value;const r=await fetch('api_pertandingan.php?kelas_id='+k);const j=await r.json();render(j.data||[]);}
function render(ms){let rounds={};ms.forEach(m=>(rounds[m.round_no]??=[]).push(m));document.getElementById('matches').innerHTML=Object.keys(rounds).map(r=>`<section class="bg-slate-900 rounded-2xl p-4"><h2 class="font-black text-red-400 mb-3">BABAK ${r}</h2><div class="grid md:grid-cols-2 lg:grid-cols-3 gap-3">${rounds[r].map(m=>`<div class="bg-slate-800 rounded-xl p-4 border border-slate-700"><div class="flex justify-between text-xs text-slate-400 mb-2"><span>Match ${m.match_no}</span><span>${esc(m.status)} ${m.court_nama? '• '+esc(m.court_nama):''}</span></div><div class="font-bold ${m.winner_id==m.red_atlet_id?'text-green-400':''}">${esc(m.red_nama||'MENUNGGU')}</div><div class="text-slate-500 text-xs mb-2">${esc(m.red_kontingen||'')}</div><div class="font-bold ${m.winner_id==m.white_atlet_id?'text-green-400':''}">${esc(m.white_nama||'MENUNGGU')}</div><div class="text-slate-500 text-xs">${esc(m.white_kontingen||'')}</div><div class="mt-3 flex flex-wrap gap-2">${m.status==='queued'&&m.red_atlet_id&&m.white_atlet_id?`<button class="bg-blue-600 px-3 py-2 rounded" onclick="act('call',${m.id})">PANGGIL</button>`:''}${m.status==='called'?`<button class="bg-amber-600 px-3 py-2 rounded" onclick="act('start',${m.id})">MULAI</button>`:''}${m.status==='running'?`<button class="bg-green-600 px-3 py-2 rounded" onclick="result(${m.id},${m.red_atlet_id},${m.white_atlet_id})">HASIL</button>`:''}</div></div>`).join('')}</div></section>`).join('');}
async function act(a,id){let j=await api({action:a,match_id:id});if(!j.status||j.status==='error')alert(j.message);load();}
async function result(id,r,w){let winner=prompt('Ketik ID pemenang: '+r+' (Merah) atau '+w+' (Putih)');if(!winner)return;let sr=prompt('Skor Merah','0')||0,sw=prompt('Skor Putih','0')||0;let j=await api({action:'result',match_id:id,winner_id:Number(winner),score_red:Number(sr),score_white:Number(sw)});alert(j.message);load();}
async function generate(){if(!confirm('Bracket kelas ini akan dibuat ulang. Lanjut?'))return;let j=await api({action:'generate',kelas_id:Number(document.getElementById('kelas').value)});alert(j.message);load();}
load();setInterval(load,2000);
</script></body></html>
