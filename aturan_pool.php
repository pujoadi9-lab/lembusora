<?php
// MASSKENSHI V68 RANDORI POOL ADVANCE MODE
// - Single Elimination multi-pool: CROSSOVER / JUARA POOL SAJA.
// - Default tetap CROSSOVER untuk kompatibilitas drawing lama.
// - Tidak mengubah Extended Embu Pool V67, waktu, podium, atau aturan pendaftaran.
// MASSKENSHI V67 EXTENDED EMBU POOL
// MASSKENSHI V60 FIX3 RULE: khusus Randori 3 peserta.
/**
 * MassKenshi - Rule Engine Pertandingan Aktif V58
 * Satu konfigurasi aktif untuk kejuaraan yang sedang berjalan.
 * Tidak menyimpan banyak profil/nama aturan.
 */

declare(strict_types=1);

if (!function_exists('mkConfigAturanDefault')) {
    function mkConfigAturanDefault(): array
    {
        return [
            'version' => 7,
            'randori' => [
                // FIX3: sistem khusus bila peserta Randori tepat 3.
                'three_participant_system' => 'gugur',

                // V68: cara peserta Randori multi-pool maju ke stage berikutnya.
                // crossover  = Juara + Runner-up Pool masuk bracket silang.
                // juara_pool = hanya Juara tiap Pool yang maju.
                'pool_advance_mode' => 'crossover',

                'ranges' => [
                    ['max' => 8,  'pools' => 1],
                    ['max' => 16, 'pools' => 2],
                    ['max' => 32, 'pools' => 4],
                ],
            ],
            'podium' => [
                'randori' => ['juara_3_bersama' => 1],
                'embu' => ['juara_3_bersama' => 0],
            ],
            'waktu' => [
                'randori' => ['durasi_detik' => 120],
                'embu' => [
                    'berpasangan' => ['min_detik' => 90, 'max_detik' => 120, 'denda_poin' => 5.0],
                    'beregu' => ['min_detik' => 90, 'max_detik' => 120, 'denda_poin' => 5.0],
                    'tandoku' => ['min_detik' => 90, 'max_detik' => 120, 'denda_poin' => 5.0],
                    'lainnya' => ['min_detik' => 90, 'max_detik' => 120, 'denda_poin' => 5.0],
                ],
            ],
            'pendaftaran' => [
                'max_nomor_per_atlet' => 3,
                'randori_wajib_embu' => 0,
                'max_berpasangan_per_kontingen_kelas' => 1,
                'max_randori_per_kontingen_kelas' => 1,
                'max_tandoku_per_kontingen_kelas' => 1,
            ],
            'embu' => [
                'non_pool_max' => 9,
                'ranges' => [
                    ['max' => 18, 'pools' => 2, 'lolos_per_pool' => 4],
                    ['max' => 27, 'pools' => 3, 'lolos_per_pool' => 3],
                    ['max' => 36, 'pools' => 4, 'lolos_per_pool' => 2],
                ],
            ],
        ];
    }
}

if (!function_exists('mkNormalisasiConfigAturan')) {
    function mkNormalisasiConfigAturan(?array $config): array
    {
        $default = mkConfigAturanDefault();
        if (!$config) return $default;

        $out = $default;

        // FIX3: pertahankan pilihan khusus Randori tepat 3 peserta saat normalisasi config.
        $threeMode = strtolower(trim((string)($config['randori']['three_participant_system'] ?? $out['randori']['three_participant_system'] ?? 'gugur')));
        if (!in_array($threeMode, ['gugur','double_elim','half_competition'], true)) $threeMode = 'gugur';
        $out['randori']['three_participant_system'] = $threeMode;

        // V68: normalisasi mode kelolosan antar-pool Randori.
        // Config lama yang belum punya field ini otomatis dianggap CROSSOVER.
        $poolAdvanceMode = strtolower(trim((string)(
            $config['randori']['pool_advance_mode']
            ?? $out['randori']['pool_advance_mode']
            ?? 'crossover'
        )));
        if (!in_array($poolAdvanceMode, ['crossover','juara_pool'], true)) {
            $poolAdvanceMode = 'crossover';
        }
        $out['randori']['pool_advance_mode'] = $poolAdvanceMode;

        if (!empty($config['randori']['ranges']) && is_array($config['randori']['ranges'])) {
            $ranges = [];
            foreach ($config['randori']['ranges'] as $r) {
                $max = max(1, (int)($r['max'] ?? 0));
                $pools = max(1, min(8, (int)($r['pools'] ?? 1)));
                $ranges[] = ['max' => $max, 'pools' => $pools];
            }
            usort($ranges, static fn($a, $b) => $a['max'] <=> $b['max']);
            if ($ranges) $out['randori']['ranges'] = $ranges;
        }

        if (isset($config['embu']['non_pool_max'])) {
            $out['embu']['non_pool_max'] = max(1, (int)$config['embu']['non_pool_max']);
        }
        if (!empty($config['pendaftaran']) && is_array($config['pendaftaran'])) {
            $rp = $config['pendaftaran'];
            $out['pendaftaran']['max_nomor_per_atlet'] = max(1, min(99, (int)($rp['max_nomor_per_atlet'] ?? $out['pendaftaran']['max_nomor_per_atlet'])));
            $out['pendaftaran']['randori_wajib_embu'] = !empty($rp['randori_wajib_embu']) ? 1 : 0;
            foreach (['max_berpasangan_per_kontingen_kelas','max_randori_per_kontingen_kelas','max_tandoku_per_kontingen_kelas'] as $rk) {
                $out['pendaftaran'][$rk] = max(0, min(99, (int)($rp[$rk] ?? $out['pendaftaran'][$rk]))); // 0 = bebas
            }
        }
        foreach (['randori','embu'] as $jenisPodium) {
            if (isset($config['podium'][$jenisPodium]['juara_3_bersama'])) {
                $out['podium'][$jenisPodium]['juara_3_bersama'] = !empty($config['podium'][$jenisPodium]['juara_3_bersama']) ? 1 : 0;
            }
        }
        if (isset($config['waktu']['randori']['durasi_detik'])) {
            $out['waktu']['randori']['durasi_detik'] = max(10, min(3600, (int)$config['waktu']['randori']['durasi_detik']));
        }
        foreach (['berpasangan','beregu','tandoku','lainnya'] as $tipeEmbu) {
            if (!empty($config['waktu']['embu'][$tipeEmbu]) && is_array($config['waktu']['embu'][$tipeEmbu])) {
                $minDetik = max(0, min(3600, (int)($config['waktu']['embu'][$tipeEmbu]['min_detik'] ?? $out['waktu']['embu'][$tipeEmbu]['min_detik'])));
                $maxDetik = max(1, min(3600, (int)($config['waktu']['embu'][$tipeEmbu]['max_detik'] ?? $out['waktu']['embu'][$tipeEmbu]['max_detik'])));
                if ($minDetik > $maxDetik) $minDetik = $maxDetik;
                $dendaPoin = max(0.0, min(100.0, (float)($config['waktu']['embu'][$tipeEmbu]['denda_poin'] ?? $out['waktu']['embu'][$tipeEmbu]['denda_poin'] ?? 5.0)));
                $out['waktu']['embu'][$tipeEmbu] = ['min_detik' => $minDetik, 'max_detik' => $maxDetik, 'denda_poin' => $dendaPoin];
            }
        }

        if (!empty($config['embu']['ranges']) && is_array($config['embu']['ranges'])) {
            $ranges = [];
            foreach ($config['embu']['ranges'] as $r) {
                $max = max(1, (int)($r['max'] ?? 0));
                $pools = max(2, min(8, (int)($r['pools'] ?? 2)));
                $lolos = max(1, min(32, (int)($r['lolos_per_pool'] ?? 1)));
                $ranges[] = ['max' => $max, 'pools' => $pools, 'lolos_per_pool' => $lolos];
            }
            usort($ranges, static fn($a, $b) => $a['max'] <=> $b['max']);
            if ($ranges) $out['embu']['ranges'] = $ranges;
        }

        return $out;
    }
}

if (!function_exists('mkLoadAturanAktif')) {
    function mkLoadAturanAktif(PDO $pdo): array
    {
        $default = mkConfigAturanDefault();
        try {
            $st = $pdo->query("SHOW TABLES LIKE 'config_aturan_pertandingan_aktif'");
            if (!$st || !$st->fetchColumn()) return $default;

            $st = $pdo->query("SELECT config_json FROM config_aturan_pertandingan_aktif WHERE id = 1 LIMIT 1");
            $json = $st ? $st->fetchColumn() : false;
            if (!$json) return $default;
            $decoded = json_decode((string)$json, true);
            return mkNormalisasiConfigAturan(is_array($decoded) ? $decoded : null);
        } catch (Throwable $e) {
            return $default;
        }
    }
}

if (!function_exists('mkPoolLabels')) {
    function mkPoolLabels(int $jumlahPool): array
    {
        $labels = [];
        for ($i = 0; $i < $jumlahPool; $i++) {
            $labels[] = 'POOL_' . chr(65 + $i);
        }
        return $labels;
    }
}

if (!function_exists('mkDistribusiPoolSeimbang')) {
    function mkDistribusiPoolSeimbang(int $jumlahPeserta, int $jumlahPool): array
    {
        if ($jumlahPool <= 0) return [];
        $dasar = intdiv($jumlahPeserta, $jumlahPool);
        $sisa = $jumlahPeserta % $jumlahPool;
        $hasil = [];
        for ($i = 0; $i < $jumlahPool; $i++) {
            $hasil['POOL_' . chr(65 + $i)] = $dasar + ($i < $sisa ? 1 : 0);
        }
        return $hasil;
    }
}

if (!function_exists('mkRandori3ParticipantSystem')) {
    function mkRandori3ParticipantSystem(?array $config = null): string
    {
        $cfg = mkNormalisasiConfigAturan($config);
        $mode = strtolower(trim((string)($cfg['randori']['three_participant_system'] ?? 'gugur')));
        return in_array($mode, ['gugur','double_elim','half_competition'], true) ? $mode : 'gugur';
    }
}

if (!function_exists('mkRandori3ParticipantSystemName')) {
    function mkRandori3ParticipantSystemName(string $code): string
    {
        $code = strtolower(trim($code));
        if ($code === 'double_elim') return 'Double Eliminasi';
        if ($code === 'half_competition') return '1/2 Kompetisi (3 Peserta)';
        return 'Sistem Gugur (Single Elimination)';
    }
}


// V68: helper reusable untuk modul Drawing/Jadwal/Laporan.
if (!function_exists('mkRandoriPoolAdvanceMode')) {
    function mkRandoriPoolAdvanceMode(?array $config = null): string
    {
        $cfg = mkNormalisasiConfigAturan($config);
        $mode = strtolower(trim((string)($cfg['randori']['pool_advance_mode'] ?? 'crossover')));
        return in_array($mode, ['crossover','juara_pool'], true) ? $mode : 'crossover';
    }
}

if (!function_exists('mkRandoriPoolAdvanceModeName')) {
    function mkRandoriPoolAdvanceModeName(string $mode): string
    {
        $mode = strtolower(trim($mode));
        return $mode === 'juara_pool'
            ? 'Tanpa Crossover - Hanya Juara Pool'
            : 'Crossover - Juara + Runner-up Pool';
    }
}
if (!function_exists('mkAturanPool')) {
    /**
     * Rule Engine struktur peserta/pool.
     *
     * PENTING V58:
     * - Fungsi ini TIDAK menentukan sistem pertandingan Randori.
     * - Sistem efektif Randori/Embu ditentukan oleh aturan_sistem_aktif.php:
     *   SNAPSHOT -> OVERRIDE KELAS -> PENGATURAN AKTIF.
     * - Fungsi ini tetap dipakai untuk metadata pembagian pool, kuota, finalis,
     *   tampilan ringkasan, serta kompatibilitas modul lama.
     */
    function mkAturanPool(string $jenisLomba, int $jumlahPeserta, ?array $config = null): array
    {
        $cfg = mkNormalisasiConfigAturan($config);
        $jenis = strtoupper(trim($jenisLomba));
        $n = max(0, $jumlahPeserta);

        $base = [
            'jenis_lomba' => $jenis,
            'jumlah_peserta' => $n,
            'valid' => true,
            'mode' => '',
            'kode_sistem' => '',
            'nama_sistem' => '',
            'jumlah_pool' => 0,

            // V68: selalu dibawa sebagai metadata rule agar Drawing/snapshot
            // tidak perlu menebak dari config global.
            'pool_advance_mode' => (string)($cfg['randori']['pool_advance_mode'] ?? 'crossover'),

            'pool_labels' => [],
            'kuota_pool' => [],
            'lolos_per_pool' => 0,
            'jumlah_finalis' => 0,
            'perlu_final' => false,
            'pesan' => '',
        ];

        if ($n <= 0) {
            return array_merge($base, [
                'valid' => false,
                'mode' => 'belum_ada_peserta',
                'pesan' => 'Belum ada peserta sah pada kelas ini.',
            ]);
        }

        /**
         * RANDORI V58
         *
         * Ranges lama dipertahankan hanya sebagai informasi struktur peserta.
         * kode_sistem sengaja dikosongkan agar modul lama tidak lagi
         * memaksa sistem menjadi "randori_pool".
         */
        if ($jenis === 'RANDORI') {
            foreach ($cfg['randori']['ranges'] as $r) {
                if ($n <= (int)$r['max']) {
                    $pool = max(1, (int)$r['pools']);

                    $advanceMode = strtolower(trim((string)($cfg['randori']['pool_advance_mode'] ?? 'crossover')));
                    if (!in_array($advanceMode, ['crossover','juara_pool'], true)) {
                        $advanceMode = 'crossover';
                    }

                    // Metadata kelolosan hanya bermakna bila >1 pool.
                    // Sistem pertandingan tetap authoritative dari aturan_sistem_aktif.php.
                    $lolosPerPool = 0;
                    $jumlahFinalis = 0;
                    $pesanAdvance = '';

                    if ($pool > 1) {
                        if ($advanceMode === 'juara_pool') {
                            $lolosPerPool = 1;
                            $jumlahFinalis = $pool;
                            $pesanAdvance = 'Hanya Juara tiap Pool yang maju ke babak berikutnya.';
                        } else {
                            $lolosPerPool = 2;
                            $jumlahFinalis = $pool * 2;
                            $pesanAdvance = 'Juara + Runner-up tiap Pool maju ke bracket crossover.';
                        }
                    } else {
                        // Satu pool tidak memiliki crossover antar-pool.
                        $lolosPerPool = 1;
                        $jumlahFinalis = 1;
                        $pesanAdvance = 'Satu pool; tidak ada crossover antar-pool.';
                    }

                    return array_merge($base, [
                        'mode' => 'randori_struktur_referensi',
                        'kode_sistem' => '',
                        'nama_sistem' => 'Randori - Struktur Peserta',
                        'jumlah_pool' => $pool,
                        'pool_advance_mode' => $advanceMode,
                        'pool_labels' => mkPoolLabels($pool),
                        'kuota_pool' => mkDistribusiPoolSeimbang($n, $pool),
                        'lolos_per_pool' => $lolosPerPool,
                        'jumlah_finalis' => $jumlahFinalis,
                        'perlu_final' => $pool > 1,
                        'pesan' => sprintf(
                            '%d peserta Randori. Struktur referensi: %d kelompok/pool. %s Sistem pertandingan tetap mengikuti Snapshot, Override Kelas, atau Pengaturan Pertandingan Aktif V58.',
                            $n,
                            $pool,
                            $pesanAdvance
                        ),
                    ]);
                }
            }

            return array_merge($base, [
                'valid' => true,
                'mode' => 'randori_struktur_manual_review',
                'kode_sistem' => '',
                'nama_sistem' => 'Randori - Struktur Perlu Telaah',
                'jumlah_pool' => 0,
                'pool_advance_mode' => (string)($cfg['randori']['pool_advance_mode'] ?? 'crossover'),
                'pesan' => 'Jumlah peserta Randori melewati rentang struktur referensi. Sistem pertandingan tetap mengikuti aturan V58; pembagian kelompok/pool harus ditelaah panitia.',
            ]);
        }

        /**
         * EMBU
         *
         * Metadata ini selaras dengan rule AUTO peserta V58:
         * 1-9   -> Babak 1 + Babak 2
         * 10-18 -> 2 pool, top 4
         * 19-27 -> 3 pool, top 3
         * 28-36 -> 4 pool, top 2
         *
         * Saat Embu diset MANUAL/OVERRIDE, sistem efektif tetap ditentukan
         * oleh aturan_sistem_aktif.php. Fungsi ini hanya menyediakan metadata.
         */
        if ($jenis === 'EMBU') {
            // V67_DYNAMIC_EMBU_POOL_RULE
            // Peraturan: maksimal 9 peserta per pool. Untuk >36 peserta,
            // jumlah pool bertambah otomatis sampai maksimum 9 pool (81 peserta).
            $nonPoolMax = (int)$cfg['embu']['non_pool_max'];
            if ($n <= $nonPoolMax) {
                return array_merge($base, [
                    'mode' => 'embu_dua_babak_non_pool',
                    'kode_sistem' => 'dua_kali',
                    'nama_sistem' => 'Babak 1 + Babak 2 (Non Pool)',
                    'jumlah_finalis' => $n,
                    'pesan' => sprintf('%d peserta Embu: Babak 1 + Babak 2 tanpa pembagian pool.', $n),
                ]);
            }

            $maxPerPool = 9;
            $maxPoolCount = 9;
            $pool = (int)ceil($n / $maxPerPool);
            $pool = max(2, $pool);

            if ($pool > $maxPoolCount) {
                return array_merge($base, [
                    'valid' => false,
                    'mode' => 'manual_review',
                    'kode_sistem' => 'pool',
                    'nama_sistem' => 'Embu - Perlu Keputusan Panitia',
                    'jumlah_pool' => $pool,
                    'max_peserta_per_pool' => $maxPerPool,
                    'pesan' => sprintf('%d peserta membutuhkan %d pool bila maksimum 9 peserta/pool. V67 otomatis sampai 9 pool (81 peserta); di atas itu perlu keputusan panitia.', $n, $pool),
                ]);
            }

            // Final tetap 8 atau 9 peserta.
            $jumlahFinalis = in_array($pool, [3,9], true) ? 9 : 8;
            $lolosTetapPerPool = max(1, intdiv($jumlahFinalis, $pool));
            $slotTetap = $lolosTetapPerPool * $pool;
            $wildcard = max(0, $jumlahFinalis - $slotTetap);

            $pesanFinal = '';
            if ($wildcard > 0) {
                $pesanFinal = sprintf(
                    'Ranking 1 tiap pool lolos langsung, ditambah %d peserta terbaik berikutnya lintas pool berdasarkan ranking/nilai penyisihan (%d finalis).',
                    $wildcard,
                    $jumlahFinalis
                );
            } else {
                $pesanFinal = sprintf('Ranking 1-%d tiap pool lolos ke final (%d finalis).', $lolosTetapPerPool, $jumlahFinalis);
            }

            return array_merge($base, [
                'mode' => 'embu_pool_penyisihan',
                'kode_sistem' => 'pool',
                'nama_sistem' => 'Penyisihan Pool + Final',
                'jumlah_pool' => $pool,
                'pool_labels' => mkPoolLabels($pool),
                'kuota_pool' => mkDistribusiPoolSeimbang($n, $pool),
                'max_peserta_per_pool' => $maxPerPool,
                'lolos_per_pool' => $lolosTetapPerPool,
                'wildcard_runner_up' => $wildcard,
                'jumlah_finalis' => $jumlahFinalis,
                'perlu_final' => true,
                'extended_pool_rule' => $pool >= 5,
                'pesan' => sprintf('%d peserta Embu dibagi seimbang menjadi %d pool (maks. 9 peserta/pool). %s', $n, $pool, $pesanFinal),
            ]);
        }

        return array_merge($base, [
            'valid' => false,
            'mode' => 'jenis_tidak_dikenal',
            'pesan' => 'Jenis lomba tidak dikenali oleh Rule Engine.',
        ]);
    }
}



if (!function_exists('mkJenisEmbuDariKelas')) {
    function mkJenisEmbuDariKelas(string $namaKategori = '', string $kelompokTanding = ''): string
    {
        $teks = strtoupper(trim($namaKategori . ' ' . $kelompokTanding));
        if (strpos($teks, 'TANDOKU') !== false || strpos($teks, 'SOLO') !== false || strpos($teks, 'PERORANGAN') !== false) return 'tandoku';
        if (strpos($teks, 'BEREGU') !== false || strpos($teks, 'TEAM') !== false || strpos($teks, 'GROUP') !== false) return 'beregu';
        if (strpos($teks, 'BERPASANGAN') !== false || strpos($teks, 'PAIR') !== false) return 'berpasangan';
        return 'lainnya';
    }
}

if (!function_exists('mkDurasiPertandinganAktif')) {
    function mkDurasiPertandinganAktif(array $config, string $jenisLomba, string $namaKategori = '', string $kelompokTanding = '', ?int $overrideDetik = null): array
    {
        $cfg = mkNormalisasiConfigAturan($config);
        $jenis = strtoupper(trim($jenisLomba));
        if ($overrideDetik !== null && $overrideDetik > 0) {
            $detik = max(1, min(3600, $overrideDetik));
            return [
                'sumber' => 'override_kelas', 'tipe' => $jenis === 'RANDORI' ? 'randori' : mkJenisEmbuDariKelas($namaKategori, $kelompokTanding),
                'min_detik' => $jenis === 'RANDORI' ? $detik : 0, 'max_detik' => $detik,
                'durasi_detik' => $detik, 'durasi_menit_jadwal' => max(1, (int)ceil($detik / 60)),
            ];
        }
        if ($jenis === 'RANDORI') {
            $detik = max(10, (int)($cfg['waktu']['randori']['durasi_detik'] ?? 120));
            return ['sumber'=>'aturan_aktif','tipe'=>'randori','min_detik'=>$detik,'max_detik'=>$detik,'durasi_detik'=>$detik,'durasi_menit_jadwal'=>max(1,(int)ceil($detik/60))];
        }
        $tipe = mkJenisEmbuDariKelas($namaKategori, $kelompokTanding);
        $w = $cfg['waktu']['embu'][$tipe] ?? $cfg['waktu']['embu']['lainnya'];
        $min = max(0, (int)($w['min_detik'] ?? 90));
        $max = max($min, (int)($w['max_detik'] ?? 120));
        $denda = max(0.0, (float)($w['denda_poin'] ?? 5.0));
        return ['sumber'=>'aturan_aktif','tipe'=>$tipe,'min_detik'=>$min,'max_detik'=>$max,'denda_poin'=>$denda,'durasi_detik'=>$max,'durasi_menit_jadwal'=>max(1,(int)ceil($max/60))];
    }
}


if (!function_exists('mkKetentuanWaktuKelas')) {
    function mkKetentuanWaktuKelas(PDO $pdo, int $kelasId, ?array $config = null): array
    {
        $cfg = mkNormalisasiConfigAturan($config ?: mkLoadAturanAktif($pdo));
        $mk = ['jenis_lomba'=>'Embu','nama_kategori'=>'','kelompok_tanding'=>'','durasi_override_detik'=>null,
               'embu_min_override_detik'=>null,'embu_max_override_detik'=>null,'embu_denda_waktu_override'=>null];
        if ($kelasId > 0) {
            try {
                $cols=[]; foreach($pdo->query("SHOW COLUMNS FROM master_kelas")->fetchAll(PDO::FETCH_ASSOC) as $c) $cols[strtolower((string)$c['Field'])]=true;
                $sel=['jenis_lomba','nama_kategori','kelompok_tanding'];
                foreach(['durasi_override_detik','embu_min_override_detik','embu_max_override_detik','embu_denda_waktu_override'] as $c) if(isset($cols[$c])) $sel[]=$c;
                $st=$pdo->prepare('SELECT '.implode(',',$sel).' FROM master_kelas WHERE id=? LIMIT 1'); $st->execute([$kelasId]);
                $row=$st->fetch(PDO::FETCH_ASSOC); if($row) $mk=array_merge($mk,$row);
            } catch(Throwable $e) {}
        }
        $jenis=strtoupper(trim((string)$mk['jenis_lomba']));
        $base=mkDurasiPertandinganAktif($cfg,(string)$mk['jenis_lomba'],(string)$mk['nama_kategori'],(string)$mk['kelompok_tanding'],
            isset($mk['durasi_override_detik']) && $mk['durasi_override_detik']!==null ? (int)$mk['durasi_override_detik'] : null);
        if ($jenis !== 'RANDORI') {
            $minOv = isset($mk['embu_min_override_detik']) && $mk['embu_min_override_detik']!==null ? (int)$mk['embu_min_override_detik'] : null;
            $maxOv = isset($mk['embu_max_override_detik']) && $mk['embu_max_override_detik']!==null ? (int)$mk['embu_max_override_detik'] : null;
            $denOv = isset($mk['embu_denda_waktu_override']) && $mk['embu_denda_waktu_override']!==null ? (float)$mk['embu_denda_waktu_override'] : null;
            if ($minOv !== null || $maxOv !== null || $denOv !== null) {
                $min = $minOv !== null ? max(0,$minOv) : (int)($base['min_detik']??90);
                $max = $maxOv !== null ? max(1,$maxOv) : (int)($base['max_detik']??120);
                if ($min>$max) $min=$max;
                $base['min_detik']=$min; $base['max_detik']=$max; $base['durasi_detik']=$max;
                $base['durasi_menit_jadwal']=max(1,(int)ceil($max/60));
                $base['denda_poin']=$denOv !== null ? max(0.0,$denOv) : (float)($base['denda_poin']??5.0);
                $base['sumber']='override_kelas';
            }
        }
        if (!isset($base['denda_poin'])) $base['denda_poin']=0.0;
        return $base;
    }
}

if (!function_exists('bacaOverrideWaktuEmbu')) {
    /**
     * Helper kompatibilitas backend Manajemen Kelas.
     * Mengubah input menit/detik/denda Embu menjadi detik + nilai denda.
     */
    function bacaOverrideWaktuEmbu(array $src): array
    {
        if (empty($src['gunakan_waktu_embu_override'])) {
            return [
                'min' => null,
                'max' => null,
                'denda' => null,
            ];
        }

        $minMenit = max(0, min(60, (int)($src['embu_min_menit'] ?? 0)));
        $minDetik = max(0, min(59, (int)($src['embu_min_detik'] ?? 0)));
        $maxMenit = max(0, min(60, (int)($src['embu_max_menit'] ?? 0)));
        $maxDetik = max(0, min(59, (int)($src['embu_max_detik'] ?? 0)));

        $minTotal = ($minMenit * 60) + $minDetik;
        $maxTotal = ($maxMenit * 60) + $maxDetik;

        if ($maxTotal <= 0) {
            throw new InvalidArgumentException('Batas waktu maksimum Embu override harus lebih dari 0 detik.');
        }

        if ($minTotal > $maxTotal) {
            throw new InvalidArgumentException('Batas waktu minimum Embu tidak boleh melebihi batas maksimum.');
        }

        $denda = isset($src['embu_denda_waktu_override'])
            ? max(0.0, min(100.0, (float)$src['embu_denda_waktu_override']))
            : 0.0;

        return [
            'min' => $minTotal,
            'max' => $maxTotal,
            'denda' => $denda,
        ];
    }
}


if (!function_exists('mkRingkasanAturanPool')) {
    function mkRingkasanAturanPool(string $jenisLomba, int $jumlahPeserta, ?array $config = null): string
    {
        $r = mkAturanPool($jenisLomba, $jumlahPeserta, $config);
        return (string)($r['pesan'] ?? '');
    }
}

if (!function_exists('mkDefaultJuara3Bersama')) {
    function mkDefaultJuara3Bersama(array $config, string $jenisLomba): int
    {
        $cfg = mkNormalisasiConfigAturan($config);
        $jenis = strtolower(trim($jenisLomba)) === 'randori' ? 'randori' : 'embu';
        return !empty($cfg['podium'][$jenis]['juara_3_bersama']) ? 1 : 0;
    }
}

if (!function_exists('mkAturanPodiumKelas')) {
    function mkAturanPodiumKelas(PDO $pdo, int $kelasId, ?array $config = null): array
    {
        $cfg = mkNormalisasiConfigAturan($config ?: mkLoadAturanAktif($pdo));
        $out = [
            'kelas_id'=>$kelasId, 'jenis_lomba'=>'', 'juara_3_bersama'=>0,
            'sumber_juara_3'=>'aturan_aktif', 'status_medali'=>'MEDALI', 'hitung_medali'=>1
        ];
        if ($kelasId <= 0) return $out;
        try {
            $cols=[]; foreach($pdo->query("SHOW COLUMNS FROM master_kelas")->fetchAll(PDO::FETCH_ASSOC) as $c) $cols[strtolower((string)$c['Field'])]=true;
            $select=['id','jenis_lomba'];
            if(isset($cols['juara_3_override'])) $select[]='juara_3_override';
            if(isset($cols['status_medali'])) $select[]='status_medali';
            $st=$pdo->prepare('SELECT '.implode(',',$select).' FROM master_kelas WHERE id=? LIMIT 1'); $st->execute([$kelasId]);
            $mk=$st->fetch(PDO::FETCH_ASSOC)?:[];
            $out['jenis_lomba']=(string)($mk['jenis_lomba']??'');
            $out['juara_3_bersama']=mkDefaultJuara3Bersama($cfg,$out['jenis_lomba']);
            if(array_key_exists('juara_3_override',$mk) && $mk['juara_3_override'] !== null && $mk['juara_3_override'] !== '') {
                $out['juara_3_bersama']=((int)$mk['juara_3_override']===1)?1:0;
                $out['sumber_juara_3']='override_kelas';
            }
            $status=strtoupper(trim((string)($mk['status_medali']??'MEDALI')));
            if(!in_array($status,['MEDALI','EKSIBISI','FESTIVAL'],true)) $status='MEDALI';
            $out['status_medali']=$status;
            $out['hitung_medali']=$status==='MEDALI'?1:0;

            // Kompatibilitas Format Pertandingan Baru lama: Festival/Eksibisi tetap non-medali.
            try {
                $q=$pdo->prepare("SELECT aktifkan_format_baru,status_kelas,hitung_juara_umum,juara_3_bersama FROM kelas_format_config WHERE kelas_id=? LIMIT 1");
                $q->execute([$kelasId]); $kf=$q->fetch(PDO::FETCH_ASSOC);
                if($kf && (int)($kf['aktifkan_format_baru']??0)===1) {
                    $ks=strtoupper(trim((string)($kf['status_kelas']??'PRESTASI')));
                    if($ks==='FESTIVAL' || $ks==='EKSIBISI' || (int)($kf['hitung_juara_umum']??1)!==1) {
                        $out['status_medali']=$ks==='FESTIVAL'?'FESTIVAL':'EKSIBISI'; $out['hitung_medali']=0;
                    }
                    if($out['sumber_juara_3']!=='override_kelas' && array_key_exists('juara_3_bersama',$kf)) {
                        $out['juara_3_bersama']=!empty($kf['juara_3_bersama'])?1:0;
                        $out['sumber_juara_3']='format_kelas_legacy';
                    }
                }
            } catch (Throwable $ignore) {}
        } catch (Throwable $e) {}
        return $out;
    }
}

