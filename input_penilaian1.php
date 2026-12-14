<?php
    ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/error_debug.log');

// input_penilaian.php
// PATCH V25: HARDENING NILAI WASIT -> INPUT (ANTI RACE, NON-OVERLAP POLLING)
// PATCH: RANDORI WARNING GENERIC + SCORE UNDO V1
// PATCH V39: G-15 NOT REQUIRED tampil merah sebagai TIDAK PERLU MAIN di Urutan Penugasan
// PATCH V41: status Urutan Penugasan memakai bukti hasil resmi untuk tampilan SELESAI; state DB tidak diubah.
// PATCH V40: STATUS PENUGASAN - hasil resmi => SELESAI; MAIN hanya status database active.
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/proses_pemenang.php';

// 1. Tangkap parameter dari URL agar variabelnya dikenali
$kelas_id_terpilih = isset($_GET['kelas_id']) ? (int)$_GET['kelas_id'] : 0;
$peserta_id_terpilih = isset($_GET['peserta_id']) ? (int)$_GET['peserta_id'] : 0;
$kelas_id_request = $kelas_id_terpilih; // simpan pilihan kelas dari URL agar dropdown kategori benar-benar dihormati

// 2. Ambil nama kelas dari database
$nama_kelas_bersih = 'Kelas_Tidak_Diketahui';

if ($kelas_id_terpilih > 0) {
    $stmt_kelas_var = $pdo->prepare("SELECT nama_kategori FROM master_kelas WHERE id = ?");
    $stmt_kelas_var->execute([$kelas_id_terpilih]);
    $data_kelas_var = $stmt_kelas_var->fetch(PDO::FETCH_ASSOC);

    $nama_kategori_asli = $data_kelas_var ? $data_kelas_var['nama_kategori'] : 'Kelas_'.$kelas_id_terpilih;

    $nama_kelas_bersih = preg_replace('/[^A-Za-z0-9]/', '_', $nama_kategori_asli);
    $nama_kelas_bersih = preg_replace('/_+/', '_', $nama_kelas_bersih); 
}

// TANGKAP PROSES UPLOAD REKAMAN VAR
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save_var') {
    header('Content-Type: application/json');
    try {
        $authorizedVar = !empty($_SESSION['admin_logged_in']) || !empty($_SESSION['panitera_logged_in'])
            || !empty($_SESSION['wasit_logged_in'])
            || (!empty($_SESSION['wasit_auth']) && is_array($_SESSION['wasit_auth']) && !empty($_SESSION['wasit_auth']['is_logged_in']));
        if (!$authorizedVar) throw new Exception('Sesi tidak valid. Silakan login kembali.');

        $court_id = max(1, (int)($_POST['court_id'] ?? 1));
        $kelas_id = (int)($_POST['kelas_id'] ?? 0);
        $peserta_id = (int)($_POST['peserta_id'] ?? 0);
        $video_data = (string)($_POST['video_data'] ?? '');
        if ($kelas_id <= 0 || $peserta_id <= 0 || $video_data === '') {
            throw new Exception('Data rekaman VAR tidak lengkap.');
        }

        // OPTIMASI A2: tabel var_recordings dipasang saat instalasi, bukan dibuat pada request pertandingan.
        $stmt_var = $pdo->prepare("INSERT INTO var_recordings (court_id, kelas_id, peserta_id, video_data, created_at)
                                  VALUES (?, ?, ?, ?, CURRENT_TIMESTAMP)");
        $stmt_var->execute([$court_id, $kelas_id, $peserta_id, $video_data]);

        echo json_encode(['status' => 'success', 'message' => 'Video VAR berhasil diarsipkan ke server!']);
    } catch (Throwable $e) {
        echo json_encode(['status' => 'error', 'message' => 'Gagal menyimpan VAR: ' . $e->getMessage()]);
    }
    exit;
}

// --------------------------------------------------------------------------
// 1. VALIDASI AKSES KEAMANAN
// --------------------------------------------------------------------------
$is_admin_login = !empty($_SESSION['admin_logged_in']);
$is_panitera_login = !empty($_SESSION['panitera_logged_in']);
$is_wasit_login = !empty($_SESSION['wasit_logged_in'])
    || (!empty($_SESSION['wasit_auth']) && is_array($_SESSION['wasit_auth']) && !empty($_SESSION['wasit_auth']['is_logged_in']));

if (!$is_admin_login && !$is_wasit_login && !$is_panitera_login) {
    header("Location: login_admin.php");
    exit;
}

// OPTIMASI A2: setelah autentikasi selesai, lepaskan lock PHP session.
// Halaman ini hanya membaca \$_SESSION; tidak ada penulisan session setelah titik ini.
// Ini mencegah api_tv_snapshot.php / request AJAX lain menunggu request penilaian selesai.
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

$system_errors = [];


// ============================================================================
// AUDIT JURI V2 - SNAPSHOT IDENTITAS PANEL SAAT SAHKAN NILAI
// ---------------------------------------------------------------------------
// Snapshot hanya dilakukan pada momen SAHKAN, bukan pada live scoring.
// Jika tabel audit_juri_snapshot belum diinstal, proses SAHKAN tetap berjalan
// normal karena seluruh proses snapshot dibungkus try/catch.
// ============================================================================
function captureAuditJudgeSnapshot(PDO $pdo, int $courtId, int $pesertaId, int $kelasId, string $sudut): void {
    if ($courtId <= 0 || $pesertaId <= 0 || !in_array($sudut, ['merah','putih'], true)) return;

    try {
        $courtKode = 'COURT-' . $courtId;
        for ($pos = 1; $pos <= 5; $pos++) {
            $row = null;
            $wasitId = null;
            $source = 'sahkan_snapshot';
            $likePos = 'JURI ' . $pos . '%';

            // PANEL WASIT V1: sumber utama identitas adalah slot aktif Court saat SAHKAN.
            // Dengan demikian pergantian Juri tidak bergantung pada "login terakhir".
            try {
                $stPanel = $pdo->prepare("SELECT a.wasit_id, w.nama AS nama_wasit, a.assigned_at AS waktu_login
                                          FROM wasit_panel_assignment a
                                          INNER JOIN daftar_wasit w ON w.id=a.wasit_id
                                          WHERE a.court_id=? AND a.posisi_juri=? AND a.wasit_id IS NOT NULL
                                          LIMIT 1");
                $stPanel->execute([$courtId, $pos]);
                $pr = $stPanel->fetch(PDO::FETCH_ASSOC);
                if ($pr && trim((string)($pr['nama_wasit'] ?? '')) !== '') {
                    $wasitId = (int)($pr['wasit_id'] ?? 0) ?: null;
                    $row = [
                        'nama_wasit' => trim((string)$pr['nama_wasit']),
                        'session_token' => null,
                        'waktu_login' => $pr['waktu_login'] ?? null,
                    ];
                    $source = 'panel_assignment';
                    // Token login hanya metadata; cari sesi terbaru milik orang yang sama bila tersedia.
                    try {
                        $stTok = $pdo->prepare("SELECT session_token, COALESCE(login_at,created_at) AS waktu_login
                                               FROM wasit_sessions_log
                                               WHERE court_kode=? AND LOWER(TRIM(nama_wasit))=LOWER(TRIM(?))
                                               ORDER BY COALESCE(login_at,created_at) DESC,id DESC LIMIT 1");
                        $stTok->execute([$courtKode, $row['nama_wasit']]);
                        if ($tok=$stTok->fetch(PDO::FETCH_ASSOC)) {
                            $row['session_token'] = $tok['session_token'] ?? null;
                            if (empty($row['waktu_login'])) $row['waktu_login'] = $tok['waktu_login'] ?? null;
                        }
                    } catch (Throwable $e) {}
                }
            } catch (Throwable $e) {
                // Instalasi lama tanpa Panel Wasit tetap memakai log login.
            }

            // Fallback kompatibilitas: log login berdasarkan Court + posisi.
            if (!$row) {
                try {
                    $st = $pdo->prepare("SELECT nama_wasit, session_token, COALESCE(login_at, created_at) AS waktu_login
                                         FROM wasit_sessions_log
                                         WHERE court_kode = ?
                                           AND (posisi_juri = ? OR posisi_wasit LIKE ?)
                                           AND COALESCE(login_at, created_at) <= NOW()
                                         ORDER BY COALESCE(login_at, created_at) DESC, id DESC
                                         LIMIT 1");
                    $st->execute([$courtKode, $pos, $likePos]);
                    $row = $st->fetch(PDO::FETCH_ASSOC) ?: null;
                } catch (Throwable $e) {
                    try {
                        $st = $pdo->prepare("SELECT nama_wasit, NULL AS session_token, created_at AS waktu_login
                                             FROM wasit_sessions_log
                                             WHERE court_kode = ? AND posisi_wasit LIKE ?
                                             ORDER BY id DESC LIMIT 1");
                        $st->execute([$courtKode, $likePos]);
                        $row = $st->fetch(PDO::FETCH_ASSOC) ?: null;
                    } catch (Throwable $e2) {}
                }
            }

            if (!$row || trim((string)($row['nama_wasit'] ?? '')) === '') continue;

            if (!$wasitId) {
                try {
                    $stW = $pdo->prepare("SELECT id FROM daftar_wasit WHERE LOWER(TRIM(nama)) = LOWER(TRIM(?)) LIMIT 1");
                    $stW->execute([(string)$row['nama_wasit']]);
                    $tmpId = $stW->fetchColumn();
                    if ($tmpId !== false) $wasitId = (int)$tmpId;
                } catch (Throwable $e) {}
            }

            $stSave = $pdo->prepare("INSERT INTO audit_juri_snapshot
                (court_id, peserta_id, kelas_id, sudut, posisi_juri, wasit_id, nama_wasit, session_token, login_at, source, captured_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
                ON DUPLICATE KEY UPDATE
                    kelas_id = VALUES(kelas_id),
                    wasit_id = VALUES(wasit_id),
                    nama_wasit = VALUES(nama_wasit),
                    session_token = VALUES(session_token),
                    login_at = VALUES(login_at),
                    source = VALUES(source),
                    captured_at = VALUES(captured_at)");
            $stSave->execute([
                $courtId, $pesertaId, $kelasId, $sudut, $pos, $wasitId,
                trim((string)$row['nama_wasit']),
                $row['session_token'] ?? null,
                $row['waktu_login'] ?? null,
                $source,
            ]);
        }
    } catch (Throwable $e) {
        // Snapshot audit tidak boleh pernah menggagalkan SAHKAN NILAI.
    }
}

// ============================================================================
// DOUBLE ELIMINATION CROSS - SATU SUMBER KEBENARAN UNTUK RUNDOWN
// ============================================================================
// Jangan lagi memaksa manajemen_jadwal.php melakukan regenerate hanya karena
// halaman penilaian dibuka. Regenerate generik dapat menimpa jalur G-5 s.d G-15
// yang sudah mengikuti Double Elimination Cross.
//
// Fungsi di bawah menghitung peserta turunan langsung dari:
//   1) peserta G-1 s.d G-4 yang sudah ada di rundown,
//   2) skor final pada log_skor_bagan,
//   3) aturan BYE,
// lalu memperbarui G-5 s.d G-15 secara deterministik.
function deCrossExtractGameId(string $text): int {
    if (preg_match('/\\bG-?\\s*(\\d+)\\b/i', $text, $m)) return (int)$m[1];
    return 0;
}

function deCrossIsPlaceholder($name): bool {
    $name = trim((string)$name);
    return (bool)preg_match('/^(?:Pemenang|Kalah)\\s+G-?\\s*\\d+$/i', $name);
}

function deCrossIsBye($name): bool {
    $name = trim((string)$name);
    if ($name === '' || $name === '-') return true;
    return stripos($name, 'BYE') !== false;
}

// ============================================================================
// C1 - GAME DEPENDENCY LOCK
// Mencegah game turunan dimainkan sebelum sumbernya benar-benar menghasilkan
// pemenang/kalah. BYE dianggap selesai otomatis dan tidak perlu dimainkan.
// ============================================================================
function gameGateCrossDependencies(): array {
    return [
        5 => [1, 3],
        6 => [2, 4],
        7 => [1, 2],
        8 => [3, 4],
        9 => [7, 5],
        10 => [6, 8],
        11 => [7, 8],
        12 => [9, 10],
        13 => [12, 11],
        14 => [11, 13],
        15 => [14],
    ];
}

function gameGatePlaceholderRefs(string $value): array {
    $refs = [];
    if (preg_match_all('/(?:Pemenang|Kalah)\\s+G-?\\s*(\\d+)/i', $value, $m)) {
        foreach ($m[1] as $n) $refs[] = (int)$n;
    }
    return array_values(array_unique(array_filter($refs, fn($n) => $n > 0)));
}

function gameGatePairResolved(array $pair, ?array $score, ?string $winner = null): bool {
    $r = trim((string)($pair['r'] ?? ''));
    $b = trim((string)($pair['b'] ?? ''));
    if ($r === '' || $b === '' || deCrossIsPlaceholder($r) || deCrossIsPlaceholder($b)) return false;

    $rBye = deCrossIsBye($r);
    $bBye = deCrossIsBye($b);
    if ($rBye xor $bBye) return true;     // BYE = lolos otomatis
    // BYE vs BYE juga merupakan dependency yang SUDAH SELESAI secara virtual.
    // Tidak ada pertandingan yang perlu dimainkan dan jalur kosong harus boleh
    // diteruskan ke game turunan (mis. G-5 -> G-9).
    if ($rBye && $bBye) return true;

    // DOUBLE ELIM TIE-BREAK FIX V5:
    // Embu dapat mempunyai total akhir SAMA tetapi tetap memiliki pemenang resmi
    // melalui tie-break Nilai Teknik / Juri 1. Jika hasil_embu sudah menyatakan
    // pemenang merah/putih, game sumber dianggap selesai walau skor total sama.
    $winner = strtolower(trim((string)$winner));
    if (in_array($winner, ['merah', 'putih'], true)) return true;

    if (!$score || $score['r'] === null || $score['b'] === null) return false;
    return (float)$score['r'] !== (float)$score['b'];
}

function gameGateEvaluateRow(array $row, array $pairMap, array $scoreMap, bool $isDouble, array $winnerMap = []): array {
    $g = deCrossExtractGameId((string)($row['keterangan_partai'] ?? ''));
    $label = $g > 0 ? ('G-' . $g) : ('Partai #' . (int)($row['urutan'] ?? 0));
    $base = [
        'ready' => true,
        'game_id' => $g,
        'label' => $label,
        'waiting_games' => [],
        'reason' => '',
        'auto' => false,
        'not_required' => false,
    ];
    if ($g <= 0) return $base;

    $r = trim((string)($row['atlet_merah'] ?? ''));
    $b = trim((string)($row['atlet_putih'] ?? ''));

    if ($isDouble) {
        $depsMap = gameGateCrossDependencies();
        $waiting = [];
        foreach (($depsMap[$g] ?? []) as $dep) {
            if (!gameGatePairResolved(
                $pairMap[$dep] ?? [],
                $scoreMap[$dep] ?? null,
                $winnerMap[$dep] ?? null
            )) $waiting[] = $dep;
        }
        if ($waiting) {
            $games = implode(', ', array_map(fn($n) => 'G-' . $n, $waiting));
            return array_merge($base, [
                'ready' => false,
                'waiting_games' => $waiting,
                'reason' => $label . ' belum dapat dimainkan. Selesaikan ' . $games . ' terlebih dahulu.'
            ]);
        }

        // Reset final G-15 hanya dimainkan jika sisi Loser Bracket (PUTIH) menang G-14.
        if ($g === 15) {
            $g14Score = $scoreMap[14] ?? null;
            $g14Winner = strtolower(trim((string)($winnerMap[14] ?? '')));

            $g14ResolvedByWinner = in_array($g14Winner, ['merah', 'putih'], true);
            $g14ResolvedByScore = (
                $g14Score &&
                $g14Score['r'] !== null &&
                $g14Score['b'] !== null &&
                (float)$g14Score['r'] !== (float)$g14Score['b']
            );

            if (!$g14ResolvedByWinner && !$g14ResolvedByScore) {
                return array_merge($base, [
                    'ready' => false,
                    'waiting_games' => [14],
                    'reason' => 'G-15 belum dapat dimainkan. Selesaikan G-14 terlebih dahulu.'
                ]);
            }

            $winnerMerahG14 = $g14ResolvedByWinner
                ? ($g14Winner === 'merah')
                : ((float)$g14Score['r'] > (float)$g14Score['b']);

            if ($winnerMerahG14) {
                return array_merge($base, [
                    'ready' => false,
                    'not_required' => true,
                    'reason' => 'G-15 tidak perlu dimainkan karena juara Winner Bracket memenangkan G-14. Final selesai di G-14.'
                ]);
            }
        }
    }

    $placeholderRefs = array_values(array_unique(array_merge(
        gameGatePlaceholderRefs($r),
        gameGatePlaceholderRefs($b)
    )));
    if ($placeholderRefs) {
        $games = implode(', ', array_map(fn($n) => 'G-' . $n, $placeholderRefs));
        return array_merge($base, [
            'ready' => false,
            'waiting_games' => $placeholderRefs,
            'reason' => $label . ' belum dapat dimainkan karena peserta masih menunggu hasil ' . $games . '.'
        ]);
    }

    $rBye = deCrossIsBye($r);
    $bBye = deCrossIsBye($b);
    if ($rBye xor $bBye) {
        return array_merge($base, [
            'ready' => false,
            'auto' => true,
            'reason' => $label . ' adalah BYE dan tidak perlu dimainkan. Peserta lolos otomatis ke game berikutnya.'
        ]);
    }
    if ($rBye && $bBye) {
        return array_merge($base, [
            'ready' => false,
            'auto' => true,
            'not_required' => true,
            'reason' => $label . ' adalah BYE vs BYE. Partai tidak perlu dimainkan dan jalur otomatis diteruskan ke game berikutnya.'
        ]);
    }

    return $base;
}

function gameGateBuildMap(PDO $pdo, array $rows): array {
    if (!$rows) return [];

    // C1.3 - GAME DEPENDENCY GLOBAL LINTAS COURT
    // ------------------------------------------------------------
    // Input $rows boleh hanya berisi rundown Court yang sedang dibuka.
    // Namun dependency bracket (G-1, G-2, dst.) adalah milik KELAS,
    // bukan milik Court. Karena hasil generate jadwal dapat menyebarkan
    // game satu kelas ke Court A/B/C yang berbeda, maka untuk menghitung
    // gate kita wajib mengambil SELURUH rundown dari kelas-kelas yang
    // muncul pada Court aktif.
    $classIds = [];
    foreach ($rows as $row) {
        $kid = (int)($row['master_kelas_id'] ?? 0);
        if ($kid > 0) $classIds[$kid] = true;
    }

    $ids = array_keys($classIds);
    if (!$ids) return [];

    // Ambil seluruh game dari kelas terkait, tanpa filter Court.
    // Ini membuat G-7 di Court A tetap dapat membaca hasil G-1/G-2
    // walaupun G-1/G-2 dimainkan di Court B atau Court C.
    $globalRows = [];
    try {
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $stGlobal = $pdo->prepare("SELECT rd.*, mk.sistem_pertandingan
                                   FROM rundown_detail rd
                                   LEFT JOIN master_kelas mk ON mk.id = rd.master_kelas_id
                                   WHERE rd.master_kelas_id IN ($ph)
                                   ORDER BY rd.master_kelas_id ASC, rd.hari ASC, rd.urutan ASC, rd.id ASC");
        $stGlobal->execute($ids);
        $globalRows = $stGlobal->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        // Fallback aman: bila query global gagal, jangan mematikan halaman.
        $globalRows = $rows;
    }

    $classRows = [];
    $classDouble = [];
    foreach ($globalRows as $row) {
        $kid = (int)($row['master_kelas_id'] ?? 0);
        if ($kid <= 0) continue;
        $classRows[$kid][] = $row;
        $sys = strtolower(trim((string)($row['sistem_pertandingan'] ?? '')));
        if (strpos($sys, 'double') !== false || strpos($sys, 'ganda') !== false) {
            $classDouble[$kid] = true;
        }
    }

    // Fallback untuk data lama: hasil_drawing DOUBLE_ELIM tetap dikenali.
    try {
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $st = $pdo->prepare("SELECT DISTINCT kelas_id
                             FROM hasil_drawing
                             WHERE kelas_id IN ($ph)
                               AND UPPER(COALESCE(babak,'')) = 'DOUBLE_ELIM'");
        $st->execute($ids);
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $kid) {
            $classDouble[(int)$kid] = true;
        }
    } catch (Throwable $e) {}

    // Skor bracket memang global per kelas + G-x, tidak bergantung Court.
    $scoreByClass = [];
    try {
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $st = $pdo->prepare("SELECT kelas_id, match_id, skor_merah, skor_putih
                             FROM log_skor_bagan
                             WHERE kelas_id IN ($ph)");
        $st->execute($ids);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $sc) {
            $kid = (int)($sc['kelas_id'] ?? 0);
            $g = deCrossExtractGameId((string)($sc['match_id'] ?? ''));
            if ($kid <= 0 || $g <= 0) continue;
            $scoreByClass[$kid][$g] = [
                'r' => ($sc['skor_merah'] === null || $sc['skor_merah'] === '') ? null : (float)$sc['skor_merah'],
                'b' => ($sc['skor_putih'] === null || $sc['skor_putih'] === '') ? null : (float)$sc['skor_putih'],
            ];
        }
    } catch (Throwable $e) {}

    // Pemenang resmi Embu per kelas + G-x.
    // Dibutuhkan ketika total nilai sama tetapi tie-break sudah menentukan pemenang.
    $winnerByClass = [];
    try {
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $stWin = $pdo->prepare("SELECT he.id, he.peserta_id, he.pemenang,
                                       rd.master_kelas_id, rd.keterangan_partai
                                FROM hasil_embu he
                                INNER JOIN rundown_detail rd ON rd.id = he.peserta_id
                                WHERE rd.master_kelas_id IN ($ph)
                                ORDER BY he.id ASC");
        $stWin->execute($ids);
        foreach ($stWin->fetchAll(PDO::FETCH_ASSOC) as $wr) {
            $kid = (int)($wr['master_kelas_id'] ?? 0);
            $g = deCrossExtractGameId((string)($wr['keterangan_partai'] ?? ''));
            $w = strtolower(trim((string)($wr['pemenang'] ?? '')));
            if ($kid > 0 && $g > 0 && in_array($w, ['merah','putih'], true)) {
                // ORDER BY id ASC -> row terbaru untuk peserta/game akan menimpa row lama.
                $winnerByClass[$kid][$g] = $w;
            }
        }
    } catch (Throwable $e) {}

    $out = [];
    foreach ($classRows as $kid => $rowsInClass) {
        // Pair map G-x dibangun dari SELURUH Court pada kelas yang sama.
        $pairs = [];
        foreach ($rowsInClass as $r) {
            $g = deCrossExtractGameId((string)($r['keterangan_partai'] ?? ''));
            if ($g <= 0 || isset($pairs[$g])) continue;
            $pairs[$g] = [
                'r' => trim((string)($r['atlet_merah'] ?? '')),
                'b' => trim((string)($r['atlet_putih'] ?? '')),
            ];
        }

        foreach ($rowsInClass as $r) {
            $rid = (int)($r['id'] ?? 0);
            if ($rid <= 0) continue;
            $out[$rid] = gameGateEvaluateRow(
                $r,
                $pairs,
                $scoreByClass[$kid] ?? [],
                !empty($classDouble[$kid]),
                $winnerByClass[$kid] ?? []
            );
        }
    }

    return $out;
}

function gameGateForRundown(PDO $pdo, int $rundownId): array {
    if ($rundownId <= 0) return ['ready'=>false,'reason'=>'Partai tidak valid.','game_id'=>0,'label'=>'Partai'];
    $st = $pdo->prepare("SELECT rd.*, mk.sistem_pertandingan FROM rundown_detail rd LEFT JOIN master_kelas mk ON mk.id=rd.master_kelas_id WHERE rd.id=? LIMIT 1");
    $st->execute([$rundownId]);
    $target = $st->fetch(PDO::FETCH_ASSOC);
    if (!$target) return ['ready'=>false,'reason'=>'Data rundown partai tidak ditemukan.','game_id'=>0,'label'=>'Partai'];

    $kid = (int)($target['master_kelas_id'] ?? 0);
    $sys = strtolower(trim((string)($target['sistem_pertandingan'] ?? '')));
    $isDouble = (strpos($sys, 'double') !== false || strpos($sys, 'ganda') !== false);
    if (!$isDouble && $kid > 0) {
        try {
            $stD = $pdo->prepare("SELECT 1 FROM hasil_drawing WHERE kelas_id=? AND UPPER(COALESCE(babak,''))='DOUBLE_ELIM' LIMIT 1");
            $stD->execute([$kid]);
            $isDouble = (bool)$stD->fetchColumn();
        } catch (Throwable $e) {}
    }

    // Pastikan pasangan turunan terbaru sebelum validasi server-side.
    if ($isDouble && $kid > 0) {
        try { syncDoubleEliminationCrossRundown($pdo, $kid); } catch (Throwable $e) {}
    }

    $stRows = $pdo->prepare("SELECT rd.*, mk.sistem_pertandingan FROM rundown_detail rd LEFT JOIN master_kelas mk ON mk.id=rd.master_kelas_id WHERE rd.master_kelas_id=? ORDER BY rd.hari ASC, rd.urutan ASC, rd.id ASC");
    $stRows->execute([$kid]);
    $rows = $stRows->fetchAll(PDO::FETCH_ASSOC);
    $map = gameGateBuildMap($pdo, $rows);
    return $map[$rundownId] ?? ['ready'=>true,'reason'=>'','game_id'=>0,'label'=>'Partai'];
}

function assertGameInputAllowed(PDO $pdo, int $rundownId): void {
    $gate = gameGateForRundown($pdo, $rundownId);
    if (empty($gate['ready'])) {
        throw new RuntimeException((string)($gate['reason'] ?? 'Partai ini belum dapat dimainkan.'));
    }
}

function syncDoubleEliminationCrossRundown(PDO $pdo, int $kelasId): int {
    if ($kelasId <= 0) return 0;

    // Hanya bekerja untuk kelas Double Elimination.
    $isDouble = false;
    try {
        $st = $pdo->prepare("SELECT sistem_pertandingan FROM master_kelas WHERE id = ? LIMIT 1");
        $st->execute([$kelasId]);
        $sistem = strtolower((string)$st->fetchColumn());
        $isDouble = (strpos($sistem, 'double') !== false || strpos($sistem, 'ganda') !== false);
    } catch (Throwable $e) {}

    if (!$isDouble) {
        try {
            $st = $pdo->prepare("SELECT 1 FROM hasil_drawing WHERE kelas_id = ? AND UPPER(COALESCE(babak,'')) = 'DOUBLE_ELIM' LIMIT 1");
            $st->execute([$kelasId]);
            $isDouble = (bool)$st->fetchColumn();
        } catch (Throwable $e) {}
    }
    if (!$isDouble) return 0;

    // Nama atlet dan nama kontingen harus berjalan sebagai satu paket supaya
    // peserta turunan G-5 s.d. G-15 tidak kehilangan identitas kontingennya.
    $stRows = $pdo->prepare("SELECT id, keterangan_partai, atlet_merah, atlet_putih, kontingen_merah, kontingen_putih
                             FROM rundown_detail
                             WHERE master_kelas_id = ?
                             ORDER BY urutan ASC, id ASC");
    $stRows->execute([$kelasId]);
    $rows = $stRows->fetchAll(PDO::FETCH_ASSOC);
    if (!$rows) return 0;

    $rowIds = [];
    $pair = [];
    foreach ($rows as $row) {
        $g = deCrossExtractGameId((string)($row['keterangan_partai'] ?? ''));
        if ($g <= 0) continue;
        $rowIds[$g][] = (int)$row['id'];
        if (!isset($pair[$g])) {
            $pair[$g] = [
                'r'  => trim((string)($row['atlet_merah'] ?? '')),
                'rk' => trim((string)($row['kontingen_merah'] ?? '')),
                'b'  => trim((string)($row['atlet_putih'] ?? '')),
                'bk' => trim((string)($row['kontingen_putih'] ?? '')),
            ];
        }
    }

    // Struktur Cross 8 peserta membutuhkan G-1..G-4 sebagai sumber awal.
    if (!isset($pair[1], $pair[2], $pair[3], $pair[4])) return 0;

    $scores = [];
    try {
        $stSc = $pdo->prepare("SELECT match_id, skor_merah, skor_putih FROM log_skor_bagan WHERE kelas_id = ?");
        $stSc->execute([$kelasId]);
        foreach ($stSc->fetchAll(PDO::FETCH_ASSOC) as $sc) {
            $g = deCrossExtractGameId((string)($sc['match_id'] ?? ''));
            if ($g <= 0) continue;
            $scores[$g] = [
                'r' => ($sc['skor_merah'] === null || $sc['skor_merah'] === '') ? null : (float)$sc['skor_merah'],
                'b' => ($sc['skor_putih'] === null || $sc['skor_putih'] === '') ? null : (float)$sc['skor_putih'],
            ];
        }
    } catch (Throwable $e) {}

    // Winner resmi Embu per G-x. Ini menjadi penentu saat skor total sama
    // namun tie-break sudah menghasilkan pemenang resmi.
    $officialWinners = [];
    try {
        $stWin = $pdo->prepare("SELECT he.id, he.pemenang, rd.keterangan_partai
                                FROM hasil_embu he
                                INNER JOIN rundown_detail rd ON rd.id = he.peserta_id
                                WHERE rd.master_kelas_id = ?
                                ORDER BY he.id ASC");
        $stWin->execute([$kelasId]);
        foreach ($stWin->fetchAll(PDO::FETCH_ASSOC) as $wr) {
            $g = deCrossExtractGameId((string)($wr['keterangan_partai'] ?? ''));
            $w = strtolower(trim((string)($wr['pemenang'] ?? '')));
            if ($g > 0 && in_array($w, ['merah','putih'], true)) {
                $officialWinners[$g] = $w;
            }
        }
    } catch (Throwable $e) {}

    $outcome = function(int $g) use (&$pair, &$scores, &$officialWinners): array {
        $p = $pair[$g] ?? ['r'=>'', 'rk'=>'', 'b'=>'', 'bk'=>''];
        $r = trim((string)($p['r'] ?? ''));
        $b = trim((string)($p['b'] ?? ''));
        $rk = trim((string)($p['rk'] ?? ''));
        $bk = trim((string)($p['bk'] ?? ''));

        $kosong = ['w'=>null, 'wk'=>'', 'l'=>null, 'lk'=>''];

        // Jangan menentukan hasil bila salah satu sisi masih berupa referensi game.
        if (deCrossIsPlaceholder($r) || deCrossIsPlaceholder($b)) return $kosong;

        $rBye = deCrossIsBye($r);
        $bBye = deCrossIsBye($b);
        if (!$rBye && $bBye) return ['w'=>$r, 'wk'=>$rk, 'l'=>'BYE', 'lk'=>''];
        if ($rBye && !$bBye) return ['w'=>$b, 'wk'=>$bk, 'l'=>'BYE', 'lk'=>''];
        // BYE vs BYE = game virtual selesai. Teruskan BYE sebagai winner/loser
        // supaya dependency berikutnya tidak macet menunggu "Pemenang G-x".
        if ($rBye && $bBye) return ['w'=>'BYE', 'wk'=>'', 'l'=>'BYE', 'lk'=>''];

        $sc = $scores[$g] ?? null;
        $officialWinner = strtolower(trim((string)($officialWinners[$g] ?? '')));

        // Prioritas normal: skor total yang berbeda.
        if ($sc && $sc['r'] !== null && $sc['b'] !== null) {
            if ($sc['r'] > $sc['b']) return ['w'=>$r, 'wk'=>$rk, 'l'=>$b, 'lk'=>$bk];
            if ($sc['b'] > $sc['r']) return ['w'=>$b, 'wk'=>$bk, 'l'=>$r, 'lk'=>$rk];
        }

        // FIX V5: bila total SAMA, gunakan pemenang resmi hasil_embu
        // (tie-break Teknik 3 Juri / Teknik Juri 1).
        if ($officialWinner === 'merah') return ['w'=>$r, 'wk'=>$rk, 'l'=>$b, 'lk'=>$bk];
        if ($officialWinner === 'putih') return ['w'=>$b, 'wk'=>$bk, 'l'=>$r, 'lk'=>$rk];

        return $kosong;
    };

    $desired = [];
    $slot = function($name, $kontingen, string $fallback): array {
        $name = trim((string)($name ?? ''));
        $kontingen = trim((string)($kontingen ?? ''));
        if ($name === '') return ['name'=>$fallback, 'kontingen'=>''];
        return ['name'=>$name, 'kontingen'=>$kontingen];
    };
    $setPair = function(int $g, array $r, array $b) use (&$pair, &$desired): void {
        $pair[$g] = [
            'r'  => $r['name'],
            'rk' => $r['kontingen'],
            'b'  => $b['name'],
            'bk' => $b['kontingen'],
        ];
        $desired[$g] = $pair[$g];
    };

    // ROUND 1 -> Winner Round dan Loser Round 1 (CROSS)
    $m1 = $outcome(1); $m2 = $outcome(2); $m3 = $outcome(3); $m4 = $outcome(4);
    $setPair(5, $slot($m1['l'], $m1['lk'], 'Kalah G-1'), $slot($m3['l'], $m3['lk'], 'Kalah G-3'));
    $setPair(6, $slot($m2['l'], $m2['lk'], 'Kalah G-2'), $slot($m4['l'], $m4['lk'], 'Kalah G-4'));
    $setPair(7, $slot($m1['w'], $m1['wk'], 'Pemenang G-1'), $slot($m2['w'], $m2['wk'], 'Pemenang G-2'));
    $setPair(8, $slot($m3['w'], $m3['wk'], 'Pemenang G-3'), $slot($m4['w'], $m4['wk'], 'Pemenang G-4'));

    // Cross hanya pada awal turun ke Loser Bracket. Setelah itu jalur kembali lurus.
    $m5 = $outcome(5); $m6 = $outcome(6); $m7 = $outcome(7); $m8 = $outcome(8);
    $setPair(9,  $slot($m7['l'], $m7['lk'], 'Kalah G-7'), $slot($m5['w'], $m5['wk'], 'Pemenang G-5'));
    $setPair(10, $slot($m6['w'], $m6['wk'], 'Pemenang G-6'), $slot($m8['l'], $m8['lk'], 'Kalah G-8'));
    $setPair(11, $slot($m7['w'], $m7['wk'], 'Pemenang G-7'), $slot($m8['w'], $m8['wk'], 'Pemenang G-8'));

    $m9 = $outcome(9); $m10 = $outcome(10); $m11 = $outcome(11);
    $setPair(12, $slot($m9['w'], $m9['wk'], 'Pemenang G-9'), $slot($m10['w'], $m10['wk'], 'Pemenang G-10'));

    $m12 = $outcome(12);
    $setPair(13, $slot($m12['w'], $m12['wk'], 'Pemenang G-12'), $slot($m11['l'], $m11['lk'], 'Kalah G-11'));

    $m13 = $outcome(13);
    $setPair(14, $slot($m11['w'], $m11['wk'], 'Pemenang G-11'), $slot($m13['w'], $m13['wk'], 'Pemenang G-13'));

    $m14 = $outcome(14);
    $setPair(15, $slot($m14['w'], $m14['wk'], 'Pemenang G-14'), $slot($m14['l'], $m14['lk'], 'Kalah G-14'));

    $stUpd = $pdo->prepare("UPDATE rundown_detail
                            SET atlet_merah = ?, kontingen_merah = ?, atlet_putih = ?, kontingen_putih = ?
                            WHERE id = ? AND master_kelas_id = ?");
    $updated = 0;
    foreach ($desired as $g => $baru) {
        if (empty($rowIds[$g])) continue;
        foreach ($rowIds[$g] as $rowId) {
            $stUpd->execute([
                $baru['r'], $baru['rk'], $baru['b'], $baru['bk'],
                $rowId, $kelasId
            ]);
            if ($stUpd->rowCount() > 0) $updated++;
        }
    }
    return $updated;
}

// --------------------------------------------------------------------------
// 2. SCHEMA DATABASE - OPTIMASI RESOURCE A2
// --------------------------------------------------------------------------
// Seluruh CREATE TABLE / ALTER TABLE dipindahkan keluar dari request pertandingan.
// Schema wajib sudah terpasang sebelum event. Ini menghindari metadata lock dan lonjakan
// Entry Processes / Number of Processes pada shared hosting.

// --------------------------------------------------------------------------
// 3. HELPER FUNCTIONS
// --------------------------------------------------------------------------

function parseNameAndKontingen($rawName, $rawKontingen = '-') {
    $nama = trim($rawName ?? '');
    $kontingen = trim($rawKontingen ?? '-');
    if (empty($kontingen) || $kontingen === '-') {
        if (preg_match('/^(.*?)\s*\((.*?)\)\s*$/', $nama, $m)) {
            $nama = trim($m[1]);
            $kontingen = trim($m[2]);
        }
    }
    return ['nama' => $nama ?: '-', 'kontingen' => $kontingen ?: '-'];
}

function extractPairNames($fullName) {
    $clean = trim((string)preg_replace('/\s*\(.*?\)\s*/', '', $fullName ?? ''));
    if ($clean === '') {
        return ['n1' => '', 'n2' => ''];
    }

    // FOTO PASANGAN FIX V4
    // Nama atlet dapat mengandung koma karena gelar, contoh:
    // "MUHAMMAD YUSUF ASFIYAK, S.AG & TALIN NABILA PUTRI ADRIAN"
    //
    // Versi lama menganggap koma sebagai pemisah pasangan sehingga menjadi:
    // n1 = "MUHAMMAD YUSUF ASFIYAK"
    // n2 = "S.AG"
    // Akibatnya pencarian foto atlet ke-2 dapat kembali ke foto atlet pertama.
    //
    // Pemisah pasangan utama pada data kompetisi adalah &, "/", atau kata DAN.
    // Koma dipertahankan sebagai bagian nama/gelar.
    $parts = preg_split('/\s*(?:&|\/|\bDAN\b)\s*/iu', $clean, 2);

    if (is_array($parts) && count($parts) >= 2) {
        return [
            'n1' => trim((string)$parts[0]),
            'n2' => trim((string)$parts[1])
        ];
    }

    // Tidak ditemukan pemisah pasangan: anggap sebagai atlet tunggal.
    return [
        'n1' => $clean,
        'n2' => ''
    ];
}

function getAthletePhoto($pdo, $rawName, $rawKontingen = '') {
    if (empty($rawName) || trim($rawName) === '-' || trim($rawName) === '') return '';
    $cleanName = trim(preg_replace('/\s*\(.*?\)\s*/', '', $rawName));
    if (empty($cleanName)) return '';

    // PRIORITAS 1: Cari di tabel `atlet`
    $photoCols = ['foto_atlet', 'foto', 'pas_foto', 'pasfoto', 'foto_profil', 'image', 'photo', 'file_foto', 'ktp_foto'];
    $validCol = null;
    foreach ($photoCols as $col) {
        try {
            $chk = $pdo->query("SHOW COLUMNS FROM atlet LIKE '$col'")->fetch();
            if ($chk) { $validCol = $col; break; }
        } catch (\Throwable $e) {}
    }

    if ($validCol) {
        $photoPath = '';
        $cleanKontingen = trim($rawKontingen ?? '');

        if (!empty($cleanKontingen) && $cleanKontingen !== '-') {
            try {
                $st = $pdo->prepare("SELECT a.`$validCol` 
                                     FROM atlet a 
                                     LEFT JOIN kontingen k ON a.kontingen_id = k.id 
                                     WHERE TRIM(a.nama_lengkap) = ? 
                                       AND (TRIM(k.nama_kontingen) LIKE ? OR TRIM(a.asal_dojo) LIKE ?) 
                                     LIMIT 1");
                $st->execute([$cleanName, '%' . $cleanKontingen . '%', '%' . $cleanKontingen . '%']);
                $photoPath = $st->fetchColumn();
            } catch (\Throwable $e) {}
        }

        if (empty($photoPath)) {
            try {
                $st = $pdo->prepare("SELECT `$validCol` FROM atlet WHERE TRIM(nama_lengkap) = ? LIMIT 1");
                $st->execute([$cleanName]);
                $photoPath = $st->fetchColumn();
            } catch (\Throwable $e) {}
        }

        if (empty($photoPath)) {
            // Fallback fuzzy hanya untuk nama yang cukup spesifik.
            // Hindari string pendek/gelar seperti "S.AG" salah mencocokkan atlet lain.
            $nameForFuzzy = preg_replace('/[^A-Za-z0-9]/u', '', $cleanName);
            if (strlen((string)$nameForFuzzy) >= 5) {
                try {
                    $st = $pdo->prepare("SELECT `$validCol` FROM atlet WHERE nama_lengkap LIKE ? LIMIT 1");
                    $st->execute(['%' . $cleanName . '%']);
                    $photoPath = $st->fetchColumn();
                } catch (\Throwable $e) {}
            }
        }

        if (!empty($photoPath) && trim($photoPath) !== '-') {
            $photoPath = trim($photoPath);
            if (strpos($photoPath, 'http://') === 0 || strpos($photoPath, 'https://') === 0 || strpos($photoPath, 'data:image') === 0 || strpos($photoPath, 'uploads/') === 0) {
                return $photoPath;
            }
            return 'uploads/' . ltrim($photoPath, '/\\');
        }
    }

    // PRIORITAS 2: Fallback ke tabel `kontingen`
    $cleanKontingen = trim($rawKontingen ?? '');
    if (!empty($cleanKontingen) && $cleanKontingen !== '-') {
        $kontingenPhotoCols = ['logo_kontingen', 'foto_kontingen', 'logo', 'foto', 'image', 'photo'];
        $kontingenCol = null;
        foreach ($kontingenPhotoCols as $col) {
            try {
                $chk = $pdo->query("SHOW COLUMNS FROM kontingen LIKE '$col'")->fetch();
                if ($chk) { $kontingenCol = $col; break; }
            } catch (\Throwable $e) {}
        }

        if ($kontingenCol) {
            try {
                $st = $pdo->prepare("SELECT `$kontingenCol` FROM kontingen WHERE TRIM(nama_kontingen) = ? OR TRIM(nama_kontingen) LIKE ? LIMIT 1");
                $st->execute([$cleanKontingen, '%' . $cleanKontingen . '%']);
                $kontingenPhoto = $st->fetchColumn();
                if (!empty($kontingenPhoto) && trim($kontingenPhoto) !== '-') {
                    $kontingenPhoto = trim($kontingenPhoto);
                    if (strpos($kontingenPhoto, 'http://') === 0 || strpos($kontingenPhoto, 'https://') === 0 || strpos($kontingenPhoto, 'data:image') === 0 || strpos($kontingenPhoto, 'uploads/') === 0) {
                        return $kontingenPhoto;
                    }
                    return 'uploads/' . ltrim($kontingenPhoto, '/\\');
                }
            } catch (\Throwable $e) {}
        }
    }

    // PRIORITAS 3
    try {
        $st = $pdo->prepare("SELECT logo_kontingen FROM kontingen WHERE TRIM(nama_kontingen) LIKE ? LIMIT 1");
        $st->execute(['%' . $cleanName . '%']);
        $photo = $st->fetchColumn();
        if (!empty($photo) && trim($photo) !== '-') {
            $photo = trim($photo);
            if (strpos($photo, 'http://') === 0 || strpos($photo, 'https://') === 0 || strpos($photo, 'data:image') === 0 || strpos($photo, 'uploads/') === 0) {
                return $photo;
            }
            return 'uploads/' . ltrim($photo, '/\\');
        }
    } catch (\Throwable $e) {}

    return '';
}

function getLogoKontingen($pdo, $nama_kontingen) {
    if (empty($nama_kontingen) || $nama_kontingen === '-') return '';

    try {
        $cleanKontingen = trim($nama_kontingen);
        $st = $pdo->prepare("SELECT logo_kontingen FROM kontingen WHERE TRIM(nama_kontingen) = ? OR TRIM(nama_kontingen) LIKE ? LIMIT 1");
        $st->execute([$cleanKontingen, '%' . $cleanKontingen . '%']);
        $logo = $st->fetchColumn();

        if (!empty($logo) && trim($logo) !== '-') {
            $logo = trim($logo);
            if (strpos($logo, 'http') === 0 || strpos($logo, 'uploads/') === 0 || strpos($logo, 'data:image') === 0) {
                return $logo;
            }
            return 'uploads/' . ltrim($logo, '/\\');
        }
    } catch (\Throwable $e) {}

    return '';
}

// ============================================================================
// NAMA WASIT AKTIF V1 - LIGHTWEIGHT
// Satu query kecil per pembacaan state untuk mengambil maksimal 5 nama panel aktif.
// Dipakai oleh kartu penilaian dan ikut response live-score yang memang sudah dipolling,
// sehingga TIDAK membuat polling/request tambahan.
// ============================================================================
function loadActiveJudgePanelMap(PDO $pdo, int $courtId, int $maxJudges = 5): array {
    $maxJudges = max(1, min(5, $maxJudges));
    $out = [];
    for ($i = 1; $i <= $maxJudges; $i++) {
        $out[$i] = ['posisi'=>$i, 'wasit_id'=>0, 'nama'=>''];
    }
    if ($courtId <= 0) return $out;

    try {
        $st = $pdo->prepare("SELECT a.posisi_juri, a.wasit_id, w.nama AS nama_wasit
                             FROM wasit_panel_assignment a
                             LEFT JOIN daftar_wasit w ON w.id = a.wasit_id
                             WHERE a.court_id = ?
                               AND a.posisi_juri BETWEEN 1 AND ?
                             ORDER BY a.posisi_juri ASC");
        $st->execute([$courtId, $maxJudges]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $pos = (int)($row['posisi_juri'] ?? 0);
            if ($pos < 1 || $pos > $maxJudges) continue;
            $out[$pos] = [
                'posisi' => $pos,
                'wasit_id' => (int)($row['wasit_id'] ?? 0),
                'nama' => trim((string)($row['nama_wasit'] ?? '')),
            ];
        }
    } catch (Throwable $e) {
        // Fail-safe: identitas tambahan tidak boleh mengganggu fungsi penilaian.
    }
    return $out;
}

// ============================================================================
// EMBU K/T FIX V1
// K = total 10 komponen (6 Waza + 4 Ekspresi/Kerapian)
// T = total 6 Waza, hanya untuk tie-break.
//
// Kompatibilitas histori:
// - Format lama : komposisi=6 Waza, teknik=4 Ekspresi, subtotal=total 10 komponen.
// - Format V2   : komposisi=K total 10, teknik=T 6 Waza, subtotal=K, kt_version=2.
// Dengan helper ini histori lama tetap dapat dihitung dengan K/T yang benar.
// ============================================================================
function embuDetailIsKtV2(array $dj): bool {
    return (int)($dj['kt_version'] ?? 0) >= 2
        || array_key_exists('k_total', $dj)
        || array_key_exists('t_teknik', $dj);
}

function embuJudgeKFromDetail(array $dj): float {
    if (embuDetailIsKtV2($dj)) {
        if (array_key_exists('k_total', $dj)) return (float)$dj['k_total'];
        if (array_key_exists('komposisi', $dj)) return (float)$dj['komposisi'];
        return (float)($dj['subtotal'] ?? 0);
    }

    // Histori format lama: subtotal sudah berisi total 10 komponen.
    if (array_key_exists('subtotal', $dj)) return (float)$dj['subtotal'];
    return (float)($dj['komposisi'] ?? 0) + (float)($dj['teknik'] ?? 0);
}

function embuJudgeTFromDetail(array $dj): float {
    if (embuDetailIsKtV2($dj)) {
        if (array_key_exists('t_teknik', $dj)) return (float)$dj['t_teknik'];
        return (float)($dj['teknik'] ?? 0);
    }

    // Histori format lama: kolom "komposisi" sebenarnya berisi jumlah 6 Waza.
    return (float)($dj['komposisi'] ?? 0);
}

function embuBuildKtDetailRow(int $posisi, float $k, float $t, bool $dianulir = false): array {
    return [
        'juri' => $posisi,
        'posisi' => $posisi,
        // Nama key lama dipertahankan untuk kompatibilitas database/API.
        'komposisi' => $k,
        'teknik' => $t,
        'subtotal' => $k,
        // Key eksplisit baru agar histori tidak ambigu.
        'k_total' => $k,
        't_teknik' => $t,
        'kt_version' => 2,
        'dianulir' => $dianulir,
    ];
}

function embuDendaStateRead(PDO $pdo, int $courtId, int $pesertaId, string $sudut): array {
    $fallback = ['manual'=>0.0, 'waktu'=>0.0, 'total'=>0.0, 'waktu_terpakai_detik'=>null];
    if ($courtId <= 0 || $pesertaId <= 0 || !in_array($sudut, ['merah','putih'], true)) return $fallback;
    try {
        $st = $pdo->prepare("SELECT denda_manual,denda_waktu,waktu_terpakai_detik
                             FROM embu_denda_state
                             WHERE court_id=? AND peserta_id=? AND sudut=? LIMIT 1");
        $st->execute([$courtId,$pesertaId,$sudut]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        if (!$r) return $fallback;
        $manual = max(0.0, (float)($r['denda_manual'] ?? 0));
        $waktu = max(0.0, (float)($r['denda_waktu'] ?? 0));
        return [
            'manual'=>$manual,
            'waktu'=>$waktu,
            'total'=>$manual + $waktu,
            'waktu_terpakai_detik'=>($r['waktu_terpakai_detik'] === null ? null : (int)$r['waktu_terpakai_detik']),
        ];
    } catch (Throwable $e) {
        return $fallback;
    }
}

function embuDendaStateSave(PDO $pdo, int $courtId, int $pesertaId, string $sudut, float $manual, float $waktu, ?int $waktuDetik): void {
    if ($courtId <= 0 || $pesertaId <= 0 || !in_array($sudut, ['merah','putih'], true)) return;
    $manual = max(0.0, $manual);
    $waktu = max(0.0, $waktu);
    try {
        $st = $pdo->prepare("INSERT INTO embu_denda_state
                             (court_id,peserta_id,sudut,denda_manual,denda_waktu,waktu_terpakai_detik)
                             VALUES (?,?,?,?,?,?)
                             ON DUPLICATE KEY UPDATE
                               denda_manual=VALUES(denda_manual),
                               denda_waktu=VALUES(denda_waktu),
                               waktu_terpakai_detik=VALUES(waktu_terpakai_detik)");
        $st->execute([$courtId,$pesertaId,$sudut,$manual,$waktu,$waktuDetik]);
    } catch (Throwable $e) {
        // Kompatibilitas instalasi: jika migrasi belum dijalankan scoring tetap berjalan.
    }
}


// ============================================================================
// EMBU - KETERANGAN DENDA MANUAL V3 (MINIMAL / ADDITIVE)
// ---------------------------------------------------------------------------
// Hanya menyimpan teks manual panitera per Court + Peserta + Sudut.
// Tidak mengubah:
// - perhitungan denda waktu,
// - denda manual akibat signal Wasit,
// - total nilai,
// - SAHKAN NILAI,
// - Layar TV,
// - Randori.
// ============================================================================
function embuKeteranganDendaRead(PDO $pdo, int $courtId, int $pesertaId, string $sudut): string {
    if ($courtId <= 0 || $pesertaId <= 0 || !in_array($sudut, ['merah','putih'], true)) return '';
    try {
        $st = $pdo->prepare("SELECT keterangan_denda
                             FROM embu_keterangan_denda
                             WHERE court_id=? AND peserta_id=? AND sudut=? LIMIT 1");
        $st->execute([$courtId,$pesertaId,$sudut]);
        $v = $st->fetchColumn();
        return $v === false ? '' : trim((string)$v);
    } catch (Throwable $e) {
        return '';
    }
}

function embuKeteranganDendaSave(PDO $pdo, int $courtId, int $pesertaId, string $sudut, string $keterangan): void {
    if ($courtId <= 0 || $pesertaId <= 0 || !in_array($sudut, ['merah','putih'], true)) return;

    $keterangan = trim(strip_tags($keterangan));
    if (function_exists('mb_substr')) {
        $keterangan = mb_substr($keterangan, 0, 500, 'UTF-8');
    } else {
        $keterangan = substr($keterangan, 0, 500);
    }

    try {
        $st = $pdo->prepare("INSERT INTO embu_keterangan_denda
                             (court_id,peserta_id,sudut,keterangan_denda)
                             VALUES (?,?,?,?)
                             ON DUPLICATE KEY UPDATE
                               keterangan_denda=VALUES(keterangan_denda)");
        $st->execute([$courtId,$pesertaId,$sudut,$keterangan]);
    } catch (Throwable $e) {
        // Fail-safe: fitur tambahan ini tidak boleh mengganggu scoring existing.
    }
}

function calculateActiveTechniqueScore($detailJson) {
    if (empty($detailJson)) return 0.0;
    $decoded = json_decode($detailJson, true);
    if (!is_array($decoded) || count($decoded) === 0) return 0.0;

    // V35: authoritative = gunakan status DICORET/DIPAKAI yang sudah tersimpan
    // pada detail_juri saat SAHKAN NILAI. Ini menjamin tie-break identik dengan
    // kartu nilai yang dilihat Panitera. Hanya bila histori lama tidak memiliki
    // flag dianulir, lakukan fallback perhitungan K terendah/tertinggi.
    $rows = [];
    $hasExplicitFlag = false;
    foreach ($decoded as $idx => $dj) {
        if (!is_array($dj)) continue;
        if (array_key_exists('dianulir', $dj)) $hasExplicitFlag = true;
        $rows[] = [
            'index' => $idx,
            'juri' => (int)($dj['juri'] ?? $dj['posisi'] ?? ($idx + 1)),
            'k' => embuJudgeKFromDetail($dj),
            'teknik' => embuJudgeTFromDetail($dj),
            'dianulir' => !empty($dj['dianulir']),
        ];
    }

    if ($hasExplicitFlag) {
        $aktif = array_values(array_filter($rows, static fn($r) => empty($r['dianulir'])));
        if (count($aktif) === 3) {
            return array_sum(array_map(static fn($r) => (float)$r['teknik'], $aktif));
        }
    }

    // Fallback histori lama tanpa flag dianulir.
    if (count($rows) === 5) {
        usort($rows, function($a, $b) {
            if ((float)$a['k'] == (float)$b['k']) return (int)$a['index'] <=> (int)$b['index'];
            return (float)$a['k'] <=> (float)$b['k'];
        });
        return (float)$rows[1]['teknik'] + (float)$rows[2]['teknik'] + (float)$rows[3]['teknik'];
    }

    return array_sum(array_map(static fn($r) => (float)$r['teknik'], $rows));
}

function getJudgeOneTechniqueScore($detailJson) {
    if (empty($detailJson)) return 0.0;
    $decoded = json_decode($detailJson, true);
    if (!is_array($decoded)) return 0.0;
    foreach ($decoded as $dj) {
        if (!is_array($dj)) continue;
        $juriNum = (int)($dj['juri'] ?? $dj['posisi'] ?? 0);
        if ($juriNum === 1) {
            return embuJudgeTFromDetail($dj);
        }
    }
    return 0.0;
}

function calculateAllFiveTechniqueScore($detailJson) {
    if (empty($detailJson)) return 0.0;
    $decoded = json_decode($detailJson, true);
    if (!is_array($decoded) || count($decoded) === 0) return 0.0;

    // TIE-BREAK TAHAP 4:
    // jumlahkan nilai Teknik (T) SELURUH 5 Juri, termasuk dua Juri yang
    // dicoret dari perhitungan nilai utama. Posisi Juri dipakai sebagai kunci
    // agar satu Juri tidak terhitung dua kali jika format JSON berbeda urutan.
    $byJuri = [];
    foreach ($decoded as $dj) {
        if (!is_array($dj)) continue;
        $juriNum = (int)($dj['juri'] ?? $dj['posisi'] ?? 0);
        if ($juriNum < 1 || $juriNum > 5) continue;
        $byJuri[$juriNum] = (float)embuJudgeTFromDetail($dj);
    }

    $total = 0.0;
    for ($juri = 1; $juri <= 5; $juri++) {
        $total += (float)($byJuri[$juri] ?? 0.0);
    }
    return $total;
}

// SATU ATURAN PEMENANG EMBU UNTUK SEMUA COURT / SEMUA GAME.
// 1) total akhir lebih besar;
// 2) bila total sama -> jumlah T dari 3 Juri yang tidak dicoret;
// 3) bila masih sama -> T Juri 1;
// 4) bila masih sama -> jumlah T SELURUH 5 Juri;
// 5) bila masih sama persis -> imbang (tidak memilih acak).
function resolveEmbuWinnerByTieBreak(
    float $totalMerah,
    float $totalPutih,
    $detailMerahJson,
    $detailPutihJson
): string {
    $eps = 0.00001;

    if ($totalMerah > $totalPutih + $eps) return 'merah';
    if ($totalPutih > $totalMerah + $eps) return 'putih';

    $teknikMerah = calculateActiveTechniqueScore($detailMerahJson);
    $teknikPutih = calculateActiveTechniqueScore($detailPutihJson);
    if ($teknikMerah > $teknikPutih + $eps) return 'merah';
    if ($teknikPutih > $teknikMerah + $eps) return 'putih';

    $juri1Merah = getJudgeOneTechniqueScore($detailMerahJson);
    $juri1Putih = getJudgeOneTechniqueScore($detailPutihJson);
    if ($juri1Merah > $juri1Putih + $eps) return 'merah';
    if ($juri1Putih > $juri1Merah + $eps) return 'putih';

    // Jika tiga tingkat sebelumnya masih sama, gunakan jumlah nilai Teknik
    // dari SELURUH 5 Juri sebagai tie-break berikutnya.
    $teknik5Merah = calculateAllFiveTechniqueScore($detailMerahJson);
    $teknik5Putih = calculateAllFiveTechniqueScore($detailPutihJson);
    if ($teknik5Merah > $teknik5Putih + $eps) return 'merah';
    if ($teknik5Putih > $teknik5Merah + $eps) return 'putih';

    return 'imbang';
}

// V38 - TOTAL NILAI EMBU AUTHORITATIVE
// Total pertandingan TIDAK boleh berubah karena tie-break. Total selalu dihitung
// dari jumlah K tiga Juri yang dipakai dikurangi denda final sudut tersebut.
function calculateEmbuOfficialTotalFromDetail($detailJson, float $denda): float {
    if (is_array($detailJson)) {
        $decoded = $detailJson;
    } else {
        $decoded = json_decode((string)$detailJson, true);
    }
    if (!is_array($decoded) || count($decoded) === 0) return 0.0;

    $rows = [];
    foreach ($decoded as $idx => $dj) {
        if (!is_array($dj)) continue;
        $rows[] = [
            'index' => (int)$idx,
            'k' => (float)embuJudgeKFromDetail($dj),
            'dianulir' => !empty($dj['dianulir']),
        ];
    }
    if (!$rows) return 0.0;

    $active = array_values(array_filter($rows, static fn($r) => empty($r['dianulir'])));
    if (count($rows) === 5 && count($active) !== 3) {
        usort($rows, static function($a, $b) {
            if ((float)$a['k'] === (float)$b['k']) return (int)$a['index'] <=> (int)$b['index'];
            return ((float)$a['k'] < (float)$b['k']) ? -1 : 1;
        });
        $active = array_slice($rows, 1, 3);
    }

    $nilaiMurni = 0.0;
    foreach ($active as $r) $nilaiMurni += (float)($r['k'] ?? 0);
    return max(0.0, $nilaiMurni - max(0.0, $denda));
}

function embuResolveFinalDenda(PDO $pdo, int $courtId, int $pesertaId, string $sudut, ?float $fallbackDenda = null): float {
    try {
        $st = $pdo->prepare("SELECT denda_manual,denda_waktu FROM embu_denda_state WHERE court_id=? AND peserta_id=? AND sudut=? LIMIT 1");
        $st->execute([$courtId,$pesertaId,$sudut]);
        if ($r = $st->fetch(PDO::FETCH_ASSOC)) {
            $stateTotal = max(0.0, (float)($r['denda_manual'] ?? 0) + (float)($r['denda_waktu'] ?? 0));
            // Samakan dengan logika tampilan existing: histori final menjadi fallback
            // bila state komponen masih 0 pada data legacy.
            if ($stateTotal > 0.00001 || $fallbackDenda === null || (float)$fallbackDenda <= 0) {
                return $stateTotal;
            }
        }
    } catch (Throwable $e) {}
    return max(0.0, (float)($fallbackDenda ?? 0));
}

function isByeMatch($atlet_merah, $atlet_putih, $jenis_lomba = '', $nama_kategori = '') {
    $m = strtoupper(trim((string)$atlet_merah));
    $p = strtoupper(trim((string)$atlet_putih));
    $jenis = strtolower(trim((string)$jenis_lomba));
    $kategori = strtolower(trim((string)$nama_kategori));

    // Tulisan BYE yang eksplisit selalu dianggap bye.
    if (strpos($m, 'BYE') !== false || strpos($p, 'BYE') !== false) return true;

    // EMBU tandoku/single memang hanya memiliki satu sudut. Jangan dianggap BYE
    // hanya karena atlet putih kosong atau '-'.
    $is_embu = (strpos($jenis, 'embu') !== false || strpos($kategori, 'embu') !== false);
    if ($is_embu) {
        return ($m === '' || $m === '-');
    }

    // RANDORI / pertandingan head-to-head membutuhkan dua sisi.
    if ($m === '' || $m === '-' || $p === '' || $p === '-') return true;
    return false;
}

$default_avatar = "data:image/svg+xml;utf8,<svg width='100' height='120' viewBox='0 0 100 120' fill='%231e293b' xmlns='http://www.w3.org/2000/svg'><rect width='100' height='120' fill='%231e293b'/><circle cx='50' cy='45' r='20' fill='%23334155'/><path d='M15 105C15 80 30 70 50 70C70 70 85 80 85 105H15Z' fill='%23334155'/></svg>";
$default_avatar_js_attr = htmlspecialchars(json_encode($default_avatar, JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8');


// ============================================================================
// RANDORI WARNING v1 - CATATAN PERINGATAN WASIT (TIDAK MENGUBAH SKOR)
// ============================================================================
function randoriWarningAllowedTypes(): array {
    // Kompatibilitas database: key legacy tetap dikenali, tetapi secara operasional
    // semuanya ditampilkan sebagai satu jenis: PERINGATAN.
    return [
        'MUNDUR' => 'PERINGATAN',
        'MUTER' => 'PERINGATAN',
        'MENYERANG_DI_LUAR_DO' => 'PERINGATAN',
    ];
}

function randoriWarningEmptySummary(): array {
    return [
        'merah' => ['MUNDUR'=>0, 'MUTER'=>0, 'MENYERANG_DI_LUAR_DO'=>0],
        'putih' => ['MUNDUR'=>0, 'MUTER'=>0, 'MENYERANG_DI_LUAR_DO'=>0],
    ];
}

function randoriWarningBuildSummary(PDO $pdo, int $courtId, int $pesertaId): array {
    $summary = randoriWarningEmptySummary();
    if ($courtId <= 0 || $pesertaId <= 0) return $summary;

    $st = $pdo->prepare("SELECT sudut, jenis_pelanggaran, COUNT(*) AS jumlah
                         FROM randori_warning_log
                         WHERE court_id = ? AND peserta_id = ? AND cancelled_at IS NULL
                         GROUP BY sudut, jenis_pelanggaran");
    $st->execute([$courtId, $pesertaId]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $sudut = strtolower(trim((string)($row['sudut'] ?? '')));
        $jenis = strtoupper(trim((string)($row['jenis_pelanggaran'] ?? '')));
        if (isset($summary[$sudut][$jenis])) {
            $summary[$sudut][$jenis] = max(0, (int)($row['jumlah'] ?? 0));
        }
    }
    return $summary;
}

function randoriWarningLatestActive(PDO $pdo, int $courtId, int $pesertaId): ?array {
    if ($courtId <= 0 || $pesertaId <= 0) return null;
    $st = $pdo->prepare("SELECT id, sudut, jenis_pelanggaran, created_at
                         FROM randori_warning_log
                         WHERE court_id = ? AND peserta_id = ? AND cancelled_at IS NULL
                         ORDER BY id DESC LIMIT 1");
    $st->execute([$courtId, $pesertaId]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!$row) return null;

    $labels = randoriWarningAllowedTypes();
    $jenis = strtoupper(trim((string)($row['jenis_pelanggaran'] ?? '')));
    return [
        'id' => (int)($row['id'] ?? 0),
        'sudut' => strtolower(trim((string)($row['sudut'] ?? 'merah'))) === 'putih' ? 'putih' : 'merah',
        'jenis' => $jenis,
        'label' => $labels[$jenis] ?? $jenis,
        'created_at' => $row['created_at'] ?? null,
    ];
}

function randoriWarningSyncSession(PDO $pdo, int $courtId, int $pesertaId, array $summary, ?array $last): void {
    // Key summary legacy tetap dipertahankan untuk kompatibilitas histori/database.
    $merah = json_encode($summary['merah'] ?? [], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    $putih = json_encode($summary['putih'] ?? [], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);

    // PRESENTATION FIX:
    // jenis_pelanggaran di log lama tetap MUNDUR/MUTER/dll.,
    // tetapi Layar TV harus menampilkan semuanya sebagai satu istilah: PERINGATAN.
    $lastForTv = $last;
    if (is_array($lastForTv)) {
        $legacyJenis = strtoupper(trim((string)($lastForTv['jenis'] ?? '')));
        if ($legacyJenis !== '') {
            $lastForTv['legacy_jenis'] = $legacyJenis;
            $lastForTv['jenis'] = 'PERINGATAN';
            $lastForTv['label'] = 'PERINGATAN';
        }
    }
    $lastJson = $lastForTv ? json_encode($lastForTv, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) : null;

    $st = $pdo->prepare("UPDATE session_matras
                         SET randori_warning_merah = ?, randori_warning_putih = ?, randori_warning_last = ?
                         WHERE court_id = ? AND peserta_id = ?");
    $st->execute([$merah, $putih, $lastJson, $courtId, $pesertaId]);
}

// --------------------------------------------------------------------------
// 4. AJAX HANDLERS
// --------------------------------------------------------------------------

// ============================================================================
// RESET HARI KE-2 V13 - ADMIN ONLY
// ---------------------------------------------------------------------------
// Mengembalikan seluruh pertandingan rundown_detail.hari = 2 ke kondisi
// seolah BELUM DIPERTANDINGKAN, TANPA menghapus jadwal/drawing dan TANPA
// mengubah susunan aktif Wasit pada Panel Koordinator.
// ============================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'reset_hari_2') {
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');

    try {
        if (empty($is_admin_login)) {
            throw new RuntimeException('Reset Hari ke-2 hanya boleh dilakukan oleh Admin.');
        }

        $konfirmasi = strtoupper(trim((string)($_POST['konfirmasi'] ?? '')));
        if ($konfirmasi !== 'RESET HARI 2') {
            throw new RuntimeException('Konfirmasi tidak sesuai. Ketik persis: RESET HARI 2');
        }

        $targetHari = 2;
        $stDay = $pdo->prepare("SELECT id, court, master_kelas_id, urutan, keterangan_partai
                                FROM rundown_detail
                                WHERE hari = ?
                                ORDER BY court ASC, urutan ASC, id ASC");
        $stDay->execute([$targetHari]);
        $dayRows = $stDay->fetchAll(PDO::FETCH_ASSOC) ?: [];
        if (!$dayRows) {
            throw new RuntimeException('Tidak ditemukan pertandingan Hari ke-2 pada rundown_detail.');
        }

        $rundownIds = [];
        $kelasIds = [];
        $gamePairs = [];
        foreach ($dayRows as $r) {
            $rid = (int)($r['id'] ?? 0);
            $kid = (int)($r['master_kelas_id'] ?? 0);
            if ($rid > 0) $rundownIds[$rid] = true;
            if ($kid > 0) $kelasIds[$kid] = true;

            $ket = (string)($r['keterangan_partai'] ?? '');
            if ($kid > 0 && preg_match('/\\bG-?\\s*(\\d+)\\b/i', $ket, $m)) {
                $gamePairs[$kid . ':G-' . (int)$m[1]] = [$kid, 'G-' . (int)$m[1]];
            }
        }
        $rundownIds = array_keys($rundownIds);
        $kelasIds = array_keys($kelasIds);

        $tableExists = static function(PDO $pdo, string $table): bool {
            try {
                $st = $pdo->prepare('SHOW TABLES LIKE ?');
                $st->execute([$table]);
                return (bool)$st->fetchColumn();
            } catch (Throwable $e) {
                return false;
            }
        };

        $deleted = [];
        $warnings = [];
        $deleteByRundownJoin = static function(PDO $pdo, string $table, string $column, int $hari) use ($tableExists, &$deleted, &$warnings): void {
            if (!$tableExists($pdo, $table)) return;
            // Nama tabel/kolom berasal dari daftar hard-coded di bawah, bukan input pengguna.
            try {
                $sql = "DELETE t FROM `{$table}` t
                        INNER JOIN rundown_detail rd ON rd.id = t.`{$column}`
                        WHERE rd.hari = ?";
                $st = $pdo->prepare($sql);
                $st->execute([$hari]);
                $deleted[$table] = ($deleted[$table] ?? 0) + $st->rowCount();
            } catch (Throwable $e) {
                $warnings[] = $table . ': ' . $e->getMessage();
            }
        };

        $pdo->beginTransaction();

        // 1) Nilai/hasil/jejak pertandingan Hari 2.
        foreach ([
            ['penilaian_sementara', 'peserta_id'],
            ['penilaian_embu_disahkan', 'peserta_id'],
            ['hasil_embu', 'peserta_id'],
            ['embu_denda_state', 'peserta_id'],
            ['embu_keterangan_denda', 'peserta_id'],
            ['randori_warning_log', 'peserta_id'],
            ['audit_juri_snapshot', 'peserta_id'],
            ['pengesahan_pertandingan', 'peserta_id'],
            ['var_recordings', 'peserta_id'],
            ['sinyal_pelanggaran', 'peserta_id'],
            ['tv_presensi_state', 'peserta_id'],
            ['session_matras', 'peserta_id'],
        ] as [$tbl, $col]) {
            $deleteByRundownJoin($pdo, $tbl, $col, $targetHari);
        }

        // 2) Status penugasan Panitera kembali antre.
        if ($tableExists($pdo, 'panitera_assignment_state')) {
            $st = $pdo->prepare("UPDATE panitera_assignment_state ps
                                 INNER JOIN rundown_detail rd ON rd.id = ps.rundown_id
                                 SET ps.status = 'queued', ps.started_at = NULL, ps.finished_at = NULL
                                 WHERE rd.hari = ?");
            $st->execute([$targetHari]);
            $deleted['panitera_assignment_state_reset'] = $st->rowCount();
        }

        // 3) Pending pergantian Wasit yang menempel pada partai Hari 2 dibersihkan,
        //    tetapi W1-W5 aktif TIDAK diubah.
        if ($tableExists($pdo, 'wasit_panel_assignment')) {
            try {
                $st = $pdo->prepare("UPDATE wasit_panel_assignment a
                                     INNER JOIN rundown_detail rd ON rd.id = a.pending_after_peserta_id
                                     SET a.pending_wasit_id = NULL,
                                         a.pending_after_peserta_id = NULL,
                                         a.pending_requested_at = NULL,
                                         a.pending_requested_by = NULL
                                     WHERE rd.hari = ?");
                $st->execute([$targetHari]);
                $deleted['pending_wasit_reset'] = $st->rowCount();
            } catch (Throwable $e) {
                $warnings[] = 'wasit_panel_assignment: ' . $e->getMessage();
            }
        }

        // 4) RESET HARI V15: reset hasil_drawing berdasarkan NOMOR GAME G-x,
        //    BUKAN `urutan` rundown. `urutan` adalah sequence Court lintas kelas/hari
        //    dan dapat kebetulan sama dengan nomor_undian milik game Hari 1.
        //    Mapping OFFSET ini sama dengan fallback pembacaan skor Randori existing.
        if ($tableExists($pdo, 'hasil_drawing')) {
            $stFindDrawing = $pdo->prepare("SELECT id FROM hasil_drawing WHERE kelas_id = ? ORDER BY id ASC LIMIT 1 OFFSET ?");
            $stResetDrawing = $pdo->prepare("UPDATE hasil_drawing
                                             SET skor_merah = 0, skor_putih = 0,
                                                 pemenang_id = 0, status = 'Belum'
                                             WHERE id = ?");
            $nDrawing = 0;
            foreach ($dayRows as $r) {
                $kid = (int)($r['master_kelas_id'] ?? 0);
                $ket = (string)($r['keterangan_partai'] ?? '');
                if ($kid <= 0 || !preg_match('/\bG-?\s*(\d+)\b/i', $ket, $gm)) continue;
                $gameNo = (int)$gm[1];
                if ($gameNo <= 0) continue;
                $offset = $gameNo - 1;
                $stFindDrawing->bindValue(1, $kid, PDO::PARAM_INT);
                $stFindDrawing->bindValue(2, $offset, PDO::PARAM_INT);
                $stFindDrawing->execute();
                $drawingId = (int)$stFindDrawing->fetchColumn();
                if ($drawingId <= 0) continue;
                $stResetDrawing->execute([$drawingId]);
                $nDrawing += $stResetDrawing->rowCount();
            }
            $deleted['hasil_drawing_reset'] = $nDrawing;
        }

        // 5) Hapus skor bagan HANYA game G-x yang memang berada pada Hari 2.
        if ($tableExists($pdo, 'log_skor_bagan') && $gamePairs) {
            $stDelLog = $pdo->prepare("DELETE FROM log_skor_bagan WHERE kelas_id = ? AND match_id = ?");
            $nLog = 0;
            foreach ($gamePairs as [$kid, $matchId]) {
                $stDelLog->execute([(int)$kid, (string)$matchId]);
                $nLog += $stDelLog->rowCount();
            }
            $deleted['log_skor_bagan'] = $nLog;
        }

        // 6) Medali otomatis kelas yang memiliki pertandingan Hari 2 harus dilepas.
        //    Nanti akan terbentuk kembali setelah kelas benar-benar selesai.
        if ($kelasIds && $tableExists($pdo, 'perolehan_medali')) {
            $ph = implode(',', array_fill(0, count($kelasIds), '?'));
            $st = $pdo->prepare("DELETE FROM perolehan_medali WHERE kelas_id IN ($ph)");
            $st->execute(array_values($kelasIds));
            $deleted['perolehan_medali'] = $st->rowCount();
        }

        // 7) Bangun ulang peserta turunan Double Elimination dari hasil yang MASIH sah
        //    (mis. hasil Hari 1). Game Hari 2 yang direset kembali menjadi placeholder
        //    sampai dependency-nya dimainkan lagi.
        foreach ($kelasIds as $kid) {
            try {
                syncDoubleEliminationCrossRundown($pdo, (int)$kid);
            } catch (Throwable $e) {
                $warnings[] = 'sync kelas ' . (int)$kid . ': ' . $e->getMessage();
            }
        }

        $pdo->commit();

        echo json_encode([
            'status' => 'success',
            'message' => 'Hari ke-2 berhasil direset. Jadwal/drawing dan Hari ke-1 tetap dipertahankan.',
            'hari' => $targetHari,
            'jumlah_partai' => count($dayRows),
            'jumlah_kelas' => count($kelasIds),
            'detail' => $deleted,
            'warnings' => $warnings,
        ], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        echo json_encode([
            'status' => 'error',
            'message' => $e->getMessage(),
        ], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    }
    exit;
}

// --------------------------------------------------------------------------
// PANEL WASIT UNTUK PANITERA (READ ONLY)
// Panitera hanya melihat panel AKTIF W1-W5 pada Court.
// pending_wasit_id sengaja tidak dipakai karena baru berlaku partai berikutnya.
// --------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['action'] ?? '') === 'get_panel_wasit_aktif') {
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');

    try {
        $court_id = max(1, (int)($_GET['court_id'] ?? 1));

        // SINKRON PANEL V2: Panitera tetap hanya membaca wasit_id aktif.
        // Pending dipromosikan hanya jika partai sebelumnya sudah DONE/SKIPPED.
        try {
            $stPromotePanel = $pdo->prepare("
                UPDATE wasit_panel_assignment a
                INNER JOIN panitera_assignment_state ps
                    ON ps.court_id = a.court_id
                   AND ps.rundown_id = a.pending_after_peserta_id
                SET a.wasit_id = a.pending_wasit_id,
                    a.pending_wasit_id = NULL,
                    a.pending_after_peserta_id = NULL,
                    a.pending_requested_at = NULL,
                    a.pending_requested_by = NULL,
                    a.assignment_version = a.assignment_version + 1,
                    a.assigned_at = NOW(),
                    a.assigned_by = COALESCE(a.assigned_by, 'AUTO_NEXT')
                WHERE a.court_id = ?
                  AND a.pending_wasit_id IS NOT NULL
                  AND ps.status IN ('done','skipped')
            ");
            $stPromotePanel->execute([$court_id]);
        } catch (Throwable $e) {
            // Fail-safe: pembacaan panel tetap berjalan.
        }

        $st = $pdo->prepare("
            SELECT
                a.posisi_juri,
                a.wasit_id,
                a.assignment_version,
                w.nama AS nama_wasit,
                COALESCE(
                    NULLIF(TRIM((
                        SELECT wc.tingkatan
                        FROM wasit_court wc
                        WHERE wc.court_id = a.court_id
                          AND wc.wasit_id = a.wasit_id
                        ORDER BY wc.posisi_wasit ASC, wc.id ASC
                        LIMIT 1
                    )), ''),
                    NULLIF(TRIM((
                        SELECT wc2.tingkatan
                        FROM wasit_court wc2
                        WHERE wc2.court_id = a.court_id
                          AND LOWER(TRIM(wc2.nama_wasit)) = LOWER(TRIM(w.nama))
                        ORDER BY wc2.posisi_wasit ASC, wc2.id ASC
                        LIMIT 1
                    )), ''),
                    ''
                ) AS tingkatan_wasit
            FROM wasit_panel_assignment a
            LEFT JOIN daftar_wasit w ON w.id = a.wasit_id
            WHERE a.court_id = ?
            ORDER BY a.posisi_juri ASC
        ");
        $st->execute([$court_id]);

        $byPos = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $pos = max(1, min(5, (int)($r['posisi_juri'] ?? 0)));
            $byPos[$pos] = [
                'posisi' => $pos,
                'wasit_id' => (int)($r['wasit_id'] ?? 0),
                'assignment_version' => (int)($r['assignment_version'] ?? 0),
                'nama' => trim((string)($r['nama_wasit'] ?? '')),
                'tingkatan' => trim((string)($r['tingkatan_wasit'] ?? '')),
            ];
        }

        $panel = [];
        $lengkap = true;
        for ($i = 1; $i <= 5; $i++) {
            $row = $byPos[$i] ?? ['posisi'=>$i, 'wasit_id'=>0, 'nama'=>'', 'tingkatan'=>''];
            if ((int)$row['wasit_id'] <= 0 || trim((string)$row['nama']) === '') $lengkap = false;
            $panel[] = $row;
        }

        echo json_encode([
            'status' => 'success',
            'court_id' => $court_id,
            'matras' => chr(64 + min(26, $court_id)),
            'lengkap' => $lengkap,
            'panel' => $panel,
        ], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    } catch (Throwable $e) {
        echo json_encode([
            'status' => 'error',
            'message' => 'Gagal membaca Panel Wasit: ' . $e->getMessage()
        ], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    }
    exit;
}

// --------------------------------------------------------------------------
// STATE PRESENTASI PRESENSI UNTUK LAYAR TV (KHUSUS EMBU BEREGU)
// --------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'set_presensi_tv') {
    header('Content-Type: application/json; charset=UTF-8');
    try {
        $court_id = max(1, (int)($_POST['court_id'] ?? 1));
        $peserta_id = (int)($_POST['peserta_id'] ?? 0);
        $nama_atlet = trim((string)($_POST['nama_atlet'] ?? ''));
        $foto_atlet = trim((string)($_POST['foto_atlet'] ?? ''));
        $urutan_atlet = max(1, (int)($_POST['urutan_atlet'] ?? 1));
        $total_atlet = max(1, (int)($_POST['total_atlet'] ?? 1));

        $st = $pdo->prepare("INSERT INTO tv_presensi_state
            (court_id, peserta_id, mode, nama_atlet, foto_atlet, urutan_atlet, total_atlet)
            VALUES (?, ?, 'presensi', ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                peserta_id=VALUES(peserta_id), mode='presensi', nama_atlet=VALUES(nama_atlet),
                foto_atlet=VALUES(foto_atlet), urutan_atlet=VALUES(urutan_atlet), total_atlet=VALUES(total_atlet)");
        $st->execute([$court_id, $peserta_id, $nama_atlet, $foto_atlet, $urutan_atlet, $total_atlet]);
        echo json_encode(['status'=>'success']);
    } catch (Throwable $e) {
        echo json_encode(['status'=>'error','message'=>$e->getMessage()]);
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'finish_presensi_tv') {
    header('Content-Type: application/json; charset=UTF-8');
    try {
        $court_id = max(1, (int)($_POST['court_id'] ?? 1));
        $peserta_id = (int)($_POST['peserta_id'] ?? 0);
        $st = $pdo->prepare("INSERT INTO tv_presensi_state (court_id,peserta_id,mode,nama_atlet,foto_atlet,urutan_atlet,total_atlet)
                            VALUES (?,?,'team',NULL,NULL,0,0)
                            ON DUPLICATE KEY UPDATE peserta_id=VALUES(peserta_id), mode='team', nama_atlet=NULL, foto_atlet=NULL, urutan_atlet=0, total_atlet=0");
        $st->execute([$court_id,$peserta_id]);
        echo json_encode(['status'=>'success']);
    } catch (Throwable $e) {
        echo json_encode(['status'=>'error','message'=>$e->getMessage()]);
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'finish_assignment') {
    header('Content-Type: application/json');
    $rid = (int)($_POST['rundown_id'] ?? 0);
    $court_id_post = (int)($_POST['court_id'] ?? 1);
    if ($rid <= 0) { 
        echo json_encode(['status'=>'error','message'=>'ID penugasan tidak valid.']); 
        exit; 
    }
    try {
        $stmt = $pdo->prepare("UPDATE panitera_assignment_state SET status='done', finished_at=NOW() WHERE court_id=? AND rundown_id=?");
        $stmt->execute([$court_id_post, $rid]);
        echo json_encode(['status'=>'success','message'=>'Partai selesai! Memuat penugasan urutan berikutnya.']);
    } catch (\Throwable $e) {
        echo json_encode(['status'=>'error','message'=>'Gagal menyelesaikan penugasan: ' . $e->getMessage()]);
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'publish_pemenang_tv') {
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    try {
        $court_id = max(1, (int)($_POST['court_id'] ?? 1));
        $peserta_id = (int)($_POST['peserta_id'] ?? 0);
        $pemenang = strtolower(trim((string)($_POST['pemenang'] ?? '')));
        $is_randori_post = (int)($_POST['is_randori'] ?? 0);

        if ($peserta_id <= 0) throw new Exception('Peserta tidak valid.');
        if (!in_array($pemenang, ['merah','putih','imbang'], true)) {
            throw new Exception('Status pemenang belum valid.');
        }

        // Session matras sudah berisi identitas/foto sejak PANGGIL KE MATRAS.
        // Saat publish kita TIDAK perlu mencari ulang foto/logo/kontingen.
        $stSession = $pdo->prepare("SELECT peserta_id, total_nilai_merah, total_nilai_putih, pemenang, is_randori FROM session_matras WHERE court_id = ? LIMIT 1");
        $stSession->execute([$court_id]);
        $smRow = $stSession->fetch(PDO::FETCH_ASSOC);
        if (!$smRow || (int)($smRow['peserta_id'] ?? 0) !== $peserta_id) {
            throw new Exception('Session matras tidak sesuai dengan peserta aktif. Silakan Panggil ke Matras ulang.');
        }

        $sm = (float)($smRow['total_nilai_merah'] ?? 0);
        $sp = (float)($smRow['total_nilai_putih'] ?? 0);

        if ($is_randori_post !== 1) {
            // Untuk Embu, publish harus memakai hasil tie-break FINAL, bukan pemenang
            // legacy yang mungkin tersimpan sebelum aturan tahap ke-4 dipasang.
            $stEm = $pdo->prepare("SELECT id,total_nilai_merah,total_nilai_putih,detail_juri_merah,detail_juri_putih,detail_juri,pemenang FROM hasil_embu WHERE peserta_id = ? ORDER BY id DESC LIMIT 1");
            $stEm->execute([$peserta_id]);
            if ($em = $stEm->fetch(PDO::FETCH_ASSOC)) {
                $sm = (float)($em['total_nilai_merah'] ?? $sm);
                $sp = (float)($em['total_nilai_putih'] ?? $sp);

                $winnerPublish = null;
                try {
                    $pubMerahDetail = (string)($em['detail_juri_merah'] ?? $em['detail_juri'] ?? '');
                    $pubPutihDetail = (string)($em['detail_juri_putih'] ?? '');

                    // V37: total nilai untuk Publish harus berasal dari snapshot final
                    // pada COURT + PARTAI yang sedang aktif. Tie-break hanya menentukan
                    // pemenang; tidak boleh mengambil total dari histori Court/tes lain.
                    $stFinalPub = $pdo->prepare("SELECT sudut,total_nilai,denda,detail_juri,disahkan_at
                                                FROM penilaian_embu_disahkan
                                                WHERE court_id=? AND peserta_id=? AND sudut IN ('merah','putih')
                                                ORDER BY disahkan_at DESC");
                    $stFinalPub->execute([$court_id, $peserta_id]);
                    $finalPub = [];
                    foreach ($stFinalPub->fetchAll(PDO::FETCH_ASSOC) as $fp) {
                        $sudutFp = strtolower(trim((string)($fp['sudut'] ?? '')));
                        if (!in_array($sudutFp, ['merah','putih'], true) || isset($finalPub[$sudutFp])) continue;
                        $finalPub[$sudutFp] = $fp;
                    }
                    if (isset($finalPub['merah'])) {
                        $pubMerahDetail = (string)($finalPub['merah']['detail_juri'] ?? $pubMerahDetail);
                    }
                    if (isset($finalPub['putih'])) {
                        $pubPutihDetail = (string)($finalPub['putih']['detail_juri'] ?? $pubPutihDetail);
                    }

                    // V38: Publish membawa TOTAL NILAI resmi setelah denda. Tie-break
                    // hanya menentukan pemenang, tidak pernah mengubah total menjadi 254.
                    if ($pubMerahDetail !== '') {
                        $dmPub = embuResolveFinalDenda($pdo,$court_id,$peserta_id,'merah',isset($finalPub['merah']) ? (float)($finalPub['merah']['denda'] ?? 0) : null);
                        $sm = calculateEmbuOfficialTotalFromDetail($pubMerahDetail,$dmPub);
                    }
                    if ($pubPutihDetail !== '') {
                        $dpPub = embuResolveFinalDenda($pdo,$court_id,$peserta_id,'putih',isset($finalPub['putih']) ? (float)($finalPub['putih']['denda'] ?? 0) : null);
                        $sp = calculateEmbuOfficialTotalFromDetail($pubPutihDetail,$dpPub);
                    }

                    if ($pubMerahDetail !== '' && $pubPutihDetail !== '') {
                        $winnerPublish = resolveEmbuWinnerByTieBreak($sm, $sp, $pubMerahDetail, $pubPutihDetail);
                    }
                } catch (Throwable $e) {}

                if ($winnerPublish === null) {
                    // Fallback terakhir untuk histori yang benar-benar tidak mempunyai detail.
                    $winnerPublish = strtolower(trim((string)($em['pemenang'] ?? '')));
                }
                if (in_array($winnerPublish, ['merah','putih','imbang'], true)) {
                    $pemenang = $winnerPublish;
                    if ((int)($em['id'] ?? 0) > 0) {
                        try {
                            $pdo->prepare("UPDATE hasil_embu SET pemenang=?, total_nilai_merah=?, total_nilai_putih=? WHERE id=?")
                                ->execute([$pemenang,$sm,$sp,(int)$em['id']]);
                        } catch (Throwable $e) {}
                    }
                }
            }
        }

        // Satu UPDATE utama: publish winner + skor. Tidak menyentuh media yang sudah benar.
        $stPub = $pdo->prepare("UPDATE session_matras
                                SET total_nilai_merah = ?, total_nilai_putih = ?, pemenang = ?,
                                    is_published = 1, is_randori = ?
                                WHERE court_id = ? AND peserta_id = ?");
        $stPub->execute([$sm, $sp, $pemenang, $is_randori_post, $court_id, $peserta_id]);

        // Verifikasi server-side: jangan mengirim status success bila state final tidak benar-benar tersimpan.
        $stVerify = $pdo->prepare("SELECT pemenang, is_published, total_nilai_merah, total_nilai_putih
                                   FROM session_matras
                                   WHERE court_id = ? AND peserta_id = ? LIMIT 1");
        $stVerify->execute([$court_id, $peserta_id]);
        $pubVerify = $stVerify->fetch(PDO::FETCH_ASSOC);
        if (!$pubVerify || (int)($pubVerify['is_published'] ?? 0) !== 1) {
            throw new RuntimeException('Status pemenang belum berhasil dikunci untuk Layar TV. Silakan coba Publish kembali.');
        }
        $pemenang = strtolower(trim((string)($pubVerify['pemenang'] ?? $pemenang)));
        $sm = (float)($pubVerify['total_nilai_merah'] ?? $sm);
        $sp = (float)($pubVerify['total_nilai_putih'] ?? $sp);

        try {
            $stAsg = $pdo->prepare("UPDATE panitera_assignment_state SET status='done', finished_at=COALESCE(finished_at,NOW()) WHERE court_id=? AND rundown_id=?");
            $stAsg->execute([$court_id, $peserta_id]);
        } catch (Throwable $e) {}

        // Publish adalah titik final yang authoritative. Jalankan repair sekali lagi
        // agar data lama / skor tie-break langsung mengisi game turunan.
        try {
            $stKid = $pdo->prepare("SELECT master_kelas_id FROM rundown_detail WHERE id=? LIMIT 1");
            $stKid->execute([$peserta_id]);
            $kidPublish = (int)$stKid->fetchColumn();
            if ($kidPublish > 0) syncDoubleEliminationCrossRundown($pdo, $kidPublish);
        } catch (Throwable $e) {}

        echo json_encode([
            'status' => 'success',
            'message' => 'Pemenang berhasil dipublikasikan ke Layar TV.',
            'court_id' => $court_id,
            'peserta_id' => $peserta_id,
            'is_published' => 1,
            'pemenang' => $pemenang,
            'total_nilai_merah' => $sm,
            'total_nilai_putih' => $sp,
            'published_at_ms' => (int)round(microtime(true) * 1000),
        ], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    } catch (Throwable $e) {
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'panggil_matras') {
    header('Content-Type: application/json');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');
    try {
        $court_id = max(1, (int)($_POST['court_id'] ?? 1));
        $peserta_id = (int)($_POST['peserta_id'] ?? 0);
        if ($peserta_id <= 0) throw new RuntimeException('Partai tidak valid.');
        assertGameInputAllowed($pdo, $peserta_id);
        
        $kategori = trim($_POST['kategori'] ?? '');
        $nama = trim($_POST['nama'] ?? '');
        $kontingen = trim($_POST['kontingen'] ?? '');
        $nama_merah = trim($_POST['nama_merah'] ?? '');
        $kontingen_merah = trim($_POST['kontingen_merah'] ?? '');
        $nama_putih = trim($_POST['nama_putih'] ?? '');
        $kontingen_putih = trim($_POST['kontingen_putih'] ?? '');
        
        $total_nilai_merah = (float)($_POST['total_nilai_merah'] ?? 0);
        $total_nilai_putih = (float)($_POST['total_nilai_putih'] ?? 0);
        
        $pemenang = trim($_POST['pemenang'] ?? '');
        $pemenang = ($pemenang === '' || strtolower($pemenang) === 'null') ? null : $pemenang;

        $foto_1 = trim($_POST['foto_1'] ?? '');
        $foto_2 = trim($_POST['foto_2'] ?? '');
        $foto_merah_1 = trim($_POST['foto_merah_1'] ?? '');
        $foto_merah_2 = trim($_POST['foto_merah_2'] ?? '');
        $foto_putih_1 = trim($_POST['foto_putih_1'] ?? '');
        $foto_putih_2 = trim($_POST['foto_putih_2'] ?? '');

        if (empty($foto_merah_1)) $foto_merah_1 = getLogoKontingen($pdo, $kontingen_merah);
        if (empty($foto_merah_2)) $foto_merah_2 = getLogoKontingen($pdo, $kontingen_merah);
        if (empty($foto_putih_1)) $foto_putih_1 = getLogoKontingen($pdo, $kontingen_putih);
        if (empty($foto_putih_2)) $foto_putih_2 = getLogoKontingen($pdo, $kontingen_putih);
        if (empty($foto_1)) $foto_1 = $foto_merah_1 ?: $foto_putih_1;
        if (empty($foto_2)) $foto_2 = $foto_merah_2 ?: $foto_putih_2;
        $logo_kontingen = trim($_POST['logo_kontingen'] ?? '');
        
        $is_randori = (int)($_POST['is_randori'] ?? 0);
        $is_beregu = (int)($_POST['is_beregu'] ?? 0);
        $is_berpasangan = (int)($_POST['is_berpasangan'] ?? 0);
        $active_corner = strtolower(trim($_POST['active_corner'] ?? 'merah'));
        if (!in_array($active_corner, ['merah', 'putih'], true)) $active_corner = 'merah';

        // SINKRON PANEL AKTIF V4:
        // Sebelum partai baru dipanggil, aktifkan pergantian Wasit yang memang
        // menunggu partai sebelumnya dan partai tersebut sudah selesai.
        try {
            $stPromoteBeforeCall = $pdo->prepare("
                UPDATE wasit_panel_assignment a
                INNER JOIN panitera_assignment_state ps
                    ON ps.court_id = a.court_id
                   AND ps.rundown_id = a.pending_after_peserta_id
                SET a.wasit_id = a.pending_wasit_id,
                    a.pending_wasit_id = NULL,
                    a.pending_after_peserta_id = NULL,
                    a.pending_requested_at = NULL,
                    a.pending_requested_by = NULL,
                    a.assignment_version = a.assignment_version + 1,
                    a.assigned_at = NOW(),
                    a.assigned_by = COALESCE(a.assigned_by, 'AUTO_NEXT')
                WHERE a.court_id = ?
                  AND a.pending_wasit_id IS NOT NULL
                  AND ps.status IN ('done','skipped')
            ");
            $stPromoteBeforeCall->execute([$court_id]);
        } catch (Throwable $e) {}

        try {
            $stResetFinal = $pdo->prepare("DELETE FROM penilaian_embu_disahkan WHERE court_id = ? AND peserta_id = ? AND sudut = ?");
            $stResetFinal->execute([$court_id, $peserta_id, $active_corner]);
        } catch (\Throwable $e) {}
        // OPTIMASI A2: schema session_matras diasumsikan sudah lengkap; tidak ada ALTER/SHOW COLUMNS saat pertandingan.

        // RANDORI WARNING v1: simpan konteks lama agar ringkasan peringatan
        // dapat diganti sesuai partai yang benar ketika PANGGIL KE MATRAS.
        $prev_session_peserta = 0;
        try {
            $stPrevWarn = $pdo->prepare("SELECT peserta_id FROM session_matras WHERE court_id = ? LIMIT 1");
            $stPrevWarn->execute([$court_id]);
            $prev_session_peserta = (int)$stPrevWarn->fetchColumn();
        } catch (Throwable $e) {}

        $stmt = $pdo->prepare("
            INSERT INTO session_matras (
                court_id, peserta_id, kategori, nama, kontingen, 
                nama_merah, kontingen_merah, nama_putih, kontingen_putih, 
                total_nilai_merah, total_nilai_putih, pemenang, 
                foto_1, foto_2, foto_merah_1, foto_merah_2, foto_putih_1, foto_putih_2, logo_kontingen,
                is_randori, is_beregu, is_berpasangan, active_corner
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE 
                peserta_id = VALUES(peserta_id),
                kategori = VALUES(kategori),
                nama = VALUES(nama),
                kontingen = VALUES(kontingen),
                nama_merah = VALUES(nama_merah),
                kontingen_merah = VALUES(kontingen_merah),
                nama_putih = VALUES(nama_putih),
                kontingen_putih = VALUES(kontingen_putih),
                total_nilai_merah = VALUES(total_nilai_merah),
                total_nilai_putih = VALUES(total_nilai_putih),
                pemenang = VALUES(pemenang),
                foto_1 = VALUES(foto_1),
                foto_2 = VALUES(foto_2),
                foto_merah_1 = VALUES(foto_merah_1),
                foto_merah_2 = VALUES(foto_merah_2),
                foto_putih_1 = VALUES(foto_putih_1),
                foto_putih_2 = VALUES(foto_putih_2),
                logo_kontingen = VALUES(logo_kontingen),
                is_randori = VALUES(is_randori),
                is_beregu = VALUES(is_beregu),
                is_berpasangan = VALUES(is_berpasangan),
                active_corner = VALUES(active_corner),
                is_published = 0
        ");
        
        $stmt->execute([
            $court_id, $peserta_id, $kategori, $nama, $kontingen,
            $nama_merah, $kontingen_merah, $nama_putih, $kontingen_putih,
            $total_nilai_merah, $total_nilai_putih, $pemenang,
            $foto_1, $foto_2, $foto_merah_1, $foto_merah_2, $foto_putih_1, $foto_putih_2, $logo_kontingen,
            $is_randori, $is_beregu, $is_berpasangan, $active_corner
        ]);

        // PANGGIL KE MATRAS adalah titik resmi pertandingan menjadi ACTIVE.
        // Ini menjadi sumber status Panel Koordinator; session lama tidak lagi
        // otomatis dianggap sebagai pertandingan yang sedang berjalan.
        try {
            $pdo->prepare("INSERT IGNORE INTO panitera_assignment_state (court_id,rundown_id,status) VALUES (?,?,'queued')")
                ->execute([$court_id,$peserta_id]);
            $pdo->prepare("UPDATE panitera_assignment_state SET status='active', finished_at=NULL WHERE court_id=? AND rundown_id=?")
                ->execute([$court_id,$peserta_id]);
        } catch (Throwable $e) {}

        // Peringatan Randori melekat pada rundown_id/peserta_id, bukan pada Court saja.
        // Saat partai dipanggil kembali, ringkasan lama partai tersebut dipulihkan dari log audit.
        if ($is_randori === 1) {
            try {
                $warnSummary = randoriWarningBuildSummary($pdo, $court_id, $peserta_id);
                $warnLast = randoriWarningLatestActive($pdo, $court_id, $peserta_id);
                randoriWarningSyncSession($pdo, $court_id, $peserta_id, $warnSummary, $warnLast);
            } catch (Throwable $e) {
                // Jika migrasi warning belum dijalankan, PANGGIL KE MATRAS tetap boleh berjalan.
            }
        }


        // Pada Embu Beregu, panggilan awal TV hanya menampilkan logo + nama kontingen.
        // Setelah PRESENSI selesai, mode akan berubah menjadi 'team' dan TV kembali
        // menampilkan logo + seluruh foto anggota regu.
        try {
            $modeTv = ($is_beregu === 1 && $is_randori === 0) ? 'intro' : 'team';
            $stTvState = $pdo->prepare("INSERT INTO tv_presensi_state (court_id,peserta_id,mode,nama_atlet,foto_atlet,urutan_atlet,total_atlet)
                                       VALUES (?,?,?,NULL,NULL,0,0)
                                       ON DUPLICATE KEY UPDATE peserta_id=VALUES(peserta_id), mode=VALUES(mode), nama_atlet=NULL, foto_atlet=NULL, urutan_atlet=0, total_atlet=0");
            $stTvState->execute([$court_id, $peserta_id, $modeTv]);
        } catch (Throwable $e) {}

        echo json_encode(['status' => 'success', 'message' => 'Peserta dipanggil ke Matras & TV disinkronkan!']);
    } catch (\Throwable $e) {
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'sync_randori_tv') {
    header('Content-Type: application/json');
    try {
        $court_id = (int)$_POST['court_id'];
        $skor_merah = (int)($_POST['skor_merah'] ?? 0);
        $skor_putih = (int)($_POST['skor_putih'] ?? 0);

        // Live sync hanya boleh memperbarui skor SELAMA hasil belum dipublish.
        // Request skor yang terlambat tidak boleh menghapus/menimpa pemenang final.
        $stmt = $pdo->prepare("UPDATE session_matras
                               SET total_nilai_merah = ?, total_nilai_putih = ?
                               WHERE court_id = ? AND COALESCE(is_published, 0) = 0");
        $stmt->execute([$skor_merah, $skor_putih, $court_id]);

        echo json_encode(['status' => 'success']);
    } catch (\Throwable $e) {
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action']) && $_GET['action'] === 'get_live_scores') {
    header('Content-Type: application/json');
    try {
        $court_id = (int)($_GET['court_id'] ?? 1);
        $peserta_id = (int)($_GET['peserta_id'] ?? 0);
        $final_only = (int)($_GET['final_only'] ?? 0) === 1;
        $corners = ['merah', 'putih'];
        $result_data = [];

        if ($final_only) {
            $stFinal = $pdo->prepare("SELECT sudut, nilai_murni, denda, total_nilai, detail_juri FROM penilaian_embu_disahkan WHERE court_id = ? AND peserta_id = ?");
            $stFinal->execute([$court_id, $peserta_id]);
            $finalRows = [];
            foreach ($stFinal->fetchAll(PDO::FETCH_ASSOC) as $fr) {
                $key = strtolower(trim($fr['sudut'] ?? ''));
                if (in_array($key, $corners, true)) $finalRows[$key] = $fr;
            }

            foreach ($corners as $s) {
                $fr = $finalRows[$s] ?? null;
                $detailFinal = [];
                if ($fr && !empty($fr['detail_juri'])) {
                    $decodedFinal = json_decode($fr['detail_juri'], true);
                    if (is_array($decodedFinal)) {
                        foreach ($decodedFinal as $dj) {
                            if (!is_array($dj)) continue;
                            $pos = (int)($dj['juri'] ?? $dj['posisi'] ?? 0);
                            if ($pos <= 0) continue;
                            $detailFinal[] = embuBuildKtDetailRow(
                                $pos,
                                embuJudgeKFromDetail($dj),
                                embuJudgeTFromDetail($dj),
                                !empty($dj['dianulir'])
                            );
                        }
                    }
                }
                $result_data[$s] = [
                    'detail' => $detailFinal,
                    'nilai_murni' => $fr ? (float)$fr['nilai_murni'] : 0.0,
                    'denda' => $fr ? (float)$fr['denda'] : 0.0,
                    'total' => $fr ? (float)$fr['total_nilai'] : 0.0,
                    'disahkan' => $fr !== null
                ];
            }

            echo json_encode([
                'status' => 'success',
                'scores' => $result_data,
                'panel_wasit' => array_values(loadActiveJudgePanelMap($pdo, $court_id, 5)),
            ], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
            exit;
        }

        $em_res = null;
        $st_em = $pdo->prepare("SELECT * FROM hasil_embu WHERE peserta_id = ? ORDER BY id DESC LIMIT 1");
        $st_em->execute([$peserta_id]);
        $em_res = $st_em->fetch(PDO::FETCH_ASSOC) ?: null;

        foreach ($corners as $s) {
            // Denda harus melekat ke sudut masing-masing, bukan satu nilai global Merah/Putih.
            $dendaState = embuDendaStateRead($pdo, $court_id, $peserta_id, $s);
            $denda = (float)$dendaState['total'];
            // Histori lama tanpa embu_denda_state: jika sudut sudah disahkan, ambil denda final per sudut.
            if ($denda <= 0) {
                try {
                    $stDf = $pdo->prepare("SELECT denda FROM penilaian_embu_disahkan WHERE court_id=? AND peserta_id=? AND sudut=? LIMIT 1");
                    $stDf->execute([$court_id,$peserta_id,$s]);
                    $vDf = $stDf->fetchColumn();
                    if ($vDf !== false) $denda = max(0.0, (float)$vDf);
                } catch (Throwable $e) {}
            }
            $detail = [];
            $subtotalTerisi = [];

            $stmt = $pdo->prepare("SELECT posisi_juri, nilai_komposisi, nilai_teknik FROM penilaian_sementara WHERE court_id = ? AND peserta_id = ? AND sudut = ? ORDER BY posisi_juri ASC");
            $stmt->execute([$court_id, $peserta_id, $s]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            if (!empty($rows)) {
                foreach ($rows as $r) {
                    $pos = (int)$r['posisi_juri'];
                    $nk = (float)$r['nilai_komposisi'];
                    $nt = (float)$r['nilai_teknik'];
                    $sub = $nk; // K sudah merupakan total 10 komponen; T tidak ditambahkan lagi.
                    if ($nk > 0 || $nt > 0) {
                        $detail[] = embuBuildKtDetailRow($pos, $nk, $nt, false);
                        $subtotalTerisi[] = ['index' => count($detail) - 1, 'subtotal' => $sub];
                    }
                }
            } else {
                $raw_json = ($s === 'putih') ? ($em_res['detail_juri_putih'] ?? '') : ($em_res['detail_juri_merah'] ?? $em_res['detail_juri'] ?? '');
                if (!empty($raw_json) && $raw_json !== '[]') {
                    $decoded = json_decode($raw_json, true);
                    if (is_array($decoded)) {
                        foreach ($decoded as $dj) {
                            if (!is_array($dj)) continue;
                            $nk = embuJudgeKFromDetail($dj);
                            $nt = embuJudgeTFromDetail($dj);
                            $posisi = (int)($dj['juri'] ?? $dj['posisi'] ?? 1);
                            $sub = $nk;
                            if ($nk > 0 || $nt > 0) {
                                $detail[] = embuBuildKtDetailRow($posisi, $nk, $nt, !empty($dj['dianulir']));
                                $subtotalTerisi[] = ['index' => count($detail) - 1, 'subtotal' => $sub];
                            }
                        }
                    }
                }
            }

            $nilaiMurni = 0.0;
            if (count($subtotalTerisi) === 5) {
                usort($subtotalTerisi, function($a, $b) {
                    if ($a['subtotal'] == $b['subtotal']) return $a['index'] <=> $b['index'];
                    return $a['subtotal'] <=> $b['subtotal'];
                });
                if (isset($detail[$subtotalTerisi[0]['index']])) $detail[$subtotalTerisi[0]['index']]['dianulir'] = true;
                if (isset($detail[$subtotalTerisi[4]['index']])) $detail[$subtotalTerisi[4]['index']]['dianulir'] = true;
                for ($x = 1; $x <= 3; $x++) {
                    $nilaiMurni += (float)$subtotalTerisi[$x]['subtotal'];
                }
            } else {
                foreach ($subtotalTerisi as $sv) {
                    $nilaiMurni += (float)$sv['subtotal'];
                }
            }
            $total = max(0, $nilaiMurni - $denda);

            $result_data[$s] = [
                'detail' => $detail,
                'nilai_murni' => $nilaiMurni,
                'denda' => $denda,
                'total' => $total
            ];
        }

        echo json_encode([
            'status' => 'success',
            'scores' => $result_data,
            // Piggyback pada polling skor existing agar nama Juri ikut realtime tanpa request tambahan.
            'panel_wasit' => array_values(loadActiveJudgePanelMap($pdo, $court_id, 5)),
        ], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    } catch (\Throwable $e) {
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_temp_embu') {
    header('Content-Type: application/json');
    try {
        $court_id = max(1, (int)($_POST['court_id'] ?? 1));
        $kelas_id = (int)($_POST['kelas_id'] ?? 0);
        $peserta_id = (int)$_POST['peserta_id'];
        $sudut = strtolower(trim($_POST['sudut'] ?? 'merah'));
        if (!in_array($sudut, ['merah', 'putih'])) $sudut = 'merah';

        $dendaPostedTotal = max(0, (float)($_POST['denda'] ?? 0));
        $dendaManual = max(0, (float)($_POST['denda_manual'] ?? 0));
        $dendaWaktu = max(0, (float)($_POST['denda_waktu'] ?? 0));
        $waktuTerpakai = isset($_POST['waktu_terpakai_detik']) && $_POST['waktu_terpakai_detik'] !== ''
            ? max(0, (int)$_POST['waktu_terpakai_detik'])
            : null;

        // V38: angka DENDA yang terlihat pada form harus sama dengan angka yang
        // dipakai server saat SAHKAN. Pada histori lama hidden manual/waktu bisa 0
        // sementara input denda total sudah 5, sehingga preview 249 tetapi DB 254.
        $dendaKomponen = $dendaManual + $dendaWaktu;
        if (abs($dendaPostedTotal - $dendaKomponen) > 0.00001) {
            $dendaManual = max(0.0, $dendaPostedTotal - $dendaWaktu);
        }
        $denda = $dendaManual + $dendaWaktu;
        $keteranganDenda = trim((string)($_POST['keterangan_denda'] ?? ''));
        $komposisi = $_POST['komposisi'] ?? [];
        $teknik = $_POST['teknik'] ?? [];
        $kt_version = (int)($_POST['kt_version'] ?? 0);
        if ($kt_version !== 2) throw new RuntimeException('Format K/T lama terdeteksi. Silakan reload halaman Input Penilaian.');

        if ($peserta_id > 0) {
            $pdo->beginTransaction();
            embuDendaStateSave($pdo, $court_id, $peserta_id, $sudut, $dendaManual, $dendaWaktu, $waktuTerpakai);
            embuKeteranganDendaSave($pdo, $court_id, $peserta_id, $sudut, $keteranganDenda);
            $maxJuri = max(count($komposisi), count($teknik));
            $detail = [];
            $subtotalTerisi = [];

            // HARDENING NILAI WASIT V25:
            // save_temp_embu TIDAK BOLEH menulis 0/0 ke slot Juri yang masih kosong.
            // Nilai valid yang baru saja dikirim perangkat Wasit bisa masuk bersamaan
            // dengan autosave Panitera; slot kosong dari snapshot form lama harus di-skip
            // agar tidak menimpa nilai Wasit tersebut.
            $stTempExisting = $pdo->prepare("SELECT nilai_komposisi, nilai_teknik
                                             FROM penilaian_sementara
                                             WHERE court_id=? AND posisi_juri=? AND peserta_id=? AND sudut=?
                                             LIMIT 1 FOR UPDATE");
            $stTempUpsert = $pdo->prepare("INSERT INTO penilaian_sementara
                    (court_id, posisi_juri, peserta_id, sudut, nilai_komposisi, nilai_teknik)
                    VALUES (?, ?, ?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE
                        nilai_komposisi=VALUES(nilai_komposisi),
                        nilai_teknik=VALUES(nilai_teknik)");

            for ($i = 0; $i < $maxJuri; $i++) {
                $posisi = $i + 1;
                $rawNk = trim((string)($komposisi[$i] ?? ''));
                $rawNt = trim((string)($teknik[$i] ?? ''));

                // Keduanya kosong = belum ada input Panitera pada slot ini.
                // Jangan membuat / menimpa row 0/0.
                if ($rawNk === '' && $rawNt === '') continue;

                // Jika hanya salah satu field sedang diketik, pertahankan field lain
                // yang mungkin sudah lebih dulu disimpan oleh perangkat Wasit.
                $stTempExisting->execute([$court_id, $posisi, $peserta_id, $sudut]);
                $existingTemp = $stTempExisting->fetch(PDO::FETCH_ASSOC) ?: null;
                $nk = ($rawNk !== '')
                    ? (float)$rawNk
                    : (float)($existingTemp['nilai_komposisi'] ?? 0);
                $nt = ($rawNt !== '')
                    ? (float)$rawNt
                    : (float)($existingTemp['nilai_teknik'] ?? 0);

                $stTempUpsert->execute([$court_id, $posisi, $peserta_id, $sudut, $nk, $nt]);

                $subtotal = $nk; // K = total resmi juri; T khusus tie-break.
                if ($nk > 0 || $nt > 0) {
                    $detail[] = embuBuildKtDetailRow($posisi, $nk, $nt, false);
                    $subtotalTerisi[] = ['index' => count($detail) - 1, 'subtotal' => $subtotal];
                }
            }

            $nilaiMurni = 0.0;
            if (count($subtotalTerisi) === 5) {
                usort($subtotalTerisi, function($a, $b) {
                    if ($a['subtotal'] == $b['subtotal']) return $a['index'] <=> $b['index'];
                    return $a['subtotal'] <=> $b['subtotal'];
                });
                if (isset($detail[$subtotalTerisi[0]['index']])) $detail[$subtotalTerisi[0]['index']]['dianulir'] = true;
                if (isset($detail[$subtotalTerisi[4]['index']])) $detail[$subtotalTerisi[4]['index']]['dianulir'] = true;
                for ($x = 1; $x <= 3; $x++) {
                    $nilaiMurni += (float)$subtotalTerisi[$x]['subtotal'];
                }
            } else {
                foreach ($subtotalTerisi as $sv) {
                    $nilaiMurni += (float)$sv['subtotal'];
                }
            }
            $total = max(0, $nilaiMurni - $denda);
            $detailJson = json_encode($detail, JSON_UNESCAPED_UNICODE);

            if ($kelas_id > 0) {
                $stmtCek = $pdo->prepare("SELECT * FROM hasil_embu WHERE peserta_id=? AND kelas_id=? ORDER BY id DESC LIMIT 1");
                $stmtCek->execute([$peserta_id, $kelas_id]);
                $existingRow = $stmtCek->fetch(PDO::FETCH_ASSOC);

                if ($existingRow) {
                    $id_hasil = $existingRow['id'];
                    if ($sudut === 'putih') {
                        $pdo->prepare("UPDATE hasil_embu SET total_nilai_putih = ?, total_nilai = ?, detail_juri_putih = ? WHERE id = ?")->execute([$total, $total, $detailJson, $id_hasil]);
                    } else {
                        $pdo->prepare("UPDATE hasil_embu SET total_nilai_merah = ?, total_nilai = ?, detail_juri_merah = ?, detail_juri = ? WHERE id = ?")->execute([$total, $total, $detailJson, $detailJson, $id_hasil]);
                    }
                } else {
                    if (count($detail) > 0) {
                        $t_merah = ($sudut === 'merah') ? $total : 0.00;
                        $t_putih = ($sudut === 'putih') ? $total : 0.00;
                        $m_detail = ($sudut === 'merah') ? $detailJson : null;
                        $p_detail = ($sudut === 'putih') ? $detailJson : null;
                        $pdo->prepare("INSERT INTO hasil_embu (peserta_id, kelas_id, total_nilai, total_nilai_merah, total_nilai_putih, denda, detail_juri, detail_juri_merah, detail_juri_putih) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)")
                            ->execute([$peserta_id, $kelas_id, $total, $t_merah, $t_putih, $denda, $m_detail, $m_detail, $p_detail]);
                    }
                }
            }

            $pdo->commit();
        }
        echo json_encode(['status' => 'success']);
    } catch (\Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
    exit;
}


// --------------------------------------------------------------------------
// RANDORI WARNING v1 - TAMBAH / UNDO PERINGATAN
// --------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_randori_warning') {
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    try {
        $court_id = max(1, (int)($_POST['court_id'] ?? 1));
        $kelas_id = (int)($_POST['kelas_id'] ?? 0);
        $peserta_id = (int)($_POST['peserta_id'] ?? 0);
        $sudut = strtolower(trim((string)($_POST['sudut'] ?? 'merah')));
        $jenis = strtoupper(trim((string)($_POST['jenis'] ?? '')));
        if (!in_array($sudut, ['merah','putih'], true)) throw new RuntimeException('Sudut Randori tidak valid.');

        $allowed = randoriWarningAllowedTypes();
        if (!isset($allowed[$jenis])) throw new RuntimeException('Jenis peringatan tidak valid.');
        if ($kelas_id <= 0 || $peserta_id <= 0) throw new RuntimeException('Data pertandingan Randori tidak valid.');
        assertGameInputAllowed($pdo, $peserta_id);

        $stSession = $pdo->prepare("SELECT peserta_id, is_randori FROM session_matras WHERE court_id = ? LIMIT 1");
        $stSession->execute([$court_id]);
        $sessionRow = $stSession->fetch(PDO::FETCH_ASSOC);
        if (!$sessionRow || (int)($sessionRow['peserta_id'] ?? 0) !== $peserta_id || (int)($sessionRow['is_randori'] ?? 0) !== 1) {
            throw new RuntimeException('Partai Randori belum aktif di matras. Klik PANGGIL KE MATRAS terlebih dahulu.');
        }

        $pdo->beginTransaction();
        $st = $pdo->prepare("INSERT INTO randori_warning_log
            (court_id, kelas_id, peserta_id, sudut, jenis_pelanggaran, source)
            VALUES (?, ?, ?, ?, ?, 'INPUT_PENILAIAN')");
        $st->execute([$court_id, $kelas_id, $peserta_id, $sudut, $jenis]);
        $warningId = (int)$pdo->lastInsertId();

        $summary = randoriWarningBuildSummary($pdo, $court_id, $peserta_id);
        $last = [
            'id' => $warningId,
            'sudut' => $sudut,
            'jenis' => $jenis,
            'label' => $allowed[$jenis],
            'created_at' => date('Y-m-d H:i:s'),
        ];
        randoriWarningSyncSession($pdo, $court_id, $peserta_id, $summary, $last);
        $pdo->commit();

        echo json_encode([
            'status'=>'success',
            'message'=>'Peringatan dicatat untuk Pita ' . ucfirst($sudut) . '.',
            'warnings'=>$summary,
            'last'=>$last,
        ], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        echo json_encode(['status'=>'error','message'=>$e->getMessage()]);
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'undo_randori_warning') {
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    try {
        $court_id = max(1, (int)($_POST['court_id'] ?? 1));
        $peserta_id = (int)($_POST['peserta_id'] ?? 0);
        $sudut = strtolower(trim((string)($_POST['sudut'] ?? 'merah')));
        if (!in_array($sudut, ['merah','putih'], true)) throw new RuntimeException('Sudut Randori tidak valid.');
        if ($peserta_id <= 0) throw new RuntimeException('Data pertandingan Randori tidak valid.');

        $pdo->beginTransaction();
        $stLast = $pdo->prepare("SELECT id, jenis_pelanggaran
                                 FROM randori_warning_log
                                 WHERE court_id = ? AND peserta_id = ? AND sudut = ? AND cancelled_at IS NULL
                                 ORDER BY id DESC LIMIT 1 FOR UPDATE");
        $stLast->execute([$court_id, $peserta_id, $sudut]);
        $rowLast = $stLast->fetch(PDO::FETCH_ASSOC);
        if (!$rowLast) throw new RuntimeException('Belum ada peringatan aktif yang dapat dibatalkan pada Pita ' . ucfirst($sudut) . '.');

        $stCancel = $pdo->prepare("UPDATE randori_warning_log SET cancelled_at = NOW() WHERE id = ? AND cancelled_at IS NULL");
        $stCancel->execute([(int)$rowLast['id']]);

        $summary = randoriWarningBuildSummary($pdo, $court_id, $peserta_id);
        $labels = randoriWarningAllowedTypes();
        $jenisBatal = strtoupper((string)($rowLast['jenis_pelanggaran'] ?? ''));
        // Simpan event UNDO sebagai event terakhir agar TV perangkat lain tidak
        // menganggap warning aktif sebelumnya sebagai warning baru.
        $last = [
            'id' => (int)$rowLast['id'],
            'sudut' => $sudut,
            'jenis' => $jenisBatal,
            'label' => $labels[$jenisBatal] ?? $jenisBatal,
            'action' => 'undo',
            'created_at' => date('Y-m-d H:i:s'),
        ];
        randoriWarningSyncSession($pdo, $court_id, $peserta_id, $summary, $last);
        $pdo->commit();

        echo json_encode([
            'status'=>'success',
            'message'=>'Peringatan terakhir dibatalkan untuk Pita ' . ucfirst($sudut) . '.',
            'warnings'=>$summary,
            'last'=>$last,
        ], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        echo json_encode(['status'=>'error','message'=>$e->getMessage()]);
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_randori_score') {
    header('Content-Type: application/json');
    try {
        $court_id = max(1, (int)($_POST['court_id'] ?? 1));
        $kelas_id = (int)$_POST['kelas_id'];
        $peserta_id = (int)$_POST['peserta_id']; 
        $skor_merah = max(0, (int)($_POST['skor_merah'] ?? 0));
        $skor_putih = max(0, (int)($_POST['skor_putih'] ?? 0));

        if ($peserta_id <= 0) throw new Exception('Data peserta/partai randori tidak valid.');
        assertGameInputAllowed($pdo, $peserta_id);

        $pemenang_randori = null;
        if ($skor_merah > $skor_putih) $pemenang_randori = 'merah';
        elseif ($skor_putih > $skor_merah) $pemenang_randori = 'putih';
        else $pemenang_randori = 'imbang';

        $pdo->beginTransaction();
        
        $stRd = $pdo->prepare("SELECT * FROM rundown_detail WHERE id = ? LIMIT 1");
        $stRd->execute([$peserta_id]);
        $rd = $stRd->fetch(PDO::FETCH_ASSOC);

        if (!$rd) throw new Exception('Data rundown partai tidak ditemukan.');

        $stmt = $pdo->prepare("UPDATE hasil_drawing SET skor_merah = ?, skor_putih = ?, status = 'Selesai' WHERE kelas_id = ? AND (nomor_undian = ? OR id = ?)");
        $stmt->execute([$skor_merah, $skor_putih, $rd['master_kelas_id'], $rd['urutan'], $peserta_id]);
        
        // Simpan skor ke log bagan. Kegagalan logging tidak boleh menggagalkan penyimpanan skor utama.
        try {
            // Ambil ID game HANYA dari keterangan_partai.
            // Jangan memindai atlet_merah/atlet_putih karena isinya bisa berupa
            // "Pemenang G-x" / "Kalah G-x" dan dapat membuat skor masuk ke game yang salah.
            $m_id = '';
            if (preg_match('/\bG-?\s*(\d+)\b/i', (string)($rd['keterangan_partai'] ?? ''), $matches)) {
                $m_id = 'G-' . (int)$matches[1];
            }

            if ($m_id !== '') {
                $kelas_id_untuk_bagan = (int)($rd['master_kelas_id'] ?? $kelas_id);
                $st_bagan = $pdo->prepare("INSERT INTO log_skor_bagan (kelas_id, match_id, skor_merah, skor_putih) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE skor_merah = VALUES(skor_merah), skor_putih = VALUES(skor_putih)");
                $st_bagan->execute([$kelas_id_untuk_bagan, $m_id, $skor_merah, $skor_putih]);
            }

            // Jangan hapus G-1. Skor seluruh game harus tetap tersimpan agar bagan dapat menampilkan hasil terbaru.
        } catch (\Throwable $e) {
            // Abaikan error log bagan; skor utama tetap diproses.
        }

        // Propagasikan hasil ke seluruh jalur Double Elimination Cross sekarang juga.
        // Dengan begitu G-9/G-10/G-12 dst sudah benar sebelum halaman berpindah,
        // tanpa bergantung pada drawing_bagan.php sedang terbuka atau tidak.
        try {
            syncDoubleEliminationCrossRundown($pdo, (int)($rd['master_kelas_id'] ?? $kelas_id));
        } catch (\Throwable $e) {}

        if ($stmt->rowCount() === 0) {
            $match_id = 1; 
            if (preg_match('/G-(\d+)/i', $rd['keterangan_partai'], $matches)) {
                $match_id = (int)$matches[1];
            }
            
            $offset = max(0, $match_id - 1);
            $kelas_id = (int)$rd['master_kelas_id'];

            $stmtId = $pdo->prepare("SELECT id FROM hasil_drawing WHERE kelas_id = ? ORDER BY id ASC LIMIT 1 OFFSET ?");
            $stmtId->bindValue(1, $kelas_id, PDO::PARAM_INT);
            $stmtId->bindValue(2, $offset, PDO::PARAM_INT);
            $stmtId->execute();
            $targetRow = $stmtId->fetch(PDO::FETCH_ASSOC);

            if ($targetRow) {
                $targetId = $targetRow['id'];
                $stmtFallback = $pdo->prepare("UPDATE hasil_drawing SET skor_merah = ?, skor_putih = ?, status = 'Selesai' WHERE id = ?");
                $stmtFallback->execute([$skor_merah, $skor_putih, $targetId]);
            }
        }

        // PERBAIKAN BUG: Simpan juga pemenangnya ke session, jangan di-NULL-kan
        $stUpdateSession = $pdo->prepare("UPDATE session_matras SET total_nilai_merah = ?, total_nilai_putih = ?, pemenang = ?, is_published = 0, is_randori = 1 WHERE court_id = ?");
        $stUpdateSession->execute([$skor_merah, $skor_putih, $pemenang_randori, $court_id]);

        $stAsg = $pdo->prepare("UPDATE panitera_assignment_state SET status='done', finished_at=NOW() WHERE court_id=? AND rundown_id=?");
        $stAsg->execute([$court_id, $peserta_id]);

        $pdo->commit();

        // Sinkronisasi medali otomatis Randori Double Elimination.
        // Aturan final:
        // - Emas/Perak: G-14 jika juara Winner Bracket menang.
        // - Jika juara Loser Bracket menang G-14, penentuan Emas/Perak di G-15.
        // - Perunggu bersama: Kalah G-13 dan Kalah G-12.
        $hasil_medali_otomatis = null;
        try {
            if (function_exists('sinkronMedaliRandoriDouble')) {
                $hasil_medali_otomatis = sinkronMedaliRandoriDouble(
                    $pdo,
                    (int)($rd['master_kelas_id'] ?? $kelas_id)
                );
            }
        } catch (\Throwable $e) {
            // Kegagalan sinkronisasi medali tidak boleh membatalkan skor pertandingan.
            error_log('Sinkronisasi medali gagal: ' . $e->getMessage());
        }
        
        // Skor berubah, tetapi struktur drawing tidak berubah.
        // Jangan memaksa regenerate rundown dari manajemen_jadwal di sini karena
        // dapat menimpa jalur Double Elimination (mis. G-9/G-10) dengan referensi lama.
        
        echo json_encode([
            'status' => 'success',
            'message' => 'Skor Randori berhasil disimpan & status partai menjadi SELESAI!',
            'pemenang' => $pemenang_randori,
            'medali' => $hasil_medali_otomatis
        ]);
    } catch (\Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_embu_score') {
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    try {
        $court_id = max(1, (int)($_POST['court_id'] ?? 1));
        $kelas_id = (int)($_POST['kelas_id'] ?? 0);
        $peserta_id = (int)($_POST['peserta_id'] ?? 0);
        $sudut = strtolower(trim((string)($_POST['sudut'] ?? 'merah')));
        if (!in_array($sudut, ['merah', 'putih'], true)) $sudut = 'merah';

        $dendaManual = max(0, (float)($_POST['denda_manual'] ?? $_POST['denda'] ?? 0));
        $dendaWaktu = max(0, (float)($_POST['denda_waktu'] ?? 0));
        $waktuTerpakai = isset($_POST['waktu_terpakai_detik']) && $_POST['waktu_terpakai_detik'] !== ''
            ? max(0, (int)$_POST['waktu_terpakai_detik'])
            : null;
        $denda = $dendaManual + $dendaWaktu;
        $keteranganDenda = trim((string)($_POST['keterangan_denda'] ?? ''));
        $komposisi = $_POST['komposisi'] ?? [];
        $teknik = $_POST['teknik'] ?? [];
        $kt_version = (int)($_POST['kt_version'] ?? 0);
        if ($kt_version !== 2) throw new RuntimeException('Format K/T lama terdeteksi. Silakan reload halaman Input Penilaian sebelum SAHKAN NILAI.');
        if ($kelas_id <= 0 || $peserta_id <= 0) throw new Exception('Kategori kelas atau data peserta tidak valid.');
        assertGameInputAllowed($pdo, $peserta_id);

        $maxJuri = max(count($komposisi), count($teknik));
        if ($maxJuri <= 0) throw new Exception('Data penilaian juri kosong.');
        for ($i = 0; $i < $maxJuri; $i++) {
            if (($komposisi[$i] ?? '') === '' || ($teknik[$i] ?? '') === '') {
                throw new Exception('Penilaian belum lengkap. Semua juri wajib memiliki nilai K dan T.');
            }
            $kCheck = (float)$komposisi[$i];
            $tCheck = (float)$teknik[$i];
            if ($kCheck < 60 || $kCheck > 100 || $tCheck < 36 || $tCheck > 60 || $tCheck > $kCheck) {
                throw new Exception('Nilai K/T Juri ' . ($i + 1) . ' tidak valid. K=total 10 komponen (60-100), T=total 6 Waza (36-60).');
            }
        }

        // Satu query rundown dipakai untuk semua kebutuhan berikutnya.
        $stRd = $pdo->prepare("SELECT atlet_merah, atlet_putih, keterangan_partai, master_kelas_id FROM rundown_detail WHERE id = ? LIMIT 1");
        $stRd->execute([$peserta_id]);
        $rdData = $stRd->fetch(PDO::FETCH_ASSOC) ?: [];
        $has_white_opponent = !empty($rdData['atlet_putih']) && trim((string)$rdData['atlet_putih']) !== '-';

        // SAHKAN -> TV SYNC FIX V2
        // Nilai hanya boleh disahkan untuk partai yang memang sedang aktif pada Court.
        // Ini mencegah skor tersimpan ke peserta A sementara layar TV masih membawa peserta B.
        $stSessionAktif = $pdo->prepare("SELECT peserta_id FROM session_matras WHERE court_id = ? LIMIT 1");
        $stSessionAktif->execute([$court_id]);
        $sessionPesertaAktif = (int)$stSessionAktif->fetchColumn();
        if ($sessionPesertaAktif !== $peserta_id) {
            throw new RuntimeException('Session Layar TV tidak sesuai dengan partai aktif. Tekan PANGGIL KE MATRAS terlebih dahulu, lalu SAHKAN NILAI.');
        }

        $detail = [];
        $subtotalTerisi = [];
        $tempRows = [];
        for ($i = 0; $i < $maxJuri; $i++) {
            $posisi = $i + 1;
            $nk = (float)($komposisi[$i] ?? 0);
            $nt = (float)($teknik[$i] ?? 0);
            $subtotal = $nk; // K sudah total 10 komponen.
            $detail[] = embuBuildKtDetailRow($posisi, $nk, $nt, false);
            $subtotalTerisi[] = ['index'=>$i,'subtotal'=>$subtotal];
            $tempRows[] = [$court_id,$posisi,$peserta_id,$sudut,$nk,$nt];
        }

        $nilaiMurni = 0.0;
        if (count($subtotalTerisi) === 5) {
            usort($subtotalTerisi, function($a,$b) {
                if ($a['subtotal'] == $b['subtotal']) return $a['index'] <=> $b['index'];
                return $a['subtotal'] <=> $b['subtotal'];
            });
            $detail[$subtotalTerisi[0]['index']]['dianulir'] = true;
            $detail[$subtotalTerisi[4]['index']]['dianulir'] = true;
            for ($x=1; $x<=3; $x++) $nilaiMurni += (float)$subtotalTerisi[$x]['subtotal'];
        } else {
            foreach ($subtotalTerisi as $sv) $nilaiMurni += (float)$sv['subtotal'];
        }
        $total = max(0, $nilaiMurni - $denda);
        $detailJson = json_encode($detail, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);

        $pdo->beginTransaction();
        embuDendaStateSave($pdo, $court_id, $peserta_id, $sudut, $dendaManual, $dendaWaktu, $waktuTerpakai);
        embuKeteranganDendaSave($pdo, $court_id, $peserta_id, $sudut, $keteranganDenda);

        // Batch UPSERT seluruh juri dalam SATU query (sebelumnya satu query per juri).
        $values = [];
        $params = [];
        foreach ($tempRows as $row) {
            $values[] = '(?,?,?,?,?,?)';
            foreach ($row as $v) $params[] = $v;
        }
        $sqlTemp = "INSERT INTO penilaian_sementara
                    (court_id,posisi_juri,peserta_id,sudut,nilai_komposisi,nilai_teknik)
                    VALUES " . implode(',', $values) . "
                    ON DUPLICATE KEY UPDATE nilai_komposisi=VALUES(nilai_komposisi), nilai_teknik=VALUES(nilai_teknik)";
        $pdo->prepare($sqlTemp)->execute($params);

        $stmtCek = $pdo->prepare("SELECT id,total_nilai_merah,total_nilai_putih,detail_juri_merah,detail_juri_putih,detail_juri,pemenang FROM hasil_embu WHERE peserta_id=? AND kelas_id=? ORDER BY id DESC LIMIT 1");
        $stmtCek->execute([$peserta_id,$kelas_id]);
        $existingRow = $stmtCek->fetch(PDO::FETCH_ASSOC);

        $t_merah = $existingRow ? (float)($existingRow['total_nilai_merah'] ?? 0) : 0.0;
        $t_putih = $existingRow ? (float)($existingRow['total_nilai_putih'] ?? 0) : 0.0;
        $pemenang_str = null;
        if ($sudut === 'putih') $t_putih = $total; else $t_merah = $total;

        if ($has_white_opponent) {
            // Pemenang Embu ditetapkan setelah kedua sisi mempunyai nilai final.
            // Tidak tergantung urutan sisi yang disahkan dan berlaku IDENTIK pada
            // seluruh Court serta seluruh game/bracket.
            if ($t_merah > 0 && $t_putih > 0) {
                $detailMerahTie = ($sudut === 'merah')
                    ? $detailJson
                    : ($existingRow['detail_juri_merah'] ?? $existingRow['detail_juri'] ?? '');
                $detailPutihTie = ($sudut === 'putih')
                    ? $detailJson
                    : ($existingRow['detail_juri_putih'] ?? '');
                $pemenang_str = resolveEmbuWinnerByTieBreak(
                    $t_merah,
                    $t_putih,
                    $detailMerahTie,
                    $detailPutihTie
                );
            }
        } else {
            $pemenang_str = 'merah';
        }

        if ($existingRow) {
            $id_hasil = (int)$existingRow['id'];
            if ($sudut === 'putih') {
                $pdo->prepare("UPDATE hasil_embu SET total_nilai=?,total_nilai_merah=?,total_nilai_putih=?,denda=?,detail_juri_putih=?,pemenang=? WHERE id=?")
                    ->execute([max($t_merah,$t_putih),$t_merah,$t_putih,$denda,$detailJson,$pemenang_str,$id_hasil]);
            } else {
                $pdo->prepare("UPDATE hasil_embu SET total_nilai=?,total_nilai_merah=?,total_nilai_putih=?,denda=?,detail_juri_merah=?,detail_juri=?,pemenang=? WHERE id=?")
                    ->execute([max($t_merah,$t_putih),$t_merah,$t_putih,$denda,$detailJson,$detailJson,$pemenang_str,$id_hasil]);
            }
        } else {
            $m_detail = ($sudut === 'merah') ? $detailJson : null;
            $p_detail = ($sudut === 'putih') ? $detailJson : null;
            $pdo->prepare("INSERT INTO hasil_embu (peserta_id,kelas_id,total_nilai,total_nilai_merah,total_nilai_putih,denda,detail_juri,detail_juri_merah,detail_juri_putih,pemenang)
                           VALUES (?,?,?,?,?,?,?,?,?,?)")
                ->execute([$peserta_id,$kelas_id,max($t_merah,$t_putih),$t_merah,$t_putih,$denda,$m_detail,$m_detail,$p_detail,$pemenang_str]);
        }

        // Session TV: pakai nama rundown yang sudah dibaca; tidak query ulang.
        // SAHKAN -> TV SYNC FIX V2
        // active_corner WAJIB mengikuti sudut yang baru saja disahkan.
        // Layar TV membaca active_corner untuk menentukan skor Merah/Putih mana yang ditampilkan.
        $pdo->prepare("UPDATE session_matras
                       SET total_nilai_merah=?, total_nilai_putih=?, pemenang=?, is_randori=0,
                           kategori=COALESCE(NULLIF(kategori,''),(SELECT nama_kategori FROM master_kelas WHERE id=?)),
                           nama_merah=COALESCE(NULLIF(nama_merah,''),?),
                           nama_putih=COALESCE(NULLIF(nama_putih,''),?),
                           active_corner=?, is_published=0
                       WHERE court_id=? AND peserta_id=?")
            ->execute([
                $t_merah,
                $t_putih,
                $pemenang_str,
                $kelas_id,
                (string)($rdData['atlet_merah']??''),
                (string)($rdData['atlet_putih']??''),
                $sudut,
                $court_id,
                $peserta_id
            ]);

        $pdo->prepare("INSERT INTO penilaian_embu_disahkan
                       (court_id,peserta_id,kelas_id,sudut,nilai_murni,denda,total_nilai,detail_juri)
                       VALUES (?,?,?,?,?,?,?,?)
                       ON DUPLICATE KEY UPDATE kelas_id=VALUES(kelas_id),nilai_murni=VALUES(nilai_murni),denda=VALUES(denda),total_nilai=VALUES(total_nilai),detail_juri=VALUES(detail_juri),disahkan_at=CURRENT_TIMESTAMP")
            ->execute([$court_id,$peserta_id,$kelas_id,$sudut,$nilaiMurni,$denda,$total,$detailJson]);


        // AUDIT V2: kunci identitas panel Juri pada momen nilai resmi disahkan.
        // Tidak mengubah nilai, hasil, winner, TV, atau alur scoring.
        captureAuditJudgeSnapshot($pdo, $court_id, $peserta_id, $kelas_id, $sudut);

        // Sesuai alur existing: selesai setelah Putih, atau Embu single tanpa lawan putih.
        if ($sudut === 'putih' || !$has_white_opponent) {
            try {
                $pdo->prepare("UPDATE panitera_assignment_state SET status='done',finished_at=COALESCE(finished_at,NOW()) WHERE court_id=? AND rundown_id=?")
                    ->execute([$court_id,$peserta_id]);
            } catch (Throwable $e) {}
        }

        // Log bagan menggunakan rundown yang sama; tidak SELECT kedua kali.
        try {
            $m_id = '';
            if (!empty($rdData['keterangan_partai']) && preg_match('/G-(\d+)/i',(string)$rdData['keterangan_partai'],$matches)) {
                $m_id = 'G-' . (int)$matches[1];
            }
            if ($m_id !== '') {
                $kelas_id_untuk_bagan = (int)($rdData['master_kelas_id'] ?? $kelas_id);
                $pdo->prepare("INSERT INTO log_skor_bagan (kelas_id,match_id,skor_merah,skor_putih) VALUES (?,?,?,?)
                               ON DUPLICATE KEY UPDATE skor_merah=VALUES(skor_merah),skor_putih=VALUES(skor_putih)")
                    ->execute([$kelas_id_untuk_bagan,$m_id,number_format($t_merah,2,'.',''),number_format($t_putih,2,'.','')]);
            }
        } catch (Throwable $e) {}

        // DOUBLE ELIM TIE-BREAK PROPAGATION FIX V5:
        // Begitu sisi final Embu selesai dan pemenang resmi tersedia, isi langsung
        // Pemenang/Kalah G-x ke game turunan SEBELUM response dikirim ke browser.
        // Tidak perlu menunggu drawing_bagan.php dibuka atau reload halaman.
        try {
            syncDoubleEliminationCrossRundown(
                $pdo,
                (int)($rdData['master_kelas_id'] ?? $kelas_id)
            );
        } catch (Throwable $e) {}

        $pdo->commit();

        // AUTO MEDALI EMBU V2:
        // Setelah nilai resmi COMMIT, sinkronisasi medali kelas Prestasi langsung dicoba.
        // Sebelum seluruh rangkaian kelas selesai, fungsi hanya mengembalikan status belum lengkap.
        // EMBU hanya memiliki SATU Juara 3; berbeda dengan Randori Juara 3 Bersama.
        $hasil_medali_embu = null;
        try {
            if (function_exists('sinkronMedaliEmbuPrestasi')) {
                $hasil_medali_embu = sinkronMedaliEmbuPrestasi(
                    $pdo,
                    (int)($rdData['master_kelas_id'] ?? $kelas_id)
                );
            }
        } catch (Throwable $e) {
            error_log('Sinkronisasi medali Embu gagal: ' . $e->getMessage());
        }

        echo json_encode([
            'status'=>'success',
            'message'=>'Nilai sudut ' . ucfirst($sudut) . ' berhasil disahkan.',
            'medali'=>$hasil_medali_embu,
            'nilai_murni'=>round($nilaiMurni,2),
            'denda'=>round($denda,2),
            'total'=>round($total,2),
            'total_nilai_merah'=>round($t_merah,2),
            'total_nilai_putih'=>round($t_putih,2),
            'detail'=>$detail,
            'pemenang'=>$pemenang_str,
            'sudut'=>$sudut,
            'active_corner'=>$sudut,
            'court_id'=>$court_id,
            'peserta_id'=>$peserta_id,
        ], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        echo json_encode(['status'=>'error','message'=>$e->getMessage()]);
    }
    exit;
}

// --------------------------------------------------------------------------
// 5. DETERMINASI GELANGGANG & LOAD PENUGASAN/RUNDOWN
// --------------------------------------------------------------------------
$jumlah_court = 2;

try {
    $stCfg = $pdo->query("SELECT jumlah_court FROM config_jadwal WHERE id = 1 LIMIT 1");
    if ($stCfg) {
        $val = (int)$stCfg->fetchColumn();
        if ($val > 0) $jumlah_court = $val;
    }
} catch (\Throwable $e) {}

if (isset($_SESSION['config_jadwal']['jumlah_court'])) {
    $val = max(1, (int)$_SESSION['config_jadwal']['jumlah_court']);
    if ($val > 0) $jumlah_court = $val;
}

try {
    $stMax = $pdo->query("SELECT MAX(court) FROM rundown_detail");
    $maxC = $stMax ? (int)$stMax->fetchColumn() : 0;
    if ($maxC > $jumlah_court) $jumlah_court = $maxC;
} catch (\Throwable $ex) {}

$jumlah_court = max(1, $jumlah_court);

$court_list = [];
for ($i = 1; $i <= $jumlah_court; $i++) {
    $court_list[] = ['id' => $i, 'nama' => 'COURT ' . $i, 'code' => chr(64 + $i)];
}

$is_panitera_locked = isset($_SESSION['panitera_logged_in']) && !isset($_SESSION['admin_logged_in']) && isset($_SESSION['court']);
$default_court = $is_panitera_locked ? (int)$_SESSION['court'] : ($court_list[0]['id'] ?? 1);
$court_id_terpilih = isset($_GET['court_id']) ? (int)$_GET['court_id'] : $default_court;
if ($is_panitera_locked) $court_id_terpilih = (int)$_SESSION['court'];

$court_code = chr(64 + max(1, $court_id_terpilih));
$peserta_id_terpilih = isset($_GET['peserta_id']) ? (int)$_GET['peserta_id'] : 0;

$penugasan_paniteras = [];
$penugasan_aktif = null;

// Reparasi ringan setiap kali halaman dibuka: pastikan seluruh kelas Double
// Elimination di Court ini mengikuti mapping Cross dan skor final terbaru.
try {
    $stKelasSync = $pdo->prepare("SELECT DISTINCT master_kelas_id FROM rundown_detail WHERE court = ? AND master_kelas_id IS NOT NULL");
    $stKelasSync->execute([$court_id_terpilih]);
    foreach ($stKelasSync->fetchAll(PDO::FETCH_COLUMN) as $kidSync) {
        syncDoubleEliminationCrossRundown($pdo, (int)$kidSync);
    }
} catch (Throwable $e) {}

// Load penugasan
try {
    $stmt = $pdo->prepare("
        SELECT rd.*, COALESCE(ps.status,'queued') AS assignment_status, mk.nama_kategori, mk.jenis_lomba, mk.sistem_pertandingan
        FROM rundown_detail rd
        LEFT JOIN master_kelas mk ON mk.id = rd.master_kelas_id
        LEFT JOIN panitera_assignment_state ps ON ps.court_id = rd.court AND ps.rundown_id = rd.id
        WHERE rd.court = ?
        ORDER BY rd.hari ASC, rd.urutan ASC, rd.id ASC
    ");
    $stmt->execute([$court_id_terpilih]);
    $penugasan_paniteras = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // AUTO-SYNC status done untuk partai yang sudah ada skor
    try {
        $stDone = $pdo->prepare("
            UPDATE panitera_assignment_state ps
            INNER JOIN rundown_detail rd ON rd.id = ps.rundown_id
            INNER JOIN log_skor_bagan lsb ON lsb.kelas_id = rd.master_kelas_id
                AND lsb.match_id = CONCAT('G-', SUBSTRING_INDEX(SUBSTRING_INDEX(rd.keterangan_partai, 'G-', -1), ' ', 1))
            SET ps.status = 'done', ps.finished_at = COALESCE(ps.finished_at, NOW())
            WHERE ps.court_id = ?
              AND ps.status IN ('queued', 'active')
              AND (lsb.skor_merah > 0 OR lsb.skor_putih > 0)
        ");
        $stDone->execute([$court_id_terpilih]);
    } catch (\Throwable $e) {}

    // Re-fetch data setelah auto-sync
    $stmt->execute([$court_id_terpilih]);
    $penugasan_paniteras = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $ins = $pdo->prepare("INSERT IGNORE INTO panitera_assignment_state (court_id, rundown_id, status) VALUES (?, ?, 'queued')");
    foreach ($penugasan_paniteras as $row) {
        $ins->execute([$court_id_terpilih, (int)$row['id']]);
        if (($row['assignment_status'] ?? 'queued') !== 'done' && ($row['assignment_status'] ?? 'queued') !== 'skipped') {
            if (isByeMatch($row['atlet_merah'] ?? '', $row['atlet_putih'] ?? '', $row['jenis_lomba'] ?? '', $row['nama_kategori'] ?? '')) {
                try {
                    $stSkip = $pdo->prepare("UPDATE panitera_assignment_state SET status='skipped', finished_at=NOW() WHERE court_id=? AND rundown_id=?");
                    $stSkip->execute([$court_id_terpilih, (int)$row['id']]);
                } catch (\Throwable $e) {}
                continue;
            }
            if (!$penugasan_aktif) $penugasan_aktif = $row;
        }
    }

} catch (\Throwable $e) {
    $system_errors[] = 'Penugasan error: ' . $e->getMessage();
}

// FILTER HARI + BYE V7
// Hari berasal dari rundown_detail.hari. Nilai 0 = tampilkan semua hari (kompatibel dengan perilaku lama).
$hari_filter = max(0, (int)($_GET['hari'] ?? 0));
$hari_list = [];
foreach ($penugasan_paniteras as $rHari) {
    $h = max(1, (int)($rHari['hari'] ?? 1));
    $hari_list[$h] = true;
}
$hari_list = array_keys($hari_list);
sort($hari_list, SORT_NUMERIC);
if ($hari_filter > 0 && !in_array($hari_filter, $hari_list, true)) {
    $hari_filter = 0;
}

// Tampilkan hanya partai pada hari yang dipilih, kemudian sembunyikan BYE seperti existing.
$penugasan_paniteras_tampil = array_values(array_filter($penugasan_paniteras, function($r) use ($hari_filter) {
    if ($hari_filter > 0 && (int)($r['hari'] ?? 1) !== $hari_filter) return false;
    return !isByeMatch($r['atlet_merah'] ?? '', $r['atlet_putih'] ?? '', $r['jenis_lomba'] ?? '', $r['nama_kategori'] ?? '');
}));

// Bila hari terpilih hanya berisi BYE, fallback tetap HANYA hari tersebut, bukan semua hari.
if (empty($penugasan_paniteras_tampil)) {
    $penugasan_paniteras_tampil = array_values(array_filter($penugasan_paniteras, function($r) use ($hari_filter) {
        return $hari_filter <= 0 || (int)($r['hari'] ?? 1) === $hari_filter;
    }));
}

// Jika URL masih menunjuk peserta dari hari lain, lepaskan pilihan agar sistem memilih
// partai valid pertama pada hari yang sedang difilter.
if ($hari_filter > 0 && $peserta_id_terpilih > 0) {
    foreach ($penugasan_paniteras as $rHariCek) {
        if ((int)($rHariCek['id'] ?? 0) !== $peserta_id_terpilih) continue;
        if ((int)($rHariCek['hari'] ?? 1) !== $hari_filter) $peserta_id_terpilih = 0;
        break;
    }
}

$hari_query_suffix = $hari_filter > 0 ? ('&hari=' . $hari_filter) : '';

// JUMLAH PERTANDINGAN COURT V10
// Hitung hanya partai yang benar-benar dimainkan; BYE tidak dimasukkan.
// Saat Hari Pertandingan dipilih, jumlah otomatis mengikuti hari tersebut.
$jumlah_pertandingan_court_total = 0;
$jumlah_pertandingan_filter = 0;
foreach ($penugasan_paniteras as $rJumlah) {
    $isByeJumlah = isByeMatch(
        $rJumlah['atlet_merah'] ?? '',
        $rJumlah['atlet_putih'] ?? '',
        $rJumlah['jenis_lomba'] ?? '',
        $rJumlah['nama_kategori'] ?? ''
    );
    if ($isByeJumlah) continue;

    $jumlah_pertandingan_court_total++;
    if ($hari_filter <= 0 || (int)($rJumlah['hari'] ?? 1) === $hari_filter) {
        $jumlah_pertandingan_filter++;
    }
}

$label_jumlah_pertandingan = $hari_filter > 0
    ? ('HARI KE-' . (int)$hari_filter)
    : 'SEMUA HARI';

// C1: hitung status kunci seluruh game dalam SATU batch per halaman.
// C1.2: gunakan seluruh rundown, termasuk game BYE yang disembunyikan dari daftar.
// Contoh: G-1 atlet vs BYE tetap harus dihitung sebagai dependency selesai untuk G-7.
$game_gate_map = gameGateBuildMap($pdo, $penugasan_paniteras);

// STATUS PENUGASAN V41 - PRESENTATION ONLY.
// Jangan mengubah panitera_assignment_state. Status tampilan SELESAI ditentukan
// dari state DONE atau bukti hasil resmi yang memang sudah tersimpan.
// Ini mencegah state lama ACTIVE/QUEUED membuat partai yang sudah selesai
// tampil kembali sebagai MAIN/SIAP.
$assignment_official_done_map = [];
try {
    $classGameToRundown = [];
    $classIdsStatus = [];
    foreach ($penugasan_paniteras as $rStatus) {
        $ridStatus = (int)($rStatus['id'] ?? 0);
        $kidStatus = (int)($rStatus['master_kelas_id'] ?? 0);
        if ($ridStatus <= 0 || $kidStatus <= 0) continue;
        $classIdsStatus[$kidStatus] = true;
        if (preg_match('/\\bG-?\\s*(\\d+)\\b/i', (string)($rStatus['keterangan_partai'] ?? ''), $gmStatus)) {
            $gStatus = (int)$gmStatus[1];
            if ($gStatus > 0) $classGameToRundown[$kidStatus . ':G-' . $gStatus][] = $ridStatus;
        }
        if (strtolower(trim((string)($rStatus['assignment_status'] ?? ''))) === 'done') {
            $assignment_official_done_map[$ridStatus] = true;
        }
    }

    // RANDORI / skor bagan final: keberadaan log untuk kelas + G-x adalah bukti
    // pertandingan sudah pernah disahkan/disimpan. Reset hari existing menghapus
    // log ini, sehingga partai yang benar-benar direset tidak akan salah dianggap selesai.
    if ($classIdsStatus) {
        $idsStatus = array_keys($classIdsStatus);
        $phStatus = implode(',', array_fill(0, count($idsStatus), '?'));
        try {
            $stStatusLog = $pdo->prepare("SELECT kelas_id, match_id FROM log_skor_bagan WHERE kelas_id IN ($phStatus)");
            $stStatusLog->execute($idsStatus);
            foreach ($stStatusLog->fetchAll(PDO::FETCH_ASSOC) as $lsStatus) {
                $kidStatus = (int)($lsStatus['kelas_id'] ?? 0);
                $matchStatus = strtoupper(trim((string)($lsStatus['match_id'] ?? '')));
                if ($kidStatus <= 0 || !preg_match('/G-?\\s*(\\d+)/i', $matchStatus, $mStatus)) continue;
                $keyStatus = $kidStatus . ':G-' . (int)$mStatus[1];
                foreach (($classGameToRundown[$keyStatus] ?? []) as $ridStatus) {
                    $assignment_official_done_map[(int)$ridStatus] = true;
                }
            }
        } catch (Throwable $e) {}
    }

    // EMBU: pemenang resmi hasil_embu lebih authoritative daripada state operasional.
    try {
        $stStatusEmbu = $pdo->prepare("SELECT he.peserta_id, he.pemenang
                                      FROM hasil_embu he
                                      INNER JOIN rundown_detail rd ON rd.id = he.peserta_id
                                      WHERE rd.court = ?
                                        AND LOWER(TRIM(COALESCE(he.pemenang,''))) IN ('merah','putih','imbang')");
        $stStatusEmbu->execute([$court_id_terpilih]);
        foreach ($stStatusEmbu->fetchAll(PDO::FETCH_ASSOC) as $heStatus) {
            $ridStatus = (int)($heStatus['peserta_id'] ?? 0);
            if ($ridStatus > 0) $assignment_official_done_map[$ridStatus] = true;
        }
    } catch (Throwable $e) {}
} catch (Throwable $e) {
    // Fail-safe: bila pembacaan bukti hasil gagal, tampilan kembali memakai state existing.
}
$requested_locked_notice = '';
$requested_peserta_id = $peserta_id_terpilih;
if ($requested_peserta_id > 0 && isset($game_gate_map[$requested_peserta_id]) && empty($game_gate_map[$requested_peserta_id]['ready'])) {
    $requested_locked_notice = (string)($game_gate_map[$requested_peserta_id]['reason'] ?? 'Partai ini belum dapat dimainkan.');
    // URL manual tidak boleh membuka form game terkunci. Alihkan seleksi ke game siap berikutnya.
    $peserta_id_terpilih = 0;
}

// Game aktif harus benar-benar playable, bukan sekadar baris queued pertama.
$penugasan_aktif = null;
foreach ($penugasan_paniteras_tampil as $r) {
    $ridGate = (int)($r['id'] ?? 0);
    $stGate = (string)($r['assignment_status'] ?? 'queued');
    $readyGate = !isset($game_gate_map[$ridGate]) || !empty($game_gate_map[$ridGate]['ready']);
    if ($stGate !== 'done' && $stGate !== 'skipped' && $readyGate) {
        $penugasan_aktif = $r;
        break;
    }
}

if ($peserta_id_terpilih <= 0) {
    // Jika user memilih kategori, pilih partai pertama dari kategori tersebut
    // (utamakan yang belum selesai) dan jangan kembali ke kategori pertama Court.
    if ($kelas_id_request > 0) {
        $candidate = null;
        foreach ($penugasan_paniteras_tampil as $r) {
            if ((int)($r['master_kelas_id'] ?? 0) !== (int)$kelas_id_request) continue;
            $ridCandidate = (int)($r['id'] ?? 0);
            $candidateReady = !isset($game_gate_map[$ridCandidate]) || !empty($game_gate_map[$ridCandidate]['ready']);
            if (($r['assignment_status'] ?? 'queued') !== 'done' && ($r['assignment_status'] ?? 'queued') !== 'skipped' && $candidateReady) {
                $candidate = $r;
                break;
            }
            if ($candidate === null) $candidate = $r;
        }
        if ($candidate) $peserta_id_terpilih = (int)$candidate['id'];
    }
    if ($peserta_id_terpilih <= 0 && $penugasan_aktif) {
        $peserta_id_terpilih = (int)$penugasan_aktif['id'];
    }
}

if ($peserta_id_terpilih > 0) {
    try {
        $stCekBye = $pdo->prepare("SELECT rd.atlet_merah, rd.atlet_putih, mk.jenis_lomba, mk.nama_kategori
                                  FROM rundown_detail rd
                                  LEFT JOIN master_kelas mk ON mk.id = rd.master_kelas_id
                                  WHERE rd.id = ? LIMIT 1");
        $stCekBye->execute([$peserta_id_terpilih]);
        $rowCekBye = $stCekBye->fetch(PDO::FETCH_ASSOC);
        if ($rowCekBye && isByeMatch(
            $rowCekBye['atlet_merah'] ?? '',
            $rowCekBye['atlet_putih'] ?? '',
            $rowCekBye['jenis_lomba'] ?? '',
            $rowCekBye['nama_kategori'] ?? ''
        )) {
            $peserta_id_terpilih = $penugasan_aktif ? (int)$penugasan_aktif['id'] : 0;
        }
    } catch (\Throwable $e) {}
}

$item_aktif = null;
if (!empty($penugasan_paniteras_tampil)) {
    foreach ($penugasan_paniteras_tampil as $row) {
        if ((int)$row['id'] === $peserta_id_terpilih) {
            $item_aktif = $row;
            break;
        }
    }
    if (!$item_aktif) {
        foreach ($penugasan_paniteras_tampil as $fallbackRow) {
            $ridFallback = (int)($fallbackRow['id'] ?? 0);
            if (!isset($game_gate_map[$ridFallback]) || !empty($game_gate_map[$ridFallback]['ready']) || ($fallbackRow['assignment_status'] ?? '') === 'done') {
                $item_aktif = $fallbackRow;
                $peserta_id_terpilih = $ridFallback;
                break;
            }
        }
        if (!$item_aktif && !empty($penugasan_paniteras_tampil)) {
            $item_aktif = $penugasan_paniteras_tampil[0];
            $peserta_id_terpilih = (int)$item_aktif['id'];
        }
    }
}
$current_game_gate = $game_gate_map[$peserta_id_terpilih] ?? ['ready'=>true,'reason'=>'','label'=>'Partai'];

$kelas_id_terpilih = (int)($item_aktif['master_kelas_id'] ?? 0);
if ($kelas_id_terpilih <= 0) {
    $kelas_id_terpilih = (int)(isset($_GET['kelas_id']) ? $_GET['kelas_id'] : 0);
}

$kategori_aktif = [
    'id'          => $kelas_id_terpilih,
    'nama'        => (string)($item_aktif['nama_kategori'] ?? ''),
    'jenis'       => (string)($item_aktif['jenis_lomba'] ?? ''),
    'jumlah_wasit'=> 5
];

$kategori_list = [];
$jumlah_wasit_map = [];

try {
    $stmt_kat = $pdo->prepare("
        SELECT DISTINCT mk.id, mk.nama_kategori AS nama, mk.jenis_lomba AS jenis
        FROM master_kelas mk
        WHERE mk.id IN (SELECT DISTINCT master_kelas_id FROM rundown_detail WHERE court = ?)
        ORDER BY mk.jenis_lomba DESC, mk.nama_kategori ASC
    ");
    $stmt_kat->execute([$court_id_terpilih]);
    $kategori_list = $stmt_kat->fetchAll(PDO::FETCH_ASSOC);

    if (empty($kategori_list)) {
        $kategori_list = $pdo->query("SELECT id, nama_kategori AS nama, jenis_lomba AS jenis FROM master_kelas ORDER BY jenis_lomba DESC, nama_kategori ASC")->fetchAll(PDO::FETCH_ASSOC);
    }

    try {
        $cekJumlahWasit = $pdo->query("SHOW COLUMNS FROM master_kelas LIKE 'jumlah_wasit'")->fetch(PDO::FETCH_ASSOC);
        if ($cekJumlahWasit) {
            $rowsWasit = $pdo->query("SELECT id, jumlah_wasit FROM master_kelas")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rowsWasit as $rw) {
                $jumlah_wasit_map[(int)$rw['id']] = max(1, (int)($rw['jumlah_wasit'] ?? 5));
            }
        }
    } catch (\Throwable $e) {}

    foreach ($kategori_list as &$kat) {
        $kid = (int)$kat['id'];
        $kat['jumlah_wasit'] = $jumlah_wasit_map[$kid] ?? 5;
    }
    unset($kat);
} catch (\Throwable $e) {}

if (empty($kategori_list)) {
    $kategori_list = [[
        'id' => $kelas_id_terpilih,
        'nama' => $kategori_aktif['nama'] ?: 'Kategori Lomba',
        'jenis' => $kategori_aktif['jenis'] ?: 'Randori',
        'jumlah_wasit' => 5
    ]];
}

foreach ($kategori_list as $kat) {
    if ((int)$kat['id'] === $kelas_id_terpilih) {
        $kategori_aktif['jumlah_wasit'] = (int)($kat['jumlah_wasit'] ?? 5);
        break;
    }
}

$nama_kat_lower  = strtolower(trim((string)($item_aktif['nama_kategori'] ?? $kategori_aktif['nama'] ?? '')));
$jenis_kat_lower = strtolower(trim((string)($item_aktif['jenis_lomba'] ?? $kategori_aktif['jenis'] ?? '')));

$is_randori      = (strcasecmp($jenis_kat_lower, 'randori') === 0 || stripos($nama_kat_lower, 'randori') !== false);
$is_beregu       = (stripos($nama_kat_lower, 'beregu') !== false || stripos($nama_kat_lower, 'team') !== false);
$is_berpasangan  = (stripos($nama_kat_lower, 'berpasangan') !== false || stripos($nama_kat_lower, 'pasangan') !== false || stripos($nama_kat_lower, 'ganda') !== false);

// Label game aktif untuk ditampilkan pada panel kontrol Randori/Embu.
$active_game_label = '';
$active_keterangan_partai = trim((string)($item_aktif['keterangan_partai'] ?? ''));
if (preg_match('/G-?\s*(\d+)/i', $active_keterangan_partai, $gmAktif)) {
    $active_game_label = 'G-' . (int)$gmAktif[1];
} elseif (preg_match('/(?:game|partai)\s*#?\s*(\d+)/i', $active_keterangan_partai, $gmAktif2)) {
    $active_game_label = 'G-' . (int)$gmAktif2[1];
} elseif (!empty($item_aktif['urutan'])) {
    $active_game_label = 'G-' . (int)$item_aktif['urutan'];
}

// --------------------------------------------------------------------------
// 6. QUERY PROFIL & DATA ATLET DARI ITEM AKTIF
// --------------------------------------------------------------------------
$jadwal_terurut = [];
foreach ($penugasan_paniteras as $row) {
    if ($hari_filter > 0 && (int)($row['hari'] ?? 1) !== $hari_filter) continue;
    if ((int)($row['master_kelas_id'] ?? 0) === $kelas_id_terpilih) {
        $merah_str = $row['atlet_merah'] ?? '';
        $putih_str = $row['atlet_putih'] ?? '';
        $ket_partai = $row['keterangan_partai'] ?? '';

        $pair_m = extractPairNames($merah_str);
        $pair_p = extractPairNames($putih_str);

        $f1 = getAthletePhoto($pdo, $pair_m['n1'], $row['kontingen_merah'] ?? '');
        if (empty($f1)) $f1 = $row['foto_1'] ?? '';

        $f2 = getAthletePhoto($pdo, $pair_m['n2'], $row['kontingen_merah'] ?? '');
        if (empty($f2)) $f2 = $row['foto_2'] ?? '';

        $fp1 = getAthletePhoto($pdo, $pair_p['n1'], $row['kontingen_putih'] ?? '');
        if (empty($fp1)) $fp1 = $row['foto_putih_1'] ?? '';

        $fp2 = getAthletePhoto($pdo, $pair_p['n2'], $row['kontingen_putih'] ?? '');
        if (empty($fp2)) $fp2 = $row['foto_putih_2'] ?? '';

        $jadwal_terurut[] = [
            'id' => (int)$row['id'],
            'master_kelas_id' => (int)$row['master_kelas_id'],
            'hari' => max(1, (int)($row['hari'] ?? 1)),
            'urutan' => (int)$row['urutan'],
            'rundown_label' => "Partai #" . (int)$row['urutan'] . " - " . $ket_partai . " (" . $merah_str . ($putih_str && $putih_str !== '-' ? " vs {$putih_str}" : "") . ")",
            'keterangan_partai_rundown' => $ket_partai,
            'nama_merah' => $merah_str,
            'kontingen_merah' => $row['kontingen_merah'] ?? '-',
            'nama_putih' => $putih_str,
            'kontingen_putih' => $row['kontingen_putih'] ?? '-',
            'durasi_menit' => (int)($row['durasi_menit'] ?? 2),
            'status' => $row['assignment_status'] ?? 'Belum',
            'gate_ready' => !isset($game_gate_map[(int)$row['id']]) || !empty($game_gate_map[(int)$row['id']]['ready']),
            'gate_not_required' => !empty($game_gate_map[(int)$row['id']]['not_required']),
            'gate_reason' => (string)($game_gate_map[(int)$row['id']]['reason'] ?? ''),
            'foto_1' => $f1,
            'foto_2' => $f2,
            'foto_putih_1' => $fp1,
            'foto_putih_2' => $fp2
        ];
    }
}

$parsed_merah = parseNameAndKontingen($item_aktif['atlet_merah'] ?? '', $item_aktif['kontingen_merah'] ?? '');
$parsed_putih = parseNameAndKontingen($item_aktif['atlet_putih'] ?? '', $item_aktif['kontingen_putih'] ?? '');
$is_head_to_head = (!$is_randori && !empty($item_aktif['atlet_putih']) && trim($item_aktif['atlet_putih']) !== '-');

$corner_aktif = isset($_GET['corner']) ? strtolower($_GET['corner']) : 'merah';
if (!in_array($corner_aktif, ['merah', 'putih'])) $corner_aktif = 'merah';

$pair_merah = extractPairNames($parsed_merah['nama']);
$pair_putih = extractPairNames($parsed_putih['nama']);

$foto_merah_1 = !empty($item_aktif['foto_1']) ? $item_aktif['foto_1'] : getAthletePhoto($pdo, $pair_merah['n1'], $parsed_merah['kontingen']);
$foto_merah_2 = !empty($item_aktif['foto_2']) ? $item_aktif['foto_2'] : getAthletePhoto($pdo, $pair_merah['n2'], $parsed_merah['kontingen']);
$foto_putih_1 = !empty($item_aktif['foto_putih_1']) ? $item_aktif['foto_putih_1'] : getAthletePhoto($pdo, $pair_putih['n1'], $parsed_putih['kontingen']);
$foto_putih_2 = !empty($item_aktif['foto_putih_2']) ? $item_aktif['foto_putih_2'] : getAthletePhoto($pdo, $pair_putih['n2'], $parsed_putih['kontingen']);

$active_nama = ($corner_aktif === 'putih') ? $parsed_putih['nama'] : $parsed_merah['nama'];
$active_kontingen = ($corner_aktif === 'putih') ? $parsed_putih['kontingen'] : $parsed_merah['kontingen'];
$active_foto_1 = ($corner_aktif === 'putih') ? $foto_putih_1 : $foto_merah_1;
$active_foto_2 = ($corner_aktif === 'putih') ? $foto_putih_2 : $foto_merah_2;

$active_logo = getLogoKontingen($pdo, $active_kontingen);


// --------------------------------------------------------------------------
// DATA PRESENSI ATLET UNTUK KELAS + KONTINGEN AKTIF (KHUSUS PANEL EMBU)
// --------------------------------------------------------------------------
$presensi_atlet = [];
$presensi_kontingen = trim((string)$active_kontingen);
$presensi_kategori = trim((string)($kategori_aktif['nama'] ?? $item_aktif['nama_kategori'] ?? ''));

// Pada Embu Beregu, rundown dapat menyimpan nama kontingen pada kolom nama peserta
// sedangkan kolom kontingen bernilai '-'. Jika demikian, pakai nama peserta sebagai
// kandidat kontingen hanya bila benar-benar ditemukan pada tabel kontingen.
if (($presensi_kontingen === '' || $presensi_kontingen === '-') && ($is_beregu || $is_berpasangan)) {
    $candidateKontingen = trim((string)$active_nama);
    if ($candidateKontingen !== '' && $candidateKontingen !== '-') {
        try {
            $stCekKontingenPresensi = $pdo->prepare("SELECT nama_kontingen FROM kontingen WHERE LOWER(TRIM(nama_kontingen)) = LOWER(TRIM(?)) LIMIT 1");
            $stCekKontingenPresensi->execute([$candidateKontingen]);
            $namaKontingenValid = $stCekKontingenPresensi->fetchColumn();
            if ($namaKontingenValid) $presensi_kontingen = (string)$namaKontingenValid;
        } catch (\Throwable $e) {}
    }
}

if (!$is_randori && $presensi_kategori !== '' && $presensi_kontingen !== '' && $presensi_kontingen !== '-') {
    try {
        $stPresensi = $pdo->prepare("
            SELECT
                a.id,
                a.nama_lengkap,
                a.jenis_kelamin,
                a.tingkatan_sabuk,
                a.foto_atlet,
                MIN(pbn.id) AS urut_pemetaan
            FROM pemetaan_by_name pbn
            JOIN atlet a ON a.id = pbn.atlet_id
            JOIN kontingen k ON k.id = pbn.kontingen_id
            WHERE LOWER(TRIM(pbn.kategori_tanding)) = LOWER(TRIM(?))
              AND LOWER(TRIM(k.nama_kontingen)) = LOWER(TRIM(?))
            GROUP BY a.id, a.nama_lengkap, a.jenis_kelamin, a.tingkatan_sabuk, a.foto_atlet
            ORDER BY urut_pemetaan ASC, a.nama_lengkap ASC
        ");
        $stPresensi->execute([$presensi_kategori, $presensi_kontingen]);
        $presensi_atlet = $stPresensi->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (\Throwable $e) {
        $presensi_atlet = [];
    }
}

$cfg_waktu = [];
try {
    $stmt_waktu = $pdo->query("SELECT batas_atas_embu, batas_bawah_embu, denda_waktu_embu FROM config_jadwal WHERE id = 1");
    $cfg_waktu = $stmt_waktu->fetch(PDO::FETCH_ASSOC);
} catch (\Throwable $e) {}

$batas_atas_embu_detik = (int)($cfg_waktu['batas_atas_embu'] ?? 120);
$batas_bawah_embu_detik = (int)($cfg_waktu['batas_bawah_embu'] ?? 90);
$nominal_denda_waktu_embu = (float)($cfg_waktu['denda_waktu_embu'] ?? 5.0);

if ($is_randori) {
    $durasi_detik_aktif = ($item_aktif['durasi_menit'] ?? 2) * 60;
} else {
    $durasi_detik_aktif = $batas_atas_embu_detik; 
}

$timer_m = '00';
$timer_s = '00';

$jumlah_wasit_aktif = max(1, (int)($kategori_aktif['jumlah_wasit'] ?? 5));
// Nama panel aktif dimuat SEKALI saat halaman dibuka.
$panel_wasit_aktif = loadActiveJudgePanelMap($pdo, (int)$court_id_terpilih, min(5, $jumlah_wasit_aktif));
$skor_randori_merah = 0;
$skor_randori_putih = 0;
$pemenang_randori_tersimpan = null;
$randori_warning_summary = randoriWarningEmptySummary();
$randori_warning_last = null;

if ($is_randori && $peserta_id_terpilih > 0) {
    try {
        $m_kelas = $item_aktif['master_kelas_id'] ?? $kelas_id_terpilih;
        $ket_partai = $item_aktif['keterangan_partai'] ?? '';
        $match_id_str = '';
        $match_id_num = 1;
        
        if (preg_match('/G-(\d+)/i', $ket_partai, $matches)) {
            $match_id_str = 'G-' . $matches[1];
            $match_id_num = (int)$matches[1];
        } else {
            $match_id_num = (int)($item_aktif['urutan'] ?? 1);
        }
        
        $skor_ditemukan = false;

        // PRIORITAS 1: Cek skor dari log_skor_bagan (sangat akurat berdasarkan nomor G-x)
        if ($match_id_str !== '') {
            $st_log = $pdo->prepare("SELECT skor_merah, skor_putih FROM log_skor_bagan WHERE kelas_id = ? AND match_id = ? LIMIT 1");
            $st_log->execute([$m_kelas, $match_id_str]);
            if ($row_log = $st_log->fetch(PDO::FETCH_ASSOC)) {
                $skor_randori_merah = (int)$row_log['skor_merah'];
                $skor_randori_putih = (int)$row_log['skor_putih'];
                $skor_ditemukan = true;
            }
        }

        // PRIORITAS 2: Jika di log tidak ada, baru fallback ke hasil_drawing pakai offset
        if (!$skor_ditemukan) {
            $offset = max(0, $match_id_num - 1);
            $st_dr = $pdo->prepare("SELECT skor_merah, skor_putih FROM hasil_drawing WHERE kelas_id = ? ORDER BY id ASC LIMIT 1 OFFSET ?");
            $st_dr->bindValue(1, $m_kelas, PDO::PARAM_INT);
            $st_dr->bindValue(2, $offset, PDO::PARAM_INT);
            $st_dr->execute();
            
            if ($dr = $st_dr->fetch(PDO::FETCH_ASSOC)) {
                $skor_randori_merah = (int)$dr['skor_merah'];
                $skor_randori_putih = (int)$dr['skor_putih'];
            }
        }

        // Hitung pemenangnya
        if ($skor_randori_merah > $skor_randori_putih) {
            $pemenang_randori_tersimpan = 'merah';
        } elseif ($skor_randori_putih > $skor_randori_merah) {
            $pemenang_randori_tersimpan = 'putih';
        } elseif ($skor_randori_merah > 0 || $skor_randori_putih > 0) {
            $pemenang_randori_tersimpan = 'imbang';
        }

    } catch (\Throwable $e) {}
}


// RANDORI WARNING v1: muat ulang catatan aktif agar tidak hilang saat halaman direfresh.
if ($is_randori && $peserta_id_terpilih > 0) {
    try {
        $randori_warning_summary = randoriWarningBuildSummary($pdo, (int)$court_id_terpilih, (int)$peserta_id_terpilih);
        $randori_warning_last = randoriWarningLatestActive($pdo, (int)$court_id_terpilih, (int)$peserta_id_terpilih);
    } catch (Throwable $e) {
        $randori_warning_summary = randoriWarningEmptySummary();
        $randori_warning_last = null;
    }
}

$nilai_juri_tersimpan = [];
$denda_tersimpan = 0.0;
$denda_manual_tersimpan = 0.0;
$denda_waktu_tersimpan = 0.0;
$waktu_terpakai_tersimpan = null;
$keterangan_denda_tersimpan = '';
$total_tersimpan = null;
$data_hasil_embu = null;
$is_sudah_disahkan = false;
$pemenang_embu_tersimpan = null;

if ($peserta_id_terpilih > 0 && !$is_randori) {
    try {
        $st_em = $pdo->prepare("SELECT * FROM hasil_embu WHERE peserta_id=? AND kelas_id=? ORDER BY id DESC LIMIT 1");
        $st_em->execute([$peserta_id_terpilih, $kelas_id_terpilih]);
        $h = $st_em->fetch(PDO::FETCH_ASSOC);

        if (!$h) {
            $st_fallback = $pdo->prepare("SELECT he.* FROM hasil_embu he JOIN rundown_detail rd ON he.peserta_id = rd.id WHERE rd.id = ? AND he.kelas_id = ? LIMIT 1");
            $st_fallback->execute([$peserta_id_terpilih, $kelas_id_terpilih]);
            $h = $st_fallback->fetch(PDO::FETCH_ASSOC);
        }

        if ($h) {
            // V35 - AUTHORITATIVE RECALC TANPA KETERGANTUNGAN COURT LEGACY
            // peserta_id/rundown_id adalah identitas pertandingan. Untuk tie-break,
            // prioritaskan snapshot final terbaru per sudut TANPA filter court_id.
            // Jika snapshot final tidak lengkap, gunakan detail_juri yang sudah ada
            // pada hasil_embu (sumber yang sama dengan kartu nilai di halaman ini).
            try {
                $tieMerahTotal = (float)($h['total_nilai_merah'] ?? 0);
                $tiePutihTotal = (float)($h['total_nilai_putih'] ?? 0);
                $tieMerahDetail = (string)($h['detail_juri_merah'] ?? $h['detail_juri'] ?? '');
                $tiePutihDetail = (string)($h['detail_juri_putih'] ?? '');

                // V37: banner Input Penilaian memakai snapshot final pada COURT
                // yang sedang dibuka. Ini mencegah nilai lama/tes Court lain (mis. 254)
                // menimpa Total Nilai Akhir resmi partai saat ini (mis. 249).
                // Tie-break hanya mengubah status pemenang, BUKAN angka total.
                $stTieFinal = $pdo->prepare("SELECT court_id,sudut,total_nilai,denda,detail_juri,disahkan_at
                                             FROM penilaian_embu_disahkan
                                             WHERE court_id=? AND peserta_id=? AND sudut IN ('merah','putih')
                                             ORDER BY disahkan_at DESC");
                $stTieFinal->execute([(int)$court_id_terpilih, (int)$peserta_id_terpilih]);
                $finalTie = [];
                foreach ($stTieFinal->fetchAll(PDO::FETCH_ASSOC) as $tf) {
                    $sudutTf = strtolower(trim((string)($tf['sudut'] ?? '')));
                    if (!in_array($sudutTf, ['merah','putih'], true) || isset($finalTie[$sudutTf])) continue;
                    $finalTie[$sudutTf] = $tf;
                }

                if (isset($finalTie['merah'])) {
                    $tieMerahDetail = (string)($finalTie['merah']['detail_juri'] ?? $tieMerahDetail);
                }
                if (isset($finalTie['putih'])) {
                    $tiePutihDetail = (string)($finalTie['putih']['detail_juri'] ?? $tiePutihDetail);
                }

                // V38: abaikan total_nilai snapshot lama (mis. 254). Bangun ulang total
                // dari detail K resmi + denda final Court/partai yang sama.
                if ($tieMerahDetail !== '') {
                    $dendaMerahTie = embuResolveFinalDenda(
                        $pdo, (int)$court_id_terpilih, (int)$peserta_id_terpilih, 'merah',
                        isset($finalTie['merah']) ? (float)($finalTie['merah']['denda'] ?? 0) : null
                    );
                    $tieMerahTotal = calculateEmbuOfficialTotalFromDetail($tieMerahDetail, $dendaMerahTie);
                }
                if ($tiePutihDetail !== '') {
                    $dendaPutihTie = embuResolveFinalDenda(
                        $pdo, (int)$court_id_terpilih, (int)$peserta_id_terpilih, 'putih',
                        isset($finalTie['putih']) ? (float)($finalTie['putih']['denda'] ?? 0) : null
                    );
                    $tiePutihTotal = calculateEmbuOfficialTotalFromDetail($tiePutihDetail, $dendaPutihTie);
                }

                // Recalc boleh dilakukan bila kedua detail tersedia. Tidak bergantung
                // pada Court mana histori sudut tersebut pernah tersimpan.
                if ($tieMerahDetail !== '' && $tiePutihDetail !== '') {
                    $winnerRecalc = resolveEmbuWinnerByTieBreak(
                        $tieMerahTotal,
                        $tiePutihTotal,
                        $tieMerahDetail,
                        $tiePutihDetail
                    );

                    $h['total_nilai_merah'] = $tieMerahTotal;
                    $h['total_nilai_putih'] = $tiePutihTotal;
                    $h['detail_juri_merah'] = $tieMerahDetail;
                    $h['detail_juri_putih'] = $tiePutihDetail;
                    $h['pemenang'] = $winnerRecalc;

                    // Sembuhkan snapshot final lama agar endpoint live-score/TV berikutnya
                    // juga membaca 249, bukan angka lama 254.
                    try {
                        if ($tieMerahDetail !== '') {
                            $dm = embuResolveFinalDenda($pdo, (int)$court_id_terpilih, (int)$peserta_id_terpilih, 'merah', isset($finalTie['merah']) ? (float)($finalTie['merah']['denda'] ?? 0) : null);
                            $pdo->prepare("UPDATE penilaian_embu_disahkan SET total_nilai=?, denda=? WHERE court_id=? AND peserta_id=? AND sudut='merah'")
                                ->execute([$tieMerahTotal,$dm,(int)$court_id_terpilih,(int)$peserta_id_terpilih]);
                        }
                        if ($tiePutihDetail !== '') {
                            $dp = embuResolveFinalDenda($pdo, (int)$court_id_terpilih, (int)$peserta_id_terpilih, 'putih', isset($finalTie['putih']) ? (float)($finalTie['putih']['denda'] ?? 0) : null);
                            $pdo->prepare("UPDATE penilaian_embu_disahkan SET total_nilai=?, denda=? WHERE court_id=? AND peserta_id=? AND sudut='putih'")
                                ->execute([$tiePutihTotal,$dp,(int)$court_id_terpilih,(int)$peserta_id_terpilih]);
                        }
                    } catch (Throwable $e) {}

                    if ((int)($h['id'] ?? 0) > 0) {
                        $pdo->prepare("UPDATE hasil_embu
                                       SET pemenang=?, total_nilai=?, total_nilai_merah=?, total_nilai_putih=?,
                                           detail_juri_merah=?, detail_juri_putih=?
                                       WHERE id=?")
                            ->execute([
                                $winnerRecalc,
                                max($tieMerahTotal, $tiePutihTotal),
                                $tieMerahTotal,
                                $tiePutihTotal,
                                $tieMerahDetail,
                                $tiePutihDetail,
                                (int)$h['id']
                            ]);
                    }
                    try {
                        $pdo->prepare("UPDATE session_matras
                                       SET pemenang=?, total_nilai_merah=?, total_nilai_putih=?
                                       WHERE peserta_id=?")
                            ->execute([$winnerRecalc, $tieMerahTotal, $tiePutihTotal, (int)$peserta_id_terpilih]);
                    } catch (Throwable $e) {}
                }
            } catch (Throwable $e) {
                // Fail-safe: fungsi lain tetap berjalan jika histori final legacy bermasalah.
            }

            $data_hasil_embu = $h;
            // hasil_embu.denda adalah legacy/global; jangan dipakai untuk sudut aktif.
            $total_tersimpan = ($corner_aktif === 'putih') ? (float)($h['total_nilai_putih'] ?? 0) : (float)($h['total_nilai_merah'] ?? 0);

            if (!empty($h['pemenang'])) {
                $pemenang_embu_tersimpan = $h['pemenang'];
            }

            $raw_json = ($corner_aktif === 'putih') ? ($h['detail_juri_putih'] ?? '') : ($h['detail_juri_merah'] ?? $h['detail_juri'] ?? '');
            if (!empty($raw_json) && $raw_json !== '[]') {
                $decoded = json_decode($raw_json, true);
                if (is_array($decoded) && count($decoded) > 0) {
                    foreach ($decoded as $dj) {
                        $j_pos = (int)($dj['juri'] ?? $dj['posisi'] ?? 1);
                        $nilai_juri_tersimpan[$j_pos] = [
                            'nilai_komposisi' => ($dj['komposisi'] ?? 0) > 0 ? $dj['komposisi'] : '',
                            'nilai_teknik' => ($dj['teknik'] ?? 0) > 0 ? $dj['teknik'] : ''
                        ];
                    }
                }
            }
        }

        // Denda per sudut: prioritas state baru, lalu snapshot final sudut untuk histori lama.
        $dendaStateAktif = embuDendaStateRead($pdo, (int)$court_id_terpilih, (int)$peserta_id_terpilih, (string)$corner_aktif);
        $denda_manual_tersimpan = (float)($dendaStateAktif['manual'] ?? 0);
        $denda_waktu_tersimpan = (float)($dendaStateAktif['waktu'] ?? 0);
        $waktu_terpakai_tersimpan = $dendaStateAktif['waktu_terpakai_detik'] ?? null;
        $denda_tersimpan = (float)($dendaStateAktif['total'] ?? 0);

        $keterangan_denda_tersimpan = embuKeteranganDendaRead(
            $pdo,
            (int)$court_id_terpilih,
            (int)$peserta_id_terpilih,
            (string)$corner_aktif
        );

        if ($denda_tersimpan <= 0) {
            try {
                $stDendaFinal = $pdo->prepare("SELECT denda FROM penilaian_embu_disahkan WHERE court_id=? AND peserta_id=? AND sudut=? LIMIT 1");
                $stDendaFinal->execute([$court_id_terpilih,$peserta_id_terpilih,$corner_aktif]);
                $df = $stDendaFinal->fetchColumn();
                if ($df !== false) {
                    $denda_tersimpan = max(0.0,(float)$df);
                    $denda_manual_tersimpan = $denda_tersimpan;
                    $denda_waktu_tersimpan = 0.0;
                }
            } catch (Throwable $e) {}
        }

        $stApproved = $pdo->prepare("SELECT 1 FROM penilaian_embu_disahkan WHERE court_id = ? AND peserta_id = ? AND sudut = ? LIMIT 1");
        $stApproved->execute([$court_id_terpilih, $peserta_id_terpilih, $corner_aktif]);
        $is_sudah_disahkan = (bool)$stApproved->fetchColumn();
    } catch (\Throwable $e) {}
}

$waza_merah = [];
$waza_putih = [];
$target_rundown_id = $_GET['id'] ?? $_GET['peserta_id'] ?? $_POST['peserta_id'] ?? ($peserta_id_terpilih ?? 0);

if ($target_rundown_id <= 0) {
    $court_id_ip = $_GET['court_id'] ?? $_SESSION['court_id'] ?? 1;
    try {
        $st_ses = $pdo->prepare("SELECT peserta_id FROM session_matras WHERE court_id = ? LIMIT 1");
        $st_ses->execute([$court_id_ip]);
        $target_rundown_id = (int)$st_ses->fetchColumn();
    } catch (\Throwable $e) {}
}

if (!function_exists('getWazaByEntity')) {
    function getWazaByEntity($pdo, $rdData, $corner, $rows) {
        if (empty($rdData) || !is_array($rdData)) return [];

        $norm = static function ($v) {
            $v = trim((string)$v);
            $v = preg_replace('/\s+/u', ' ', $v);
            return mb_strtolower($v, 'UTF-8');
        };

        $corner = strtolower($corner);
        $prefix = ($corner === 'putih') ? 'putih' : 'merah';
        $shortPrefix = ($corner === 'putih') ? 'p' : 'm';

        $rawAthleteStr = trim($rdData['atlet_' . $prefix] ?? $rdData['atlet_' . $shortPrefix] ?? '');
        $kontingenName = trim($rdData['kontingen_' . $prefix] ?? $rdData['kontingen_' . $shortPrefix] ?? '');
        $kelasId       = (int)($rdData['master_kelas_id'] ?? $rdData['kelas_id'] ?? 0);

        // Ambil nama kategori aktif agar atlet yang pernah terdaftar di beberapa kelas
        // tidak salah mengambil komposisi Waza dari kategori lain.
        $kategoriAktif = trim((string)($rdData['nama_kategori'] ?? $rdData['kategori'] ?? ''));
        if ($kategoriAktif === '' && $kelasId > 0) {
            try {
                $stK = $pdo->prepare("SELECT nama_kategori FROM master_kelas WHERE id = ? LIMIT 1");
                $stK->execute([$kelasId]);
                $kategoriAktif = trim((string)$stK->fetchColumn());
            } catch (\Throwable $e) {}
        }

        // Hilangkan tambahan kontingen dalam tanda kurung jika ada.
        $cleanAthleteStr = preg_replace('/\s*\(.*?\)\s*/u', '', $rawAthleteStr);
        $splitNames = preg_split('/\s*(?:\/|,|&|\bdan\b)\s*/iu', $cleanAthleteStr, -1, PREG_SPLIT_NO_EMPTY);
        $athleteNames = [];
        foreach ($splitNames as $sn) {
            $trimmed = trim($sn);
            if (mb_strlen($trimmed, 'UTF-8') >= 3) $athleteNames[] = $trimmed;
        }
        if (!$athleteNames && trim($cleanAthleteStr) !== '') $athleteNames[] = trim($cleanAthleteStr);

        // Cari kontingen id supaya pencocokan makin presisi.
        $kontingenId = 0;
        if ($kontingenName !== '' && $kontingenName !== '-') {
            try {
                $stKtg = $pdo->prepare("SELECT id FROM kontingen WHERE LOWER(TRIM(nama_kontingen)) = LOWER(TRIM(?)) LIMIT 1");
                $stKtg->execute([$kontingenName]);
                $kontingenId = (int)$stKtg->fetchColumn();
            } catch (\Throwable $e) {}
        }

        // Cari ID atlet: utamakan exact-name + kontingen, baru LIKE sebagai fallback.
        $athleteIds = [];
        foreach ($athleteNames as $aname) {
            try {
                if ($kontingenId > 0) {
                    $stA = $pdo->prepare("SELECT id FROM atlet WHERE kontingen_id = ? AND LOWER(TRIM(nama_lengkap)) = LOWER(TRIM(?))");
                    $stA->execute([$kontingenId, $aname]);
                } else {
                    $stA = $pdo->prepare("SELECT id FROM atlet WHERE LOWER(TRIM(nama_lengkap)) = LOWER(TRIM(?))");
                    $stA->execute([$aname]);
                }
                foreach ($stA->fetchAll(PDO::FETCH_COLUMN) as $aid) $athleteIds[] = (int)$aid;
            } catch (\Throwable $e) {}

            if (!$athleteIds) {
                try {
                    if ($kontingenId > 0) {
                        $stA2 = $pdo->prepare("SELECT id FROM atlet WHERE kontingen_id = ? AND nama_lengkap LIKE ? LIMIT 5");
                        $stA2->execute([$kontingenId, '%' . $aname . '%']);
                    } else {
                        $stA2 = $pdo->prepare("SELECT id FROM atlet WHERE nama_lengkap LIKE ? LIMIT 5");
                        $stA2->execute(['%' . $aname . '%']);
                    }
                    foreach ($stA2->fetchAll(PDO::FETCH_COLUMN) as $aid) $athleteIds[] = (int)$aid;
                } catch (\Throwable $e) {}
            }
        }

        foreach (['atlet_' . $prefix . '_id', 'atlet_' . $prefix . '_1_id', 'atlet_' . $prefix . '_2_id'] as $col) {
            if (!empty($rdData[$col]) && (int)$rdData[$col] > 0) $athleteIds[] = (int)$rdData[$col];
        }
        $athleteIds = array_values(array_unique(array_filter($athleteIds)));

        $kategoriNorm = $norm($kategoriAktif);
        $kontingenNorm = $norm($kontingenName);
        $bestRow = null;
        $bestScore = -999999;

        foreach ($rows as $r) {
            if (!is_array($r)) continue;
            $score = 0;

            $rowAtletId = (int)($r['atlet_id'] ?? $r['kenshi_id'] ?? $r['peserta_id'] ?? 0);
            if ($rowAtletId > 0 && in_array($rowAtletId, $athleteIds, true)) $score += 200;

            $rowKat = trim((string)($r['kategori_tanding'] ?? $r['nama_kategori'] ?? $r['kategori'] ?? ''));
            $rowKatNorm = $norm($rowKat);
            if ($kategoriNorm !== '' && $rowKatNorm !== '') {
                if ($rowKatNorm === $kategoriNorm) {
                    $score += 160;
                } elseif (str_contains($rowKatNorm, $kategoriNorm) || str_contains($kategoriNorm, $rowKatNorm)) {
                    $score += 80;
                } else {
                    // Kategori lain diberi penalti besar agar tidak merebut hasil kategori aktif.
                    $score -= 120;
                }
            }

            $rowKontingenId = (int)($r['kontingen_id'] ?? 0);
            $rowKontingen = trim((string)($r['nama_kontingen'] ?? $r['kontingen_nama'] ?? $r['kontingen'] ?? ''));
            if ($kontingenId > 0 && $rowKontingenId === $kontingenId) $score += 100;
            if ($kontingenNorm !== '' && $norm($rowKontingen) !== '') {
                if ($norm($rowKontingen) === $kontingenNorm) $score += 80;
                elseif (str_contains($norm($rowKontingen), $kontingenNorm) || str_contains($kontingenNorm, $norm($rowKontingen))) $score += 40;
            }

            $rowStrNorm = $norm(implode(' ', array_map(static fn($v) => is_scalar($v) ? (string)$v : '', array_values($r))));
            foreach ($athleteNames as $aname) {
                $an = $norm($aname);
                if ($an !== '' && str_contains($rowStrNorm, $an)) {
                    $score += 70;
                    break;
                }
            }

            // Lebih prioritaskan baris yang memang berisi komposisi Waza.
            $filled = 0;
            for ($i = 1; $i <= 6; $i++) {
                $w = trim((string)($r["waza_$i"] ?? $r["waza{$i}"] ?? $r["jurusan_$i"] ?? $r["jurus_$i"] ?? ''));
                if ($w !== '' && $w !== '-' && strtolower($w) !== 'null') $filled++;
            }
            $score += ($filled * 25);

            if ($score > $bestScore) {
                $bestScore = $score;
                $bestRow = $r;
            }
        }

        // Jangan memakai baris yang sama sekali tidak punya relevansi identitas/kategori.
        if ($bestScore < 50) $bestRow = null;

        $res = [];
        for ($i = 1; $i <= 6; $i++) {
            $w = $bestRow ? trim((string)($bestRow["waza_$i"] ?? $bestRow["waza{$i}"] ?? $bestRow["jurusan_$i"] ?? $bestRow["jurus_$i"] ?? '')) : '';
            if ($w !== '' && $w !== '-' && strtolower($w) !== 'null') {
                $res[$i] = $w;
            } else {
                $res[$i] = "Susunan Waza Ke-$i (Belum Diisi)";
            }
        }

        return $res;
    }
}

if ($target_rundown_id > 0) {
    try {
        $stRd = $pdo->prepare("SELECT * FROM rundown_detail WHERE id = ? LIMIT 1");
        $stRd->execute([$target_rundown_id]);
        $rdData = $stRd->fetch(PDO::FETCH_ASSOC);
        
        if ($rdData) {
            $mappingRows = [];
            try {
                $stMap = $pdo->query("
                    SELECT p.*, k.nama_kontingen as nama_kontingen 
                    FROM pemetaan_by_name p 
                    LEFT JOIN kontingen k ON p.kontingen_id = k.id
                ");
                $mappingRows = $stMap->fetchAll(PDO::FETCH_ASSOC);
            } catch (\Throwable $e) {
                $stMap = $pdo->query("SELECT * FROM pemetaan_by_name");
                $mappingRows = $stMap->fetchAll(PDO::FETCH_ASSOC);
            }

            $waza_merah = getWazaByEntity($pdo, $rdData, 'merah', $mappingRows);
            $waza_putih = getWazaByEntity($pdo, $rdData, 'putih', $mappingRows);
        }
    } catch (\Throwable $e) {}
}

$fallback_waza = [];
for ($i = 1; $i <= 6; $i++) {
    $fallback_waza[$i] = "Susunan Waza Ke-$i (Belum Diisi)";
}

if (empty($waza_merah) || count($waza_merah) < 6) {
    for ($i = 1; $i <= 6; $i++) {
        if (!isset($waza_merah[$i]) || $waza_merah[$i] === "") $waza_merah[$i] = $fallback_waza[$i];
    }
}

if (empty($waza_putih) || count($waza_putih) < 6) {
    for ($i = 1; $i <= 6; $i++) {
        if (!isset($waza_putih[$i]) || $waza_putih[$i] === "") $waza_putih[$i] = $fallback_waza[$i];
    }
}

// ============================================================================
// PANEL PENGESAHAN HP V1 - LINK SCANNER MOBILE BERTANDA TANGAN
// ---------------------------------------------------------------------------
// Fitur existing TIDAK diubah:
// - scanner kamera pada perangkat ini tetap tersedia sebagai fallback,
// - proses barcode tetap memakai proses_scan_pengesahan_fix.php,
// - hasil tetap memakai api_get_pengesahan.php.
//
// QR di panel hanya menjadi "jembatan" agar HP membuka scanner untuk
// Court + peserta/partai yang sedang aktif pada halaman ini.
// ============================================================================
$pengesahan_mobile_enabled = false;
$pengesahan_mobile_exp = time() + 1800; // 30 menit, cukup untuk satu partai
$pengesahan_mobile_token = '';
try {
    $secretFile = __DIR__ . '/pengesahan_mobile_secret.php';
    if (is_file($secretFile)) {
        require_once $secretFile;
        if (defined('PENGESAHAN_MOBILE_SECRET') && strlen((string)PENGESAHAN_MOBILE_SECRET) >= 32) {
            $payloadSign = (int)$court_id_terpilih . ':' . (int)$peserta_id_terpilih . ':' . (int)$pengesahan_mobile_exp;
            $pengesahan_mobile_token = hash_hmac('sha256', $payloadSign, (string)PENGESAHAN_MOBILE_SECRET);
            $pengesahan_mobile_enabled = ((int)$peserta_id_terpilih > 0);
        }
    }
} catch (Throwable $e) {
    $pengesahan_mobile_enabled = false;
}

$pengesahan_mobile_relative_url = '';
if ($pengesahan_mobile_enabled) {
    $pengesahan_mobile_relative_url = 'scan_pengesahan_mobile.php?' . http_build_query([
        'court_id' => (int)$court_id_terpilih,
        'peserta_id' => (int)$peserta_id_terpilih,
        'exp' => (int)$pengesahan_mobile_exp,
        'token' => $pengesahan_mobile_token,
    ]);
}

?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Master Control Penilaian - Court <?= htmlspecialchars($court_code) ?> - Shorinji Kempo</title>
    <script>
        // C1.1: jangan biarkan browser mengembalikan posisi scroll lama saat pindah partai/reload.
        if ('scrollRestoration' in history) history.scrollRestoration = 'manual';
    </script>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: { sans: ['Plus Jakarta Sans', 'sans-serif'] },
                    colors: { bg_dark: '#070b14', bg_panel: '#131d2c', border_dark: '#263448' }
                }
            }
        }
    </script>
        <style>
        body { background-color: #070b14; color: #f8fafc; font-family: 'Plus Jakarta Sans', sans-serif; }
        .glass-panel { background: #131d2c; }
        
        /* Animasi slide-in dari kanan untuk panel pelanggaran */
        @keyframes slideInRightPanel {
            from { transform: translateX(120%); opacity: 0; }
            to   { transform: translateX(0);    opacity: 1; }
        }
        .animate-slide-in-right {
            animation: slideInRightPanel 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275) forwards;
        }

        /* BLOK WARNA PENUGASAN COURT
           Maksimal 4 partai berurutan dari kelas yang sama memakai satu warna dasar. */
        #assignment-section tbody tr.assignment-group-row {
            transition: background-color .18s ease, box-shadow .18s ease, filter .18s ease;
        }
        #assignment-section tbody tr.assignment-group-0 { background-color: rgba(30, 64, 175, .24); }
        #assignment-section tbody tr.assignment-group-1 { background-color: rgba(6, 95, 70, .24); }
        #assignment-section tbody tr.assignment-group-2 { background-color: rgba(88, 28, 135, .24); }
        #assignment-section tbody tr.assignment-group-3 { background-color: rgba(146, 64, 14, .24); }

        #assignment-section tbody tr.assignment-group-row:hover {
            filter: brightness(1.14);
        }
        #assignment-section tbody tr.assignment-selected {
            box-shadow: inset 4px 0 0 #3b82f6, inset 0 0 0 1px rgba(96, 165, 250, .55);
        }
        #assignment-section tbody tr.assignment-active {
            box-shadow: inset 0 0 0 1px rgba(59, 130, 246, .40);
        }
        #assignment-section tbody tr.assignment-selected.assignment-active {
            box-shadow: inset 4px 0 0 #3b82f6, inset 0 0 0 1px rgba(96, 165, 250, .70);
        }


        /* ==============================================================
           RANDORI COCKPIT UI V1.1 - SCORE POSITION REFINEMENT
           Tidak mengubah scoring, timer, warning, AJAX, TV sync, atau DB.
           ============================================================= */
        #randori-cockpit .randori-headbar {
            position: relative;
        }
        #randori-cockpit .randori-match-grid {
            display: grid;
            grid-template-columns: minmax(0, 1fr) 190px minmax(0, 1fr);
            gap: 14px;
            align-items: start;
        }
        #randori-cockpit .randori-side-card {
            min-width: 0;
            padding: 14px;
        }
        #randori-cockpit .randori-athlete-photo {
            width: 58px;
            height: 72px;
        }
        #randori-cockpit .randori-athlete-score-row {
            display: grid;
            grid-template-columns: minmax(0, 1fr) minmax(118px, 29%);
            gap: 12px;
            align-items: center;
            width: 100%;
            min-height: 96px;
        }
        #randori-cockpit .randori-athlete-info {
            display: flex;
            align-items: center;
            gap: 12px;
            min-width: 0;
        }
        #randori-cockpit .randori-score-zone {
            min-width: 0;
            align-self: stretch;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            text-align: center;
            padding: 2px 6px;
        }
        #randori-cockpit .randori-score-label {
            font-size: 9px;
            font-weight: 900;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: .11em;
            margin-bottom: 3px;
        }
        #randori-cockpit .randori-score-number {
            font-size: clamp(4.5rem, 5.8vw, 6.5rem);
            line-height: .82;
            margin: 0;
            min-width: 1.2em;
            text-align: center;
            font-variant-numeric: tabular-nums;
            letter-spacing: -.055em;
        }
        #randori-cockpit .randori-warning-box {
            padding: 8px;
            margin-top: 6px;
        }
        #randori-cockpit .randori-warning-box .randori-warning-summary {
            min-height: 13px;
            margin-top: 4px;
        }
        #randori-cockpit .randori-control-btn {
            min-height: 38px;
            padding-top: 8px;
            padding-bottom: 8px;
            line-height: 1.08;
        }
        #randori-cockpit .randori-timer-column {
            position: sticky;
            top: 10px;
            z-index: 20;
        }
        #randori-cockpit .randori-timer-card {
            background: #090e18;
            border: 1px solid #263448;
            border-radius: 16px;
            padding: 12px 10px;
            box-shadow: 0 16px 35px rgba(0,0,0,.28);
            text-align: center;
        }
        #randori-cockpit #timer-display {
            font-size: clamp(2.25rem, 4.2vw, 4rem);
            line-height: 1;
        }
        #randori-cockpit .randori-timer-actions {
            display: grid;
            grid-template-columns: 1fr;
            gap: 14px;
            margin-top: 10px;
        }
        #randori-cockpit .timer-start-zone,
        #embu-cockpit .timer-start-zone {
            display: flex;
            width: 100%;
        }
        #randori-cockpit .timer-reset-zone,
        #embu-cockpit .timer-reset-zone {
            display: flex;
            width: 100%;
            padding-top: 12px;
            margin-top: 2px;
            border-top: 1px dashed rgba(239,68,68,.45);
        }
        #randori-cockpit .timer-start-zone > button,
        #randori-cockpit .timer-reset-zone > button,
        #embu-cockpit .timer-start-zone > button,
        #embu-cockpit .timer-reset-zone > button {
            width: 100%;
        }
        #randori-cockpit #btn-timer-reset,
        #embu-cockpit #btn-timer-reset {
            background: rgba(127,29,29,.28) !important;
            border: 1px solid rgba(248,113,113,.55) !important;
            color: #fecaca !important;
        }
        #randori-cockpit #btn-timer-reset:hover,
        #embu-cockpit #btn-timer-reset:hover {
            background: rgba(185,28,28,.55) !important;
            color: #fff !important;
        }
        #randori-cockpit .randori-live-box {
            display: inline-flex;
            align-items: center;
            gap: 9px;
            border: 1px solid rgba(59,130,246,.30);
            background: rgba(59,130,246,.08);
            border-radius: 12px;
            padding: 7px 10px;
        }
        #randori-cockpit .randori-save-btn {
            margin-top: 12px;
        }
        @media (min-width: 1024px) and (max-height: 850px) {
            #randori-cockpit { padding: 14px !important; }
            #randori-cockpit .randori-headbar { margin-bottom: 10px !important; padding-bottom: 10px !important; }
            #randori-cockpit .randori-side-card { padding: 11px; }
            #randori-cockpit .randori-athlete-photo { width: 52px; height: 62px; }
            #randori-cockpit .randori-athlete-score-row { min-height: 82px; grid-template-columns: minmax(0, 1fr) minmax(108px, 28%); gap: 10px; }
            #randori-cockpit .randori-athlete-info { gap: 10px; }
            #randori-cockpit .randori-score-number { font-size: clamp(4.25rem, 5.7vw, 5.4rem); }
            #randori-cockpit .randori-control-btn { min-height: 35px; padding-top: 7px; padding-bottom: 7px; }
            #randori-cockpit .randori-timer-card { padding: 10px 8px; }
        }
        @media (max-width: 1023px) {
            #randori-cockpit .randori-match-grid {
                grid-template-columns: 1fr;
            }
            #randori-cockpit .randori-athlete-score-row {
                grid-template-columns: minmax(0, 1fr) minmax(120px, 26%);
            }
            #randori-cockpit .randori-score-number {
                font-size: clamp(4.2rem, 11vw, 5.5rem);
            }
            #randori-cockpit .randori-timer-column {
                position: sticky;
                top: 6px;
                order: -1;
            }
            #randori-cockpit .randori-timer-card {
                display: grid;
                grid-template-columns: 1fr auto;
                align-items: center;
                gap: 10px;
                text-align: left;
            }
            #randori-cockpit .randori-timer-actions {
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 18px;
                margin-top: 0;
            }
            #randori-cockpit .timer-reset-zone {
                padding-top: 0;
                margin-top: 0;
                padding-left: 18px;
                border-top: 0;
                border-left: 1px dashed rgba(239,68,68,.50);
            }
        }
        @media (max-width: 560px) {
            #randori-cockpit .randori-athlete-score-row {
                grid-template-columns: minmax(0, 1fr) 96px;
                gap: 8px;
                min-height: 82px;
            }
            #randori-cockpit .randori-athlete-info { gap: 8px; }
            #randori-cockpit .randori-athlete-photo { width: 48px; height: 60px; }
            #randori-cockpit .randori-score-number { font-size: clamp(3.8rem, 18vw, 4.8rem); }
            #randori-cockpit .randori-score-label { font-size: 8px; }
        }


        /* ==============================================================
           EMBU COCKPIT UI V1 - PRESENTATION ONLY
           Tidak mengubah timer, K/T, denda, autosave, SAHKAN, TV, audit, DB.
           ============================================================== */
        #embu-cockpit .embu-identity-card {
            padding: 14px;
        }
        #embu-cockpit .embu-media {
            min-height: 132px;
            margin-top: 8px;
            margin-bottom: 8px;
            padding: 10px;
        }
        #embu-cockpit .embu-athlete-photo {
            width: 72px;
            height: 96px;
        }
        #embu-cockpit .embu-primary-action {
            min-height: 38px;
            padding-top: 9px;
            padding-bottom: 9px;
        }
        #embu-cockpit .embu-waza-actions {
            margin-top: 8px;
        }
        #embu-cockpit .embu-waza-actions button {
            min-height: 36px;
            padding-top: 7px;
            padding-bottom: 7px;
            font-size: 10px;
        }
        #embu-cockpit .embu-score-panel {
            padding: 14px;
        }
        #embu-cockpit .embu-timer-strip {
            padding: 10px 12px;
            margin-bottom: 10px;
            display: grid;
            grid-template-columns: auto auto minmax(190px, 1fr);
            align-items: center;
            gap: 12px;
        }
        #embu-cockpit .embu-timer-box {
            min-width: 170px;
            padding: 7px 16px;
        }
        #embu-cockpit #timer-display {
            font-size: clamp(2.35rem, 3.4vw, 3.4rem);
            line-height: .95;
            font-variant-numeric: tabular-nums;
        }
        #embu-cockpit .embu-timer-actions {
            display: grid;
            grid-template-columns: 1fr;
            gap: 14px;
            min-width: 112px;
        }
        #embu-cockpit .embu-timer-action {
            min-height: 36px;
            padding: 7px 15px;
        }
        #embu-cockpit .embu-time-note {
            font-size: 10px;
            line-height: 1.45;
        }
        #embu-cockpit .embu-corner-tabs {
            gap: 8px;
            margin-bottom: 10px;
        }
        #embu-cockpit .embu-corner-tab {
            padding-top: 8px;
            padding-bottom: 8px;
        }
        #embu-cockpit .embu-judges-grid {
            gap: 8px;
            margin-bottom: 10px;
        }
        #embu-cockpit .embu-judge-card {
            padding: 10px;
            border-radius: 14px;
            min-width: 0;
        }
        #embu-cockpit .embu-k-input {
            font-size: clamp(1.65rem, 2.1vw, 2.15rem);
            line-height: 1.05;
            font-variant-numeric: tabular-nums;
        }
        #embu-cockpit .embu-t-input {
            font-size: clamp(1.05rem, 1.45vw, 1.4rem);
            line-height: 1.05;
            font-variant-numeric: tabular-nums;
        }
        #embu-cockpit .embu-subtotal {
            margin-top: 7px;
            min-height: 14px;
        }
        #embu-cockpit .embu-summary-bar {
            padding: 12px 14px;
            gap: 10px;
        }
        #embu-cockpit .embu-denda-input {
            font-size: 1.5rem;
            line-height: 1;
        }
        #embu-cockpit .embu-total-preview {
            font-size: clamp(2.5rem, 4vw, 4rem);
            line-height: .95;
            font-variant-numeric: tabular-nums;
        }
        #embu-cockpit .embu-sahkan {
            min-height: 54px;
            padding-top: 10px;
            padding-bottom: 10px;
        }
        #embu-cockpit .embu-result-box,
        #embu-cockpit .embu-approved-box {
            margin-bottom: 10px;
            padding: 10px 12px;
        }

        @media (min-width: 1280px) and (max-height: 850px) {
            #embu-cockpit { gap: 14px !important; }
            #embu-cockpit .embu-identity-card { padding: 11px; }
            #embu-cockpit .embu-media { min-height: 112px; padding: 7px; margin-top: 6px; margin-bottom: 6px; }
            #embu-cockpit .embu-athlete-photo { width: 62px; height: 82px; }
            #embu-cockpit .embu-primary-action { min-height: 34px; padding-top: 7px; padding-bottom: 7px; }
            #embu-cockpit .embu-score-panel { padding: 11px; }
            #embu-cockpit .embu-timer-strip { padding: 8px 10px; gap: 9px; margin-bottom: 8px; }
            #embu-cockpit .embu-timer-box { min-width: 152px; padding: 6px 12px; }
            #embu-cockpit .embu-timer-action { min-height: 32px; padding: 6px 12px; }
            #embu-cockpit .embu-corner-tabs { margin-bottom: 8px; }
            #embu-cockpit .embu-corner-tab { padding-top: 7px; padding-bottom: 7px; }
            #embu-cockpit .embu-judge-card { padding: 8px; }
            #embu-cockpit .embu-summary-bar { padding: 9px 12px; }
            #embu-cockpit .embu-sahkan { min-height: 48px; }
        }

        @media (max-width: 1279px) {
            #embu-cockpit .embu-timer-strip {
                grid-template-columns: minmax(150px, auto) auto 1fr;
            }
        }
        @media (max-width: 820px) {
            #embu-cockpit .embu-timer-strip {
                grid-template-columns: 1fr auto;
            }
            #embu-cockpit .embu-time-note {
                grid-column: 1 / -1;
            }
            #embu-cockpit .embu-judges-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
            }
        }
        @media (max-width: 520px) {
            #embu-cockpit .embu-timer-strip { grid-template-columns: 1fr; }
            #embu-cockpit .embu-timer-actions { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 18px; }
            #embu-cockpit .timer-reset-zone {
                padding-top: 0;
                margin-top: 0;
                padding-left: 18px;
                border-top: 0;
                border-left: 1px dashed rgba(239,68,68,.50);
            }
            #embu-cockpit .embu-judges-grid { grid-template-columns: 1fr !important; }
            #embu-cockpit .embu-athlete-photo { width: 64px; height: 86px; }
        }

        /* =========================================================
           PANEL WASIT PANITERA V2 - RESPONSIVE
           ========================================================= */
        #modalPanelWasitPanitera {
            padding: clamp(8px, 2vw, 16px);
        }

        #panelWasitPaniteraDialog {
            width: min(100%, 620px);
            max-height: min(94dvh, 820px);
            display: flex;
            flex-direction: column;
            overflow: hidden;
        }

        #panelWasitPaniteraHeader {
            flex: 0 0 auto;
        }

        #panelWasitPaniteraBody {
            flex: 1 1 auto;
            min-height: 0;
            overflow-y: auto;
            overscroll-behavior: contain;
            -webkit-overflow-scrolling: touch;
            scrollbar-width: thin;
        }

        .panel-wasit-row {
            display: grid;
            grid-template-columns: 52px minmax(0, 1fr) 28px;
            gap: 12px;
            align-items: center;
        }

        .panel-wasit-name {
            white-space: normal;
            overflow-wrap: anywhere;
            word-break: break-word;
            line-height: 1.15;
        }

        #panelWasitPaniteraActions {
            position: sticky;
            bottom: -1px;
            z-index: 2;
            background: linear-gradient(to top, #0d1522 82%, rgba(13,21,34,.86));
            padding-top: 12px;
            padding-bottom: 2px;
        }

        @media (max-width: 640px) {
            #modalPanelWasitPanitera {
                align-items: flex-end;
                padding: 0;
            }

            #panelWasitPaniteraDialog {
                width: 100%;
                max-width: none;
                max-height: 92dvh;
                border-radius: 22px 22px 0 0;
                border-left-width: 0;
                border-right-width: 0;
                border-bottom-width: 0;
            }

            #panelWasitPaniteraHeader {
                padding: 12px 14px;
            }

            #panelWasitPaniteraHeader h3 {
                font-size: 1rem;
                line-height: 1.1;
            }

            #panelWasitPaniteraBody {
                padding: 12px;
            }

            .panel-wasit-row {
                grid-template-columns: 44px minmax(0, 1fr) 22px;
                gap: 9px;
                padding: 9px 10px !important;
                border-radius: 12px;
            }

            .panel-wasit-slot {
                width: 44px !important;
                height: 40px !important;
                border-radius: 10px !important;
                font-size: 11px !important;
            }

            .panel-wasit-name {
                font-size: 12px !important;
            }

            #panelWasitPaniteraGuide {
                padding: 10px 12px;
            }

            #panelWasitPaniteraGuide .guide-copy {
                font-size: 10px;
                line-height: 1.45;
            }

            #panelWasitPaniteraActions {
                grid-template-columns: 1fr !important;
                gap: 8px;
            }

            #panelWasitPaniteraActions button {
                min-height: 44px;
            }
        }

        @media (max-height: 680px) {
            #panelWasitPaniteraDialog {
                max-height: 96dvh;
            }

            #panelWasitPaniteraHeader {
                padding-top: 9px;
                padding-bottom: 9px;
            }

            #panelWasitPaniteraBody {
                padding-top: 9px;
                padding-bottom: 9px;
            }

            #panelWasitPaniteraList {
                gap: 6px !important;
            }

            .panel-wasit-row {
                padding-top: 7px !important;
                padding-bottom: 7px !important;
            }

            #panelWasitPaniteraGuide {
                margin-top: 8px !important;
            }

            #panelWasitPaniteraActions {
                margin-top: 8px !important;
            }
        }

        @media (max-width: 420px) {
            #panelWasitPaniteraPartai {
                font-size: 9px;
            }

            .panel-wasit-row {
                grid-template-columns: 40px minmax(0, 1fr) 18px;
                gap: 8px;
            }

            .panel-wasit-slot {
                width: 40px !important;
                height: 38px !important;
            }

            .panel-wasit-name {
                font-size: 11px !important;
            }
        }
    
        /* =========================================================
           EMBU WARNING RESPONSIVE NO-SCROLL V6
           Presentation only.
           ========================================================= */
        #panelIdentitasEmbu { position: relative; }

        #modalPelanggaran.embu-warning-responsive {
            position: absolute !important;
            inset: 0 !important;
            width: 100% !important;
            max-width: none !important;
            height: 100% !important;
            max-height: none !important;
            padding: clamp(6px, 1.1vw, 12px) !important;
            align-items: center;
            justify-content: center;
            overflow: hidden !important;
            border-radius: 1rem;
        }

        #modalPelanggaran.embu-warning-responsive > div {
            width: min(100%, 430px);
            max-width: 100%;
            max-height: calc(100% - 2px);
            overflow: hidden !important;
            padding: clamp(8px, 1.35vh, 14px) !important;
            border-radius: clamp(12px, 1.6vh, 18px) !important;
            display: flex;
            flex-direction: column;
            justify-content: center;
        }

        #modalPelanggaran.embu-warning-responsive > div > .flex.items-start {
            margin-bottom: clamp(5px, .9vh, 10px) !important;
            gap: clamp(7px, 1vw, 11px) !important;
        }

        #modalPelanggaran.embu-warning-responsive svg {
            width: clamp(22px, 3.3vh, 31px) !important;
            height: clamp(22px, 3.3vh, 31px) !important;
        }

        #modalPelanggaran.embu-warning-responsive h2 {
            font-size: clamp(.72rem, 1.75vh, .95rem) !important;
            line-height: 1.05 !important;
        }

        #modalPelanggaran.embu-warning-responsive h2 + p {
            margin-top: 2px !important;
            font-size: clamp(.56rem, 1.35vh, .72rem) !important;
            line-height: 1.05 !important;
        }

        #modalPelanggaran.embu-warning-responsive > div > p {
            margin-bottom: clamp(5px, .9vh, 10px) !important;
            font-size: clamp(.64rem, 1.5vh, .78rem) !important;
            line-height: 1.25 !important;
        }

        #modalPelanggaran.embu-warning-responsive > div > .mb-3 {
            margin-bottom: clamp(5px, .9vh, 10px) !important;
        }

        #modalPelanggaran.embu-warning-responsive label {
            margin-bottom: clamp(3px, .45vh, 6px) !important;
            font-size: clamp(.55rem, 1.25vh, .68rem) !important;
            line-height: 1.1 !important;
        }

        #modalPelanggaran.embu-warning-responsive #inputNilaiDenda {
            min-height: 0 !important;
            padding: clamp(5px, .85vh, 9px) 10px !important;
            font-size: clamp(1.2rem, 3.1vh, 1.8rem) !important;
            line-height: 1 !important;
        }

        #modalPelanggaran.embu-warning-responsive > div > .flex.gap-2 {
            gap: clamp(5px, .8vw, 9px) !important;
        }

        #modalPelanggaran.embu-warning-responsive > div > .flex.gap-2 button {
            min-height: 0 !important;
            padding: clamp(7px, 1.15vh, 11px) 8px !important;
            font-size: clamp(.58rem, 1.35vh, .72rem) !important;
            line-height: 1.08 !important;
            white-space: normal !important;
        }

        @media (max-height: 720px) {
            #modalPelanggaran.embu-warning-responsive { padding: 5px !important; }
            #modalPelanggaran.embu-warning-responsive > div { padding: 8px !important; }
            #modalPelanggaran.embu-warning-responsive > div > p { margin-bottom: 5px !important; }
            #modalPelanggaran.embu-warning-responsive #inputNilaiDenda {
                padding-top: 5px !important;
                padding-bottom: 5px !important;
            }
        }

        @media (max-width: 768px) {
            #modalPelanggaran.embu-warning-responsive {
                position: fixed !important;
                inset: 8px !important;
                width: auto !important;
                height: auto !important;
                max-height: calc(100dvh - 16px) !important;
                padding: 8px !important;
                border-radius: 16px !important;
                z-index: 10050 !important;
            }
            #modalPelanggaran.embu-warning-responsive > div {
                width: min(100%, 440px);
                max-height: calc(100dvh - 32px) !important;
                padding: 11px !important;
            }
            #modalPelanggaran.embu-warning-responsive > div > .flex.gap-2 {
                display: grid !important;
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 420px), (max-height: 560px) {
            #modalPelanggaran.embu-warning-responsive > div { padding: 8px !important; }
            #modalPelanggaran.embu-warning-responsive > div > .flex.items-start { margin-bottom: 4px !important; }
            #modalPelanggaran.embu-warning-responsive > div > p {
                font-size: .62rem !important;
                margin-bottom: 4px !important;
            }
            #modalPelanggaran.embu-warning-responsive label { font-size: .52rem !important; }
            #modalPelanggaran.embu-warning-responsive #inputNilaiDenda {
                font-size: 1.2rem !important;
                padding: 5px 8px !important;
            }
            #modalPelanggaran.embu-warning-responsive > div > .flex.gap-2 button {
                font-size: .56rem !important;
                padding: 7px 5px !important;
            }
        }

    </style>
</head>
<body class="p-3 md:p-6 min-h-screen flex flex-col antialiased">
    <div id="toast-container" class="fixed bottom-6 right-6 z-50 flex flex-col gap-2 pointer-events-none"></div>

    <header class="max-w-[1700px] mx-auto w-full glass-panel border border-border_dark rounded-2xl p-4 mb-6 shadow-2xl flex flex-wrap justify-between items-center gap-4">
        <div class="flex items-center gap-4 flex-wrap flex-1">
            <div class="w-36">
                <label class="block text-[9px] font-extrabold text-slate-400 uppercase tracking-widest mb-1">GELANGGANG</label>
                <?php if ($is_panitera_locked): ?>
                    <div class="bg-red-600 text-white border border-red-500 rounded-xl px-3 py-2 text-xs font-black shadow flex items-center justify-center">
                        COURT <?= htmlspecialchars($court_code) ?>
                    </div>
                <?php else: ?>
                    <select name="court_id_select" onchange="gantiCourt(this)" class="w-full bg-[#090e18] text-white border border-border_dark rounded-xl px-3 py-2 text-xs font-bold outline-none cursor-pointer">
                        <?php foreach($court_list as $court): ?>
                            <option value="<?= $court['id'] ?>" <?= ((int)$court['id'] === (int)$court_id_terpilih) ? 'selected' : '' ?>><?= htmlspecialchars($court['nama']) ?></option>
                        <?php endforeach; ?>
                    </select>
                <?php endif; ?>
            </div>

            <div class="w-40">
                <label class="block text-[9px] font-extrabold text-slate-400 uppercase tracking-widest mb-1">HARI PERTANDINGAN</label>
                <select name="hari_filter" onchange="gantiHari(this)" class="w-full bg-[#090e18] text-white border border-border_dark rounded-xl px-3 py-2 text-xs font-black outline-none cursor-pointer">
                    <option value="0" <?= $hari_filter === 0 ? 'selected' : '' ?>>SEMUA HARI</option>
                    <?php foreach ($hari_list as $h): ?>
                        <option value="<?= (int)$h ?>" <?= $hari_filter === (int)$h ? 'selected' : '' ?>>HARI KE-<?= (int)$h ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="min-w-[132px]">
                <label class="block text-[9px] font-extrabold text-slate-400 uppercase tracking-widest mb-1">JUMLAH PARTAI</label>
                <div class="h-[34px] bg-[#090e18] border border-cyan-900/70 rounded-xl px-3 flex items-center justify-between gap-2 shadow-inner">
                    <div class="min-w-0">
                        <div class="text-[8px] font-black uppercase tracking-wider text-cyan-400 truncate">
                            <?= htmlspecialchars($label_jumlah_pertandingan) ?>
                        </div>
                        <div class="text-[8px] font-bold text-slate-500 truncate">
                            COURT <?= htmlspecialchars($court_code) ?>
                        </div>
                    </div>
                    <div class="text-xl leading-none font-black text-white tabular-nums">
                        <?= (int)$jumlah_pertandingan_filter ?>
                    </div>
                </div>
            </div>

            <div class="flex-1 min-w-[240px]">
                <label class="block text-[9px] font-extrabold text-slate-400 uppercase tracking-widest mb-1">KATEGORI LOMBA</label>
                <select name="kelas_id" onchange="gantiKategori(this)" class="w-full bg-[#090e18] text-white border border-border_dark rounded-xl px-3 py-2 text-xs font-bold outline-none cursor-pointer">
                    <?php foreach($kategori_list as $kat): ?>
                        <option value="<?= $kat['id'] ?>" <?= ((int)$kat['id'] === (int)$kelas_id_terpilih) ? 'selected' : '' ?>>
                            [<?= strtoupper($kat['jenis'] ?? '-') ?>] <?= htmlspecialchars($kat['nama']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="flex-1 min-w-[280px]">
                <label class="block text-[9px] font-extrabold text-slate-400 uppercase tracking-widest mb-1">GILIRAN TAMPIL (RUNDOWN)</label>
                <select name="peserta_id" onchange="gantiPesertaGlobal(this)" class="w-full bg-[#090e18] text-white border border-border_dark rounded-xl px-3 py-2 text-xs font-bold outline-none cursor-pointer">
                    <?php if(empty($jadwal_terurut)): ?>
                        <option value="">(Belum Ada Jadwal untuk Kelas Ini)</option>
                    <?php else: ?>
                        <?php foreach($jadwal_terurut as $p): ?>
                            <option value="<?= $p['id'] ?>" data-kelas="<?= $p['master_kelas_id'] ?>" <?= empty($p['gate_ready']) && ($p['status'] ?? '') !== 'done' ? 'disabled' : '' ?> <?= ((int)$p['id'] === $peserta_id_terpilih) ? 'selected' : '' ?>><?= empty($p['gate_ready']) && ($p['status'] ?? '') !== 'done' ? '🔒 ' : '' ?><?= htmlspecialchars($p['rundown_label']) ?></option>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </select>
            </div>
        </div>

        <div class="flex items-center gap-3 border-l border-border_dark pl-4">
            <button type="button" onclick="openVarModal()" class="bg-red-600 hover:bg-red-700 text-white text-xs font-black p-2.5 rounded-xl shadow-lg cursor-pointer" title="Rekam VAR">📹</button>
        </div>
    </header>

    <?php if ($requested_locked_notice !== ''): ?>
    <div class="max-w-[1700px] mx-auto w-full mb-4 rounded-2xl border border-amber-500/50 bg-amber-950/50 px-4 py-3 text-amber-200 text-xs font-bold shadow-lg">
        🔒 <?= htmlspecialchars($requested_locked_notice) ?>
    </div>
    <?php endif; ?>

    <section id="assignment-section" class="max-w-[1700px] mx-auto w-full glass-panel border border-border_dark rounded-2xl p-4 mb-6 shadow-xl">
        <div class="flex items-center justify-between mb-3">
            <h2 class="text-xs font-black text-white uppercase tracking-widest flex items-center gap-2">
                <span class="w-2 h-2 rounded-full bg-blue-500 animate-pulse"></span>
                Urutan Penugasan Court <?= htmlspecialchars($court_code) ?>
                <span class="ml-1 rounded-lg border <?= $hari_filter > 0 ? 'border-cyan-700/70 bg-cyan-950/40 text-cyan-300' : 'border-slate-700 bg-slate-950 text-slate-400' ?> px-2 py-1 text-[8px] font-black tracking-wider">
                    <?= $hari_filter > 0 ? 'HARI KE-'.(int)$hari_filter : 'SEMUA HARI' ?>
                </span>
                <span class="rounded-lg border border-emerald-800/70 bg-emerald-950/30 px-2 py-1 text-[8px] font-black tracking-wider text-emerald-300">
                    <?= (int)$jumlah_pertandingan_filter ?> PARTAI
                </span>
                <span id="device-time-badge" class="rounded-lg border border-slate-700 bg-slate-950 px-2 py-1 text-[8px] font-black tracking-wider text-slate-300">
                    JAM PERANGKAT --:--:--
                </span>
            </h2>
            <!-- TOOLBAR V16: Panel Pengesahan tetap tersedia di header.
                 Navigasi partai tidak diduplikasi; LANJUT PARTAI BERIKUTNYA
                 tetap muncul di blok hasil, berdampingan dengan PUBLISH PEMENANG. -->
            <div class="flex items-center gap-2 flex-wrap">
                <button type="button" onclick="openModalPengesahan()" class="bg-purple-600 hover:bg-purple-500 text-white font-black text-[11px] px-3.5 py-1.5 rounded-xl shadow uppercase tracking-wider cursor-pointer">
                    ✒️ Panel Pengesahan
                </button>
                <!--<?php if ($is_admin_login && (int)$hari_filter === 2): ?>
                <button type="button" onclick="resetHariKedua()" class="bg-rose-700 hover:bg-rose-600 text-white font-black text-[11px] px-3.5 py-1.5 rounded-xl shadow uppercase tracking-wider cursor-pointer" title="Hapus seluruh hasil uji coba Hari ke-2 tanpa menghapus jadwal">
                    ↺ Reset Hari ke-2
                </button>
                <?php endif; ?>-->
            </div>
        </div>

        <!-- ISTIRAHAT REALTIME V2
             Patokan: jam lokal perangkat Panitera, BUKAN jam rencana di Manajemen Jadwal.
             Estimasi jumlah partai menuju 12:00 dihitung murni di browser dari durasi rundown
             yang sudah ada, sehingga tidak menambah query/polling server. -->
        <div id="realtime-break-alert" class="hidden mb-3 rounded-2xl border px-4 py-3 shadow-lg" role="status" aria-live="polite">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="min-w-0">
                    <div id="realtime-break-title" class="text-sm font-black uppercase tracking-wider">☕ ISTIRAHAT</div>
                    <div id="realtime-break-message" class="mt-1 text-[11px] font-bold leading-relaxed"></div>
                </div>
                <div class="text-right shrink-0">
                    <div id="realtime-break-clock" class="text-xl font-black tabular-nums">--:--:--</div>
                    <div class="text-[9px] font-black uppercase tracking-widest opacity-80">Jam perangkat</div>
                </div>
            </div>
        </div>

        <div id="assignment-scroll" class="overflow-x-auto max-h-36 overflow-y-auto">
            <table class="w-full text-left text-xs">
                <thead class="text-[9px] uppercase tracking-widest text-slate-400 bg-[#090e18] sticky top-0">
                    <tr>
                        <th class="p-2 w-12 text-center">Urut</th>
                        <th class="p-2 w-20 text-center">Game</th>
                        <th class="p-2">Kategori</th>
                        <th class="p-2">Partai / Peserta</th>
                        <th class="p-2 text-center">Status</th>
                        <th class="p-2 text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border_dark/60">
<?php
// Warna visual penugasan:
// - satu blok = maksimal 4 partai berurutan
// - jika kelas berubah sebelum 4 partai, warna langsung berganti
// - hanya tampilan; tidak mengubah urutan/status/logika pertandingan
$assignment_color_index = -1;
$assignment_color_last_class = null;
$assignment_color_count = 4; // paksa baris pertama membuka blok warna baru
?>
<?php foreach ($penugasan_paniteras_tampil as $row): 
    $row_class_id = (int)($row['master_kelas_id'] ?? 0);
    if ($assignment_color_last_class !== $row_class_id || $assignment_color_count >= 4) {
        $assignment_color_index = ($assignment_color_index + 1) % 4;
        $assignment_color_last_class = $row_class_id;
        $assignment_color_count = 0;
    }
    $assignment_color_count++;
    $assignment_color_class = 'assignment-group-' . $assignment_color_index;

    $st = strtolower(trim((string)($row['assignment_status'] ?? 'queued')));
    $rid_status_tampil = (int)($row['id'] ?? 0);
    // V41: bukti hasil resmi selalu menang atas state operasional lama.
    // HANYA tampilan/status DOM yang disamakan; database state tidak disentuh.
    $row_official_done = ($st === 'done') || !empty($assignment_official_done_map[$rid_status_tampil]);
    $display_st = $row_official_done ? 'done' : $st;
    $is_active = (!$row_official_done && $st === 'active');
    $is_selected = ((int)$row['id'] === $peserta_id_terpilih);
    $row_gate = $game_gate_map[(int)$row['id']] ?? ['ready'=>true,'reason'=>''];
    // G-15 reset final: bila Winner Bracket menang G-14, statusnya bukan TERKUNCI
    // tetapi TIDAK PERLU MAIN. Bukti SELESAI tetap memiliki prioritas tertinggi.
    $row_not_required = !$row_official_done && !empty($row_gate['not_required']);
    $row_locked = !$row_official_done && empty($row_gate['ready']) && !$row_not_required;

    $ket_partai_row = $row['keterangan_partai'] ?? '';
    $game_label = '';
    if (preg_match('/G-?\s*(\d+)/i', $ket_partai_row, $gm)) {
        $game_label = 'G-' . $gm[1];
    } elseif (preg_match('/(?:game|partai)\s*#?\s*(\d+)/i', $ket_partai_row, $gm2)) {
        $game_label = 'Game ' . $gm2[1];
    } else {
        $game_label = '#' . (int)$row['urutan'];
    }
?>
<tr id="assignment-row-<?= (int)$row['id'] ?>"
    data-assignment-selected="<?= $is_selected ? '1' : '0' ?>"
    data-assignment-active="<?= $is_active ? '1' : '0' ?>"
    data-assignment-class="<?= $row_class_id ?>"
    data-assignment-hari="<?= (int)($row['hari'] ?? 1) ?>"
    data-assignment-status="<?= htmlspecialchars((string)$display_st, ENT_QUOTES, 'UTF-8') ?>"
    data-duration-minutes="<?= max(1, (int)($row['durasi_menit'] ?? 2)) ?>"
    data-assignment-block-color="<?= $assignment_color_index ?>"
    class="assignment-group-row <?= $assignment_color_class ?><?= $is_selected ? ' assignment-selected' : '' ?><?= $is_active ? ' assignment-active' : '' ?>">
    <td class="p-2 font-black text-center text-white">#<?= (int)$row['urutan'] ?></td>
    <td class="p-2 text-center">
        <span class="inline-block px-2 py-0.5 rounded-md bg-amber-950/60 border border-amber-800 text-amber-300 text-[10px] font-black uppercase tracking-wider">
            <?= htmlspecialchars($game_label) ?>
        </span>
    </td>
    <td class="p-2 font-bold text-slate-300"><?= htmlspecialchars($row['nama_kategori']) ?></td>
    <td class="p-2 text-slate-200">
        <?php
            $km = trim((string)($row['kontingen_merah'] ?? ''));
            $kp = trim((string)($row['kontingen_putih'] ?? ''));
            $namaM = trim((string)($row['atlet_merah'] ?? '-'));
            $namaP = trim((string)($row['atlet_putih'] ?? '-'));
            $showKm = ($km !== '' && $km !== '-' && !deCrossIsPlaceholder($namaM) && !deCrossIsBye($namaM));
            $showKp = ($kp !== '' && $kp !== '-' && !deCrossIsPlaceholder($namaP) && !deCrossIsBye($namaP));
        ?>
        <span class="text-red-400 font-bold">
            <?= htmlspecialchars($namaM) ?><?= $showKm ? ' <span class="text-red-300/80">('.htmlspecialchars($km).')</span>' : '' ?>
        </span>
        <?php if ($namaP !== '' && $namaP !== '-'): ?>
            <span class="text-slate-500 font-bold mx-1">vs</span>
            <span class="text-slate-300 font-bold">
                <?= htmlspecialchars($namaP) ?><?= $showKp ? ' <span class="text-slate-400">('.htmlspecialchars($kp).')</span>' : '' ?>
            </span>
        <?php endif; ?>
    </td>
    <td class="p-2 text-center">
        <?php
            if ($row_official_done) {
                $row_status_class = 'bg-emerald-950 text-emerald-400 border border-emerald-800';
                $row_status_label = 'Selesai';
            } elseif ($row_not_required) {
                $row_status_class = 'bg-red-950/90 text-red-200 border border-red-600 shadow-[0_0_14px_rgba(239,68,68,.18)]';
                $row_status_label = 'Tidak Perlu Main';
            } elseif ($row_locked) {
                $row_status_class = 'bg-amber-950 text-amber-300 border border-amber-700';
                $row_status_label = 'Terkunci';
            } elseif ($is_active) {
                $row_status_class = 'bg-blue-600 text-white animate-pulse border border-blue-400';
                $row_status_label = 'Main';
            } else {
                $row_status_class = 'bg-slate-800 text-slate-400 border border-slate-700';
                $row_status_label = 'Siap';
            }
        ?>
        <span class="px-2 py-0.5 rounded text-[9px] font-black uppercase <?= $row_status_class ?>"><?= $row_status_label ?></span>
    </td>
    <td class="p-2 text-center">
        <?php if ($row_not_required): ?>
            <span
                title="<?= htmlspecialchars((string)($row_gate['reason'] ?? 'G-15 tidak perlu dimainkan.'), ENT_QUOTES, 'UTF-8') ?>"
                class="inline-flex items-center justify-center gap-1 px-2.5 py-1 rounded bg-red-950/90 text-red-200 border border-red-600 text-[10px] font-black uppercase whitespace-nowrap">
                ⛔ Tidak Perlu Main
            </span>
        <?php elseif ($row_locked): ?>
            <button type="button" onclick='showGameLocked(<?= json_encode((string)($row_gate["reason"] ?? "Partai ini belum dapat dimainkan."), JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) ?>)' class="px-2.5 py-1 rounded bg-amber-950/70 hover:bg-amber-900 text-amber-300 border border-amber-800 text-[10px] font-bold cursor-pointer">🔒 Terkunci</button>
        <?php else: ?>
            <a href="input_penilaian.php?court_id=<?= $court_id_terpilih ?>&kelas_id=<?= $row['master_kelas_id'] ?>&peserta_id=<?= $row['id'] ?><?= htmlspecialchars($hari_query_suffix) ?>" class="px-2.5 py-1 rounded bg-slate-800 hover:bg-slate-700 text-slate-200 text-[10px] font-bold"><?= $row_official_done ? 'Lihat' : 'Pilih' ?></a>
        <?php endif; ?>
    </td>
</tr>
<?php endforeach; ?>
</tbody>
            </table>
        </div>
    </section>

    <main class="max-w-[1700px] mx-auto w-full flex-1">
        <?php if ($is_randori): ?>
        <div id="randori-cockpit" class="glass-panel border border-border_dark rounded-2xl p-5 shadow-2xl">
            <div class="randori-headbar flex flex-wrap justify-between items-center mb-4 pb-4 border-b border-border_dark/60 gap-3">
                <div class="min-w-0">
                    <h3 class="text-sm font-black text-white uppercase tracking-wider">KONTROL RANDORI (COURT <?= htmlspecialchars($court_code) ?>)</h3>
                    <div class="flex flex-wrap items-center gap-2 mt-1">
                        <p class="text-xs font-bold text-blue-400 truncate max-w-[560px]"><?= htmlspecialchars($kategori_aktif['nama'] ?? $item_aktif['nama_kategori'] ?? '') ?></p>
                        <?php if ($active_game_label !== ''): ?>
                            <span class="inline-flex items-center gap-1 rounded-lg border border-amber-500/50 bg-amber-500/10 px-2.5 py-1 text-[10px] font-black text-amber-300 uppercase tracking-widest shadow-sm">
                                <span class="text-amber-500">GAME</span><span class="text-slate-500">/</span><span><?= htmlspecialchars($active_game_label) ?></span>
                            </span>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-end gap-2">
                    <div class="randori-live-box" title="Tampilkan skor Randori secara realtime ke Layar TV">
                        <div class="leading-tight">
                            <div class="text-[9px] font-black text-blue-300 uppercase tracking-widest">LIVE SCORE TV</div>
                            <div class="text-[9px] font-semibold text-slate-500">Layar eksternal</div>
                        </div>
                        <label class="relative inline-flex items-center cursor-pointer">
                            <input type="checkbox" id="toggleLiveTv" class="sr-only peer" onchange="toggleLiveTvState(this)">
                            <div class="w-11 h-6 bg-slate-700 rounded-full peer peer-checked:after:translate-x-full peer peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-blue-600"></div>
                        </label>
                    </div>
                    <button type="button" onclick="openPanelWasitPanitera(false)" class="bg-indigo-600 hover:bg-indigo-500 text-white font-black text-[11px] py-2.5 px-3.5 rounded-xl shadow uppercase tracking-wider cursor-pointer" title="Lihat Panel Wasit aktif Court ini">
                        👨‍⚖️ PANEL WASIT
                    </button>
                    <button type="button" onclick="panggilKeMatras()" class="bg-blue-600 hover:bg-blue-500 text-white font-black text-[11px] py-2.5 px-3.5 rounded-xl shadow uppercase tracking-wider cursor-pointer">📢 PANGGIL KE MATRAS</button>
                </div>
            </div>

            <?php if (!empty($pemenang_randori_tersimpan)): ?>
                <div class="bg-gradient-to-r from-purple-950/80 via-slate-900 to-purple-950/80 border-2 border-purple-500 rounded-2xl p-4 mb-4 text-center shadow-2xl animate-fade-in">
                    <!-- ⭐ NINJA SYNC: Tereksekusi otomatis saat pengumuman ini muncul di layar ⭐ -->
        <?php 
            // Mencari variabel ID Kelas yang aktif. Menyesuaikan dengan variabel di sistem Anda.
            $sync_kelas_id = $rdData['master_kelas_id'] ?? ($kelas_id ?? 0); 
        ?>
        <?php if($sync_kelas_id > 0): ?>
            <iframe src="drawing_bagan.php?kelas_id=<?= $sync_kelas_id ?>" style="width:0; height:0; border:none; visibility:hidden; position:absolute;"></iframe>
        <?php endif; ?>
        <!-- ⭐ AKHIR NINJA SYNC ⭐ -->
                    <div class="text-[10px] font-black text-purple-300 uppercase tracking-widest mb-1">🎉 HASIL RANDORI TERSIMPAN & SIAP DITAYANGKAN</div>
                    <div class="text-xl font-black text-white uppercase tracking-wide mb-2">
                        PEMENANG: <span class="text-amber-400"><?= strtoupper($pemenang_randori_tersimpan) ?></span>
                        <span class="text-xs font-normal text-slate-300 ml-2">Skor <?= (int)$skor_randori_merah ?> - <?= (int)$skor_randori_putih ?></span>
                    </div>
                    <div class="flex flex-wrap justify-center gap-2">
                        <button type="button" onclick="publishPemenangKeTV('<?= $court_id_terpilih ?>', '<?= $peserta_id_terpilih ?>', '<?= $pemenang_randori_tersimpan ?>', 1)" class="bg-amber-500 hover:bg-amber-400 text-slate-950 font-black text-[10px] py-2.5 px-5 rounded-xl uppercase tracking-wider cursor-pointer shadow-lg">📢 PUBLISH PEMENANG KE LAYAR TV</button>
                        <button type="button" onclick="goToNextMatch()" class="bg-blue-600 hover:bg-blue-500 text-white font-black text-[10px] py-2.5 px-5 rounded-xl uppercase tracking-wider cursor-pointer shadow-lg">⏭️ LANJUT PARTAI BERIKUTNYA</button>
                    </div>
                </div>
            <?php endif; ?>

            <form id="form-penilaian-randori" onsubmit="simpanRandoriScore(event)">
                <input type="hidden" name="action" value="save_randori_score">
                <input type="hidden" name="court_id" value="<?= (int)$court_id_terpilih ?>">
                <input type="hidden" name="kelas_id" value="<?= (int)$kelas_id_terpilih ?>">
                <input type="hidden" name="peserta_id" value="<?= (int)$peserta_id_terpilih ?>">
                <input type="hidden" name="skor_merah" id="input_skor_merah" value="<?= (int)$skor_randori_merah ?>">
                <input type="hidden" name="skor_putih" id="input_skor_putih" value="<?= (int)$skor_randori_putih ?>">

                <div class="randori-match-grid">
                    <!-- PITA MERAH -->
                    <div class="randori-side-card bg-[#0b101b] border border-red-900/60 rounded-2xl flex flex-col items-center shadow-lg">
                        <div class="w-full flex items-center justify-between gap-3 mb-2">
                            <div class="bg-red-600 text-white font-black text-[10px] px-4 py-1.5 rounded-full uppercase tracking-wider">PITA MERAH</div>
                        </div>

                        <div class="randori-athlete-score-row">
                            <div class="randori-athlete-info">
                                <div class="flex shrink-0 justify-center items-center gap-1.5">
                                    <img src="<?= htmlspecialchars(!empty($foto_merah_1) ? $foto_merah_1 : $default_avatar) ?>" class="randori-athlete-photo object-cover rounded-xl border-2 border-red-500 shadow bg-slate-900" onerror="this.src=<?= $default_avatar_js_attr ?>">
                                    <?php if (!empty($foto_merah_2) && $is_beregu): ?>
                                        <img src="<?= htmlspecialchars($foto_merah_2) ?>" class="randori-athlete-photo object-cover rounded-xl border-2 border-red-500 shadow bg-slate-900" onerror="this.src=<?= $default_avatar_js_attr ?>">
                                    <?php endif; ?>
                                </div>
                                <div class="min-w-0 flex-1">
                                    <div class="text-[11px] font-black text-white uppercase leading-tight truncate" title="<?= htmlspecialchars($parsed_merah['nama']) ?>"><?= htmlspecialchars($parsed_merah['nama']) ?></div>
                                    <div class="text-[10px] font-bold text-red-300/80 uppercase truncate" title="<?= htmlspecialchars($parsed_merah['kontingen']) ?>"><?= htmlspecialchars($parsed_merah['kontingen']) ?></div>
                                </div>
                            </div>
                            <div class="randori-score-zone">
                                <div class="randori-score-label">SKOR</div>
                                <div id="display_skor_merah" class="randori-score-number font-black text-red-500 font-mono"><?= (int)$skor_randori_merah ?></div>
                            </div>
                        </div>

                        <div class="randori-warning-box w-full rounded-xl border border-amber-500/30 bg-amber-500/5" id="warning-panel-merah">
                            <div class="grid grid-cols-[1fr_auto] gap-2 items-center">
                                <button type="button" id="btn-warning-merah" onclick="tambahPeringatanRandori('merah','MUNDUR')" class="randori-control-btn bg-amber-700 hover:bg-amber-600 text-white font-black text-[10px] rounded-xl uppercase tracking-wider">
                                    ⚠ PERINGATAN <span id="warning-count-merah-total" class="ml-1"></span>
                                </button>
                                <button type="button" id="btn-undo-warning-merah" onclick="batalkanPeringatanTerakhirRandori('merah')" class="randori-control-btn text-[9px] font-black px-3 rounded-xl border border-slate-600 bg-slate-800 hover:bg-slate-700 text-slate-300 disabled:opacity-30 disabled:cursor-not-allowed">↶ UNDO</button>
                            </div>
                            <div id="warning-summary-merah" class="randori-warning-summary text-[9px] font-bold text-amber-200 text-center"></div>
                        </div>

                        <div class="grid grid-cols-3 gap-2 w-full mt-2">
                            <button type="button" onclick="tambahSkor('merah', 5, false)" class="randori-control-btn bg-blue-600 hover:bg-blue-500 text-white font-black text-[9px] rounded-xl uppercase tracking-wider">WAZA-ARI<br><span class="text-[10px]">+5</span></button>
                            <button type="button" onclick="tambahSkor('merah', 5, false)" class="randori-control-btn bg-purple-600 hover:bg-purple-500 text-white font-black text-[9px] rounded-xl uppercase tracking-wider">YUSEI KACHI<br><span class="text-[10px]">+5</span></button>
                            <button type="button" onclick="tambahSkor('merah', 10, false)" class="randori-control-btn bg-emerald-600 hover:bg-emerald-500 text-white font-black text-[9px] rounded-xl uppercase tracking-wider">IPPON<br><span class="text-[10px]">+10</span></button>
                        </div>
                        <div class="grid grid-cols-2 gap-2 w-full mt-2">
                            <button type="button" onclick="tambahSkor('merah', 5, true)" class="randori-control-btn bg-amber-600 hover:bg-amber-500 text-white font-black text-[9px] rounded-xl uppercase tracking-wider">BATSU LAWAN (+5)</button>
                            <button type="button" onclick="tambahSkor('merah', 10, true)" class="randori-control-btn bg-orange-600 hover:bg-orange-500 text-white font-black text-[9px] rounded-xl uppercase tracking-wider">BATSU LAWAN (+10)</button>
                        </div>
                        <div class="grid grid-cols-2 gap-2 w-full mt-2">
                            <button type="button" id="btn-undo-score-merah" onclick="undoSkorRandori('merah')" disabled class="randori-control-btn bg-slate-700 hover:bg-slate-600 text-white font-black text-[9px] rounded-xl border border-slate-600 uppercase tracking-wider disabled:opacity-30 disabled:cursor-not-allowed">↶ UNDO NILAI</button>
                            <button type="button" onclick="resetSkor('merah')" class="randori-control-btn bg-[#1a2332] hover:bg-slate-700 text-slate-300 font-bold text-[9px] rounded-xl border border-border_dark uppercase tracking-wider">RESET POIN MERAH</button>
                        </div>
                    </div>

                    <!-- TIMER TENGAH: ID & handler existing dipertahankan -->
                    <div class="randori-timer-column">
                        <div class="randori-timer-card">
                            <div>
                                <div class="text-[9px] font-extrabold text-red-400 uppercase tracking-widest mb-1">⏱️ TIMER</div>
                                <div id="timer-display" class="font-black text-red-500 tracking-wider font-mono"><?= $timer_m ?>:<?= $timer_s ?></div>
                                <div class="text-[9px] text-slate-500 font-bold mt-1 uppercase tracking-wider">Pertandingan</div>
                            </div>
                            <div class="randori-timer-actions">
                                <div class="timer-start-zone">
                                    <button type="button" id="btn-timer-start" onclick="toggleTimer()" class="bg-emerald-600 hover:bg-emerald-500 text-white font-black text-[10px] px-3 py-2.5 rounded-xl uppercase tracking-wider cursor-pointer shadow-lg">▶ START</button>
                                </div>
                                <div class="timer-reset-zone">
                                    <button type="button" id="btn-timer-reset" onclick="confirmResetTimer()" class="text-white font-black text-[10px] px-3 py-2.5 rounded-xl uppercase tracking-wider cursor-pointer shadow">↺ RESET TIMER</button>
                                </div>
                            </div>
                            <div class="hidden lg:block mt-3 pt-3 border-t border-border_dark text-[9px] leading-relaxed text-slate-500 font-semibold">
                                START saat partai dimulai.<br>PAUSE saat pertandingan berhenti sementara.
                            </div>
                        </div>
                    </div>

                    <!-- PITA PUTIH -->
                    <div class="randori-side-card bg-[#0b101b] border border-slate-700 rounded-2xl flex flex-col items-center shadow-lg">
                        <div class="w-full flex items-center justify-between gap-3 mb-2">
                            <div class="bg-white text-slate-950 font-black text-[10px] px-4 py-1.5 rounded-full uppercase tracking-wider">PITA PUTIH</div>
                        </div>

                        <div class="randori-athlete-score-row">
                            <div class="randori-athlete-info">
                                <div class="flex shrink-0 justify-center items-center gap-1.5">
                                    <img src="<?= htmlspecialchars(!empty($foto_putih_1) ? $foto_putih_1 : $default_avatar) ?>" class="randori-athlete-photo object-cover rounded-xl border-2 border-slate-300 shadow bg-slate-900" onerror="this.src=<?= $default_avatar_js_attr ?>">
                                    <?php if (!empty($foto_putih_2) && $is_beregu): ?>
                                        <img src="<?= htmlspecialchars($foto_putih_2) ?>" class="randori-athlete-photo object-cover rounded-xl border-2 border-slate-300 shadow bg-slate-900" onerror="this.src=<?= $default_avatar_js_attr ?>">
                                    <?php endif; ?>
                                </div>
                                <div class="min-w-0 flex-1">
                                    <div class="text-[11px] font-black text-white uppercase leading-tight truncate" title="<?= htmlspecialchars($parsed_putih['nama']) ?>"><?= htmlspecialchars($parsed_putih['nama']) ?></div>
                                    <div class="text-[10px] font-bold text-slate-400 uppercase truncate" title="<?= htmlspecialchars($parsed_putih['kontingen']) ?>"><?= htmlspecialchars($parsed_putih['kontingen']) ?></div>
                                </div>
                            </div>
                            <div class="randori-score-zone">
                                <div class="randori-score-label">SKOR</div>
                                <div id="display_skor_putih" class="randori-score-number font-black text-slate-100 font-mono"><?= (int)$skor_randori_putih ?></div>
                            </div>
                        </div>

                        <div class="randori-warning-box w-full rounded-xl border border-amber-500/30 bg-amber-500/5" id="warning-panel-putih">
                            <div class="grid grid-cols-[1fr_auto] gap-2 items-center">
                                <button type="button" id="btn-warning-putih" onclick="tambahPeringatanRandori('putih','MUNDUR')" class="randori-control-btn bg-amber-700 hover:bg-amber-600 text-white font-black text-[10px] rounded-xl uppercase tracking-wider">
                                    ⚠ PERINGATAN <span id="warning-count-putih-total" class="ml-1"></span>
                                </button>
                                <button type="button" id="btn-undo-warning-putih" onclick="batalkanPeringatanTerakhirRandori('putih')" class="randori-control-btn text-[9px] font-black px-3 rounded-xl border border-slate-600 bg-slate-800 hover:bg-slate-700 text-slate-300 disabled:opacity-30 disabled:cursor-not-allowed">↶ UNDO</button>
                            </div>
                            <div id="warning-summary-putih" class="randori-warning-summary text-[9px] font-bold text-amber-200 text-center"></div>
                        </div>

                        <div class="grid grid-cols-3 gap-2 w-full mt-2">
                            <button type="button" onclick="tambahSkor('putih', 5, false)" class="randori-control-btn bg-blue-600 hover:bg-blue-500 text-white font-black text-[9px] rounded-xl uppercase tracking-wider">WAZA-ARI<br><span class="text-[10px]">+5</span></button>
                            <button type="button" onclick="tambahSkor('putih', 5, false)" class="randori-control-btn bg-purple-600 hover:bg-purple-500 text-white font-black text-[9px] rounded-xl uppercase tracking-wider">YUSEI KACHI<br><span class="text-[10px]">+5</span></button>
                            <button type="button" onclick="tambahSkor('putih', 10, false)" class="randori-control-btn bg-emerald-600 hover:bg-emerald-500 text-white font-black text-[9px] rounded-xl uppercase tracking-wider">IPPON<br><span class="text-[10px]">+10</span></button>
                        </div>
                        <div class="grid grid-cols-2 gap-2 w-full mt-2">
                            <button type="button" onclick="tambahSkor('putih', 5, true)" class="randori-control-btn bg-amber-600 hover:bg-amber-500 text-white font-black text-[9px] rounded-xl uppercase tracking-wider">BATSU LAWAN (+5)</button>
                            <button type="button" onclick="tambahSkor('putih', 10, true)" class="randori-control-btn bg-orange-600 hover:bg-orange-500 text-white font-black text-[9px] rounded-xl uppercase tracking-wider">BATSU LAWAN (+10)</button>
                        </div>
                        <div class="grid grid-cols-2 gap-2 w-full mt-2">
                            <button type="button" id="btn-undo-score-putih" onclick="undoSkorRandori('putih')" disabled class="randori-control-btn bg-slate-700 hover:bg-slate-600 text-white font-black text-[9px] rounded-xl border border-slate-600 uppercase tracking-wider disabled:opacity-30 disabled:cursor-not-allowed">↶ UNDO NILAI</button>
                            <button type="button" onclick="resetSkor('putih')" class="randori-control-btn bg-[#1a2332] hover:bg-slate-700 text-slate-300 font-bold text-[9px] rounded-xl border border-border_dark uppercase tracking-wider">RESET POIN PUTIH</button>
                        </div>
                    </div>
                </div>

                <button id="btn-simpan-randori" type="submit" class="randori-save-btn w-full bg-emerald-600 hover:bg-emerald-500 text-white font-black text-xs py-3 rounded-xl shadow uppercase tracking-wider cursor-pointer">
                    SIMPAN HASIL PERTANDINGAN
                </button>
            </form>
        </div>

        <?php else: ?>
        <div id="embu-cockpit" class="grid grid-cols-1 xl:grid-cols-12 gap-4">
            <div class="xl:col-span-3 flex flex-col gap-3">
                <div id="panelIdentitasEmbu" class="embu-identity-card glass-panel border border-border_dark rounded-2xl shadow-2xl flex flex-col items-center text-center">
                    <div class="w-full mb-2 flex flex-wrap items-center justify-between gap-2">
                        <div class="text-[10px] font-black text-blue-400 uppercase tracking-widest text-left min-w-0 flex-1">
                            <?= htmlspecialchars(strtoupper($kategori_aktif['nama'] ?? 'EMBU')) ?>
                        </div>
                        <div class="flex items-center gap-2 shrink-0">
                            <?php if ($active_game_label !== ''): ?>
                                <div class="inline-flex items-center gap-1 rounded-lg border border-amber-500/50 bg-amber-500/10 px-2.5 py-1 text-[10px] font-black text-amber-300 uppercase tracking-widest shadow-sm">
                                    <span class="text-amber-500">GAME</span><span class="text-slate-500">/</span><span><?= htmlspecialchars($active_game_label) ?></span>
                                </div>
                            <?php endif; ?>

                            <div class="inline-flex items-center gap-2 rounded-lg border border-blue-500/30 bg-blue-500/10 px-2.5 py-1.5 shadow-sm" title="Tampilkan ke Layar Eksternal TV">
                                <span class="text-[9px] font-black text-blue-300 uppercase tracking-wider">LIVE TV</span>
                                <label class="relative inline-flex items-center cursor-pointer">
                                    <input type="checkbox" id="toggleLiveTv" class="sr-only peer" onchange="toggleLiveTvState(this)">
                                    <div class="w-9 h-5 bg-slate-700 rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:bg-blue-600"></div>
                                </label>
                            </div>
                        </div>
                    </div>

                    <div id="mediaIdentitasAtlet" class="embu-media relative w-full rounded-2xl border border-border_dark bg-[#090e18] overflow-hidden flex items-center justify-center">
                        <?php if (!empty($active_logo)): ?>
                            <img src="<?= htmlspecialchars($active_logo) ?>" class="absolute left-3 top-3 w-14 h-14 object-contain rounded-xl border border-slate-700 bg-slate-950/90 p-1.5 shadow-lg z-10" alt="Logo Kontingen">
                        <?php endif; ?>
                        <div class="flex justify-center items-center gap-3 flex-wrap">
                            <div class="flex flex-col items-center">
                                <img src="<?= htmlspecialchars(!empty($active_foto_1) ? $active_foto_1 : $default_avatar) ?>" class="embu-athlete-photo object-cover object-top rounded-xl border-2 <?= $corner_aktif === 'putih' ? 'border-slate-300' : 'border-red-500' ?> shadow bg-slate-900" onerror="this.src=<?= $default_avatar_js_attr ?>">
                                <span class="text-[9px] text-slate-400 font-bold mt-1">ATLET 1</span>
                            </div>
                            <?php if ($is_berpasangan || !empty($active_foto_2)): ?>
                            <div class="flex flex-col items-center">
                                <img src="<?= htmlspecialchars(!empty($active_foto_2) ? $active_foto_2 : $default_avatar) ?>" class="embu-athlete-photo object-cover object-top rounded-xl border-2 <?= $corner_aktif === 'putih' ? 'border-slate-300' : 'border-red-500' ?> shadow bg-slate-900" onerror="this.src=<?= $default_avatar_js_attr ?>">
                                <span class="text-[9px] text-slate-400 font-bold mt-1">ATLET 2</span>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="text-base font-black uppercase text-center w-full mt-1">
                        <div class="<?= $corner_aktif === 'putih' ? 'text-slate-300' : 'text-red-400' ?> text-[10px] font-extrabold mb-1">
                            PITA <?= strtoupper($corner_aktif) ?>
                        </div>
                        <div class="text-white text-lg"><?= htmlspecialchars($active_nama) ?></div>
                        <div class="text-sm font-bold text-slate-300 mt-1 uppercase"><?= htmlspecialchars($active_kontingen ?: '-') ?></div>
                    </div>

                    <button type="button" onclick="panggilKeMatras()" class="embu-primary-action w-full bg-blue-600 hover:bg-blue-500 text-white font-black text-[11px] px-4 rounded-xl shadow uppercase tracking-wider cursor-pointer mt-3">
                        📢 PANGGIL <?= strtoupper($corner_aktif) ?> KE MATRAS
                    </button>

                    <button type="button" onclick="openModalPresensi()" class="embu-primary-action w-full bg-emerald-600 hover:bg-emerald-500 text-white font-black text-[11px] px-4 rounded-xl shadow uppercase tracking-wider cursor-pointer mt-2 flex items-center justify-center gap-2">
                        <span>✅</span> PRESENSI
                        <span class="bg-emerald-800/70 border border-emerald-400/30 px-2 py-0.5 rounded-full text-[10px]"><?= count($presensi_atlet) ?> ATLET</span>
                    </button>
                </div>
                
                <?php if (!$is_randori): ?>
                <div class="embu-waza-actions grid grid-cols-2 gap-2">
                    <button type="button" onclick="openModalWaza('merah')" class="w-full bg-red-600 hover:bg-red-500 text-white font-bold py-2.5 px-3 rounded-xl text-xs uppercase tracking-wider flex items-center justify-center gap-1.5 shadow-lg cursor-pointer relative z-50">
                        <span>📋</span> Waza Merah
                    </button>
                    <button type="button" onclick="openModalWaza('putih')" class="w-full bg-slate-700 hover:bg-slate-600 text-white font-bold py-2.5 px-3 rounded-xl text-xs uppercase tracking-wider flex items-center justify-center gap-1.5 shadow-lg cursor-pointer relative z-50">
                        <span>📋</span> Waza Putih
                    </button>
                </div>
                <?php endif; ?>

            </div>

            <div class="embu-score-panel xl:col-span-9 glass-panel border border-border_dark rounded-2xl shadow-2xl flex flex-col justify-between">
                <div>
                    <div class="embu-timer-strip bg-[#090e18] border border-border_dark rounded-2xl shadow-inner">
                        <div class="embu-timer-box bg-[#131d2c] border-2 border-red-900/60 rounded-xl text-center shadow-lg">
                                <div class="text-[9px] font-extrabold text-red-400 uppercase tracking-widest mb-0.5">⏱️ TIMER TAMPIL EMBU</div>
                                <div id="timer-display" class="text-4xl font-black text-red-500 tracking-wider font-mono"><?= $timer_m ?>:<?= $timer_s ?></div>
                        </div>
                        <div class="embu-timer-actions">
                            <div class="timer-start-zone">
                                <button type="button" id="btn-timer-start" onclick="toggleTimer()" class="embu-timer-action bg-emerald-600 hover:bg-emerald-500 text-white font-black text-[10px] rounded-xl uppercase tracking-wider cursor-pointer shadow-lg">▶ START</button>
                            </div>
                            <div class="timer-reset-zone">
                                <button type="button" id="btn-timer-reset" onclick="confirmResetTimer()" class="embu-timer-action text-white font-black text-[10px] rounded-xl uppercase tracking-wider cursor-pointer shadow">↺ RESET TIMER</button>
                            </div>
                        </div>
                        <div class="embu-time-note text-slate-400 font-semibold">
                            Standar waktu: <?= $batas_bawah_embu_detik ?>s - <?= $batas_atas_embu_detik ?>s. Denda waktu: <?= $nominal_denda_waktu_embu ?> poin jika kurang/lebih.
                        </div>
                    </div>

                    <?php if ($is_head_to_head): ?>
                        <div class="embu-corner-tabs grid grid-cols-2">
                            <a href="input_penilaian.php?court_id=<?= $court_id_terpilih ?>&kelas_id=<?= $kelas_id_terpilih ?>&peserta_id=<?= $peserta_id_terpilih ?><?= htmlspecialchars($hari_query_suffix) ?>&corner=merah" class="embu-corner-tab px-4 rounded-xl text-[11px] font-black uppercase text-center border <?= $corner_aktif === 'merah' ? 'bg-red-600 border-red-500 text-white' : 'bg-[#090e18] border-border_dark text-red-400' ?>">
                                🔴 1. PITA MERAH
                            </a>
                            <a href="input_penilaian.php?court_id=<?= $court_id_terpilih ?>&kelas_id=<?= $kelas_id_terpilih ?>&peserta_id=<?= $peserta_id_terpilih ?><?= htmlspecialchars($hari_query_suffix) ?>&corner=putih" class="embu-corner-tab px-4 rounded-xl text-[11px] font-black uppercase text-center border <?= $corner_aktif === 'putih' ? 'bg-slate-200 border-white text-slate-900' : 'bg-[#090e18] border-border_dark text-slate-300' ?>">
                                ⚪ 2. PITA PUTIH
                            </a>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($pemenang_embu_tersimpan)): ?>
                        <div class="embu-result-box bg-gradient-to-r from-purple-950/80 via-slate-900 to-purple-950/80 border-2 border-purple-500 rounded-2xl text-center shadow-2xl animate-fade-in">
                            <div class="text-[10px] font-black text-purple-300 uppercase tracking-widest mb-1">🎉 HASIL EMBU TERSIMPAN & SIAP DITAYANGKAN</div>
                            <div class="text-2xl font-black text-white uppercase tracking-wide mb-3">
                                PEMENANG: <span class="text-amber-400"><?= strtoupper($pemenang_embu_tersimpan) ?></span> 
                                <span class="text-xs font-normal text-slate-300 block mt-1">(Nilai Merah: <?= number_format($data_hasil_embu['total_nilai_merah'] ?? 0, 2) ?> | Nilai Putih: <?= number_format($data_hasil_embu['total_nilai_putih'] ?? 0, 2) ?>)</span>
                            </div>
                            <div class="flex flex-wrap justify-center gap-3">
                                <button type="button" onclick="publishPemenangKeTV('<?= $court_id_terpilih ?>', '<?= $peserta_id_terpilih ?>', '<?= $pemenang_embu_tersimpan ?>', 0)" class="bg-amber-500 hover:bg-amber-400 text-slate-950 font-black text-xs py-3 px-6 rounded-xl uppercase tracking-wider cursor-pointer shadow-lg">📢 PUBLISH PEMENANG KE LAYAR TV</button>
                                <button type="button" onclick="goToNextMatch()" class="bg-blue-600 hover:bg-blue-500 text-white font-black text-xs py-3 px-6 rounded-xl uppercase tracking-wider cursor-pointer shadow-lg">⏭️ LANJUT PARTAI BERIKUTNYA</button>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php if ($is_sudah_disahkan): ?>
                        <div class="embu-approved-box bg-emerald-900/60 border border-emerald-500/50 rounded-xl flex items-center justify-center text-emerald-400 text-[10px] font-black uppercase tracking-wider">
                            ✅ NILAI SUDUT INI TELAH DISAHKAN & TERKUNCI DARI RESET OTOMATIS
                        </div>
                    <?php endif; ?>

                    <form id="form-penilaian-embu" onsubmit="simpanNilaiEmbu(event)">
                        <input type="hidden" name="action" value="save_embu_score">
                        <input type="hidden" name="court_id" value="<?= (int)$court_id_terpilih ?>">
                        <input type="hidden" name="kelas_id" value="<?= (int)$kelas_id_terpilih ?>">
                        <input type="hidden" name="peserta_id" value="<?= (int)$peserta_id_terpilih ?>">
                        <input type="hidden" name="sudut" id="form_sudut_input" value="<?= htmlspecialchars($corner_aktif) ?>">
                        <input type="hidden" name="kt_version" value="2">
                        <input type="hidden" name="denda_manual" id="denda_manual" value="<?= htmlspecialchars((string)$denda_manual_tersimpan) ?>">
                        <input type="hidden" name="denda_waktu" id="denda_waktu" value="<?= htmlspecialchars((string)$denda_waktu_tersimpan) ?>">
                        <input type="hidden" name="waktu_terpakai_detik" id="waktu_terpakai_detik" value="<?= $waktu_terpakai_tersimpan === null ? '' : (int)$waktu_terpakai_tersimpan ?>">

                        <div class="embu-judges-grid grid grid-cols-1 sm:grid-cols-5">
                            <?php for($j=1;$j<=$jumlah_wasit_aktif;$j++): 
                                $sv = $nilai_juri_tersimpan[$j] ?? ['nilai_komposisi' => '', 'nilai_teknik' => ''];
                                $namaJuriAktif = trim((string)($panel_wasit_aktif[$j]['nama'] ?? ''));
                            ?>
                                <div id="card-juri-<?= $j ?>" class="embu-judge-card card-juri-box bg-[#090e18] border border-border_dark flex flex-col items-center transition-colors duration-500">
                                    <div class="text-xs font-black text-blue-400 uppercase">JURI <?= $j ?></div>
                                    <div id="nama-juri-<?= $j ?>"
                                         class="nama-juri-box mb-2 min-h-[22px] w-full px-1 text-center text-[8px] font-extrabold uppercase leading-[1.15] <?= $namaJuriAktif !== '' ? 'text-slate-200' : 'text-amber-400' ?>"
                                         title="<?= htmlspecialchars($namaJuriAktif !== '' ? $namaJuriAktif : 'Belum ditugaskan', ENT_QUOTES, 'UTF-8') ?>">
                                        <?= htmlspecialchars($namaJuriAktif !== '' ? $namaJuriAktif : 'BELUM DITUGASKAN', ENT_QUOTES, 'UTF-8') ?>
                                    </div>
                                    <div class="w-full text-center">
                                        <div class="text-[9px] font-black text-slate-500 uppercase tracking-wider">K · Total 10 Komponen</div>
                                        <input name="komposisi[]" type="number" step="0.01" value="<?= htmlspecialchars($sv['nilai_komposisi']) ?>" placeholder="K" oninput="onManualInput()" class="embu-k-input nilai-komposisi w-full bg-transparent text-center font-bold text-white outline-none border-b border-border_dark/50 transition-colors" />
                                    </div>
                                    <div class="w-full text-center mt-2">
                                        <div class="text-[9px] font-black text-slate-500 uppercase tracking-wider">T · Teknik / 6 Waza</div>
                                        <input name="teknik[]" type="number" step="0.01" value="<?= htmlspecialchars($sv['nilai_teknik']) ?>" placeholder="T" oninput="onManualInput()" class="embu-t-input nilai-teknik w-full bg-transparent text-center font-bold text-slate-300 outline-none pt-1 transition-colors" />
                                    </div>
                                    <div id="subtotal-juri-<?= $j ?>" class="embu-subtotal subtotal-juri text-[9px] font-black text-emerald-400 uppercase tracking-wider">MENUNGGU</div>
                                </div>
                            <?php endfor; ?>
                        </div>

                        <div class="embu-summary-bar grid grid-cols-1 md:grid-cols-12 items-center bg-[#090e18] border border-border_dark rounded-2xl">
                            <div class="md:col-span-4">
                                <label class="block text-[9px] font-black text-red-400 uppercase">DENDA (-)</label>
                                <input name="denda" id="denda" type="number" step="0.01" min="0" value="<?= htmlspecialchars($denda_tersimpan) ?>" oninput="onDendaTotalInput()" class="embu-denda-input w-full bg-transparent font-black text-red-400 outline-none">
                                <div id="denda-breakdown" class="mt-1 text-[9px] text-slate-500"></div>
                            </div>
                            <div class="md:col-span-4">
                                <div class="text-[9px] font-black text-slate-400 uppercase">TOTAL NILAI</div>
                                <div id="total-preview" class="embu-total-preview font-black text-white">0.00</div>
                            </div>
                            <div class="md:col-span-4 flex justify-end">
                                <button id="btn-simpan-nilai" type="submit" disabled class="embu-sahkan w-full bg-[#1e293b] text-slate-500 font-black text-[11px] px-6 rounded-xl uppercase cursor-not-allowed">
                                    SAHKAN NILAI <?= strtoupper($corner_aktif) ?>
                                </button>
                            </div>
                        </div>

                        <div class="mt-3 rounded-xl border border-amber-900/40 bg-amber-950/10 p-3">
                            <label for="keterangan_denda" class="block text-[9px] font-black uppercase tracking-wider text-amber-300">
                                KETERANGAN DENDA
                            </label>
                            <textarea
                                name="keterangan_denda"
                                id="keterangan_denda"
                                rows="2"
                                maxlength="500"
                                oninput="scheduleKeteranganDendaSave()"
                                placeholder="Diisi manual oleh panitera bila diperlukan..."
                                class="mt-2 w-full resize-none rounded-xl border-2 border-amber-500/70 bg-[#090e18] px-4 py-3 text-[20px] font-bold leading-relaxed text-white outline-none focus:border-amber-400 focus:ring-2 focus:ring-amber-500/50"
                            ><?= htmlspecialchars($keterangan_denda_tersimpan, ENT_QUOTES, 'UTF-8') ?></textarea>
                            <div class="mt-1.5 text-[9px] leading-relaxed text-slate-500">
                                Opsional. Panitera dapat mengetik keterangan karena waktu, signal Wasit, atau alasan denda lainnya. Tidak tampil di Layar TV.
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </main>

    <!-- MODAL PANEL WASIT UNTUK PANITERA - READ ONLY -->
    <div id="modalPanelWasitPanitera" class="fixed inset-0 z-[10020] hidden items-center justify-center bg-black/85 backdrop-blur-sm">
        <div id="panelWasitPaniteraDialog" class="border border-indigo-500/30 bg-[#0d1522] shadow-2xl rounded-2xl">
            <div id="panelWasitPaniteraHeader" class="flex items-start justify-between gap-3 border-b border-slate-800 bg-[#0a111d] px-5 py-4">
                <div>
                    <div class="text-[10px] font-black uppercase tracking-[0.18em] text-indigo-300">Panel Wasit Aktif</div>
                    <h3 id="panelWasitPaniteraCourt" class="mt-1 text-lg font-black uppercase text-white">COURT - · MATRAS -</h3>
                    <div id="panelWasitPaniteraPartai" class="mt-1 text-[10px] font-bold uppercase tracking-wider text-slate-500">
                        Susunan yang berlaku untuk pertandingan aktif
                    </div>
                </div>
                <button type="button" onclick="closePanelWasitPanitera()" class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-slate-800 text-lg font-black text-slate-300 hover:bg-slate-700">×</button>
            </div>

            <div id="panelWasitPaniteraBody" class="p-5">
                <div id="panelWasitPaniteraLoading" class="rounded-xl border border-slate-800 bg-slate-950/50 px-4 py-6 text-center text-xs font-bold text-slate-400">
                    Memuat panel wasit aktif...
                </div>

                <div id="panelWasitPaniteraList" class="hidden space-y-2"></div>

                <div id="panelWasitPaniteraWarning" class="mt-3 hidden rounded-xl border border-amber-700/50 bg-amber-950/25 px-3 py-2.5 text-[10px] font-bold leading-relaxed text-amber-300">
                    ⚠ Panel belum lengkap. Panitera tetap dapat menutup jendela ini; penugasan Wasit hanya dapat diubah oleh Koordinator/Arbitrase.
                </div>

                <div id="panelWasitPaniteraGuide" class="mt-4 rounded-xl border border-slate-800 bg-slate-950/40 px-4 py-3">
                    <div class="text-[9px] font-black uppercase tracking-[0.16em] text-slate-500">Panduan Panitera</div>
                    <div class="guide-copy mt-1 text-xs font-semibold leading-relaxed text-slate-300">
                        Bacakan nama dan tingkatan Juri 1 sampai Juri 5 sesuai urutan di atas. Panel ini membaca penugasan AKTIF langsung dari Koordinator dan menyegarkan otomatis sekitar tiap 0,7 detik selama jendela terbuka. Jika Koordinator mengubah susunan sebelum penilaian dimulai, daftar ini akan berubah tanpa refresh halaman.
                    </div>
                </div>

                <div id="panelWasitPaniteraActions" class="mt-4 grid grid-cols-2 gap-2">
                    <button type="button" onclick="closePanelWasitPanitera()" class="rounded-xl border border-slate-700 bg-slate-800 px-4 py-3 text-xs font-black uppercase tracking-wider text-slate-300 hover:bg-slate-700">
                        Tutup
                    </button>
                    <button type="button" onclick="panelWasitSudahDibacakan()" class="rounded-xl bg-emerald-600 px-4 py-3 text-xs font-black uppercase tracking-wider text-white hover:bg-emerald-500">
                        ✓ Sudah Dibacakan
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- MODAL VAR RECORDER -->
    <div id="varModal" class="fixed inset-0 bg-black/85 z-50 hidden flex items-center justify-center p-4 backdrop-blur-md">
        <div class="glass-panel border border-border_dark rounded-2xl max-w-xl w-full p-6 space-y-4 shadow-2xl">
            <div class="flex justify-between items-center border-b border-border_dark pb-3">
                <h3 class="text-sm font-black text-white uppercase tracking-wider flex items-center gap-2">📹 Video Assistant Referee (VAR)</h3>
                <button onclick="closeVarModal()" class="text-gray-400 hover:text-white font-bold text-lg cursor-pointer">✕</button>
            </div>

            <div class="relative bg-black rounded-xl overflow-hidden aspect-video border border-border_dark flex items-center justify-center">
                <video id="varLiveVideo" autoplay playsinline muted class="w-full h-full object-cover"></video>
                <video id="varVideoPlayback" controls class="w-full h-full object-cover hidden"></video>
                <div id="varStatusBadge" class="absolute top-3 left-3 bg-red-600 text-white text-[10px] font-black px-2.5 py-1 rounded-full uppercase tracking-wider hidden animate-pulse">🔴 REC</div>
            </div>

            <div class="bg-[#090e18] border border-border_dark rounded-xl p-3 space-y-2">
                <label class="block text-[10px] font-black text-slate-400 uppercase tracking-wider">💾 PENGATURAN PENYIMPANAN REKAMAN</label>
                <select id="targetPenyimpanan" class="w-full bg-[#131d2c] text-white border border-border_dark rounded-xl px-3 py-2 text-xs font-bold outline-none cursor-pointer">
                    <option value="download">Unduh File Video Langsung ke Perangkat (Lokal)</option>
                </select>
            </div>

            <div class="flex flex-wrap gap-2 pt-2">
                <button type="button" id="btnMulaiRekam" onclick="mulaiRekamanVar()" class="flex-1 bg-red-600 hover:bg-red-500 text-white font-black text-xs py-3 rounded-xl uppercase tracking-wider cursor-pointer shadow">
                    🔴 Mulai Rekam
                </button>
                <button type="button" id="btnStopRekam" onclick="hentikanRekamanVar()" disabled class="flex-1 bg-slate-700 text-slate-400 font-black text-xs py-3 rounded-xl uppercase tracking-wider cursor-not-allowed shadow">
                    ⏹️ Berhenti & Proses
                </button>
            </div>

            <div class="flex justify-between items-center pt-2 border-t border-border_dark">
                <span id="varInfoStatus" class="text-xs font-bold text-slate-400">Status: Kamera Standby</span>
                <button type="button" id="btnSimpanFinal" onclick="simpanAtauUnduhRekaman()" disabled class="bg-gray-700 text-gray-400 text-xs font-bold px-4 py-2.5 rounded-xl cursor-not-allowed uppercase">Simpan / Unduh</button>
            </div>
        </div>
    </div>


    <!-- MODAL PRESENSI ATLET KELAS/KONTINGEN AKTIF -->
    <div id="modalPresensi" class="fixed inset-0 z-[9999] hidden items-center justify-center bg-black/80 backdrop-blur-sm p-4">
        <div class="w-full max-w-lg bg-[#111a2a] border border-emerald-500/30 rounded-2xl shadow-2xl overflow-hidden">
            <div class="flex items-start justify-between gap-4 px-5 py-4 border-b border-border_dark bg-[#0d1522]">
                <div>
                    <div class="text-[10px] font-black text-emerald-400 uppercase tracking-[0.18em] mb-1">Presensi Atlet</div>
                    <h3 class="text-base font-black text-white uppercase leading-snug"><?= htmlspecialchars($presensi_kategori ?: 'Kelas Pertandingan') ?></h3>
                    <div class="text-xs font-bold text-slate-400 uppercase mt-1"><?= htmlspecialchars($presensi_kontingen ?: '-') ?></div>
                </div>
                <button type="button" onclick="closeModalPresensi()" class="w-9 h-9 shrink-0 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-300 text-lg font-black">×</button>
            </div>

            <div class="p-5">
                <?php if ($is_beregu): ?>
                    <div id="presensiBereguCard" class="min-h-[220px] flex flex-col items-center justify-center text-center bg-[#0a111d] border border-border_dark rounded-2xl px-5 py-6">
                        <div id="presensiNomor" class="text-[10px] font-black text-emerald-300 uppercase tracking-[0.18em] mb-4">ATLET 1 / <?= max(1,count($presensi_atlet)) ?></div>
                        <div class="w-14 h-14 rounded-full bg-emerald-600/15 border border-emerald-500/30 flex items-center justify-center text-emerald-300 text-xl font-black mb-4" id="presensiUrutBesar">1</div>
                        <div id="presensiNamaBesar" class="text-xl font-black text-white uppercase leading-snug break-words">-</div>
                        <div id="presensiMetaBesar" class="text-[11px] font-bold text-slate-500 uppercase mt-2"></div>
                    </div>
                    <button type="button" id="btnPresensiNext" onclick="nextPresensiAtlet()" class="w-full mt-5 bg-emerald-600 hover:bg-emerald-500 text-white font-black text-xs py-3.5 rounded-xl uppercase tracking-wider">NEXT →</button>
                <?php else: ?>
                    <div class="flex items-center justify-between mb-3">
                        <div class="text-xs font-black text-slate-300 uppercase tracking-wider">Daftar Atlet yang Bermain</div>
                        <div class="text-[10px] font-black text-emerald-300 bg-emerald-500/10 border border-emerald-500/20 rounded-full px-3 py-1"><?= count($presensi_atlet) ?> ATLET</div>
                    </div>
                    <div class="max-h-[58vh] overflow-y-auto pr-1 space-y-2">
                        <?php if (!empty($presensi_atlet)): ?>
                            <?php foreach ($presensi_atlet as $idxPresensi => $pa): ?>
                                <div class="flex items-center gap-3 bg-[#0a111d] border border-border_dark rounded-xl p-3">
                                    <div class="w-8 h-8 shrink-0 rounded-full bg-emerald-600/20 border border-emerald-500/30 text-emerald-300 flex items-center justify-center text-xs font-black"><?= $idxPresensi + 1 ?></div>
                                    <div class="min-w-0 flex-1 text-left">
                                        <div class="text-sm font-black text-white uppercase leading-snug break-words"><?= htmlspecialchars((string)($pa['nama_lengkap'] ?? '-')) ?></div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="bg-amber-500/10 border border-amber-500/20 rounded-xl p-4 text-sm font-bold text-amber-300 text-center">Data atlet belum ditemukan.</div>
                        <?php endif; ?>
                    </div>
                    <button type="button" onclick="closeModalPresensi()" class="w-full mt-5 bg-slate-700 hover:bg-slate-600 text-white font-black text-xs py-3 rounded-xl uppercase tracking-wider">TUTUP</button>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div id="modalWaza" class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 backdrop-blur-sm hidden">
        <div class="bg-slate-900 border border-slate-700 w-full max-w-md rounded-2xl p-5 shadow-2xl relative">
            <div class="flex items-center justify-between pb-3 border-b border-slate-800 mb-3">
                <h3 id="modalWazaTitle" class="text-sm font-black text-amber-400 uppercase tracking-wide flex items-center gap-2">
                    <span>📋</span> Komposisi Waza
                </h3>
                <button type="button" onclick="closeModalWaza()" class="text-slate-400 hover:text-white text-lg font-bold cursor-pointer">&times;</button>
            </div>
            <div id="modalWazaContent" class="space-y-2 max-h-[60vh] overflow-y-auto pr-1"></div>
            <div class="mt-4 pt-3 border-t border-slate-800 flex justify-end">
                <button type="button" onclick="closeModalWaza()" class="bg-slate-800 hover:bg-slate-700 text-slate-300 px-4 py-2 rounded-xl text-xs font-bold uppercase cursor-pointer">Tutup</button>
            </div>
        </div>
    </div>

        <!-- PANEL PELANGGARAN — MUNCUL DI POJOK KANAN BAWAH, TIDAK MENGHALANGI TIMER -->
    <div id="modalPelanggaran" class="hidden fixed bottom-4 right-4 z-[9998] w-[360px] max-w-[calc(100vw-2rem)] animate-slide-in-right">
        <div class="bg-[#0b101b] rounded-2xl p-5 w-full border-2 border-red-500 shadow-2xl">
            <div class="flex items-start gap-3 mb-3 text-red-500">
                <svg class="w-8 h-8 flex-shrink-0 mt-0.5 animate-pulse" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path>
                </svg>
                <div class="flex-1">
                    <h2 class="font-black text-sm uppercase tracking-wide leading-tight">ADA PERINGATAN</h2>
                    <p class="text-[11px] text-red-300 font-semibold mt-1">KUMPULKAN WASIT</p>
                </div>
                <button type="button" onclick="tutupPanelPelanggaran()" class="text-slate-400 hover:text-white font-bold text-lg cursor-pointer leading-none">&times;</button>
            </div>
            
            <p class="text-xs text-slate-300 mb-3 font-medium leading-relaxed">
                Wasit mendeteksi adanya pelanggaran. Silakan diskusikan dan tentukan denda.
            </p>
            
            <div class="mb-3">
                <label class="block text-[10px] font-black text-slate-400 uppercase mb-2">Nilai Denda (Hanya diisi jika potong nilai):</label>
                <input type="number" id="inputNilaiDenda" value="0" step="0.5" min="0" class="w-full bg-[#131d2c] text-white px-4 py-3 border border-red-900/50 rounded-xl focus:ring-2 focus:ring-red-500 font-black text-2xl text-center outline-none">
            </div>

            <div class="flex gap-2">
                <button type="button" onclick="prosesKeputusan('potong')" class="flex-1 bg-red-600 hover:bg-red-500 text-white font-black text-[11px] py-3 rounded-xl uppercase tracking-wider shadow-lg cursor-pointer">POTONG NILAI</button>
                <button type="button" onclick="prosesKeputusan('tidak')" class="flex-1 bg-slate-700 hover:bg-slate-600 text-white font-black text-[11px] py-3 rounded-xl uppercase tracking-wider shadow-lg cursor-pointer">TIDAK DENDA</button>
            </div>
        </div>
    </div>

    <div id="modalPengesahan" class="fixed inset-0 bg-black/85 backdrop-blur-sm z-50 flex items-center justify-center p-4 hidden">
        <div class="glass-panel border border-border_dark rounded-2xl w-full max-w-4xl p-6 shadow-2xl space-y-5">
            <div class="flex justify-between items-center border-b border-border_dark pb-4">
                <div>
                    <h3 class="text-sm sm:text-base font-extrabold text-white uppercase flex items-center gap-2">
                        <span>📱</span> PANEL PENGESAHAN PERTANDINGAN
                    </h3>
                    <p class="text-xs text-slate-400 mt-0.5">Utama: scan QR panel dengan HP Panitera. Kamera perangkat ini tetap tersedia sebagai fallback.</p>
                </div>
                <button onclick="closeModalPengesahan()" class="text-gray-400 hover:text-white font-bold text-xl cursor-pointer">&times;</button>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <div class="bg-[#090e18] border border-border_dark rounded-xl p-4 flex flex-col items-center space-y-3">
                    <div id="remoteScannerPane" class="w-full flex flex-col items-center gap-3">
                        <h4 class="text-xs font-black text-cyan-400 uppercase tracking-wider w-full text-left">📱 SCAN MENGGUNAKAN HP PANITERA</h4>

                        <?php if ($pengesahan_mobile_enabled): ?>
                        <div class="w-full bg-slate-950 border border-cyan-900/60 rounded-xl p-3 text-center">
                            <div id="pengesahanRemoteQr" class="mx-auto bg-white rounded-xl p-2 inline-flex min-w-[220px] min-h-[220px] items-center justify-center"></div>
                            <div class="mt-2 text-[10px] leading-relaxed text-slate-300">
                                Scan QR ini dengan kamera HP. HP akan membuka scanner khusus
                                <span class="font-black text-white">Court <?= htmlspecialchars($court_code) ?> · <?= htmlspecialchars($active_game_label ?: ('Partai #' . (int)($item_aktif['urutan'] ?? 0))) ?></span>.
                            </div>
                        </div>
                        <div class="grid grid-cols-2 gap-2 w-full">
                            <button type="button" onclick="copyPengesahanMobileLink()" class="bg-blue-600 hover:bg-blue-500 text-white font-black text-[10px] py-2.5 rounded-xl uppercase tracking-wider cursor-pointer">🔗 Salin Link HP</button>
                            <button type="button" onclick="tampilkanScannerLokal()" class="bg-slate-700 hover:bg-slate-600 text-white font-black text-[10px] py-2.5 rounded-xl uppercase tracking-wider cursor-pointer">📷 Kamera Perangkat Ini</button>
                        </div>
                        <?php else: ?>
                        <div class="w-full rounded-xl border border-amber-700/50 bg-amber-950/30 p-4 text-xs text-amber-300">
                            QR Scanner HP belum aktif. Pastikan file <b>pengesahan_mobile_secret.php</b> sudah berada pada folder aplikasi.
                        </div>
                        <button type="button" onclick="tampilkanScannerLokal()" class="w-full bg-slate-700 hover:bg-slate-600 text-white font-black text-xs py-2.5 rounded-xl uppercase tracking-wider cursor-pointer">📷 Gunakan Kamera Perangkat Ini</button>
                        <?php endif; ?>
                    </div>

                    <div id="localScannerPane" class="hidden w-full flex flex-col items-center gap-3">
                        <div class="flex items-center justify-between w-full">
                            <h4 class="text-xs font-black text-amber-400 uppercase tracking-wider">📸 KAMERA PERANGKAT INI</h4>
                            <button type="button" onclick="kembaliKeQrHp()" class="text-[10px] font-black text-cyan-400 hover:text-cyan-300 uppercase">← QR HP</button>
                        </div>
                        <div id="reader" class="w-full rounded-xl overflow-hidden border border-border_dark bg-black min-h-[240px]"></div>
                        <div class="flex gap-2 w-full">
                            <button type="button" onclick="mulaiKameraScanner()" class="flex-1 bg-emerald-600 hover:bg-emerald-500 text-white font-black text-xs py-2.5 rounded-xl uppercase tracking-wider cursor-pointer shadow">▶️ Nyalakan Kamera</button>
                            <button type="button" onclick="matikanKameraScanner()" class="flex-1 bg-red-600 hover:bg-red-500 text-white font-black text-xs py-2.5 rounded-xl uppercase tracking-wider cursor-pointer shadow">⏹️ Matikan Kamera</button>
                        </div>
                    </div>
                </div>

                <div class="bg-[#090e18] border border-border_dark rounded-xl p-4 space-y-4 flex flex-col justify-between">
                    <div class="space-y-3 overflow-y-auto max-h-72 pr-1">
                        <div>
                            <h4 class="text-xs font-black text-red-400 uppercase tracking-wider mb-1.5">🔴 KONTINGEN PITA MERAH</h4>
                            <div id="listPihakMerah" class="space-y-1 text-xs">
                                <div class="text-slate-500 italic text-xs">Belum ada scan dari kubu merah.</div>
                            </div>
                        </div>
                        <div class="border-t border-border_dark pt-2">
                            <h4 class="text-xs font-black text-slate-200 uppercase tracking-wider mb-1.5">⚪ KONTINGEN PITA PUTIH</h4>
                            <div id="listPihakPutih" class="space-y-1 text-xs">
                                <div class="text-slate-500 italic text-xs">Belum ada scan dari kubu putih.</div>
                            </div>
                        </div>
                        <div class="border-t border-border_dark pt-2">
                            <h4 class="text-xs font-black text-purple-400 uppercase tracking-wider mb-1.5">⚖️ WASIT PEMIMPIN</h4>
                            <div id="listPihakWasit" class="space-y-1 text-xs">
                                <div class="text-slate-500 italic text-xs">Belum ada wasit yang scan.</div>
                            </div>
                        </div>
                    </div>
                    <div class="bg-blue-950/40 border border-blue-900/50 p-2.5 rounded-lg text-[10px] text-blue-300">
                        💡 Sistem otomatis mendeteksi apakah barcode berasal dari Kubu Merah, Putih, atau Wasit.
                    </div>
                </div>
            </div>

            <div class="flex justify-between items-center pt-4 border-t border-border_dark">
                <span id="statusScanInfo" class="text-xs font-bold text-slate-400">Status Kamera: Standby</span>
                <button onclick="closeModalPengesahan()" class="bg-slate-800 hover:bg-slate-700 text-slate-300 text-xs font-bold py-2.5 px-6 rounded-xl uppercase cursor-pointer">Selesai & Tutup</button>
            </div>
        </div>
    </div>

    <script>
        const wazaMerahData = <?= json_encode($waza_merah ?? []) ?>;
        const wazaPutihData = <?= json_encode($waza_putih ?? []) ?>;

        const presensiAtletData = <?= json_encode(array_map(static function($a){ return [
            'nama_lengkap'=>(string)($a['nama_lengkap'] ?? ''),
            'jenis_kelamin'=>(string)($a['jenis_kelamin'] ?? ''),
            'tingkatan_sabuk'=>(string)($a['tingkatan_sabuk'] ?? ''),
            'foto_atlet'=>(string)($a['foto_atlet'] ?? '')
        ]; }, $presensi_atlet), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
        const presensiIsBeregu = <?= $is_beregu ? 'true' : 'false' ?>;
        let presensiIndexAktif = 0;

        // Semua penulisan state PRESENSI ke server WAJIB berurutan.
        // Sebelumnya request ATLET 1/2/3 dan FINISH dapat selesai tidak berurutan saat
        // hosting lambat, sehingga state lama ('presensi') bisa menimpa state 'team'.
        let presensiServerQueue = Promise.resolve();

        function antrePresensiServer(task) {
            const run = () => Promise.resolve().then(task);
            presensiServerQueue = presensiServerQueue.then(run, run);
            return presensiServerQueue;
        }

        function normalisasiFotoPresensi(path) {
            path = String(path || '').trim().replace(/\\/g, '/');
            if (!path || path === '-') return '';
            if (/^(https?:\/\/|data:image\/|blob:|\/|\.\/|\.\.\/|uploads\/|assets\/)/i.test(path)) return path;
            return 'uploads/' + path.replace(/^\/+/, '');
        }

        async function syncPresensiKeTv(index) {
            if (!presensiIsBeregu || !presensiAtletData.length) return;
            const a = presensiAtletData[index];
            if (!a) return;
            const foto = normalisasiFotoPresensi(a.foto_atlet || '');

            // Tampilkan dulu secara instan pada Layar TV browser yang sama.
            notifyLiveTvPresentation({
                mode: 'presensi',
                nama_atlet: a.nama_lengkap || '',
                foto_atlet: foto,
                urutan_atlet: index + 1,
                total_atlet: presensiAtletData.length
            });

            const fd = new FormData();
            fd.append('action','set_presensi_tv');
            fd.append('court_id','<?= (int)$court_id_terpilih ?>');
            fd.append('peserta_id','<?= (int)$peserta_id_terpilih ?>');
            fd.append('nama_atlet', a.nama_lengkap || '');
            fd.append('foto_atlet', foto);
            fd.append('urutan_atlet', String(index + 1));
            fd.append('total_atlet', String(presensiAtletData.length));

            // Jangan kirim paralel. Queue ini juga menurunkan lonjakan EP/NPROC.
            return antrePresensiServer(async () => {
                try {
                    const res = await fetch('input_penilaian.php', {method:'POST', body:fd, cache:'no-store', credentials:'same-origin'});
                    const data = await res.json();
                    if (!data || data.status !== 'success') throw new Error((data && data.message) || 'Gagal menyimpan state presensi');
                    return true;
                } catch(e) {
                    console.warn('Sinkronisasi presensi TV gagal:', e);
                    return false;
                }
            });
        }

        function renderPresensiBeregu(index) {
            if (!presensiAtletData.length) return;
            presensiIndexAktif = Math.max(0, Math.min(index, presensiAtletData.length - 1));
            const a = presensiAtletData[presensiIndexAktif];
            const nomor = presensiIndexAktif + 1;
            const total = presensiAtletData.length;
            const meta = [a.jenis_kelamin || '', a.tingkatan_sabuk || ''].filter(Boolean).join(' • ');
            const noEl = document.getElementById('presensiNomor');
            const urutEl = document.getElementById('presensiUrutBesar');
            const namaEl = document.getElementById('presensiNamaBesar');
            const metaEl = document.getElementById('presensiMetaBesar');
            const btn = document.getElementById('btnPresensiNext');
            if (noEl) noEl.textContent = `ATLET ${nomor} / ${total}`;
            if (urutEl) urutEl.textContent = nomor;
            if (namaEl) namaEl.textContent = a.nama_lengkap || '-';
            if (metaEl) metaEl.textContent = meta;
            if (btn) btn.textContent = (nomor >= total) ? 'TUTUP' : 'NEXT →';
            syncPresensiKeTv(presensiIndexAktif);
        }

        function openModalPresensi() {
            const modal = document.getElementById('modalPresensi');
            if (!modal) return;
            modal.classList.remove('hidden');
            modal.classList.add('flex');
            const modalBody = document.getElementById('panelWasitPaniteraBody');
            if (modalBody) modalBody.scrollTop = 0;
            document.body.style.overflow = 'hidden';
            if (presensiIsBeregu && presensiAtletData.length) renderPresensiBeregu(0);
        }

        async function nextPresensiAtlet() {
            if (!presensiIsBeregu || !presensiAtletData.length) { closeModalPresensi(); return; }
            if (presensiIndexAktif >= presensiAtletData.length - 1) {
                await closeModalPresensi();
                return;
            }
            renderPresensiBeregu(presensiIndexAktif + 1);
        }

        async function closeModalPresensi() {
            const modal = document.getElementById('modalPresensi');
            if (!modal) return;
            modal.classList.add('hidden');
            modal.classList.remove('flex');
            document.body.style.overflow = '';
            if (presensiIsBeregu) {
                // Kembali ke tampilan seluruh regu seketika pada TV lokal.
                // TV menahan preview ini sampai FINISH benar-benar tersimpan di server.
                notifyLiveTvPresentation({ mode: 'team', nama_atlet:'', foto_atlet:'', urutan_atlet:0, total_atlet:0 });

                // Tunggu seluruh SET PRESENSI sebelumnya selesai. Dengan begitu request lama
                // tidak mungkin datang belakangan dan mengubah state TEAM menjadi PRESENSI lagi.
                try { await presensiServerQueue; } catch(e) {}

                const fd = new FormData();
                fd.append('action','finish_presensi_tv');
                fd.append('court_id','<?= (int)$court_id_terpilih ?>');
                fd.append('peserta_id','<?= (int)$peserta_id_terpilih ?>');
                try {
                    const res = await fetch('input_penilaian.php', {method:'POST', body:fd, cache:'no-store', credentials:'same-origin'});
                    const data = await res.json();
                    if (!data || data.status !== 'success') throw new Error((data && data.message) || 'Gagal menutup presensi');
                    sendLiveTvSignal({ type: 'TV_PRESENTATION_FINISHED' });
                } catch(e) {
                    console.warn('Finish presensi TV gagal:', e);
                    sendLiveTvSignal({ type: 'MAT_CALL_REVERT' });
                }
            }
        }

        function openModalWaza(sudut) {
            const isPutih = String(sudut).toLowerCase() === 'putih';
            const targetData = isPutih ? wazaPutihData : wazaMerahData;
            const cornerName = isPutih ? 'PUTIH' : 'MERAH';

            const titleEl = document.getElementById('modalWazaTitle');
            if (titleEl) titleEl.innerHTML = `<span>📋</span> Komposisi Waza (${cornerName})`;

            let htmlContent = '';
            if (targetData && Object.keys(targetData).length > 0) {
                for (let i = 1; i <= 6; i++) {
                    let wName = targetData[i] || targetData[String(i)] || `Susunan Waza Ke-${i} (Belum Diisi)`;
                    htmlContent += `
                        <div class="text-xs flex items-start gap-2 bg-slate-800/90 px-3 py-2.5 rounded-xl border border-slate-700/50 mb-2">
                            <span class="font-extrabold text-amber-400 shrink-0">Waza ${i}:</span>
                            <span class="text-slate-100 uppercase font-medium leading-relaxed">${wName}</span>
                        </div>`;
                }
            } else {
                htmlContent = `
                    <div class="text-center py-6 text-slate-400 text-xs italic bg-slate-800/40 rounded-xl border border-dashed border-slate-700">
                        ⚠️ Kontingen sudut <b>${cornerName}</b> belum menginput atau menyimpan komposisi Waza.
                    </div>`;
            }

            const contentEl = document.getElementById('modalWazaContent');
            if (contentEl) contentEl.innerHTML = htmlContent;

            const modalEl = document.getElementById('modalWaza');
            if (modalEl) modalEl.classList.remove('hidden');
        }

        function closeModalWaza() {
            const modalEl = document.getElementById('modalWaza');
            if (modalEl) modalEl.classList.add('hidden');
        }

        function tempatkanPanelPelanggaranDiMedia() {
            const modal = document.getElementById('modalPelanggaran');
            const target = document.getElementById('panelIdentitasEmbu');
            if (!modal || !target || modal.parentElement === target) return;

            // EMBU WARNING RESPONSIVE V6:
            // Peringatan memakai seluruh area panel identitas, bukan hanya kotak foto.
            // Dengan ruang lebih besar, seluruh tombol keputusan terlihat tanpa scroll.
            // Randori tidak terpengaruh karena target ini hanya ada pada cockpit Embu.
            target.appendChild(modal);
            modal.className = 'hidden embu-warning-responsive z-[80] flex bg-black/80 backdrop-blur-sm rounded-2xl';

            const box = modal.firstElementChild;
            if (box) {
                // Hilangkan scroll internal versi lama. Responsiveness dikendalikan CSS.
                box.classList.remove('p-5', 'p-3', 'max-h-full', 'overflow-y-auto');
            }
        }

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', tempatkanPanelPelanggaranDiMedia);
        } else {
            tempatkanPanelPelanggaranDiMedia();
        }

        window.isModalLocked = false;
        window.pollingSinyal = setInterval(cekSinyal, 2000);

        function cekSinyal() {
            if (window.isModalLocked) return;
            fetch('api_cek_signal.php?t=' + Date.now(), { cache: 'no-store' })
            .then(r => r.json())
            .then(data => {
                const modal = document.getElementById('modalPelanggaran');
                if (data.ada_pelanggaran && !window.isModalLocked) {
                    modal.classList.remove('hidden');
                }
            })
            .catch(e => console.log(e));
        }

                // Fungsi tutup panel (tanpa memproses keputusan)
        function tutupPanelPelanggaran() {
            const modal = document.getElementById('modalPelanggaran');
            if (modal) modal.classList.add('hidden');
            // JANGAN reset isModalLocked di sini — biarkan polling berikutnya memunculkan lagi
            // kecuali user benar-benar memilih POTONG / TIDAK DENDA
        }

        function prosesKeputusan(keputusan) {
            window.isModalLocked = true;
            const modal = document.getElementById('modalPelanggaran');
            if (modal) modal.classList.add('hidden');

            const inputModal = document.getElementById('inputNilaiDenda');
            const nilaiDenda = inputModal ? (parseFloat(inputModal.value) || 0) : 0;
            if (inputModal) inputModal.value = 0;

            if (keputusan === 'potong') {
                // Denda keputusan Wasit ditambahkan ke komponen manual.
                // Denda waktu dikelola terpisah agar tidak saling menimpa.
                dendaManualEmbu = Math.max(0, Number(dendaManualEmbu || 0) + Number(nilaiDenda || 0));
                updateDendaEmbuUI(true);
                if (typeof showToast === 'function') showToast(`Denda manual +${nilaiDenda} poin diterapkan.`, 'error');
            } else {
                if (typeof showToast === 'function') showToast('Peringatan diabaikan (Tidak Denda).', 'success');
            }

            fetch('api_pelanggaran.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'reset_signal' })
            });

            fetch('api_pelanggaran.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    court_id: <?= (int)($court_id_terpilih ?? 0) ?>,
                    peserta_id: <?= (int)$peserta_id_terpilih ?>,
                    jenis_pelanggaran: (keputusan === 'potong') ? 'POTONG NILAI (' + nilaiDenda + ')' : 'PERINGATAN TANPA POTONGAN',
                    keterangan: 'Hasil keputusan wasit'
                })
            });

            setTimeout(() => {
                window.isModalLocked = false;
            }, 15000);
        }

        let tvWindow = null;

        // Sinyal instan ke Layar TV pada browser/origin yang sama.
        // Polling database tetap menjadi fallback untuk perangkat TV yang berbeda.
        let tvSyncChannel = null;
        try {
            if ('BroadcastChannel' in window) tvSyncChannel = new BroadcastChannel('kempo_tv_sync_channel');
        } catch (e) { tvSyncChannel = null; }

        function sendLiveTvSignal(payload) {
            payload = Object.assign({
                court_id: <?= (int)$court_id_terpilih ?>,
                peserta_id: <?= (int)$peserta_id_terpilih ?>,
                ts: Date.now()
            }, payload || {});
            try { if (tvSyncChannel) tvSyncChannel.postMessage(payload); } catch (e) {}
            try { localStorage.setItem('kempo_tv_sync_court_' + payload.court_id, JSON.stringify(payload)); } catch (e) {}
            try {
                if (tvWindow && !tvWindow.closed) tvWindow.postMessage(payload, window.location.origin);
            } catch (e) {}
        }

        function notifyLiveTvMatCall() {
            sendLiveTvSignal({ type: 'MAT_CALL_UPDATED' });
        }

        function notifyLiveTvPresentation(presentation) {
            sendLiveTvSignal({
                type: 'TV_PRESENTATION_PREVIEW',
                presentation: presentation || { mode: 'team' }
            });
        }


        function notifyLiveTvFinalScore(data) {
            if (!data || data.status !== 'success') return;
            sendLiveTvSignal({
                type: 'TV_SCORE_FINAL',
                sudut: data.sudut || 'merah',
                score: {
                    detail: Array.isArray(data.detail) ? data.detail : [],
                    nilai_murni: Number(data.nilai_murni || 0),
                    denda: Number(data.denda || 0),
                    total: Number(data.total || 0),
                    disahkan: true
                },
                total_nilai_merah: Number(data.total_nilai_merah || 0),
                total_nilai_putih: Number(data.total_nilai_putih || 0),
                pemenang: data.pemenang || null,
                active_corner: data.active_corner || data.sudut || 'merah'
            });
        }
        let isUserTyping = false;
        let typingTimer = null;
        let isRandoriMode = <?= $is_randori ? 'true' : 'false' ?>;

        const courtQueue = [
            <?php foreach ($penugasan_paniteras_tampil as $p_row): ?>
            { id: <?= (int)$p_row['id'] ?>, kelas_id: <?= (int)$p_row['master_kelas_id'] ?>, status: '<?= $p_row['assignment_status'] ?>', ready: <?= (!isset($game_gate_map[(int)$p_row['id']]) || !empty($game_gate_map[(int)$p_row['id']]['ready'])) ? 'true' : 'false' ?>, not_required: <?= !empty($game_gate_map[(int)$p_row['id']]['not_required']) ? 'true' : 'false' ?>, reason: <?= json_encode((string)($game_gate_map[(int)$p_row['id']]['reason'] ?? ''), JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) ?> },
            <?php endforeach; ?>
        ];

        const currentGameGate = <?= json_encode($current_game_gate, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) ?>;

        function showGameLocked(message) {
            const msg = message || 'Partai ini belum dapat dimainkan karena game sumbernya belum selesai.';
            if (typeof Swal !== 'undefined') {
                Swal.fire({ icon: 'warning', title: 'GAME MASIH TERKUNCI', text: msg, confirmButtonText: 'OK' });
            } else {
                alert(msg);
            }
        }

        function ensureCurrentGameReady() {
            if (currentGameGate && currentGameGate.ready === false) {
                showGameLocked(currentGameGate.reason);
                return false;
            }
            return true;
        }

        // Sinkronisasi skor ke halaman Drawing & Bagan yang sedang terbuka.
        // BroadcastChannel memberi refresh instan pada tab di browser yang sama;
        // drawing_bagan.php juga memiliki polling DB sebagai fallback lintas perangkat.
        function notifyDrawingScoreUpdated(kelasId = null) {
            const targetKelasId = Number(kelasId || <?= (int)$kelas_id_terpilih ?>);
            try {
                if ('BroadcastChannel' in window) {
                    const scoreChannel = new BroadcastChannel('kempo_drawing_sync_channel');
                    scoreChannel.postMessage({
                        type: 'SCORE_UPDATED',
                        kelas_id: targetKelasId,
                        ts: Date.now()
                    });
                    scoreChannel.close();
                }
            } catch (err) {
                console.warn('Notifikasi refresh bagan gagal:', err);
            }
        }
// Pindah/reload setelah skor tersimpan.
// Sinkronisasi jalur pertandingan dilakukan oleh drawing_bagan.php sebagai sumber kebenaran bagan.
// Jangan GET manajemen_jadwal.php dari sini: regenerasi generik dapat menimpa mapping
// Double Elimination yang sudah benar (contoh G-9 = Kalah G-7 vs Pemenang G-5).
async function triggerSyncAndRedirect(targetUrl = null) {
    if (targetUrl) {
        window.location.href = targetUrl;
    } else {
        window.location.reload();
    }
}
        let timerDetik = <?= (int)($waktu_terpakai_tersimpan ?? 0) ?>;
        let timerInterval = null;
        let isTimerRunning = false;
        let dendaManualEmbu = <?= (float)($denda_manual_tersimpan ?? 0) ?>;
        let dendaWaktuEmbu = <?= (float)($denda_waktu_tersimpan ?? 0) ?>;

        const batasBawahEmbu = <?= (int)($batas_bawah_embu_detik ?? 90) ?>; 
        const batasAtasEmbu = <?= (int)($batas_atas_embu_detik ?? 120) ?>; 
        const dendaPelanggaranWaktu = <?= (float)($nominal_denda_waktu_embu ?? 5.0) ?>;

        function updateDendaEmbuUI(saveTemp = true) {
            const total = Math.max(0, Number(dendaManualEmbu || 0) + Number(dendaWaktuEmbu || 0));
            const input = document.getElementById('denda');
            const manualEl = document.getElementById('denda_manual');
            const waktuEl = document.getElementById('denda_waktu');
            const detikEl = document.getElementById('waktu_terpakai_detik');
            const breakdown = document.getElementById('denda-breakdown');

            if (input) input.value = total.toFixed(2);
            if (manualEl) manualEl.value = Number(dendaManualEmbu || 0).toFixed(2);
            if (waktuEl) waktuEl.value = Number(dendaWaktuEmbu || 0).toFixed(2);
            if (detikEl) detikEl.value = String(Math.max(0, Number(timerDetik || 0)));
            if (breakdown) {
                breakdown.textContent = `Manual ${Number(dendaManualEmbu || 0).toFixed(2)} + Waktu ${Number(dendaWaktuEmbu || 0).toFixed(2)}`;
            }
            if (typeof hitungNilaiEmbu === 'function') hitungNilaiEmbu(saveTemp);
        }

        function onDendaTotalInput() {
            const input = document.getElementById('denda');
            const totalTyped = Math.max(0, parseFloat(input?.value || 0) || 0);
            dendaManualEmbu = Math.max(0, totalTyped - Number(dendaWaktuEmbu || 0));
            updateDendaEmbuUI(true);
        }

        function updateTimerDisplay() {
            const m = String(Math.floor(timerDetik / 60)).padStart(2, '0');
            const s = String(timerDetik % 60).padStart(2, '0');
            const disp = document.getElementById('timer-display');
            if (disp) disp.textContent = `${m}:${s}`;
            const detikEl = document.getElementById('waktu_terpakai_detik');
            if (detikEl) detikEl.value = String(Math.max(0, Number(timerDetik || 0)));
        }

        function toggleTimer() {
            const btn = document.getElementById('btn-timer-start');
            if (isTimerRunning) {
                clearInterval(timerInterval);
                isTimerRunning = false;
                if (btn) btn.textContent = '▶ START';

                if (!isRandoriMode) evaluasiWaktuEmbu(timerDetik);
            } else {
                isTimerRunning = true;
                if (btn) btn.textContent = '⏸ PAUSE';
                timerInterval = setInterval(() => {
                    timerDetik++;
                    updateTimerDisplay();
                }, 1000);
            }
        }

        function evaluasiWaktuEmbu(waktuTerpakai) {
            const menit = Math.floor(waktuTerpakai / 60);
            const detik = waktuTerpakai % 60;
            const teksWaktu = `${menit}m ${detik}s`;

            // Denda waktu adalah SATU penalti tetap, bukan ditambah setiap kali tombol PAUSE ditekan.
            // Jika timer dilanjutkan hingga masuk rentang aman, penalti waktu otomatis kembali 0.
            const diLuarBatas = waktuTerpakai < batasBawahEmbu || waktuTerpakai > batasAtasEmbu;
            dendaWaktuEmbu = diLuarBatas ? dendaPelanggaranWaktu : 0;

            if (waktuTerpakai < batasBawahEmbu) {
                if (typeof showToast === 'function') showToast(`Waktu Tampil (${teksWaktu}) KURANG dari standar. Denda waktu ${dendaPelanggaranWaktu} poin.`, 'error');
            } else if (waktuTerpakai > batasAtasEmbu) {
                if (typeof showToast === 'function') showToast(`Waktu Tampil (${teksWaktu}) LEBIH dari batas maksimal. Denda waktu ${dendaPelanggaranWaktu} poin.`, 'error');
            } else {
                if (typeof showToast === 'function') showToast(`Waktu Tampil (${teksWaktu}) AMAN. Denda waktu = 0.`, 'success');
            }
            updateDendaEmbuUI(true);
        }

        function resetTimer() {
            clearInterval(timerInterval);
            isTimerRunning = false;
            timerDetik = 0;
            dendaWaktuEmbu = 0;
            updateTimerDisplay();
            updateDendaEmbuUI(true);
            const btn = document.getElementById('btn-timer-start');
            if (btn) btn.textContent = '▶ START';
        }

        // TIMER SAFETY V9:
        // RESET dipisahkan secara visual dari START/PAUSE dan membutuhkan konfirmasi.
        // Tujuannya mencegah panitia mereset waktu karena salah pencet.
        async function confirmResetTimer() {
            const waktuSekarang = Math.max(0, Number(timerDetik || 0));
            const mm = String(Math.floor(waktuSekarang / 60)).padStart(2, '0');
            const ss = String(waktuSekarang % 60).padStart(2, '0');

            if (typeof Swal !== 'undefined' && Swal && typeof Swal.fire === 'function') {
                const hasil = await Swal.fire({
                    title: 'RESET TIMER?',
                    html: `Waktu saat ini <b>${mm}:${ss}</b>.<br>Timer akan kembali ke <b>00:00</b>.`,
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonText: 'YA, RESET TIMER',
                    cancelButtonText: 'BATAL',
                    confirmButtonColor: '#b91c1c',
                    cancelButtonColor: '#475569',
                    reverseButtons: true,
                    focusCancel: true,
                    allowOutsideClick: false
                });
                if (!hasil.isConfirmed) return;
                resetTimer();
                return;
            }

            if (window.confirm(`RESET TIMER ${mm}:${ss} menjadi 00:00?`)) {
                resetTimer();
            }
        }

        // Tampilkan breakdown awal tanpa membuat request autosave saat halaman baru dimuat.
        updateTimerDisplay();
        updateDendaEmbuUI(false);

        // ============================================================================
        // ISTIRAHAT REALTIME V2 - ALARM OPERASIONAL LAPANGAN
        // ----------------------------------------------------------------------------
        // - TIDAK memakai jam istirahat dari Manajemen Jadwal.
        // - Patokan tunggal: jam lokal laptop/perangkat Panitera.
        // - Mulai memberi heads-up 30 menit sebelum 12:00.
        // - Pukul 11:50 s.d. 11:59 menjadi peringatan kuat.
        // - Pukul 12:00 s.d. 13:00 menampilkan WAKTU ISTIRAHAT.
        // - Bila ada partai berstatus ACTIVE, Panitera diarahkan menyelesaikannya
        //   terlebih dahulu lalu tidak memanggil partai berikutnya.
        // - Estimasi "berapa partai lagi" memakai durasi_menit pada baris rundown.
        // - Seluruh perhitungan client-side: TANPA fetch/AJAX/query/polling tambahan.
        // ============================================================================
        const realtimeBreakConfig = Object.freeze({
            targetHour: 12,
            targetMinute: 0,
            preWarnMinutes: 30,
            urgentMinutes: 10,
            postWarnMinutes: 60
        });

        function formatClock2(n) {
            return String(n).padStart(2, '0');
        }

        function formatDeviceClock(now) {
            return `${formatClock2(now.getHours())}:${formatClock2(now.getMinutes())}:${formatClock2(now.getSeconds())}`;
        }

        function getAssignmentRowsForBreakEstimate() {
            const box = document.getElementById('assignment-scroll');
            if (!box) return [];
            return Array.from(box.querySelectorAll('tbody tr.assignment-group-row'));
        }

        function estimateMatchesUntilNoon(minutesToNoon) {
            if (minutesToNoon <= 0) return { count: 0, usedMinutes: 0, nextDuration: 0 };

            const rows = getAssignmentRowsForBreakEstimate();
            let count = 0;
            let usedMinutes = 0;
            let nextDuration = 0;
            let started = false;

            // Jika ada partai yang benar-benar ACTIVE, mulai estimasi dari sana.
            // Jika tidak ada, mulai dari partai pertama yang belum done/skipped.
            const activeIndex = rows.findIndex(row =>
                String(row.dataset.assignmentStatus || '').toLowerCase() === 'active'
            );

            const firstPendingIndex = rows.findIndex(row => {
                const st = String(row.dataset.assignmentStatus || '').toLowerCase();
                return st !== 'done' && st !== 'skipped';
            });

            const startIndex = activeIndex >= 0 ? activeIndex : firstPendingIndex;
            if (startIndex < 0) return { count: 0, usedMinutes: 0, nextDuration: 0 };

            for (let i = startIndex; i < rows.length; i++) {
                const row = rows[i];
                const st = String(row.dataset.assignmentStatus || '').toLowerCase();
                if (st === 'done' || st === 'skipped') continue;

                const dur = Math.max(1, Number(row.dataset.durationMinutes || 2));
                if (!started) {
                    nextDuration = dur;
                    started = true;
                }

                if (usedMinutes + dur > minutesToNoon) break;
                usedMinutes += dur;
                count++;
            }

            return { count, usedMinutes, nextDuration };
        }

        function applyBreakAlertTheme(alertBox, mode) {
            if (!alertBox) return;

            const base = 'mb-3 rounded-2xl border px-4 py-3 shadow-lg';
            if (mode === 'break') {
                alertBox.className = `${base} border-red-500/70 bg-red-950/70 text-red-100`;
            } else if (mode === 'urgent') {
                alertBox.className = `${base} border-amber-400/70 bg-amber-950/70 text-amber-100`;
            } else {
                alertBox.className = `${base} border-cyan-500/60 bg-cyan-950/60 text-cyan-100`;
            }
        }

        function updateRealtimeBreakAlert() {
            const now = new Date();
            const clockText = formatDeviceClock(now);

            const badge = document.getElementById('device-time-badge');
            const alertBox = document.getElementById('realtime-break-alert');
            const title = document.getElementById('realtime-break-title');
            const message = document.getElementById('realtime-break-message');
            const bigClock = document.getElementById('realtime-break-clock');

            if (badge) badge.textContent = `JAM PERANGKAT ${clockText}`;
            if (bigClock) bigClock.textContent = clockText;
            if (!alertBox || !title || !message) return;

            const noon = new Date(now);
            noon.setHours(realtimeBreakConfig.targetHour, realtimeBreakConfig.targetMinute, 0, 0);

            const diffMs = noon.getTime() - now.getTime();
            const diffMinutesExact = diffMs / 60000;
            const minutesBefore = Math.max(0, Math.ceil(diffMinutesExact));
            const minutesAfter = Math.max(0, Math.floor(-diffMinutesExact));

            const inPreWindow = diffMinutesExact > 0 && diffMinutesExact <= realtimeBreakConfig.preWarnMinutes;
            const inPostWindow = diffMinutesExact <= 0 && minutesAfter <= realtimeBreakConfig.postWarnMinutes;

            if (!inPreWindow && !inPostWindow) {
                alertBox.classList.add('hidden');
                return;
            }

            alertBox.classList.remove('hidden');

            const rows = getAssignmentRowsForBreakEstimate();
            const activeRow = rows.find(row =>
                String(row.dataset.assignmentStatus || '').toLowerCase() === 'active'
            );
            const activeDuration = activeRow
                ? Math.max(1, Number(activeRow.dataset.durationMinutes || 2))
                : 0;

            if (inPreWindow) {
                const est = estimateMatchesUntilNoon(minutesBefore);
                const urgent = minutesBefore <= realtimeBreakConfig.urgentMinutes;
                applyBreakAlertTheme(alertBox, urgent ? 'urgent' : 'pre');

                if (urgent) {
                    title.textContent = '⚠️ ISTIRAHAT SEBENTAR LAGI';
                } else {
                    title.textContent = '⏰ MENDEKATI WAKTU ISTIRAHAT';
                }

                let parts = [`Pukul 12.00 tinggal sekitar ${minutesBefore} menit.`];

                if (activeRow) {
                    if (activeDuration >= minutesBefore) {
                        parts.push(`Partai yang sedang aktif berdurasi ±${activeDuration} menit dan berpotensi melewati pukul 12.00.`);
                        parts.push('Selesaikan partai aktif, lalu ISTIRAHAT sebelum memanggil partai berikutnya.');
                    } else if (urgent) {
                        parts.push('Selesaikan partai aktif dan pertimbangkan jangan memanggil partai baru sebelum ISTIRAHAT.');
                    }
                } else if (urgent) {
                    parts.push('Jika belum ada partai aktif, sebaiknya jangan memanggil partai baru menjelang ISTIRAHAT.');
                }

                if (est.count > 0) {
                    parts.push(`Perkiraan kasar berdasarkan durasi rundown: sekitar ${est.count} partai masih dapat selesai sebelum 12.00.`);
                } else if (!activeRow) {
                    parts.push('Waktu tersisa sudah sempit; prioritaskan ISTIRAHAT daripada memulai partai baru.');
                }

                message.textContent = parts.join(' ');
                return;
            }

            // Pukul 12:00 s.d. 13:00
            applyBreakAlertTheme(alertBox, 'break');
            title.textContent = '☕ WAKTU ISTIRAHAT';

            if (activeRow) {
                message.textContent = `Jam perangkat sudah ${clockText}. Selesaikan partai yang sedang aktif, kemudian ISTIRAHAT. Jangan panggil partai berikutnya sampai jeda selesai.`;
            } else {
                message.textContent = `Jam perangkat sudah ${clockText}. Saatnya ISTIRAHAT. Tunda pemanggilan partai berikutnya sampai jeda selesai.`;
            }
        }

        updateRealtimeBreakAlert();
        setInterval(updateRealtimeBreakAlert, 1000);

        // C1.1 — AUTO FOCUS PARTAI AKTIF
        // Setelah pindah/reload ke partai berikutnya:
        // 1) halaman kembali ke posisi paling atas;
        // 2) baris partai yang dipilih otomatis diletakkan di bagian atas daftar rundown.
        // Murni client-side: tidak menambah request, query, polling, atau beban server.
        function focusCurrentMatchAtTop() {
            try {
                window.scrollTo({ top: 0, left: 0, behavior: 'auto' });
            } catch (e) {
                window.scrollTo(0, 0);
            }

            const box = document.getElementById('assignment-scroll');
            if (!box) return;

            const row = box.querySelector('tr[data-assignment-selected="1"]')
                || box.querySelector('tr[data-assignment-active="1"]');
            if (!row) {
                box.scrollTop = 0;
                return;
            }

            const head = box.querySelector('thead');
            const headHeight = head ? head.getBoundingClientRect().height : 0;
            const targetTop = Math.max(0, row.offsetTop - headHeight);
            box.scrollTop = targetTop;
        }

        function scheduleCurrentMatchFocus() {
            requestAnimationFrame(() => {
                requestAnimationFrame(focusCurrentMatchAtTop);
            });
        }

        window.addEventListener('pageshow', scheduleCurrentMatchFocus);
        document.addEventListener('DOMContentLoaded', scheduleCurrentMatchFocus);

        const hariFilterAktif = <?= (int)$hari_filter ?>;

        function appendHariFilter(url, hari = hariFilterAktif) {
            const h = Math.max(0, Number(hari || 0));
            if (h <= 0) return url;
            return url + (url.includes('?') ? '&' : '?') + 'hari=' + encodeURIComponent(h);
        }

        function gantiCourt(select) {
            window.location.href = appendHariFilter(`input_penilaian.php?court_id=${select.value}`);
        }
        function gantiHari(select) {
            const courtId = <?= (int)$court_id_terpilih ?>;
            const kelasId = <?= (int)$kelas_id_terpilih ?>;
            const h = Math.max(0, Number(select.value || 0));
            let url = `input_penilaian.php?court_id=${courtId}`;
            if (kelasId > 0) url += `&kelas_id=${kelasId}`;
            if (h > 0) url += `&hari=${h}`;
            window.location.href = url;
        }

        async function resetHariKedua() {
            const pesan = 'SEMUA nilai, hasil, pemenang, warning, pengesahan, log skor, dan medali yang berasal dari HARI KE-2 akan dihapus. Jadwal/drawing, Hari ke-1, serta susunan W1-W5 tetap dipertahankan.';
            let konfirmasi = '';

            if (window.Swal) {
                const result = await Swal.fire({
                    icon: 'warning',
                    title: 'RESET HARI KE-2?',
                    html: `<div style="font-size:13px;line-height:1.55">${pesan}<br><br>Ketik <b>RESET HARI 2</b> untuk melanjutkan.</div>`,
                    input: 'text',
                    inputPlaceholder: 'RESET HARI 2',
                    showCancelButton: true,
                    confirmButtonText: 'RESET HARI KE-2',
                    cancelButtonText: 'BATAL',
                    confirmButtonColor: '#be123c',
                    allowOutsideClick: false,
                    preConfirm: (value) => {
                        const v = String(value || '').trim().toUpperCase();
                        if (v !== 'RESET HARI 2') {
                            Swal.showValidationMessage('Ketik persis: RESET HARI 2');
                            return false;
                        }
                        return v;
                    }
                });
                if (!result.isConfirmed) return;
                konfirmasi = result.value || '';
            } else {
                konfirmasi = window.prompt(pesan + '\n\nKetik: RESET HARI 2') || '';
                if (konfirmasi.trim().toUpperCase() !== 'RESET HARI 2') return;
            }

            const fd = new FormData();
            fd.append('action', 'reset_hari_2');
            fd.append('konfirmasi', konfirmasi);

            try {
                if (window.Swal) {
                    Swal.fire({
                        title: 'Mereset Hari ke-2...',
                        text: 'Jangan tutup halaman sampai proses selesai.',
                        allowOutsideClick: false,
                        showConfirmButton: false,
                        didOpen: () => Swal.showLoading()
                    });
                }

                const res = await fetch('input_penilaian.php', {
                    method: 'POST',
                    body: fd,
                    cache: 'no-store',
                    credentials: 'same-origin'
                });
                const data = await res.json();
                if (!data || data.status !== 'success') {
                    throw new Error((data && data.message) || 'Reset Hari ke-2 gagal.');
                }

                const detail = data.detail || {};
                const ringkas = `Partai: ${Number(data.jumlah_partai || 0)} | Kelas: ${Number(data.jumlah_kelas || 0)}`;
                if (window.Swal) {
                    await Swal.fire({
                        icon: 'success',
                        title: 'HARI KE-2 SUDAH DIRESET',
                        html: `<div style="font-size:13px">${ringkas}<br><br>Hari ke-2 sekarang kembali seperti belum dipertandingkan.</div>`,
                        confirmButtonText: 'OK'
                    });
                } else {
                    alert('Hari ke-2 berhasil direset. ' + ringkas);
                }
                window.location.href = `input_penilaian.php?court_id=<?= (int)$court_id_terpilih ?>&hari=2`;
            } catch (e) {
                if (window.Swal) {
                    Swal.fire({ icon: 'error', title: 'RESET GAGAL', text: e.message || String(e) });
                } else {
                    alert('Reset gagal: ' + (e.message || String(e)));
                }
            }
        }
        function gantiKategori(select) {
            const courtId = <?= (int)$court_id_terpilih ?>;
            window.location.href = appendHariFilter(`input_penilaian.php?court_id=${courtId}&kelas_id=${select.value}`);
        }
        function gantiPesertaGlobal(select) {
            const courtId = <?= (int)$court_id_terpilih ?>;
            const selectedOption = select.options[select.selectedIndex];
            const kelasId = selectedOption.getAttribute('data-kelas') || <?= (int)$kelas_id_terpilih ?>;
            window.location.href = appendHariFilter(`input_penilaian.php?court_id=${courtId}&kelas_id=${kelasId}&peserta_id=${select.value}`);
        }

        function goToNextMatch() {
    const currentPesertaId = <?= (int)$peserta_id_terpilih ?>;
    const currentIndex = courtQueue.findIndex(item => item.id === currentPesertaId);

    let nextItem = null;

    // 1. Cari partai di bawahnya yang statusnya BUKAN 'done'
    if (currentIndex !== -1) {
        for (let i = currentIndex + 1; i < courtQueue.length; i++) {
            if (courtQueue[i].status !== 'done' && courtQueue[i].ready !== false) {
                nextItem = courtQueue[i];
                break;
            }
        }
    }

    // 2. Jika di bawahnya sudah habis/selesai semua, cari dari urutan paling atas yang belum selesai
    if (!nextItem) {
        for (let i = 0; i < courtQueue.length; i++) {
            if (courtQueue[i].status !== 'done' && courtQueue[i].ready !== false && courtQueue[i].id !== currentPesertaId) {
                nextItem = courtQueue[i];
                break;
            }
        }
    }

    // 3. Eksekusi perpindahan halaman
    if (nextItem) {
        triggerSyncAndRedirect(appendHariFilter(`input_penilaian.php?court_id=<?= $court_id_terpilih ?>&kelas_id=${nextItem.kelas_id}&peserta_id=${nextItem.id}`));
        return;
    }

    showToast('Semua partai di court ini telah selesai.', 'success');
    setTimeout(() => { triggerSyncAndRedirect(); }, 1200);
}

        function finishAssignment(rundownId) {
    if (!confirm('Tandai penugasan partai ini selesai dan lanjut?')) return;
    const fd = new FormData();
    fd.append('action', 'finish_assignment');
    fd.append('rundown_id', rundownId);
    fd.append('court_id', '<?= $court_id_terpilih ?>');

    fetch('input_penilaian.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if (d.status === 'success') {
                showToast(d.message, 'success');
                // UBAH BARIS INI:
                setTimeout(() => triggerSyncAndRedirect(), 600);
            } else showToast(d.message, 'error');
        });
}

        function showToast(message, type = 'success') {
            const container = document.getElementById('toast-container');
            if (!container) return;
            const toast = document.createElement('div');
            toast.className = `px-4 py-3 rounded-xl text-xs font-bold text-white shadow-2xl transition border ${type === 'success' ? 'bg-emerald-900/90 border-emerald-600' : 'bg-red-900/90 border-red-600'}`;
            toast.innerHTML = `<span>${type === 'success' ? '✅' : '⚠️'}</span> ${message}`;
            container.appendChild(toast);
            setTimeout(() => toast.remove(), 3500);
        }

        function syncRandoriToTv() {
            if (!isRandoriMode) return;
            const fd = new FormData();
            fd.append('action', 'sync_randori_tv');
            fd.append('court_id', '<?= $court_id_terpilih ?>');
            fd.append('peserta_id', '<?= $peserta_id_terpilih ?>');
            fd.append('skor_merah', document.getElementById('input_skor_merah')?.value || 0);
            fd.append('skor_putih', document.getElementById('input_skor_putih')?.value || 0);
            fetch('input_penilaian.php', { method: 'POST', body: fd });
        }

        async function publishPemenangKeTV(courtId, pesertaId, pemenang, isRandoriFlag) {
            const fd = new FormData();
            fd.append('action', 'publish_pemenang_tv');
            fd.append('court_id', courtId);
            fd.append('peserta_id', pesertaId);
            fd.append('pemenang', pemenang);
            fd.append('is_randori', isRandoriFlag);

            // V1.3: publish ke server terlebih dahulu. Winner Screen baru dikirim ke TV
            // setelah database memastikan is_published=1. Ini mencegah layar sempat tampil
            // lalu kembali lagi bila request lain masih menyusul.
            try {
                const res = await fetch('input_penilaian.php', {
                    method: 'POST',
                    body: fd,
                    cache: 'no-store',
                    credentials: 'same-origin'
                });
                const data = await res.json();
                if (data.status === 'success') {
                    sendLiveTvSignal({
                        type: 'TV_WINNER_PUBLISHED',
                        court_id: Number(data.court_id || courtId || 1),
                        peserta_id: Number(data.peserta_id || pesertaId || 0),
                        is_published: 1,
                        pemenang: data.pemenang || pemenang,
                        total_nilai_merah: Number(data.total_nilai_merah || 0),
                        total_nilai_putih: Number(data.total_nilai_putih || 0)
                    });
                    showToast(data.message, 'success');
                } else {
                    showToast('Gagal publish: ' + data.message, 'error');
                }
            } catch (err) {
                showToast('Error publish: ' + err, 'error');
            }
        }

        // ==============================================================
        // RANDORI WARNING v1
        // Peringatan tercatat, tampil realtime, tetapi TIDAK mengubah skor.
        // ==============================================================
        // Key legacy tetap dipakai untuk kompatibilitas database/TV,
        // tetapi operator hanya melihat satu jenis: PERINGATAN.
        const randoriWarningLabels = {
            MUNDUR: 'PERINGATAN',
            MUTER: 'PERINGATAN',
            MENYERANG_DI_LUAR_DO: 'PERINGATAN'
        };
        let randoriWarningState = <?= json_encode($randori_warning_summary, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) ?>;
        const randoriWarningPending = new Set();

        function totalPeringatanSudut(sudut) {
            const s = randoriWarningState[sudut] || {};
            return Object.values(s).reduce((n, v) => n + (parseInt(v, 10) || 0), 0);
        }

        function renderRandoriWarning(sudut) {
            const total = totalPeringatanSudut(sudut);
            const count = document.getElementById(`warning-count-${sudut}-total`);
            if (count) count.textContent = total > 0 ? `(${total})` : '';

            const summary = document.getElementById(`warning-summary-${sudut}`);
            if (summary) summary.textContent = total > 0 ? `Peringatan (${total})` : 'Belum ada peringatan.';

            const undo = document.getElementById(`btn-undo-warning-${sudut}`);
            if (undo) undo.disabled = total <= 0;
        }

        function renderSemuaRandoriWarning() {
            renderRandoriWarning('merah');
            renderRandoriWarning('putih');
        }

        // TV PRESENTATION FIX:
        // database tetap menyimpan key legacy, tetapi payload realtime ke TV
        // selalu memakai istilah generik PERINGATAN.
        function warningLastUntukTv(last) {
            if (!last || typeof last !== 'object') return last || null;
            const legacy = String(last.jenis || last.legacy_jenis || '').toUpperCase();
            return Object.assign({}, last, {
                legacy_jenis: legacy,
                jenis: 'PERINGATAN',
                label: 'PERINGATAN'
            });
        }

        async function tambahPeringatanRandori(sudut, jenis) {
            sudut = sudut === 'putih' ? 'putih' : 'merah';
            jenis = String(jenis || '').toUpperCase();
            if (!randoriWarningLabels[jenis]) return;

            const lockKey = `${sudut}|${jenis}`;
            if (randoriWarningPending.has(lockKey)) return;
            randoriWarningPending.add(lockKey);

            try {
                const fd = new FormData();
                fd.append('action', 'save_randori_warning');
                fd.append('court_id', '<?= (int)$court_id_terpilih ?>');
                fd.append('kelas_id', '<?= (int)$kelas_id_terpilih ?>');
                fd.append('peserta_id', '<?= (int)$peserta_id_terpilih ?>');
                fd.append('sudut', sudut);
                fd.append('jenis', jenis);

                const res = await fetch('input_penilaian.php', { method: 'POST', body: fd, cache: 'no-store' });
                const data = await res.json();
                if (data.status !== 'success') throw new Error(data.message || 'Gagal menyimpan peringatan.');

                randoriWarningState = data.warnings || randoriWarningState;
                renderSemuaRandoriWarning();
                if (typeof showToast === 'function') showToast(data.message, 'error');

                // Instan untuk TV browser/origin yang sama; snapshot DB menjadi fallback perangkat lain.
                if (typeof sendLiveTvSignal === 'function') {
                    sendLiveTvSignal({
                        type: 'TV_RANDORI_WARNING',
                        warnings: randoriWarningState,
                        last: warningLastUntukTv(data.last || null),
                        display_label: 'PERINGATAN'
                    });
                }
            } catch (err) {
                if (typeof showToast === 'function') showToast(err.message || String(err), 'error');
            } finally {
                window.setTimeout(() => randoriWarningPending.delete(lockKey), 350);
            }
        }

        async function batalkanPeringatanTerakhirRandori(sudut) {
            sudut = sudut === 'putih' ? 'putih' : 'merah';
            const lockKey = `${sudut}|UNDO`;
            if (randoriWarningPending.has(lockKey)) return;
            randoriWarningPending.add(lockKey);

            try {
                const fd = new FormData();
                fd.append('action', 'undo_randori_warning');
                fd.append('court_id', '<?= (int)$court_id_terpilih ?>');
                fd.append('peserta_id', '<?= (int)$peserta_id_terpilih ?>');
                fd.append('sudut', sudut);

                const res = await fetch('input_penilaian.php', { method: 'POST', body: fd, cache: 'no-store' });
                const data = await res.json();
                if (data.status !== 'success') throw new Error(data.message || 'Gagal membatalkan peringatan.');

                randoriWarningState = data.warnings || randoriWarningState;
                renderSemuaRandoriWarning();
                if (typeof showToast === 'function') showToast(data.message, 'success');
                if (typeof sendLiveTvSignal === 'function') {
                    sendLiveTvSignal({
                        type: 'TV_RANDORI_WARNING',
                        warnings: randoriWarningState,
                        last: data.last || null,
                        undo: true
                    });
                }
            } catch (err) {
                if (typeof showToast === 'function') showToast(err.message || String(err), 'error');
            } finally {
                window.setTimeout(() => randoriWarningPending.delete(lockKey), 350);
            }
        }

        // RANDORI SCORE UNDO v1
        // Menyimpan histori aksi nilai di browser selama partai aktif. Setiap tombol poin
        // maupun RESET dapat dikembalikan satu langkah tanpa mengganggu sudut lawan.
        const randoriScoreHistory = { merah: [], putih: [] };

        function updateUndoSkorButton(sudut) {
            const btn = document.getElementById(`btn-undo-score-${sudut}`);
            if (btn) btn.disabled = !(randoriScoreHistory[sudut] && randoriScoreHistory[sudut].length > 0);
        }

        function pushRandoriScoreHistory(sudut, nilaiSebelum) {
            if (!randoriScoreHistory[sudut]) randoriScoreHistory[sudut] = [];
            randoriScoreHistory[sudut].push(Math.max(0, parseInt(nilaiSebelum || 0, 10) || 0));
            // Batasi histori agar browser tetap ringan walau tombol ditekan sangat banyak.
            if (randoriScoreHistory[sudut].length > 100) randoriScoreHistory[sudut].shift();
            updateUndoSkorButton(sudut);
        }

        function tambahSkor(sudut, poin, isBatsu = false) {
            let targetSudut = sudut;
            if (isBatsu) {
                targetSudut = (sudut === 'merah') ? 'putih' : 'merah';
            }

            const input = document.getElementById(`input_skor_${targetSudut}`);
            const display = document.getElementById(`display_skor_${targetSudut}`);
            if (!input || !display) return;

            const sebelum = Math.max(0, parseInt(input.value || 0, 10) || 0);
            pushRandoriScoreHistory(targetSudut, sebelum);

            let val = sebelum + (parseInt(poin, 10) || 0);
            if (val < 0) val = 0;

            input.value = val;
            display.textContent = val;
            syncRandoriToTv();
        }

        function undoSkorRandori(sudut) {
            sudut = sudut === 'putih' ? 'putih' : 'merah';
            const history = randoriScoreHistory[sudut] || [];
            if (history.length <= 0) return;

            const input = document.getElementById(`input_skor_${sudut}`);
            const display = document.getElementById(`display_skor_${sudut}`);
            if (!input || !display) return;

            const nilaiSebelum = Math.max(0, parseInt(history.pop(), 10) || 0);
            input.value = nilaiSebelum;
            display.textContent = nilaiSebelum;
            updateUndoSkorButton(sudut);
            syncRandoriToTv();
            if (typeof showToast === 'function') showToast(`Nilai Pita ${sudut === 'merah' ? 'Merah' : 'Putih'} dikembalikan ke ${nilaiSebelum}.`, 'success');
        }

        function resetSkor(sudut) {
            const input = document.getElementById(`input_skor_${sudut}`);
            const display = document.getElementById(`display_skor_${sudut}`);
            if (!input || !display) return;
            const sebelum = Math.max(0, parseInt(input.value || 0, 10) || 0);
            if (sebelum === 0) return;
            pushRandoriScoreHistory(sudut, sebelum);
            input.value = 0;
            display.textContent = 0;
            syncRandoriToTv();
        }

        function onManualInput() {
            if (isRandoriMode) return;
            isUserTyping = true;
            clearTimeout(typingTimer);
            hitungNilaiEmbu();
            typingTimer = setTimeout(() => { isUserTyping = false; }, 3000);
        }

        function applyPanelWasitNames(rows) {
            if (!Array.isArray(rows)) return;
            const byPos = new Map();
            rows.forEach(function(row) {
                const pos = parseInt(row && row.posisi, 10) || 0;
                if (pos > 0) byPos.set(pos, String((row && row.nama) || '').trim());
            });

            for (let pos = 1; pos <= <?= (int)$jumlah_wasit_aktif ?>; pos++) {
                const el = document.getElementById(`nama-juri-${pos}`);
                if (!el) continue;
                const nama = byPos.get(pos) || '';
                el.textContent = nama || 'BELUM DITUGASKAN';
                el.title = nama || 'Belum ditugaskan';
                el.classList.toggle('text-slate-200', nama !== '');
                el.classList.toggle('text-amber-400', nama === '');
            }
        }

        let liveScoresPollInFlight = false;

        async function fetchLiveScores() {
            if (isRandoriMode || isUserTyping || liveScoresPollInFlight) return;
            liveScoresPollInFlight = true;
            
            try {
                const res = await fetch(`input_penilaian.php?action=get_live_scores&court_id=<?= $court_id_terpilih ?>&peserta_id=<?= $peserta_id_terpilih ?>`);
                const data = await res.json();
                
                if (data.status === 'success') {
                    // Tidak ada request tambahan: nama panel ikut response live-score existing.
                    applyPanelWasitNames(data.panel_wasit || []);
                    const cornerScores = data.scores['<?= $corner_aktif ?>'];
                    if (cornerScores && cornerScores.detail && cornerScores.detail.length > 0) {
                        const kompoInputs = document.querySelectorAll('.nilai-komposisi');
                        const teknikInputs = document.querySelectorAll('.nilai-teknik');
                        let hasUpdates = false;

                        const juriMap = {};
                        cornerScores.detail.forEach(d => { juriMap[d.juri] = d; });

                        for (let i = 0; i < <?= $jumlah_wasit_aktif ?>; i++) {
                            const juriNum = i + 1;
                            const score = juriMap[juriNum];
                            
                            const kInput = kompoInputs[i];
                            const tInput = teknikInputs[i];
                            
                            if (score && kInput && tInput) {
                                let valK = score.komposisi !== undefined ? String(score.komposisi) : '';
                                let valT = score.teknik !== undefined ? String(score.teknik) : '';

                                if ((valK !== '' || valT !== '') && (kInput.value === '' && tInput.value === '')) {
                                    kInput.value = valK;
                                    tInput.value = valT;
                                    hasUpdates = true;
                                    
                                    const card = document.getElementById(`card-juri-${juriNum}`);
                                    if(card) {
                                        card.classList.add('bg-blue-900/40');
                                        setTimeout(() => card.classList.remove('bg-blue-900/40'), 1000);
                                    }
                                }
                            }
                        }
                        
                        if (hasUpdates) {
                            // Nilai ini berasal dari server/perangkat Wasit. Hanya hitung
                            // ulang tampilan; jangan autosave balik agar tidak membuat
                            // write-race dengan Juri lain yang sedang KIRIM bersamaan.
                            hitungNilaiEmbu(false);
                        }
                    }
                }
            } catch (err) {
                console.error('AJAX Live score fetch error:', err);
            } finally {
                liveScoresPollInFlight = false;
            }
        }

        function triggerSaveTempEmbu() {
            const form = document.getElementById('form-penilaian-embu');
            if (!form) return;
            const formData = new FormData(form);
            formData.set('action', 'save_temp_embu');
            fetch('input_penilaian.php', { method: 'POST', body: formData });
        }

        let keteranganDendaSaveTimer = null;
        function scheduleKeteranganDendaSave() {
            if (isRandoriMode) return;
            if (keteranganDendaSaveTimer) clearTimeout(keteranganDendaSaveTimer);
            keteranganDendaSaveTimer = setTimeout(() => {
                triggerSaveTempEmbu();
            }, 650);
        }

        function hitungNilaiEmbu(saveTemp = true) {
            if (isRandoriMode) return;
            const k = [...document.querySelectorAll('.nilai-komposisi')];
            const t = [...document.querySelectorAll('.nilai-teknik')];
            const statuses = [...document.querySelectorAll('.subtotal-juri')];

            let allFilled = k.length > 0;
            const terisi = [];

            for (let i = 0; i < k.length; i++) {
                if (statuses[i]) {
                    statuses[i].classList.remove('line-through', 'decoration-red-500', 'opacity-40', 'text-red-400', 'text-emerald-400');
                    statuses[i].classList.add('text-emerald-400');
                }
                const rawK = k[i]?.value ?? '';
                const rawT = t[i]?.value ?? '';
                if (rawK === '' || rawT === '') allFilled = false;

                const nilaiK = parseFloat(rawK || 0); // K = total 10 komponen
                if (statuses[i]) statuses[i].textContent = (rawK !== '' || rawT !== '') ? 'DIPAKAI' : 'MENUNGGU';
                if (rawK !== '' || rawT !== '') terisi.push({ index: i, k: nilaiK });
            }

            if (saveTemp) triggerSaveTempEmbu();

            const btn = document.getElementById('btn-simpan-nilai');
            if (btn) {
                btn.disabled = !allFilled;
                if (allFilled) btn.className = 'w-full bg-blue-600 hover:bg-blue-500 text-white font-black text-xs py-4 px-6 rounded-xl uppercase cursor-pointer';
                else btn.className = 'w-full bg-[#1e293b] text-slate-500 font-black text-xs py-4 px-6 rounded-xl uppercase cursor-not-allowed';
            }

            // Nilai resmi = jumlah 3 K tengah. T tidak pernah ditambahkan ke K.
            let nilaiMurni = 0;
            if (terisi.length === 5) {
                const urut = [...terisi].sort((a, b) => (a.k - b.k) || (a.index - b.index));
                urut.slice(1, 4).forEach(x => nilaiMurni += x.k);
                [urut[0].index, urut[4].index].forEach(idx => {
                    if (statuses[idx]) {
                        statuses[idx].textContent = 'DICORET';
                        statuses[idx].classList.remove('text-emerald-400');
                        statuses[idx].classList.add('text-red-400', 'opacity-60');
                    }
                });
            } else {
                terisi.forEach(x => nilaiMurni += x.k);
            }

            const denda = parseFloat(document.getElementById('denda')?.value || 0);
            const akhir = Math.max(0, nilaiMurni - denda);
            document.getElementById('total-preview').textContent = akhir.toFixed(2);
        }

        async function simpanRandoriScore(e) {
    e.preventDefault();
    if (!ensureCurrentGameReady()) return;
    const form = e.target;
    try {
        const res = await fetch('input_penilaian.php', { method: 'POST', body: new FormData(form) });
        const data = await res.json();
        if (data.status === 'success') {
            showToast(data.message, 'success');
            notifyDrawingScoreUpdated(<?= (int)$kelas_id_terpilih ?>);
            // MENGUNCI HALAMAN AGAR BANNER MUNCUL
            setTimeout(() => { 
                triggerSyncAndRedirect(appendHariFilter(`input_penilaian.php?court_id=<?= $court_id_terpilih ?>&kelas_id=<?= $kelas_id_terpilih ?>&peserta_id=<?= $peserta_id_terpilih ?>`)); 
            }, 800);
        } else {
            showToast('Gagal: ' + data.message, 'error');
        }
    } catch (err) { 
        showToast('Error simpan score: ' + err, 'error'); 
    }
}

        async function simpanNilaiEmbu(e) {
    e.preventDefault();
    if (!ensureCurrentGameReady()) return;
    const form = e.target;
    try {
        const res = await fetch('input_penilaian.php', { method: 'POST', body: new FormData(form) });
        const data = await res.json();
        if (data.status === 'success') {
            showToast(data.message + ' Total: ' + Number(data.total).toFixed(2), 'success');
            notifyLiveTvFinalScore(data);
            notifyDrawingScoreUpdated(<?= (int)$kelas_id_terpilih ?>);
            <?php if ($is_head_to_head &&$corner_aktif === 'merah'): ?>
                setTimeout(() => {
                    // UBAH BARIS INI:
                    triggerSyncAndRedirect(appendHariFilter(`input_penilaian.php?court_id=<?= $court_id_terpilih ?>&kelas_id=<?= $kelas_id_terpilih ?>&peserta_id=<?= $peserta_id_terpilih ?>&corner=putih`));
                }, 1000);
            <?php else: ?>
                // MENGUNCI HALAMAN AGAR BANNER MUNCUL
                setTimeout(() => { 
                    triggerSyncAndRedirect(appendHariFilter(`input_penilaian.php?court_id=<?= $court_id_terpilih ?>&kelas_id=<?= $kelas_id_terpilih ?>&peserta_id=<?= $peserta_id_terpilih ?>&corner=<?= htmlspecialchars($corner_aktif) ?>`)); 
                }, 800);
            <?php endif; ?>
        } else showToast('Gagal: ' + data.message, 'error');
    } catch (err) { showToast('Error simpan nilai: ' + err, 'error'); }
}

        // ==============================================================
        // PANEL WASIT PANITERA V1 - READ ONLY
        // ==============================================================
        let panelWasitPaniteraLoading = false;
        let panelWasitPaniteraPollTimer = null;
        let panelWasitPaniteraSignature = '';

        function stopPanelWasitPaniteraPolling() {
            if (panelWasitPaniteraPollTimer) {
                window.clearInterval(panelWasitPaniteraPollTimer);
                panelWasitPaniteraPollTimer = null;
            }
        }

        function startPanelWasitPaniteraPolling() {
            if (panelWasitPaniteraPollTimer) return;
            panelWasitPaniteraPollTimer = window.setInterval(function() {
                const modal = document.getElementById('modalPanelWasitPanitera');
                if (!modal || modal.classList.contains('hidden')) {
                    stopPanelWasitPaniteraPolling();
                    return;
                }
                if (!panelWasitPaniteraLoading) openPanelWasitPanitera(true, true);
            }, 700);
        }

        function escapePanelWasitHtml(value) {
            return String(value ?? '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');
        }

        async function openPanelWasitPanitera(autoOpen = false, silentRefresh = false) {
            const modal = document.getElementById('modalPanelWasitPanitera');
            const loading = document.getElementById('panelWasitPaniteraLoading');
            const list = document.getElementById('panelWasitPaniteraList');
            const warn = document.getElementById('panelWasitPaniteraWarning');
            const courtTitle = document.getElementById('panelWasitPaniteraCourt');
            const partaiInfo = document.getElementById('panelWasitPaniteraPartai');

            if (!modal || panelWasitPaniteraLoading) return;

            if (!silentRefresh) {
                modal.classList.remove('hidden');
                modal.classList.add('flex');
                if (loading) {
                    loading.classList.remove('hidden');
                    loading.textContent = 'Memuat panel wasit aktif...';
                }
                if (list) {
                    list.classList.add('hidden');
                    list.innerHTML = '';
                }
                if (warn) warn.classList.add('hidden');
            }

            if (partaiInfo) {
                const gameLabel = <?= json_encode((string)($active_game_label ?? 'Partai Aktif'), JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) ?>;
                const kategori = <?= json_encode((string)($kategori_aktif['nama'] ?? ''), JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) ?>;
                partaiInfo.textContent = `${gameLabel}${kategori ? ' · ' + kategori : ''}`;
            }

            panelWasitPaniteraLoading = true;
            try {
                const url = new URL('input_penilaian.php', window.location.href);
                url.searchParams.set('action', 'get_panel_wasit_aktif');
                url.searchParams.set('court_id', '<?= (int)$court_id_terpilih ?>');
                url.searchParams.set('_', Date.now());

                const res = await fetch(url.toString(), {
                    method: 'GET',
                    cache: 'no-store',
                    credentials: 'same-origin'
                });
                const data = await res.json();
                if (!data || data.status !== 'success') {
                    throw new Error((data && data.message) || 'Panel Wasit tidak dapat dimuat.');
                }

                if (courtTitle) courtTitle.textContent = `COURT ${data.court_id} · MATRAS ${data.matras || '-'}`;

                const rows = Array.isArray(data.panel) ? data.panel : [];
                // Modal dan kotak nilai memakai data panel yang sama agar nama selalu sinkron.
                applyPanelWasitNames(rows);
                const newSignature = rows.map(function(row) {
                    return [
                        parseInt(row.posisi, 10) || 0,
                        parseInt(row.wasit_id, 10) || 0,
                        parseInt(row.assignment_version, 10) || 0,
                        String(row.nama || '').trim()
                    ].join(':');
                }).join('|');
                const changedByCoordinator = panelWasitPaniteraSignature !== '' && newSignature !== panelWasitPaniteraSignature;
                panelWasitPaniteraSignature = newSignature;

                const html = rows.map(function(row) {
                    const pos = parseInt(row.posisi, 10) || 0;
                    const nama = String(row.nama || '').trim();
                    const tingkatan = String(row.tingkatan || '').trim();
                    const ready = nama !== '';
                    return `
                        <div class="panel-wasit-row rounded-xl border ${ready ? 'border-emerald-800/60 bg-emerald-950/15' : 'border-amber-800/50 bg-amber-950/15'} px-3 py-3">
                            <div class="panel-wasit-slot flex h-11 w-12 shrink-0 items-center justify-center rounded-xl border ${ready ? 'border-emerald-700 bg-emerald-950/50 text-emerald-300' : 'border-amber-700 bg-amber-950/50 text-amber-300'} text-xs font-black">
                                W${pos}
                            </div>
                            <div class="min-w-0 flex-1">
                                <div class="text-[9px] font-black uppercase tracking-[0.15em] text-slate-500">JURI ${pos}</div>
                                <div class="panel-wasit-name mt-0.5 text-sm font-black uppercase ${ready ? 'text-white' : 'text-amber-300'}">
                                    ${ready ? escapePanelWasitHtml(nama) : 'BELUM DITUGASKAN'}
                                </div>
                                ${ready ? `
                                    <div class="mt-1 inline-flex max-w-full items-center gap-1.5 rounded-lg border border-indigo-800/60 bg-indigo-950/35 px-2 py-1 text-[9px] font-black uppercase tracking-wider text-indigo-300">
                                        <span class="text-slate-500">TINGKATAN</span>
                                        <span class="truncate text-indigo-200">${escapePanelWasitHtml(tingkatan || '-')}</span>
                                    </div>
                                ` : ''}
                            </div>
                            <div class="text-center text-lg">${ready ? '✓' : '!'}</div>
                        </div>
                    `;
                }).join('');

                if (loading) loading.classList.add('hidden');
                if (list) {
                    list.innerHTML = html || '<div class="text-center text-xs text-slate-500">Belum ada data panel.</div>';
                    list.classList.remove('hidden');
                }
                if (warn) warn.classList.toggle('hidden', data.lengkap === true);

                if (changedByCoordinator && silentRefresh) {
                    if (list) {
                        list.classList.add('ring-2', 'ring-emerald-500/70', 'rounded-xl');
                        window.setTimeout(function() {
                            list.classList.remove('ring-2', 'ring-emerald-500/70', 'rounded-xl');
                        }, 900);
                    }
                    if (typeof showToast === 'function') {
                        showToast('🔄 Susunan Wasit diperbarui realtime oleh Koordinator.', 'success');
                    }
                }

            } catch (err) {
                if (!silentRefresh && loading) {
                    loading.classList.remove('hidden');
                    loading.textContent = err && err.message ? err.message : 'Gagal memuat Panel Wasit.';
                }
                if (!silentRefresh && !autoOpen && typeof showToast === 'function') {
                    showToast('Panel Wasit: ' + (err.message || err), 'error');
                }
            } finally {
                panelWasitPaniteraLoading = false;
                if (!modal.classList.contains('hidden')) startPanelWasitPaniteraPolling();
            }
        }

        function closePanelWasitPanitera() {
            const modal = document.getElementById('modalPanelWasitPanitera');
            if (!modal) return;
            stopPanelWasitPaniteraPolling();
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }

        function panelWasitSudahDibacakan() {
            closePanelWasitPanitera();
            if (typeof showToast === 'function') {
                showToast('✓ Panel Wasit sudah dibacakan.', 'success');
            }
        }

        // UX responsif: klik area backdrop atau tekan Esc untuk menutup.
        document.addEventListener('click', function(e) {
            const modal = document.getElementById('modalPanelWasitPanitera');
            if (modal && e.target === modal && !modal.classList.contains('hidden')) {
                closePanelWasitPanitera();
            }
        });

        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                const modal = document.getElementById('modalPanelWasitPanitera');
                if (modal && !modal.classList.contains('hidden')) {
                    closePanelWasitPanitera();
                }
            }
        });

        async function panggilKeMatras() {
            if (!ensureCurrentGameReady()) return;
            const fd = new FormData();
            fd.append('action', 'panggil_matras');
            fd.append('court_id', '<?= (int)$court_id_terpilih ?>');
            fd.append('peserta_id', '<?= (int)$peserta_id_terpilih ?>');
            fd.append('kategori', <?= json_encode((string)($kategori_aktif['nama'] ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>);
            fd.append('nama', <?= json_encode((string)($active_nama ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>);
            fd.append('kontingen', <?= json_encode((string)($active_kontingen ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>);
            fd.append('nama_merah', <?= json_encode((string)($parsed_merah['nama'] ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>);
            fd.append('kontingen_merah', <?= json_encode((string)($parsed_merah['kontingen'] ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>);
            fd.append('nama_putih', <?= json_encode((string)($parsed_putih['nama'] ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>);
            fd.append('kontingen_putih', <?= json_encode((string)($parsed_putih['kontingen'] ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>);
            fd.append('foto_1', <?= json_encode((string)($active_foto_1 ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>);
            fd.append('foto_2', <?= json_encode((string)($active_foto_2 ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>);
            fd.append('foto_merah_1', <?= json_encode((string)($foto_merah_1 ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>);
            fd.append('foto_merah_2', <?= json_encode((string)($foto_merah_2 ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>);
            fd.append('foto_putih_1', <?= json_encode((string)($foto_putih_1 ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>);
            fd.append('foto_putih_2', <?= json_encode((string)($foto_putih_2 ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>);
            fd.append('logo_kontingen', <?= json_encode((string)($active_logo ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>);

            let phpMerah = <?= is_numeric($data_hasil_embu['total_nilai_merah'] ?? null) ? (float)$data_hasil_embu['total_nilai_merah'] : 0 ?>;
            let phpPutih = <?= is_numeric($data_hasil_embu['total_nilai_putih'] ?? null) ? (float)$data_hasil_embu['total_nilai_putih'] : 0 ?>;
            let finalMerah = isRandoriMode ? (document.getElementById('input_skor_merah') ? parseInt(document.getElementById('input_skor_merah').value || 0) : 0) : phpMerah;
            let finalPutih = isRandoriMode ? (document.getElementById('input_skor_putih') ? parseInt(document.getElementById('input_skor_putih').value || 0) : 0) : phpPutih;

            fd.append('total_nilai_merah', finalMerah);
            fd.append('total_nilai_putih', finalPutih);

            let statusPemenang = <?= json_encode((string)((!empty($pemenang_embu_tersimpan)) ? $pemenang_embu_tersimpan : (!empty($pemenang_randori_tersimpan) ? $pemenang_randori_tersimpan : '')), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
            fd.append('pemenang', statusPemenang);
            fd.append('active_corner', "<?= $corner_aktif ?>");
            fd.append('is_randori', isRandoriMode ? 1 : 0);
            fd.append('is_beregu', <?= $is_beregu ? 1 : 0 ?>);
            fd.append('is_berpasangan', <?= $is_berpasangan ? 1 : 0 ?>);

            // PREVIEW REALTIME LOKAL: jangan menunggu proses PHP/database selesai hanya untuk
            // menampilkan peserta pada TV yang dibuka di browser/origin yang sama. Server tetap
            // menerima POST di bawah ini sebagai sumber kebenaran dan perangkat lain tetap polling.
            const tvPreviewData = {
                court_id: <?= (int)$court_id_terpilih ?>,
                peserta_id: <?= (int)$peserta_id_terpilih ?>,
                kategori: <?= json_encode((string)($kategori_aktif['nama'] ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
                nama: <?= json_encode((string)($active_nama ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
                kontingen: <?= json_encode((string)($active_kontingen ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
                nama_merah: <?= json_encode((string)($parsed_merah['nama'] ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
                kontingen_merah: <?= json_encode((string)($parsed_merah['kontingen'] ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
                nama_putih: <?= json_encode((string)($parsed_putih['nama'] ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
                kontingen_putih: <?= json_encode((string)($parsed_putih['kontingen'] ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
                foto_1: <?= json_encode((string)($active_foto_1 ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
                foto_2: <?= json_encode((string)($active_foto_2 ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
                foto_merah_1: <?= json_encode((string)($foto_merah_1 ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
                foto_merah_2: <?= json_encode((string)($foto_merah_2 ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
                foto_putih_1: <?= json_encode((string)($foto_putih_1 ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
                foto_putih_2: <?= json_encode((string)($foto_putih_2 ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
                logo_kontingen: <?= json_encode((string)($active_logo ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
                total_nilai_merah: finalMerah,
                total_nilai_putih: finalPutih,
                pemenang: null,
                is_published: 0,
                is_randori: isRandoriMode ? 1 : 0,
                is_beregu: <?= $is_beregu ? 1 : 0 ?>,
                is_berpasangan: <?= $is_berpasangan ? 1 : 0 ?>,
                active_corner: <?= json_encode((string)$corner_aktif, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>
            };
            sendLiveTvSignal({
                type: 'MAT_CALL_PREVIEW',
                data: tvPreviewData,
                presentation: {
                    mode: (tvPreviewData.is_beregu === 1 && tvPreviewData.is_randori === 0) ? 'intro' : 'team',
                    peserta_id: tvPreviewData.peserta_id,
                    nama_atlet:'', foto_atlet:'', urutan_atlet:0, total_atlet:0
                }
            });

            try {
                const res = await fetch('input_penilaian.php', {
                    method: 'POST',
                    body: fd,
                    cache: 'no-store',
                    credentials: 'same-origin'
                });
                const data = await res.json();
                if (data.status === 'success') {
                    showToast('📢 ' + data.message, 'success');
                    // Setelah DB sukses diperbarui, paksa Layar TV membaca state terbaru sekarang juga.
                    notifyLiveTvMatCall();
                    if (isRandoriMode) syncRandoriToTv();

                    // Setelah peserta sukses dipanggil, bantu panitera membacakan
                    // susunan Wasit/Juri yang AKTIF untuk Court ini.
                    window.setTimeout(() => openPanelWasitPanitera(true), 250);
                } else {
                    sendLiveTvSignal({ type: 'MAT_CALL_REVERT' });
                    showToast('Gagal memanggil peserta: ' + data.message, 'error');
                }
            } catch (err) { 
                sendLiveTvSignal({ type: 'MAT_CALL_REVERT' });
                showToast('Error memanggil peserta: ' + err, 'error'); 
            }
        }

        function toggleLiveTvState(checkbox) {
            // Selalu arahkan target LIVE TV ke layar_tv.php Court yang benar.
            // Jangan hanya focus() window lama, karena window tersebut bisa saja
            // pernah dinavigasikan ke halaman lain (mis. input_penilaian.php).
            const tvUrl = new URL('layar_tv.php', window.location.href);
            tvUrl.searchParams.set('court_id', '<?= (int)$court_id_terpilih ?>');
            const tvWindowName = `layar_tv_court_<?= (int)$court_id_terpilih ?>`;

            if (checkbox.checked) {
                const openedTv = window.open(tvUrl.toString(), tvWindowName);
                if (openedTv) {
                    tvWindow = openedTv;
                    tvWindow.focus();
                } else {
                    checkbox.checked = false;
                    if (typeof showToast === 'function') {
                        showToast('Popup LIVE TV diblokir browser. Izinkan pop-up untuk membuka layar TV.', 'error');
                    }
                }
            } else {
                if (tvWindow && !tvWindow.closed) tvWindow.close();
                tvWindow = null;
            }
        }

        let mediaStream = null;
        let mediaRecorder = null;
        let recordedChunks = [];
        let recordedBlob = null;

        async function openVarModal() {
            document.getElementById('varModal').classList.remove('hidden');
            resetVarState();
            
            const liveVideo = document.getElementById('varLiveVideo');
            if (liveVideo) liveVideo.classList.remove('hidden');
            const playback = document.getElementById('varVideoPlayback');
            if (playback) playback.classList.add('hidden');

            try {
                mediaStream = await navigator.mediaDevices.getUserMedia({ 
                    video: { facingMode: "environment" }, 
                    audio: true 
                });
                if (liveVideo) liveVideo.srcObject = mediaStream;
                document.getElementById('varInfoStatus').innerText = "Status: Kamera Aktif, Siap Merekam";
                const btnMulai = document.getElementById('btnMulaiRekam');
                btnMulai.disabled = false;
                btnMulai.className = "flex-1 bg-red-600 hover:bg-red-500 text-white font-black text-xs py-3 rounded-xl uppercase tracking-wider cursor-pointer shadow";
            } catch (err) {
                document.getElementById('varInfoStatus').innerText = "Gagal mengakses kamera / izin diblokir.";
                if (typeof showToast === 'function') showToast('Gagal membuka kamera perangkat.', 'error');
            }
        }

        function closeVarModal() {
            matikanKameraVar();
            document.getElementById('varModal').classList.add('hidden');
        }

        function matikanKameraVar() {
            if (mediaStream) {
                mediaStream.getTracks().forEach(track => track.stop());
                mediaStream = null;
            }
        }

        function resetVarState() {
            recordedChunks = [];
            recordedBlob = null;
            const btnStop = document.getElementById('btnStopRekam');
            btnStop.disabled = true;
            btnStop.className = "flex-1 bg-slate-700 text-slate-400 font-black text-xs py-3 rounded-xl uppercase tracking-wider cursor-not-allowed shadow";
            const btnSimpan = document.getElementById('btnSimpanFinal');
            btnSimpan.disabled = true;
            btnSimpan.className = "bg-gray-700 text-gray-400 text-xs font-bold px-4 py-2.5 rounded-xl cursor-not-allowed uppercase";
            document.getElementById('varStatusBadge').classList.add('hidden');
        }

        function mulaiRekamanVar() {
            if (!mediaStream) {
                if (typeof showToast === 'function') showToast('Kamera belum siap.', 'error');
                return;
            }

            recordedChunks = [];
            try {
                mediaRecorder = new MediaRecorder(mediaStream, { mimeType: 'video/webm;codecs=vp9,opus' });
            } catch (e) {
                try {
                    mediaRecorder = new MediaRecorder(mediaStream, { mimeType: 'video/mp4' });
                } catch (err) {
                    mediaRecorder = new MediaRecorder(mediaStream);
                }
            }

            mediaRecorder.ondataavailable = function(e) {
                if (e.data && e.data.size > 0) {
                    recordedChunks.push(e.data);
                }
            };

            mediaRecorder.onstop = function() {
                recordedBlob = new Blob(recordedChunks, { type: 'video/webm' });
                const videoUrl = URL.createObjectURL(recordedBlob);
                
                const playback = document.getElementById('varVideoPlayback');
                playback.src = videoUrl;
                playback.classList.remove('hidden');
                document.getElementById('varLiveVideo').classList.add('hidden');

                const btnSimpan = document.getElementById('btnSimpanFinal');
                btnSimpan.disabled = false;
                btnSimpan.className = "bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold px-4 py-2.5 rounded-xl cursor-pointer uppercase shadow";
                document.getElementById('varInfoStatus').innerText = "Status: Rekaman Selesai & Siap Disimpan";
            };

            mediaRecorder.start();
            document.getElementById('varStatusBadge').classList.remove('hidden');
            const btnMulai = document.getElementById('btnMulaiRekam');
            btnMulai.disabled = true;
            btnMulai.className = "flex-1 bg-slate-800 text-slate-500 font-black text-xs py-3 rounded-xl uppercase tracking-wider cursor-not-allowed";
            const btnStop = document.getElementById('btnStopRekam');
            btnStop.disabled = false;
            btnStop.className = "flex-1 bg-amber-600 hover:bg-amber-500 text-white font-black text-xs py-3 rounded-xl uppercase tracking-wider cursor-pointer shadow";
            document.getElementById('varInfoStatus').innerText = "Status: Sedang Merekam Pertandingan...";
        }

        function hentikanRekamanVar() {
            if (mediaRecorder && mediaRecorder.state !== "inactive") {
                mediaRecorder.stop();
                document.getElementById('varStatusBadge').classList.add('hidden');
                const btnStop = document.getElementById('btnStopRekam');
                btnStop.disabled = true;
                btnStop.className = "flex-1 bg-slate-700 text-slate-400 font-black text-xs py-3 rounded-xl uppercase tracking-wider cursor-not-allowed shadow";
                matikanKameraVar();
            }
        }

        async function simpanAtauUnduhRekaman() {
            if (!recordedBlob) return;
            const opsiPenyimpanan = document.getElementById('targetPenyimpanan').value;

            if (opsiPenyimpanan === 'download') {
                const a = document.createElement('a');
                a.style.display = 'none';
                a.href = URL.createObjectURL(recordedBlob);
                a.download = `VAR_<?= $nama_kelas_bersih ?>_Partai_<?= $peserta_id_terpilih ?>.webm`;
                document.body.appendChild(a);
                a.click();
                setTimeout(() => {
                    document.body.removeChild(a);
                    window.URL.revokeObjectURL(a.href);
                }, 100);
                if (typeof showToast === 'function') showToast('Video VAR berhasil diunduh ke perangkat.', 'success');
                closeVarModal();
            } else {
                if (typeof showToast === 'function') showToast('Mengunggah rekaman ke server...', 'success');
                document.getElementById('varInfoStatus').innerText = "Menyimpan ke server database...";

                const reader = new FileReader();
                reader.readAsDataURL(recordedBlob);
                reader.onloadend = function() {
                    const base64Video = reader.result;
                    const fd = new FormData();
                    fd.append('action', 'save_var');
                    fd.append('court_id', '<?= $court_id_terpilih ?>');
                    fd.append('kelas_id', '<?= $kelas_id_terpilih ?>');
                    fd.append('peserta_id', '<?= $peserta_id_terpilih ?>');
                    fd.append('video_data', base64Video);

                    fetch('input_penilaian.php', { method: 'POST', body: fd })
                        .then(r => r.json())
                        .then(d => {
                            if (typeof showToast === 'function') showToast(d.message, d.status === 'success' ? 'success' : 'error');
                            if (d.status === 'success') closeVarModal();
                        })
                        .catch(err => {
                            if (typeof showToast === 'function') showToast('Gagal mengunggah video ke server.', 'error');
                        });
                };
            }
        }

        document.addEventListener('DOMContentLoaded', () => { 
            if (isRandoriMode) renderSemuaRandoriWarning();
            if (!isRandoriMode) {
                hitungNilaiEmbu(false); 
                setInterval(fetchLiveScores, 2500); 
            }
        });

        (function initCrossDeviceViolationReceiver() {
            const warningState = { lastId: 0, polling: false, timer: null };
            const warningCourtId = <?= (int)($court_id_terpilih ?? 0) ?>;
            const warningPesertaId = <?= (int)($peserta_id_terpilih ?? 0) ?>;

            async function cekPeringatanLintasPerangkat() {
                if (warningState.polling || warningCourtId <= 0 || warningPesertaId <= 0) return;
                warningState.polling = true;
                try {
                    const url = 'api_signal_pelanggaran.php?action=check'
                        + '&court_id=' + encodeURIComponent(warningCourtId)
                        + '&peserta_id=' + encodeURIComponent(warningPesertaId)
                        + '&after_id=' + encodeURIComponent(warningState.lastId)
                        + '&_=' + Date.now();
                    const response = await fetch(url, { method: 'GET', cache: 'no-store', headers: { 'Accept': 'application/json' } });
                    if (!response.ok) return;
                    const result = await response.json();
                    const signal = result && result.signal;
                    const signalId = signal ? parseInt(signal.id, 10) : 0;
                    if (result.status !== 'success' || !signal || !signalId || signalId <= warningState.lastId) return;

                    warningState.lastId = signalId;
                    const sudut = String(signal.sudut || '').toLowerCase() === 'putih' ? 'PITA PUTIH' : 'PITA MERAH';
                    const posisiJuri = parseInt(signal.posisi_juri, 10) || '-';
                    const pesan = 'JURI ' + posisiJuri + ' | ' + sudut + ' — peserta menerima peringatan pelanggaran.';

                    const modal = document.getElementById('modalPelanggaran');
                    if (modal) {
                        const description = modal.querySelector('p');
                        if (description) description.textContent = pesan;
                        modal.classList.remove('hidden');
                    } else if (typeof showToast === 'function') {
                        showToast(pesan, 'error');
                    }
                } catch (error) {
                    console.warn('Polling peringatan gagal:', error);
                } finally {
                    warningState.polling = false;
                }
            }

            function mulaiReceiverPeringatan() {
                if (warningState.timer) clearInterval(warningState.timer);
                warningState.timer = setInterval(cekPeringatanLintasPerangkat, 700);
                cekPeringatanLintasPerangkat();
            }

            mulaiReceiverPeringatan();
            window.addEventListener('beforeunload', function () {
                if (warningState.timer) clearInterval(warningState.timer);
            });
        })();
    </script>

    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html5-qrcode/2.3.8/html5-qrcode.min.js"></script>
    <script>
        let html5QrCode = null;
        let isScanning = false;
        let lastScannedText = "";
        let lastScanTime = 0;

        // PANEL PENGESAHAN HP V1
        const pengesahanMobileRelativeUrl = <?= json_encode($pengesahan_mobile_relative_url, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE) ?>;
        let pengesahanRemoteQrRendered = false;
        let pengesahanRemotePollTimer = null;
        let pengesahanRemotePollBusy = false;

        function getPengesahanMobileUrl() {
            if (!pengesahanMobileRelativeUrl) return '';
            const here = new URL(window.location.href);
            const basePath = here.pathname.substring(0, here.pathname.lastIndexOf('/') + 1);
            return here.origin + basePath + pengesahanMobileRelativeUrl;
        }

        function renderPengesahanRemoteQr() {
            if (pengesahanRemoteQrRendered) return;
            const holder = document.getElementById('pengesahanRemoteQr');
            const url = getPengesahanMobileUrl();
            if (!holder || !url || typeof QRCode === 'undefined') return;

            holder.innerHTML = '';
            new QRCode(holder, {
                text: url,
                width: 210,
                height: 210,
                correctLevel: QRCode.CorrectLevel.M
            });
            pengesahanRemoteQrRendered = true;
        }

        async function copyPengesahanMobileLink() {
            const url = getPengesahanMobileUrl();
            if (!url) return;
            try {
                await navigator.clipboard.writeText(url);
                if (typeof showToast === 'function') showToast('✅ Link scanner HP disalin.', 'success');
            } catch (e) {
                window.prompt('Salin link scanner HP:', url);
            }
        }

        function tampilkanScannerLokal() {
            const remote = document.getElementById('remoteScannerPane');
            const local = document.getElementById('localScannerPane');
            if (remote) remote.classList.add('hidden');
            if (local) local.classList.remove('hidden');
        }

        function kembaliKeQrHp() {
            matikanKameraScanner();
            const remote = document.getElementById('remoteScannerPane');
            const local = document.getElementById('localScannerPane');
            if (local) local.classList.add('hidden');
            if (remote) remote.classList.remove('hidden');
            setTimeout(renderPengesahanRemoteQr, 30);
        }

        async function pollPengesahanRemote() {
            if (pengesahanRemotePollBusy) return;
            const modal = document.getElementById('modalPengesahan');
            if (!modal || modal.classList.contains('hidden')) return;

            pengesahanRemotePollBusy = true;
            try {
                await muatDaftarPengesahan();
            } finally {
                pengesahanRemotePollBusy = false;
            }
        }

        function startPengesahanRemotePolling() {
            stopPengesahanRemotePolling();
            pengesahanRemotePollTimer = setInterval(pollPengesahanRemote, 1000);
        }

        function stopPengesahanRemotePolling() {
            if (pengesahanRemotePollTimer) {
                clearInterval(pengesahanRemotePollTimer);
                pengesahanRemotePollTimer = null;
            }
        }

        function openModalPengesahan() {
            document.getElementById('modalPengesahan').classList.remove('hidden');
            const remote = document.getElementById('remoteScannerPane');
            const local = document.getElementById('localScannerPane');
            if (local) local.classList.add('hidden');
            if (remote) remote.classList.remove('hidden');

            muatDaftarPengesahan();
            setTimeout(renderPengesahanRemoteQr, 50);
            startPengesahanRemotePolling();

            // Kamera lokal TIDAK otomatis menyala.
            // Ia tetap tersedia lewat tombol "Kamera Perangkat Ini".
        }

        function closeModalPengesahan() {
            stopPengesahanRemotePolling();
            matikanKameraScanner();
            document.getElementById('modalPengesahan').classList.add('hidden');
        }

        function mulaiKameraScanner() {
            if (isScanning) return;
            if (!html5QrCode) {
                html5QrCode = new Html5Qrcode("reader");
            }

            const config = { fps: 30, qrbox: { width: 250, height: 250 }, aspectRatio: 1.0 };
            
            html5QrCode.start({ facingMode: "environment" }, config, onScanSuccess, onScanFailure)
            .then(() => {
                isScanning = true;
                const statusInfo = document.getElementById('statusScanInfo');
                if (statusInfo) statusInfo.innerText = "Status Kamera: Siap Memindai (Responsif)";
            }).catch(err => {
                console.error("Gagal membuka kamera:", err);
                const statusInfo = document.getElementById('statusScanInfo');
                if (statusInfo) statusInfo.innerText = "Gagal membuka kamera (Izin diblokir).";
            });
        }

        function matikanKameraScanner() {
            if (html5QrCode && isScanning) {
                html5QrCode.stop().then(() => {
                    isScanning = false;
                    lastScannedText = "";
                    const statusInfo = document.getElementById('statusScanInfo');
                    if (statusInfo) statusInfo.innerText = "Status Kamera: Dimatikan";
                }).catch(err => console.error("Gagal menghentikan kamera:", err));
            }
        }

        function onScanSuccess(decodedText, decodedResult) {
            const currentTime = Date.now();
            if (decodedText === lastScannedText && (currentTime - lastScanTime < 1500)) return;

            lastScannedText = decodedText;
            lastScanTime = currentTime;

            if (navigator.vibrate) navigator.vibrate(100);

            playBeepSound();
            const statusInfo = document.getElementById('statusScanInfo');
            if (statusInfo) statusInfo.innerText = "Memproses Barcode: " + decodedText + "...";
            prosesKirimBarcode(decodedText);
        }

        function onScanFailure(error) {}

        function playBeepSound() {
            try {
                const audioCtx = new (window.AudioContext || window.webkitAudioContext)();
                const oscillator = audioCtx.createOscillator();
                const gainNode = audioCtx.createGain();
                oscillator.type = 'sine';
                oscillator.frequency.setValueAtTime(800, audioCtx.currentTime); 
                gainNode.gain.setValueAtTime(0.1, audioCtx.currentTime);
                oscillator.connect(gainNode);
                gainNode.connect(audioCtx.destination);
                oscillator.start();
                oscillator.stop(audioCtx.currentTime + 0.1); 
            } catch(e) {}
        }

        async function prosesKirimBarcode(barcodeVal) {
            const fd = new FormData();
            fd.append('peserta_id', '<?= $peserta_id_terpilih ?>');
            fd.append('court_id', '<?= $court_id_terpilih ?>');
            fd.append('barcode', barcodeVal);

            try {
                const res = await fetch('proses_scan_pengesahan_fix.php', { method: 'POST', body: fd });
                const data = await res.json();
                const statusInfo = document.getElementById('statusScanInfo');
                
                if(data.status === 'success') {
                    if (typeof showToast === 'function') showToast('✅ ' + data.message, 'success');
                    if (statusInfo) statusInfo.innerText = "Berhasil! Silahkan scan berikutnya.";
                    muatDaftarPengesahan();
                } else {
                    if (typeof showToast === 'function') showToast('⚠ ' + data.message, 'error');
                    if (statusInfo) statusInfo.innerText = "Gagal: " + data.message;
                }
            } catch(err) {
                if (typeof showToast === 'function') showToast('Kesalahan jaringan saat memproses scan.', 'error');
                const statusInfo = document.getElementById('statusScanInfo');
                if (statusInfo) statusInfo.innerText = "Kesalahan jaringan.";
            }
        }

        async function muatDaftarPengesahan() {
            const containerMerah = document.getElementById('listPihakMerah');
            const containerPutih = document.getElementById('listPihakPutih');
            const containerWasit = document.getElementById('listPihakWasit');

            try {
                const res = await fetch(`api_get_pengesahan.php?peserta_id=<?= $peserta_id_terpilih ?>`);
                const data = await res.json();
                
                if(data.status === 'success' && Array.isArray(data.items) && data.items.length > 0) {
                    let htmlMerah = '';
                    let htmlPutih = '';
                    let htmlWasit = '';

                    data.items.forEach(item => {
                        let roleValue = String(item.role || '');
                        let parts = roleValue.split('|');
                        let kategori = parts[0] || 'merah';
                        let realRole = parts[1] || roleValue || 'Pihak';

                        let cardHtml = `
                            <div class="bg-slate-900 border border-slate-800 p-2 rounded-lg flex justify-between items-center">
                                <div>
                                    <span class="font-bold text-white uppercase text-[11px]">${item.identifier || '-'}</span>
                                    <span class="block text-[9px] text-amber-400 uppercase font-extrabold">${realRole}</span>
                                </div>
                                <span class="text-emerald-400 text-[10px] font-bold">✅ SETUJU</span>
                            </div>
                        `;

                        if(kategori === 'merah') htmlMerah += cardHtml;
                        else if(kategori === 'putih') htmlPutih += cardHtml;
                        else if(kategori === 'wasit') htmlWasit += cardHtml;
                        else htmlMerah += cardHtml;
                    });

                    if (containerMerah) containerMerah.innerHTML = htmlMerah || '<div class="text-slate-500 italic text-xs">Belum ada dari kubu merah.</div>';
                    if (containerPutih) containerPutih.innerHTML = htmlPutih || '<div class="text-slate-500 italic text-xs">Belum ada dari kubu putih.</div>';
                    if (containerWasit) containerWasit.innerHTML = htmlWasit || '<div class="text-slate-500 italic text-xs text-center py-6">Belum ada wasit yang scan.</div>';
                } else {
                    if (containerMerah) containerMerah.innerHTML = '<div class="text-slate-500 italic text-xs">Belum ada dari kubu merah.</div>';
                    if (containerPutih) containerPutih.innerHTML = '<div class="text-slate-500 italic text-xs">Belum ada dari kubu putih.</div>';
                    if (containerWasit) containerWasit.innerHTML = '<div class="text-slate-500 italic text-xs text-center py-6">Belum ada wasit yang scan.</div>';
                }
            } catch(e) {
                console.error("Gagal memuat daftar pengesahan:", e);
            }
        }
    </script>
</body>
</html>