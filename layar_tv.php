<?php
// V10.38 - timer Randori di tengah antara kedua peserta; HTML/CSS saja.
// V10.37 - mirror timer Input Penilaian khusus Randori; Embu tanpa timer TV.
// MASSKENSHI LAYAR TV V10.35 REALTIME INPUT PENILAIAN SYNC GUARD
// - Memulihkan critical-state signature yang sempat hilang pada versi terbaru.
// - Perubahan peserta, call_active, sudut aktif, skor, SAHKAN, winner, dan presensi
//   tetap dirender walaupun snapshot_version server kebetulan tidak berubah.
// - Polling aktif dipercepat ringan agar respons lintas perangkat terasa lebih realtime.
// - Tidak mengubah scoring, SAHKAN NILAI, winner, ranking, database, atau fungsi pertandingan.
// MASSKENSHI LAYAR TV V10.34 RANKING VERTICAL DESCENDING LIST
// - Overlay peringkat Embu selalu tampil 1 kolom menurun: 1,2,3,4,dst.
// - Tidak mengubah nilai, tie-break, ranking, polling, winner, standby, atau database.
// MASSKENSHI LAYAR TV SAFE LOGO KONTINGEN AUTHORITATIVE
// - Logo TV selalu disinkronkan sekali per peserta dari kontingen.logo_kontingen (Manajemen Kontingen).
// - Foto besar, scoring, ranking, polling utama, winner, standby, dan database tidak diubah.
// MASSKENSHI LAYAR TV V10.26 FONT PENILAIAN JURI DIPERBESAR
// - Angka K / T pada tiap kartu Juri diperbesar agar lebih terbaca dari jarak TV.
// - Mode 3 Juri tetap lebih besar daripada mode 5 Juri.
// - Judul JURI dan label K / T ikut dinaikkan sedikit agar proporsional.
// - Tidak mengubah scoring, polling, tie-break, winner, ranking, standby, database, atau fungsi existing.
// MASSKENSHI LAYAR TV V10.25 K/T INLINE JUDGE CARD
// - Basis V10.24 Foto Lebih Besar.
// - Kartu Juri Embu menampilkan nilai model K / T dalam satu baris.
// - Baris TOTAL per Juri dihilangkan karena K sudah mewakili total 10 komponen.
// - Mode 3 Juri tetap proporsional/lebar; mode 5 Juri tetap kompak.
// - Tidak mengubah database, scoring, tie-break, polling, SAHKAN, winner, standby, ranking, atau fungsi existing.
// MASSKENSHI LAYAR TV V10.23 DYNAMIC 3/5 JURI BROADCAST LAYOUT
// - Layout hasil Embu otomatis proporsional untuk 3 atau 5 juri sesuai data penilaian aktif.
// - 3 juri: 3 kartu lebar dan seimbang; 5 juri: 5 kartu compact satu baris.
// - Hanya mengubah presentasi layar hasil; skor, polling, pengesahan, winner, ranking, standby, dan logika lomba tidak diubah.
// MASSKENSHI LAYAR TV V10.24 LARGER PROPORTIONAL ATHLETE PHOTOS
// - Foto peserta pada hasil Embu diperbesar proporsional untuk layout 3/5 juri.
// - PRESENTATION ONLY: logika skor, polling, pengesahan, winner, ranking, dan standby tidak diubah.
// MASSKENSHI LAYAR TV V10.32 GARIS CORET DIAGONAL MERAH 50 PERSEN
// - Menambahkan garis coret diagonal MERAH transparan 50% pada kartu Juri DICORET.
// - Angka K / T tetap terang dan terbaca; hanya presentasi/CSS yang diubah.
// MASSKENSHI LAYAR TV V10.29 DICORET TETAP TERBACA
// - Kartu Juri DICORET tetap kontras, tetapi angka K/T tidak diredupkan atau dicoret melintang.
// - Status DICORET ditegaskan lewat blok merah, border, dan badge agar angka tetap mudah dibaca.
// - Kartu Juri yang dicoret diberi blok merah kontras + badge DICORET.
// - Hanya presentasi; logika nilai/polling/pengesahan tidak diubah.
// MASSKENSHI LAYAR TV V10.22 WARNING LABEL CLEAN FIX
// - Tampilan peringatan Randori di TV hanya memakai label generik: PERINGATAN WASIT.
// - Menghapus kata legacy MUNDUR / MUTER / MENYERANG DI LUAR DO dari tampilan publik.
// - Database, undo warning, jumlah warning, skor, winner, video standby, ranking Embu, dan fungsi lain tidak diubah.
// MASSKENSHI LAYAR TV V10.21 WINNER BEFORE CALL-GATE FIX
// - Pemenang Randori/Embu Double yang sudah dipublish diproses SEBELUM CALL GATE.
// - Mengatasi Winner Screen berkedip lalu langsung kembali ke video karena call_active=0 setelah partai selesai.
// - Video standby, ranking Embu V10.18, tie-break V10.20, resolver media, dan seluruh fungsi existing tetap dipertahankan.
// MASSKENSHI LAYAR TV V10.20 RANKING TIE-BREAK + AUTO STANDBY 55S
// Basis EXACT: V10.17 FOTO DI DALAM KOTAK TOTAL + seluruh perilaku existing
// - RANDORI: nama atlet tetap tampil per sisi.
// - TANDOKU / EMBU PERORANGAN: nama peserta tampil sebagai identitas utama.
// - EMBU BERPASANGAN: nama pasangan/peserta tampil sebagai identitas utama.
// - EMBU BEREGU: hanya nama kontingen sebagai identitas utama.
// - Tidak mengubah perhitungan nilai, standby, media resolver, atau logika pertandingan.
// - V10.18: overlay Publish Peringkat/Game/Pool/Pemenang Final Embu dari Input Penilaian V49.
// - Source dasar: V10.6 exact dari pengguna.
// - TOTAL AKHIR menjadi headline/poin resmi utama setelah SAHKAN NILAI.
// - Ringkasan nilai K/T juri yang dipakai menjadi informasi sekunder.
// - Embu non-Double tidak menampilkan bahasa MERAH/PUTIH/PITA.
// - api_pita_rule.php / is_double_elim menjadi sumber kebenaran mode dua sudut.
// - Winner Embu hanya untuk Double Eliminasi; Randori tetap normal.
// MASSKENSHI LAYAR TV V10.6 USED-SCORE TOP SUMMARY
// Ringkasan besar = Total Nilai Wasit yang Dipakai / Nilai Teknik Wasit yang Dipakai.
// Di bawahnya tampil seluruh nilai K dan T semua Juri, termasuk yang dicoret.
// MASSKENSHI LAYAR TV V10.5 SCORE HIERARCHY
// Total Nilai Akhir besar; ringkasan Nilai Total Juri aktif / Total Nilai Teknik Juri aktif di bawahnya.
// Kartu 3/5 Juri tetap tampil sesuai data/pengaturan dan status dicoret.
// MASSKENSHI LAYAR TV V10.4 CALL-GATED STANDBY
// Peserta hanya tampil sesudah PANGGIL KE MATRAS (call_active=1).
// LIVE TV ON sendiri tetap menampilkan standby sesuai pengaturan.
// MASSKENSHI LAYAR TV V10.3 GLOBAL PITA RULE
// MASSKENSHI LAYAR TV V10.1 - STANDBY VIDEO AUTHORITATIVE
// MASSKENSHI LAYAR TV V10 - STANDBY VIDEO RENDERER
// MASSKENSHI LAYAR TV V9 - LOGO INLINE BASE64 AUTHORITATIVE
// MASSKENSHI LAYAR TV V8 - LOGO KONTINGEN SERVED BY PHP
// MASSKENSHI LAYAR TV V7 - FIX LOGO KONTINGEN RESOLVER
// MASSKENSHI LAYAR TV V6 - RESPONSIVE FIT 90 EQUIVALENT
// MASSKENSHI LAYAR TV V5 - EMBU TIE-BREAK FINAL 5 TAHAP

/**
 * file: layar_tv.php
 * System: Sistem Manajemen Kejuaraan Shorinji Kempo
 * Deskripsi: Layar Tampilan (Display TV) Panggilan Matras & Live Score Scoreboard
 * Patch A2.3: resolver logo sisi putih tetap berjalan bila foto session sudah lengkap tetapi logo sisi belum tersedia.
 */

$court_id = isset($_GET['court']) ? (int)$_GET['court'] : (isset($_GET['court_id']) ? (int)$_GET['court_id'] : 1);

// Layar pertandingan harus selalu membaca state terbaru.
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');


// State presentasi PRESENSI Beregu. Dipisahkan dari API session_matras agar
// tidak mengubah alur skor/wasit yang sudah berjalan.
if (isset($_GET['action']) && $_GET['action'] === 'presentation_state') {
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    try {
        require_once __DIR__ . '/config.php';
        $cid = max(1, (int)($_GET['court_id'] ?? $court_id));
        $pdo->exec("CREATE TABLE IF NOT EXISTS tv_presensi_state (
            court_id INT PRIMARY KEY,
            peserta_id INT NOT NULL DEFAULT 0,
            mode VARCHAR(20) NOT NULL DEFAULT 'team',
            nama_atlet VARCHAR(255) DEFAULT NULL,
            foto_atlet TEXT,
            urutan_atlet INT NOT NULL DEFAULT 0,
            total_atlet INT NOT NULL DEFAULT 0,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $st = $pdo->prepare("SELECT peserta_id, mode, nama_atlet, foto_atlet, urutan_atlet, total_atlet FROM tv_presensi_state WHERE court_id = ? LIMIT 1");
        $st->execute([$cid]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) $row = ['peserta_id'=>0,'mode'=>'team','nama_atlet'=>'','foto_atlet'=>'','urutan_atlet'=>0,'total_atlet'=>0];
        echo json_encode(['status'=>'success','data'=>$row], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    } catch (Throwable $e) {
        echo json_encode(['status'=>'error','message'=>$e->getMessage()]);
    }
    exit;
}


/* =========================================================
 * V10.18 - ENDPOINT PUBLISH PERINGKAT EMBU
 * Membaca state yang dibuat oleh input_penilaian V49.
 * Tidak menyentuh api_tv_snapshot.php / polling pertandingan utama.
 * ========================================================= */
if (isset($_GET['action']) && $_GET['action'] === 'embu_ranking_state') {
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');

    try {
        require_once __DIR__ . '/config.php';
        $cid = max(1, (int)($_GET['court_id'] ?? $court_id));

        // Tabel baru hanya ada setelah fitur Publish pertama kali digunakan.
        // Jika belum ada, TV cukup menganggap tidak ada ranking aktif.
        try {
            $stRank = $pdo->prepare("SELECT kelas_id,peserta_id,stage_key,stage_label,publish_type,payload_json,version,published_at
                                     FROM tv_embu_ranking_publish
                                     WHERE court_id=?
                                     LIMIT 1");
            $stRank->execute([$cid]);
            $rankRow = $stRank->fetch(PDO::FETCH_ASSOC) ?: null;
        } catch (Throwable $eTable) {
            $rankRow = null;
        }

        if (!$rankRow) {
            echo json_encode([
                'status'=>'success',
                'active'=>false
            ], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
            exit;
        }

        $payloadRank = json_decode((string)($rankRow['payload_json'] ?? ''), true);
        if (!is_array($payloadRank)) $payloadRank = [];

        echo json_encode([
            'status'=>'success',
            'active'=>true,
            'kelas_id'=>(int)($rankRow['kelas_id'] ?? 0),
            'peserta_id'=>(int)($rankRow['peserta_id'] ?? 0),
            'stage_key'=>(string)($rankRow['stage_key'] ?? ''),
            'stage_label'=>(string)($rankRow['stage_label'] ?? ''),
            'publish_type'=>(string)($rankRow['publish_type'] ?? 'ranking'),
            'version'=>(int)($rankRow['version'] ?? 0),
            'published_at'=>(string)($rankRow['published_at'] ?? ''),
            'data'=>$payloadRank,
        ], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    } catch (Throwable $e) {
        echo json_encode([
            'status'=>'error',
            'active'=>false,
            'message'=>$e->getMessage()
        ], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    }
    exit;
}


/* =========================================================
 * V8 - ENDPOINT LOGO KONTINGEN
 * Browser tidak lagi harus membaca uploads/logo_kontingen langsung.
 * PHP membaca logo_kontingen dari DB lalu mengirim byte gambar.
 * ========================================================= */
if (isset($_GET['action']) && $_GET['action'] === 'kontingen_logo') {
    header('Cache-Control: public, max-age=300');
    try {
        require_once __DIR__ . '/config.php';

        $kontingenId = max(0, (int)($_GET['kontingen_id'] ?? 0));
        if ($kontingenId <= 0) {
            http_response_code(404);
            exit;
        }

        $st = $pdo->prepare("SELECT logo_kontingen FROM kontingen WHERE id=? LIMIT 1");
        $st->execute([$kontingenId]);
        $raw = trim((string)($st->fetchColumn() ?: ''));
        if ($raw === '' || $raw === '-') {
            http_response_code(404);
            exit;
        }

        $raw = str_replace('\\', '/', $raw);

        // URL eksternal tidak diproxy; redirect saja.
        if (preg_match('~^https?://~i', $raw)) {
            header('Location: ' . $raw);
            exit;
        }

        // Hanya izinkan file lokal di bawah folder aplikasi.
        $candidates = [];

        $clean = preg_replace('~^\./+~', '', $raw);
        $clean = ltrim($clean, '/');

        if ($clean !== '') {
            $candidates[] = __DIR__ . '/' . $clean;
        }

        // Data lama: logo_kontingen/xxx.png
        if (preg_match('~^logo_kontingen/~i', $clean)) {
            $candidates[] = __DIR__ . '/uploads/' . $clean;
        }

        // Data lama: hanya nama file.
        $base = basename($clean);
        if ($base !== '') {
            $candidates[] = __DIR__ . '/uploads/logo_kontingen/' . $base;
        }

        $file = '';
        foreach (array_unique($candidates) as $cand) {
            $real = realpath($cand);
            $root = realpath(__DIR__);
            if ($real && $root && str_starts_with($real, $root . DIRECTORY_SEPARATOR) && is_file($real)) {
                $file = $real;
                break;
            }
        }

        if ($file === '') {
            http_response_code(404);
            exit;
        }

        $mime = 'image/png';
        if (function_exists('mime_content_type')) {
            $det = @mime_content_type($file);
            if (is_string($det) && str_starts_with($det, 'image/')) $mime = $det;
        } else {
            $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
            if (in_array($ext, ['jpg','jpeg'], true)) $mime = 'image/jpeg';
            elseif ($ext === 'webp') $mime = 'image/webp';
            elseif ($ext === 'gif') $mime = 'image/gif';
        }

        header('Content-Type: ' . $mime);
        header('Content-Length: ' . filesize($file));
        readfile($file);
    } catch (Throwable $e) {
        http_response_code(404);
    }
    exit;
}

/*
 * Endpoint media peserta khusus layar TV.
 * Tujuannya agar logo kontingen dan foto atlet tidak bergantung pada keterbatasan
 * field session_matras (yang sebelumnya hanya membawa maksimal 2 foto).
 * Endpoint ini hanya membaca data master kontingen/atlet/pemetaan_by_name.
 */
if (isset($_GET['action']) && $_GET['action'] === 'resolve_media') {
    header('Content-Type: application/json; charset=UTF-8');
    // Media peserta harus selalu berasal dari data terbaru. Jangan izinkan browser/proxy
    // memakai response resolver versi lama karena dapat menimpa 6 foto beregu menjadi 2 foto.
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');

    $normalizeTvMediaPath = static function ($path) {
        $path = trim((string)$path);
        if ($path === '' || $path === '-') return '';

        $path = str_replace('\\', '/', $path);
        $path = preg_replace('~/{2,}~', '/', $path);

        // URL/data/blob tetap apa adanya.
        if (preg_match('~^(?:https?://|data:image/|blob:)~i', $path)) return $path;

        // Bersihkan prefix lokal yang kadang tersimpan oleh import lama.
        $path = preg_replace('~^\./+~', '', $path);
        $path = ltrim($path, '/');

        // Bentuk resmi saat ini.
        if (preg_match('~^(?:uploads/|assets/)~i', $path)) return $path;

        // Histori lama kadang hanya menyimpan "logo_kontingen/xxx.png".
        if (preg_match('~^logo_kontingen/~i', $path)) {
            return 'uploads/' . $path;
        }

        // Histori lain hanya menyimpan nama file logo.
        if (preg_match('~\.(?:png|jpe?g|webp|gif)$~i', $path) && strpos($path, '/') === false) {
            $candidate = 'uploads/logo_kontingen/' . $path;
            if (is_file(__DIR__ . '/' . $candidate)) return $candidate;
        }

        return 'uploads/' . $path;
    };

    $normKey = static function ($v) {
        $v = mb_strtolower(trim((string)$v), 'UTF-8');
        $v = preg_replace('/\s+/u', ' ', $v);
        return preg_replace('/[^\p{L}\p{N}]+/u', '', $v);
    };

    try {
        require_once __DIR__ . '/config.php';

        $kategori   = trim((string)($_GET['kategori'] ?? ''));
        $kontingen  = trim((string)($_GET['kontingen'] ?? ''));
        $nama       = trim(strip_tags((string)($_GET['nama'] ?? '')));
        $nama       = preg_replace('/\s+/u', ' ', $nama);
        $pesertaId  = max(0, (int)($_GET['peserta_id'] ?? 0));
        $side       = strtolower(trim((string)($_GET['side'] ?? 'merah')));
        if (!in_array($side, ['merah','putih'], true)) $side = 'merah';

        /*
         * Untuk Embu beregu, rundown/session lama dapat membawa:
         *   nama       = nama kontingen (contoh: KOTA SEMARANG)
         *   kontingen  = '-'
         * Maka resolver harus memperbaiki identitas dari rundown/master data,
         * bukan menganggap '-' sebagai kontingen yang valid.
         */
        $rdData = null;
        if ($pesertaId > 0) {
            try {
                $stRd = $pdo->prepare("SELECT rd.*, mk.nama_kategori AS kategori_master, mk.jumlah_atlet, mk.jenis_lomba
                                       FROM rundown_detail rd
                                       LEFT JOIN master_kelas mk ON mk.id = rd.master_kelas_id
                                       WHERE rd.id = ? LIMIT 1");
                $stRd->execute([$pesertaId]);
                $rdData = $stRd->fetch(PDO::FETCH_ASSOC) ?: null;
                if ($rdData) {
                    if ($kategori === '' && !empty($rdData['kategori_master'])) $kategori = trim((string)$rdData['kategori_master']);
                    $rdKont = trim((string)($rdData['kontingen_' . $side] ?? ''));
                    $rdNama = trim((string)($rdData['atlet_' . $side] ?? ''));
                    if (($kontingen === '' || $kontingen === '-') && $rdKont !== '' && $rdKont !== '-') $kontingen = $rdKont;
                    if (($nama === '' || $nama === '-') && $rdNama !== '' && $rdNama !== '-') $nama = $rdNama;
                }
            } catch (Throwable $e) {}
        }

        if ($kategori === '') {
            echo json_encode(['status'=>'error','message'=>'Kategori kosong']);
            exit;
        }

        $kategoriKey = $normKey($kategori);
        $jumlahAtlet = (int)($rdData['jumlah_atlet'] ?? 0);
        $jenisLomba = strtolower(trim((string)($rdData['jenis_lomba'] ?? '')));

        if ($jumlahAtlet <= 0 || $jenisLomba === '') {
            try {
                $stKelas = $pdo->prepare("SELECT jumlah_atlet, jenis_lomba FROM master_kelas WHERE LOWER(TRIM(nama_kategori)) = LOWER(TRIM(?)) LIMIT 1");
                $stKelas->execute([$kategori]);
                if ($rk = $stKelas->fetch(PDO::FETCH_ASSOC)) {
                    $jumlahAtlet = (int)($rk['jumlah_atlet'] ?? $jumlahAtlet);
                    $jenisLomba = strtolower(trim((string)($rk['jenis_lomba'] ?? $jenisLomba)));
                }
            } catch (Throwable $e) {}
        }

        $katLower = mb_strtolower($kategori, 'UTF-8');
        if ($jenisLomba === 'randori') {
            $tipe = 'perorangan';
            $jumlahAtlet = 1;
        } elseif ($jumlahAtlet > 2 || mb_strpos($katLower, 'beregu') !== false) {
            $tipe = 'beregu';
            if ($jumlahAtlet <= 0) $jumlahAtlet = 6;
        } elseif ($jumlahAtlet === 2 || mb_strpos($katLower, 'berpasangan') !== false || mb_strpos($katLower, 'pasangan') !== false) {
            $tipe = 'berpasangan';
            $jumlahAtlet = 2;
        } else {
            $tipe = 'perorangan';
            $jumlahAtlet = 1;
        }

        // Cari kontingen: field kontingen -> nama peserta jika ia sebenarnya nama kontingen -> nama atlet -> rundown.
        $rowKontingen = null;
        $findKontingenByName = static function(PDO $pdo, string $candidate, callable $normKey) {
            $candidate = trim($candidate);
            if ($candidate === '' || $candidate === '-') return null;
            try {
                $st = $pdo->prepare("SELECT id, nama_kontingen, logo_kontingen FROM kontingen WHERE LOWER(TRIM(nama_kontingen)) = LOWER(TRIM(?)) LIMIT 1");
                $st->execute([$candidate]);
                $r = $st->fetch(PDO::FETCH_ASSOC);
                if ($r) return $r;
            } catch (Throwable $e) {}
            try {
                $key = $normKey($candidate);
                foreach ($pdo->query("SELECT id, nama_kontingen, logo_kontingen FROM kontingen")->fetchAll(PDO::FETCH_ASSOC) as $r) {
                    if ($normKey($r['nama_kontingen'] ?? '') === $key) return $r;
                }
            } catch (Throwable $e) {}
            return null;
        };

        if ($kontingen !== '' && $kontingen !== '-') $rowKontingen = $findKontingenByName($pdo, $kontingen, $normKey);

        // Pada Beregu, $nama sering justru berisi nama kontingen.
        if (!$rowKontingen && $tipe === 'beregu' && $nama !== '' && $nama !== '-') {
            $rowKontingen = $findKontingenByName($pdo, $nama, $normKey);
        }

        // Jika nama adalah atlet/pasangan, gunakan atlet pertama untuk menemukan kontingennya.
        if (!$rowKontingen && $nama !== '' && $nama !== '-') {
            $cleanNama = preg_replace('/\s*\(.*?\)\s*/u', '', $nama);
            $parts = preg_split('/\s*(?:\/|,|&|\bdan\b)\s*/iu', $cleanNama, -1, PREG_SPLIT_NO_EMPTY);
            $firstName = trim((string)($parts[0] ?? $cleanNama));
            if ($firstName !== '') {
                try {
                    $st = $pdo->prepare("SELECT k.id, k.nama_kontingen, k.logo_kontingen
                                         FROM atlet a JOIN kontingen k ON k.id = a.kontingen_id
                                         WHERE LOWER(TRIM(a.nama_lengkap)) = LOWER(TRIM(?)) LIMIT 1");
                    $st->execute([$firstName]);
                    $rowKontingen = $st->fetch(PDO::FETCH_ASSOC) ?: null;
                } catch (Throwable $e) {}
            }
        }

        // Terakhir, coba nama sisi pada rundown sebagai nama kontingen (khusus data beregu lama).
        if (!$rowKontingen && $rdData) {
            $rdNama = trim((string)($rdData['atlet_' . $side] ?? ''));
            if ($rdNama !== '' && $rdNama !== '-') $rowKontingen = $findKontingenByName($pdo, $rdNama, $normKey);
        }

        if (!$rowKontingen) {
            echo json_encode([
                'status'=>'success','tipe'=>$tipe,'jumlah_atlet'=>$jumlahAtlet,'logo'=>'','fotos'=>[],
                'nama_atlet'=>[],'source'=>'kontingen_not_found','debug'=>['nama'=>$nama,'kontingen'=>$kontingen,'kategori'=>$kategori]
            ], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
            exit;
        }

        // V7: jika kontingen ketemu tetapi logo_kontingen kosong, lakukan recovery
        // melalui atlet/rundown. Ini menangani data lama yang punya relasi kontingen benar
        // namun nama kontingen session berbeda atau row awal tidak membawa logo.
        if (trim((string)($rowKontingen['logo_kontingen'] ?? '')) === '' && $nama !== '' && $nama !== '-') {
            try {
                $cleanNamaLogo = preg_replace('/\s*\(.*?\)\s*/u', '', $nama);
                $partsLogo = preg_split('/\s*(?:\/|,|&|\bdan\b)\s*/iu', $cleanNamaLogo, -1, PREG_SPLIT_NO_EMPTY);
                $firstLogoName = trim((string)($partsLogo[0] ?? $cleanNamaLogo));
                if ($firstLogoName !== '') {
                    $stLogoAth = $pdo->prepare("SELECT k.id,k.nama_kontingen,k.logo_kontingen
                                               FROM atlet a
                                               INNER JOIN kontingen k ON k.id=a.kontingen_id
                                               WHERE LOWER(TRIM(a.nama_lengkap))=LOWER(TRIM(?))
                                               LIMIT 1");
                    $stLogoAth->execute([$firstLogoName]);
                    if ($rr = $stLogoAth->fetch(PDO::FETCH_ASSOC)) {
                        if (trim((string)($rr['logo_kontingen'] ?? '')) !== '') $rowKontingen = $rr;
                    }
                }
            } catch (Throwable $e) {}
        }

        $kontingenId = (int)$rowKontingen['id'];
        $kontingen = trim((string)$rowKontingen['nama_kontingen']);
        $rawLogoKontingen = trim((string)($rowKontingen['logo_kontingen'] ?? ''));

        // V9 AUTHORITATIVE:
        // Logo lokal dibaca langsung oleh PHP dan dikirim sebagai data URI base64.
        // Dengan ini browser TIDAK lagi bergantung pada path URL / rewrite / permission HTTP.
        $logo = '';
        $logoStatus = 'DB_KOSONG';
        $logoFileResolved = '';

        if ($rawLogoKontingen !== '' && $rawLogoKontingen !== '-') {
            if (preg_match('~^https?://~i', $rawLogoKontingen)) {
                $logo = $rawLogoKontingen;
                $logoStatus = 'URL_EKSTERNAL';
            } elseif (preg_match('~^data:image/~i', $rawLogoKontingen)) {
                $logo = $rawLogoKontingen;
                $logoStatus = 'DATA_URI_DB';
            } else {
                $rawLocal = str_replace('\\', '/', $rawLogoKontingen);
                $cleanLocal = preg_replace('~^\./+~', '', $rawLocal);
                $cleanLocal = ltrim($cleanLocal, '/');

                $candidatesLogo = [];
                if ($cleanLocal !== '') $candidatesLogo[] = __DIR__ . '/' . $cleanLocal;
                if (preg_match('~^logo_kontingen/~i', $cleanLocal)) {
                    $candidatesLogo[] = __DIR__ . '/uploads/' . $cleanLocal;
                }
                $baseLogoV9 = basename($cleanLocal);
                if ($baseLogoV9 !== '') {
                    $candidatesLogo[] = __DIR__ . '/uploads/logo_kontingen/' . $baseLogoV9;
                }

                foreach (array_unique($candidatesLogo) as $candLogo) {
                    $realLogo = realpath($candLogo);
                    $rootLogo = realpath(__DIR__);
                    if ($realLogo && $rootLogo && str_starts_with($realLogo, $rootLogo . DIRECTORY_SEPARATOR) && is_file($realLogo)) {
                        $logoFileResolved = $realLogo;
                        break;
                    }
                }

                if ($logoFileResolved !== '') {
                    $bytesLogo = @file_get_contents($logoFileResolved);
                    if ($bytesLogo !== false && $bytesLogo !== '') {
                        $mimeLogo = 'image/png';
                        if (function_exists('mime_content_type')) {
                            $detLogo = @mime_content_type($logoFileResolved);
                            if (is_string($detLogo) && str_starts_with($detLogo, 'image/')) $mimeLogo = $detLogo;
                        } else {
                            $extLogo = strtolower(pathinfo($logoFileResolved, PATHINFO_EXTENSION));
                            if (in_array($extLogo, ['jpg','jpeg'], true)) $mimeLogo = 'image/jpeg';
                            elseif ($extLogo === 'webp') $mimeLogo = 'image/webp';
                            elseif ($extLogo === 'gif') $mimeLogo = 'image/gif';
                        }
                        $logo = 'data:' . $mimeLogo . ';base64,' . base64_encode($bytesLogo);
                        $logoStatus = 'INLINE_OK';
                    } else {
                        $logoStatus = 'FILE_GAGAL_DIBACA';
                    }
                } else {
                    $logoStatus = 'FILE_TIDAK_DITEMUKAN';
                }
            }
        }

        $fotos = [];
        $namaAtlet = [];

        if ($tipe === 'perorangan') {
            $cleanNama = preg_replace('/\s*\(.*?\)\s*/u', '', $nama);
            $parts = preg_split('/\s*(?:\/|,|&|\bdan\b)\s*/iu', $cleanNama, -1, PREG_SPLIT_NO_EMPTY);
            $firstName = trim((string)($parts[0] ?? $cleanNama));
            try {
                $st = $pdo->prepare("SELECT id, nama_lengkap, foto_atlet FROM atlet
                                     WHERE kontingen_id = ? AND LOWER(TRIM(nama_lengkap)) = LOWER(TRIM(?)) LIMIT 1");
                $st->execute([$kontingenId, $firstName]);
                if ($a = $st->fetch(PDO::FETCH_ASSOC)) {
                    $namaAtlet[] = trim((string)$a['nama_lengkap']);
                    $fp = $normalizeTvMediaPath($a['foto_atlet'] ?? '');
                    $fotos[] = $fp !== '' ? $fp : '__DEFAULT__';
                }
            } catch (Throwable $e) {}
        } else {
            // Ambil komposisi resmi kelas dari pemetaan_by_name. Jangan group by nama_komposisi:
            // field itu pada data lama dapat berupa ATLET1/ATLET2 dst sehingga memecah satu regu menjadi potongan.
            try {
                $stRows = $pdo->prepare("SELECT pbn.id, pbn.atlet_id, pbn.kategori_tanding,
                                                a.nama_lengkap, a.foto_atlet
                                         FROM pemetaan_by_name pbn
                                         INNER JOIN atlet a ON a.id = pbn.atlet_id
                                         WHERE pbn.kontingen_id = ?
                                         ORDER BY pbn.id ASC");
                $stRows->execute([$kontingenId]);
                $allRows = $stRows->fetchAll(PDO::FETCH_ASSOC);
                $categoryRows = array_values(array_filter($allRows, static function($r) use ($normKey, $kategoriKey) {
                    return $normKey($r['kategori_tanding'] ?? '') === $kategoriKey;
                }));

                // Untuk berpasangan, bila nama rundown memuat dua nama, pilih dua nama itu secara eksplisit.
                if ($tipe === 'berpasangan' && $nama !== '' && $nama !== '-') {
                    $cleanNama = preg_replace('/\s*\(.*?\)\s*/u', '', $nama);
                    $parts = preg_split('/\s*(?:\/|,|&|\bdan\b)\s*/iu', $cleanNama, -1, PREG_SPLIT_NO_EMPTY);
                    $wanted = [];
                    foreach ($parts as $n) {
                        $nk = $normKey($n);
                        if ($nk !== '') $wanted[$nk] = true;
                    }
                    if (count($wanted) >= 2) {
                        $filtered = [];
                        foreach ($categoryRows as $r) {
                            if (isset($wanted[$normKey($r['nama_lengkap'] ?? '')])) $filtered[] = $r;
                        }
                        if (count($filtered) >= 2) $categoryRows = $filtered;
                    }
                }

                $seen = [];
                foreach ($categoryRows as $a) {
                    $aid = (int)($a['atlet_id'] ?? 0);
                    if ($aid <= 0 || isset($seen[$aid])) continue;
                    $seen[$aid] = true;
                    $nm = trim((string)($a['nama_lengkap'] ?? ''));
                    if ($nm === '') continue;
                    $namaAtlet[] = $nm;
                    $fp = $normalizeTvMediaPath($a['foto_atlet'] ?? '');
                    $fotos[] = $fp !== '' ? $fp : '__DEFAULT__';

                    // Berpasangan memang tepat 2 atlet. Untuk BEREGU jangan potong berdasarkan
                    // master_kelas.jumlah_atlet, karena data lama dapat berisi angka yang tidak sesuai.
                    // Yang menjadi sumber kebenaran adalah seluruh anggota unik pada pemetaan_by_name
                    // untuk kontingen + kategori yang sedang bermain.
                    if ($tipe === 'berpasangan' && count($namaAtlet) >= 2) break;
                    if ($tipe === 'beregu' && count($namaAtlet) >= 12) break; // pengaman layout
                }
            } catch (Throwable $e) {}
        }

        // Pertahankan jumlah slot yang benar jika beberapa atlet belum punya foto.
        // Untuk beregu, JUMLAH AKTUAL anggota pada pemetaan_by_name menjadi acuan utama.
        if ($tipe === 'perorangan') {
            $targetCount = 1;
        } elseif ($tipe === 'berpasangan') {
            $targetCount = 2;
        } else {
            $actualMappedCount = count($namaAtlet);
            $targetCount = $actualMappedCount > 0
                ? min(12, $actualMappedCount)
                : max(1, min(12, $jumlahAtlet > 2 ? $jumlahAtlet : 6));
        }
        while (count($fotos) < $targetCount) $fotos[] = '__DEFAULT__';
        if (count($fotos) > $targetCount) $fotos = array_slice($fotos, 0, $targetCount);

        echo json_encode([
            'status'=>'success','tipe'=>$tipe,'jumlah_atlet'=>$targetCount,'logo'=>$logo,
            'fotos'=>array_values($fotos),'nama_atlet'=>array_values($namaAtlet),
            'kontingen'=>$kontingen,'source'=>'pemetaan_by_name',
            'logo_debug'=>[
                'raw'=>$rawLogoKontingen,
                'status'=>$logoStatus,
                'file'=>$logoFileResolved !== '' ? basename($logoFileResolved) : '',
                'has_db_logo'=>($rawLogoKontingen!=='' && $rawLogoKontingen!=='-'),
                'kontingen_id'=>$kontingenId
            ]
        ], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    } catch (Throwable $e) {
        echo json_encode(['status'=>'error','message'=>$e->getMessage()]);
    }
    exit;
}
?>
<?php
/* =========================================================
 * TV STANDBY BRANDING V1
 * - Identitas event dibaca sekali saat halaman TV dibuka.
 * - Tidak ikut polling snapshot, sehingga tidak menambah beban realtime.
 * - logo kejuaraan dibaca dari tabel pengaturan_logo (sama dengan manajemen_logo.php).
 * - bila belum ada, gunakan kandidat file lokal lalu fallback SVG bawaan.
 *   lalu fallback SVG bawaan.
 * ========================================================= */
$tv_event_name = 'MASS KENSHI';
$tv_event_location = '';
$tv_event_logo = '';
$tv_organizer_logos = [];

// V10 - Standby video renderer.
// Dibuat toleran terhadap variasi nama key lama/baru pada halaman pengaturan.
$tv_standby_mode = 'branding';
$tv_standby_video = '';
$tv_standby_debug = [];


try {
    require_once __DIR__ . '/config.php';

    // Nama event dan lokasi memang tersimpan di pengaturan_sistem.
    $stTvEvent = $pdo->query("SELECT setting_key, setting_value
                             FROM pengaturan_sistem
                             WHERE setting_key IN ('nama_kejuaraan','lokasi_tanggal')");
    if ($stTvEvent) {
        foreach ($stTvEvent->fetchAll(PDO::FETCH_ASSOC) as $tvSet) {
            $tvKey = trim((string)($tvSet['setting_key'] ?? ''));
            $tvVal = trim((string)($tvSet['setting_value'] ?? ''));
            if ($tvKey === 'nama_kejuaraan' && $tvVal !== '') $tv_event_name = $tvVal;
            if ($tvKey === 'lokasi_tanggal' && $tvVal !== '') $tv_event_location = $tvVal;
        }
    }


    // ---------------------------------------------------------
    // V10 - baca konfigurasi standby secara toleran.
    // Prioritas:
    // 1) key standby/mode/video pada pengaturan_sistem
    // 2) file video pada pengaturan_logo bila instalasi lama menyimpan media di sana
    // 3) fallback file MP4/M4V terbaru di uploads/standby
    // ---------------------------------------------------------
    try {
        $stStandby = $pdo->query("SELECT setting_key, setting_value FROM pengaturan_sistem
                                  WHERE LOWER(setting_key) LIKE '%standby%'
                                     OR LOWER(setting_key) LIKE '%tv%'
                                     OR LOWER(setting_value) LIKE '%.mp4%'
                                     OR LOWER(setting_value) LIKE '%.m4v%'");
        if ($stStandby) {
            foreach ($stStandby->fetchAll(PDO::FETCH_ASSOC) as $sr) {
                $k = strtolower(trim((string)($sr['setting_key'] ?? '')));
                $v = trim((string)($sr['setting_value'] ?? ''));
                $vl = strtolower($v);

                if (str_contains($k, 'standby') && (str_contains($k, 'mode') || str_contains($k, 'tampilan'))) {
                    if (in_array($vl, ['video','branding','logo'], true)) {
                        $tv_standby_mode = ($vl === 'video') ? 'video' : 'branding';
                    }
                }
                if ((str_contains($k, 'standby') || str_contains($k, 'video')) && preg_match('~\.(?:mp4|m4v)(?:\?.*)?$~i', $v)) {
                    $tv_standby_video = $v;
                }
                $tv_standby_debug[$k] = $v;
            }
        }
    } catch (Throwable $e) {}

    try {
        $stMediaStandby = $pdo->query("SELECT logo_key, file_path FROM pengaturan_logo
                                       WHERE LOWER(logo_key) LIKE '%standby%'
                                          OR LOWER(file_path) LIKE '%.mp4%'
                                          OR LOWER(file_path) LIKE '%.m4v%'");
        if ($stMediaStandby) {
            foreach ($stMediaStandby->fetchAll(PDO::FETCH_ASSOC) as $mr) {
                $k = strtolower(trim((string)($mr['logo_key'] ?? '')));
                $v = trim((string)($mr['file_path'] ?? ''));
                if ($tv_standby_video === '' && preg_match('~\.(?:mp4|m4v)(?:\?.*)?$~i', $v)) {
                    $tv_standby_video = $v;
                }
                if (str_contains($k, 'video')) $tv_standby_mode = 'video';
            }
        }
    } catch (Throwable $e) {}

    // V10.1 AUTHORITATIVE:
    // Jika uploader telah menyimpan MP4/M4V di uploads/standby, keberadaan file itu
    // menjadi sumber kebenaran untuk mode VIDEO. Ini sesuai UI pengaturan:
    // "Upload video baru akan otomatis mengaktifkan mode VIDEO."
    //
    // Branding hanya dipakai bila:
    // - tidak ada file video sama sekali, atau
    // - browser gagal memainkan video.
    $standbyDir = __DIR__ . '/uploads/standby';
    if (is_dir($standbyDir)) {
        $files = glob($standbyDir . '/*.{mp4,m4v,MP4,M4V}', GLOB_BRACE) ?: [];
        if ($files) {
            usort($files, static fn($a,$b) => (@filemtime($b) ?: 0) <=> (@filemtime($a) ?: 0));
            $latest = $files[0] ?? '';
            if ($latest !== '' && is_file($latest)) {
                // Bila path DB kosong / berbeda, pakai file terbaru yang benar-benar ada.
                if ($tv_standby_video === '') {
                    $tv_standby_video = 'uploads/standby/' . basename($latest);
                }

                // Cari apakah ada setting eksplisit yang benar-benar menyebut branding/logo.
                $explicitBranding = false;
                foreach ($tv_standby_debug as $dbgKey => $dbgVal) {
                    $dk = strtolower((string)$dbgKey);
                    $dv = strtolower(trim((string)$dbgVal));
                    if (str_contains($dk, 'standby')
                        && (str_contains($dk, 'mode') || str_contains($dk, 'tampilan'))
                        && in_array($dv, ['branding','logo'], true)) {
                        $explicitBranding = true;
                        break;
                    }
                }

                if (!$explicitBranding) {
                    $tv_standby_mode = 'video';
                }
            }
        }
    }

    // Logo resmi kejuaraan TIDAK tersimpan di pengaturan_sistem.
    // manajemen_logo.php menyimpannya di tabel pengaturan_logo.
    $stTvLogo = $pdo->prepare("SELECT file_path
                              FROM pengaturan_logo
                              WHERE logo_key = 'logo_kejuaraan'
                              LIMIT 1");
    $stTvLogo->execute();
    $tvLogoDb = trim((string)($stTvLogo->fetchColumn() ?: ''));
    if ($tvLogoDb !== '') {
        $tv_event_logo = $tvLogoDb;
    }


    // V10.27 - Logo penyelenggara / organisasi.
    // Dibaca toleran dari key yang lazim dipakai di manajemen_logo.
    // Logo kejuaraan, standby, laporan, dan media lain sengaja dikecualikan.
    try {
        $stOrgLogos = $pdo->query("SELECT logo_key, file_path FROM pengaturan_logo ORDER BY logo_key ASC");
        if ($stOrgLogos) {
            foreach ($stOrgLogos->fetchAll(PDO::FETCH_ASSOC) as $orgRow) {
                $okey = strtolower(trim((string)($orgRow['logo_key'] ?? '')));
                $opath = trim((string)($orgRow['file_path'] ?? ''));
                if ($opath === '' || $opath === '-') continue;
                if ($okey === 'logo_kejuaraan') continue;
                if (preg_match('~standby|laporan|report|watermark|background|video~i', $okey)) continue;
                if (!preg_match('~penyelenggara|organisasi|panitia|instansi|perkemi|koni|federasi|logo_kiri|logo_kanan~i', $okey)) continue;
                $tv_organizer_logos[] = ['key'=>$okey, 'path'=>$opath];
                if (count($tv_organizer_logos) >= 4) break;
            }
        }
    } catch (Throwable $eOrgLogo) {}
} catch (Throwable $e) {
    // Branding tidak boleh mengganggu fungsi layar pertandingan.
}

$normalizeTvEventLogo = static function ($path) {
    $path = trim((string)$path);
    if ($path === '' || $path === '-') return '';
    $path = str_replace('\\', '/', $path);
    if (preg_match('~^(?:https?://|data:image/|blob:|/|\./|\.\./|uploads/|assets/)~i', $path)) return $path;
    return 'uploads/' . ltrim($path, '/');
};
$tv_event_logo = $normalizeTvEventLogo($tv_event_logo);

foreach ($tv_organizer_logos as &$tvOrgLogoRow) {
    $tvOrgLogoRow['path'] = $normalizeTvEventLogo($tvOrgLogoRow['path'] ?? '');
}
unset($tvOrgLogoRow);
$tv_organizer_logos = array_values(array_filter($tv_organizer_logos, static fn($r) => trim((string)($r['path'] ?? '')) !== ''));

$normalizeTvStandbyVideo = static function ($path) {
    $path = trim((string)$path);
    if ($path === '' || $path === '-') return '';
    $path = str_replace('\\', '/', $path);
    if (preg_match('~^(?:https?://|blob:|/|\./|\.\./|uploads/|assets/)~i', $path)) return $path;
    return 'uploads/' . ltrim($path, '/');
};
$tv_standby_video = $normalizeTvStandbyVideo($tv_standby_video);

// Jika file lokal yang dirujuk tidak ada, jangan paksa video.
if ($tv_standby_video !== '' && !preg_match('~^(?:https?://|blob:)~i', $tv_standby_video)) {
    $localVideoCheck = __DIR__ . '/' . ltrim(preg_replace('~^\./+~', '', $tv_standby_video), '/');
    if (!is_file($localVideoCheck)) {
        $tv_standby_video = '';
        $tv_standby_mode = 'branding';
    }
}

// Fallback otomatis ke beberapa nama file lokal umum bila key logo_kejuaraan belum dibuat.
if ($tv_event_logo === '') {
    $tvLogoCandidates = [
        'uploads/logo/logo_kejuaraan.png',
        'uploads/logo/logo_kejuaraan.jpg',
        'uploads/logo/logo_kejuaraan.jpeg',
        'uploads/logo/logo_kejuaraan.webp',
        'uploads/logo/logo_event.png',
        'assets/img/logo_kejuaraan.png',
        'assets/img/logo_event.png',
        'logo.png'
    ];
    foreach ($tvLogoCandidates as $tvCandidate) {
        if (is_file(__DIR__ . '/' . $tvCandidate)) {
            $tv_event_logo = $tvCandidate;
            break;
        }
    }
}

$tv_event_logo_fallback = "data:image/svg+xml;charset=UTF-8," . rawurlencode("<svg width='240' height='240' viewBox='0 0 240 240' fill='none' xmlns='http://www.w3.org/2000/svg'><circle cx='120' cy='120' r='108' fill='#0f172a' stroke='#334155' stroke-width='8'/><circle cx='120' cy='120' r='66' stroke='#475569' stroke-width='6'/><circle cx='120' cy='120' r='22' fill='#fbbf24'/></svg>");
if ($tv_event_logo === '') $tv_event_logo = $tv_event_logo_fallback;
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Layar Panggilan & Skor Matras - Court <?php echo $court_id; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
    :root {
        --bg-dark: #0b1120;
        --bg-card: #131d2c;
        --kempo-red: #ef4444;
        --kempo-white: #f8fafc;
        --text-gold: #fbbf24;
        --status-ok: #10b981;
        --status-err: #ef4444;
    }
    
    * { box-sizing: border-box; }

    html, body {
        height: 100%;
        margin: 0;
        padding: 0;
    }

    body { 
        background-color: var(--bg-dark); 
        color: white; 
        font-family: 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; 
        overflow-x: hidden;
        min-height: 100vh;
        display: flex;
        flex-direction: column;
    }
    
    .tv-header { 
        border-bottom: 3px solid #1e293b; 
        padding: 12px 30px; 
        background-color: #0f172a; 
        box-shadow: 0 4px 6px rgba(0,0,0,0.3);
        flex-shrink: 0;
    }
    
    .badge-live { 
        background-color: var(--kempo-red); 
        font-weight: bold; 
        padding: 8px 18px; 
        border-radius: 8px; 
        display: inline-flex;
        align-items: center;
        gap: 10px;
    }

    .pulse-dot {
        width: 12px; height: 12px; border-radius: 50%;
        background-color: #fff;
        animation: pulse-animation 1.5s infinite;
    }

    .foto-container { 
        display: flex; justify-content: center; align-items: center; gap: 20px; 
        margin-top: 2vh; min-height: 260px; 
        flex-wrap: wrap;
    }
    
    .img-atlet { 
        width: 200px; height: 260px; object-fit: cover; 
        border-radius: 15px; border: 5px solid; 
        box-shadow: 0 12px 28px rgba(0,0,0,0.5);
        background-color: #1e293b;
        max-width: 100%;
    }

    .img-atlet-randori {
        width: 140px; height: 180px; object-fit: cover;
        border-radius: 14px; border: 4px solid;
        box-shadow: 0 8px 20px rgba(0,0,0,0.5);
        background-color: #1e293b;
        max-width: 100%;
    }

    .img-logo-kontingen {
        width: 220px; height: 220px; object-fit: contain;
        border-radius: 20px; border: 5px solid;
        padding: 15px;
        box-shadow: 0 12px 28px rgba(0,0,0,0.5);
        background-color: #0f172a;
        max-width: 100%;
    }


    /* Identitas visual profesional: logo kecil di pojok kiri atas,
       foto atlet menjadi fokus utama dan dibuat lebih besar. */
    .identity-media {
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        width: 100%;
    }

    .identity-stage {
        position: relative;
        width: min(100%, 410px);
        min-height: 330px;
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 24px 18px 18px;
        border: 1px solid #263448;
        border-radius: 22px;
        overflow: hidden;
        background: linear-gradient(180deg, #111b2b 0%, #0d1522 100%);
        box-shadow: 0 14px 30px rgba(0,0,0,0.36);
    }

    .identity-stage-large {
        width: min(100%, 500px);
        min-height: 410px;
        padding: 28px 22px 22px;
    }

    .identity-logo-corner {
        position: absolute;
        top: 12px;
        left: 12px;
        z-index: 3;
        width: 64px;
        height: 64px;
        object-fit: contain;
        padding: 5px;
        border-radius: 12px;
        background: rgba(8,15,27,0.92);
        border: 1px solid rgba(255,255,255,0.20);
        box-shadow: 0 5px 14px rgba(0,0,0,0.35);
    }

    .identity-stage-large .identity-logo-corner {
        width: 76px;
        height: 76px;
        top: 14px;
        left: 14px;
    }

    .identity-athletes {
        position: relative;
        z-index: 1;
        display: flex;
        justify-content: center;
        align-items: center;
        flex-wrap: wrap;
        gap: 14px;
        width: 100%;
        max-width: 100%;
    }

    /* Perorangan: satu foto dibuat dominan. */
    .identity-athletes.layout-single .identity-athlete {
        width: 235px;
        height: 305px;
    }

    .identity-athletes.layout-single .identity-athlete-large {
        width: 285px;
        height: 365px;
    }

    /* Berpasangan: dua foto tetap besar namun seimbang. */
    .identity-athletes.layout-pair .identity-athlete {
        width: 155px;
        height: 205px;
    }

    .identity-athletes.layout-pair .identity-athlete-large {
        width: 190px;
        height: 250px;
    }

    /* Beregu: seluruh anggota tetap terlihat dan otomatis wrap. */
    .identity-athletes.layout-team .identity-athlete {
        width: 100px;
        height: 130px;
    }

    .identity-athletes.layout-team .identity-athlete-large {
        width: 180px;
        height: 230px;
    }


    /* =========================================================
       EMBU BEREGU - LAYOUT LEBIH BESAR TANPA REQUEST TAMBAHAN
       Memanfaatkan ruang kanan/kiri layar untuk fokus ke atlet.
       ========================================================= */
    .identity-media.tipe-beregu .identity-stage,
    .identity-media.tipe-beregu .identity-stage-large {
        width: min(96vw, 940px);
        min-height: 540px;
        padding: 30px 72px 28px;
    }

    .identity-media.tipe-beregu .identity-athletes {
        align-content: center;
        row-gap: 22px;
    }

    /* Khusus regu berisi 6 atlet: susun simetris 3 atlet di atas + 3 atlet di bawah. */
    .identity-media.tipe-beregu .identity-athletes.layout-team.count-6 {
        display: grid;
        grid-template-columns: repeat(3, max-content);
        justify-content: center;
        align-items: center;
        column-gap: 26px;
        row-gap: 22px;
        width: auto;
        margin: 0 auto;
    }

    /* Animasi hanya di browser/TV. Tidak menambah AJAX, query DB, EP, atau NPROC.
       Foto muncul satu-per-satu sekali saat media peserta baru benar-benar dirender. */
    @keyframes teamAthleteReveal {
        0%   { opacity: 0; transform: translateY(28px) scale(.94); }
        70%  { opacity: 1; transform: translateY(-3px) scale(1.012); }
        100% { opacity: 1; transform: translateY(0) scale(1); }
    }

    .identity-media.tipe-beregu .reveal-athlete {
        opacity: 0;
        animation: teamAthleteReveal .52s cubic-bezier(.22,.78,.24,1) forwards;
        animation-delay: calc(var(--athlete-index, 0) * 110ms);
    }

    .mode-beregu .foto-container {
        margin-top: 1vh;
        min-height: auto;
    }

    .mode-beregu .pita-badge {
        margin-top: 8px;
    }

    .mode-beregu .nama-atlet {
        margin-top: 8px;
    }

    @media (prefers-reduced-motion: reduce) {
        .identity-media.tipe-beregu .reveal-athlete,
        .beregu-presensi-card.presensi-athlete-enter .presensi-photo-frame,
        .beregu-presensi-card.presensi-athlete-enter .presensi-name,
        .beregu-presensi-card.presensi-athlete-enter .presensi-kontingen {
            opacity: 1;
            animation: none;
            transform: none;
        }
    }

    .identity-athlete,
    .identity-athlete-large {
        object-fit: cover;
        object-position: center top;
        border-radius: 16px;
        border: 4px solid;
        background: #1e293b;
        box-shadow: 0 10px 22px rgba(0,0,0,.50);
    }


    /* Presentasi khusus PRESENSI Embu Beregu */
    .beregu-intro-card,
    .beregu-presensi-card {
        position: relative;
        width: min(92vw, 760px);
        min-height: 470px;
        margin: 0 auto;
        border-radius: 30px;
        overflow: hidden;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        background:
            radial-gradient(circle at 50% 38%, rgba(59,130,246,.13), transparent 32%),
            linear-gradient(145deg, #111b2b 0%, #08101c 100%);
        box-shadow: 0 24px 60px rgba(0,0,0,.48), inset 0 0 0 1px rgba(255,255,255,.06);
        padding: 34px;
    }
    .beregu-intro-logo { width: 230px; height: 230px; object-fit: contain; padding: 16px; border-radius: 26px; background: rgba(8,15,27,.82); border: 1px solid rgba(255,255,255,.16); box-shadow: 0 18px 35px rgba(0,0,0,.42); }
    .beregu-intro-label { margin-top: 24px; color: #94a3b8; font-size: .85rem; font-weight: 900; letter-spacing: .18em; text-transform: uppercase; }
    .beregu-intro-name { margin-top: 8px; color: #fff; font-size: clamp(2rem,4vw,3.4rem); font-weight: 950; text-transform: uppercase; line-height: 1.05; text-align:center; }

    .beregu-presensi-card { min-height: 560px; padding: 26px 34px 30px; }
    .presensi-logo-small { position:absolute; top:18px; left:18px; width:78px; height:78px; object-fit:contain; padding:6px; border-radius:16px; background:rgba(8,15,27,.92); border:1px solid rgba(255,255,255,.18); }
    .presensi-counter { position:absolute; top:22px; right:22px; padding:9px 16px; border-radius:999px; background:rgba(16,185,129,.13); border:1px solid rgba(16,185,129,.35); color:#6ee7b7; font-weight:900; letter-spacing:.08em; font-size:.85rem; }
    .presensi-photo-frame { width:300px; height:390px; margin-top:18px; padding:5px; border-radius:28px; background:linear-gradient(145deg,#ef4444,#f59e0b,#3b82f6); box-shadow:0 20px 45px rgba(0,0,0,.52); }
    .presensi-photo { width:100%; height:100%; object-fit:cover; object-position:center top; border-radius:23px; background:#1e293b; border:5px solid #0b1120; }

    /* A2.2 — Animasi pergantian atlet PRESENSI Beregu.
       Hanya transform + opacity di browser (GPU/compositor); tidak menambah AJAX,
       query database, polling, EP, atau NPROC. Animasi dipicu sekali per atlet baru. */
    @keyframes presensiAthleteReveal {
        0%   { opacity: 0; transform: translateY(30px) scale(.94); }
        72%  { opacity: 1; transform: translateY(-3px) scale(1.012); }
        100% { opacity: 1; transform: translateY(0) scale(1); }
    }
    @keyframes presensiTextReveal {
        0%   { opacity: 0; transform: translateY(12px); }
        100% { opacity: 1; transform: translateY(0); }
    }
    .beregu-presensi-card.presensi-athlete-enter .presensi-photo-frame {
        opacity: 0;
        will-change: transform, opacity;
        animation: presensiAthleteReveal .50s cubic-bezier(.22,.78,.24,1) forwards;
    }
    .beregu-presensi-card.presensi-athlete-enter .presensi-name,
    .beregu-presensi-card.presensi-athlete-enter .presensi-kontingen {
        opacity: 0;
        will-change: transform, opacity;
        animation: presensiTextReveal .32s ease-out .12s forwards;
    }

    .presensi-name { margin-top:24px; color:white; font-size:clamp(1.7rem,3.2vw,2.7rem); font-weight:950; text-transform:uppercase; line-height:1.1; text-align:center; }
    .presensi-kontingen { margin-top:8px; color:#fbbf24; font-size:1.25rem; font-weight:850; text-transform:uppercase; }
    .presensi-title { margin-top:5px; color:#94a3b8; font-size:.82rem; font-weight:900; letter-spacing:.18em; text-transform:uppercase; }

    @media (max-width: 768px) {
        .beregu-intro-card { min-height:360px; padding:22px; }
        .beregu-intro-logo { width:170px; height:170px; }
        .beregu-presensi-card { min-height:450px; padding:22px 16px; }
        .presensi-logo-small { width:58px; height:58px; top:12px; left:12px; }
        .presensi-counter { top:14px; right:12px; font-size:.7rem; padding:7px 10px; }
        .presensi-photo-frame { width:220px; height:290px; }
        .presensi-kontingen { font-size:1rem; }
    }

    .border-merah { border-color: var(--kempo-red); box-shadow: 0 10px 30px rgba(239, 68, 68, 0.4); }
    .border-putih { border-color: var(--kempo-white); box-shadow: 0 10px 30px rgba(255, 255, 255, 0.2); }

    .pita-badge { 
        display: inline-block; margin-top: 15px; padding: 8px 40px; 
        border-radius: 50px; font-weight: 900; font-size: 1.3rem; 
        letter-spacing: 2px; text-transform: uppercase;
    }
    .bg-merah { background-color: var(--kempo-red); color: white; }
    .bg-putih { background-color: var(--kempo-white); color: #000; }
    
    .nama-atlet { font-size: 2.5rem; font-weight: 900; margin-top: 10px; text-transform: uppercase; line-height: 1.2; text-shadow: 3px 3px 6px rgba(0,0,0,0.8); }
    .nama-kontingen { font-size: 1.8rem; color: var(--text-gold); text-transform: uppercase; font-weight: 800; margin-top: 5px; }
    
    .panel-skor-container {
        background: var(--bg-card);
        border: 2px solid #263448;
        border-radius: 20px;
        padding: 20px;
        margin-top: 20px;
        box-shadow: 0 15px 35px rgba(0,0,0,0.6);
    }

    .juri-card {
        background: #090e18;
        border: 1px solid #263448;
        border-radius: 14px;
        padding: 12px 8px;
        text-align: center;
    }

    .juri-title { font-size: 0.85rem; font-weight: 900; color: #60a5fa; margin-bottom: 8px; }
    .subtotal-val { font-size: 1.8rem; font-weight: 900; color: #fbbf24; }
    .val-dianulir { text-decoration: line-through; text-decoration-color: #ef4444; opacity: 0.4; }

    .total-box {
        background: linear-gradient(135deg, #1e293b 0%, #0f172a 100%);
        border: 2px solid #3b82f6;
        border-radius: 16px;
        padding: 15px;
    }

    /* V10.7 - TOTAL AKHIR utama + label Embu netral */
    .embu-neutral-label {
        background: rgba(51,65,85,.92) !important;
        color: #e2e8f0 !important;
        border: 1px solid rgba(148,163,184,.38) !important;
        box-shadow: none !important;
    }
    .border-neutral {
        border-color: #64748b !important;
        box-shadow: 0 10px 30px rgba(100,116,139,.20) !important;
    }

    /* V10.5 - hierarki hasil Embu */
    .score-summary-box {
        text-align: center;
        padding: 16px 20px 14px;
    }
    .score-final-label {
        font-size: .8rem;
        font-weight: 900;
        letter-spacing: .18em;
        color: #94a3b8;
        text-transform: uppercase;
    }
    .score-final-used-pair {
        margin-top: 5px;
        font-size: clamp(4.8rem, 10.5vh, 8rem);
        line-height: .90;
        font-weight: 1000;
        color: #fbbf24;
        letter-spacing: -.035em;
        text-shadow: 0 4px 28px rgba(251,191,36,.38);
    }

    .score-active-summary {
        margin-top: 12px;
        padding-top: 10px;
        border-top: 1px solid rgba(148,163,184,.14);
    }
    .score-active-summary-label {
        font-size: .68rem;
        font-weight: 900;
        letter-spacing: .12em;
        color: #64748b;
        text-transform: uppercase;
    }
    .score-summary-separator {
        display: inline-block;
        margin: 0 .55rem;
        color: #64748b;
        font-weight: 1000;
    }
    .score-active-summary-value {
        margin-top: 4px;
        font-size: clamp(1.35rem, 3.4vh, 2.2rem);
        line-height: 1;
        font-weight: 1000;
        color: #e2e8f0;
    }
    .score-summary-slash {
        display: inline-block;
        margin: 0 .65rem;
        color: #60a5fa;
    }
    .score-meta-row {
        display: flex;
        justify-content: center;
        align-items: center;
        gap: 22px;
        flex-wrap: wrap;
        margin-top: 10px;
        padding-top: 8px;
        border-top: 1px solid rgba(148,163,184,.12);
    }
    .score-meta-row > div {
        display: inline-flex;
        align-items: baseline;
        gap: 7px;
    }
    .score-meta-label {
        font-size: .66rem;
        color: #64748b;
        font-weight: 900;
        text-transform: uppercase;
        letter-spacing: .06em;
    }
    .score-meta-value {
        font-size: .92rem;
        color: #cbd5e1;
        font-weight: 1000;
    }

    .juri-kt-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 8px;
        margin-top: 8px;
    }
    .juri-kt-grid > div {
        border-radius: 10px;
        background: rgba(15,23,42,.72);
        padding: 7px 6px 6px;
        border: 1px solid rgba(71,85,105,.45);
    }
    .juri-kt-label {
        font-size: .65rem;
        font-weight: 1000;
        color: #60a5fa;
        letter-spacing: .10em;
    }
    .juri-kt-value {
        margin-top: 1px;
        font-size: clamp(1.15rem, 2.6vh, 1.8rem);
        line-height: 1;
        font-weight: 1000;
        color: #f8fafc;
    }
    .juri-subtotal-small {
        margin-top: 7px;
        font-size: .68rem;
        font-weight: 900;
        color: #64748b;
    }
    .juri-card-dicoret {
        opacity: .62;
    }
    .juri-card-dicoret .juri-kt-grid,
    .juri-card-dicoret .juri-subtotal-small {
        text-decoration: line-through;
        text-decoration-thickness: 2px;
        text-decoration-color: #ef4444;
    }

    @media (max-height: 800px) {
        .score-summary-box { padding: 10px 14px 9px; }
        .score-final-used-pair { font-size: clamp(2.8rem, 7.2vh, 4.6rem); }
        .score-active-summary { margin-top: 6px; padding-top: 6px; }
        .score-active-summary-value { font-size: clamp(1.1rem, 2.8vh, 1.7rem); }
        .score-meta-row { margin-top: 6px; padding-top: 6px; gap: 15px; }
    }

    .winner-display-container {
        margin-top: 20px;
        padding: 30px;
        background: linear-gradient(180deg, #0f172a 0%, #020617 100%);
        border: 4px solid #fbbf24;
        border-radius: 30px;
        box-shadow: 0 20px 50px rgba(251, 191, 36, 0.3);
        animation: zoomIn 0.5s ease-out;
    }

    .trophy-badge {
        font-size: 4.5rem;
        margin-bottom: 10px;
        filter: drop-shadow(0 0 15px #fbbf24);
        animation: bounce 2s infinite;
    }

    .winner-card-box {
        background: #090e18;
        border-radius: 20px;
        padding: 25px 15px;
        border: 3px solid #334155;
    }

    .winner-active-merah {
        border-color: var(--kempo-red) !important;
        box-shadow: 0 0 30px rgba(239, 68, 68, 0.5);
        transform: scale(1.05);
    }

    .winner-active-putih {
        border-color: #ffffff !important;
        box-shadow: 0 0 30px rgba(255, 255, 255, 0.5);
        transform: scale(1.05);
    }

    .badge-winner-tag {
        background: #fbbf24;
        color: #000;
        font-weight: 900;
        font-size: 1.1rem;
        padding: 6px 20px;
        border-radius: 50px;
        margin-bottom: 15px;
        display: inline-block;
    }

    .standby-screen { display: flex; flex-direction: column; align-items: center; justify-content: center; min-height: 60vh; padding: 20px; }
    .logo-standby { width: 220px; max-width: 60%; height: auto; opacity: 0.4; margin-bottom: 25px; filter: grayscale(100%); }

    .api-status { position: fixed; bottom: 15px; right: 20px; font-size: 0.8rem; color: #64748b; display: flex; align-items: center; gap: 5px; z-index: 100; }
    .status-indicator { width: 10px; height: 10px; border-radius: 50%; background-color: var(--status-ok); }

    #main_display {
        flex: 1;
        overflow-y: auto;
        padding-bottom: 60px;
    }

    /* ========================================================= */
    /* RESPONSIVE: TABLET (≤ 992px)                              */
    /* ========================================================= */
    @media (max-width: 992px) {
        .tv-header { padding: 10px 15px; }
        .pita-badge { font-size: 1.1rem; padding: 6px 25px; }
        .nama-atlet { font-size: 1.8rem; }
        .nama-kontingen { font-size: 1.3rem; }
        .img-atlet { width: 160px; height: 210px; }
        .img-atlet-randori { width: 110px; height: 145px; }
        .img-logo-kontingen { width: 180px; height: 180px; }
        .trophy-badge { font-size: 3.5rem; }
        .subtotal-val { font-size: 1.5rem; }
        .winner-display-container { padding: 20px; }
        .winner-card-box { padding: 18px 12px; }
        .badge-winner-tag { font-size: 0.95rem; padding: 5px 16px; }
    }

    /* ========================================================= */
    /* RESPONSIVE: MOBILE LANDSCAPE / TABLET KECIL (≤ 768px)     */
    /* ========================================================= */
    @media (max-width: 768px) {
        .tv-header { padding: 8px 12px; }
        .tv-header .row > div { margin-bottom: 6px; }
        .badge-live { font-size: 0.75rem; padding: 6px 12px; }
        .pulse-dot { width: 9px; height: 9px; }
        .pita-badge { font-size: 1rem; padding: 6px 20px; margin-top: 10px; }
        .nama-atlet { font-size: 1.4rem; margin-top: 6px; }
        .nama-kontingen { font-size: 1rem; }
        .foto-container { gap: 12px; margin-top: 12px; min-height: auto; }
        .img-atlet { width: 120px; height: 160px; border-width: 3px; }
        .img-atlet-randori { width: 90px; height: 120px; border-width: 3px; }
        .img-logo-kontingen { width: 130px; height: 130px; padding: 10px; border-width: 3px; }
        .trophy-badge { font-size: 2.5rem; }
        .subtotal-val { font-size: 1.2rem; }
        .juri-title { font-size: 0.7rem; }
        .juri-card { padding: 8px 4px; }
        .panel-skor-container { padding: 12px; border-radius: 14px; }
        .winner-display-container { padding: 15px; border-radius: 20px; }
        .winner-card-box { padding: 14px 10px; }
        .badge-winner-tag { font-size: 0.85rem; padding: 4px 14px; }
        .logo-standby { width: 140px; }
        .standby-screen h1 { font-size: 1.2rem; }
        .total-box .fs-1 { font-size: 1.8rem; }
        .total-box .fs-4 { font-size: 1.1rem; }
        .display-1 { font-size: 2.5rem !important; }
        .display-4 { font-size: 1.8rem !important; }
        .display-5 { font-size: 1.5rem !important; }
        .api-status { font-size: 0.7rem; bottom: 8px; right: 10px; }
    }

    /* ========================================================= */
    /* RESPONSIVE: MOBILE POTRAIT (≤ 480px)                      */
    /* ========================================================= */
    @media (max-width: 480px) {
        .tv-header { padding: 6px 8px; }
        .tv-header .h4 { font-size: 0.9rem; padding: 4px 10px !important; }
        .tv-header .h3 { font-size: 1rem; }
        .tv-header .small { font-size: 0.6rem; }
        .badge-live { font-size: 0.65rem; padding: 4px 8px; gap: 5px; }
        .pulse-dot { width: 7px; height: 7px; }
        .pita-badge { font-size: 0.85rem; padding: 5px 15px; letter-spacing: 1px; }
        .nama-atlet { font-size: 1.1rem; text-shadow: 2px 2px 4px rgba(0,0,0,0.8); }
        .nama-kontingen { font-size: 0.85rem; }
        .foto-container { gap: 8px; }
        .img-atlet { width: 90px; height: 120px; border-width: 2px; }
        .img-atlet-randori { width: 70px; height: 95px; border-width: 2px; }
        .img-logo-kontingen { width: 100px; height: 100px; padding: 8px; border-width: 2px; }
        .trophy-badge { font-size: 2rem; }
        .subtotal-val { font-size: 1rem; }
        .juri-title { font-size: 0.6rem; margin-bottom: 4px; }
        .juri-card { padding: 6px 3px; border-radius: 8px; }
        .panel-skor-container { padding: 8px; }
        .winner-display-container { padding: 10px; }
        .winner-card-box { padding: 10px 8px; }
        .badge-winner-tag { font-size: 0.7rem; padding: 3px 10px; }
        .logo-standby { width: 100px; }
        .standby-screen h1 { font-size: 0.9rem; }
        .total-box .fs-1 { font-size: 1.3rem; }
        .total-box .fs-4 { font-size: 0.9rem; }
        .total-box { padding: 8px; }
        .display-1 { font-size: 1.8rem !important; }
        .display-4 { font-size: 1.3rem !important; }
        .display-5 { font-size: 1.1rem !important; }
        .badge.bg-secondary { font-size: 0.8rem !important; padding: 4px 10px !important; }
        .api-status { font-size: 0.6rem; bottom: 4px; right: 6px; }
        .api-status .status-indicator { width: 7px; height: 7px; }
    }

    @media (max-width: 768px) {
        .identity-stage { width: min(100%, 320px); min-height: 275px; padding: 20px 12px 14px; }
        .identity-stage-large { width: min(100%, 360px); min-height: 320px; padding: 22px 14px 16px; }
        .identity-logo-corner { width: 50px; height: 50px; top: 9px; left: 9px; padding: 4px; }
        .identity-stage-large .identity-logo-corner { width: 56px; height: 56px; top: 10px; left: 10px; }
        .identity-athletes { gap: 9px; }
        .identity-athletes.layout-single .identity-athlete { width: 175px; height: 228px; }
        .identity-athletes.layout-single .identity-athlete-large { width: 205px; height: 265px; }
        .identity-athletes.layout-pair .identity-athlete { width: 110px; height: 146px; }
        .identity-athletes.layout-pair .identity-athlete-large { width: 130px; height: 170px; }
        .identity-athletes.layout-team .identity-athlete { width: 72px; height: 94px; }
        .identity-athletes.layout-team .identity-athlete-large { width: 108px; height: 140px; }
        .identity-media.tipe-beregu .identity-stage,
        .identity-media.tipe-beregu .identity-stage-large {
            width: min(98vw, 620px);
            min-height: 390px;
            padding: 22px 18px 18px;
        }
        .identity-media.tipe-beregu .identity-athletes.layout-team.count-6 {
            grid-template-columns: repeat(3, max-content);
            column-gap: 12px;
            row-gap: 12px;
        }
    }


    /* =========================================================
       TV RESPONSIVE NILAI DISAHKAN v3
       MODE NORMAL:
       - identitas / foto tetap mengikuti ukuran asli layar_tv.
       MODE NILAI DISAHKAN:
       - seluruh foto disusun satu baris horizontal di bagian atas;
       - panel nilai menjadi fokus utama;
       - nilai Juri 1-5, Nilai Murni, Denda, dan Total Akhir diperbesar;
       - tetap satu viewport tanpa scroll.
       - HANYA PRESENTASI/CSS: tidak menyentuh sumber data maupun perhitungan.
       ========================================================= */
    html, body {
        height: 100dvh;
        max-height: 100dvh;
        overflow: hidden;
    }

    body { min-height: 100dvh; }

    #main_display {
        flex: 1 1 auto;
        min-height: 0;
        overflow: hidden !important;
        padding-bottom: 8px !important;
    }

    /* =========================================================
       MODE SETELAH SAHKAN NILAI
       Class .score-final-visible dipasang oleh alur existing hanya
       ketika nilai sisi aktif sudah berstatus disahkan.
       ========================================================= */
    #layar_aktif.score-final-visible {
        height: 100%;
        max-height: 100%;
        overflow: hidden;
        display: flex !important;
        flex-direction: column;
        align-items: stretch;
        justify-content: flex-start;
        padding: 4px 10px 8px;
    }

    /* ---------- STRIP FOTO HORIZONTAL PALING ATAS ---------- */
    #layar_aktif.score-final-visible .foto-container {
        order: 1;
        width: 100%;
        min-height: 0;
        height: clamp(122px, 18vh, 172px);
        margin: 2px auto 3px !important;
        display: flex;
        align-items: center;
        justify-content: center;
        flex-wrap: nowrap;
        overflow: hidden;
        gap: 8px;
    }

    #layar_aktif.score-final-visible .identity-media,
    #layar_aktif.score-final-visible .identity-media.tipe-beregu {
        width: 100%;
        height: 100%;
        display: flex;
        align-items: center;
        justify-content: center;
    }

    #layar_aktif.score-final-visible .identity-stage,
    #layar_aktif.score-final-visible .identity-stage-large,
    #layar_aktif.score-final-visible .identity-media.tipe-beregu .identity-stage,
    #layar_aktif.score-final-visible .identity-media.tipe-beregu .identity-stage-large {
        width: min(98%, 1320px);
        height: 100%;
        min-height: 0;
        padding: 7px 64px 7px 72px;
        border-radius: 16px;
        display: flex;
        align-items: center;
        justify-content: center;
        overflow: hidden;
    }

    #layar_aktif.score-final-visible .identity-logo-corner,
    #layar_aktif.score-final-visible .identity-stage-large .identity-logo-corner {
        width: clamp(44px, 5.5vh, 58px);
        height: clamp(44px, 5.5vh, 58px);
        top: 50%;
        left: 10px;
        transform: translateY(-50%);
        padding: 4px;
        border-radius: 10px;
    }

    #layar_aktif.score-final-visible .identity-athletes,
    #layar_aktif.score-final-visible .identity-media.tipe-beregu .identity-athletes,
    #layar_aktif.score-final-visible .identity-media.tipe-beregu .identity-athletes.layout-team.count-6 {
        display: flex !important;
        flex-direction: row !important;
        flex-wrap: nowrap !important;
        align-items: center;
        justify-content: center;
        align-content: center;
        width: 100%;
        max-width: 100%;
        gap: clamp(7px, .75vw, 13px);
        row-gap: 0;
        margin: 0 auto;
        overflow: hidden;
    }

    /* Perorangan / pasangan / beregu: semuanya tetap satu baris. */
    #layar_aktif.score-final-visible .identity-athletes.layout-single .identity-athlete,
    #layar_aktif.score-final-visible .identity-athletes.layout-single .identity-athlete-large {
        width: clamp(86px, 10.5vh, 112px);
        height: clamp(108px, 13.5vh, 142px);
    }

    #layar_aktif.score-final-visible .identity-athletes.layout-pair .identity-athlete,
    #layar_aktif.score-final-visible .identity-athletes.layout-pair .identity-athlete-large {
        width: clamp(74px, 9.2vh, 98px);
        height: clamp(96px, 12vh, 126px);
    }

    #layar_aktif.score-final-visible .identity-athletes.layout-team .identity-athlete,
    #layar_aktif.score-final-visible .identity-athletes.layout-team .identity-athlete-large {
        width: clamp(55px, 7.4vh, 76px);
        height: clamp(72px, 9.6vh, 98px);
        flex: 0 0 auto;
    }

    /* Bila anggota regu sangat banyak, tetap paksa satu baris dan kecilkan proporsional. */
    #layar_aktif.score-final-visible .identity-athletes.layout-team.count-8 .identity-athlete-large,
    #layar_aktif.score-final-visible .identity-athletes.layout-team.count-9 .identity-athlete-large,
    #layar_aktif.score-final-visible .identity-athletes.layout-team.count-10 .identity-athlete-large,
    #layar_aktif.score-final-visible .identity-athletes.layout-team.count-11 .identity-athlete-large,
    #layar_aktif.score-final-visible .identity-athletes.layout-team.count-12 .identity-athlete-large {
        width: clamp(48px, 6.6vh, 66px);
        height: clamp(63px, 8.6vh, 86px);
    }

    /* ---------- IDENTITAS RINGKAS DI BAWAH STRIP FOTO ---------- */
    #layar_aktif.score-final-visible .pita-badge {
        order: 2;
        align-self: center;
        margin-top: 1px;
        padding: 4px 24px;
        font-size: clamp(.75rem, 1.55vh, 1rem);
        line-height: 1.05;
    }

    #layar_aktif.score-final-visible .nama-atlet {
        order: 3;
        margin-top: 2px;
        font-size: clamp(.95rem, 2.05vh, 1.35rem);
        line-height: 1.05;
    }

    #layar_aktif.score-final-visible .nama-kontingen {
        order: 4;
        margin-top: 1px;
        font-size: clamp(.72rem, 1.45vh, .98rem);
        line-height: 1.05;
    }

    /* ---------- PANEL NILAI = FOKUS UTAMA ---------- */
    #layar_aktif.score-final-visible #wrapper_penilaian {
        order: 5;
        flex: 1 1 auto;
        min-height: 0;
        width: min(98%, 1500px);
        max-width: 1500px;
        margin: 5px auto 0 !important;
        display: flex;
        align-items: stretch;
    }

    #layar_aktif.score-final-visible #wrapper_penilaian .panel-skor-container {
        width: 100%;
        height: 100%;
        min-height: 0;
        margin-top: 0;
        padding: clamp(10px, 1.35vh, 16px);
        border-radius: 18px;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        overflow: hidden;
    }

    #layar_aktif.score-final-visible #wrapper_penilaian .panel-skor-container > .d-flex {
        flex: 0 0 auto;
        margin-bottom: clamp(6px, .9vh, 10px) !important;
        padding-bottom: clamp(5px, .8vh, 9px) !important;
    }

    #layar_aktif.score-final-visible #title_sudut_skor {
        font-size: clamp(1rem, 2.15vh, 1.45rem) !important;
        font-weight: 900 !important;
    }

    #layar_aktif.score-final-visible #wrapper_penilaian .badge.bg-success {
        font-size: clamp(.76rem, 1.55vh, 1rem) !important;
        padding: 7px 14px !important;
    }

    /* 5 Juri selalu satu baris, besar dan mudah dibaca dari jauh. */
    #layar_aktif.score-final-visible #row_juri_scores {
        flex: 1 1 auto;
        min-height: 0;
        display: grid !important;
        grid-template-columns: repeat(5, minmax(0, 1fr));
        align-items: stretch;
        gap: clamp(8px, .9vw, 16px) !important;
        margin: 0 0 clamp(8px, 1vh, 12px) !important;
    }

    #layar_aktif.score-final-visible #row_juri_scores > .col {
        width: auto;
        max-width: none;
        padding: 0 !important;
        display: flex;
    }

    #layar_aktif.score-final-visible .juri-card {
        width: 100%;
        min-height: clamp(128px, 18vh, 190px);
        padding: clamp(9px, 1.3vh, 15px) clamp(6px, .8vw, 12px);
        border-radius: 16px;
        border-width: 2px;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
    }

    #layar_aktif.score-final-visible .juri-title {
        font-size: clamp(.9rem, 1.9vh, 1.2rem);
        margin-bottom: clamp(5px, .8vh, 9px);
        letter-spacing: .06em;
    }

    #layar_aktif.score-final-visible .juri-card .small {
        width: 100%;
        font-size: clamp(.82rem, 1.6vh, 1.06rem);
        margin-bottom: clamp(4px, .7vh, 8px) !important;
        color: #cbd5e1 !important;
    }

    #layar_aktif.score-final-visible .subtotal-val {
        font-size: clamp(2rem, 4.8vh, 3.6rem);
        line-height: .98;
        margin-top: 2px;
        text-shadow: 0 2px 12px rgba(251,191,36,.18);
    }

    /* Nilai yang dianulir tetap jelas sebagai dianulir, bukan seolah hilang. */
    #layar_aktif.score-final-visible .val-dianulir {
        opacity: .42;
        text-decoration-thickness: 4px;
    }

    /* ---------- RINGKASAN NILAI BAWAH ---------- */
    #layar_aktif.score-final-visible .total-box {
        flex: 0 0 auto;
        margin-top: 0 !important;
        padding: clamp(9px, 1.2vh, 14px) clamp(10px, 1.1vw, 18px);
        border-radius: 16px;
        min-height: clamp(92px, 13vh, 132px);
    }

    #layar_aktif.score-final-visible .total-box .small {
        font-size: clamp(.72rem, 1.4vh, .94rem);
        letter-spacing: .05em;
    }

    #layar_aktif.score-final-visible .total-box .fs-4 {
        font-size: clamp(1.7rem, 3.8vh, 2.8rem) !important;
        line-height: 1;
        margin-top: 4px;
    }

    #layar_aktif.score-final-visible .total-box .fs-1 {
        font-size: clamp(2.55rem, 6vh, 4.6rem) !important;
        line-height: .95;
        margin-top: 3px;
        text-shadow: 0 3px 18px rgba(251,191,36,.24);
    }

    /* Layar lebih pendek: tetap satu viewport, tetapi struktur visual tidak berubah. */
    @media (max-height: 800px) {
        #layar_aktif.score-final-visible { padding-top: 2px; }
        #layar_aktif.score-final-visible .foto-container { height: 112px; }
        #layar_aktif.score-final-visible .identity-stage,
        #layar_aktif.score-final-visible .identity-stage-large,
        #layar_aktif.score-final-visible .identity-media.tipe-beregu .identity-stage,
        #layar_aktif.score-final-visible .identity-media.tipe-beregu .identity-stage-large { padding-top: 5px; padding-bottom: 5px; }
        #layar_aktif.score-final-visible .identity-athletes.layout-single .identity-athlete-large { width: 72px; height: 92px; }
        #layar_aktif.score-final-visible .identity-athletes.layout-pair .identity-athlete-large { width: 64px; height: 82px; }
        #layar_aktif.score-final-visible .identity-athletes.layout-team .identity-athlete-large { width: 48px; height: 62px; }
        #layar_aktif.score-final-visible .pita-badge { padding-top: 3px; padding-bottom: 3px; }
        #layar_aktif.score-final-visible .juri-card { min-height: 112px; padding-top: 7px; padding-bottom: 7px; }
        #layar_aktif.score-final-visible .subtotal-val { font-size: clamp(1.75rem, 4.4vh, 2.6rem); }
        #layar_aktif.score-final-visible .total-box { min-height: 78px; padding-top: 7px; padding-bottom: 7px; }
        #layar_aktif.score-final-visible .total-box .fs-1 { font-size: clamp(2.2rem, 5.4vh, 3.5rem) !important; }
    }

    @media (max-height: 650px) {
        #layar_aktif.score-final-visible .foto-container { height: 88px; margin-bottom: 1px !important; }
        #layar_aktif.score-final-visible .identity-logo-corner,
        #layar_aktif.score-final-visible .identity-stage-large .identity-logo-corner { width: 34px; height: 34px; left: 6px; }
        #layar_aktif.score-final-visible .identity-stage,
        #layar_aktif.score-final-visible .identity-stage-large,
        #layar_aktif.score-final-visible .identity-media.tipe-beregu .identity-stage,
        #layar_aktif.score-final-visible .identity-media.tipe-beregu .identity-stage-large { padding-left: 46px; padding-right: 8px; }
        #layar_aktif.score-final-visible .identity-athletes.layout-single .identity-athlete-large { width: 58px; height: 74px; }
        #layar_aktif.score-final-visible .identity-athletes.layout-pair .identity-athlete-large { width: 51px; height: 66px; }
        #layar_aktif.score-final-visible .identity-athletes.layout-team .identity-athlete-large { width: 39px; height: 51px; }
        #layar_aktif.score-final-visible .pita-badge { margin-top: 0; padding: 2px 15px; }
        #layar_aktif.score-final-visible .nama-atlet { margin-top: 1px; }
        #layar_aktif.score-final-visible .nama-kontingen { margin-top: 0; }
        #layar_aktif.score-final-visible #wrapper_penilaian { margin-top: 2px !important; }
        #layar_aktif.score-final-visible #wrapper_penilaian .panel-skor-container { padding: 7px; }
        #layar_aktif.score-final-visible #row_juri_scores { gap: 6px !important; margin-bottom: 5px !important; }
        #layar_aktif.score-final-visible .juri-card { min-height: 92px; padding: 5px 4px; border-radius: 11px; }
        #layar_aktif.score-final-visible .juri-title { margin-bottom: 3px; }
        #layar_aktif.score-final-visible .juri-card .small { margin-bottom: 2px !important; }
        #layar_aktif.score-final-visible .subtotal-val { font-size: clamp(1.5rem, 4.1vh, 2rem); }
        #layar_aktif.score-final-visible .total-box { min-height: 64px; padding: 5px 8px; }
        #layar_aktif.score-final-visible .total-box .fs-4 { font-size: clamp(1.25rem, 3.2vh, 1.7rem) !important; }
        #layar_aktif.score-final-visible .total-box .fs-1 { font-size: clamp(1.9rem, 5vh, 2.8rem) !important; }
    }

    /* Lebar sempit: 5 kartu tetap satu baris agar TV tidak perlu scroll vertikal. */
    @media (max-width: 900px) {
        #layar_aktif.score-final-visible { padding-left: 5px; padding-right: 5px; }
        #layar_aktif.score-final-visible .identity-stage,
        #layar_aktif.score-final-visible .identity-stage-large,
        #layar_aktif.score-final-visible .identity-media.tipe-beregu .identity-stage,
        #layar_aktif.score-final-visible .identity-media.tipe-beregu .identity-stage-large { width: 100%; }
        #layar_aktif.score-final-visible #wrapper_penilaian { width: 100%; }
        #layar_aktif.score-final-visible #row_juri_scores { gap: 5px !important; }
        #layar_aktif.score-final-visible .juri-card { padding-left: 3px; padding-right: 3px; }
        #layar_aktif.score-final-visible .juri-card .small { font-size: clamp(.62rem, 1.6vw, .82rem); }
    }



    /* =========================================================
       SCORE FOCUS V4 — PENYEMPURNAAN VISUAL BERDASARKAN UJI TV
       HANYA CSS / PRESENTASI. TIDAK MENGUBAH DATA, HITUNGAN,
       POLLING, SAHKAN NILAI, WINNER, PRESENSI, ATAU LOGIKA LOMBA.

       Fokus V4 saat nilai telah disahkan:
       1) Total Nilai Akhir lebih tebal dan dominan.
       2) Nama kontingen / identitas Beregu lebih besar.
       3) Nilai subtotal Juri 1–5 lebih besar dan jelas.
       4) Strip foto lebih simetris: logo kiri diimbangi spacer kanan,
          sementara barisan atlet benar-benar berada di tengah.
       ========================================================= */

    /* Strip identitas dibuat lebih proporsional terhadap isi, tidak terlalu melebar. */
    #layar_aktif.score-final-visible .foto-container {
        height: clamp(118px, 16vh, 154px);
        margin-top: 2px !important;
        margin-bottom: 2px !important;
    }

    #layar_aktif.score-final-visible .identity-stage,
    #layar_aktif.score-final-visible .identity-stage-large,
    #layar_aktif.score-final-visible .identity-media.tipe-beregu .identity-stage,
    #layar_aktif.score-final-visible .identity-media.tipe-beregu .identity-stage-large {
        width: min(90vw, 1080px);
        max-width: 1080px;
        padding: 7px 14px;
        display: grid !important;
        grid-template-columns: clamp(48px, 5.6vh, 62px) minmax(0, 1fr) clamp(48px, 5.6vh, 62px);
        align-items: center;
        justify-items: center;
        column-gap: clamp(8px, .8vw, 14px);
    }

    /* Logo masuk ke grid agar ruang kiri/kanan benar-benar seimbang. */
    #layar_aktif.score-final-visible .identity-logo-corner,
    #layar_aktif.score-final-visible .identity-stage-large .identity-logo-corner {
        position: static !important;
        grid-column: 1;
        grid-row: 1;
        width: clamp(48px, 5.6vh, 62px);
        height: clamp(48px, 5.6vh, 62px);
        transform: none !important;
        margin: 0;
        padding: 4px;
    }

    /* Spacer kanan menyeimbangkan keberadaan logo kiri tanpa menambah markup. */
    #layar_aktif.score-final-visible .identity-stage::after,
    #layar_aktif.score-final-visible .identity-stage-large::after {
        content: '';
        grid-column: 3;
        grid-row: 1;
        width: clamp(48px, 5.6vh, 62px);
        height: 1px;
        display: block;
    }

    #layar_aktif.score-final-visible .identity-athletes,
    #layar_aktif.score-final-visible .identity-media.tipe-beregu .identity-athletes,
    #layar_aktif.score-final-visible .identity-media.tipe-beregu .identity-athletes.layout-team.count-6 {
        grid-column: 2;
        grid-row: 1;
        width: auto !important;
        max-width: 100%;
        justify-content: center !important;
        gap: clamp(10px, 1vw, 16px) !important;
        overflow: visible;
    }

    /* Foto Beregu dibuat sedikit lebih besar agar barisan terasa penuh dan proporsional. */
    #layar_aktif.score-final-visible .identity-athletes.layout-team .identity-athlete,
    #layar_aktif.score-final-visible .identity-athletes.layout-team .identity-athlete-large {
        width: clamp(62px, 7.8vh, 82px);
        height: clamp(80px, 10vh, 106px);
        border-width: 3px;
    }

    #layar_aktif.score-final-visible .identity-athletes.layout-team.count-8 .identity-athlete-large,
    #layar_aktif.score-final-visible .identity-athletes.layout-team.count-9 .identity-athlete-large,
    #layar_aktif.score-final-visible .identity-athletes.layout-team.count-10 .identity-athlete-large,
    #layar_aktif.score-final-visible .identity-athletes.layout-team.count-11 .identity-athlete-large,
    #layar_aktif.score-final-visible .identity-athletes.layout-team.count-12 .identity-athlete-large {
        width: clamp(52px, 6.6vh, 68px);
        height: clamp(68px, 8.6vh, 88px);
    }

    /* Pita tetap ringkas; identitas di bawahnya dibuat jauh lebih mudah dibaca audiens. */
    #layar_aktif.score-final-visible .pita-badge {
        margin-top: 1px;
        margin-bottom: 1px;
        font-weight: 950;
    }

    #layar_aktif.score-final-visible .nama-atlet {
        margin-top: 2px;
        font-size: clamp(1.22rem, 2.5vh, 1.75rem);
        font-weight: 950;
        line-height: 1.02;
        letter-spacing: .015em;
    }

    /* Pada Beregu, elemen ini adalah nama kontingen utama. */
    #layar_aktif.score-final-visible.mode-beregu .nama-atlet {
        font-size: clamp(1.35rem, 2.8vh, 1.95rem);
        font-weight: 1000;
    }

    #layar_aktif.score-final-visible .nama-kontingen {
        margin-top: 2px;
        font-size: clamp(1.08rem, 2.15vh, 1.5rem);
        font-weight: 950;
        line-height: 1.02;
        letter-spacing: .02em;
    }

    /* Panel juri dibuat lebih kuat secara visual. */
    #layar_aktif.score-final-visible #row_juri_scores {
        gap: clamp(10px, 1vw, 18px) !important;
    }

    #layar_aktif.score-final-visible .juri-card {
        min-height: clamp(132px, 18vh, 190px);
        padding: clamp(10px, 1.2vh, 15px) clamp(7px, .8vw, 12px);
        justify-content: center;
    }

    #layar_aktif.score-final-visible .juri-title {
        font-size: clamp(1.05rem, 2.15vh, 1.42rem);
        font-weight: 950;
        margin-bottom: clamp(6px, .8vh, 10px);
    }

    #layar_aktif.score-final-visible .juri-card .small {
        font-size: clamp(.98rem, 1.95vh, 1.28rem);
        font-weight: 850 !important;
        margin-bottom: clamp(5px, .65vh, 8px) !important;
    }

    /* Angka subtotal Juri menjadi fokus utama tiap kartu. */
    #layar_aktif.score-final-visible .subtotal-val {
        font-size: clamp(2.7rem, 6.1vh, 4.45rem);
        font-weight: 1000;
        line-height: .94;
        margin-top: clamp(3px, .5vh, 6px);
        letter-spacing: -.025em;
        text-shadow: 0 3px 16px rgba(251,191,36,.30);
    }

    #layar_aktif.score-final-visible .val-dianulir {
        opacity: .46;
        text-decoration-thickness: 5px;
    }

    /* Ringkasan bawah tetap satu baris, namun angka diperkuat. */
    #layar_aktif.score-final-visible .total-box {
        min-height: clamp(94px, 13vh, 132px);
        padding-top: clamp(9px, 1vh, 13px);
        padding-bottom: clamp(9px, 1vh, 13px);
    }

    #layar_aktif.score-final-visible .total-box .small {
        font-size: clamp(.82rem, 1.55vh, 1.02rem);
        font-weight: 900 !important;
    }

    #layar_aktif.score-final-visible .total-box .fs-4 {
        font-size: clamp(1.9rem, 4.1vh, 3rem) !important;
        font-weight: 950 !important;
    }

    /* TOTAL NILAI AKHIR = elemen angka paling dominan di layar. */
    #layar_aktif.score-final-visible #val_total_akhir {
        font-size: clamp(3.45rem, 7.5vh, 5.75rem) !important;
        font-weight: 1000 !important;
        line-height: .9;
        letter-spacing: -.035em;
        text-shadow: 0 4px 22px rgba(251,191,36,.42), 0 0 2px rgba(255,255,255,.20);
        -webkit-text-stroke: .35px rgba(255,255,255,.16);
    }

    #layar_aktif.score-final-visible .total-box .col-md-4:last-child .small {
        font-size: clamp(.92rem, 1.75vh, 1.15rem);
        font-weight: 1000 !important;
        color: #fde68a !important;
    }

    /* Penyesuaian tinggi layar menengah agar tetap tidak memerlukan scroll. */
    @media (max-height: 800px) {
        #layar_aktif.score-final-visible .foto-container { height: 104px; }
        #layar_aktif.score-final-visible .identity-stage,
        #layar_aktif.score-final-visible .identity-stage-large,
        #layar_aktif.score-final-visible .identity-media.tipe-beregu .identity-stage,
        #layar_aktif.score-final-visible .identity-media.tipe-beregu .identity-stage-large {
            width: min(88vw, 980px);
            grid-template-columns: 46px minmax(0, 1fr) 46px;
            padding: 5px 10px;
        }
        #layar_aktif.score-final-visible .identity-logo-corner,
        #layar_aktif.score-final-visible .identity-stage-large .identity-logo-corner,
        #layar_aktif.score-final-visible .identity-stage::after,
        #layar_aktif.score-final-visible .identity-stage-large::after { width: 46px; height: 46px; }
        #layar_aktif.score-final-visible .identity-athletes.layout-team .identity-athlete,
        #layar_aktif.score-final-visible .identity-athletes.layout-team .identity-athlete-large { width: 54px; height: 70px; }
        #layar_aktif.score-final-visible .nama-atlet { font-size: clamp(1.05rem, 2.3vh, 1.4rem); }
        #layar_aktif.score-final-visible.mode-beregu .nama-atlet { font-size: clamp(1.15rem, 2.5vh, 1.55rem); }
        #layar_aktif.score-final-visible .nama-kontingen { font-size: clamp(.95rem, 2vh, 1.25rem); }
        #layar_aktif.score-final-visible .juri-card { min-height: 108px; }
        #layar_aktif.score-final-visible .subtotal-val { font-size: clamp(2.2rem, 5.6vh, 3.15rem); }
        #layar_aktif.score-final-visible #val_total_akhir { font-size: clamp(2.85rem, 7vh, 4.4rem) !important; }
    }

    @media (max-height: 650px) {
        #layar_aktif.score-final-visible .foto-container { height: 82px; }
        #layar_aktif.score-final-visible .identity-stage,
        #layar_aktif.score-final-visible .identity-stage-large,
        #layar_aktif.score-final-visible .identity-media.tipe-beregu .identity-stage,
        #layar_aktif.score-final-visible .identity-media.tipe-beregu .identity-stage-large {
            width: min(86vw, 900px);
            grid-template-columns: 36px minmax(0, 1fr) 36px;
            padding: 4px 8px;
        }
        #layar_aktif.score-final-visible .identity-logo-corner,
        #layar_aktif.score-final-visible .identity-stage-large .identity-logo-corner,
        #layar_aktif.score-final-visible .identity-stage::after,
        #layar_aktif.score-final-visible .identity-stage-large::after { width: 36px; height: 36px; }
        #layar_aktif.score-final-visible .identity-athletes.layout-team .identity-athlete,
        #layar_aktif.score-final-visible .identity-athletes.layout-team .identity-athlete-large { width: 42px; height: 54px; }
        #layar_aktif.score-final-visible .identity-athletes { gap: 7px !important; }
        #layar_aktif.score-final-visible .nama-atlet,
        #layar_aktif.score-final-visible.mode-beregu .nama-atlet { font-size: 1rem; }
        #layar_aktif.score-final-visible .nama-kontingen { font-size: .88rem; }
        #layar_aktif.score-final-visible .juri-title { font-size: .9rem; }
        #layar_aktif.score-final-visible .juri-card .small { font-size: .78rem; }
        #layar_aktif.score-final-visible .subtotal-val { font-size: clamp(1.75rem, 5.2vh, 2.35rem); }
        #layar_aktif.score-final-visible #val_total_akhir { font-size: clamp(2.3rem, 6.8vh, 3.25rem) !important; }
    }

    /* =========================================================
       SCORE FOCUS V5 — IDENTITAS KONTINGEN TANPA FOTO
       HANYA BERLAKU SETELAH NILAI DISAHKAN.
       Sebelum SAHKAN NILAI, foto/identitas tetap 100% seperti V4.
       ========================================================= */

    /* Setelah SAHKAN NILAI, barisan foto tidak lagi mengambil ruang layar. */
    #layar_aktif.score-final-visible .foto-container {
        display: none !important;
        height: 0 !important;
        min-height: 0 !important;
        margin: 0 !important;
        padding: 0 !important;
    }

    /* Pita menjadi penanda kecil di atas identitas kontingen. */
    #layar_aktif.score-final-visible .pita-badge {
        margin-top: clamp(7px, 1vh, 12px);
        margin-bottom: 2px;
    }

    /* Embu perorangan/pasangan: yang ditonjolkan setelah SAHKAN adalah kontingen,
       bukan lagi nama atlet. Nama atlet tetap ada pada mode sebelum disahkan. */
    #layar_aktif.score-final-visible:not(.mode-beregu) .nama-atlet {
        display: none !important;
    }

    #layar_aktif.score-final-visible:not(.mode-beregu) .nama-kontingen {
        display: block !important;
        margin: clamp(3px, .5vh, 6px) auto clamp(7px, .9vh, 12px);
        font-size: clamp(1.8rem, 4.2vh, 3.3rem);
        font-weight: 1000;
        line-height: 1;
        letter-spacing: .025em;
        color: var(--text-gold);
        text-shadow: 0 3px 14px rgba(0,0,0,.65);
    }

    /* Pada Embu Beregu, nama kontingen memang berada di #nama_atlet
       (agar tidak duplikat). Jadikan elemen itu judul kontingen utama. */
    #layar_aktif.score-final-visible.mode-beregu .nama-atlet {
        display: block !important;
        margin: clamp(3px, .5vh, 6px) auto clamp(7px, .9vh, 12px);
        font-size: clamp(1.8rem, 4.2vh, 3.3rem);
        font-weight: 1000;
        line-height: 1;
        letter-spacing: .025em;
        color: var(--text-gold);
        text-shadow: 0 3px 14px rgba(0,0,0,.65);
    }

    #layar_aktif.score-final-visible.mode-beregu .nama-kontingen {
        display: none !important;
    }

    /* Ruang yang sebelumnya dipakai foto diberikan ke panel nilai. */
    #layar_aktif.score-final-visible #wrapper_penilaian {
        margin-top: 2px !important;
    }

    @media (max-height: 800px) {
        #layar_aktif.score-final-visible:not(.mode-beregu) .nama-kontingen,
        #layar_aktif.score-final-visible.mode-beregu .nama-atlet {
            font-size: clamp(1.5rem, 3.8vh, 2.6rem);
            margin-bottom: 6px;
        }
    }

    @media (max-height: 650px) {
        #layar_aktif.score-final-visible:not(.mode-beregu) .nama-kontingen,
        #layar_aktif.score-final-visible.mode-beregu .nama-atlet {
            font-size: clamp(1.25rem, 3.5vh, 2rem);
            margin-bottom: 4px;
        }
    }


    /* =========================================================
       BROADCAST PREMIUM LITE V1
       PRESENTASI SAJA — TANPA QUERY / API / POLLING TAMBAHAN.
       - Header arena lebih rapi seperti siaran olahraga.
       - Randori: skor menjadi fokus, TANPA TIMER publik.
       - Embu: identitas lebih sinematik; mode SAHKAN tetap memakai Score Focus V5.
       - Winner: panggung hasil lebih premium dengan motion CSS ringan.
       Semua motion memakai opacity/transform/box-shadow agar tetap ringan.
       ========================================================= */
    :root {
        --broadcast-line: rgba(148,163,184,.16);
        --broadcast-blue: #3b82f6;
        --broadcast-cyan: #38bdf8;
        --broadcast-gold: #fbbf24;
        --broadcast-panel: rgba(15,23,42,.92);
    }

    body {
        position: relative;
        background:
            radial-gradient(circle at 50% -10%, rgba(59,130,246,.14), transparent 34%),
            linear-gradient(180deg, #070b14 0%, #0b1120 48%, #070b14 100%);
    }

    body::before {
        content: '';
        position: fixed;
        inset: 0;
        pointer-events: none;
        z-index: 0;
        opacity: .28;
        background-image:
            linear-gradient(rgba(148,163,184,.035) 1px, transparent 1px),
            linear-gradient(90deg, rgba(148,163,184,.035) 1px, transparent 1px);
        background-size: 44px 44px;
        mask-image: linear-gradient(to bottom, black, transparent 84%);
    }

    .tv-header, #main_display, .api-status { position: relative; z-index: 1; }

    .tv-header {
        padding: 10px 26px;
        background: linear-gradient(180deg, rgba(15,23,42,.98), rgba(10,16,29,.96));
        border-bottom: 1px solid rgba(148,163,184,.18);
        box-shadow: 0 12px 30px rgba(0,0,0,.26);
    }

    .broadcast-court-pill {
        display: inline-flex;
        align-items: center;
        gap: 10px;
        min-height: 50px;
        padding: 7px 16px 7px 9px;
        border: 1px solid rgba(96,165,250,.35);
        border-radius: 14px;
        background: linear-gradient(135deg, rgba(37,99,235,.24), rgba(15,23,42,.72));
        box-shadow: inset 0 1px 0 rgba(255,255,255,.06), 0 8px 20px rgba(0,0,0,.22);
    }

    .broadcast-court-code {
        width: 36px;
        height: 36px;
        display: grid;
        place-items: center;
        border-radius: 10px;
        background: #2563eb;
        color: #fff;
        font-size: 1.1rem;
        font-weight: 950;
        box-shadow: 0 5px 14px rgba(37,99,235,.30);
    }

    .broadcast-court-meta { text-align: left; line-height: 1.05; }
    .broadcast-court-meta small {
        display:block;
        color:#94a3b8;
        font-size:.60rem;
        font-weight:900;
        letter-spacing:.16em;
        text-transform:uppercase;
        margin-bottom:4px;
    }
    .broadcast-court-meta strong {
        display:block;
        color:#fff;
        font-size:.88rem;
        font-weight:950;
        letter-spacing:.04em;
    }

    .broadcast-header-kicker {
        color: #64748b;
        font-size: .58rem;
        font-weight: 900;
        letter-spacing: .22em;
        text-transform: uppercase;
        margin-bottom: 2px;
    }

    #tv_kategori {
        font-size: clamp(1rem, 2.05vw, 1.7rem);
        font-weight: 950 !important;
        letter-spacing: .015em;
        line-height: 1.05;
        text-shadow: 0 3px 16px rgba(0,0,0,.48);
    }

    .badge-live {
        background: rgba(239,68,68,.12);
        border: 1px solid rgba(248,113,113,.38);
        color: #fecaca;
        box-shadow: inset 0 1px 0 rgba(255,255,255,.05), 0 8px 20px rgba(0,0,0,.22);
        letter-spacing: .08em;
    }
    .pulse-dot { background:#ef4444; box-shadow:0 0 0 5px rgba(239,68,68,.12); }

    /* STANDBY — sederhana, premium, tidak terus-menerus bergerak. */
    .standby-screen {
        min-height: calc(100dvh - 90px);
        padding: 28px 20px 56px;
        overflow: hidden;
    }
    .standby-screen::before {
        content:'';
        position:absolute;
        width:min(58vw,720px);
        aspect-ratio:1;
        border-radius:50%;
        border:1px solid rgba(59,130,246,.12);
        box-shadow: 0 0 0 60px rgba(59,130,246,.025), 0 0 0 120px rgba(59,130,246,.018);
        pointer-events:none;
    }
    .standby-screen > * { position:relative; z-index:1; }

    /* V10 - video standby */
    .standby-video-wrap {
        position:absolute !important;
        inset:0;
        z-index:0 !important;
        display:none;
        align-items:center;
        justify-content:center;
        overflow:hidden;
        background:#020617;
    }
    .standby-video-wrap.is-active { display:flex; }
    .standby-video {
        width:100%;
        height:100%;
        object-fit:cover;
        background:#020617;
    }
    .standby-screen.video-mode::before { display:none; }
    .standby-screen.video-mode .standby-branding-content { display:none !important; }

    .logo-standby {
        width: clamp(170px, 18vw, 260px);
        max-width: 52vw;
        max-height: 30vh;
        object-fit: contain;
        opacity: 1;
        filter: drop-shadow(0 18px 38px rgba(0,0,0,.48));
        margin-bottom: 24px;
    }
    .broadcast-standby-kicker {
        display:inline-flex;
        align-items:center;
        gap:8px;
        color:#60a5fa;
        border:1px solid rgba(96,165,250,.24);
        background:rgba(59,130,246,.07);
        border-radius:999px;
        padding:7px 14px;
        font-size:.68rem;
        font-weight:950;
        letter-spacing:.16em;
        text-transform:uppercase;
        margin-bottom:14px;
    }
    .broadcast-standby-title {
        color:#f8fafc !important;
        font-size:clamp(1.7rem,3.5vw,3.25rem);
        font-weight:1000 !important;
        line-height:1.06;
        letter-spacing:.02em;
        white-space:pre-line;
        max-width:min(92vw,1100px);
        margin:0 auto 10px;
        text-shadow:0 5px 24px rgba(0,0,0,.48);
    }
    .broadcast-standby-subtitle {
        color:#94a3b8;
        font-size:clamp(.82rem,1.35vw,1.08rem);
        font-weight:850;
        letter-spacing:.055em;
        text-transform:uppercase;
        min-height:1.4em;
    }
    .broadcast-standby-waiting {
        margin-top:18px;
        color:#e2e8f0;
        font-size:clamp(.76rem,1.25vw,1rem);
        font-weight:950;
        letter-spacing:.18em;
        text-transform:uppercase;
    }


    /* TV AUTO STANDBY V1 — transisi lokal setelah winner, tanpa request/API tambahan. */
    .standby-screen.standby-after-winner {
        animation: standbyAfterWinnerIn .46s ease-out both;
    }
    @keyframes standbyAfterWinnerIn {
        from { opacity:0; transform:scale(.992); }
        to   { opacity:1; transform:scale(1); }
    }

    /* EMBU sebelum SAHKAN: card lebih bersih, tetap menggunakan data/media existing. */
    #layar_aktif:not(.score-final-visible) {
        padding-top: clamp(8px,1.5vh,18px);
        animation: broadcastSceneIn .38s ease-out both;
    }
    #layar_aktif:not(.score-final-visible) .identity-stage,
    #layar_aktif:not(.score-final-visible) .identity-stage-large,
    #layar_aktif:not(.score-final-visible) .beregu-intro-card,
    #layar_aktif:not(.score-final-visible) .beregu-presensi-card {
        border-color: rgba(148,163,184,.16);
        box-shadow: 0 24px 54px rgba(0,0,0,.42), inset 0 1px 0 rgba(255,255,255,.04);
    }
    #layar_aktif:not(.score-final-visible) .nama-atlet {
        letter-spacing:.012em;
        text-shadow:0 5px 18px rgba(0,0,0,.55);
    }

    /* RANDORI — broadcast card simetris, skor adalah fokus utama, tanpa timer publik. */
    #layar_randori {
        width: min(96vw, 1480px);
        max-width: 1480px;
        margin-top: clamp(12px,2vh,24px) !important;
        margin-bottom: 6px !important;
        animation: broadcastSceneIn .36s ease-out both;
    }
    #layar_randori > .row { min-height: calc(100dvh - 150px); }

    .randori-side-card {
        position:relative;
        min-height: min(67vh, 650px);
        display:flex;
        flex-direction:column;
        justify-content:space-between;
        overflow:hidden;
        border-radius:26px !important;
        padding:20px 20px 18px !important;
        background:
            radial-gradient(circle at 50% 18%, rgba(59,130,246,.07), transparent 34%),
            linear-gradient(180deg, rgba(15,23,42,.96), rgba(5,10,20,.98)) !important;
        box-shadow:0 24px 55px rgba(0,0,0,.42), inset 0 1px 0 rgba(255,255,255,.04);
    }
    .randori-side-card::before {
        content:'';
        position:absolute;
        left:0; right:0; top:0;
        height:4px;
        opacity:.96;
    }
    .randori-side-card.side-merah::before { background:linear-gradient(90deg,#7f1d1d,#ef4444,#fb7185); }
    .randori-side-card.side-putih::before { background:linear-gradient(90deg,#64748b,#f8fafc,#94a3b8); }
    .randori-side-card.side-merah { border:1px solid rgba(239,68,68,.32) !important; }
    .randori-side-card.side-putih { border:1px solid rgba(248,250,252,.26) !important; }

    .randori-side-label {
        display:inline-flex;
        align-items:center;
        justify-content:center;
        align-self:center;
        min-width:132px;
        border-radius:999px;
        padding:7px 18px;
        font-size:.68rem !important;
        font-weight:1000 !important;
        letter-spacing:.16em;
        margin-bottom:8px !important;
    }
    .side-merah .randori-side-label { color:#fecaca !important; background:rgba(239,68,68,.10); border:1px solid rgba(239,68,68,.28); }
    .side-putih .randori-side-label { color:#f8fafc !important; background:rgba(248,250,252,.07); border:1px solid rgba(248,250,252,.18); }

    .randori-media-wrap {
        min-height: 205px;
        display:flex;
        align-items:center;
        justify-content:center;
        margin:2px 0 8px !important;
    }
    #layar_randori .identity-stage {
        width:min(100%,310px);
        min-height:205px;
        padding:15px 14px;
        border-radius:20px;
        background:linear-gradient(180deg,rgba(17,27,43,.95),rgba(7,13,24,.96));
    }
    #layar_randori .identity-logo-corner { width:50px; height:50px; }
    #layar_randori .identity-athletes.layout-single .identity-athlete { width:132px; height:170px; }

    .randori-athlete-name {
        min-height:2.25em;
        display:flex;
        align-items:center;
        justify-content:center;
        font-size:clamp(1rem,2vw,1.55rem) !important;
        font-weight:1000 !important;
        line-height:1.05;
        letter-spacing:.01em;
        margin-bottom:6px !important;
    }
    .randori-contingent-name {
        min-height:1.4em;
        color:#fbbf24 !important;
        font-size:clamp(.78rem,1.35vw,1.08rem) !important;
        font-weight:900 !important;
        letter-spacing:.035em;
        margin-bottom:10px !important;
    }

    .randori-score-box {
        position:relative;
        overflow:hidden;
        border-radius:20px !important;
        padding:10px 14px 12px !important;
        background:rgba(2,6,23,.72) !important;
        border:1px solid rgba(148,163,184,.15) !important;
        box-shadow:inset 0 1px 0 rgba(255,255,255,.025);
    }
    .randori-score-caption {
        color:#64748b !important;
        font-size:.61rem !important;
        font-weight:950 !important;
        letter-spacing:.17em;
        text-transform:uppercase;
        margin-bottom:0;
    }
    #randori_skor_merah, #randori_skor_putih {
        font-size:clamp(5.3rem,13vh,9.2rem) !important;
        line-height:.92;
        font-weight:1000 !important;
        letter-spacing:-.065em;
        font-variant-numeric:tabular-nums;
        margin-top:3px;
    }
    #randori_skor_merah { text-shadow:0 7px 30px rgba(239,68,68,.22); }
    #randori_skor_putih { text-shadow:0 7px 30px rgba(255,255,255,.12); }

    .randori-center-stage {
        min-height: 300px;
        display:flex;
        flex-direction:column;
        align-items:center;
        justify-content:center;
        gap:12px;
    }
    .randori-vs-badge {
        width:78px;
        height:78px;
        display:grid;
        place-items:center;
        border-radius:24px;
        color:#f8fafc;
        font-size:1.15rem;
        font-weight:1000;
        letter-spacing:.08em;
        background:linear-gradient(145deg,#1e293b,#0f172a);
        border:1px solid rgba(148,163,184,.24);
        box-shadow:0 14px 32px rgba(0,0,0,.36), inset 0 1px 0 rgba(255,255,255,.05);
    }
    .randori-live-status {
        max-width:150px;
        padding:8px 10px;
        border-radius:12px;
        color:#94a3b8;
        font-size:.60rem;
        font-weight:950;
        line-height:1.25;
        letter-spacing:.12em;
        text-transform:uppercase;
        background:rgba(15,23,42,.68);
        border:1px solid rgba(148,163,184,.13);
    }
    .randori-live-status strong { display:block; color:#34d399; font-size:.64rem; margin-bottom:2px; }
    .randori-live-dot {
        display:inline-block;
        width:7px;
        height:7px;
        margin-right:5px;
        border-radius:50%;
        background:#10b981;
        box-shadow:0 0 0 4px rgba(16,185,129,.10);
        vertical-align:1px;
    }

    /* SCORE REVEAL Embu: V5 tetap menjadi sumber layout, hanya dipoles. */
    #layar_aktif.score-final-visible {
        animation:broadcastScoreReveal .38s cubic-bezier(.2,.75,.25,1) both;
    }
    #layar_aktif.score-final-visible #wrapper_penilaian .panel-skor-container {
        background:
            radial-gradient(circle at 50% 0%, rgba(59,130,246,.09), transparent 30%),
            linear-gradient(180deg, rgba(17,27,43,.98), rgba(8,15,27,.98));
        border-color:rgba(96,165,250,.22);
        box-shadow:0 22px 50px rgba(0,0,0,.40), inset 0 1px 0 rgba(255,255,255,.04);
    }
    #layar_aktif.score-final-visible .juri-card {
        background:linear-gradient(180deg,rgba(7,13,24,.96),rgba(13,21,34,.96));
        border-color:rgba(148,163,184,.16);
        box-shadow:inset 0 1px 0 rgba(255,255,255,.025);
    }
    #layar_aktif.score-final-visible .total-box {
        background:linear-gradient(135deg,rgba(15,23,42,.98),rgba(7,13,24,.98));
        border-color:rgba(251,191,36,.28);
        box-shadow:inset 0 1px 0 rgba(255,255,255,.03), 0 10px 24px rgba(0,0,0,.24);
    }

    /* WINNER — tetap statis setelah reveal; animasi hanya saat layar masuk. */
    #layar_pemenang {
        width:min(96vw,1440px);
        max-width:1440px;
        margin-top:clamp(12px,2vh,24px) !important;
        animation:broadcastWinnerReveal .48s cubic-bezier(.2,.75,.25,1) both;
    }
    .winner-display-container {
        position:relative;
        overflow:hidden;
        padding:clamp(20px,3vh,34px);
        border:1px solid rgba(251,191,36,.38);
        background:
            radial-gradient(circle at 50% 0%, rgba(251,191,36,.13), transparent 30%),
            linear-gradient(180deg,rgba(15,23,42,.98),rgba(2,6,23,.99));
        box-shadow:0 28px 70px rgba(0,0,0,.52), 0 0 45px rgba(251,191,36,.08), inset 0 1px 0 rgba(255,255,255,.05);
    }
    .winner-display-container::after {
        content:'';
        position:absolute;
        width:46%;
        height:220%;
        top:-65%;
        left:-55%;
        transform:rotate(18deg);
        background:linear-gradient(90deg,transparent,rgba(255,255,255,.08),transparent);
        animation:winnerLightSweep 1.05s ease-out .12s 1 both;
        pointer-events:none;
    }
    .trophy-badge {
        font-size:clamp(2.7rem,6vh,4.4rem);
        margin-bottom:4px;
        animation:none;
        filter:drop-shadow(0 8px 22px rgba(251,191,36,.25));
    }
    .winner-kicker {
        color:#fde68a !important;
        font-size:clamp(.72rem,1.35vw,1rem) !important;
        font-weight:950 !important;
        letter-spacing:.18em;
    }
    #judul_pengumuman_pemenang {
        font-size:clamp(1.6rem,3.5vw,3.1rem) !important;
        font-weight:1000 !important;
        letter-spacing:.01em;
        margin-bottom:clamp(12px,2vh,24px) !important;
        text-shadow:0 5px 24px rgba(0,0,0,.48);
    }
    #layar_pemenang .winner-card-box {
        background:linear-gradient(180deg,rgba(8,15,27,.98),rgba(3,7,18,.98));
        border-color:rgba(148,163,184,.16);
        box-shadow:inset 0 1px 0 rgba(255,255,255,.025), 0 12px 28px rgba(0,0,0,.28);
    }
    #layar_pemenang .winner-active-merah { transform:none; border-color:#ef4444 !important; box-shadow:0 0 34px rgba(239,68,68,.22), inset 0 1px 0 rgba(255,255,255,.04); }
    #layar_pemenang .winner-active-putih { transform:none; border-color:#f8fafc !important; box-shadow:0 0 34px rgba(255,255,255,.13), inset 0 1px 0 rgba(255,255,255,.04); }
    .badge-winner-tag {
        padding:6px 18px;
        font-size:.86rem;
        letter-spacing:.10em;
        box-shadow:0 8px 20px rgba(251,191,36,.15);
    }

    /* =========================================================
       WINNER REVEAL V1 — BROADCAST LITE
       - hanya presentasi browser/CSS; tidak menambah API/query/polling;
       - winner dibuat dominan, lawan menjadi sekunder;
       - Embu single/Tandoku tidak memakai istilah pemenang Pita Merah.
       ========================================================= */
    #layar_pemenang .winner-topline {
        display:flex; align-items:center; justify-content:center; gap:14px;
        margin-bottom:clamp(10px,1.6vh,18px);
    }
    #layar_pemenang .winner-topline .trophy-badge { margin:0; flex:0 0 auto; }
    #layar_pemenang .winner-title-stack { min-width:0; text-align:left; }
    #layar_pemenang .winner-title-stack #judul_pengumuman_pemenang { margin:2px 0 0 !important; }

    /* EMBU TIE-BREAK DECISION V1 — alasan keputusan hanya muncul jika Total Akhir sama. */
    #winner_tiebreak_reason {
        display:none;
        width:min(96%, 1120px);
        margin:0 auto clamp(12px,1.8vh,20px);
        padding:clamp(10px,1.45vh,14px) clamp(14px,1.4vw,20px);
        border:1px solid rgba(251,191,36,.30);
        border-radius:14px;
        background:linear-gradient(180deg,rgba(120,53,15,.18),rgba(15,23,42,.72));
        box-shadow:inset 0 1px 0 rgba(255,255,255,.035);
        text-align:center;
    }
    #winner_tiebreak_reason.is-visible { display:block; }
    .winner-tiebreak-kicker {
        color:#fbbf24;
        font-size:clamp(.66rem,1.15vw,.88rem);
        font-weight:1000;
        letter-spacing:.17em;
        text-transform:uppercase;
        margin-bottom:4px;
    }
    .winner-tiebreak-text {
        color:#e2e8f0;
        font-size:clamp(.82rem,1.35vw,1.06rem);
        font-weight:850;
        line-height:1.35;
    }
    .winner-tiebreak-metric {
        margin-top:5px;
        color:#fde68a;
        font-size:clamp(.88rem,1.55vw,1.18rem);
        font-weight:1000;
        letter-spacing:.035em;
    }
    #layar_pemenang .winner-versus-row {
        display:flex; flex-wrap:nowrap; align-items:center; justify-content:center;
        gap:clamp(10px,1.2vw,20px); margin:0;
    }
    #layar_pemenang .winner-side-col {
        flex:1 1 0; max-width:none; padding:0; transition:opacity .28s ease, transform .28s ease;
    }
    #layar_pemenang .winner-vs-col {
        flex:0 0 clamp(58px,6vw,88px); max-width:88px; padding:0;
    }
    #layar_pemenang .winner-vs-badge {
        width:clamp(48px,5.4vw,72px); height:clamp(48px,5.4vw,72px);
        display:flex; align-items:center; justify-content:center; margin:auto;
        border-radius:999px; border:1px solid rgba(148,163,184,.20);
        background:linear-gradient(180deg,rgba(30,41,59,.96),rgba(8,15,27,.98));
        color:#cbd5e1; font-size:clamp(.9rem,1.5vw,1.18rem); font-weight:1000;
        box-shadow:0 10px 24px rgba(0,0,0,.28);
    }
    #layar_pemenang .winner-side-col.is-winner { flex:1.65 1 0; }
    #layar_pemenang .winner-side-col.is-loser { flex:.78 1 0; opacity:.64; transform:scale(.96); }
    #layar_pemenang .winner-side-col.is-winner .winner-card-box {
        min-height:clamp(330px,47vh,500px); padding:clamp(22px,3vh,34px) clamp(18px,2.3vw,34px);
        display:flex; flex-direction:column; align-items:center; justify-content:center;
        background:
            radial-gradient(circle at 50% 0%,rgba(251,191,36,.10),transparent 34%),
            linear-gradient(180deg,rgba(10,18,32,.99),rgba(3,7,18,.99));
    }
    #layar_pemenang .winner-side-col.is-loser .winner-card-box {
        min-height:clamp(250px,36vh,380px); padding:clamp(15px,2vh,23px);
    }
    #layar_pemenang .winner-side-label {
        font-size:clamp(.68rem,1.1vw,.92rem); font-weight:950; letter-spacing:.16em; text-transform:uppercase;
    }
    #layar_pemenang .winner-primary-name {
        margin-top:7px; margin-bottom:4px !important;
        font-size:clamp(1.25rem,2.7vw,2.45rem); font-weight:1000 !important; line-height:1.03;
        text-shadow:0 4px 16px rgba(0,0,0,.42);
    }
    #layar_pemenang .is-winner .winner-primary-name { font-size:clamp(1.75rem,4vw,3.7rem); }
    #layar_pemenang .winner-secondary-name {
        min-height:1.2em; font-size:clamp(.9rem,1.6vw,1.35rem) !important; font-weight:850 !important;
        color:#fbbf24; margin-bottom:clamp(10px,1.5vh,18px) !important;
    }
    #layar_pemenang .is-loser .winner-secondary-name { color:#94a3b8; }
    #layar_pemenang .winner-score-box {
        width:min(100%,520px); padding:clamp(12px,1.8vh,20px);
        border-radius:18px; border:1px solid rgba(148,163,184,.18);
        background:linear-gradient(180deg,rgba(15,23,42,.92),rgba(6,11,20,.96));
        box-shadow:inset 0 1px 0 rgba(255,255,255,.025);
    }
    #layar_pemenang .is-winner .winner-score-box { border-color:rgba(251,191,36,.28); }
    #layar_pemenang .winner-score-label {
        font-size:clamp(.66rem,1.05vw,.88rem); color:#94a3b8; font-weight:900; letter-spacing:.10em; text-transform:uppercase;
    }
    #layar_pemenang .winner-score-value {
        margin-top:3px; font-size:clamp(2.2rem,5.1vw,4.8rem) !important; font-weight:1000 !important; line-height:.95;
    }
    #layar_pemenang .is-winner .winner-score-value { font-size:clamp(3rem,7.2vw,6.7rem) !important; }
    #layar_pemenang .winner-media-lite {
        min-height:0; display:flex; align-items:center; justify-content:center; gap:9px; margin:0 auto 9px;
    }
    #layar_pemenang .winner-media-lite:empty { display:none; }
    #layar_pemenang .winner-media-lite img {
        width:clamp(62px,7vw,98px); height:clamp(80px,9.2vw,128px); object-fit:cover; object-position:center top;
        border-radius:14px; border:2px solid rgba(255,255,255,.16); background:#111827;
        box-shadow:0 10px 22px rgba(0,0,0,.34);
    }
    #layar_pemenang .is-winner .winner-media-lite img {
        width:clamp(82px,9vw,126px); height:clamp(108px,12vw,166px);
    }
    #layar_pemenang .winner-media-lite img.winner-logo-lite { object-fit:contain; padding:8px; background:rgba(8,15,27,.95); }
    #layar_pemenang .badge-result-tag {
        display:inline-block; margin-bottom:9px; padding:6px 18px; border-radius:999px;
        background:rgba(16,185,129,.14); border:1px solid rgba(16,185,129,.36); color:#6ee7b7;
        font-weight:950; font-size:.78rem; letter-spacing:.10em;
    }

    /* Embu single/Tandoku: satu kartu hasil resmi di tengah, tanpa VS/lawan. */
    #layar_pemenang.winner-mode-single .winner-versus-row { justify-content:center; }
    #layar_pemenang.winner-mode-single #winner_merah_col { flex:0 1 min(860px,92vw); max-width:860px; transform:none; opacity:1; }
    #layar_pemenang.winner-mode-single #winner_putih_col,
    #layar_pemenang.winner-mode-single #winner_vs { display:none !important; }
    #layar_pemenang.winner-mode-single #box_pemenang_merah {
        min-height:clamp(330px,48vh,500px); border-color:rgba(16,185,129,.40) !important;
        box-shadow:0 0 38px rgba(16,185,129,.10), inset 0 1px 0 rgba(255,255,255,.04);
    }
    #layar_pemenang.winner-mode-single .winner-primary-name { font-size:clamp(1.8rem,4.2vw,3.8rem); }
    #layar_pemenang.winner-mode-single .winner-score-value { color:#fbbf24 !important; font-size:clamp(3.4rem,8vw,7rem) !important; }

    /* DRAW: kedua sisi kembali seimbang. */
    #layar_pemenang.winner-mode-draw .winner-side-col { flex:1 1 0; opacity:1; transform:none; }
    #layar_pemenang.winner-mode-draw .winner-card-box { min-height:clamp(280px,40vh,420px); }

    @media (max-width:768px) {
        #layar_pemenang .winner-topline { gap:9px; }
        #layar_pemenang .winner-versus-row { flex-wrap:wrap; gap:9px; }
        #layar_pemenang .winner-side-col,
        #layar_pemenang .winner-side-col.is-winner,
        #layar_pemenang .winner-side-col.is-loser { flex:1 1 100%; max-width:100%; transform:none; }
        #layar_pemenang .winner-vs-col { flex:0 0 100%; max-width:100%; }
        #layar_pemenang .winner-vs-badge { width:auto; height:auto; padding:5px 14px; }
        #layar_pemenang .winner-side-col.is-winner .winner-card-box,
        #layar_pemenang .winner-side-col.is-loser .winner-card-box { min-height:auto; }
        #layar_pemenang .winner-side-col.is-loser { opacity:.72; }
    }

    /* Status koneksi tetap ada untuk teknisi, dibuat sangat tidak mengganggu audiens. */
    .api-status { opacity:.58; font-size:.68rem; }

    @keyframes broadcastSceneIn {
        from { opacity:0; transform:translateY(10px) scale(.995); }
        to   { opacity:1; transform:translateY(0) scale(1); }
    }
    @keyframes broadcastScoreReveal {
        from { opacity:.35; transform:translateY(8px); }
        to   { opacity:1; transform:translateY(0); }
    }
    @keyframes broadcastWinnerReveal {
        from { opacity:0; transform:translateY(12px) scale(.985); }
        to   { opacity:1; transform:translateY(0) scale(1); }
    }
    @keyframes winnerLightSweep {
        from { left:-55%; opacity:0; }
        30%  { opacity:1; }
        to   { left:120%; opacity:0; }
    }

    @media (max-width: 992px) {
        .tv-header { padding:8px 12px; }
        .broadcast-court-pill { min-height:42px; padding:5px 9px 5px 6px; border-radius:11px; }
        .broadcast-court-code { width:31px; height:31px; font-size:.9rem; }
        .broadcast-court-meta small { display:none; }
        .broadcast-court-meta strong { font-size:.72rem; }
        #layar_randori > .row { min-height:calc(100dvh - 125px); }
        .randori-side-card { min-height:520px; padding:14px !important; }
        .randori-media-wrap { min-height:165px; }
        #layar_randori .identity-stage { min-height:160px; }
        #layar_randori .identity-athletes.layout-single .identity-athlete { width:105px; height:136px; }
        .randori-vs-badge { width:60px; height:60px; border-radius:18px; }
        .randori-live-status { font-size:.52rem; padding:6px 7px; }
    }

    @media (max-width: 768px) {
        .broadcast-header-kicker { display:none; }
        #tv_kategori { font-size:.95rem; }
        .badge-live { padding:5px 8px; font-size:.64rem !important; }
        #layar_randori { width:100%; padding:0 8px; }
        #layar_randori > .row { min-height:0; }
        .randori-side-card { min-height:auto; padding:12px !important; }
        .randori-media-wrap { min-height:128px; }
        #layar_randori .identity-stage { min-height:126px; padding:9px; }
        #layar_randori .identity-logo-corner { width:38px; height:38px; }
        #layar_randori .identity-athletes.layout-single .identity-athlete { width:78px; height:102px; }
        .randori-center-stage { min-height:auto; flex-direction:row; margin:4px 0; }
        .randori-vs-badge { width:48px; height:48px; border-radius:15px; font-size:.85rem; }
        .randori-live-status { max-width:none; }
        #randori_skor_merah, #randori_skor_putih { font-size:clamp(4rem,18vw,6rem) !important; }
        .standby-screen { min-height:calc(100dvh - 70px); }
    }

    @media (prefers-reduced-motion: reduce) {
        #layar_aktif:not(.score-final-visible),
        #layar_randori,
        #layar_aktif.score-final-visible,
        #layar_pemenang,
        .standby-screen.standby-after-winner,
        .winner-display-container::after {
            animation:none !important;
        }
    }

    @keyframes pulse-animation { 0% { opacity: 1; } 50% { opacity: 0.5; } 100% { opacity: 1; } }
    @keyframes bounce { 0%, 100% { transform: translateY(0); } 50% { transform: translateY(-12px); } }
    @keyframes zoomIn { from { opacity: 0; transform: scale(0.9); } to { opacity: 1; transform: scale(1); } }

    /* =========================================================
       V6 RESPONSIVE FIT — setara visual zoom browser ~90%
       TANPA memakai CSS zoom/transform global.
       Tujuan: seluruh layar TV muat 1 viewport tanpa terpotong.
       ========================================================= */

    :root {
        --tv-fit: 0.90;
    }

    /* Desktop / TV besar */
    @media (min-width: 1200px) {
        .tv-header {
            padding: 10px 22px;
        }

        #main_display {
            padding-bottom: 4px !important;
        }

        .foto-container {
            margin-top: 1vh;
            min-height: 220px;
            gap: 14px;
        }

        .identity-stage {
            width: min(100%, 370px);
            min-height: 295px;
            padding: 20px 16px 15px;
        }

        .identity-stage-large {
            width: min(100%, 450px);
            min-height: 365px;
            padding: 22px 18px 18px;
        }

        .identity-athletes.layout-single .identity-athlete {
            width: 210px;
            height: 275px;
        }

        .identity-athletes.layout-single .identity-athlete-large {
            width: 255px;
            height: 330px;
        }

        .identity-athletes.layout-pair .identity-athlete {
            width: 140px;
            height: 185px;
        }

        .identity-athletes.layout-pair .identity-athlete-large {
            width: 170px;
            height: 225px;
        }

        .identity-athletes.layout-team .identity-athlete {
            width: 90px;
            height: 118px;
        }

        .identity-athletes.layout-team .identity-athlete-large {
            width: 160px;
            height: 205px;
        }

        .nama-atlet {
            font-size: 2.15rem;
            margin-top: 6px;
        }

        .nama-kontingen {
            font-size: 1.5rem;
            margin-top: 2px;
        }

        .pita-badge {
            font-size: 1.05rem;
            padding: 6px 30px;
            margin-top: 8px;
        }

        .panel-skor-container {
            margin-top: 10px;
            padding: 14px;
        }

        .juri-card {
            padding: 9px 6px;
        }

        .subtotal-val {
            font-size: 1.55rem;
        }

        .winner-display-container {
            margin-top: 10px;
            padding: 20px;
        }

        .winner-card-box {
            padding: 18px 12px;
        }

        .trophy-badge {
            font-size: 3.6rem;
            margin-bottom: 4px;
        }
    }

    /* Mode nilai disahkan: selalu paksa muat satu viewport */
    #layar_aktif.score-final-visible {
        height: calc(100dvh - 74px);
        max-height: calc(100dvh - 74px);
        min-height: 0;
        overflow: hidden !important;
        padding: 2px 8px 5px;
    }

    #layar_aktif.score-final-visible .foto-container {
        height: clamp(105px, 15vh, 145px);
        margin: 1px auto 2px !important;
        gap: 6px;
    }

    #layar_aktif.score-final-visible .identity-stage,
    #layar_aktif.score-final-visible .identity-stage-large,
    #layar_aktif.score-final-visible .identity-media.tipe-beregu .identity-stage,
    #layar_aktif.score-final-visible .identity-media.tipe-beregu .identity-stage-large {
        width: min(97%, 1240px);
        padding: 5px 56px 5px 62px;
        border-radius: 14px;
    }

    #layar_aktif.score-final-visible .identity-athletes.layout-single .identity-athlete,
    #layar_aktif.score-final-visible .identity-athletes.layout-single .identity-athlete-large {
        width: clamp(74px, 9.3vh, 98px);
        height: clamp(94px, 11.8vh, 124px);
    }

    #layar_aktif.score-final-visible .identity-athletes.layout-pair .identity-athlete,
    #layar_aktif.score-final-visible .identity-athletes.layout-pair .identity-athlete-large {
        width: clamp(64px, 8.1vh, 86px);
        height: clamp(82px, 10.5vh, 110px);
    }

    #layar_aktif.score-final-visible .identity-athletes.layout-team .identity-athlete,
    #layar_aktif.score-final-visible .identity-athletes.layout-team .identity-athlete-large {
        width: clamp(48px, 6.6vh, 66px);
        height: clamp(62px, 8.3vh, 86px);
    }

    #layar_aktif.score-final-visible .identity-logo-corner,
    #layar_aktif.score-final-visible .identity-stage-large .identity-logo-corner {
        width: clamp(38px, 4.8vh, 50px);
        height: clamp(38px, 4.8vh, 50px);
        left: 8px;
    }

    #layar_aktif.score-final-visible .pita-badge {
        padding: 3px 20px;
        font-size: clamp(.68rem, 1.35vh, .9rem);
    }

    #layar_aktif.score-final-visible .nama-atlet {
        font-size: clamp(.82rem, 1.75vh, 1.15rem);
    }

    #layar_aktif.score-final-visible .nama-kontingen {
        font-size: clamp(.64rem, 1.22vh, .86rem);
    }

    #layar_aktif.score-final-visible #wrapper_penilaian {
        margin-top: 3px !important;
        width: min(97%, 1450px);
    }

    #layar_aktif.score-final-visible #wrapper_penilaian .panel-skor-container {
        padding: clamp(7px, 1vh, 12px);
        border-radius: 15px;
    }

    #layar_aktif.score-final-visible #row_juri_scores {
        gap: clamp(5px, .65vw, 10px) !important;
        margin-bottom: clamp(5px, .7vh, 8px) !important;
    }

    #layar_aktif.score-final-visible .juri-card {
        padding: clamp(5px, .7vh, 8px) 4px;
    }

    #layar_aktif.score-final-visible .juri-title {
        font-size: clamp(.56rem, 1.05vh, .72rem);
        margin-bottom: 4px;
    }

    #layar_aktif.score-final-visible .subtotal-val {
        font-size: clamp(1.05rem, 2.3vh, 1.55rem);
    }

    #layar_aktif.score-final-visible .total-box {
        padding: clamp(7px, 1vh, 11px);
    }

    /* Layar rendah seperti laptop 1366x768 / TV dengan browser bar */
    @media (max-height: 820px) and (min-width: 769px) {
        .tv-header {
            padding-top: 6px;
            padding-bottom: 6px;
        }

        #layar_aktif.score-final-visible {
            height: calc(100dvh - 62px);
            max-height: calc(100dvh - 62px);
        }

        #layar_aktif.score-final-visible .foto-container {
            height: clamp(88px, 13vh, 118px);
        }

        #layar_aktif.score-final-visible .identity-athletes.layout-team .identity-athlete,
        #layar_aktif.score-final-visible .identity-athletes.layout-team .identity-athlete-large {
            width: clamp(42px, 5.7vh, 58px);
            height: clamp(54px, 7.3vh, 74px);
        }

        #layar_aktif.score-final-visible #wrapper_penilaian .panel-skor-container {
            padding: 6px 9px;
        }

        #layar_aktif.score-final-visible .subtotal-val {
            font-size: clamp(.95rem, 2vh, 1.3rem);
        }
    }

    /* Mobile/tablet: biarkan scroll vertikal daripada memotong konten */
    @media (max-width: 768px) {
        html, body {
            height: auto;
            max-height: none;
            min-height: 100%;
            overflow-x: hidden;
            overflow-y: auto;
        }

        #main_display {
            overflow-y: visible !important;
            padding-bottom: 24px !important;
        }

        #layar_aktif.score-final-visible {
            height: auto;
            max-height: none;
            min-height: 0;
            overflow: visible !important;
        }

        #layar_aktif.score-final-visible #wrapper_penilaian {
            min-height: 0;
        }
    }


    /* =========================================================
       V10.8 - SCORE FOCUS: kotak 5 nilai wasit diperkecil,
       TOTAL AKHIR dan angka atas diperbesar lagi.
       Diletakkan paling akhir agar override seluruh aturan lama.
       ========================================================= */
    #layar_aktif.score-final-visible #wrapper_penilaian .panel-skor-container{
        padding: clamp(6px, .85vh, 10px) !important;
    }

    #layar_aktif.score-final-visible #title_sudut_skor{
        font-size: clamp(1.05rem, 2.25vh, 1.55rem) !important;
        margin-bottom: 4px !important;
    }

    #layar_aktif.score-final-visible .score-summary-box{
        padding: clamp(12px, 1.7vh, 18px) clamp(14px, 1.5vw, 24px) !important;
    }

    #layar_aktif.score-final-visible .score-final-label{
        font-size: clamp(.9rem, 1.55vh, 1.15rem) !important;
        letter-spacing: .22em !important;
    }

    #layar_aktif.score-final-visible .score-final-used-pair{
        font-size: clamp(5.6rem, 12.4vh, 9rem) !important;
        line-height: .88 !important;
        margin-top: 6px !important;
        margin-bottom: 4px !important;
    }

    #layar_aktif.score-final-visible .score-active-summary-label{
        font-size: clamp(.72rem, 1.1vh, .9rem) !important;
    }

    #layar_aktif.score-final-visible .score-active-summary-value{
        font-size: clamp(1.5rem, 3.2vh, 2.4rem) !important;
    }

    #layar_aktif.score-final-visible .score-meta-label{
        font-size: clamp(.76rem, 1.15vh, .96rem) !important;
    }

    #layar_aktif.score-final-visible .score-meta-value{
        font-size: clamp(1.55rem, 2.9vh, 2.3rem) !important;
    }

    #layar_aktif.score-final-visible #row_juri_scores{
        gap: clamp(4px, .45vw, 8px) !important;
        margin-bottom: clamp(4px, .55vh, 7px) !important;
    }

    #layar_aktif.score-final-visible .juri-card{
        min-height: clamp(86px, 11.5vh, 118px) !important;
        padding: clamp(4px, .55vh, 7px) 3px !important;
        border-radius: 11px !important;
    }

    #layar_aktif.score-final-visible .juri-title{
        font-size: clamp(.52rem, .95vh, .7rem) !important;
        margin-bottom: 2px !important;
    }

    #layar_aktif.score-final-visible .juri-card .small{
        font-size: clamp(.56rem, .95vh, .78rem) !important;
        margin-bottom: 1px !important;
        line-height: 1.05 !important;
    }

    #layar_aktif.score-final-visible .subtotal-val{
        font-size: clamp(.98rem, 2vh, 1.45rem) !important;
        line-height: .95 !important;
        margin-top: 0 !important;
    }

    /* layar menengah/laptop */
    @media (max-height: 900px){
        #layar_aktif.score-final-visible .score-final-used-pair{
            font-size: clamp(5rem, 11.6vh, 8rem) !important;
        }
        #layar_aktif.score-final-visible .juri-card{
            min-height: clamp(80px, 10.8vh, 108px) !important;
        }
    }

    /* layar lebih pendek */
    @media (max-height: 768px){
        #layar_aktif.score-final-visible .score-summary-box{
            padding: 10px 12px 11px !important;
        }
        #layar_aktif.score-final-visible .score-final-used-pair{
            font-size: clamp(4.4rem, 10.3vh, 6.8rem) !important;
        }
        #layar_aktif.score-final-visible .score-active-summary-value{
            font-size: clamp(1.2rem, 2.7vh, 1.8rem) !important;
        }
        #layar_aktif.score-final-visible .juri-card{
            min-height: 74px !important;
            padding: 4px 3px !important;
        }
        #layar_aktif.score-final-visible .juri-title{
            font-size: .5rem !important;
        }
        #layar_aktif.score-final-visible .juri-card .small{
            font-size: .54rem !important;
        }
        #layar_aktif.score-final-visible .subtotal-val{
            font-size: 1rem !important;
        }
    }


    /* =========================================================
       V10.9 — ULTRA COMPACT 5 JURI + HUGE TOTAL AKHIR
       ---------------------------------------------------------
       Tujuan:
       - 5 kotak juri benar-benar hug-content / mepet ke angka.
       - tidak ada stretch vertikal dan tidak ada min-height.
       - ruang kosong dialihkan ke TOTAL AKHIR.
       ========================================================= */

    /* Panel nilai sekarang memberi ruang maksimum ke ringkasan utama. */
    #layar_aktif.score-final-visible #wrapper_penilaian .panel-skor-container{
        justify-content: flex-start !important;
    }

    /* Ringkasan TOTAL AKHIR mengambil ruang utama yang tersedia. */
    #layar_aktif.score-final-visible .score-summary-box{
        flex: 1 1 auto !important;
        min-height: 0 !important;
        display: flex !important;
        flex-direction: column !important;
        justify-content: center !important;
        padding: clamp(12px, 1.5vh, 18px) clamp(14px, 1.4vw, 22px) !important;
        margin-bottom: clamp(4px, .55vh, 7px) !important;
    }

    #layar_aktif.score-final-visible .score-final-label{
        font-size: clamp(1rem, 1.8vh, 1.3rem) !important;
        letter-spacing: .24em !important;
        margin-bottom: 3px !important;
    }

    /* TOTAL AKHIR = fokus visual paling besar. */
    #layar_aktif.score-final-visible .score-final-used-pair{
        font-size: clamp(6.8rem, 15vh, 11rem) !important;
        line-height: .82 !important;
        margin: 7px 0 8px !important;
        letter-spacing: -.055em !important;
        text-shadow: 0 5px 34px rgba(251,191,36,.48) !important;
    }

    /* Ringkasan K/T tetap terbaca tetapi sekunder. */
    #layar_aktif.score-final-visible .score-active-summary{
        margin-top: 7px !important;
        padding-top: 7px !important;
    }
    #layar_aktif.score-final-visible .score-active-summary-label{
        font-size: clamp(.68rem, 1.05vh, .86rem) !important;
    }
    #layar_aktif.score-final-visible .score-active-summary-value{
        font-size: clamp(1.45rem, 3vh, 2.25rem) !important;
        margin-top: 3px !important;
    }
    #layar_aktif.score-final-visible .score-meta-row{
        margin-top: 7px !important;
        padding-top: 6px !important;
        gap: 20px !important;
    }

    /* ---------------------------------------------------------
       5 JURI: jangan pernah stretch mengikuti tinggi panel.
       --------------------------------------------------------- */
    #layar_aktif.score-final-visible #row_juri_scores{
        flex: 0 0 auto !important;
        min-height: 0 !important;
        height: auto !important;
        align-items: start !important;
        align-content: start !important;
        gap: clamp(3px, .36vw, 6px) !important;
        margin: 0 !important;
    }

    #layar_aktif.score-final-visible #row_juri_scores > .col{
        height: auto !important;
        min-height: 0 !important;
        display: block !important;
        align-self: start !important;
    }

    #layar_aktif.score-final-visible .juri-card{
        width: 100% !important;
        height: auto !important;
        min-height: 0 !important;
        padding: 3px 3px 2px !important;
        border-radius: 8px !important;
        border-width: 1px !important;
        display: block !important;
        line-height: 1 !important;
    }

    #layar_aktif.score-final-visible .juri-title{
        font-size: clamp(.47rem, .78vh, .60rem) !important;
        line-height: 1 !important;
        margin: 0 0 1px !important;
        letter-spacing: .035em !important;
    }

    #layar_aktif.score-final-visible .juri-kt-grid{
        grid-template-columns: 1fr 1fr !important;
        gap: 3px !important;
        margin-top: 1px !important;
    }

    #layar_aktif.score-final-visible .juri-kt-grid > div{
        padding: 2px 3px 2px !important;
        border-radius: 6px !important;
    }

    #layar_aktif.score-final-visible .juri-kt-label{
        font-size: clamp(.42rem, .68vh, .53rem) !important;
        line-height: 1 !important;
        letter-spacing: .04em !important;
    }

    #layar_aktif.score-final-visible .juri-kt-value{
        font-size: clamp(.98rem, 2.05vh, 1.42rem) !important;
        line-height: .92 !important;
        margin-top: 1px !important;
    }

    #layar_aktif.score-final-visible .juri-subtotal-small{
        margin-top: 2px !important;
        margin-bottom: 0 !important;
        font-size: clamp(.43rem, .70vh, .56rem) !important;
        line-height: 1 !important;
    }

    /* Rules lama subtotal tidak boleh membesarkan kartu lagi. */
    #layar_aktif.score-final-visible .subtotal-val{
        font-size: clamp(.95rem, 1.8vh, 1.28rem) !important;
        line-height: .92 !important;
        margin: 0 !important;
    }

    /* Laptop / browser bar: tetap sangat besar tetapi muat satu viewport. */
    @media (max-height: 900px){
        #layar_aktif.score-final-visible .score-final-used-pair{
            font-size: clamp(6rem, 14.2vh, 9.5rem) !important;
        }
        #layar_aktif.score-final-visible .juri-card{
            padding: 2px 3px 2px !important;
        }
    }

    @media (max-height: 768px){
        #layar_aktif.score-final-visible .score-summary-box{
            padding: 8px 10px !important;
        }
        #layar_aktif.score-final-visible .score-final-used-pair{
            font-size: clamp(5rem, 12.5vh, 7.6rem) !important;
            margin-top: 4px !important;
            margin-bottom: 5px !important;
        }
        #layar_aktif.score-final-visible .juri-card{
            padding: 2px !important;
        }
        #layar_aktif.score-final-visible .juri-title{
            font-size: .44rem !important;
        }
        #layar_aktif.score-final-visible .juri-kt-grid{
            gap: 2px !important;
        }
        #layar_aktif.score-final-visible .juri-kt-grid > div{
            padding: 1px 2px !important;
        }
        #layar_aktif.score-final-visible .juri-kt-value{
            font-size: .92rem !important;
        }
        #layar_aktif.score-final-visible .juri-subtotal-small{
            font-size: .40rem !important;
            margin-top: 1px !important;
        }
    }


    /* =========================================================
       V10.10 — FIX UKURAN ANGKA TOTAL AKHIR
       ---------------------------------------------------------
       #val_total_akhir punya font-size !important dari CSS lama.
       Karena itu ukuran parent V10.9 tidak diwarisi.
       Override LANGSUNG ID ini di posisi CSS paling akhir.
       ========================================================= */

    #layar_aktif.score-final-visible .score-summary-box #val_total_akhir{
        display: inline-block !important;
        font-size: clamp(8rem, 18vh, 13rem) !important;
        line-height: .80 !important;
        font-weight: 1000 !important;
        letter-spacing: -.065em !important;
        color: #fbbf24 !important;
        text-shadow:
            0 6px 38px rgba(251,191,36,.50),
            0 0 3px rgba(255,255,255,.20) !important;
        -webkit-text-stroke: .45px rgba(255,255,255,.18) !important;
        margin: 8px 0 12px !important;
    }

    /* label TOTAL AKHIR ikut sedikit diperbesar agar proporsional */
    #layar_aktif.score-final-visible .score-summary-box .score-final-label{
        font-size: clamp(1.15rem, 2.2vh, 1.55rem) !important;
        letter-spacing: .26em !important;
        margin-bottom: 5px !important;
    }

    /* viewport laptop/TV dengan browser bar */
    @media (max-height: 900px){
        #layar_aktif.score-final-visible .score-summary-box #val_total_akhir{
            font-size: clamp(7rem, 16.2vh, 11rem) !important;
            margin: 5px 0 8px !important;
        }
    }

    @media (max-height: 800px){
        #layar_aktif.score-final-visible .score-summary-box #val_total_akhir{
            font-size: clamp(6.1rem, 14.8vh, 9.2rem) !important;
            margin: 4px 0 7px !important;
        }
    }

    @media (max-height: 700px){
        #layar_aktif.score-final-visible .score-summary-box #val_total_akhir{
            font-size: clamp(5.2rem, 13.4vh, 7.8rem) !important;
            line-height: .82 !important;
        }
    }


    /* =========================================================
       V10.11 — EXTRA HUGE TOTAL AKHIR
       Fokus utama: angka TOTAL AKHIR di kotak atas.
       ========================================================= */
    #layar_aktif.score-final-visible .score-summary-box #val_total_akhir{
        font-size: clamp(10rem, 22vh, 16rem) !important;
        line-height: .76 !important;
        font-weight: 1000 !important;
        letter-spacing: -.075em !important;
        margin: 10px 0 14px !important;
        color: #fbbf24 !important;
        text-shadow:
            0 8px 42px rgba(251,191,36,.55),
            0 0 4px rgba(255,255,255,.22) !important;
        -webkit-text-stroke: .55px rgba(255,255,255,.20) !important;
    }

    #layar_aktif.score-final-visible .score-summary-box .score-final-label{
        font-size: clamp(1.25rem, 2.5vh, 1.75rem) !important;
        letter-spacing: .28em !important;
        margin-bottom: 7px !important;
    }

    /* Rincian di bawah sedikit dipadatkan agar angka utama punya ruang lebih besar */
    #layar_aktif.score-final-visible .score-active-summary{
        margin-top: 4px !important;
        padding-top: 5px !important;
    }

    #layar_aktif.score-final-visible .score-active-summary-value{
        font-size: clamp(1.35rem, 2.7vh, 2rem) !important;
    }

    #layar_aktif.score-final-visible .score-meta-row{
        margin-top: 5px !important;
        padding-top: 5px !important;
    }

    @media (max-height: 900px){
        #layar_aktif.score-final-visible .score-summary-box #val_total_akhir{
            font-size: clamp(8.8rem, 20vh, 14rem) !important;
        }
    }

    @media (max-height: 800px){
        #layar_aktif.score-final-visible .score-summary-box #val_total_akhir{
            font-size: clamp(7.6rem, 18vh, 11.5rem) !important;
            margin: 6px 0 9px !important;
        }
    }

    @media (max-height: 700px){
        #layar_aktif.score-final-visible .score-summary-box #val_total_akhir{
            font-size: clamp(6.4rem, 16vh, 9.2rem) !important;
            line-height: .78 !important;
        }
    }


    /* =========================================================
       V10.14 — IDENTITAS PESERTA SESUAI JENIS PERTANDINGAN
       ---------------------------------------------------------
       Aturan tampilan:
       - Randori        : nama atlet masing-masing sisi (existing).
       - Tandoku        : nama peserta utama + kontingen sekunder.
       - Berpasangan    : nama pasangan/peserta utama + kontingen sekunder.
       - Beregu         : hanya nama kontingen utama.
       Diletakkan paling akhir agar mengalahkan Score Focus V5
       yang sebelumnya menyembunyikan nama atlet non-Beregu.
       ========================================================= */

    /* TANDOKU / PERORANGAN / BERPASANGAN:
       nama peserta wajib tetap terlihat walaupun nilai sudah disahkan. */
    #layar_aktif.score-final-visible:not(.mode-beregu) .nama-atlet {
        display: block !important;
        margin: clamp(4px, .55vh, 7px) auto 2px !important;
        padding: 0 18px !important;
        max-width: min(94vw, 1350px) !important;
        font-size: clamp(1.55rem, 3.55vh, 2.75rem) !important;
        font-weight: 1000 !important;
        line-height: 1.03 !important;
        letter-spacing: .012em !important;
        color: #f8fafc !important;
        text-align: center !important;
        text-transform: uppercase !important;
        text-shadow: 0 3px 16px rgba(0,0,0,.72) !important;
    }

    /* Kontingen tetap boleh tampil sebagai informasi sekunder,
       tetapi tidak lagi menggantikan nama peserta. */
    #layar_aktif.score-final-visible:not(.mode-beregu) .nama-kontingen {
        display: block !important;
        margin: 1px auto clamp(5px, .65vh, 9px) !important;
        padding: 0 18px !important;
        max-width: min(92vw, 1200px) !important;
        font-size: clamp(.95rem, 1.95vh, 1.42rem) !important;
        font-weight: 900 !important;
        line-height: 1.04 !important;
        letter-spacing: .035em !important;
        color: var(--text-gold) !important;
        text-align: center !important;
        text-transform: uppercase !important;
    }

    /* BEREGU:
       #nama_atlet memang diisi nama kontingen oleh renderTVUI().
       Pertahankan satu identitas saja agar tidak duplikat. */
    #layar_aktif.score-final-visible.mode-beregu .nama-atlet {
        display: block !important;
        margin: clamp(4px, .55vh, 7px) auto clamp(5px, .65vh, 9px) !important;
        padding: 0 18px !important;
        max-width: min(94vw, 1350px) !important;
        font-size: clamp(1.8rem, 4vh, 3.15rem) !important;
        font-weight: 1000 !important;
        line-height: 1.02 !important;
        letter-spacing: .025em !important;
        color: var(--text-gold) !important;
        text-align: center !important;
        text-transform: uppercase !important;
        text-shadow: 0 3px 16px rgba(0,0,0,.72) !important;
    }

    #layar_aktif.score-final-visible.mode-beregu .nama-kontingen {
        display: none !important;
    }

    /* Laptop/TV dengan tinggi terbatas: nama tetap jelas tanpa mengambil
       ruang berlebihan dari TOTAL AKHIR. */
    @media (max-height: 800px) {
        #layar_aktif.score-final-visible:not(.mode-beregu) .nama-atlet {
            font-size: clamp(1.25rem, 3.1vh, 2.15rem) !important;
            margin-top: 2px !important;
        }
        #layar_aktif.score-final-visible:not(.mode-beregu) .nama-kontingen {
            font-size: clamp(.82rem, 1.65vh, 1.18rem) !important;
            margin-bottom: 4px !important;
        }
        #layar_aktif.score-final-visible.mode-beregu .nama-atlet {
            font-size: clamp(1.45rem, 3.45vh, 2.45rem) !important;
            margin-bottom: 4px !important;
        }
    }

    @media (max-height: 650px) {
        #layar_aktif.score-final-visible:not(.mode-beregu) .nama-atlet {
            font-size: clamp(1.05rem, 2.8vh, 1.7rem) !important;
        }
        #layar_aktif.score-final-visible:not(.mode-beregu) .nama-kontingen {
            font-size: clamp(.72rem, 1.45vh, 1rem) !important;
        }
        #layar_aktif.score-final-visible.mode-beregu .nama-atlet {
            font-size: clamp(1.2rem, 3vh, 1.9rem) !important;
        }
    }


    /* =========================================================
       V10.15 — FOTO PESERTA DI KIRI LAYAR (NON-BEREGU)
       ---------------------------------------------------------
       Tujuan:
       - Saat score-final-visible pada Tandoku / Perorangan / Berpasangan,
         foto peserta tampil jelas di sisi kiri layar.
       - TOTAL AKHIR tetap menjadi fokus utama di area tengah/kanan.
       - Tidak mengubah layout khusus Randori dan Beregu.
       ========================================================= */

    #layar_aktif.score-final-visible:not(.mode-beregu) {
        position: relative !important;
        padding-left: 280px !important;
        padding-right: 10px !important;
        min-height: calc(100vh - 120px) !important;
    }

    #layar_aktif.score-final-visible:not(.mode-beregu) .foto-container {
        position: absolute !important;
        left: 18px !important;
        top: 110px !important;
        width: 235px !important;
        min-height: auto !important;
        margin: 0 !important;
        padding: 0 !important;
        display: flex !important;
        align-items: flex-start !important;
        justify-content: flex-start !important;
        z-index: 8 !important;
        overflow: visible !important;
    }

    #layar_aktif.score-final-visible:not(.mode-beregu) .identity-media,
    #layar_aktif.score-final-visible:not(.mode-beregu) .identity-stage,
    #layar_aktif.score-final-visible:not(.mode-beregu) .identity-stage-large {
        width: 100% !important;
        min-height: auto !important;
        padding: 0 !important;
        border: 0 !important;
        background: transparent !important;
        box-shadow: none !important;
        overflow: visible !important;
    }

    /* Fokus hanya pada foto atlet. Logo kecil di pojok disembunyikan agar bersih. */
    #layar_aktif.score-final-visible:not(.mode-beregu) .identity-logo-corner {
        display: none !important;
    }

    #layar_aktif.score-final-visible:not(.mode-beregu) .identity-athletes {
        width: 100% !important;
        max-width: 100% !important;
        display: flex !important;
        justify-content: flex-start !important;
        align-items: flex-start !important;
        gap: 12px !important;
        flex-wrap: nowrap !important;
    }

    /* Tandoku / Perorangan: 1 foto besar di kiri. */
    #layar_aktif.score-final-visible:not(.mode-beregu) .identity-athletes.layout-single {
        flex-direction: column !important;
    }

    #layar_aktif.score-final-visible:not(.mode-beregu) .identity-athletes.layout-single .identity-athlete,
    #layar_aktif.score-final-visible:not(.mode-beregu) .identity-athletes.layout-single .identity-athlete-large {
        width: 210px !important;
        height: 270px !important;
        border-width: 4px !important;
        border-radius: 18px !important;
        object-fit: cover !important;
        box-shadow: 0 12px 28px rgba(0,0,0,.42) !important;
        background: rgba(15,23,42,.92) !important;
    }

    /* Berpasangan: 2 foto di kiri, tersusun vertikal agar tidak mengambil lebar tengah. */
    #layar_aktif.score-final-visible:not(.mode-beregu) .identity-athletes.layout-pair {
        flex-direction: column !important;
        gap: 10px !important;
    }

    #layar_aktif.score-final-visible:not(.mode-beregu) .identity-athletes.layout-pair .identity-athlete,
    #layar_aktif.score-final-visible:not(.mode-beregu) .identity-athletes.layout-pair .identity-athlete-large {
        width: 170px !important;
        height: 108px !important;
        border-width: 4px !important;
        border-radius: 16px !important;
        object-fit: cover !important;
        box-shadow: 0 10px 24px rgba(0,0,0,.38) !important;
        background: rgba(15,23,42,.92) !important;
    }

    /* Geser area identitas dan skor ke kanan agar seimbang dengan panel foto kiri. */
    #layar_aktif.score-final-visible:not(.mode-beregu) .pita-badge,
    #layar_aktif.score-final-visible:not(.mode-beregu) .nama-atlet,
    #layar_aktif.score-final-visible:not(.mode-beregu) .nama-kontingen,
    #layar_aktif.score-final-visible:not(.mode-beregu) #wrapper_penilaian {
        width: calc(100% - 10px) !important;
    }

    /* Biar angka total tetap dominan dan terasa seperti center-right broadcast layout. */
    #layar_aktif.score-final-visible:not(.mode-beregu) #wrapper_penilaian .panel-skor-container {
        padding-left: 12px !important;
        padding-right: 12px !important;
    }

    @media (max-height: 850px) {
        #layar_aktif.score-final-visible:not(.mode-beregu) {
            padding-left: 250px !important;
        }
        #layar_aktif.score-final-visible:not(.mode-beregu) .foto-container {
            width: 205px !important;
            top: 102px !important;
            left: 14px !important;
        }
        #layar_aktif.score-final-visible:not(.mode-beregu) .identity-athletes.layout-single .identity-athlete,
        #layar_aktif.score-final-visible:not(.mode-beregu) .identity-athletes.layout-single .identity-athlete-large {
            width: 182px !important;
            height: 235px !important;
        }
        #layar_aktif.score-final-visible:not(.mode-beregu) .identity-athletes.layout-pair .identity-athlete,
        #layar_aktif.score-final-visible:not(.mode-beregu) .identity-athletes.layout-pair .identity-athlete-large {
            width: 152px !important;
            height: 96px !important;
        }
    }

    @media (max-height: 700px) {
        #layar_aktif.score-final-visible:not(.mode-beregu) {
            padding-left: 210px !important;
        }
        #layar_aktif.score-final-visible:not(.mode-beregu) .foto-container {
            width: 172px !important;
            top: 96px !important;
            left: 10px !important;
        }
        #layar_aktif.score-final-visible:not(.mode-beregu) .identity-athletes.layout-single .identity-athlete,
        #layar_aktif.score-final-visible:not(.mode-beregu) .identity-athletes.layout-single .identity-athlete-large {
            width: 152px !important;
            height: 198px !important;
            border-width: 3px !important;
        }
        #layar_aktif.score-final-visible:not(.mode-beregu) .identity-athletes.layout-pair .identity-athlete,
        #layar_aktif.score-final-visible:not(.mode-beregu) .identity-athletes.layout-pair .identity-athlete-large {
            width: 136px !important;
            height: 84px !important;
            border-width: 3px !important;
        }
    }

    @media (max-width: 1100px) {
        /* Fallback: pada layar lebih sempit, kembali ke layout atas agar aman. */
        #layar_aktif.score-final-visible:not(.mode-beregu) {
            padding-left: 8px !important;
        }
        #layar_aktif.score-final-visible:not(.mode-beregu) .foto-container {
            position: static !important;
            width: 100% !important;
            margin: 0 0 6px 0 !important;
            justify-content: center !important;
            align-items: center !important;
        }
        #layar_aktif.score-final-visible:not(.mode-beregu) .identity-stage,
        #layar_aktif.score-final-visible:not(.mode-beregu) .identity-stage-large {
            width: auto !important;
        }
        #layar_aktif.score-final-visible:not(.mode-beregu) .identity-athletes.layout-single,
        #layar_aktif.score-final-visible:not(.mode-beregu) .identity-athletes.layout-pair {
            flex-direction: row !important;
            justify-content: center !important;
        }
        #layar_aktif.score-final-visible:not(.mode-beregu) .identity-athletes.layout-single .identity-athlete,
        #layar_aktif.score-final-visible:not(.mode-beregu) .identity-athletes.layout-single .identity-athlete-large {
            width: 120px !important;
            height: 150px !important;
        }
        #layar_aktif.score-final-visible:not(.mode-beregu) .identity-athletes.layout-pair .identity-athlete,
        #layar_aktif.score-final-visible:not(.mode-beregu) .identity-athletes.layout-pair .identity-athlete-large {
            width: 92px !important;
            height: 118px !important;
        }
    }


    /* =========================================================
       V10.16 — FOTO IKUT DI DALAM KOTAK NILAI
       ---------------------------------------------------------
       Mengubah layout V10.15 agar media peserta tidak berada di luar
       panel nilai, melainkan ikut masuk ke dalam panel skor utama.
       ========================================================= */

    #score_content_shell {
        display: block;
    }

    #score_media_slot {
        display: none;
    }

    #layar_aktif.score-final-visible:not(.mode-beregu) {
        padding-left: 0 !important;
        padding-right: 0 !important;
        min-height: auto !important;
    }

    #layar_aktif.score-final-visible:not(.mode-beregu) .pita-badge,
    #layar_aktif.score-final-visible:not(.mode-beregu) .nama-atlet,
    #layar_aktif.score-final-visible:not(.mode-beregu) .nama-kontingen,
    #layar_aktif.score-final-visible:not(.mode-beregu) #wrapper_penilaian {
        width: 100% !important;
    }

    #layar_aktif.score-final-visible:not(.mode-beregu) #wrapper_penilaian .panel-skor-container {
        position: relative !important;
        overflow: hidden !important;
        padding-left: 14px !important;
        padding-right: 14px !important;
    }

    #layar_aktif.score-final-visible:not(.mode-beregu) #score_content_shell {
        display: flex !important;
        gap: 14px !important;
        align-items: stretch !important;
        width: 100% !important;
    }

    #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot {
        display: flex !important;
        flex: 0 0 210px !important;
        width: 210px !important;
        min-width: 210px !important;
        align-items: flex-start !important;
        justify-content: center !important;
        padding: 4px 0 2px !important;
        margin: 0 !important;
    }

    #layar_aktif.score-final-visible:not(.mode-beregu) #score_main_shell {
        flex: 1 1 auto !important;
        min-width: 0 !important;
    }

    #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .foto-container {
        position: static !important;
        left: auto !important;
        top: auto !important;
        width: 100% !important;
        min-height: auto !important;
        margin: 0 !important;
        padding: 0 !important;
        display: flex !important;
        align-items: flex-start !important;
        justify-content: center !important;
        overflow: visible !important;
    }

    #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-media,
    #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-stage,
    #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-stage-large {
        width: 100% !important;
        min-height: auto !important;
        padding: 0 !important;
        border: 0 !important;
        background: transparent !important;
        box-shadow: none !important;
        overflow: visible !important;
    }

    #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-logo-corner {
        display: none !important;
    }

    #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-athletes {
        width: 100% !important;
        max-width: 100% !important;
        display: flex !important;
        justify-content: center !important;
        align-items: flex-start !important;
        gap: 10px !important;
        flex-wrap: nowrap !important;
    }

    #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-athletes.layout-single {
        flex-direction: column !important;
    }

    #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-athletes.layout-single .identity-athlete,
    #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-athletes.layout-single .identity-athlete-large {
        width: 170px !important;
        height: 220px !important;
        border-width: 4px !important;
        border-radius: 16px !important;
        object-fit: cover !important;
        box-shadow: 0 10px 28px rgba(0,0,0,.34) !important;
        background: rgba(15,23,42,.95) !important;
    }

    #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-athletes.layout-pair {
        flex-direction: column !important;
        gap: 10px !important;
    }

    #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-athletes.layout-pair .identity-athlete,
    #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-athletes.layout-pair .identity-athlete-large {
        width: 148px !important;
        height: 96px !important;
        border-width: 4px !important;
        border-radius: 14px !important;
        object-fit: cover !important;
        box-shadow: 0 10px 24px rgba(0,0,0,.32) !important;
        background: rgba(15,23,42,.95) !important;
    }

    @media (max-height: 850px) {
        #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot {
            flex-basis: 188px !important;
            width: 188px !important;
            min-width: 188px !important;
        }
        #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-athletes.layout-single .identity-athlete,
        #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-athletes.layout-single .identity-athlete-large {
            width: 152px !important;
            height: 196px !important;
        }
        #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-athletes.layout-pair .identity-athlete,
        #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-athletes.layout-pair .identity-athlete-large {
            width: 132px !important;
            height: 86px !important;
        }
    }

    @media (max-height: 700px) {
        #layar_aktif.score-final-visible:not(.mode-beregu) #score_content_shell {
            gap: 10px !important;
        }
        #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot {
            flex-basis: 166px !important;
            width: 166px !important;
            min-width: 166px !important;
        }
        #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-athletes.layout-single .identity-athlete,
        #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-athletes.layout-single .identity-athlete-large {
            width: 136px !important;
            height: 172px !important;
            border-width: 3px !important;
        }
        #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-athletes.layout-pair .identity-athlete,
        #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-athletes.layout-pair .identity-athlete-large {
            width: 122px !important;
            height: 78px !important;
            border-width: 3px !important;
        }
    }

    @media (max-width: 1180px) {
        #layar_aktif.score-final-visible:not(.mode-beregu) #score_content_shell {
            flex-direction: column !important;
        }
        #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot {
            width: 100% !important;
            min-width: 100% !important;
            flex-basis: auto !important;
            justify-content: center !important;
            padding-bottom: 6px !important;
        }
        #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-athletes.layout-single,
        #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-athletes.layout-pair {
            flex-direction: row !important;
            justify-content: center !important;
        }
    }


    /* =========================================================
       V10.17 — FOTO BENAR-BENAR DI DALAM KOTAK TOTAL AKHIR
       ---------------------------------------------------------
       Foto kini menjadi bagian dari kotak emas TOTAL AKHIR,
       bukan kolom terpisah di luar kotak.
       ========================================================= */

    #layar_aktif.score-final-visible:not(.mode-beregu) #score_content_shell {
        display: block !important;
        width: 100% !important;
    }

    #layar_aktif.score-final-visible:not(.mode-beregu) .score-summary-with-photo {
        position: relative !important;
        overflow: hidden !important;
        width: 100% !important;
        padding: 14px 18px !important;
    }

    #layar_aktif.score-final-visible:not(.mode-beregu) .score-hero-layout {
        display: grid !important;
        grid-template-columns: 185px minmax(0,1fr) !important;
        gap: 18px !important;
        align-items: center !important;
        width: 100% !important;
    }

    #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot {
        display: flex !important;
        width: 185px !important;
        min-width: 185px !important;
        height: 235px !important;
        align-items: center !important;
        justify-content: center !important;
        padding: 0 !important;
        margin: 0 !important;
        border-right: 1px solid rgba(148,163,184,.12) !important;
    }

    #layar_aktif.score-final-visible:not(.mode-beregu) .score-total-content {
        min-width: 0 !important;
        text-align: center !important;
        padding: 0 8px !important;
    }

    #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .foto-container {
        position: static !important;
        width: 100% !important;
        min-height: 0 !important;
        height: auto !important;
        margin: 0 !important;
        padding: 0 !important;
        display: flex !important;
        justify-content: center !important;
        align-items: center !important;
    }

    #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-media,
    #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-stage,
    #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-stage-large {
        width: 100% !important;
        min-height: 0 !important;
        height: auto !important;
        padding: 0 !important;
        margin: 0 !important;
        border: 0 !important;
        background: transparent !important;
        box-shadow: none !important;
        overflow: visible !important;
    }

    #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-logo-corner {
        display: none !important;
    }

    #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-athletes {
        width: 100% !important;
        display: flex !important;
        justify-content: center !important;
        align-items: center !important;
        gap: 8px !important;
        flex-wrap: nowrap !important;
    }

    /* Tandoku/perorangan: portrait proporsional di dalam kotak emas */
    #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-athletes.layout-single .identity-athlete,
    #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-athletes.layout-single .identity-athlete-large {
        width: 150px !important;
        height: 205px !important;
        object-fit: cover !important;
        border-width: 3px !important;
        border-radius: 16px !important;
        box-shadow: 0 10px 24px rgba(0,0,0,.34) !important;
    }

    /* Berpasangan: dua portrait sejajar di dalam kotak emas */
    #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-athletes.layout-pair {
        flex-direction: row !important;
        gap: 8px !important;
    }

    #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-athletes.layout-pair .identity-athlete,
    #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-athletes.layout-pair .identity-athlete-large {
        width: 78px !important;
        height: 112px !important;
        object-fit: cover !important;
        border-width: 3px !important;
        border-radius: 13px !important;
        box-shadow: 0 8px 20px rgba(0,0,0,.30) !important;
    }

    /* Total tetap dominan walaupun foto ada di dalam kotak. */
    #layar_aktif.score-final-visible:not(.mode-beregu) .score-total-content #val_total_akhir {
        font-size: clamp(8rem, 18vh, 13rem) !important;
        line-height: .78 !important;
        margin: 4px 0 8px !important;
    }

    /* Strip 5 juri tetap penuh di bawah kotak emas. */
    #layar_aktif.score-final-visible:not(.mode-beregu) #row_juri_scores {
        width: 100% !important;
        margin-top: 2px !important;
    }

    @media (max-height: 850px) {
        #layar_aktif.score-final-visible:not(.mode-beregu) .score-hero-layout {
            grid-template-columns: 160px minmax(0,1fr) !important;
            gap: 14px !important;
        }
        #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot {
            width: 160px !important;
            min-width: 160px !important;
            height: 205px !important;
        }
        #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-athletes.layout-single .identity-athlete,
        #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-athletes.layout-single .identity-athlete-large {
            width: 132px !important;
            height: 180px !important;
        }
        #layar_aktif.score-final-visible:not(.mode-beregu) .score-total-content #val_total_akhir {
            font-size: clamp(7rem, 16vh, 11rem) !important;
        }
    }

    @media (max-height: 700px) {
        #layar_aktif.score-final-visible:not(.mode-beregu) .score-summary-with-photo {
            padding: 10px 12px !important;
        }
        #layar_aktif.score-final-visible:not(.mode-beregu) .score-hero-layout {
            grid-template-columns: 132px minmax(0,1fr) !important;
            gap: 10px !important;
        }
        #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot {
            width: 132px !important;
            min-width: 132px !important;
            height: 166px !important;
        }
        #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-athletes.layout-single .identity-athlete,
        #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-athletes.layout-single .identity-athlete-large {
            width: 108px !important;
            height: 146px !important;
        }
        #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-athletes.layout-pair .identity-athlete,
        #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-athletes.layout-pair .identity-athlete-large {
            width: 56px !important;
            height: 82px !important;
        }
        #layar_aktif.score-final-visible:not(.mode-beregu) .score-total-content #val_total_akhir {
            font-size: clamp(5.8rem, 14vh, 8.6rem) !important;
        }
    }

    @media (max-width: 1050px) {
        #layar_aktif.score-final-visible:not(.mode-beregu) .score-hero-layout {
            grid-template-columns: 1fr !important;
        }
        #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot {
            width: 100% !important;
            min-width: 100% !important;
            height: auto !important;
            border-right: 0 !important;
            border-bottom: 1px solid rgba(148,163,184,.12) !important;
            padding-bottom: 8px !important;
        }
        #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-athletes.layout-single .identity-athlete,
        #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-athletes.layout-single .identity-athlete-large {
            width: 112px !important;
            height: 145px !important;
        }
    }


    /* =========================================================
       V10.18 — COMPACT FIT SCOREBOARD
       ---------------------------------------------------------
       Memperbaiki ruang kosong besar di bawah strip Juri.
       Akar masalah V10.17:
       - wrapper_penilaian masih flex:1
       - panel-skor-container masih height:100%
       - justify-content:space-between
       sehingga panel selalu dipaksa memenuhi sisa tinggi layar.
       ========================================================= */

    /* Panel nilai harus mengikuti tinggi konten, bukan sisa viewport. */
    #layar_aktif.score-final-visible #wrapper_penilaian {
        flex: 0 0 auto !important;
        height: auto !important;
        min-height: 0 !important;
        align-items: flex-start !important;
        margin-top: 5px !important;
        margin-bottom: 0 !important;
    }

    #layar_aktif.score-final-visible #wrapper_penilaian .panel-skor-container {
        height: auto !important;
        min-height: 0 !important;
        justify-content: flex-start !important;
        overflow: visible !important;
        padding-bottom: 8px !important;
    }

    #layar_aktif.score-final-visible #score_content_shell {
        flex: 0 0 auto !important;
        height: auto !important;
        min-height: 0 !important;
    }

    /* Header panel lebih rapat */
    #layar_aktif.score-final-visible #wrapper_penilaian .panel-skor-container > .d-flex {
        margin-bottom: 7px !important;
        padding-bottom: 7px !important;
    }

    /* Kotak emas tetap dominan tetapi lebih proporsional secara vertikal. */
    #layar_aktif.score-final-visible:not(.mode-beregu) .score-summary-with-photo {
        margin-top: 0 !important;
        margin-bottom: 7px !important;
        padding-top: 10px !important;
        padding-bottom: 10px !important;
    }

    #layar_aktif.score-final-visible:not(.mode-beregu) .score-hero-layout {
        min-height: 0 !important;
        align-items: center !important;
    }

    #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot {
        height: 210px !important;
    }

    #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-athletes.layout-single .identity-athlete,
    #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-athletes.layout-single .identity-athlete-large {
        width: 142px !important;
        height: 190px !important;
    }

    /* TOTAL AKHIR tetap besar dan rapat */
    #layar_aktif.score-final-visible:not(.mode-beregu) .score-total-content #val_total_akhir {
        font-size: clamp(7.6rem, 17vh, 12.5rem) !important;
        line-height: .76 !important;
        margin: 2px 0 6px !important;
    }

    #layar_aktif.score-final-visible .score-active-summary {
        margin-top: 4px !important;
        padding-top: 5px !important;
    }

    #layar_aktif.score-final-visible .score-meta-row {
        margin-top: 5px !important;
        padding-top: 5px !important;
    }

    /* Strip Juri menempel ke kotak emas dan berhenti tepat setelah konten. */
    #layar_aktif.score-final-visible #row_juri_scores {
        flex: 0 0 auto !important;
        height: auto !important;
        min-height: 0 !important;
        margin: 0 !important;
        padding: 0 !important;
        align-items: start !important;
        align-content: start !important;
    }

    #layar_aktif.score-final-visible #row_juri_scores > .col {
        height: auto !important;
        min-height: 0 !important;
        align-self: start !important;
    }

    #layar_aktif.score-final-visible .juri-card {
        height: auto !important;
        min-height: 0 !important;
        margin: 0 !important;
    }

    /* Jangan paksa layar aktif/panel mengisi seluruh tinggi viewport. */
    #layar_aktif.score-final-visible {
        height: auto !important;
        max-height: none !important;
        min-height: 0 !important;
        overflow: visible !important;
        padding-bottom: 2px !important;
    }

    /* Main display tetap aman, tapi tidak membuat panel biru membesar. */
    #main_display {
        align-items: flex-start !important;
    }

    @media (max-height: 850px) {
        #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot {
            height: 188px !important;
        }

        #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-athletes.layout-single .identity-athlete,
        #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-athletes.layout-single .identity-athlete-large {
            width: 126px !important;
            height: 170px !important;
        }

        #layar_aktif.score-final-visible:not(.mode-beregu) .score-total-content #val_total_akhir {
            font-size: clamp(6.8rem, 15.5vh, 10.7rem) !important;
        }
    }

    @media (max-height: 700px) {
        #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot {
            height: 154px !important;
        }

        #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-athletes.layout-single .identity-athlete,
        #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-athletes.layout-single .identity-athlete-large {
            width: 102px !important;
            height: 138px !important;
        }

        #layar_aktif.score-final-visible:not(.mode-beregu) .score-total-content #val_total_akhir {
            font-size: clamp(5.5rem, 13.5vh, 8.4rem) !important;
        }
    }


    /* =========================================================
       V10.19 — FULL HEIGHT BALANCED
       ---------------------------------------------------------
       Mengurangi ruang kosong DI BAWAH panel dengan membuat panel
       skor mengisi sisa viewport secara proporsional.
       Ruang tambahan diserap oleh kotak TOTAL AKHIR, bukan menjadi
       rongga kosong setelah strip Juri.
       ========================================================= */

    #layar_aktif.score-final-visible {
        min-height: calc(100vh - 215px) !important;
        height: auto !important;
        display: flex !important;
        flex-direction: column !important;
        padding-bottom: 8px !important;
    }

    #layar_aktif.score-final-visible #wrapper_penilaian {
        flex: 1 1 auto !important;
        width: 100% !important;
        min-height: calc(100vh - 285px) !important;
        height: auto !important;
        display: flex !important;
        align-items: stretch !important;
        margin-top: 5px !important;
        margin-bottom: 5px !important;
    }

    #layar_aktif.score-final-visible #wrapper_penilaian .panel-skor-container {
        flex: 1 1 auto !important;
        width: 100% !important;
        min-height: calc(100vh - 285px) !important;
        height: auto !important;
        display: flex !important;
        flex-direction: column !important;
        justify-content: flex-start !important;
        padding-bottom: 10px !important;
        overflow: hidden !important;
    }

    /* Header tetap kompak */
    #layar_aktif.score-final-visible #wrapper_penilaian .panel-skor-container > .d-flex {
        flex: 0 0 auto !important;
        margin-bottom: 8px !important;
        padding-bottom: 8px !important;
    }

    /* Konten nilai mengambil seluruh sisa ruang panel. */
    #layar_aktif.score-final-visible #score_content_shell {
        flex: 1 1 auto !important;
        min-height: 0 !important;
        height: auto !important;
        display: flex !important;
        flex-direction: column !important;
    }

    /* Kotak emas menyerap sisa ruang agar tidak ada kosong di luar panel. */
    #layar_aktif.score-final-visible:not(.mode-beregu) .score-summary-with-photo {
        flex: 1 1 auto !important;
        min-height: 330px !important;
        margin-top: 0 !important;
        margin-bottom: 9px !important;
        display: flex !important;
        align-items: center !important;
        justify-content: center !important;
        padding-top: 12px !important;
        padding-bottom: 12px !important;
    }

    #layar_aktif.score-final-visible:not(.mode-beregu) .score-hero-layout {
        width: 100% !important;
        min-height: 300px !important;
        height: 100% !important;
        display: flex !important;
        align-items: center !important;
        justify-content: center !important;
    }

    #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot {
        height: 245px !important;
        align-self: center !important;
    }

    #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-athletes.layout-single .identity-athlete,
    #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-athletes.layout-single .identity-athlete-large {
        width: 158px !important;
        height: 215px !important;
    }

    #layar_aktif.score-final-visible:not(.mode-beregu) .score-total-content {
        align-self: center !important;
    }

    #layar_aktif.score-final-visible:not(.mode-beregu) .score-total-content #val_total_akhir {
        font-size: clamp(8.2rem, 18.5vh, 13.5rem) !important;
        line-height: .76 !important;
        margin: 4px 0 8px !important;
    }

    /* Strip Juri menjadi footer visual panel. */
    #layar_aktif.score-final-visible #row_juri_scores {
        flex: 0 0 auto !important;
        width: 100% !important;
        margin-top: auto !important;
        margin-bottom: 0 !important;
        padding-top: 2px !important;
        padding-bottom: 0 !important;
        align-self: flex-end !important;
    }

    #layar_aktif.score-final-visible .juri-card {
        margin-bottom: 0 !important;
    }

    /* Tinggi viewport standar laptop/TV. */
    @media (max-height: 900px) {
        #layar_aktif.score-final-visible {
            min-height: calc(100vh - 205px) !important;
        }

        #layar_aktif.score-final-visible #wrapper_penilaian,
        #layar_aktif.score-final-visible #wrapper_penilaian .panel-skor-container {
            min-height: calc(100vh - 270px) !important;
        }

        #layar_aktif.score-final-visible:not(.mode-beregu) .score-summary-with-photo {
            min-height: 300px !important;
        }

        #layar_aktif.score-final-visible:not(.mode-beregu) .score-hero-layout {
            min-height: 270px !important;
        }
    }

    @media (max-height: 780px) {
        #layar_aktif.score-final-visible {
            min-height: calc(100vh - 195px) !important;
        }

        #layar_aktif.score-final-visible #wrapper_penilaian,
        #layar_aktif.score-final-visible #wrapper_penilaian .panel-skor-container {
            min-height: calc(100vh - 250px) !important;
        }

        #layar_aktif.score-final-visible:not(.mode-beregu) .score-summary-with-photo {
            min-height: 255px !important;
        }

        #layar_aktif.score-final-visible:not(.mode-beregu) .score-hero-layout {
            min-height: 230px !important;
        }

        #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot {
            height: 200px !important;
        }

        #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-athletes.layout-single .identity-athlete,
        #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-athletes.layout-single .identity-athlete-large {
            width: 132px !important;
            height: 178px !important;
        }

        #layar_aktif.score-final-visible:not(.mode-beregu) .score-total-content #val_total_akhir {
            font-size: clamp(6.5rem, 15.2vh, 10rem) !important;
        }
    }


    /* =========================================================
       V10.20 — TRUE FULL SCREEN
       ---------------------------------------------------------
       Panel nilai dibuat benar-benar mengisi hampir seluruh sisa
       viewport setelah header + identitas peserta.
       ========================================================= */

    #layar_aktif.score-final-visible {
        min-height: calc(100vh - 165px) !important;
        height: auto !important;
        padding-bottom: 4px !important;
    }

    #layar_aktif.score-final-visible #wrapper_penilaian {
        flex: 1 1 auto !important;
        min-height: calc(100vh - 205px) !important;
        height: auto !important;
        margin-top: 4px !important;
        margin-bottom: 2px !important;
    }

    #layar_aktif.score-final-visible #wrapper_penilaian .panel-skor-container {
        flex: 1 1 auto !important;
        min-height: calc(100vh - 205px) !important;
        height: auto !important;
        display: flex !important;
        flex-direction: column !important;
        justify-content: flex-start !important;
        padding-bottom: 10px !important;
    }

    #layar_aktif.score-final-visible #score_content_shell {
        flex: 1 1 auto !important;
        min-height: 0 !important;
        display: flex !important;
        flex-direction: column !important;
    }

    /* Kotak emas menyerap sebagian besar tinggi panel. */
    #layar_aktif.score-final-visible:not(.mode-beregu) .score-summary-with-photo {
        flex: 1 1 auto !important;
        min-height: 410px !important;
        margin-bottom: 10px !important;
        display: flex !important;
        align-items: center !important;
        justify-content: center !important;
        padding-top: 14px !important;
        padding-bottom: 14px !important;
    }

    #layar_aktif.score-final-visible:not(.mode-beregu) .score-hero-layout {
        min-height: 380px !important;
        height: 100% !important;
        align-items: center !important;
    }

    #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot {
        height: 275px !important;
    }

    #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-athletes.layout-single .identity-athlete,
    #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-athletes.layout-single .identity-athlete-large {
        width: 172px !important;
        height: 232px !important;
    }

    #layar_aktif.score-final-visible:not(.mode-beregu) .score-total-content #val_total_akhir {
        font-size: clamp(9rem, 20vh, 14.5rem) !important;
        line-height: .75 !important;
        margin: 5px 0 10px !important;
    }

    /* 5 Juri menjadi footer tetap di dasar panel. */
    #layar_aktif.score-final-visible #row_juri_scores {
        flex: 0 0 auto !important;
        margin-top: auto !important;
        margin-bottom: 0 !important;
        padding-bottom: 0 !important;
    }

    /* Hilangkan ruang luar bawah yang tidak perlu. */
    #main_display {
        min-height: calc(100vh - 70px) !important;
        padding-bottom: 0 !important;
    }

    body {
        padding-bottom: 0 !important;
    }

    @media (max-height: 900px) {
        #layar_aktif.score-final-visible {
            min-height: calc(100vh - 155px) !important;
        }

        #layar_aktif.score-final-visible #wrapper_penilaian,
        #layar_aktif.score-final-visible #wrapper_penilaian .panel-skor-container {
            min-height: calc(100vh - 195px) !important;
        }

        #layar_aktif.score-final-visible:not(.mode-beregu) .score-summary-with-photo {
            min-height: 380px !important;
        }

        #layar_aktif.score-final-visible:not(.mode-beregu) .score-hero-layout {
            min-height: 350px !important;
        }
    }

    @media (max-height: 800px) {
        #layar_aktif.score-final-visible {
            min-height: calc(100vh - 145px) !important;
        }

        #layar_aktif.score-final-visible #wrapper_penilaian,
        #layar_aktif.score-final-visible #wrapper_penilaian .panel-skor-container {
            min-height: calc(100vh - 180px) !important;
        }

        #layar_aktif.score-final-visible:not(.mode-beregu) .score-summary-with-photo {
            min-height: 335px !important;
        }

        #layar_aktif.score-final-visible:not(.mode-beregu) .score-hero-layout {
            min-height: 305px !important;
        }

        #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot {
            height: 230px !important;
        }

        #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-athletes.layout-single .identity-athlete,
        #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-athletes.layout-single .identity-athlete-large {
            width: 145px !important;
            height: 195px !important;
        }

        #layar_aktif.score-final-visible:not(.mode-beregu) .score-total-content #val_total_akhir {
            font-size: clamp(7.3rem, 17vh, 11.2rem) !important;
        }
    }



    /* =========================================================
       V10.18 — OVERLAY PUBLISH PERINGKAT EMBU
       Layer fixed terpisah; tidak mengubah layout pertandingan existing.
       ========================================================= */
    #embu_ranking_overlay_v1018 {
        position: fixed;
        inset: 0;
        z-index: 99990;
        display: none;
        flex-direction: column;
        background:
            radial-gradient(circle at 50% -8%, rgba(59,130,246,.22), transparent 34%),
            linear-gradient(180deg,#07101f 0%,#050a13 100%);
        color:#fff;
        padding: clamp(18px, 2.25vw, 38px);
        overflow: hidden;
    }
    #embu_ranking_overlay_v1018.is-visible { display:flex; }

    .rank18-header {
        flex:0 0 auto;
        text-align:center;
        padding-bottom:clamp(10px,1.35vh,18px);
        margin-bottom:clamp(9px,1.3vh,16px);
        border-bottom:1px solid rgba(148,163,184,.24);
    }
    .rank18-kicker {
        color:#38bdf8;
        font-size:clamp(.72rem,1.05vw,.96rem);
        font-weight:950;
        letter-spacing:.22em;
        text-transform:uppercase;
    }
    #rank18_title {
        margin:.18rem 0 0;
        color:#f8fafc;
        font-size:clamp(2rem,5vw,5rem);
        line-height:.94;
        font-weight:1000;
        letter-spacing:.015em;
        text-transform:uppercase;
        text-shadow:0 6px 28px rgba(0,0,0,.46);
    }
    #rank18_subtitle {
        margin-top:.4rem;
        color:#fbbf24;
        font-size:clamp(.82rem,1.45vw,1.28rem);
        font-weight:950;
        text-transform:uppercase;
        letter-spacing:.06em;
    }
    #rank18_category {
        margin-top:.25rem;
        color:#cbd5e1;
        font-size:clamp(.76rem,1.15vw,1.06rem);
        font-weight:850;
        text-transform:uppercase;
    }

    #rank18_list {
        flex:1 1 auto;
        min-height:0;
        display:grid;
        grid-template-columns:1fr;
        gap:clamp(6px,.72vh,10px);
        align-content:center;
    }
    #rank18_list.two-column {
        grid-template-columns:1fr 1fr;
        column-gap:clamp(12px,1.35vw,22px);
    }
    .rank18-row {
        display:grid;
        grid-template-columns:clamp(48px,4.4vw,70px) minmax(0,1fr) auto;
        align-items:center;
        gap:clamp(9px,1vw,15px);
        min-height:clamp(52px,6.8vh,82px);
        padding:7px clamp(10px,1.2vw,18px);
        border:1px solid rgba(71,85,105,.68);
        border-radius:15px;
        background:linear-gradient(90deg,rgba(15,23,42,.96),rgba(6,12,23,.97));
        box-shadow:inset 0 1px 0 rgba(255,255,255,.03);
    }
    .rank18-row.rank-1 {
        border-color:rgba(251,191,36,.78);
        box-shadow:0 0 28px rgba(251,191,36,.10),inset 0 1px 0 rgba(255,255,255,.05);
    }
    .rank18-row.rank-2 { border-color:rgba(203,213,225,.58); }
    .rank18-row.rank-3 { border-color:rgba(217,119,6,.62); }

    .rank18-no {
        text-align:center;
        color:#94a3b8;
        font-size:clamp(1.35rem,2.7vw,2.85rem);
        line-height:1;
        font-weight:1000;
    }
    .rank18-row.rank-1 .rank18-no { color:#fbbf24; }
    .rank18-row.rank-2 .rank18-no { color:#e2e8f0; }
    .rank18-row.rank-3 .rank18-no { color:#d97706; }

    .rank18-person { min-width:0; }
    .rank18-name {
        color:#f8fafc;
        font-size:clamp(.94rem,1.55vw,1.5rem);
        line-height:1.04;
        font-weight:1000;
        text-transform:uppercase;
        white-space:nowrap;
        overflow:hidden;
        text-overflow:ellipsis;
    }
    .rank18-kontingen {
        margin-top:3px;
        color:#94a3b8;
        font-size:clamp(.63rem,.96vw,.92rem);
        font-weight:850;
        text-transform:uppercase;
        white-space:nowrap;
        overflow:hidden;
        text-overflow:ellipsis;
    }
    .rank18-score {
        min-width:clamp(105px,10vw,155px);
        text-align:right;
        color:#f8fafc;
        font-size:clamp(1.45rem,3vw,3rem);
        line-height:1;
        font-weight:1000;
        font-variant-numeric:tabular-nums;
    }
    .rank18-row.rank-1 .rank18-score { color:#fbbf24; }

    .rank18-games {
        min-width:clamp(250px,26vw,390px);
        display:grid;
        grid-template-columns:auto auto auto;
        align-items:end;
        gap:clamp(8px,1vw,14px);
        text-align:right;
    }
    .rank18-metric small {
        display:block;
        color:#64748b;
        font-size:clamp(.52rem,.72vw,.68rem);
        font-weight:950;
        letter-spacing:.07em;
        text-transform:uppercase;
    }
    .rank18-metric strong {
        display:block;
        color:#e2e8f0;
        font-size:clamp(.92rem,1.65vw,1.5rem);
        font-weight:1000;
        font-variant-numeric:tabular-nums;
    }
    .rank18-metric.total strong {
        color:#fbbf24;
        font-size:clamp(1.35rem,2.55vw,2.5rem);
    }

    .rank18-footer {
        flex:0 0 auto;
        padding-top:8px;
        text-align:center;
        color:#64748b;
        font-size:.7rem;
        font-weight:850;
        letter-spacing:.12em;
        text-transform:uppercase;
    }

    @media (max-height:760px) {
        #embu_ranking_overlay_v1018 { padding:12px 20px; }
        .rank18-header { margin-bottom:7px; padding-bottom:7px; }
        .rank18-row { min-height:45px; padding-top:4px; padding-bottom:4px; border-radius:11px; }
    }

    @media (max-width:900px) {
        #rank18_list.two-column { grid-template-columns:1fr; }
        .rank18-games { min-width:210px; }
    }



    /* =========================================================
       V10.34 — RANKING VERTIKAL MENURUN
       1, 2, 3, 4, ... selalu satu kolom.
       PRESENTATION ONLY.
       ========================================================= */
    #rank18_list,
    #rank18_list.two-column {
        grid-template-columns: 1fr !important;
        column-gap: 0 !important;
    }

    /* Peserta > 8: dipadatkan agar tetap nyaman dalam satu viewport TV. */
    #rank18_list.many-rows {
        gap: clamp(3px, .42vh, 6px);
        align-content: center;
    }

    #rank18_list.many-rows .rank18-row {
        min-height: clamp(40px, 5.1vh, 58px);
        padding-top: 4px;
        padding-bottom: 4px;
        border-radius: 11px;
    }

    #rank18_list.many-rows .rank18-no {
        font-size: clamp(1.15rem, 2.1vw, 2.2rem);
    }

    #rank18_list.many-rows .rank18-name {
        font-size: clamp(.84rem, 1.28vw, 1.22rem);
    }

    #rank18_list.many-rows .rank18-kontingen {
        font-size: clamp(.56rem, .78vw, .78rem);
        margin-top: 1px;
    }

    #rank18_list.many-rows .rank18-score {
        font-size: clamp(1.25rem, 2.4vw, 2.35rem);
    }

    /* V10.20 — NILAI PEMBEDA / TIE-BREAK PADA PERINGKAT EMBU */
    .rank18-score-wrap {
        display:flex;
        align-items:baseline;
        justify-content:flex-end;
        gap:clamp(7px,.7vw,12px);
        min-width:clamp(215px,19vw,350px);
        white-space:nowrap;
    }
    .rank18-score-primary {
        font-size:inherit;
        font-weight:inherit;
        color:inherit;
    }
    .rank18-slash {
        color:#64748b;
        font-size:.68em;
        font-weight:900;
    }
    .rank18-tie-block {
        display:inline-flex;
        flex-direction:column;
        align-items:flex-end;
        line-height:1;
        min-width:70px;
    }
    .rank18-tie-value {
        color:#38bdf8;
        font-size:.62em;
        font-weight:1000;
    }
    .rank18-tie-label {
        margin-top:4px;
        color:#64748b;
        font-size:clamp(.48rem,.58vw,.68rem);
        font-weight:900;
        letter-spacing:.08em;
        text-transform:uppercase;
    }
    /* SAFE TIE DISPLAY — hanya membantu 4 metrik muat pada baris ranking seri. */
    .rank18-score-wrap .rank18-tie-block {
        min-width:58px;
        max-width:112px;
    }
    .rank18-score-wrap .rank18-tie-label {
        font-size:clamp(.38rem,.46vw,.54rem);
        letter-spacing:.035em;
        line-height:1.05;
        white-space:normal;
        text-align:right;
    }
    .rank18-score-wrap .rank18-tie-value { font-size:.54em; }

    .rank18-tie-decision {
        color:#f59e0b;
        font-size:clamp(.66rem,.85vw,.94rem);
        font-weight:1000;
        text-transform:uppercase;
        max-width:180px;
        white-space:normal;
        text-align:right;
        line-height:1.05;
    }
    .rank18-metric.total .rank18-total-line {
        display:flex;
        justify-content:flex-end;
        align-items:baseline;
        gap:7px;
        white-space:nowrap;
    }
    .rank18-metric.total .rank18-total-tie {
        color:#38bdf8;
        font-size:.64em;
        font-weight:1000;
    }
    .rank18-metric.total .rank18-total-tie-label {
        color:#64748b;
        font-size:.52rem;
        font-weight:900;
        text-transform:uppercase;
        letter-spacing:.06em;
        margin-top:2px;
    }



    /* =========================================================
       V10.23 — DYNAMIC 3/5 JURI BROADCAST RESULT LAYOUT
       ---------------------------------------------------------
       PRESENTATION ONLY.
       Jumlah kolom mengikuti detail juri yang benar-benar diterima
       dari snapshot hasil: 3 juri = 3 kolom, 5 juri = 5 kolom.
       Tidak mengubah hitungan, anulir, pengesahan, API, atau polling.
       ========================================================= */

    #layar_aktif.score-final-visible #row_juri_scores.judge-count-3,
    #layar_aktif.score-final-visible #row_juri_scores.judge-count-5 {
        display: grid !important;
        width: 100% !important;
        flex: 0 0 auto !important;
        align-items: stretch !important;
        justify-content: center !important;
        margin: 0 !important;
        padding: 0 !important;
    }

    #layar_aktif.score-final-visible #row_juri_scores.judge-count-3 {
        grid-template-columns: repeat(3, minmax(0, 1fr)) !important;
        gap: clamp(12px, 1.25vw, 22px) !important;
        max-width: 1180px !important;
        margin-left: auto !important;
        margin-right: auto !important;
    }

    #layar_aktif.score-final-visible #row_juri_scores.judge-count-5 {
        grid-template-columns: repeat(5, minmax(0, 1fr)) !important;
        gap: clamp(6px, .65vw, 11px) !important;
        max-width: 100% !important;
    }

    #layar_aktif.score-final-visible #row_juri_scores.judge-count-3 > .col,
    #layar_aktif.score-final-visible #row_juri_scores.judge-count-5 > .col {
        width: auto !important;
        max-width: none !important;
        min-width: 0 !important;
        padding: 0 !important;
        display: flex !important;
        align-self: stretch !important;
    }

    /* 3 JURI: kartu lebih besar supaya ruang layar tetap penuh dan proporsional. */
    #layar_aktif.score-final-visible #row_juri_scores.judge-count-3 .juri-card {
        width: 100% !important;
        min-height: clamp(118px, 14vh, 156px) !important;
        padding: clamp(9px, 1.1vh, 14px) clamp(10px, 1vw, 16px) !important;
        border-radius: 13px !important;
        display: flex !important;
        flex-direction: column !important;
        justify-content: center !important;
    }

    #layar_aktif.score-final-visible #row_juri_scores.judge-count-3 .juri-title {
        font-size: clamp(.78rem, 1.45vh, 1.02rem) !important;
        margin-bottom: clamp(5px, .65vh, 8px) !important;
        letter-spacing: .08em !important;
    }

    #layar_aktif.score-final-visible #row_juri_scores.judge-count-3 .juri-kt-grid {
        gap: clamp(7px, .65vw, 11px) !important;
        margin-top: 2px !important;
    }

    #layar_aktif.score-final-visible #row_juri_scores.judge-count-3 .juri-kt-grid > div {
        padding: clamp(6px, .8vh, 10px) 8px !important;
        border-radius: 9px !important;
    }

    #layar_aktif.score-final-visible #row_juri_scores.judge-count-3 .juri-kt-label {
        font-size: clamp(.58rem, .92vh, .72rem) !important;
    }

    #layar_aktif.score-final-visible #row_juri_scores.judge-count-3 .juri-kt-value {
        font-size: clamp(1.45rem, 3.2vh, 2.3rem) !important;
        line-height: .95 !important;
    }

    #layar_aktif.score-final-visible #row_juri_scores.judge-count-3 .juri-subtotal-small {
        margin-top: clamp(5px, .65vh, 8px) !important;
        font-size: clamp(.58rem, .9vh, .72rem) !important;
    }

    /* 5 JURI: tetap satu baris dan compact seperti display pertandingan. */
    #layar_aktif.score-final-visible #row_juri_scores.judge-count-5 .juri-card {
        width: 100% !important;
        min-height: 0 !important;
        padding: 4px 4px 3px !important;
        border-radius: 9px !important;
        display: block !important;
    }

    /* Pada mode 3 juri, area hero boleh sedikit lebih lapang karena footer lebih pendek. */
    #layar_aktif.score-final-visible.judge-layout-3:not(.mode-beregu) .score-summary-with-photo {
        min-height: 390px !important;
    }

    #layar_aktif.score-final-visible.judge-layout-3:not(.mode-beregu) .score-total-content #val_total_akhir {
        font-size: clamp(9rem, 20vh, 14rem) !important;
    }

    #layar_aktif.score-final-visible.judge-layout-5:not(.mode-beregu) .score-summary-with-photo {
        min-height: 360px !important;
    }

    /* Laptop / browser bar: pertahankan komposisi tanpa scroll. */
    @media (max-height: 800px) and (min-width: 769px) {
        #layar_aktif.score-final-visible #row_juri_scores.judge-count-3 .juri-card {
            min-height: 96px !important;
            padding: 6px 8px !important;
        }
        #layar_aktif.score-final-visible #row_juri_scores.judge-count-3 .juri-kt-value {
            font-size: clamp(1.15rem, 2.8vh, 1.75rem) !important;
        }
        #layar_aktif.score-final-visible.judge-layout-3:not(.mode-beregu) .score-summary-with-photo,
        #layar_aktif.score-final-visible.judge-layout-5:not(.mode-beregu) .score-summary-with-photo {
            min-height: 300px !important;
        }
    }

    @media (max-width: 768px) {
        #layar_aktif.score-final-visible #row_juri_scores.judge-count-3 {
            grid-template-columns: repeat(3, minmax(0, 1fr)) !important;
            gap: 5px !important;
        }
        #layar_aktif.score-final-visible #row_juri_scores.judge-count-5 {
            grid-template-columns: repeat(5, minmax(0, 1fr)) !important;
            gap: 3px !important;
        }
    }



    /* =========================================================
       V10.24 — LARGER PROPORTIONAL ATHLETE PHOTOS
       ---------------------------------------------------------
       PRESENTATION ONLY.
       Memperbesar portrait peserta pada panel hasil Embu agar
       komposisinya seimbang dengan TOTAL AKHIR, baik 3 maupun 5 juri.
       Tidak mengubah data, hitungan, API, polling, atau pengesahan.
       ========================================================= */

    /* Area foto diberi porsi lebih layak pada layar desktop/TV. */
    #layar_aktif.score-final-visible:not(.mode-beregu) .score-hero-layout {
        grid-template-columns: clamp(260px, 24vw, 340px) minmax(0, 1fr) !important;
        gap: clamp(18px, 2vw, 30px) !important;
    }

    #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot {
        width: clamp(260px, 24vw, 340px) !important;
        min-width: clamp(260px, 24vw, 340px) !important;
        height: clamp(270px, 34vh, 355px) !important;
        padding: 4px 14px 4px 4px !important;
    }

    #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-athletes {
        gap: clamp(10px, 1vw, 16px) !important;
    }

    /* Embu perorangan / tandoku: satu portrait besar. */
    #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-athletes.layout-single .identity-athlete,
    #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-athletes.layout-single .identity-athlete-large {
        width: clamp(185px, 14.5vw, 230px) !important;
        height: clamp(245px, 30vh, 310px) !important;
        border-radius: 18px !important;
        border-width: 3px !important;
    }

    /* Embu berpasangan: dua portrait diperbesar dan tetap muat sejajar. */
    #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-athletes.layout-pair {
        gap: clamp(10px, .9vw, 15px) !important;
    }

    #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-athletes.layout-pair .identity-athlete,
    #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-athletes.layout-pair .identity-athlete-large {
        width: clamp(112px, 9.2vw, 142px) !important;
        height: clamp(155px, 21vh, 205px) !important;
        border-radius: 15px !important;
        border-width: 3px !important;
    }

    /* 3 juri punya ruang hero lebih luas: foto boleh sedikit lebih besar lagi. */
    #layar_aktif.score-final-visible.judge-layout-3:not(.mode-beregu) .score-hero-layout {
        grid-template-columns: clamp(285px, 26vw, 370px) minmax(0, 1fr) !important;
    }

    #layar_aktif.score-final-visible.judge-layout-3:not(.mode-beregu) #score_media_slot {
        width: clamp(285px, 26vw, 370px) !important;
        min-width: clamp(285px, 26vw, 370px) !important;
        height: clamp(285px, 36vh, 375px) !important;
    }

    #layar_aktif.score-final-visible.judge-layout-3:not(.mode-beregu) #score_media_slot .identity-athletes.layout-pair .identity-athlete,
    #layar_aktif.score-final-visible.judge-layout-3:not(.mode-beregu) #score_media_slot .identity-athletes.layout-pair .identity-athlete-large {
        width: clamp(122px, 9.8vw, 152px) !important;
        height: clamp(168px, 22.5vh, 218px) !important;
    }

    /* Laptop 1366x768 / browser dengan toolbar: tetap proporsional tanpa mendorong panel keluar viewport. */
    @media (max-height: 800px) and (min-width: 769px) {
        #layar_aktif.score-final-visible:not(.mode-beregu) .score-hero-layout,
        #layar_aktif.score-final-visible.judge-layout-3:not(.mode-beregu) .score-hero-layout {
            grid-template-columns: clamp(230px, 21vw, 285px) minmax(0, 1fr) !important;
            gap: 16px !important;
        }

        #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot,
        #layar_aktif.score-final-visible.judge-layout-3:not(.mode-beregu) #score_media_slot {
            width: clamp(230px, 21vw, 285px) !important;
            min-width: clamp(230px, 21vw, 285px) !important;
            height: 225px !important;
        }

        #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-athletes.layout-single .identity-athlete,
        #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-athletes.layout-single .identity-athlete-large {
            width: 150px !important;
            height: 202px !important;
        }

        #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-athletes.layout-pair .identity-athlete,
        #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-athletes.layout-pair .identity-athlete-large,
        #layar_aktif.score-final-visible.judge-layout-3:not(.mode-beregu) #score_media_slot .identity-athletes.layout-pair .identity-athlete,
        #layar_aktif.score-final-visible.judge-layout-3:not(.mode-beregu) #score_media_slot .identity-athletes.layout-pair .identity-athlete-large {
            width: 102px !important;
            height: 140px !important;
        }
    }

    /* Mobile tetap mengikuti layout responsif existing. */
    @media (max-width: 768px) {
        #layar_aktif.score-final-visible:not(.mode-beregu) .score-hero-layout,
        #layar_aktif.score-final-visible.judge-layout-3:not(.mode-beregu) .score-hero-layout {
            grid-template-columns: 1fr !important;
        }

        #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot,
        #layar_aktif.score-final-visible.judge-layout-3:not(.mode-beregu) #score_media_slot {
            width: 100% !important;
            min-width: 0 !important;
            height: auto !important;
            border-right: 0 !important;
            padding-right: 0 !important;
        }
    }



    /* =========================================================
       V10.25 — KARTU JURI MODEL K / T
       PRESENTATION ONLY — TIDAK MENGUBAH LOGIKA NILAI
       ========================================================= */
    #layar_aktif.score-final-visible #row_juri_scores .juri-kt-inline-v1025 {
        display: grid !important;
        grid-template-columns: minmax(0,1fr) auto minmax(0,1fr) !important;
        align-items: center !important;
        justify-items: center !important;
        gap: clamp(5px,.55vw,10px) !important;
        width: 100% !important;
        margin: clamp(3px,.45vh,6px) 0 0 !important;
        padding: 0 !important;
        background: transparent !important;
        border: 0 !important;
    }

    #layar_aktif.score-final-visible #row_juri_scores .juri-kt-inline-v1025 .juri-kt-value-v1025 {
        width: 100% !important;
        text-align: center !important;
        font-variant-numeric: tabular-nums !important;
        font-size: clamp(1.55rem,3.25vh,2.35rem) !important;
        line-height: .95 !important;
        font-weight: 1000 !important;
        color: #f8fafc !important;
        letter-spacing: -.025em !important;
    }

    #layar_aktif.score-final-visible #row_juri_scores .juri-kt-inline-v1025 .juri-kt-slash-v1025 {
        color: #64748b !important;
        font-size: clamp(1.25rem,2.65vh,1.85rem) !important;
        line-height: 1 !important;
        font-weight: 800 !important;
    }

    #layar_aktif.score-final-visible #row_juri_scores .juri-kt-caption-v1025 {
        margin-top: 3px !important;
        color: #64748b !important;
        font-size: clamp(.58rem,.95vh,.76rem) !important;
        line-height: 1 !important;
        font-weight: 950 !important;
        letter-spacing: .14em !important;
        text-transform: uppercase !important;
        text-align: center !important;
    }

    /* K = nilai utama 10 komponen, sedikit lebih kuat daripada T. */
    #layar_aktif.score-final-visible #row_juri_scores .juri-k-value-v1025 {
        color: #ffffff !important;
    }
    #layar_aktif.score-final-visible #row_juri_scores .juri-t-value-v1025 {
        color: #cbd5e1 !important;
    }

    /* Status coret tetap berlaku pada K dan T, tetapi tidak ada TOTAL duplikat. */
    #layar_aktif.score-final-visible #row_juri_scores .juri-kt-inline-v1025.val-dianulir {
        opacity: .48 !important;
        text-decoration: line-through !important;
        text-decoration-color: #ef4444 !important;
        text-decoration-thickness: 3px !important;
    }

    /* Mode 3 Juri: kartu lebih lebar, angka K/T lebih besar. */
    #layar_aktif.score-final-visible #row_juri_scores.judge-count-3 .juri-kt-inline-v1025 .juri-kt-value-v1025 {
        font-size: clamp(2.15rem,4.55vh,3.35rem) !important;
    }
    #layar_aktif.score-final-visible #row_juri_scores.judge-count-3 .juri-kt-inline-v1025 .juri-kt-slash-v1025 {
        font-size: clamp(1.65rem,3.45vh,2.45rem) !important;
    }
    #layar_aktif.score-final-visible #row_juri_scores.judge-count-3 .juri-kt-caption-v1025 {
        font-size: clamp(.68rem,1.08vh,.86rem) !important;
        margin-top: 5px !important;
    }

    /* Judul kartu Juri ikut diperbesar agar seimbang dengan angka K / T. */
    #layar_aktif.score-final-visible #row_juri_scores .juri-title {
        font-size: clamp(.72rem,1.25vh,.96rem) !important;
        margin-bottom: 4px !important;
        letter-spacing: .08em !important;
    }
    #layar_aktif.score-final-visible #row_juri_scores.judge-count-3 .juri-title {
        font-size: clamp(.9rem,1.55vh,1.12rem) !important;
    }

    /* Mode 5 Juri: tetap compact agar 5 kartu muat satu baris. */
    #layar_aktif.score-final-visible #row_juri_scores.judge-count-5 .juri-kt-inline-v1025 {
        gap: clamp(3px,.32vw,6px) !important;
    }
    #layar_aktif.score-final-visible #row_juri_scores.judge-count-5 .juri-kt-inline-v1025 .juri-kt-value-v1025 {
        font-size: clamp(1.45rem,2.85vh,1.95rem) !important;
    }

    @media (max-height: 768px) {
        #layar_aktif.score-final-visible #row_juri_scores .juri-kt-inline-v1025 {
            margin-top: 1px !important;
            gap: 3px !important;
        }
        #layar_aktif.score-final-visible #row_juri_scores .juri-kt-inline-v1025 .juri-kt-value-v1025 {
            font-size: 1.25rem !important;
        }
        #layar_aktif.score-final-visible #row_juri_scores.judge-count-3 .juri-kt-inline-v1025 .juri-kt-value-v1025 {
            font-size: 1.75rem !important;
        }
        #layar_aktif.score-final-visible #row_juri_scores .juri-kt-caption-v1025 {
            font-size: .52rem !important;
        }
    }


    /* =========================================================
       V10.27 — EVENT BRANDING HEADER
       Logo kejuaraan + nama event + logo penyelenggara.
       PRESENTATION ONLY.
       ========================================================= */
    .tv-header.event-branding-header {
        padding: 8px 18px !important;
        min-height: 76px;
        background:
            radial-gradient(circle at 50% -50%, rgba(59,130,246,.13), transparent 52%),
            linear-gradient(180deg, rgba(12,20,35,.99), rgba(7,13,24,.98));
        border-bottom: 1px solid rgba(96,165,250,.20);
    }

    .event-header-grid {
        display: grid;
        grid-template-columns: minmax(180px, .82fr) minmax(420px, 2.2fr) minmax(250px, 1fr);
        align-items: center;
        gap: 14px;
        width: 100%;
    }

    .event-brand-left {
        display: flex;
        align-items: center;
        gap: 11px;
        min-width: 0;
    }

    .event-main-logo-wrap {
        width: 58px;
        height: 58px;
        flex: 0 0 58px;
        display: grid;
        place-items: center;
        padding: 5px;
        border-radius: 14px;
        background: rgba(2,6,23,.70);
        border: 1px solid rgba(148,163,184,.20);
        box-shadow: inset 0 1px 0 rgba(255,255,255,.04), 0 8px 20px rgba(0,0,0,.24);
    }

    .event-main-logo {
        width: 100%;
        height: 100%;
        object-fit: contain;
    }

    .event-court-stack { min-width: 0; line-height: 1.05; }
    .event-court-stack .event-court-label {
        display: block;
        color: #64748b;
        font-size: .55rem;
        font-weight: 950;
        letter-spacing: .18em;
        text-transform: uppercase;
        margin-bottom: 4px;
    }
    .event-court-stack .event-court-value {
        color: #f8fafc;
        font-size: clamp(.86rem,1.3vw,1.08rem);
        font-weight: 1000;
        letter-spacing: .04em;
        white-space: nowrap;
    }

    .event-brand-center {
        min-width: 0;
        text-align: center;
        padding: 0 8px;
    }

    .event-name-display {
        color: #f8fafc;
        font-size: clamp(1.08rem, 2.05vw, 1.72rem);
        line-height: 1.04;
        font-weight: 1000;
        letter-spacing: .025em;
        text-transform: uppercase;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
        text-shadow: 0 4px 18px rgba(0,0,0,.42);
    }

    .event-match-line {
        margin-top: 5px;
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        min-width: 0;
    }

    .event-match-kicker {
        color: #60a5fa;
        font-size: .56rem;
        font-weight: 950;
        letter-spacing: .16em;
        text-transform: uppercase;
        flex: 0 0 auto;
    }

    .event-match-dot {
        width: 4px; height: 4px; border-radius: 50%;
        background: #334155;
        flex: 0 0 auto;
    }

    .event-branding-header #tv_kategori {
        min-width: 0;
        margin: 0 !important;
        color: #cbd5e1 !important;
        font-size: clamp(.72rem, 1.25vw, 1rem) !important;
        font-weight: 900 !important;
        line-height: 1.05;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
        text-shadow: none;
    }

    .event-brand-right {
        display: flex;
        align-items: center;
        justify-content: flex-end;
        gap: 9px;
        min-width: 0;
    }

    .organizer-logo-group {
        display: flex;
        align-items: center;
        justify-content: flex-end;
        gap: 6px;
        min-width: 0;
    }

    .organizer-logo-chip {
        width: 44px;
        height: 44px;
        flex: 0 0 44px;
        padding: 4px;
        display: grid;
        place-items: center;
        border-radius: 11px;
        background: rgba(248,250,252,.96);
        border: 1px solid rgba(255,255,255,.40);
        box-shadow: 0 7px 16px rgba(0,0,0,.24);
        overflow: hidden;
    }

    .organizer-logo-chip img {
        width: 100%;
        height: 100%;
        object-fit: contain;
    }

    .event-live-stack {
        display: flex;
        flex-direction: column;
        align-items: flex-end;
        gap: 5px;
        flex: 0 0 auto;
    }

    .event-live-stack .badge-live {
        padding: 6px 10px !important;
        font-size: .64rem !important;
        border-radius: 999px;
        white-space: nowrap;
    }

    .event-live-stack .event-official-label {
        color: #64748b;
        font-size: .50rem;
        font-weight: 900;
        letter-spacing: .12em;
        text-transform: uppercase;
        white-space: nowrap;
    }

    @media (max-width: 1100px) {
        .event-header-grid {
            grid-template-columns: minmax(145px,.78fr) minmax(300px,2fr) minmax(200px,.95fr);
            gap: 8px;
        }
        .event-main-logo-wrap { width: 48px; height: 48px; flex-basis: 48px; }
        .organizer-logo-chip { width: 36px; height: 36px; flex-basis: 36px; }
        .event-live-stack .event-official-label { display:none; }
    }

    @media (max-width: 768px) {
        .tv-header.event-branding-header { padding: 6px 8px !important; min-height: 64px; }
        .event-header-grid { grid-template-columns: auto minmax(0,1fr) auto; gap: 7px; }
        .event-main-logo-wrap { width: 40px; height: 40px; flex-basis: 40px; border-radius: 10px; }
        .event-court-stack .event-court-label { display:none; }
        .event-court-stack .event-court-value { font-size:.68rem; }
        .event-name-display { font-size: clamp(.76rem,3vw,1rem); }
        .event-match-kicker, .event-match-dot { display:none; }
        .event-branding-header #tv_kategori { font-size:.62rem !important; }
        .organizer-logo-chip { width: 30px; height: 30px; flex-basis: 30px; padding:3px; border-radius:8px; }
        .organizer-logo-group .organizer-logo-chip:nth-child(n+3) { display:none; }
        .event-live-stack .badge-live { font-size:.52rem !important; padding:5px 7px !important; }
        .event-brand-left { gap:6px; }
        .event-brand-right { gap:5px; }
    }


    /* =========================================================
       V10.28 - KONTRAS VISUAL JURI DICORET
       PRESENTATION ONLY — tidak mengubah perhitungan/polling.
       Kartu Juri yang nilainya dicoret diberi blok merah kontras
       agar langsung terbaca dari jarak layar TV.
       ========================================================= */
    #layar_aktif.score-final-visible #row_juri_scores .juri-card.juri-card-dicoret {
        position: relative !important;
        overflow: hidden !important;
        opacity: 1 !important;
        background:
            linear-gradient(180deg, rgba(127,29,29,.94) 0%, rgba(69,10,10,.96) 100%) !important;
        border: 2px solid #ef4444 !important;
        box-shadow:
            0 0 0 1px rgba(254,202,202,.16) inset,
            0 10px 26px rgba(239,68,68,.28) !important;
    }

    /* Pita penanda di atas kartu yang dicoret. */
    #layar_aktif.score-final-visible #row_juri_scores .juri-card.juri-card-dicoret::before {
        content: 'DICORET' !important;
        position: absolute !important;
        top: 0 !important;
        right: 0 !important;
        z-index: 3 !important;
        padding: 4px 9px !important;
        border-radius: 0 0 0 9px !important;
        background: #ef4444 !important;
        color: #fff !important;
        font-size: clamp(.48rem,.78vh,.64rem) !important;
        line-height: 1 !important;
        font-weight: 1000 !important;
        letter-spacing: .10em !important;
        text-decoration: none !important;
        box-shadow: 0 4px 12px rgba(0,0,0,.24) !important;
    }

    #layar_aktif.score-final-visible #row_juri_scores .juri-card.juri-card-dicoret .juri-title {
        color: #fecaca !important;
        padding-right: 44px !important;
    }

    /* V10.29 — angka K/T pada Juri DICORET harus tetap terbaca penuh.
       Penanda coret cukup melalui blok merah + badge, bukan garis yang menutup angka. */
    #layar_aktif.score-final-visible #row_juri_scores .juri-card.juri-card-dicoret .juri-kt-inline-v1025,
    #layar_aktif.score-final-visible #row_juri_scores .juri-card.juri-card-dicoret .juri-kt-inline-v1025.val-dianulir {
        opacity: 1 !important;
        padding: 6px 8px !important;
        border-radius: 10px !important;
        background: rgba(255,255,255,.96) !important;
        border: 2px solid rgba(254,202,202,.95) !important;
        text-decoration: none !important;
        filter: none !important;
    }

    #layar_aktif.score-final-visible #row_juri_scores .juri-card.juri-card-dicoret .juri-k-value-v1025,
    #layar_aktif.score-final-visible #row_juri_scores .juri-card.juri-card-dicoret .juri-t-value-v1025,
    #layar_aktif.score-final-visible #row_juri_scores .juri-card.juri-card-dicoret .juri-kt-slash-v1025 {
        opacity: 1 !important;
        color: #111827 !important;
        text-decoration: none !important;
        text-shadow: none !important;
        -webkit-text-stroke: 0 !important;
    }

    #layar_aktif.score-final-visible #row_juri_scores .juri-card.juri-card-dicoret .juri-kt-caption-v1025 {
        color: #fecaca !important;
    }

    /* V10.32 — garis coret diagonal merah 50% transparan.
       Dibuat benar-benar diagonal dan cukup kontras,
       namun tetap semi-transparan agar angka K / T tetap terbaca jelas. */
    #layar_aktif.score-final-visible #row_juri_scores .juri-card.juri-card-dicoret::after {
        content: '' !important;
        position: absolute !important;
        z-index: 2 !important;
        left: -10% !important;
        top: 50% !important;
        width: 130% !important;
        height: 6px !important;
        transform: translateY(-50%) rotate(-16deg) !important;
        transform-origin: center !important;
        pointer-events: none !important;
        border-radius: 999px !important;
        background: rgba(239,68,68,.50) !important;
        box-shadow:
            0 0 0 1px rgba(254,202,202,.16),
            0 1px 3px rgba(0,0,0,.20) !important;
    }

    /* Sedikit glow saat layar besar, tetap ringan karena statis. */
    @media (min-width: 1000px) {
        #layar_aktif.score-final-visible #row_juri_scores .juri-card.juri-card-dicoret {
            box-shadow:
                0 0 0 1px rgba(254,202,202,.16) inset,
                0 12px 30px rgba(239,68,68,.32),
                0 0 22px rgba(239,68,68,.12) !important;
        }
    }


    /* =========================================================
       SAFE FOTO TV LEBIH BESAR — PRESENTATION ONLY
       Hanya memperbesar media peserta pada mode hasil/nilai disahkan.
       Tidak mengubah scoring, polling, ranking, winner, standby, atau database.
       ========================================================= */
    #layar_aktif.score-final-visible .foto-container {
        height: clamp(145px, 20vh, 200px) !important;
        margin: 2px auto 4px !important;
    }

    #layar_aktif.score-final-visible .identity-athletes.layout-single .identity-athlete,
    #layar_aktif.score-final-visible .identity-athletes.layout-single .identity-athlete-large {
        width: clamp(108px, 13.5vh, 145px) !important;
        height: clamp(138px, 17.2vh, 184px) !important;
    }

    #layar_aktif.score-final-visible .identity-athletes.layout-pair .identity-athlete,
    #layar_aktif.score-final-visible .identity-athletes.layout-pair .identity-athlete-large {
        width: clamp(94px, 11.8vh, 126px) !important;
        height: clamp(122px, 15.2vh, 162px) !important;
    }

    #layar_aktif.score-final-visible .identity-athletes.layout-team .identity-athlete,
    #layar_aktif.score-final-visible .identity-athletes.layout-team .identity-athlete-large {
        width: clamp(66px, 8.6vh, 88px) !important;
        height: clamp(86px, 11.2vh, 114px) !important;
    }

    /* Laptop/TV dengan tinggi layar terbatas tetap lebih besar dari versi sebelumnya. */
    @media (max-height: 820px) and (min-width: 769px) {
        #layar_aktif.score-final-visible .foto-container {
            height: clamp(122px, 17vh, 156px) !important;
        }
        #layar_aktif.score-final-visible .identity-athletes.layout-single .identity-athlete,
        #layar_aktif.score-final-visible .identity-athletes.layout-single .identity-athlete-large {
            width: clamp(94px, 12vh, 122px) !important;
            height: clamp(118px, 15vh, 150px) !important;
        }
        #layar_aktif.score-final-visible .identity-athletes.layout-pair .identity-athlete,
        #layar_aktif.score-final-visible .identity-athletes.layout-pair .identity-athlete-large {
            width: clamp(82px, 10.4vh, 104px) !important;
            height: clamp(104px, 13.3vh, 132px) !important;
        }
        #layar_aktif.score-final-visible .identity-athletes.layout-team .identity-athlete,
        #layar_aktif.score-final-visible .identity-athletes.layout-team .identity-athlete-large {
            width: clamp(58px, 7.4vh, 74px) !important;
            height: clamp(74px, 9.5vh, 94px) !important;
        }
    }


    /* =========================================================
       SAFE FOTO TV SANGAT BESAR — TARGET AREA KIRI HERO
       Khusus hasil Embu non-beregu, terutama berpasangan.
       PRESENTATION ONLY — tidak mengubah scoring/polling/ranking/database.
       ========================================================= */
    #layar_aktif.score-final-visible:not(.mode-beregu) .score-hero-layout {
        grid-template-columns: clamp(430px, 39vw, 575px) minmax(0, 1fr) !important;
        gap: clamp(18px, 1.8vw, 28px) !important;
        align-items: center !important;
    }

    #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot {
        width: clamp(430px, 39vw, 575px) !important;
        min-width: clamp(430px, 39vw, 575px) !important;
        height: clamp(330px, 43vh, 430px) !important;
        padding: 8px 18px 8px 8px !important;
        display: flex !important;
        align-items: center !important;
        justify-content: center !important;
    }

    #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-stage,
    #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-stage-large {
        width: 100% !important;
        height: 100% !important;
        min-height: 0 !important;
        padding: 10px 14px !important;
        display: flex !important;
        align-items: center !important;
        justify-content: center !important;
    }

    #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-athletes.layout-pair {
        width: 100% !important;
        height: 100% !important;
        gap: clamp(18px, 1.5vw, 26px) !important;
        align-items: center !important;
        justify-content: center !important;
    }

    #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-athletes.layout-pair .identity-athlete,
    #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-athletes.layout-pair .identity-athlete-large {
        width: clamp(185px, 15.5vw, 225px) !important;
        height: clamp(270px, 35vh, 320px) !important;
        border-radius: 20px !important;
        border-width: 4px !important;
        object-fit: cover !important;
        object-position: center top !important;
    }

    /* Perorangan ikut dibuat seimbang dengan luas area hero kiri. */
    #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-athletes.layout-single .identity-athlete,
    #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-athletes.layout-single .identity-athlete-large {
        width: clamp(220px, 18vw, 270px) !important;
        height: clamp(300px, 39vh, 355px) !important;
        border-radius: 22px !important;
        border-width: 4px !important;
    }

    /* 1366x768 / laptop: tetap sebesar area contoh, namun tidak menabrak kartu Juri. */
    @media (max-height: 820px) and (min-width: 769px) {
        #layar_aktif.score-final-visible:not(.mode-beregu) .score-hero-layout {
            grid-template-columns: clamp(390px, 36vw, 500px) minmax(0, 1fr) !important;
            gap: 16px !important;
        }
        #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot {
            width: clamp(390px, 36vw, 500px) !important;
            min-width: clamp(390px, 36vw, 500px) !important;
            height: 330px !important;
        }
        #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-athletes.layout-pair .identity-athlete,
        #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-athletes.layout-pair .identity-athlete-large {
            width: clamp(170px, 14vw, 205px) !important;
            height: clamp(245px, 32vh, 285px) !important;
        }
        #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-athletes.layout-single .identity-athlete,
        #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-athletes.layout-single .identity-athlete-large {
            width: clamp(205px, 17vw, 245px) !important;
            height: clamp(275px, 35vh, 315px) !important;
        }
    }

    @media (max-width: 768px) {
        #layar_aktif.score-final-visible:not(.mode-beregu) .score-hero-layout {
            grid-template-columns: 1fr !important;
        }
        #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot {
            width: 100% !important;
            min-width: 0 !important;
            height: auto !important;
        }
    }


    /* =========================================================
       SAFE LOGO KONTINGEN PADA HERO FOTO BESAR — PRESENTATION ONLY
       Memunculkan kembali logo kontingen tanpa mengecilkan foto.
       ========================================================= */
    #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-stage,
    #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-stage-large {
        position: relative !important;
    }

    #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-logo-corner,
    #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-stage-large .identity-logo-corner {
        display: block !important;
        position: absolute !important;
        z-index: 20 !important;
        top: 14px !important;
        left: 14px !important;
        width: clamp(58px, 5.2vw, 78px) !important;
        height: clamp(58px, 5.2vw, 78px) !important;
        object-fit: contain !important;
        object-position: center !important;
        padding: 6px !important;
        border-radius: 14px !important;
        background: rgba(8,15,27,.92) !important;
        border: 2px solid rgba(255,255,255,.28) !important;
        box-shadow: 0 8px 22px rgba(0,0,0,.38) !important;
        transform: none !important;
        opacity: 1 !important;
    }

    @media (max-height: 820px) and (min-width: 769px) {
        #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-logo-corner,
        #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-stage-large .identity-logo-corner {
            top: 10px !important;
            left: 10px !important;
            width: 62px !important;
            height: 62px !important;
            padding: 5px !important;
        }
    }

    @media (max-width: 768px) {
        #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-logo-corner,
        #layar_aktif.score-final-visible:not(.mode-beregu) #score_media_slot .identity-stage-large .identity-logo-corner {
            top: 8px !important;
            left: 8px !important;
            width: 48px !important;
            height: 48px !important;
            border-radius: 10px !important;
            padding: 4px !important;
        }
    }


    /* =========================================================
       V10.33 — EVENT NAME FULL DISPLAY
       PRESENTATION ONLY:
       - Nama kejuaraan tidak lagi dipotong dengan ellipsis.
       - Judul panjang boleh turun maksimal 2 baris.
       - Court, logo, LIVE ARENA, scoring, polling, ranking, winner,
         standby, dan seluruh fungsi existing tidak diubah.
       ========================================================= */
    .event-brand-center {
        min-width: 0 !important;
        overflow: visible !important;
    }

    .event-name-display {
        white-space: normal !important;
        overflow: visible !important;
        text-overflow: clip !important;
        display: -webkit-box !important;
        -webkit-box-orient: vertical !important;
        -webkit-line-clamp: 2;
        line-clamp: 2;
        max-width: 100% !important;
        font-size: clamp(.95rem, 1.65vw, 1.48rem) !important;
        line-height: 1.02 !important;
        letter-spacing: .018em !important;
        overflow-wrap: anywhere;
        text-wrap: balance;
    }

    @media (min-width: 1200px) {
        .event-header-grid {
            grid-template-columns: minmax(165px,.72fr) minmax(0,2.55fr) minmax(230px,.92fr) !important;
        }
        .tv-header.event-branding-header {
            min-height: 80px !important;
        }
    }

    @media (max-width: 1100px) {
        .event-name-display {
            font-size: clamp(.82rem, 1.8vw, 1.18rem) !important;
            line-height: 1.02 !important;
        }
    }

    @media (max-width: 768px) {
        .event-name-display {
            font-size: clamp(.68rem, 2.8vw, .92rem) !important;
            line-height: 1.02 !important;
            -webkit-line-clamp: 2;
            line-clamp: 2;
        }
    }



    /* V10.38: timer hanya di tengah panel Randori. ID dan JS V10.37 tetap. */
    #tv-match-timer-v1036[hidden]{display:none!important}
    #layar_randori #tv-match-timer-v1036{box-sizing:border-box;flex:0 0 auto;width:100%;max-width:220px;min-width:0;padding:clamp(8px,1.4vh,18px) 4px;border:1px solid rgba(96,165,250,.28);border-radius:16px;background:#080f1d;text-align:center;line-height:1.05;box-shadow:0 8px 26px rgba(0,0,0,.25);}
    #tv-match-timer-v1036 .tv-timer-caption-v1038{font-size:clamp(.65rem,1vw,.95rem);font-weight:900;letter-spacing:.15em;color:#94a3b8;margin-bottom:8px;}
    #tv-match-timer-value-v1036{font:900 clamp(1.25rem,3.4vw,4.25rem)/1.05 ui-monospace,Consolas,monospace;letter-spacing:-.025em;color:#f8fafc;font-variant-numeric:tabular-nums;white-space:nowrap;}
    #tv-match-timer-v1036[data-state="run"] #tv-match-timer-value-v1036{color:#6ee7b7}
    #tv-match-timer-v1036[data-state="pause"] #tv-match-timer-value-v1036{color:#fbbf24}
    #tv-match-timer-v1036[data-state="wait"] #tv-match-timer-value-v1036{color:#94a3b8}
    #tv-match-timer-status-v1036{font-size:clamp(.48rem,.85vw,.8rem);font-weight:800;color:#a5b4c7;letter-spacing:.04em;margin-top:8px;overflow-wrap:anywhere;}
    #layar_randori #tv-match-timer-v1036:not([hidden]) + .randori-vs-badge{display:none!important}
    @media(max-width:768px){
        #layar_randori #tv-match-timer-v1036{width:auto;min-width:112px;max-width:200px;padding:8px 12px;}
        #tv-match-timer-value-v1036{font-size:clamp(1.6rem,5vw,2.4rem)}
        #tv-match-timer-status-v1036{font-size:.58rem}
    }

</style>
</head>
<body>
<?php if (isset($_GET['debug_standby']) && $_GET['debug_standby'] === '1'): ?>
<div style="position:fixed;z-index:99999;left:10px;bottom:10px;background:#020617;color:#fff;border:1px solid #475569;padding:8px 10px;border-radius:8px;font:12px/1.35 monospace;opacity:.94">
    STANDBY DEBUG V10.1<br>
    Mode: <?= htmlspecialchars($tv_standby_mode) ?><br>
    Video: <?= htmlspecialchars($tv_standby_video !== '' ? $tv_standby_video : '-') ?>
</div>
<?php endif; ?>

<?php if (isset($_GET['debug_logo']) && $_GET['debug_logo'] === '1'): ?>
<div id="logo_debug_box" style="position:fixed;z-index:99999;right:10px;top:10px;background:#111827;color:#fff;border:1px solid #475569;padding:8px 10px;border-radius:8px;font:12px/1.3 monospace;opacity:.92">
LOGO DEBUG V9 AKTIF
</div>
<?php endif; ?>

    <!-- KOP LAYAR TV — V10.27 Event Branding Header -->
    <div class="container-fluid tv-header event-branding-header">
        <div class="event-header-grid">

            <div class="event-brand-left">
                <div class="event-main-logo-wrap" title="Logo Kejuaraan">
                    <img src="<?= htmlspecialchars($tv_event_logo, ENT_QUOTES, 'UTF-8') ?>"
                         class="event-main-logo"
                         alt="Logo Kejuaraan"
                         onerror="this.onerror=null;this.src=<?= htmlspecialchars(json_encode($tv_event_logo_fallback), ENT_QUOTES, 'UTF-8') ?>;">
                </div>
                <div class="event-court-stack">
                    <span class="event-court-label">Arena Assignment</span>
                    <span class="event-court-value">COURT <?= (int)$court_id ?></span>
                </div>
            </div>

            <div class="event-brand-center">
                <div class="event-name-display" title="<?= htmlspecialchars($tv_event_name, ENT_QUOTES, 'UTF-8') ?>">
                    <?= htmlspecialchars($tv_event_name, ENT_QUOTES, 'UTF-8') ?>
                </div>
                <div class="event-match-line">
                    <span class="event-match-kicker">Official Match Display</span>
                    <span class="event-match-dot"></span>
                    <h3 id="tv_kategori">-</h3>
                </div>
            </div>

            <div class="event-brand-right">
                <?php if (!empty($tv_organizer_logos)): ?>
                    <div class="organizer-logo-group" aria-label="Logo Penyelenggara">
                        <?php foreach ($tv_organizer_logos as $orgLogo): ?>
                            <div class="organizer-logo-chip" title="Logo Penyelenggara">
                                <img src="<?= htmlspecialchars((string)($orgLogo['path'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" alt="Logo Penyelenggara">
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <div class="event-live-stack">
                    <span class="badge-live"><span class="pulse-dot"></span> LIVE ARENA</span>
                    <span class="event-official-label">MassKenshi · Official</span>
                </div>
            </div>

        </div>
    </div>

    <!-- AREA TAMPILAN UTAMA -->
    <div class="container-fluid text-center pb-5" id="main_display">
        
        <!-- UI 1: LAYAR STANDBY -->
        <div class="standby-screen" id="layar_standby">
            <div class="standby-video-wrap" id="standby_video_wrap">
                <video id="standby_video"
                       class="standby-video"
                       muted
                       loop
                       autoplay
                       playsinline
                       preload="auto"
                       <?= $tv_standby_video !== '' ? 'src="'.htmlspecialchars($tv_standby_video, ENT_QUOTES, 'UTF-8').'?v='.(string)@filemtime(__DIR__.'/'.ltrim($tv_standby_video,'/')).'"' : '' ?>></video>
            </div>

            <div class="standby-branding-content" id="standby_branding_content">
                <img src="<?= htmlspecialchars($tv_event_logo, ENT_QUOTES, 'UTF-8') ?>" class="logo-standby" id="logo_standby_img" alt="Logo Kejuaraan" onerror="this.onerror=null;this.src=<?= htmlspecialchars(json_encode($tv_event_logo_fallback), ENT_QUOTES, 'UTF-8') ?>;">
                <div class="broadcast-standby-kicker" id="standby_kicker"><span class="randori-live-dot"></span> <span id="standby_kicker_text">COURT <?= (int)$court_id ?> · ARENA READY</span></div>
                <h1 class="broadcast-standby-title" id="standby_title"><?= htmlspecialchars($tv_event_name, ENT_QUOTES, 'UTF-8') ?></h1>
                <div class="broadcast-standby-subtitle" id="standby_subtitle"><?= htmlspecialchars($tv_event_location, ENT_QUOTES, 'UTF-8') ?></div>
                <div class="broadcast-standby-waiting" id="standby_waiting">MENUNGGU PERTANDINGAN BERIKUTNYA</div>
            </div>
        </div>

        <!-- UI 2: LAYAR ATLET DIPANGGIL & LIVE SCORE WASIT (EMBU) -->
        <div id="layar_aktif" style="display: none;">
            <div class="foto-container" id="container_foto"></div>
            
            <div class="pita-badge embu-neutral-label" id="label_pita">PESERTA</div>
            <div class="nama-atlet" id="nama_atlet">-</div>
            <div class="nama-kontingen" id="nama_kontingen">-</div>

            <div class="container max-w-5xl" id="wrapper_penilaian" style="display: none;">
                <div class="panel-skor-container">
                    <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom border-secondary">
                        <span class="fw-black text-uppercase tracking-wider text-info fs-5" id="title_sudut_skor">HASIL PENILAIAN WASIT</span>
                        <span class="badge bg-success fs-6 px-3 py-2">NILAI DISAHKAN</span>
                    </div>

                    <div class="score-content-shell" id="score_content_shell">
                        <div class="total-box score-summary-box score-summary-with-photo mt-2 mb-3">
                            <div class="score-hero-layout">
                                <div class="score-media-slot" id="score_media_slot"></div>

                                <div class="score-total-content">
                                    <div class="score-final-label">TOTAL AKHIR</div>

                                    <!-- POIN RESMI UTAMA -->
                                    <div class="score-final-used-pair">
                                        <span id="val_total_akhir">0.00</span>
                                    </div>

                                    <!-- K/T juri hanya rincian pendukung -->
                                    <div class="score-active-summary">
                                        <div class="score-active-summary-label">
                                            NILAI TOTAL WASIT YANG DIPAKAI
                                            <span class="score-summary-separator">/</span>
                                            NILAI TEKNIK WASIT YANG DIPAKAI
                                        </div>
                                        <div class="score-active-summary-value">
                                            <span id="val_total_juri_aktif">0.0</span>
                                            <span class="score-summary-slash">/</span>
                                            <span id="val_total_teknik_aktif">0.0</span>
                                        </div>
                                    </div>

                                    <div class="score-meta-row">
                                        <div>
                                            <span class="score-meta-label">NILAI MURNI</span>
                                            <span class="score-meta-value" id="val_nilai_murni">0.00</span>
                                        </div>
                                        <div>
                                            <span class="score-meta-label text-danger">DENDA (-)</span>
                                            <span class="score-meta-value text-danger" id="val_denda">0.00</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="row g-2 justify-content-center mb-1" id="row_juri_scores"></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- UI 3: RANDORI — SPORT BROADCAST PREMIUM LITE + TIMER TENGAH -->
        <div id="layar_randori" class="container my-4" style="display: none;">
            <div class="row g-3 align-items-center justify-content-center">
                <!-- PITA MERAH -->
                <div class="col-md-5">
                    <div class="winner-card-box randori-side-card side-merah">
                        <div class="randori-side-label text-danger text-uppercase">PITA MERAH</div>
                        <div class="randori-media-wrap" id="randori_container_foto_merah"></div>
                        <h3 class="randori-athlete-name text-white text-uppercase" id="randori_nama_merah">-</h3>
                        <div class="randori-contingent-name text-uppercase" id="randori_kontingen_merah">-</div>
                        <div class="randori-score-box">
                            <div class="randori-score-caption">POIN RANDORI</div>
                            <div class="display-1 text-danger" id="randori_skor_merah">0</div>
                        </div>
                    </div>
                </div>

                <div class="col-md-2 text-center">
                    <div class="randori-center-stage">
                        <div id="tv-match-timer-v1036" data-state="wait" hidden>
                            <div class="tv-timer-caption-v1038">WAKTU</div>
                            <div id="tv-match-timer-value-v1036">--:--</div>
                            <div id="tv-match-timer-status-v1036">MENUNGGU TIMER</div>
                        </div>
                        <div class="randori-vs-badge">VS</div>
                        <div class="randori-live-status"><strong><span class="randori-live-dot"></span>LIVE</strong>PERTANDINGAN BERLANGSUNG</div>
                    </div>
                </div>

                <!-- PITA PUTIH -->
                <div class="col-md-5">
                    <div class="winner-card-box randori-side-card side-putih">
                        <div class="randori-side-label text-uppercase">PITA PUTIH</div>
                        <div class="randori-media-wrap" id="randori_container_foto_putih"></div>
                        <h3 class="randori-athlete-name text-white text-uppercase" id="randori_nama_putih">-</h3>
                        <div class="randori-contingent-name text-uppercase" id="randori_kontingen_putih">-</div>
                        <div class="randori-score-box">
                            <div class="randori-score-caption">POIN RANDORI</div>
                            <div class="display-1 text-white" id="randori_skor_putih">0</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- UI 4: WINNER REVEAL V1 -->
        <div class="container max-w-6xl my-4" id="layar_pemenang" style="display: none;">
            <div class="winner-display-container">
                <div class="winner-topline">
                    <div class="trophy-badge" id="winner_reveal_icon">🏆</div>
                    <div class="winner-title-stack">
                        <div class="winner-kicker text-warning text-uppercase h5 mb-1" id="winner_reveal_kicker">PERTANDINGAN SELESAI</div>
                        <h1 class="text-white fw-black text-uppercase display-5" id="judul_pengumuman_pemenang">PEMENANG</h1>
                    </div>
                </div>

                <div id="winner_tiebreak_reason" aria-live="polite">
                    <div class="winner-tiebreak-kicker">KEPUTUSAN TIE-BREAK</div>
                    <div class="winner-tiebreak-text" id="winner_tiebreak_text"></div>
                    <div class="winner-tiebreak-metric" id="winner_tiebreak_metric"></div>
                </div>

                <div class="winner-versus-row" id="winner_versus_row">
                    <div class="winner-side-col" id="winner_merah_col">
                        <div class="winner-card-box" id="box_pemenang_merah">
                            <div id="badge_merah_tag"></div>
                            <div class="winner-media-lite" id="winner_media_merah"></div>
                            <div class="winner-side-label text-danger" id="winner_side_label_merah">PITA MERAH</div>
                            <h3 class="winner-primary-name text-white text-uppercase" id="pemenang_nama_merah">-</h3>
                            <div class="winner-secondary-name text-uppercase" id="pemenang_kontingen_merah">-</div>
                            <div class="winner-score-box">
                                <div class="winner-score-label" id="winner_score_label_merah">SKOR AKHIR</div>
                                <div class="winner-score-value text-danger" id="pemenang_skor_merah">0</div>
                            </div>
                        </div>
                    </div>

                    <div class="winner-vs-col text-center" id="winner_vs">
                        <span class="winner-vs-badge">VS</span>
                    </div>

                    <div class="winner-side-col" id="winner_putih_col">
                        <div class="winner-card-box" id="box_pemenang_putih">
                            <div id="badge_putih_tag"></div>
                            <div class="winner-media-lite" id="winner_media_putih"></div>
                            <div class="winner-side-label text-slate-300" id="winner_side_label_putih">PITA PUTIH</div>
                            <h3 class="winner-primary-name text-white text-uppercase" id="pemenang_nama_putih">-</h3>
                            <div class="winner-secondary-name text-uppercase" id="pemenang_kontingen_putih">-</div>
                            <div class="winner-score-box">
                                <div class="winner-score-label" id="winner_score_label_putih">SKOR AKHIR</div>
                                <div class="winner-score-value text-white" id="pemenang_skor_putih">0</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

    </div>

    <!-- V10.18 — PUBLISH PERINGKAT / PEMENANG EMBU -->
    <div id="embu_ranking_overlay_v1018" aria-live="polite">
        <div class="rank18-header">
            <div class="rank18-kicker">MASS KENSHI · HASIL RESMI EMBU</div>
            <div id="rank18_title">PERINGKAT</div>
            <div id="rank18_subtitle"></div>
            <div id="rank18_category"></div>
        </div>
        <div id="rank18_list"></div>
        <div class="rank18-footer">HASIL RESMI PERTANDINGAN · COURT <span id="rank18_court"></span></div>
    </div>

    <!-- INDIKATOR KONEKSI API -->
    <div class="api-status">
        <div class="status-indicator" id="api_indicator"></div>
        <span id="api_text">System Connected</span>
    </div>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script>
        const courtId = <?php echo $court_id; ?>;
        const snapshotUrl = 'api_tv_snapshot.php';
        const EVENT_NAME = <?= json_encode($tv_event_name, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) ?>;
        const EVENT_LOCATION = <?= json_encode($tv_event_location, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) ?>;
        const STANDBY_MODE = <?= json_encode($tv_standby_mode, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) ?>;
        const STANDBY_VIDEO = <?= json_encode($tv_standby_video, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) ?>;

        // =============================================================
        // V10.18 — PUBLISH PERINGKAT EMBU
        // Polling terpisah dan ringan; tidak mengubah snapshot pertandingan.
        // =============================================================
        let rank18Visible = false;
        let rank18Version = '';
        let rank18Busy = false;
        let rank18Timer = null;

        // V10.19 — Ranking/Pemenang Embu tampil 55 detik, lalu kembali standby.
        // Latch mencegah polling state publish yang sama menyalakan overlay kembali.
        const RANK18_AUTO_STANDBY_MS = 55000;
        let rank18AutoStandbyTimer = null;
        let rank18StandbyLatched = false;
        let rank18StandbyVersion = '';
        let rank18StandbyParticipantId = 0;

        function rank18Escape(v) {
            return String(v ?? '')
                .replace(/&/g,'&amp;')
                .replace(/</g,'&lt;')
                .replace(/>/g,'&gt;')
                .replace(/"/g,'&quot;')
                .replace(/'/g,'&#039;');
        }

        function hideEmbuRankingV1018(resetVersion = true) {
            const overlay = document.getElementById('embu_ranking_overlay_v1018');
            if (overlay) overlay.classList.remove('is-visible');
            rank18Visible = false;
            if (resetVersion) rank18Version = '';
        }

        function resetRank18AutoStandbyCycle() {
            if (rank18AutoStandbyTimer) {
                clearTimeout(rank18AutoStandbyTimer);
                rank18AutoStandbyTimer = null;
            }
            rank18StandbyLatched = false;
            rank18StandbyVersion = '';
            rank18StandbyParticipantId = 0;
        }

        function scheduleRank18AutoStandby(version) {
            const key = String(version || '');
            if (!key) return;

            // Publish baru = siklus baru.
            if (rank18StandbyVersion && rank18StandbyVersion !== key) {
                resetRank18AutoStandbyCycle();
            }

            if (rank18AutoStandbyTimer || (rank18StandbyLatched && rank18StandbyVersion === key)) {
                return;
            }

            rank18StandbyVersion = key;
            rank18StandbyParticipantId = parseInt((lastRealtimeData && lastRealtimeData.peserta_id) || 0);

            rank18AutoStandbyTimer = setTimeout(function() {
                rank18AutoStandbyTimer = null;

                // Bila selama 55 detik sudah ada publish baru, timer lama tidak boleh menang.
                if (rank18Version !== key) return;

                rank18StandbyLatched = true;
                rank18StandbyVersion = key;
                rank18StandbyParticipantId = parseInt((lastRealtimeData && lastRealtimeData.peserta_id) || rank18StandbyParticipantId || 0);

                // Jangan reset rank18Version: versi yang sama harus tetap dianggap sudah kedaluwarsa.
                hideEmbuRankingV1018(false);
                showTvStandby(false);
            }, RANK18_AUTO_STANDBY_MS);
        }

        function renderEmbuRankingV1018(state) {
            const payload = state && state.data ? state.data : {};
            const ranking = Array.isArray(payload.ranking) ? payload.ranking : [];
            if (!ranking.length) {
                hideEmbuRankingV1018();
                return;
            }

            const overlay = document.getElementById('embu_ranking_overlay_v1018');
            const list = document.getElementById('rank18_list');
            if (!overlay || !list) return;

            document.getElementById('rank18_title').textContent = String(payload.title || 'PERINGKAT');
            document.getElementById('rank18_subtitle').textContent = String(payload.subtitle || payload.stage_label || '');
            document.getElementById('rank18_category').textContent = String(payload.kategori || '');
            document.getElementById('rank18_court').textContent = String(courtId);

            // V10.34 — Ranking selalu satu kolom vertikal.
            // Urutan DOM ranking sudah authoritative: 1,2,3,4,... sehingga
            // tidak perlu dibagi kiri/kanan walaupun peserta > 8.
            const twoColumn = false;
            list.classList.remove('two-column');
            list.classList.toggle('many-rows', ranking.length > 8);
            const game12 = String(payload.columns || '') === 'game12';

            list.innerHTML = ranking.map((row, idx) => {
                const rank = Number(row.rank || idx + 1);
                const name = rank18Escape(row.name || '-');
                const kont = rank18Escape(row.kontingen || '-');
                let scoreHtml = '';

                const tieType = String(row.tiebreak_type || '');
                const tieLabel = String(row.tiebreak_label || '');
                const hasTieValue = row.tiebreak_value !== null
                    && row.tiebreak_value !== undefined
                    && Number.isFinite(Number(row.tiebreak_value));
                const tieValue = hasTieValue ? Number(row.tiebreak_value).toFixed(2) : '';
                const tieText = String(row.tiebreak_text || '');

                const buildTieInline = () => {
                    const tm = row && row.tie_metrics && typeof row.tie_metrics === 'object'
                        ? row.tie_metrics
                        : null;

                    if (row && row.equal_score_group === true && tm) {
                        return [
                            [tm.active_k, 'TOTAL (K) 3 WASIT TIDAK DICORET'],
                            [tm.active_t, 'TOTAL (T) 3 WASIT TIDAK DICORET'],
                            [tm.chief_k, 'TOTAL NILAI (K) WASIT 1'],
                            [tm.chief_t, 'NILAI (T) WASIT UTAMA']
                        ].map((m) => `
                            <span class="rank18-slash">/</span>
                            <span class="rank18-tie-block">
                                <span class="rank18-tie-value">${Number(m[0] || 0).toFixed(2)}</span>
                                <span class="rank18-tie-label">${rank18Escape(m[1])}</span>
                            </span>`).join('');
                    }

                    if (!tieType) return '';
                    if (tieType === 'chief_decision') {
                        return `
                            <span class="rank18-slash">/</span>
                            <span class="rank18-tie-block">
                                <span class="rank18-tie-decision">${rank18Escape(tieText || 'KEPUTUSAN WASIT UTAMA')}</span>
                            </span>`;
                    }
                    return `
                        <span class="rank18-slash">/</span>
                        <span class="rank18-tie-block">
                            <span class="rank18-tie-value">${tieValue}</span>
                            <span class="rank18-tie-label">${rank18Escape(tieLabel)}</span>
                        </span>`;
                };

                if (game12) {
                    const totalTie = buildTieInline();
                    scoreHtml = `
                        <div class="rank18-games">
                            <div class="rank18-metric"><small>GAME 1</small><strong>${Number(row.game1 || 0).toFixed(2)}</strong></div>
                            <div class="rank18-metric"><small>GAME 2</small><strong>${Number(row.game2 || 0).toFixed(2)}</strong></div>
                            <div class="rank18-metric total">
                                <small>TOTAL</small>
                                <div class="rank18-total-line">
                                    <strong>${Number(row.score || 0).toFixed(2)}</strong>
                                    ${totalTie}
                                </div>
                            </div>
                        </div>`;
                } else {
                    scoreHtml = `
                        <div class="rank18-score rank18-score-wrap">
                            <span class="rank18-score-primary">${Number(row.score || 0).toFixed(2)}</span>
                            ${buildTieInline()}
                        </div>`;
                }

                return `
                    <div class="rank18-row rank-${rank <= 3 ? rank : 0}">
                        <div class="rank18-no">${rank}</div>
                        <div class="rank18-person">
                            <div class="rank18-name">${name}</div>
                            <div class="rank18-kontingen">${kont}</div>
                        </div>
                        ${scoreHtml}
                    </div>`;
            }).join('');

            overlay.classList.add('is-visible');
            rank18Visible = true;
        }

        async function pollEmbuRankingV1018(force = false) {
            if (rank18Busy) return;
            rank18Busy = true;

            try {
                const res = await fetch(
                    `layar_tv.php?action=embu_ranking_state&court_id=${encodeURIComponent(courtId)}&_=${Date.now()}`,
                    {
                        method: 'GET',
                        cache: 'no-store',
                        credentials: 'same-origin',
                        headers: { 'Accept': 'application/json' }
                    }
                );
                const data = await res.json();

                if (!data || data.status !== 'success' || data.active !== true) {
                    if (rank18Visible) hideEmbuRankingV1018();
                    resetRank18AutoStandbyCycle();
                    return;
                }

                const version = String(data.version || '') + '|' + String(data.published_at || '');

                // Publish baru selalu membuka latch ranking lama.
                if (rank18StandbyLatched && rank18StandbyVersion !== version) {
                    resetRank18AutoStandbyCycle();
                }

                // Ranking yang sudah tampil 55 detik tidak boleh muncul lagi hanya karena polling.
                if (rank18StandbyLatched && rank18StandbyVersion === version) {
                    if (rank18Visible) hideEmbuRankingV1018(false);
                    return;
                }

                if (force || version !== rank18Version || !rank18Visible) {
                    rank18Version = version;
                    renderEmbuRankingV1018(data);
                    scheduleRank18AutoStandby(version);
                }
            } catch (e) {
                console.warn('Publish peringkat TV gagal dibaca:', e);
            } finally {
                rank18Busy = false;
            }
        }

        function scheduleEmbuRankingV1018() {
            if (rank18Timer) clearTimeout(rank18Timer);
            rank18Timer = setTimeout(async () => {
                await pollEmbuRankingV1018(false);
                scheduleEmbuRankingV1018();
            }, document.hidden ? 3500 : 1200);
        }

        try {
            const bcRank18 = new BroadcastChannel('masskenshi_tv_rank_v49');
            bcRank18.onmessage = () => pollEmbuRankingV1018(true);
        } catch (e) {}

        document.addEventListener('DOMContentLoaded', () => {
            pollEmbuRankingV1018(true);
            scheduleEmbuRankingV1018();
        });


        // OPTIMASI RESOURCE A1:
        // - hanya satu request realtime yang aktif pada satu waktu;
        // - seluruh state TV dibaca dari satu endpoint snapshot ringan;
        // - polling adaptif, bukan setInterval 1 detik tanpa henti.
        let tvRequestInFlight = false;
        let tvForceQueued = false;
        let tvPollTimer = null;
        let lastSnapshotVersion = '';
        let lastSnapshotHasParticipant = false;
        let lastRealtimeData = null;

        // V10.35 REALTIME SYNC GUARD:
        // Jangan bergantung hanya pada snapshot_version dari server.
        // State penting dibandingkan sendiri di browser agar perubahan dari
        // Input Penilaian tetap langsung dirender bila version server kebetulan sama.
        let lastRenderedCriticalSignature = '';

        // Preview presensi lokal bersifat sementara namun harus lebih kuat daripada snapshot
        // yang masih tertinggal di server. Ini mencegah TV kembali menampilkan satu atlet
        // beberapa detik setelah operator sudah menutup presensi.
        let localPresentationOverride = null;
        let localPresentationOverrideUntil = 0;

        // A2.2: kunci animasi presensi agar polling/resolver media tidak memutar ulang
        // animasi atlet yang sama. Ini state browser saja, tanpa request tambahan.
        let lastPresensiAnimationKey = '';

        // Override lokal singkat saat operator menekan Publish Pemenang.
        // Mencegah snapshot server yang sedikit tertinggal mengembalikan layar ke state sebelum publish.
        let localWinnerOverride = null;
        let localWinnerOverrideUntil = 0;

        // TV AUTO STANDBY V1
        // Winner hanya dipresentasikan selama 10 detik. Setelah itu layar masuk standby
        // secara LOKAL di browser TV. Database/session pertandingan sama sekali tidak diubah.
        const WINNER_AUTO_STANDBY_MS = 10000;
        let winnerAutoStandbyTimer = null;
        let winnerCycleParticipantId = 0;
        let winnerStandbyLatched = false;

        // V10.11 HOTFIX — AUTO STANDBY SETELAH NILAI EMBU DISAHKAN.
        // Desain V10.11 tidak diubah. Setelah hasil resmi tampil 12 detik,
        // layar kembali ke standby/video secara lokal di browser TV.
        const SCORE_AUTO_STANDBY_MS = 12000;
        let scoreAutoStandbyTimer = null;
        let scoreCycleKey = '';
        let scoreStandbyLatched = false;

        function resetWinnerAutoStandbyCycle() {
            if (winnerAutoStandbyTimer) {
                clearTimeout(winnerAutoStandbyTimer);
                winnerAutoStandbyTimer = null;
            }
            winnerCycleParticipantId = 0;
            winnerStandbyLatched = false;
            $('#layar_standby').removeClass('standby-after-winner');
        }

        function resetScoreAutoStandbyCycle() {
            if (scoreAutoStandbyTimer) {
                clearTimeout(scoreAutoStandbyTimer);
                scoreAutoStandbyTimer = null;
            }
            scoreCycleKey = '';
            scoreStandbyLatched = false;
        }

        function buildScoreCycleKey(data, sudut, scoreData) {
            const pid = parseInt(data && data.peserta_id || 0);
            const side = String(sudut || 'merah').toLowerCase() === 'putih' ? 'putih' : 'merah';
            const total = Number(scoreData && scoreData.total || 0).toFixed(2);
            const murni = Number(scoreData && scoreData.nilai_murni || 0).toFixed(2);
            const denda = Number(scoreData && scoreData.denda || 0).toFixed(2);
            return [pid, side, total, murni, denda].join('|');
        }

        function scheduleScoreAutoStandby(data, sudut, scoreData) {
            const pid = parseInt(data && data.peserta_id || 0);
            if (pid <= 0 || !scoreData || scoreData.disahkan !== true) return;

            const key = buildScoreCycleKey(data, sudut, scoreData);

            // Nilai/sudut/partai baru = siklus baru.
            if (scoreCycleKey !== key) {
                if (scoreAutoStandbyTimer) clearTimeout(scoreAutoStandbyTimer);
                scoreAutoStandbyTimer = null;
                scoreCycleKey = key;
                scoreStandbyLatched = false;
            }

            if (scoreStandbyLatched || scoreAutoStandbyTimer) return;

            scoreAutoStandbyTimer = setTimeout(function() {
                scoreAutoStandbyTimer = null;

                const current = lastRealtimeData || {};
                if (
                    parseInt(current.peserta_id || 0) !== pid ||
                    Number(current.call_active || 0) !== 1
                ) {
                    resetScoreAutoStandbyCycle();
                    return;
                }

                const currentScore = ((current.tv_scores || {})[sudut]) || null;
                if (
                    !currentScore ||
                    currentScore.disahkan !== true ||
                    buildScoreCycleKey(current, sudut, currentScore) !== key
                ) {
                    resetScoreAutoStandbyCycle();
                    return;
                }

                scoreStandbyLatched = true;
                showTvStandby(false);
            }, SCORE_AUTO_STANDBY_MS);
        }

        function stopStandbyVideo() {
            const video = document.getElementById('standby_video');
            const wrap = document.getElementById('standby_video_wrap');
            const standby = document.getElementById('layar_standby');
            if (video) {
                try { video.pause(); } catch (e) {}
            }
            if (wrap) wrap.classList.remove('is-active');
            if (standby) standby.classList.remove('video-mode');
        }

        function startStandbyVideo() {
            const video = document.getElementById('standby_video');
            const wrap = document.getElementById('standby_video_wrap');
            const standby = document.getElementById('layar_standby');

            if (STANDBY_MODE !== 'video' || !STANDBY_VIDEO || !video || !wrap || !standby) {
                stopStandbyVideo();
                return false;
            }

            standby.classList.add('video-mode');
            wrap.classList.add('is-active');

            // Autoplay browser modern diizinkan karena video MUTED.
            try {
                video.muted = true;
                video.loop = true;
                video.playsInline = true;
                if (video.readyState === 0) {
                    try { video.load(); } catch (e) {}
                }
                const p = video.play();
                if (p && typeof p.catch === 'function') {
                    p.catch(function() {
                        // Fail-safe: bila browser menolak video, kembali ke branding.
                        stopStandbyVideo();
                    });
                }
            } catch (e) {
                stopStandbyVideo();
                return false;
            }
            return true;
        }

        function showTvStandby(afterWinner = false) {
            $('#layar_aktif').hide();
            $('#layar_randori').hide();
            $('#layar_pemenang').hide();

            $('#standby_title').text(EVENT_NAME || 'MASS KENSHI');
            $('#standby_subtitle').text(EVENT_LOCATION || '');
            $('#standby_waiting').text('MENUNGGU PERTANDINGAN BERIKUTNYA');
            $('#tv_kategori').text('STANDBY');

            const usingVideo = startStandbyVideo();

            if (afterWinner) {
                $('#standby_kicker_text').text('PERTANDINGAN SELESAI · COURT ' + courtId);
                $('#layar_standby').removeClass('standby-after-winner');
                const el = document.getElementById('layar_standby');
                if (el) void el.offsetWidth;
                $('#layar_standby').addClass('standby-after-winner').show();
            } else {
                $('#standby_kicker_text').text('COURT ' + courtId + ' · ARENA READY');
                $('#layar_standby').removeClass('standby-after-winner').show();
            }

            // Bila video aktif, branding memang disembunyikan oleh CSS.
            // Bila video tidak aktif/gagal, branding tetap menjadi fallback.
        }

        function scheduleWinnerAutoStandby(data) {
            const pid = parseInt(data && data.peserta_id || 0);
            if (pid <= 0 || winnerStandbyLatched) return;

            if (winnerCycleParticipantId !== pid) {
                if (winnerAutoStandbyTimer) clearTimeout(winnerAutoStandbyTimer);
                winnerAutoStandbyTimer = null;
                winnerCycleParticipantId = pid;
                winnerStandbyLatched = false;
            }
            if (winnerAutoStandbyTimer) return;

            winnerAutoStandbyTimer = setTimeout(function() {
                winnerAutoStandbyTimer = null;
                const current = lastRealtimeData || {};
                const currentPid = parseInt(current.peserta_id || 0);
                const currentWinner = String(current.pemenang || '').toLowerCase();
                const stillPublished = parseInt(current.is_published || 0) === 1;
                const hasWinner = currentWinner !== '' && currentWinner !== 'null';

                // Jangan masuk standby bila saat timer berjalan peserta baru sudah dipanggil
                // atau publish winner sudah dibatalkan/revert.
                if (currentPid !== pid || !stillPublished || !hasWinner) {
                    resetWinnerAutoStandbyCycle();
                    return;
                }

                winnerStandbyLatched = true;
                showTvStandby(true);
            }, WINNER_AUTO_STANDBY_MS);
        }

        let tvSyncChannel = null;
        try {
            if ('BroadcastChannel' in window) tvSyncChannel = new BroadcastChannel('kempo_tv_sync_channel');
        } catch (e) { tvSyncChannel = null; }
        
        // Default SVG Fallback dibuat URL-encoded agar aman dipakai pada atribut onerror.
        // Versi sebelumnya mengandung tanda petik di dalam data URI sehingga fallback dapat gagal.
        const svgUserDefault = "data:image/svg+xml;charset=UTF-8," + encodeURIComponent(`
            <svg width="300" height="400" viewBox="0 0 300 400" fill="none" xmlns="http://www.w3.org/2000/svg">
                <rect width="300" height="400" fill="#1e293b"/>
                <circle cx="150" cy="150" r="60" fill="#334155"/>
                <path d="M50 350C50 280 100 240 150 240C200 240 250 280 250 350H50Z" fill="#334155"/>
            </svg>
        `);
        const svgLogoDefault = "data:image/svg+xml;charset=UTF-8," + encodeURIComponent(`
            <svg width="200" height="200" viewBox="0 0 200 200" fill="none" xmlns="http://www.w3.org/2000/svg">
                <rect width="200" height="200" fill="#0f172a"/>
                <path d="M100 30L160 60V110C160 150 100 180 100 180C100 180 40 150 40 110V60L100 30Z" stroke="#64748b" stroke-width="8"/>
                <circle cx="100" cy="100" r="25" fill="#fbbf24"/>
            </svg>
        `);

        // Cache data media dan status render.
        // Skor tetap boleh diperbarui setiap 1 detik, tetapi DOM logo/foto tidak boleh
        // dibongkar-pasang setiap polling karena itulah penyebab gambar berkedip.
        const mediaCache = new Map();
        const mediaRenderState = new Map();

        function safeAttr(value) {
            return String(value || '')
                .replace(/&/g, '&amp;')
                .replace(/"/g, '&quot;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;');
        }

        function getKategoriTipe(data) {
            const kat = String(data.kategori || '').toLowerCase();
            const flagBeregu = parseInt(data.is_beregu || 0) === 1;
            const flagPasangan = parseInt(data.is_berpasangan || 0) === 1;
            if (flagBeregu || kat.includes('beregu')) return 'beregu';
            if (flagPasangan || kat.includes('berpasangan') || kat.includes('pasangan')) return 'berpasangan';
            return 'perorangan';
        }

        const pitaRuleCache = new Map();
        function resolvePitaRule(data){
            const pid=parseInt(data?.peserta_id||0);
            const isRandori=parseInt(data?.is_randori||0)===1||String(data?.kategori||'').toLowerCase().includes('randori');
            if(isRandori){data.show_pita=1;return Promise.resolve({show_pita:1,is_double_elim:0});}
            if(!pid){data.show_pita=0;return Promise.resolve({show_pita:0,is_double_elim:0});}
            if(pitaRuleCache.has(pid)){
                const c=pitaRuleCache.get(pid);
                if(c&&typeof c.then==='function')return c;
                data.show_pita=Number(c.show_pita||0);data.is_double_elim=Number(c.is_double_elim||0);return Promise.resolve(c);
            }
            const req=$.ajax({url:'api_pita_rule.php',type:'GET',dataType:'json',timeout:2500,cache:false,data:{peserta_id:pid,is_randori:0,_:Date.now()}})
                .then(res=>{const c=(res&&res.status==='success')?res:{show_pita:0,is_double_elim:0};pitaRuleCache.set(pid,c);data.show_pita=Number(c.show_pita||0);data.is_double_elim=Number(c.is_double_elim||0);return c;})
                .catch(()=>{const c={show_pita:0,is_double_elim:0};pitaRuleCache.set(pid,c);data.show_pita=0;data.is_double_elim=0;return c;});
            pitaRuleCache.set(pid,req);return req;
        }

        function resolveMedia(kategori, kontingen, nama, pesertaId, side) {
            const key = [pesertaId || '', side || '', kategori || '', kontingen || '', nama || ''].join('|').toLowerCase();
            if (mediaCache.has(key)) return mediaCache.get(key);

            const request = $.ajax({
                url: window.location.pathname,
                type: 'GET',
                dataType: 'json',
                timeout: 3500,
                cache: false,
                data: {
                    action: 'resolve_media',
                    kategori: kategori || '',
                    kontingen: kontingen || '',
                    nama: nama || '',
                    peserta_id: pesertaId || 0,
                    side: side || 'merah',
                    media_version: 'logo-fix-v7'
                }
            }).then(function(res) {
                return res;
            }).catch(function() {
                // Jika request gagal, hapus cache agar polling berikutnya boleh mencoba lagi.
                mediaCache.delete(key);
                return null;
            });

            mediaCache.set(key, request);
            return request;
        }

        function normalizeClientMediaPath(path) {
            path = String(path || '').trim().replace(/\\/g, '/');
            if (!path || path === '-') return '';

            if (/^(https?:\/\/|data:image\/|blob:)/i.test(path)) return path;

            path = path.replace(/^\.\/+/, '').replace(/^\/+/, '');
            if (/^(uploads\/|assets\/)/i.test(path)) return path;
            if (/^logo_kontingen\//i.test(path)) return 'uploads/' + path;

            // filename-only dari data lama dianggap logo kontingen.
            if (/^[^\/]+\.(png|jpe?g|webp|gif)$/i.test(path)) {
                return 'uploads/logo_kontingen/' + path;
            }

            return 'uploads/' + path;
        }

        function existingSidePhotos(data, side) {
            let photos = [];
            if (side === 'merah') {
                photos = [data.foto_merah_1 || data.foto_1 || '', data.foto_merah_2 || data.foto_2 || ''];
            } else {
                photos = [data.foto_putih_1 || data.foto_1_putih || '', data.foto_putih_2 || data.foto_2_putih || ''];
            }
            return photos.map(v => normalizeClientMediaPath(v)).filter(Boolean);
        }

        function buildIdentityMediaHtml(tipe, logo, photos, borderClass, compact) {
            const atletClass = compact ? 'identity-athlete' : 'identity-athlete-large';
            const stageClass = compact ? 'identity-stage' : 'identity-stage identity-stage-large';
            const maxPhotos = tipe === 'perorangan' ? 1 : (tipe === 'berpasangan' ? 2 : 12);
            const layoutClass = tipe === 'perorangan' ? 'layout-single' : (tipe === 'berpasangan' ? 'layout-pair' : 'layout-team');
            const cleanPhotos = (Array.isArray(photos) ? photos : [])
                .map(v => {
                    if (String(v || '') === '__DEFAULT__') return svgUserDefault;
                    return normalizeClientMediaPath(v);
                })
                .filter(Boolean)
                .slice(0, maxPhotos);
            const logoNormalized = normalizeClientMediaPath(logo);
            let logoSrc = logoNormalized !== '' ? logoNormalized : svgLogoDefault;

            // V7: hindari browser menyimpan 404 logo lama setelah file/path diperbaiki.
            if (logoSrc && !/^(data:image\/|blob:|https?:\/\/)/i.test(logoSrc) && logoSrc !== svgLogoDefault) {
                logoSrc += (logoSrc.includes('?') ? '&' : '?') + 'tvlogo=7';
            }

            if (cleanPhotos.length === 0) cleanPhotos.push(svgUserDefault);

            let html = `<div class="identity-media tipe-${safeAttr(tipe)}">`;
            html += `<div class="${stageClass} ${borderClass}">`;
            html += `<img src="${safeAttr(logoSrc)}" class="identity-logo-corner" onerror="this.onerror=null;this.src='${svgLogoDefault}'" alt="Logo Kontingen">`;
            const countClass = `count-${cleanPhotos.length}`;
            html += `<div class="identity-athletes ${layoutClass} ${countClass}">`;

            cleanPhotos.forEach((src, index) => {
                // Untuk Beregu, beri animasi stagger hanya pada foto asli (bukan placeholder).
                // Animasi murni CSS sehingga tidak menambah beban server maupun polling.
                const isRealPhoto = src !== svgUserDefault;
                const revealClass = (tipe === 'beregu' && isRealPhoto) ? ' reveal-athlete' : '';
                const revealStyle = (tipe === 'beregu' && isRealPhoto) ? ` style="--athlete-index:${index}"` : '';
                html += `<img src="${safeAttr(src)}" class="${atletClass} ${borderClass}${revealClass}"${revealStyle} onerror="this.onerror=null;this.src='${svgUserDefault}'" alt="Foto Atlet">`;
            });

            html += '</div></div></div>';
            return html;
        }

        function setMediaHtmlOnce(targetSelector, html, signature) {
            const el = document.querySelector(targetSelector);
            if (!el) return;

            // Jika konten media sama, jangan sentuh DOM sama sekali.
            // Ini membuat gambar tetap berada di layar walaupun API skor dipolling tiap 1 detik.
            if (el.dataset.mediaSignature === signature) return;

            el.innerHTML = html;
            el.dataset.mediaSignature = signature;
        }

        function renderCategoryMedia(targetSelector, data, side, borderClass, compact = false) {
            const tipeAwal = getKategoriTipe(data);
            const nama = side === 'merah'
                ? (data.nama_merah || data.nama || '')
                : (data.nama_putih || data.nama || '');
            const kontingen = side === 'merah'
                ? (data.kontingen_merah || data.kontingen || '')
                : (data.kontingen_putih || data.kontingen || '');

            // Kunci identitas peserta. Selama kunci ini sama, polling skor tidak boleh
            // membuat ulang logo/foto.
            const sessionPhotoSignature = existingSidePhotos(data, side).join('|');
            const participantKey = [
                data.peserta_id || '',
                data.kategori || '',
                side,
                nama,
                kontingen,
                tipeAwal,
                sessionPhotoSignature
            ].join('|').toLowerCase();

            const prevState = mediaRenderState.get(targetSelector);
            if (prevState && prevState.key === participantKey) {
                return;
            }

            mediaRenderState.set(targetSelector, { key: participantKey });

            // Ketika benar-benar berganti peserta, tampilkan media awal sekali saja.
            // Foto DB akan menggantinya setelah resolver selesai; tidak akan di-reset lagi tiap detik.
            const logoAwal = side === 'merah'
                ? (data.logo_kontingen_merah || data.logo_kontingen || '')
                : (data.logo_kontingen_putih || '');

            // Untuk PERORANGAN dan BERPASANGAN, gunakan foto yang sudah dikirim oleh
            // input_penilaian/session_matras sebagai sumber pertama. Ini membuat foto tampil
            // langsung saat PANGGIL tanpa menunggu resolver DB tambahan. Beregu tetap memakai
            // resolver karena session lama hanya membawa maksimal dua foto.
            const fotoSession = (tipeAwal === 'beregu') ? [] : existingSidePhotos(data, side);
            const placeholderCount = tipeAwal === 'berpasangan' ? 2 : (tipeAwal === 'beregu' ? 6 : 1);
            const fotoInitial = fotoSession.length ? fotoSession : Array(Math.min(placeholderCount, 12)).fill('__DEFAULT__');
            const initialHtml = buildIdentityMediaHtml(tipeAwal, logoAwal, fotoInitial, borderClass, compact);
            setMediaHtmlOnce(targetSelector, initialHtml, participantKey + '|initial|' + JSON.stringify(fotoInitial));

            // Bila media session sudah lengkap untuk perorangan/pasangan, tidak perlu request
            // resolve_media sama sekali. Selain lebih cepat, ini mengurangi EP/NPROC hosting.
            const mediaSessionLengkap = (tipeAwal === 'perorangan' && fotoSession.length >= 1)
                || (tipeAwal === 'berpasangan' && fotoSession.length >= 2);

            // LOGO KONTINGEN AUTHORITATIVE:
            // Walaupun foto + logo session sudah terisi, resolver tetap dijalankan SATU KALI
            // saat peserta berganti agar logo selalu mengikuti kontingen.logo_kontingen
            // yang dikelola melalui Manajemen Kontingen. mediaRenderState + mediaCache
            // mencegah request berulang pada polling skor.
            resolveMedia(data.kategori || '', kontingen, nama, data.peserta_id || 0, side).then(media => {
                const currentState = mediaRenderState.get(targetSelector);
                if (!currentState || currentState.key !== participantKey) return;
                if (!media || media.status !== 'success') return;

                // Jangan izinkan response lama/salah menurunkan kategori BEREGU menjadi pasangan.
                const tipe = (tipeAwal === 'beregu') ? 'beregu'
                           : (tipeAwal === 'berpasangan' ? 'berpasangan' : (media.tipe || tipeAwal));
                // Logo dari resolver DB (kontingen.logo_kontingen) selalu menang.
                // Session hanya fallback bila row kontingen memang belum memiliki logo.
                const logo = (media.logo && String(media.logo).trim() !== '') ? media.logo : logoAwal;

                // V9 debug opsional: tampilkan status resolver tanpa DevTools.
                if (new URLSearchParams(window.location.search).get('debug_logo') === '1') {
                    const box = document.getElementById('logo_debug_box');
                    if (box && media.logo_debug) {
                        const d = media.logo_debug;
                        box.innerHTML =
                            'LOGO DEBUG V9<br>' +
                            'Kontingen ID: ' + (d.kontingen_id || '-') + '<br>' +
                            'Status: ' + (d.status || '-') + '<br>' +
                            'DB: ' + (d.has_db_logo ? 'TERISI' : 'KOSONG') + '<br>' +
                            'File: ' + (d.file || '-');
                    }
                }

                let fotos = Array.isArray(media.fotos) ? media.fotos.slice() : [];

                if (!fotos.length && tipe === 'perorangan') fotos = existingSidePhotos(data, side);

                let expectedCount = 1;
                if (tipe === 'berpasangan') {
                    expectedCount = 2;
                } else if (tipe === 'beregu') {
                    // Endpoint terbaru mengirim jumlah anggota aktual dari pemetaan_by_name.
                    // Minimal 6 untuk layout Beregu jika response lama sempat tersimpan di jaringan/browser.
                    expectedCount = Math.min(12, Math.max(6, parseInt(media.jumlah_atlet || 0) || 6));
                }
                while (fotos.length < expectedCount) fotos.push('__DEFAULT__');
                if (fotos.length > expectedCount) fotos = fotos.slice(0, expectedCount);

                const finalHtml = buildIdentityMediaHtml(tipe, logo, fotos, borderClass, compact);
                const finalSignature = participantKey + '|resolved|' + JSON.stringify([
                    tipe,
                    logo || '',
                    Array.isArray(fotos) ? fotos : []
                ]);
                setMediaHtmlOnce(targetSelector, finalHtml, finalSignature);
            });
        }

        function syncScoreMediaPlacement() {
            const layarAktif = document.getElementById('layar_aktif');
            const fotoContainer = document.getElementById('container_foto');
            const labelPita = document.getElementById('label_pita');
            const mediaSlot = document.getElementById('score_media_slot');
            const wrapper = document.getElementById('wrapper_penilaian');
            if (!layarAktif || !fotoContainer || !labelPita || !wrapper) return;

            const isScoreMode = layarAktif.classList.contains('score-final-visible')
                && !layarAktif.classList.contains('mode-beregu')
                && wrapper.style.display !== 'none';

            if (isScoreMode && mediaSlot) {
                if (fotoContainer.parentElement !== mediaSlot) {
                    mediaSlot.appendChild(fotoContainer);
                }
            } else {
                if (fotoContainer.parentElement !== layarAktif) {
                    layarAktif.insertBefore(fotoContainer, labelPita);
                }
            }
        }

        function setDefaultEmbuLabelsVisible(visible, hideSecondKontingen = false) {
            const method = visible ? 'show' : 'hide';
            $('#label_pita')[method]();
            $('#nama_atlet')[method]();
            $('#nama_kontingen')[method]();
            if (visible && hideSecondKontingen) $('#nama_kontingen').hide();
        }

        function renderBereguIntro(data, side, borderClass, namaTampil, kontingenTampil) {
            const renderKey = `__beregu_intro__|${data.peserta_id || 0}|${side}`;
            mediaRenderState.set('#container_foto', { key: renderKey });
            const stillCurrent = () => {
                const st = mediaRenderState.get('#container_foto');
                return !!st && st.key === renderKey;
            };

            setDefaultEmbuLabelsVisible(false);
            $('#wrapper_penilaian').hide();
            $('#layar_aktif').removeClass('score-final-visible');
            syncScoreMediaPlacement();
            const fallbackKontingen = (kontingenTampil && kontingenTampil !== '-') ? kontingenTampil : namaTampil;
            const initialLogo = side === 'merah' ? (data.logo_kontingen_merah || data.logo_kontingen || '') : (data.logo_kontingen_putih || data.logo_kontingen || '');
            const render = (logo, namaKontingen) => {
                if (!stillCurrent()) return;
                const logoSrc = normalizeClientMediaPath(logo) || svgLogoDefault;
                const namaK = namaKontingen || fallbackKontingen || '-';
                const html = `<div class="beregu-intro-card ${borderClass}">
                    <img class="beregu-intro-logo" src="${safeAttr(logoSrc)}" onerror="this.onerror=null;this.src='${svgLogoDefault}'" alt="Logo Kontingen">
                    <div class="beregu-intro-label">KONTINGEN</div>
                    <div class="beregu-intro-name">${safeAttr(namaK)}</div>
                </div>`;
                setMediaHtmlOnce('#container_foto', html, `beregu-intro|${data.peserta_id}|${namaK}|${logoSrc}`);
            };
            render(initialLogo, fallbackKontingen);
            resolveMedia(data.kategori || '', kontingenTampil || '', namaTampil || '', data.peserta_id || 0, side).then(media => {
                // Response resolver lama tidak boleh menimpa mode baru (presensi/team).
                if (!stillCurrent()) return;
                if (media && media.status === 'success') render(media.logo || initialLogo, media.kontingen || fallbackKontingen);
            });
        }

        function renderBereguPresensi(data, state, side, borderClass, namaTampil, kontingenTampil) {
            const renderKey = `__beregu_presensi__|${data.peserta_id || 0}|${side}|${state.urutan_atlet || 0}`;
            mediaRenderState.set('#container_foto', { key: renderKey });
            const stillCurrent = () => {
                const st = mediaRenderState.get('#container_foto');
                return !!st && st.key === renderKey;
            };

            setDefaultEmbuLabelsVisible(false);
            $('#wrapper_penilaian').hide();
            $('#layar_aktif').removeClass('score-final-visible');
            syncScoreMediaPlacement();
            const fallbackKontingen = (kontingenTampil && kontingenTampil !== '-') ? kontingenTampil : namaTampil;
            const foto = normalizeClientMediaPath(state.foto_atlet || '') || svgUserDefault;
            const urut = parseInt(state.urutan_atlet || 0) || 1;
            const total = parseInt(state.total_atlet || 0) || 1;
            const namaAtlet = state.nama_atlet || '-';
            const initialLogo = side === 'merah' ? (data.logo_kontingen_merah || data.logo_kontingen || '') : (data.logo_kontingen_putih || data.logo_kontingen || '');

            // Animasi hanya sekali ketika benar-benar berpindah ke atlet lain.
            // Resolver logo/media yang selesai belakangan tidak boleh memutar animasi lagi.
            const presensiAnimationKey = [data.peserta_id || 0, side, urut, namaAtlet, foto].join('|');
            let animateThisRender = (presensiAnimationKey !== lastPresensiAnimationKey);
            if (animateThisRender) lastPresensiAnimationKey = presensiAnimationKey;

            const render = (logo, namaKontingen) => {
                if (!stillCurrent()) return;
                const logoSrc = normalizeClientMediaPath(logo) || svgLogoDefault;
                const namaK = namaKontingen || fallbackKontingen || '-';
                const animClass = animateThisRender ? ' presensi-athlete-enter' : '';
                const html = `<div class="beregu-presensi-card ${borderClass}${animClass}">
                    <img class="presensi-logo-small" src="${safeAttr(logoSrc)}" onerror="this.onerror=null;this.src='${svgLogoDefault}'" alt="Logo Kontingen">
                    <div class="presensi-counter">ATLET ${urut} / ${total}</div>
                    <div class="presensi-title">PRESENSI ATLET</div>
                    <div class="presensi-photo-frame"><img class="presensi-photo" src="${safeAttr(foto)}" onerror="this.onerror=null;this.src='${svgUserDefault}'" alt="Foto Atlet"></div>
                    <div class="presensi-name">${safeAttr(namaAtlet)}</div>
                    <div class="presensi-kontingen">${safeAttr(namaK)}</div>
                </div>`;
                setMediaHtmlOnce('#container_foto', html, `beregu-presensi|${data.peserta_id}|${urut}|${namaAtlet}|${foto}|${logoSrc}`);
                // Hanya render pertama atlet baru yang diberi kelas animasi.
                // Render lanjutan karena resolver logo/media tetap instan tanpa replay.
                animateThisRender = false;
            };
            render(initialLogo, fallbackKontingen);
            resolveMedia(data.kategori || '', kontingenTampil || '', namaTampil || '', data.peserta_id || 0, side).then(media => {
                // Inilah race utama sebelumnya: response lama dari presensi boleh datang
                // setelah mode sudah TEAM dan menimpa seluruh foto regu dengan satu atlet.
                if (!stillCurrent()) return;
                if (media && media.status === 'success') render(media.logo || initialLogo, media.kontingen || fallbackKontingen);
            });
        }

        function buildCriticalTvSignatureV1035(data) {
            data = data || {};
            const scores = data.tv_scores || {};
            const merah = scores.merah || {};
            const putih = scores.putih || {};
            const pres = data.tv_presentation || {};

            // JSON stringify dipakai hanya pada object kecil state TV.
            // Tidak ada request/database tambahan.
            return JSON.stringify({
                peserta_id: parseInt(data.peserta_id || 0),
                call_active: Number(data.call_active || 0),
                kategori: String(data.kategori || ''),
                active_corner: String(data.active_corner || 'merah'),
                nama_merah: String(data.nama_merah || data.nama || ''),
                nama_putih: String(data.nama_putih || ''),
                kontingen_merah: String(data.kontingen_merah || data.kontingen || ''),
                kontingen_putih: String(data.kontingen_putih || ''),
                total_nilai_merah: Number(data.total_nilai_merah || 0),
                total_nilai_putih: Number(data.total_nilai_putih || 0),
                pemenang: String(data.pemenang || ''),
                is_published: parseInt(data.is_published || 0),
                is_randori: parseInt(data.is_randori || 0),
                active_merah: {
                    disahkan: merah.disahkan === true || Number(merah.disahkan || 0) === 1,
                    total: Number(merah.total || 0),
                    nilai_murni: Number(merah.nilai_murni || 0),
                    denda: Number(merah.denda || 0),
                    at: String(merah.disahkan_at || ''),
                    detail: Array.isArray(merah.detail) ? merah.detail : []
                },
                active_putih: {
                    disahkan: putih.disahkan === true || Number(putih.disahkan || 0) === 1,
                    total: Number(putih.total || 0),
                    nilai_murni: Number(putih.nilai_murni || 0),
                    denda: Number(putih.denda || 0),
                    at: String(putih.disahkan_at || ''),
                    detail: Array.isArray(putih.detail) ? putih.detail : []
                },
                presentation: {
                    mode: String(pres.mode || 'team'),
                    urutan_atlet: parseInt(pres.urutan_atlet || 0),
                    nama_atlet: String(pres.nama_atlet || ''),
                    total_atlet: parseInt(pres.total_atlet || 0)
                }
            });
        }

        function nextPollDelay() {
            // Tab background tidak perlu membakar EP/NPROC. Saat kembali terlihat,
            // visibilitychange akan meminta snapshot baru secara langsung.
            if (document.hidden) return 8000;

            // V10.35: saat partai aktif, 1.2 detik cukup responsif untuk TV lintas perangkat
            // tanpa membuat request overlap (tvRequestInFlight tetap menjadi guard).
            return lastSnapshotHasParticipant ? 1200 : 2500;
        }

        function scheduleNextPoll(delay = null) {
            if (tvPollTimer) clearTimeout(tvPollTimer);
            const ms = Number.isFinite(delay) ? delay : nextPollDelay();
            tvPollTimer = setTimeout(() => fetchTVData(false), ms);
        }

        function fetchTVData(force = false) {
            if (tvPollTimer) {
                clearTimeout(tvPollTimer);
                tvPollTimer = null;
            }

            // Jangan pernah membuat request kedua saat request pertama masih hidup.
            // Jika ada sinyal instan PANGGIL/PRESENSI, tandai satu refresh susulan.
            if (tvRequestInFlight) {
                if (force) tvForceQueued = true;
                return;
            }

            tvRequestInFlight = true;

            $.ajax({
                url: snapshotUrl,
                type: 'GET',
                data: { court_id: courtId, _: Date.now() },
                dataType: 'json',
                timeout: 3500,
                cache: false,
                success: function(response) {
                    setApiStatus(true);
                    if (!response || response.status !== 'success') return;

                    const baseData = response.data || {};
                    baseData.tv_presentation = response.presentation || { mode: 'team' };
                    baseData.tv_scores = response.scores || {};
                    // V10.4: sumber resmi apakah Panitera sudah menekan PANGGIL KE MATRAS.
                    baseData.call_active = Number(
                        response.call_active !== undefined
                            ? response.call_active
                            : (baseData.call_active || 0)
                    );
                    resolvePitaRule(baseData).then(function(rule){
                        baseData.show_pita=Number(rule?.show_pita||0);
                        baseData.is_double_elim=Number(rule?.is_double_elim||0);

                        // V10.7: rule pita/double selesai secara async.
                        // Render ulang partai aktif dengan rule authoritative agar
                        // non-Double tidak tertinggal sebagai MERAH/PUTIH.
                        if (
                            lastRealtimeData
                            && parseInt(lastRealtimeData.peserta_id || 0) === parseInt(baseData.peserta_id || 0)
                        ) {
                            lastRealtimeData.show_pita = baseData.show_pita;
                            lastRealtimeData.is_double_elim = baseData.is_double_elim;
                            renderTVUI(lastRealtimeData);
                        }
                    });

                    // Bila operator baru saja mengubah presensi di browser yang sama, snapshot
                    // server yang terlambat tidak boleh mengembalikan layar ke state lama.
                    if (localPresentationOverride && Date.now() < localPresentationOverrideUntil) {
                        const pidOverride = parseInt(localPresentationOverride.peserta_id || 0);
                        const pidSnapshot = parseInt(baseData.peserta_id || 0);
                        if (pidOverride === 0 || pidOverride === pidSnapshot) {
                            baseData.tv_presentation = Object.assign({}, localPresentationOverride.presentation || { mode: 'team' });
                        }
                    } else if (localPresentationOverride && Date.now() >= localPresentationOverrideUntil) {
                        localPresentationOverride = null;
                    }

                    if (localWinnerOverride && Date.now() < localWinnerOverrideUntil) {
                        const pidOverride = parseInt(localWinnerOverride.peserta_id || 0);
                        const pidSnapshot = parseInt(baseData.peserta_id || 0);
                        if (pidOverride === 0 || pidOverride === pidSnapshot) {
                            baseData.pemenang = localWinnerOverride.pemenang || baseData.pemenang;
                            baseData.is_published = 1;
                            if (localWinnerOverride.total_nilai_merah !== undefined) baseData.total_nilai_merah = localWinnerOverride.total_nilai_merah;
                            if (localWinnerOverride.total_nilai_putih !== undefined) baseData.total_nilai_putih = localWinnerOverride.total_nilai_putih;
                        }
                    } else if (localWinnerOverride && Date.now() >= localWinnerOverrideUntil) {
                        localWinnerOverride = null;
                    }

                    const criticalSignatureV1035 = buildCriticalTvSignatureV1035(baseData);
                    lastRealtimeData = Object.assign({}, baseData);

                    lastSnapshotHasParticipant = parseInt(baseData.peserta_id || 0) > 0 && Number(baseData.call_active || 0) === 1;
                    const version = String(response.snapshot_version || '');

                    // V10.35 REALTIME SYNC GUARD:
                    // render bila snapshot_version berubah ATAU isi state penting berubah.
                    // Ini menutup kasus layar terasa "tidak connect" padahal API sudah
                    // mengembalikan peserta/skor/winner/presensi terbaru.
                    const mustRenderV1035 = (
                        force ||
                        !lastSnapshotVersion ||
                        version !== lastSnapshotVersion ||
                        criticalSignatureV1035 !== lastRenderedCriticalSignature
                    );

                    if (mustRenderV1035) {
                        renderTVUI(baseData);
                        lastSnapshotVersion = version;
                        lastRenderedCriticalSignature = criticalSignatureV1035;
                    }
                    mkTimerViewerV1036.sync(baseData);
                },
                error: function() {
                    setApiStatus(false);
                },
                complete: function() {
                    tvRequestInFlight = false;
                    if (tvForceQueued) {
                        tvForceQueued = false;
                        // Satu refresh susulan, tanpa overlap.
                        setTimeout(() => fetchTVData(true), 80);
                    } else {
                        scheduleNextPoll();
                    }
                }
            });
        }

        // V10.36 — read-only timer mirror, separate from scoring/render snapshots.
        const mkTimerViewerV1036 = (()=>{
            const box=document.getElementById('tv-match-timer-v1036');
            const val=document.getElementById('tv-match-timer-value-v1036');
            const label=document.getElementById('tv-match-timer-status-v1036');
            let busy=false, sample=null, received=0, requestKey='';
            function context(d){
                if(!d || Number(d.call_active||0)!==1 || Number(d.peserta_id||0)<=0)return null;
                if(Number(d.is_published||0)===1 && ['merah','putih','imbang'].includes(String(d.pemenang||'').toLowerCase()))return null;
                // Timer only for verified Randori. Explicit Embu labels always hide it.
                const kategori=String(d.kategori||'').toLowerCase();
                if(Number(d.is_randori||0)!==1 || kategori.includes('embu'))return null;
                const side='randori';
                return {pid:Number(d.peserta_id),side,key:Number(d.peserta_id)+'|'+side};
            }
            function paint(){
                const c=context(lastRealtimeData);
                const visible=!!c&&!rank18Visible&&$('#layar_randori').is(':visible')&&!$('#layar_pemenang').is(':visible');
                box.hidden=!visible;if(!visible)return;
                const fresh=sample&&sample.key===c.key&&performance.now()-received<=4500;
                if(!fresh){val.textContent='--:--';label.textContent='MENUNGGU TIMER';box.dataset.state='wait';return;}
                const n=sample.seconds;
                val.textContent=String(Math.floor(n/60)).padStart(2,'0')+':'+String(n%60).padStart(2,'0');
                label.textContent=sample.running?'BERJALAN':(n===0?'SIAP':'JEDA');
                box.dataset.state=sample.running?'run':'pause';
            }
            async function sync(d){
                const c=context(d);
                if(!c){sample=null;requestKey='';paint();return;}
                if(requestKey!==c.key){sample=null;requestKey=c.key;}
                paint();if(busy||document.hidden)return;
                busy=true;const ac=new AbortController(),timeout=setTimeout(()=>ac.abort(),2800);
                try{
                    const qs=new URLSearchParams({court_id:String(courtId),peserta_id:String(c.pid),side:c.side});
                    const res=await fetch('api_tv_timer_v1036.php?'+qs,{cache:'no-store',signal:ac.signal});const j=await res.json();
                    if(requestKey!==c.key||context(lastRealtimeData)?.key!==c.key)return;
                    if(res.ok&&j.status==='success'&&j.available===true&&Number(j.court_id)===Number(courtId)&&Number(j.peserta_id)===c.pid&&j.side===c.side&&Number.isInteger(j.seconds)&&j.seconds>=0&&j.seconds<=86400&&typeof j.running==='boolean'){
                        sample={key:c.key,seconds:j.seconds,running:j.running};received=performance.now();
                    }else sample=null;
                }catch(e){ /* do not affect the original TV polling */ }
                finally{clearTimeout(timeout);busy=false;paint();}
            }
            // Local visibility/staleness check only, no extra network polling loop.
            setInterval(()=>{try{paint();}catch(e){}},250);
            return {sync(d){try{sync(d).catch(()=>{});}catch(e){}}};
        })();

        function triggerImmediateTvRefresh(payload) {
            if (payload && payload.court_id && parseInt(payload.court_id) !== parseInt(courtId)) return;
            fetchTVData(true);
        }

        // Preview lokal: browser yang sama tidak perlu menunggu POST/database/polling.
        // State server tetap disinkronkan sesudah POST sukses dan perangkat lain tetap
        // mengikuti snapshot polling ringan.
        function applyRealtimePreview(payload) {
            if (!payload || (payload.court_id && parseInt(payload.court_id) !== parseInt(courtId))) return;

            if (payload.type === 'MAT_CALL_PREVIEW' && payload.data) {
                const preview = Object.assign({}, payload.data);
                // Event ini HANYA dikirim saat tombol PANGGIL KE MATRAS ditekan.
                preview.call_active = 1;
                preview.tv_presentation = payload.presentation || { mode: 'team' };
                preview.tv_scores = preview.tv_scores || { merah: {}, putih: {} };
                localPresentationOverride = {
                    peserta_id: parseInt(preview.peserta_id || 0),
                    presentation: Object.assign({}, preview.tv_presentation)
                };
                localPresentationOverrideUntil = Date.now() + 12000;
                lastRealtimeData = Object.assign({}, preview);
                lastSnapshotHasParticipant = parseInt(preview.peserta_id || 0) > 0 && Number(preview.call_active || 0) === 1;
                renderTVUI(preview);
                lastRenderedCriticalSignature = buildCriticalTvSignatureV1035(preview);
                return;
            }

            if (payload.type === 'TV_PRESENTATION_PREVIEW' && lastRealtimeData) {
                // Presensi/presentation tidak boleh membuka identitas peserta sebelum PANGGIL.
                if (Number(lastRealtimeData.call_active || 0) !== 1) {
                    showTvStandby(false);
                    return;
                }
                const pid = parseInt(payload.peserta_id || 0);
                if (pid > 0 && parseInt(lastRealtimeData.peserta_id || 0) !== pid) return;
                const presentation = payload.presentation || { mode: 'team' };
                localPresentationOverride = {
                    peserta_id: pid || parseInt(lastRealtimeData.peserta_id || 0),
                    presentation: Object.assign({}, presentation)
                };
                localPresentationOverrideUntil = Date.now() + 15000;
                const preview = Object.assign({}, lastRealtimeData);
                preview.tv_presentation = presentation;
                lastRealtimeData = Object.assign({}, preview);
                renderTVUI(preview);
                lastRenderedCriticalSignature = buildCriticalTvSignatureV1035(preview);
                return;
            }

            if (payload.type === 'TV_SCORE_FINAL' && lastRealtimeData) {
                // SAHKAN NILAI baru harus tampil lagi penuh selama 12 detik.
                resetScoreAutoStandbyCycle();

                const pid = parseInt(payload.peserta_id || 0);
                if (pid > 0 && parseInt(lastRealtimeData.peserta_id || 0) !== pid) return;
                const side = String(payload.sudut || 'merah').toLowerCase() === 'putih' ? 'putih' : 'merah';
                const preview = Object.assign({}, lastRealtimeData);
                preview.tv_scores = Object.assign({}, preview.tv_scores || {});
                preview.tv_scores[side] = Object.assign({}, payload.score || {}, { disahkan: true });
                if (payload.total_nilai_merah !== undefined) preview.total_nilai_merah = Number(payload.total_nilai_merah || 0);
                if (payload.total_nilai_putih !== undefined) preview.total_nilai_putih = Number(payload.total_nilai_putih || 0);
                if (payload.pemenang) preview.pemenang = payload.pemenang;
                lastRealtimeData = Object.assign({}, preview);
                renderTVUI(preview);
                lastRenderedCriticalSignature = buildCriticalTvSignatureV1035(preview);
                return;
            }

            if (payload.type === 'TV_WINNER_PREVIEW' && lastRealtimeData) {
                // Publish ulang secara sengaja boleh menampilkan winner kembali selama 10 detik.
                resetWinnerAutoStandbyCycle();
                const pid = parseInt(payload.peserta_id || 0);
                if (pid > 0 && parseInt(lastRealtimeData.peserta_id || 0) !== pid) return;
                localWinnerOverride = {
                    peserta_id: pid || parseInt(lastRealtimeData.peserta_id || 0),
                    pemenang: payload.pemenang || lastRealtimeData.pemenang,
                    total_nilai_merah: lastRealtimeData.total_nilai_merah,
                    total_nilai_putih: lastRealtimeData.total_nilai_putih
                };
                localWinnerOverrideUntil = Date.now() + 10000;
                const preview = Object.assign({}, lastRealtimeData, {
                    pemenang: localWinnerOverride.pemenang,
                    is_published: 1
                });
                lastRealtimeData = Object.assign({}, preview);
                renderTVUI(preview);
                return;
            }

            if (payload.type === 'TV_WINNER_PUBLISHED') {
                // Event publish baru adalah siklus winner baru, termasuk bila partai yang sama dipublish ulang.
                resetWinnerAutoStandbyCycle();
                const pid = parseInt(payload.peserta_id || 0);
                if (lastRealtimeData && (pid === 0 || parseInt(lastRealtimeData.peserta_id || 0) === pid)) {
                    const preview = Object.assign({}, lastRealtimeData, {
                        pemenang: payload.pemenang || lastRealtimeData.pemenang,
                        is_published: 1,
                        total_nilai_merah: payload.total_nilai_merah !== undefined ? Number(payload.total_nilai_merah || 0) : lastRealtimeData.total_nilai_merah,
                        total_nilai_putih: payload.total_nilai_putih !== undefined ? Number(payload.total_nilai_putih || 0) : lastRealtimeData.total_nilai_putih
                    });
                    lastRealtimeData = Object.assign({}, preview);
                    localWinnerOverride = {
                        peserta_id: parseInt(preview.peserta_id || 0),
                        pemenang: preview.pemenang,
                        total_nilai_merah: preview.total_nilai_merah,
                        total_nilai_putih: preview.total_nilai_putih
                    };
                    localWinnerOverrideUntil = Date.now() + 4000;
                    renderTVUI(preview);
                }
                setTimeout(() => triggerImmediateTvRefresh(payload), 120);
                return;
            }

            if (payload.type === 'TV_WINNER_REVERT') {
                localWinnerOverride = null;
                localWinnerOverrideUntil = 0;
                resetWinnerAutoStandbyCycle();
                triggerImmediateTvRefresh(payload);
                return;
            }

            if (payload.type === 'TV_PRESENTATION_FINISHED') {
                localPresentationOverride = null;
                localPresentationOverrideUntil = 0;
                triggerImmediateTvRefresh(payload);
                return;
            }

            if (payload.type === 'MAT_CALL_UPDATED') {
                // Data PANGGIL sudah committed; izinkan snapshot server mengambil alih.
                // Panggilan baru selalu mengalahkan timer/latch standby sebelumnya.
                localPresentationOverride = null;
                localPresentationOverrideUntil = 0;
                resetScoreAutoStandbyCycle();
                resetWinnerAutoStandbyCycle();
                resetRank18AutoStandbyCycle();
                hideEmbuRankingV1018();
                triggerImmediateTvRefresh(payload);
                return;
            }

            if (payload.type === 'MAT_CALL_REVERT') {
                localPresentationOverride = null;
                localPresentationOverrideUntil = 0;
                resetScoreAutoStandbyCycle();
                triggerImmediateTvRefresh(payload);
            }
        }

        function handleRealtimeSignal(data) {
            if (!data || !data.type) return;
            if (['MAT_CALL_PREVIEW','TV_PRESENTATION_PREVIEW','TV_PRESENTATION_FINISHED','MAT_CALL_UPDATED','MAT_CALL_REVERT','TV_SCORE_FINAL','TV_WINNER_PREVIEW','TV_WINNER_PUBLISHED','TV_WINNER_REVERT'].includes(data.type)) {
                applyRealtimePreview(data);
            }
        }

        try {
            if (tvSyncChannel) {
                tvSyncChannel.addEventListener('message', function(event) {
                    handleRealtimeSignal(event.data || {});
                });
            }
        } catch (e) {}

        window.addEventListener('storage', function(event) {
            if (event.key !== 'kempo_tv_sync_court_' + courtId || !event.newValue) return;
            try { handleRealtimeSignal(JSON.parse(event.newValue)); } catch (e) {}
        });

        window.addEventListener('message', function(event) {
            if (event.origin !== window.location.origin) return;
            handleRealtimeSignal(event.data || {});
        });

        document.addEventListener('visibilitychange', function() {
            if (document.hidden) {
                scheduleNextPoll(8000);
            } else {
                fetchTVData(true);
                pollEmbuRankingV1018(true);
            }
        });

        function setApiStatus(isOk) {
            if(isOk) {
                $('#api_indicator').css('background-color', 'var(--status-ok)');
                $('#api_text').text('System Connected').css('color', '#64748b');
            } else {
                $('#api_indicator').css('background-color', 'var(--status-err)');
                $('#api_text').text('Disconnected').css('color', 'var(--status-err)');
            }
        }

        function renderTVUI(data) {
            if (!data || data.peserta_id == 0 || data.peserta_id == null) {
                resetScoreAutoStandbyCycle();
                resetWinnerAutoStandbyCycle();
                showTvStandby(false);
                return;
            }

            const currentPid = parseInt(data.peserta_id || 0);

            // V10.21 WINNER BEFORE CALL-GATE:
            // Setelah hasil resmi dipublish, panitera_assignment_state dapat sudah DONE
            // sehingga API mengembalikan call_active=0. Winner Screen TETAP harus tampil.
            // Karena itu identitas winner dibaca sebelum aturan CALL GATE.
            const earlyKatLowerV1021 = String(data.kategori || '').toLowerCase();
            const earlyIsRandoriV1021 =
                parseInt(data.is_randori || 0) === 1 ||
                earlyKatLowerV1021.includes('randori');
            const earlyIsDoubleElimEmbuV1021 =
                (!earlyIsRandoriV1021 && Number(data.is_double_elim || 0) === 1);
            const earlyHasPemenangV1021 =
                (data.pemenang &&
                 data.pemenang !== "" &&
                 data.pemenang !== null &&
                 data.pemenang !== "null");
            const earlyIsPublishedV1021 =
                (parseInt(data.is_published || 0) === 1);
            const earlyWinnerAllowedV1021 =
                earlyIsRandoriV1021 || earlyIsDoubleElimEmbuV1021;

            if (
                earlyWinnerAllowedV1021 &&
                earlyHasPemenangV1021 &&
                earlyIsPublishedV1021
            ) {
                resetScoreAutoStandbyCycle();

                // Publish baru / peserta winner baru membuka siklus tampilan baru.
                if (
                    winnerCycleParticipantId > 0 &&
                    winnerCycleParticipantId !== currentPid
                ) {
                    resetWinnerAutoStandbyCycle();
                }

                if (winnerStandbyLatched && winnerCycleParticipantId === currentPid) {
                    showTvStandby(true);
                    return;
                }

                stopStandbyVideo();
                renderWinnerUI(data);
                scheduleWinnerAutoStandby(data);
                return;
            }

            // V10.4 CALL GATE:
            // Berlaku untuk tampilan pertandingan AKTIF, tetapi TIDAK boleh
            // membatalkan Winner Screen yang sudah dipublish (ditangani di atas).
            if (Number(data.call_active || 0) !== 1) {
                resetScoreAutoStandbyCycle();
                resetWinnerAutoStandbyCycle();
                showTvStandby(false);
                return;
            }

            // Peserta baru = siklus pertandingan baru. Batalkan timer/latch lama.
            if (winnerCycleParticipantId > 0 && currentPid !== winnerCycleParticipantId) {
                resetWinnerAutoStandbyCycle();
            }
            if (scoreCycleKey && !scoreCycleKey.startsWith(currentPid + '|')) {
                resetScoreAutoStandbyCycle();
            }
            if (rank18StandbyParticipantId > 0 && currentPid !== rank18StandbyParticipantId) {
                resetRank18AutoStandbyCycle();
                hideEmbuRankingV1018();
            }

            // Setelah ranking/pemenang Embu selesai masa tampil 55 detik,
            // snapshot partai lama tidak boleh menghidupkan layar pertandingan lagi.
            // Standby bertahan sampai PANGGIL partai baru atau publish ranking baru.
            if (rank18StandbyLatched) {
                showTvStandby(false);
                return;
            }

            $('#tv_kategori').text(data.kategori);

            const katLower = String(data.kategori || '').toLowerCase();
            const isRandori = parseInt(data.is_randori || 0) === 1 || katLower.includes('randori');

            // V10.7 AUTHORITATIVE:
            // Embu dua sudut hanya bila pengaturan menyatakan DOUBLE ELIMINASI.
            // Field merah pada Embu biasa hanyalah slot penyimpanan internal.
            const isDoubleElimEmbu = (!isRandori && Number(data.is_double_elim || 0) === 1);
            const isNeutralEmbu = (!isRandori && !isDoubleElimEmbu);

            const hasPemenang = (data.pemenang && data.pemenang !== "" && data.pemenang !== null && data.pemenang !== "null");
            const isPublished = (parseInt(data.is_published || 0) === 1);
            const winnerPresentationAllowed = isRandori || isDoubleElimEmbu;

            // Data winner lama tidak boleh membuat Embu non-Double masuk winner screen.
            if ((!hasPemenang || !isPublished || !winnerPresentationAllowed) && winnerCycleParticipantId === currentPid) {
                resetWinnerAutoStandbyCycle();
            }

            // Normalnya winner sudah ditangani pada early gate V10.21.
            // Blok ini dipertahankan sebagai fallback agar perilaku existing tetap utuh.
            if (winnerPresentationAllowed && hasPemenang && isPublished) {
                resetScoreAutoStandbyCycle();

                if (winnerStandbyLatched && winnerCycleParticipantId === currentPid) {
                    showTvStandby(true);
                    return;
                }
                stopStandbyVideo();
                renderWinnerUI(data);
                scheduleWinnerAutoStandby(data);
                return;
            }

            // Setelah hasil Embu selesai masa tampil, snapshot polling yang sama
            // tidak boleh menyalakan scoreboard kembali. Standby bertahan sampai
            // ada PANGGIL partai baru atau nilai baru.
            if (!isRandori && scoreStandbyLatched && scoreCycleKey) {
                const scoreSide = isDoubleElimEmbu
                    ? (String(data.active_corner || 'merah').toLowerCase() === 'putih' ? 'putih' : 'merah')
                    : 'merah';
                const latchedScore = ((data.tv_scores || {})[scoreSide]) || null;

                if (
                    latchedScore &&
                    latchedScore.disahkan === true &&
                    buildScoreCycleKey(data, scoreSide, latchedScore) === scoreCycleKey
                ) {
                    showTvStandby(false);
                    return;
                }
            }

            stopStandbyVideo();
            $('#layar_standby').hide();
            $('#layar_pemenang').hide();

            // 2. Jika Randori -> Tampilkan Skor Papan Digital Dua Sudut Beserta Foto Atlet
            if (isRandori) {
                $('#layar_aktif').hide();
                $('#layar_randori').show();
                syncScoreMediaPlacement();

                $('#randori_nama_merah').text(data.nama_merah || data.nama || '-');
                $('#randori_kontingen_merah').text(data.kontingen_merah || data.kontingen || '-');
                $('#randori_skor_merah').text(Math.round(parseFloat(data.total_nilai_merah || 0)));

                $('#randori_nama_putih').text(data.nama_putih || '-');
                $('#randori_kontingen_putih').text(data.kontingen_putih || '-');
                $('#randori_skor_putih').text(Math.round(parseFloat(data.total_nilai_putih || 0)));

                // IDENTITAS VISUAL RANDORI/PERORANGAN:
                // Logo kontingen di atas, tepat 1 foto atlet di bawah logo.
                renderCategoryMedia('#randori_container_foto_merah', data, 'merah', 'border-merah', true);
                renderCategoryMedia('#randori_container_foto_putih', data, 'putih', 'border-putih', true);

            } else {
                // 3. EMBU
                $('#layar_randori').hide();
                $('#layar_aktif').show();

                let activeCorner = (data.active_corner || 'merah').toLowerCase();

                // Non-Double = satu peserta. "merah" hanya storage internal.
                if (isNeutralEmbu) activeCorner = 'merah';

                let isMerah = (activeCorner === 'merah');

                let namaTampil = isMerah ? (data.nama_merah || data.nama) : (data.nama_putih || data.nama);
                let kontingenTampil = isMerah ? (data.kontingen_merah || data.kontingen) : (data.kontingen_putih || data.kontingen);
                let classBorder = isNeutralEmbu ? 'border-neutral' : (isMerah ? 'border-merah' : 'border-putih');

                if (isNeutralEmbu) {
                    // Embu biasa: tidak ada bahasa sudut.
                    $('#label_pita')
                        .text('PESERTA')
                        .removeClass('bg-merah bg-putih')
                        .addClass('embu-neutral-label')
                        .show();
                } else {
                    const showPita = Number(data.show_pita || 0) === 1;
                    if (!showPita) {
                        $('#label_pita').text('').hide();
                    } else if (isMerah) {
                        $('#label_pita')
                            .text('PITA MERAH')
                            .removeClass('bg-putih embu-neutral-label')
                            .addClass('bg-merah')
                            .show();
                    } else {
                        $('#label_pita')
                            .text('PITA PUTIH')
                            .removeClass('bg-merah embu-neutral-label')
                            .addClass('bg-putih')
                            .show();
                    }
                }

                const tipeEmbu = getKategoriTipe(data);
                const tvState = data.tv_presentation || { mode: 'team' };
                const sideAktif = isDoubleElimEmbu ? (isMerah ? 'merah' : 'putih') : 'merah';

                // Beregu: nama pada rundown sering memang berupa nama kontingen,
                // sehingga dua label di bawah foto menjadi duplikat. Tampilkan satu kali saja.
                if (tipeEmbu === 'beregu') {
                    const namaKontingenUtama = (kontingenTampil && kontingenTampil !== '-') ? kontingenTampil : namaTampil;
                    $('#nama_atlet').text(namaKontingenUtama || '-');
                    $('#nama_kontingen').text('').hide();
                    $('#layar_aktif').addClass('mode-beregu');
                } else {
                    if(kontingenTampil&&kontingenTampil!=='-'){
                        const n=String(namaTampil||'').trim(),s='('+String(kontingenTampil).trim()+')';
                        if(n.toLowerCase().endsWith(s.toLowerCase()))namaTampil=n.slice(0,n.length-s.length).trim();
                    }
                    $('#nama_atlet').html(namaTampil);
                    $('#nama_kontingen').text(kontingenTampil).show();
                    $('#layar_aktif').removeClass('mode-beregu');
                }

                // KHUSUS EMBU BEREGU:
                // intro    = logo + nama kontingen besar
                // presensi = satu atlet besar per langkah NEXT
                // team     = kembali ke logo + seluruh foto anggota regu
                if (tipeEmbu === 'beregu' && tvState.mode === 'intro') {
                    renderBereguIntro(data, sideAktif, classBorder, namaTampil, kontingenTampil);
                } else if (tipeEmbu === 'beregu' && tvState.mode === 'presensi') {
                    renderBereguPresensi(data, tvState, sideAktif, classBorder, namaTampil, kontingenTampil);
                } else {
                    setDefaultEmbuLabelsVisible(true, tipeEmbu === 'beregu');
                    // renderCategoryMedia sudah punya participantKey. Jangan reset cache setiap 1 detik,
                    // karena itu membuat foto/logo dibongkar-pasang terus dan dapat terlihat terlambat/berkedip.
                    renderCategoryMedia('#container_foto', data, sideAktif, classBorder, false);
                    renderSnapshotScores(data, sideAktif, isDoubleElimEmbu);
                }
            }
        }

        function buildWinnerMediaLite(data, side, tipe) {
            const photos = existingSidePhotos(data, side);
            const logoRaw = side === 'merah'
                ? (data.logo_kontingen_merah || data.logo_kontingen || '')
                : (data.logo_kontingen_putih || '');
            const logo = normalizeClientMediaPath(logoRaw);

            // Beregu: jangan tampilkan 1-2 foto seolah mewakili seluruh regu.
            // Gunakan logo hanya jika memang sudah tersedia di snapshot/session.
            if (tipe === 'beregu') {
                if (!logo) return '';
                return `<img class="winner-logo-lite" src="${safeAttr(logo)}" onerror="this.style.display='none'" alt="Logo Kontingen">`;
            }

            const maxPhoto = tipe === 'berpasangan' ? 2 : 1;
            const picked = photos.slice(0, maxPhoto);
            if (picked.length > 0) {
                return picked.map(src => `<img src="${safeAttr(src)}" onerror="this.style.display='none'" alt="Foto Atlet">`).join('');
            }
            if (logo) {
                return `<img class="winner-logo-lite" src="${safeAttr(logo)}" onerror="this.style.display='none'" alt="Logo Kontingen">`;
            }
            return '';
        }

        function embuTieBreakSide(scoreData) {
            const detail = (scoreData && Array.isArray(scoreData.detail)) ? scoreData.detail : [];
            if (!detail.length) return null;

            const valT = item => Number(item && (item.t_teknik ?? item.teknik) || 0);
            const valK = item => Number(item && (item.k_total ?? item.komposisi ?? item.subtotal) || 0);
            const posisi = (item, fallback) => parseInt(item && (item.juri ?? item.posisi) || fallback, 10);

            // Sumber utama adalah flag dianulir dari snapshot resmi SAHKAN NILAI.
            let active = detail.filter(item => !item.dianulir);

            // Fallback defensif: jika histori lama tidak membawa flag dianulir,
            // tiru aturan resmi — urutkan K, buang K terendah dan K tertinggi.
            if (detail.length === 5 && active.length !== 3) {
                const sorted = detail.map((item, index) => ({ item, index, k: valK(item) }))
                    .sort((a, b) => (a.k - b.k) || (a.index - b.index));
                active = sorted.slice(1, 4).map(x => x.item);
            }

            const activeT = active.reduce((sum, item) => sum + valT(item), 0);
            const j1 = detail.find((item, index) => posisi(item, index + 1) === 1);
            const j1K = j1 ? valK(j1) : 0;
            const j1T = j1 ? valT(j1) : 0;

            // Juri 1 selalu tersedia untuk tahap tie-break 3/4,
            // baik nilainya termasuk yang dicoret maupun tidak.
            return { activeT, j1K, j1T, activeCount: active.length };
        }

        function getEmbuTieBreakReason(data) {
            const katLower = String(data && data.kategori || '').toLowerCase();
            const isRandori = katLower.includes('randori') || parseInt(data && data.is_randori || 0) === 1;
            if (isRandori) return null;

            const rawNamaPutih = String(data && data.nama_putih || '').trim();
            const rawKontingenPutih = String(data && data.kontingen_putih || '').trim();
            const hasWhiteOpponent = (rawNamaPutih !== '' && rawNamaPutih !== '-') || (rawKontingenPutih !== '' && rawKontingenPutih !== '-');
            if (!hasWhiteOpponent) return null;

            const winner = String(data && data.pemenang || '').toLowerCase();
            if (winner !== 'merah' && winner !== 'putih') return null;

            const totalMerah = Number(data && data.total_nilai_merah || 0);
            const totalPutih = Number(data && data.total_nilai_putih || 0);
            const eps = 0.0001;
            if (Math.abs(totalMerah - totalPutih) > eps) return null;

            const scores = (data && data.tv_scores) ? data.tv_scores : {};
            const merah = embuTieBreakSide(scores.merah);
            const putih = embuTieBreakSide(scores.putih);
            if (!merah || !putih || merah.activeCount !== 3 || putih.activeCount !== 3) return null;

            const fmt = value => Number(value || 0).toFixed(1);
            const activeDiff = merah.activeT - putih.activeT;
            const winnerMatchesActiveT = (winner === 'merah' && activeDiff > eps) || (winner === 'putih' && activeDiff < -eps);
            if (Math.abs(activeDiff) > eps && winnerMatchesActiveT) {
                return {
                    text: 'Nilai akhir sama. Pemenang ditentukan berdasarkan jumlah Nilai Teknik (T) dari juri yang diperhitungkan.',
                    metric: `MERAH ${fmt(merah.activeT)} · PUTIH ${fmt(putih.activeT)}`
                };
            }

            if (Math.abs(activeDiff) <= eps) {
                // Tahap 3: Nilai Total Juri 1 (K), walaupun Juri 1 dicoret.
                const j1KDiff = merah.j1K - putih.j1K;
                const winnerMatchesJ1K = (winner === 'merah' && j1KDiff > eps) || (winner === 'putih' && j1KDiff < -eps);
                if (Math.abs(j1KDiff) > eps && winnerMatchesJ1K) {
                    return {
                        text: 'Nilai akhir dan jumlah Nilai Teknik juri aktif sama. Pemenang ditentukan berdasarkan Nilai Total Juri 1.',
                        metric: `JURI 1 TOTAL · MERAH ${fmt(merah.j1K)} · PUTIH ${fmt(putih.j1K)}`
                    };
                }

                // Tahap 4: Nilai Teknik Juri 1 (T), walaupun Juri 1 dicoret.
                if (Math.abs(j1KDiff) <= eps) {
                    const j1TDiff = merah.j1T - putih.j1T;
                    const winnerMatchesJ1T = (winner === 'merah' && j1TDiff > eps) || (winner === 'putih' && j1TDiff < -eps);
                    if (Math.abs(j1TDiff) > eps && winnerMatchesJ1T) {
                        return {
                            text: 'Nilai akhir, Nilai Teknik juri aktif, dan Nilai Total Juri 1 sama. Pemenang ditentukan berdasarkan Nilai Teknik Juri 1.',
                            metric: `JURI 1 TEKNIK · MERAH ${fmt(merah.j1T)} · PUTIH ${fmt(putih.j1T)}`
                        };
                    }
                }
            }

            // Jika seluruh tahap numerik sama, keputusan terakhir adalah manual Juri 1.
            return null;
        }

        function renderWinnerTieBreakReason(data, isRandori, isSingleEmbu) {
            const box = $('#winner_tiebreak_reason');
            box.removeClass('is-visible');
            $('#winner_tiebreak_text, #winner_tiebreak_metric').text('');
            if (isRandori || isSingleEmbu) return;

            const info = getEmbuTieBreakReason(data);
            if (!info) return;
            $('#winner_tiebreak_text').text(info.text);
            $('#winner_tiebreak_metric').text(info.metric);
            box.addClass('is-visible');
        }

        function renderWinnerUI(data) {
            stopStandbyVideo();
            $('#layar_standby').hide();
            $('#layar_aktif').hide();
            $('#layar_randori').hide();
            $('#layar_pemenang').show();

            const katLower = String(data.kategori || '').toLowerCase();
            const isRandori = katLower.includes('randori') || parseInt(data.is_randori || 0) === 1;
            const tipe = getKategoriTipe(data);

            const rawNamaMerah = String(data.nama_merah || data.nama || '-').trim();
            const rawKontingenMerah = String(data.kontingen_merah || data.kontingen || '-').trim();
            const rawNamaPutih = String(data.nama_putih || '-').trim();
            const rawKontingenPutih = String(data.kontingen_putih || '-').trim();
            const hasWhiteOpponent = (rawNamaPutih !== '' && rawNamaPutih !== '-') || (rawKontingenPutih !== '' && rawKontingenPutih !== '-');
            const isSingleEmbu = !isRandori && !hasWhiteOpponent;

            const skorMerah = isRandori
                ? Math.round(parseFloat(data.total_nilai_merah || 0))
                : Number(data.total_nilai_merah || 0).toFixed(2);
            const skorPutih = isRandori
                ? Math.round(parseFloat(data.total_nilai_putih || 0))
                : Number(data.total_nilai_putih || 0).toFixed(2);

            // Randori menonjolkan nama atlet. Embu menonjolkan kontingen; nama atlet/regu menjadi sekunder.
            const embuPrimary = (nama, kontingen) => (kontingen && kontingen !== '-') ? kontingen : nama;
            const embuSecondary = (nama, kontingen) => {
                if (!nama || nama === '-') return '';
                return nama === kontingen ? '' : nama;
            };

            const namaMerah = isRandori ? rawNamaMerah : embuPrimary(rawNamaMerah, rawKontingenMerah);
            const kontingenMerah = isRandori ? rawKontingenMerah : embuSecondary(rawNamaMerah, rawKontingenMerah);
            const namaPutih = isRandori ? rawNamaPutih : embuPrimary(rawNamaPutih, rawKontingenPutih);
            const kontingenPutih = isRandori ? rawKontingenPutih : embuSecondary(rawNamaPutih, rawKontingenPutih);

            $('#pemenang_nama_merah').text(namaMerah || '-');
            $('#pemenang_kontingen_merah').text(kontingenMerah || '');
            $('#pemenang_skor_merah').text(skorMerah);
            $('#pemenang_nama_putih').text(namaPutih || '-');
            $('#pemenang_kontingen_putih').text(kontingenPutih || '');
            $('#pemenang_skor_putih').text(skorPutih);

            // Media hanya memakai data yang SUDAH ada di snapshot/session; tidak memanggil resolver/API baru.
            $('#winner_media_merah').html(buildWinnerMediaLite(data, 'merah', tipe));
            $('#winner_media_putih').html(buildWinnerMediaLite(data, 'putih', tipe));

            $('#layar_pemenang')
                .removeClass('winner-mode-single winner-mode-versus winner-mode-draw winner-side-merah winner-side-putih');
            $('#winner_merah_col, #winner_putih_col').removeClass('is-winner is-loser');
            $('#box_pemenang_merah').removeClass('winner-active-merah');
            $('#box_pemenang_putih').removeClass('winner-active-putih');
            $('#badge_merah_tag, #badge_putih_tag').html('');
            $('#winner_side_label_merah').text('PITA MERAH');
            $('#winner_side_label_putih').text('PITA PUTIH');
            $('#winner_score_label_merah, #winner_score_label_putih').text(isRandori ? 'SKOR AKHIR' : 'TOTAL NILAI');
            $('#winner_reveal_icon').text('🏆');
            renderWinnerTieBreakReason(data, isRandori, isSingleEmbu);

            if (isSingleEmbu) {
                // Tandoku/single bukan duel. Secara internal sisi merah adalah slot data,
                // tetapi publik tidak perlu melihat istilah "Pemenang Pita Merah".
                $('#layar_pemenang').addClass('winner-mode-single');
                $('#winner_reveal_icon').text('✓');
                $('#winner_reveal_kicker').text('HASIL PENAMPILAN');
                $('#judul_pengumuman_pemenang').text('PENAMPILAN SELESAI');
                $('#winner_side_label_merah').text('HASIL RESMI');
                $('#winner_score_label_merah').text('TOTAL NILAI');
                $('#winner_merah_col').addClass('is-winner');
                $('#badge_merah_tag').html('<span class="badge-result-tag">✓ NILAI RESMI</span>');
                return;
            }

            $('#layar_pemenang').addClass('winner-mode-versus');
            $('#winner_reveal_kicker').text(isRandori ? 'PERTANDINGAN SELESAI' : 'HASIL AKHIR EMBU');

            if (data.pemenang === 'merah') {
                $('#layar_pemenang').addClass('winner-side-merah');
                $('#winner_merah_col').addClass('is-winner');
                $('#winner_putih_col').addClass('is-loser');
                $('#box_pemenang_merah').addClass('winner-active-merah');
                $('#badge_merah_tag').html('<span class="badge-winner-tag">🏆 PEMENANG</span>');
                $('#judul_pengumuman_pemenang').text('PEMENANG');
            } else if (data.pemenang === 'putih') {
                $('#layar_pemenang').addClass('winner-side-putih');
                $('#winner_putih_col').addClass('is-winner');
                $('#winner_merah_col').addClass('is-loser');
                $('#box_pemenang_putih').addClass('winner-active-putih');
                $('#badge_putih_tag').html('<span class="badge-winner-tag">🏆 PEMENANG</span>');
                $('#judul_pengumuman_pemenang').text('PEMENANG');
            } else {
                $('#layar_pemenang').addClass('winner-mode-draw');
                $('#winner_reveal_icon').text('=');
                $('#winner_reveal_kicker').text('HASIL AKHIR');
                $('#judul_pengumuman_pemenang').text('PERTANDINGAN SERI (DRAW)');
            }
        }

        function renderSnapshotScores(data, sudut, isDoubleElimEmbu = false) {
            const allScores = (data && data.tv_scores) ? data.tv_scores : {};
            const scoreData = allScores[sudut] || null;
            if (scoreData && scoreData.disahkan === true && Array.isArray(scoreData.detail) && scoreData.detail.length > 0) {
                renderScoreBoard(scoreData, sudut, isDoubleElimEmbu);
                $('#wrapper_penilaian').show();
                // Presentasi saja: setelah SAHKAN NILAI, kecilkan media agar seluruh nilai muat satu layar.
                $('#layar_aktif').addClass('score-final-visible');
                syncScoreMediaPlacement();

                // V10.11 HOTFIX: hasil tetap terlihat 12 detik, lalu standby/video.
                scheduleScoreAutoStandby(data, sudut, scoreData);
            } else {
                resetScoreAutoStandbyCycle();
                $('#wrapper_penilaian').hide();
                // Sebelum disahkan, kembalikan 100% ke ukuran foto/identitas versi asli.
                $('#layar_aktif').removeClass('score-final-visible');
                syncScoreMediaPlacement();
            }
        }

        function renderScoreBoard(scoreData, sudut, isDoubleElimEmbu = false) {
            const detailJuri = Array.isArray(scoreData.detail) ? scoreData.detail : [];
            let htmlJuri = '';

            // V10.23 PRESENTATION ONLY:
            // Grid hasil mengikuti jumlah detail juri yang benar-benar dikirim backend.
            // Tidak mengubah siapa yang dihitung / dicoret dan tidak mengubah total nilai.
            const judgeCountDisplay = detailJuri.length >= 5 ? 5 : (detailJuri.length >= 3 ? 3 : Math.max(1, detailJuri.length));
            $('#row_juri_scores')
                .removeClass('judge-count-1 judge-count-2 judge-count-3 judge-count-4 judge-count-5')
                .addClass(`judge-count-${judgeCountDisplay}`)
                .attr('data-judge-count', judgeCountDisplay);
            $('#layar_aktif')
                .removeClass('judge-layout-1 judge-layout-2 judge-layout-3 judge-layout-4 judge-layout-5')
                .addClass(`judge-layout-${judgeCountDisplay}`);

            if (isDoubleElimEmbu) {
                $('#title_sudut_skor').text(`HASIL PENILAIAN JURI · ${judgeCountDisplay} WASIT (${sudut.toUpperCase()})`);
            } else {
                $('#title_sudut_skor').text(`HASIL PENILAIAN JURI · ${judgeCountDisplay} WASIT`);
            }

            // Kompatibilitas format lama + format KT terbaru.
            const readK = (item) => {
                if (item && item.k_total !== undefined) return Number(item.k_total || 0);
                if (item && item.subtotal !== undefined) return Number(item.subtotal || 0);
                return Number((item && item.komposisi) || 0);
            };
            const readT = (item) => {
                if (item && item.t_teknik !== undefined) return Number(item.t_teknik || 0);
                if (item && item.teknik !== undefined) return Number(item.teknik || 0);
                return 0;
            };

            // Normalnya backend sudah menandai juri yang dicoret dengan dianulir=true.
            // Untuk pengaturan 3 Juri: seluruh 3 Juri aktif.
            // Untuk 5 Juri: hanya 3 Juri yang tidak dicoret dihitung.
            let activeJuri = detailJuri.filter(item => !item.dianulir);

            // Safety fallback untuk histori lama yang belum punya flag dianulir benar.
            if (detailJuri.length === 3) {
                activeJuri = detailJuri.slice();
            } else if (detailJuri.length === 5 && activeJuri.length !== 3) {
                const sorted = detailJuri
                    .map((item, idx) => ({item, idx, k: readK(item)}))
                    .sort((a,b) => Math.abs(a.k-b.k) > 0.000001 ? a.k-b.k : a.idx-b.idx);
                const activeIdx = new Set(sorted.slice(1,4).map(x => x.idx));
                activeJuri = detailJuri.filter((_, idx) => activeIdx.has(idx));
            }

            const totalJuriAktif = activeJuri.reduce((sum, item) => sum + readK(item), 0);
            const totalTeknikAktif = activeJuri.reduce((sum, item) => sum + readT(item), 0);

            detailJuri.forEach(function(item, idx) {
                let dianulir = !!item.dianulir;

                // Bila histori 5 Juri tidak memiliki flag yang konsisten, gunakan fallback aktif di atas.
                if (detailJuri.length === 5 && detailJuri.filter(x => !x.dianulir).length !== 3) {
                    dianulir = !activeJuri.includes(item);
                }

                const isDianulir = dianulir ? 'val-dianulir' : '';
                const kVal = readK(item);
                const tVal = readT(item);
                htmlJuri += `
                    <div class="col">
                        <div class="juri-card ${dianulir ? 'juri-card-dicoret' : ''}">
                            <div class="juri-title">JURI ${item.juri || (idx+1)}</div>

                            <div class="juri-kt-inline-v1025 ${isDianulir}">
                                <div class="juri-kt-value-v1025 juri-k-value-v1025">${kVal.toFixed(1)}</div>
                                <div class="juri-kt-slash-v1025">/</div>
                                <div class="juri-kt-value-v1025 juri-t-value-v1025">${tVal.toFixed(1)}</div>
                            </div>
                            <div class="juri-kt-caption-v1025">K / T</div>
                        </div>
                    </div>
                `;
            });

            $('#val_total_akhir').text(Number(scoreData.total || 0).toFixed(2));
            $('#val_total_juri_aktif').text(totalJuriAktif.toFixed(1));
            $('#val_total_teknik_aktif').text(totalTeknikAktif.toFixed(1));
                        $('#val_nilai_murni').text(Number(scoreData.nilai_murni || 0).toFixed(2));
            $('#val_denda').text(Number(scoreData.denda || 0).toFixed(2));
            $('#row_juri_scores').html(htmlJuri);
        }

        $(document).ready(function() {
            fetchTVData(true);
        });
    </script>
    <script src="randori_warning_tv.js?v=1"></script>

<script>
// ===============================================================
// V10.22 RANDORI WARNING LABEL CLEAN FIX
// PRESENTATION ONLY: legacy warning keys tetap di database.
// Di Layar TV seluruh jenis peringatan ditampilkan sebagai
// "PERINGATAN WASIT" tanpa label MUNDUR/MUTER/dll.
// ===============================================================
(function () {
    const legacy = '(?:MUNDUR|MUTER|MENYERANG(?:_|\\s+)DI(?:_|\\s+)LUAR(?:_|\\s+)DO)';

    function cleanWarningLabel(value) {
        let s = String(value ?? '');

        // Bentuk yang umum: "PERINGATAN WASIT MUNDUR"
        s = s.replace(
            new RegExp('\\bPERINGATAN\\s+WASIT\\s+' + legacy + '\\b', 'gi'),
            'PERINGATAN WASIT'
        );

        // Bentuk lain: "WASIT MUNDUR"
        s = s.replace(
            new RegExp('\\bWASIT\\s+' + legacy + '\\b', 'gi'),
            'WASIT'
        );

        // Bila legacy berdiri sendiri pada badge/detail, jadikan "PERINGATAN".
        s = s.replace(
            new RegExp('\\b' + legacy + '\\b', 'gi'),
            'PERINGATAN'
        );

        // Rapikan kemungkinan duplikasi.
        s = s.replace(/\bPERINGATAN\s+WASIT\s+PERINGATAN\b/gi, 'PERINGATAN WASIT');
        s = s.replace(/\bPERINGATAN\s+PERINGATAN\b/gi, 'PERINGATAN');
        return s.replace(/\s{2,}/g, ' ').trim();
    }

    function cleanTextNode(node) {
        if (!node || node.nodeType !== Node.TEXT_NODE) return;
        const parent = node.parentElement;
        if (!parent || parent.closest('script,style,textarea')) return;

        const before = node.nodeValue || '';
        const after = cleanWarningLabel(before);
        if (after !== before) node.nodeValue = after;
    }

    function cleanTree(root) {
        if (!root) return;
        if (root.nodeType === Node.TEXT_NODE) {
            cleanTextNode(root);
            return;
        }
        if (root.nodeType !== Node.ELEMENT_NODE && root.nodeType !== Node.DOCUMENT_NODE) return;

        const walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT);
        let n;
        while ((n = walker.nextNode())) cleanTextNode(n);
    }

    function start() {
        cleanTree(document.body);

        const observer = new MutationObserver(function (mutations) {
            for (const mutation of mutations) {
                if (mutation.type === 'characterData') cleanTextNode(mutation.target);
                for (const added of mutation.addedNodes || []) cleanTree(added);
            }
        });

        observer.observe(document.body, {
            subtree: true,
            childList: true,
            characterData: true
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start, { once: true });
    } else {
        start();
    }
})();
</script>

</body>
</html>