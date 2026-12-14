<?php
/**
 * MassKenshi V60 - Randori Pool Engine Installer
 *
 * Target:
 *   - drawing_bagan.php
 *   - proses_simpan_drawing.php
 *
 * Aturan struktur Randori:
 *   1-8   peserta = 1 pool (engine pertandingan existing tetap dipakai)
 *   9-16  peserta = 2 pool, crossover SF -> Final
 *   17-32 peserta = 4 pool, crossover QF -> SF -> Final
 *   >32   peserta = drawing otomatis diblokir untuk keputusan panitia
 *
 * Sistem pertandingan authoritative (gugur / double_elim) TIDAK diganti oleh pool.
 * Pool hanya struktur drawing. Nomor G-x dibuat unik global pada tampilan V60.
 *
 * Cara menjalankan dari browser:
 *   PATCH_V60_RANDORI_POOL.php?run=V60
 */

declare(strict_types=1);
header('Content-Type: text/plain; charset=utf-8');

$run = strtoupper(trim((string)($_GET['run'] ?? ($_POST['run'] ?? ''))));
if (PHP_SAPI !== 'cli' && $run !== 'V60') {
    echo "MassKenshi V60 - Randori Pool Engine\n\n";
    echo "Installer belum dijalankan.\n";
    echo "Buka kembali file ini dengan parameter: ?run=V60\n";
    echo "Contoh: https://domain-anda/.../PATCH_V60_RANDORI_POOL.php?run=V60\n";
    exit;
}

$baseDir = __DIR__;
$drawingFile = $baseDir . DIRECTORY_SEPARATOR . 'drawing_bagan.php';
$saveFile = $baseDir . DIRECTORY_SEPARATOR . 'proses_simpan_drawing.php';

function v60Fail(string $message): void {
    echo "[GAGAL] {$message}\n";
    exit(1);
}

function v60Backup(string $path): string {
    $stamp = date('Ymd_His');
    $backup = $path . '.bak_v60_' . $stamp;
    if (!copy($path, $backup)) {
        v60Fail('Tidak dapat membuat backup: ' . basename($path));
    }
    return $backup;
}

function v60ReplaceOnce(string $src, string $needle, string $replacement, string $label): string {
    $pos = strpos($src, $needle);
    if ($pos === false) {
        v60Fail("Anchor tidak ditemukan untuk {$label}. Source kemungkinan berbeda versi; tidak ada file yang ditimpa.");
    }
    return substr($src, 0, $pos) . $replacement . substr($src, $pos + strlen($needle));
}

function v60RegexOnce(string $src, string $pattern, string $replacement, string $label): string {
    $count = 0;
    $out = preg_replace($pattern, $replacement, $src, 1, $count);
    if ($out === null || $count !== 1) {
        v60Fail("Anchor regex tidak cocok tepat satu kali untuk {$label}. Source tidak diubah.");
    }
    return $out;
}

if (!is_file($drawingFile)) v60Fail('drawing_bagan.php tidak ditemukan pada folder installer.');
if (!is_file($saveFile)) v60Fail('proses_simpan_drawing.php tidak ditemukan pada folder installer.');
if (!is_readable($drawingFile) || !is_writable($drawingFile)) v60Fail('drawing_bagan.php harus dapat dibaca dan ditulis.');
if (!is_readable($saveFile) || !is_writable($saveFile)) v60Fail('proses_simpan_drawing.php harus dapat dibaca dan ditulis.');

$drawing = file_get_contents($drawingFile);
$save = file_get_contents($saveFile);
if ($drawing === false || $save === false) v60Fail('Gagal membaca source target.');

if (strpos($drawing, 'MASSKENSHI V60 RANDORI POOL ENGINE') !== false && strpos($save, 'MASSKENSHI V60 RANDORI POOL SAVE') !== false) {
    echo "[OK] Patch V60 sudah terpasang. Tidak ada perubahan ulang.\n";
    exit;
}

// Guard versi dasar yang dibutuhkan V60.
foreach ([
    "require_once __DIR__ . '/aturan_pool.php';",
    'mkV58ResolveSistemKelas',
    'function renderSingleElimination',
    'function renderDoubleElimination',
    'async function lakukanDrawing()',
    'function renderBaganOtomatis',
] as $must) {
    if (strpos($drawing, $must) === false) {
        v60Fail('drawing_bagan.php belum memiliki baseline V58 yang dibutuhkan: ' . $must);
    }
}
foreach (['mkV58ResolveSistemKelas', 'kelas_rule_snapshot', "require_once __DIR__ . '/aturan_pool.php';"] as $must) {
    if (strpos($save, $must) === false) {
        v60Fail('proses_simpan_drawing.php belum memiliki baseline V58 yang dibutuhkan: ' . $must);
    }
}

// Kerjakan di memory dahulu. Backup + write baru dilakukan setelah semua anchor lolos.
$drawingNew = $drawing;
$saveNew = $save;

// -----------------------------------------------------------------------------
// DRAWING: marker versi.
// -----------------------------------------------------------------------------
$drawingNew = v60ReplaceOnce(
    $drawingNew,
    "<?php\n",
    "<?php\n// MASSKENSHI V60 RANDORI POOL ENGINE - struktur pool terpisah dari sistem authoritative.\n",
    'marker V60 drawing'
);

// -----------------------------------------------------------------------------
// DRAWING: Double Elimination >8 boleh bila Randori memakai struktur multi-pool.
// Untuk non-Randori batas existing tetap dipertahankan.
// -----------------------------------------------------------------------------
$oldDoubleDrawing = <<<'OLD'
        if (!$drawing_rule_blocked && $active_system_db === 'double_elim' && count($peserta_lolos) > 8) {
OLD;
$newDoubleDrawing = <<<'NEW'
        if (!$drawing_rule_blocked && $active_system_db === 'double_elim' && count($peserta_lolos) > 8 && !$is_randori) {
NEW;
$drawingNew = v60ReplaceOnce($drawingNew, $oldDoubleDrawing, $newDoubleDrawing, 'guard Double Eliminasi V60');

// -----------------------------------------------------------------------------
// DRAWING: metadata pool sekarang juga dihitung untuk Randori.
// >32 diblokir keras agar panitia mengambil keputusan manual.
// -----------------------------------------------------------------------------
$oldPoolMeta = <<<'OLD'
    // Panel pool hanya menjadi informasi pembagian; tidak lagi menentukan sistem kelas.
    if ($active_system_db === 'pool' || $active_system_db === 'dua_kali') {
        $aturan_pool_aktif = mkAturanPool($jenis_lomba_terpilih, count($peserta_lolos));
    }
OLD;
$newPoolMeta = <<<'NEW'
    // MASSKENSHI V60 RANDORI POOL ENGINE
    // Pool adalah STRUKTUR DRAWING, bukan pengganti sistem authoritative kelas.
    // Sistem gugur / double eliminasi tetap berasal dari Snapshot -> Override -> Pengaturan Aktif.
    if ($is_randori || $active_system_db === 'pool' || $active_system_db === 'dua_kali') {
        $aturan_pool_aktif = mkAturanPool(
            $jenis_lomba_terpilih,
            count($peserta_lolos),
            $config_aturan_aktif ?? null
        );
    }

    if ($is_randori) {
        $v60JumlahPool = (int)($aturan_pool_aktif['jumlah_pool'] ?? 0);
        $v60JumlahPeserta = count($peserta_lolos);
        if ($v60JumlahPeserta > 32 || !in_array($v60JumlahPool, [1,2,4], true)) {
            $drawing_rule_blocked = true;
            $drawing_rule_block_message = 'Randori lebih dari 32 peserta atau struktur pool tidak valid. Drawing otomatis dihentikan dan memerlukan keputusan panitia.';
        }
    }
NEW;
$drawingNew = v60ReplaceOnce($drawingNew, $oldPoolMeta, $newPoolMeta, 'metadata Randori pool');

// -----------------------------------------------------------------------------
// DRAWING: jumlahPoolAktif mendukung 1 pool untuk Randori.
// -----------------------------------------------------------------------------
$oldJumlahPool = <<<'OLD'
        function jumlahPoolAktif() {
            const n = Number(aturanPoolAktif?.jumlah_pool || 0);
            if (n >= 2 && n <= 4) return n;
            return 2;
        }
OLD;
$newJumlahPool = <<<'NEW'
        function jumlahPoolAktif() {
            const n = Number(aturanPoolAktif?.jumlah_pool || 0);
            if (isRandori && [1, 2, 4].includes(n)) return n;
            if (n >= 2 && n <= 4) return n;
            return isRandori ? 1 : 2;
        }
NEW;
$drawingNew = v60ReplaceOnce($drawingNew, $oldJumlahPool, $newJumlahPool, 'jumlahPoolAktif V60');

// -----------------------------------------------------------------------------
// DRAWING: restore audit main V60 memakai global_order jika payload berbentuk object.
// -----------------------------------------------------------------------------
$oldMapAudit = <<<'OLD'
        function mapAuditOrderToPeserta(rows) {
            if (!Array.isArray(rows)) return [];
            return rows.map(r => pesertaData.find(p => String(p.id) === String(r.id))).filter(Boolean);
        }
OLD;
$newMapAudit = <<<'NEW'
        function mapAuditOrderToPeserta(rows) {
            // V60: audit Randori multi-pool menyimpan object agar pool A-D ikut diaudit,
            // sementara urutan global tetap menjadi sumber deterministik untuk penyimpanan legacy.
            if (!Array.isArray(rows) && rows && rows.type === 'randori_pool_v60') {
                rows = Array.isArray(rows.global_order) ? rows.global_order : [];
            }
            if (!Array.isArray(rows)) return [];
            return rows.map(r => pesertaData.find(p => String(p.id) === String(r.id))).filter(Boolean);
        }
NEW;
$drawingNew = v60ReplaceOnce($drawingNew, $oldMapAudit, $newMapAudit, 'restore audit V60');

// -----------------------------------------------------------------------------
// DRAWING: engine V60. Disisipkan sebelum lakukanDrawing() existing.
// -----------------------------------------------------------------------------
$v60Js = <<<'JS'
        // =====================================================================
        // MASSKENSHI V60 RANDORI POOL ENGINE
        // - 1-8   : 1 pool, engine existing (single/double) tetap dipakai.
        // - 9-16  : 2 pool, masing-masing single elimination, crossover SF -> Final.
        // - 17-32 : 4 pool, masing-masing single elimination, crossover QF -> SF -> Final.
        // - G-x unik global: Pool A -> Pool B -> Pool C -> Pool D -> Final Stage.
        // - Pool tidak mengubah kode sistem authoritative (gugur/double_elim).
        // =====================================================================
        function v60RandoriPoolCount() {
            if (!isRandori) return 1;
            const n = Number(aturanPoolAktif?.jumlah_pool || 0);
            return [1, 2, 4].includes(n) ? n : 0;
        }

        function v60RandoriMultiPool() {
            return isRandori && v60RandoriPoolCount() > 1;
        }

        function v60RawName(p) {
            if (!p || p.bye) return 'BYE';
            return String(p.nama || '-').trim() || '-';
        }

        function v60Html(value) {
            if (typeof escapeHtmlDetail === 'function') return escapeHtmlDetail(String(value ?? ''));
            return String(value ?? '')
                .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;').replace(/'/g, '&#039;');
        }

        function v60IsDependency(value) {
            return /^(?:Pemenang|Kalah|Juara|Runner(?:-?up)?)\s+/i.test(String(value || '').trim());
        }

        function v60Outcome(gameId, merah, putih) {
            const m = String(merah || 'BYE');
            const p = String(putih || 'BYE');
            const mBye = /^BYE$/i.test(m.trim());
            const pBye = /^BYE$/i.test(p.trim());
            if (!mBye && pBye) return { winner: m, loser: p, sudut: 'merah', auto: true };
            if (mBye && !pBye) return { winner: p, loser: m, sudut: 'putih', auto: true };
            if (mBye && pBye) return { winner: 'BYE', loser: 'BYE', sudut: '', auto: true };
            if (v60IsDependency(m) || v60IsDependency(p)) return { winner: null, loser: null, sudut: '', auto: false };

            const key = `G-${Number(gameId)}`.toUpperCase();
            const dq = Array.isArray(dbRandoriDqOutcomes)
                ? dbRandoriDqOutcomes.find(r => String(r.match_id || '').toUpperCase() === key)
                : null;
            const dqWinner = dq ? String(dq.winner_sudut || '').toLowerCase() : '';
            if (dqWinner === 'merah') return { winner: m, loser: p, sudut: 'merah', auto: false, reason: 'DQ' };
            if (dqWinner === 'putih') return { winner: p, loser: m, sudut: 'putih', auto: false, reason: 'DQ' };

            const official = Array.isArray(dbRandoriOutcomes)
                ? dbRandoriOutcomes.find(r => String(r.match_id || '').toUpperCase() === key)
                : null;
            const officialWinner = official ? String(official.winner_sudut || '').toLowerCase() : '';
            if (officialWinner === 'merah') return { winner: m, loser: p, sudut: 'merah', auto: false, reason: official.decision_reason || '' };
            if (officialWinner === 'putih') return { winner: p, loser: m, sudut: 'putih', auto: false, reason: official.decision_reason || '' };

            const score = Array.isArray(dbScores)
                ? dbScores.find(r => String(r.match_id || '').toUpperCase() === key)
                : null;
            if (score && score.skor_merah !== null && score.skor_putih !== null && score.skor_merah !== '' && score.skor_putih !== '') {
                const sm = Number(score.skor_merah);
                const sp = Number(score.skor_putih);
                if (Number.isFinite(sm) && Number.isFinite(sp)) {
                    if (sm > sp) return { winner: m, loser: p, sudut: 'merah', auto: false };
                    if (sp > sm) return { winner: p, loser: m, sudut: 'putih', auto: false };
                }
            }
            return { winner: null, loser: null, sudut: '', auto: false };
        }

        function v60ScoreFor(gameId, corner) {
            const key = `G-${Number(gameId)}`.toUpperCase();
            const row = Array.isArray(dbScores)
                ? dbScores.find(r => String(r.match_id || '').toUpperCase() === key)
                : null;
            if (!row) return '';
            const val = corner === 'merah' ? row.skor_merah : row.skor_putih;
            return (val === null || val === undefined || val === '') ? '' : String(val);
        }

        function v60MatchCard(gameId, merah, putih, stage, poolLabel = '') {
            const outcome = v60Outcome(gameId, merah, putih);
            const sm = v60ScoreFor(gameId, 'merah');
            const sp = v60ScoreFor(gameId, 'putih');
            const badgeM = outcome.sudut === 'merah' ? '<span class="text-[9px] font-black text-emerald-300">W</span>' : '';
            const badgeP = outcome.sudut === 'putih' ? '<span class="text-[9px] font-black text-emerald-300">W</span>' : '';
            const poolBadge = poolLabel ? `<span class="rounded border border-blue-800 bg-blue-950/40 px-2 py-0.5 text-[9px] font-black text-blue-300">POOL ${v60Html(poolLabel)}</span>` : '';
            return `<div class="rounded-xl border border-bordergray bg-cardbg p-3 shadow-lg min-w-0">
                <div class="mb-2 flex items-center justify-between gap-2 border-b border-bordergray pb-2">
                    <div class="flex items-center gap-2"><span class="text-xs font-black text-kempo_red">G-${Number(gameId)}</span>${poolBadge}</div>
                    <span class="text-[9px] font-black uppercase tracking-wider text-gray-400">${v60Html(stage)}</span>
                </div>
                <div class="space-y-2">
                    <div class="flex items-center gap-2 rounded-lg bg-red-950/20 px-2.5 py-2">
                        <span class="w-5 shrink-0 text-[9px] font-black text-red-300">M</span>
                        <span class="min-w-0 flex-1 truncate text-xs font-bold text-white" title="${v60Html(merah)}">${v60Html(merah)}</span>
                        ${badgeM}<span class="min-w-7 rounded border border-bordergray bg-[#090e18] px-1.5 py-0.5 text-center font-mono text-[10px] font-black text-amber-300">${v60Html(sm || '-')}</span>
                    </div>
                    <div class="flex items-center gap-2 rounded-lg bg-slate-900/50 px-2.5 py-2">
                        <span class="w-5 shrink-0 text-[9px] font-black text-slate-300">P</span>
                        <span class="min-w-0 flex-1 truncate text-xs font-bold text-white" title="${v60Html(putih)}">${v60Html(putih)}</span>
                        ${badgeP}<span class="min-w-7 rounded border border-bordergray bg-[#090e18] px-1.5 py-0.5 text-center font-mono text-[10px] font-black text-amber-300">${v60Html(sp || '-')}</span>
                    </div>
                </div>
            </div>`;
        }

        function v60BuildPoolBracket(label, pesertaPool, startGame) {
            const list = Array.isArray(pesertaPool) ? pesertaPool : [];
            const jumlah = list.length;
            let size = 2;
            while (size < Math.max(2, jumlah)) size *= 2;
            const half = size / 2;
            const slots = list.map(v60RawName);
            while (slots.length < size) slots.push('BYE');

            let game = Number(startGame) || 1;
            let cards = [];
            let current = [];
            let matchups = [];

            for (let i = 0; i < half; i++) {
                const merah = slots[i] || 'BYE';
                const putih = slots[i + half] || 'BYE';
                const id = game++;
                const out = v60Outcome(id, merah, putih);
                const winner = out.winner || `Pemenang G-${id}`;
                const loser = out.loser || `Kalah G-${id}`;
                cards.push(v60MatchCard(id, merah, putih, 'R1', label));
                matchups.push({ match_id: `G-${id}`, atlet_merah: merah, atlet_putih: putih });
                current.push({ id, winner, loser });
            }

            let round = 2;
            while (current.length > 1) {
                const next = [];
                for (let i = 0; i < current.length; i += 2) {
                    const a = current[i];
                    const b = current[i + 1];
                    const merah = a ? a.winner : 'BYE';
                    const putih = b ? b.winner : 'BYE';
                    const id = game++;
                    const isFinal = current.length === 2;
                    const stage = isFinal ? `FINAL POOL ${label}` : `R${round}`;
                    const out = v60Outcome(id, merah, putih);
                    const winner = out.winner || `Pemenang G-${id}`;
                    const loser = out.loser || `Kalah G-${id}`;
                    cards.push(v60MatchCard(id, merah, putih, stage, label));
                    matchups.push({ match_id: `G-${id}`, atlet_merah: merah, atlet_putih: putih });
                    next.push({ id, winner, loser });
                }
                current = next;
                round++;
            }

            const finalNode = current[0] || { id: null, winner: 'BYE', loser: 'BYE' };
            return {
                label,
                nextGame: game,
                finalGameId: finalNode.id,
                winnerLabel: finalNode.winner,
                runnerUpLabel: finalNode.loser,
                matchups,
                html: `<section class="rounded-2xl border border-bordergray bg-sidebarbg/40 p-4">
                    <div class="mb-3 flex items-center justify-between gap-3">
                        <div><h4 class="text-sm font-black uppercase tracking-wider text-white">POOL ${v60Html(label)}</h4><p class="mt-0.5 text-[10px] text-gray-400">${jumlah} peserta • Single Elimination penyisihan</p></div>
                        <span class="rounded-lg border border-emerald-900 bg-emerald-950/40 px-2.5 py-1 text-[9px] font-black text-emerald-300">JUARA + RUNNER-UP</span>
                    </div>
                    <div class="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-3">${cards.join('')}</div>
                </section>`
            };
        }

        function v60StageMatch(gameId, merah, putih, stage) {
            const out = v60Outcome(gameId, merah, putih);
            return {
                id: gameId,
                winner: out.winner || `Pemenang G-${gameId}`,
                loser: out.loser || `Kalah G-${gameId}`,
                matchup: { match_id: `G-${gameId}`, atlet_merah: merah, atlet_putih: putih },
                html: v60MatchCard(gameId, merah, putih, stage, '')
            };
        }

        function renderRandoriPoolEngine(pools, canvas, sistemAktif) {
            const labels = Object.keys(pools || {}).filter(k => Array.isArray(pools[k])).sort();
            if (labels.length <= 1) return false;

            let game = 1;
            let poolHtml = [];
            let poolResult = {};
            let allMatchups = [];

            labels.forEach(label => {
                const result = v60BuildPoolBracket(label, pools[label], game);
                game = result.nextGame;
                poolResult[label] = result;
                poolHtml.push(result.html);
                allMatchups.push(...result.matchups);
            });

            const finalCards = [];
            const addStage = (merah, putih, stage) => {
                const item = v60StageMatch(game++, merah, putih, stage);
                finalCards.push(item.html);
                allMatchups.push(item.matchup);
                return item;
            };

            if (labels.length === 2 && poolResult.A && poolResult.B) {
                const sf1 = addStage(poolResult.A.winnerLabel, poolResult.B.runnerUpLabel, 'SEMIFINAL 1 • A1 vs B2');
                const sf2 = addStage(poolResult.B.winnerLabel, poolResult.A.runnerUpLabel, 'SEMIFINAL 2 • B1 vs A2');
                addStage(sf1.winner, sf2.winner, 'GRAND FINAL');
            } else if (labels.length === 4 && poolResult.A && poolResult.B && poolResult.C && poolResult.D) {
                const qf1 = addStage(poolResult.A.winnerLabel, poolResult.D.runnerUpLabel, 'QF 1 • A1 vs D2');
                const qf2 = addStage(poolResult.B.winnerLabel, poolResult.C.runnerUpLabel, 'QF 2 • B1 vs C2');
                const qf3 = addStage(poolResult.C.winnerLabel, poolResult.B.runnerUpLabel, 'QF 3 • C1 vs B2');
                const qf4 = addStage(poolResult.D.winnerLabel, poolResult.A.runnerUpLabel, 'QF 4 • D1 vs A2');
                const sf1 = addStage(qf1.winner, qf2.winner, 'SEMIFINAL 1');
                const sf2 = addStage(qf3.winner, qf4.winner, 'SEMIFINAL 2');
                addStage(sf1.winner, sf2.winner, 'GRAND FINAL');
            }

            canvas.innerHTML = `<div class="w-full animate-fade-in space-y-6">
                <div class="rounded-2xl border border-blue-900/60 bg-blue-950/20 p-4">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <p class="text-[10px] font-black uppercase tracking-[0.18em] text-blue-300">MassKenshi V60 • Randori Pool Engine</p>
                            <h3 class="mt-1 text-sm font-black uppercase tracking-wider text-white">${labels.length} Pool • ${v60Html(sistemAktif === 'double_elim' ? 'Double Eliminasi (authoritative)' : 'Sistem Gugur (authoritative)')}</h3>
                        </div>
                        <span class="rounded-lg border border-amber-800 bg-amber-950/30 px-3 py-1.5 text-[10px] font-black text-amber-300">G-x UNIK GLOBAL • G-1 s.d. G-${game - 1}</span>
                    </div>
                    <p class="mt-2 text-[11px] leading-relaxed text-gray-300">Pool menentukan jalur penyisihan. Sistem pertandingan resmi kelas tetap mengikuti snapshot/override/pengaturan aktif dan tidak ditimpa oleh pembagian pool.</p>
                </div>
                <div class="grid grid-cols-1 gap-5 xl:grid-cols-2">${poolHtml.join('')}</div>
                <section class="rounded-2xl border border-emerald-900/60 bg-emerald-950/15 p-4">
                    <div class="mb-3"><p class="text-[10px] font-black uppercase tracking-[0.18em] text-emerald-300">Final Stage</p><h4 class="mt-1 text-sm font-black uppercase text-white">Crossover antar Pool</h4></div>
                    <div class="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-3">${finalCards.join('')}</div>
                </section>
            </div>`;

            // V60 sengaja tidak memaksa regenerate rundown di sini. Modul jadwal/rundown
            // tetap komponen terpisah agar histori pertandingan existing tidak tertimpa.
            if (typeof broadcastCurrentState === 'function') broadcastCurrentState();
            return { nextGame: game, matchups: allMatchups };
        }

        async function lakukanDrawingRandoriPool() {
            if (!v60RandoriMultiPool()) return false;
            if (pesertaData.length === 0 || drawingProtocolBusy || sudahDiundiDb || drawingRuleBlocked) return false;

            const sistem = document.getElementById('sistem-pertandingan').value;
            const drawingKey = 'main';
            const nextRound = Number(drawingAuditCounts[drawingKey] || 0) + 1;
            if (nextRound > TOTAL_DRAW_ROUNDS) return false;

            setDrawingBusy(true);
            const canvas = document.getElementById('drawing-canvas');
            canvas.innerHTML = `<div class="flex min-h-[380px] flex-col items-center justify-center animate-pulse"><div class="mb-3 animate-spin text-4xl duration-1000">🎲</div><p class="text-sm font-extrabold uppercase tracking-widest text-kempo_red">Mengacak Randori ${v60RandoriPoolCount()} Pool • Putaran ${nextRound}/3...</p></div>`;
            broadcastCurrentState();

            try {
                await new Promise(resolve => setTimeout(resolve, 800));
                const pesertaDiacak = acakArray(pesertaData);
                savedPools = bagiPesertaKePool(pesertaDiacak, v60RandoriPoolCount());
                savedPoolA = savedPools.A || null;
                savedPoolB = savedPools.B || null;

                // Urutan global disimpan ke hasil_drawing seperti V58 agar schema/histori existing tetap kompatibel.
                payloadDrawingSaatIni = pesertaDiacak.map((p, index) => ({
                    id: p.id,
                    nomor_undian: index + 1,
                    babak: sistem === 'double_elim' ? 'DOUBLE_ELIM' : 'GUGUR'
                }));

                const auditPayload = {
                    type: 'randori_pool_v60',
                    sistem,
                    jumlah_pool: v60RandoriPoolCount(),
                    global_order: snapshotPeserta(pesertaDiacak),
                    pools: snapshotPools(savedPools)
                };
                const audit = await recordDrawingRound(drawingKey, sistem, nextRound, auditPayload);

                updateListUI(pesertaDiacak, false);
                livePesertaHtmlOverride = buildLiveSimpleListHtml(pesertaDiacak, 'HASIL DRAWING RANDORI POOL');
                liveListTitle = `URUTAN HASIL DRAWING • ${v60RandoriPoolCount()} POOL`;
                renderRandoriPoolEngine(savedPools, canvas, sistem);
                toggleDownloadBtn(true);
                tampilkanToast(
                    nextRound === 3 ? 'DRAWING FINAL 3/3' : `DRAWING ${nextRound}/3`,
                    nextRound === 3 ? `Randori Pool final tercatat. Hash: ${(audit.hash || '').slice(0, 16)}…` : 'Pembagian pool berubah dan putaran tercatat pada audit trail.',
                    'success'
                );

                if (nextRound === 3) {
                    tampilkanTombolSimpan();
                    const btn = document.getElementById('btn-simpan-db');
                    if (btn) { btn.disabled = true; btn.innerHTML = '🔒 Mengunci & Menyimpan Randori Pool Final...'; }
                    await simpanKeDatabase(sistem, true);
                    return true;
                }
            } catch (err) {
                console.error(err);
                tampilkanToast('DRAWING GAGAL', err.message || String(err), 'error');
            } finally {
                setDrawingBusy(false);
                broadcastCurrentState();
            }
            return false;
        }

JS;
$drawingNew = v60ReplaceOnce(
    $drawingNew,
    "        async function lakukanDrawing() {\n",
    $v60Js . "        async function lakukanDrawing() {\n            if (v60RandoriMultiPool()) return lakukanDrawingRandoriPool();\n",
    'engine JS V60'
);

// -----------------------------------------------------------------------------
// DRAWING: renderBaganOtomatis route multi-pool lebih dahulu.
// -----------------------------------------------------------------------------
$oldRenderStart = <<<'OLD'
        function renderBaganOtomatis(dataPeserta, gunakanUrutanTersimpan = false) {
            const sistem = document.getElementById('sistem-pertandingan').value;
            const canvas = document.getElementById('drawing-canvas');

            if (sistem === 'double_elim') {
OLD;
$newRenderStart = <<<'NEW'
        function renderBaganOtomatis(dataPeserta, gunakanUrutanTersimpan = false) {
            const sistem = document.getElementById('sistem-pertandingan').value;
            const canvas = document.getElementById('drawing-canvas');

            if (v60RandoriMultiPool()) {
                if (!savedPools || Object.keys(savedPools).length === 0) {
                    savedPools = bagiPesertaKePool(dataPeserta, v60RandoriPoolCount());
                    savedPoolA = savedPools.A || null;
                    savedPoolB = savedPools.B || null;
                }
                renderRandoriPoolEngine(savedPools, canvas, sistem);
                if (sudahDiundiDb || Number(drawingAuditCounts.main || 0) >= 3) tampilkanTombolSimpan();
                toggleDownloadBtn(true);
                broadcastCurrentState();
                return;
            }

            if (sistem === 'double_elim') {
NEW;
$drawingNew = v60ReplaceOnce($drawingNew, $oldRenderStart, $newRenderStart, 'route renderBaganOtomatis V60');

// -----------------------------------------------------------------------------
// DRAWING: halaman reload kelas DOUBLE_ELIM multi-pool harus memakai renderer V60.
// Exact call ini ada pada restore DB existing, bukan pada renderBaganOtomatis.
// -----------------------------------------------------------------------------
$oldDirectDouble = "                    renderDoubleElimination(pesertaData, canvas);";
$newDirectDouble = <<<'NEW'
                    if (v60RandoriMultiPool()) {
                        savedPools = bagiPesertaKePool(pesertaData, v60RandoriPoolCount());
                        savedPoolA = savedPools.A || null;
                        savedPoolB = savedPools.B || null;
                        renderRandoriPoolEngine(savedPools, canvas, dbActiveSystem);
                    } else {
                        renderDoubleElimination(pesertaData, canvas);
                    }
NEW;
$drawingNew = v60ReplaceOnce($drawingNew, $oldDirectDouble, $newDirectDouble, 'reload DOUBLE_ELIM multi-pool');

// -----------------------------------------------------------------------------
// SAVE PROCESS: marker versi.
// -----------------------------------------------------------------------------
$saveNew = v60ReplaceOnce(
    $saveNew,
    "<?php\n",
    "<?php\n// MASSKENSHI V60 RANDORI POOL SAVE - authoritative system tetap dipertahankan.\n",
    'marker V60 save'
);

// -----------------------------------------------------------------------------
// SAVE PROCESS: validasi struktur Randori setelah jumlah peserta diketahui.
// -----------------------------------------------------------------------------
$anchorCount = <<<'OLD'
    $jumlahPeserta = count($idsSnapshot);
    if ($jumlahPeserta <= 0) {
        throw new RuntimeException('Tidak ada peserta valid pada payload drawing.');
    }

    // Resolve authoritative rule V58.
OLD;
$replacementCount = <<<'NEW'
    $jumlahPeserta = count($idsSnapshot);
    if ($jumlahPeserta <= 0) {
        throw new RuntimeException('Tidak ada peserta valid pada payload drawing.');
    }

    // MASSKENSHI V60 RANDORI POOL SAVE
    // Struktur pool diturunkan deterministik dari urutan global hasil drawing.
    // Tidak ada perubahan schema hasil_drawing dan sistem authoritative tidak ditimpa.
    $v60IsRandori = strtoupper(trim((string)($kelas['jenis_lomba'] ?? ''))) === 'RANDORI';
    $v60RandoriRule = [];
    $v60RandoriPoolCount = 0;
    if ($v60IsRandori) {
        $v60RandoriRule = mkAturanPool(
            (string)($kelas['jenis_lomba'] ?? 'Randori'),
            $jumlahPeserta,
            mkLoadAturanAktif($pdo)
        );
        $v60RandoriPoolCount = (int)($v60RandoriRule['jumlah_pool'] ?? 0);
        if ($jumlahPeserta > 32 || !in_array($v60RandoriPoolCount, [1,2,4], true)) {
            throw new RuntimeException('Randori lebih dari 32 peserta atau struktur pool tidak valid. Penyimpanan drawing dihentikan untuk keputusan panitia.');
        }
    }

    // Resolve authoritative rule V58.
NEW;
$saveNew = v60ReplaceOnce($saveNew, $anchorCount, $replacementCount, 'validasi save Randori V60');

// -----------------------------------------------------------------------------
// SAVE PROCESS: Double Eliminasi >8 diizinkan hanya ketika Randori multi-pool valid.
// -----------------------------------------------------------------------------
$oldDoubleSave = <<<'OLD'
    // Engine Double Elimination yang terpasang di source saat ini adalah Pro 8-Team.
    if ($sistemTanding === 'double_elim' && $jumlahPeserta > 8) {
        throw new RuntimeException('Double Eliminasi pada engine saat ini mendukung maksimal 8 peserta. Gunakan override/sistem lain atau kembangkan bracket Double Eliminasi >8 terlebih dahulu.');
    }
OLD;
$newDoubleSave = <<<'NEW'
    // V60: Double Eliminasi existing tetap authoritative. Untuk Randori >8,
    // struktur multi-pool membatasi bracket penyisihan per pool, sehingga kelas
    // tidak diblokir hanya karena total peserta melebihi 8.
    if ($sistemTanding === 'double_elim' && $jumlahPeserta > 8 && !($v60IsRandori && $v60RandoriPoolCount > 1)) {
        throw new RuntimeException('Double Eliminasi pada engine existing mendukung maksimal 8 peserta untuk satu pool.');
    }
NEW;
$saveNew = v60ReplaceOnce($saveNew, $oldDoubleSave, $newDoubleSave, 'Double Eliminasi save V60');

// -----------------------------------------------------------------------------
// SAVE PROCESS: response menampilkan metadata V60 tanpa memengaruhi caller lama.
// -----------------------------------------------------------------------------
$oldResponseTail = <<<'OLD'
        'sumber_aturan' => (string)($resolved['sumber'] ?? 'FOLLOW'),
        'snapshot_locked' => true,
OLD;
$newResponseTail = <<<'NEW'
        'sumber_aturan' => (string)($resolved['sumber'] ?? 'FOLLOW'),
        'snapshot_locked' => true,
        'randori_pool_v60' => $v60IsRandori,
        'randori_jumlah_pool' => $v60IsRandori ? $v60RandoriPoolCount : 0,
NEW;
$saveNew = v60ReplaceOnce($saveNew, $oldResponseTail, $newResponseTail, 'response metadata V60');

// Validasi minimum sebelum menyentuh disk.
if (strpos($drawingNew, 'function renderRandoriPoolEngine') === false) v60Fail('Validasi internal gagal: renderer V60 belum terpasang di memory.');
if (strpos($drawingNew, 'async function lakukanDrawingRandoriPool') === false) v60Fail('Validasi internal gagal: drawing V60 belum terpasang di memory.');
if (strpos($saveNew, '$v60RandoriPoolCount') === false) v60Fail('Validasi internal gagal: save V60 belum terpasang di memory.');

$backupDrawing = v60Backup($drawingFile);
$backupSave = v60Backup($saveFile);

if (file_put_contents($drawingFile, $drawingNew, LOCK_EX) === false) {
    @copy($backupDrawing, $drawingFile);
    @copy($backupSave, $saveFile);
    v60Fail('Gagal menulis drawing_bagan.php; backup telah dicoba dipulihkan.');
}
if (file_put_contents($saveFile, $saveNew, LOCK_EX) === false) {
    @copy($backupDrawing, $drawingFile);
    @copy($backupSave, $saveFile);
    v60Fail('Gagal menulis proses_simpan_drawing.php; kedua file telah dicoba dipulihkan.');
}

echo "[OK] MassKenshi V60 Randori Pool Engine berhasil dipasang.\n";
echo "[OK] drawing_bagan.php diperbarui.\n";
echo "[OK] proses_simpan_drawing.php diperbarui.\n";
echo "[BACKUP] " . basename($backupDrawing) . "\n";
echo "[BACKUP] " . basename($backupSave) . "\n\n";
echo "Aturan aktif:\n";
echo "- 1-8 peserta   : 1 pool, engine existing.\n";
echo "- 9-16 peserta  : 2 pool, crossover semifinal, final.\n";
echo "- 17-32 peserta : 4 pool, crossover QF, semifinal, final.\n";
echo "- >32 peserta   : drawing otomatis diblokir.\n";
echo "- G-x unik global pada renderer V60.\n";
echo "- Sistem gugur/double_elim tetap authoritative dan tidak diganti oleh pool.\n\n";
echo "Langkah berikutnya: buka CHECK_V60_RANDORI_POOL.php untuk verifikasi instalasi, lalu hapus installer dari server.\n";
