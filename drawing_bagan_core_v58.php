<?php
// MASSKENSHI V68 EXTENDED POOL BRIDGE
// MASSKENSHI V67 EXTENDED EMBU POOL
// MASSKENSHI V60 FIX3 POOL BRACKET + RANDORI 3P
// MASSKENSHI V60 RANDORI POOL ENGINE - struktur pool terpisah dari sistem authoritative.
// V58 FIX FINAL: peserta Drawing dari pendaftaran_atlet kelas_id/nama_kategori; pemetaan_by_name fallback.
// PDF ALL CLASSES V1: tombol download 1 PDF untuk seluruh kelas yang sudah diundi.
// PATCH V34: FIX TOMBOL DRAWING + VIP BYE STRICT Randori/Embu berdasarkan sistem pertandingan.
// PATCH V31: STOP REFRESH LOOP + EMBU TIE-BREAK AUTHORITATIVE (3 JURI AKTIF -> JURI 1)
// PATCH V30: EMBU TIE WINNER SOURCE - pilih record pemenang valid terbaru untuk propagasi bracket
// PATCH V27: LOSER BRACKET AUTHORITATIVE FROM INPUT_PENILAIAN (ANTI PLACEHOLDER REGRESSION)
// PATCH V35: RANDORI WAZA-ARI TIE-BREAK AUTHORITATIVE UNTUK WINNER/LOSER BRACKET.

// drawing_bagan.php
    // Panggil pengecekan autentikasi
require_once 'auth_check.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once 'config.php';
require_once __DIR__ . '/aturan_pool.php';
require_once __DIR__ . '/aturan_sistem_aktif.php';
require_once __DIR__ . '/v68_extended_pool_bridge.php';
$dbScores = [];
$kelas_id_aktif = $_GET['kelas_id'] ?? $_GET['kelas'] ?? 0;
if ($kelas_id_aktif > 0) {
    try {
        $st_sc = $pdo->prepare("SELECT match_id, skor_merah, skor_putih FROM log_skor_bagan WHERE kelas_id = ?");
        $st_sc->execute([$kelas_id_aktif]);
        $dbScores = $st_sc->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        $dbScores = [];
    }
}
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header("Location: login_admin.php");
    exit;
}

// OPTIMASI B2: simpan identitas admin/session lalu lepaskan PHP session lock.
// drawing_bagan.php hanya membaca session setelah autentikasi; request realtime lain
// tidak perlu ikut mengantre pada lock session halaman Drawing.
$drawing_session_key = session_id();
$drawing_admin_id = (int)($_SESSION['admin_id'] ?? $_SESSION['id'] ?? 0);
$drawing_admin_nama = trim((string)($_SESSION['nama_lengkap'] ?? $_SESSION['admin_nama'] ?? $_SESSION['username'] ?? 'Admin'));

// V36: token khusus aksi Buka Kunci Drawing. Dibuat sebelum session lock dilepas.
if (empty($_SESSION['drawing_unlock_token']) || !is_string($_SESSION['drawing_unlock_token'])) {
    $_SESSION['drawing_unlock_token'] = bin2hex(random_bytes(24));
}
$drawing_unlock_token = (string)$_SESSION['drawing_unlock_token'];

if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

// --------------------------------------------------------------------------
// V36 - BUKA KUNCI DRAWING RESMI
// Hanya mengubah status kelas kembali menjadi Belum Diundi.
// hasil_drawing lama dan drawing_audit_log_v2 TIDAK dihapus agar jejak lama tetap ada.
// Saat drawing baru dimulai, mekanisme reset-safe membuat run_id baru.
// --------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (($_GET['action'] ?? '') === 'unlock_drawing')) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

    try {
        $payload = json_decode(file_get_contents('php://input'), true);
        if (!is_array($payload)) $payload = [];

        $kelasIdUnlock = (int)($payload['kelas_id'] ?? 0);
        $tokenUnlock = (string)($payload['token'] ?? '');
        $confirmUnlock = strtoupper(trim((string)($payload['confirm'] ?? '')));

        if ($kelasIdUnlock <= 0) throw new RuntimeException('Kelas tidak valid.');
        if ($confirmUnlock !== 'BUKA KUNCI') throw new RuntimeException('Konfirmasi buka kunci tidak sesuai.');
        if ($drawing_unlock_token === '' || $tokenUnlock === '' || !hash_equals($drawing_unlock_token, $tokenUnlock)) {
            throw new RuntimeException('Token keamanan buka kunci tidak valid. Muat ulang halaman lalu coba lagi.');
        }

        $pdo->beginTransaction();
        try {
            $stUnlock = $pdo->prepare("SELECT id, nama_kategori, status_drawing FROM master_kelas WHERE id = ? FOR UPDATE");
            $stUnlock->execute([$kelasIdUnlock]);
            $kelasUnlock = $stUnlock->fetch(PDO::FETCH_ASSOC);
            if (!$kelasUnlock) throw new RuntimeException('Kelas tidak ditemukan.');

            $statusUnlock = trim((string)($kelasUnlock['status_drawing'] ?? 'Belum Diundi'));
            if (strcasecmp($statusUnlock, 'Sudah Diundi') !== 0) {
                throw new RuntimeException('Drawing kelas ini sudah dalam keadaan terbuka / Belum Diundi.');
            }

            // Penting: audit lama dan hasil resmi lama sengaja tidak dihapus di sini.
            // UI tidak akan memakainya selama status Belum Diundi, dan run drawing berikutnya
            // akan memiliki run_id baru sesuai mekanisme reset-safe yang sudah ada.
            $stSetOpen = $pdo->prepare("UPDATE master_kelas SET status_drawing = 'Belum Diundi' WHERE id = ?");
            $stSetOpen->execute([$kelasIdUnlock]);

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }

        echo json_encode([
            'status' => 'success',
            'kelas_id' => $kelasIdUnlock,
            'message' => 'Kunci drawing berhasil dibuka. Drawing baru dapat dimulai kembali dari putaran 1/3. Riwayat audit lama tetap tersimpan.'
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            try { $pdo->rollBack(); } catch (Throwable $ignore) {}
        }
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    exit;
}

// --------------------------------------------------------------------------
// V37 - PERBAIKAN TERBATAS EMBU BERPASANGAN PUTRI KYUKENSHI
// HANYA memperbaiki mapping nama/posisi peserta pada kelas ini.
// Nilai/skor/hasil_embu/log_skor_bagan dan kelas lain TIDAK disentuh.
// Acuan urutan pasangan final: PDF drawing resmi yang benar.
// --------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (($_GET['action'] ?? '') === 'repair_embu_putri_kyukenshi_names')) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

    try {
        $payload = json_decode(file_get_contents('php://input'), true);
        if (!is_array($payload)) $payload = [];

        $kelasIdRepair = (int)($payload['kelas_id'] ?? 0);
        $tokenRepair = (string)($payload['token'] ?? '');
        $confirmRepair = strtoupper(trim((string)($payload['confirm'] ?? '')));
        $targetKategori = 'EMBU BERPASANGAN PUTRI KYUKENSHI';

        if ($kelasIdRepair <= 0) throw new RuntimeException('Kelas tidak valid.');
        if ($confirmRepair !== 'PERBAIKI NAMA') throw new RuntimeException('Konfirmasi perbaikan tidak sesuai.');
        if ($drawing_unlock_token === '' || $tokenRepair === '' || !hash_equals($drawing_unlock_token, $tokenRepair)) {
            throw new RuntimeException('Token keamanan tidak valid. Muat ulang halaman lalu coba lagi.');
        }

        $norm = static function(string $v): string {
            $v = html_entity_decode($v, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $v = preg_replace('/\s+/u', ' ', trim($v)) ?? trim($v);
            return function_exists('mb_strtoupper') ? mb_strtoupper($v, 'UTF-8') : strtoupper($v);
        };
        $pairKey = static function(string $a, string $b) use ($norm): string {
            $arr = [$norm($a), $norm($b)];
            sort($arr, SORT_STRING);
            return implode('||', $arr);
        };

        // Urutan nomor undian yang BENAR agar layout Double Elimination menjadi:
        // G1 Hanifah-BYE; G2 Sabella-Graciana; G3 Naila-Fika; G4 Wanda-BYE.
        $expectedOrder = [
            ['HANIFAH QOTHRUNNADA', 'NASYWA ZAKY REIHANNA'],
            ['WANDA DIAN PRATIWI', 'SALSAVIA BAITI KHUMAIROH'],
            ['NAILA ATHASYAH FIKRI', 'VERONICA DAHAYU CITRA CHRISTANTI'],
            ['SABELLA LETIZA ORVALA', 'FELICIA PRAMESWARI SUNGKONO'],
            ['GRACIANA TATI OEMATAN', 'AGATHA ERMY TRESILDA KAPITAN'],
            ['FIKA PUTRI ARMEYLIA', 'NAJLA KHANSA SALSABILA'],
        ];

        $pdo->beginTransaction();
        try {
            $stClass = $pdo->prepare("SELECT id,nama_kategori,status_drawing FROM master_kelas WHERE id=? FOR UPDATE");
            $stClass->execute([$kelasIdRepair]);
            $kelasRepair = $stClass->fetch(PDO::FETCH_ASSOC);
            if (!$kelasRepair) throw new RuntimeException('Kelas tidak ditemukan.');
            if ($norm((string)$kelasRepair['nama_kategori']) !== $targetKategori) {
                throw new RuntimeException('Pengaman aktif: fungsi ini hanya boleh digunakan untuk EMBU BERPASANGAN PUTRI KYUKENSHI.');
            }
            if (strcasecmp(trim((string)$kelasRepair['status_drawing']), 'Sudah Diundi') !== 0) {
                throw new RuntimeException('Drawing kelas ini belum berstatus Sudah Diundi. Perbaikan dibatalkan.');
            }

            // Baca anggota pasangan TERKINI dengan aturan grouping yang sama dengan halaman Drawing.
            $stPbn = $pdo->prepare("\n                SELECT pbn.id AS pbn_id,pbn.kontingen_id,a.id AS atlet_id,a.nama_lengkap,k.nama_kontingen\n                FROM pemetaan_by_name pbn\n                JOIN atlet a ON a.id=pbn.atlet_id\n                JOIN kontingen k ON k.id=a.kontingen_id\n                WHERE LOWER(TRIM(pbn.kategori_tanding))=LOWER(TRIM(?))\n                ORDER BY k.nama_kontingen ASC,pbn.id ASC\n            ");
            $stPbn->execute([(string)$kelasRepair['nama_kategori']]);
            $pbnRows = $stPbn->fetchAll(PDO::FETCH_ASSOC) ?: [];
            if (count($pbnRows) < 12) throw new RuntimeException('Data pasangan tidak lengkap; minimal 12 atlet diperlukan. Tidak ada data yang diubah.');

            $byKontingen = [];
            foreach ($pbnRows as $r) {
                $kid = (string)($r['kontingen_id'] ?? '');
                $byKontingen[$kid][] = $r;
            }
            $currentPairs = [];
            foreach ($byKontingen as $rowsKontingen) {
                usort($rowsKontingen, fn($a,$b)=>(int)$a['pbn_id'] <=> (int)$b['pbn_id']);
                for ($i=0; $i<count($rowsKontingen); $i+=2) {
                    $a = $rowsKontingen[$i];
                    $b = $rowsKontingen[$i+1] ?? null;
                    if (!$b) continue;
                    $key = $pairKey((string)$a['nama_lengkap'], (string)$b['nama_lengkap']);
                    $currentPairs[$key] = [
                        'peserta_id' => (int)$a['pbn_id'],
                        'atlet_2_id' => (int)$b['atlet_id'],
                        'nama_1' => (string)$a['nama_lengkap'],
                        'nama_2' => (string)$b['nama_lengkap'],
                        'kontingen' => (string)$a['nama_kontingen'],
                    ];
                }
            }

            $orderedPairs = [];
            foreach ($expectedOrder as $pos => [$n1,$n2]) {
                $key = $pairKey($n1,$n2);
                if (!isset($currentPairs[$key])) {
                    throw new RuntimeException('Pasangan acuan tidak ditemukan: '.$n1.' & '.$n2.'. Perbaikan dibatalkan tanpa perubahan.');
                }
                $cp = $currentPairs[$key];
                // Gunakan urutan nama sesuai PDF acuan, tidak bergantung urutan ID pbn.
                $cp['label'] = $n1.' & '.$n2;
                $cp['nomor_undian'] = $pos + 1;
                $orderedPairs[] = $cp;
            }

            // Hanya enam row DOUBLE_ELIM kelas target yang boleh disentuh.
            $stHd = $pdo->prepare("SELECT id,peserta_id,nomor_undian,atlet_2_id FROM hasil_drawing WHERE kelas_id=? AND babak='DOUBLE_ELIM' ORDER BY nomor_undian ASC,id ASC FOR UPDATE");
            $stHd->execute([$kelasIdRepair]);
            $hdRows = $stHd->fetchAll(PDO::FETCH_ASSOC) ?: [];
            if (count($hdRows) !== 6) {
                throw new RuntimeException('Jumlah hasil drawing kelas target bukan 6 pasangan (terdeteksi '.count($hdRows).'). Perbaikan dibatalkan.');
            }

            $stHdUpd = $pdo->prepare("UPDATE hasil_drawing SET peserta_id=?,nomor_undian=?,atlet_2_id=? WHERE id=? AND kelas_id=?");
            $drawingChanged = 0;
            foreach ($orderedPairs as $i => $pair) {
                $row = $hdRows[$i];
                $newPeserta = (int)$pair['peserta_id'];
                $newNo = (int)$pair['nomor_undian'];
                $newAtlet2 = (int)$pair['atlet_2_id'];
                if ((int)$row['peserta_id'] !== $newPeserta || (int)$row['nomor_undian'] !== $newNo || (int)$row['atlet_2_id'] !== $newAtlet2) {
                    $stHdUpd->execute([$newPeserta,$newNo,$newAtlet2,(int)$row['id'],$kelasIdRepair]);
                    $drawingChanged += $stHdUpd->rowCount() > 0 ? 1 : 0;
                }
            }

            // Outcome Embu disimpan per G-x / rundown id. Nilainya TIDAK diubah;
            // kita hanya membaca winner yang sudah sah untuk membangun ulang nama jalur.
            $winnerByGame = [];
            try {
                $stOutcome = $pdo->prepare("\n                    SELECT he.id,he.pemenang,he.total_nilai_merah,he.total_nilai_putih,rd.keterangan_partai\n                    FROM hasil_embu he\n                    JOIN rundown_detail rd ON rd.id=he.peserta_id\n                    WHERE he.kelas_id=? AND rd.master_kelas_id=?\n                    ORDER BY he.id DESC\n                ");
                $stOutcome->execute([$kelasIdRepair,$kelasIdRepair]);
                foreach ($stOutcome->fetchAll(PDO::FETCH_ASSOC) as $o) {
                    if (!preg_match('/\\bG-?\\s*(\\d+)\\b/i',(string)$o['keterangan_partai'],$gm)) continue;
                    $g=(int)$gm[1];
                    if (isset($winnerByGame[$g])) continue;
                    $w=strtolower(trim((string)($o['pemenang']??'')));
                    if (!in_array($w,['merah','putih'],true)) {
                        $m=(float)($o['total_nilai_merah']??0); $b=(float)($o['total_nilai_putih']??0);
                        if ($m>$b) $w='merah'; elseif ($b>$m) $w='putih'; else $w='';
                    }
                    if (in_array($w,['merah','putih'],true)) $winnerByGame[$g]=$w;
                }
            } catch (Throwable $ignore) {}

            // Fallback winner dari session_matras, hanya bila hasil_embu belum punya keputusan.
            try {
                $stSm = $pdo->prepare("\n                    SELECT sm.pemenang,rd.keterangan_partai\n                    FROM session_matras sm JOIN rundown_detail rd ON rd.id=sm.peserta_id\n                    WHERE rd.master_kelas_id=? AND LOWER(TRIM(COALESCE(sm.pemenang,''))) IN ('merah','putih')\n                    ORDER BY sm.updated_at DESC\n                ");
                $stSm->execute([$kelasIdRepair]);
                foreach ($stSm->fetchAll(PDO::FETCH_ASSOC) as $o) {
                    if (!preg_match('/\\bG-?\\s*(\\d+)\\b/i',(string)$o['keterangan_partai'],$gm)) continue;
                    $g=(int)$gm[1];
                    if (!isset($winnerByGame[$g])) $winnerByGame[$g]=strtolower(trim((string)$o['pemenang']));
                }
            } catch (Throwable $ignore) {}

            $participant = static fn(string $label,string $kontingen='') => ['label'=>$label,'kontingen'=>$kontingen,'bye'=>false,'placeholder'=>false];
            $bye = static fn() => ['label'=>'BYE & -','kontingen'=>'','bye'=>true,'placeholder'=>false];
            $placeholder = static fn(string $label) => ['label'=>$label,'kontingen'=>'','bye'=>false,'placeholder'=>true];

            $seed=[];
            foreach ($orderedPairs as $p) $seed[]=$participant((string)$p['label'],(string)$p['kontingen']);
            while (count($seed)<8) $seed[]=$bye();

            $games=[]; $results=[];
            $games[1]=[$seed[0],$seed[7]];
            $games[2]=[$seed[3],$seed[4]];
            $games[3]=[$seed[2],$seed[5]];
            $games[4]=[$seed[1],$seed[6]];

            $resolve = static function(int $g,array $a,array $b,array $winnerByGame) use ($placeholder): array {
                if (!empty($a['bye']) && !empty($b['bye'])) return ['w'=>$a,'l'=>$b];
                if (!empty($a['bye']) && empty($b['bye'])) return ['w'=>$b,'l'=>$a];
                if (empty($a['bye']) && !empty($b['bye'])) return ['w'=>$a,'l'=>$b];
                $w=$winnerByGame[$g]??'';
                if ($w==='merah') return ['w'=>$a,'l'=>$b];
                if ($w==='putih') return ['w'=>$b,'l'=>$a];
                return ['w'=>$placeholder('Pemenang G-'.$g),'l'=>$placeholder('Kalah G-'.$g)];
            };

            for ($g=1;$g<=4;$g++) $results[$g]=$resolve($g,$games[$g][0],$games[$g][1],$winnerByGame);
            $games[5]=[$results[1]['l'],$results[3]['l']];
            $games[6]=[$results[2]['l'],$results[4]['l']];
            $games[7]=[$results[1]['w'],$results[2]['w']];
            $games[8]=[$results[3]['w'],$results[4]['w']];
            for ($g=5;$g<=8;$g++) $results[$g]=$resolve($g,$games[$g][0],$games[$g][1],$winnerByGame);
            $games[9]=[$results[7]['l'],$results[5]['w']];
            $games[10]=[$results[6]['w'],$results[8]['l']];
            $games[11]=[$results[7]['w'],$results[8]['w']];
            for ($g=9;$g<=11;$g++) $results[$g]=$resolve($g,$games[$g][0],$games[$g][1],$winnerByGame);
            $games[12]=[$results[9]['w'],$results[10]['w']];
            $results[12]=$resolve(12,$games[12][0],$games[12][1],$winnerByGame);
            $games[13]=[$results[12]['w'],$results[11]['l']];
            $results[13]=$resolve(13,$games[13][0],$games[13][1],$winnerByGame);
            $games[14]=[$results[11]['w'],$results[13]['w']];
            $results[14]=$resolve(14,$games[14][0],$games[14][1],$winnerByGame);
            $games[15]=[$results[14]['w'],$results[14]['l']];

            $stRd = $pdo->prepare("SELECT id,keterangan_partai,atlet_merah,atlet_putih,kontingen_merah,kontingen_putih FROM rundown_detail WHERE master_kelas_id=? FOR UPDATE");
            $stRd->execute([$kelasIdRepair]);
            $rdRows=$stRd->fetchAll(PDO::FETCH_ASSOC)?:[];
            $stRdUpd=$pdo->prepare("UPDATE rundown_detail SET atlet_merah=?,kontingen_merah=?,atlet_putih=?,kontingen_putih=? WHERE id=? AND master_kelas_id=?");
            $rundownChanged=0;
            foreach ($rdRows as $rd) {
                if (!preg_match('/\\bG-?\\s*(\\d+)\\b/i',(string)$rd['keterangan_partai'],$gm)) continue;
                $g=(int)$gm[1];
                if ($g<1 || $g>15 || !isset($games[$g])) continue;
                [$a,$b]=$games[$g];
                $newA=(string)$a['label']; $newB=(string)$b['label'];
                $newAk=(string)($a['kontingen']??''); $newBk=(string)($b['kontingen']??'');
                if ($newA !== trim((string)$rd['atlet_merah']) || $newB !== trim((string)$rd['atlet_putih']) || $newAk !== trim((string)$rd['kontingen_merah']) || $newBk !== trim((string)$rd['kontingen_putih'])) {
                    $stRdUpd->execute([$newA,$newAk,$newB,$newBk,(int)$rd['id'],$kelasIdRepair]);
                    $rundownChanged += $stRdUpd->rowCount()>0?1:0;
                }
            }

            $pdo->commit();

            echo json_encode([
                'status'=>'success',
                'kelas_id'=>$kelasIdRepair,
                'drawing_rows_changed'=>$drawingChanged,
                'rundown_rows_changed'=>$rundownChanged,
                'message'=>'Perbaikan terbatas selesai. Hanya mapping nama/posisi EMBU BERPASANGAN PUTRI KYUKENSHI yang diperbaiki; nilai/skor dan kelas lain tidak diubah.'
            ], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) { try{$pdo->rollBack();}catch(Throwable $ignore){} }
        http_response_code(400);
        echo json_encode(['status'=>'error','message'=>$e->getMessage()], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    }
    exit;
}

// --------------------------------------------------------------------------
// SINKRONISASI AUTHORITATIVE BAGAN -> RUNDOWN
// Dipakai setelah bagan selesai menghitung jalur aktual. Hanya memperbarui
// atlet_merah/atlet_putih pada baris G-x yang sudah ada; tidak mengubah urutan,
// court, kategori, status, atau struktur utama rundown.
// --------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (($_GET['action'] ?? '') === 'sync_rundown_from_bagan')) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

    try {
        $payload = json_decode(file_get_contents('php://input'), true);
        if (!is_array($payload)) $payload = [];

        $kelasIdSync = (int)($payload['kelas_id'] ?? $_GET['kelas_id'] ?? 0);
        $matchups = $payload['matchups'] ?? [];
        if ($kelasIdSync <= 0 || !is_array($matchups)) {
            throw new RuntimeException('Data sinkronisasi bagan tidak valid.');
        }

        $map = [];
        foreach ($matchups as $m) {
            if (!is_array($m)) continue;
            $matchId = strtoupper(trim((string)($m['match_id'] ?? '')));
            if (!preg_match('/^G-(\d+)$/', $matchId, $mm)) continue;

            $merah = trim(html_entity_decode((string)($m['atlet_merah'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $putih = trim(html_entity_decode((string)($m['atlet_putih'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if (function_exists('mb_substr')) {
                $merah = mb_substr($merah, 0, 1000, 'UTF-8');
                $putih = mb_substr($putih, 0, 1000, 'UTF-8');
            } else {
                $merah = substr($merah, 0, 1000);
                $putih = substr($putih, 0, 1000);
            }
            $kontMerah = trim(html_entity_decode((string)($m['kontingen_merah'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $kontPutih = trim(html_entity_decode((string)($m['kontingen_putih'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $map['G-' . (int)$mm[1]] = [$merah, $kontMerah, $putih, $kontPutih];
        }

        if (!$map) {
            echo json_encode(['status' => 'success', 'updated' => 0]);
            exit;
        }

        $stRows = $pdo->prepare("SELECT id, keterangan_partai, atlet_merah, atlet_putih, kontingen_merah, kontingen_putih FROM rundown_detail WHERE master_kelas_id = ?");
        $stRows->execute([$kelasIdSync]);
        $rows = $stRows->fetchAll(PDO::FETCH_ASSOC);

        $stUpd = $pdo->prepare("UPDATE rundown_detail SET atlet_merah = ?, kontingen_merah = ?, atlet_putih = ?, kontingen_putih = ? WHERE id = ? AND master_kelas_id = ?");
        $updated = 0;

        foreach ($rows as $row) {
            $ket = (string)($row['keterangan_partai'] ?? '');
            if (!preg_match('/\bG-?\s*(\d+)\b/i', $ket, $gm)) continue;
            $key = 'G-' . (int)$gm[1];
            if (!isset($map[$key])) continue;

            [$merahBaru, $kontMerahBaru, $putihBaru, $kontPutihBaru] = $map[$key];
            $merahLama = trim((string)($row['atlet_merah'] ?? ''));
            $putihLama = trim((string)($row['atlet_putih'] ?? ''));
            $kontMerahLama = trim((string)($row['kontingen_merah'] ?? ''));
            $kontPutihLama = trim((string)($row['kontingen_putih'] ?? ''));

            if ($merahBaru === '') $merahBaru = $merahLama;
            if ($putihBaru === '') $putihBaru = $putihLama;
            if ($kontMerahBaru === '' && $merahBaru === $merahLama) $kontMerahBaru = $kontMerahLama;
            if ($kontPutihBaru === '' && $putihBaru === $putihLama) $kontPutihBaru = $kontPutihLama;

            // V27: G-5 s.d. G-15 sudah disinkronkan secara authoritative oleh
            // input_penilaian.php. Drawing boleh mengisi placeholder -> peserta nyata,
            // tetapi TIDAK boleh menimpa peserta nyata yang sudah ada dengan hasil
            // resolver browser (termasuk placeholder Pemenang/Kalah G-x).
            $gameNoSync = (int)$gm[1];
            $isPlaceholderSync = static function(string $v): bool {
                return (bool)preg_match('/^(?:Pemenang|Kalah)\s+G-?\s*\d+$/i', trim($v));
            };
            $isConcreteSync = static function(string $v) use ($isPlaceholderSync): bool {
                $v = trim($v);
                return $v !== '' && !$isPlaceholderSync($v);
            };
            if ($gameNoSync >= 5) {
                if ($isConcreteSync($merahLama)) {
                    $merahBaru = $merahLama;
                    $kontMerahBaru = $kontMerahLama;
                }
                if ($isConcreteSync($putihLama)) {
                    $putihBaru = $putihLama;
                    $kontPutihBaru = $kontPutihLama;
                }
            }

            if ($merahBaru !== $merahLama || $putihBaru !== $putihLama || $kontMerahBaru !== $kontMerahLama || $kontPutihBaru !== $kontPutihLama) {
                $stUpd->execute([$merahBaru, $kontMerahBaru, $putihBaru, $kontPutihBaru, (int)$row['id'], $kelasIdSync]);
                $updated += $stUpd->rowCount() > 0 ? 1 : 0;
            }
        }

        echo json_encode(['status' => 'success', 'updated' => $updated]);
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
    exit;
}

// --------------------------------------------------------------------------
// PROTOKOL DRAWING RESMI 3 PUTARAN + AUDIT TRAIL
// - Setiap mode drawing memiliki maksimal 3 putaran.
// - Putaran ke-3 adalah hasil FINAL.
// - Hasil setiap putaran disimpan sebagai jejak audit dan tidak dapat ditimpa.
// - Pengacakan di browser memakai Web Crypto (crypto.getRandomValues), bukan Math.random.
// --------------------------------------------------------------------------
// OPTIMASI B2 RESOURCE:
// Schema drawing_audit_log, drawing_protocol_state, drawing_audit_log_v2, dan
// drawing_live_state sudah tersedia di database produksi. Jangan menjalankan
// CREATE/ALTER TABLE pada request Drawing/Live karena dapat memicu metadata lock.

// --------------------------------------------------------------------------
// PROTOKOL DRAWING V2 — memisahkan RIWAYAT LAMA dari SESI DRAWING AKTIF.
// Ini mencegah kelas berstatus "Belum Diundi" terkunci hanya karena pernah
// dipakai untuk uji coba/drawing lama. Riwayat lama tetap utuh di tabel legacy.
// --------------------------------------------------------------------------

// --------------------------------------------------------------------------
// LIVE DRAWING STATE (SESSION-SCOPED)
// Handler lama tetap dipertahankan untuk kompatibilitas, tetapi halaman B2
// menggunakan api_drawing_realtime.php yang jauh lebih ringan.
// --------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (($_GET['action'] ?? '') === 'live_state_set')) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    try {
        $payload = json_decode(file_get_contents('php://input'), true);
        if (!is_array($payload)) throw new RuntimeException('State Live Drawing tidak valid.');

        // Batasi hanya field yang memang dipakai oleh Live Drawing.
        $state = [
            'type' => 'UPDATE_LIVE',
            'kelasId' => (int)($payload['kelasId'] ?? 0),
            'kategoriNama' => (string)($payload['kategoriNama'] ?? ''),
            'jenisLomba' => (string)($payload['jenisLomba'] ?? ''),
            'modeNama' => (string)($payload['modeNama'] ?? ''),
            'sistem' => (string)($payload['sistem'] ?? ''),
            'jumlahPeserta' => (int)($payload['jumlahPeserta'] ?? 0),
            'pesertaHtml' => (string)($payload['pesertaHtml'] ?? ''),
            'canvasHtml' => (string)($payload['canvasHtml'] ?? ''),
            'roundText' => (string)($payload['roundText'] ?? ''),
            'listTitle' => (string)($payload['listTitle'] ?? 'DAFTAR PESERTA / MENUNGGU DRAWING'),
            'sentAt' => (int)($payload['sentAt'] ?? round(microtime(true) * 1000))
        ];

        $sessionKey = $drawing_session_key;
        if ($sessionKey === '') throw new RuntimeException('Sesi Live Drawing tidak tersedia.');

        $json = json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) throw new RuntimeException('State Live Drawing gagal diserialisasi.');

        $st = $pdo->prepare("
            INSERT INTO drawing_live_state (session_key, state_json)
            VALUES (?, ?)
            ON DUPLICATE KEY UPDATE state_json = VALUES(state_json), updated_at = CURRENT_TIMESTAMP
        ");
        $st->execute([$sessionKey, $json]);

        echo json_encode(['status' => 'success', 'sentAt' => $state['sentAt']]);
    } catch (Throwable $e) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && (($_GET['action'] ?? '') === 'live_state_get')) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    try {
        $sessionKey = $drawing_session_key;
        $st = $pdo->prepare("SELECT state_json, updated_at FROM drawing_live_state WHERE session_key = ? LIMIT 1");
        $st->execute([$sessionKey]);
        $row = $st->fetch(PDO::FETCH_ASSOC);

        $state = null;
        if ($row && !empty($row['state_json'])) {
            $decoded = json_decode((string)$row['state_json'], true);
            if (is_array($decoded)) $state = $decoded;
        }

        echo json_encode([
            'status' => 'success',
            'state' => $state,
            'updated_at' => $row['updated_at'] ?? null
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    } catch (Throwable $e) {
        echo json_encode(['status' => 'success', 'state' => null]);
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (($_GET['action'] ?? '') === 'record_drawing_round')) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

    try {
        $payload = json_decode(file_get_contents('php://input'), true);
        if (!is_array($payload)) throw new RuntimeException('Payload drawing tidak valid.');

        $kelasIdAudit = (int)($payload['kelas_id'] ?? 0);
        $drawingKey = strtolower(trim((string)($payload['drawing_key'] ?? 'main')));
        $roundNo = (int)($payload['round_no'] ?? 0);
        $sistemAudit = strtolower(trim((string)($payload['sistem'] ?? '')));
        $hasil = $payload['hasil'] ?? null;

        $allowedKeys = ['main', 'pool', 'game1', 'game2'];
        if (!in_array($drawingKey, $allowedKeys, true)) throw new RuntimeException('Jenis drawing tidak valid.');
        if ($kelasIdAudit <= 0 || $roundNo < 1 || $roundNo > 3 || !is_array($hasil) || empty($hasil)) {
            throw new RuntimeException('Data putaran drawing tidak lengkap.');
        }

        $stStatus = $pdo->prepare("SELECT status_drawing FROM master_kelas WHERE id = ? LIMIT 1");
        $stStatus->execute([$kelasIdAudit]);
        $statusDrawingAudit = (string)($stStatus->fetchColumn() ?: 'Belum Diundi');
        if (strcasecmp($statusDrawingAudit, 'Sudah Diundi') === 0) {
            throw new RuntimeException('Drawing kelas ini sudah dikunci/disimpan.');
        }

        // Satu kelas hanya punya satu run drawing aktif. Riwayat run lama tidak
        // dipakai untuk menentukan tombol 1/3, 2/3, 3/3 pada kelas Belum Diundi.
        $stRun = $pdo->prepare("SELECT run_id, status FROM drawing_protocol_state WHERE kelas_id = ? LIMIT 1");
        $stRun->execute([$kelasIdAudit]);
        $runRow = $stRun->fetch(PDO::FETCH_ASSOC);

        if (!$runRow) {
            if ($roundNo !== 1) {
                throw new RuntimeException('Sesi drawing aktif belum dimulai. Mulai dari putaran 1/3.');
            }
            $runId = bin2hex(random_bytes(16));
            $stCreateRun = $pdo->prepare("INSERT INTO drawing_protocol_state (kelas_id, run_id, status) VALUES (?, ?, 'ACTIVE')");
            $stCreateRun->execute([$kelasIdAudit, $runId]);
            $runStatus = 'ACTIVE';
        } else {
            $runId = (string)$runRow['run_id'];
            $runStatus = strtoupper((string)($runRow['status'] ?? 'ACTIVE'));
            if ($runStatus === 'SAVED') {
                // RESET-SAFE B2.2:
                // Jika master_kelas sudah kembali "Belum Diundi", berarti admin memang
                // telah mereset drawing. Baris protocol SAVED dari run lama tidak boleh
                // mengunci drawing baru. Mulai run baru saat tombol 1/3 ditekan, tetapi
                // riwayat audit run lama tetap utuh karena memakai run_id yang berbeda.
                if ($roundNo !== 1) {
                    throw new RuntimeException('Drawing telah direset. Mulai kembali dari putaran 1/3.');
                }
                $runId = bin2hex(random_bytes(16));
                $stRestartRun = $pdo->prepare("UPDATE drawing_protocol_state SET run_id = ?, status = 'ACTIVE', started_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP WHERE kelas_id = ?");
                $stRestartRun->execute([$runId, $kelasIdAudit]);
                $runStatus = 'ACTIVE';
            }
            if ($runStatus === 'FINAL_PENDING' && $roundNo <= 3) {
                throw new RuntimeException('Putaran final sudah selesai. Silakan simpan ulang hasil final, bukan mengacak ulang.');
            }
        }

        $stLast = $pdo->prepare("SELECT COALESCE(MAX(round_no),0) FROM drawing_audit_log_v2 WHERE kelas_id = ? AND run_id = ? AND drawing_key = ?");
        $stLast->execute([$kelasIdAudit, $runId, $drawingKey]);
        $lastRound = (int)$stLast->fetchColumn();
        $expected = $lastRound + 1;
        if ($roundNo !== $expected) {
            throw new RuntimeException('Urutan putaran tidak sesuai. Putaran berikutnya seharusnya ' . $expected . '/3.');
        }

        $hasilJson = json_encode($hasil, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($hasilJson === false) throw new RuntimeException('Hasil drawing tidak dapat diserialisasi.');
        $hasilHash = hash('sha256', $hasilJson);

        $adminId = $drawing_admin_id;
        $adminNama = $drawing_admin_nama;

        $stIns = $pdo->prepare("INSERT INTO drawing_audit_log_v2 (kelas_id, run_id, drawing_key, round_no, sistem, hasil_json, hasil_hash, admin_id, admin_nama) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stIns->execute([$kelasIdAudit, $runId, $drawingKey, $roundNo, $sistemAudit, $hasilJson, $hasilHash, $adminId ?: null, $adminNama]);

        // Untuk sistem dua-kali, FINAL_PENDING baru aktif setelah Game 1 dan Game 2
        // sama-sama 3/3. Untuk sistem lain, putaran ke-3 langsung final-pending.
        $markFinalPending = false;
        if ($sistemAudit === 'dua_kali') {
            $stBoth = $pdo->prepare("SELECT drawing_key, MAX(round_no) AS max_round FROM drawing_audit_log_v2 WHERE kelas_id = ? AND run_id = ? AND drawing_key IN ('game1','game2') GROUP BY drawing_key");
            $stBoth->execute([$kelasIdAudit, $runId]);
            $counts = ['game1' => 0, 'game2' => 0];
            foreach ($stBoth->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $k = (string)($r['drawing_key'] ?? '');
                if (isset($counts[$k])) $counts[$k] = (int)($r['max_round'] ?? 0);
            }
            $markFinalPending = ($counts['game1'] >= 3 && $counts['game2'] >= 3);
        } else {
            $markFinalPending = ($roundNo === 3);
        }

        if ($markFinalPending) {
            $pdo->prepare("UPDATE drawing_protocol_state SET status = 'FINAL_PENDING', updated_at = CURRENT_TIMESTAMP WHERE kelas_id = ? AND run_id = ?")
                ->execute([$kelasIdAudit, $runId]);
        }

        echo json_encode([
            'status' => 'success',
            'round_no' => $roundNo,
            'drawing_key' => $drawingKey,
            'run_id' => $runId,
            'hash' => $hasilHash,
            'is_final' => ($roundNo === 3),
            'protocol_final_pending' => $markFinalPending
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    } catch (Throwable $e) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    exit;
}

// Tandai protokol sebagai SAVED hanya setelah proses_simpan_drawing.php benar-benar
// mengubah status master_kelas menjadi "Sudah Diundi".
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (($_GET['action'] ?? '') === 'mark_drawing_protocol_saved')) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    try {
        $payload = json_decode(file_get_contents('php://input'), true);
        $kelasId = (int)($payload['kelas_id'] ?? 0);
        if ($kelasId <= 0) throw new RuntimeException('Kelas tidak valid.');

        $st = $pdo->prepare("SELECT status_drawing FROM master_kelas WHERE id = ? LIMIT 1");
        $st->execute([$kelasId]);
        $status = (string)($st->fetchColumn() ?: 'Belum Diundi');
        if (strcasecmp($status, 'Sudah Diundi') !== 0) {
            echo json_encode(['status' => 'pending', 'message' => 'Status kelas belum berubah menjadi Sudah Diundi.']);
            exit;
        }
        $pdo->prepare("UPDATE drawing_protocol_state SET status = 'SAVED', updated_at = CURRENT_TIMESTAMP WHERE kelas_id = ?")
            ->execute([$kelasId]);
        echo json_encode(['status' => 'success']);
    } catch (Throwable $e) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
    exit;
}

// V58 - sistem pertandingan tidak lagi ditentukan dari config global lama di halaman Drawing.
// Sumber authoritative: SNAPSHOT -> OVERRIDE KELAS -> PENGATURAN PERTANDINGAN AKTIF.
$stmt_kelas = $pdo->query("SELECT id, nama_kategori AS nama, jenis_lomba AS jenis,
                                  kelompok_tanding,
                                  sistem_pertandingan, aturan_sistem_mode,
                                  sistem_pertandingan_override, aturan_snapshot_locked,
                                  max_peserta_pool, status_drawing
                           FROM master_kelas
                           ORDER BY jenis_lomba DESC, nama_kategori ASC");
$daftar_kelas = $stmt_kelas->fetchAll(PDO::FETCH_ASSOC);

$kelas_id_terpilih = isset($_GET['kelas_id']) ? (int)$_GET['kelas_id'] : ($daftar_kelas[0]['id'] ?? 0);

$kategori_terpilih = "";
$jenis_lomba_terpilih = "";
$status_kategori_terpilih = "Belum Diundi";
$sistem_pertandingan_kelas = "";
$kelas_terpilih_row = null;

foreach ($daftar_kelas as $k) {
    if ((int)$k['id'] === (int)$kelas_id_terpilih) {
        $kategori_terpilih = trim((string)$k['nama']);
        $status_kategori_terpilih = (string)($k['status_drawing'] ?? 'Belum Diundi');
        $sistem_pertandingan_kelas = (string)($k['sistem_pertandingan'] ?? '');
        $kelas_terpilih_row = $k;
        break;
    }
}

// V58 FIX: normalisasi jenis_lomba hasil import menjadi Randori / Embu.
$jenis_lomba_canonical = '';
if (is_array($kelas_terpilih_row)) {
    $rawJenis = strtoupper(trim((string)($kelas_terpilih_row['jenis'] ?? '')));
    $rawJenis = trim($rawJenis, "\"' `\t\r\n");

    if (strpos($rawJenis, 'RANDORI') !== false) {
        $jenis_lomba_canonical = 'Randori';
    } elseif (strpos($rawJenis, 'EMBU') !== false) {
        $jenis_lomba_canonical = 'Embu';
    } else {
        $infer = strtoupper(trim(
            (string)($kelas_terpilih_row['nama'] ?? '') . ' ' .
            (string)($kelas_terpilih_row['kelompok_tanding'] ?? '')
        ));

        if (strpos($infer, 'RANDORI') !== false) {
            $jenis_lomba_canonical = 'Randori';
        } elseif (
            strpos($infer, 'EMBU') !== false ||
            strpos($infer, 'TANDOKU') !== false ||
            strpos($infer, 'BERPASANGAN') !== false ||
            strpos($infer, 'BEREGU') !== false
        ) {
            $jenis_lomba_canonical = 'Embu';
        }
    }

    if ($jenis_lomba_canonical !== '') {
        // Resolver V58 harus menerima value resmi.
        $kelas_terpilih_row['jenis_lomba'] = $jenis_lomba_canonical;
        $kelas_terpilih_row['jenis'] = $jenis_lomba_canonical;
    }
}

$jenis_lomba_terpilih = strtolower($jenis_lomba_canonical);
$is_randori = ($jenis_lomba_terpilih === 'randori');
$kategori_lower = strtolower($kategori_terpilih);

$is_tandoku = (strpos($kategori_lower, 'tandoku') !== false || strpos($kategori_lower, 'solo') !== false || strpos($kategori_lower, 'perorangan') !== false);
$is_berpasangan = (!$is_tandoku && (strpos($kategori_lower, 'berpasangan') !== false || strpos($kategori_lower, 'pairs') !== false));
$is_beregu = (strpos($kategori_lower, 'beregu') !== false || strpos($kategori_lower, 'team') !== false || strpos($kategori_lower, 'group') !== false);

$drawing_audit_counts = ['main' => 0, 'pool' => 0, 'game1' => 0, 'game2' => 0];
$drawing_audit_rows = [];
$drawing_final_payloads = [];
$drawing_started_system = '';
$drawing_protocol_status = '';
$drawing_protocol_run_id = '';

if ($kelas_id_terpilih > 0 && strcasecmp($status_kategori_terpilih, 'Sudah Diundi') !== 0) {
    try {
        // Hanya run V2 yang AKTIF/FINAL_PENDING yang boleh mengunci progres tombol.
        // Audit legacy dari uji coba sebelumnya tidak lagi memengaruhi kelas Belum Diundi.
        $stRun = $pdo->prepare("SELECT run_id, status FROM drawing_protocol_state WHERE kelas_id = ? AND status IN ('ACTIVE','FINAL_PENDING') LIMIT 1");
        $stRun->execute([$kelas_id_terpilih]);
        $runRow = $stRun->fetch(PDO::FETCH_ASSOC);

        if ($runRow) {
            $drawing_protocol_run_id = (string)($runRow['run_id'] ?? '');
            $drawing_protocol_status = strtoupper((string)($runRow['status'] ?? 'ACTIVE'));

            $stAudit = $pdo->prepare("SELECT drawing_key, round_no, sistem, hasil_json, hasil_hash, admin_nama, created_at FROM drawing_audit_log_v2 WHERE kelas_id = ? AND run_id = ? ORDER BY drawing_key ASC, round_no ASC");
            $stAudit->execute([$kelas_id_terpilih, $drawing_protocol_run_id]);
            $drawing_audit_rows = $stAudit->fetchAll(PDO::FETCH_ASSOC);
            foreach ($drawing_audit_rows as $ar) {
                $key = (string)($ar['drawing_key'] ?? 'main');
                $rn = (int)($ar['round_no'] ?? 0);
                if ($drawing_started_system === '' && !empty($ar['sistem'])) {
                    $drawing_started_system = (string)$ar['sistem'];
                }
                if (array_key_exists($key, $drawing_audit_counts)) {
                    $drawing_audit_counts[$key] = max($drawing_audit_counts[$key], $rn);
                }
                if ($rn === 3) {
                    $decoded = json_decode((string)($ar['hasil_json'] ?? ''), true);
                    if (is_array($decoded)) $drawing_final_payloads[$key] = $decoded;
                }
            }
        }
    } catch (Throwable $e) {
        $drawing_audit_rows = [];
        $drawing_protocol_status = '';
        $drawing_protocol_run_id = '';
    }
}
$drawing_has_started = array_sum($drawing_audit_counts) > 0;

$peserta_lolos = [];
$sudah_diundi = ($status_kategori_terpilih === 'Sudah Diundi');
$saved_rows = [];
$active_system_db = 'gugur';

// --------------------------------------------------------------------------
// V35 - EMBU TIE-BREAK AUTHORITATIVE UNTUK SELURUH BAGAN
// Aturan resmi yang dipakai saat TOTAL Merah = Putih:
// 1) jumlah NILAI TEKNIK (T) dari 3 juri yang TIDAK DICORET;
// 2) bila masih sama, K + T JURI 1 (Wasit Utama);
// 3) bila masih sama, T JURI 1 (Wasit Utama);
// 4) bila tetap sama, belum ada pemenang otomatis. Wasit Utama menentukan
//    manual melalui koreksi T Juri 1 pada Input Panitera.
// Helper mendukung detail K/T V2 dan histori format lama.
// --------------------------------------------------------------------------
function drawingEmbuDetailIsKtV2(array $dj): bool {
    return (int)($dj['kt_version'] ?? 0) >= 2
        || array_key_exists('k_total', $dj)
        || array_key_exists('t_teknik', $dj);
}

function drawingEmbuJudgeK(array $dj): float {
    if (drawingEmbuDetailIsKtV2($dj)) {
        if (array_key_exists('k_total', $dj)) return (float)$dj['k_total'];
        if (array_key_exists('komposisi', $dj)) return (float)$dj['komposisi'];
        return (float)($dj['subtotal'] ?? 0);
    }

    // Histori lama: subtotal = total 10 komponen.
    if (array_key_exists('subtotal', $dj)) return (float)$dj['subtotal'];
    return (float)($dj['komposisi'] ?? 0) + (float)($dj['teknik'] ?? 0);
}

function drawingEmbuJudgeT(array $dj): float {
    if (drawingEmbuDetailIsKtV2($dj)) {
        if (array_key_exists('t_teknik', $dj)) return (float)$dj['t_teknik'];
        return (float)($dj['teknik'] ?? 0);
    }

    // Histori lama: komposisi = jumlah 6 Waza / nilai Teknik.
    return (float)($dj['komposisi'] ?? 0);
}

function drawingEmbuTechniqueTieData($detailJson): array {
    $out = [
        'valid' => false,
        'sum_3_active' => 0.0,
        'judge_1_k' => 0.0,
        'judge_1_t' => 0.0,
        'judge_1_kt' => 0.0,
        'active_positions' => [],
    ];

    if (empty($detailJson)) return $out;
    $decoded = is_array($detailJson) ? $detailJson : json_decode((string)$detailJson, true);
    if (!is_array($decoded) || !$decoded) return $out;

    $rows = [];
    foreach ($decoded as $idx => $dj) {
        if (!is_array($dj)) continue;
        $pos = (int)($dj['juri'] ?? $dj['posisi'] ?? ($idx + 1));
        $rows[] = [
            'index' => (int)$idx,
            'pos' => $pos,
            'k' => drawingEmbuJudgeK($dj),
            't' => drawingEmbuJudgeT($dj),
            'dianulir' => !empty($dj['dianulir']),
        ];
    }
    if (!$rows) return $out;

    foreach ($rows as $r) {
        if ((int)$r['pos'] === 1) {
            $out['judge_1_k'] = (float)$r['k'];
            $out['judge_1_t'] = (float)$r['t'];
            $out['judge_1_kt'] = (float)$r['k'] + (float)$r['t'];
            break;
        }
    }

    // Prioritas pertama: hormati flag DICORET yang sudah tersimpan bila tepat 3 juri aktif.
    $active = array_values(array_filter($rows, static fn($r) => empty($r['dianulir'])));

    // Fallback/kompatibilitas: bila histori tidak menyimpan flag dianulir dengan lengkap,
    // tentukan juri aktif persis seperti Input Penilaian: coret K terendah dan K tertinggi.
    if (count($rows) === 5 && count($active) !== 3) {
        $urut = $rows;
        usort($urut, static function($a, $b) {
            if ((float)$a['k'] == (float)$b['k']) return (int)$a['index'] <=> (int)$b['index'];
            return (float)$a['k'] <=> (float)$b['k'];
        });
        $active = array_slice($urut, 1, 3);
    } elseif (count($rows) !== 5 && !$active) {
        $active = $rows;
    }

    if (!$active) return $out;
    $out['sum_3_active'] = array_sum(array_map(static fn($r) => (float)$r['t'], $active));
    $out['active_positions'] = array_values(array_map(static fn($r) => (int)$r['pos'], $active));
    $out['valid'] = true;
    return $out;
}

function drawingEmbuResolveTieWinner($detailMerah, $detailPutih): array {
    $m = drawingEmbuTechniqueTieData($detailMerah);
    $p = drawingEmbuTechniqueTieData($detailPutih);
    $result = [
        'winner' => null,
        'stage' => '',
        'teknik_3_merah' => (float)$m['sum_3_active'],
        'teknik_3_putih' => (float)$p['sum_3_active'],
        'juri1_k_merah' => (float)$m['judge_1_k'],
        'juri1_k_putih' => (float)$p['judge_1_k'],
        'juri1_t_merah' => (float)$m['judge_1_t'],
        'juri1_t_putih' => (float)$p['judge_1_t'],
        'juri1_kt_merah' => (float)$m['judge_1_kt'],
        'juri1_kt_putih' => (float)$p['judge_1_kt'],
    ];

    if (!$m['valid'] || !$p['valid']) return $result;

    $eps = 0.00001;
    $tm = (float)$m['sum_3_active'];
    $tp = (float)$p['sum_3_active'];
    if (abs($tm - $tp) > $eps) {
        $result['winner'] = $tm > $tp ? 'merah' : 'putih';
        $result['stage'] = 'teknik_3_juri_aktif';
        return $result;
    }

    $j1ktM = (float)$m['judge_1_kt'];
    $j1ktP = (float)$p['judge_1_kt'];
    if (abs($j1ktM - $j1ktP) > $eps) {
        $result['winner'] = $j1ktM > $j1ktP ? 'merah' : 'putih';
        $result['stage'] = 'k_plus_t_juri_1';
        return $result;
    }

    $j1m = (float)$m['judge_1_t'];
    $j1p = (float)$p['judge_1_t'];
    if (abs($j1m - $j1p) > $eps) {
        $result['winner'] = $j1m > $j1p ? 'merah' : 'putih';
        $result['stage'] = 'teknik_juri_1';
    }
    return $result;
}

// Ambil data skor dari tabel
$saved_scores = [];
$saved_embu_scores = [];
$saved_embu_outcomes = [];
$saved_randori_dq_outcomes = [];
$saved_randori_outcomes = [];
$saved_rundown_matchups = []; // V27: pasangan G-x authoritative dari rundown_detail
if (!empty($kelas_id_terpilih)) {
    try {
        // --- JEMBATAN SKOR BAGAN ---
        // OPTIMASI B2: schema log_skor_bagan sudah terpasang; tidak ada DDL saat runtime.
        // Ambil skor Randori langsung dari tabel jembatan
        $stmt_sc = $pdo->prepare("SELECT match_id, skor_merah, skor_putih FROM log_skor_bagan WHERE kelas_id = ?");
        $stmt_sc->execute([$kelas_id_terpilih]);
        $saved_scores = $stmt_sc->fetchAll(PDO::FETCH_ASSOC);
        // ---------------------------------------

        // Nilai Total Embu (Tetap dipertahankan)
        $stmt_embu = $pdo->prepare("SELECT peserta_id, total_nilai FROM hasil_embu WHERE kelas_id = ?");
        $stmt_embu->execute([$kelas_id_terpilih]);
        $saved_embu_scores = $stmt_embu->fetchAll(PDO::FETCH_ASSOC);

        // Keputusan resmi Embu per G-x. Ini wajib dibaca terpisah dari skor karena
        // pada tie-break total Merah dan Putih dapat sama tetapi pemenang sudah sah.
        // hasil_embu.peserta_id pada alur scoring adalah rundown_detail.id.
        // V29: peserta_id/rundown_detail.id adalah kunci authoritative.
        // Jangan mensyaratkan he.kelas_id ikut cocok karena histori generate/reset lama
        // dapat meninggalkan kelas_id legacy walau pertandingan aktif/rundown sudah benar.
        $stmt_embu_outcome = $pdo->prepare("
            SELECT he.id, he.peserta_id,
                   he.total_nilai_merah, he.total_nilai_putih, he.pemenang,
                   he.detail_juri_merah, he.detail_juri_putih, he.detail_juri,
                   rd.keterangan_partai
            FROM hasil_embu he
            INNER JOIN rundown_detail rd ON rd.id = he.peserta_id
            WHERE rd.master_kelas_id = ?
            ORDER BY he.id DESC
        ");
        $stmt_embu_outcome->execute([$kelas_id_terpilih]);
        $seenEmbuMatch = [];
        foreach ($stmt_embu_outcome->fetchAll(PDO::FETCH_ASSOC) as $rowOutcome) {
            if (!preg_match('/\bG-?\s*(\d+)\b/i', (string)($rowOutcome['keterangan_partai'] ?? ''), $gmOutcome)) continue;
            $matchIdOutcome = 'G-' . (int)$gmOutcome[1];
            $winnerOutcome = strtolower(trim((string)($rowOutcome['pemenang'] ?? '')));
            $totalOutcomeMerah = (float)($rowOutcome['total_nilai_merah'] ?? 0);
            $totalOutcomePutih = (float)($rowOutcome['total_nilai_putih'] ?? 0);
            $tieBreak = [
                'winner' => null,
                'stage' => '',
                'teknik_3_merah' => 0.0,
                'teknik_3_putih' => 0.0,
                'juri1_k_merah' => 0.0,
                'juri1_k_putih' => 0.0,
                'juri1_t_merah' => 0.0,
                'juri1_t_putih' => 0.0,
                'juri1_kt_merah' => 0.0,
                'juri1_kt_putih' => 0.0,
            ];

            // V31 - RULE TIE-BREAK EMBU BERLAKU JUGA DI LOSER BRACKET.
            // Bila total sama, jangan berhenti pada skor total. Hitung ulang secara
            // authoritative dari detail juri: T tiga juri yang tidak dicoret,
            // lalu K+T Juri 1, lalu T Juri 1.
            if (abs($totalOutcomeMerah - $totalOutcomePutih) < 0.00001 && ($totalOutcomeMerah > 0 || $totalOutcomePutih > 0)) {
                $detailMerah = $rowOutcome['detail_juri_merah'] ?? $rowOutcome['detail_juri'] ?? '';
                $detailPutih = $rowOutcome['detail_juri_putih'] ?? '';
                $tieBreak = drawingEmbuResolveTieWinner($detailMerah, $detailPutih);
                if (in_array($tieBreak['winner'] ?? null, ['merah','putih'], true)) {
                    // Hasil hitung ulang mengalahkan pemenang legacy/stale agar seluruh
                    // Winner/Loser Bracket mengikuti aturan yang sama dengan Input Penilaian.
                    $winnerOutcome = (string)$tieBreak['winner'];
                }
            } elseif (!in_array($winnerOutcome, ['merah','putih'], true)) {
                // Histori yang belum menyimpan pemenang tetap dapat dipulihkan dari total normal.
                if ($totalOutcomeMerah > $totalOutcomePutih) $winnerOutcome = 'merah';
                elseif ($totalOutcomePutih > $totalOutcomeMerah) $winnerOutcome = 'putih';
            }

            // V30/V31: record VALID terbaru per G-x menjadi sumber propagasi bracket.
            // Jika setelah seluruh tie-break masih benar-benar sama, jangan memilih peserta
            // secara acak; game tetap unresolved sampai ada keputusan sah.
            if (!in_array($winnerOutcome, ['merah','putih'], true)) continue;
            if (isset($seenEmbuMatch[$matchIdOutcome])) continue;
            $seenEmbuMatch[$matchIdOutcome] = true;

            $saved_embu_outcomes[] = [
                'match_id' => $matchIdOutcome,
                'pemenang' => $winnerOutcome,
                'total_nilai_merah' => $totalOutcomeMerah,
                'total_nilai_putih' => $totalOutcomePutih,
                'rundown_id' => (int)($rowOutcome['peserta_id'] ?? 0),
                'source' => !empty($tieBreak['stage']) ? ('hasil_embu_' . $tieBreak['stage']) : 'hasil_embu',
                'tie_break' => $tieBreak,
            ];
        }

        // Fallback authoritative kedua: session_matras adalah sumber yang sama dengan Layar TV.
        // Dipakai hanya bila hasil_embu untuk G-x belum menghasilkan merah/putih.
        // Tidak mengubah hasil; hanya membaca state winner yang sudah final/published.
        try {
            $stmt_session_outcome = $pdo->prepare("
                SELECT sm.peserta_id, sm.pemenang, sm.total_nilai_merah, sm.total_nilai_putih,
                       sm.is_published, rd.keterangan_partai
                FROM session_matras sm
                INNER JOIN rundown_detail rd ON rd.id = sm.peserta_id
                WHERE rd.master_kelas_id = ?
                  AND LOWER(TRIM(COALESCE(sm.pemenang,''))) IN ('merah','putih')
                ORDER BY sm.peserta_id DESC
            ");
            $stmt_session_outcome->execute([$kelas_id_terpilih]);
            foreach ($stmt_session_outcome->fetchAll(PDO::FETCH_ASSOC) as $rowSessionOutcome) {
                if (!preg_match('/\bG-?\s*(\d+)\b/i', (string)($rowSessionOutcome['keterangan_partai'] ?? ''), $gmSession)) continue;
                $matchIdSession = 'G-' . (int)$gmSession[1];

                $existingIndex = null;
                foreach ($saved_embu_outcomes as $idxOutcome => $existingOutcome) {
                    if (strtoupper((string)($existingOutcome['match_id'] ?? '')) === $matchIdSession) {
                        $existingIndex = $idxOutcome;
                        break;
                    }
                }

                $existingWinner = $existingIndex !== null
                    ? strtolower(trim((string)($saved_embu_outcomes[$existingIndex]['pemenang'] ?? '')))
                    : '';

                if (!in_array($existingWinner, ['merah','putih'], true)) {
                    $fallbackOutcome = [
                        'match_id' => $matchIdSession,
                        'pemenang' => strtolower(trim((string)($rowSessionOutcome['pemenang'] ?? ''))),
                        'total_nilai_merah' => (float)($rowSessionOutcome['total_nilai_merah'] ?? 0),
                        'total_nilai_putih' => (float)($rowSessionOutcome['total_nilai_putih'] ?? 0),
                        'rundown_id' => (int)($rowSessionOutcome['peserta_id'] ?? 0),
                        'source' => 'session_matras',
                    ];
                    if ($existingIndex !== null) {
                        $saved_embu_outcomes[$existingIndex] = $fallbackOutcome;
                    } else {
                        $saved_embu_outcomes[] = $fallbackOutcome;
                    }
                }
            }
        } catch (\Throwable $e) {
            // Fallback TV tidak boleh menggagalkan render Drawing.
        }

        // RANDORI OFFICIAL OUTCOME V1:
        // 5-5 tetap tampil 5-5, tetapi winner/loser dapat diteruskan dari Waza-ari.
        try {
            $stRoExists = $pdo->prepare("SHOW TABLES LIKE ?");
            $stRoExists->execute(['randori_match_outcome']);
            if ($stRoExists->fetchColumn()) {
                $stRo = $pdo->prepare("SELECT rundown_id,match_id,skor_merah,skor_putih,waza_ari_merah,waza_ari_putih,winner_sudut,loser_sudut,decision_reason,finalized_at
                                       FROM randori_match_outcome
                                       WHERE kelas_id=? AND is_final=1
                                       ORDER BY id DESC");
                $stRo->execute([$kelas_id_terpilih]);
                $saved_randori_outcomes = $stRo->fetchAll(PDO::FETCH_ASSOC) ?: [];
            }
        } catch (Throwable $e) {
            $saved_randori_outcomes = [];
        }

        // RANDORI DISKUALIFIKASI V1: hasil DQ adalah outcome resmi terpisah dari skor.
        // Dipakai agar bagan dapat menampilkan kemenangan otomatis tanpa memalsukan skor.
        try {
            $stDq = $pdo->prepare("SELECT rundown_id,match_id,sudut_dq,winner_sudut,nama_atlet,kontingen,created_at
                                   FROM randori_disqualification
                                   WHERE kelas_id=?
                                   ORDER BY id ASC");
            $stDq->execute([$kelas_id_terpilih]);
            foreach ($stDq->fetchAll(PDO::FETCH_ASSOC) as $dq) {
                $matchIdDq = strtoupper(trim((string)($dq['match_id'] ?? '')));
                if (!preg_match('/^G-\d+$/', $matchIdDq)) continue;
                $saved_randori_dq_outcomes[] = [
                    'match_id' => $matchIdDq,
                    'rundown_id' => (int)($dq['rundown_id'] ?? 0),
                    'sudut_dq' => strtolower(trim((string)($dq['sudut_dq'] ?? ''))),
                    'winner_sudut' => strtolower(trim((string)($dq['winner_sudut'] ?? ''))),
                    'nama_atlet' => trim((string)($dq['nama_atlet'] ?? '')),
                    'kontingen' => trim((string)($dq['kontingen'] ?? '')),
                    'created_at' => (string)($dq['created_at'] ?? ''),
                ];
            }
        } catch (Throwable $e) {
            $saved_randori_dq_outcomes = [];
        }

        // V27: Input Penilaian sudah menjadi sumber kebenaran untuk propagasi
        // Double Elimination. Drawing membaca pasangan G-x yang telah disinkronkan
        // di rundown_detail agar tidak membangun ulang peserta dari resolver browser.
        $stmt_rd_matchup = $pdo->prepare("
            SELECT id, keterangan_partai, atlet_merah, atlet_putih, kontingen_merah, kontingen_putih
            FROM rundown_detail
            WHERE master_kelas_id = ?
            ORDER BY id DESC
        ");
        $stmt_rd_matchup->execute([$kelas_id_terpilih]);
        $seenRundownGame = [];
        foreach ($stmt_rd_matchup->fetchAll(PDO::FETCH_ASSOC) as $rdMatchup) {
            if (!preg_match('/\bG-?\s*(\d+)\b/i', (string)($rdMatchup['keterangan_partai'] ?? ''), $gmRd)) continue;
            $matchIdRd = 'G-' . (int)$gmRd[1];
            if (isset($seenRundownGame[$matchIdRd])) continue;
            $seenRundownGame[$matchIdRd] = true;
            $saved_rundown_matchups[] = [
                'match_id' => $matchIdRd,
                'atlet_merah' => trim((string)($rdMatchup['atlet_merah'] ?? '')),
                'kontingen_merah' => trim((string)($rdMatchup['kontingen_merah'] ?? '')),
                'atlet_putih' => trim((string)($rdMatchup['atlet_putih'] ?? '')),
                'kontingen_putih' => trim((string)($rdMatchup['kontingen_putih'] ?? '')),
                'rundown_id' => (int)($rdMatchup['id'] ?? 0),
            ];
        }
        
    } catch (\Exception $e) {
        $saved_scores = [];
        $saved_embu_scores = [];
        $saved_embu_outcomes = [];
        $saved_randori_dq_outcomes = [];
        $saved_randori_outcomes = [];
        $saved_rundown_matchups = [];
    }
}

// --------------------------------------------------------------------------
// AUTO REFRESH BAGAN SAAT SKOR PERTANDINGAN BERUBAH
// Signature hanya memakai skor FINAL: log_skor_bagan + penilaian_embu_disahkan.
// Dengan begitu autosave nilai sementara EMBU tidak memicu refresh bagan.
// --------------------------------------------------------------------------
function getDrawingScoreSignature(PDO $pdo, int $kelasId): string {
    if ($kelasId <= 0) return hash('sha256', 'kelas:0');

    // V31: WAJIB identik dengan api_drawing_realtime.php?action=score_version.
    // Endpoint ringan tersebut hanya memakai skor final Randori + snapshot final Embu.
    // Pemenang/tie-break disimpan pada transaksi yang sama dengan penilaian final sehingga
    // perubahan final tetap memicu satu refresh, tanpa signature permanen berbeda.
    $payload = ['bagan' => [], 'embu_final' => []];

    try {
        $st = $pdo->prepare("SELECT match_id, skor_merah, skor_putih FROM log_skor_bagan WHERE kelas_id = ? ORDER BY match_id ASC");
        $st->execute([$kelasId]);
        $payload['bagan'] = $st->fetchAll(PDO::FETCH_ASSOC);
    } catch (\Throwable $e) {}

    try {
        $st = $pdo->prepare("SELECT peserta_id, sudut, nilai_murni, denda, total_nilai, disahkan_at FROM penilaian_embu_disahkan WHERE kelas_id = ? ORDER BY peserta_id ASC, sudut ASC");
        $st->execute([$kelasId]);
        $payload['embu_final'] = $st->fetchAll(PDO::FETCH_ASSOC);
    } catch (\Throwable $e) {}

    // Catatan V31: hasil_embu/session_matras sengaja TIDAK dimasukkan ke hash ini.
    // Sebelumnya drawing_bagan dan api_drawing_realtime memakai payload berbeda sehingga
    // browser mendeteksi perubahan palsu setiap polling dan reload terus-menerus.

    return hash('sha256', json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}

$score_signature = getDrawingScoreSignature($pdo, (int)$kelas_id_terpilih);

if (($_GET['action'] ?? '') === 'score_version') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    echo json_encode([
        'status' => 'success',
        'kelas_id' => (int)$kelas_id_terpilih,
        'signature' => $score_signature,
        'server_time' => time()
    ]);
    exit;
}

// Fungsi helper pemetaan string sistem ke kode sistem bagan
function mapSistemToCode($textSystem, $jenisLomba) {
    $t = strtolower(trim($textSystem));
    if (strpos($t, 'gugur') !== false || strpos($t, 'single') !== false) {
        return 'gugur';
    }
    if (strpos($t, 'double') !== false) {
        return 'double_elim';
    }
    if (strpos($t, 'pool') !== false) {
        return 'pool';
    }
    if (strpos($t, 'babak 1') !== false || strpos($t, 'non pool') !== false || strpos($t, '2 kali') !== false) {
        return 'dua_kali';
    }
    if (strpos($t, '1 x main') !== false || strpos($t, 'final langsung') !== false) {
        return 'final_langsung';
    }
    return (strtolower($jenisLomba) === 'randori') ? 'gugur' : 'pool';
}


/**
 * ==========================================================
 * V58 - NORMALISASI & MAPPING PESERTA DRAWING
 * ==========================================================
 *
 * Tujuan:
 * - Randori: tetap wajib status_timbang = Lulus.
 * - Embu: TIDAK memakai status timbang.
 * - Prioritas relasi:
 *   1) pbn.kelas_id jika tersedia dan sama;
 *   2) kategori_tanding persis;
 *   3) kategori_tanding yang ekuivalen setelah normalisasi.
 */

function drawingNormKategoriV58(string $s): string {
    $s = strtoupper(trim($s));
    $s = str_replace(
        ['≤','≥','–','—','−','_','/','\\','(',')','[',']','{','}',',','.',':',';'],
        [' <= ',' >= ','-','-','-',' ',' ',' ',' ',' ',' ',' ',' ',' ',' ',' '],
        $s
    );
    $s = preg_replace('/\s+/u', ' ', $s) ?? $s;
    return trim($s);
}

function drawingJenisEmbuV58(string $s): string {
    $n = drawingNormKategoriV58($s);
    if (strpos($n,'TANDOKU') !== false || strpos($n,'SOLO') !== false || strpos($n,'PERORANGAN') !== false) return 'TANDOKU';
    if (strpos($n,'BERPASANGAN') !== false || strpos($n,'PAIR') !== false) return 'BERPASANGAN';
    if (strpos($n,'BEREGU') !== false || strpos($n,'TEAM') !== false || strpos($n,'GROUP') !== false) return 'BEREGU';
    return '';
}

function drawingGenderV58(string $s): string {
    $n = drawingNormKategoriV58($s);
    if (strpos($n,'CAMPURAN') !== false || strpos($n,'MIX') !== false) return 'CAMPURAN';
    if (strpos($n,'PUTRI') !== false || strpos($n,'WOMEN') !== false || strpos($n,'FEMALE') !== false) return 'PUTRI';
    if (strpos($n,'PUTRA') !== false || strpos($n,'MEN') !== false || strpos($n,'MALE') !== false) return 'PUTRA';
    return '';
}

function drawingTingkatV58(string $s): string {
    $n = drawingNormKategoriV58($s);

    if (strpos($n,'YUDANSHA') !== false || preg_match('/\bDAN\b/u',$n)) {
        return 'YUDANSHA';
    }

    if (strpos($n,'KYUKENSHI') !== false || strpos($n,'KYU KENSHI') !== false || preg_match('/\bKYU\b/u',$n)) {
        // Jika nomor Kyu ada, simpan agar tidak mencampur kelas yang jelas berbeda.
        preg_match_all('/\bKYU\s*([0-9]+)\b/u', $n, $m);
        if (!empty($m[1])) {
            $nums = array_values(array_unique(array_map('intval',$m[1])));
            sort($nums);
            return 'KYU:' . implode(',', $nums);
        }
        return 'KYU';
    }

    return '';
}


function drawingRandoriSignatureV58(string $s): string {
    $n = drawingNormKategoriV58($s);

    if (strpos($n,'RANDORI') === false) return '';

    $gender = drawingGenderV58($n);
    if ($gender === '') return '';

    preg_match_all('/\d+(?:[.,]\d+)?/u', $n, $m);
    $nums = [];
    foreach (($m[0] ?? []) as $v) {
        $num = (float)str_replace(',','.',$v);
        // Bobot kelas hanya angka realistis; hilangkan duplikasi angka judul/range.
        if ($num > 0 && $num < 200) $nums[(string)$num] = $num;
    }
    $nums = array_values($nums);
    sort($nums, SORT_NUMERIC);

    if (count($nums) >= 2) {
        // Untuk kelas rentang, pakai dua batas terendah/tertinggi.
        $shape = 'RANGE';
        $keyNums = [reset($nums), end($nums)];
    } elseif (count($nums) === 1) {
        $one = $nums[0];

        // Bedakan kelas <=X dengan >X.
        if (
            strpos($n,'<=') !== false
            || strpos($n,'< =') !== false
            || strpos($n,'MAKS') !== false
            || strpos($n,'SAMPAI') !== false
        ) {
            $shape = 'LE';
        } elseif (
            strpos($n,'>') !== false
            || strpos($n,'DI ATAS') !== false
            || strpos($n,'PLUS') !== false
        ) {
            $shape = 'GT';
        } else {
            // Bila simbol hilang, angka + gender tetap menjadi fallback.
            $shape = 'ONE';
        }
        $keyNums = [$one];
    } else {
        return '';
    }

    return $gender . '|' . $shape . '|' . implode('-', array_map(
        static fn($x) => rtrim(rtrim(number_format((float)$x,2,'.',''),'0'),'.'),
        $keyNums
    ));
}

function drawingRandoriEkuivalenV58(string $a, string $b): bool {
    $sa = drawingRandoriSignatureV58($a);
    $sb = drawingRandoriSignatureV58($b);

    if ($sa === '' || $sb === '') return false;
    if ($sa === $sb) return true;

    // Fallback kompatibilitas: jika salah satu format kehilangan simbol,
    // gender + angka tetap harus identik.
    $pa = explode('|',$sa);
    $pb = explode('|',$sb);

    return count($pa) === 3
        && count($pb) === 3
        && $pa[0] === $pb[0]
        && $pa[2] === $pb[2]
        && ($pa[1] === 'ONE' || $pb[1] === 'ONE');
}

function drawingPendaftaranKategoriEkuivalenV58(
    string $masterKategori,
    string $kelompokTanding,
    string $namaPendaftaran,
    string $jenisLomba
): bool {
    $master = drawingNormKategoriV58($masterKategori);
    $daftar = drawingNormKategoriV58($namaPendaftaran);

    if ($master === '' || $daftar === '') return false;
    if ($master === $daftar) return true;

    $jenis = strtoupper(trim($jenisLomba));

    if ($jenis === 'RANDORI') {
        return drawingRandoriEkuivalenV58($masterKategori, $namaPendaftaran);
    }

    return drawingKategoriEkuivalenV58(
        $masterKategori,
        $kelompokTanding,
        $namaPendaftaran,
        'Embu'
    );
}

function drawingKategoriEkuivalenV58(
    string $masterKategori,
    string $kelompokTanding,
    string $mappedKategori,
    string $jenisLomba
): bool {
    $master = drawingNormKategoriV58($masterKategori);
    $kelompok = drawingNormKategoriV58($kelompokTanding);
    $mapped = drawingNormKategoriV58($mappedKategori);

    if ($mapped === '') return false;

    if ($mapped === $master) return true;

    $jenis = strtoupper(trim($jenisLomba));

    if ($jenis === 'RANDORI') {
        // Randori harus ketat agar kelas berat tidak tercampur.
        return false;
    }

    // EMBU
    $typeMaster = drawingJenisEmbuV58($master . ' ' . $kelompok);
    $typeMapped = drawingJenisEmbuV58($mapped);

    if ($typeMaster !== '' && $typeMapped !== '' && $typeMaster !== $typeMapped) {
        return false;
    }

    $genderMaster = drawingGenderV58($master . ' ' . $kelompok);
    $genderMapped = drawingGenderV58($mapped);

    if ($genderMaster !== '' && $genderMapped !== '' && $genderMaster !== $genderMapped) {
        return false;
    }

    $tingkatMaster = drawingTingkatV58($master);
    $tingkatMapped = drawingTingkatV58($mapped);

    // Kalau keduanya menyebut tingkat, jangan campur Yudansha dengan Kyu.
    if ($tingkatMaster !== '' && $tingkatMapped !== '') {
        if ($tingkatMaster === 'YUDANSHA' || $tingkatMapped === 'YUDANSHA') {
            if ($tingkatMaster !== $tingkatMapped) return false;
        } elseif (
            str_starts_with($tingkatMaster,'KYU:')
            && str_starts_with($tingkatMapped,'KYU:')
            && $tingkatMaster !== $tingkatMapped
        ) {
            return false;
        }
    }

    // Minimal tipe Embu harus sama. Gender boleh kosong pada data lama.
    return $typeMaster !== '' && $typeMapped === $typeMaster;
}

function drawingLoadMappingRowsV58(
    PDO $pdo,
    int $kelasId,
    string $kategori,
    string $kelompok,
    string $jenisLomba,
    bool $wajibLulusTimbang
): array {

    /**
     * V58 FIX AUTHORITATIVE PARTICIPANT SOURCE
     *
     * Sumber utama peserta = pendaftaran_atlet.kelas_id.
     * Ini disamakan dengan Manajemen Kenshi yang menampilkan kategori dari
     * pendaftaran_atlet.
     *
     * pemetaan_by_name hanya fallback untuk kompatibilitas data lama.
     */

    $out = [];
    $seen = [];

    /* ======================================================
     * 1. SUMBER UTAMA: pendaftaran_atlet
     * ======================================================
     *
     * Database MassKenshi lama banyak menyimpan:
     * kelas_id = 0
     * nama_kategori = nama kelas sebenarnya.
     *
     * Maka match menggunakan:
     * A. kelas_id yang benar;
     * B. nama kategori persis;
     * C. kategori ekuivalen/semantik.
     */
    try {
        $sql = "
            SELECT
                pa.id AS mapping_id,
                COALESCE(pa.kelas_id,0) AS kelas_id,
                COALESCE(pa.nama_kategori,'') AS kategori_tanding,
                pa.atlet_id,
                a.kontingen_id,
                a.nama_lengkap,
                COALESCE(a.status_timbang,'') AS status_timbang,
                k.nama_kontingen
            FROM pendaftaran_atlet pa
            JOIN atlet a
              ON a.id = pa.atlet_id
            LEFT JOIN kontingen k
              ON k.id = a.kontingen_id
            WHERE pa.atlet_id IS NOT NULL
              AND pa.atlet_id > 0
            ORDER BY k.nama_kontingen ASC, a.nama_lengkap ASC, pa.id ASC
        ";

        $st = $pdo->query($sql);

        foreach (($st ? $st->fetchAll(PDO::FETCH_ASSOC) : []) as $r) {
            $aid = (int)($r['atlet_id'] ?? 0);
            $rowKelas = (int)($r['kelas_id'] ?? 0);
            $rowKategori = trim((string)($r['kategori_tanding'] ?? ''));

            if ($aid <= 0) continue;

            $match = false;

            if ($kelasId > 0 && $rowKelas === $kelasId) {
                $match = true;
            } elseif (
                $rowKategori !== ''
                && strcasecmp(trim($rowKategori), trim($kategori)) === 0
            ) {
                $match = true;
            } elseif (
                drawingPendaftaranKategoriEkuivalenV58(
                    $kategori,
                    $kelompok,
                    $rowKategori,
                    $jenisLomba
                )
            ) {
                $match = true;
            }

            if (!$match) continue;

            // Randori saja yang membutuhkan Lulus timbang.
            if ($wajibLulusTimbang) {
                if (
                    strcasecmp(
                        trim((string)($r['status_timbang'] ?? '')),
                        'Lulus'
                    ) !== 0
                ) {
                    continue;
                }
            }

            $key = 'A'.$aid;
            if (isset($seen[$key])) continue;

            $seen[$key] = true;
            $out[] = $r;
        }

        if (!empty($out)) {
            return $out;
        }

    } catch (Throwable $e) {
        // lanjut fallback pemetaan_by_name
    }


    /* ======================================================
     * 2. FALLBACK: pemetaan_by_name
     * ====================================================== */

    $rows = [];

    try {
        $sql = "
            SELECT
                pbn.id AS mapping_id,
                COALESCE(pbn.kelas_id,0) AS kelas_id,
                COALESCE(pbn.kategori_tanding,'') AS kategori_tanding,
                pbn.atlet_id,
                COALESCE(NULLIF(pbn.kontingen_id,0),a.kontingen_id) AS kontingen_id,
                a.nama_lengkap,
                COALESCE(a.status_timbang,'') AS status_timbang,
                k.nama_kontingen
            FROM pemetaan_by_name pbn
            JOIN atlet a
              ON a.id = pbn.atlet_id
            LEFT JOIN kontingen k
              ON k.id = COALESCE(NULLIF(pbn.kontingen_id,0),a.kontingen_id)
            WHERE pbn.atlet_id IS NOT NULL
              AND pbn.atlet_id > 0
            ORDER BY k.nama_kontingen ASC, pbn.id ASC
        ";

        $rows = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);

    } catch (Throwable $e) {

        try {
            $sql = "
                SELECT
                    pbn.id AS mapping_id,
                    0 AS kelas_id,
                    COALESCE(pbn.kategori_tanding,'') AS kategori_tanding,
                    pbn.atlet_id,
                    a.kontingen_id AS kontingen_id,
                    a.nama_lengkap,
                    COALESCE(a.status_timbang,'') AS status_timbang,
                    k.nama_kontingen
                FROM pemetaan_by_name pbn
                JOIN atlet a
                  ON a.id = pbn.atlet_id
                LEFT JOIN kontingen k
                  ON k.id = a.kontingen_id
                WHERE pbn.atlet_id IS NOT NULL
                  AND pbn.atlet_id > 0
                ORDER BY k.nama_kontingen ASC, pbn.id ASC
            ";

            $rows = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);

        } catch (Throwable $e2) {
            return [];
        }
    }


    foreach ($rows as $r) {

        $mappingId = (int)($r['mapping_id'] ?? 0);
        $atletId   = (int)($r['atlet_id'] ?? 0);
        $rowKelas  = (int)($r['kelas_id'] ?? 0);

        $rowKategori =
            trim(
                (string)($r['kategori_tanding'] ?? '')
            );

        if ($atletId <= 0) continue;


        if ($wajibLulusTimbang) {

            if (
                strcasecmp(
                    trim(
                        (string)($r['status_timbang'] ?? '')
                    ),
                    'Lulus'
                )
                !== 0
            ) {
                continue;
            }
        }


        $match = false;


        if (
            $kelasId > 0
            &&
            $rowKelas === $kelasId
        ) {

            $match = true;

        } elseif (
            $rowKategori !== ''
            &&
            strcasecmp(
                trim($rowKategori),
                trim($kategori)
            )
            === 0
        ) {

            $match = true;

        } elseif (
            drawingKategoriEkuivalenV58(
                $kategori,
                $kelompok,
                $rowKategori,
                $jenisLomba
            )
        ) {

            $match = true;
        }


        if (!$match) continue;


        $key = 'A'.$atletId;

        if (
            isset(
                $seen[$key]
            )
        ) {
            continue;
        }


        $seen[$key] = true;

        $out[] = $r;
    }


    return $out;
}

function fetchPesertaTunggal(
    PDO $pdo,
    int $kelasId,
    string $kategori,
    string $kelompok,
    string $jenisLomba,
    bool $filterTimbang
): array {
    $raw = drawingLoadMappingRowsV58(
        $pdo,
        $kelasId,
        $kategori,
        $kelompok,
        $jenisLomba,
        $filterTimbang
    );

    $out = [];
    $seenAtlet = [];

    foreach ($raw as $r) {
        $aid = (int)($r['atlet_id'] ?? 0);
        if ($aid <= 0 || isset($seenAtlet[$aid])) continue;
        $seenAtlet[$aid] = true;

        $out[] = [
            'id' => $aid,
            'nama' => (string)($r['nama_lengkap'] ?? '-'),
            'nama_atlet_2' => '-',
            'dojo' => (string)($r['nama_kontingen'] ?? '-'),
            'nomor_undian' => 0,
            'anggota_regu' => ''
        ];
    }

    return $out;
}

function formatAnggotaReguListHtml($anggotaRegu) {
    $anggotaRegu = trim((string) ($anggotaRegu ?? ''));
    if ($anggotaRegu === '') {
        return '<p class="text-gray-400 italic">-</p>';
    }

    $items = preg_split('/\s*(?:,|;|\r?\n)\s*/', $anggotaRegu, -1, PREG_SPLIT_NO_EMPTY);
    if (empty($items)) {
        return '<p class="text-gray-400 italic">-</p>';
    }

    $html = '<ol class="space-y-2 list-decimal pl-5">';
    foreach ($items as $item) {
        $html .= '<li class="pl-1 leading-relaxed text-gray-200 break-words">' . htmlspecialchars(trim($item)) . '</li>';
    }
    $html .= '</ol>';

    return $html;
}

if (!empty($kategori_terpilih)) {
    $kelompok_terpilih = trim((string)($kelas_terpilih_row['kelompok_tanding'] ?? ''));

    if ($is_randori || $is_tandoku) {
        try {
            $peserta_lolos = fetchPesertaTunggal(
                $pdo,
                (int)$kelas_id_terpilih,
                $kategori_terpilih,
                $kelompok_terpilih,
                $jenis_lomba_canonical,
                $is_randori
            );
        } catch (Throwable $ex) {
            $peserta_lolos = [];
        }

    } elseif ($is_berpasangan) {
        try {
            // EMBU BERPASANGAN: tidak ada filter timbang.
            $raw = drawingLoadMappingRowsV58(
                $pdo,
                (int)$kelas_id_terpilih,
                $kategori_terpilih,
                $kelompok_terpilih,
                'Embu',
                false
            );

            // Pasangkan hanya atlet dalam kontingen yang sama.
            $byKontingen = [];
            foreach ($raw as $r) {
                $kid = (int)($r['kontingen_id'] ?? 0);
                $kname = trim((string)($r['nama_kontingen'] ?? '-'));
                $key = $kid > 0 ? 'ID'.$kid : 'N'.strtoupper($kname);
                $byKontingen[$key]['nama'] = $kname;
                $byKontingen[$key]['rows'][] = $r;
            }

            $temp_pairs = [];

            foreach ($byKontingen as $grup) {
                $rows = $grup['rows'] ?? [];

                for ($i = 0; $i < count($rows); $i += 2) {
                    $atlet1 = $rows[$i];
                    $atlet2 = $rows[$i + 1] ?? null;

                    // ID peserta menggunakan mapping_id pertama agar tetap kompatibel.
                    $temp_pairs[] = [
                        'id' => (int)($atlet1['mapping_id'] ?? $atlet1['atlet_id']),
                        'nama' => (string)($atlet1['nama_lengkap'] ?? '-'),
                        'nama_atlet_2' => $atlet2
                            ? (string)($atlet2['nama_lengkap'] ?? '-')
                            : '(Belum Lengkap / 1 Orang)',
                        'dojo' => (string)($atlet1['nama_kontingen'] ?? '-'),
                        'nomor_undian' => 0,
                        'anggota_regu' => ''
                    ];
                }
            }

            $peserta_lolos = $temp_pairs;

        } catch (Throwable $e) {
            $peserta_lolos = [];
        }

    } elseif ($is_beregu) {
        try {
            // EMBU BEREGU: tidak ada filter timbang.
            $raw = drawingLoadMappingRowsV58(
                $pdo,
                (int)$kelas_id_terpilih,
                $kategori_terpilih,
                $kelompok_terpilih,
                'Embu',
                false
            );

            $byKontingen = [];

            foreach ($raw as $r) {
                $kid = (int)($r['kontingen_id'] ?? 0);
                $kname = trim((string)($r['nama_kontingen'] ?? '-'));
                $key = $kid > 0 ? 'ID'.$kid : 'N'.strtoupper($kname);

                $byKontingen[$key]['id'] = $kid > 0
                    ? $kid
                    : (int)($r['mapping_id'] ?? 0);

                $byKontingen[$key]['nama'] = $kname;
                $byKontingen[$key]['anggota'][(int)$r['atlet_id']] =
                    (string)($r['nama_lengkap'] ?? '-');
            }

            $peserta_lolos = [];

            foreach ($byKontingen as $grup) {
                $anggota = array_values($grup['anggota'] ?? []);

                $peserta_lolos[] = [
                    'id' => (int)($grup['id'] ?? 0),
                    'nama' => (string)($grup['nama'] ?? '-'),
                    'nama_atlet_2' => 'Regu Resmi',
                    'dojo' => (string)($grup['nama'] ?? '-'),
                    'nomor_undian' => 0,
                    'anggota_regu' => implode(', ', $anggota)
                ];
            }

        } catch (Throwable $e) {
            $peserta_lolos = [];
        }

    } else {
        try {
            // Fallback Embu non-standar, tetap TANPA filter timbang.
            $peserta_lolos = fetchPesertaTunggal(
                $pdo,
                (int)$kelas_id_terpilih,
                $kategori_terpilih,
                $kelompok_terpilih,
                'Embu',
                false
            );
        } catch (Throwable $ex) {
            $peserta_lolos = [];
        }
    }

    // V70_SYNC_PRE_DRAW
    if (is_array($kelas_terpilih_row)) {
        require_once __DIR__ . '/klasifikasi_medali_v70.php';
        $v70_status_kelas = v70SyncClassStatus($pdo, $kelas_terpilih_row, count($peserta_lolos), false);
    }

    // V58 - hitung sistem efektif kelas dari source authoritative.
    $config_aturan_aktif = mkLoadAturanAktif($pdo);
    $aturan_pool_aktif = [];
    $resolved_sistem_info = [
        'valid' => false,
        'sumber' => 'UNKNOWN',
        'sistem' => '',
        'kode' => '',
        'jumlah_pool' => 0,
        'keterangan' => 'Aturan pertandingan belum dapat ditentukan.'
    ];
    $drawing_rule_blocked = false;
    $drawing_rule_block_message = '';

    if (is_array($kelas_terpilih_row)) {
        $resolved_sistem_info = mkV58ResolveSistemKelas($pdo, $kelas_terpilih_row, count($peserta_lolos));
        // V68: resolver V58 lama berhenti di 36 peserta; bridge mengikuti rule V67 sampai 81.
        if (function_exists('mkV68ResolveExtendedEmbu')) {
            $resolved_sistem_info = mkV68ResolveExtendedEmbu($pdo, $kelas_terpilih_row, count($peserta_lolos), $resolved_sistem_info);
        }

        // FIX3: tepat 3 peserta Randori boleh memakai aturan khusus dari Pengaturan Pertandingan.
        // Snapshot dan Override Khusus Kelas tetap lebih tinggi prioritasnya.
        if ($is_randori && count($peserta_lolos) === 3 && !$sudah_diundi) {
            $src3 = strtoupper(trim((string)($resolved_sistem_info['sumber'] ?? '')));
            if (strpos($src3, 'SNAPSHOT') === false && strpos($src3, 'OVERRIDE') === false) {
                $mode3 = mkRandori3ParticipantSystem($config_aturan_aktif ?? null);
                $resolved_sistem_info['valid'] = true;
                $resolved_sistem_info['sumber'] = 'FOLLOW_RANDORI_3P';
                $resolved_sistem_info['kode'] = $mode3;
                $resolved_sistem_info['sistem'] = mkRandori3ParticipantSystemName($mode3);
                $resolved_sistem_info['keterangan'] = 'Randori tepat 3 peserta memakai aturan khusus: ' . mkRandori3ParticipantSystemName($mode3) . '.';
            }
        }
    }

    if ($sudah_diundi) {
        try {
            $stmt_saved = $pdo->prepare("SELECT peserta_id, nomor_undian, babak FROM hasil_drawing WHERE kelas_id = ?");
            $stmt_saved->execute([$kelas_id_terpilih]);
            $saved_rows = $stmt_saved->fetchAll(PDO::FETCH_ASSOC);

            $g1 = array_filter($saved_rows, fn($r) => ($r['babak'] ?? '') === 'GAME_1');
            $g2 = array_filter($saved_rows, fn($r) => ($r['babak'] ?? '') === 'GAME_2');
            $poolRows = array_filter($saved_rows, fn($r) => preg_match('/^POOL_[A-I]$/', (string)($r['babak'] ?? '')));
            $double_elim = array_filter($saved_rows, fn($r) => ($r['babak'] ?? '') === 'DOUBLE_ELIM');
            $gugur = array_filter($saved_rows, fn($r) => ($r['babak'] ?? '') === 'GUGUR');
            $roundRobin3 = array_filter($saved_rows, fn($r) => ($r['babak'] ?? '') === 'ROUND_ROBIN_3');

            if (!empty($g1) && !empty($g2)) {
                $active_system_db = 'dua_kali';
            } elseif (!empty($poolRows)) {
                $active_system_db = 'pool';
            } elseif (!empty($roundRobin3)) {
                $active_system_db = 'half_competition';
            } elseif (!empty($double_elim)) {
                $active_system_db = 'double_elim';
            } elseif (!empty($gugur)) {
                $active_system_db = 'gugur';
            } else {
                $active_system_db = 'final_langsung';
            }
        } catch (\Throwable $e) {
            $saved_rows = [];
        }
    } else {
        if (empty($resolved_sistem_info['valid'])) {
            $drawing_rule_blocked = true;
            $drawing_rule_block_message = (string)($resolved_sistem_info['keterangan'] ?? 'Aturan pertandingan kelas belum valid.');
        } else {
            $active_system_db = (string)($resolved_sistem_info['kode'] ?? '');
            if (!in_array($active_system_db, ['gugur','double_elim','final_langsung','dua_kali','pool','half_competition'], true)) {
                $drawing_rule_blocked = true;
                $drawing_rule_block_message = 'Sistem pertandingan efektif belum didukung oleh Drawing.';
                $active_system_db = $is_randori ? 'gugur' : 'dua_kali';
            }
        }

        // Engine Double Elimination source saat ini adalah Pro 8-Team.
        if (!$drawing_rule_blocked && $active_system_db === 'double_elim' && count($peserta_lolos) > 8 && !$is_randori) {
            $drawing_rule_blocked = true;
            $drawing_rule_block_message = 'Double Eliminasi pada engine saat ini mendukung maksimal 8 peserta. Gunakan override/sistem lain atau kembangkan bracket >8 terlebih dahulu.';
        }
    }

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

    if ($sudah_diundi && !empty($saved_rows) && !empty($peserta_lolos) && in_array($active_system_db, ['gugur', 'double_elim', 'final_langsung', 'half_competition'], true)) {
        $rows_urut = $saved_rows;
        usort($rows_urut, function($a, $b) {
            $cmp = ((int)($a['nomor_undian'] ?? 0)) <=> ((int)($b['nomor_undian'] ?? 0));
            if ($cmp !== 0) return $cmp;
            return strcmp((string)($a['babak'] ?? ''), (string)($b['babak'] ?? ''));
        });

        $map_peserta = [];
        foreach ($peserta_lolos as $p) {
            $map_peserta[(string)$p['id']] = $p;
        }

        $ordered = [];
        $seen = [];
        foreach ($rows_urut as $r) {
            $key = (string)($r['peserta_id'] ?? '');
            if ($key === '' || isset($seen[$key]) || !isset($map_peserta[$key])) continue;
            $item = $map_peserta[$key];
            $item['nomor_undian'] = (int)($r['nomor_undian'] ?? 0);
            $ordered[] = $item;
            $seen[$key] = true;
        }

        foreach ($peserta_lolos as $p) {
            $key = (string)$p['id'];
            if (!isset($seen[$key])) $ordered[] = $p;
        }
        if (!empty($ordered)) $peserta_lolos = $ordered;
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Drawing & Bagan Turnamen - Shorinji Kempo Portal</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: { sans: ['Inter', 'sans-serif'] },
                    colors: {
                        pagebg: '#070b14', sidebarbg: '#0f172a', cardbg: '#131d2c', 
                        inputbg: '#090e18', bordergray: '#263448', kempo_red: '#dc2626', kempo_green: '#16a34a',
                        wb_color: '#3b82f6', lb_color: '#f97316'
                    }
                }
            }
        }
    </script>
    <style>
        @keyframes slideInRight {
            from { transform: translateX(100%); opacity: 0; }
            to { transform: translateX(0); opacity: 1; }
        }
        @keyframes fadeOut {
            from { opacity: 1; }
            to { opacity: 0; }
        }
        .toast-enter { animation: slideInRight 0.3s cubic-bezier(0.175, 0.885, 0.32, 1.275) forwards; }
        .toast-exit { animation: fadeOut 0.3s ease-out forwards; }
        
        .bracket-container {
            position: relative;
            overflow-x: auto;
            overflow-y: hidden;
            padding: 28px 24px 36px;
            background: radial-gradient(circle at 10% 10%, rgba(37, 99, 235, 0.08), transparent 35%),
                        radial-gradient(circle at 90% 90%, rgba(220, 38, 38, 0.06), transparent 35%),
                        #080d17;
            border: 1px solid rgba(51, 65, 85, 0.5);
            border-radius: 12px;
            box-shadow: inset 0 1px 0 rgba(255,255,255,0.04), 0 20px 40px rgba(0,0,0,0.5);
            scrollbar-color: #3b82f6 #0f172a;
            scrollbar-width: thin;
            -webkit-overflow-scrolling: touch;
        }
        .bracket-container::-webkit-scrollbar { height: 6px; }
        .bracket-container::-webkit-scrollbar-track { background: #0b111d; border-radius: 999px; }
        .bracket-container::-webkit-scrollbar-thumb { background: #3b82f6; border-radius: 999px; }

        .bracket-headings {
            display: grid;
            grid-auto-flow: column;
            grid-auto-columns: 360px;
            column-gap: 50px;
            padding: 0 4px 14px;
            color: #64748b;
            font-size: 10px;
            font-weight: 900;
            letter-spacing: 0.14em;
            text-transform: uppercase;
        }

        .classic-bracket {
            display: grid;
            grid-auto-flow: column;
            grid-auto-columns: 360px;
            column-gap: 50px;
            align-items: start;
            min-width: max-content;
            padding: 6px 4px 16px;
            position: relative;
        }

        .round {
            width: 360px;
            min-width: 360px;
            display: flex;
            flex-direction: column;
            position: relative;
        }

        .bracket-group {
            width: 360px;
            height: 110px;
            min-height: 110px;
            margin: 0;
            padding: 0;
            display: flex;
            align-items: stretch;
            justify-content: center;
            position: relative;
            box-sizing: border-box;
        }
        
        .round-r1 .bracket-group { margin-bottom: 28px; }
        .round-qf .bracket-group { height: 248px; min-height: 248px; }
        .round-qf .bracket-group + .bracket-group { margin-top: 28px; }
        .round-sf .bracket-group { height: 524px; min-height: 524px; }
        .round-sf .bracket-group + .bracket-group { margin-top: 28px; }
        .round-final .bracket-group { height: 1076px; min-height: 1076px; }

        .se-bracket .round-se-r1 .bracket-group {
            height: 110px;
            min-height: 110px;
            margin-bottom: 28px;
        }
        .se-bracket .round-se-sf .bracket-group {
            height: 248px;
            min-height: 248px;
        }
        .se-bracket .round-se-sf .bracket-group + .bracket-group {
            margin-top: 28px;
        }
        .se-bracket .round-se-f .bracket-group {
            height: 524px;
            min-height: 524px;
        }
        .se-bracket .round-se-f .bracket-group + .bracket-group {
            margin-top: 28px;
        }

        .match-slot {
            width: 100%;
            height: 100%;
            display: flex;
            align-items: center;
            position: relative;
            overflow: visible !important;
        }

        .matchup {
            width: 360px;
            height: auto;
            min-height: 94px;
            box-sizing: border-box;
            border: 1px solid #334155;
            border-left: 4px solid #3b82f6;
            border-radius: 8px;
            background: linear-gradient(135deg, #131d2c 0%, #0e1622 100%);
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.5);
            overflow: hidden;
            z-index: 3;
            transition: all 0.2s ease;
        }
        .matchup:hover {
            border-color: #60a5fa;
            box-shadow: 0 12px 30px rgba(59, 130, 246, 0.25);
            transform: translateY(-1px);
        }
        .matchup.wb-box { border-left-color: #3b82f6; }
        .matchup.lb-box { border-left-color: #f59e0b; }
        .matchup.gf-box { border-left-color: #10b981; }

        .matchup-header {
            height: 28px;
            min-height: 28px;
            padding: 0 10px;
            background: #0b121d;
            border-bottom: 1px solid #223046;
            font-size: 10px;
            font-weight: 900;
            letter-spacing: 0.1em;
            color: #94a3b8;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .match-number { color: #60a5fa; font-weight: 900; }
        .match-stage { background: #1e293b; padding: 2px 6px; border-radius: 4px; font-size: 8px; color: #cbd5e1; }

        .participant {
            height: auto;
            min-height: 33px;
            padding: 4px 10px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            background: rgba(19, 29, 44, 0.7);
            border-bottom: 1px solid #223046;
            font-size: 11px;
            color: #f1f5f9;
            font-weight: 600;
            position: relative;
        }
        .participant:last-child { border-bottom: none; }
        
        .participant:nth-child(2)::before {
            content: ''; position: absolute; left: 0; top: 4px; bottom: 4px; width: 3px; background: #dc2626; border-radius: 0 2px 2px 0;
        }
        .participant:nth-child(3)::before {
            content: ''; position: absolute; left: 0; top: 4px; bottom: 4px; width: 3px; background: #3b82f6; border-radius: 0 2px 2px 0;
        }

        .seed-name {
            flex: 1;
            min-width: 0;
            white-space: normal;
            overflow: visible;
            text-overflow: clip;
            overflow-wrap: anywhere;
            line-height: 1.2;
            padding-left: 6px;
            font-weight: 700;
        }
        .participant.bye { color: #64748b; font-style: italic; background: rgba(11, 18, 29, 0.5); }
        .participant.pending { color: #64748b; font-style: italic; }
        
        .dojo-label {
            flex: 0 0 auto; max-width: 95px; padding: 3px 6px; border-radius: 4px; background: #080d16; border: 1px solid #263448; color: #94a3b8; font-size: 8px; font-weight: 700; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
        }

        .score-box {
            width: 34px;
            height: 24px;
            background: #090e18;
            border: 1px solid #334155;
            border-radius: 4px;
            color: #ffffff;
            font-size: 11px;
            font-weight: 900;
            text-align: center;
            outline: none;
            transition: border-color 0.15s;
        }
        .score-box:focus {
            border-color: #60a5fa;
            background: #131d2c;
        }

        .participant-detail-btn {
            flex: 0 0 auto;
            padding: 4px 7px;
            border-radius: 5px;
            border: 1px solid #334155;
            background: #0b121d;
            color: #cbd5e1;
            font-size: 8px;
            line-height: 1;
            font-weight: 900;
            letter-spacing: 0.04em;
            text-transform: uppercase;
            cursor: pointer;
            transition: all 0.15s ease;
        }
        .participant-detail-btn:hover {
            border-color: #60a5fa;
            color: #ffffff;
            background: #172033;
        }

        .classic-bracket .bracket-group { overflow: visible !important; z-index: 2; }

        .line-left {
            position: absolute;
            left: -25px;
            top: 50%;
            width: 25px;
            height: 2px;
            transform: translateY(-50%);
            background: #3b82f6;
            z-index: 2;
            box-shadow: 0 0 6px rgba(59, 130, 246, 0.4);
        }
        .losers-bracket .line-left {
            background: #f59e0b;
            box-shadow: 0 0 6px rgba(245, 158, 11, 0.4);
        }

        .line-right {
            position: absolute;
            right: -25px;
            top: 50%;
            width: 25px;
            height: 2px;
            transform: translateY(-50%);
            background: #3b82f6;
            z-index: 2;
            box-shadow: 0 0 6px rgba(59, 130, 246, 0.4);
        }
        .losers-bracket .line-right {
            background: #f59e0b;
            box-shadow: 0 0 6px rgba(245, 158, 11, 0.4);
        }

        .line-vertical {
            position: absolute;
            right: -25px;
            top: 50%;
            width: 2px;
            background: #3b82f6;
            z-index: 2;
            box-shadow: 0 0 6px rgba(59, 130, 246, 0.4);
        }
        .losers-bracket .line-vertical {
            background: #f59e0b;
            box-shadow: 0 0 6px rgba(245, 158, 11, 0.4);
        }

        @media print {
            @page {
                size: A4 landscape;
                margin: 8mm;
            }

            html, body, main {
                background: #ffffff !important;
                color: #0f172a !important;
                font-family: 'Inter', sans-serif !important;
                width: 100% !important;
                max-width: none !important;
                height: auto !important;
                margin: 0 !important;
                padding: 0 !important;
                overflow: visible !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }

            /* Hanya elemen administrasi/interaksi yang disembunyikan saat cetak. */
            #app-sidebar,
            #sidebar-backdrop,
            .md\:hidden,
            form,
            button,
            .id-download-btn,
            #action-save,
            .fixed,
            header,
            nav,
            #container-tombol-acak,
            .lg\:col-span-3 > div:first-child,
            .p-4.sm\:p-5.bg-sidebarbg .flex,
            a[href="realtime_match.php"],
            .participant-detail-btn {
                display: none !important;
            }

            /* Lepaskan layout dashboard 1/4 + 3/4 agar area cetak memakai 100% halaman. */
            main > div,
            main .max-w-\[1450px\] {
                width: 100% !important;
                max-width: none !important;
                margin: 0 !important;
            }
            main .grid.grid-cols-1.lg\:grid-cols-4 {
                display: block !important;
                width: 100% !important;
                padding: 0 !important;
                margin: 0 !important;
            }

            .bg-cardbg, .bg-inputbg, .bg-sidebarbg {
                background: #ffffff !important;
                box-shadow: none !important;
            }

            /* Header kategori tetap tampil ringkas. */
            .p-4.sm\:p-5.bg-sidebarbg {
                border: none !important;
                border-bottom: 2px solid #0f172a !important;
                padding: 0 0 6px 0 !important;
                margin: 0 0 8px 0 !important;
                display: block !important;
            }
            .p-4.sm\:p-5.bg-sidebarbg h2 {
                color: #0f172a !important;
                font-size: 14px !important;
            }

            /* Daftar peserta dicetak penuh dan diselesaikan lebih dulu. */
            .lg\:col-span-1 {
                display: block !important;
                width: 100% !important;
                grid-column: auto !important;
                margin: 0 0 6mm 0 !important;
                background: #ffffff !important;
                border: none !important;
                padding: 0 !important;
                break-after: page;
                page-break-after: always;
            }
            .lg\:col-span-1 h3 {
                color: #0f172a !important;
                font-size: 11px !important;
                font-weight: 900 !important;
                text-transform: uppercase;
                margin-bottom: 5px !important;
            }
            #daftar-peserta-awal {
                list-style: none !important;
                padding: 0 !important;
                margin: 0 !important;
                columns: 2;
                column-gap: 10mm;
            }
            #daftar-peserta-awal li {
                background: #ffffff !important;
                border: none !important;
                border-bottom: 1px dotted #cbd5e1 !important;
                padding: 4px 0 !important;
                margin: 0 0 2px 0 !important;
                display: flex !important;
                gap: 8px !important;
                break-inside: avoid;
                page-break-inside: avoid;
            }
            #daftar-peserta-awal li * {
                background: transparent !important;
                color: #0f172a !important;
            }
            #daftar-peserta-awal .font-black {
                color: #dc2626 !important;
                font-weight: 900 !important;
            }

            /* Area bagan mendapat satu halaman penuh, tidak lagi terikat lebar kolom dashboard. */
            .lg\:col-span-3 {
                display: block !important;
                width: 100% !important;
                max-width: none !important;
                grid-column: auto !important;
                margin: 0 !important;
                padding: 0 !important;
                overflow: visible !important;
            }
            #drawing-canvas {
                background: #ffffff !important;
                border: none !important;
                box-shadow: none !important;
                padding: 0 !important;
                margin: 0 !important;
                width: 100% !important;
                max-width: none !important;
                min-height: 0 !important;
                overflow: visible !important;
            }
            #drawing-canvas > div,
            .bracket-page {
                width: 100% !important;
                max-width: none !important;
                margin: 0 !important;
                overflow: visible !important;
            }

            /* Double Elimination: Winner, Loser, dan Grand Final tidak boleh dibelah antarhalaman. */
            .bracket-section {
                width: 100% !important;
                max-width: none !important;
                margin: 0 !important;
                padding-top: 0 !important;
                border-top: none !important;
                break-inside: avoid-page !important;
                page-break-inside: avoid !important;
            }
            .bracket-section + .bracket-section {
                break-before: page !important;
                page-break-before: always !important;
            }
            .bracket-section > div:first-child,
            .bracket-page > div:first-child {
                margin-bottom: 4px !important;
            }
            .bracket-section h3,
            .bracket-page h3 {
                color: #0f172a !important;
                font-size: 11px !important;
            }

            /*
             * --print-zoom dihitung dengan JavaScript berdasarkan ukuran alami bagan
             * vs area cetak A4 landscape. Karena zoom diterapkan ke SELURUH container,
             * heading ronde, kotak pertandingan, serta garis konektor ikut mengecil
             * proporsional sehingga sisi kanan/bawah tidak terpotong.
             */
            .bracket-container {
                --print-zoom: 1;
                background: #ffffff !important;
                border: none !important;
                box-shadow: none !important;
                padding: 4px !important;
                margin: 0 !important;
                width: max-content !important;
                max-width: none !important;
                min-width: 0 !important;
                overflow: visible !important;
                zoom: var(--print-zoom) !important;
            }
            .bracket-headings,
            .classic-bracket {
                width: max-content !important;
                min-width: max-content !important;
                max-width: none !important;
                overflow: visible !important;
                transform: none !important;
                transform-origin: top left !important;
            }

            /* Pool / 2 kali main dibuat vertikal supaya tabel tidak kepotong horizontal. */
            #drawing-canvas .grid.xl\:grid-cols-2 {
                display: grid !important;
                grid-template-columns: 1fr !important;
                gap: 5mm !important;
            }
            #drawing-canvas table {
                width: 100% !important;
                max-width: 100% !important;
                table-layout: fixed !important;
                font-size: 10px !important;
            }
            #drawing-canvas th,
            #drawing-canvas td {
                overflow-wrap: anywhere !important;
                word-break: break-word !important;
            }

            .matchup {
                background: #ffffff !important;
                border: 1px solid #334155 !important;
                color: #0f172a !important;
                break-inside: avoid !important;
                page-break-inside: avoid !important;
            }
            .matchup-header {
                background: #f1f5f9 !important;
                color: #1e293b !important;
                border-bottom: 1px solid #cbd5e1 !important;
            }
            .match-number { color: #2563eb !important; }
            .match-stage { background: #e2e8f0 !important; color: #334155 !important; }
            .participant {
                background: #ffffff !important;
                color: #0f172a !important;
                border-bottom: 1px solid #e2e8f0 !important;
            }
            .seed-name {
                color: #0f172a !important;
                font-weight: 700 !important;
                overflow-wrap: anywhere !important;
            }
            .dojo-label {
                background: #f1f5f9 !important;
                border: 1px solid #cbd5e1 !important;
                color: #475569 !important;
            }
            .score-box {
                background: #f8fafc !important;
                border: 1px solid #cbd5e1 !important;
                color: #0f172a !important;
            }
            .line-left, .line-right, .line-vertical {
                background: #64748b !important;
                box-shadow: none !important;
            }
        }
    </style>
</head>
<body class="bg-pagebg font-sans text-gray-300 min-h-screen flex flex-col md:flex-row">

    <div class="md:hidden bg-cardbg border-b border-bordergray px-4 py-3 flex items-center justify-between sticky top-0 z-40">
        <div class="flex items-center gap-3">
            <button onclick="toggleSidebar()" class="text-gray-300 hover:text-white focus:outline-none p-2 rounded-lg bg-inputbg border border-bordergray transition">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M4 6h16M4 12h16M4 18h16"></path>
                </svg>
            </button>
            <span class="text-white font-extrabold text-xs uppercase tracking-wider">Panel Admin</span>
        </div>
        <span class="text-[10px] text-kempo_red font-bold uppercase tracking-widest bg-red-950/40 px-2.5 py-1 rounded-full border border-red-900/50">Kempo System</span>
    </div>

    <div id="sidebar-backdrop" onclick="toggleSidebar()" class="fixed inset-0 bg-black/70 z-40 hidden md:hidden transition-opacity"></div>

    <div id="app-sidebar" class="fixed inset-y-0 left-0 z-50 transform -translate-x-full md:translate-x-0 md:static transition-transform duration-300 ease-in-out flex flex-shrink-0">
        <?php include 'sidebar.php'; ?>
    </div>

    <main class="flex-1 p-4 sm:p-6 md:p-10 overflow-y-auto w-full max-w-full">
        <div class="max-w-[1450px] mx-auto space-y-6">
            
            <div class="flex flex-col md:flex-row justify-between items-start md:items-center border-b border-bordergray pb-4 gap-4">
                <div>
                    <h1 class="text-xl sm:text-2xl font-extrabold text-white tracking-wide">Drawing & Bagan Pertandingan</h1>
                    <p class="text-xs text-gray-400 mt-1">Sistem manajemen bagan eliminasi tunggal, eliminasi ganda (Double Elimination Pro 8-Team), pool, dan akumulasi.</p>
                </div>
            </div>

            <form method="GET" action="drawing_bagan.php" class="bg-cardbg border border-bordergray rounded-xl p-4 sm:p-6 shadow-xl flex flex-col md:flex-row gap-4 items-end">
                <div class="flex-1 w-full">
                    <label class="block text-xs font-bold text-gray-400 uppercase tracking-wider mb-2">Pilih Kelas Pertandingan & Status Pengundian</label>
                    <select name="kelas_id" class="w-full bg-inputbg border border-bordergray rounded-lg px-4 py-3 text-sm text-white focus:outline-none focus:border-kempo_red">
                        <?php foreach ($daftar_kelas as $kelas): ?>
                            <?php 
                                $is_selected = ($kelas['id'] == $kelas_id_terpilih) ? 'selected' : '';
                                $label_jenis = (strtolower(trim($kelas['jenis'])) === 'randori') ? '[RANDORI]' : '[EMBU]';
                                $status_db = $kelas['status_drawing'] ?? 'Belum Diundi';
                                $badge_status = ($status_db === 'Sudah Diundi') ? ' ✅ [SUDAH DIUNDI]' : ' ⏳ [BELUM DIUNDI]';
                            ?>
                            <option value="<?= $kelas['id']; ?>" <?= $is_selected; ?>>
                                <?= $label_jenis . ' - ' . htmlspecialchars($kelas['nama']) . $badge_status; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" class="w-full md:w-auto bg-kempo_red hover:bg-red-700 text-white text-sm font-bold py-3 px-6 rounded-lg transition-colors whitespace-nowrap shadow-lg shadow-red-900/20">
                    Muat Daftar Peserta
                </button>
            </form>

            <div class="bg-cardbg border border-bordergray rounded-xl shadow-xl overflow-hidden mt-6">
                
                <div class="border-b border-bordergray">
                    <div class="p-4 sm:p-5 bg-sidebarbg flex flex-col sm:flex-row justify-between items-start sm:items-center gap-3">
                        <div class="flex flex-wrap items-center gap-2 sm:gap-3">
                            <h2 class="text-base sm:text-lg font-bold text-white">Kategori: <span class="text-kempo_red"><?= htmlspecialchars($kategori_terpilih); ?></span></h2>
                            <?php if ($status_kategori_terpilih === 'Sudah Diundi'): ?>
                                <span class="bg-green-900/40 border border-green-600/50 text-green-400 px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider">Sudah Diundi</span>
                            <?php else: ?>
                                <span class="bg-amber-900/40 border border-amber-600/50 text-amber-400 px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider">Belum Diundi</span>
                            <?php endif; ?>
                        </div>
                        <div class="flex flex-wrap items-center gap-2 sm:gap-3 w-full sm:w-auto justify-between sm:justify-end">
                            <a href="download_bagan_semua_kelas.php" class="inline-flex bg-emerald-700 hover:bg-emerald-600 text-white text-xs font-bold py-2 px-3 rounded-lg transition-colors items-center gap-1.5 shadow" title="Download satu PDF berisi bagan seluruh kelas yang sudah diundi">
                                📄 PDF Semua Kelas
                            </a>
                            <button onclick="cetakBagan()" class="hidden id-download-btn bg-slate-700 hover:bg-slate-600 text-white text-xs font-bold py-2 px-3 rounded-lg transition-colors items-center gap-1.5 shadow">
                                🖨️ Cetak / Download
                            </button>
                            <button onclick="bukaTabLiveDrawing()" class="bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold py-2 px-3 rounded-lg transition-colors items-center gap-1.5 shadow flex">
                                🌐 Buka Live Drawing Tab
                            </button>
                            <span class="bg-inputbg border border-bordergray px-3 py-1.5 rounded-md text-[11px] sm:text-xs font-bold uppercase tracking-wider text-gray-300 shadow-inner">
                                Mode: <?= $is_randori ? 'Randori' : ($is_tandoku ? 'Embu Tandoku' : ($is_berpasangan ? 'Embu Berpasangan' : ($is_beregu ? 'Embu Beregu' : 'Embu Tunggal'))) ?>
                            </span>
                        </div>
                    </div>
                </div>
                
                <div class="p-4 sm:p-6 grid grid-cols-1 lg:grid-cols-4 gap-6 lg:gap-8">
                    
                    <div class="lg:col-span-1 flex flex-col gap-4">
                        <div>
                            <h3 class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-3">
                                Peserta Lolos (<?= count($peserta_lolos); ?> Terdaftar)
                            </h3>
                            
                            <div class="bg-inputbg border border-bordergray rounded-lg p-3 sm:p-4 h-[300px] sm:h-[340px] overflow-y-auto shadow-inner">
                                <?php if(empty($peserta_lolos)): ?>
                                    <div class="h-full flex flex-col items-center justify-center text-center opacity-50">
                                        <span class="text-2xl mb-2">🚷</span>
                                        <span class="text-xs font-bold text-gray-400">Belum ada peserta valid di kelas ini.</span>
                                        <span class="mt-2 text-[10px] leading-relaxed text-gray-500">
                                            Sumber utama: pendaftaran_atlet (kelas_id / nama kategori)<br>
                                            Randori: wajib Lulus timbang • Embu: tanpa syarat timbang
                                        </span>
                                        <span class="mt-2 text-[10px] leading-relaxed text-gray-500">
                                            Kelas ID: <?= (int)$kelas_id_terpilih; ?><br>
                                            Jenis: <?= htmlspecialchars($jenis_lomba_canonical !== '' ? $jenis_lomba_canonical : 'TIDAK DIKENALI'); ?><br>
                                            Kategori: <?= htmlspecialchars($kategori_terpilih); ?>
                                        </span>
                                    </div>
                                <?php else: ?>
                                    <ul id="daftar-peserta-awal" class="space-y-3 text-sm">
                                        <?php foreach ($peserta_lolos as $index => $peserta): ?>
                                            <li class="flex items-start gap-2 border-b border-bordergray pb-3 last:border-0 last:pb-0 transition-all duration-300">
                                                <span class="font-black text-kempo_red w-5 pt-0.5"><?= ($peserta['nomor_undian'] > 0) ? $peserta['nomor_undian'] : ($index + 1); ?>.</span>
                                                <div class="flex-1">
                                                    <?php if ($is_berpasangan): ?>
                                                        <div class="text-white font-semibold text-xs"><?= htmlspecialchars($peserta['nama'] ?? '-'); ?></div>
                                                        <div class="text-white font-semibold text-xs">&amp; <?= htmlspecialchars($peserta['nama_atlet_2'] ?? '-'); ?></div>
                                                        <div class="text-[10px] text-kempo_red uppercase font-bold tracking-wider mt-1"><?= htmlspecialchars($peserta['dojo'] ?? '-'); ?></div>
                                                    <?php elseif ($is_beregu): ?>
                                                        <details class="group cursor-pointer">
                                                            <summary class="text-white font-bold text-xs hover:text-kempo_red transition-colors list-none flex justify-between items-center">
                                                                <span>Kontingen: <?= htmlspecialchars($peserta['nama']); ?></span>
                                                                <span class="text-[10px] bg-sidebarbg px-2 py-0.5 rounded border border-bordergray text-gray-400 group-open:bg-kempo_red group-open:text-white">Detail ▼</span>
                                                            </summary>
                                                            <div class="mt-2 p-2 bg-sidebarbg rounded border border-bordergray text-[11px] text-gray-300 space-y-1">
                                                                <span class="font-bold text-[10px] text-gray-400 uppercase tracking-widest block border-b border-bordergray pb-1 mb-1">Anggota Regu:</span>
                                                                <div class="leading-relaxed"><?= formatAnggotaReguListHtml($peserta['anggota_regu']); ?></div>
                                                            </div>
                                                        </details>
                                                    <?php else: ?>
                                                        <div class="text-white font-semibold text-xs"><?= htmlspecialchars($peserta['nama']); ?></div>
                                                        <div class="text-[10px] text-kempo_red uppercase font-bold tracking-wider mt-1"><?= htmlspecialchars($peserta['dojo']); ?></div>
                                                    <?php endif; ?>
                                                </div>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php endif; ?>
                            </div>
                        </div>
                        
                        <?php if (!empty($resolved_sistem_info)): ?>
                        <div class="rounded-xl border border-emerald-900/50 bg-emerald-950/20 p-3">
                            <div class="flex items-center justify-between gap-2">
                                <div class="text-[10px] font-black uppercase tracking-[0.15em] text-emerald-400">Aturan Pertandingan Efektif</div>
                                <span class="rounded-lg border border-emerald-800 bg-emerald-950/70 px-2 py-1 text-[9px] font-black text-emerald-300"><?= htmlspecialchars((string)($resolved_sistem_info['sumber'] ?? 'FOLLOW')); ?></span>
                            </div>
                            <div class="mt-2 text-xs font-black text-white"><?= htmlspecialchars((string)($resolved_sistem_info['sistem'] ?? '-')); ?></div>
                            <div class="mt-1 text-[11px] leading-relaxed text-slate-400"><?= htmlspecialchars((string)($resolved_sistem_info['keterangan'] ?? '-')); ?></div>
                            <?php if (!empty($aturan_pool_aktif['jumlah_pool'])): ?>
                                <div class="mt-2 text-[10px] text-slate-400">
                                    Pool: <b class="text-white"><?= (int)$aturan_pool_aktif['jumlah_pool']; ?></b>
                                    <?php if (!empty($aturan_pool_aktif['jumlah_finalis'])): ?>
                                        • Finalis: <b class="text-white"><?= (int)$aturan_pool_aktif['jumlah_finalis']; ?></b>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                            <?php if (!empty($drawing_rule_blocked)): ?>
                                <div class="mt-2 rounded-lg border border-red-800/60 bg-red-950/30 px-2.5 py-2 text-[10px] leading-relaxed text-red-300">
                                    <?= htmlspecialchars($drawing_rule_block_message); ?>
                                </div>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>

                        <div class="rounded-xl border border-blue-900/50 bg-blue-950/20 p-3">
                            <div class="flex items-center justify-between gap-2">
                                <div>
                                    <div class="text-[10px] font-black uppercase tracking-[0.15em] text-blue-400">Protokol Drawing Resmi</div>
                                    <div class="mt-1 text-[11px] leading-relaxed text-slate-400">Drawing dilakukan tepat <b class="text-white">3 putaran</b>. Hasil putaran ke-3 menjadi hasil final dan dikunci.</div>
                                </div>
                                <div id="drawing-round-badge" class="shrink-0 rounded-lg border border-blue-700/60 bg-blue-950 px-2.5 py-1.5 text-xs font-black text-blue-300">0/3</div>
                            </div>
                            <div id="drawing-hash-info" class="mt-2 hidden text-[9px] font-mono text-slate-500 break-all"></div>
                        </div>
                        <div id="container-tombol-acak" class="flex flex-col gap-2"></div>
                    </div>

                    <div class="lg:col-span-3 flex flex-col gap-4 overflow-hidden">
                        
                        <div class="bg-inputbg border border-bordergray p-4 rounded-xl flex flex-col sm:flex-row gap-4 items-start sm:items-center justify-between shadow-inner">
                            <div class="w-full">
                                <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
                                    <label class="block text-[10px] font-bold text-gray-400 uppercase tracking-wider">Sistem Pertandingan Efektif</label>
                                    <span class="text-[9px] font-black uppercase tracking-wider text-cyan-300">SNAPSHOT → OVERRIDE → ATURAN AKTIF</span>
                                </div>
                                <select id="sistem-pertandingan" disabled class="w-full bg-cardbg border border-bordergray rounded-lg px-4 py-2.5 text-sm text-white opacity-90 cursor-not-allowed">
                                    <option value="gugur" <?= ($active_system_db === 'gugur') ? 'selected' : ''; ?>>Sistem Gugur Tunggal (Single Elimination)</option>
                                    <option value="double_elim" <?= ($active_system_db === 'double_elim') ? 'selected' : ''; ?>>Sistem Gugur Ganda (Double Elimination Pro 8-Team)</option>                                    <?php if ($is_randori): ?>
                                        <option value="half_competition" <?= ($active_system_db === 'half_competition') ? 'selected' : ''; ?>>1/2 Kompetisi (khusus 3 peserta)</option>
                                    <?php endif; ?>
                                    <?php if (!$is_randori): ?>
                                        <option value="final_langsung" <?= ($active_system_db === 'final_langsung') ? 'selected' : ''; ?>>Sistem Final Langsung (1x Main)</option>
                                        <option value="dua_kali" <?= ($active_system_db === 'dua_kali') ? 'selected' : ''; ?>>Sistem 2 Kali Main (Akumulasi)</option>
                                        <option value="pool" <?= ($active_system_db === 'pool') ? 'selected' : ''; ?>>Sistem Pool (Penyisihan Otomatis)</option>
                                    <?php endif; ?>
                                </select>
                                <p class="mt-2 text-[10px] leading-relaxed text-slate-500">Sistem tidak dipilih dari halaman Drawing. Ubah default melalui Pengaturan Pertandingan Aktif atau gunakan Override Khusus Kelas di Manajemen Kelas sebelum drawing dimulai.</p>
                            </div>
                        </div>

                        <div id="drawing-canvas" class="bg-inputbg border border-bordergray rounded-xl p-3 sm:p-6 min-h-[420px] relative shadow-inner overflow-x-auto">
                            <div class="flex flex-col items-center justify-center h-full min-h-[380px]">
                                <div class="text-5xl mb-4 opacity-20">🥋</div>
                                <p class="text-gray-400 text-sm font-medium text-center">Bagan belum terbentuk.<br>Klik tombol pengundian di panel kiri untuk mulai mengacak.</p>
                            </div>
                        </div>
                        
                        <div id="action-save" class="hidden flex justify-end mt-2"></div>

                    </div>
                </div>
            </div>
        </div>
    </main>

    <script>
        function toggleSidebar() {
            const sidebar = document.getElementById('app-sidebar');
            const backdrop = document.getElementById('sidebar-backdrop');
            
            if (sidebar.classList.contains('-translate-x-full')) {
                sidebar.classList.remove('-translate-x-full');
                backdrop.classList.remove('hidden');
            } else {
                sidebar.classList.add('-translate-x-full');
                backdrop.classList.add('hidden');
            }
        }

        const pesertaData = <?= json_encode($peserta_lolos, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        const dbSavedRows = <?= json_encode($saved_rows, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        const dbActiveSystem = <?= json_encode($active_system_db, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        const dbScores = <?= json_encode($saved_scores, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        const dbEmbuScores = <?= json_encode($saved_embu_scores, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        const dbEmbuOutcomes = <?= json_encode($saved_embu_outcomes, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        const dbRandoriOutcomes = <?= json_encode($saved_randori_outcomes, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        const dbRandoriDqOutcomes = <?= json_encode($saved_randori_dq_outcomes, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        const normalizeDqName = (value) => String(value || '')
            .replace(/&amp;/g, '&')
            .replace(/\s+/g, ' ')
            .trim()
            .toUpperCase();
        const isRandoriDqParticipantName = (value) => {
            const key = normalizeDqName(value);
            if (!key || !Array.isArray(dbRandoriDqOutcomes)) return false;
            return dbRandoriDqOutcomes.some(r => normalizeDqName(r.nama_atlet || '') === key);
        };
        const dbRundownMatchups = <?= json_encode($saved_rundown_matchups, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;

        const isRandori = <?= $is_randori ? 'true' : 'false'; ?>;
        const isTandoku = <?= $is_tandoku ? 'true' : 'false'; ?>;
        const isBerpasangan = <?= $is_berpasangan ? 'true' : 'false'; ?>;
        const isBeregu = <?= $is_beregu ? 'true' : 'false'; ?>;
        const kelasIdTerpilih = <?= $kelas_id_terpilih; ?>;
        const kategoriNamaAktif = <?= json_encode($kategori_terpilih, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        const isRepairEmbuPutriKyukenshi = String(kategoriNamaAktif || '').trim().toUpperCase() === 'EMBU BERPASANGAN PUTRI KYUKENSHI';
        const jenisLombaAktif = <?= json_encode($jenis_lomba_terpilih, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        const modeNamaAktif = <?= json_encode($is_randori ? 'Randori' : ($is_tandoku ? 'Embu Tandoku' : ($is_berpasangan ? 'Embu Berpasangan' : ($is_beregu ? 'Embu Beregu' : 'Embu Tunggal'))), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        const sudahDiundiDb = <?= $sudah_diundi ? 'true' : 'false'; ?>;
        const aturanPoolAktif = <?= json_encode($aturan_pool_aktif ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
        const configAturanAktif = <?= json_encode($config_aturan_aktif ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
        const drawingRuleBlocked = <?= !empty($drawing_rule_blocked) ? 'true' : 'false' ?>;
        const drawingRuleBlockMessage = <?= json_encode($drawing_rule_block_message ?? '', JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
        const drawingUnlockToken = <?= json_encode($drawing_unlock_token, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        const TOTAL_DRAW_ROUNDS = 3;
        const drawingAuditCountsInitial = <?= json_encode($drawing_audit_counts, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
        const drawingAuditRowsInitial = <?= json_encode($drawing_audit_rows, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
        const drawingFinalPayloads = <?= json_encode($drawing_final_payloads, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
        const drawingHasStartedDb = <?= $drawing_has_started ? 'true' : 'false' ?>;
        const drawingStartedSystem = <?= json_encode($drawing_started_system, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
        const drawingProtocolStatusDb = <?= json_encode($drawing_protocol_status, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
        const drawingProtocolRunIdDb = <?= json_encode($drawing_protocol_run_id, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
        let drawingAuditCounts = { main: 0, pool: 0, game1: 0, game2: 0, ...drawingAuditCountsInitial };
        let drawingProtocolBusy = false;
        
        let savedGame1 = null;
        let savedGame2 = null;
        let savedPools = {};
        // Alias legacy A/B dipertahankan sementara agar fungsi lama/riwayat audit tetap kompatibel.
        let savedPoolA = null;
        let savedPoolB = null;
        let payloadDrawingSaatIni = [];

        // Sinkronisasi rundown selalu mengikuti hasil perhitungan bagan, bukan regenerate generik.
        // manajemen_jadwal tetap dipanggil untuk kompatibilitas/creation, lalu hasil akhirnya
        // dikoreksi langsung dari mapping G-x yang sedang tampil di bagan.
        async function syncRundownFromBagan(matchups) {
            if (!Array.isArray(matchups) || matchups.length === 0 || !sudahDiundiDb) return;

            // PENTING: jangan kirim lagi ke manajemen_jadwal.php di sini.
            // Handler generik tersebut dapat membangun ulang jalur lama dan menimpa
            // mapping Double Elimination Cross (contoh G-9/G-10) sesaat setelah skor berubah.
            // Drawing ini sendiri adalah sumber kebenaran untuk pasangan G-x.
            try {
                const res = await fetch(`drawing_bagan.php?action=sync_rundown_from_bagan&kelas_id=${encodeURIComponent(kelasIdTerpilih)}`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        kelas_id: kelasIdTerpilih,
                        matchups: matchups
                    }),
                    cache: 'no-store',
                    credentials: 'same-origin'
                });
                if (!res.ok) throw new Error('HTTP ' + res.status);
                const result = await res.json();
                if (result.status !== 'success') {
                    console.warn('Koreksi rundown dari bagan gagal:', result.message || result);
                }
            } catch (err) {
                console.warn('Koreksi authoritative rundown gagal:', err);
            }
        }

        const drawingChannel = new BroadcastChannel('kempo_drawing_sync_channel');
        let drawingScoreSignature = <?= json_encode($score_signature, JSON_UNESCAPED_SLASHES) ?>;
        let drawingReloadPending = false;
        let drawingScoreApiCheckedOnce = false;

        function reloadDrawingForNewScore(source = 'database') {
            if (drawingReloadPending) return;
            drawingReloadPending = true;
            console.info('Skor pertandingan berubah (' + source + '). Memuat ulang bagan...');
            setTimeout(() => window.location.reload(), 250);
        }

        // Refresh instan bila input_penilaian.php berada pada browser/origin yang sama.
        drawingChannel.addEventListener('message', (event) => {
            const data = event.data || {};
            if (data.type !== 'SCORE_UPDATED') return;
            const kelasPesan = Number(data.kelas_id || 0);
            if (kelasPesan === 0 || kelasPesan === Number(kelasIdTerpilih)) {
                reloadDrawingForNewScore('broadcast');
            }
        });

        // Fallback lintas perangkat: endpoint kecil + polling non-overlap.
        // BroadcastChannel tetap memberi update instan pada browser/origin yang sama.
        let drawingScoreCheckTimer = null;
        let drawingScoreCheckBusy = false;

        function scheduleDrawingScoreCheck(delay = null) {
            if (drawingReloadPending) return;
            if (drawingScoreCheckTimer) clearTimeout(drawingScoreCheckTimer);
            const nextDelay = delay !== null ? delay : (document.hidden ? 8000 : 2500);
            drawingScoreCheckTimer = setTimeout(checkDrawingScoreUpdate, nextDelay);
        }

        async function checkDrawingScoreUpdate() {
            if (drawingReloadPending) return;
            if (document.hidden) {
                scheduleDrawingScoreCheck(8000);
                return;
            }
            if (drawingScoreCheckBusy) {
                scheduleDrawingScoreCheck(2500);
                return;
            }

            drawingScoreCheckBusy = true;
            try {
                const url = `api_drawing_realtime.php?action=score_version&kelas_id=${encodeURIComponent(kelasIdTerpilih)}&_=${Date.now()}`;
                const response = await fetch(url, { cache: 'no-store', credentials: 'same-origin' });
                if (!response.ok) return;
                const data = await response.json();
                if (data.status === 'success' && data.signature) {
                    // V31 ANTI REFRESH LOOP:
                    // Pada polling pertama, bila server masih memakai api_drawing_realtime
                    // versi lama dengan formula signature berbeda, jadikan signature API
                    // sebagai baseline TANPA reload. Poll berikutnya baru dianggap perubahan.
                    if (!drawingScoreApiCheckedOnce) {
                        drawingScoreApiCheckedOnce = true;
                        if (drawingScoreSignature && data.signature !== drawingScoreSignature) {
                            console.warn('Baseline signature Drawing berbeda dengan API; baseline diselaraskan tanpa reload.');
                            drawingScoreSignature = data.signature;
                            return;
                        }
                    }
                    if (drawingScoreSignature && data.signature !== drawingScoreSignature) {
                        reloadDrawingForNewScore('database');
                        return;
                    }
                    drawingScoreSignature = data.signature;
                }
            } catch (err) {
                // Gangguan jaringan sementara tidak boleh mengganggu fungsi utama drawing.
            } finally {
                drawingScoreCheckBusy = false;
                if (!drawingReloadPending) scheduleDrawingScoreCheck();
            }
        }

        document.addEventListener('visibilitychange', () => {
            scheduleDrawingScoreCheck(document.hidden ? 8000 : 300);
        });
        scheduleDrawingScoreCheck(2500);

        let livePesertaHtmlOverride = '';
        let liveListTitle = 'DAFTAR PESERTA / MENUNGGU DRAWING';
        let livePersistTimer = null;
        let livePersistBusy = false;
        let livePersistPending = null;

        function participantLiveText(p) {
            if (!p) return '-';
            if (isBerpasangan) {
                return `${escapeHtmlDetail(p.nama || '-')} &amp; ${escapeHtmlDetail(p.nama_atlet_2 || '-')}`;
            }
            if (isBeregu) return `Kontingen: ${escapeHtmlDetail(p.nama || '-')}`;
            return escapeHtmlDetail(p.nama || '-');
        }

        function participantLiveSubtext(p) {
            if (!p || isBeregu) return '';
            const dojo = String(p.dojo || '').trim();
            return dojo && dojo !== '-' ? escapeHtmlDetail(dojo) : '';
        }

        function buildLiveSimpleListHtml(dataPeserta, prefix = '') {
            if (!Array.isArray(dataPeserta) || dataPeserta.length === 0) {
                return '<p class="text-gray-500 italic text-xs">Belum ada peserta.</p>';
            }
            return dataPeserta.map((p, index) => `
                <li class="flex items-start gap-3 border-b border-slate-700/70 pb-3 last:border-0 last:pb-0">
                    <span class="font-black text-red-400 w-7 pt-0.5">${index + 1}.</span>
                    <div class="min-w-0 flex-1">
                        ${prefix ? `<div class="text-[9px] font-black uppercase tracking-widest text-blue-400 mb-1">${escapeHtmlDetail(prefix)} ${index + 1}</div>` : ''}
                        <div class="text-white font-bold text-xs leading-relaxed">${participantLiveText(p)}</div>
                        ${participantLiveSubtext(p) ? `<div class="text-[10px] mt-1 uppercase font-bold tracking-wider text-gray-400">${participantLiveSubtext(p)}</div>` : ''}
                    </div>
                    ${isBeregu && p.anggota_regu ? `<details class="ml-2 shrink-0"><summary class="participant-detail-btn cursor-pointer">Detail</summary><div class="mt-2 max-w-[240px] text-[10px] leading-relaxed text-gray-300">${formatAnggotaReguListHtml(p.anggota_regu)}</div></details>` : ''}
                </li>
            `).join('');
        }

        function getBracketVisualSlots(dataPeserta, sistem) {
            const peserta = Array.isArray(dataPeserta) ? [...dataPeserta] : [];
            const slots = [];

            if (sistem === 'double_elim') {
                while (peserta.length < 8) peserta.push({ nama: 'BYE', bye: true, dojo: '' });
                // Nomor undian = nomor slot standar bagan 8 peserta.
                // Pasangan Round 1: 1-8, 4-5, 3-6, 2-7.
                // Ini hanya memperjelas tampilan; jalur Double Elimination tidak diubah.
                const map = [
                    [1, 'MERAH', peserta[0], 1], [1, 'PUTIH', peserta[7], 8],
                    [2, 'MERAH', peserta[3], 4], [2, 'PUTIH', peserta[4], 5],
                    [3, 'MERAH', peserta[2], 3], [3, 'PUTIH', peserta[5], 6],
                    [4, 'MERAH', peserta[1], 2], [4, 'PUTIH', peserta[6], 7]
                ];
                map.forEach(([game, corner, p, undian]) => slots.push({ game, corner, participant: p, undian }));
                return slots;
            }

            if (sistem === 'gugur' || isRandori) {
                const jumlahPeserta = peserta.length;
                const baganSize = Math.pow(2, Math.ceil(Math.log2(Math.max(2, jumlahPeserta))));
                const jumlahMatch = baganSize / 2;
                const matches = Array.from({ length: jumlahMatch }, () => ({ p1: null, p2: null }));
                let pIndex = 0;
                for (let i = 0; i < jumlahMatch && pIndex < peserta.length; i++) matches[i].p1 = peserta[pIndex++];
                for (let i = 0; i < jumlahMatch && pIndex < peserta.length; i++) matches[i].p2 = peserta[pIndex++];
                for (let i = 0; i < jumlahMatch; i++) {
                    if (!matches[i].p1 && matches[i].p2) matches[i].p1 = { nama: 'BYE', bye: true, dojo: '' };
                    else if (matches[i].p1 && !matches[i].p2) matches[i].p2 = { nama: 'BYE', bye: true, dojo: '' };
                    slots.push({ game: i + 1, corner: 'MERAH', participant: matches[i].p1 });
                    slots.push({ game: i + 1, corner: 'PUTIH', participant: matches[i].p2 });
                }
                return slots;
            }

            return peserta.map((p, index) => ({ game: index + 1, corner: '', participant: p }));
        }

        function buildLiveBracketOrderHtml(dataPeserta, sistem) {
            const slots = getBracketVisualSlots(dataPeserta, sistem);

            // Untuk Double Elimination, daftar Live disusun menurut NOMOR UNDIAN,
            // bukan urutan visual G. Dengan demikian kontingen dapat langsung melihat:
            // No. undian -> masuk ke G berapa / pita apa.
            if (sistem === 'double_elim') {
                const pesertaSlots = slots
                    .filter(slot => {
                        const p = slot.participant;
                        return p && !p.bye && String(p.nama || '').toUpperCase() !== 'BYE';
                    })
                    .sort((a, b) => Number(a.undian || 999) - Number(b.undian || 999));

                const byeSlots = slots.filter(slot => {
                    const p = slot.participant;
                    return !p || p.bye || String(p.nama || '').toUpperCase() === 'BYE';
                });

                const pesertaHtml = pesertaSlots.map(slot => {
                    const p = slot.participant;
                    return `
                        <li class="flex items-start gap-3 border-b border-slate-700/70 pb-3 last:border-0 last:pb-0">
                            <span class="font-black text-red-400 w-7 pt-0.5">${slot.undian}.</span>
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="text-[9px] font-black uppercase tracking-widest text-amber-400">NO. UNDIAN ${slot.undian}</span>
                                    <span class="text-[9px] font-black uppercase tracking-widest ${slot.corner === 'MERAH' ? 'text-red-400' : 'text-blue-400'}">→ G-${slot.game} • PITA ${slot.corner}</span>
                                </div>
                                <div class="mt-1 text-white font-bold text-xs leading-relaxed">${participantLiveText(p)}</div>
                                ${participantLiveSubtext(p) ? `<div class="text-[10px] mt-1 uppercase font-bold tracking-wider text-gray-400">${participantLiveSubtext(p)}</div>` : ''}
                            </div>
                        </li>`;
                }).join('');

                const byeHtml = byeSlots.length ? `
                    <li class="mt-2 rounded-lg border border-slate-800 bg-slate-950/40 px-3 py-2.5">
                        <div class="text-[9px] font-black uppercase tracking-widest text-slate-500 mb-1">SLOT BYE PADA BAGAN</div>
                        <div class="text-[10px] text-slate-400 leading-relaxed">${byeSlots.map(slot => `No. ${slot.undian} → G-${slot.game} Pita ${slot.corner}`).join(' • ')}</div>
                    </li>` : '';

                return pesertaHtml + byeHtml;
            }

            let urutAtlet = 0;
            return slots.map(slot => {
                const p = slot.participant;
                const isBye = !p || p.bye || String(p.nama || '').toUpperCase() === 'BYE';
                if (isBye) {
                    return `
                        <li class="flex items-center gap-3 border-b border-slate-800 pb-2.5 last:border-0 last:pb-0 opacity-55">
                            <span class="w-7 text-center text-[10px] font-black text-slate-500">—</span>
                            <div class="min-w-0 flex-1">
                                <div class="text-[9px] font-black uppercase tracking-widest text-slate-500">G-${slot.game} • ${slot.corner}</div>
                                <div class="text-xs font-bold italic text-slate-500">BYE</div>
                            </div>
                        </li>`;
                }
                urutAtlet++;
                return `
                    <li class="flex items-start gap-3 border-b border-slate-700/70 pb-3 last:border-0 last:pb-0">
                        <span class="font-black text-red-400 w-7 pt-0.5">${urutAtlet}.</span>
                        <div class="min-w-0 flex-1">
                            <div class="text-[9px] font-black uppercase tracking-widest ${slot.corner === 'MERAH' ? 'text-red-400' : 'text-blue-400'}">G-${slot.game} • PITA ${slot.corner}</div>
                            <div class="mt-1 text-white font-bold text-xs leading-relaxed">${participantLiveText(p)}</div>
                            ${participantLiveSubtext(p) ? `<div class="text-[10px] mt-1 uppercase font-bold tracking-wider text-gray-400">${participantLiveSubtext(p)}</div>` : ''}
                        </div>
                    </li>`;
            }).join('');
        }

        function setLiveOrderForDrawing(dataPeserta, sistem, label = '') {
            if (sistem === 'double_elim' || sistem === 'gugur' || isRandori) {
                livePesertaHtmlOverride = buildLiveBracketOrderHtml(dataPeserta, sistem);
                liveListTitle = sistem === 'double_elim' ? 'HASIL UNDIAN & POSISI BAGAN' : 'URUTAN MASUK BAGAN — SESUAI POSISI G';
            } else {
                livePesertaHtmlOverride = buildLiveSimpleListHtml(dataPeserta, label);
                liveListTitle = label ? `URUTAN HASIL DRAWING — ${label}` : 'URUTAN HASIL DRAWING';
            }
        }

        async function flushLiveStatePersist() {
            if (livePersistBusy || !livePersistPending) return;
            const packet = livePersistPending;
            livePersistPending = null;
            livePersistBusy = true;
            try {
                const response = await fetch(`api_drawing_realtime.php?action=live_state_set&_=${Date.now()}`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    credentials: 'same-origin',
                    cache: 'no-store',
                    body: JSON.stringify(packet)
                });
                if (!response.ok) console.warn('State Live Drawing gagal disimpan ke server.');
            } catch (err) {
                // BroadcastChannel tetap menjadi jalur instan pada browser yang sama.
            } finally {
                livePersistBusy = false;
                if (livePersistPending) {
                    if (livePersistTimer) clearTimeout(livePersistTimer);
                    livePersistTimer = setTimeout(flushLiveStatePersist, 120);
                }
            }
        }

        function persistLiveState(packet) {
            // Hanya state TERBARU yang perlu disimpan. Jika perubahan datang cepat,
            // state lama diganti sebelum request berikutnya untuk mencegah antrean POST.
            livePersistPending = packet;
            if (livePersistTimer) clearTimeout(livePersistTimer);
            livePersistTimer = setTimeout(flushLiveStatePersist, 180);
        }

        function broadcastCurrentState() {
            const pesertaHtml = livePesertaHtmlOverride || document.getElementById('daftar-peserta-awal')?.innerHTML || '<p class="text-gray-500 italic text-xs">Belum ada peserta.</p>';
            const canvasHtml = document.getElementById('drawing-canvas')?.innerHTML || '<div class="text-center text-gray-500">Belum ada bagan.</div>';
            const roundText = getDrawingRoundStatusText();
            const sistemAktif = document.getElementById('sistem-pertandingan')?.value || dbActiveSystem || '';
            const packet = {
                type: 'UPDATE_LIVE',
                kelasId: Number(kelasIdTerpilih || 0),
                kategoriNama: String(kategoriNamaAktif || ''),
                jenisLomba: String(jenisLombaAktif || ''),
                modeNama: String(modeNamaAktif || ''),
                sistem: String(sistemAktif || ''),
                jumlahPeserta: Array.isArray(pesertaData) ? pesertaData.length : 0,
                pesertaHtml: pesertaHtml,
                canvasHtml: canvasHtml,
                roundText: roundText,
                listTitle: String(liveListTitle || ''),
                sentAt: Date.now()
            };
            drawingChannel.postMessage(packet);
            persistLiveState(packet);
        }

        window.addEventListener('DOMContentLoaded', () => {
            const selectSistem = document.getElementById('sistem-pertandingan');
            
            if (sudahDiundiDb && pesertaData.length > 0) {
                selectSistem.value = dbActiveSystem;
                handleSistemChange(false);

                if (dbActiveSystem === 'dua_kali') {
                    let g1Rows = dbSavedRows.filter(r => r.babak === 'GAME_1').sort((a,b) => a.nomor_undian - b.nomor_undian);
                    let g2Rows = dbSavedRows.filter(r => r.babak === 'GAME_2').sort((a,b) => a.nomor_undian - b.nomor_undian);

                    savedGame1 = g1Rows.map(r => pesertaData.find(p => p.id == r.peserta_id)).filter(Boolean);
                    savedGame2 = g2Rows.map(r => pesertaData.find(p => p.id == r.peserta_id)).filter(Boolean);

                    if (savedGame1.length === 0) savedGame1 = [...pesertaData];
                    if (savedGame2.length === 0) savedGame2 = [...pesertaData];

                    const canvas = document.getElementById('drawing-canvas');
                    renderSistemEmbuDuaKali(canvas, savedGame1, savedGame2);
                    tampilkanTombolSimpanDuaKali();
                    toggleDownloadBtn(true);
                } else if (dbActiveSystem === 'pool') {
                    savedPools = {};
                    ['A','B','C','D'].forEach(label => {
                        const rows = dbSavedRows.filter(r => r.babak === `POOL_${label}`).sort((a,b) => a.nomor_undian - b.nomor_undian);
                        const peserta = rows.map(r => pesertaData.find(p => p.id == r.peserta_id)).filter(Boolean);
                        if (peserta.length) savedPools[label] = peserta;
                    });
                    if (Object.keys(savedPools).length === 0) {
                        savedPools = bagiPesertaKePool(pesertaData, jumlahPoolAktif());
                    }
                    savedPoolA = savedPools.A || null;
                    savedPoolB = savedPools.B || null;

                    const canvas = document.getElementById('drawing-canvas');
                    renderSistemEmbuPool(canvas, savedPools);
                    tampilkanTombolSimpanPool();
                    toggleDownloadBtn(true);
                } else if (dbActiveSystem === 'double_elim') {
                    payloadDrawingSaatIni = pesertaData.map((p, index) => ({
                        id: p.id,
                        nomor_undian: p.nomor_undian || (index + 1),
                        babak: 'DOUBLE_ELIM'
                    }));
                    const canvas = document.getElementById('drawing-canvas');
                    setLiveOrderForDrawing(pesertaData, 'double_elim');
                    if (v60RandoriMultiPool()) {
                        savedPools = bagiPesertaKePool(pesertaData, v60RandoriPoolCount());
                        savedPoolA = savedPools.A || null;
                        savedPoolB = savedPools.B || null;
                        renderRandoriPoolEngine(savedPools, canvas, dbActiveSystem);
                    } else {
                        renderDoubleElimination(pesertaData, canvas);
                    }
                    tampilkanTombolSimpan();
                    toggleDownloadBtn(true);
                } else {
                    payloadDrawingSaatIni = pesertaData.map((p, index) => ({
                        id: p.id,
                        nomor_undian: p.nomor_undian || (index + 1),
                        babak: (dbActiveSystem === 'gugur') ? 'GUGUR' : 'FINAL_LANGSUNG'
                    }));
                    setLiveOrderForDrawing(pesertaData, dbActiveSystem);
                    renderBaganOtomatis(pesertaData, true);
                    toggleDownloadBtn(true);
                }
            } else {
                selectSistem.value = drawingStartedSystem || dbActiveSystem;
                handleSistemChange(!drawingHasStartedDb);
                restoreFinalAuditIfNeeded();
                toggleDownloadBtn(drawingHasStartedDb);
            }
            if (sudahDiundiDb) {
                const actionSave = document.getElementById('action-save');
                if (actionSave) actionSave.classList.add('hidden');
            }
            buildDrawingButtons();
            updateDrawingProtocolUI();
            broadcastCurrentState();
        });

        function toggleDownloadBtn(show) {
            const btns = document.querySelectorAll('.id-download-btn');
            btns.forEach(b => {
                if (show) b.classList.remove('hidden');
                else b.classList.add('hidden');
            });
        }

        function ukurAreaCetakA4Landscape() {
            // Menggunakan satuan mm asli agar ukuran mengikuti DPI/browser pengguna.
            const probe = document.createElement('div');
            probe.style.cssText = [
                'position:fixed',
                'left:-10000px',
                'top:-10000px',
                'width:281mm',   // 297mm - margin 8mm kiri - 8mm kanan
                'height:194mm',  // 210mm - margin 8mm atas - 8mm bawah
                'visibility:hidden',
                'pointer-events:none'
            ].join(';');
            document.body.appendChild(probe);
            const rect = probe.getBoundingClientRect();
            probe.remove();
            return { width: rect.width || 1062, height: rect.height || 733 };
        }

        function siapkanCetakBaganResponsif() {
            const area = ukurAreaCetakA4Landscape();
            const maxWidth = Math.max(1, area.width - 18);
            // Sisakan ruang untuk judul section dan toleransi header/footer browser.
            const maxHeight = Math.max(1, area.height - 58);

            document.querySelectorAll('#drawing-canvas .bracket-container').forEach((container) => {
                // Ukuran scroll tidak terpengaruh transform, sehingga aman untuk menghitung ukuran alami.
                container.style.setProperty('--print-zoom', '1');
                const naturalWidth = Math.max(1, container.scrollWidth);
                const naturalHeight = Math.max(1, container.scrollHeight);

                let scale = Math.min(1, maxWidth / naturalWidth, maxHeight / naturalHeight);
                if (!Number.isFinite(scale) || scale <= 0) scale = 1;
                // Jangan membatasi scale minimum secara agresif: prioritas utama adalah bagan TIDAK TERPOTONG.
                scale = Math.max(0.05, Math.min(1, scale));

                container.style.setProperty('--print-zoom', scale.toFixed(4));
                container.dataset.printZoom = scale.toFixed(4);
            });
        }

        function bersihkanCetakBaganResponsif() {
            // Variabel hanya dipakai di @media print, jadi aman dipertahankan.
            // Dataset dibersihkan agar DOM admin tetap rapi setelah dialog print ditutup.
            document.querySelectorAll('#drawing-canvas .bracket-container').forEach((container) => {
                delete container.dataset.printZoom;
            });
        }

        function cetakBagan() {
            siapkanCetakBaganResponsif();
            // Beri browser satu frame untuk menerapkan nilai zoom sebelum membuka Print / Save as PDF.
            requestAnimationFrame(() => {
                requestAnimationFrame(() => window.print());
            });
        }

        window.addEventListener('beforeprint', siapkanCetakBaganResponsif);
        window.addEventListener('afterprint', bersihkanCetakBaganResponsif);

        function bukaTabLiveDrawing() {
            const kategoriNama = escapeHtmlDetail(<?= json_encode($kategori_terpilih, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>);
            const jenisLomba = escapeHtmlDetail(<?= json_encode($jenis_lomba_terpilih, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>);
            const liveStateEndpoint = new URL('api_drawing_realtime.php', window.location.href).href;
            
            let tab = window.open('', '_blank');
            tab.document.write(`
                <!DOCTYPE html>
                <html lang="id">
                <head>
                    <meta charset="UTF-8">
                    <title>Live Drawing Monitor - ${kategoriNama}</title>
                    <script src="https://cdn.tailwindcss.com"><\/script>
                    <style>
                        ${document.querySelector('style').innerHTML}
                        html, body {
                            margin: 0 !important;
                            width: 100% !important;
                            min-height: 100% !important;
                            overflow-x: hidden !important;
                            background: #070b14 !important;
                            color: #f1f5f9 !important;
                        }
                        body { padding: 0 !important; }
                        .live-root {
                            width: 100% !important;
                            max-width: none !important;
                            margin: 0 !important;
                            padding: 12px !important;
                            box-sizing: border-box;
                        }
                        .live-header {
                            padding: 12px 14px !important;
                            margin: 0 !important;
                        }
                        .live-monitor-shell {
                            display: flex;
                            flex-direction: column;
                            gap: 12px;
                            min-width: 0;
                        }
                        .live-participant-panel {
                            background: #090e18;
                            border: 1px solid #263448;
                            border-radius: 12px;
                            padding: 10px;
                            overflow: visible;
                        }
                        #live-peserta-awal {
                            display: grid !important;
                            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
                            gap: 8px !important;
                            margin: 0 !important;
                            padding: 0 !important;
                            list-style: none !important;
                        }
                        #live-peserta-awal > li {
                            min-width: 0 !important;
                            margin: 0 !important;
                            padding: 9px 10px !important;
                            border: 1px solid #263448 !important;
                            border-radius: 9px !important;
                            background: rgba(15, 23, 42, 0.70) !important;
                        }
                        #live-peserta-awal > li.opacity-55 {
                            opacity: .68 !important;
                        }
                        .live-bracket-head {
                            display: flex;
                            align-items: center;
                            justify-content: space-between;
                            gap: 10px;
                            flex-wrap: wrap;
                        }
                        #live-fit-indicator {
                            border: 1px solid #334155;
                            border-radius: 999px;
                            padding: 4px 8px;
                            color: #94a3b8;
                            font-size: 9px;
                            line-height: 1;
                            font-weight: 900;
                            letter-spacing: .08em;
                            text-transform: uppercase;
                            white-space: nowrap;
                        }
                        #live-canvas {
                            width: 100% !important;
                            min-width: 0 !important;
                            min-height: 0 !important;
                            padding: 10px !important;
                            box-sizing: border-box;
                            overflow: hidden !important;
                            background: #090e18 !important;
                        }
                        #live-scale-stage {
                            position: relative;
                            width: 100%;
                            min-height: 120px;
                            overflow: hidden;
                        }
                        #live-scale-content {
                            position: absolute;
                            left: 0;
                            top: 0;
                            width: max-content;
                            max-width: none !important;
                            transform-origin: top left;
                            will-change: transform;
                        }
                        #live-scale-content .bracket-page {
                            width: max-content !important;
                            min-width: max-content !important;
                            max-width: none !important;
                        }
                        #live-scale-content .bracket-container,
                        #live-scale-content .classic-bracket-container,
                        #live-scale-content .losers-container {
                            overflow: visible !important;
                            max-width: none !important;
                        }
                        #live-scale-content .classic-bracket {
                            min-width: max-content !important;
                            width: max-content !important;
                        }
                        #live-scale-content .participant-detail-btn {
                            display: none !important;
                        }
                        #live-scale-content .bracket-section {
                            break-inside: avoid;
                        }
                        @media (min-width: 1500px) {
                            .live-root { padding: 14px 18px !important; }
                            #live-peserta-awal { grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); }
                        }
                        @media (max-width: 900px) {
                            .live-root { padding: 8px !important; }
                            .live-header { padding: 10px !important; }
                            #live-peserta-awal { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 6px !important; }
                            #live-peserta-awal > li { padding: 7px 8px !important; }
                            #live-canvas { padding: 6px !important; }
                        }
                        @media (max-width: 560px) {
                            #live-peserta-awal { grid-template-columns: 1fr; }
                        }
                    </style>
                </head>
                <body class="bg-[#070b14] text-gray-300 font-sans min-h-screen">
                    <div class="live-root space-y-3">
                        <div class="live-header bg-cardbg border border-bordergray rounded-xl shadow-xl flex flex-col sm:flex-row justify-between items-start sm:items-center bg-[#131d2c] border-slate-700 gap-3">
                            <div>
                                <span class="text-[10px] text-red-500 font-black uppercase tracking-widest bg-red-950/40 px-2.5 py-1 rounded-full border border-red-900/50">LIVE DRAWING MONITOR</span>
                                <h1 class="text-lg font-extrabold text-white mt-1">Kategori: <span id="live-kategori-name" class="text-kempo_red">${kategoriNama}</span></h1>
                                <p class="text-xs text-gray-400">Jenis Lomba: <span id="live-jenis-lomba" class="text-white font-bold uppercase">${jenisLomba}</span> <span id="live-mode-name" class="ml-2 text-slate-500 font-bold uppercase"></span></p>
                                <p id="live-drawing-round" class="mt-2 inline-flex rounded-lg border border-blue-700/60 bg-blue-950/60 px-2.5 py-1 text-[10px] font-black uppercase tracking-widest text-blue-300">MENUNGGU DRAWING</p>
                            </div>
                            <div class="flex gap-2">
                                <button onclick="window.print()" class="bg-slate-700 hover:bg-slate-600 text-white text-xs font-bold py-2 px-3 rounded-lg shadow">🖨️ Cetak</button>
                                <button onclick="window.close()" class="bg-red-600 hover:bg-red-700 text-white text-xs font-bold py-2 px-3 rounded-lg shadow">Tutup</button>
                            </div>
                        </div>
                        
                        <div class="live-monitor-shell">
                            <section class="min-w-0">
                                <h3 id="live-list-title" class="mb-2 text-xs font-bold text-gray-400 uppercase tracking-wider">Daftar Peserta / Menunggu Drawing</h3>
                                <div class="live-participant-panel shadow-inner">
                                    <ul id="live-peserta-awal" class="text-sm">
                                        <li class="text-gray-500 italic text-xs">Menunggu data peserta dari admin...</li>
                                    </ul>
                                </div>
                            </section>
                            <section class="min-w-0 flex flex-col gap-2">
                                <div class="live-bracket-head">
                                    <h3 class="text-xs font-bold text-gray-400 uppercase tracking-wider">Bagan / Hasil Drawing</h3>
                                    <span id="live-fit-indicator">Auto Fit</span>
                                </div>
                                <div id="live-canvas" class="bg-inputbg border border-bordergray rounded-xl relative shadow-inner">
                                    <div id="live-scale-stage">
                                        <div id="live-scale-content">
                                            <div class="flex flex-col items-center justify-center min-h-[220px] text-center p-8">
                                                <div class="text-4xl mb-3 opacity-20">⏳</div>
                                                <p class="text-gray-400 text-xs font-medium">Belum ada proses drawing yang dilakukan oleh Admin...</p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </section>
                        </div>
                    </div>
                   <script>
    const channel = new BroadcastChannel('kempo_drawing_sync_channel');
    const liveStateEndpoint = ${JSON.stringify(liveStateEndpoint)};
    let latestLivePacketAt = 0;
    // B2.1: cache visual packet terakhir. Polling server tetap berjalan sebagai fallback,
    // tetapi DOM hanya dirender ulang bila isi visual benar-benar berubah.
    // Ini mencegah Live Drawing berkedip setiap polling 2,5 detik.
    let lastLiveRenderState = null;

    function isSameLiveVisualState(data) {
        const next = {
            kategoriNama: String(data.kategoriNama || ''),
            jenisLomba: String(data.jenisLomba || ''),
            modeNama: String(data.modeNama || ''),
            pesertaHtml: typeof data.pesertaHtml === 'string' ? data.pesertaHtml : '',
            canvasHtml: typeof data.canvasHtml === 'string' ? data.canvasHtml : '',
            roundText: String(data.roundText || ''),
            listTitle: String(data.listTitle || '')
        };

        const prev = lastLiveRenderState;
        if (prev &&
            prev.kategoriNama === next.kategoriNama &&
            prev.jenisLomba === next.jenisLomba &&
            prev.modeNama === next.modeNama &&
            prev.pesertaHtml === next.pesertaHtml &&
            prev.canvasHtml === next.canvasHtml &&
            prev.roundText === next.roundText &&
            prev.listTitle === next.listTitle) {
            return true;
        }

        lastLiveRenderState = next;
        return false;
    }
    let liveFitFrame = 0;

    function fitLiveDrawing() {
        const canvas = document.getElementById('live-canvas');
        const stage = document.getElementById('live-scale-stage');
        const content = document.getElementById('live-scale-content');
        const indicator = document.getElementById('live-fit-indicator');
        if (!canvas || !stage || !content) return;

        content.style.transform = 'none';
        content.style.width = 'max-content';
        stage.style.height = 'auto';

        const naturalWidth = Math.max(1, content.scrollWidth, content.getBoundingClientRect().width);
        const naturalHeight = Math.max(1, content.scrollHeight, content.getBoundingClientRect().height);
        const horizontalPadding = 20;
        const availableWidth = Math.max(1, canvas.clientWidth - horizontalPadding);
        let scale = Math.min(1, availableWidth / naturalWidth);
        if (!Number.isFinite(scale) || scale <= 0) scale = 1;

        const scaledWidth = naturalWidth * scale;
        const scaledHeight = naturalHeight * scale;
        const offsetX = Math.max(0, (availableWidth - scaledWidth) / 2);

        content.style.transform = 'translateX(' + Math.round(offsetX) + 'px) scale(' + scale.toFixed(4) + ')';
        stage.style.height = Math.max(120, Math.ceil(scaledHeight)) + 'px';

        if (indicator) {
            const pct = Math.round(scale * 100);
            indicator.textContent = pct >= 99 ? 'Tampilan Penuh' : ('Auto Fit ' + pct + '%');
        }
    }

    function scheduleFitLiveDrawing() {
        if (liveFitFrame) cancelAnimationFrame(liveFitFrame);
        liveFitFrame = requestAnimationFrame(() => {
            liveFitFrame = requestAnimationFrame(() => {
                fitLiveDrawing();
                liveFitFrame = 0;
            });
        });
    }

    window.addEventListener('resize', scheduleFitLiveDrawing, { passive: true });

    function applyLivePacket(data) {
        data = data || {};
        if (data.type !== 'UPDATE_LIVE') return;

        const packetAt = Number(data.sentAt || Date.now());
        if (packetAt < latestLivePacketAt) return;
        latestLivePacketAt = Math.max(latestLivePacketAt, packetAt);

        // Jangan sentuh innerHTML kalau paket polling membawa visual yang sama.
        // Replacing innerHTML berulang membuat browser membongkar/membangun ulang bagan
        // dan terlihat seperti reload/refresh walaupun halaman sebenarnya tidak reload.
        if (isSameLiveVisualState(data)) return;

        const kategoriEl = document.getElementById('live-kategori-name');
        const jenisEl = document.getElementById('live-jenis-lomba');
        const modeEl = document.getElementById('live-mode-name');
        const pesertaEl = document.getElementById('live-peserta-awal');
        const canvasEl = document.getElementById('live-canvas');
        const roundEl = document.getElementById('live-drawing-round');
        const listTitleEl = document.getElementById('live-list-title');

        if (kategoriEl) kategoriEl.textContent = data.kategoriNama || '-';
        if (jenisEl) jenisEl.textContent = data.jenisLomba || '-';
        if (modeEl) modeEl.textContent = data.modeNama ? ('• ' + data.modeNama) : '';
        if (pesertaEl && typeof data.pesertaHtml === 'string') pesertaEl.innerHTML = data.pesertaHtml;
        if (canvasEl && typeof data.canvasHtml === 'string') {
            canvasEl.innerHTML = '<div id="live-scale-stage"><div id="live-scale-content">' + data.canvasHtml + '</div></div>';
        }
        if (roundEl) roundEl.textContent = data.roundText || 'MENUNGGU DRAWING';
        if (listTitleEl) listTitleEl.textContent = data.listTitle || 'DAFTAR PESERTA / MENUNGGU DRAWING';
        if (data.kategoriNama) document.title = 'Live Drawing Monitor - ' + data.kategoriNama;
        scheduleFitLiveDrawing();
    }

    channel.onmessage = (event) => applyLivePacket(event.data || {});

    let livePollTimer = null;
    let livePollBusy = false;

    function scheduleLiveStatePoll(delay = null) {
        if (livePollTimer) clearTimeout(livePollTimer);
        const nextDelay = delay !== null ? delay : (document.hidden ? 8000 : 2500);
        livePollTimer = setTimeout(pullLiveStateFromServer, nextDelay);
    }

    async function pullLiveStateFromServer() {
        if (livePollBusy) {
            scheduleLiveStatePoll();
            return;
        }
        livePollBusy = true;
        try {
            const response = await fetch(liveStateEndpoint + '?action=live_state_get&_=' + Date.now(), {
                method: 'GET',
                credentials: 'include',
                cache: 'no-store'
            });
            if (!response.ok) return;
            const result = await response.json();
            if (result && result.status === 'success' && result.state) {
                applyLivePacket(result.state);
            }
        } catch (err) {
            // BroadcastChannel tetap bekerja bila polling server sementara gagal.
        } finally {
            livePollBusy = false;
            scheduleLiveStatePoll();
        }
    }

    // BroadcastChannel = instan pada browser yang sama. Poll server hanya fallback
    // saat monitor reload/terputus dan dibuat non-overlap agar tidak menumpuk proses PHP.
    document.addEventListener('visibilitychange', () => {
        scheduleLiveStatePoll(document.hidden ? 8000 : 250);
    });
    pullLiveStateFromServer();

    // ---> SALIN DAN TEMPEL DI SINI <---
    const dbScores = <?= json_encode($dbScores, JSON_UNESCAPED_UNICODE); ?>;
<\/script>
</body>
                </html>
            `);
            tab.document.close();

            // Kirim state dua kali singkat untuk menghindari race saat tab Live
            // baru selesai memasang listener BroadcastChannel. Paketnya identik.
            setTimeout(() => broadcastCurrentState(), 180);
            setTimeout(() => broadcastCurrentState(), 650);
        }

        function getDrawingKeyForSystem(sistem, gameKe = null) {
            if (sistem === 'pool') return 'pool';
            if (sistem === 'dua_kali') return gameKe === 2 ? 'game2' : 'game1';
            return 'main';
        }

        function getDrawingRoundStatusText() {
            const sistem = document.getElementById('sistem-pertandingan')?.value || dbActiveSystem || 'gugur';
            if (sudahDiundiDb) return 'HASIL DRAWING RESMI — TERKUNCI';
            if (sistem === 'dua_kali') {
                const g1 = Number(drawingAuditCounts.game1 || 0);
                const g2 = Number(drawingAuditCounts.game2 || 0);
                return `GAME 1 ${g1}/3 • GAME 2 ${g2}/3`;
            }
            const key = getDrawingKeyForSystem(sistem);
            const n = Number(drawingAuditCounts[key] || 0);
            return n >= 3 ? 'DRAWING FINAL 3/3 — MENUNGGU PENYIMPANAN' : `PENGUNDIAN ${n + 1} DARI 3`;
        }

        function nextDrawingButtonLabel(roundDone) {
            const next = Number(roundDone || 0) + 1;
            if (next <= 1) return '🎲 MULAI DRAWING 1/3';
            if (next === 2) return '🎲 LANJUT DRAWING 2/3';
            if (next === 3) return '🎲 DRAWING FINAL 3/3';
            return '🔒 DRAWING SELESAI — HASIL TERKUNCI';
        }

        function updateDrawingProtocolUI() {
            const sistem = document.getElementById('sistem-pertandingan')?.value || dbActiveSystem || 'gugur';
            const badge = document.getElementById('drawing-round-badge');
            const hashInfo = document.getElementById('drawing-hash-info');
            const selectSistem = document.getElementById('sistem-pertandingan');
            const anyStarted = Object.values(drawingAuditCounts).some(v => Number(v || 0) > 0);

            if (selectSistem) selectSistem.disabled = true;

            if (badge) {
                if (sudahDiundiDb) {
                    badge.textContent = '🔒 FINAL';
                    badge.className = 'shrink-0 rounded-lg border border-emerald-700/60 bg-emerald-950 px-2.5 py-1.5 text-xs font-black text-emerald-300';
                } else if (sistem === 'dua_kali') {
                    badge.textContent = `G1 ${drawingAuditCounts.game1 || 0}/3 • G2 ${drawingAuditCounts.game2 || 0}/3`;
                } else {
                    const key = getDrawingKeyForSystem(sistem);
                    badge.textContent = `${drawingAuditCounts[key] || 0}/3`;
                }
            }

            if (hashInfo) {
                const last = [...drawingAuditRowsInitial].reverse().find(r => Number(r.round_no) === 3);
                if (last && last.hasil_hash) {
                    hashInfo.classList.remove('hidden');
                    hashInfo.textContent = `Hash final: ${last.hasil_hash}`;
                }
            }
        }

        function mapAuditOrderToPeserta(rows) {
            // V60: audit Randori multi-pool menyimpan object agar pool A-D ikut diaudit,
            // sementara urutan global tetap menjadi sumber deterministik untuk penyimpanan legacy.
            if (!Array.isArray(rows) && rows && rows.type === 'randori_pool_v60') {
                rows = Array.isArray(rows.global_order) ? rows.global_order : [];
            }
            if (!Array.isArray(rows)) return [];
            return rows.map(r => pesertaData.find(p => String(p.id) === String(r.id))).filter(Boolean);
        }

        function restoreFinalAuditIfNeeded() {
            if (sudahDiundiDb || !drawingHasStartedDb) return;
            const sistem = document.getElementById('sistem-pertandingan')?.value || drawingStartedSystem || dbActiveSystem;
            const canvas = document.getElementById('drawing-canvas');
            let restoredFinal = false;

            if (sistem === 'dua_kali') {
                if (drawingFinalPayloads.game1) savedGame1 = mapAuditOrderToPeserta(drawingFinalPayloads.game1);
                if (drawingFinalPayloads.game2) savedGame2 = mapAuditOrderToPeserta(drawingFinalPayloads.game2);
                if (savedGame1 || savedGame2) {
                    if (!savedGame1 || savedGame1.length === 0) savedGame1 = [...pesertaData];
                    if (!savedGame2 || savedGame2.length === 0) savedGame2 = [...pesertaData];
                    renderSistemEmbuDuaKali(canvas, savedGame1, savedGame2);
                    restoredFinal = Number(drawingAuditCounts.game1 || 0) >= 3 && Number(drawingAuditCounts.game2 || 0) >= 3;
                    if (restoredFinal) tampilkanTombolSimpanDuaKali();
                }
            } else if (sistem === 'pool' && drawingFinalPayloads.pool) {
                const poolObj = drawingFinalPayloads.pool || {};
                savedPools = {};
                if (poolObj.pools && typeof poolObj.pools === 'object') {
                    Object.entries(poolObj.pools).forEach(([label, rows]) => {
                        const peserta = mapAuditOrderToPeserta(rows || []);
                        if (peserta.length) savedPools[String(label).replace('POOL_','')] = peserta;
                    });
                } else {
                    // Kompatibilitas audit lama A/B.
                    const a = mapAuditOrderToPeserta(poolObj.poolA || []);
                    const b = mapAuditOrderToPeserta(poolObj.poolB || []);
                    if (a.length) savedPools.A = a;
                    if (b.length) savedPools.B = b;
                }
                savedPoolA = savedPools.A || null;
                savedPoolB = savedPools.B || null;
                if (Object.keys(savedPools).length) {
                    renderSistemEmbuPool(canvas, savedPools);
                    restoredFinal = Number(drawingAuditCounts.pool || 0) >= 3;
                    if (restoredFinal) tampilkanTombolSimpanPool();
                }
            } else if (drawingFinalPayloads.main) {
                const ordered = mapAuditOrderToPeserta(drawingFinalPayloads.main);
                if (ordered.length) {
                    payloadDrawingSaatIni = ordered.map((p, index) => ({
                        id: p.id,
                        nomor_undian: index + 1,
                        babak: (sistem === 'double_elim') ? 'DOUBLE_ELIM' : 'GUGUR'
                    }));
                    updateListUI(ordered, false);
                    setLiveOrderForDrawing(ordered, sistem);
                    renderBaganOtomatis(ordered, true);
                    restoredFinal = Number(drawingAuditCounts.main || 0) >= 3;
                    if (restoredFinal) tampilkanTombolSimpan();
                }
            }

            if (restoredFinal) {
                const action = document.getElementById('action-save');
                const btn = document.getElementById('btn-simpan-db');
                if (action) action.classList.remove('hidden');
                if (btn) {
                    btn.disabled = false;
                    btn.classList.remove('opacity-75', 'cursor-not-allowed');
                    btn.innerHTML = '💾 SIMPAN ULANG HASIL FINAL YANG SUDAH TERKUNCI';
                }
                tampilkanToast('HASIL FINAL DIPULIHKAN', 'Putaran ke-3 sudah tercatat. Sistem tidak mengacak ulang; silakan simpan ulang hasil final jika penyimpanan sebelumnya belum selesai.', 'success');
            }
        }

        async function perbaikiNamaEmbuPutriKyukenshi() {
            if (!sudahDiundiDb || !kelasIdTerpilih || !isRepairEmbuPutriKyukenshi) return;

            const yakin = window.confirm(
                'PERBAIKI NAMA/POSISI KELAS INI?\n\n' +
                'Hanya EMBU BERPASANGAN PUTRI KYUKENSHI yang akan diperbaiki.\n' +
                'Nilai/skor, hasil pertandingan, dan kelas lain TIDAK diubah.\n\n' +
                'Urutan pasangan akan dikembalikan ke drawing acuan yang benar. Lanjutkan?'
            );
            if (!yakin) return;

            const konfirmasi = window.prompt('Untuk memastikan, ketik tepat: PERBAIKI NAMA');
            if (String(konfirmasi || '').trim().toUpperCase() !== 'PERBAIKI NAMA') {
                tampilkanToast('DIBATALKAN', 'Konfirmasi tidak sesuai. Tidak ada data yang diubah.', 'error');
                return;
            }

            const tombol = document.getElementById('btn-repair-embu-putri');
            const teksAwal = tombol ? tombol.innerHTML : '';
            if (tombol) {
                tombol.disabled = true;
                tombol.classList.add('opacity-60','cursor-not-allowed');
                tombol.innerHTML = '⏳ MEMPERBAIKI NAMA...';
            }

            try {
                const response = await fetch(`drawing_bagan.php?action=repair_embu_putri_kyukenshi_names&_=${Date.now()}`, {
                    method: 'POST',
                    headers: {'Content-Type':'application/json'},
                    credentials: 'same-origin',
                    cache: 'no-store',
                    body: JSON.stringify({
                        kelas_id: Number(kelasIdTerpilih),
                        token: String(drawingUnlockToken || ''),
                        confirm: 'PERBAIKI NAMA'
                    })
                });
                const result = await response.json().catch(() => ({}));
                if (!response.ok || result.status !== 'success') throw new Error(result.message || 'Perbaikan gagal.');
                tampilkanToast('NAMA/POSISI DIPERBAIKI', result.message || 'Perbaikan berhasil.', 'success');
                setTimeout(() => {
                    window.location.href = `drawing_bagan.php?kelas_id=${encodeURIComponent(kelasIdTerpilih)}&_=${Date.now()}`;
                }, 650);
            } catch (err) {
                tampilkanToast('GAGAL MEMPERBAIKI', err.message || String(err), 'error');
                if (tombol) {
                    tombol.disabled = false;
                    tombol.classList.remove('opacity-60','cursor-not-allowed');
                    tombol.innerHTML = teksAwal;
                }
            }
        }

        async function bukaKunciDrawing() {
            if (!sudahDiundiDb || !kelasIdTerpilih) return;

            const yakin = window.confirm(
                'BUKA KUNCI DRAWING KELAS INI?\n\n' +
                'Setelah dibuka, status menjadi BELUM DIUNDI dan drawing baru dapat dimulai dari putaran 1/3.\n' +
                'Riwayat audit drawing lama tetap tersimpan.\n\n' +
                'Lanjutkan?'
            );
            if (!yakin) return;

            const konfirmasi = window.prompt('Untuk memastikan, ketik tepat: BUKA KUNCI');
            if (String(konfirmasi || '').trim().toUpperCase() !== 'BUKA KUNCI') {
                tampilkanToast('DIBATALKAN', 'Konfirmasi tidak sesuai. Kunci drawing tidak dibuka.', 'error');
                return;
            }

            const tombol = document.getElementById('btn-buka-kunci-drawing');
            const teksAwal = tombol ? tombol.innerHTML : '';
            if (tombol) {
                tombol.disabled = true;
                tombol.classList.add('opacity-60', 'cursor-not-allowed');
                tombol.innerHTML = '⏳ MEMBUKA KUNCI...';
            }

            try {
                const response = await fetch(`drawing_bagan.php?action=unlock_drawing&_=${Date.now()}`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    credentials: 'same-origin',
                    cache: 'no-store',
                    body: JSON.stringify({
                        kelas_id: Number(kelasIdTerpilih),
                        token: String(drawingUnlockToken || ''),
                        confirm: 'BUKA KUNCI'
                    })
                });
                const result = await response.json().catch(() => ({}));
                if (!response.ok || result.status !== 'success') {
                    throw new Error(result.message || 'Gagal membuka kunci drawing.');
                }

                tampilkanToast('KUNCI DIBUKA', result.message || 'Drawing berhasil dibuka.', 'success');
                setTimeout(() => {
                    window.location.href = `drawing_bagan.php?kelas_id=${encodeURIComponent(kelasIdTerpilih)}&_=${Date.now()}`;
                }, 500);
            } catch (err) {
                tampilkanToast('GAGAL MEMBUKA KUNCI', err.message || String(err), 'error');
                if (tombol) {
                    tombol.disabled = false;
                    tombol.classList.remove('opacity-60', 'cursor-not-allowed');
                    tombol.innerHTML = teksAwal;
                }
            }
        }

        function buildDrawingButtons() {
            const sistem = document.getElementById('sistem-pertandingan').value;
            const containerTombol = document.getElementById('container-tombol-acak');
            const noPeserta = pesertaData.length === 0;

            if (sudahDiundiDb) {
                containerTombol.innerHTML = `
                    <div class="space-y-2">
                        <button type="button" disabled class="w-full bg-slate-800 border border-emerald-800/60 text-emerald-300 text-xs font-extrabold py-3.5 px-4 rounded-xl cursor-not-allowed uppercase tracking-wider">
                            🔒 DRAWING SELESAI — HASIL TERKUNCI
                        </button>
                        ${isRepairEmbuPutriKyukenshi ? `
                        <button id="btn-repair-embu-putri" type="button" onclick="perbaikiNamaEmbuPutriKyukenshi()" class="w-full bg-cyan-700 hover:bg-cyan-600 border border-cyan-400/50 text-white text-xs font-black py-3.5 px-4 rounded-xl uppercase tracking-wider transition-all shadow-lg shadow-cyan-950/20">
                            🛠️ PERBAIKI NAMA/POSISI KELAS INI
                        </button>
                        <p class="text-[9px] leading-relaxed text-cyan-300/70 text-center px-2">Khusus kelas ini: mengembalikan urutan pasangan yang benar tanpa mengubah nilai/skor atau kelas lain.</p>` : ''}
                        <button id="btn-buka-kunci-drawing" type="button" onclick="bukaKunciDrawing()" class="w-full bg-amber-600 hover:bg-amber-500 border border-amber-400/50 text-slate-950 text-xs font-black py-3.5 px-4 rounded-xl uppercase tracking-wider transition-all shadow-lg shadow-amber-950/20">
                            🔓 BUKA KUNCI DRAWING
                        </button>
                        <p class="text-[9px] leading-relaxed text-slate-500 text-center px-2">Audit drawing lama tetap tersimpan. Setelah dibuka, drawing baru dimulai lagi dari putaran 1/3.</p>
                    </div>`;
                updateDrawingProtocolUI();
                return;
            }

            if (drawingRuleBlocked) {
                containerTombol.innerHTML = `
                    <div class="rounded-xl border border-red-800/60 bg-red-950/30 p-3 text-center">
                        <div class="text-[10px] font-black uppercase tracking-wider text-red-300">Drawing Diblokir oleh Rule Engine</div>
                        <div class="mt-1 text-[10px] leading-relaxed text-red-200/80">${escapeHtmlDetail(drawingRuleBlockMessage || 'Aturan pertandingan belum valid.')}</div>
                    </div>`;
                updateDrawingProtocolUI();
                return;
            }

            if (sistem === 'dua_kali') {
                const g1 = Number(drawingAuditCounts.game1 || 0);
                const g2 = Number(drawingAuditCounts.game2 || 0);
                containerTombol.innerHTML = `
                    <button type="button" onclick="lakukanDrawingGame(1)" ${(noPeserta || g1 >= 3 || drawingProtocolBusy) ? 'disabled' : ''} class="w-full bg-kempo_green hover:bg-green-600 disabled:opacity-50 disabled:cursor-not-allowed text-white text-xs font-extrabold py-3 px-4 rounded-xl transition-all shadow-md flex items-center justify-center gap-2 uppercase tracking-wider">
                        ${g1 >= 3 ? '🔒 GAME 1 FINAL — TERKUNCI' : nextDrawingButtonLabel(g1).replace('DRAWING', 'DRAWING GAME 1')}
                    </button>
                    <button type="button" onclick="lakukanDrawingGame(2)" ${(noPeserta || g2 >= 3 || drawingProtocolBusy) ? 'disabled' : ''} class="w-full bg-blue-600 hover:bg-blue-700 disabled:opacity-50 disabled:cursor-not-allowed text-white text-xs font-extrabold py-3 px-4 rounded-xl transition-all shadow-md flex items-center justify-center gap-2 uppercase tracking-wider">
                        ${g2 >= 3 ? '🔒 GAME 2 FINAL — TERKUNCI' : nextDrawingButtonLabel(g2).replace('DRAWING', 'DRAWING GAME 2')}
                    </button>`;
            } else if (sistem === 'pool') {
                const n = Number(drawingAuditCounts.pool || 0);
                containerTombol.innerHTML = `<button type="button" onclick="lakukanDrawingPool()" ${(noPeserta || n >= 3 || drawingProtocolBusy) ? 'disabled' : ''} class="w-full bg-kempo_green hover:bg-green-600 disabled:opacity-50 disabled:cursor-not-allowed text-white text-xs font-extrabold py-3.5 px-4 rounded-xl transition-all shadow-lg shadow-green-900/30 flex items-center justify-center gap-2 uppercase tracking-wider">${n >= 3 ? '🔒 DRAWING FINAL — TERKUNCI' : nextDrawingButtonLabel(n)}</button>`;
            } else {
                const n = Number(drawingAuditCounts.main || 0);
                containerTombol.innerHTML = `<button type="button" onclick="lakukanDrawing()" ${(noPeserta || n >= 3 || drawingProtocolBusy) ? 'disabled' : ''} class="w-full bg-kempo_green hover:bg-green-600 disabled:opacity-50 disabled:cursor-not-allowed text-white text-xs font-extrabold py-3.5 px-4 rounded-xl transition-all shadow-lg shadow-green-900/30 flex items-center justify-center gap-2 uppercase tracking-wider">${n >= 3 ? '🔒 DRAWING FINAL — TERKUNCI' : nextDrawingButtonLabel(n)}</button>`;
            }
            updateDrawingProtocolUI();
        }

        function handleSistemChange(resetState = true) {
            if (drawingHasStartedDb || Object.values(drawingAuditCounts).some(v => Number(v || 0) > 0)) {
                resetState = false;
            }
            if (resetState) {
                savedGame1 = null;
                savedGame2 = null;
                savedPools = {};
                savedPoolA = null;
                savedPoolB = null;
                resetBagan();
                toggleDownloadBtn(false);
            }
            buildDrawingButtons();
        }

        function resetBagan() {
            livePesertaHtmlOverride = '';
            liveListTitle = 'DAFTAR PESERTA / MENUNGGU DRAWING';
            document.getElementById('drawing-canvas').innerHTML = `
                <div class="flex flex-col items-center justify-center h-full min-h-[380px]">
                    <div class="text-5xl mb-4 opacity-20">🥋</div>
                    <p class="text-gray-400 text-sm font-medium text-center">Bagan belum terbentuk.<br>Silakan mulai protokol drawing 3 putaran di panel kiri.</p>
                </div>`;
            document.getElementById('action-save').classList.add('hidden');
            broadcastCurrentState();
        }

        function secureRandomInt(maxExclusive) {
            if (!Number.isInteger(maxExclusive) || maxExclusive <= 0) return 0;
            if (!window.crypto || typeof window.crypto.getRandomValues !== 'function') {
                throw new Error('Web Crypto tidak tersedia. Drawing dihentikan agar tidak memakai random yang lebih lemah.');
            }
            const maxUint32 = 0x100000000;
            const limit = maxUint32 - (maxUint32 % maxExclusive);
            const buf = new Uint32Array(1);
            do { window.crypto.getRandomValues(buf); } while (buf[0] >= limit);
            return buf[0] % maxExclusive;
        }

        function acakArray(array) {
            const arr = [...array];
            for (let i = arr.length - 1; i > 0; i--) {
                const j = secureRandomInt(i + 1);
                [arr[i], arr[j]] = [arr[j], arr[i]];
            }
            return arr;
        }

        function snapshotPeserta(data) {
            return data.map((p, index) => ({
                id: p.id,
                nomor_undian: index + 1,
                nama: String(p.nama || ''),
                nama_atlet_2: String(p.nama_atlet_2 || ''),
                kontingen: String(p.dojo || '')
            }));
        }

        async function recordDrawingRound(drawingKey, sistem, roundNo, hasil) {
            const response = await fetch(`drawing_bagan.php?action=record_drawing_round&kelas_id=${encodeURIComponent(kelasIdTerpilih)}`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                credentials: 'same-origin',
                cache: 'no-store',
                body: JSON.stringify({
                    kelas_id: kelasIdTerpilih,
                    drawing_key: drawingKey,
                    round_no: roundNo,
                    sistem: sistem,
                    hasil: hasil
                })
            });
            const result = await response.json().catch(() => ({}));
            if (!response.ok || result.status !== 'success') {
                throw new Error(result.message || 'Gagal mencatat audit drawing.');
            }
            drawingAuditCounts[drawingKey] = roundNo;
            drawingAuditRowsInitial.push({ drawing_key: drawingKey, round_no: roundNo, hasil_hash: result.hash || '', created_at: new Date().toISOString() });
            return result;
        }

        function setDrawingBusy(isBusy) {
            drawingProtocolBusy = !!isBusy;
            buildDrawingButtons();
        }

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

        function v60RenderBracketColumns(rounds, badgeText = '') {
            const cols = (rounds || []).map((round, idx) => {
                const cards = (round.matches || []).map(m => v60MatchCard(m.id, m.merah, m.putih, m.stage || round.title || '', m.pool || '')).join('');
                return `<div class="min-w-[270px] flex-1 ${idx > 0 ? 'border-l border-blue-900/40 pl-4' : ''}">
                    <div class="mb-3 flex items-center justify-between gap-2">
                        <span class="text-[10px] font-black uppercase tracking-[0.16em] text-blue-300">${v60Html(round.title || `ROUND ${idx+1}`)}</span>
                        ${badgeText && idx === 0 ? `<span class="text-[9px] font-black text-slate-500">${v60Html(badgeText)}</span>` : ''}
                    </div>
                    <div class="space-y-4">${cards}</div>
                </div>`;
            }).join('');
            return `<div class="overflow-x-auto pb-2"><div class="flex min-w-max gap-4 items-start">${cols}</div></div>`;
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
            let current = [];
            let matchups = [];
            const rounds = [];
            const r1 = [];

            for (let i = 0; i < half; i++) {
                const merah = slots[i] || 'BYE';
                const putih = slots[i + half] || 'BYE';
                const id = game++;
                const out = v60Outcome(id, merah, putih);
                const winner = out.winner || `Pemenang G-${id}`;
                const loser = out.loser || `Kalah G-${id}`;
                r1.push({id, merah, putih, stage:'R1', pool:label});
                matchups.push({ match_id: `G-${id}`, atlet_merah: merah, atlet_putih: putih });
                current.push({ id, winner, loser });
            }
            rounds.push({title:'ROUND 1',matches:r1});

            let round = 2;
            while (current.length > 1) {
                const next = [];
                const matchesRound = [];
                const before = current.length;
                for (let i = 0; i < current.length; i += 2) {
                    const a = current[i]; const b = current[i + 1];
                    const merah = a ? a.winner : 'BYE';
                    const putih = b ? b.winner : 'BYE';
                    const id = game++;
                    const isFinal = before === 2;
                    const stage = isFinal ? `FINAL POOL ${label}` : `ROUND ${round}`;
                    const out = v60Outcome(id, merah, putih);
                    const winner = out.winner || `Pemenang G-${id}`;
                    const loser = out.loser || `Kalah G-${id}`;
                    matchesRound.push({id,merah,putih,stage,pool:label});
                    matchups.push({ match_id:`G-${id}`, atlet_merah:merah, atlet_putih:putih });
                    next.push({id,winner,loser});
                }
                rounds.push({title:isFinite(round) && before===2 ? 'FINAL POOL' : `ROUND ${round}`,matches:matchesRound});
                current = next; round++;
            }

            const finalNode = current[0] || { id:null, winner:'BYE', loser:'BYE' };
            return {
                label, nextGame:game, finalGameId:finalNode.id,
                winnerLabel:finalNode.winner, runnerUpLabel:finalNode.loser,
                matchups, rounds,
                html:`<section class="rounded-2xl border border-blue-900/50 bg-blue-950/10 p-4">
                    <div class="mb-4 flex items-center justify-between gap-3"><div><p class="text-[10px] font-black uppercase tracking-[0.18em] text-blue-300">POOL ${v60Html(label)}</p><h4 class="mt-1 text-sm font-black text-white">${jumlah} peserta • ${rounds.length} tahap</h4></div><span class="rounded-lg border border-blue-900 bg-slate-950/70 px-2.5 py-1 text-[9px] font-black text-blue-200">BAGAN</span></div>
                    ${v60RenderBracketColumns(rounds, `POOL ${label}`)}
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

            let game = 1; const poolHtml=[]; const poolResult={}; const allMatchups=[];
            labels.forEach(label => {
                const result=v60BuildPoolBracket(label,pools[label],game);
                game=result.nextGame; poolResult[label]=result; poolHtml.push(result.html); allMatchups.push(...result.matchups);
            });

            const finalRounds=[];
            const stageMatch=(merah,putih,stage)=>{
                const item=v60StageMatch(game++,merah,putih,stage);
                allMatchups.push(item.matchup);
                return {id:item.id,merah,putih,stage,pool:'',winner:item.winner,loser:item.loser};
            };

            if (labels.length===2 && poolResult.A && poolResult.B) {
                const sf1=stageMatch(poolResult.A.winnerLabel,poolResult.B.runnerUpLabel,'SEMIFINAL 1 • A1 vs B2');
                const sf2=stageMatch(poolResult.B.winnerLabel,poolResult.A.runnerUpLabel,'SEMIFINAL 2 • B1 vs A2');
                finalRounds.push({title:'SEMIFINAL',matches:[sf1,sf2]});
                const f=stageMatch(sf1.winner,sf2.winner,'GRAND FINAL');
                finalRounds.push({title:'GRAND FINAL',matches:[f]});
            } else if (labels.length===4 && poolResult.A && poolResult.B && poolResult.C && poolResult.D) {
                const q1=stageMatch(poolResult.A.winnerLabel,poolResult.D.runnerUpLabel,'QF 1 • A1 vs D2');
                const q2=stageMatch(poolResult.B.winnerLabel,poolResult.C.runnerUpLabel,'QF 2 • B1 vs C2');
                const q3=stageMatch(poolResult.C.winnerLabel,poolResult.B.runnerUpLabel,'QF 3 • C1 vs B2');
                const q4=stageMatch(poolResult.D.winnerLabel,poolResult.A.runnerUpLabel,'QF 4 • D1 vs A2');
                finalRounds.push({title:'QUARTERFINAL',matches:[q1,q2,q3,q4]});
                const s1=stageMatch(q1.winner,q2.winner,'SEMIFINAL 1');
                const s2=stageMatch(q3.winner,q4.winner,'SEMIFINAL 2');
                finalRounds.push({title:'SEMIFINAL',matches:[s1,s2]});
                const f=stageMatch(s1.winner,s2.winner,'GRAND FINAL');
                finalRounds.push({title:'GRAND FINAL',matches:[f]});
            }

            canvas.innerHTML=`<div class="w-full animate-fade-in space-y-6">
                <div class="rounded-2xl border border-blue-900/60 bg-blue-950/20 p-4">
                    <div class="flex flex-wrap items-center justify-between gap-3"><div><p class="text-[10px] font-black uppercase tracking-[0.18em] text-blue-300">MassKenshi V60 FIX3 • Randori Pool Bracket</p><h3 class="mt-1 text-sm font-black uppercase tracking-wider text-white">${labels.length} Pool • ${v60Html(sistemAktif==='double_elim'?'Double Eliminasi (aturan kelas)':'Sistem Gugur (aturan kelas)')}</h3></div><span class="rounded-lg border border-amber-800 bg-amber-950/30 px-3 py-1.5 text-[10px] font-black text-amber-300">G-x UNIK GLOBAL • G-1 s.d. G-${game-1}</span></div>
                    <p class="mt-2 text-[11px] leading-relaxed text-gray-300">Setiap pool kini ditampilkan sebagai bagan berjenjang. Crossover antar-pool ditampilkan sebagai bagan final terpisah.</p>
                </div>
                <div class="space-y-5">${poolHtml.join('')}</div>
                <section class="rounded-2xl border border-emerald-900/60 bg-emerald-950/15 p-4"><div class="mb-4"><p class="text-[10px] font-black uppercase tracking-[0.18em] text-emerald-300">FINAL STAGE</p><h4 class="mt-1 text-sm font-black uppercase text-white">Crossover antar Pool</h4></div>${v60RenderBracketColumns(finalRounds,'CROSSOVER')}</section>
            </div>`;
            if (typeof broadcastCurrentState==='function') broadcastCurrentState();
            return {nextGame:game,matchups:allMatchups};
        }

        function v60RandoriHalfCompetition3() {
            const sistem=document.getElementById('sistem-pertandingan')?.value || dbActiveSystem || '';
            return isRandori && pesertaData.length===3 && sistem==='half_competition';
        }

        function renderRandoriHalfCompetition3(dataPeserta, canvas) {
            const p=Array.isArray(dataPeserta)?dataPeserta:[];
            if (p.length!==3) return false;
            const names=p.map(v60RawName);
            const games=[
                {id:1,merah:names[0],putih:names[1],stage:'PARTAI 1 • A vs B'},
                {id:2,merah:names[0],putih:names[2],stage:'PARTAI 2 • A vs C'},
                {id:3,merah:names[1],putih:names[2],stage:'PARTAI 3 • B vs C'}
            ];
            const table={}; names.forEach(n=>table[n]={main:0,menang:0,kalah:0});
            games.forEach(g=>{ const o=v60Outcome(g.id,g.merah,g.putih); if(o.winner&&table[o.winner]){table[g.merah].main++;table[g.putih].main++;table[o.winner].menang++; if(o.loser&&table[o.loser])table[o.loser].kalah++;}});
            const standing=names.map((n,i)=>`<tr class="border-b border-bordergray last:border-0"><td class="px-3 py-2 font-black text-amber-300">${i+1}</td><td class="px-3 py-2 font-bold text-white">${v60Html(n)}</td><td class="px-3 py-2 text-center">${table[n].main}</td><td class="px-3 py-2 text-center font-black text-emerald-300">${table[n].menang}</td><td class="px-3 py-2 text-center text-rose-300">${table[n].kalah}</td></tr>`).join('');
            canvas.innerHTML=`<div class="w-full animate-fade-in space-y-5"><div class="rounded-2xl border border-amber-900/60 bg-amber-950/20 p-4"><p class="text-[10px] font-black uppercase tracking-[0.18em] text-amber-300">RANDORI 3 PESERTA</p><h3 class="mt-1 text-base font-black text-white">1/2 Kompetisi • Round Robin 1 Putaran</h3><p class="mt-2 text-[11px] text-slate-300">Semua peserta bertemu satu kali. Total 3 partai dan G-x tetap unik.</p></div><div class="grid grid-cols-1 gap-4 lg:grid-cols-3">${games.map(g=>v60MatchCard(g.id,g.merah,g.putih,g.stage,'')).join('')}</div><div class="rounded-2xl border border-bordergray bg-cardbg overflow-hidden"><div class="border-b border-bordergray px-4 py-3 text-xs font-black text-white">KLASEMEN SEMENTARA</div><table class="w-full text-xs"><thead class="bg-slate-950/60 text-slate-500"><tr><th class="px-3 py-2 text-left">No</th><th class="px-3 py-2 text-left">Kenshi</th><th class="px-3 py-2">Main</th><th class="px-3 py-2">Menang</th><th class="px-3 py-2">Kalah</th></tr></thead><tbody>${standing}</tbody></table><div class="border-t border-bordergray px-4 py-3 text-[10px] text-amber-300">Jika jumlah kemenangan sama, tie-break tidak ditentukan otomatis oleh FIX3.</div></div></div>`;
            if(typeof broadcastCurrentState==='function') broadcastCurrentState();
            return true;
        }

        async function lakukanDrawingRandoriHalfCompetition3() {
            if(!v60RandoriHalfCompetition3()) return false;
            if(pesertaData.length!==3 || drawingProtocolBusy || sudahDiundiDb || drawingRuleBlocked) return false;
            const drawingKey='main'; const nextRound=Number(drawingAuditCounts[drawingKey]||0)+1; if(nextRound>TOTAL_DRAW_ROUNDS)return false;
            setDrawingBusy(true); const canvas=document.getElementById('drawing-canvas');
            try {
                await new Promise(resolve=>setTimeout(resolve,500));
                const pesertaDiacak=acakArray(pesertaData);
                payloadDrawingSaatIni=pesertaDiacak.map((p,index)=>({id:p.id,nomor_undian:index+1,babak:'ROUND_ROBIN_3'}));
                const audit=await recordDrawingRound(drawingKey,'half_competition',nextRound,snapshotPeserta(pesertaDiacak));
                updateListUI(pesertaDiacak,false); setLiveOrderForDrawing(pesertaDiacak,'gugur'); renderRandoriHalfCompetition3(pesertaDiacak,canvas); toggleDownloadBtn(true);
                tampilkanToast(nextRound===3?'DRAWING FINAL 3/3':`DRAWING ${nextRound}/3`,nextRound===3?`1/2 Kompetisi final tercatat. Hash: ${(audit.hash||'').slice(0,16)}…`:'Urutan peserta 1/2 Kompetisi diperbarui.','success');
                if(nextRound===3){tampilkanTombolSimpan();const btn=document.getElementById('btn-simpan-db');if(btn){btn.disabled=true;btn.innerHTML='🔒 Mengunci 1/2 Kompetisi...';}await simpanKeDatabase('half_competition',true);return true;}
            } catch(err){console.error(err);tampilkanToast('DRAWING GAGAL',err.message||String(err),'error');}
            finally{setDrawingBusy(false);broadcastCurrentState();}
            return false;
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
        async function lakukanDrawing() {
            if (v60RandoriHalfCompetition3()) return lakukanDrawingRandoriHalfCompetition3();
            if (v60RandoriMultiPool()) return lakukanDrawingRandoriPool();
            if (pesertaData.length === 0 || drawingProtocolBusy || sudahDiundiDb || drawingRuleBlocked) return;
            const sistem = document.getElementById('sistem-pertandingan').value;
            const drawingKey = 'main';
            const nextRound = Number(drawingAuditCounts[drawingKey] || 0) + 1;
            if (nextRound > TOTAL_DRAW_ROUNDS) return;

            setDrawingBusy(true);
            const canvas = document.getElementById('drawing-canvas');
            canvas.innerHTML = `<div class="flex flex-col items-center justify-center h-full min-h-[380px] animate-pulse"><div class="text-4xl mb-3 animate-spin duration-1000">🎲</div><p class="text-kempo_red font-extrabold tracking-widest uppercase text-sm">Memproses Drawing ${nextRound}/3 dengan Secure Random...</p></div>`;
            broadcastCurrentState();

            try {
                await new Promise(resolve => setTimeout(resolve, 800));
                const pesertaDiacak = acakArray(pesertaData);

                payloadDrawingSaatIni = pesertaDiacak.map((p, index) => ({ id: p.id, nomor_undian: index + 1, babak: (sistem === 'double_elim') ? 'DOUBLE_ELIM' : 'GUGUR' }));

                const audit = await recordDrawingRound(drawingKey, sistem, nextRound, snapshotPeserta(pesertaDiacak));
                // Update daftar dan bagan dulu, lalu renderBaganOtomatis mengirim
                // satu state utuh ke Live Drawing. Hindari frame daftar baru + bagan lama.
                updateListUI(pesertaDiacak, false);
                setLiveOrderForDrawing(pesertaDiacak, sistem);
                renderBaganOtomatis(pesertaDiacak, true);
                toggleDownloadBtn(true);
                tampilkanToast(nextRound === 3 ? 'DRAWING FINAL 3/3' : `DRAWING ${nextRound}/3`, nextRound === 3 ? `Hasil final tercatat. Hash: ${(audit.hash || '').slice(0, 16)}…` : 'Susunan berubah dan putaran tercatat pada audit trail.', 'success');

                if (nextRound === 3) {
                    tampilkanTombolSimpan();
                    const btn = document.getElementById('btn-simpan-db');
                    if (btn) { btn.disabled = true; btn.innerHTML = '🔒 Mengunci & Menyimpan Hasil Final...'; }
                    await simpanKeDatabase(sistem, true);
                    return;
                }
            } catch (err) {
                console.error(err);
                tampilkanToast('DRAWING GAGAL', err.message || String(err), 'error');
            } finally {
                setDrawingBusy(false);
                broadcastCurrentState();
            }
        }

        function jumlahPoolAktif() {
            const n = Number(aturanPoolAktif?.jumlah_pool || 0);
            if (isRandori && [1, 2, 4].includes(n)) return n;
            // V67_POOL_A_I_DRAWING
            if (n >= 2 && n <= 9) return n;
            return isRandori ? 1 : 2;
        }

        function bagiPesertaKePool(dataPeserta, jumlahPool) {
            const pools = {};
            const n = Math.max(1, Math.min(9, Number(jumlahPool || 1)));
            for (let i = 0; i < n; i++) pools[String.fromCharCode(65 + i)] = [];
            dataPeserta.forEach((p, index) => {
                const label = String.fromCharCode(65 + (index % n));
                pools[label].push(p);
            });
            return pools;
        }

        function snapshotPools(pools) {
            const out = {};
            Object.keys(pools || {}).sort().forEach(label => {
                out[`POOL_${label}`] = snapshotPeserta(pools[label] || []);
            });
            return out;
        }

        async function lakukanDrawingPool() {
            if (pesertaData.length === 0 || drawingProtocolBusy || sudahDiundiDb || drawingRuleBlocked) return;
            const drawingKey = 'pool';
            const nextRound = Number(drawingAuditCounts[drawingKey] || 0) + 1;
            if (nextRound > TOTAL_DRAW_ROUNDS) return;

            setDrawingBusy(true);
            const canvas = document.getElementById('drawing-canvas');
            canvas.innerHTML = `<div class="flex flex-col items-center justify-center h-full min-h-[380px] animate-pulse"><div class="text-4xl mb-3 animate-spin duration-1000">🎲</div><p class="text-kempo_red font-extrabold tracking-widest uppercase text-sm">Mengacak Pool — Putaran ${nextRound}/3...</p></div>`;
            broadcastCurrentState();

            try {
                await new Promise(resolve => setTimeout(resolve, 800));
                const pesertaDiacak = acakArray(pesertaData);
                savedPools = bagiPesertaKePool(pesertaDiacak, jumlahPoolAktif());
                savedPoolA = savedPools.A || null;
                savedPoolB = savedPools.B || null;
                const auditPayload = { pools: snapshotPools(savedPools), jumlah_pool: Object.keys(savedPools).length };
                const audit = await recordDrawingRound(drawingKey, 'pool', nextRound, auditPayload);

                // Panel kiri Live Drawing mengikuti urutan acak yang benar-benar
                // dipakai untuk membagi Pool A-I.
                updateListUI(pesertaDiacak, false);
                livePesertaHtmlOverride = buildLiveSimpleListHtml(pesertaDiacak, 'HASIL DRAWING');
                liveListTitle = 'URUTAN HASIL DRAWING — PEMBAGIAN POOL';
                renderSistemEmbuPool(canvas, savedPools);
                broadcastCurrentState();
                toggleDownloadBtn(true);
                tampilkanToast(nextRound === 3 ? 'DRAWING FINAL 3/3' : `DRAWING ${nextRound}/3`, nextRound === 3 ? `Pembagian pool final tercatat. Hash: ${(audit.hash || '').slice(0, 16)}…` : 'Pembagian pool berubah dan putaran tercatat.', 'success');

                if (nextRound === 3) {
                    tampilkanTombolSimpanPool();
                    const btn = document.getElementById('btn-simpan-db');
                    if (btn) { btn.disabled = true; btn.innerHTML = '🔒 Mengunci & Menyimpan Pool Final...'; }
                    await simpanPoolDatabase(true);
                    return;
                }
            } catch (err) {
                console.error(err);
                tampilkanToast('DRAWING GAGAL', err.message || String(err), 'error');
            } finally {
                setDrawingBusy(false);
                broadcastCurrentState();
            }
        }

        async function lakukanDrawingGame(gameKe) {
            if (pesertaData.length === 0 || drawingProtocolBusy || sudahDiundiDb || drawingRuleBlocked) return;
            const drawingKey = gameKe === 2 ? 'game2' : 'game1';
            const nextRound = Number(drawingAuditCounts[drawingKey] || 0) + 1;
            if (nextRound > TOTAL_DRAW_ROUNDS) return;

            setDrawingBusy(true);
            const canvas = document.getElementById('drawing-canvas');
            if (!document.getElementById('wrapper-game-1') || !document.getElementById('wrapper-game-2')) {
                if (!savedGame1) savedGame1 = [...pesertaData];
                if (!savedGame2) savedGame2 = [...pesertaData];
                renderSistemEmbuDuaKali(canvas, savedGame1, savedGame2);
            }
            const wrapperTarget = document.getElementById(`wrapper-game-${gameKe}`);
            if (wrapperTarget) wrapperTarget.innerHTML = `<div class="bg-cardbg border border-bordergray rounded-lg p-12 flex flex-col items-center justify-center text-center animate-pulse h-full min-h-[280px]"><div class="text-3xl mb-3 animate-spin">🎲</div><p class="text-blue-400 font-bold uppercase tracking-wider text-xs">Drawing Game ${gameKe} — Putaran ${nextRound}/3...</p></div>`;
            broadcastCurrentState();

            try {
                await new Promise(resolve => setTimeout(resolve, 500));
                const hasilAcakBaru = acakArray(pesertaData);
                if (gameKe === 1) { savedGame1 = hasilAcakBaru; if (!savedGame2) savedGame2 = [...pesertaData]; }
                else { savedGame2 = hasilAcakBaru; if (!savedGame1) savedGame1 = [...pesertaData]; }

                const audit = await recordDrawingRound(drawingKey, 'dua_kali', nextRound, snapshotPeserta(hasilAcakBaru));
                const elToUpdate = document.getElementById(`wrapper-game-${gameKe}`);
                if (elToUpdate) {
                    const finalLabel = nextRound === 3 ? 'FINAL — TERKUNCI' : `PUTARAN ${nextRound}/3`;
                    elToUpdate.innerHTML = buatTabelPool(`PENAMPILAN ${gameKe} (GAME ${gameKe}) — ${finalLabel}`, hasilAcakBaru);
                }
                // Tampilkan urutan Game yang sedang diundi pada panel kiri Live.
                updateListUI(hasilAcakBaru, false);
                livePesertaHtmlOverride = buildLiveSimpleListHtml(hasilAcakBaru, `GAME ${gameKe}`);
                liveListTitle = `URUTAN PENAMPILAN — GAME ${gameKe}`;
                broadcastCurrentState();
                toggleDownloadBtn(true);
                tampilkanToast(nextRound === 3 ? `GAME ${gameKe} FINAL` : `GAME ${gameKe} — ${nextRound}/3`, nextRound === 3 ? `Urutan final tercatat. Hash: ${(audit.hash || '').slice(0, 16)}…` : 'Urutan penampilan berubah dan tercatat.', 'success');

                if (Number(drawingAuditCounts.game1 || 0) >= 3 && Number(drawingAuditCounts.game2 || 0) >= 3) {
                    tampilkanTombolSimpanDuaKali();
                    const btn = document.getElementById('btn-simpan-db');
                    if (btn) { btn.disabled = true; btn.innerHTML = '🔒 Mengunci & Menyimpan Kedua Game Final...'; }
                    await simpanDuaKaliDatabase(true);
                    return;
                }
            } catch (err) {
                console.error(err);
                tampilkanToast('DRAWING GAGAL', err.message || String(err), 'error');
            } finally {
                setDrawingBusy(false);
                broadcastCurrentState();
            }
        }

        function tampilkanTombolSimpan() {
            const sistem = document.getElementById('sistem-pertandingan').value;
            const actionSaveContainer = document.getElementById('action-save');
            actionSaveContainer.classList.remove('hidden');
            actionSaveContainer.innerHTML = `
                <button id="btn-simpan-db" onclick="simpanKeDatabase('${sistem}')" class="w-full sm:w-auto bg-blue-600 hover:bg-blue-700 text-white text-sm font-extrabold py-3 px-8 rounded-xl shadow-lg shadow-blue-900/30 uppercase tracking-wider transition-all flex items-center justify-center gap-2">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-3m-1 4l-3 3m0 0l-3-3m3 3V4" /></svg>
                    Simpan Hasil Drawing ke Database
                </button>
            `;
        }

        function tampilkanTombolSimpanPool() {
            const actionSaveContainer = document.getElementById('action-save');
            actionSaveContainer.classList.remove('hidden');
            actionSaveContainer.innerHTML = `
                <button id="btn-simpan-db" onclick="simpanPoolDatabase()" class="w-full sm:w-auto bg-blue-600 hover:bg-blue-700 text-white text-sm font-extrabold py-3 px-8 rounded-xl shadow-lg shadow-blue-900/30 uppercase tracking-wider transition-all flex items-center justify-center gap-2">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-3m-1 4l-3 3m0 0l-3-3m3 3V4" /></svg>
                    Simpan Hasil Seluruh Pool ke Database
                </button>
            `;
        }

        function tampilkanTombolSimpanDuaKali() {
            const actionSaveContainer = document.getElementById('action-save');
            actionSaveContainer.classList.remove('hidden');
            actionSaveContainer.innerHTML = `
                <button id="btn-simpan-db" onclick="simpanDuaKaliDatabase()" class="w-full sm:w-auto bg-blue-600 hover:bg-blue-700 text-white text-sm font-extrabold py-3 px-8 rounded-xl shadow-lg shadow-blue-900/30 uppercase tracking-wider transition-all flex items-center justify-center gap-2">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-3m-1 4l-3 3m0 0l-3-3m3 3V4" /></svg>
                    Simpan Kedua Game (Akumulasi) ke Database
                </button>
            `;
        }

        function renderBaganOtomatis(dataPeserta, gunakanUrutanTersimpan = false) {
            const sistem = document.getElementById('sistem-pertandingan').value;
            const canvas = document.getElementById('drawing-canvas');

            if (v60RandoriHalfCompetition3()) {
                renderRandoriHalfCompetition3(dataPeserta, canvas);
                if (sudahDiundiDb || Number(drawingAuditCounts.main || 0) >= 3) tampilkanTombolSimpan();
                toggleDownloadBtn(true);
                broadcastCurrentState();
                return;
            }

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
                renderDoubleElimination(dataPeserta, canvas);
            } else if (sistem === 'gugur' || isRandori) {
                renderSingleElimination(dataPeserta, canvas);
            } else {
                if (sistem === 'dua_kali') {
                    if (!savedGame1) savedGame1 = [...dataPeserta];
                    if (!savedGame2) savedGame2 = [...dataPeserta];
                    renderSistemEmbuDuaKali(canvas, savedGame1, savedGame2);
                    tampilkanTombolSimpanDuaKali();
                } else if (sistem === 'pool') {
                    if (!savedPools || Object.keys(savedPools).length === 0) {
                        savedPools = bagiPesertaKePool(dataPeserta, jumlahPoolAktif());
                        savedPoolA = savedPools.A || null;
                        savedPoolB = savedPools.B || null;
                    }
                    renderSistemEmbuPool(canvas, savedPools);
                    tampilkanTombolSimpanPool();
                } else {
                    renderSistemEmbu(dataPeserta, canvas, sistem, gunakanUrutanTersimpan);
                }
            }
            broadcastCurrentState();
        }

        function renderSistemEmbuDuaKali(canvas, dataGame1, dataGame2) {
            let html = `<div class="w-full animate-fade-in">
                        <h3 class="text-white font-extrabold mb-4 border-b border-bordergray pb-2 uppercase tracking-widest text-xs">Pengundian Sistem 2 Kali Main (Akumulasi Mandiri)</h3>
                        <div class="grid grid-cols-1 xl:grid-cols-2 gap-6">
                            <div id="wrapper-game-1">${buatTabelPool('PENAMPILAN 1 (GAME 1) - TERKUNCI', dataGame1)}</div>
                            <div id="wrapper-game-2">${buatTabelPool('PENAMPILAN 2 (GAME 2) - TERKUNCI', dataGame2)}</div>
                        </div>
                    </div>`;
            canvas.innerHTML = html;
        }

        function renderSistemEmbuPool(canvas, pools) {
            const entries = Object.entries(pools || {}).filter(([, peserta]) => Array.isArray(peserta));
            const jumlah = entries.length;
            const lolos = Number(aturanPoolAktif?.lolos_per_pool || 0);
            const finalis = Number(aturanPoolAktif?.jumlah_finalis || 0);
            const wildcard = Number(aturanPoolAktif?.wildcard_runner_up || 0);
            const cards = entries.map(([label, peserta]) =>
                `<div id="wrapper-pool-${String(label).toLowerCase()}">${buatTabelPool(`POOL ${label} (PENYISIHAN) - TERKUNCI`, peserta)}</div>`
            ).join('');
            let html = `<div class="w-full animate-fade-in">
                        <h3 class="text-white font-extrabold mb-2 border-b border-bordergray pb-2 uppercase tracking-widest text-xs">Pengundian Sistem Pool (Penyisihan ${jumlah} Pool)</h3>
                        ${lolos > 0 ? `<div class="mb-4 text-[10px] text-emerald-300">${wildcard > 0 ? `Ranking 1 tiap pool lolos langsung + ${wildcard} peserta terbaik berikutnya lintas pool` : `Ranking 1-${lolos} tiap pool lolos ke final`}${finalis ? ` • total ${finalis} finalis` : ''}.</div>` : ''}
                        <div class="grid grid-cols-1 xl:grid-cols-2 gap-6">${cards}</div>
                    </div>`;
            canvas.innerHTML = html;
        }

        function updateListUI(dataPeserta, shouldBroadcast = true) {
            const listPesertaUI = document.getElementById('daftar-peserta-awal');
            let listHtml = '';
            dataPeserta.forEach((p, index) => {
                let infoTampil = '';
                const sistemAktifList = document.getElementById('sistem-pertandingan')?.value || '';
                const doubleMapByIndex = [
                    { game: 1, corner: 'MERAH' },
                    { game: 4, corner: 'MERAH' },
                    { game: 3, corner: 'MERAH' },
                    { game: 2, corner: 'MERAH' },
                    { game: 2, corner: 'PUTIH' },
                    { game: 3, corner: 'PUTIH' },
                    { game: 4, corner: 'PUTIH' },
                    { game: 1, corner: 'PUTIH' }
                ];
                const posisiBagan = (sistemAktifList === 'double_elim' && doubleMapByIndex[index]) ? doubleMapByIndex[index] : null;
                if (isBerpasangan) {
                    infoTampil = `
                        <div class="text-white font-semibold text-xs">${escapeHtmlDetail(p.nama || '-')}</div>
                        <div class="text-white font-semibold text-xs">&amp; ${escapeHtmlDetail(p.nama_atlet_2 || '-')}</div>
                        <div class="text-[10px] text-kempo_red uppercase font-bold tracking-wider mt-1">${escapeHtmlDetail(p.dojo || '-')}</div>
                    `;
                } else if (isBeregu) {
                    infoTampil = `
                        <details class="group cursor-pointer">
                            <summary class="text-white font-bold text-xs hover:text-kempo_red transition-colors list-none flex justify-between items-center">
                                <span>Kontingen: ${escapeHtmlDetail(p.nama)}</span>
                                <span class="text-[10px] bg-sidebarbg px-2 py-0.5 rounded border border-bordergray text-gray-400 group-open:bg-kempo_red group-open:text-white">Detail ▼</span>
                            </summary>
                            <div class="mt-2 p-2 bg-sidebarbg rounded border border-bordergray text-[11px] text-gray-300 space-y-1">
                                <span class="font-bold text-[10px] text-gray-400 uppercase tracking-widest block border-b border-bordergray pb-1 mb-1">Anggota Regu:</span>
                                ${formatAnggotaReguListHtml(p.anggota_regu)}
                            </div>
                        </details>
                    `;
                } else {
                    infoTampil = `
                        <div class="text-white font-semibold text-xs">${escapeHtmlDetail(p.nama)}</div>
                        <div class="text-[10px] text-kempo_red uppercase font-bold tracking-wider mt-1">${escapeHtmlDetail(p.dojo)}</div>
                    `;
                }

                listHtml += `
                    <li class="flex items-start gap-2 border-b border-bordergray pb-3 last:border-0 last:pb-0 animate-fade-in" style="animation-delay: ${index * 0.1}s">
                        <span class="font-black text-kempo_red w-5 pt-0.5">${index + 1}.</span>
                        <div class="flex-1">
                            ${posisiBagan ? `<div class="mb-1 flex flex-wrap items-center gap-1.5"><span class="text-[9px] font-black text-amber-400">NO. UNDIAN ${index + 1}</span><span class="text-[9px] font-black ${posisiBagan.corner === 'MERAH' ? 'text-red-400' : 'text-blue-400'}">→ G-${posisiBagan.game} ${posisiBagan.corner}</span></div>` : ''}
                            ${infoTampil}
                        </div>
                    </li>`;
            });
            listPesertaUI.innerHTML = listHtml;
            if (shouldBroadcast) broadcastCurrentState();
        }

        async function markDrawingProtocolSaved() {
            try {
                await fetch('drawing_bagan.php?action=mark_drawing_protocol_saved', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    credentials: 'same-origin',
                    cache: 'no-store',
                    body: JSON.stringify({ kelas_id: kelasIdTerpilih })
                });
            } catch (e) {
                // Tidak menggagalkan penyimpanan utama. Status master_kelas tetap sumber final.
            }
        }

        async function simpanKeDatabase(sistemType, otomatis = false) {
            const btnSimpan = document.getElementById('btn-simpan-db');
            if(!btnSimpan) return false;
            const teksAwal = btnSimpan.innerHTML;
            
            btnSimpan.disabled = true;
            btnSimpan.classList.add('opacity-75', 'cursor-not-allowed');
            btnSimpan.innerHTML = `<svg class="animate-spin h-5 w-5 text-white mr-2" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg> Menyimpan...`;

            try {
                const response = await fetch('proses_simpan_drawing.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        kelas_id: kelasIdTerpilih,
                        sistem: sistemType,
                        peserta: payloadDrawingSaatIni
                    })
                });

                const result = await response.json();
                if (result.status === 'success') {
                    await markDrawingProtocolSaved();
                    tampilkanToast('BERHASIL DISIMPAN', result.message, 'success');
                    window.scrollTo({ top: 0, behavior: 'smooth' });
                    setTimeout(() => { location.reload(); }, 1500);
                    return true;
                } else {
                    tampilkanToast('GAGAL', result.message, 'error');
                    btnSimpan.disabled = false;
                    btnSimpan.classList.remove('opacity-75', 'cursor-not-allowed');
                    btnSimpan.innerHTML = teksAwal;
                }
            } catch (error) {
                console.error("Fetch Error:", error);
                tampilkanToast('KESALAHAN JARINGAN', 'Gagal terhubung ke server.', 'error');
                btnSimpan.disabled = false;
                btnSimpan.classList.remove('opacity-75', 'cursor-not-allowed');
                btnSimpan.innerHTML = teksAwal;
                return false;
            }
            return false;
        }

        async function simpanPoolDatabase(otomatis = false) {
            const btnSimpan = document.getElementById('btn-simpan-db');
            if(!btnSimpan) return false;
            const teksAwal = btnSimpan.innerHTML;
            
            btnSimpan.disabled = true;
            btnSimpan.classList.add('opacity-75', 'cursor-not-allowed');
            btnSimpan.innerHTML = `<svg class="animate-spin h-5 w-5 text-white mr-2" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg> Menyimpan Pool...`;

            try {
                const response = await fetch('proses_simpan_drawing.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        kelas_id: kelasIdTerpilih,
                        sistem: 'pool',
                        pools: Object.fromEntries(Object.entries(savedPools || {}).map(([label, peserta]) => [
                            `POOL_${label}`,
                            (peserta || []).map((p, idx) => ({ id: p.id, nomor_undian: idx + 1 }))
                        ]))
                    })
                });

                const result = await response.json();
                if (result.status === 'success') {
                    await markDrawingProtocolSaved();
                    tampilkanToast('BERHASIL DISIMPAN', `Data ${Object.keys(savedPools || {}).length} pool berhasil diamankan.`, 'success');
                    window.scrollTo({ top: 0, behavior: 'smooth' });
                    setTimeout(() => { location.reload(); }, 1500);
                    return true;
                } else {
                    tampilkanToast('GAGAL', result.message, 'error');
                    btnSimpan.disabled = false;
                    btnSimpan.classList.remove('opacity-75', 'cursor-not-allowed');
                    btnSimpan.innerHTML = teksAwal;
                }
            } catch (error) {
                console.error("Fetch Error:", error);
                tampilkanToast('KESALAHAN JARINGAN', 'Gagal terhubung ke server.', 'error');
                btnSimpan.disabled = false;
                btnSimpan.classList.remove('opacity-75', 'cursor-not-allowed');
                btnSimpan.innerHTML = teksAwal;
                return false;
            }
            return false;
        }

        async function simpanDuaKaliDatabase(otomatis = false) {
            const btnSimpan = document.getElementById('btn-simpan-db');
            if(!btnSimpan) return false;
            const teksAwal = btnSimpan.innerHTML;
            
            btnSimpan.disabled = true;
            btnSimpan.classList.add('opacity-75', 'cursor-not-allowed');
            btnSimpan.innerHTML = `<svg class="animate-spin h-5 w-5 text-white mr-2" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg> Menyimpan Akumulasi...`;

            try {
                const response = await fetch('proses_simpan_drawing.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        kelas_id: kelasIdTerpilih,
                        sistem: 'dua_kali',
                        game1: savedGame1.map((p, idx) => ({ id: p.id, nomor_undian: idx + 1 })),
                        game2: savedGame2.map((p, idx) => ({ id: p.id, nomor_undian: idx + 1 }))
                    })
                });

                const result = await response.json();
                if (result.status === 'success') {
                    await markDrawingProtocolSaved();
                    tampilkanToast('BERHASIL DISIMPAN', 'Data Penampilan 1 dan 2 berhasil diamankan.', 'success');
                    window.scrollTo({ top: 0, behavior: 'smooth' });
                    setTimeout(() => { location.reload(); }, 1500);
                    return true;
                } else {
                    tampilkanToast('GAGAL', result.message, 'error');
                    btnSimpan.disabled = false;
                    btnSimpan.classList.remove('opacity-75', 'cursor-not-allowed');
                    btnSimpan.innerHTML = teksAwal;
                }
            } catch (error) {
                console.error("Fetch Error:", error);
                tampilkanToast('KESALAHAN JARINGAN', 'Gagal terhubung ke server.', 'error');
                btnSimpan.disabled = false;
                btnSimpan.classList.remove('opacity-75', 'cursor-not-allowed');
                btnSimpan.innerHTML = teksAwal;
                return false;
            }
            return false;
        }

        function tampilkanToast(judul, pesan, tipe) {
            const container = document.getElementById('toast-container');
            const toast = document.createElement('div');
            
            const isSuccess = (tipe === 'success');
            const iconBg = isSuccess ? 'bg-green-900/40 text-green-400' : 'bg-red-900/40 text-red-400';
            const borderClass = isSuccess ? 'border-green-600/50' : 'border-red-600/50';
            
            const iconSvg = isSuccess 
                ? `<svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>`
                : `<svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>`;

            toast.className = `toast-enter flex items-center w-full max-w-sm p-4 text-gray-300 bg-cardbg border ${borderClass} rounded-xl shadow-2xl pointer-events-auto mb-3`;
            toast.innerHTML = `
                <div class="flex-shrink-0 ${iconBg} p-2 rounded-lg">${iconSvg}</div>
                <div class="ml-4 text-sm font-normal">
                    <span class="mb-1 text-sm font-black text-white block uppercase tracking-wider">${judul}</span>
                    <div class="text-gray-400">${pesan}</div>
                </div>
            `;
            
            container.appendChild(toast);
            setTimeout(() => {
                toast.classList.replace('toast-enter', 'toast-exit');
                setTimeout(() => toast.remove(), 400); 
            }, 4000);
        }

        function escapeHtmlDetail(value) {
            return String(value ?? '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;');
        }

        function formatAnggotaReguListHtml(anggotaRaw) {
            const items = String(anggotaRaw ?? '-')
                .split(/\s*(?:,|;|\r?\n)\s*/)
                .map(item => item.trim())
                .filter(Boolean);

            if (!items.length || (items.length === 1 && items[0] === '-')) {
                return '<p class="text-gray-400 italic">-</p>';
            }

            return `<ol class="space-y-2 list-decimal pl-5">${items.map(item => `
                <li class="pl-1 leading-relaxed text-gray-200 break-words">${escapeHtmlDetail(item)}</li>
            `).join('')}</ol>`;
        }

        function bukaDetailBagan(button) {
            const modal = document.getElementById('participant-detail-modal');
            if (!modal || !button) return;

            const kontingen = button.dataset.kontingen || '-';
            const anggota = button.dataset.anggota || '-';

            document.getElementById('detail-bagan-kontingen').textContent = kontingen;
            document.getElementById('detail-bagan-anggota').innerHTML = formatAnggotaReguListHtml(anggota);

            modal.classList.remove('hidden');
            modal.classList.add('flex');
        }

        function tutupDetailBagan() {
            const modal = document.getElementById('participant-detail-modal');
            if (!modal) return;
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }

        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') tutupDetailBagan();
        });

        function renderSingleElimination(peserta, canvas) {
    const jumlahPeserta = peserta.length;
    const baganSize = Math.pow(2, Math.ceil(Math.log2(Math.max(2, jumlahPeserta)))); 
    const jumlahMatch = baganSize / 2;
    
    let matches = Array.from({length: jumlahMatch}, () => ({p1: null, p2: null}));
    let pIndex = 0;
    for (let i = 0; i < jumlahMatch && pIndex < peserta.length; i++) {
        matches[i].p1 = peserta[pIndex++];
    }
    for (let i = 0; i < jumlahMatch && pIndex < peserta.length; i++) {
        matches[i].p2 = peserta[pIndex++];
    }
    for (let i = 0; i < jumlahMatch; i++) {
        if (!matches[i].p1 && matches[i].p2) {
            matches[i].p1 = { nama: 'BYE', bye: true, dojo: '' };
        } else if (matches[i].p1 && !matches[i].p2) {
            matches[i].p2 = { nama: 'BYE', bye: true, dojo: '' };
        }
    }

    const namaPeserta = (p) => {
        if (!p) return 'BYE';
        if (typeof isBerpasangan !== 'undefined' && isBerpasangan) return `${escapeHtmlDetail(p.nama || '-')} &amp; ${escapeHtmlDetail(p.nama_atlet_2 || '-')}`;
        if (typeof isBeregu !== 'undefined' && isBeregu) return escapeHtmlDetail(p.nama);
        return escapeHtmlDetail(p.nama);
    };
    const dojoPeserta = (p) => p ? escapeHtmlDetail(p.dojo || '') : '';
    const aksiPeserta = (p) => {
        if (!p || p.bye) return `<span class="dojo-label">-</span>`;
        if (typeof isBeregu !== 'undefined' && isBeregu) {
            return `<button type="button" class="participant-detail-btn" title="Lihat detail ${escapeHtmlDetail(p.nama || '-') }" data-kontingen="${escapeHtmlDetail(p.nama || '-')}" data-anggota="${escapeHtmlDetail(p.anggota_regu || '-')}" onclick="event.stopPropagation(); bukaDetailBagan(this)">Detail</button>`;
        }
        return `<span class="dojo-label">${dojoPeserta(p) || '-'}</span>`;
    };

    const matchCard = (id, p1, p2, type, stage, label1, label2, hasRight = false, hasLeft = false, vertHeight = 0) => {
        let name1 = label1;
        let name2 = label2;
        let isAutoWin1 = false;
        let isAutoWin2 = false;

        if (p1 && !p1.bye && p2 && p2.bye) {
            isAutoWin1 = true;
        } else if (p1 && p1.bye && p2 && !p2.bye) {
            isAutoWin2 = true;
        }

        if (!label1) name1 = p1 ? namaPeserta(p1) : 'BYE';
        if (!label2) name2 = p2 ? namaPeserta(p2) : 'BYE';
        
        const bye1 = !!(p1 && p1.bye);
        const bye2 = !!(p2 && p2.bye);
        
        let score1 = isAutoWin1 ? 'W' : '';
        let score2 = isAutoWin2 ? 'W' : '';
        const officialRandoriMatch = (typeof dbRandoriOutcomes !== 'undefined' && Array.isArray(dbRandoriOutcomes))
            ? dbRandoriOutcomes.find(r => String(r.match_id || '').toUpperCase() === `G-${id}`)
            : null;
        const officialRandoriWinner = officialRandoriMatch ? String(officialRandoriMatch.winner_sudut || '').toLowerCase() : '';
        const officialRandoriReason = officialRandoriMatch ? String(officialRandoriMatch.decision_reason || '') : '';
        
        if (typeof dbScores !== 'undefined' && Array.isArray(dbScores)) {
            const matchData = dbScores.find(s => s.match_id === `G-${id}`);
            if (matchData) {
                if (!isAutoWin1) {
                    score1 = (matchData.skor_merah !== null && matchData.skor_merah !== '') ? matchData.skor_merah : score1;
                }
                if (!isAutoWin2) {
                    score2 = (matchData.skor_putih !== null && matchData.skor_putih !== '') ? matchData.skor_putih : score2;
                }
            }
        }

        let linesHtml = '';
        if (hasLeft) linesHtml += `<div class="line-left"></div>`;
        if (hasRight) linesHtml += `<div class="line-right"></div>`;
        if (vertHeight > 0) linesHtml += `<div class="line-vertical" style="height: ${vertHeight}px;"></div>`;

        return `
        <div class="match-slot">
            ${linesHtml}
            <div class="matchup ${type}-box" data-match="${id}">
                <div class="matchup-header">
                    <span class="match-number">G-${id}</span>
                    <span class="match-stage">${stage}</span>
                </div>
                <div class="participant ${bye1 ? 'bye' : ''} ${!p1 && !label1 ? 'pending' : ''}">
                    <span class="seed-name" title="${name1}">${name1}</span>
                    ${officialRandoriWinner === 'merah' ? `<span class="shrink-0 rounded border border-emerald-500/60 bg-emerald-950/50 px-1.5 py-0.5 text-[8px] font-black text-emerald-300">${officialRandoriReason === 'waza_ari_tiebreak' ? 'W · WAZA-ARI' : 'W'}</span>` : ''}
                    ${officialRandoriWinner === 'putih' ? `<span class="shrink-0 rounded border border-slate-600 bg-slate-900 px-1.5 py-0.5 text-[8px] font-black text-slate-400">L</span>` : ''}
                    <div class="flex items-center gap-1.5">
                        <input type="text" class="score-box pointer-events-none ${isAutoWin1 ? 'text-green-400 bg-green-900/40 border-green-700 font-bold' : ''}" value="${score1}" placeholder="-" readonly tabindex="-1" />
                        ${label1 ? '<span class="dojo-label">-</span>' : aksiPeserta(p1)}
                    </div>
                </div>
                <div class="participant ${bye2 ? 'bye' : ''} ${!p2 && !label2 ? 'pending' : ''}">
                    <span class="seed-name" title="${name2}">${name2}</span>
                    ${officialRandoriWinner === 'putih' ? `<span class="shrink-0 rounded border border-emerald-500/60 bg-emerald-950/50 px-1.5 py-0.5 text-[8px] font-black text-emerald-300">${officialRandoriReason === 'waza_ari_tiebreak' ? 'W · WAZA-ARI' : 'W'}</span>` : ''}
                    ${officialRandoriWinner === 'merah' ? `<span class="shrink-0 rounded border border-slate-600 bg-slate-900 px-1.5 py-0.5 text-[8px] font-black text-slate-400">L</span>` : ''}
                    <div class="flex items-center gap-1.5">
                        <input type="text" class="score-box pointer-events-none ${isAutoWin2 ? 'text-green-400 bg-green-900/40 border-green-700 font-bold' : ''}" value="${score2}" placeholder="-" readonly tabindex="-1" />
                        ${label2 ? '<span class="dojo-label">-</span>' : aksiPeserta(p2)}
                    </div>
                </div>
            </div>
        </div>`;
    };

    let matchCounter = 1;
    let round1Ids = [];
    let r1Html = '';
    let autoWinnersR1 = []; 
    // ⭐ PERBAIKAN 1: Array penampung jadwal disiapkan
    let activeMatchups = []; 

    for (let i = 0; i < jumlahMatch; i++) {
        const id = matchCounter++;
        round1Ids.push(id);
        const hasRight = (jumlahMatch > 1);
        const hasLeft = false;
        const vertH = (jumlahMatch > 1 && i % 2 === 0) ? 138 : 0;
        
        r1Html += `<div class="bracket-group">${matchCard(id, matches[i].p1, matches[i].p2, 'wb', 'R1', '', '', hasRight, hasLeft, vertH)}</div>`;
        
        if (matches[i].p1 && !matches[i].p1.bye && matches[i].p2 && matches[i].p2.bye) {
            autoWinnersR1[id] = matches[i].p1; 
        } else if (matches[i].p1 && matches[i].p1.bye && matches[i].p2 && !matches[i].p2.bye) {
            autoWinnersR1[id] = matches[i].p2; 
        }

        // ⭐ PERBAIKAN 2: Push ke jadwal untuk penyisihan Ronde 1
        let n1 = matches[i].p1 ? namaPeserta(matches[i].p1) : 'BYE';
        let n2 = matches[i].p2 ? namaPeserta(matches[i].p2) : 'BYE';
        activeMatchups.push({ match_id: `G-${id}`, atlet_merah: n1, atlet_putih: n2 });
    }

    let headingsHtml = '<span>ROUND 1</span>';
    let htmlRounds = `<div class="round round-se-r1">${r1Html}</div>`;

    let sisaMatch = jumlahMatch / 2;
    let prevIds = round1Ids;
    let roundIndex = 2;

    while (sisaMatch >= 1) {
        let currIds = [];
        let roundHtml = '';
        let stageName = (sisaMatch === 1) ? 'FINAL' : ((sisaMatch === 2) ? 'SEMIFINAL' : `ROUND ${roundIndex}`);
        let roundClass = (sisaMatch === 1) ? 'round-se-f' : ((sisaMatch === 2) ? 'round-se-sf' : 'round-se-qf');
        let vertH = (sisaMatch === 2) ? 138 : ((sisaMatch === 4) ? 276 : 552);

        for (let i = 0; i < sisaMatch; i++) {
            const id = matchCounter++;
            currIds.push(id);
            const feedA = prevIds[i * 2] || 1;
            const feedB = prevIds[i * 2 + 1] || 2;
            const hasRight = (sisaMatch > 1);
            const hasLeft = true;
            const vertHeight = (sisaMatch > 1 && i % 2 === 0) ? vertH : 0;
            
            let labelFeedA = `Pemenang G-${feedA}`;
            let labelFeedB = `Pemenang G-${feedB}`;
            
            if (roundIndex === 2 && autoWinnersR1[feedA]) {
                labelFeedA = namaPeserta(autoWinnersR1[feedA]);
            }
            if (roundIndex === 2 && autoWinnersR1[feedB]) {
                labelFeedB = namaPeserta(autoWinnersR1[feedB]);
            }

            roundHtml += `<div class="bracket-group">${matchCard(id, null, null, 'wb', stageName, labelFeedA, labelFeedB, hasRight, hasLeft, vertHeight)}</div>`;
            
            // ⭐ PERBAIKAN 3: Push ke jadwal untuk ronde selanjutnya (termasuk G9, G10, dst)
            activeMatchups.push({ match_id: `G-${id}`, atlet_merah: labelFeedA, atlet_putih: labelFeedB });
        }

        headingsHtml += `<span>${stageName}</span>`;
        htmlRounds += `<div class="round ${roundClass}">${roundHtml}</div>`;
        prevIds = currIds;
        sisaMatch = sisaMatch / 2;
        roundIndex++;
    }

    let fullHtml = `<div class="w-full animate-fade-in bracket-page">
        <div class="flex items-center gap-3 mb-3">
            <span class="w-2.5 h-2.5 rounded-full bg-blue-500 shadow-[0_0_10px_#3b82f6]"></span>
            <h3 class="text-white font-black uppercase tracking-wider text-xs">BAGAN SISTEM GUGUR TUNGGAL (${baganSize} TEAM STANDARD)</h3>
        </div>
        <div class="bracket-container classic-bracket-container se-bracket">
            <div class="bracket-headings">${headingsHtml}</div>
            <div class="bracket classic-bracket">${htmlRounds}</div>
        </div>
    </div>`;
    canvas.innerHTML = fullHtml;

    // Sinkronisasi rundown memakai mapping G-x yang sama dengan bagan yang sedang tampil.
    try {
        if (typeof sudahDiundiDb !== 'undefined' && sudahDiundiDb && typeof kelasIdTerpilih !== 'undefined') {
            syncRundownFromBagan(activeMatchups);
        }
    } catch (err) {}

    if (typeof broadcastCurrentState === 'function') broadcastCurrentState();
}
// FUNGSI EVALUASI DINAMIS (SUPPORT BYE BERPASANGAN/BEREGU)
            const getOutcome = (id, n1, n2) => {
                let w = null, l = null;
                if (!n1 || !n2 || n1.includes('Pemenang') || n2.includes('Pemenang') || n1.includes('Kalah') || n2.includes('Kalah')) return { w, l };
                
                                const dqData = (typeof dbRandoriDqOutcomes !== 'undefined' && Array.isArray(dbRandoriDqOutcomes))
                    ? dbRandoriDqOutcomes.find(r => String(r.match_id || '').toUpperCase() === `G-${id}`)
                    : null;
                const dqWinner = dqData ? String(dqData.winner_sudut || '').toLowerCase() : '';
                if (dqWinner === 'merah') return { w: n1, l: n2, dq: true };
                if (dqWinner === 'putih') return { w: n2, l: n1, dq: true };

                const n1Dq = isRandoriDqParticipantName(n1);
                const n2Dq = isRandoriDqParticipantName(n2);
                if (n1Dq && !n2Dq) return { w: n2, l: n1, dq: true, inheritedDq: true };
                if (n2Dq && !n1Dq) return { w: n1, l: n2, dq: true, inheritedDq: true };

                const randoriOfficial = (typeof dbRandoriOutcomes !== 'undefined' && Array.isArray(dbRandoriOutcomes))
                    ? dbRandoriOutcomes.find(r => String(r.match_id || '').toUpperCase() === `G-${id}`)
                    : null;
                const randoriWinner = randoriOfficial ? String(randoriOfficial.winner_sudut || '').toLowerCase() : '';
                if (randoriWinner === 'merah') return { w: n1, l: n2, official: true, reason: randoriOfficial.decision_reason || '' };
                if (randoriWinner === 'putih') return { w: n2, l: n1, official: true, reason: randoriOfficial.decision_reason || '' };

// Deteksi BYE tunggal maupun "BYE & -"
                const isN1Bye = n1 === 'BYE' || n1.includes('BYE &');
                const isN2Bye = n2 === 'BYE' || n2.includes('BYE &');

                if (!isN1Bye && isN2Bye) { w = n1; l = n2; }
                else if (isN1Bye && !isN2Bye) { w = n2; l = n1; }
                else if (typeof dbScores !== 'undefined' && Array.isArray(dbScores)) {
                    const data = dbScores.find(s => s.match_id === `G-${id}`);
                    if (data && data.skor_merah !== null && data.skor_putih !== null && data.skor_merah !== '' && data.skor_putih !== '') {
                        const sM = parseFloat(data.skor_merah);
                        const sP = parseFloat(data.skor_putih);
                        
                        if (sM > sP) { w = n1; l = n2; }
                        else if (sP > sM) { w = n2; l = n1; }
                    }
                }
                return { w, l };
            };
        function renderDoubleElimination(peserta, canvas) {
            let activeScores = [];
            if (typeof dbScores !== 'undefined' && Array.isArray(dbScores)) {
                activeScores = dbScores;
            }

            let p = [...peserta];
            while(p.length < 8) {
                p.push({ nama: 'BYE', bye: true, dojo: '' });
            }

            const namaPeserta = (item) => {
                if (!item) return 'BYE';
                if (typeof isBerpasangan !== 'undefined' && isBerpasangan) return `${escapeHtmlDetail(item.nama || '-')} &amp; ${escapeHtmlDetail(item.nama_atlet_2 || '-')}`;
                if (typeof isBeregu !== 'undefined' && isBeregu) return escapeHtmlDetail(item.nama);
                return escapeHtmlDetail(item.nama);
            };
            
            const dojoPeserta = (item) => item ? escapeHtmlDetail(item.dojo || '') : '';
            
            const aksiPeserta = (item) => {
                if (!item || item.bye) return `<span class="dojo-label">-</span>`;
                if (typeof isBeregu !== 'undefined' && isBeregu) {
                    return `<button type="button" class="participant-detail-btn" title="Detail" data-kontingen="${escapeHtmlDetail(item.nama || '-')}" data-anggota="${escapeHtmlDetail(item.anggota_regu || '-')}" onclick="event.stopPropagation(); bukaDetailBagan(this)">Detail</button>`;
                }
                return `<span class="dojo-label">${dojoPeserta(item) || '-'}</span>`;
            };

            // V27 - RUNDOWN AUTHORITATIVE PARTICIPANT RESOLVER
            // Input Penilaian sudah mengisi peserta turunan G-5..G-15 setelah hasil sah.
            // Jika rundown sudah memiliki nama nyata, Drawing WAJIB memakainya dan tidak
            // menghitung ulang peserta hanya dari rantai resolver browser.
            const isDependencyPlaceholder = (value) => /^(?:Pemenang|Kalah)\s+G-?\s*\d+$/i.test(String(value || '').replace(/&amp;/g, '&').trim());
            const safeStoredName = (value) => {
                const raw = String(value || '').trim();
                return raw ? escapeHtmlDetail(raw) : '';
            };
            const getRundownPair = (id, fallbackMerah, fallbackPutih) => {
                const row = (typeof dbRundownMatchups !== 'undefined' && Array.isArray(dbRundownMatchups))
                    ? dbRundownMatchups.find(r => String(r.match_id || '').toUpperCase() === `G-${id}`)
                    : null;
                const storedMerah = row ? safeStoredName(row.atlet_merah) : '';
                const storedPutih = row ? safeStoredName(row.atlet_putih) : '';
                return {
                    r: (storedMerah && !isDependencyPlaceholder(storedMerah)) ? storedMerah : fallbackMerah,
                    b: (storedPutih && !isDependencyPlaceholder(storedPutih)) ? storedPutih : fallbackPutih,
                    rk: row ? String(row.kontingen_merah || '') : '',
                    bk: row ? String(row.kontingen_putih || '') : ''
                };
            };

            // PENCARI SKOR EMBU OTOMATIS BERBASIS JS (MENGHINDARI KESULITAN PHP)
            const getEmbuScoreByName = (name) => {
                if (!name || name.includes('Pemenang') || name.includes('Kalah') || name.includes('BYE')) return '';
                let cleanName = name.replace(/&amp;/g, '&').trim();
                
                // Cari peserta berdasarkan kecocokan nama di daftar peserta
                let found = p.find(item => {
                    if (!item || item.bye) return false;
                    let fullName = namaPeserta(item).replace(/&amp;/g, '&').trim();
                    return fullName.toLowerCase() === cleanName.toLowerCase() || cleanName.toLowerCase().includes(fullName.toLowerCase()) || fullName.toLowerCase().includes(cleanName.toLowerCase());
                });

                if (found && typeof dbEmbuScores !== 'undefined' && Array.isArray(dbEmbuScores)) {
                    let scoreRec = dbEmbuScores.find(s => s.peserta_id == found.id);
                    if (scoreRec && scoreRec.total_nilai) {
                        return parseFloat(scoreRec.total_nilai);
                    }
                }
                return '';
            };

            const getOutcome = (id, n1, n2) => {
                let w = null, l = null;
                if (!n1 || !n2 || n1.includes('Pemenang') || n2.includes('Pemenang') || n1.includes('Kalah') || n2.includes('Kalah')) return { w, l };
                
                const dqData = (typeof dbRandoriDqOutcomes !== 'undefined' && Array.isArray(dbRandoriDqOutcomes))
                    ? dbRandoriDqOutcomes.find(r => String(r.match_id || '').toUpperCase() === `G-${id}`)
                    : null;
                const dqWinner = dqData ? String(dqData.winner_sudut || '').toLowerCase() : '';
                // DQ V2: pada game tempat DQ diputuskan, atlet DQ tetap menjadi LOSER
                // sehingga namanya benar-benar turun ke Loser Bracket.
                if (dqWinner === 'merah') return { w: n1, l: n2, dq: true };
                if (dqWinner === 'putih') return { w: n2, l: n1, dq: true };

                // Jika nama atlet DQ muncul pada game Loser Bracket berikutnya,
                // lawannya menang otomatis tanpa input skor.
                const n1Dq = isRandoriDqParticipantName(n1);
                const n2Dq = isRandoriDqParticipantName(n2);
                if (n1Dq && !n2Dq) return { w: n2, l: n1, dq: true, inheritedDq: true };
                if (n2Dq && !n1Dq) return { w: n1, l: n2, dq: true, inheritedDq: true };
                if (n1Dq && n2Dq) return { w: 'BYE', l: 'BYE', dq: true, inheritedDq: true };

                // Outcome resmi Randori mengalahkan fallback skor saat total sama.
                const randoriOfficial = (typeof dbRandoriOutcomes !== 'undefined' && Array.isArray(dbRandoriOutcomes))
                    ? dbRandoriOutcomes.find(r => String(r.match_id || '').toUpperCase() === `G-${id}`)
                    : null;
                const randoriWinner = randoriOfficial ? String(randoriOfficial.winner_sudut || '').toLowerCase() : '';
                if (randoriWinner === 'merah') return { w: n1, l: n2, official: true, reason: randoriOfficial.decision_reason || '' };
                if (randoriWinner === 'putih') return { w: n2, l: n1, official: true, reason: randoriOfficial.decision_reason || '' };
                
                const isN1Bye = n1 === 'BYE' || n1.includes('BYE &');
                const isN2Bye = n2 === 'BYE' || n2.includes('BYE &');

                // BYE PROPAGATION V1:
                // BYE vs BYE bukan pertandingan yang menunggu hasil. Jalurnya dianggap
                // kosong dan selesai otomatis agar game turunan tidak macet menunggu
                // "Pemenang G-x" yang tidak akan pernah terbentuk.
                if (isN1Bye && isN2Bye) { w = 'BYE'; l = 'BYE'; }
                else if (!isN1Bye && isN2Bye) { w = n1; l = n2; }
                else if (isN1Bye && !isN2Bye) { w = n2; l = n1; }
                else {
                    // EMBU AUTHORITATIVE OUTCOME:
                    // jangan tentukan pemenang hanya dari besar-kecil total. Pada tie-break
                    // total dapat sama, sedangkan hasil_embu.pemenang sudah sah Merah/Putih.
                    const official = (typeof dbEmbuOutcomes !== 'undefined' && Array.isArray(dbEmbuOutcomes))
                        ? dbEmbuOutcomes.find(r => String(r.match_id || '').toUpperCase() === `G-${id}`)
                        : null;
                    const officialWinner = official ? String(official.pemenang || '').toLowerCase() : '';

                    if (officialWinner === 'merah') {
                        w = n1; l = n2;
                    } else if (officialWinner === 'putih') {
                        w = n2; l = n1;
                    } else {
                        // Fallback lama tetap dipertahankan untuk Randori / data Embu lama
                        // yang belum mempunyai keputusan pemenang tersimpan.
                        const data = activeScores.find(s => s.match_id === `G-${id}`);
                        let sM = data && data.skor_merah !== null && data.skor_merah !== '' ? parseFloat(data.skor_merah) : getEmbuScoreByName(n1);
                        let sP = data && data.skor_putih !== null && data.skor_putih !== '' ? parseFloat(data.skor_putih) : getEmbuScoreByName(n2);
                        
                        if (sM !== '' && sP !== '' && !isNaN(sM) && !isNaN(sP)) {
                            if (sM > sP) { w = n1; l = n2; }
                            else if (sP > sM) { w = n2; l = n1; }
                        }
                    }
                }
                return { w, l };
            };

            const matchCard = (id, p1, p2, type, stage, seedNo1, seedNo2, label1, label2, hasRight = false, hasLeft = false, vertHeight = 0, kontingen1 = '', kontingen2 = '') => {
                let name1 = label1 || (p1 ? namaPeserta(p1) : 'BYE');
                let name2 = label2 || (p2 ? namaPeserta(p2) : 'BYE');
                
                const isN1Bye = name1 === 'BYE' || name1.includes('BYE &');
                const isN2Bye = name2 === 'BYE' || name2.includes('BYE &');
                
                let isAutoWin1 = (!isN1Bye && !name1.includes('Pemenang') && !name1.includes('Kalah') && isN2Bye);
                let isAutoWin2 = (isN1Bye && !isN2Bye && !name2.includes('Pemenang') && !name2.includes('Kalah'));
                
                let score1 = isAutoWin1 ? 'W' : '';
                let score2 = isAutoWin2 ? 'W' : '';
                
                // PATCH V32: peserta turunan G-5 s.d. G-15 memakai label1/label2
                // sehingga kode lama selalu menampilkan kontingen sebagai "-".
                // Kontingen sudah dibawa getRundownPair() melalui rk/bk; ini hanya
                // memperbaiki PRESENTASI tanpa mengubah peserta, skor, atau jalur bracket.
                const resolveKontingenLabel = (nama, kontingenTersimpan = '') => {
                    const stored = String(kontingenTersimpan || '').trim();
                    if (stored) return escapeHtmlDetail(stored);

                    const raw = String(nama || '').replace(/&amp;/g, '&').trim();
                    if (!raw || raw === 'BYE' ||
                        /^(?:Pemenang|Kalah)\s+G-?\s*\d+$/i.test(raw) ||
                        /^Juara\s+/i.test(raw)) return '';

                    const found = p.find(item => {
                        if (!item || item.bye) return false;
                        const fullName = String(namaPeserta(item) || '').replace(/&amp;/g, '&').trim();
                        return fullName.toLowerCase() === raw.toLowerCase();
                    });
                    return found ? dojoPeserta(found) : '';
                };

                const matchData = activeScores.find(s => s.match_id === `G-${id}`);
                const dqMatch = (typeof dbRandoriDqOutcomes !== 'undefined' && Array.isArray(dbRandoriDqOutcomes))
                    ? dbRandoriDqOutcomes.find(r => String(r.match_id || '').toUpperCase() === `G-${id}`)
                    : null;
                const officialRandoriMatch = (typeof dbRandoriOutcomes !== 'undefined' && Array.isArray(dbRandoriOutcomes))
                    ? dbRandoriOutcomes.find(r => String(r.match_id || '').toUpperCase() === `G-${id}`)
                    : null;
                const officialRandoriWinner = officialRandoriMatch ? String(officialRandoriMatch.winner_sudut || '').toLowerCase() : '';
                const officialRandoriReason = officialRandoriMatch ? String(officialRandoriMatch.decision_reason || '') : '';
                const dqSide = dqMatch ? String(dqMatch.sudut_dq || '').toLowerCase() : '';
                const dqName1 = isRandoriDqParticipantName(name1);
                const dqName2 = isRandoriDqParticipantName(name2);

                
                if (!isAutoWin1) {
                    if (matchData && matchData.skor_merah) {
                        score1 = matchData.skor_merah;
                    } else {
                        let s = getEmbuScoreByName(name1);
                        if (s !== '' && !isNaN(s)) score1 = Number(s).toFixed(2);
                    }
                }

                if (!isAutoWin2) {
                    if (matchData && matchData.skor_putih) {
                        score2 = matchData.skor_putih;
                    } else {
                        let s = getEmbuScoreByName(name2);
                        if (s !== '' && !isNaN(s)) score2 = Number(s).toFixed(2);
                    }
                }

                if (dqName1 && !dqName2) {
                    score1 = 'DQ';
                    score2 = 'W';
                    isAutoWin2 = true;
                } else if (dqName2 && !dqName1) {
                    score1 = 'W';
                    score2 = 'DQ';
                    isAutoWin1 = true;
                } else if (dqName1 && dqName2) {
                    score1 = 'DQ';
                    score2 = 'DQ';
                } else if (dqSide === 'merah') {
                    score1 = 'DQ';
                    score2 = 'W';
                } else if (dqSide === 'putih') {
                    score1 = 'W';
                    score2 = 'DQ';
                }

                let linesHtml = '';
                if (hasLeft) linesHtml += `<div class="line-left"></div>`;
                if (hasRight) linesHtml += `<div class="line-right"></div>`;
                if (vertHeight > 0) linesHtml += `<div class="line-vertical" style="height: ${vertHeight}px;"></div>`;

                return `
                <div class="match-slot">
                    ${linesHtml}
                    <div class="matchup ${type}-box" data-match="${id}">
                        <div class="matchup-header">
                            <span class="match-number">G-${id}</span>
                            <span class="match-stage">${stage}</span>
                        </div>
                        <div class="participant ${(isN1Bye) ? 'bye' : ''} ${(!p1 && !label1) || name1.includes('Pemenang') || name1.includes('Kalah') ? 'pending' : ''}">
                            <div class="min-w-0 flex-1 flex items-center gap-2">
                                <span class="seed-name ${dqName1 ? 'line-through decoration-2 decoration-rose-500 text-rose-300' : ''}" title="${name1}">${name1}</span>
                                ${dqName1 ? `<span class="shrink-0 rounded border border-rose-500/60 bg-rose-950/60 px-1.5 py-0.5 text-[8px] font-black text-rose-300">DQ</span>` : ''}
                                ${officialRandoriWinner === 'merah' ? `<span class="shrink-0 rounded border border-emerald-500/60 bg-emerald-950/50 px-1.5 py-0.5 text-[8px] font-black text-emerald-300">${officialRandoriReason === 'waza_ari_tiebreak' ? 'W · WAZA-ARI' : 'W'}</span>` : ''}
                                ${officialRandoriWinner === 'putih' ? `<span class="shrink-0 rounded border border-slate-600 bg-slate-900 px-1.5 py-0.5 text-[8px] font-black text-slate-400">L</span>` : ''}
                                ${seedNo1 ? `<span class="shrink-0 rounded border border-amber-500/40 bg-amber-950/30 px-1.5 py-0.5 text-[8px] font-black text-amber-300">UND. #${seedNo1}</span>` : ''}
                            </div>
                            <div class="flex items-center gap-1.5">
                                <input type="text" class="score-box pointer-events-none ${isAutoWin1 ? 'text-green-400 bg-green-900/40 border-green-700 font-bold' : ''}" value="${score1}" placeholder="-" readonly tabindex="-1" />
                                ${label1 ? `<span class="dojo-label">${resolveKontingenLabel(name1, kontingen1) || '-'}</span>` : aksiPeserta(p1)}
                            </div>
                        </div>
                        <div class="participant ${(isN2Bye) ? 'bye' : ''} ${(!p2 && !label2) || name2.includes('Pemenang') || name2.includes('Kalah') ? 'pending' : ''}">
                            <div class="min-w-0 flex-1 flex items-center gap-2">
                                <span class="seed-name ${dqName2 ? 'line-through decoration-2 decoration-rose-500 text-rose-300' : ''}" title="${name2}">${name2}</span>
                                ${dqName2 ? `<span class="shrink-0 rounded border border-rose-500/60 bg-rose-950/60 px-1.5 py-0.5 text-[8px] font-black text-rose-300">DQ</span>` : ''}
                                ${officialRandoriWinner === 'putih' ? `<span class="shrink-0 rounded border border-emerald-500/60 bg-emerald-950/50 px-1.5 py-0.5 text-[8px] font-black text-emerald-300">${officialRandoriReason === 'waza_ari_tiebreak' ? 'W · WAZA-ARI' : 'W'}</span>` : ''}
                                ${officialRandoriWinner === 'merah' ? `<span class="shrink-0 rounded border border-slate-600 bg-slate-900 px-1.5 py-0.5 text-[8px] font-black text-slate-400">L</span>` : ''}
                                ${seedNo2 ? `<span class="shrink-0 rounded border border-amber-500/40 bg-amber-950/30 px-1.5 py-0.5 text-[8px] font-black text-amber-300">UND. #${seedNo2}</span>` : ''}
                            </div>
                            <div class="flex items-center gap-1.5">
                                <input type="text" class="score-box pointer-events-none ${isAutoWin2 ? 'text-green-400 bg-green-900/40 border-green-700 font-bold' : ''}" value="${score2}" placeholder="-" readonly tabindex="-1" />
                                ${label2 ? `<span class="dojo-label">${resolveKontingenLabel(name2, kontingen2) || '-'}</span>` : aksiPeserta(p2)}
                            </div>
                        </div>
                    </div>
                </div>`;
            };

            let s1 = p[0], s8 = p[7], s4 = p[3], s5 = p[4];
            let s3 = p[2], s6 = p[5], s2 = p[1], s7 = p[6];

            let m1 = getOutcome(1, namaPeserta(s1), namaPeserta(s8));
            let m2 = getOutcome(2, namaPeserta(s4), namaPeserta(s5));
            let m3 = getOutcome(3, namaPeserta(s3), namaPeserta(s6));
            let m4 = getOutcome(4, namaPeserta(s2), namaPeserta(s7));

            // V27: untuk seluruh game turunan, pasangan yang SUDAH NYATA di rundown
            // lebih authoritative daripada hasil rekonstruksi browser.
            const p5 = getRundownPair(5, m1.l, m3.l);
            const p6 = getRundownPair(6, m2.l, m4.l);
            const p7 = getRundownPair(7, m1.w, m2.w);
            const p8 = getRundownPair(8, m3.w, m4.w);

            let m5 = getOutcome(5, p5.r, p5.b);
            let m6 = getOutcome(6, p6.r, p6.b);
            let m7 = getOutcome(7, p7.r, p7.b);
            let m8 = getOutcome(8, p8.r, p8.b);

            // LOSER BRACKET CROSS HANYA SAAT AWAL TURUN:
            // G-5 mempertemukan kalah jalur G-1 dengan kalah jalur G-3.
            // G-6 mempertemukan kalah jalur G-2 dengan kalah jalur G-4.
            // Setelah LB Round 1, jalur kembali lurus agar crossover tidak
            // berulang pada ronde berikutnya.
            const p9 = getRundownPair(9, m7.l, m5.w);
            const p10 = getRundownPair(10, m6.w, m8.l);
            const p11 = getRundownPair(11, m7.w, m8.w);
            let m9 = getOutcome(9, p9.r, p9.b);
            let m10 = getOutcome(10, p10.r, p10.b);
            let m11 = getOutcome(11, p11.r, p11.b);

            const p12 = getRundownPair(12, m9.w, m10.w);
            let m12 = getOutcome(12, p12.r, p12.b);
            const p13 = getRundownPair(13, m12.w, m11.l);
            let m13 = getOutcome(13, p13.r, p13.b);
            const p14 = getRundownPair(14, m11.w, m13.w);
            let m14 = getOutcome(14, p14.r, p14.b);
            const p15 = getRundownPair(15, m14.w, m14.l);

            let html = `
            <div class="w-full animate-fade-in space-y-8 bracket-page">
                <section class="bracket-section">
                    <div class="flex items-center gap-3 mb-3">
                        <span class="w-2.5 h-2.5 rounded-full bg-blue-500 shadow-[0_0_10px_#3b82f6]"></span>
                        <h3 class="text-white font-black uppercase tracking-wider text-xs">WINNER BRACKET</h3>
                    </div>
                    <div class="bracket-container classic-bracket-container">
                        <div class="bracket-headings"><span>ROUND 1</span><span>SEMI FINAL</span><span>FINAL</span></div>
                        <div class="bracket classic-bracket">
                            <div class="round round-r1">
                                <div class="bracket-group">${matchCard(1, s1, s8, 'wb', 'R1', 1, 8, '', '', true, false, 138)}</div>
                                <div class="bracket-group">${matchCard(2, s4, s5, 'wb', 'R1', 4, 5, '', '', true, false, 0)}</div>
                                <div class="bracket-group">${matchCard(3, s3, s6, 'wb', 'R1', 3, 6, '', '', true, false, 138)}</div>
                                <div class="bracket-group">${matchCard(4, s2, s7, 'wb', 'R1', 2, 7, '', '', true, false, 0)}</div>
                            </div>
                            <div class="round round-qf">
                                <div class="bracket-group">${matchCard(7, null, null, 'wb', 'SF', '', '', p7.r || 'Pemenang G-1', p7.b || 'Pemenang G-2', true, true, 276, p7.rk, p7.bk)}</div>
                                <div class="bracket-group">${matchCard(8, null, null, 'wb', 'SF', '', '', p8.r || 'Pemenang G-3', p8.b || 'Pemenang G-4', true, true, 0, p8.rk, p8.bk)}</div>
                            </div>
                            <div class="round round-sf">
                                <div class="bracket-group">${matchCard(11, null, null, 'wb final-box', 'WB FINAL', '', '', p11.r || 'Pemenang G-7', p11.b || 'Pemenang G-8', false, true, 0, p11.rk, p11.bk)}</div>
                            </div>
                        </div>
                    </div>
                </section>

                <section class="bracket-section pt-4">
                    <div class="flex items-center gap-3 mb-3">
                        <span class="w-2.5 h-2.5 rounded-full bg-amber-500 shadow-[0_0_10px_#f59e0b]"></span>
                        <h3 class="text-white font-black uppercase tracking-wider text-xs">LOSER BRACKET</h3>
                    </div>
                    <div class="bracket-container classic-bracket-container losers-container">
                        <div class="bracket-headings"><span>LB ROUND 1</span><span>LB ROUND 2</span><span>LB ROUND 3</span><span>LB FINAL</span></div>
                        <div class="bracket classic-bracket losers-bracket">
                            <div class="round round-r1">
                                <div class="bracket-group">${matchCard(5, null, null, 'lb', 'LB R1', '', '', p5.r || 'Kalah G-1', p5.b || 'Kalah G-3', true, false, 0, p5.rk, p5.bk)}</div>
                                <div class="bracket-group">${matchCard(6, null, null, 'lb', 'LB R1', '', '', p6.r || 'Kalah G-2', p6.b || 'Kalah G-4', true, false, 0, p6.rk, p6.bk)}</div>
                            </div>
                            <div class="round round-r1">
                                <div class="bracket-group">${matchCard(9, null, null, 'lb', 'LB R2', '', '', p9.r || 'Kalah G-7', p9.b || 'Pemenang G-5', true, true, 138, p9.rk, p9.bk)}</div>
                                <div class="bracket-group">${matchCard(10, null, null, 'lb', 'LB R2', '', '', p10.r || 'Pemenang G-6', p10.b || 'Kalah G-8', true, true, 0, p10.rk, p10.bk)}</div>
                            </div>
                            <div class="round round-qf">
                                <div class="bracket-group">${matchCard(12, null, null, 'lb', 'LB R3', '', '', p12.r || 'Pemenang G-9', p12.b || 'Pemenang G-10', true, true, 0, p12.rk, p12.bk)}</div>
                            </div>
                            <div class="round round-qf">
                                <div class="bracket-group">${matchCard(13, null, null, 'lb final-box', 'LB FINAL', '', '', p13.r || 'Pemenang G-12', p13.b || 'Kalah G-11', false, true, 0, p13.rk, p13.bk)}</div>
                            </div>
                        </div>
                    </div>
                </section>

                <section class="bracket-section pt-4 border-t border-bordergray">
                    <div class="flex items-center gap-3 mb-3">
                        <span class="w-2.5 h-2.5 rounded-full bg-emerald-500 shadow-[0_0_10px_#10b981]"></span>
                        <h3 class="text-white font-black uppercase tracking-wider text-xs">GRAND FINAL</h3>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6 max-w-3xl">
                        <div>${matchCard(14, null, null, 'gf', 'FINAL UTAMA', '', '', p14.r || 'Juara Winner (G-11)', p14.b || 'Juara Loser (G-13)', false, false, 0, p14.rk, p14.bk)}</div>
                        <div>${matchCard(15, null, null, 'gf', 'GRAND FINAL (JIKA PERLU)', '', '', p15.r || 'Pemenang G-14', p15.b || 'Kalah G-14', false, false, 0, p15.rk, p15.bk)}</div>
                    </div>
                </section>
            </div>`;

            canvas.innerHTML = html;

            try {
                // Fungsi helper agar nama atlet terekstrak dengan benar menjadi teks murni
                const getNama = (obj, fallback) => {
                    if (!obj) return fallback;
                    if (typeof obj === 'string') return obj;
                    if (obj.nama) return namaPeserta(obj);
                    return fallback;
                };

                const getDojoByName = (name) => {
                    const raw = String(name || '').replace(/&amp;/g, '&').trim();
                    if (!raw || raw === 'BYE' || raw.includes('Pemenang G-') || raw.includes('Kalah G-') || raw.includes('Juara ')) return '';
                    const found = p.find(item => {
                        if (!item || item.bye) return false;
                        const nm = String(namaPeserta(item) || '').replace(/&amp;/g, '&').trim();
                        return nm.toLowerCase() === raw.toLowerCase();
                    });
                    return found ? String(found.dojo || '') : '';
                };

                const makeMatchup = (matchId, merah, putih) => ({
                    match_id: matchId,
                    atlet_merah: merah,
                    kontingen_merah: getDojoByName(merah),
                    atlet_putih: putih,
                    kontingen_putih: getDojoByName(putih)
                });

                let activeMatchups = [
                    makeMatchup('G-1', getNama(s1, 'BYE'), getNama(s8, 'BYE')),
                    makeMatchup('G-2', getNama(s4, 'BYE'), getNama(s5, 'BYE')),
                    makeMatchup('G-3', getNama(s3, 'BYE'), getNama(s6, 'BYE')),
                    makeMatchup('G-4', getNama(s2, 'BYE'), getNama(s7, 'BYE')),
                    makeMatchup('G-5', p5.r || 'Kalah G-1', p5.b || 'Kalah G-3'),
                    makeMatchup('G-6', p6.r || 'Kalah G-2', p6.b || 'Kalah G-4'),
                    makeMatchup('G-7', p7.r || 'Pemenang G-1', p7.b || 'Pemenang G-2'),
                    makeMatchup('G-8', p8.r || 'Pemenang G-3', p8.b || 'Pemenang G-4'),
                    makeMatchup('G-9', p9.r || 'Kalah G-7', p9.b || 'Pemenang G-5'),
                    makeMatchup('G-10', p10.r || 'Pemenang G-6', p10.b || 'Kalah G-8'),
                    makeMatchup('G-11', p11.r || 'Pemenang G-7', p11.b || 'Pemenang G-8'),
                    makeMatchup('G-12', p12.r || 'Pemenang G-9', p12.b || 'Pemenang G-10'),
                    makeMatchup('G-13', p13.r || 'Pemenang G-12', p13.b || 'Kalah G-11'),
                    makeMatchup('G-14', p14.r || 'Pemenang G-11', p14.b || 'Pemenang G-13'),
                    makeMatchup('G-15', p15.r || 'Pemenang G-14', p15.b || 'Kalah G-14')
                ];

                if (sudahDiundiDb) {
                    syncRundownFromBagan(activeMatchups);
                }
            } catch (err) {}

            broadcastCurrentState();
        }

        function renderSistemEmbu(pesertaAwal, canvas, sistem, gunakanUrutanTersimpan = false) {
            let html = `<div class="w-full animate-fade-in"><h3 class="text-white font-extrabold mb-4 border-b border-bordergray pb-2 uppercase tracking-widest text-xs">Pengundian Urutan Tampil Embu (Final Langsung)</h3>`;
            const finalDraw = gunakanUrutanTersimpan ? [...pesertaAwal] : acakArray(pesertaAwal);
            payloadDrawingSaatIni = finalDraw.map((p, idx) => ({ id: p.id, nomor_undian: idx + 1, babak: 'FINAL_LANGSUNG' }));
            html += buatTabelPool('URUTAN TAMPIL FINAL EMBU', finalDraw);
            html += `</div>`;
            canvas.innerHTML = html;
            if (sudahDiundiDb || Number(drawingAuditCounts.main || 0) >= 3) {
                tampilkanTombolSimpan();
            } else {
                const actionSave = document.getElementById('action-save');
                if (actionSave) actionSave.classList.add('hidden');
            }
            toggleDownloadBtn(true);
            broadcastCurrentState();
        }

        function buatTabelPool(judul, data) {
            let t = `<div class="bg-cardbg border border-bordergray rounded-lg overflow-hidden shadow-xl">
                        <div class="bg-sidebarbg border-b border-bordergray px-4 py-3 font-black text-white text-xs tracking-widest">${judul}</div>
                        <div class="overflow-x-auto">
                        <table class="w-full text-sm text-left">
                            <thead class="text-[10px] text-gray-400 uppercase bg-[#0b121d]">
                                <tr>
                                    <th class="px-4 py-3 w-16 text-center">No Tampil</th>
                                    <th class="px-4 py-3">Nama Kenshi / Regu / Kontingen</th>
                                    <th class="px-4 py-3 w-32 text-center">Total Nilai</th>
                                </tr>
                            </thead>
                            <tbody>`;
            data.forEach((p, i) => {
                let noUndiTampil = p.nomor_undian > 0 ? p.nomor_undian : (i + 1);
                let infoPeserta = isBerpasangan
                    ? `${escapeHtmlDetail(p.nama || '-')} &amp; ${escapeHtmlDetail(p.nama_atlet_2 || '-')}`
                    : escapeHtmlDetail(p.nama);
                let detailRegu = isBeregu
                    ? `<button type="button" class="participant-detail-btn mt-2" data-kontingen="${escapeHtmlDetail(p.nama || '-')}" data-anggota="${escapeHtmlDetail(p.anggota_regu || '-')}" onclick="bukaDetailBagan(this)">Detail</button>`
                    : '';
                
                // Tarik data nilai Embu dari database
                let nilaiTotal = '-';
                if (typeof dbEmbuScores !== 'undefined' && Array.isArray(dbEmbuScores)) {
                    const embuData = dbEmbuScores.find(s => s.peserta_id == p.id);
                    if (embuData && embuData.total_nilai) {
                        nilaiTotal = parseFloat(embuData.total_nilai).toFixed(2);
                    }
                }
                
                t += `<tr class="border-b border-bordergray last:border-0 hover:bg-sidebarbg transition-colors">
                        <td class="px-4 py-3 font-black text-kempo_red text-center text-base">#${noUndiTampil}</td>
                        <td class="px-4 py-3">
                            <div class="text-white font-semibold text-xs">${infoPeserta}</div>
                            ${detailRegu}
                            ${isBeregu ? '' : `<div class="text-[10px] text-gray-400 uppercase font-bold tracking-wider mt-0.5">${escapeHtmlDetail(p.dojo || '-')}</div>`}
                        </td>
                        <td class="px-4 py-3 text-center">
                            <span class="inline-block bg-[#090e18] border border-bordergray text-amber-400 font-mono font-black text-sm px-3 py-1.5 rounded shadow-inner">${nilaiTotal}</span>
                        </td>
                      </tr>`;
            });
            t += `</tbody></table></div></div>`;
            return t;
        }
    </script>
    
    <div class="fixed bottom-4 right-4 sm:bottom-5 sm:left-5 z-40">
        <a href="realtime_match.php" class="inline-flex items-center gap-2 bg-red-600 hover:bg-red-500 text-white px-3.5 py-2.5 sm:px-4 sm:py-3 rounded-xl font-black text-xs sm:text-sm shadow-2xl">LIVE MATCH CONTROL →</a>
    </div>
    <div id="toast-container" class="fixed bottom-20 sm:bottom-5 right-5 z-50 flex flex-col gap-3 pointer-events-none"></div>

    <div id="participant-detail-modal" class="hidden fixed inset-0 z-[80] items-center justify-center bg-black/75 p-4" onclick="if (event.target === this) tutupDetailBagan()">
        <div class="w-full max-w-lg rounded-xl border border-bordergray bg-cardbg shadow-2xl overflow-hidden">
            <div class="flex items-center justify-between border-b border-bordergray bg-sidebarbg px-5 py-4">
                <div>
                    <p class="text-[10px] font-black uppercase tracking-[0.18em] text-blue-400">Detail Kontingen</p>
                    <h3 id="detail-bagan-kontingen" class="mt-1 text-base font-extrabold text-white leading-snug">-</h3>
                </div>
                <button type="button" onclick="tutupDetailBagan()" class="rounded-lg border border-bordergray bg-inputbg px-3 py-2 text-xs font-black text-gray-300 hover:text-white hover:border-gray-500">✕</button>
            </div>
            <div class="px-5 py-5">
                <div class="rounded-lg border border-bordergray bg-inputbg p-4">
                    <p class="mb-2 text-[10px] font-black uppercase tracking-[0.16em] text-gray-400">Anggota Regu</p>
                    <div id="detail-bagan-anggota" class="text-sm leading-relaxed text-gray-200">-</div>
                </div>
            </div>
        </div>
    </div>
    
</body>
</html>