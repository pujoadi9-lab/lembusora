<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/config.php';

$secretFile = __DIR__ . '/pengesahan_mobile_secret.php';
if (!is_file($secretFile)) {
    http_response_code(500);
    exit('Konfigurasi scanner mobile belum terpasang.');
}
require_once $secretFile;

$courtId = max(1, (int)($_GET['court_id'] ?? 1));
$pesertaId = (int)($_GET['peserta_id'] ?? 0);
$exp = (int)($_GET['exp'] ?? 0);
$token = trim((string)($_GET['token'] ?? ''));

$valid = false;
$error = '';
if ($pesertaId <= 0 || $exp <= 0 || $token === '') {
    $error = 'Link scanner tidak lengkap.';
} elseif ($exp < time()) {
    $error = 'Link scanner sudah kedaluwarsa. Buka Panel Pengesahan di laptop lalu scan QR yang baru.';
} elseif (!defined('PENGESAHAN_MOBILE_SECRET')) {
    $error = 'Secret scanner tidak tersedia.';
} else {
    $payload = $courtId . ':' . $pesertaId . ':' . $exp;
    $expected = hash_hmac('sha256', $payload, (string)PENGESAHAN_MOBILE_SECRET);
    $valid = hash_equals($expected, $token);
    if (!$valid) $error = 'Token scanner tidak valid.';
}

$match = null;
if ($valid) {
    try {
        $st = $pdo->prepare("
            SELECT rd.id, rd.court, rd.urutan, rd.keterangan_partai,
                   rd.atlet_merah, rd.kontingen_merah,
                   rd.atlet_putih, rd.kontingen_putih,
                   mk.nama_kategori, mk.jenis_lomba
            FROM rundown_detail rd
            LEFT JOIN master_kelas mk ON mk.id = rd.master_kelas_id
            WHERE rd.id = ? LIMIT 1
        ");
        $st->execute([$pesertaId]);
        $match = $st->fetch(PDO::FETCH_ASSOC) ?: null;

        if (!$match) {
            $valid = false;
            $error = 'Partai tidak ditemukan.';
        } elseif ((int)($match['court'] ?? 0) > 0 && (int)$match['court'] !== $courtId) {
            $valid = false;
            $error = 'Court pada QR tidak sesuai dengan partai.';
        }
    } catch (Throwable $e) {
        $valid = false;
        $error = 'Gagal membaca data pertandingan.';
    }
}

$gameLabel = '';
if ($match) {
    $ket = trim((string)($match['keterangan_partai'] ?? ''));
    if (preg_match('/G-?\s*(\d+)/i', $ket, $m)) $gameLabel = 'G-' . (int)$m[1];
    elseif (!empty($match['urutan'])) $gameLabel = 'Partai #' . (int)$match['urutan'];
}
$courtCode = chr(64 + min(26, max(1, $courtId)));
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#070b14">
    <title>Scanner Pengesahan - Court <?= htmlspecialchars($courtCode) ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html5-qrcode/2.3.8/html5-qrcode.min.js"></script>
    <style>
        html,body{background:#070b14;color:#f8fafc;min-height:100%;font-family:Arial,sans-serif}
        #reader video{border-radius:14px!important}
        .safe-bottom{padding-bottom:max(16px,env(safe-area-inset-bottom))}
    </style>
</head>
<body class="min-h-screen">
<?php if (!$valid): ?>
    <main class="min-h-screen flex items-center justify-center p-5">
        <div class="w-full max-w-md bg-slate-900 border border-red-900/60 rounded-2xl p-6 text-center shadow-2xl">
            <div class="text-5xl mb-4">⚠️</div>
            <h1 class="text-lg font-black uppercase">Scanner Tidak Dapat Dibuka</h1>
            <p class="text-sm text-slate-400 mt-3"><?= htmlspecialchars($error) ?></p>
        </div>
    </main>
<?php else: ?>
    <header class="sticky top-0 z-20 bg-[#0d1522]/95 backdrop-blur border-b border-slate-800 p-4">
        <div class="max-w-xl mx-auto">
            <div class="flex items-center justify-between gap-3">
                <div>
                    <div class="text-[10px] uppercase font-black tracking-widest text-cyan-400">Scanner Pengesahan</div>
                    <div class="font-black text-lg">COURT <?= htmlspecialchars($courtCode) ?> · <?= htmlspecialchars($gameLabel) ?></div>
                </div>
                <div class="px-3 py-1 rounded-full bg-emerald-950 border border-emerald-800 text-emerald-400 text-[10px] font-black">SESI VALID</div>
            </div>
            <div class="mt-3 text-xs text-slate-300 font-bold"><?= htmlspecialchars((string)($match['nama_kategori'] ?? '')) ?></div>
            <div class="mt-1 grid grid-cols-[1fr_auto_1fr] gap-2 items-center text-[11px]">
                <div class="rounded-lg bg-red-950/40 border border-red-900/50 p-2 text-red-300 font-black text-center">
                    <?= htmlspecialchars((string)($match['kontingen_merah'] ?: $match['atlet_merah'] ?: '-')) ?>
                </div>
                <div class="text-slate-500 font-black">VS</div>
                <div class="rounded-lg bg-slate-100 border border-slate-300 p-2 text-slate-900 font-black text-center">
                    <?= htmlspecialchars((string)($match['kontingen_putih'] ?: $match['atlet_putih'] ?: '-')) ?>
                </div>
            </div>
        </div>
    </header>

    <main class="max-w-xl mx-auto p-4 space-y-4 safe-bottom">
        <section class="bg-slate-900 border border-slate-800 rounded-2xl p-4 shadow-xl">
            <div class="flex items-center justify-between gap-3 mb-3">
                <div>
                    <h2 class="font-black text-sm uppercase">📷 Kamera Scanner</h2>
                    <p class="text-[11px] text-slate-400 mt-1">Scan ID Card Official/Manager/Pelatih atau Wasit.</p>
                </div>
                <span id="scanStatusBadge" class="text-[10px] font-black px-2.5 py-1 rounded-full bg-slate-800 text-slate-300">STANDBY</span>
            </div>

            <div id="reader" class="w-full min-h-[270px] bg-black rounded-2xl overflow-hidden border border-slate-700"></div>

            <div class="grid grid-cols-2 gap-2 mt-3">
                <button type="button" onclick="mulaiScanner()" class="rounded-xl bg-emerald-600 active:bg-emerald-500 py-3 font-black text-xs uppercase">▶ Mulai Scan</button>
                <button type="button" onclick="stopScanner()" class="rounded-xl bg-red-600 active:bg-red-500 py-3 font-black text-xs uppercase">■ Stop</button>
            </div>
            <div id="mobileStatus" class="mt-3 rounded-xl bg-slate-950 border border-slate-800 p-3 text-xs text-slate-400">
                Tekan <b>Mulai Scan</b> dan izinkan akses kamera.
            </div>
        </section>

        <section class="grid grid-cols-1 gap-3">
            <div class="bg-slate-900 border border-red-900/40 rounded-xl p-3">
                <h3 class="text-xs font-black text-red-400 uppercase mb-2">🔴 Kontingen Pita Merah</h3>
                <div id="listPihakMerah" class="space-y-2 text-xs"><div class="text-slate-500 italic">Belum ada scan.</div></div>
            </div>
            <div class="bg-slate-900 border border-slate-600 rounded-xl p-3">
                <h3 class="text-xs font-black text-slate-200 uppercase mb-2">⚪ Kontingen Pita Putih</h3>
                <div id="listPihakPutih" class="space-y-2 text-xs"><div class="text-slate-500 italic">Belum ada scan.</div></div>
            </div>
            <div class="bg-slate-900 border border-purple-900/50 rounded-xl p-3">
                <h3 class="text-xs font-black text-purple-400 uppercase mb-2">⚖️ Wasit Pemimpin</h3>
                <div id="listPihakWasit" class="space-y-2 text-xs"><div class="text-slate-500 italic">Belum ada scan.</div></div>
            </div>
        </section>

        <div class="rounded-xl border border-cyan-900/50 bg-cyan-950/30 p-3 text-[11px] leading-relaxed text-cyan-200">
            Hasil scan tersimpan ke Panel Pengesahan yang sama. Laptop Panitera akan memperbarui daftar secara otomatis.
        </div>
    </main>

<script>
const pesertaId = <?= (int)$pesertaId ?>;
const courtId = <?= (int)$courtId ?>;

let html5Qr = null;
let scanning = false;
let lastText = '';
let lastAt = 0;
let submitting = false;

function setStatus(text, type='normal') {
    const el = document.getElementById('mobileStatus');
    const badge = document.getElementById('scanStatusBadge');
    if (el) el.textContent = text;
    if (badge) {
        badge.textContent = type === 'scan' ? 'SCANNING' : (type === 'ok' ? 'BERHASIL' : (type === 'err' ? 'GAGAL' : 'STANDBY'));
        badge.className = 'text-[10px] font-black px-2.5 py-1 rounded-full ' +
            (type === 'scan' ? 'bg-blue-950 text-blue-300 border border-blue-800' :
             type === 'ok' ? 'bg-emerald-950 text-emerald-300 border border-emerald-800' :
             type === 'err' ? 'bg-red-950 text-red-300 border border-red-800' :
             'bg-slate-800 text-slate-300');
    }
}

function beep() {
    try {
        const ctx = new (window.AudioContext || window.webkitAudioContext)();
        const osc = ctx.createOscillator();
        const gain = ctx.createGain();
        osc.type = 'sine';
        osc.frequency.value = 880;
        gain.gain.value = 0.08;
        osc.connect(gain); gain.connect(ctx.destination);
        osc.start(); osc.stop(ctx.currentTime + 0.09);
    } catch(e) {}
}

async function mulaiScanner() {
    if (scanning) return;
    if (!html5Qr) html5Qr = new Html5Qrcode('reader');

    try {
        await html5Qr.start(
            { facingMode: 'environment' },
            { fps: 24, qrbox: { width: 250, height: 250 }, aspectRatio: 1.0 },
            onScan,
            () => {}
        );
        scanning = true;
        setStatus('Kamera aktif. Arahkan ke barcode ID Card.', 'scan');
    } catch (e) {
        setStatus('Kamera gagal dibuka. Pastikan izin kamera diberikan dan halaman menggunakan HTTPS.', 'err');
    }
}

async function stopScanner() {
    if (html5Qr && scanning) {
        try { await html5Qr.stop(); } catch(e) {}
    }
    scanning = false;
    setStatus('Scanner berhenti.', 'normal');
}

function onScan(decodedText) {
    const now = Date.now();
    if (submitting) return;
    if (decodedText === lastText && (now - lastAt) < 1800) return;

    lastText = decodedText;
    lastAt = now;
    if (navigator.vibrate) navigator.vibrate(100);
    beep();
    kirimBarcode(decodedText);
}

let pengesahanEndpoint = '';

async function parseJsonResponse(res, endpointName) {
    const raw = await res.text();
    let data = null;
    try {
        data = JSON.parse(raw);
    } catch (e) {
        const ringkas = raw.replace(/\s+/g, ' ').trim().slice(0, 180);
        throw new Error(
            `${endpointName} memberi respons non-JSON (HTTP ${res.status})` +
            (ringkas ? `: ${ringkas}` : '')
        );
    }

    if (!res.ok) {
        throw new Error(data.message || `${endpointName} HTTP ${res.status}`);
    }
    return data;
}

async function detectPengesahanEndpoint() {
    const candidates = [
        'proses_scan_pengesahan_fix.php',
        'proses_scan_pengesahan.php'
    ];

    let lastError = '';
    for (const endpoint of candidates) {
        try {
            const res = await fetch(`${endpoint}?ping=1&_=${Date.now()}`, {
                method: 'GET',
                cache: 'no-store',
                credentials: 'same-origin'
            });
            const data = await parseJsonResponse(res, endpoint);
            if (data && data.status === 'success' && data.ping === 'ok') {
                pengesahanEndpoint = endpoint;
                return endpoint;
            }
        } catch (e) {
            lastError = e && e.message ? e.message : String(e);
        }
    }

    throw new Error(lastError || 'Endpoint proses pengesahan tidak ditemukan.');
}

async function ensurePengesahanEndpoint() {
    if (pengesahanEndpoint) return pengesahanEndpoint;
    return await detectPengesahanEndpoint();
}

async function kirimBarcode(barcode) {
    submitting = true;
    setStatus('Memproses barcode: ' + barcode, 'scan');

    const fd = new FormData();
    fd.append('peserta_id', String(pesertaId));
    fd.append('court_id', String(courtId));
    fd.append('barcode', barcode);

    try {
        const endpoint = await ensurePengesahanEndpoint();
        const res = await fetch(endpoint, {
            method: 'POST',
            body: fd,
            cache: 'no-store',
            credentials: 'same-origin'
        });
        const data = await parseJsonResponse(res, endpoint);

        if (data.status === 'success') {
            setStatus('✅ ' + data.message, 'ok');
            await muatDaftar();
            if (navigator.vibrate) navigator.vibrate([70, 50, 70]);
        } else {
            setStatus('⚠ ' + (data.message || 'Barcode gagal diproses.'), 'err');
        }
    } catch (e) {
        // Jika endpoint yang tadinya aktif hilang/berubah, reset agar percobaan berikutnya mendeteksi ulang.
        pengesahanEndpoint = '';
        const msg = e && e.message ? e.message : String(e);
        setStatus('⚠ ' + msg, 'err');
    } finally {
        setTimeout(() => { submitting = false; }, 500);
    }
}

function approvalCard(item) {
    let roleValue = String(item.role || '');
    let parts = roleValue.split('|');
    let realRole = parts[1] || roleValue || 'Pihak';
    return `
        <div class="bg-slate-950 border border-slate-800 p-2.5 rounded-lg">
            <div class="font-black text-white uppercase text-[11px]">${item.identifier || '-'}</div>
            <div class="text-[9px] text-amber-400 uppercase font-extrabold mt-1">${realRole}</div>
            <div class="text-emerald-400 text-[10px] font-black mt-1">✅ SETUJU</div>
        </div>`;
}

async function muatDaftar() {
    const merah = document.getElementById('listPihakMerah');
    const putih = document.getElementById('listPihakPutih');
    const wasit = document.getElementById('listPihakWasit');

    try {
        const res = await fetch(`api_get_pengesahan.php?peserta_id=${encodeURIComponent(pesertaId)}&_=${Date.now()}`, { cache: 'no-store' });
        const data = await res.json();

        let hm = '', hp = '', hw = '';
        if (data.status === 'success' && Array.isArray(data.items)) {
            data.items.forEach(item => {
                const category = String(item.role || '').split('|')[0] || 'merah';
                const card = approvalCard(item);
                if (category === 'putih') hp += card;
                else if (category === 'wasit') hw += card;
                else hm += card;
            });
        }

        if (merah) merah.innerHTML = hm || '<div class="text-slate-500 italic">Belum ada scan.</div>';
        if (putih) putih.innerHTML = hp || '<div class="text-slate-500 italic">Belum ada scan.</div>';
        if (wasit) wasit.innerHTML = hw || '<div class="text-slate-500 italic">Belum ada scan.</div>';
    } catch(e) {}
}

muatDaftar();

(async function initBackendStatus(){
    try {
        const ep = await detectPengesahanEndpoint();
        setStatus(`Server pengesahan siap (${ep}). Tekan Mulai Scan.`, 'normal');
    } catch (e) {
        setStatus('⚠ Server pengesahan belum siap: ' + (e.message || e), 'err');
    }
})();
</script>
<?php endif; ?>
</body>
</html>
