<?php
// wasit_scoring.php
session_start();

// =================================================================================
// 1. PROTEKSI KEAMANAN & SANITASI SESI (AUTENTIKASI WASIT)
// =================================================================================
if (!isset($_SESSION['wasit_auth']) || $_SESSION['wasit_auth'] !== true) {
    header("Location: wasit_auth.php");
    exit;
}

$court_aktif = $_SESSION['court_aktif'] ?? 'COURT-1';
$posisi_wasit = $_SESSION['posisi_wasit'] ?? 'JURI 1';

// Ekstraksi ID Wasit dan Pembuatan Slug Court yang Aman untuk Pusher (Tanpa Spasi/Karakter Khusus)
$posisi_id = preg_replace('/[^0-9]/', '', $posisi_wasit);
$court_slug = preg_replace('/[^a-z0-9_-]/', '', strtolower(str_replace(' ', '-', $court_aktif)));
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>PRO Kosei Panel - Embu Scoring</title>
    
    <!-- Tipografi & Framework CSS -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    
    <!-- WebSocket Library -->
    <script src="https://js.pusher.com/8.2.0/pusher.min.js"></script>

    <!-- Konfigurasi Tema Tailwind -->
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: { sans: ['Inter', 'sans-serif'] },
                    colors: {
                        k_bg: '#020617',      // Slate 950
                        k_card: '#0f172a',    // Slate 900
                        k_border: '#1e293b',  // Slate 800
                        k_red: '#ef4444',
                        k_green: '#10b981',
                        k_blue: '#3b82f6'
                    }
                }
            }
        }
    </script>
    <style>
        * { -webkit-tap-highlight-color: transparent; touch-action: manipulation; }
        body { overscroll-behavior-y: none; background-color: #020617; }
        
        ::-webkit-scrollbar { width: 4px; }
        ::-webkit-scrollbar-track { background: transparent; }
        ::-webkit-scrollbar-thumb { background: #334155; border-radius: 4px; }
        
        .flash-green { animation: fGreen 0.3s ease-out; }
        .flash-red { animation: fRed 0.3s ease-out; }
        @keyframes fGreen { 0% { background-color: rgba(16, 185, 129, 0.4); } 100% { background-color: transparent; } }
        @keyframes fRed { 0% { background-color: rgba(239, 68, 68, 0.4); } 100% { background-color: transparent; } }
        
        .fade-in { animation: mEnter 0.3s cubic-bezier(0.175, 0.885, 0.32, 1.275) forwards; }
        @keyframes mEnter { from { opacity: 0; transform: scale(0.95); } to { opacity: 1; transform: scale(1); } }
    </style>
</head>
<body class="font-sans text-slate-300 min-h-screen flex flex-col relative selection:bg-k_blue selection:text-white pb-32">

    <!-- =================================================================================
         2. LAYAR KUNCI (STANDBY OVERLAY)
    ================================================================================== -->
    <div id="overlay-standby" class="fixed inset-0 bg-k_bg z-[100] flex flex-col items-center justify-center text-center p-6 backdrop-blur-md">
        <div class="w-20 h-20 border-4 border-slate-800 border-t-k_blue rounded-full animate-spin mb-8 shadow-[0_0_15px_rgba(59,130,246,0.5)]"></div>
        <h2 id="standby-title" class="text-3xl font-black text-white tracking-widest mb-3 uppercase">STANDBY</h2>
        <p id="standby-desc" class="text-sm text-slate-400 max-w-xs leading-relaxed">
            Menunggu Panitera memanggil peserta dan membuka sesi penilaian untuk <strong><?= htmlspecialchars($court_aktif) ?></strong>.
        </p>
        <div class="mt-8 px-4 py-2 bg-slate-900 border border-slate-800 rounded-full text-xs font-bold text-slate-500 flex items-center gap-2">
            <span id="ws-indicator" class="w-2 h-2 rounded-full bg-amber-500"></span>
            Menghubungkan ke Server WebSocket...
        </div>
    </div>

    <!-- =================================================================================
         3. HEADER APLIKASI
    ================================================================================== -->
    <header class="bg-k_card border-b border-k_border sticky top-0 z-40 shadow-xl backdrop-blur-md bg-opacity-90">
        <div class="px-4 py-3 flex justify-between items-center">
            <div>
                <div class="text-[9px] font-black text-slate-500 uppercase tracking-widest mb-0.5">Piala Tugu Muda Cup 2026</div>
                <div class="flex items-center gap-2">
                    <span class="bg-slate-800 border border-slate-700 text-white text-[10px] font-bold px-2 py-1 rounded shadow-inner"><?= htmlspecialchars($court_aktif) ?></span>
                    <span class="text-sm font-black text-slate-200"><?= htmlspecialchars($posisi_wasit) ?></span>
                </div>
            </div>
            <div class="flex items-center gap-2 bg-green-950/30 border border-green-900/50 px-3 py-1.5 rounded-full shadow-inner">
                <span class="w-2 h-2 rounded-full bg-k_green animate-pulse shadow-[0_0_8px_#10b981]"></span>
                <span class="text-[9px] font-bold text-k_green uppercase tracking-wider">LIVE</span>
            </div>
        </div>
        
        <div class="px-4 py-3 bg-gradient-to-r from-blue-900/20 to-transparent border-t border-slate-800 flex justify-between items-center">
            <div>
                <div id="header-urutan" class="text-[9px] font-bold text-k_blue uppercase tracking-widest mb-1">URUTAN TAMPIL: --</div>
                <div id="header-nama" class="text-base font-black text-white leading-none uppercase truncate max-w-[200px]">MENUNGGU DATA...</div>
            </div>
            <div class="text-right">
                <div class="text-[9px] font-bold text-slate-500 uppercase tracking-widest">Kontingen</div>
                <div id="header-kontingen" class="text-xs font-bold text-slate-400 uppercase truncate max-w-[120px]">--</div>
            </div>
        </div>
    </header>

    <!-- =================================================================================
         4. ENGINE PENILAIAN (KOMPONEN WAZA & EKSPRESI)
    ================================================================================== -->
    <main class="flex-1 p-2 md:p-4 w-full max-w-2xl mx-auto space-y-6 mt-4 relative z-10">
        <div>
            <h2 class="px-2 mb-3 text-[10px] font-black text-slate-500 uppercase tracking-widest flex items-center gap-2">
                <span class="w-4 h-px bg-slate-600"></span> KOMPOSISI WAZA
            </h2>
            <div id="container-waza" class="space-y-3"></div>
        </div>
        <div>
            <h2 class="px-2 mb-3 text-[10px] font-black text-slate-500 uppercase tracking-widest flex items-center gap-2">
                <span class="w-4 h-px bg-slate-600"></span> EKSPRESI & KERAPIAN
            </h2>
            <div id="container-ekspresi" class="space-y-3"></div>
        </div>
    </main>

    <!-- =================================================================================
         5. STICKY FOOTER (TOTAL SKOR & TOMBOL SUBMIT)
    ================================================================================== -->
    <footer class="fixed bottom-0 left-0 w-full bg-k_card/95 backdrop-blur-md border-t border-k_border p-4 z-50 shadow-[0_-10px_20px_rgba(0,0,0,0.3)]">
        <div class="max-w-2xl mx-auto flex items-center gap-4">
            <div class="bg-k_bg border border-slate-700 rounded-xl px-5 py-2 flex flex-col items-center justify-center min-w-[120px] shadow-inner relative overflow-hidden">
                <div class="absolute top-0 w-full h-1 bg-k_blue"></div>
                <span class="text-[9px] font-black text-slate-500 uppercase tracking-widest mt-1">Total Bersih</span>
                <span id="display-total" class="text-4xl font-black text-white leading-none mt-1 tabular-nums tracking-tighter">0.0</span>
            </div>
            <button onclick="triggerModal()" class="flex-1 bg-k_blue hover:bg-blue-500 active:bg-blue-600 text-white font-black text-sm py-5 rounded-xl shadow-lg shadow-blue-900/50 transition-transform active:scale-[0.97] flex items-center justify-center gap-3 uppercase tracking-widest relative overflow-hidden">
                <svg class="w-5 h-5 relative z-10" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"></path></svg>
                <span class="relative z-10">KUNCI & KIRIM</span>
            </button>
        </div>
    </footer>

    <!-- =================================================================================
         6. MODAL KONFIRMASI
    ================================================================================== -->
    <div id="modal-confirm" class="fixed inset-0 bg-black/80 z-[150] hidden flex-col justify-end sm:justify-center items-center p-4 backdrop-blur-sm transition-opacity">
        <div class="bg-k_card border border-k_border rounded-3xl w-full max-w-sm overflow-hidden shadow-2xl fade-in mb-6 sm:mb-0">
            <div class="p-6 text-center border-b border-k_border bg-slate-900/50">
                <div class="w-16 h-16 bg-yellow-500/10 border border-yellow-500/30 rounded-full flex items-center justify-center mx-auto mb-4">
                    <svg class="w-8 h-8 text-yellow-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
                </div>
                <h3 class="text-xl font-black text-white mb-1 tracking-wide uppercase">Konfirmasi Final</h3>
                <p class="text-xs text-slate-400 leading-relaxed">Nilai akan dikirim ke Meja Inspektur. Tindakan ini tidak dapat dibatalkan.</p>
            </div>
            <div class="p-6 bg-k_card">
                <div class="flex justify-between items-center mb-6 bg-k_bg border border-k_border p-4 rounded-xl">
                    <span class="text-[10px] font-bold text-slate-500 uppercase tracking-widest">Skor Akhir</span>
                    <span id="modal-score" class="text-3xl font-black text-k_green tabular-nums">0.0</span>
                </div>
                <div class="flex gap-3">
                    <button onclick="closeModal()" id="btn-batal" class="w-1/3 py-4 bg-slate-800 text-slate-300 font-bold rounded-xl text-sm active:bg-slate-700 transition-colors uppercase tracking-wider">Batal</button>
                    <button onclick="submitDataToServer()" id="btn-sahkan" class="w-2/3 py-4 bg-k_green text-white font-black rounded-xl text-sm shadow-lg shadow-green-900/40 active:bg-green-500 transition-colors uppercase tracking-widest flex justify-center items-center gap-2">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                        SAHKAN
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- =================================================================================
         7. LOGIKA JAVASCRIPT (WEBSOCKET & SCORING ENGINE)
    ================================================================================== -->
    <script>
        const CONFIG = { min: 6.0, max: 10.0, step: 0.5 };
        const WAZA_ITEMS = [
            { id: 'w1', label: 'Susunan Waza Ke-1' }, { id: 'w2', label: 'Susunan Waza Ke-2' },
            { id: 'w3', label: 'Susunan Waza Ke-3' }, { id: 'w4', label: 'Susunan Waza Ke-4' },
            { id: 'w5', label: 'Susunan Waza Ke-5' }, { id: 'w6', label: 'Susunan Waza Ke-6' }
        ];
        const EKSPRESI_ITEMS = [
            { id: 'e1', label: 'Rangkaian, Irama, Harmoni' },
            { id: 'e2', label: 'Tai Gamae, Kuda-kuda, Keindahan' },
            { id: 'e3', label: 'Energi, Kiai, Ketrampilan' },
            { id: 'e4', label: 'Nafas, Pandangan Mata, Zanshin' }
        ];

        let scoreState = {};

        // Inisialisasi Pusher dengan Channel Slug yang Aman
        const pusher = new Pusher('36379c940a3463e0e596', { cluster: 'ap1' });
        const channelName = 'channel-' + '<?= $court_slug ?>' + '-wasit';
        const channelWasit = pusher.subscribe(channelName);

        pusher.connection.bind('state_change', function(states) {
            const wsInd = document.getElementById('ws-indicator');
            if(states.current === 'connected') {
                wsInd.classList.replace('bg-amber-500', 'bg-k_green');
                wsInd.parentElement.innerHTML = `<span class="w-2 h-2 rounded-full bg-k_green shadow-[0_0_8px_#10b981]"></span> Sistem Siap Menerima Data`;
                wsInd.parentElement.classList.replace('text-slate-500', 'text-k_green');
            }
        });

        channelWasit.bind('panggil-peserta', function(data) {
            document.getElementById('header-nama').innerText = data.nama;
            document.getElementById('header-kontingen').innerText = data.kontingen;
            document.getElementById('header-urutan').innerText = 'URUTAN TAMPIL: ' + data.urutan;
            
            resetScoringEngine(); 
            document.getElementById('overlay-standby').style.display = 'none';
            
            if(navigator.vibrate) navigator.vibrate([200, 100, 200]);
        });

        function renderScoreCard(item, containerId) {
            scoreState[item.id] = 8.0; 
            const html = `
                <div id="card_${item.id}" class="bg-k_card border border-k_border rounded-xl overflow-hidden shadow-md flex items-stretch h-[4.5rem] transition-colors">
                    <button onclick="modifyScore('${item.id}', -${CONFIG.step})" class="w-[4.5rem] md:w-20 bg-slate-900/50 hover:bg-k_red/20 text-k_red active:bg-k_red active:text-white flex items-center justify-center transition-colors focus:outline-none border-r border-k_border">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M20 12H4"></path></svg>
                    </button>
                    <div class="flex-1 flex flex-col justify-center px-4 py-2">
                        <div class="text-[9px] font-bold text-slate-500 uppercase tracking-widest leading-tight mb-0.5 truncate">${item.label}</div>
                        <div class="text-2xl font-black text-white tabular-nums tracking-tighter" id="val_${item.id}">8.0</div>
                    </div>
                    <button onclick="modifyScore('${item.id}', ${CONFIG.step})" class="w-[4.5rem] md:w-20 bg-slate-900/50 hover:bg-k_green/20 text-k_green active:bg-k_green active:text-white flex items-center justify-center transition-colors focus:outline-none border-l border-k_border">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M12 4v16m8-8H4"></path></svg>
                    </button>
                </div>
            `;
            document.getElementById(containerId).insertAdjacentHTML('beforeend', html);
        }

        function resetScoringEngine() {
            document.getElementById('container-waza').innerHTML = '';
            document.getElementById('container-ekspresi').innerHTML = '';
            WAZA_ITEMS.forEach(item => renderScoreCard(item, 'container-waza'));
            EKSPRESI_ITEMS.forEach(item => renderScoreCard(item, 'container-ekspresi'));
            calculateGrandTotal();
        }

        // Perbaikan Bug Floating Point Presisi JavaScript dengan Math.round
        function modifyScore(id, stepAmount) {
            let next = Math.round((scoreState[id] + stepAmount) * 10) / 10;
            if(next >= CONFIG.min && next <= CONFIG.max) {
                scoreState[id] = next;
                document.getElementById(`val_${id}`).innerText = next.toFixed(1);
                
                const card = document.getElementById(`card_${id}`);
                const animClass = stepAmount > 0 ? 'flash-green' : 'flash-red';
                card.classList.remove('flash-green', 'flash-red');
                void card.offsetWidth; 
                card.classList.add(animClass);
                
                if(navigator.vibrate) navigator.vibrate(stepAmount > 0 ? 30 : [20, 20, 20]); 
                calculateGrandTotal();
            } else {
                if(navigator.vibrate) navigator.vibrate(100); 
            }
        }

        function calculateGrandTotal() {
            let total = Object.values(scoreState).reduce((a, b) => a + b, 0);
            // Pembulatan presisi desimal total
            let cleanTotal = Math.round(total * 10) / 10;
            document.getElementById('display-total').innerText = cleanTotal.toFixed(1);
        }

        const modal = document.getElementById('modal-confirm');

        function triggerModal() {
            document.getElementById('modal-score').innerText = document.getElementById('display-total').innerText;
            modal.classList.remove('hidden');
            modal.classList.add('flex');
            if(navigator.vibrate) navigator.vibrate([40, 50, 40]);
        }

        function closeModal() {
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }

        function submitDataToServer() {
            const btnSahkan = document.getElementById('btn-sahkan');
            const btnBatal = document.getElementById('btn-batal');
            
            btnSahkan.innerHTML = `<svg class="animate-spin h-5 w-5 text-white" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg> MEMPROSES...`;
            btnSahkan.disabled = true;
            btnBatal.disabled = true;

            const finalNilai = document.getElementById('display-total').innerText;
            const posisiId = "<?= $posisi_id ?>"; 
            const channelTarget = 'channel-' + '<?= $court_slug ?>' + '-panitera';

            fetch('api_trigger.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ 
                    event: 'nilai-dikirim', 
                    channel: channelTarget,
                    data: { posisi: posisiId, nilai: finalNilai }
                })
            })
            .then(response => {
                if (!response.ok) throw new Error('Gagal menghubungi server API.');
                return response.json();
            })
            .then(data => {
                if(navigator.vibrate) navigator.vibrate([100, 50, 100, 50, 200]);
                
                closeModal();
                
                const overlay = document.getElementById('overlay-standby');
                overlay.style.display = 'flex';
                
                document.getElementById('standby-title').innerText = "NILAI TERKIRIM";
                document.getElementById('standby-title').classList.replace('text-white', 'text-k_green');
                document.getElementById('standby-desc').innerText = "Data berhasil diserahkan ke Meja Panitera. Silakan tunggu partai selanjutnya.";
                
                btnSahkan.innerHTML = `<svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg> SAHKAN`;
                btnSahkan.disabled = false;
                btnBatal.disabled = false;
            })
            .catch(error => {
                alert("GAGAL MENGIRIM! Periksa koneksi internet Anda.");
                btnSahkan.innerHTML = `COBA LAGI`;
                btnSahkan.disabled = false;
                btnBatal.disabled = false;
            });
        }

        window.addEventListener('DOMContentLoaded', resetScoringEngine);
    </script>
</body>
</html>