<?php
// dashboard_wasit_pro.php
    // Panggil pengecekan autentikasi
require_once 'auth_check.php';
session_start();

// Simulasi Data Sesi
$court_aktif = "MATRAS 1";
$wasit_aktif = "JURI 3";
$nama_wasit = "Sensei Budi S.";

// Data Atlet yang sedang tampil
$data_partai = [
    'id' => 'E-042',
    'kategori' => 'Embu Tandoku',
    'kontingen' => 'KOTA SEMARANG',
    'nama' => 'AHMAD DAHLAN'
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>PRO Kosei Panel - Embu Scoring</title>
    <!-- Font Inter -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: { sans: ['Inter', 'sans-serif'] },
                    colors: {
                        k_bg: '#020617',       // Slate 950
                        k_card: '#0f172a',     // Slate 900
                        k_border: '#1e293b',   // Slate 800
                        k_red: '#ef4444',
                        k_green: '#10b981',
                        k_blue: '#3b82f6'
                    }
                }
            }
        }
    </script>
    <style>
        /* Optimasi Mobile Standar Turnamen */
        * { -webkit-tap-highlight-color: transparent; touch-action: manipulation; }
        body { overscroll-behavior-y: none; background-color: #020617; }
        
        /* Custom Scrollbar untuk Card */
        ::-webkit-scrollbar { width: 4px; }
        ::-webkit-scrollbar-track { background: transparent; }
        ::-webkit-scrollbar-thumb { background: #334155; border-radius: 4px; }
        
        /* Animasi Feedback */
        .flash-green { animation: fGreen 0.3s ease-out; }
        .flash-red { animation: fRed 0.3s ease-out; }
        @keyframes fGreen { 0% { background-color: rgba(16, 185, 129, 0.4); } 100% { background-color: transparent; } }
        @keyframes fRed { 0% { background-color: rgba(239, 68, 68, 0.4); } 100% { background-color: transparent; } }
        
        .modal-enter { animation: mEnter 0.2s cubic-bezier(0.175, 0.885, 0.32, 1.275) forwards; }
        @keyframes mEnter { from { opacity: 0; transform: scale(0.9); } to { opacity: 1; transform: scale(1); } }
    </style>
</head>
<body class="font-sans text-slate-300 min-h-screen flex flex-col relative selection:bg-k_blue selection:text-white pb-32">

    <!-- ========================================== -->
    <!-- HEADER: IDENTITAS & STATUS                 -->
    <!-- ========================================== -->
    <header class="bg-k_card border-b border-k_border sticky top-0 z-40 shadow-xl backdrop-blur-md bg-opacity-90">
        <div class="px-4 py-3 flex justify-between items-center">
            <div>
                <div class="text-[9px] font-black text-slate-500 uppercase tracking-widest mb-0.5">Piala Tugu Muda Cup 2026</div>
                <div class="flex items-center gap-2">
                    <span class="bg-slate-800 border border-slate-700 text-white text-xs font-bold px-2 py-1 rounded shadow-inner"><?= $court_aktif ?></span>
                    <span class="text-sm font-bold text-slate-200"><?= $wasit_aktif ?></span>
                </div>
            </div>
            <div class="flex items-center gap-2 bg-green-950/30 border border-green-900/50 px-3 py-1.5 rounded-full">
                <span class="w-2 h-2 rounded-full bg-k_green animate-pulse shadow-[0_0_8px_#10b981]"></span>
                <span class="text-[10px] font-bold text-k_green uppercase tracking-wider">Terkoneksi</span>
            </div>
        </div>
        
        <!-- Info Kenshi Aktif -->
        <div class="px-4 py-3 bg-gradient-to-r from-blue-900/20 to-transparent border-t border-slate-800 flex justify-between items-center">
            <div>
                <div class="text-[10px] font-bold text-k_blue uppercase tracking-widest mb-1"><?= $data_partai['kategori'] ?></div>
                <div class="text-base font-black text-white leading-none"><?= $data_partai['nama'] ?></div>
            </div>
            <div class="text-right">
                <div class="text-[9px] font-bold text-slate-500 uppercase tracking-widest">Kontingen</div>
                <div class="text-xs font-bold text-slate-400"><?= $data_partai['kontingen'] ?></div>
            </div>
        </div>
    </header>

    <!-- ========================================== -->
    <!-- MAIN CONTENT: ENGINE PENILAIAN             -->
    <!-- ========================================== -->
    <main class="flex-1 p-2 md:p-4 w-full max-w-2xl mx-auto space-y-6 mt-4">
        
        <!-- SECTION: KOMPOSISI WAZA -->
        <div>
            <h2 class="px-2 mb-3 text-[11px] font-black text-slate-500 uppercase tracking-widest flex items-center gap-2">
                <span class="w-4 h-px bg-slate-600"></span> KOMPOSISI WAZA (6 Komponen)
            </h2>
            <div id="container-waza" class="space-y-3">
                <!-- Injected via JS -->
            </div>
        </div>

        <!-- SECTION: EKSPRESI & KERAPIAN -->
        <div>
            <h2 class="px-2 mb-3 text-[11px] font-black text-slate-500 uppercase tracking-widest flex items-center gap-2">
                <span class="w-4 h-px bg-slate-600"></span> EKSPRESI & KERAPIAN (4 Komponen)
            </h2>
            <div id="container-ekspresi" class="space-y-3">
                <!-- Injected via JS -->
            </div>
        </div>

    </main>

    <!-- ========================================== -->
    <!-- STICKY FOOTER: PANEL EKSEKUSI              -->
    <!-- ========================================== -->
    <footer class="fixed bottom-0 left-0 w-full bg-k_card/95 backdrop-blur-md border-t border-k_border p-4 z-50 shadow-[0_-10px_20px_rgba(0,0,0,0.3)]">
        <div class="max-w-2xl mx-auto flex items-center gap-4">
            
            <!-- Layar Total -->
            <div class="bg-k_bg border border-slate-700 rounded-xl px-5 py-2 flex flex-col items-center justify-center min-w-[120px] shadow-inner relative overflow-hidden">
                <div class="absolute top-0 w-full h-1 bg-k_blue"></div>
                <span class="text-[9px] font-black text-slate-500 uppercase tracking-widest mt-1">Total Bersih</span>
                <span id="display-total" class="text-4xl font-black text-white leading-none mt-1 tabular-nums tracking-tighter">80.0</span>
            </div>
            
            <!-- Tombol Kunci Nilai -->
            <button onclick="triggerModal()" class="flex-1 bg-k_blue hover:bg-blue-500 active:bg-blue-600 text-white font-black text-sm py-5 rounded-xl shadow-lg shadow-blue-900/50 transition-transform active:scale-[0.97] flex items-center justify-center gap-3 uppercase tracking-widest relative overflow-hidden">
                <svg class="w-5 h-5 relative z-10" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"></path></svg>
                <span class="relative z-10">KUNCI & KIRIM</span>
            </button>
        </div>
    </footer>

    <!-- ========================================== -->
    <!-- MODAL KONFIRMASI KEAMANAN                  -->
    <!-- ========================================== -->
    <div id="modal-confirm" class="fixed inset-0 bg-black/80 z-[60] hidden flex-col justify-end sm:justify-center items-center p-4 backdrop-blur-sm transition-opacity">
        <div class="bg-k_card border border-k_border rounded-3xl w-full max-w-sm overflow-hidden shadow-2xl modal-enter mb-6 sm:mb-0">
            
            <div class="p-6 text-center border-b border-k_border bg-slate-900/50">
                <div class="w-16 h-16 bg-yellow-500/10 border border-yellow-500/30 rounded-full flex items-center justify-center mx-auto mb-4">
                    <svg class="w-8 h-8 text-yellow-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
                </div>
                <h3 class="text-xl font-black text-white mb-1 tracking-wide">Konfirmasi Final</h3>
                <p class="text-xs text-slate-400 leading-relaxed">Nilai akan dikirim ke Meja Inspektur. Tindakan ini tidak dapat dibatalkan dari perangkat Anda.</p>
            </div>

            <div class="p-6 bg-k_card">
                <div class="flex justify-between items-center mb-6 bg-k_bg border border-k_border p-4 rounded-xl">
                    <span class="text-xs font-bold text-slate-500 uppercase tracking-widest">Skor Akhir</span>
                    <span id="modal-score" class="text-3xl font-black text-k_green tabular-nums">80.0</span>
                </div>
                
                <div class="flex gap-3">
                    <button onclick="closeModal()" class="w-1/3 py-4 bg-slate-800 text-slate-300 font-bold rounded-xl text-sm active:bg-slate-700 transition-colors uppercase tracking-wider">Batal</button>
                    <button onclick="submitDataToServer()" class="w-2/3 py-4 bg-k_green text-white font-black rounded-xl text-sm shadow-lg shadow-green-900/40 active:bg-green-500 transition-colors uppercase tracking-widest flex justify-center items-center gap-2">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                        SAHKAN
                    </button>
                </div>
            </div>

        </div>
    </div>

    <!-- ========================================== -->
    <!-- ENGINE JAVASCRIPT                          -->
    <!-- ========================================== -->
    <script>
        /** 
         * STRUKTUR DATA REGULASI EMBU 
         * Sesuai ketentuan: Min 6.0, Max 10.0 (Step 0.5)
         */
        const CONFIG = { min: 6.0, max: 10.0, step: 0.5 };

        const WAZA_ITEMS = [
            { id: 'w1', label: 'Susunan Waza Ke-1' },
            { id: 'w2', label: 'Susunan Waza Ke-2' },
            { id: 'w3', label: 'Susunan Waza Ke-3' },
            { id: 'w4', label: 'Susunan Waza Ke-4' },
            { id: 'w5', label: 'Susunan Waza Ke-5' },
            { id: 'w6', label: 'Susunan Waza Ke-6' }
        ];

        const EKSPRESI_ITEMS = [
            { id: 'e1', label: 'Rangkaian, Irama, Harmoni' },
            { id: 'e2', label: 'Tai Gamae, Kuda-kuda, Keindahan' },
            { id: 'e3', label: 'Energi, Kiai, Ketrampilan' },
            { id: 'e4', label: 'Nafas, Pandangan Mata, Zanshin' }
        ];

        // State Management
        const scoreState = {};

        /**
         * FUNGSI RENDER COMPONENT
         * Menghasilkan Card UI dengan area sentuh (touch target) yang besar
         */
        function renderScoreCard(item, containerId) {
            scoreState[item.id] = 8.0; // Default Standard Score
            
            const html = `
                <div id="card_${item.id}" class="bg-k_card border border-k_border rounded-xl overflow-hidden shadow-md flex items-stretch h-20 transition-colors">
                    
                    <!-- Tombol Minus Kiri (Area Sentuh Sangat Besar) -->
                    <button onclick="modifyScore('${item.id}', -${CONFIG.step})" class="w-16 md:w-20 bg-slate-900/50 hover:bg-k_red/20 text-k_red active:bg-k_red active:text-white flex items-center justify-center transition-colors focus:outline-none border-r border-k_border">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M20 12H4"></path></svg>
                    </button>
                    
                    <!-- Label & Display Nilai -->
                    <div class="flex-1 flex flex-col justify-center px-4 py-2">
                        <div class="text-[10px] font-bold text-slate-500 uppercase tracking-widest leading-tight mb-1 truncate">${item.label}</div>
                        <div class="text-2xl font-black text-white tabular-nums tracking-tighter" id="val_${item.id}">8.0</div>
                    </div>
                    
                    <!-- Tombol Plus Kanan (Area Sentuh Sangat Besar) -->
                    <button onclick="modifyScore('${item.id}', ${CONFIG.step})" class="w-16 md:w-20 bg-slate-900/50 hover:bg-k_green/20 text-k_green active:bg-k_green active:text-white flex items-center justify-center transition-colors focus:outline-none border-l border-k_border">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M12 4v16m8-8H4"></path></svg>
                    </button>
                    
                </div>
            `;
            document.getElementById(containerId).insertAdjacentHTML('beforeend', html);
        }

        function initDashboard() {
            WAZA_ITEMS.forEach(item => renderScoreCard(item, 'container-waza'));
            EKSPRESI_ITEMS.forEach(item => renderScoreCard(item, 'container-ekspresi'));
            calculateGrandTotal();
        }

        /**
         * LOGIKA KALKULASI & HAPTIC FEEDBACK
         */
        function modifyScore(id, stepAmount) {
            let current = scoreState[id];
            let next = current + stepAmount;
            
            // Validasi Boundary
            if(next >= CONFIG.min && next <= CONFIG.max) {
                scoreState[id] = next;
                
                // Format decimal (8.0, 8.5, etc)
                document.getElementById(`val_${id}`).innerText = next.toFixed(1);
                
                // Visual Feedback Animation
                const card = document.getElementById(`card_${id}`);
                const animClass = stepAmount > 0 ? 'flash-green' : 'flash-red';
                
                card.classList.remove('flash-green', 'flash-red');
                void card.offsetWidth; // Trigger reflow
                card.classList.add(animClass);
                
                // Haptic Feedback (Getar)
                if(navigator.vibrate) {
                    navigator.vibrate(stepAmount > 0 ? 30 : [20, 20, 20]); 
                }

                calculateGrandTotal();
            } else {
                // Getar panjang jika mentok batas (Error feedback)
                if(navigator.vibrate) navigator.vibrate(100); 
            }
        }

        function calculateGrandTotal() {
            let total = Object.values(scoreState).reduce((a, b) => a + b, 0);
            document.getElementById('display-total').innerText = total.toFixed(1);
        }

        /**
         * KONTROL MODAL & SUBMISSION
         */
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
            // Ubah tombol menjadi loading state
            const btnSubmit = event.currentTarget;
            btnSubmit.innerHTML = `<svg class="animate-spin h-5 w-5 text-white" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg> MEMPROSES...`;
            
            // Simulasi API Request (Ganti dengan Fetch/Axios ke Backend/Pusher)
            setTimeout(() => {
                closeModal();
                btnSubmit.innerHTML = `<svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg> SAHKAN`;
                
                // Ubah UI total jadi sukses
                const totalDisplay = document.getElementById('display-total');
                totalDisplay.classList.replace('text-white', 'text-k_green');
                totalDisplay.innerText = "TERKIRIM ✓";
                
                if(navigator.vibrate) navigator.vibrate([100, 50, 100, 50, 200]); // Getaran sukses
                
                // Reset setelah 3 detik
                setTimeout(() => {
                    totalDisplay.classList.replace('text-k_green', 'text-white');
                    calculateGrandTotal();
                }, 3000);

            }, 1200);
        }

        // Boot aplikasi
        window.addEventListener('DOMContentLoaded', initDashboard);
    </script>
</body>
</html>