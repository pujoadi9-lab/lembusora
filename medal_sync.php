<?php
// medal_sync.php
// Sinkronisasi medali otomatis untuk Randori Double Elimination 8 peserta.
// Sumber kebenaran: rundown_detail + log_skor_bagan.

if (!function_exists('medalGameId')) {
    function medalGameId(string $text): int {
        return preg_match('/\bG-?\s*(\d+)\b/i', $text, $m) ? (int)$m[1] : 0;
    }
}

if (!function_exists('medalIsPlaceholder')) {
    function medalIsPlaceholder($name): bool {
        return (bool)preg_match('/^(?:Pemenang|Kalah)\s+G-?\s*\d+$/i', trim((string)$name));
    }
}

if (!function_exists('medalIsBye')) {
    function medalIsBye($name): bool {
        $name = trim((string)$name);
        return $name === '' || $name === '-' || stripos($name, 'BYE') !== false;
    }
}

if (!function_exists('ensurePerolehanMedaliSchema')) {
    function ensurePerolehanMedaliSchema(PDO $pdo): bool {
        try {
            $pdo->exec("CREATE TABLE IF NOT EXISTS perolehan_medali (
                id INT AUTO_INCREMENT PRIMARY KEY,
                kelas_id INT NULL,
                kontingen_id INT NOT NULL,
                jenis_medali VARCHAR(20) NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                KEY idx_medali_kelas (kelas_id),
                KEY idx_medali_kontingen (kontingen_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        } catch (Throwable $e) {
            return false;
        }

        try {
            $cols = [];
            $st = $pdo->query("SHOW COLUMNS FROM perolehan_medali");
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $c) {
                $cols[strtolower((string)$c['Field'])] = true;
            }
            if (!isset($cols['kelas_id'])) {
                $pdo->exec("ALTER TABLE perolehan_medali ADD COLUMN kelas_id INT NULL");
            }
            if (!isset($cols['kontingen_id']) || !isset($cols['jenis_medali'])) {
                return false;
            }
        } catch (Throwable $e) {
            return false;
        }
        return true;
    }
}

if (!function_exists('medalResolveKontingenId')) {
    function medalResolveKontingenId(PDO $pdo, string $namaKontingen): int {
        $namaKontingen = trim($namaKontingen);
        if ($namaKontingen === '' || $namaKontingen === '-') return 0;
        try {
            $st = $pdo->prepare("SELECT id FROM kontingen WHERE TRIM(nama_kontingen) = ? LIMIT 1");
            $st->execute([$namaKontingen]);
            $id = (int)$st->fetchColumn();
            if ($id > 0) return $id;

            // Fallback ringan untuk spasi/format yang sedikit berbeda.
            $st = $pdo->prepare("SELECT id FROM kontingen WHERE LOWER(TRIM(nama_kontingen)) = LOWER(TRIM(?)) LIMIT 1");
            $st->execute([$namaKontingen]);
            return (int)$st->fetchColumn();
        } catch (Throwable $e) {
            return 0;
        }
    }
}

if (!function_exists('calculateDoubleEliminationMedals')) {
    function calculateDoubleEliminationMedals(PDO $pdo, int $kelasId): array {
        if ($kelasId <= 0) return ['eligible'=>false, 'complete'=>false, 'reason'=>'kelas_invalid'];

        try {
            $st = $pdo->prepare("SELECT jenis_lomba, sistem_pertandingan FROM master_kelas WHERE id = ? LIMIT 1");
            $st->execute([$kelasId]);
            $mk = $st->fetch(PDO::FETCH_ASSOC) ?: [];
            $jenis = strtolower(trim((string)($mk['jenis_lomba'] ?? '')));
            $sistem = strtolower(trim((string)($mk['sistem_pertandingan'] ?? '')));
            if ($jenis !== 'randori') return ['eligible'=>false, 'complete'=>false, 'reason'=>'bukan_randori'];

            $isDouble = strpos($sistem, 'double') !== false || strpos($sistem, 'ganda') !== false;
            if (!$isDouble) {
                $st2 = $pdo->prepare("SELECT 1 FROM hasil_drawing WHERE kelas_id = ? AND UPPER(COALESCE(babak,''))='DOUBLE_ELIM' LIMIT 1");
                $st2->execute([$kelasId]);
                $isDouble = (bool)$st2->fetchColumn();
            }
            if (!$isDouble) return ['eligible'=>false, 'complete'=>false, 'reason'=>'bukan_double_elimination'];
        } catch (Throwable $e) {
            return ['eligible'=>false, 'complete'=>false, 'reason'=>'gagal_baca_kelas'];
        }

        $pair = [];
        try {
            $st = $pdo->prepare("SELECT keterangan_partai, atlet_merah, atlet_putih, kontingen_merah, kontingen_putih
                                 FROM rundown_detail
                                 WHERE master_kelas_id = ?
                                 ORDER BY urutan ASC, id ASC");
            $st->execute([$kelasId]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $g = medalGameId((string)($row['keterangan_partai'] ?? ''));
                if ($g <= 0 || isset($pair[$g])) continue;
                $pair[$g] = [
                    'r'  => trim((string)($row['atlet_merah'] ?? '')),
                    'rk' => trim((string)($row['kontingen_merah'] ?? '')),
                    'b'  => trim((string)($row['atlet_putih'] ?? '')),
                    'bk' => trim((string)($row['kontingen_putih'] ?? '')),
                ];
            }
        } catch (Throwable $e) {
            return ['eligible'=>true, 'complete'=>false, 'reason'=>'gagal_baca_rundown'];
        }

        $scores = [];
        try {
            $st = $pdo->prepare("SELECT match_id, skor_merah, skor_putih FROM log_skor_bagan WHERE kelas_id = ?");
            $st->execute([$kelasId]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $g = medalGameId((string)($row['match_id'] ?? ''));
                if ($g <= 0) continue;
                $scores[$g] = [
                    'r' => ($row['skor_merah'] === null || $row['skor_merah'] === '') ? null : (float)$row['skor_merah'],
                    'b' => ($row['skor_putih'] === null || $row['skor_putih'] === '') ? null : (float)$row['skor_putih'],
                ];
            }
        } catch (Throwable $e) {
            return ['eligible'=>true, 'complete'=>false, 'reason'=>'gagal_baca_skor'];
        }

        $outcome = function(int $g) use (&$pair, &$scores): array {
            $p = $pair[$g] ?? ['r'=>'','rk'=>'','b'=>'','bk'=>''];
            $empty = ['valid'=>false,'w'=>'','wk'=>'','l'=>'','lk'=>'','winner_side'=>''];
            $r = trim((string)($p['r'] ?? ''));
            $b = trim((string)($p['b'] ?? ''));
            if ($r === '' || $b === '' || medalIsPlaceholder($r) || medalIsPlaceholder($b)) return $empty;

            $rBye = medalIsBye($r);
            $bBye = medalIsBye($b);
            if (!$rBye && $bBye) return ['valid'=>true,'w'=>$r,'wk'=>(string)($p['rk'] ?? ''),'l'=>'BYE','lk'=>'','winner_side'=>'merah'];
            if ($rBye && !$bBye) return ['valid'=>true,'w'=>$b,'wk'=>(string)($p['bk'] ?? ''),'l'=>'BYE','lk'=>'','winner_side'=>'putih'];
            if ($rBye && $bBye) return $empty;

            $s = $scores[$g] ?? null;
            if (!$s || $s['r'] === null || $s['b'] === null || $s['r'] == $s['b']) return $empty;
            if ($s['r'] > $s['b']) {
                return ['valid'=>true,'w'=>$r,'wk'=>(string)($p['rk'] ?? ''),'l'=>$b,'lk'=>(string)($p['bk'] ?? ''),'winner_side'=>'merah'];
            }
            return ['valid'=>true,'w'=>$b,'wk'=>(string)($p['bk'] ?? ''),'l'=>$r,'lk'=>(string)($p['rk'] ?? ''),'winner_side'=>'putih'];
        };

        // Bronze selalu pihak yang kalah pada LB Final (G-13).
        $g13 = $outcome(13);
        $g14 = $outcome(14);
        if (!$g13['valid'] || !$g14['valid']) {
            return ['eligible'=>true, 'complete'=>false, 'reason'=>'final_belum_selesai'];
        }

        $bronze = ['name'=>$g13['l'], 'kontingen'=>$g13['lk']];

        // G-14: MERAH = juara Winner Bracket (G-11), PUTIH = juara Loser Bracket (G-13).
        // Jika merah menang, turnamen langsung selesai. Jika putih menang, wajib reset G-15.
        if ($g14['winner_side'] === 'merah') {
            return [
                'eligible'=>true,
                'complete'=>true,
                'decided_at'=>'G-14',
                'gold'=>['name'=>$g14['w'], 'kontingen'=>$g14['wk']],
                'silver'=>['name'=>$g14['l'], 'kontingen'=>$g14['lk']],
                'bronze'=>$bronze,
            ];
        }

        $g15 = $outcome(15);
        if (!$g15['valid']) {
            return ['eligible'=>true, 'complete'=>false, 'reason'=>'reset_final_g15_belum_selesai'];
        }

        return [
            'eligible'=>true,
            'complete'=>true,
            'decided_at'=>'G-15',
            'gold'=>['name'=>$g15['w'], 'kontingen'=>$g15['wk']],
            'silver'=>['name'=>$g15['l'], 'kontingen'=>$g15['lk']],
            'bronze'=>$bronze,
        ];
    }
}

if (!function_exists('medalResolveAtletId')) {
    function medalResolveAtletId(PDO $pdo, string $namaAtlet, int $kontingenId): int {
        $namaAtlet = trim($namaAtlet);
        if ($namaAtlet === '' || $namaAtlet === '-' || medalIsBye($namaAtlet) || medalIsPlaceholder($namaAtlet)) return 0;
        try {
            $st = $pdo->prepare("SELECT id FROM atlet WHERE kontingen_id = ? AND TRIM(nama_lengkap) = ? LIMIT 1");
            $st->execute([$kontingenId, $namaAtlet]);
            $id = (int)$st->fetchColumn();
            if ($id > 0) return $id;
            $st = $pdo->prepare("SELECT id FROM atlet WHERE kontingen_id = ? AND LOWER(TRIM(nama_lengkap)) = LOWER(TRIM(?)) LIMIT 1");
            $st->execute([$kontingenId, $namaAtlet]);
            return (int)$st->fetchColumn();
        } catch (Throwable $e) {
            return 0;
        }
    }
}

if (!function_exists('syncDoubleEliminationMedals')) {
    function syncDoubleEliminationMedals(PDO $pdo, int $kelasId): array {
        $calc = calculateDoubleEliminationMedals($pdo, $kelasId);
        // Jangan pernah menyentuh medali kelas yang bukan Randori Double Elimination.
        if (empty($calc['eligible'])) {
            $calc['synced'] = false;
            $calc['sync_reason'] = 'kelas_tidak_memakai_double_elimination';
            return $calc;
        }
        if (!ensurePerolehanMedaliSchema($pdo)) {
            $calc['synced'] = false;
            $calc['sync_reason'] = 'schema_perolehan_medali_tidak_kompatibel';
            return $calc;
        }

        // Bersihkan medali otomatis kelas ini terlebih dahulu agar perubahan skor tidak meninggalkan data lama.
        try {
            $del = $pdo->prepare("DELETE FROM perolehan_medali WHERE kelas_id = ?");
            $del->execute([$kelasId]);
        } catch (Throwable $e) {
            $calc['synced'] = false;
            $calc['sync_reason'] = 'gagal_membersihkan_medali_kelas';
            return $calc;
        }

        if (empty($calc['complete'])) {
            $calc['synced'] = true; // kondisi belum selesai juga sudah tersinkron: tidak ada medali stale.
            return $calc;
        }

        $items = [
            'Emas' => $calc['gold'],
            'Perak' => $calc['silver'],
            'Perunggu' => $calc['bronze'],
        ];

        try {
            $cols = [];
            $stCols = $pdo->query("SHOW COLUMNS FROM perolehan_medali");
            foreach ($stCols->fetchAll(PDO::FETCH_ASSOC) as $c) {
                $cols[strtolower((string)$c['Field'])] = $c;
            }

            foreach ($items as $jenis => $item) {
                $kid = medalResolveKontingenId($pdo, (string)($item['kontingen'] ?? ''));
                if ($kid <= 0) {
                    // Jangan menulis data setengah benar. Jika salah satu kontingen gagal dipetakan,
                    // hapus kembali hasil kelas ini agar klasemen tidak salah.
                    $pdo->prepare("DELETE FROM perolehan_medali WHERE kelas_id = ?")->execute([$kelasId]);
                    $calc['synced'] = false;
                    $calc['sync_reason'] = 'kontingen_tidak_ditemukan:' . (string)($item['kontingen'] ?? '');
                    return $calc;
                }

                $insertCols = ['kelas_id', 'kontingen_id', 'jenis_medali'];
                $insertVals = [$kelasId, $kid, $jenis];

                // Kompatibilitas dengan skema lama yang mungkin menyimpan atlet/nama peserta.
                if (isset($cols['atlet_id'])) {
                    $insertCols[] = 'atlet_id';
                    $insertVals[] = medalResolveAtletId($pdo, (string)($item['name'] ?? ''), $kid);
                }
                if (isset($cols['nama_atlet'])) {
                    $insertCols[] = 'nama_atlet';
                    $insertVals[] = (string)($item['name'] ?? '');
                } elseif (isset($cols['nama_peserta'])) {
                    $insertCols[] = 'nama_peserta';
                    $insertVals[] = (string)($item['name'] ?? '');
                }

                $placeholders = implode(',', array_fill(0, count($insertCols), '?'));
                $quotedCols = implode(',', array_map(fn($c) => '`' . $c . '`', $insertCols));
                $ins = $pdo->prepare("INSERT INTO perolehan_medali ($quotedCols) VALUES ($placeholders)");
                $ins->execute($insertVals);
            }
            $calc['synced'] = true;
            return $calc;
        } catch (Throwable $e) {
            try { $pdo->prepare("DELETE FROM perolehan_medali WHERE kelas_id = ?")->execute([$kelasId]); } catch (Throwable $ignore) {}
            $calc['synced'] = false;
            $calc['sync_reason'] = 'gagal_insert_medali';
            return $calc;
        }
    }
}

if (!function_exists('syncAllCompletedDoubleEliminationMedals')) {
    function syncAllCompletedDoubleEliminationMedals(PDO $pdo): array {
        $result = ['checked'=>0, 'complete'=>0, 'synced'=>0];
        try {
            $st = $pdo->query("SELECT id FROM master_kelas WHERE LOWER(TRIM(jenis_lomba))='randori'");
            $ids = $st->fetchAll(PDO::FETCH_COLUMN);
            foreach ($ids as $idRaw) {
                $id = (int)$idRaw;
                if ($id <= 0) continue;
                $result['checked']++;
                $r = syncDoubleEliminationMedals($pdo, $id);
                if (!empty($r['complete'])) $result['complete']++;
                if (!empty($r['synced'])) $result['synced']++;
            }
        } catch (Throwable $e) {}
        return $result;
    }
}
