<?php

// dashboard_admin.php
// MASSKENSHI V87 - BEBAN PERTANDINGAN DARI BAGAN/DRAWING
// - Jumlah pertandingan/penampilan dihitung langsung dari struktur Drawing/Bagan.
// - Tidak bergantung pada keberhasilan Generate Jadwal.
// - EMBU GAME 1 + GAME 2 = total penampilan kedua game.
// - EMBU POOL = penampilan tiap pool + penampilan final.
// - RANDORI POOL = pertandingan fisik per pool + crossover/final stage.
// - RANDORI GUGUR = seluruh pertandingan bracket sampai Final.
// - DOUBLE ELIM = Winner Bracket + Loser Bracket + Grand Final + Reset Final bila perlu.
// MASSKENSHI V86 - STRUKTUR NOMOR PERTANDINGAN LENGKAP
// - Jumlah nomor pertandingan aktif.
// - Jumlah peserta/entri per kelas.
// - Jumlah pool + isi peserta tiap Pool A-I.
// - Jumlah Game 1 dan Game 2.
// - Total partai riil.
// - Final Embu: jumlah finalis + partai final.
// - Final Randori: Final Pool / Grand Final / Final lainnya.
// - Estimasi waktu tetap memakai rundown_detail.
// MASSKENSHI V85 - RINCIAN PERTANDINGAN + POOL + ESTIMASI WAKTU
// - Tambah jumlah pool, jumlah partai riil, durasi/partai, dan estimasi total waktu per kelas.
// - Jumlah partai + waktu memakai rundown_detail authoritative bila jadwal sudah digenerate.
// - BYE durasi 0 tidak dihitung sebagai pertandingan dimainkan.
// MASSKENSHI V84.1 - DOWNLOAD RINCIAN PERTANDINGAN VISIBLE + V87 BAGAN AUTHORITATIVE
// MASSKENSHI V82 - DATA ACCURACY SAFE GUARD

   // Panggil pengecekan autentikasi

require_once 'auth_check.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once 'config.php'; // Pastikan file koneksi database Anda diikutsertakan


// ==========================================

// PENGAMBILAN DATA REAL-TIME DARI DATABASE

// ==========================================


// V82: indikator kesehatan dashboard berdasarkan keberhasilan query utama.
$db_dashboard_ok = true;

try {

    // 1. Total Kontingen Terdaftar

    $stmt_kontingen = $pdo->query("SELECT COUNT(*) as total FROM kontingen");

    $total_kontingen = $stmt_kontingen->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;


    // 2. Total Atlet Terdaftar & Rekapitulasi Gender (L/P)

    $stmt_atlet = $pdo->query("

        SELECT 

            COUNT(*) as total_atlet,

            SUM(CASE WHEN LOWER(jenis_kelamin) IN ('l', 'putra', 'male', 'pria') THEN 1 ELSE 0 END) as total_putra,

            SUM(CASE WHEN LOWER(jenis_kelamin) IN ('p', 'putri', 'female', 'wanita') THEN 1 ELSE 0 END) as total_putri

        FROM atlet

    ");

    $data_atlet = $stmt_atlet->fetch(PDO::FETCH_ASSOC);

    $total_atlet = $data_atlet['total_atlet'] ?? 0;

    $total_putra = $data_atlet['total_putra'] ?? 0;

    $total_putri = $data_atlet['total_putri'] ?? 0;


    // 3. Total Kelas Pertandingan Aktif

    $stmt_kelas = $pdo->query("SELECT COUNT(*) as total FROM master_kelas WHERE COALESCE(status_aktif,1) = 1");

    $total_kelas = $stmt_kelas->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;


    // 4. Total Official / Manager / Pelatih
    $stmt_official = $pdo->query("
        SELECT 
            COUNT(*) as total_official,
            SUM(CASE WHEN LOWER(COALESCE(jabatan,'')) LIKE '%manajer%' THEN 1 ELSE 0 END) as total_manajer,
            SUM(CASE WHEN LOWER(COALESCE(jabatan,'')) LIKE '%official%' THEN 1 ELSE 0 END) as total_official_murni,
            SUM(CASE WHEN LOWER(COALESCE(jabatan,'')) LIKE '%pelatih%' THEN 1 ELSE 0 END) as total_pelatih
        FROM manajer_official
    " );
    $data_official = $stmt_official->fetch(PDO::FETCH_ASSOC) ?: [];
    $total_official = $data_official['total_official'] ?? 0;
    $total_manajer = $data_official['total_manajer'] ?? 0;
    $total_official_murni = $data_official['total_official_murni'] ?? 0;
    $total_pelatih = $data_official['total_pelatih'] ?? 0;


    // 5. Total Wasit
    $total_wasit = 0;
    $total_wasit_aktif = 0;
    try {
        $stmt_wasit = $pdo->query("
            SELECT 
                COUNT(*) as total_wasit,
                SUM(CASE WHEN COALESCE(status_aktif,1) = 1 THEN 1 ELSE 0 END) as total_wasit_aktif
            FROM daftar_wasit
        " );
        $data_wasit = $stmt_wasit->fetch(PDO::FETCH_ASSOC) ?: [];
        $total_wasit = $data_wasit['total_wasit'] ?? 0;
        $total_wasit_aktif = $data_wasit['total_wasit_aktif'] ?? 0;
    } catch (Throwable $e) {
        $total_wasit = 0;
        $total_wasit_aktif = 0;
    }


    // 6. Kueri Rincian Struktur Pertandingan Per Nomor
    // V83 AUTHORITATIVE:
    // - SUMBER UTAMA  : pendaftaran_atlet
    // - FALLBACK LAMA : pemetaan_by_name, hanya jika pasangan atlet+kelas
    //                   belum tersedia di pendaftaran_atlet
    // - COUNT DISTINCT mencegah atlet/kontingen dihitung ganda.
    //
    // Catatan kompatibilitas:
    // MySQL 5.7 aman karena tidak menggunakan CTE / window function.

    $sql_detail_kelas = "
        SELECT
            mk.id AS kelas_id,
            mk.nama_kategori AS kategori,
            mk.jenis_lomba,
            COALESCE(mk.sistem_pertandingan,'') AS sistem_pertandingan,
            COALESCE(mk.jumlah_atlet,1) AS atlet_per_peserta,
            COALESCE(mk.status_aktif,1) AS status_aktif,
            COUNT(DISTINCT src.kontingen_id) AS jml_kontingen,
            COUNT(DISTINCT src.atlet_id) AS jml_atlet

        FROM master_kelas mk

        LEFT JOIN (
            /* ============================================================
             * SUMBER UTAMA: pendaftaran_atlet
             * ============================================================ */
            SELECT
                COALESCE(pa.kelas_id,0) AS kelas_id,
                COALESCE(pa.nama_kategori,'') AS kategori_tanding,
                pa.atlet_id,
                a.kontingen_id
            FROM pendaftaran_atlet pa
            INNER JOIN atlet a
                ON a.id = pa.atlet_id
            WHERE pa.atlet_id IS NOT NULL
              AND pa.atlet_id > 0

            UNION ALL

            /* ============================================================
             * FALLBACK: pemetaan_by_name
             * Hanya ambil jika atlet+kelas/kategori belum ada di
             * pendaftaran_atlet.
             * ============================================================ */
            SELECT
                COALESCE(pbn.kelas_id,0) AS kelas_id,
                COALESCE(pbn.kategori_tanding,'') AS kategori_tanding,
                pbn.atlet_id,
                a2.kontingen_id
            FROM pemetaan_by_name pbn
            INNER JOIN atlet a2
                ON a2.id = pbn.atlet_id
            WHERE pbn.atlet_id IS NOT NULL
              AND pbn.atlet_id > 0
              AND NOT EXISTS (
                    SELECT 1
                    FROM pendaftaran_atlet pa2
                    WHERE pa2.atlet_id = pbn.atlet_id
                      AND (
                            (
                                COALESCE(pa2.kelas_id,0) > 0
                                AND COALESCE(pbn.kelas_id,0) > 0
                                AND pa2.kelas_id = pbn.kelas_id
                            )
                            OR
                            (
                                TRIM(COALESCE(pa2.nama_kategori,'')) <> ''
                                AND TRIM(COALESCE(pbn.kategori_tanding,'')) <> ''
                                AND LOWER(TRIM(pa2.nama_kategori))
                                    = LOWER(TRIM(pbn.kategori_tanding))
                            )
                          )
              )
        ) src
          ON (
                src.kelas_id = mk.id
                OR
                (
                    (src.kelas_id IS NULL OR src.kelas_id = 0)
                    AND LOWER(TRIM(src.kategori_tanding))
                        = LOWER(TRIM(mk.nama_kategori))
                )
             )

        GROUP BY
            mk.id,
            mk.nama_kategori,
            mk.jenis_lomba,
            mk.sistem_pertandingan,
            mk.jumlah_atlet,
            mk.status_aktif

        ORDER BY
            mk.jenis_lomba DESC,
            mk.nama_kategori ASC
    ";

    $stmt_detail = $pdo->query($sql_detail_kelas);

    $detail_kelas = $stmt_detail->fetchAll(PDO::FETCH_ASSOC);

    // ============================================================
    // V85 — RINCIAN PERTANDINGAN / POOL / ESTIMASI WAKTU
    // ============================================================
    $cfgDurasiV85 = ['durasi_randori' => 8, 'durasi_embu' => 5];

    try {
        $stCfgV85 = $pdo->query("SELECT durasi_randori,durasi_embu FROM config_jadwal WHERE id=1 LIMIT 1");
        $rowCfgV85 = $stCfgV85 ? ($stCfgV85->fetch(PDO::FETCH_ASSOC) ?: []) : [];
        if (isset($rowCfgV85['durasi_randori'])) $cfgDurasiV85['durasi_randori'] = max(0,(int)$rowCfgV85['durasi_randori']);
        if (isset($rowCfgV85['durasi_embu'])) $cfgDurasiV85['durasi_embu'] = max(0,(int)$rowCfgV85['durasi_embu']);
    } catch (Throwable $e) {}

    // Jumlah pool dari hasil drawing: POOL_A .. POOL_I.
    $poolByClassV85 = [];
    try {
        $stPoolV85 = $pdo->query("
            SELECT kelas_id,
                   COUNT(DISTINCT UPPER(TRIM(COALESCE(babak,'')))) AS jumlah_pool
            FROM hasil_drawing
            WHERE UPPER(TRIM(COALESCE(babak,''))) REGEXP '^POOL_[A-I]$'
            GROUP BY kelas_id
        ");
        foreach (($stPoolV85 ? $stPoolV85->fetchAll(PDO::FETCH_ASSOC) : []) as $rV85) {
            $kidV85 = (int)($rV85['kelas_id'] ?? 0);
            if ($kidV85 > 0) $poolByClassV85[$kidV85] = (int)($rV85['jumlah_pool'] ?? 0);
        }
    } catch (Throwable $e) {}

    // Jumlah pertandingan riil dan total waktu dari rundown.
    // Engine jadwal modern memberi BYE durasi 0 menit, sehingga otomatis tidak dihitung.
    $rundownByClassV85 = [];
    try {
        $stRunV85 = $pdo->query("
            SELECT
                master_kelas_id AS kelas_id,
                SUM(CASE WHEN COALESCE(durasi_menit,0) > 0 THEN 1 ELSE 0 END) AS jumlah_partai,
                SUM(CASE WHEN COALESCE(durasi_menit,0) > 0 THEN COALESCE(durasi_menit,0) ELSE 0 END) AS total_menit,
                MIN(CASE WHEN COALESCE(durasi_menit,0) > 0 THEN durasi_menit ELSE NULL END) AS durasi_min,
                MAX(CASE WHEN COALESCE(durasi_menit,0) > 0 THEN durasi_menit ELSE NULL END) AS durasi_max,
                SUM(CASE
                        WHEN COALESCE(durasi_menit,0) > 0
                         AND UPPER(COALESCE(keterangan_partai,'')) REGEXP '(^|[^A-Z])FINAL([^A-Z]|$)'
                        THEN 1 ELSE 0
                    END) AS final_total,
                SUM(CASE
                        WHEN COALESCE(durasi_menit,0) > 0
                         AND UPPER(COALESCE(keterangan_partai,'')) LIKE '%FINAL POOL%'
                        THEN 1 ELSE 0
                    END) AS final_pool,
                SUM(CASE
                        WHEN COALESCE(durasi_menit,0) > 0
                         AND UPPER(COALESCE(keterangan_partai,'')) LIKE '%GRAND FINAL%'
                        THEN 1 ELSE 0
                    END) AS grand_final
            FROM rundown_detail
            GROUP BY master_kelas_id
        ");
        foreach (($stRunV85 ? $stRunV85->fetchAll(PDO::FETCH_ASSOC) : []) as $rV85) {
            $kidV85 = (int)($rV85['kelas_id'] ?? 0);
            if ($kidV85 <= 0) continue;
            $rundownByClassV85[$kidV85] = [
                'jumlah_partai' => (int)($rV85['jumlah_partai'] ?? 0),
                'total_menit' => (int)($rV85['total_menit'] ?? 0),
                'durasi_min' => (int)($rV85['durasi_min'] ?? 0),
                'durasi_max' => (int)($rV85['durasi_max'] ?? 0),
                'final_total' => (int)($rV85['final_total'] ?? 0),
                'final_pool' => (int)($rV85['final_pool'] ?? 0),
                'grand_final' => (int)($rV85['grand_final'] ?? 0),
            ];
        }
    } catch (Throwable $e) {}


    // ============================================================
    // V86 — STRUKTUR DRAWING PER KELAS
    // ============================================================
    $drawingStructureV86 = [];
    try {
        $stDrawV86 = $pdo->query("
            SELECT
                kelas_id,
                UPPER(TRIM(COALESCE(babak,''))) AS babak,
                COUNT(DISTINCT peserta_id) AS jumlah
            FROM hasil_drawing
            WHERE COALESCE(kelas_id,0) > 0
            GROUP BY kelas_id, UPPER(TRIM(COALESCE(babak,'')))
            ORDER BY kelas_id ASC, babak ASC
        ");

        foreach (($stDrawV86 ? $stDrawV86->fetchAll(PDO::FETCH_ASSOC) : []) as $dV86) {
            $kidV86 = (int)($dV86['kelas_id'] ?? 0);
            $stageV86 = strtoupper(trim((string)($dV86['babak'] ?? '')));
            $countV86 = (int)($dV86['jumlah'] ?? 0);
            if ($kidV86 <= 0 || $stageV86 === '') continue;

            if (!isset($drawingStructureV86[$kidV86])) {
                $drawingStructureV86[$kidV86] = [
                    'pools' => [],
                    'game1' => 0,
                    'game2' => 0,
                    'gugur' => 0,
                    'double_elim' => 0,
                    'final_langsung' => 0,
                    'finalis' => 0,
                    'round_robin_3' => 0,
                ];
            }

            if (preg_match('/^POOL_([A-I])$/', $stageV86, $pmV86)) {
                $drawingStructureV86[$kidV86]['pools'][$pmV86[1]] = $countV86;
            } elseif ($stageV86 === 'GAME_1') {
                $drawingStructureV86[$kidV86]['game1'] = $countV86;
            } elseif ($stageV86 === 'GAME_2') {
                $drawingStructureV86[$kidV86]['game2'] = $countV86;
            } elseif ($stageV86 === 'GUGUR') {
                $drawingStructureV86[$kidV86]['gugur'] = $countV86;
            } elseif ($stageV86 === 'DOUBLE_ELIM') {
                $drawingStructureV86[$kidV86]['double_elim'] = $countV86;
            } elseif ($stageV86 === 'FINAL_LANGSUNG') {
                $drawingStructureV86[$kidV86]['final_langsung'] = $countV86;
            } elseif ($stageV86 === 'FINAL') {
                $drawingStructureV86[$kidV86]['finalis'] = $countV86;
            } elseif ($stageV86 === 'ROUND_ROBIN_3') {
                $drawingStructureV86[$kidV86]['round_robin_3'] = $countV86;
            }
        }
    } catch (Throwable $e) {
        $drawingStructureV86 = [];
    }


    // ============================================================
    // V87 — TOPOLOGY RANDORI POOL DARI SNAPSHOT DRAWING
    // ============================================================
    $poolAdvanceModeV87 = [];
    try {
        $stSnapV87 = $pdo->query("
            SELECT kelas_id,resolved_rule_json
            FROM drawing_rule_snapshot
        ");
        foreach (($stSnapV87 ? $stSnapV87->fetchAll(PDO::FETCH_ASSOC) : []) as $sV87) {
            $kidV87 = (int)($sV87['kelas_id'] ?? 0);
            if ($kidV87 <= 0) continue;

            $jV87 = json_decode((string)($sV87['resolved_rule_json'] ?? ''), true);
            $modeV87 = is_array($jV87)
                ? strtolower(trim((string)($jV87['pool_advance_mode'] ?? '')))
                : '';

            if (!in_array($modeV87,['crossover','juara_pool'],true)) {
                $modeV87 = 'crossover';
            }
            $poolAdvanceModeV87[$kidV87] = $modeV87;
        }
    } catch (Throwable $e) {
        $poolAdvanceModeV87 = [];
    }

    foreach ($detail_kelas as &$kelasV85) {
        $kidV85 = (int)($kelasV85['kelas_id'] ?? 0);
        $jenisRawV85 = strtolower(trim((string)($kelasV85['jenis_lomba'] ?? '')));
        $kategoriV85 = trim((string)($kelasV85['kategori'] ?? ''));
        $isRandoriV85 = ($jenisRawV85 === 'randori' || stripos($kategoriV85,'randori') !== false);

        $drawV86 = $drawingStructureV86[$kidV85] ?? [
            'pools'=>[], 'game1'=>0, 'game2'=>0, 'gugur'=>0,
            'double_elim'=>0, 'final_langsung'=>0, 'finalis'=>0,
            'round_robin_3'=>0
        ];

        $poolsV86 = (array)($drawV86['pools'] ?? []);
        ksort($poolsV86);
        $poolTotalV86 = array_sum(array_map('intval',$poolsV86));

        $kelasV85['jumlah_pool'] = count($poolsV86);
        $kelasV85['pool_detail'] = $poolsV86;
        $kelasV85['game1_count'] = (int)($drawV86['game1'] ?? 0);
        $kelasV85['game2_count'] = (int)($drawV86['game2'] ?? 0);
        $kelasV85['finalis_count'] = (int)($drawV86['finalis'] ?? 0);

        $pesertaDrawingV86 = max(
            $poolTotalV86,
            (int)($drawV86['game1'] ?? 0),
            (int)($drawV86['game2'] ?? 0),
            (int)($drawV86['gugur'] ?? 0),
            (int)($drawV86['double_elim'] ?? 0),
            (int)($drawV86['final_langsung'] ?? 0),
            (int)($drawV86['round_robin_3'] ?? 0)
        );

        $atletPerPesertaV86 = max(1,(int)($kelasV85['atlet_per_peserta'] ?? 1));
        $fallbackPesertaV86 = (int)ceil(((int)($kelasV85['jml_atlet'] ?? 0)) / $atletPerPesertaV86);

        if ($pesertaDrawingV86 > 0) {
            $kelasV85['jumlah_peserta'] = $pesertaDrawingV86;
            $kelasV85['sumber_peserta'] = 'DRAWING';
        } else {
            $kelasV85['jumlah_peserta'] = $fallbackPesertaV86;
            $kelasV85['sumber_peserta'] = 'PENDAFTARAN';
        }

        // ========================================================
        // V87 — BEBAN DARI DRAWING / BAGAN
        // ========================================================
        $durV87=$isRandoriV85
            ? (int)$cfgDurasiV85['durasi_randori']
            : (int)$cfgDurasiV85['durasi_embu'];

        $kelasV85['durasi_partai_min']=$durV87;
        $kelasV85['durasi_partai_max']=$durV87;
        $kelasV85['jumlah_partai']=0;
        $kelasV85['jumlah_partai_min']=0;
        $kelasV85['jumlah_partai_max']=0;
        $kelasV85['jumlah_partai_teks']='0';
        $kelasV85['beban_jenis']=$isRandoriV85 ? 'PERTANDINGAN' : 'PENAMPILAN';
        $kelasV85['struktur_bagan_detail']='-';
        $kelasV85['final_detail_v87']='-';
        $kelasV85['estimasi_menit_min']=0;
        $kelasV85['estimasi_menit_max']=0;
        $kelasV85['estimasi_menit']=0;
        $kelasV85['sumber_estimasi']='BAGAN / DRAWING';

        if (!$isRandoriV85) {
            // ================== EMBU ==================
            $g1V87=(int)($drawV86['game1']??0);
            $g2V87=(int)($drawV86['game2']??0);

            if ($g1V87>0 || $g2V87>0) {
                $totalV87=$g1V87+$g2V87;

                $kelasV85['jumlah_partai']=$totalV87;
                $kelasV85['jumlah_partai_min']=$totalV87;
                $kelasV85['jumlah_partai_max']=$totalV87;
                $kelasV85['jumlah_partai_teks']=(string)$totalV87;
                $kelasV85['struktur_bagan_detail']=
                    'Game 1: '.$g1V87.' penampilan | '.
                    'Game 2: '.$g2V87.' penampilan | '.
                    'Total: '.$totalV87.' penampilan';
                $kelasV85['final_detail_v87']='Tidak ada Final terpisah';
            } elseif ($poolsV86) {
                $finalActualV87=(int)($drawV86['finalis']??0);
                $finalExpectedV87=v87ExpectedEmbuFinalists(
                    count($poolsV86),
                    $finalActualV87
                );
                $bpV87=v87EmbuPoolBreakdown($poolsV86,$finalExpectedV87);
                $totalV87=(int)$bpV87['total'];

                $kelasV85['jumlah_partai']=$totalV87;
                $kelasV85['jumlah_partai_min']=$totalV87;
                $kelasV85['jumlah_partai_max']=$totalV87;
                $kelasV85['jumlah_partai_teks']=(string)$totalV87;
                $kelasV85['struktur_bagan_detail']=$bpV87['detail'].
                    ' | Total: '.$totalV87.' penampilan';
                $kelasV85['final_detail_v87']=$bpV87['final'];
                $kelasV85['finalis_count']=$finalExpectedV87;
            } else {
                $directV87=max(
                    (int)($drawV86['final_langsung']??0),
                    (int)($drawV86['finalis']??0),
                    (int)($kelasV85['jumlah_peserta']??0)
                );

                $kelasV85['jumlah_partai']=$directV87;
                $kelasV85['jumlah_partai_min']=$directV87;
                $kelasV85['jumlah_partai_max']=$directV87;
                $kelasV85['jumlah_partai_teks']=(string)$directV87;
                $kelasV85['struktur_bagan_detail']=$directV87>0
                    ? 'Final/Langsung: '.$directV87.' penampilan'
                    : 'Belum Drawing';
                $kelasV85['final_detail_v87']=$directV87>0
                    ? 'Final/Langsung: '.$directV87.' penampilan'
                    : '-';

                if ($directV87<=0) $kelasV85['sumber_estimasi']='BELUM DRAWING';
            }
        } else {
            // ================= RANDORI =================
            $rr3V87=(int)($drawV86['round_robin_3']??0);
            $gugurV87=(int)($drawV86['gugur']??0);
            $doubleV87=(int)($drawV86['double_elim']??0);
            $directV87=(int)($drawV86['final_langsung']??0);

            if ($poolsV86) {
                $modeV87=$poolAdvanceModeV87[$kidV85]??'crossover';
                $rpV87=v87RandoriPoolBreakdown($poolsV86,$modeV87);
                $totalV87=(int)$rpV87['total'];

                $kelasV85['jumlah_partai']=$totalV87;
                $kelasV85['jumlah_partai_min']=$totalV87;
                $kelasV85['jumlah_partai_max']=$totalV87;
                $kelasV85['jumlah_partai_teks']=(string)$totalV87;
                $kelasV85['struktur_bagan_detail']=$rpV87['detail'].
                    ' | Total: '.$totalV87.' pertandingan';
                $kelasV85['final_detail_v87']=$rpV87['final'];
            } elseif ($rr3V87===3) {
                $kelasV85['jumlah_partai']=3;
                $kelasV85['jumlah_partai_min']=3;
                $kelasV85['jumlah_partai_max']=3;
                $kelasV85['jumlah_partai_teks']='3';
                $kelasV85['struktur_bagan_detail']=
                    '1/2 Kompetisi: 3 pertandingan';
                $kelasV85['final_detail_v87']=
                    'Peringkat akhir dari 1/2 kompetisi';
            } elseif ($doubleV87>0) {
                $deV87=v87DoubleElimBreakdown($doubleV87);

                $kelasV85['jumlah_partai']=(int)$deV87['max'];
                $kelasV85['jumlah_partai_min']=(int)$deV87['min'];
                $kelasV85['jumlah_partai_max']=(int)$deV87['max'];
                $kelasV85['jumlah_partai_teks']=
                    ((int)$deV87['min']===(int)$deV87['max'])
                    ? (string)$deV87['max']
                    : ((int)$deV87['min'].'-'.(int)$deV87['max']);
                $kelasV85['struktur_bagan_detail']=$deV87['detail'].
                    ' | Total: '.$kelasV85['jumlah_partai_teks'].' pertandingan';
                $kelasV85['final_detail_v87']=$deV87['final'];
            } elseif ($gugurV87>0) {
                $seV87=v87SingleElimBreakdown($gugurV87);
                $totalV87=(int)$seV87['total'];

                $kelasV85['jumlah_partai']=$totalV87;
                $kelasV85['jumlah_partai_min']=$totalV87;
                $kelasV85['jumlah_partai_max']=$totalV87;
                $kelasV85['jumlah_partai_teks']=(string)$totalV87;
                $kelasV85['struktur_bagan_detail']=$seV87['detail'].
                    ' | Total: '.$totalV87.' pertandingan';
                $kelasV85['final_detail_v87']=$seV87['final']>0
                    ? 'Final: 1 pertandingan'
                    : '-';
            } elseif ($directV87>=2) {
                $kelasV85['jumlah_partai']=1;
                $kelasV85['jumlah_partai_min']=1;
                $kelasV85['jumlah_partai_max']=1;
                $kelasV85['jumlah_partai_teks']='1';
                $kelasV85['struktur_bagan_detail']='Final Langsung: 1 pertandingan';
                $kelasV85['final_detail_v87']='Final: 1 pertandingan';
            } else {
                $kelasV85['struktur_bagan_detail']='Belum Drawing';
                $kelasV85['sumber_estimasi']='BELUM DRAWING';
            }
        }

        // Estimasi waktu berdasarkan beban bagan.
        $kelasV85['estimasi_menit_min']=
            (int)$kelasV85['jumlah_partai_min'] * max(0,$durV87);
        $kelasV85['estimasi_menit_max']=
            (int)$kelasV85['jumlah_partai_max'] * max(0,$durV87);
        $kelasV85['estimasi_menit']=$kelasV85['estimasi_menit_max'];

        // Bila rundown tersedia, durasi aktual dipakai sebagai informasi durasi/unit,
        // tetapi jumlah pertandingan/penampilan TIDAK diambil dari rundown.
        if (isset($rundownByClassV85[$kidV85])
            && (int)$rundownByClassV85[$kidV85]['jumlah_partai']>0) {
            $runV85=$rundownByClassV85[$kidV85];
            $kelasV85['durasi_partai_min']=(int)($runV85['durasi_min']??$durV87);
            $kelasV85['durasi_partai_max']=(int)($runV85['durasi_max']??$durV87);
        }
    }
    unset($kelasV85);



} catch (\PDOException $e) {

    $db_dashboard_ok = false;

    error_log('[dashboard_admin] ' . $e->getMessage());

    $total_kontingen = 0;

    $total_atlet = 0;

    $total_putra = 0;

    $total_putri = 0;

    $total_kelas = 0;

    $total_official = 0;
    $total_manajer = 0;
    $total_official_murni = 0;
    $total_pelatih = 0;
    $total_wasit = 0;
    $total_wasit_aktif = 0;

    $detail_kelas = [];

}





function v87NextPowerOfTwo(int $n): int {
    $n=max(2,$n);
    $p=1;
    while($p<$n) $p*=2;
    return $p;
}

function v87SingleElimBreakdown(int $n): array {
    if ($n <= 0) return ['total'=>0,'detail'=>'-','final'=>0];
    if ($n === 1) return ['total'=>0,'detail'=>'1 peserta • tanpa pertandingan','final'=>0];

    $size=v87NextPowerOfTwo($n);
    $parts=[];
    $first=max(0,$n-intdiv($size,2));
    if ($first>0) $parts[]='Round 1: '.$first;

    $slots=intdiv($size,4);
    $roundNo=2;
    while($slots>=1){
        if ($slots===1) $label='Final';
        elseif ($slots===2) $label='Semifinal';
        elseif ($slots===4) $label='Quarter Final';
        else $label='Round '.$roundNo;

        $parts[]=$label.': '.$slots;
        $slots=intdiv($slots,2);
        $roundNo++;
    }

    return [
        'total'=>max(0,$n-1),
        'detail'=>implode(' | ',$parts),
        'final'=>1,
    ];
}

function v87DoubleElimBreakdown(int $n): array {
    if ($n<=1) return ['min'=>0,'max'=>0,'detail'=>'-','final'=>'-'];

    $wb=max(0,$n-1);
    $lb=max(0,$n-2);
    $min=$wb+$lb+1;
    $max=$min+1;

    return [
        'min'=>$min,
        'max'=>$max,
        'detail'=>'Winner Bracket: '.$wb.
                 ' | Loser Bracket: '.$lb.
                 ' | Grand Final: 1 | Reset Final: 1 jika perlu',
        'final'=>'Grand Final: 1 | Reset Final: 1 jika perlu',
    ];
}

function v87ExpectedEmbuFinalists(int $poolCount, int $actualFinalis=0): int {
    if ($actualFinalis>0) return $actualFinalis;
    if ($poolCount===2) return 8;
    if ($poolCount===3) return 9;
    if ($poolCount>=4 && $poolCount<=8) return 8;
    if ($poolCount===9) return 9;
    return 0;
}

function v87EmbuPoolBreakdown(array $pools, int $finalCount): array {
    if (!$pools) return ['total'=>0,'detail'=>'-','final'=>'-'];

    ksort($pools);
    $parts=[];
    $poolTotal=0;
    foreach($pools as $label=>$jumlah){
        $n=max(0,(int)$jumlah);
        $poolTotal += $n;
        $parts[]='Pool '.strtoupper((string)$label).': '.$n.' penampilan';
    }

    if ($finalCount>0) $parts[]='Final: '.$finalCount.' penampilan';

    return [
        'total'=>$poolTotal+max(0,$finalCount),
        'detail'=>implode(' | ',$parts),
        'final'=>$finalCount>0 ? 'Final: '.$finalCount.' penampilan' : '-',
    ];
}

function v87RandoriPoolBreakdown(array $pools, string $mode='crossover'): array {
    if (!$pools) return ['total'=>0,'detail'=>'-','pool_detail'=>'-','final'=>'-'];

    ksort($pools);
    $poolParts=[];
    $poolTotal=0;

    foreach($pools as $label=>$jumlah){
        $n=max(0,(int)$jumlah);
        // Engine pool memakai bracket lokal; BYE auto-resolve, jadi pertandingan fisik = n-1.
        $matches=max(0,$n-1);
        $poolTotal += $matches;
        $poolParts[]='Pool '.strtoupper((string)$label).': '.$n.
                     ' peserta = '.$matches.' pertandingan';
    }

    $mode=strtolower(trim($mode));
    if (!in_array($mode,['crossover','juara_pool'],true)) $mode='crossover';

    $finalParts=[];
    $finalCount=0;
    $pc=count($pools);

    if ($pc===2) {
        if ($mode==='juara_pool') {
            $finalParts[]='Grand Final: 1';
            $finalCount=1;
        } else {
            $finalParts[]='Semifinal Crossover: 2';
            $finalParts[]='Grand Final: 1';
            $finalCount=3;
        }
    } elseif ($pc===4) {
        if ($mode==='juara_pool') {
            $finalParts[]='Semifinal Juara Pool: 2';
            $finalParts[]='Grand Final: 1';
            $finalCount=3;
        } else {
            $finalParts[]='Quarter Final Crossover: 4';
            $finalParts[]='Semifinal: 2';
            $finalParts[]='Grand Final: 1';
            $finalCount=7;
        }
    }

    return [
        'total'=>$poolTotal+$finalCount,
        'pool_detail'=>implode(' | ',$poolParts),
        'final'=>$finalParts ? implode(' | ',$finalParts) : '-',
        'detail'=>implode(' | ',array_merge(
            ['Mode: '.strtoupper($mode)],
            $poolParts,
            $finalParts
        )),
    ];
}

function formatDurasiKelasV85(int $menit): string {
    $menit = max(0,$menit);
    if ($menit <= 0) return '0 menit';

    $jam = intdiv($menit,60);
    $sisa = $menit % 60;

    if ($jam > 0 && $sisa > 0) return $menit.' menit (± '.$jam.' jam '.$sisa.' menit)';
    if ($jam > 0) return $menit.' menit (± '.$jam.' jam)';
    return $menit.' menit';
}



function formatPoolDetailV86(array $pools): string {
    if (!$pools) return 'Non-Pool';
    ksort($pools);
    $parts=[];
    foreach($pools as $label=>$jumlah){
        $parts[]='Pool '.strtoupper((string)$label).': '.(int)$jumlah.' peserta';
    }
    return implode(' | ',$parts);
}

function formatFinalDetailV86(array $kelas, bool $isRandori): string {
    return (string)($kelas['final_detail_v87'] ?? '-');
}


/* ============================================================
 * V85 — DOWNLOAD RINCIAN PERTANDINGAN PER KELAS
 * Menggunakan $detail_kelas yang sama dengan tabel dashboard.
 * ============================================================ */
if (isset($_GET['download']) && $_GET['download'] === 'rincian_kelas') {
    $filename = 'rincian_pertandingan_per_kelas_' . date('Ymd_His') . '.csv';

    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');

    $output = fopen('php://output', 'w');
    fwrite($output, "\xEF\xBB\xBF");

    fputcsv($output, ['RINGKASAN', 'JUMLAH NOMOR PERTANDINGAN AKTIF', (int)$total_kelas], ';');
    fputcsv($output, [], ';');

    fputcsv($output, [
        'NO',
        'JENIS LOMBA',
        'KATEGORI / NOMOR PERTANDINGAN',
        'JUMLAH KONTINGEN',
        'JUMLAH ATLET / KENSHI',
        'JUMLAH PESERTA / ENTRI',
        'JUMLAH POOL',
        'PESERTA TIAP POOL',
        'GAME 1 / PENAMPILAN',
        'GAME 2 / PENAMPILAN',
        'RINCIAN BAGAN / PERTANDINGAN PER POOL',
        'TOTAL PENAMPILAN / PERTANDINGAN',
        'FINAL / GRAND FINAL',
        'DURASI / PERTANDINGAN',
        'ESTIMASI TOTAL WAKTU KELAS',
        'SUMBER ESTIMASI',
        'STATUS KEAKTIFAN'
    ], ';');

    foreach (($detail_kelas ?? []) as $index => $kelas) {
        $jenisLombaRaw = strtolower(trim((string)($kelas['jenis_lomba'] ?? '')));
        $kategoriRaw = trim((string)($kelas['kategori'] ?? ''));
        $isRandori = ($jenisLombaRaw === 'randori' || stripos($kategoriRaw, 'randori') !== false);
        $jenisTeks = $isRandori ? 'RANDORI' : 'EMBU';
        $kelasAktif = ((int)($kelas['status_aktif'] ?? 1) === 1);

        $jumlahPoolV85 = (int)($kelas['jumlah_pool'] ?? 0);
        $jumlahPartaiV85 = (int)($kelas['jumlah_partai'] ?? 0);
        $estimasiMenitV85 = (int)($kelas['estimasi_menit'] ?? 0);
        $durMinV85 = (int)($kelas['durasi_partai_min'] ?? 0);
        $durMaxV85 = (int)($kelas['durasi_partai_max'] ?? 0);

        if ($durMinV85 > 0 && $durMaxV85 > 0 && $durMinV85 !== $durMaxV85) {
            $durasiPartaiTeksV85 = $durMinV85.'-'.$durMaxV85.' menit';
        } elseif ($durMaxV85 > 0) {
            $durasiPartaiTeksV85 = $durMaxV85.' menit';
        } else {
            $durasiPartaiTeksV85 = '-';
        }

        fputcsv($output, [
            $index + 1,
            $jenisTeks,
            $kategoriRaw,
            (int)($kelas['jml_kontingen'] ?? 0),
            (int)($kelas['jml_atlet'] ?? 0),
            (int)($kelas['jumlah_peserta'] ?? 0),
            $jumlahPoolV85,
            formatPoolDetailV86((array)($kelas['pool_detail'] ?? [])),
            (int)($kelas['game1_count'] ?? 0),
            (int)($kelas['game2_count'] ?? 0),
            (string)($kelas['struktur_bagan_detail'] ?? '-'),
            (string)($kelas['jumlah_partai_teks'] ?? $jumlahPartaiV85).' '.strtolower((string)($kelas['beban_jenis'] ?? '')),
            formatFinalDetailV86($kelas, $isRandori),
            $durasiPartaiTeksV85,
            ((int)($kelas['estimasi_menit_max'] ?? 0) > 0
                ? (
                    ((int)($kelas['estimasi_menit_min'] ?? 0) !== (int)($kelas['estimasi_menit_max'] ?? 0))
                    ? formatDurasiKelasV85((int)$kelas['estimasi_menit_min']).' s.d. '.formatDurasiKelasV85((int)$kelas['estimasi_menit_max'])
                    : formatDurasiKelasV85((int)$kelas['estimasi_menit_max'])
                  )
                : 'Belum tersedia'),
            (string)($kelas['sumber_estimasi'] ?? ''),
            $kelasAktif ? 'DIBUKA' : 'DITUTUP'
        ], ';');
    }

    fclose($output);
    exit;
}

$status_sistem = $db_dashboard_ok ? "AKTIF / ONLINE" : "GANGGUAN DATABASE";
$status_sistem_class = $db_dashboard_ok ? 'text-kempo_green' : 'text-red-400';
$status_sistem_dot = $db_dashboard_ok ? 'bg-kempo_green shadow-[0_0_8px_#16a34a]' : 'bg-red-500 shadow-[0_0_8px_#ef4444]';

?>

<!DOCTYPE html>

<html lang="id">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Beranda Administrator Utama - Sistem Kejuaraan Shorinji Kempo</title>

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <script src="https://cdn.tailwindcss.com"></script>

    <script>

        tailwind.config = {

            theme: {

                extend: {

                    fontFamily: { sans: ['Inter', 'sans-serif'] },

                    colors: {

                        pagebg: '#0f172a',

                        cardbg: '#1e293b',

                        bordergray: '#334155',

                        kempo_green: '#16a34a'

                    }

                }

            }

        }

    </script>

</head>

<body class="bg-pagebg font-sans text-gray-300 min-h-screen flex flex-col md:flex-row overflow-x-hidden">


    <!-- MOBILE HEADER NAVBAR (Hanya tampil di HP/Tablet kecil) -->

    <header class="md:hidden bg-cardbg border-b border-bordergray px-4 py-3 flex items-center justify-between sticky top-0 z-40">

        <div class="flex items-center gap-3">

            <button id="mobile-menu-btn" class="text-gray-300 hover:text-white focus:outline-none p-1 rounded-lg bg-[#0f172a] border border-bordergray">

                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">

                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>

                </svg>

            </button>

            <span class="font-bold text-white text-sm tracking-wide">KEMPO ADMIN</span>

        </div>

        <div class="<?= $db_dashboard_ok ? 'bg-kempo_green/20 text-kempo_green border-kempo_green/30' : 'bg-red-500/20 text-red-400 border-red-500/30' ?> border text-[10px] font-bold px-2.5 py-1 rounded-full flex items-center gap-1.5">

            <span class="w-2 h-2 rounded-full <?= $db_dashboard_ok ? 'bg-kempo_green' : 'bg-red-500' ?> animate-pulse"></span>

            <?= $db_dashboard_ok ? 'ONLINE' : 'GANGGUAN' ?>

        </div>

    </header>


    <!-- SIDEBAR WRAPPER (Responsive Drawer untuk Mobile) -->

    <div id="sidebar-container" class="fixed inset-y-0 left-0 z-50 transform -translate-x-full md:translate-x-0 transition-transform duration-300 ease-in-out md:static">

        <?php include 'sidebar.php'; ?>

    </div>


    <!-- BACKDROP OVERLAY UNTUK MOBILE MENU -->

    <div id="sidebar-backdrop" class="fixed inset-0 bg-black/60 z-40 hidden md:hidden backdrop-blur-sm transition-opacity"></div>


    <!-- MAIN CONTENT -->

    <main class="flex-1 p-4 sm:p-6 md:p-10 overflow-y-auto w-full max-w-full">

        <div class="max-w-7xl mx-auto space-y-6 md:space-y-8">

            

            <!-- HEADER DESKTOP & MOBILE INFO -->

            <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4 bg-cardbg/50 md:bg-transparent p-4 md:p-0 rounded-2xl border border-bordergray/50 md:border-none shadow-sm md:shadow-none">

                <div>

                    <h1 class="text-xl md:text-2xl font-extrabold text-white tracking-tight">Beranda Administrator</h1>

                    <p class="text-xs md:text-sm text-gray-400 mt-0.5">Ringkasan sistem dan rekapitulasi data real-time kejuaraan Shorinji Kempo.</p>

                </div>

                <div class="hidden md:flex bg-cardbg border border-bordergray px-4 py-2 rounded-xl text-xs font-semibold text-gray-300 shadow-inner items-center gap-2">

                    <svg class="w-4 h-4 text-kempo_green" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>

                    <?= date('d M Y, H:i') ?> WIB

                </div>

            </div>


            <!-- RINGKASAN ATAS (4 CARD) - Desain Modern App-Style -->

            <div class="grid grid-cols-2 xl:grid-cols-6 gap-3 sm:gap-6">

                <!-- Card Kontingen -->

                <div class="bg-cardbg border border-bordergray rounded-2xl p-4 sm:p-6 shadow-xl relative overflow-hidden group hover:border-kempo_green/50 transition-all">

                    <div class="absolute -right-4 -bottom-4 w-20 h-20 bg-blue-500/5 rounded-full blur-xl group-hover:bg-kempo_green/10 transition-all"></div>

                    <p class="text-[9px] sm:text-[10px] font-bold text-gray-400 uppercase tracking-widest mb-1 sm:mb-2">Kontingen</p>

                    <p class="text-2xl sm:text-3xl font-black text-white"><?= number_format($total_kontingen); ?></p>

                </div>

                <!-- Card Total Atlet -->

                <div class="bg-cardbg border border-bordergray rounded-2xl p-4 sm:p-6 shadow-xl relative overflow-hidden group hover:border-kempo_green/50 transition-all">

                    <div class="absolute -right-4 -bottom-4 w-20 h-20 bg-blue-500/5 rounded-full blur-xl group-hover:bg-kempo_green/10 transition-all"></div>

                    <p class="text-[9px] sm:text-[10px] font-bold text-gray-400 uppercase tracking-widest mb-1 sm:mb-2">Total Atlet</p>

                    <p class="text-2xl sm:text-3xl font-black text-white"><?= number_format($total_atlet); ?></p>

                </div>

                <!-- Card Kelas Pertandingan -->

                <div class="bg-cardbg border border-bordergray rounded-2xl p-4 sm:p-6 shadow-xl relative overflow-hidden group hover:border-kempo_green/50 transition-all">

                    <div class="absolute -right-4 -bottom-4 w-20 h-20 bg-blue-500/5 rounded-full blur-xl group-hover:bg-kempo_green/10 transition-all"></div>

                    <p class="text-[9px] sm:text-[10px] font-bold text-gray-400 uppercase tracking-widest mb-1 sm:mb-2">Nomor Pertandingan</p>

                    <p class="text-2xl sm:text-3xl font-black text-white"><?= number_format($total_kelas); ?></p>

                </div>

                <!-- Card Official / Manager -->

                <div class="bg-cardbg border border-bordergray rounded-2xl p-4 sm:p-6 shadow-xl relative overflow-hidden group hover:border-kempo_green/50 transition-all">

                    <div class="absolute -right-4 -bottom-4 w-20 h-20 bg-cyan-500/5 rounded-full blur-xl group-hover:bg-cyan-500/10 transition-all"></div>

                    <p class="text-[9px] sm:text-[10px] font-bold text-gray-400 uppercase tracking-widest mb-1 sm:mb-2">Official / Manager</p>

                    <p class="text-2xl sm:text-3xl font-black text-white"><?= number_format($total_official); ?></p>

                    <p class="text-[10px] text-gray-400 mt-1">Mgr: <?= number_format($total_manajer); ?> • Official: <?= number_format($total_official_murni); ?> • Pelatih: <?= number_format($total_pelatih); ?></p>

                </div>

                <!-- Card Wasit -->

                <div class="bg-cardbg border border-bordergray rounded-2xl p-4 sm:p-6 shadow-xl relative overflow-hidden group hover:border-kempo_green/50 transition-all">

                    <div class="absolute -right-4 -bottom-4 w-20 h-20 bg-purple-500/5 rounded-full blur-xl group-hover:bg-purple-500/10 transition-all"></div>

                    <p class="text-[9px] sm:text-[10px] font-bold text-gray-400 uppercase tracking-widest mb-1 sm:mb-2">Wasit</p>

                    <p class="text-2xl sm:text-3xl font-black text-white"><?= number_format($total_wasit); ?></p>

                    <p class="text-[10px] text-gray-400 mt-1">Aktif: <?= number_format($total_wasit_aktif); ?></p>

                </div>

                <!-- Card Status -->

                <div class="bg-cardbg border border-bordergray rounded-2xl p-4 sm:p-6 shadow-xl relative overflow-hidden col-span-2 xl:col-span-1">

                    <p class="text-[9px] sm:text-[10px] font-bold text-gray-400 uppercase tracking-widest mb-1 sm:mb-2">Status Sistem</p>

                    <p class="text-xs sm:text-sm font-bold <?= $status_sistem_class; ?> flex items-center gap-2 mt-1">

                        <span class="w-2.5 h-2.5 rounded-full <?= $status_sistem_dot; ?> animate-pulse"></span>

                        <?= htmlspecialchars($status_sistem); ?>

                    </p>

                </div>

            </div>


            <!-- REKAPITULASI & UNDUH DATA -->

            <div class="border-t border-bordergray/60 pt-6 md:pt-8">

                <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center mb-6 gap-4">

                    <div>

                        <h2 class="text-base sm:text-lg font-bold text-white uppercase tracking-wider">Rekapitulasi Kenshi</h2>

                        <p class="text-xs text-gray-400 mt-0.5">Statistik resmi kenshi, official/manajer, dan wasit terdaftar serta unduh laporan lengkap.</p>

                    </div>

                    <a href="export_excel.php" class="w-full sm:w-auto bg-kempo_green hover:bg-green-600 active:scale-95 text-white text-xs font-bold py-3 px-5 rounded-xl transition-all flex items-center justify-center gap-2 shadow-lg shadow-kempo_green/20">

                        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" /></svg>

                        DOWNLOAD EXCEL (3 SHEET)

                    </a>

                </div>


                <!-- 5 CARD REKAPITULASI -->

                <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-5 gap-4 sm:gap-6 mb-8">

                    <div class="bg-cardbg border border-bordergray rounded-2xl p-4 sm:p-6 shadow-lg flex justify-between items-center">

                        <div>

                            <p class="text-[9px] sm:text-[10px] font-bold text-gray-400 uppercase tracking-widest mb-1">Total Keseluruhan</p>

                            <p class="text-xl sm:text-2xl font-black text-white"><?= number_format($total_atlet); ?> <span class="text-xs font-normal text-gray-400">Kenshi</span></p>

                        </div>

                        <div class="bg-blue-500/10 border border-blue-500/20 p-3 rounded-xl text-blue-400"><span class="text-lg sm:text-xl">🥋</span></div>

                    </div>

                    <div class="bg-cardbg border border-bordergray rounded-2xl p-4 sm:p-6 shadow-lg flex justify-between items-center">

                        <div>

                            <p class="text-[9px] sm:text-[10px] font-bold text-blue-400 uppercase tracking-widest mb-1">Jumlah Putra (L)</p>

                            <p class="text-xl sm:text-2xl font-black text-white"><?= number_format($total_putra); ?> <span class="text-xs font-normal text-gray-400">Kenshi</span></p>

                        </div>

                        <div class="bg-blue-500/10 border border-blue-500/20 p-3 rounded-xl text-blue-400"><span class="text-lg sm:text-xl">👦</span></div>

                    </div>

                    <div class="bg-cardbg border border-bordergray rounded-2xl p-4 sm:p-6 shadow-lg flex justify-between items-center">

                        <div>

                            <p class="text-[9px] sm:text-[10px] font-bold text-pink-400 uppercase tracking-widest mb-1">Jumlah Putri (P)</p>

                            <p class="text-xl sm:text-2xl font-black text-white"><?= number_format($total_putri); ?> <span class="text-xs font-normal text-gray-400">Kenshi</span></p>

                        </div>

                        <div class="bg-pink-500/10 border border-pink-500/20 p-3 rounded-xl text-pink-400"><span class="text-lg sm:text-xl">👧</span></div>

                    </div>

                    <div class="bg-cardbg border border-bordergray rounded-2xl p-4 sm:p-6 shadow-lg flex justify-between items-center">

                        <div>

                            <p class="text-[9px] sm:text-[10px] font-bold text-cyan-400 uppercase tracking-widest mb-1">Official / Manager</p>

                            <p class="text-xl sm:text-2xl font-black text-white"><?= number_format($total_official); ?> <span class="text-xs font-normal text-gray-400">Personel</span></p>

                            <p class="text-[10px] text-gray-400 mt-1">M: <?= number_format($total_manajer); ?> • O: <?= number_format($total_official_murni); ?> • P: <?= number_format($total_pelatih); ?></p>

                        </div>

                        <div class="bg-cyan-500/10 border border-cyan-500/20 p-3 rounded-xl text-cyan-400"><span class="text-lg sm:text-xl">🪪</span></div>

                    </div>

                    <div class="bg-cardbg border border-bordergray rounded-2xl p-4 sm:p-6 shadow-lg flex justify-between items-center">

                        <div>

                            <p class="text-[9px] sm:text-[10px] font-bold text-purple-400 uppercase tracking-widest mb-1">Wasit</p>

                            <p class="text-xl sm:text-2xl font-black text-white"><?= number_format($total_wasit); ?> <span class="text-xs font-normal text-gray-400">Wasit</span></p>

                            <p class="text-[10px] text-gray-400 mt-1">Aktif: <?= number_format($total_wasit_aktif); ?></p>

                        </div>

                        <div class="bg-purple-500/10 border border-purple-500/20 p-3 rounded-xl text-purple-400"><span class="text-lg sm:text-xl">⚖️</span></div>

                    </div>

                </div>


                <!-- TABEL RINCIAN KELAS PERTANDINGAN -->

                <div class="bg-cardbg border border-bordergray rounded-2xl shadow-xl overflow-hidden">

                    <div class="p-4 sm:p-5 border-b border-bordergray bg-[#1e293b]/80">

                        <div class="flex flex-wrap items-center gap-2"><h3 class="text-xs sm:text-sm font-bold text-white uppercase tracking-wider">Rincian Data Per Kelas Pertandingan</h3><span class="text-[9px] font-bold px-2 py-0.5 rounded-md bg-emerald-500/10 text-emerald-400 border border-emerald-500/20">V83 SOURCE SAFE</span></div>

                        <p class="text-xs text-gray-400 mt-0.5">Distribusi peserta, pembagian pool, jumlah pertandingan riil, durasi partai, dan estimasi total waktu penyelesaian tiap kelas. BYE 0 menit tidak dihitung sebagai pertandingan.</p>

                        <div class="mt-4">
                            <a href="dashboard_admin.php?download=rincian_kelas"
                               class="inline-flex items-center justify-center gap-2 bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-black px-5 py-3 rounded-xl border border-emerald-400/40 shadow-lg shadow-emerald-950/30 transition-all">
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                          d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                                </svg>
                                DOWNLOAD RINCIAN PERTANDINGAN
                            </a>
                        </div>

                    </div>

                    <div class="overflow-x-auto w-full">

                        <table class="w-full text-xs sm:text-sm text-left whitespace-nowrap">

                            <thead class="text-[9px] sm:text-[10px] text-gray-400 uppercase bg-[#0f172a]/90 border-b border-bordergray">

                                <tr>
                                    <th scope="col" class="px-4 sm:px-6 py-3.5 font-bold">No</th>
                                    <th scope="col" class="px-4 sm:px-6 py-3.5 font-bold">Kategori / Nomor Pertandingan</th>
                                    <th scope="col" class="px-4 sm:px-6 py-3.5 font-bold text-center">Kontingen</th>
                                    <th scope="col" class="px-4 sm:px-6 py-3.5 font-bold text-center">Kenshi</th>
                                    <th scope="col" class="px-4 sm:px-6 py-3.5 font-bold text-center">Peserta / Entri</th>
                                    <th scope="col" class="px-4 sm:px-6 py-3.5 font-bold text-center">Pool & Peserta</th>
                                    <th scope="col" class="px-4 sm:px-6 py-3.5 font-bold text-center">Game 1 / Game 2</th>
                                    <th scope="col" class="px-4 sm:px-6 py-3.5 font-bold text-center">Rincian Bagan / Per Pool</th>
                                    <th scope="col" class="px-4 sm:px-6 py-3.5 font-bold text-center">Total Penampilan / Pertandingan</th>
                                    <th scope="col" class="px-4 sm:px-6 py-3.5 font-bold text-center">Final / Grand Final</th>
                                    <th scope="col" class="px-4 sm:px-6 py-3.5 font-bold text-center">Estimasi Waktu</th>
                                    <th scope="col" class="px-4 sm:px-6 py-3.5 font-bold text-center">Status</th>
</tr>

                            </thead>

                            <tbody class="divide-y divide-bordergray/50">

                                <?php if(empty($detail_kelas)): ?>

                                    <tr>

                                        <td colspan="12" class="px-6 py-8 text-center text-gray-500 italic">Belum ada data pemetaan atlet pada kelas pertandingan.</td>

                                    </tr>

                                <?php else: ?>

                                    <?php foreach ($detail_kelas as $index => $kelas): ?>

                                        <?php 

                                            $jenis_lomba = strtolower(trim($kelas['jenis_lomba'] ?? ''));

                                            $is_randori_class = ($jenis_lomba === 'randori' || stripos($kelas['kategori'], 'randori') !== false);

                                            $badge_bg = $is_randori_class ? 'bg-red-500/10 text-red-400 border-red-500/30' : 'bg-blue-500/10 text-blue-400 border-blue-500/30';

                                            $jenis_teks = $is_randori_class ? 'RANDORI' : 'EMBU';

                                        ?>

                                        <tr class="hover:bg-[#0f172a]/40 transition-colors">

                                            <td class="px-4 sm:px-6 py-4 font-medium text-gray-500"><?= $index + 1; ?></td>

                                            <td class="px-4 sm:px-6 py-4">

                                                <div class="flex items-center gap-2.5">

                                                    <span class="text-[8px] sm:text-[9px] font-bold px-2 py-0.5 rounded-md border <?= $badge_bg; ?> uppercase tracking-wider shrink-0">

                                                        <?= $jenis_teks; ?>

                                                    </span>

                                                    <span class="font-bold text-white"><?= htmlspecialchars($kelas['kategori']); ?></span>

                                                </div>

                                            </td>

                                            <td class="px-4 sm:px-6 py-4 text-center">

                                                <span class="bg-[#0f172a] border border-bordergray/60 px-3 py-1 rounded-xl font-bold text-gray-300 text-xs">

                                                    <?= number_format($kelas['jml_kontingen']); ?> Kontingen

                                                </span>

                                            </td>

                                            <td class="px-4 sm:px-6 py-4 text-center">

                                                <span class="bg-[#0f172a] border border-bordergray/60 px-3 py-1 rounded-xl font-bold text-gray-300 text-xs">

                                                    <?= number_format($kelas['jml_atlet']); ?> Kenshi

                                                </span>

                                            </td>

                                            <td class="px-4 sm:px-6 py-4 text-center">
                                                <div class="font-black text-cyan-300 text-sm">
                                                    <?= number_format((int)($kelas['jumlah_peserta'] ?? 0)); ?>
                                                </div>
                                                <div class="text-[9px] text-gray-500 mt-1">
                                                    <?= htmlspecialchars((string)($kelas['sumber_peserta'] ?? '')); ?>
                                                </div>
                                            </td>

                                            <td class="px-4 sm:px-6 py-4 text-center min-w-[230px]">
                                                <?php
                                                    $poolDetailV87=(array)($kelas['pool_detail']??[]);
                                                    $jumlahPoolV87=count($poolDetailV87);
                                                ?>
                                                <div class="font-black text-indigo-300 text-xs mb-1">
                                                    <?= $jumlahPoolV87>0 ? ($jumlahPoolV87.' Pool') : 'Non-Pool'; ?>
                                                </div>
                                                <div class="text-[10px] text-gray-400 whitespace-normal leading-relaxed">
                                                    <?= htmlspecialchars(formatPoolDetailV86($poolDetailV87)); ?>
                                                </div>
                                            </td>

                                            <td class="px-4 sm:px-6 py-4 text-center min-w-[190px]">
                                                <?php
                                                    $g1V87=(int)($kelas['game1_count']??0);
                                                    $g2V87=(int)($kelas['game2_count']??0);
                                                ?>
                                                <?php if($g1V87>0 || $g2V87>0): ?>
                                                    <div class="text-[10px] text-gray-300">Game 1: <b class="text-white"><?= $g1V87 ?></b> penampilan</div>
                                                    <div class="text-[10px] text-gray-300 mt-1">Game 2: <b class="text-white"><?= $g2V87 ?></b> penampilan</div>
                                                    <div class="text-[10px] text-emerald-300 font-black mt-1">Total <?= $g1V87+$g2V87 ?> penampilan</div>
                                                <?php else: ?>
                                                    <span class="text-gray-600">-</span>
                                                <?php endif; ?>
                                            </td>

                                            <td class="px-4 sm:px-6 py-4 text-center min-w-[380px]">
                                                <div class="text-[10px] text-gray-300 whitespace-normal leading-relaxed text-left">
                                                    <?= htmlspecialchars((string)($kelas['struktur_bagan_detail']??'-')); ?>
                                                </div>
                                            </td>

                                            <td class="px-4 sm:px-6 py-4 text-center min-w-[190px]">
                                                <?php
                                                    $jumlahTeksV87=(string)($kelas['jumlah_partai_teks']??'0');
                                                    $bebanJenisV87=strtoupper((string)($kelas['beban_jenis']??''));
                                                ?>
                                                <div class="bg-amber-500/10 border border-amber-500/20 px-3 py-2 rounded-xl">
                                                    <div class="font-black text-amber-300 text-lg"><?= htmlspecialchars($jumlahTeksV87) ?></div>
                                                    <div class="text-[9px] text-amber-200/70 uppercase tracking-wider mt-0.5"><?= htmlspecialchars($bebanJenisV87) ?></div>
                                                </div>
                                            </td>

                                            <td class="px-4 sm:px-6 py-4 text-center min-w-[250px]">
                                                <div class="text-[10px] text-fuchsia-300 whitespace-normal leading-relaxed font-bold">
                                                    <?= htmlspecialchars(formatFinalDetailV86($kelas,$is_randori_class)); ?>
                                                </div>
                                            </td>

                                            <td class="px-4 sm:px-6 py-4 text-center min-w-[220px]">
                                                <?php
                                                    $estimasiMinV87=(int)($kelas['estimasi_menit_min']??0);
                                                    $estimasiMaxV87=(int)($kelas['estimasi_menit_max']??0);
                                                    $durMinV87=(int)($kelas['durasi_partai_min']??0);
                                                    $durMaxV87=(int)($kelas['durasi_partai_max']??0);

                                                    if($durMinV87>0 && $durMaxV87>0 && $durMinV87!==$durMaxV87){
                                                        $durTeksV87=$durMinV87.'-'.$durMaxV87.' mnt/unit';
                                                    } elseif($durMaxV87>0){
                                                        $durTeksV87=$durMaxV87.' mnt/unit';
                                                    } else {
                                                        $durTeksV87='-';
                                                    }

                                                    if($estimasiMaxV87>0){
                                                        $estimasiTeksV87=($estimasiMinV87!==$estimasiMaxV87)
                                                            ? formatDurasiKelasV85($estimasiMinV87).' – '.formatDurasiKelasV85($estimasiMaxV87)
                                                            : formatDurasiKelasV85($estimasiMaxV87);
                                                    } else {
                                                        $estimasiTeksV87='Belum tersedia';
                                                    }
                                                ?>
                                                <div class="font-black text-emerald-300 text-xs">
                                                    <?= htmlspecialchars($estimasiTeksV87) ?>
                                                </div>
                                                <div class="text-[9px] text-gray-500 mt-1">
                                                    <?= htmlspecialchars($durTeksV87) ?> · <?= htmlspecialchars((string)($kelas['sumber_estimasi']??'')) ?>
                                                </div>
                                            </td>


<td class="px-4 sm:px-6 py-4 text-center">
                                                <?php $kelasAktif = ((int)($kelas['status_aktif'] ?? 1) === 1); ?>
                                                <span class="text-[9px] sm:text-[10px] font-bold uppercase tracking-wider flex items-center justify-center gap-1 py-1 px-2.5 rounded-xl w-fit mx-auto <?= $kelasAktif ? 'text-kempo_green bg-kempo_green/10 border border-kempo_green/20' : 'text-red-400 bg-red-500/10 border border-red-500/20' ?>">

                                                    <svg class="w-2.5 h-2.5 shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"></path></svg>

                                                    <?= $kelasAktif ? 'Dibuka' : 'Ditutup' ?>

                                                </span>

                                            </td>

                                        </tr>

                                    <?php endforeach; ?>

                                <?php endif; ?>

                            </tbody>

                        </table>

                    </div>

                </div>


            </div>

        </div>

    </main>


    <!-- SCRIPT INTERAKSI MOBILE SIDEBAR -->

    <script>

        const menuBtn = document.getElementById('mobile-menu-btn');

        const sidebarContainer = document.getElementById('sidebar-container');

        const backdrop = document.getElementById('sidebar-backdrop');


        function toggleSidebar() {

            sidebarContainer.classList.toggle('-translate-x-full');

            backdrop.classList.toggle('hidden');

        }


        if(menuBtn) {

            menuBtn.addEventListener('click', toggleSidebar);

        }

        if(backdrop) {

            backdrop.addEventListener('click', toggleSidebar);

        }

    </script>

</body>

</html> 