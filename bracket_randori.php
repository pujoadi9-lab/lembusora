<?php
session_start();
if(empty($_SESSION['masskenshi_api_csrf'])) $_SESSION['masskenshi_api_csrf']=bin2hex(random_bytes(32)); require_once 'config.php';
if(empty($_SESSION['admin_logged_in'])){header('Location: login_admin.php');exit;}
$kelas=$pdo->query("SELECT id,nama_kategori FROM master_kelas WHERE jenis_lomba='Randori' AND status_aktif=1 ORDER BY nama_kategori")->fetchAll();
?>
<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Bracket Randori V3</title>
<script src="https://cdn.tailwindcss.com"></script><style>
body{background:#020617;color:#e2e8f0;font-family:Inter,Arial}.bracket{display:flex;gap:28px;overflow:auto;padding:20px}
.round{min-width:250px}.round h3{text-align:center;font-weight:900;color:#94a3b8;margin-bottom:12px}
.matches{display:flex;flex-direction:column;justify-content:space-around;height:calc(100vh - 190px);min-height:520px}
.card{background:#0f172a;border:1px solid #334155;border-radius:14px;padding:10px;box-shadow:0 10px 25px #0005}
.player{display:flex;justify-content:space-between;gap:8px;padding:8px;border-radius:8px;background:#1e293b;margin:3px 0;font-weight:700}
.winner{outline:2px solid #22c55e}.empty{color:#64748b}.status{font-size:10px;text-transform:uppercase;color:#94a3b8}
</style></head><body>
<header class="p-5 border-b border-slate-800 flex flex-wrap gap-3 justify-between items-center">
<div><h1 class="text-2xl font-black">DRAWING & BRACKET RANDORI <span class="text-emerald-400">V3</span></h1><p class="text-slate-400 text-sm">Bagan pertandingan otomatis dan tersinkronisasi.</p></div>
<div class="flex gap-2"><select id="kelas" class="bg-slate-800 rounded-lg px-3 py-2"><?php foreach($kelas as $k):?><option value="<?=$k['id']?>"><?=htmlspecialchars($k['nama_kategori'])?></option><?php endforeach;?></select><button onclick="gen()" class="bg-emerald-600 px-4 py-2 rounded-lg font-black">GENERATE</button><a href="realtime_match.php" class="bg-slate-700 px-4 py-2 rounded-lg">Live Control</a></div></header>
<div id="info" class="px-5 pt-4 text-sm text-slate-400"></div><main id="bracket" class="bracket"></main>
<script>
const MASSKENSHI_CSRF = <?=json_encode($_SESSION['masskenshi_api_csrf'])?>;
const esc=s=>String(s??'').replace(/[&<>"']/g,m=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[m]));
async function load(){let k=kelas.value,r=await fetch('api_pertandingan.php?kelas_id='+k),j=await r.json();draw(j.data||[]);}
function draw(ms){let rs={};ms.forEach(m=>(rs[m.round_no]??=[]).push(m));let out='';
Object.keys(rs).forEach(r=>{out+=`<section class="round"><h3>BABAK ${r}</h3><div class="matches">${rs[r].map(m=>`<div class="card"><div class="status">Match ${m.match_no} • ${esc(m.status)}${m.court_nama?' • '+esc(m.court_nama):''}</div>
<div class="player ${m.winner_id==m.red_atlet_id?'winner':''}"><span>${esc(m.red_nama)||'<span class=empty>Menunggu</span>'}</span><b>${m.score_red}</b></div>
<div class="player ${m.winner_id==m.white_atlet_id?'winner':''}"><span>${esc(m.white_nama)||'<span class=empty>Menunggu</span>'}</span><b>${m.score_white}</b></div></div>`).join('')}</div></section>`});bracket.innerHTML=out;info.textContent=ms.length?`${ms.length} slot pertandingan • diperbarui ${new Date().toLocaleTimeString('id-ID')}`:'Belum ada bracket';}
async function gen(){if(!confirm('Generate ulang bracket kelas ini? Hasil pertandingan kelas ini akan dihapus.'))return;let r=await fetch('api_pertandingan.php',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({action:'generate',kelas_id:+kelas.value,csrf_token:MASSKENSHI_CSRF})}),j=await r.json();alert(j.message||j.status);load();}
kelas.onchange=load;load();setInterval(load,2000);</script></body></html>