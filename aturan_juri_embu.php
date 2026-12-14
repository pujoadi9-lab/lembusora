<?php
/**
 * MassKenshi - aturan_juri_embu.php
 * V81 Juri Embu Bertingkat
 *
 * PRIORITAS:
 * 1. Snapshot partai
 * 2. Override stage kelas
 * 3. Default kelas
 * 4. Default global pengaturan_sistem.jumlah_juri_embu
 *
 * Nilai valid hanya 3 atau 5 Juri.
 */

if (!function_exists('mkJuriEmbuTableExists')) {
    function mkJuriEmbuTableExists(PDO $pdo, string $table): bool {
        try {
            $st = $pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?");
            $st->execute([$table]);
            return (int)$st->fetchColumn() > 0;
        } catch (Throwable $e) {
            return false;
        }
    }
}

if (!function_exists('mkJuriEmbuTablesReady')) {
    function mkJuriEmbuTablesReady(PDO $pdo): bool {
        return mkJuriEmbuTableExists($pdo, 'config_juri_embu_kelas')
            && mkJuriEmbuTableExists($pdo, 'juri_embu_partai_snapshot');
    }
}

if (!function_exists('mkJuriEmbuNormalizeCount')) {
    function mkJuriEmbuNormalizeCount($value, ?int $fallback = null): ?int {
        $v = (int)$value;
        if (in_array($v, [3,5], true)) return $v;
        return $fallback;
    }
}

if (!function_exists('mkJuriEmbuGlobal')) {
    function mkJuriEmbuGlobal(PDO $pdo): int {
        try {
            $st = $pdo->prepare("SELECT setting_value FROM pengaturan_sistem WHERE setting_key='jumlah_juri_embu' LIMIT 1");
            $st->execute();
            return mkJuriEmbuNormalizeCount($st->fetchColumn(), 5) ?? 5;
        } catch (Throwable $e) {
            return 5;
        }
    }
}

if (!function_exists('mkJuriEmbuStageFromText')) {
    function mkJuriEmbuStageFromText(string $text): string {
        $t = strtoupper(trim($text));
        if ($t === '') return 'default';

        // "FINAL POOL" = masih fase pool/penyisihan, bukan Final utama.
        if (strpos($t, 'POOL') !== false
            || strpos($t, 'PENYISIHAN') !== false
            || preg_match('/\bBABAK[\s_-]*1\b/i', $t)
            || preg_match('/\bBABAK[\s_-]*2\b/i', $t)
            || preg_match('/\bGAME[\s_-]*1\b/i', $t)
            || preg_match('/\bGAME[\s_-]*2\b/i', $t)) {
            return 'pool';
        }

        if (strpos($t, 'SEMIFINAL') !== false || strpos($t, 'SEMI FINAL') !== false) {
            return 'semifinal';
        }

        if (strpos($t, 'GRAND FINAL') !== false || preg_match('/(^|[^A-Z])FINAL([^A-Z]|$)/', $t)) {
            return 'final';
        }

        return 'default';
    }
}

if (!function_exists('mkJuriEmbuRundownMeta')) {
    function mkJuriEmbuRundownMeta(PDO $pdo, int $rundownId): array {
        $out = ['kelas_id'=>0, 'keterangan'=>'', 'stage'=>'default'];
        if ($rundownId <= 0) return $out;
        try {
            $st = $pdo->prepare("SELECT master_kelas_id,keterangan_partai FROM rundown_detail WHERE id=? LIMIT 1");
            $st->execute([$rundownId]);
            $r = $st->fetch(PDO::FETCH_ASSOC);
            if (!$r) return $out;
            $out['kelas_id'] = (int)($r['master_kelas_id'] ?? 0);
            $out['keterangan'] = trim((string)($r['keterangan_partai'] ?? ''));
            $out['stage'] = mkJuriEmbuStageFromText($out['keterangan']);
        } catch (Throwable $e) {}
        return $out;
    }
}

if (!function_exists('mkJuriEmbuClassConfig')) {
    function mkJuriEmbuClassConfig(PDO $pdo, int $kelasId): array {
        $empty = [
            'default_juri'=>null,
            'pool_juri'=>null,
            'semifinal_juri'=>null,
            'final_juri'=>null,
        ];
        if ($kelasId <= 0 || !mkJuriEmbuTablesReady($pdo)) return $empty;

        try {
            $st = $pdo->prepare("
                SELECT default_juri,pool_juri,semifinal_juri,final_juri
                FROM config_juri_embu_kelas
                WHERE kelas_id=?
                LIMIT 1
            ");
            $st->execute([$kelasId]);
            $r = $st->fetch(PDO::FETCH_ASSOC);
            if (!$r) return $empty;

            foreach (array_keys($empty) as $k) {
                $empty[$k] = mkJuriEmbuNormalizeCount($r[$k] ?? 0, null);
            }
        } catch (Throwable $e) {}
        return $empty;
    }
}

if (!function_exists('mkJuriEmbuResolve')) {
    function mkJuriEmbuResolve(
        PDO $pdo,
        int $kelasId = 0,
        int $rundownId = 0,
        string $keterangan = '',
        bool $freezeSnapshot = false
    ): array {
        $global = mkJuriEmbuGlobal($pdo);

        // 1. Snapshot existing adalah sumber tertinggi.
        if ($rundownId > 0 && mkJuriEmbuTablesReady($pdo)) {
            try {
                $st = $pdo->prepare("
                    SELECT kelas_id,stage_code,jumlah_juri,source_rule
                    FROM juri_embu_partai_snapshot
                    WHERE rundown_id=?
                    LIMIT 1
                ");
                $st->execute([$rundownId]);
                if ($snap = $st->fetch(PDO::FETCH_ASSOC)) {
                    $jumlah = mkJuriEmbuNormalizeCount($snap['jumlah_juri'] ?? 0, null);
                    if ($jumlah !== null) {
                        return [
                            'jumlah_juri'=>$jumlah,
                            'kelas_id'=>(int)($snap['kelas_id'] ?? $kelasId),
                            'stage'=>(string)($snap['stage_code'] ?? 'default'),
                            'source'=>'snapshot',
                            'source_rule'=>(string)($snap['source_rule'] ?? 'snapshot'),
                            'frozen'=>true,
                        ];
                    }
                }
            } catch (Throwable $e) {}
        }

        if ($rundownId > 0) {
            $meta = mkJuriEmbuRundownMeta($pdo, $rundownId);
            if ($kelasId <= 0) $kelasId = (int)$meta['kelas_id'];
            if ($keterangan === '') $keterangan = (string)$meta['keterangan'];
        }

        $stage = mkJuriEmbuStageFromText($keterangan);
        $cfg = mkJuriEmbuClassConfig($pdo, $kelasId);

        $stageKey = [
            'pool'=>'pool_juri',
            'semifinal'=>'semifinal_juri',
            'final'=>'final_juri',
        ][$stage] ?? null;

        $jumlah = null;
        $source = 'global';

        if ($stageKey && ($v = mkJuriEmbuNormalizeCount($cfg[$stageKey] ?? 0, null)) !== null) {
            $jumlah = $v;
            $source = 'stage_' . $stage;
        } elseif (($v = mkJuriEmbuNormalizeCount($cfg['default_juri'] ?? 0, null)) !== null) {
            $jumlah = $v;
            $source = 'kelas_default';
        } else {
            $jumlah = $global;
        }

        $result = [
            'jumlah_juri'=>$jumlah,
            'kelas_id'=>$kelasId,
            'stage'=>$stage,
            'source'=>$source,
            'source_rule'=>$source,
            'frozen'=>false,
        ];

        // Snapshot dibuat hanya ketika partai benar-benar dipanggil/diaktifkan.
        if ($freezeSnapshot && $rundownId > 0 && $kelasId > 0 && mkJuriEmbuTablesReady($pdo)) {
            try {
                $st = $pdo->prepare("
                    INSERT INTO juri_embu_partai_snapshot
                        (rundown_id,kelas_id,stage_code,jumlah_juri,source_rule)
                    VALUES (?,?,?,?,?)
                    ON DUPLICATE KEY UPDATE rundown_id=rundown_id
                ");
                $st->execute([$rundownId,$kelasId,$stage,$jumlah,$source]);

                // Baca kembali agar race dua request tetap konsisten.
                $st2 = $pdo->prepare("
                    SELECT kelas_id,stage_code,jumlah_juri,source_rule
                    FROM juri_embu_partai_snapshot WHERE rundown_id=? LIMIT 1
                ");
                $st2->execute([$rundownId]);
                if ($snap = $st2->fetch(PDO::FETCH_ASSOC)) {
                    $result['jumlah_juri'] = mkJuriEmbuNormalizeCount($snap['jumlah_juri'] ?? 0, $jumlah) ?? $jumlah;
                    $result['kelas_id'] = (int)($snap['kelas_id'] ?? $kelasId);
                    $result['stage'] = (string)($snap['stage_code'] ?? $stage);
                    $result['source_rule'] = (string)($snap['source_rule'] ?? $source);
                }
                $result['source'] = 'snapshot';
                $result['frozen'] = true;
            } catch (Throwable $e) {
                // Fallback tetap memakai resolver tanpa snapshot agar pertandingan tidak crash.
            }
        }

        return $result;
    }
}
