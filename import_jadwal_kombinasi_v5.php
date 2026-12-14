<?php
// MASSKENSHI V138.3 - IMPORT JADWAL KOMBINASI WASIT V5 (FIX BLOCK IDENTITY)
// Sumber: Jadwal_Kombinasi_Wasit_v5_NomorPartai.xlsx
// Tujuan: menerapkan Hari/Court/Jam workbook ke rundown_detail TANPA mengubah Drawing, skor, hasil, atau pengesahan.
// Prinsip keras: bila 1 blok saja tidak dapat dipetakan secara lengkap, seluruh transaksi dibatalkan.

require_once 'auth_check.php';
if (session_status() === PHP_SESSION_NONE) session_start();
require_once 'config.php';

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: login_admin.php');
    exit;
}
if (!isset($pdo) || !($pdo instanceof PDO)) {
    die('Koneksi database tidak tersedia.');
}
$dataFile = __DIR__ . '/jadwal_kombinasi_v5_data.php';
if (!is_file($dataFile)) {
    die('File jadwal_kombinasi_v5_data.php belum diupload.');
}
$V5 = require $dataFile;
if (!is_array($V5) || empty($V5['schedule'])) {
    die('Data Jadwal Kombinasi V5 tidak valid.');
}

if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

function v5h($s) {
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
}
function v5Norm($s) {
    $s = html_entity_decode((string)$s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $s = preg_replace('/\s+/u', ' ', trim($s));
    return function_exists('mb_strtoupper') ? mb_strtoupper((string)$s, 'UTF-8') : strtoupper((string)$s);
}
function v5ClockToMin($s) {
    if (!preg_match('/^(\d{1,2}):(\d{2})$/', trim((string)$s), $m)) return -1;
    return ((int)$m[1] * 60) + (int)$m[2];
}
function v5MinToClock($m) {
    $m = max(0, (int)$m);
    return sprintf('%02d:%02d', intdiv($m,60)%24, $m%60);
}
function v5GameNo(array $row) {
    $ket = (string)($row['keterangan_partai'] ?? '');
    if (preg_match('/\bG-?\s*(\d+)\b/i', $ket, $m)) return (int)$m[1];
    return 0;
}
function v5IsBye(array $row) {
    $m = strtoupper(trim((string)($row['atlet_merah'] ?? '')));
    $p = strtoupper(trim((string)($row['atlet_putih'] ?? '')));
    return ($m === 'BYE' || $p === 'BYE');
}
function v5IsConditionalResetFinal(array $row) {
    $ket = strtoupper(trim((string)($row['keterangan_partai'] ?? '')));
    return strpos($ket,'JIKA PERLU') !== false || strpos($ket,'RE-MATCH') !== false || strpos($ket,'REMATCH') !== false;
}
function v5TampilNo(array $row) {
    if (preg_match('/TAMPIL\s*NO\.?\s*(\d+)/i', (string)($row['keterangan_partai'] ?? ''), $m)) return (int)$m[1];
    return (int)($row['urutan'] ?? 0);
}
function v5EmbuStageMatches(array $row, $stage) {
    $ket = v5Norm((string)($row['keterangan_partai'] ?? ''));
    $stage = v5Norm($stage);

    if (strpos($stage,'GAME 1') !== false) return strpos($ket,'GAME 1') !== false;
    if (strpos($stage,'GAME 2') !== false) return strpos($ket,'GAME 2') !== false;

    if (preg_match('/POOL\s+([A-I])/', $stage, $m)) {
        $label = 'POOL '.$m[1];
        return strpos($ket,$label) !== false && strpos($ket,'FINAL') === false;
    }

    if ($stage === 'FINAL' || strpos($stage,'FINAL') !== false) {
        return strpos($ket,'FINAL') !== false && strpos($ket,'FINAL POOL') === false;
    }
    return false;
}
function v5SetSetting(PDO $pdo, $key, $value) {
    $st = $pdo->prepare("SELECT 1 FROM pengaturan_sistem WHERE setting_key=? LIMIT 1");
    $st->execute([$key]);
    if ($st->fetchColumn()) {
        $pdo->prepare("UPDATE pengaturan_sistem SET setting_value=? WHERE setting_key=?")->execute([(string)$value,$key]);
    } else {
        $pdo->prepare("INSERT INTO pengaturan_sistem (setting_key,setting_value) VALUES (?,?)")->execute([$key,(string)$value]);
    }
}
function v5BuildBackupPayload(PDO $pdo) {
    $cfg = $pdo->query("SELECT * FROM config_jadwal WHERE id=1 LIMIT 1")->fetch(PDO::FETCH_ASSOC) ?: [];
    $rows = $pdo->query("SELECT * FROM rundown_detail ORDER BY hari,court,urutan,id")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    return [
        'format'=>'MASSKENSHI_JADWAL_V5_PREIMPORT',
        'created_at'=>date('c'),
        'config_jadwal'=>$cfg,
        'rundown_detail'=>$rows,
    ];
}
function v5EnsureReferenceTables(PDO $pdo) {
    $pdo->exec("CREATE TABLE IF NOT EXISTS jadwal_kombinasi_v5_source (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        source_name VARCHAR(255) NOT NULL,
        source_hash VARCHAR(64) NOT NULL,
        summary_json LONGTEXT NULL,
        workbook_json LONGTEXT NULL,
        applied_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        KEY idx_jkv5_hash (source_hash)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS jadwal_kombinasi_v5_map (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        source_id BIGINT UNSIGNED NOT NULL,
        rundown_id INT NOT NULL,
        block_order INT NOT NULL,
        child_order INT NOT NULL,
        hari INT NOT NULL,
        court INT NOT NULL,
        block_start VARCHAR(5) NOT NULL,
        block_end VARCHAR(5) NOT NULL,
        class_name VARCHAR(180) NOT NULL,
        game_no INT NOT NULL,
        total_games INT NOT NULL,
        stage_name VARCHAR(180) NOT NULL,
        judges INT NOT NULL,
        jenis VARCHAR(30) NOT NULL,
        unit_count INT NOT NULL,
        block_minutes INT NOT NULL,
        KEY idx_jkv5_map_source (source_id),
        KEY idx_jkv5_map_rundown (rundown_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS jadwal_kombinasi_v5_event (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        source_id BIGINT UNSIGNED NOT NULL,
        hari INT NOT NULL,
        waktu_mulai VARCHAR(5) NOT NULL,
        waktu_selesai VARCHAR(5) NOT NULL,
        label_event VARCHAR(120) NOT NULL,
        KEY idx_jkv5_event_source (source_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS jadwal_kombinasi_v5_wasit (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        source_id BIGINT UNSIGNED NOT NULL,
        hari INT NOT NULL,
        waktu_mulai VARCHAR(5) NOT NULL,
        waktu_selesai VARCHAR(5) NOT NULL,
        kegiatan VARCHAR(180) NOT NULL,
        court_a LONGTEXT NULL,
        court_b LONGTEXT NULL,
        court_c LONGTEXT NULL,
        wasit_bertugas INT NULL,
        KEY idx_jkv5_wasit_source (source_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS jadwal_kombinasi_v5_upp (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        source_id BIGINT UNSIGNED NOT NULL,
        hari INT NOT NULL,
        nomor_urut INT NOT NULL,
        class_name VARCHAR(180) NOT NULL,
        selesai VARCHAR(5) NULL,
        emas INT NOT NULL DEFAULT 0,
        perak INT NOT NULL DEFAULT 0,
        perunggu INT NOT NULL DEFAULT 0,
        KEY idx_jkv5_upp_source (source_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

function v5PrepareMapping(PDO $pdo, array $V5) {
    $schedule = $V5['schedule'] ?? [];
    if (count($schedule) !== (int)($V5['expected']['blocks'] ?? 142)) {
        throw new RuntimeException('Data sumber tidak lengkap: jumlah blok bukan 142.');
    }

    $classes = $pdo->query("SELECT id,nama_kategori,jenis_lomba FROM master_kelas ORDER BY id")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $classByName = [];
    foreach ($classes as $c) {
        $key = v5Norm($c['nama_kategori'] ?? '');
        if ($key === '') continue;
        $classByName[$key][] = $c;
    }

    $rows = $pdo->query("SELECT * FROM rundown_detail ORDER BY id")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    if (!$rows) {
        throw new RuntimeException('rundown_detail masih kosong. Bangun rundown dari Drawing terlebih dahulu, kemudian terapkan Jadwal Kombinasi V5.');
    }

    $rowsByClass = [];
    foreach ($rows as $r) {
        $kid = (int)($r['master_kelas_id'] ?? 0);
        if ($kid > 0) $rowsByClass[$kid][] = $r;
    }

    $used = [];
    $mappedBlocks = [];
    $errors = [];
    $workbookClasses = [];

    foreach ($schedule as $slot) {
        $className = (string)$slot['nomor_pertandingan'];
        $classKey = v5Norm($className);
        $workbookClasses[$classKey] = true;

        $candidatesClass = $classByName[$classKey] ?? [];
        if (count($candidatesClass) !== 1) {
            $errors[] = 'Kelas tidak unik/tidak ditemukan: '.$className.' (ketemu '.count($candidatesClass).')';
            continue;
        }
        $class = $candidatesClass[0];
        $kid = (int)$class['id'];
        $kind = strtoupper(trim((string)$slot['jenis']));
        $stage = (string)$slot['tahap'];
        $expectedUnits = (int)$slot['unit_count'];

        $candidates = [];
        foreach (($rowsByClass[$kid] ?? []) as $r) {
            $rid = (int)($r['id'] ?? 0);
            if ($rid <= 0 || isset($used[$rid])) continue;
            if (v5IsBye($r) || v5IsConditionalResetFinal($r)) continue;

            if ($kind === 'RANDORI') {
                if (v5GameNo($r) === (int)$slot['game_ke']) $candidates[] = $r;
            } else {
                if (v5EmbuStageMatches($r, $stage)) $candidates[] = $r;
            }
        }

        if ($kind === 'RANDORI') {
            usort($candidates, fn($a,$b)=>(int)$a['id']<=>(int)$b['id']);
        } else {
            usort($candidates, function($a,$b){
                $c = v5TampilNo($a) <=> v5TampilNo($b);
                return $c !== 0 ? $c : ((int)$a['id'] <=> (int)$b['id']);
            });
        }

        if (count($candidates) !== $expectedUnits) {
            $errors[] = '#'.(int)$slot['urut'].' '.$className.' / '.$stage.
                ': butuh '.$expectedUnits.' row, ditemukan '.count($candidates).'.';
            continue;
        }

        $start = v5ClockToMin($slot['mulai']);
        $end = v5ClockToMin($slot['selesai']);
        $unitMinutes = ($kind === 'RANDORI') ? 8 : 5;
        if ($start < 0 || $end <= $start || ($end-$start) !== $expectedUnits*$unitMinutes) {
            $errors[] = '#'.(int)$slot['urut'].' '.$className.' durasi blok tidak konsisten: '.
                $slot['mulai'].'-'.$slot['selesai'].' untuk '.$expectedUnits.' x '.$unitMinutes.' menit.';
            continue;
        }

        foreach ($candidates as $r) $used[(int)$r['id']] = true;

        $mappedBlocks[] = [
            'slot'=>$slot,
            'class'=>$class,
            'rows'=>$candidates,
            'unit_minutes'=>$unitMinutes,
        ];
    }

    if ($errors) {
        throw new RuntimeException("Pemetaan Exact V5 gagal; tidak ada data yang diubah.\n".implode("\n", array_slice($errors,0,20)).
            (count($errors)>20 ? "\n... dan ".(count($errors)-20)." masalah lain." : ''));
    }

    $usedCount = count($used);
    $expectedUnits = (int)($V5['expected']['units'] ?? 358);
    if ($usedCount !== $expectedUnits) {
        throw new RuntimeException('Pemetaan menghasilkan '.$usedCount.' row, seharusnya '.$expectedUnits.'. Transaksi dibatalkan.');
    }

    // Jangan menyisakan partai riil kelas workbook di luar jadwal.
    $extras = [];
    foreach ($rows as $r) {
        $rid=(int)($r['id']??0);
        if ($rid<=0 || isset($used[$rid])) continue;
        if (v5IsBye($r) || v5IsConditionalResetFinal($r)) continue;

        $nameKey=v5Norm((string)($r['nama_kategori']??''));
        if (isset($workbookClasses[$nameKey])) {
            $extras[] = trim((string)($r['nama_kategori']??'-')).' / '.trim((string)($r['keterangan_partai']??'-'));
        }
    }
    if ($extras) {
        throw new RuntimeException('Ada '.count($extras).' partai riil pada 21 kelas workbook yang tidak terpetakan. '.
            'Exact V5 dibatalkan agar tidak ada isi yang berkurang. Contoh: '.implode(' | ',array_slice($extras,0,8)));
    }

    return ['blocks'=>$mappedBlocks,'used_ids'=>array_keys($used),'all_rows'=>$rows];
}

$flash = '';
$error = '';
$analysis = null;

if (!empty($_SESSION['v5_prepare_success'])) {
    $flash = (string)$_SESSION['v5_prepare_success'];
    unset($_SESSION['v5_prepare_success']);
}
if (!empty($_SESSION['v5_prepare_error'])) {
    $error = (string)$_SESSION['v5_prepare_error'];
    unset($_SESSION['v5_prepare_error']);
}

try {
    $analysis = v5PrepareMapping($pdo,$V5);
} catch (Throwable $e) {
    $analysis = null;
    $mapErr = $e->getMessage();
    $error = $error !== '' ? ($error."\n\n".$mapErr) : $mapErr;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'apply_v5_exact') {
    $csrf = (string)($_POST['csrf_token'] ?? '');
    $confirm = strtoupper(trim((string)($_POST['confirm_text'] ?? '')));
    if ($csrf === '' || !hash_equals((string)$_SESSION['csrf_token'],$csrf)) {
        $error = 'Token keamanan tidak valid.';
    } elseif ($confirm !== 'TERAPKAN JADWAL V5') {
        $error = 'Konfirmasi tidak sesuai. Ketik: TERAPKAN JADWAL V5';
    } else {
        try {
            $analysis = v5PrepareMapping($pdo,$V5);
            $mappedBlocks = $analysis['blocks'];
            $usedIds = array_map('intval',$analysis['used_ids']);

            // Tidak boleh mengubah jadwal bila pertandingan sudah berjalan/selesai.
            $locked = [];
            try {
                $states = $pdo->query("SELECT rundown_id,status FROM panitera_assignment_state")->fetchAll(PDO::FETCH_ASSOC) ?: [];
                foreach ($states as $s) {
                    $rid=(int)($s['rundown_id']??0);
                    $st=strtolower(trim((string)($s['status']??'queued')));
                    if ($rid>0 && in_array($st,['active','done','skipped'],true) && in_array($rid,$usedIds,true)) {
                        $locked[]=$rid.'['.strtoupper($st).']';
                    }
                }
            } catch(Throwable $e) {}
            if ($locked) {
                throw new RuntimeException('Ada partai yang sudah ACTIVE/DONE/SKIPPED: '.implode(', ',array_slice($locked,0,10)).'. Import dibatalkan.');
            }

            // Backup snapshot sebelum perubahan.
            $snapshotId = 0;
            try {
                $pdo->exec("CREATE TABLE IF NOT EXISTS jadwal_generate_snapshot (
                    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    target_day INT NOT NULL,
                    snapshot_json LONGTEXT NOT NULL,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    KEY idx_jgs_created (created_at)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
                $backup = v5BuildBackupPayload($pdo);
                $st=$pdo->prepare("INSERT INTO jadwal_generate_snapshot (target_day,snapshot_json) VALUES (0,?)");
                $st->execute([json_encode($backup,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)]);
                $snapshotId=(int)$pdo->lastInsertId();
            } catch(Throwable $e) {}

            v5EnsureReferenceTables($pdo);
            $sourceHash = hash('sha256', json_encode($V5,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));

            $pdo->beginTransaction();
            try {
                // Parameter dasar workbook. Jam row tetap authoritative; tidak dilakukan recalculate.
                $pdo->prepare("UPDATE config_jadwal
                    SET jumlah_hari=2,jumlah_court=3,durasi_embu=5,durasi_randori=8,jam_mulai='07:15',jam_selesai='20:00'
                    WHERE id=1")->execute();

                $summaryJson=json_encode($V5['expected']??[],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
                $workbookJson=json_encode($V5['raw_sheets']??[],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
                $stSource=$pdo->prepare("INSERT INTO jadwal_kombinasi_v5_source
                    (source_name,source_hash,summary_json,workbook_json) VALUES (?,?,?,?)");
                $stSource->execute([
                    (string)($V5['source_name']??'Jadwal_Kombinasi_Wasit_v5_NomorPartai.xlsx'),
                    $sourceHash,$summaryJson,$workbookJson
                ]);
                $sourceId=(int)$pdo->lastInsertId();

                // Susun placement child row.
                $placements=[];
                $courtMap=['A'=>1,'B'=>2,'C'=>3];
                foreach ($mappedBlocks as $b) {
                    $slot=$b['slot'];
                    $day=(int)$slot['hari'];
                    $court=$courtMap[strtoupper((string)$slot['court'])]??0;
                    if ($court<1 || $court>3) throw new RuntimeException('Court workbook tidak valid.');

                    $blockStart=v5ClockToMin($slot['mulai']);
                    $unitMinutes=(int)$b['unit_minutes'];
                    foreach (array_values($b['rows']) as $idx=>$r) {
                        $start=$blockStart+($idx*$unitMinutes);
                        $end=$start+$unitMinutes;
                        $placements[]=[
                            'rundown_id'=>(int)$r['id'],
                            'day'=>$day,'court'=>$court,
                            'start'=>$start,'end'=>$end,
                            'block_order'=>(int)$slot['urut'],
                            'child_order'=>$idx+1,
                            'slot'=>$slot,
                        ];
                    }
                }

                // Urutan DB dibuat lokal per Hari/Court sesuai jam aktual; nomor blok Excel disimpan di tabel map.
                usort($placements,function($a,$b){
                    $c=$a['day']<=>$b['day']; if($c)return $c;
                    $c=$a['court']<=>$b['court']; if($c)return $c;
                    $c=$a['start']<=>$b['start']; if($c)return $c;
                    $c=$a['block_order']<=>$b['block_order']; if($c)return $c;
                    return $a['child_order']<=>$b['child_order'];
                });
                $seq=[];
                foreach($placements as &$p) {
                    $key=$p['day'].'|'.$p['court'];
                    $seq[$key]=(int)($seq[$key]??0)+1;
                    $p['db_order']=$seq[$key];
                }
                unset($p);

                // Hindari unique-order collision sementara.
                $tmp=$pdo->prepare("UPDATE rundown_detail SET urutan=? WHERE id=?");
                foreach($placements as $p) $tmp->execute([1500000+(int)$p['rundown_id'],(int)$p['rundown_id']]);

                $update=$pdo->prepare("UPDATE rundown_detail
                    SET court=?,hari=?,urutan=?,durasi_menit=?,waktu_mulai_rencana=?,waktu_selesai_rencana=?,
                        operational_override=0,operational_override_note=?
                    WHERE id=?");
                $mapIns=$pdo->prepare("INSERT INTO jadwal_kombinasi_v5_map
                    (source_id,rundown_id,block_order,child_order,hari,court,block_start,block_end,class_name,game_no,total_games,stage_name,judges,jenis,unit_count,block_minutes)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");

                foreach($placements as $p) {
                    $slot=$p['slot'];
                    $dur=$p['end']-$p['start'];
                    $note='JADWAL KOMBINASI V5 EXACT · BLOK #'.(int)$slot['urut'];
                    $update->execute([
                        $p['court'],$p['day'],$p['db_order'],$dur,
                        v5MinToClock($p['start']),v5MinToClock($p['end']),
                        $note,$p['rundown_id']
                    ]);
                    $mapIns->execute([
                        $sourceId,$p['rundown_id'],(int)$slot['urut'],$p['child_order'],
                        $p['day'],$p['court'],(string)$slot['mulai'],(string)$slot['selesai'],
                        (string)$slot['nomor_pertandingan'],(int)$slot['game_ke'],(int)$slot['jumlah_game_nomor'],
                        (string)$slot['tahap'],(int)$slot['wasit'],(string)$slot['jenis'],
                        (int)$slot['unit_count'],(int)$slot['menit']
                    ]);
                }

                // Referensi kegiatan tetap.
                $evIns=$pdo->prepare("INSERT INTO jadwal_kombinasi_v5_event
                    (source_id,hari,waktu_mulai,waktu_selesai,label_event) VALUES (?,?,?,?,?)");
                foreach(($V5['fixed_events']??[]) as $e) {
                    $evIns->execute([$sourceId,(int)$e['hari'],$e['mulai'],$e['selesai'],$e['label']]);
                }

                // Referensi konfigurasi wasit lengkap.
                $wIns=$pdo->prepare("INSERT INTO jadwal_kombinasi_v5_wasit
                    (source_id,hari,waktu_mulai,waktu_selesai,kegiatan,court_a,court_b,court_c,wasit_bertugas)
                    VALUES (?,?,?,?,?,?,?,?,?)");
                foreach(($V5['judge_intervals']??[]) as $w) {
                    $wIns->execute([
                        $sourceId,(int)$w['hari'],$w['mulai'],$w['selesai'],$w['kegiatan'],
                        $w['court_a'],$w['court_b'],$w['court_c'],$w['wasit_bertugas']
                    ]);
                }

                // Referensi UPP.
                $uIns=$pdo->prepare("INSERT INTO jadwal_kombinasi_v5_upp
                    (source_id,hari,nomor_urut,class_name,selesai,emas,perak,perunggu)
                    VALUES (?,?,?,?,?,?,?,?)");
                foreach(($V5['upp']??[]) as $u) {
                    $uIns->execute([
                        $sourceId,(int)$u['hari'],(int)$u['no'],$u['nomor_pertandingan'],$u['selesai'],
                        (int)$u['emas'],(int)$u['perak'],(int)$u['perunggu']
                    ]);
                }

                // Sinkron state Panitera: Court baru, status QUEUED.
                try {
                    $del=$pdo->prepare("DELETE FROM panitera_assignment_state WHERE rundown_id=?");
                    $ins=$pdo->prepare("INSERT INTO panitera_assignment_state (court_id,rundown_id,status) VALUES (?,?,'queued')");
                    foreach($placements as $p) {
                        $del->execute([$p['rundown_id']]);
                        $ins->execute([$p['court'],$p['rundown_id']]);
                    }
                } catch(Throwable $e) {}

                v5SetSetting($pdo,'jadwal_kombinasi_v5_applied','1');
                v5SetSetting($pdo,'jadwal_kombinasi_v5_source_id',(string)$sourceId);
                v5SetSetting($pdo,'jadwal_kombinasi_v5_source_hash',$sourceHash);
                v5SetSetting($pdo,'jadwal_kombinasi_v5_source_name',(string)($V5['source_name']??''));
                v5SetSetting($pdo,'jadwal_kombinasi_v5_fixed','1');
                v5SetSetting($pdo,'official_generated_day','2');

                // Verifikasi keras 358 row + 142 blok.
                $stVerify=$pdo->prepare("SELECT COUNT(*) FROM jadwal_kombinasi_v5_map WHERE source_id=?");
                $stVerify->execute([$sourceId]);
                $mapCount=(int)$stVerify->fetchColumn();
                if ($mapCount !== (int)($V5['expected']['units']??358)) {
                    throw new RuntimeException('Verifikasi map gagal: '.$mapCount.' row, seharusnya 358.');
                }

                // V138.3:
                // Kolom Urut workbook bersifat lokal per Hari/Court, sehingga angka yang sama
                // boleh muncul pada Court/Hari lain. Identitas blok yang benar adalah:
                // HARI + COURT + BLOCK_ORDER.
                $stBlocks=$pdo->prepare("
                    SELECT COUNT(DISTINCT CONCAT(hari,'|',court,'|',block_order))
                    FROM jadwal_kombinasi_v5_map
                    WHERE source_id=?
                ");
                $stBlocks->execute([$sourceId]);
                $blockCount=(int)$stBlocks->fetchColumn();
                if ($blockCount !== (int)($V5['expected']['blocks']??142)) {
                    throw new RuntimeException(
                        'Verifikasi blok gagal: '.$blockCount.
                        ' kombinasi Hari+Court+Urut, seharusnya 142.'
                    );
                }

                $pdo->commit();

                $flash='Jadwal Kombinasi V5 berhasil diterapkan EXACT: 142 blok, 358 row pertandingan, 21 nomor, total 2.111 menit. '.
                    'Hari/Court/Jam mengikuti workbook. Drawing, nilai, hasil, dan pengesahan tidak diubah.'.
                    ($snapshotId>0?' Snapshot sebelum import #'.$snapshotId.' tersimpan.':'');
                $error='';
                $analysis=v5PrepareMapping($pdo,$V5);
            } catch(Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $e;
            }
        } catch(Throwable $e) {
            $error=$e->getMessage();
        }
    }
}

$expected=$V5['expected']??[];
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Import Jadwal Kombinasi V5 - MassKenshi</title>
<script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-slate-950 text-slate-100 min-h-screen">
<div class="max-w-7xl mx-auto px-4 py-8">
    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 mb-6">
        <div>
            <div class="text-xs font-black tracking-[.2em] text-cyan-400">MASSKENSHI · EXACT SCHEDULE IMPORT</div>
            <h1 class="text-2xl font-black mt-1">Jadwal Kombinasi Wasit V5</h1>
            <p class="text-sm text-slate-400 mt-1"><?= v5h($V5['source_name']??'') ?></p>
        </div>
        <a href="manajemen_jadwal.php" class="px-4 py-2.5 rounded-xl bg-slate-800 hover:bg-slate-700 text-sm font-bold">← Kembali ke Manajemen Jadwal</a>
    </div>

    <?php if($flash): ?>
    <div class="mb-5 rounded-xl border border-emerald-600/60 bg-emerald-950/50 p-4 text-emerald-200 text-sm font-bold"><?= v5h($flash) ?></div>
    <?php endif; ?>
    <?php if($error): ?>
    <div class="mb-5 rounded-xl border border-red-600/60 bg-red-950/50 p-4 text-red-200 text-sm whitespace-pre-line"><strong>Belum aman diterapkan:</strong><br><?= v5h($error) ?></div>
    <?php endif; ?>

    <div class="grid grid-cols-2 md:grid-cols-6 gap-3 mb-6">
        <?php
        $cards=[
            ['142','Blok / game'],['358','Penampilan + match'],['21','Nomor pertandingan'],
            ['35','Blok Embu'],['107','Match Randori'],['2.111','Total menit']
        ];
        foreach($cards as $c): ?>
        <div class="rounded-xl border border-slate-800 bg-slate-900 p-4">
            <div class="text-2xl font-black text-white"><?= v5h($c[0]) ?></div>
            <div class="text-[10px] uppercase tracking-wider text-slate-400 mt-1"><?= v5h($c[1]) ?></div>
        </div>
        <?php endforeach; ?>
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-5">
        <div class="xl:col-span-2 rounded-2xl border border-slate-800 bg-slate-900 p-5">
            <h2 class="font-black text-lg">Cara integrasi</h2>
            <div class="mt-3 text-sm leading-7 text-slate-300">
                <p>• Randori dipetakan dengan <strong>Nama Kelas + G-x</strong> sesuai nomor partai bagan.</p>
                <p>• Embu dipetakan dengan <strong>Nama Kelas + GAME/POOL/FINAL</strong>, lalu seluruh penampil di blok itu ditempatkan berurutan.</p>
                <p>• Court A/B/C menjadi Court 1/2/3; Hari, jam, urutan blok, jumlah wasit, jumlah penampil dan durasi mengikuti workbook.</p>
                <p>• Bila jumlah row pada satu blok tidak sama dengan workbook, import <strong>dibatalkan seluruhnya</strong>.</p>
                <p>• Data Drawing, skor, hasil pertandingan, pengesahan, dan peserta tidak diubah.</p>
            </div>

            <div class="mt-5 rounded-xl border border-amber-700/60 bg-amber-950/30 p-4 text-xs text-amber-200">
                Importer tidak menyederhanakan blok Embu. Contoh blok 7 penampil x 5 menit akan menjadi 7 row rundown berurutan pada Court yang sama, tepat di dalam window 35 menit workbook.
            </div>
        </div>

        <div class="rounded-2xl border border-slate-800 bg-slate-900 p-5">
            <h2 class="font-black">Status pemetaan saat ini</h2>
            <?php if($analysis): ?>
                <div class="mt-4 text-emerald-300 font-black text-xl">✓ SIAP DITERAPKAN</div>
                <div class="mt-2 text-sm text-slate-300"><?= count($analysis['blocks']) ?> blok berhasil dipetakan ke <?= count($analysis['used_ids']) ?> row rundown.</div>
            <?php else: ?>
                <div class="mt-4 text-red-300 font-black text-xl">✕ BELUM SIAP</div>
                <div class="mt-2 text-sm text-slate-400">Perbaiki pesan pemetaan di atas. Tidak ada database yang diubah.</div>
            <?php endif; ?>
        </div>
    </div>

    <div class="mt-6 rounded-2xl border border-slate-800 bg-slate-900 overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-800">
            <h2 class="font-black">Kegiatan tetap dari workbook</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-slate-950 text-slate-400 text-xs uppercase">
                    <tr><th class="p-3 text-left">Hari</th><th class="p-3 text-left">Mulai</th><th class="p-3 text-left">Selesai</th><th class="p-3 text-left">Kegiatan</th></tr>
                </thead>
                <tbody>
                <?php foreach(($V5['fixed_events']??[]) as $e): ?>
                    <tr class="border-t border-slate-800">
                        <td class="p-3"><?= (int)$e['hari'] ?></td>
                        <td class="p-3"><?= v5h($e['mulai']) ?></td>
                        <td class="p-3"><?= v5h($e['selesai']) ?></td>
                        <td class="p-3 font-bold"><?= v5h($e['label']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php
    $rundownCountV1382 = 0;
    try { $rundownCountV1382 = (int)$pdo->query("SELECT COUNT(*) FROM rundown_detail")->fetchColumn(); } catch(Throwable $e) {}
    ?>
    <?php if($rundownCountV1382 <= 0): ?>
    <div class="mt-6 rounded-2xl border border-cyan-700/60 bg-cyan-950/30 p-5">
        <div class="text-[10px] font-black uppercase tracking-[.18em] text-cyan-300">Tahap otomatis sebelum import</div>
        <h2 class="mt-1 text-lg font-black text-white">Bangun struktur pertandingan dari Drawing</h2>
        <p class="mt-2 text-sm leading-6 text-slate-300">
            Rundown masih kosong. Klik tombol ini agar MassKenshi membangun struktur pertandingan menggunakan
            <strong>generator resmi sistem</strong>. Setelah selesai Anda otomatis kembali ke halaman ini.
            Belum ada Hari/Court/Jam Excel yang diterapkan pada tahap ini.
        </p>
        <form method="post" action="manajemen_jadwal.php" class="mt-4"
              onsubmit="return confirm('Bangun struktur rundown dari Drawing sekarang? Setelah selesai Anda akan kembali ke Import Jadwal V5.');">
            <input type="hidden" name="action" value="prepare_jadwal_v5_from_drawing">
            <input type="hidden" name="csrf_token" value="<?= v5h($_SESSION['csrf_token']) ?>">
            <input type="hidden" name="confirm_prepare" value="BANGUN STRUKTUR V5">
            <button type="submit"
                class="w-full rounded-xl bg-cyan-600 hover:bg-cyan-500 px-5 py-3.5 font-black text-sm text-white">
                🔄 BANGUN STRUKTUR DARI DRAWING
            </button>
        </form>
        <div class="mt-3 text-[11px] text-cyan-200/80">
            Drawing, skor, hasil pertandingan, dan pengesahan tidak dihapus/diubah.
        </div>
    </div>
    <?php endif; ?>

    <div class="mt-6 rounded-2xl border border-red-900/60 bg-red-950/20 p-5">
        <h2 class="font-black text-red-200">Terapkan jadwal EXACT</h2>
        <p class="mt-2 text-xs text-red-200/80">Aksi ini mengubah hanya susunan rundown (Hari/Court/Urutan/Jam/Durasi) dan state Court Panitera. Snapshot backup dibuat sebelum perubahan.</p>
        <form method="post" class="mt-4 flex flex-col md:flex-row gap-3" onsubmit="return confirm('Terapkan Jadwal Kombinasi V5 EXACT ke rundown saat ini?');">
            <input type="hidden" name="action" value="apply_v5_exact">
            <input type="hidden" name="csrf_token" value="<?= v5h($_SESSION['csrf_token']) ?>">
            <input name="confirm_text" placeholder="Ketik: TERAPKAN JADWAL V5" class="flex-1 rounded-xl bg-slate-950 border border-slate-700 px-4 py-3 text-sm" autocomplete="off">
            <button type="submit" <?= ($analysis && $rundownCountV1382 > 0) ? '' : 'disabled' ?>
                class="rounded-xl px-5 py-3 font-black text-sm <?= ($analysis && $rundownCountV1382 > 0) ? 'bg-red-600 hover:bg-red-500' : 'bg-slate-800 text-slate-500 cursor-not-allowed' ?>">
                TERAPKAN JADWAL V5
            </button>
        </form>
    </div>
</div>
</body>
</html>
