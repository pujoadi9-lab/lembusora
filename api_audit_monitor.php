<?php
// api_audit_monitor.php
// Endpoint read-only dan ringan untuk Monitor Court pada Audit Wasit.
// Tidak membuat/mengubah tabel, tidak menyentuh scoring, dan tidak menahan session lock.

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/config.php';

$isAdmin = !empty($_SESSION['admin_logged_in']);
$special = $_SESSION['koordinator_wasit_auth'] ?? null;
$isSpecial = is_array($special) && !empty($special['is_logged_in']);
$role = $isSpecial ? strtolower(trim((string)($special['role'] ?? 'koordinator'))) : '';
$isAbritase = $isSpecial && $role === 'abritase';
$isKoordinator = $isSpecial && !$isAbritase;

if (!$isAdmin && !$isSpecial) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'Akses tidak valid.']);
    exit;
}

$scopeCourt = 0;
if ($isKoordinator) {
    $scopeCourt = max(1, (int)($special['court_id'] ?? 1));
}

// Lepaskan lock secepat mungkin supaya endpoint ini tidak pernah menghambat request pertandingan.
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

try {
    $jumlahCourt = 1;
    try {
        $stCfg = $pdo->query("SELECT jumlah_court FROM config_jadwal WHERE id = 1 LIMIT 1");
        $jumlahCourt = max(1, (int)($stCfg->fetchColumn() ?: 1));
    } catch (Throwable $e) {}

    if ($scopeCourt > 0) {
        $courtIds = [$scopeCourt];
    } else {
        $courtIds = range(1, $jumlahCourt);
    }

    $courtMap = [];
    foreach ($courtIds as $courtId) {
        $courtMap[$courtId] = [
            'court_id' => $courtId,
            'matras_label' => chr(64 + min(26, max(1, $courtId))),
            'session' => [
                'peserta_id' => 0,
                'kategori' => '',
                'nama_merah' => '',
                'kontingen_merah' => '',
                'nama_putih' => '',
                'kontingen_putih' => '',
                'is_randori' => 0,
                'is_published' => 0,
                'active_corner' => 'merah',
                'updated_at' => null,
            ],
            'judges' => [],
            'judge_count' => 0,
        ];
        for ($i = 1; $i <= 5; $i++) {
            $courtMap[$courtId]['judges'][$i] = [
                'posisi' => $i,
                'nama' => '',
                'login_at' => null,
                'tercatat' => false,
            ];
        }
    }

    if ($courtIds) {
        $ph = implode(',', array_fill(0, count($courtIds), '?'));

        // Query 1: state pertandingan aktif per Court. Primary key session_matras = court_id.
        try {
            $stSession = $pdo->prepare("SELECT court_id, peserta_id, kategori, nama_merah, kontingen_merah,
                                              nama_putih, kontingen_putih, is_randori, is_published,
                                              active_corner, updated_at
                                       FROM session_matras
                                       WHERE court_id IN ($ph)");
            $stSession->execute($courtIds);
            foreach ($stSession->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $cid = (int)($row['court_id'] ?? 0);
                if (!isset($courtMap[$cid])) continue;
                $courtMap[$cid]['session'] = [
                    'peserta_id' => (int)($row['peserta_id'] ?? 0),
                    'kategori' => trim((string)($row['kategori'] ?? '')),
                    'nama_merah' => trim((string)($row['nama_merah'] ?? '')),
                    'kontingen_merah' => trim((string)($row['kontingen_merah'] ?? '')),
                    'nama_putih' => trim((string)($row['nama_putih'] ?? '')),
                    'kontingen_putih' => trim((string)($row['kontingen_putih'] ?? '')),
                    'is_randori' => (int)($row['is_randori'] ?? 0),
                    'is_published' => (int)($row['is_published'] ?? 0),
                    'active_corner' => strtolower(trim((string)($row['active_corner'] ?? 'merah'))),
                    'updated_at' => $row['updated_at'] ?? null,
                ];
            }
        } catch (Throwable $e) {
            // Monitor tetap hidup bila instalasi lama belum memiliki salah satu kolom session.
        }

        // Query 2A: bila Panel Wasit aktif, slot resmi Court menjadi sumber identitas utama.
        // Sangat ringan: maksimum 5 baris per Court dan polling monitor hanya 15 detik.
        try {
            $stPanel = $pdo->prepare("SELECT a.court_id,a.posisi_juri,a.assigned_at,w.nama AS nama_wasit
                                      FROM wasit_panel_assignment a
                                      INNER JOIN daftar_wasit w ON w.id=a.wasit_id
                                      WHERE a.court_id IN ($ph) AND a.wasit_id IS NOT NULL
                                      ORDER BY a.court_id,a.posisi_juri");
            $stPanel->execute($courtIds);
            foreach ($stPanel->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $cid=(int)($row['court_id']??0); $pos=(int)($row['posisi_juri']??0);
                if (!isset($courtMap[$cid]) || $pos<1 || $pos>5) continue;
                $nama=trim((string)($row['nama_wasit']??''));
                if ($nama==='') continue;
                $courtMap[$cid]['judges'][$pos] = [
                    'posisi'=>$pos,'nama'=>$nama,'login_at'=>$row['assigned_at']??null,'tercatat'=>true,'source'=>'panel_assignment'
                ];
            }
        } catch (Throwable $e) {}

        // Query 2B fallback: log login terbaru hanya mengisi slot yang belum memiliki assignment resmi.
        // Ini bukan heartbeat, sehingga UI tidak boleh menyebutnya "online".
        try {
            $codes = array_map(fn($id) => 'COURT-' . (int)$id, $courtIds);
            $phCode = implode(',', array_fill(0, count($codes), '?'));
            $stLog = $pdo->prepare("SELECT id, court_kode, posisi_wasit, posisi_juri, nama_wasit,
                                           COALESCE(login_at, created_at) AS waktu_login
                                    FROM wasit_sessions_log
                                    WHERE court_kode IN ($phCode)
                                    ORDER BY id DESC
                                    LIMIT 500");
            $stLog->execute($codes);
            foreach ($stLog->fetchAll(PDO::FETCH_ASSOC) as $row) {
                if (!preg_match('/COURT-(\d+)/i', (string)($row['court_kode'] ?? ''), $mc)) continue;
                $cid = (int)$mc[1];
                if (!isset($courtMap[$cid])) continue;

                $pos = (int)($row['posisi_juri'] ?? 0);
                if ($pos < 1 || $pos > 5) {
                    if (preg_match('/JURI\s*(\d+)/i', (string)($row['posisi_wasit'] ?? ''), $mp)) {
                        $pos = (int)$mp[1];
                    }
                }
                if ($pos < 1 || $pos > 5) continue;
                if (!empty($courtMap[$cid]['judges'][$pos]['tercatat'])) continue; // baris pertama = login terbaru

                $nama = trim((string)($row['nama_wasit'] ?? ''));
                if ($nama === '') continue;
                $courtMap[$cid]['judges'][$pos] = [
                    'posisi' => $pos,
                    'nama' => $nama,
                    'login_at' => $row['waktu_login'] ?? null,
                    'tercatat' => true,
                    'source' => 'login_log',
                ];
            }
        } catch (Throwable $e) {
            // Tidak boleh mengganggu monitor pertandingan bila log belum tersedia.
        }
    }

    foreach ($courtMap as &$court) {
        $court['judges'] = array_values($court['judges']);
        $court['judge_count'] = count(array_filter($court['judges'], fn($j) => !empty($j['tercatat'])));
    }
    unset($court);

    echo json_encode([
        'status' => 'success',
        'generated_at' => date('Y-m-d H:i:s'),
        'poll_seconds' => 15,
        'scope_court' => $scopeCourt,
        'courts' => array_values($courtMap),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Monitor Court belum dapat dibaca.']);
}
