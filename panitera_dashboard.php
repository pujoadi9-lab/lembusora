<?php
// panitera_dashboard.php
session_start();
$court = "COURT-1"; 
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Panitera - <?= $court ?> (PRO)</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;800;900&display=swap" rel="stylesheet">
    <script src="https://js.pusher.com/8.2.0/pusher.min.js"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: { sans: ['Inter', 'sans-serif'] },
                    colors: { bg_dark: '#0f172a', bg_panel: '#1e293b', border_dark: '#334155' }
                }
            }
        }
    </script>
    <style>
        body { font-family: 'Inter', sans-serif; background-color: #0f172a; color: #e2e8f0; }
        input[type=number]::-webkit-inner-spin-button, input[type=number]::-webkit-outer-spin-button { -webkit-appearance: none; margin: 0; }
        input[type=number] { -moz-appearance: textfield; text-align: center; }
        
        /* Toggle Switch CSS */
        .toggle-checkbox:checked { right: 0; border-color: #10b981; }
        .toggle-checkbox:checked + .toggle-label { background-color: #10b981; }
    </style>
</head>
<body class="p-4 md:p-6 min-h-screen flex flex-col">
    
    <!-- HEADER -->
    <header class="max-w-7xl mx-auto w-full bg-bg_panel border border-border_dark rounded-2xl p-4 mb-6 shadow-xl flex flex-wrap justify-between items-center gap-4">
        <div class="flex items-center gap-4">
            <div class="bg-blue-600 text-white font-black px-4 py-2 rounded-lg text-sm tracking-widest uppercase shadow-lg">
                <?= $court ?>
            </div>
            <div>
                <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-widest mb-1">Sistem Penilaian</label>
                <select id="jumlah-juri" onchange="gantiSistemJuri()" class="bg-bg_dark text-white border border-border_dark rounded-lg px-3 py-1.5 text-sm font-bold outline-none focus:border-blue-500 cursor-pointer">
                    <option value="5" selected>5 Juri (Drop High-Low)</option>
                    <option value="3">3 Juri (Akumulasi Murni)</option>
                </select>
            </div>
        </div>

        <!-- MASTER TIMER -->
        <div class="flex items-center gap-4 bg-bg_dark border border-border_dark px-4 py-2 rounded-xl">
            <div class="text-center">
                <div class="text-[9px] font-bold text-slate-500 uppercase tracking-widest">Master Timer</div>
                <div id="timer-display" class="text-3xl font-black text-yellow-400 tabular-nums leading-none mt-1">00:00</div>
            </div>
            <div class="flex flex-col gap-1 border-l border-border_dark pl-4">
                <button onclick="toggleTimer()" id="btn-timer" class="bg-green-600 hover:bg-green-500 text-white text-[10px] font-bold px-3 py-1 rounded transition-colors w-16">START</button>
                <button onclick="resetTimer()" class="bg-slate-700 hover:bg-slate-600 text-white text-[10px] font-bold px-3 py-1 rounded transition-colors w-16">RESET</button>
            </div>
        </div>
    </header>

    <div class="max-w-7xl mx-auto w-full grid grid-cols-1 lg:grid-cols-12 gap-6 flex-1">
        
        <!-- KOLOM KIRI: KONTROL ATLET & TV -->
        <div class="lg:col-span-4 flex flex-col gap-6">
            
            <!-- Panel Kontrol Pertandingan -->
            <div class="bg-bg_panel border border-border_dark rounded-2xl p-6 shadow-xl flex-1 flex flex-col">
                <h2 class="text-sm font-black text-white uppercase tracking-widest border-b border-border_dark pb-3 mb-4">Kontrol Pertandingan</h2>
                <div class="bg-bg_dark p-5 rounded-xl border border-blue-500/50 relative overflow-hidden flex-1 flex flex-col">
                    <div class="absolute top-0 left-0 w-1 h-full bg-blue-500"></div>
                    <div class="text-[10px] text-blue-400 font-bold uppercase tracking-wider mb-2">Selanjutnya (Urutan 1)</div>
                    <div class="text-2xl font-black text-white leading-tight mb-1" id="info-nama">AHMAD DAHLAN</div>
                    <div class="text-sm font-semibold text-slate-400 mb-6" id="info-kategori">Embu Tandoku - Kota Semarang</div>
                    
                    <button id="btn-kirim-tugas" onclick="kirimTugasWasit(this)" class="w-full mt-auto bg-blue-600 hover:bg-blue-500 text-white text-xs font-black py-4 rounded-xl shadow-lg transition-all active:scale-95 flex items-center justify-center gap-2 uppercase tracking-wide">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M11 5.882V19.24a1.76 1.76 0 01-3.417.592l-2.147-6.15M18 13a3 3 0 100-6M5.436 13.683A4.001 4.001 0 017 6h1.832c4.1 0 7.625-1.234 9.168-3v14c-1.543-1.766-5.067-3-9.168-3H7a3.988 3.988 0 01-1.564-.317z"></path></svg>
                        KIRIM TUGAS WASIT
                    </button>
                </div>
            </div>

            <!-- Panel Kendali TV (Broadcast) -->
            <div class="bg-bg_panel border border-border_dark rounded-2xl p-6 shadow-xl">
                <div class="flex justify-between items-center border-b border-border_dark pb-3 mb-4">
                    <h2 class="text-sm font-black text-white uppercase tracking-widest">Siaran TV Publik</h2>
                    <span id="tv-status-badge" class="bg-red-500/20 text-red-400 px-2 py-1 rounded text-[9px] font-bold uppercase">OFFLINE</span>
                </div>
                
                <div class="flex items-center justify-between bg-bg_dark p-4 rounded-xl border border-border_dark">
                    <div>
                        <div class="text-sm font-bold text-white">Koneksi Layar TV</div>
                        <div class="text-[10px] text-slate-400 mt-1">Tampilkan identitas atlet ke layar pengunjung.</div>
                    </div>
                    <!-- Toggle Switch -->
                    <div class="relative inline-block w-12 mr-2 align-middle select-none transition duration-200 ease-in">
                        <input type="checkbox" name="toggle" id="tv-toggle" onchange="toggleTV(this)" class="toggle-checkbox absolute block w-6 h-6 rounded-full bg-white border-4 border-slate-600 appearance-none cursor-pointer z-10 transition-transform duration-200 ease-in-out"/>
                        <label for="tv-toggle" class="toggle-label block overflow-hidden h-6 rounded-full bg-slate-600 cursor-pointer"></label>
                    </div>
                </div>
            </div>

        </div>

        <!-- KOLOM KANAN: MONITORING NILAI -->
        <div class="lg:col-span-8 bg-bg_panel border border-border_dark rounded-2xl p-6 shadow-xl flex flex-col">
            <div class="flex justify-between items-center border-b border-border_dark pb-3 mb-6">
                <h2 class="text-sm font-black text-white uppercase tracking-widest">Monitor Nilai & Input Manual</h2>
                <span id="status-juri" class="bg-amber-500/20 text-amber-400 border border-amber-500/30 px-3 py-1 rounded-full text-[10px] font-bold uppercase tracking-wider">Menunggu (0/5)...</span>
            </div>

            <!-- Grid Juri (Dual Input: Total & Teknik) -->
            <div class="grid grid-cols-2 md:grid-cols-5 gap-4 mb-8" id="grid-juri">
                <?php for($i=1; $i<=5; $i++): ?>
                <div class="bg-bg_dark border border-border_dark rounded-xl p-3 text-center relative overflow-hidden transition-all duration-300" id="panel-juri-<?= $i ?>">
                    <!-- Overlay Dianulir -->
                    <div class="absolute inset-0 bg-black/70 flex items-center justify-center z-20 hidden" id="anulir-<?= $i ?>">
                        <span class="text-red-500 font-black text-4xl rotate-12 opacity-80 border-4 border-red-500 rounded-lg px-2">DROP</span>
                    </div>
                    
                    <label class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-3 pb-2 border-b border-border_dark">JURI <?= $i ?></label>
                    
                    <div class="space-y-3">
                        <div>
                            <span class="block text-[8px] font-bold text-slate-500 uppercase">Nilai Total</span>
                            <input type="number" step="0.5" id="nilai-total-<?= $i ?>" oninput="kalkulasiManual()" class="w-full bg-transparent text-3xl font-black text-slate-300 outline-none focus:text-blue-400 transition-colors" placeholder="0.0">
                        </div>
                        <div class="bg-slate-800/50 rounded-lg p-2 border border-slate-700/50">
                            <span class="block text-[8px] font-bold text-blue-400 uppercase mb-1">Teknik (Tie-Break)</span>
                            <input type="number" step="0.5" id="nilai-teknik-<?= $i ?>" class="w-full bg-transparent text-lg font-bold text-blue-300 outline-none focus:text-blue-100 transition-colors" placeholder="0.0">
                        </div>
                    </div>
                </div>
                <?php endfor; ?>
            </div>

            <!-- Finalisasi -->
            <div class="mt-auto border-t border-border_dark pt-6 flex flex-col sm:flex-row items-center justify-between gap-6">
                <div>
                    <div class="text-[10px] font-bold text-slate-500 uppercase tracking-widest">Total Nilai Bersih</div>
                    <div class="text-6xl font-black text-white tabular-nums tracking-tighter" id="total-final">0.0</div>
                </div>
                <button onclick="sahkanNilai()" id="btn-sahkan" disabled class="w-full sm:w-auto bg-slate-700 text-slate-400 text-sm font-black py-5 px-10 rounded-xl transition-all shadow-lg flex items-center justify-center gap-3 uppercase tracking-widest">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"></path></svg>
                    SAHKAN & TAMPILKAN
                </button>
            </div>
        </div>

    </div>

    <!-- SCRIPT LOGIKA SISTEM -->
    <script>
        // 1. TIMER LOGIC (Dipersingkat)
        let timerInterval, totalSeconds = 0, isRunning = false;
        function updateTimerDisplay() {
            document.getElementById('timer-display').innerText = `${Math.floor(totalSeconds / 60).toString().padStart(2, '0')}:${(totalSeconds % 60).toString().padStart(2, '0')}`;
        }
        function toggleTimer() {
            const btn = document.getElementById('btn-timer');
            if(isRunning) { clearInterval(timerInterval); btn.innerText = "RES"; btn.classList.replace('bg-red-600', 'bg-green-600'); } 
            else { timerInterval = setInterval(() => { totalSeconds++; updateTimerDisplay(); }, 1000); btn.innerText = "PAUSE"; btn.classList.replace('bg-green-600', 'bg-red-600'); }
            isRunning = !isRunning;
        }
        function resetTimer() { clearInterval(timerInterval); isRunning = false; totalSeconds = 0; updateTimerDisplay(); document.getElementById('btn-timer').innerText = "START"; document.getElementById('btn-timer').className = "bg-green-600 hover:bg-green-500 text-white text-[10px] font-bold px-3 py-1 rounded w-16"; }

        // 2. LOGIKA KONTROL UI (Kirim Tugas & TV)
        function kirimTugasWasit(btn) {
            // Ubah State Tombol menjadi Sukses
            btn.innerHTML = `<svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"></path></svg> TUGAS TERKIRIM`;
            btn.classList.replace('bg-blue-600', 'bg-green-600');
            btn.classList.replace('hover:bg-blue-500', 'hover:bg-green-500');
            
            // Trigger Reset Nilai
            for(let i=1; i<=5; i++) {
                document.getElementById(`nilai-total-${i}`).value = '';
                document.getElementById(`nilai-teknik-${i}`).value = '';
                document.getElementById(`anulir-${i}`).classList.add('hidden');
                document.getElementById(`panel-juri-${i}`).classList.remove('border-blue-500', 'opacity-40');
            }
            kalkulasiManual();

            // Broadcast ke Wasit (Simulasi)
            fetch('api_trigger.php', { method: 'POST', body: JSON.stringify({ event: 'panggil-peserta', channel: 'channel-court-1-wasit', data: { nama: 'AHMAD DAHLAN' }}) });
        }

        function toggleTV(checkbox) {
            const badge = document.getElementById('tv-status-badge');
            if (checkbox.checked) {
                badge.innerText = "LIVE (BLANK SCORE)";
                badge.className = "bg-green-500/20 text-green-400 px-2 py-1 rounded text-[9px] font-bold uppercase border border-green-500/50";
                kirimDataTV(false); // Kirim instruksi TV nyala tapi nilai disembunyikan
            } else {
                badge.innerText = "OFFLINE";
                badge.className = "bg-red-500/20 text-red-400 px-2 py-1 rounded text-[9px] font-bold uppercase border border-red-500/50";
                // Matikan TV
                fetch('api_trigger.php', { method: 'POST', body: JSON.stringify({ event: 'matikan-tv', channel: 'channel-court-1-tv', data: {} }) });
            }
        }

        // 3. LOGIKA KALKULASI & DROP HIGH-LOW
        function gantiSistemJuri() {
            const jml = parseInt(document.getElementById('jumlah-juri').value);
            for(let i=4; i<=5; i++) {
                document.getElementById(`panel-juri-${i}`).style.display = (jml === 3) ? 'none' : 'block';
                if(jml === 3) document.getElementById(`nilai-total-${i}`).value = '';
            }
            document.getElementById('grid-juri').className = (jml === 3) ? "grid grid-cols-3 gap-4 mb-8 max-w-2xl mx-auto" : "grid grid-cols-2 md:grid-cols-5 gap-4 mb-8";
            kalkulasiManual();
        }

        function kalkulasiManual() {
            const jmlJuri = parseInt(document.getElementById('jumlah-juri').value);
            let scores = [], inputSelesai = 0;

            for(let i=1; i<=5; i++) {
                document.getElementById(`anulir-${i}`).classList.add('hidden');
                document.getElementById(`panel-juri-${i}`).classList.remove('opacity-40');
            }

            for (let i = 1; i <= jmlJuri; i++) {
                const valTotal = parseFloat(document.getElementById(`nilai-total-${i}`).value);
                if (!isNaN(valTotal) && valTotal > 0) {
                    scores.push({ id: i, total: valTotal });
                    inputSelesai++;
                }
            }

            const btnSahkan = document.getElementById('btn-sahkan');
            const totalEl = document.getElementById('total-final');

            if (inputSelesai === jmlJuri) {
                document.getElementById('status-juri').innerHTML = "NILAI LENGKAP";
                document.getElementById('status-juri').className = "bg-green-500/20 text-green-400 border border-green-500/30 px-3 py-1 rounded-full text-[10px] font-bold uppercase tracking-wider";
                
                let finalScore = 0;
                if (jmlJuri === 5) {
                    scores.sort((a, b) => a.total - b.total);
                    const lowestId = scores[0].id, highestId = scores[4].id;
                    
                    document.getElementById(`anulir-${lowestId}`).classList.remove('hidden');
                    document.getElementById(`panel-juri-${lowestId}`).classList.add('opacity-40');
                    document.getElementById(`anulir-${highestId}`).classList.remove('hidden');
                    document.getElementById(`panel-juri-${highestId}`).classList.add('opacity-40');

                    finalScore = scores[1].total + scores[2].total + scores[3].total;
                } else {
                    finalScore = scores.reduce((sum, curr) => sum + curr.total, 0);
                }

                totalEl.innerText = finalScore.toFixed(1);
                btnSahkan.disabled = false;
                btnSahkan.className = "w-full sm:w-auto bg-green-600 hover:bg-green-500 text-white text-sm font-black py-5 px-10 rounded-xl transition-all shadow-[0_0_15px_rgba(16,185,129,0.4)] active:scale-95 cursor-pointer flex items-center justify-center gap-3 uppercase tracking-widest";
            } else {
                document.getElementById('status-juri').innerHTML = `Menunggu (${inputSelesai}/${jmlJuri})...`;
                totalEl.innerText = "0.0";
                btnSahkan.disabled = true;
                btnSahkan.className = "w-full sm:w-auto bg-slate-700 text-slate-400 text-sm font-black py-5 px-10 rounded-xl transition-all flex items-center justify-center gap-3 uppercase tracking-widest shadow-lg cursor-not-allowed";
            }
        }

        // 4. WEBSOCKET & PUSHER (Menerima dari Wasit, Mengirim ke TV)
        const pusher = new Pusher('YOUR_APP_KEY', { cluster: 'ap1' });
        
        // Terima nilai dari HP Wasit
        pusher.subscribe('channel-court-1-panitera').bind('nilai-dikirim', function(data) {
            document.getElementById(`nilai-total-${data.posisi}`).value = data.nilai_total;
            document.getElementById(`nilai-teknik-${data.posisi}`).value = data.nilai_teknik;
            document.getElementById(`panel-juri-${data.posisi}`).classList.add('border-blue-500');
            kalkulasiManual();
        });

        // Fungsi Core untuk Broadcasting ke Layar TV
        function kirimDataTV(showScore = false) {
            const payload = {
                nama: document.getElementById('info-nama').innerText,
                kategori: document.getElementById('info-kategori').innerText,
                tampilkan_nilai: showScore,
                total_akhir: document.getElementById('total-final').innerText,
                juri: []
            };

            // Kumpulkan data 5 juri untuk ditampilkan rinciannya di TV
            for(let i=1; i<=5; i++) {
                payload.juri.push({
                    posisi: i,
                    total: document.getElementById(`nilai-total-${i}`).value || '-',
                    teknik: document.getElementById(`nilai-teknik-${i}`).value || '-',
                    dianulir: !document.getElementById(`anulir-${i}`).classList.contains('hidden')
                });
            }

            fetch('api_trigger.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ event: 'update-layar-tv', channel: 'channel-court-1-tv', data: payload })
            });
        }

        function sahkanNilai() {
            // Memaksa TV Toggle menjadi ON jika sebelumnya dimatikan
            const tvToggle = document.getElementById('tv-toggle');
            if(!tvToggle.checked) {
                tvToggle.checked = true;
                toggleTV(tvToggle);
            }

            // Simpan ke DB (Simulasi) dan Broadcast ke TV beserta angkanya
            kirimDataTV(true); 

            // Ubah UI Tombol Sahkan sementara
            const btn = document.getElementById('btn-sahkan');
            const ori = btn.innerHTML;
            btn.innerHTML = `BERHASIL DISAHKAN ✓`;
            btn.classList.replace('bg-green-600', 'bg-blue-600');
            setTimeout(() => { btn.innerHTML = ori; btn.classList.replace('bg-blue-600', 'bg-green-600'); }, 2000);
        }
    </script>
</body>
</html>