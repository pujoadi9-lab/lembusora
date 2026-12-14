<?php
session_start();require_once 'config.php';if(empty($_SESSION['admin_logged_in'])){header('Location: login_admin.php');exit;}
$kelas=$pdo->query("SELECT id,nama_kategori FROM master_kelas WHERE jenis_lomba='Randori' AND status_aktif=1 ORDER BY nama_kategori")->fetchAll();
?>
<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Hasil & Podium</title><script src="https://cdn.tailwindcss.com"></script></head>
<body class="bg-slate-950 text-white min-h-screen font-sans"><header class="p-5 border-b border-slate-800 flex justify-between"><h1 class="text-3xl font-black">HASIL & PODIUM RANDORI</h1><a href="dashboard_admin.php" class="bg-slate-800 px-4 py-2 rounded-lg">Dashboard</a></header>
<div class="max-w-6xl mx-auto p-5"><select id="kelas" class="bg-slate-800 p-3 rounded-xl mb-6"><?php foreach($kelas as $k):?><option value="<?=$k['id']?>"><?=htmlspecialchars($k['nama_kategori'])?></option><?php endforeach;?></select><div id="out"></div></div>
<script>
const esc=s=>String(s??'').replace(/[&<>"']/g,m=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[m]));
async function load(){let j=await(await fetch('api_pertandingan.php?kelas_id='+kelas.value)).json(),ms=j.data||[];let max=Math.max(0,...ms.map(x=>+x.round_no)),finals=ms.filter(x=>+x.round_no===max&&x.status==='completed');let f=finals[0];
let champ=f?.winner_id? (f.winner_id==f.red_atlet_id?f.red_nama:f.white_nama):'Belum ditentukan';
out.innerHTML=`<div class="bg-slate-900 rounded-3xl p-8 text-center"><div class="text-slate-400 uppercase font-bold">Juara 1</div><div class="text-5xl font-black text-amber-400 mt-3">${esc(champ)}</div><div class="mt-8 grid md:grid-cols-3 gap-4"><div class="bg-slate-800 rounded-2xl p-5"><b>Juara 2</b><div class="text-2xl font-black mt-3">${esc(f? (f.winner_id==f.red_atlet_id?f.white_nama:f.red_nama):'Belum ditentukan')}</div></div><div class="bg-slate-800 rounded-2xl p-5"><b>Juara 3</b><div class="text-2xl font-black mt-3">Ditentukan dari semifinal</div></div><div class="bg-slate-800 rounded-2xl p-5"><b>Catatan</b><div class="text-slate-400 mt-3">Penetapan Juara 3 memerlukan aturan perebutan tempat ketiga atau penetapan dua semifinalis kalah.</div></div></div></div>`}
kelas.onchange=load;load();setInterval(load,2000);
</script></body></html>