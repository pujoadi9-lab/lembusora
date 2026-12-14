<?php
// V22: buffer output sejak awal agar warning/notice PHP tidak merusak JSON AJAX.
if (ob_get_level() === 0) {
    ob_start();
}
/**
 * dashboard_wasit.php - Dashboard Penilaian Wasit/Juri Shorinji Kempo
 * Portal Kejuaraan Shorinji Kempo
 * MASSKENSHI V26.2 TANDOKU REFRESH GUARD DB-COMPATIBLE + V26.1.
 * - Fix utama: get_existing_embu_score Tandoku tidak lagi ORDER BY penilaian_sementara.id karena kolom itu tidak ada.
 * - Guard refresh sekarang benar-benar bisa membaca nilai Tandoku yang sudah tersimpan.
 * MASSKENSHI V26.1 HARD SERVER GUARD AFTER REFRESH + V26.
 * - Form nilai TIDAK BOLEH dibuka jika server sudah memiliki nilai valid Juri ini untuk partai/sudut aktif.
 * - Guard dijalankan sebelum aktifkanFormPenilaian(), termasuk setelah browser refresh.
 * - Form hanya terbuka lagi bila partai/sudut berbeda atau nilai dibongkar Panitera.
 * MASSKENSHI V26 POST-SUBMIT STANDBY GUARD + V25.1 RIWAYAT NILAI KELAS DB-COMPATIBLE.
 * - Setelah nilai terverifikasi, refresh tidak boleh membuka form partai/sudut yang sama.
 * - Server check dilakukan sebelum form scoring dibuka; Bongkar Nilai tetap dapat membuka kembali form.
 * MASSKENSHI V25.1 RIWAYAT NILAI KELAS DB-COMPATIBLE + V25 + V24 RESPONSIVE UI SAFE.
 * - V25.1 menghapus ketergantungan pada kolom penilaian_sementara.id karena schema aktif tidak memilikinya.
 * - V25 menambah fitur READ-ONLY riwayat nilai Juri pada kelas yang sama: Nomor Urut X + Nilai Total.
 * - V24 hanya memperbaiki responsive layout/presentation; tidak mengubah scoring, AJAX, polling, assignment, draft, submit, atau database.
 * - Untuk TANDOKU, reopen setelah BONGKAR memeriksa seluruh sudut legacy; jika tidak ada nilai, form otomatis terbuka lagi.
 * - Response AJAX penilaian dijaga JSON murni agar warning/notice PHP tidak memalsukan status gagal verifikasi.
 * - Read-back setelah COMMIT dicoba beberapa kali singkat sebelum menyatakan SAVE_NOT_VERIFIED.
 * - Jika Panitera membongkar nilai Juri, perangkat Juri mendeteksi row server dibuka kembali dan form menilai ulang otomatis.
 * - Wasit yang dipinjam ke Court lain otomatis mengikuti assignment global terbaru tanpa perlu login ulang.
 * - Saat assignment berpindah Court, dashboard mengubah konteks Court dan refresh otomatis.
 * Basis V18 AUTO-SAVE DRAFT NILAI WASIT.
 * - Setiap perubahan 10 komponen otomatis disimpan lokal per Court/Juri/Partai/Sudut.
 * - KIRIM belum dianggap berhasil sampai server SELECT ulang nilai yang baru di-COMMIT.
 * - Browser hanya menghapus draft setelah nilai terverifikasi tersimpan dengan K/T yang sama.
 * - Bila response hilang/refresh/error sebelum verifikasi, draft terakhir tetap dipulihkan.
 * - Setelah submit terverifikasi, pagehide/beforeunload dilarang membuat draft lama kembali.
 * Optimasi Resource B1 tetap: no runtime DDL + non-overlap adaptive polling.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once 'config.php';
require_once __DIR__ . '/wasit_panel_lib.php';


// MASSKENSHI V15 - JUMLAH JURI EMBU AUTHORITATIVE (3 / 5)
$jumlah_juri_embu_aktif = 5;
try {
    $stJuriCfg = $pdo->prepare("SELECT setting_value FROM pengaturan_sistem WHERE setting_key='jumlah_juri_embu' LIMIT 1");
    $stJuriCfg->execute();
    $jv = (int)($stJuriCfg->fetchColumn() ?: 5);
    if (in_array($jv, [3,5], true)) $jumlah_juri_embu_aktif = $jv;
} catch (Throwable $e) {
    $jumlah_juri_embu_aktif = 5;
}

// Validasi ketat sesi login wasit
$wasit_aktif = $_SESSION['wasit_auth'] ?? null;
if (!$wasit_aktif || empty($wasit_aktif['is_logged_in'])) {
    header("Location: wasit_auth.php");
    exit;
}


// MASSKENSHI V15 SECURITY - token POST same-origin
if (empty($_SESSION['wasit_auth']['csrf_token']) || !is_string($_SESSION['wasit_auth']['csrf_token'])) {
    $_SESSION['wasit_auth']['csrf_token'] = bin2hex(random_bytes(32));
    $wasit_aktif = $_SESSION['wasit_auth'];
}
$wasit_csrf_token = (string)($_SESSION['wasit_auth']['csrf_token'] ?? '');

function mkWasitValidateCsrf(array $data, string $expected): void {
    $provided = trim((string)($_SERVER['HTTP_X_CSRF_WASIT'] ?? ($data['csrf_token'] ?? '')));
    if ($expected === '' || $provided === '' || !hash_equals($expected, $provided)) {
        throw new RuntimeException('Token keamanan perangkat Wasit/Juri tidak valid. Silakan reload dashboard.');
    }
}


/**
 * V22 — kirim JSON bersih.
 *
 * Semua notice/warning yang sempat tercetak ke output buffer dibuang dari body
 * response dan ditulis ke error_log. Error logika tetap dikembalikan di field message.
 */
function mkWasitJsonV22(array $payload, int $httpStatus = 200): void {
    $noise = '';
    if (ob_get_level() > 0) {
        $noise = (string)ob_get_contents();
        @ob_clean();
    }

    if (trim($noise) !== '') {
        $preview = preg_replace('/\s+/u', ' ', strip_tags($noise));
        error_log('[MASSKENSHI V22 AJAX OUTPUT] '.mb_substr((string)$preview, 0, 800, 'UTF-8'));
    }

    if (!headers_sent()) {
        http_response_code($httpStatus);
        header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
    }

    echo json_encode($payload, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
}


function mkWasitGlobalAssignment(PDO $pdo, int $wasitId): array {
    if ($wasitId <= 0) return ['active'=>false,'court_id'=>0,'posisi_juri'=>0,'assignment_version'=>0];
    try {
        $st = $pdo->prepare("
            SELECT court_id,posisi_juri,assignment_version,assigned_at
            FROM wasit_panel_assignment
            WHERE wasit_id=?
            ORDER BY assigned_at DESC,assignment_version DESC,court_id ASC,posisi_juri ASC
            LIMIT 1
        ");
        $st->execute([$wasitId]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        if (!$r) return ['active'=>false,'court_id'=>0,'posisi_juri'=>0,'assignment_version'=>0];

        return [
            'active'=>true,
            'court_id'=>max(1,(int)($r['court_id'] ?? 1)),
            'posisi_juri'=>max(1,(int)($r['posisi_juri'] ?? 1)),
            'assignment_version'=>(int)($r['assignment_version'] ?? 0),
        ];
    } catch (Throwable $e) {
        return ['active'=>false,'court_id'=>0,'posisi_juri'=>0,'assignment_version'=>0];
    }
}

// V20: assignment panel mengalahkan Court saat login.
// Ini membuat Wasit pinjaman tidak perlu logout/login ulang saat dipindah Koordinator.
$globalAssignV20 = mkWasitGlobalAssignment($pdo, max(0,(int)($wasit_aktif['wasit_id'] ?? 0)));
if (!empty($globalAssignV20['active'])) {
    $gCourtV20 = (int)$globalAssignV20['court_id'];
    $gPosV20 = (int)$globalAssignV20['posisi_juri'];

    $wasit_aktif['court_id'] = $gCourtV20;
    $wasit_aktif['court_kode'] = 'COURT-'.$gCourtV20;
    $wasit_aktif['posisi_juri'] = $gPosV20;
    $wasit_aktif['posisi_wasit'] = 'JURI '.$gPosV20;
    $wasit_aktif['assignment_version'] = (int)($globalAssignV20['assignment_version'] ?? 0);

    if (session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION['wasit_auth']['court_id'] = $gCourtV20;
        $_SESSION['wasit_auth']['court_kode'] = 'COURT-'.$gCourtV20;
        $_SESSION['wasit_auth']['posisi_juri'] = $gPosV20;
        $_SESSION['wasit_auth']['posisi_wasit'] = 'JURI '.$gPosV20;
        $_SESSION['wasit_auth']['assignment_version'] = (int)($globalAssignV20['assignment_version'] ?? 0);
    }
}

// Endpoint ringan untuk dashboard yang sedang MENUNGGU.
// Jika Koordinator memindahkan Wasit ke Court lain, JS akan reload ke Court assignment baru.
if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['action'] ?? '') === 'resolve_global_assignment') {
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    $ga = mkWasitGlobalAssignment($pdo, max(0,(int)($wasit_aktif['wasit_id'] ?? 0)));
    echo json_encode(['status'=>'success','assignment'=>$ga], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    exit;
}

// ALUR PENUGASAN REALTIME V7:
// 1) Login selalu MENUNGGU PENUGASAN.
// 2) Koordinator menekan SIMPAN PENUGASAN / pergantian -> W1-W5 aktif.
// 3) Form nilai HANYA terbuka bila PANGGIL KE MATRAS berstatus ACTIVE.
// 4) Setelah KIRIM nilai -> kembali MENUNGGU PENUGASAN.
// 5) Komposisi Waza direfresh setiap konteks peserta/sudut baru.

// OPTIMASI RESOURCE B1:
// Schema penilaian_sementara sudah diverifikasi dari struktur database aktif.
// Jangan menjalankan CREATE/ALTER TABLE pada request dashboard pertandingan.

// Tangani permintaan AJAX untuk submit nilai juri langsung di dashboard_wasit.php
$input_json = json_decode(file_get_contents('php://input'), true);
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ((isset($_POST['action']) && $_POST['action'] === 'submit_nilai') || (isset($input_json['action']) && $input_json['action'] === 'submit_nilai') || isset($input_json['peserta_id'], $input_json['posisi_juri']))) {
    try {
        $data = $input_json ?? $_POST;
        mkWasitValidateCsrf($data, $wasit_csrf_token);
        $session_court_id = max(1, (int)($wasit_aktif['court_id'] ?? 1));
        $court_id = (int)($data['court_id'] ?? $session_court_id);
        $posisi_juri = (int)($data['posisi_juri'] ?? 0);
        $peserta_id = (int)($data['peserta_id'] ?? 0);

        if ($posisi_juri < 1 || $posisi_juri > $jumlah_juri_embu_aktif) {
            throw new RuntimeException('Posisi Juri tidak aktif pada konfigurasi '.$jumlah_juri_embu_aktif.' Juri.');
        }
        $wasit_id_panel = max(0, (int)($wasit_aktif['wasit_id'] ?? 0));
        if ($court_id !== $session_court_id) {
            throw new RuntimeException('Court pada perangkat tidak sesuai dengan sesi login Wasit/Juri.');
        }
        if ($wasit_id_panel <= 0) {
            throw new RuntimeException('Identitas master Wasit/Juri tidak tersedia. Silakan login ulang.');
        }
        
        $sudut = strtolower(trim($data['sudut'] ?? 'merah')); 
        if (!in_array($sudut, ['merah', 'putih', 'aka', 'shiro'])) {
            $sudut = 'merah';
        }
        if ($sudut === 'aka') $sudut = 'merah';
        if ($sudut === 'shiro') $sudut = 'putih';

        $nilai_komposisi = (float)($data['nilai_komposisi'] ?? 0); // K = total 10 komponen
        $nilai_teknik = (float)($data['nilai_teknik'] ?? 0);       // T = total 6 Waza
        $kt_version = (int)($data['kt_version'] ?? 0);

        if ($peserta_id <= 0) {
            throw new Exception('ID Peserta / Partai tidak valid.');
        }
        // EMBU K/T FIX V1: cegah dashboard lama (K=6 Waza, T=4 ekspresi) mengirim data.
        if ($kt_version !== 2) {
            throw new Exception('Format penilaian pada perangkat ini sudah lama. Silakan refresh/reload Dashboard Wasit sebelum mengirim nilai.');
        }
        // KOMPOSISI WAZA ZERO FLOOR V1:
        // - 6 komponen Waza boleh dikurangi sampai 0.0 per komponen -> T boleh 0..60.
        // - 4 komponen Ekspresi & Kerapian tetap 6.0..10.0 -> kontribusi ke K wajib 24..40.
        // Karena K = T + Ekspresi, validasi server menjaga selisih K-T tetap 24..40.
        $nilai_ekspresi = $nilai_komposisi - $nilai_teknik;
        if (
            $nilai_komposisi < 24 || $nilai_komposisi > 100 ||
            $nilai_teknik < 0 || $nilai_teknik > 60 ||
            $nilai_teknik > $nilai_komposisi ||
            $nilai_ekspresi < 24 || $nilai_ekspresi > 40
        ) {
            throw new Exception('Format nilai K/T tidak valid. Waza boleh 0.0-10.0 per komponen (T 0-60), sedangkan 4 Ekspresi & Kerapian tetap 6.0-10.0 per komponen.');
        }

        // Nilai tidak menulis session. Lepaskan lock sebelum query DB agar request realtime lain tidak antre.
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        // PANEL WASIT V10: server adalah sumber kebenaran posisi lintas Court.
        // Tidak memakai versi penugasan sebagai tiket sesi. Jika saat KIRIM nama
        // Wasit tidak lagi memegang slot W1-W5 pada Court ini, server menolak.
        mwPanelValidateActiveJudge($pdo, $court_id, $wasit_id_panel, $posisi_juri);

        // NILAI SEKALI V10:
        // Baris 0/0 dapat dibuat oleh sinkronisasi Input Penilaian sebagai placeholder.
        // Placeholder BUKAN berarti Juri sudah menilai. Tetapi bila sudah ada K/T yang
        // valid, nilai tersebut FINAL dari sisi perangkat Wasit dan tidak boleh ditimpa.
        $pdo->beginTransaction();
        $stExisting = $pdo->prepare("SELECT nilai_komposisi, nilai_teknik
                                     FROM penilaian_sementara
                                     WHERE court_id=? AND posisi_juri=? AND peserta_id=? AND sudut=?
                                     LIMIT 1 FOR UPDATE");
        $stExisting->execute([$court_id, $posisi_juri, $peserta_id, $sudut]);
        $existing = $stExisting->fetch(PDO::FETCH_ASSOC) ?: null;
        $existingK = $existing ? (float)($existing['nilai_komposisi'] ?? 0) : 0.0;
        $existingT = $existing ? (float)($existing['nilai_teknik'] ?? 0) : 0.0;
        $existingEkspresi = $existingK - $existingT;
        $existingValid = $existing
            && $existingK >= 24 && $existingK <= 100
            && $existingT >= 0 && $existingT <= 60
            && $existingT <= $existingK
            && $existingEkspresi >= 24 && $existingEkspresi <= 40;

        if ($existingValid) {
            $pdo->rollBack();
            mkWasitJsonV22([
                'status' => 'already_scored',
                'code' => 'ALREADY_SCORED',
                'verified' => true,
                'message' => 'Server mengonfirmasi nilai peserta/sudut ini sudah tersimpan.',
                'nilai_komposisi' => $existingK,
                'nilai_teknik' => $existingT,
                'stored_k' => $existingK,
                'stored_t' => $existingT,
            ]);
            exit;
        }

        if ($existing) {
            // Isi placeholder 0/0 tanpa membuat row baru.
            $stmt = $pdo->prepare("UPDATE penilaian_sementara
                                   SET nilai_komposisi=?, nilai_teknik=?
                                   WHERE court_id=? AND posisi_juri=? AND peserta_id=? AND sudut=?");
            $stmt->execute([$nilai_komposisi, $nilai_teknik, $court_id, $posisi_juri, $peserta_id, $sudut]);
        } else {
            $stmt = $pdo->prepare("INSERT INTO penilaian_sementara
                (court_id, posisi_juri, peserta_id, sudut, nilai_komposisi, nilai_teknik)
                VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->execute([$court_id, $posisi_juri, $peserta_id, $sudut, $nilai_komposisi, $nilai_teknik]);
        }
        $pdo->commit();

        // V19 VERIFIED SEND:
        // Jangan pernah mengatakan "berhasil" hanya karena INSERT/UPDATE tidak error.
        // Baca balik baris yang sama setelah COMMIT dan pastikan K/T persis sama
        // dengan payload Juri. Tabel inilah yang dibaca Panitera.
        $stVerifyStored = $pdo->prepare("SELECT nilai_komposisi, nilai_teknik
                                        FROM penilaian_sementara
                                        WHERE court_id=? AND posisi_juri=? AND peserta_id=? AND sudut=?
                                        LIMIT 1");

        $verifiedRow = null;
        $verifiedK = NAN;
        $verifiedT = NAN;
        $writeVerified = false;
        $verifyAttempt = 0;

        // V22: pada shared hosting / DB proxy, beri kesempatan read-after-write
        // beberapa puluh milidetik tanpa meminta Juri menekan KIRIM dua kali.
        for ($verifyAttempt = 1; $verifyAttempt <= 4; $verifyAttempt++) {
            $stVerifyStored->execute([$court_id, $posisi_juri, $peserta_id, $sudut]);
            $verifiedRow = $stVerifyStored->fetch(PDO::FETCH_ASSOC) ?: null;
            $verifiedK = $verifiedRow ? (float)($verifiedRow['nilai_komposisi'] ?? 0) : NAN;
            $verifiedT = $verifiedRow ? (float)($verifiedRow['nilai_teknik'] ?? 0) : NAN;

            $writeVerified = $verifiedRow
                && is_finite($verifiedK)
                && is_finite($verifiedT)
                && abs($verifiedK - $nilai_komposisi) < 0.001
                && abs($verifiedT - $nilai_teknik) < 0.001;

            if ($writeVerified) break;
            if ($verifyAttempt < 4) usleep(60000);
        }

        if (!$writeVerified) {
            mkWasitJsonV22([
                'status' => 'verification_failed',
                'code' => 'SAVE_NOT_VERIFIED',
                'verified' => false,
                'message' => 'Nilai sudah diproses tetapi read-back database belum sama dengan nilai yang dikirim. Draft tetap dipertahankan.',
                'expected_k' => $nilai_komposisi,
                'expected_t' => $nilai_teknik,
                'stored_k' => $verifiedRow ? $verifiedK : null,
                'stored_t' => $verifiedRow ? $verifiedT : null,
                'verify_attempts' => $verifyAttempt,
            ]);
            exit;
        }

        // Baru setelah read-back cocok, browser boleh menghapus draft dan masuk standby.
        mkWasitJsonV22([
            'status' => 'success',
            'verified' => true,
            'message' => "Nilai sudut $sudut dari Juri $posisi_juri berhasil disimpan dan terverifikasi.",
            'stored_k' => $verifiedK,
            'stored_t' => $verifiedT,
            'verify_attempts' => $verifyAttempt,
            'next_state' => 'menunggu_penugasan'
        ]);
    } catch (Throwable $e) {
        if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
            try { $pdo->rollBack(); } catch (Throwable $rollbackError) {}
        }

        $message = $e->getMessage();
        $mysqlCode = 0;
        if ($e instanceof PDOException && is_array($e->errorInfo ?? null)) {
            $mysqlCode = (int)($e->errorInfo[1] ?? 0);
        }

        // V10: database lama memakai PRIMARY KEY tanpa kolom sudut:
        // (court_id,posisi_juri,peserta_id). Setelah MERAH tersimpan, PUTIH
        // akan bentrok walaupun uniq_penilaian_sudut sudah benar. Berikan pesan
        // operasional yang jelas dan jangan biarkan transaksi menggantung.
        if ($mysqlCode === 1062 && stripos($message, "for key 'PRIMARY'") !== false) {
            $message = 'Struktur database penilaian masih format lama (PRIMARY KEY belum membedakan PITA MERAH dan PITA PUTIH). Jalankan sekali file MIGRASI_PENILAIAN_MERAH_PUTIH.sql melalui phpMyAdmin, lalu ulangi penilaian PITA PUTIH.';
        }

        $httpStatusV22 = ($e instanceof PDOException) ? 500 : 409;
        mkWasitJsonV22([
            'status' => 'error',
            'verified' => false,
            'message' => $message,
            'code' => ($e instanceof PDOException) ? 'DB_ERROR' : 'SUBMIT_REJECTED'
        ], $httpStatusV22);
    }
    exit;
}

// Posisi Juri dikendalikan oleh Koordinator/Abritase melalui Panel Wasit.
// Endpoint lama dipertahankan sebagai penolakan eksplisit agar perangkat/browser lama tidak dapat memindahkan posisi sendiri.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'ganti_posisi') {
    header('Content-Type: application/json');
    echo json_encode(['status'=>'error','message'=>'Posisi Juri dikendalikan Koordinator Wasit. Perubahan posisi dari perangkat Juri dinonaktifkan.']);
    exit;
}

// MASSKENSHI V20 - LIVE POSITION + COURT SYNC FROM GLOBAL PANEL
try {
    $v20WasitId = max(0, (int)($wasit_aktif['wasit_id'] ?? 0));
    if ($v20WasitId > 0) {
        $v20Assignment = mkWasitGlobalAssignment($pdo, $v20WasitId);

        if (!empty($v20Assignment['active'])) {
            $v20Court = max(1,(int)($v20Assignment['court_id'] ?? 1));
            $v20Posisi = (int)($v20Assignment['posisi_juri'] ?? 0);

            $wasit_aktif['court_id'] = $v20Court;
            $wasit_aktif['court_kode'] = 'COURT-'.$v20Court;
            $wasit_aktif['assignment_version'] = (int)($v20Assignment['assignment_version'] ?? 0);

            if ($v20Posisi >= 1 && $v20Posisi <= $jumlah_juri_embu_aktif) {
                $wasit_aktif['posisi_juri'] = $v20Posisi;
                $wasit_aktif['posisi_wasit'] = 'JURI '.$v20Posisi;
            } else {
                $wasit_aktif['posisi_juri'] = 0;
                $wasit_aktif['posisi_wasit'] = 'MENUNGGU PENUGASAN';
            }
        } else {
            $wasit_aktif['posisi_juri'] = 0;
            $wasit_aktif['posisi_wasit'] = 'MENUNGGU PENUGASAN';
        }
    }
} catch (Throwable $e) {
    // Fallback ke konteks session terakhir.
}

// Semua request setelah titik ini hanya membaca identitas sesi yang sudah disalin ke $wasit_aktif.
// Lepaskan session lock sedini mungkin agar dashboard juri tidak saling menunggu.
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

$court_id = (int)($wasit_aktif['court_id'] ?? 1);
$court_kode = htmlspecialchars($wasit_aktif['court_kode'] ?? "COURT-$court_id");
$matras_label = chr(64 + $court_id);
$posisi_juri_statis = max(0, (int)($wasit_aktif['posisi_juri'] ?? 0));
$posisi_wasit_teks = htmlspecialchars($wasit_aktif['posisi_wasit'] ?? ($posisi_juri_statis > 0 ? "JURI $posisi_juri_statis" : 'MENUNGGU PENUGASAN'));
$nama_wasit = htmlspecialchars($wasit_aktif['nama_wasit'] ?? "Wasit / Juri Shorinji Kempo");

$court_id_wasit = $_GET['court_id'] ?? $court_id;
$active_peserta_id = 0;

$step_nilai_db = 0.5;
try {
    $stmt_step = $pdo->query("SELECT step_nilai FROM config_jadwal WHERE id = 1");
    if ($row_step = $stmt_step->fetch(PDO::FETCH_ASSOC)) {
        $step_nilai_db = (float)($row_step['step_nilai'] ?? 0.5);
    }
} catch (\Throwable $e) {}

try {
    $st_active = $pdo->prepare("SELECT peserta_id FROM session_matras WHERE court_id = ? LIMIT 1");
    $st_active->execute([$court_id_wasit]);
    $active_peserta_id = (int)$st_active->fetchColumn();
} catch (\Throwable $e) {}

$waza_merah = [];
$waza_putih = [];
$kriteria_teknik = [
    "Rangkaian, Irama, Harmoni",
    "Tai Gamae, Kuda-kuda, Keindahan",
    "Energi, Kiai, Ketrampilan",
    "Nafas, Pandangan Mata, Zanshin"
];

/**
 * Mengambil komposisi Waza langsung dari pemetaan_by_name berdasarkan
 * kategori + kontingen + (bila tersedia) nama atlet.
 *
 * Ini sengaja tidak bergantung hanya pada rundown_detail, karena untuk
 * Embu beregu nama peserta di rundown dapat berupa nama kontingen/regu,
 * sedangkan Waza disimpan pada pemetaan_by_name tahap pendaftaran.
 */

/**
 * WAZA SINGLE SOURCE V12
 * Dashboard Wasit WAJIB memakai resolver yang sama dengan input_penilaian.php.
 * Jadi panel Komposisi Waza pada Panitera dan 6 Waza pada perangkat Wasit
 * selalu berasal dari baris pemetaan_by_name yang sama.
 */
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

if (!function_exists('resolveWazaDashboard')) {
    function resolveWazaDashboard(PDO $pdo, array $context, string $corner): array {
        $fallback = [];
        for ($i = 1; $i <= 6; $i++) {
            $fallback[$i - 1] = "Susunan Waza Ke-$i (Belum Diisi)";
        }

        $pesertaId = (int)($context['peserta_id'] ?? $context['id'] ?? 0);
        if ($pesertaId <= 0) return $fallback;

        try {
            // SAMA PERSIS DENGAN input_penilaian.php:
            // identitas Waza selalu dibaca dari rundown_detail aktif.
            $stRd = $pdo->prepare("SELECT * FROM rundown_detail WHERE id = ? LIMIT 1");
            $stRd->execute([$pesertaId]);
            $rdData = $stRd->fetch(PDO::FETCH_ASSOC);
            if (!$rdData) return $fallback;

            $mappingRows = [];
            try {
                $stMap = $pdo->query("
                    SELECT p.*, k.nama_kontingen as nama_kontingen
                    FROM pemetaan_by_name p
                    LEFT JOIN kontingen k ON p.kontingen_id = k.id
                ");
                $mappingRows = $stMap->fetchAll(PDO::FETCH_ASSOC);
            } catch (Throwable $e) {
                $stMap = $pdo->query("SELECT * FROM pemetaan_by_name");
                $mappingRows = $stMap->fetchAll(PDO::FETCH_ASSOC);
            }

            $sameAsInput = getWazaByEntity($pdo, $rdData, $corner, $mappingRows);

            // getWazaByEntity() milik input_penilaian menggunakan index 1..6,
            // sedangkan kartu Dashboard memakai array 0..5.
            $out = [];
            for ($i = 1; $i <= 6; $i++) {
                $v = trim((string)($sameAsInput[$i] ?? ''));
                $out[$i - 1] = ($v !== '') ? $v : $fallback[$i - 1];
            }
            return $out;
        } catch (Throwable $e) {
            return $fallback;
        }
    }
}

// Ambil session matras lengkap sebagai sumber konteks aktif.
$active_session_row = [];
try {
    $stSessionFull = $pdo->prepare("SELECT * FROM session_matras WHERE court_id = ? LIMIT 1");
    $stSessionFull->execute([$court_id_wasit]);
    $active_session_row = $stSessionFull->fetch(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
    $active_session_row = [];
}

// ==========================================================
// PRESENSI KHUSUS JURI 1 - EMBU (CHECKING SEDERHANA)
// Hanya menampilkan: nama kelas, nama kontingen, dan nama atlet.
// Tidak menampilkan G-x, urutan main, status, skor, atau informasi penilaian.
// ==========================================================
if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['action'] ?? '') === 'get_presensi_embu') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

    try {
        $reqCourt = max(1, (int)($_GET['court_id'] ?? $court_id_wasit));
        $wasitIdPresensi = max(0, (int)($wasit_aktif['wasit_id'] ?? 0));
        $assignmentPresensi = $wasitIdPresensi > 0
            ? mwPanelGetAssignmentForWasit($pdo, $reqCourt, $wasitIdPresensi, true)
            : [];
        $posisiSekarang = !empty($assignmentPresensi['active'])
            ? (int)($assignmentPresensi['posisi_juri'] ?? 0)
            : 0;
        if ($posisiSekarang !== 1) {
            http_response_code(403);
            throw new RuntimeException('Presensi hanya dapat dibuka oleh Juri 1 / Wasit Utama yang sedang aktif di Panel Wasit.');
        }


        $stSes = $pdo->prepare("SELECT peserta_id FROM session_matras WHERE court_id = ? LIMIT 1");
        $stSes->execute([$reqCourt]);
        $activeRundownId = (int)$stSes->fetchColumn();
        if ($activeRundownId <= 0) {
            throw new RuntimeException('Belum ada pertandingan aktif yang dipanggil ke matras.');
        }

        $stAktif = $pdo->prepare("
            SELECT rd.id, rd.master_kelas_id,
                   rd.atlet_merah, rd.kontingen_merah,
                   rd.atlet_putih, rd.kontingen_putih,
                   mk.nama_kategori, mk.jenis_lomba
            FROM rundown_detail rd
            LEFT JOIN master_kelas mk ON mk.id = rd.master_kelas_id
            WHERE rd.id = ? AND rd.court = ?
            LIMIT 1
        ");
        $stAktif->execute([$activeRundownId, $reqCourt]);
        $aktif = $stAktif->fetch(PDO::FETCH_ASSOC);
        if (!$aktif) {
            throw new RuntimeException('Pertandingan aktif tidak ditemukan pada rundown court ini.');
        }

        $kategori = trim((string)($aktif['nama_kategori'] ?? ''));
        $jenis = strtolower(trim((string)($aktif['jenis_lomba'] ?? '')));
        if ($jenis === 'randori' || stripos($kategori, 'randori') !== false) {
            throw new RuntimeException('Menu Presensi ini khusus kelas Embu.');
        }
        if ($kategori === '') {
            throw new RuntimeException('Nama kelas pertandingan aktif tidak ditemukan.');
        }

        // Ambil nama kontingen dari kolom rundown. Untuk Embu Beregu, nama peserta
        // dapat berupa nama kontingen; karena itu nama peserta juga dipakai sebagai fallback.
        $resolveKontingen = function(string $kontingenRaw, string $namaRaw) use ($pdo): string {
            $kontingen = trim($kontingenRaw);
            $nama = trim($namaRaw);
            if ($kontingen !== '' && $kontingen !== '-') return $kontingen;

            if ($nama !== '' && $nama !== '-' && strtoupper($nama) !== 'BYE' &&
                !preg_match('/^(Pemenang|Kalah|Juara)\\s+G-?/i', $nama)) {
                try {
                    $stK = $pdo->prepare("SELECT nama_kontingen FROM kontingen WHERE LOWER(TRIM(nama_kontingen)) = LOWER(TRIM(?)) LIMIT 1");
                    $stK->execute([$nama]);
                    $ketemu = trim((string)$stK->fetchColumn());
                    if ($ketemu !== '') return $ketemu;
                } catch (Throwable $e) {}

                if (preg_match('/\\(([^()]+)\\)\\s*$/', $nama, $m)) {
                    $dalamKurung = trim((string)$m[1]);
                    if ($dalamKurung !== '') return $dalamKurung;
                }
            }
            return '';
        };

        // Daftar atlet diambil dari data pendaftaran kelas yang sama, sehingga yang
        // tampil adalah atlet yang benar-benar didaftarkan pada kategori aktif tersebut.
        $ambilAtlet = function(string $kontingen, string $fallbackNama) use ($pdo, $kategori): array {
            $hasil = [];
            if ($kontingen !== '') {
                try {
                    $stA = $pdo->prepare("
                        SELECT DISTINCT a.id, a.nama_lengkap, pbn.id AS map_id
                        FROM pemetaan_by_name pbn
                        INNER JOIN atlet a ON a.id = pbn.atlet_id
                        INNER JOIN kontingen k ON k.id = pbn.kontingen_id
                        WHERE LOWER(TRIM(pbn.kategori_tanding)) = LOWER(TRIM(?))
                          AND LOWER(TRIM(k.nama_kontingen)) = LOWER(TRIM(?))
                        ORDER BY pbn.id ASC, a.nama_lengkap ASC
                    ");
                    $stA->execute([$kategori, $kontingen]);
                    foreach ($stA->fetchAll(PDO::FETCH_ASSOC) as $r) {
                        $nama = trim((string)($r['nama_lengkap'] ?? ''));
                        if ($nama !== '' && !in_array(mb_strtolower($nama, 'UTF-8'), array_map(fn($v) => mb_strtolower($v, 'UTF-8'), $hasil), true)) {
                            $hasil[] = $nama;
                        }
                    }
                } catch (Throwable $e) {}
            }

            // Fallback untuk kategori perorangan/berpasangan bila mapping tidak ditemukan.
            if (!$hasil) {
                $raw = trim($fallbackNama);
                if ($raw !== '' && $raw !== '-' && strtoupper($raw) !== 'BYE' &&
                    !preg_match('/^(Pemenang|Kalah|Juara)\\s+G-?/i', $raw)) {
                    $raw = preg_replace('/\\s*\\([^)]*\\)\\s*$/', '', $raw);
                    $parts = preg_split('/\\s*(?:&|\\/|,|\\bdan\\b)\\s*/iu', (string)$raw, -1, PREG_SPLIT_NO_EMPTY);
                    foreach ($parts as $p) {
                        $n = trim((string)$p);
                        if ($n !== '') $hasil[] = $n;
                    }
                }
            }
            return array_values(array_unique($hasil));
        };

        $groups = [];
        $seenKontingen = [];
        foreach ([
            ['nama' => (string)($aktif['atlet_merah'] ?? ''), 'kontingen' => (string)($aktif['kontingen_merah'] ?? '')],
            ['nama' => (string)($aktif['atlet_putih'] ?? ''), 'kontingen' => (string)($aktif['kontingen_putih'] ?? '')],
        ] as $side) {
            $namaRaw = trim($side['nama']);
            if ($namaRaw === '' || $namaRaw === '-' || strtoupper($namaRaw) === 'BYE' ||
                preg_match('/^(Pemenang|Kalah|Juara)\\s+G-?/i', $namaRaw)) {
                continue;
            }

            $kontingen = $resolveKontingen((string)$side['kontingen'], $namaRaw);
            $key = mb_strtolower($kontingen !== '' ? $kontingen : $namaRaw, 'UTF-8');
            if (isset($seenKontingen[$key])) continue;
            $seenKontingen[$key] = true;

            $groups[] = [
                'kontingen' => $kontingen !== '' ? $kontingen : '-',
                'atlet' => $ambilAtlet($kontingen, $namaRaw),
            ];
        }

        echo json_encode([
            'status' => 'success',
            'kategori' => $kategori,
            'kontingen' => $groups,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    } catch (Throwable $e) {
        echo json_encode([
            'status' => 'error',
            'message' => $e->getMessage()
        ], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

if (!empty($active_session_row)) {
    $waza_merah = resolveWazaDashboard($pdo, $active_session_row, 'merah');
    $waza_putih = resolveWazaDashboard($pdo, $active_session_row, 'putih');
}

$fallback_waza = [];
for ($i = 1; $i <= 6; $i++) {
    $fallback_waza[$i - 1] = "Susunan Waza Ke-$i (Belum Diisi)";
}
if (empty($waza_merah) || count($waza_merah) < 6) $waza_merah = $fallback_waza;
if (empty($waza_putih) || count($waza_putih) < 6) $waza_putih = $fallback_waza;

$sudut_wasit = $_GET['corner'] ?? 'merah';
if (!empty($active_session_row['active_corner'])) {
    $sudut_wasit = $active_session_row['active_corner'];
}
$is_putih = in_array(strtolower((string)$sudut_wasit), ['putih', 'shiro'], true);
$kriteria_komposisi = $is_putih ? $waza_putih : $waza_merah;

// Endpoint ringan untuk refresh Waza tanpa reload dashboard.
if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['action'] ?? '') === 'get_waza_dashboard') {
    header('Content-Type: application/json; charset=utf-8');
    $reqCourt = max(1, (int)($_GET['court_id'] ?? $court_id_wasit));
    $reqCorner = strtolower(trim((string)($_GET['corner'] ?? 'merah')));
    if (!in_array($reqCorner, ['merah', 'putih', 'aka', 'shiro'], true)) $reqCorner = 'merah';
    if ($reqCorner === 'aka') $reqCorner = 'merah';
    if ($reqCorner === 'shiro') $reqCorner = 'putih';

    try {
        $stCtx = $pdo->prepare("SELECT * FROM session_matras WHERE court_id = ? LIMIT 1");
        $stCtx->execute([$reqCourt]);
        $ctx = $stCtx->fetch(PDO::FETCH_ASSOC) ?: [];
        $waza = resolveWazaDashboard($pdo, $ctx, $reqCorner);
        echo json_encode([
            'status' => 'success',
            'corner' => $reqCorner,
            'peserta_id' => (int)($ctx['peserta_id'] ?? 0),
            'kategori' => (string)($ctx['kategori'] ?? ''),
            'waza' => array_values($waza),
        ], JSON_UNESCAPED_UNICODE);
    } catch (Throwable $e) {
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
    exit;
}

// ============================================================================
// REFRESH SCORE GUARD V4
// Cek nilai Juri yang SUDAH tersimpan untuk partai+sudut aktif.
// Dipakai setelah refresh agar perangkat tidak membuka form seolah belum menilai.
// ============================================================================
if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['action'] ?? '') === 'get_existing_embu_score') {
    try {
        $reqCourt = max(1, (int)($_GET['court_id'] ?? $court_id_wasit));
        $reqPeserta = max(0, (int)($_GET['peserta_id'] ?? 0));
        $reqPosisi = max(0, (int)($_GET['posisi_juri'] ?? 0));
        $reqSudut = strtolower(trim((string)($_GET['sudut'] ?? 'merah')));
        if ($reqSudut === 'aka') $reqSudut = 'merah';
        if ($reqSudut === 'shiro') $reqSudut = 'putih';

        if ($reqCourt !== (int)$court_id) {
            throw new RuntimeException('Court pada perangkat tidak sesuai dengan sesi login.');
        }
        if ($reqPeserta <= 0 || !in_array($reqSudut, ['merah','putih'], true)) {
            throw new RuntimeException('Konteks pertandingan tidak valid.');
        }

        $wasitId = max(0, (int)($wasit_aktif['wasit_id'] ?? 0));
        if ($wasitId <= 0 || $reqPosisi < 1 || $reqPosisi > $jumlah_juri_embu_aktif) {
            throw new RuntimeException('Identitas/posisi Juri tidak valid untuk konfigurasi '.$jumlah_juri_embu_aktif.' Juri.');
        }

        // Pastikan perangkat masih benar-benar memegang slot tersebut.
        mwPanelValidateActiveJudge($pdo, $reqCourt, $wasitId, $reqPosisi);

        // Cegah membaca nilai partai lama bila session_matras sudah berpindah.
        $stAktif = $pdo->prepare("SELECT peserta_id, is_randori, active_corner, kategori FROM session_matras WHERE court_id=? LIMIT 1");
        $stAktif->execute([$reqCourt]);
        $aktif = $stAktif->fetch(PDO::FETCH_ASSOC) ?: [];
        if ((int)($aktif['peserta_id'] ?? 0) !== $reqPeserta || (int)($aktif['is_randori'] ?? 0) === 1) {
            mkWasitJsonV22(['status'=>'success','exists'=>false,'final_locked'=>false]);
            exit;
        }

        $kategoriAktifV23 = strtolower(trim((string)($aktif['kategori'] ?? '')));
        $isTandokuV23 = strpos($kategoriAktifV23,'tandoku') !== false;

        if ($isTandokuV23) {
            // V26.2 TANDOKU DB-COMPATIBLE:
            // Tabel penilaian_sementara aktif tidak memiliki kolom id.
            // Tandoku = satu penampilan, jadi cari row valid milik Juri ini
            // lintas label sudut legacy. Prioritaskan sudut aktif bila tersedia.
            $st = $pdo->prepare("SELECT nilai_komposisi, nilai_teknik, sudut
                                 FROM penilaian_sementara
                                 WHERE court_id=? AND posisi_juri=? AND peserta_id=?
                                 ORDER BY CASE WHEN LOWER(TRIM(COALESCE(sudut,'')))=? THEN 0 ELSE 1 END
                                 LIMIT 1");
            $st->execute([$reqCourt, $reqPosisi, $reqPeserta, $reqSudut]);
        } else {
            $st = $pdo->prepare("SELECT nilai_komposisi, nilai_teknik, sudut
                                 FROM penilaian_sementara
                                 WHERE court_id=? AND posisi_juri=? AND peserta_id=? AND sudut=?
                                 LIMIT 1");
            $st->execute([$reqCourt, $reqPosisi, $reqPeserta, $reqSudut]);
        }
        $row = $st->fetch(PDO::FETCH_ASSOC);

        // NILAI SEKALI V10: hanya nilai K/T yang benar-benar valid yang dianggap
        // "sudah menilai". Row 0/0 hanyalah placeholder sinkronisasi Panitera.
        $storedK = $row ? (float)($row['nilai_komposisi'] ?? 0) : 0.0;
        $storedT = $row ? (float)($row['nilai_teknik'] ?? 0) : 0.0;
        $storedEkspresi = $storedK - $storedT;
        $validStoredScore = $row
            && $storedK >= 24 && $storedK <= 100
            && $storedT >= 0 && $storedT <= 60
            && $storedT <= $storedK
            && $storedEkspresi >= 24 && $storedEkspresi <= 40;

        $finalLocked = false;
        try {
            if ($isTandokuV23) {
                $stFinal = $pdo->prepare("SELECT 1 FROM penilaian_embu_disahkan
                                          WHERE court_id=? AND peserta_id=? LIMIT 1");
                $stFinal->execute([$reqCourt, $reqPeserta]);
            } else {
                $stFinal = $pdo->prepare("SELECT 1 FROM penilaian_embu_disahkan
                                          WHERE court_id=? AND peserta_id=? AND sudut=? LIMIT 1");
                $stFinal->execute([$reqCourt, $reqPeserta, $reqSudut]);
            }
            $finalLocked = (bool)$stFinal->fetchColumn();
        } catch (Throwable $e) {}

        mkWasitJsonV22([
            'status'=>'success',
            'exists'=>$validStoredScore,
            'nilai_komposisi'=>$validStoredScore ? $storedK : null,
            'nilai_teknik'=>$validStoredScore ? $storedT : null,
            'actual_sudut'=>$row ? strtolower(trim((string)($row['sudut'] ?? $reqSudut))) : null,
            'is_tandoku'=>$isTandokuV23,
            'final_locked'=>$finalLocked,
        ]);
    } catch (Throwable $e) {
        mkWasitJsonV22([
            'status'=>'error',
            'message'=>$e->getMessage()
        ], 409);
    }
    exit;
}



// ============================================================================
// RIWAYAT NILAI KELAS V25 - READ ONLY
// Menampilkan nilai yang SUDAH diberikan oleh Juri aktif pada kelas yang sama.
// Tidak mengubah nilai, session matras, assignment, maupun hasil pertandingan.
// ============================================================================
if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['action'] ?? '') === 'get_riwayat_nilai_kelas') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');

    try {
        $reqCourt = max(1, (int)($_GET['court_id'] ?? $court_id_wasit));
        $reqPeserta = max(0, (int)($_GET['peserta_id'] ?? 0));
        $reqPosisi = max(0, (int)($_GET['posisi_juri'] ?? 0));

        if ($reqCourt !== (int)$court_id) {
            throw new RuntimeException('Court pada perangkat tidak sesuai dengan sesi login.');
        }
        if ($reqPeserta <= 0) {
            throw new RuntimeException('Peserta aktif belum tersedia.');
        }

        $wasitId = max(0, (int)($wasit_aktif['wasit_id'] ?? 0));
        if ($wasitId <= 0 || $reqPosisi < 1 || $reqPosisi > $jumlah_juri_embu_aktif) {
            throw new RuntimeException('Identitas/posisi Juri tidak valid.');
        }

        // Pastikan perangkat masih memegang slot Juri tersebut.
        mwPanelValidateActiveJudge($pdo, $reqCourt, $wasitId, $reqPosisi);

        // Kelas pertandingan authoritative berasal dari rundown aktif.
        $stCur = $pdo->prepare("
            SELECT rd.id, rd.master_kelas_id, rd.hari, rd.urutan,
                   COALESCE(mk.nama_kategori, rd.nama_kategori, '') AS nama_kategori
            FROM rundown_detail rd
            LEFT JOIN master_kelas mk ON mk.id = rd.master_kelas_id
            WHERE rd.id = ? AND rd.court = ?
            LIMIT 1
        ");
        $stCur->execute([$reqPeserta, $reqCourt]);
        $cur = $stCur->fetch(PDO::FETCH_ASSOC) ?: [];

        $kelasId = (int)($cur['master_kelas_id'] ?? 0);
        if ($kelasId <= 0) {
            throw new RuntimeException('Kelas pertandingan aktif tidak ditemukan.');
        }

        $curHari = (int)($cur['hari'] ?? 0);
        $curUrutan = (int)($cur['urutan'] ?? 0);
        $curId = (int)($cur['id'] ?? $reqPeserta);

        // Ambil seluruh score valid Juri ini pada kelas yang sama, lalu potong
        // hanya yang secara rundown berada SEBELUM peserta aktif.
        $stHist = $pdo->prepare("
            SELECT
                ps.peserta_id,
                ps.sudut,
                ps.nilai_komposisi,
                ps.nilai_teknik,
                rd.hari,
                rd.urutan,
                rd.id AS rundown_id,
                rd.atlet_merah,
                rd.atlet_putih,
                rd.kontingen_merah,
                rd.kontingen_putih
            FROM penilaian_sementara ps
            INNER JOIN rundown_detail rd ON rd.id = ps.peserta_id
            WHERE ps.court_id = ?
              AND ps.posisi_juri = ?
              AND rd.master_kelas_id = ?
            ORDER BY rd.hari ASC, rd.urutan ASC, rd.id ASC,
                     CASE WHEN LOWER(ps.sudut) IN ('merah','aka') THEN 0 ELSE 1 END ASC
        ");
        $stHist->execute([$reqCourt, $reqPosisi, $kelasId]);

        $items = [];
        $nomorUrut = 0;

        foreach ($stHist->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $k = (float)($r['nilai_komposisi'] ?? 0);
            $t = (float)($r['nilai_teknik'] ?? 0);
            $e = $k - $t;

            // Row 0/0 placeholder bukan nilai yang sudah diberikan.
            $valid = (
                $k >= 24 && $k <= 100 &&
                $t >= 0 && $t <= 60 &&
                $t <= $k &&
                $e >= 24 && $e <= 40
            );
            if (!$valid) continue;

            $rHari = (int)($r['hari'] ?? 0);
            $rUrutan = (int)($r['urutan'] ?? 0);
            $rId = (int)($r['rundown_id'] ?? 0);

            $isBefore = (
                $rHari < $curHari ||
                ($rHari === $curHari && $rUrutan < $curUrutan) ||
                ($rHari === $curHari && $rUrutan === $curUrutan && $rId < $curId)
            );

            // Pada rundown yang sama (Embu dua sudut), MERAH yang sudah dinilai
            // dianggap "sebelumnya" ketika konteks aktif sekarang PUTIH.
            $reqSudut = strtolower(trim((string)($_GET['sudut'] ?? 'merah')));
            if ($reqSudut === 'shiro') $reqSudut = 'putih';
            if ($reqSudut === 'aka') $reqSudut = 'merah';

            $rowSudut = strtolower(trim((string)($r['sudut'] ?? 'merah')));
            if ($rowSudut === 'shiro') $rowSudut = 'putih';
            if ($rowSudut === 'aka') $rowSudut = 'merah';

            if (
                !$isBefore &&
                $rId === $curId &&
                $reqSudut === 'putih' &&
                $rowSudut === 'merah'
            ) {
                $isBefore = true;
            }

            if (!$isBefore) continue;

            $nomorUrut++;

            $nama = $rowSudut === 'putih'
                ? trim((string)($r['atlet_putih'] ?? ''))
                : trim((string)($r['atlet_merah'] ?? ''));
            $kontingen = $rowSudut === 'putih'
                ? trim((string)($r['kontingen_putih'] ?? ''))
                : trim((string)($r['kontingen_merah'] ?? ''));

            $items[] = [
                'nomor_urut' => $nomorUrut,
                'peserta_id' => (int)($r['peserta_id'] ?? 0),
                'sudut' => $rowSudut,
                'nama' => $nama !== '' ? $nama : '-',
                'kontingen' => $kontingen !== '' ? $kontingen : '-',
                'nilai_total' => $k,
            ];
        }

        echo json_encode([
            'status' => 'success',
            'kategori' => (string)($cur['nama_kategori'] ?? ''),
            'jumlah' => count($items),
            'items' => $items,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    } catch (Throwable $e) {
        http_response_code(409);
        echo json_encode([
            'status' => 'error',
            'message' => $e->getMessage(),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    exit;
}


// ============================================================================
// PEMENANG EMBU KE HP WASIT V1 - ADDITIVE / READ ONLY
// Setelah SAHKAN NILAI PUTIH selesai, Dashboard Wasit dapat membaca hasil final
// satu kali tanpa mengubah alur penilaian, hasil, TV, atau penugasan Wasit.
// ============================================================================
if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['action'] ?? '') === 'get_final_embu_winner') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');

    try {
        $reqCourt = max(1, (int)($_GET['court_id'] ?? $court_id_wasit));
        if ($reqCourt !== (int)$court_id) {
            throw new RuntimeException('Court pada perangkat tidak sesuai dengan sesi login.');
        }

        $reqPeserta = max(0, (int)($_GET['peserta_id'] ?? 0));
        if ($reqPeserta <= 0) {
            $stCur = $pdo->prepare("SELECT peserta_id FROM session_matras WHERE court_id=? LIMIT 1");
            $stCur->execute([$reqCourt]);
            $reqPeserta = (int)$stCur->fetchColumn();
        }

        if ($reqPeserta <= 0) {
            echo json_encode(['status'=>'success','ready'=>false], JSON_UNESCAPED_UNICODE);
            exit;
        }

        // Trigger yang diminta: hasil baru boleh tampil setelah PITA PUTIH resmi disahkan.
        $stWhite = $pdo->prepare("SELECT disahkan_at
                                 FROM penilaian_embu_disahkan
                                 WHERE court_id=? AND peserta_id=? AND sudut='putih'
                                 ORDER BY disahkan_at DESC LIMIT 1");
        $stWhite->execute([$reqCourt, $reqPeserta]);
        $putihDisahkanAt = $stWhite->fetchColumn();
        if (!$putihDisahkanAt) {
            echo json_encode(['status'=>'success','ready'=>false,'peserta_id'=>$reqPeserta], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $stWinner = $pdo->prepare("SELECT
                    he.pemenang,
                    he.total_nilai_merah,
                    he.total_nilai_putih,
                    rd.atlet_merah,
                    rd.atlet_putih,
                    rd.kontingen_merah,
                    rd.kontingen_putih,
                    mk.nama_kategori
                FROM hasil_embu he
                INNER JOIN rundown_detail rd ON rd.id = he.peserta_id
                LEFT JOIN master_kelas mk ON mk.id = rd.master_kelas_id
                WHERE he.peserta_id = ?
                ORDER BY he.id DESC
                LIMIT 1");
        $stWinner->execute([$reqPeserta]);
        $row = $stWinner->fetch(PDO::FETCH_ASSOC) ?: [];

        $winner = strtolower(trim((string)($row['pemenang'] ?? '')));
        if (!in_array($winner, ['merah','putih','imbang'], true)) {
            echo json_encode(['status'=>'success','ready'=>false,'peserta_id'=>$reqPeserta], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $winnerName = '-';
        $winnerKontingen = '-';
        if ($winner === 'merah') {
            $winnerName = trim((string)($row['atlet_merah'] ?? '')) ?: '-';
            $winnerKontingen = trim((string)($row['kontingen_merah'] ?? '')) ?: '-';
        } elseif ($winner === 'putih') {
            $winnerName = trim((string)($row['atlet_putih'] ?? '')) ?: '-';
            $winnerKontingen = trim((string)($row['kontingen_putih'] ?? '')) ?: '-';
        }

        echo json_encode([
            'status' => 'success',
            'ready' => true,
            'court_id' => $reqCourt,
            'peserta_id' => $reqPeserta,
            'kategori' => trim((string)($row['nama_kategori'] ?? '')),
            'pemenang' => $winner,
            'nama_pemenang' => $winnerName,
            'kontingen_pemenang' => $winnerKontingen,
            'nama_merah' => trim((string)($row['atlet_merah'] ?? '')),
            'nama_putih' => trim((string)($row['atlet_putih'] ?? '')),
            'kontingen_merah' => trim((string)($row['kontingen_merah'] ?? '')),
            'kontingen_putih' => trim((string)($row['kontingen_putih'] ?? '')),
            'total_nilai_merah' => (float)($row['total_nilai_merah'] ?? 0),
            'total_nilai_putih' => (float)($row['total_nilai_putih'] ?? 0),
            'putih_disahkan_at' => (string)$putihDisahkanAt,
        ], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    } catch (Throwable $e) {
        echo json_encode(['status'=>'error','message'=>$e->getMessage()], JSON_UNESCAPED_UNICODE);
    }
    exit;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Dashboard Wasit - <?= $court_kode ?> (Matras <?= $matras_label ?>)</title>
    <meta name="mk-wasit-csrf" content="<?= htmlspecialchars($wasit_csrf_token, ENT_QUOTES, 'UTF-8') ?>">
    <script>
    // V15 SECURITY: kirim token otomatis pada POST same-origin.
    (function(){
        const token = <?= json_encode($wasit_csrf_token, JSON_UNESCAPED_SLASHES) ?>;
        const sameOrigin = (u) => {
            try { return new URL(u, window.location.href).origin === window.location.origin; }
            catch(e){ return true; }
        };
        if (window.fetch) {
            const nativeFetch = window.fetch.bind(window);
            window.fetch = function(input, init) {
                init = init || {};
                const method = String(init.method || (input && input.method) || 'GET').toUpperCase();
                const url = typeof input === 'string' ? input : (input && input.url ? input.url : window.location.href);
                if (method === 'POST' && sameOrigin(url)) {
                    const h = new Headers(init.headers || (input && input.headers) || {});
                    h.set('X-CSRF-WASIT', token);
                    init.headers = h;
                }
                return nativeFetch(input, init);
            };
        }
        const xo = XMLHttpRequest.prototype.open;
        const xs = XMLHttpRequest.prototype.send;
        XMLHttpRequest.prototype.open = function(method, url) {
            this.__mkWasitPost = String(method || 'GET').toUpperCase() === 'POST' && sameOrigin(url);
            return xo.apply(this, arguments);
        };
        XMLHttpRequest.prototype.send = function() {
            if (this.__mkWasitPost) {
                try { this.setRequestHeader('X-CSRF-WASIT', token); } catch(e) {}
            }
            return xs.apply(this, arguments);
        };
    })();
    </script>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;800;900&display=swap" rel="stylesheet">
    <script src="https://js.pusher.com/8.2.0/pusher.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: { sans: ['Inter', 'sans-serif'] },
                    colors: { 
                        k_bg: '#020617', k_card: '#0f172a', k_border: '#1e293b', 
                        k_red: '#ef4444', k_green: '#10b981', k_blue: '#3b82f6'
                    }
                }
            }
        }
    </script>
    <style>
        * { -webkit-tap-highlight-color: transparent; touch-action: manipulation; box-sizing: border-box; }
        html, body { background-color: #020617; color: #cbd5e1; font-family: 'Inter', sans-serif; min-height: 100vh; margin: 0; padding: 0; display: flex; flex-direction: column; overflow-x: hidden; }
        body { overflow-y: auto; }
        .flash-green { animation: fGreen 0.3s ease-out; }
        .flash-red { animation: fRed 0.3s ease-out; }
        @keyframes fGreen { 0% { background-color: rgba(16, 185, 129, 0.4); } 100% { background-color: transparent; } }
        @keyframes fRed { 0% { background-color: rgba(239, 68, 68, 0.4); } 100% { background-color: transparent; } }

        /* PERINGATAN SAFE POSITION V2
           Tombol warning dipisahkan dari tombol KIRIM untuk mencegah salah tekan. */
        @media (max-width: 420px) {
            #info-atlet-wrapper {
                align-items: flex-start;
            }
            #info-atlet-wrapper #btnPelanggaran {
                min-width: 54px;
                padding-left: 9px;
                padding-right: 9px;
            }
        }

    
        /* =========================================================
           WASIT UI V3 - PERINGATAN LEBIH TERLIHAT + 10 POINT LEBIH BESAR
           PRESENTATION ONLY
           ========================================================= */
        #btnPelanggaran.warning-action-btn {
            position: relative;
            isolation: isolate;
        }

        #btnPelanggaran.warning-action-btn::before {
            content: '';
            position: absolute;
            inset: -4px;
            border-radius: 14px;
            border: 1px solid rgba(251,191,36,.45);
            opacity: .8;
            pointer-events: none;
        }

        #btnPelanggaran.warning-action-btn:not(:disabled) {
            animation: warningAttention 2.2s ease-in-out infinite;
        }

        @keyframes warningAttention {
            0%, 100% {
                box-shadow: 0 0 14px rgba(251,191,36,.30);
            }
            50% {
                box-shadow: 0 0 26px rgba(251,191,36,.58);
            }
        }

        .score-point-label {
            display: block;
            width: 100%;
            max-width: 100%;
            overflow: visible;
            white-space: normal;
            overflow-wrap: anywhere;
            word-break: normal;
            text-overflow: clip;
        }

        .score-point-value {
            flex-shrink: 0;
        }

        @media (max-width: 420px) {
            #info-atlet-wrapper #btnPelanggaran.warning-action-btn {
                min-width: 122px;
                padding: 9px 10px;
                font-size: 10px;
            }

            .score-point-label {
                font-size: 12px !important;
                line-height: 1.35 !important;
                letter-spacing: .01em !important;
            }

            .score-point-value {
                font-size: 1.55rem !important;
            }
        }

        @media (min-width: 640px) {
            .score-point-label {
                font-size: 14px !important;
            }

            .score-point-value {
                font-size: 1.875rem !important;
            }
        }

\n        /* =========================================================\n           MASSKENSHI WASIT V24 — RESPONSIVE UI SAFE\n           PRESENTATION ONLY / TANPA PERUBAHAN FUNGSI\n           ========================================================= */\n        :root { --wasit-safe-bottom:max(12px,env(safe-area-inset-bottom)); --wasit-safe-top:max(0px,env(safe-area-inset-top)); }\n        html{width:100%;min-width:0;} body{width:100%;min-width:0;padding-bottom:calc(112px + env(safe-area-inset-bottom));}\n        header{padding-top:env(safe-area-inset-top);}\n        #layar-penilaian,#layar-standby{min-width:0;}\n        #layar-penilaian{width:100%;padding-left:clamp(10px,2.2vw,18px);padding-right:clamp(10px,2.2vw,18px);}\n        #footer-panel{padding-bottom:calc(12px + env(safe-area-inset-bottom));}\n        header>div,#info-atlet-wrapper,#info-atlet-wrapper>div,#info-atlet-wrapper .min-w-0{min-width:0;}\n        #kategori-lomba,#nama-atlet,#kontingen-atlet,#label-posisi-aktif{overflow-wrap:anywhere;word-break:normal;}\n        [id^="card_komp_"],[id^="card_teknik_"]{width:100%;min-width:0;}\n        [id^="card_komp_"]>button,[id^="card_teknik_"]>button{touch-action:manipulation;}\n        .score-point-label{hyphens:auto;}\n        .swal2-popup{max-width:calc(100vw - 24px)!important;} .swal2-html-container{overflow-wrap:anywhere;}\n        @media (max-width:479px){\n            body{padding-bottom:calc(104px + env(safe-area-inset-bottom));}\n            header>.px-4{padding-left:10px!important;padding-right:10px!important;padding-top:8px!important;padding-bottom:8px!important;}\n            header>.px-4>div:first-child{flex:1 1 100%;min-width:0;} header>.px-4>div:last-child{margin-left:auto;}\n            #info-atlet-wrapper{padding:9px 10px!important;gap:8px!important;align-items:stretch!important;flex-direction:column!important;}\n            #info-atlet-wrapper>div:first-child{width:100%;} #info-atlet-wrapper>div:last-child{width:100%;justify-content:space-between!important;gap:8px!important;}\n            #nama-atlet{font-size:13px!important;line-height:1.25!important;} #kategori-lomba{font-size:8px!important;line-height:1.2!important;}\n            #badge-sudut-pita{font-size:8px!important;padding-left:7px!important;padding-right:7px!important;}\n            #btnPelanggaran.warning-action-btn{min-width:0!important;flex:1 1 auto;padding:9px 10px!important;font-size:9px!important;line-height:1!important;}\n            #btnPelanggaran.warning-action-btn svg{width:18px!important;height:18px!important;}\n            #nilai-merah-pengingat{min-width:82px!important;padding:6px 8px!important;}\n            #layar-standby{padding:20px 16px!important;} #layar-standby>div:first-child{width:64px!important;height:64px!important;} #layar-standby>div:first-child svg{width:32px!important;height:32px!important;}\n            #judul-standby{font-size:16px!important;line-height:1.2!important;} #deskripsi-standby{font-size:11px!important;max-width:92vw!important;}\n            #layar-penilaian{padding-top:10px!important;padding-bottom:16px!important;} #layar-penilaian>.flex{gap:14px!important;}\n            [id^="card_komp_"],[id^="card_teknik_"]{min-height:72px!important;border-radius:12px!important;}\n            [id^="card_komp_"]>button,[id^="card_teknik_"]>button{width:48px!important;min-width:48px!important;min-height:72px!important;}\n            [id^="card_komp_"]>button svg,[id^="card_teknik_"]>button svg{width:22px!important;height:22px!important;}\n            [id^="card_komp_"]>div,[id^="card_teknik_"]>div{padding:9px 10px!important;}\n            .score-point-label{font-size:11px!important;line-height:1.28!important;margin-bottom:5px!important;letter-spacing:.01em!important;} .score-point-value{font-size:1.45rem!important;}\n            #footer-panel{padding:8px 10px calc(8px + env(safe-area-inset-bottom))!important;} #footer-panel>div{gap:8px!important;} #footer-panel>div>div:first-child{min-width:76px!important;padding-left:8px!important;padding-right:8px!important;}\n            #skor-akhir{font-size:1.25rem!important;} #btn-kirim{min-width:0;padding:12px 10px!important;font-size:11px!important;letter-spacing:.08em!important;}\n            #toast-container,#toastNotif{left:10px!important;right:10px!important;width:auto!important;} #toast-container{top:72px!important;} #toastNotif{top:12px!important;}\n        }\n        @media (min-width:480px) and (max-width:639px){#info-atlet-wrapper{padding-left:12px!important;padding-right:12px!important;}#nama-atlet{font-size:14px!important;}[id^="card_komp_"],[id^="card_teknik_"]{min-height:76px!important;}[id^="card_komp_"]>button,[id^="card_teknik_"]>button{width:56px!important;min-width:56px!important;}.score-point-label{font-size:12.5px!important;}}\n        @media (min-width:640px) and (max-width:1023px){#layar-penilaian{max-width:820px!important;padding-left:18px!important;padding-right:18px!important;}#info-atlet-wrapper{padding-left:18px!important;padding-right:18px!important;}[id^="card_komp_"],[id^="card_teknik_"]{min-height:84px!important;}[id^="card_komp_"]>button,[id^="card_teknik_"]>button{width:68px!important;min-width:68px!important;}.score-point-label{font-size:14px!important;}.score-point-value{font-size:1.9rem!important;}#footer-panel>div{max-width:820px!important;}}\n        @media (min-width:1024px){#layar-penilaian,#footer-panel>div{max-width:900px!important;}#layar-penilaian{padding-top:18px!important;}[id^="card_komp_"],[id^="card_teknik_"]{min-height:86px!important;}[id^="card_komp_"]>button,[id^="card_teknik_"]>button{width:72px!important;min-width:72px!important;}.score-point-label{font-size:14px!important;}.score-point-value{font-size:2rem!important;}}\n        @media (orientation:landscape) and (max-height:560px){body{padding-bottom:calc(82px + env(safe-area-inset-bottom));}header>.px-4{padding-top:5px!important;padding-bottom:5px!important;}#info-atlet-wrapper{padding-top:5px!important;padding-bottom:5px!important;}#layar-penilaian{max-width:980px!important;padding-top:8px!important;padding-bottom:10px!important;}#layar-penilaian>.flex{gap:10px!important;}[id^="card_komp_"],[id^="card_teknik_"]{min-height:64px!important;}[id^="card_komp_"]>button,[id^="card_teknik_"]>button{min-height:64px!important;width:52px!important;min-width:52px!important;}[id^="card_komp_"]>div,[id^="card_teknik_"]>div{padding-top:7px!important;padding-bottom:7px!important;}.score-point-label{font-size:11px!important;line-height:1.2!important;margin-bottom:3px!important;}.score-point-value{font-size:1.35rem!important;}#footer-panel{padding-top:6px!important;padding-bottom:calc(6px + env(safe-area-inset-bottom))!important;}#btn-kirim{padding-top:9px!important;padding-bottom:9px!important;}}\n        @media (prefers-reduced-motion:reduce){*,*::before,*::after{scroll-behavior:auto!important;}}\n

        /* V25 RIWAYAT NILAI - RESPONSIVE BUTTON */
        @media (max-width: 479px) {
            #btn-riwayat-nilai,
            #btn-presensi-wasit {
                padding: 7px 9px !important;
                font-size: 9px !important;
            }
        }

    </style>
</head>
<body class="selection:bg-k_blue selection:text-white pb-28">

    <div id="toast-container" class="fixed top-20 right-4 z-50 flex flex-col gap-2 pointer-events-none"></div>

    <header class="bg-k_card border-b border-k_border flex-shrink-0 z-40 shadow-xl backdrop-blur-md bg-opacity-90 sticky top-0">
        <div class="px-4 py-2.5 flex justify-between items-center flex-wrap gap-2">
            <div class="flex items-center gap-2">
                <button type="button" onclick="konfirmasiExit()" title="Keluar / Ganti Sesi Court" class="bg-red-950/40 hover:bg-red-600 text-red-400 hover:text-white p-2 rounded-xl border border-red-900/50 transition-colors flex items-center justify-center shadow-inner cursor-pointer">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"></path>
                    </svg>
                </button>

                <div>
                    <div class="text-[8px] font-black text-slate-500 uppercase tracking-widest">Identitas & Penugasan Wasit</div>
                    <div class="flex items-center gap-2 flex-wrap mt-0.5">
                        <span class="bg-slate-800 border border-slate-700 text-white text-[11px] font-bold px-2 py-0.5 rounded shadow-inner"><?= strtoupper($court_kode) ?> (Matras <?=$matras_label ?>)</span>
                        
                        <div class="flex items-center gap-1.5 bg-blue-950/50 border border-blue-800/60 px-2.5 py-0.5 rounded-lg">
                            <span class="text-[9px] font-bold text-blue-300 uppercase">Tugas:</span>
                            <span id="label-posisi-aktif" class="text-yellow-400 text-[11px] font-black"><?= $posisi_wasit_teks ?></span>
                        </div>

                        <button id="btn-presensi-wasit"
                                type="button"
                                onclick="bukaPresensiWasit()"
                                class="hidden items-center gap-1.5 rounded-lg border border-emerald-700/70 bg-emerald-950/50 px-2.5 py-1 text-[10px] font-black uppercase tracking-wider text-emerald-300 shadow-inner transition hover:bg-emerald-600 hover:text-white">
                            <span>✓</span>
                            <span>PRESENSI</span>
                        </button>

                        <button id="btn-riwayat-nilai"
                                type="button"
                                onclick="bukaRiwayatNilaiKelas()"
                                class="hidden items-center gap-1.5 rounded-lg border border-cyan-700/70 bg-cyan-950/50 px-2.5 py-1 text-[10px] font-black uppercase tracking-wider text-cyan-300 shadow-inner transition hover:bg-cyan-600 hover:text-white"
                                title="Lihat nilai yang sudah Anda berikan pada peserta sebelumnya di kelas yang sama">
                            <span>↶</span>
                            <span>RIWAYAT NILAI</span>
                        </button>
                        
                        <div class="hidden sm:inline-block text-xs font-semibold text-slate-400 border-l border-slate-700 pl-2">
                            <?= $nama_wasit ?>
                        </div>
                    </div>
                </div>
            </div>
            <div class="flex items-center gap-2 bg-green-950/30 border border-green-900/50 px-2.5 py-1 rounded-full">
                <span class="w-2 h-2 rounded-full bg-k_green animate-pulse shadow-[0_0_8px_#10b981]"></span>
                <span class="text-[9px] font-bold text-k_green uppercase tracking-wider">Terkoneksi</span>
            </div>
        </div>
        
        <div id="info-atlet-wrapper" class="hidden px-4 py-2 bg-gradient-to-r from-blue-900/20 to-transparent border-t border-slate-800 flex justify-between items-center gap-3">
            <div class="min-w-0">
                <div class="flex items-center gap-2 flex-wrap">
                    <span class="text-[9px] font-bold text-k_blue uppercase tracking-widest" id="kategori-lomba">Kategori</span>
                    <span id="badge-sudut-pita" class="text-[9px] font-black px-2 py-0.5 rounded-full uppercase tracking-wider bg-red-600 text-white">MERAH</span>
                </div>
                <div class="text-sm font-black text-white leading-tight mt-0.5 break-words" id="nama-atlet">-</div>
            </div>

            <div class="flex items-center gap-2 sm:gap-3 flex-shrink-0">
                <div class="text-right hidden xs:block">
                    <div class="text-[8px] font-bold text-slate-500 uppercase tracking-widest">Kontingen</div>
                    <div class="text-[11px] font-bold text-slate-400 max-w-[150px] sm:max-w-[220px] truncate" id="kontingen-atlet">-</div>
                </div>

                <!-- PENGINGAT NILAI MERAH V1 - hanya tampil saat menilai PITA PUTIH -->
                <div id="nilai-merah-pengingat"
                     class="hidden min-w-[92px] rounded-xl border border-red-800/70 bg-red-950/55 px-2.5 py-1.5 text-center shadow-inner flex-shrink-0"
                     title="Nilai MERAH yang sebelumnya Anda kirim untuk partai ini">
                    <div class="text-[8px] font-black uppercase tracking-wider text-red-300">Nilai Merah</div>
                    <div class="mt-0.5 flex items-baseline justify-center gap-1.5 whitespace-nowrap">
                        <span class="text-[9px] font-bold text-red-300">K</span>
                        <span id="nilai-merah-k" class="text-sm font-black leading-none text-white tabular-nums">--</span>
                        <span class="text-[9px] font-bold text-slate-500">T</span>
                        <span id="nilai-merah-t" class="text-[11px] font-black leading-none text-slate-300 tabular-nums">--</span>
                    </div>
                </div>

                <!-- Tombol PERINGATAN dipindah dari footer agar jauh dari tombol KIRIM -->
                <button id="btnPelanggaran"
                        type="button"
                        onclick="triggerPelanggaran()"
                        title="Kirim sinyal peringatan ke Panitera"
                        class="warning-action-btn bg-amber-400 hover:bg-amber-300 active:bg-amber-500 border-2 border-amber-100 text-slate-950 font-black text-[11px] sm:text-[12px] px-3 sm:px-4 py-2.5 rounded-xl shadow-[0_0_18px_rgba(251,191,36,0.42)] transition-all active:scale-[0.97] flex items-center justify-center gap-2 uppercase tracking-wider cursor-pointer">
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path>
                    </svg>
                    <span>PERINGATAN</span>
                </button>
            </div>
        </div>
    </header>

    <!-- Tampilan Standby Default (MENUNGGU PENUGASAN) -->
    <div id="layar-standby" class="flex-1 flex flex-col items-center justify-center p-6 text-center my-auto">
        <div class="w-20 h-20 bg-blue-950/40 rounded-full flex items-center justify-center mb-4 animate-pulse shadow-2xl border-4 border-blue-800/50 mx-auto">
            <svg class="w-10 h-10 text-k_blue" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
        </div>
        <h2 id="judul-standby" class="text-xl font-black text-white mb-1 uppercase tracking-wide">MENUNGGU PENUGASAN</h2>
        <p id="deskripsi-standby" class="text-xs text-slate-400 font-semibold max-w-xs mx-auto leading-relaxed">Menunggu Koordinator Wasit menetapkan posisi JURI 1–5 untuk pertandingan berikutnya.</p>
    </div>

    <main id="layar-penilaian" class="hidden flex-1 p-3 md:p-4 w-full max-w-3xl mx-auto space-y-4">
        <div class="flex flex-col gap-4">
            <!-- Section Komposisi Waza -->
            <div id="section-komposisi-waza" class="space-y-2">
                <h2 class="px-1 text-[11px] sm:text-[12px] font-black text-slate-300 uppercase tracking-widest flex items-center gap-2">
                    <span class="w-3 h-px bg-slate-600"></span> KOMPOSISI WAZA (6 Komponen)
                </h2>
                <div class="flex flex-col gap-2">
                <?php 
                for($idx = 0; $idx < 6; $idx++): 
                    $nomor_tampil = $idx + 1;
                    $label_waza = $kriteria_komposisi[$idx] ?? ("Susunan Waza Ke-" . $nomor_tampil);
                ?>
                <div id="card_komp_<?= $idx ?>" class="bg-k_card border border-k_border rounded-xl overflow-hidden shadow flex items-stretch min-h-[82px] sm:min-h-[78px] h-auto transition-colors">
                    <button type="button" onclick="modifyScore('komp_<?= $idx ?>', -<?= $step_nilai_db ?>)" class="w-14 sm:w-16 min-h-[82px] bg-slate-900/60 hover:bg-k_red/20 text-k_red active:bg-k_red active:text-white flex items-center justify-center transition-colors border-r border-k_border flex-shrink-0 cursor-pointer">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M20 12H4"></path></svg>
                    </button>
                    <div class="flex-1 flex flex-col justify-center px-3 sm:px-4 py-3 min-w-0 overflow-visible">
                        <div id="label_komp_<?= $idx ?>" class="score-point-label text-[13px] sm:text-[14px] font-extrabold text-amber-300 uppercase tracking-[0.025em] leading-[1.35] mb-1.5 whitespace-normal break-words" title="<?= htmlspecialchars($label_waza) ?>">
                            <?= $nomor_tampil . ". " . htmlspecialchars($label_waza) ?>
                        </div>
                        <div class="score-point-value text-2xl sm:text-3xl font-black text-white tabular-nums tracking-tight leading-none" id="val_komp_<?= $idx ?>">8.0</div>
                    </div>
                    <button type="button" onclick="modifyScore('komp_<?= $idx ?>', <?= $step_nilai_db ?>)" class="w-14 sm:w-16 min-h-[82px] bg-slate-900/60 hover:bg-k_green/20 text-k_green active:bg-k_green active:text-white flex items-center justify-center transition-colors border-l border-k_border flex-shrink-0 cursor-pointer">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M12 4v16m8-8H4"></path></svg>
                    </button>
                </div>
                <?php endfor; ?>
                </div>
            </div>

            <!-- Section Ekspresi & Kerapian -->
            <div class="space-y-2">
                <h2 class="px-1 text-[11px] sm:text-[12px] font-black text-slate-300 uppercase tracking-widest flex items-center gap-2">
                    <span class="w-3 h-px bg-slate-600"></span> EKSPRESI & KERAPIAN (4 Komponen)
                </h2>
                <div class="flex flex-col gap-2">
                    <?php foreach($kriteria_teknik as $idx => $label): ?>
                    <div id="card_teknik_<?= $idx ?>" class="bg-k_card border border-k_border rounded-xl overflow-hidden shadow flex items-stretch min-h-[82px] h-auto transition-colors">
                        <button type="button" onclick="modifyScore('teknik_<?= $idx ?>', -<?= $step_nilai_db ?>)" class="w-16 bg-slate-900/60 hover:bg-k_red/20 text-k_red active:bg-k_red active:text-white flex items-center justify-center transition-colors border-r border-k_border flex-shrink-0 cursor-pointer">
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M20 12H4"></path></svg>
                        </button>
                        <div class="flex-1 flex flex-col justify-center px-3 sm:px-4 py-3 min-w-0 overflow-visible">
                            <div class="score-point-label text-[13px] sm:text-[14px] font-extrabold text-slate-200 uppercase tracking-[0.025em] leading-[1.35] mb-1.5 whitespace-normal break-words"><?= ($idx+1).". ".$label ?></div>
                            <div class="score-point-value text-2xl sm:text-3xl font-black text-white tabular-nums tracking-tight leading-none" id="val_teknik_<?= $idx ?>">8.0</div>
                        </div>
                        <button type="button" onclick="modifyScore('teknik_<?= $idx ?>', <?= $step_nilai_db ?>)" class="w-16 bg-slate-900/60 hover:bg-k_green/20 text-k_green active:bg-k_green active:text-white flex items-center justify-center transition-colors border-l border-k_border flex-shrink-0 cursor-pointer">
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M12 4v16m8-8H4"></path></svg>
                        </button>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </main>

    <footer id="footer-panel" class="hidden fixed bottom-0 left-0 right-0 bg-k_card/95 backdrop-blur-md border-t border-k_border p-3 z-50 shadow-[0_-10px_20px_rgba(0,0,0,0.5)]">
        <div class="max-w-3xl mx-auto flex items-center gap-2 sm:gap-3">
            <div class="bg-k_bg border border-slate-700 rounded-xl px-2.5 py-1.5 flex flex-col items-center justify-center min-w-[85px] sm:min-w-[100px] shadow-inner relative overflow-hidden flex-shrink-0">
                <div class="absolute top-0 w-full h-1 bg-k_blue"></div>
                <span class="text-[8px] font-black text-slate-500 uppercase tracking-widest mt-0.5">Total</span>
                <span id="skor-akhir" class="text-xl sm:text-2xl font-black text-white leading-none mt-0.5 tabular-nums tracking-tighter">80.0</span>
            </div>
            
            <button onclick="kirimNilai()" id="btn-kirim" class="flex-1 bg-k_blue hover:bg-blue-500 active:bg-blue-600 text-white font-black text-[11px] sm:text-sm py-3.5 px-3 rounded-xl shadow-lg shadow-blue-900/50 transition-transform active:scale-[0.97] flex items-center justify-center gap-1.5 uppercase tracking-widest cursor-pointer">
                <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"></path></svg>
                <span>KIRIM</span>
            </button>

        </div>
    </footer>

    <div id="toastNotif" class="fixed top-5 right-5 z-50 hidden transform transition-all duration-300 translate-y-[-20px] opacity-0 bg-emerald-600 text-white px-5 py-3 rounded-xl shadow-2xl flex items-center gap-3 border border-emerald-500">
        <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6 text-white flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7" />
        </svg>
        <div>
            <p class="font-bold text-sm">Berhasil Dikirim!</p>
            <p class="text-xs text-emerald-100">Peringatan pelanggaran sudah terkirim ke meja juri.</p>
        </div>
    </div>

    <script>
        const JUMLAH_JURI_EMBU = <?= (int)$jumlah_juri_embu_aktif ?>;
        let posisiJuri = <?= $posisi_juri_statis ?>;
        let panelAssignmentActive = posisiJuri >= 1 && posisiJuri <= JUMLAH_JURI_EMBU;
        let panelAssignmentVersion = <?= (int)($wasit_aktif['assignment_version'] ?? 0) ?>;
        let panelPendingPosition = 0;
        const courtId = <?= $court_id ?>;
        const wasitId = <?= max(0, (int)($wasit_aktif['wasit_id'] ?? 0)) ?>;
        let activePesertaId = 0;
        let activeSudut = 'merah'; 
        let lastSubmittedPesertaId = 0; 
        let lastSubmittedSudut = '';
        let currentIsRandori = null; // null = belum ada partai aktif
        // KOMPOSISI WAZA ZERO FLOOR V1:
        // Waza (komp_*) boleh turun sampai 0.0; Ekspresi/Kerapian tetap minimum 6.0.
        const CONFIG = { minKomp: 0.0, minTeknik: 6.0, max: 10.0, step: <?= $step_nilai_db ?> };

        // REFRESH SCORE GUARD V4
        const existingScoreDecision = new Map();
        const existingScorePrompted = new Set();
        const existingScoreChecking = new Set();

        // PENGINGAT NILAI MERAH V1
        // Read-only. Tidak mengubah nilai, submit, maupun alur penugasan.
        const redScoreReminderCache = new Map();
        const redScoreReminderLoading = new Set();
        
        const scoreState = {};
        for(let i=0; i<6; i++) scoreState[`komp_${i}`] = 8.0;
        for(let i=0; i<4; i++) scoreState[`teknik_${i}`] = 8.0;

        // V19: konteks yang sudah terverifikasi server tidak boleh disimpan lagi
        // oleh pagehide/beforeunload pada jeda sebelum layar berpindah standby.
        const confirmedSubmittedDraftKeys = new Set();

        // ==========================================================
        // V18 AUTO-SAVE DRAFT NILAI WASIT
        // ----------------------------------------------------------
        // Draft HANYA disimpan di perangkat/browser ini.
        // Key sangat spesifik: Court + Wasit + Posisi Juri + Partai + Sudut.
        // Karena itu draft Juri/partai lain tidak akan tertukar.
        // ==========================================================
        function draftScoreStorageKey(pesertaId, sudut, posisi = posisiJuri) {
            return `masskenshi_draft_score_v18:${courtId}:${wasitId}:${Number(posisi || 0)}:${Number(pesertaId || 0)}:${String(sudut || 'merah').toLowerCase()}`;
        }

        function saveDraftScore(pesertaId = activePesertaId, sudut = activeSudut) {
            try {
                pesertaId = Number(pesertaId || 0);
                const posisi = Number(posisiJuri || 0);
                sudut = String(sudut || 'merah').toLowerCase();

                if (
                    pesertaId <= 0 ||
                    posisi < 1 ||
                    posisi > JUMLAH_JURI_EMBU ||
                    currentIsRandori !== false
                ) {
                    return false;
                }

                const draftKey = draftScoreStorageKey(pesertaId, sudut, posisi);
                if (confirmedSubmittedDraftKeys.has(draftKey)) {
                    return false;
                }

                const payload = {
                    version: 19,
                    court_id: Number(courtId || 0),
                    wasit_id: Number(wasitId || 0),
                    posisi_juri: posisi,
                    peserta_id: pesertaId,
                    sudut,
                    score_state: { ...scoreState },
                    updated_at: Date.now()
                };

                localStorage.setItem(
                    draftScoreStorageKey(pesertaId, sudut, posisi),
                    JSON.stringify(payload)
                );
                return true;
            } catch (e) {
                console.warn('Draft nilai tidak dapat disimpan:', e);
                return false;
            }
        }

        function clearDraftScore(pesertaId, sudut, posisi = posisiJuri) {
            try {
                localStorage.removeItem(
                    draftScoreStorageKey(
                        Number(pesertaId || 0),
                        String(sudut || 'merah').toLowerCase(),
                        Number(posisi || 0)
                    )
                );
            } catch (e) {}
        }

        function markSubmittedDraftConfirmed(pesertaId, sudut, posisi = posisiJuri) {
            const key = draftScoreStorageKey(
                Number(pesertaId || 0),
                String(sudut || 'merah').toLowerCase(),
                Number(posisi || 0)
            );
            confirmedSubmittedDraftKeys.add(key);
            clearDraftScore(pesertaId, sudut, posisi);
        }

        async function readJsonWasitV22(response, label = 'Server') {
            const raw = await response.text();
            const clean = String(raw || '').replace(/^\uFEFF/, '').trim();

            if (!clean) {
                throw new Error(`${label} tidak mengirim response.`);
            }

            try {
                return JSON.parse(clean);
            } catch (e) {
                // Fallback defensif bila hosting masih menyisipkan teks sebelum JSON.
                const first = clean.indexOf('{');
                const last = clean.lastIndexOf('}');
                if (first >= 0 && last > first) {
                    const candidate = clean.slice(first, last + 1);
                    try {
                        return JSON.parse(candidate);
                    } catch (e2) {}
                }

                const preview = clean.replace(/\s+/g, ' ').slice(0, 180);
                throw new Error(`${label} mengirim response non-JSON: ${preview}`);
            }
        }

        async function verifySubmittedScoreOnServer(pesertaId, sudut, posisi, expectedK, expectedT, attempts = 3) {
            pesertaId = Number(pesertaId || 0);
            posisi = Number(posisi || 0);
            sudut = String(sudut || 'merah').toLowerCase();
            expectedK = Number(expectedK);
            expectedT = Number(expectedT);

            for (let attempt = 1; attempt <= attempts; attempt++) {
                try {
                    const res = await fetch(
                        `dashboard_wasit.php?action=get_existing_embu_score&court_id=${encodeURIComponent(courtId)}&peserta_id=${encodeURIComponent(pesertaId)}&posisi_juri=${encodeURIComponent(posisi)}&sudut=${encodeURIComponent(sudut)}&_=${Date.now()}`,
                        { cache: 'no-store', credentials: 'same-origin' }
                    );
                    const json = await readJsonWasitV22(res, 'Verifikasi nilai');

                    if (res.ok && json && json.status === 'success' && json.exists) {
                        const storedK = Number(json.nilai_komposisi);
                        const storedT = Number(json.nilai_teknik);
                        if (
                            Number.isFinite(storedK) &&
                            Number.isFinite(storedT) &&
                            Math.abs(storedK - expectedK) < 0.001 &&
                            Math.abs(storedT - expectedT) < 0.001
                        ) {
                            return { ok: true, k: storedK, t: storedT, source: 'readback' };
                        }
                    }
                } catch (e) {
                    // Coba lagi sebentar; draft tetap aman selama belum verified.
                }

                if (attempt < attempts) {
                    await new Promise(resolve => setTimeout(resolve, 250 * attempt));
                }
            }

            return { ok: false };
        }

        function restoreDraftScore(pesertaId, sudut) {
            try {
                pesertaId = Number(pesertaId || 0);
                const posisi = Number(posisiJuri || 0);
                sudut = String(sudut || 'merah').toLowerCase();

                if (pesertaId <= 0 || posisi < 1 || posisi > JUMLAH_JURI_EMBU) {
                    return false;
                }

                const raw = localStorage.getItem(
                    draftScoreStorageKey(pesertaId, sudut, posisi)
                );
                if (!raw) return false;

                const saved = JSON.parse(raw);
                if (
                    Number(saved?.court_id || 0) !== Number(courtId || 0) ||
                    Number(saved?.wasit_id || 0) !== Number(wasitId || 0) ||
                    Number(saved?.posisi_juri || 0) !== posisi ||
                    Number(saved?.peserta_id || 0) !== pesertaId ||
                    String(saved?.sudut || '').toLowerCase() !== sudut
                ) {
                    return false;
                }

                const state = saved?.score_state || {};
                const nextState = {};

                // Validasi semua 10 komponen sebelum satu pun diterapkan.
                for (const key of Object.keys(scoreState)) {
                    const value = Number(state[key]);
                    const minAllowed = String(key).startsWith('komp_')
                        ? CONFIG.minKomp
                        : CONFIG.minTeknik;

                    if (
                        !Number.isFinite(value) ||
                        value < minAllowed ||
                        value > CONFIG.max
                    ) {
                        return false;
                    }
                    nextState[key] = value;
                }

                for (const key of Object.keys(scoreState)) {
                    scoreState[key] = nextState[key];
                    const el = document.getElementById(`val_${key}`);
                    if (el) el.innerText = nextState[key].toFixed(1);
                }

                kalkulasiTotal();

                const waktu = Number(saved?.updated_at || 0);
                if (waktu > 0) {
                    const dt = new Date(waktu);
                    showToast(
                        `Draft penilaian terakhir dipulihkan (${dt.toLocaleTimeString('id-ID', {hour:'2-digit', minute:'2-digit'})}).`,
                        'success'
                    );
                } else {
                    showToast('Draft penilaian terakhir dipulihkan.', 'success');
                }

                return true;
            } catch (e) {
                console.warn('Draft nilai tidak dapat dipulihkan:', e);
                return false;
            }
        }

        // Pengaman tambahan untuk reload/crash/tab ditutup.
        window.addEventListener('pagehide', () => {
            if (currentIsRandori === false && activePesertaId > 0) {
                saveDraftScore(activePesertaId, activeSudut);
            }
        });

        window.addEventListener('beforeunload', () => {
            if (currentIsRandori === false && activePesertaId > 0) {
                saveDraftScore(activePesertaId, activeSudut);
            }
        });

        function showToast(message, type = 'success') {
            const container = document.getElementById('toast-container');
            const toast = document.createElement('div');
            toast.className = `pointer-events-auto flex items-center gap-3 px-4 py-2.5 rounded-xl shadow-2xl text-xs font-bold text-white transition-all transform translate-y-2 opacity-0 ${type === 'success' ? 'bg-emerald-600' : 'bg-red-600'}`;
            toast.innerHTML = `<span>${type === 'success' ? '🚀' : '⚠️'}</span> <span>${message}</span>`;
            container.appendChild(toast);
            setTimeout(() => toast.classList.remove('translate-y-2', 'opacity-0'), 10);
            setTimeout(() => { toast.classList.add('translate-y-2', 'opacity-0'); setTimeout(() => toast.remove(), 300); }, 2500);
        }

        async function konfirmasiExit() {
            const result = await Swal.fire({
                title: 'Keluar dari Sesi Court?',
                text: 'Anda akan keluar dari sesi perangkat matras ini dan kembali ke halaman autentikasi wasit.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#ef4444',
                cancelButtonColor: '#64748b',
                confirmButtonText: 'Ya, Keluar',
                cancelButtonText: 'Batal'
            });

            if (result.isConfirmed) {
                window.location.href = 'wasit_auth.php?exit=1';
            }
        }

        async function bukaModalGantiPosisi() {
            Swal.fire({
                title: 'Penugasan Dikendalikan Koordinator',
                text: 'Posisi JURI 1–5 tidak dapat diganti dari perangkat Juri. Hubungi Koordinator Wasit / Abritase.',
                icon: 'info',
                confirmButtonColor: '#3b82f6'
            });
        }

        // ==========================================================
        // PRESENSI JURI 1 - KHUSUS EMBU (CHECKING SEDERHANA)
        // Hanya: nama kelas, nama kontingen, nama atlet.
        // ==========================================================
        function updatePresensiButton() {
            const btn = document.getElementById('btn-presensi-wasit');
            if (!btn) return;

            const bolehTampil = (Number(posisiJuri) === 1 && currentIsRandori === false);
            btn.classList.toggle('hidden', !bolehTampil);
            btn.classList.toggle('inline-flex', bolehTampil);
        }


        // ==========================================================
        // RIWAYAT NILAI KELAS V25 - READ ONLY
        // ==========================================================
        function updateRiwayatNilaiButton() {
            const btn = document.getElementById('btn-riwayat-nilai');
            if (!btn) return;

            const bolehTampil = (
                currentIsRandori === false &&
                Number(activePesertaId || 0) > 0 &&
                Number(posisiJuri || 0) >= 1 &&
                Number(posisiJuri || 0) <= JUMLAH_JURI_EMBU
            );

            btn.classList.toggle('hidden', !bolehTampil);
            btn.classList.toggle('inline-flex', bolehTampil);
        }

        async function bukaRiwayatNilaiKelas() {
            if (currentIsRandori !== false || Number(activePesertaId || 0) <= 0) {
                Swal.fire('Riwayat Nilai', 'Belum ada peserta Embu aktif.', 'info');
                return;
            }

            Swal.fire({
                title: 'Memuat Riwayat Nilai...',
                html: '<div class="py-5 text-sm text-slate-400">Membaca nilai peserta sebelumnya pada kelas yang sama.</div>',
                allowOutsideClick: false,
                showConfirmButton: false,
                didOpen: () => Swal.showLoading()
            });

            try {
                const res = await fetch(
                    `dashboard_wasit.php?action=get_riwayat_nilai_kelas&court_id=${encodeURIComponent(courtId)}&peserta_id=${encodeURIComponent(activePesertaId)}&posisi_juri=${encodeURIComponent(posisiJuri)}&sudut=${encodeURIComponent(activeSudut)}&_=${Date.now()}`,
                    { cache: 'no-store', credentials: 'same-origin' }
                );
                const json = await res.json();

                if (!res.ok || !json || json.status !== 'success') {
                    throw new Error(json?.message || `HTTP ${res.status}`);
                }

                const items = Array.isArray(json.items) ? json.items : [];
                let html = '';

                if (!items.length) {
                    html = `
                        <div style="padding:18px;border:1px solid #334155;border-radius:12px;background:#0f172a;color:#94a3b8;font-size:13px;font-weight:700;text-align:center">
                            Belum ada peserta sebelumnya yang sudah Anda nilai pada kelas ini.
                        </div>`;
                } else {
                    html = `
                        <div style="display:flex;flex-direction:column;gap:8px;max-height:58vh;overflow-y:auto;padding-right:3px">
                            ${items.map((item) => `
                                <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;padding:12px 14px;border:1px solid #334155;border-radius:12px;background:#0b1220">
                                    <div style="min-width:0;text-align:left">
                                        <div style="font-size:10px;font-weight:900;color:#67e8f9;text-transform:uppercase;letter-spacing:.08em">
                                            NOMOR URUT ${Number(item.nomor_urut || 0)}
                                        </div>
                                        <div style="margin-top:3px;font-size:12px;font-weight:800;color:#e2e8f0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:220px">
                                            ${escPresensi(item.nama || '-')}
                                        </div>
                                    </div>
                                    <div style="flex-shrink:0;text-align:right">
                                        <div style="font-size:9px;font-weight:800;color:#64748b;text-transform:uppercase;letter-spacing:.08em">Nilai Total</div>
                                        <div style="margin-top:1px;font-size:24px;line-height:1;font-weight:900;color:#fff;font-variant-numeric:tabular-nums">
                                            ${Number(item.nilai_total || 0).toFixed(1)}
                                        </div>
                                    </div>
                                </div>
                            `).join('')}
                        </div>`;
                }

                Swal.fire({
                    width: 'min(560px, 96vw)',
                    title: 'RIWAYAT NILAI',
                    html: `
                        <div style="margin-bottom:10px;font-size:11px;font-weight:800;color:#64748b;text-transform:uppercase;letter-spacing:.06em">
                            ${escPresensi(json.kategori || 'Kelas Pertandingan')}
                        </div>
                        ${html}
                    `,
                    confirmButtonText: 'TUTUP',
                    confirmButtonColor: '#0891b2',
                    background: '#0f172a',
                    color: '#e2e8f0'
                });
            } catch (err) {
                Swal.fire({
                    title: 'Riwayat Tidak Tersedia',
                    text: err.message || 'Gagal memuat riwayat nilai.',
                    icon: 'warning',
                    confirmButtonColor: '#0891b2',
                    background: '#0f172a',
                    color: '#e2e8f0'
                });
            }
        }

        function escPresensi(value) {
            return String(value ?? '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;');
        }

        async function bukaPresensiWasit() {
            if (Number(posisiJuri) !== 1) {
                Swal.fire('Akses Presensi', 'Presensi hanya tersedia untuk Juri 1 / Wasit Utama.', 'info');
                return;
            }
            if (currentIsRandori !== false) {
                Swal.fire('Presensi Embu', 'Presensi ini hanya tersedia saat kelas Embu sedang dipertandingkan.', 'info');
                return;
            }

            Swal.fire({
                title: 'Memuat Presensi...',
                html: '<div class="py-5 text-sm text-slate-400">Mengambil data peserta kelas aktif.</div>',
                allowOutsideClick: false,
                showConfirmButton: false,
                didOpen: () => Swal.showLoading()
            });

            try {
                const res = await fetch(
                    `dashboard_wasit.php?action=get_presensi_embu&court_id=${encodeURIComponent(courtId)}&_=${Date.now()}`,
                    { cache: 'no-store', credentials: 'same-origin' }
                );
                const json = await res.json();
                if (!res.ok || !json || json.status !== 'success') {
                    throw new Error(json?.message || `HTTP ${res.status}`);
                }

                const groups = Array.isArray(json.kontingen) ? json.kontingen : [];
                let kontingenHtml = '';

                groups.forEach((group) => {
                    const atlet = Array.isArray(group.atlet) ? group.atlet : [];
                    const daftarAtlet = atlet.length
                        ? `<ol class="mt-3 space-y-2">${atlet.map((nama, i) => `
                            <li class="flex items-start gap-3 rounded-lg border border-slate-700/70 bg-slate-950/55 px-3 py-2.5">
                                <span class="flex h-6 w-6 flex-shrink-0 items-center justify-center rounded-full bg-blue-950 text-[10px] font-black text-blue-300">${i + 1}</span>
                                <span class="pt-0.5 text-sm font-bold leading-snug text-white">${escPresensi(nama)}</span>
                            </li>`).join('')}</ol>`
                        : '<div class="mt-3 rounded-lg border border-slate-700 bg-slate-950/50 p-3 text-sm text-slate-400">Nama atlet belum ditemukan pada data pendaftaran kelas ini.</div>';

                    kontingenHtml += `
                        <div class="rounded-xl border border-slate-700 bg-[#0b1220] p-4 text-left">
                            <div class="text-[9px] font-black uppercase tracking-[0.16em] text-slate-500">Kontingen</div>
                            <div class="mt-1 break-words text-base font-black text-emerald-300">${escPresensi(group.kontingen || '-')}</div>
                            ${daftarAtlet}
                        </div>`;
                });

                if (!kontingenHtml) {
                    kontingenHtml = '<div class="rounded-xl border border-slate-700 bg-slate-900 p-5 text-center text-sm text-slate-400">Data peserta belum tersedia.</div>';
                }

                Swal.fire({
                    width: 'min(720px, 96vw)',
                    title: 'PRESENSI',
                    html: `
                        <div class="text-left">
                            <div class="mb-3 rounded-xl border border-blue-900/60 bg-blue-950/30 p-4">
                                <div class="text-[9px] font-black uppercase tracking-[0.16em] text-blue-400">Kelas</div>
                                <div class="mt-1 text-lg font-black leading-snug text-white">${escPresensi(json.kategori || 'EMBU')}</div>
                            </div>
                            <div class="space-y-3" style="max-height:62vh;overflow-y:auto;padding-right:4px">${kontingenHtml}</div>
                        </div>
                    `,
                    confirmButtonText: 'TUTUP',
                    confirmButtonColor: '#3b82f6',
                    background: '#0f172a',
                    color: '#e2e8f0'
                });
            } catch (err) {
                Swal.fire({
                    title: 'Presensi Tidak Tersedia',
                    text: err.message || 'Gagal memuat data presensi.',
                    icon: 'warning',
                    confirmButtonColor: '#3b82f6',
                    background: '#0f172a',
                    color: '#e2e8f0'
                });
            }
        }

        // Perbaikan Tombol Pelanggaran agar terkirim secara stabil dari perangkat manapun
        function isTandokuAktif() {
            const kategori = String(document.getElementById('kategori-lomba')?.innerText || '').toLowerCase();
            return kategori.includes('tandoku');
        }

        function labelSudutOperasional(sudut) {
            const s=String(sudut||'').toLowerCase();
            const d=window.__mkActiveWasitData||{};
            const showPita=!!d.is_randori||Number(d.show_pita||0)===1;
            if(showPita)return s==='putih'?'PITA PUTIH':'PITA MERAH';
            const kategori=String(d.kategori||document.getElementById('kategori-lomba')?.innerText||'').toLowerCase();
            return kategori.includes('tandoku')?'TANDOKU':'EMBU';
        }

        function triggerPelanggaran() {
            const btn = document.getElementById('btnPelanggaran');
            btn.disabled = true;
            btn.classList.add('opacity-50', 'cursor-not-allowed');

            /*
             * Sinyal disimpan di server/database melalui API.
             * Dengan demikian penerima tidak bergantung pada browser/perangkat
             * yang sama. input_penilaian.php membaca sinyal yang sama melalui
             * polling server.
             */
            fetch('api_signal_pelanggaran.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json'
                },
                cache: 'no-store',
                body: JSON.stringify({
                    action: 'signal_pelanggaran',
                    status: 'active',
                    court_id: courtId,
                    posisi_juri: posisiJuri,
                    peserta_id: activePesertaId,
                    // Sudut internal tetap dikirim untuk kompatibilitas backend.
                    sudut: activeSudut,
                    // Label tampilan netral untuk Tandoku agar Input Penilaian tidak menulis "PITA".
                    label_sudut: labelSudutOperasional(activeSudut),
                    is_tandoku: isTandokuAktif() ? 1 : 0,
                    client_time: Date.now()
                })
            })
            .then(async response => {
                const data = await response.json().catch(() => ({}));
                if (!response.ok || data.status !== 'success') {
                    throw new Error(data.message || `HTTP ${response.status}`);
                }
                return data;
            })
            .then(data => {
                showToastNotif();
                console.log('Peringatan tersimpan di server:', data.signal_id);
            })
            .catch(error => {
                console.error('Error sinyal pelanggaran:', error);
                showToast('Gagal mengirim peringatan ke server.', 'error');
            })
            .finally(() => {
                setTimeout(() => { 
                    btn.disabled = false; 
                    btn.classList.remove('opacity-50', 'cursor-not-allowed');
                }, 1500);
            });
        }

        function showToastNotif() {
            const toast = document.getElementById('toastNotif');
            toast.classList.remove('hidden');
            setTimeout(() => {
                toast.classList.remove('translate-y-[-20px]', 'opacity-0');
            }, 50);

            setTimeout(() => {
                toast.classList.add('translate-y-[-20px]', 'opacity-0');
                setTimeout(() => {
                    toast.classList.add('hidden');
                }, 300);
            }, 3500);
        }

        let lastWazaContextKey = '';
        let wazaRequestKeyInFlight = '';

        function applyWazaToCards(items) {
            const list = Array.isArray(items) ? items : [];
            for (let i = 0; i < 6; i++) {
                const nomor = i + 1;
                const label = (list[i] && String(list[i]).trim() !== '')
                    ? String(list[i]).trim()
                    : `Susunan Waza Ke-${nomor} (Belum Diisi)`;
                const el = document.getElementById(`label_komp_${i}`);
                if (el) {
                    el.textContent = `${nomor}. ${label}`;
                    el.title = label;
                }
            }
        }

        async function refreshWazaForActiveSession(data, corner, force = false) {
            if (!data) return;
            const pesertaId = parseInt(data.peserta_id || 0);
            if (!pesertaId) return;

            const kategori = String(data.kategori || '');
            const kontingen = corner === 'putih'
                ? String(data.kontingen_putih || data.kontingen || '')
                : String(data.kontingen_merah || data.kontingen || '');
            const key = [pesertaId, corner, kategori, kontingen].join('|').toLowerCase();

            if (!force && lastWazaContextKey === key) return;
            if (wazaRequestKeyInFlight === key) return;
            wazaRequestKeyInFlight = key;

            try {
                const res = await fetch(
                    `dashboard_wasit.php?action=get_waza_dashboard&court_id=${courtId}&corner=${encodeURIComponent(corner)}&t=${Date.now()}`,
                    { cache: 'no-store' }
                );
                const json = await res.json();
                if (!json || json.status !== 'success') return;

                // Hindari hasil dari session lama jika partai baru baru saja dipanggil.
                if (json.peserta_id && parseInt(json.peserta_id) !== pesertaId) return;

                applyWazaToCards(json.waza || []);
                lastWazaContextKey = key;
            } catch (err) {
                console.error('Gagal memuat komposisi Waza:', err);
            } finally {
                if (wazaRequestKeyInFlight === key) wazaRequestKeyInFlight = '';
            }
        }

        function submittedScoreStorageKey(pesertaId, sudut, posisi = posisiJuri) {
            return `masskenshi_submitted_components_v1:${courtId}:${wasitId}:${Number(posisi || 0)}:${Number(pesertaId || 0)}:${String(sudut || 'merah')}`;
        }

        function saveSubmittedComponents(pesertaId, sudut, nilai) {
            try {
                const payload = {
                    peserta_id: Number(pesertaId || 0),
                    sudut: String(sudut || 'merah'),
                    posisi_juri: Number(posisiJuri || 0),
                    k_total: Number(nilai?.k_total || 0),
                    t_teknik: Number(nilai?.t_teknik || 0),
                    score_state: { ...scoreState },
                    saved_at: Date.now()
                };
                localStorage.setItem(
                    submittedScoreStorageKey(pesertaId, sudut, posisiJuri),
                    JSON.stringify(payload)
                );
            } catch (e) {}
        }


        function clearSubmittedComponentsV21(pesertaId, sudut, posisi = posisiJuri) {
            try {
                localStorage.removeItem(submittedScoreStorageKey(pesertaId, sudut, posisi));
            } catch (e) {}
        }

        const rescoreUnlockCheckingV21 = new Set();
        const rescoreUnlockLastCheckV21 = new Map();

        async function checkRescoreUnlockV21(data, sudut) {
            if (!data || currentIsRandori !== false || !panelAssignmentActive) return false;

            const pesertaId = Number(data.peserta_id || 0);
            const posisi = Number(posisiJuri || 0);
            if (pesertaId <= 0 || posisi < 1 || posisi > JUMLAH_JURI_EMBU) return false;

            sudut = String(sudut || 'merah').toLowerCase() === 'putih' ? 'putih' : 'merah';
            const key = `${pesertaId}|${sudut}|${posisi}`;
            const now = Date.now();

            if (rescoreUnlockCheckingV21.has(key)) return false;
            if (now - Number(rescoreUnlockLastCheckV21.get(key) || 0) < 700) return false;

            rescoreUnlockLastCheckV21.set(key, now);
            rescoreUnlockCheckingV21.add(key);

            try {
                const res = await fetch(
                    `dashboard_wasit.php?action=get_existing_embu_score&court_id=${encodeURIComponent(courtId)}&peserta_id=${encodeURIComponent(pesertaId)}&posisi_juri=${encodeURIComponent(posisi)}&sudut=${encodeURIComponent(sudut)}&_=${Date.now()}`,
                    { cache:'no-store', credentials:'same-origin' }
                );
                const json = (typeof readJsonWasitV22 === 'function')
                    ? await readJsonWasitV22(res, 'Cek bongkar nilai')
                    : await res.json();

                if (!res.ok || !json || json.status !== 'success') return false;

                // Bila nilai final sudah dikunci, tidak pernah reopen.
                if (json.final_locked === true) return false;

                // exists=false berarti Panitera telah membongkar row nilai Juri ini
                // (row 0/0 placeholder juga sengaja dianggap belum menilai).
                if (json.exists === false) {
                    // V23: bersihkan cache untuk KEDUA label sudut. Ini penting
                    // pada Tandoku karena data lama bisa pernah tersimpan sebagai merah/putih.
                    for (const sUnlock of ['merah','putih']) {
                        const keyUnlock = `${pesertaId}|${sUnlock}|${posisi}`;
                        existingScoreDecision.delete(keyUnlock);
                        existingScorePrompted.delete(keyUnlock);
                        existingScoreChecking.delete(keyUnlock);
                        if (typeof scoredCallGuardV261 !== 'undefined') {
                            scoredCallGuardV261.delete(keyUnlock);
                        }

                        try {
                            confirmedSubmittedDraftKeys.delete(
                                draftScoreStorageKey(pesertaId, sUnlock, posisi)
                            );
                        } catch (e) {}

                        clearDraftScore(pesertaId, sUnlock, posisi);
                        clearSubmittedComponentsV21(pesertaId, sUnlock, posisi);
                    }

                    if (Number(lastSubmittedPesertaId || 0) === pesertaId) {
                        lastSubmittedPesertaId = 0;
                        lastSubmittedSudut = '';
                    }

                    activePesertaId = 0;
                    activeSudut = '';

                    showToast('Nilai Anda dibongkar oleh Panitera. Silakan menilai ulang.', 'error');

                    // Force reset membuka form dan mengisi nilai default baru.
                    aktifkanFormPenilaian(data, true);
                    return true;
                }
            } catch (e) {
                console.error('Gagal mengecek status bongkar nilai:', e);
            } finally {
                rescoreUnlockCheckingV21.delete(key);
            }

            return false;
        }

        function restoreSubmittedComponents(pesertaId, sudut, serverK, serverT) {
            try {
                const raw = localStorage.getItem(submittedScoreStorageKey(pesertaId, sudut, posisiJuri));
                if (!raw) return false;

                const saved = JSON.parse(raw);
                const kSaved = Number(saved?.k_total || 0);
                const tSaved = Number(saved?.t_teknik || 0);

                if (Math.abs(kSaved - Number(serverK || 0)) > 0.001 ||
                    Math.abs(tSaved - Number(serverT || 0)) > 0.001) {
                    return false;
                }

                const state = saved?.score_state || {};
                for (const key of Object.keys(scoreState)) {
                    const value = Number(state[key]);
                    if (!Number.isFinite(value)) return false;
                    scoreState[key] = value;
                    const el = document.getElementById(`val_${key}`);
                    if (el) el.innerText = value.toFixed(1);
                }

                kalkulasiTotal();
                return true;
            } catch (e) {
                return false;
            }
        }

        function setRedScoreReminder(show, k = null, t = null) {
            const box = document.getElementById('nilai-merah-pengingat');
            const elK = document.getElementById('nilai-merah-k');
            const elT = document.getElementById('nilai-merah-t');
            if (!box) return;

            if (!show) {
                box.classList.add('hidden');
                if (elK) elK.textContent = '--';
                if (elT) elT.textContent = '--';
                return;
            }

            const kNum = Number(k);
            const tNum = Number(t);
            const hasK = k !== null && k !== '' && Number.isFinite(kNum);
            const hasT = t !== null && t !== '' && Number.isFinite(tNum);
            if (elK) elK.textContent = hasK ? kNum.toFixed(1) : '--';
            // T = 0.0 adalah nilai sah ketika seluruh Waza diturunkan sampai nol.
            if (elT) elT.textContent = hasT ? tNum.toFixed(1) : '--';
            box.classList.remove('hidden');
        }

        async function updateRedScoreReminder(pesertaId, sudut) {
            pesertaId = Number(pesertaId || 0);
            sudut = String(sudut || '').toLowerCase();

            // Hanya sudut PUTIH yang membutuhkan pengingat nilai sebelumnya.
            if (sudut !== 'putih' || pesertaId <= 0 || posisiJuri < 1 || posisiJuri > JUMLAH_JURI_EMBU) {
                setRedScoreReminder(false);
                return;
            }

            const key = `${pesertaId}|${Number(posisiJuri || 0)}`;

            // 1) Cache server dari pembacaan sebelumnya.
            if (redScoreReminderCache.has(key)) {
                const saved = redScoreReminderCache.get(key);
                setRedScoreReminder(true, saved.k, saved.t);
                return;
            }

            // 2) Tampilkan seketika dari nilai yang memang baru dikirim perangkat ini, bila ada.
            try {
                const decision = existingScoreDecision.get(`${pesertaId}|merah|${Number(posisiJuri || 0)}`);
                if (decision && decision.action === 'keep') {
                    setRedScoreReminder(true, Number(decision.k || 0), Number(decision.t || 0));
                } else {
                    const raw = localStorage.getItem(submittedScoreStorageKey(pesertaId, 'merah', posisiJuri));
                    if (raw) {
                        const local = JSON.parse(raw);
                        setRedScoreReminder(true, Number(local?.k_total || 0), Number(local?.t_teknik || 0));
                    } else {
                        // Tetap tampil sebagai pengingat, sementara server dibaca.
                        setRedScoreReminder(true, null, null);
                    }
                }
            } catch (e) {
                setRedScoreReminder(true, null, null);
            }

            // Hindari request berulang karena aktifkanFormPenilaian dipanggil oleh polling.
            if (redScoreReminderLoading.has(key)) return;
            redScoreReminderLoading.add(key);

            try {
                // Endpoint existing dipakai ulang: tidak ada API/tabel/fungsi scoring baru.
                const res = await fetch(
                    `dashboard_wasit.php?action=get_existing_embu_score&court_id=${encodeURIComponent(courtId)}&peserta_id=${encodeURIComponent(pesertaId)}&posisi_juri=${encodeURIComponent(posisiJuri)}&sudut=merah&_=${Date.now()}`,
                    { cache: 'no-store', credentials: 'same-origin' }
                );
                const json = await res.json();
                if (!res.ok || !json || json.status !== 'success' || !json.exists) return;

                const k = Number(json.nilai_komposisi || 0);
                const t = Number(json.nilai_teknik || 0);
                redScoreReminderCache.set(key, { k, t });

                // Pastikan response lama tidak menempel jika konteks sudah berganti.
                if (Number(activePesertaId || 0) === pesertaId && String(activeSudut || '') === 'putih') {
                    setRedScoreReminder(true, k, t);
                }
            } catch (err) {
                console.error('Gagal membaca pengingat nilai MERAH:', err);
            } finally {
                redScoreReminderLoading.delete(key);
            }
        }

        function showAlreadyScoredStandby(data, serverK, serverT) {
            setRedScoreReminder(false);
            const pesertaId = Number(data?.peserta_id || activePesertaId || 0);
            const sudut = String(data?.active_corner || activeSudut || 'merah').toLowerCase();
            activePesertaId = pesertaId;
            activeSudut = (sudut === 'putih' || sudut === 'shiro') ? 'putih' : 'merah';

            const namaAtlet = activeSudut === 'putih'
                ? String(data?.nama_putih || data?.nama || data?.nama_peserta || '-')
                : String(data?.nama_merah || data?.nama || data?.nama_peserta || '-');

            const kontingenAtlet = activeSudut === 'putih'
                ? String(data?.kontingen_putih || data?.kontingen || '-')
                : String(data?.kontingen_merah || data?.kontingen || '-');

            document.getElementById('kategori-lomba').innerText = data?.kategori || 'Embu';
            document.getElementById('nama-atlet').innerText = namaAtlet;
            document.getElementById('kontingen-atlet').innerText = kontingenAtlet;

            document.getElementById('layar-penilaian').classList.add('hidden');
            document.getElementById('footer-panel').classList.add('hidden');
            document.getElementById('info-atlet-wrapper').classList.remove('hidden');

            document.getElementById('judul-standby').innerText = 'MENUNGGU PENUGASAN';
            document.getElementById('deskripsi-standby').innerText =
                `Nilai sudah tersimpan — K ${Number(serverK || 0).toFixed(1)} · T ${Number(serverT || 0).toFixed(1)}. Tetap siaga; form akan terbuka otomatis pada panggilan berikutnya bila Anda masih ditugaskan.`;
            document.getElementById('layar-standby').classList.remove('hidden');
        }

        async function checkExistingScoreAfterRefresh(data, sudut) {
            if (!data || currentIsRandori !== false || !panelAssignmentActive) return;

            const pesertaId = Number(data.peserta_id || 0);
            if (!pesertaId || posisiJuri < 1 || posisiJuri > JUMLAH_JURI_EMBU) return;

            sudut = (String(sudut || '').toLowerCase() === 'putih') ? 'putih' : 'merah';
            const key = `${pesertaId}|${sudut}|${posisiJuri}`;

            if (existingScoreDecision.has(key)) {
                const savedDecision = existingScoreDecision.get(key);
                if (savedDecision && savedDecision.action === 'keep') {
                    showAlreadyScoredStandby(data, savedDecision.k, savedDecision.t);
                    checkRescoreUnlockV21(data, sudut);
                }
                return;
            }
            if (existingScoreChecking.has(key) || existingScorePrompted.has(key)) return;

            existingScoreChecking.add(key);
            try {
                const res = await fetch(
                    `dashboard_wasit.php?action=get_existing_embu_score&court_id=${encodeURIComponent(courtId)}&peserta_id=${encodeURIComponent(pesertaId)}&posisi_juri=${encodeURIComponent(posisiJuri)}&sudut=${encodeURIComponent(sudut)}&_=${Date.now()}`,
                    { cache: 'no-store', credentials: 'same-origin' }
                );
                const json = await res.json();

                if (!res.ok || !json || json.status !== 'success' || !json.exists) return;

                existingScorePrompted.add(key);

                const k = Number(json.nilai_komposisi || 0);
                const t = Number(json.nilai_teknik || 0);

                // Server authoritative: bila nilai ternyata sudah tersimpan,
                // hapus draft lokal agar tidak muncul lagi pada refresh berikutnya.
                clearDraftScore(pesertaId, sudut, posisiJuri);

                // NILAI SEKALI V10: sekali nilai tersimpan, perangkat Wasit hanya
                // boleh melihat hasilnya. Tidak ada lagi opsi UBAH NILAI.
                existingScoreDecision.set(key, { action: 'keep', k, t });
                showAlreadyScoredStandby(data, k, t);

                await Swal.fire({
                    title: 'ANDA SUDAH MENILAI',
                    html: `Nilai Anda untuk peserta/sudut ini sudah tersimpan.${json.final_locked ? '<br><b>Nilai sudah disahkan Panitera.</b>' : ''}<br><br>K: <b>${k.toFixed(1)}</b> &nbsp;·&nbsp; T: <b>${t.toFixed(1)}</b><br><br><span style="font-size:12px;color:#64748b">Nilai hanya dapat dikirim satu kali dari perangkat Wasit.</span>`,
                    icon: 'success',
                    confirmButtonText: 'OK',
                    confirmButtonColor: '#10b981',
                    allowOutsideClick: false,
                    allowEscapeKey: false
                });
            } catch (err) {
                console.error('Gagal mengecek nilai existing:', err);
            } finally {
                existingScoreChecking.delete(key);
            }
        }

        function cleanNamaAtletDashboard(nama, kontingen) {
            nama = String(nama || '').trim();
            kontingen = String(kontingen || '').trim();
            if (!nama || !kontingen || kontingen === '-') return nama;
            const suffix = '(' + kontingen + ')';
            if (nama.toLowerCase().endsWith(suffix.toLowerCase())) {
                return nama.slice(0, nama.length - suffix.length).trim();
            }
            return nama;
        }

        function aktifkanFormPenilaian(data, forceReset = false) {
            window.__mkActiveWasitData = data || {};
            let newPesertaId = parseInt(data.peserta_id || 0);
            let rawSudut = (data.active_corner || data.sudut || 'merah').toLowerCase();
            let newSudut = 'merah';
            if (rawSudut === 'putih' || rawSudut === 'shiro' || (data.nama === data.nama_putih && data.nama_putih !== "")) {
                newSudut = 'putih';
            }
            
            if (!newPesertaId || newPesertaId <= 0) {
                setRedScoreReminder(false);
                currentIsRandori = null;
                updatePresensiButton();
            updateRiwayatNilaiButton();
                tampilkanLayarStandby('MENUNGGU PENUGASAN', 'Tetap siaga. Bila Anda termasuk W1–W5 yang ditugaskan, form penilaian akan terbuka otomatis saat peserta dipanggil ke matras.');
                return;
            }

            let namaAtlet = data.nama || data.nama_peserta || '-';
            let kontingenAtlet = data.kontingen || '-';
            if (newSudut === 'putih' && data.nama_putih) {
                namaAtlet = data.nama_putih;
                kontingenAtlet = data.kontingen_putih || kontingenAtlet;
            }

            namaAtlet = cleanNamaAtletDashboard(namaAtlet, kontingenAtlet);

            const kategoriLomba = data.kategori || 'Embu';
            let isRandori = (parseInt(data.is_randori || 0) === 1) || (kategoriLomba.toLowerCase().includes('randori'));
            currentIsRandori = isRandori;
            updatePresensiButton();
            updateRiwayatNilaiButton();

            // Konteks baru = peserta baru / sudut baru / reset paksa.
            // Dipakai untuk memaksa Komposisi Waza dibaca ulang dan layar kembali ke atas.
            const scoringContextChanged =
                !!forceReset ||
                Number(activePesertaId || 0) !== Number(newPesertaId || 0) ||
                String(activeSudut || '') !== String(newSudut || '');

            if (!isRandori) {
                // Waza harus mengikuti peserta dan sudut aktif secara realtime.
                // Setiap PANGGIL konteks baru dipaksa refresh agar Waza lama/placeholder
                // tidak terbawa ke peserta berikutnya.
                refreshWazaForActiveSession(data, newSudut, scoringContextChanged);
            }

            if (isRandori) {
                setRedScoreReminder(false);
                document.getElementById('kategori-lomba').innerText = kategoriLomba;
                document.getElementById('nama-atlet').innerText = namaAtlet;
                document.getElementById('kontingen-atlet').innerText = kontingenAtlet;
                
                const badgePita = document.getElementById('badge-sudut-pita');
                if (badgePita) {
                    badgePita.innerText = 'RANDORI MATCH';
                    badgePita.className = 'text-[9px] font-black px-2 py-0.5 rounded-full uppercase tracking-wider bg-purple-600 text-white shadow';
                }

                document.getElementById('info-atlet-wrapper').classList.remove('hidden');
                document.getElementById('layar-penilaian').classList.add('hidden');
                document.getElementById('footer-panel').classList.add('hidden');
                
                tampilkanLayarStandby('PARTAI RANDORI', 'PERTANDINGAN RANDORI SEDANG BERLANGSUNG, WASIT TIDAK MELAKUKAN PENGISIAN NILAI');
                return;
            }

            if (!forceReset && newPesertaId === lastSubmittedPesertaId && newSudut === lastSubmittedSudut) {
                tampilkanLayarStandby(
                    'MENUNGGU PENUGASAN',
                    'Nilai sudah terkirim. Sistem tetap memantau bila Panitera membuka nilai untuk penilaian ulang.'
                );

                // V21: jangan hanya percaya cache lokal "sudah submit".
                // Jika Panitera menghapus/membongkar nilai server, perangkat Juri
                // otomatis membuka form kembali tanpa logout/login/refresh manual.
                checkRescoreUnlockV21(data, newSudut);
                return;
            }

            if (forceReset || activePesertaId !== newPesertaId || activeSudut !== newSudut) {
                activePesertaId = newPesertaId;
                activeSudut = newSudut;

                // Default hanya menjadi fallback. Setelah refresh/perangkat error,
                // draft lokal untuk konteks yang SAMA dipulihkan sesudah reset ini.
                for(let key in scoreState) {
                    scoreState[key] = 8.0;
                    let elVal = document.getElementById(`val_${key}`);
                    if(elVal) elVal.innerText = '8.0';
                }
                kalkulasiTotal();

                restoreDraftScore(newPesertaId, newSudut);
            } else {
                activeSudut = newSudut;
            }

            // Saat PUTIH aktif, tampilkan K/T MERAH milik Juri yang sama sebagai pengingat.
            // Saat MERAH aktif elemen tetap tersembunyi.
            updateRedScoreReminder(newPesertaId, activeSudut);

            const badgePita = document.getElementById('badge-sudut-pita');
            if (badgePita) {
                const showPita = !!data.is_randori || Number(data.show_pita || 0) === 1;
                if (!showPita) {
                    const isTandoku = String(kategoriLomba || '').toLowerCase().includes('tandoku');
                    badgePita.innerText = isTandoku ? 'TANDOKU' : 'EMBU';
                    badgePita.className = 'text-[9px] font-black px-2 py-0.5 rounded-full uppercase tracking-wider bg-blue-600 text-white shadow';
                } else if (activeSudut === 'putih') {
                    badgePita.innerText = 'PITA PUTIH';
                    badgePita.className = 'text-[9px] font-black px-2 py-0.5 rounded-full uppercase tracking-wider bg-slate-100 text-slate-900 border border-slate-300 shadow';
                } else {
                    badgePita.innerText = 'PITA MERAH';
                    badgePita.className = 'text-[9px] font-black px-2 py-0.5 rounded-full uppercase tracking-wider bg-red-600 text-white shadow';
                }
            }

            document.getElementById('nama-atlet').innerText = namaAtlet;
            document.getElementById('kontingen-atlet').innerText = kontingenAtlet;
            document.getElementById('kategori-lomba').innerText = kategoriLomba;

            document.getElementById('layar-standby').classList.add('hidden');
            document.getElementById('info-atlet-wrapper').classList.remove('hidden');
            document.getElementById('layar-penilaian').classList.remove('hidden');
            document.getElementById('footer-panel').classList.remove('hidden');

            // Pastikan bagian KOMPOSISI WAZA (bagian pertama form) tidak terlihat
            // seolah "hilang" karena posisi scroll dari penilaian sebelumnya.
            if (scoringContextChanged) {
                try { window.scrollTo({ top: 0, left: 0, behavior: 'auto' }); }
                catch (e) { window.scrollTo(0, 0); }
            }

            // Setelah refresh browser, server menjadi sumber kebenaran apakah Juri ini sudah mengirim nilai.
            if (!forceReset && !(newPesertaId === lastSubmittedPesertaId && newSudut === lastSubmittedSudut)) {
                checkExistingScoreAfterRefresh(data, newSudut);
            }
        }

        function tampilkanLayarStandby(pesan = 'MENUNGGU PENUGASAN', deskripsi = 'Tetap siaga. Form penilaian akan terbuka otomatis saat Anda ditugaskan dan peserta dipanggil ke matras.') {
            setRedScoreReminder(false);
            activePesertaId = 0;
            if (pesan === 'MENUNGGU PENUGASAN') {
                lastWazaContextKey = '';
                try { window.scrollTo({ top: 0, left: 0, behavior: 'auto' }); }
                catch (e) { window.scrollTo(0, 0); }
            }
            document.getElementById('judul-standby').innerText = pesan;
            document.getElementById('deskripsi-standby').innerText = deskripsi;
            document.getElementById('layar-penilaian').classList.add('hidden');
            document.getElementById('footer-panel').classList.add('hidden');
            document.getElementById('info-atlet-wrapper').classList.add('hidden');
            document.getElementById('layar-standby').classList.remove('hidden');
        }

        // ==========================================================
        // OPTIMASI RESOURCE B1 - STATE WASIT REALTIME
        // - endpoint khusus read-only (tanpa DDL)
        // - tidak boleh ada polling overlap
        // - LOGIN SEMUA + PENUGASAN REALTIME V3:
        //   semua Wasit boleh tetap login dalam mode MENUNGGU PENUGASAN
        // - state Panel dibaca ringan tiap 2 detik saat tab terlihat; Pusher/Broadcast mempercepat PANGGIL
        // - background dilonggarkan 10 detik untuk menjaga resource hosting
        // - BroadcastChannel/localStorage mempercepat PANGGIL pada browser yang sama
        // ==========================================================
        let wasitPollTimer = null;
        let wasitPollInFlight = false;
        let wasitPollAbort = null;

        // PEMENANG EMBU KE HP WASIT V1
        // Simpan konteks partai terakhir walaupun layar kembali ke standby setelah Juri mengirim nilai.
        let lastCalledPesertaId = 0;
        let lastCallWasActive = false;
        let finalWinnerCheckInFlight = false;
        const finalWinnerShown = new Set();
        let finalWinnerModalPesertaId = 0;

        function scheduleWasitPoll(delayMs = 0) {
            if (wasitPollTimer) clearTimeout(wasitPollTimer);
            wasitPollTimer = setTimeout(checkActiveSession, Math.max(0, Number(delayMs) || 0));
        }

        function wasitNextPollDelay(hasActive = false) {
            if (document.hidden) return 10000;
            // Semua perangkat Wasit boleh login bersamaan. Endpoint ini sengaja ringan.
            // 2 detik cukup responsif untuk penugasan Koordinator tanpa membebani shared hosting.
            return 2000;
        }

        function applyPanelAssignment(assignment) {
            assignment = assignment || {};
            const wasActive = panelAssignmentActive;
            const oldPos = Number(posisiJuri || 0);
            const newActive = !!assignment.active;
            const newPos = Number(assignment.posisi_juri || 0);
            panelPendingPosition = Number(assignment.pending_posisi_juri || 0);
            const newVersion = Number(assignment.assignment_version || 0);

            panelAssignmentActive = newActive && newPos >= 1 && newPos <= JUMLAH_JURI_EMBU;
            posisiJuri = panelAssignmentActive ? newPos : 0;
            panelAssignmentVersion = newVersion;

            // Jika role/slot berubah, context submit lama tidak boleh terbawa ke slot baru.
            if (wasActive !== panelAssignmentActive || (panelAssignmentActive && oldPos !== posisiJuri)) {
                activePesertaId = 0;
                lastSubmittedPesertaId = 0;
                lastSubmittedSudut = '';
                existingScoreDecision.clear();
                existingScorePrompted.clear();
                existingScoreChecking.clear();
            }

            const label = document.getElementById('label-posisi-aktif');
            if (label) {
                if (panelAssignmentActive) {
                    label.innerText = `JURI ${posisiJuri}`;
                    label.className = 'text-emerald-400 text-[11px] font-black';
                } else if (panelPendingPosition > 0) {
                    label.innerText = `MENUNGGU → JURI ${panelPendingPosition}`;
                    label.className = 'text-amber-400 text-[11px] font-black';
                } else {
                    label.innerText = 'MENUNGGU PENUGASAN';
                    label.className = 'text-amber-400 text-[11px] font-black';
                }
            }

            updatePresensiButton();
            updateRiwayatNilaiButton();

            if ((!wasActive && panelAssignmentActive) || (wasActive && panelAssignmentActive && oldPos !== posisiJuri)) {
                showToast(`Anda ditugaskan sebagai JURI ${posisiJuri}`, 'success');
            } else if (wasActive && !panelAssignmentActive) {
                showToast('Penugasan berubah. Anda kembali menunggu penugasan Koordinator.', 'error');
                tampilkanLayarStandby(
                    'MENUNGGU PENUGASAN',
                    'Anda sudah login dan tetap siaga. Form penilaian akan aktif otomatis bila Koordinator menugaskan Anda kembali sebagai JURI 1–5.'
                );
            }
        }


        async function showFinalEmbuWinner(pesertaId) {
            pesertaId = Number(pesertaId || 0);
            if (finalWinnerCheckInFlight || pesertaId <= 0) return;

            finalWinnerCheckInFlight = true;
            try {
                const res = await fetch(
                    `dashboard_wasit.php?action=get_final_embu_winner&court_id=${encodeURIComponent(courtId)}&peserta_id=${encodeURIComponent(pesertaId)}&_=${Date.now()}`,
                    { cache: 'no-store', credentials: 'same-origin' }
                );
                const data = await res.json();
                if (!res.ok || !data || data.status !== 'success' || data.ready !== true) return;

                const winner = String(data.pemenang || '').toLowerCase();
                const key = `${Number(data.peserta_id || pesertaId)}|${winner}|${Number(data.total_nilai_merah || 0)}|${Number(data.total_nilai_putih || 0)}`;
                if (finalWinnerShown.has(key)) return;
                finalWinnerShown.add(key);

                const pesertaFinal = Number(data.peserta_id || pesertaId);
                finalWinnerModalPesertaId = pesertaFinal;

                const nilaiMerah = Number(data.total_nilai_merah || 0).toFixed(2);
                const nilaiPutih = Number(data.total_nilai_putih || 0).toFixed(2);
                const kategori = escPresensi(data.kategori || 'EMBU');
                const namaPemenang = escPresensi(data.nama_pemenang || '-');
                const kontingenPemenang = escPresensi(data.kontingen_pemenang || '-');

                let pitaText = 'IMBANG';
                let pitaBadge = '<span style="display:inline-block;background:#475569;color:#fff;padding:5px 12px;border-radius:999px;font-weight:900;font-size:11px">IMBANG</span>';
                let icon = 'info';
                if (winner === 'merah') {
                    pitaText = 'MERAH';
                    pitaBadge = '<span style="display:inline-block;background:#dc2626;color:#fff;padding:5px 12px;border-radius:999px;font-weight:900;font-size:11px">MERAH</span>';
                    icon = 'success';
                } else if (winner === 'putih') {
                    pitaText = 'PUTIH';
                    pitaBadge = '<span style="display:inline-block;background:#f8fafc;color:#0f172a;border:1px solid #cbd5e1;padding:5px 12px;border-radius:999px;font-weight:900;font-size:11px">PUTIH</span>';
                    icon = 'success';
                }

                await Swal.fire({
                    title: winner === 'imbang' ? 'HASIL PERTANDINGAN' : '🏆 PEMENANG',
                    html: `
                        <div style="font-size:11px;font-weight:800;color:#64748b;text-transform:uppercase;letter-spacing:.08em;margin-bottom:8px">${kategori}</div>
                        <div style="margin-bottom:12px">${pitaBadge}</div>
                        ${winner !== 'imbang' ? `<div style="font-size:20px;font-weight:900;color:#0f172a;line-height:1.2">${namaPemenang}</div><div style="font-size:12px;font-weight:700;color:#64748b;margin-top:4px">${kontingenPemenang}</div>` : ''}
                        <div style="display:flex;justify-content:center;gap:8px;margin-top:16px;font-size:12px;font-weight:800">
                            <span style="background:#fee2e2;color:#991b1b;padding:7px 10px;border-radius:9px">MERAH ${nilaiMerah}</span>
                            <span style="background:#f1f5f9;color:#0f172a;padding:7px 10px;border-radius:9px;border:1px solid #cbd5e1">PUTIH ${nilaiPutih}</span>
                        </div>
                    `,
                    icon,
                    confirmButtonText: 'SIAP',
                    confirmButtonColor: '#10b981',
                    allowOutsideClick: true,
                    allowEscapeKey: true,
                    timer: 7000,
                    timerProgressBar: true
                });

                if (finalWinnerModalPesertaId === pesertaFinal) finalWinnerModalPesertaId = 0;
            } catch (err) {
                if (err && err.name !== 'AbortError') console.error('Gagal membaca pemenang final Embu:', err);
            } finally {
                finalWinnerCheckInFlight = false;
            }
        }


        // ==========================================================
        // V26.1 HARD SERVER GUARD AFTER REFRESH
        // Form nilai tidak boleh pernah dibuka untuk konteks yang
        // server-nya sudah mempunyai nilai valid Juri ini.
        // ==========================================================
        const scoredCallGuardV261 = new Map();

        async function serverSaysAlreadyScoredV261(data) {
            if (!data || !panelAssignmentActive) return { scored:false };

            const pesertaId = Number(data.peserta_id || 0);
            if (pesertaId <= 0 || posisiJuri < 1 || posisiJuri > JUMLAH_JURI_EMBU) {
                return { scored:false };
            }

            const kategori = String(data.kategori || '').toLowerCase();
            const isRandori = Number(data.is_randori || 0) === 1 || kategori.includes('randori');
            if (isRandori) return { scored:false };

            let sudut = String(data.active_corner || data.sudut || 'merah').toLowerCase();
            sudut = (sudut === 'putih' || sudut === 'shiro') ? 'putih' : 'merah';

            const key = `${pesertaId}|${sudut}|${Number(posisiJuri)}`;

            try {
                const res = await fetch(
                    `dashboard_wasit.php?action=get_existing_embu_score&court_id=${encodeURIComponent(courtId)}&peserta_id=${encodeURIComponent(pesertaId)}&posisi_juri=${encodeURIComponent(posisiJuri)}&sudut=${encodeURIComponent(sudut)}&_=${Date.now()}`,
                    {
                        cache:'no-store',
                        credentials:'same-origin',
                        headers:{'Accept':'application/json','Cache-Control':'no-cache'}
                    }
                );

                const json = (typeof readJsonWasitV22 === 'function')
                    ? await readJsonWasitV22(res, 'Hard guard nilai existing')
                    : await res.json();

                if (!res.ok || !json || json.status !== 'success') {
                    return { scored:false };
                }

                if (json.exists === true) {
                    const k = Number(json.nilai_komposisi || 0);
                    const t = Number(json.nilai_teknik || 0);

                    scoredCallGuardV261.set(key, {
                        scored:true,
                        k,
                        t,
                        final_locked: json.final_locked === true
                    });

                    existingScoreDecision.set(key, { action:'keep', k, t });
                    existingScorePrompted.add(key);
                    clearDraftScore(pesertaId, sudut, posisiJuri);

                    lastSubmittedPesertaId = pesertaId;
                    lastSubmittedSudut = sudut;

                    return {
                        scored:true,
                        pesertaId,
                        sudut,
                        k,
                        t,
                        final_locked: json.final_locked === true
                    };
                }

                scoredCallGuardV261.delete(key);
                return { scored:false, pesertaId, sudut };
            } catch (e) {
                console.warn('V26.1 hard server guard:', e);
                return { scored:false };
            }
        }

        function showScoredStandbyV261(result) {
            const k = Number(result?.k || 0);
            const t = Number(result?.t || 0);

            tampilkanLayarStandby(
                'MENUNGGU PENUGASAN',
                `Nilai partai ini sudah tersimpan — K ${k.toFixed(1)} · T ${t.toFixed(1)}. Form tidak akan dibuka lagi untuk partai yang sama.`
            );
        }

        async function checkActiveSession() {
            if (wasitPollInFlight) return;
            wasitPollInFlight = true;

            let hasActive = activePesertaId > 0;
            wasitPollAbort = ('AbortController' in window) ? new AbortController() : null;
            const timeoutId = setTimeout(() => {
                try { if (wasitPollAbort) wasitPollAbort.abort(); } catch (e) {}
            }, 4500);

            try {
                // V20: saat tidak aktif, cek apakah Koordinator meminjam/memindahkan
                // Wasit ke Court lain. Jika ya, reload ke konteks Court baru.
                if (!panelAssignmentActive) {
                    try {
                        const rg = await fetch(
                            `dashboard_wasit.php?action=resolve_global_assignment&_=${Date.now()}`,
                            { cache:'no-store', credentials:'same-origin' }
                        );
                        const gd = await rg.json();
                        const ga = gd && gd.assignment ? gd.assignment : null;
                        const globalCourt = ga && ga.active ? Number(ga.court_id || 0) : 0;
                        if (globalCourt > 0 && globalCourt !== Number(courtId)) {
                            window.location.replace(`dashboard_wasit.php?court_id=${encodeURIComponent(globalCourt)}`);
                            return;
                        }
                    } catch (e) {
                        // Poll utama tetap berjalan memakai Court terakhir.
                    }
                }

                const url = `api_wasit_state.php?court_id=${encodeURIComponent(courtId)}&_=${Date.now()}`;
                const res = await fetch(url, {
                    method: 'GET',
                    cache: 'no-store',
                    credentials: 'same-origin',
                    signal: wasitPollAbort ? wasitPollAbort.signal : undefined
                });
                if (!res.ok) throw new Error('HTTP ' + res.status);

                const json = await res.json();
                if (!json || json.status !== 'success') throw new Error(json?.message || 'State Wasit tidak valid');
                applyPanelAssignment(json.assignment || {});

                const callNowActive = json.call_active === true && json.data && parseInt(json.data.peserta_id || 0) > 0;
                if (lastCallWasActive && !callNowActive) {
                    // Cek hasil final sebelum melihat apakah susunan Juri sudah berganti untuk partai berikutnya.
                    // Dengan begitu Juri yang selesai bertugas tetap sempat menerima hasil partai yang baru selesai.
                    const pesertaBaruSelesai = Number(lastCalledPesertaId || 0);
                    lastCallWasActive = false;
                    if (pesertaBaruSelesai > 0) showFinalEmbuWinner(pesertaBaruSelesai);
                }

                if (!panelAssignmentActive) {
                    hasActive = false;
                    currentIsRandori = null;
                    const msg = panelPendingPosition > 0
                        ? `Anda sudah login dan menunggu aktivasi sebagai JURI ${panelPendingPosition}. Posisi akan aktif otomatis sesuai keputusan Koordinator.`
                        : 'Anda sudah login. Tetap siaga; posisi JURI 1–5 akan aktif otomatis saat Koordinator menugaskan Anda.';
                    tampilkanLayarStandby('MENUNGGU PENUGASAN', msg);
                } else if (json.call_active === true && json.data && parseInt(json.data.peserta_id || 0) > 0) {
                    // HANYA PANGGIL KE MATRAS (panitera_assignment_state=active)
                    // yang boleh membuka form penilaian.
                    hasActive = true;

                    // Simpan ID partai secara terpisah karena tampilkanLayarStandby() memang
                    // mengosongkan activePesertaId setelah Juri selesai mengirim nilai.
                    lastCalledPesertaId = parseInt(json.data.peserta_id || 0);
                    lastCallWasActive = true;

                    // Bila popup pemenang lama masih terbuka dan partai berikutnya dipanggil,
                    // tutup otomatis agar form penilaian baru tidak terhalang.
                    if (finalWinnerModalPesertaId > 0 && Number(finalWinnerModalPesertaId) !== Number(lastCalledPesertaId)) {
                        try { Swal.close(); } catch (e) {}
                        finalWinnerModalPesertaId = 0;
                    }

                    // V26.1 HARD GUARD:
                    // Server dicek SEBELUM form dibuka. Jika nilai sudah ada,
                    // form tidak pernah dirender kembali walau browser di-refresh.
                    const scoredStateV261 = await serverSaysAlreadyScoredV261(json.data);
                    if (scoredStateV261.scored === true) {
                        showScoredStandbyV261(scoredStateV261);
                    } else {
                        aktifkanFormPenilaian(json.data, false);
                    }
                } else {
                    hasActive = false;
                    currentIsRandori = null;
                    updatePresensiButton();
            updateRiwayatNilaiButton();
                    tampilkanLayarStandby(
                        'MENUNGGU PENUGASAN',
                        `Anda terdaftar sebagai JURI ${posisiJuri}. Tetap siaga; form penilaian akan terbuka otomatis saat Input Penilaian menekan PANGGIL KE MATRAS.`
                    );
                }
            } catch (err) {
                // Jangan mengosongkan layar hanya karena satu request timeout/gagal.
                if (err && err.name !== 'AbortError') console.error('Gagal memeriksa sesi matras:', err);
            } finally {
                clearTimeout(timeoutId);
                wasitPollInFlight = false;
                wasitPollAbort = null;
                scheduleWasitPoll(wasitNextPollDelay(hasActive));
            }
        }

        // Jalankan segera saat halaman siap.
        scheduleWasitPoll(0);

        const pusher = new Pusher('36379c940a3463e0e596', { cluster: 'ap1' });
        const channel = pusher.subscribe(`channel-court-${courtId}-tv`);

        channel.bind('update-layar-tv', function(data) {
            // Panel Wasit adalah sumber otorisasi. Pusher hanya mempercepat refresh;
            // jangan langsung membuka form; hak menilai tetap harus dibaca dari Panel Wasit.
            scheduleWasitPoll(100);
        });

        // Reuse sinyal yang sudah dikirim Input Penilaian A2 untuk Layar TV.
        // Dashboard Wasit tidak membutuhkan perubahan pada input_penilaian.php.
        let wasitSyncChannel = null;
        try {
            if ('BroadcastChannel' in window) {
                wasitSyncChannel = new BroadcastChannel('kempo_tv_sync_channel');
                wasitSyncChannel.addEventListener('message', (event) => {
                    const packet = event.data || {};
                    if (Number(packet.court_id || 0) !== Number(courtId)) return;
                    if (['MAT_CALL_UPDATED', 'TV_PRESENTATION_PREVIEW', 'TV_SCORE_FINAL', 'TV_WINNER_PREVIEW'].includes(String(packet.type || ''))) {
                        scheduleWasitPoll(0);
                    }
                });
            }
        } catch (e) { wasitSyncChannel = null; }

        window.addEventListener('storage', (event) => {
            if (event.key !== `kempo_tv_sync_court_${courtId}` || !event.newValue) return;
            try {
                const packet = JSON.parse(event.newValue);
                if (Number(packet.court_id || 0) === Number(courtId)) scheduleWasitPoll(0);
            } catch (e) {}
        });

        document.addEventListener('visibilitychange', () => {
            if (document.hidden) {
                scheduleWasitPoll(10000);
            } else {
                scheduleWasitPoll(100);
            }
        });

        function modifyScore(id, stepAmount) {
            let current = scoreState[id];
            let next = current + stepAmount;

            // Hanya KOMPOSISI WAZA (komp_0..komp_5) yang boleh turun sampai 0.0.
            // Ekspresi & Kerapian (teknik_*) tetap mengikuti minimum 6.0.
            const minAllowed = String(id).startsWith('komp_') ? CONFIG.minKomp : CONFIG.minTeknik;
            
            if(next >= minAllowed && next <= CONFIG.max) {
                scoreState[id] = next;
                document.getElementById(`val_${id}`).innerText = next.toFixed(1);
                
                const card = document.getElementById(`card_${id}`);
                const animClass = stepAmount > 0 ? 'flash-green' : 'flash-red';
                card.classList.remove('flash-green', 'flash-red');
                void card.offsetWidth;
                card.classList.add(animClass);
                
                if(navigator.vibrate) navigator.vibrate(stepAmount > 0 ? 30 : [20, 20, 20]);
                kalkulasiTotal();

                // V18: simpan sinkron setiap sentuhan +/-.
                // Jadi reload/crash setelah tap terakhir tidak mengembalikan nilai ke default.
                saveDraftScore(activePesertaId, activeSudut);
            } else {
                if(navigator.vibrate) navigator.vibrate(100);
            }
        }

        function kalkulasiTotal() {
            // EMBU K/T FIX V1
            // K = TOTAL 10 komponen (6 Waza + 4 Ekspresi/Kerapian)
            // T = nilai Teknik = TOTAL 6 komponen Waza saja (dipakai untuk tie-break)
            let totalWaza6 = 0;
            for(let i=0; i<6; i++) totalWaza6 += scoreState[`komp_${i}`];

            let totalEkspresi4 = 0;
            for(let i=0; i<4; i++) totalEkspresi4 += scoreState[`teknik_${i}`];

            const kTotal10 = totalWaza6 + totalEkspresi4;
            const tTeknik6 = totalWaza6;
            
            const elSkorAkhir = document.getElementById('skor-akhir');
            if(elSkorAkhir) elSkorAkhir.innerText = kTotal10.toFixed(1);
            
            return {
                waza6: totalWaza6.toFixed(1),
                ekspresi4: totalEkspresi4.toFixed(1),
                k_total: kTotal10.toFixed(1),
                t_teknik: tTeknik6.toFixed(1),
                total: kTotal10.toFixed(1)
            };
        }

        async function kirimNilai() {
            if (!panelAssignmentActive || posisiJuri < 1 || posisiJuri > JUMLAH_JURI_EMBU) {
                Swal.fire('Penugasan Tidak Aktif', 'Anda sudah login tetapi belum/tidak lagi ditugaskan sebagai JURI aktif oleh Koordinator Wasit.', 'warning');
                scheduleWasitPoll(0);
                return;
            }
            if (!activePesertaId || activePesertaId <= 0) {
                Swal.fire('Perhatian', 'Belum ada peserta/partai aktif yang dipanggil ke matras.', 'warning');
                return;
            }

            const nilai = kalkulasiTotal();
            const kategoriAktif = String(document.getElementById('kategori-lomba')?.innerText || '').toLowerCase();
            const teksSudut = kategoriAktif.includes('tandoku')
                ? 'TANDOKU'
                : (activeSudut === 'putih' ? 'PUTIH' : 'MERAH');

            // V19: snapshot konteks submit. Polling tidak boleh mengubah ID/posisi
            // yang sedang diverifikasi di tengah request.
            const submitPesertaId = Number(activePesertaId);
            const submitSudut = String(activeSudut || 'merah').toLowerCase();
            const submitPosisi = Number(posisiJuri);
            const expectedK = Number(nilai.k_total);
            const expectedT = Number(nilai.t_teknik);

            const konfirmasi = await Swal.fire({
                title: `Kirim Nilai ${teksSudut}?`,
                html: `<b>JURI ${submitPosisi}</b><br>6 Waza: <b>${nilai.waza6}</b><br>4 Ekspresi & Kerapian: <b>${nilai.ekspresi4}</b><hr class="my-2 border-slate-700"><b>K — Total 10 Komponen: ${nilai.k_total}</b><br><b>T — Teknik / 6 Waza: ${nilai.t_teknik}</b>`,
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#3b82f6',
                cancelButtonColor: '#64748b',
                confirmButtonText: 'Ya, Kirim!'
            });

            if (!konfirmasi.isConfirmed) return;

            // Simpan sekali lagi tepat sebelum request. Jika browser mati ketika request
            // berjalan, refresh tetap dapat memulihkan input terakhir.
            saveDraftScore(submitPesertaId, submitSudut);

            const btn = document.getElementById('btn-kirim');
            btn.disabled = true;
            btn.innerHTML = '<span class="animate-spin text-xl">↻</span> MENGIRIM & MEMVERIFIKASI...';

            const resetButton = () => {
                btn.disabled = false;
                btn.innerHTML = '<svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"></path></svg> KIRIM';
            };

            const finishVerifiedSubmission = async (storedK, storedT, message = '') => {
                storedK = Number(storedK);
                storedT = Number(storedT);

                // Baru di titik ini draft boleh hilang.
                markSubmittedDraftConfirmed(submitPesertaId, submitSudut, submitPosisi);

                lastSubmittedPesertaId = submitPesertaId;
                lastSubmittedSudut = submitSudut;

                // Snapshot komponen yang SUDAH TERKIRIM tetap disimpan untuk guard existing.
                saveSubmittedComponents(submitPesertaId, submitSudut, nilai);

                existingScoreDecision.set(
                    `${submitPesertaId}|${submitSudut}|${submitPosisi}`,
                    { action: 'keep', k: storedK, t: storedT }
                );
                if (typeof scoredCallGuardV261 !== 'undefined') {
                    scoredCallGuardV261.set(
                        `${submitPesertaId}|${submitSudut}|${submitPosisi}`,
                        { scored:true, k:storedK, t:storedT, final_locked:false }
                    );
                }

                await Swal.fire({
                    title: 'Nilai Terverifikasi',
                    html: `${message || 'Nilai sudah tersimpan di server.'}<br><br>K: <b>${storedK.toFixed(1)}</b> &nbsp;·&nbsp; T: <b>${storedT.toFixed(1)}</b>`,
                    icon: 'success',
                    timer: 1400,
                    showConfirmButton: false
                });

                tampilkanLayarStandby(
                    'MENUNGGU PENUGASAN',
                    'Nilai sudah tersimpan dan terverifikasi di server. Tetap siaga untuk penugasan berikutnya.'
                );
                scheduleWasitPoll(250);
                resetButton();
            };

            const payloadNilai = {
                action: 'submit_nilai',
                court_id: courtId,
                posisi_juri: submitPosisi,
                peserta_id: submitPesertaId,
                sudut: submitSudut,
                nilai_komposisi: nilai.k_total,
                nilai_teknik: nilai.t_teknik,
                kt_version: 2
            };

            try {
                const response = await fetch('dashboard_wasit.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json'
                    },
                    cache: 'no-store',
                    body: JSON.stringify(payloadNilai)
                });

                const result = await readJsonWasitV22(response, 'Kirim nilai');

                // Server mengatakan nilai sudah ada: itu sendiri merupakan bukti
                // nilai final sudah berada di penilaian_sementara.
                if (result && result.status === 'already_scored') {
                    const kSudah = Number(result.nilai_komposisi || 0);
                    const tSudah = Number(result.nilai_teknik || 0);
                    await finishVerifiedSubmission(
                        kSudah,
                        tSudah,
                        'Server mengonfirmasi nilai ini sudah tersimpan sebelumnya.'
                    );
                    return;
                }

                if (!response.ok) {
                    throw new Error(result?.message || `HTTP ${response.status}`);
                }

                // V19: response success WAJIB membawa verified=true dan nilai read-back.
                if (!result || result.status !== 'success' || result.verified !== true) {
                    throw new Error(
                        result?.message ||
                        'Server belum memberikan konfirmasi bahwa nilai benar-benar tersimpan.'
                    );
                }

                const storedK = Number(result.stored_k);
                const storedT = Number(result.stored_t);
                const responseMatches = Number.isFinite(storedK) &&
                    Number.isFinite(storedT) &&
                    Math.abs(storedK - expectedK) < 0.001 &&
                    Math.abs(storedT - expectedT) < 0.001;

                if (!responseMatches) {
                    throw new Error('Nilai read-back server tidak sama dengan nilai yang dikirim. Draft tetap disimpan.');
                }

                // Verifikasi kedua dari endpoint read-only yang juga dipakai saat refresh.
                // Bila endpoint ini sesaat gagal tetapi POST sudah verified, read-back POST
                // tetap authoritative karena dilakukan setelah COMMIT pada DB yang sama.
                const secondCheck = await verifySubmittedScoreOnServer(
                    submitPesertaId,
                    submitSudut,
                    submitPosisi,
                    expectedK,
                    expectedT,
                    3
                );

                if (secondCheck.ok) {
                    await finishVerifiedSubmission(
                        secondCheck.k,
                        secondCheck.t,
                        result.message || 'Nilai berhasil disimpan dan diverifikasi.'
                    );
                } else {
                    await finishVerifiedSubmission(
                        storedK,
                        storedT,
                        result.message || 'Nilai berhasil disimpan dan diverifikasi oleh server.'
                    );
                }
            } catch (error) {
                // Penting: response bisa hilang padahal server sudah sempat COMMIT.
                // Sebelum menyatakan gagal, cek DB sekali lagi. Bila benar ada,
                // anggap sukses. Bila tidak ada, draft TIDAK dihapus.
                const recoveryCheck = await verifySubmittedScoreOnServer(
                    submitPesertaId,
                    submitSudut,
                    submitPosisi,
                    expectedK,
                    expectedT,
                    3
                );

                if (recoveryCheck.ok) {
                    await finishVerifiedSubmission(
                        recoveryCheck.k,
                        recoveryCheck.t,
                        'Respons kirim sempat terputus, tetapi nilai ditemukan dan terverifikasi di server.'
                    );
                    return;
                }

                // Belum terbukti tersimpan: pertahankan draft dan form.
                saveDraftScore(submitPesertaId, submitSudut);
                await Swal.fire({
                    title: 'Nilai Belum Terverifikasi',
                    html: `Nilai belum dapat dipastikan masuk ke server.<br><br><b>Draft terakhir tetap tersimpan di perangkat ini.</b><br>Jika halaman direfresh, nilai terakhir akan dipulihkan dan tidak kembali ke default.<br><br><div style="margin-top:10px;padding:8px 10px;border-radius:8px;background:#fff7ed;color:#9a3412;font-size:12px;font-weight:700">${String(error?.message || error || 'Verifikasi server gagal')}</div>`,
                    icon: 'warning',
                    confirmButtonText: 'OK',
                    confirmButtonColor: '#f59e0b'
                });
                resetButton();
            }
        }
    </script>
</body>
</html>
