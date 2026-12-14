<?php
// MassKenshi V69 - global notice. File ini dipanggil dari sidebar.php.
try {
    if (!isset($pdo) || !($pdo instanceof PDO)) {
        require_once __DIR__ . '/config.php';
    }
    require_once __DIR__ . '/v69_final_drawing_core.php';
    $v69Ready = mkV69ReadyFinalDrawingClasses($pdo);
} catch (Throwable $e) { $v69Ready=[]; }
if (!empty($v69Ready)):
    $v69Count=count($v69Ready);
?>
<a href="embu_final_drawing.php" class="mb-3 block rounded-xl border border-amber-500/60 bg-amber-950/35 px-3 py-3 shadow-lg shadow-amber-950/20 hover:bg-amber-950/55 transition">
    <div class="flex items-center justify-between gap-2">
        <div class="flex items-center gap-2 min-w-0">
            <span class="relative flex h-3 w-3 shrink-0"><span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-amber-400 opacity-75"></span><span class="relative inline-flex h-3 w-3 rounded-full bg-amber-400"></span></span>
            <span class="text-[11px] font-black uppercase tracking-wider text-amber-300">Drawing Final Siap</span>
        </div>
        <span class="rounded-full bg-amber-400 px-2 py-0.5 text-[10px] font-black text-slate-950"><?= (int)$v69Count ?></span>
    </div>
    <div class="mt-1.5 text-[10px] leading-relaxed text-amber-100/80"><?= (int)$v69Count ?> kelas Embu menunggu Drawing Final 3 putaran. Klik untuk proses.</div>
</a>
<?php endif; ?>
