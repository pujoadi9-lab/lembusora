<?php
session_start();
if(empty($_SESSION['masskenshi_api_csrf'])) $_SESSION['masskenshi_api_csrf']=bin2hex(random_bytes(32));require_once 'config.php';if(empty($_SESSION['admin_logged_in'])){header('Location: login_admin.php');exit;}
$kelas=$pdo->query("SELECT id,nama_kategori FROM master_kelas WHERE jenis_lomba='Randori' AND status_aktif=1 ORDER BY nama_kategori")->fetchAll();
$courts=$pdo->query("SELECT * FROM courts ORDER BY id")->fetchAll();
?>
<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Match Control V3</title><script src="https://cdn.tailwindcss.com"></script>
<style>body{background:#020617;color:#e2e8f0;font-family:Arial}.num{font-size:64px;font-weight:900}.btn{padding:12px 18px;border-radius:12px;font-weight:900}</style></head><body>
<header class="p-5 border-b border-slate-800 flex justify-between items-center"><div><h1 class="text-3xl font-black">MATCH CONTROL <span class="text-cyan-400">V3</span></h1><p class="text-slate-400">Kontrol skor dan status pertandingan real-time.</p></div><a class="btn bg-slate-800" href="dashboard_admin.php">Dashboard</a></header>
<div class="p-5 max-w-7xl mx-auto"><div class="flex gap-3 mb-5"><select id="kelas" class="bg-slate-800 p-3 rounded-xl"><?php foreach($kelas as $k):?><option value="<?=$k['id']?>"><?=htmlspecialchars($k['nama_kategori'])?></option><?php endforeach;?></select><a class="btn bg-slate-700" href="bracket_randori.php">BRACKET</a></div><div id="list" class="grid lg:grid-cols-2 gap-5"></div></div>
<script>
const MASSKENSHI_CSRF = <?=json_encode($_SESSION['masskenshi_api_csrf'])?>;
const esc=s=>String(s??'').replace(/[&<>"']/g,m=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[m]));
async function api(x){let r=await fetch('api_pertandingan.php',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({...x,csrf_token:MASSKENSHI_CSRF})});return r.json()}
async function load(){let j=await (await fetch('api_pertandingan.php?kelas_id='+kelas.value)).json();let ms=j.data||[];list.innerHTML=ms.filter(m=>m.status!=='bye'&&m.status!=='cancelled').map(m=>`<div class="bg-slate-900 border border-slate-800 rounded-2xl p-5"><div class="flex justify-between"><b>Babak ${m.round_no} • Match ${m.match_no}</b><span class="text-xs uppercase text-cyan-400">${m.status}</span></div>
<div class="grid grid-cols-2 gap-3 mt-4"><div class="bg-red-950/40 p-4 rounded-xl text-center"><div class="font-black">${esc(m.red_nama)||'MENUNGGU'}</div><div id="sr${m.id}" class="num text-red-400">${m.score_red}</div><button class="btn bg-red-700" onclick="score(${m.id},${m.score_red+1},${m.score_white})">+1</button></div>
<div class="bg-slate-800 p-4 rounded-xl text-center"><div class="font-black">${esc(m.white_nama)||'MENUNGGU'}</div><div class="num">${m.score_white}</div><button class="btn bg-slate-600" onclick="score(${m.id},${m.score_red},${m.score_white+1})">+1</button></div></div>
<div class="flex gap-2 mt-4 flex-wrap">${m.status==='queued'&&m.red_atlet_id&&m.white_atlet_id?`<button class="btn bg-blue-600" onclick="act('call',${m.id})">PANGGIL</button>`:''}${m.status==='called'?`<button class="btn bg-amber-600" onclick="act('start',${m.id})">MULAI</button>`:''}${m.status==='running'?`<button class="btn bg-emerald-600" onclick="finish(${m.id},${m.red_atlet_id},${m.white_atlet_id},${m.score_red},${m.score_white})">SELESAI / PILIH PEMENANG</button>`:''}</div></div>`).join('')||'<div class="text-slate-500">Belum ada pertandingan.</div>'}
async function score(id,r,w){let j=await api({action:'score',match_id:id,score_red:r,score_white:w});if(j.status==='error')alert(j.message);load()}
async function act(a,id){let j=await api({action:a,match_id:id});if(j.status==='error')alert(j.message);load()}
async function finish(id,r,w,sr,sw){let winner=prompt(`ID pemenang: ${r} = Merah, ${w} = Putih`);if(!winner)return;let j=await api({action:'result',match_id:id,winner_id:+winner,score_red:sr,score_white:sw});alert(j.message||'Selesai');load()}
kelas.onchange=load;load();setInterval(load,1000);
</script></body></html>