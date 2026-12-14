<?php
// V83 — Randori: tampilkan perunggu terverifikasi sebelum Grand Final; klasemen live read-only.
// V81 — endpoint klasemen Official; agregasi V80 tetap sama.
// V80 — Rata-rata K3/T3/K1/T1 untuk Embu Non-Pool; hanya tampilan laporan.
// V79 — Rincian nilai sah Game 1 dan Game 2 pada podium Embu Non-Pool (laporan saja).
// V78 — Poin Akhir Embu Non-Pool = (Game 1 + Game 2) / 2; hanya tampilan laporan.
// V77 — Poin Akhir Embu dan anggota regu pada laporan; podium V76 tetap.
// V76: validasi seluruh Randori (single, double, multi-pool) + audit baca saja.
// V75: podium Randori Gugur mengikuti topologi Drawing terkunci, unduhan MC tanpa fallback medali lama.
// V74 — Podium Final Embu dari Drawing dan nilai sah; proteksi duplikat lintas medali.
// V73 — Rincian nilai podium Embu dua kali: K3/T3/K1/T1 dan total sah; tampilan saja.
// V72 — Pembacaan hasil resmi Game 1 + Game 2 via drawing ID dan rundown ID; skor tidak ditulis.
// V71 FINAL EMBU JUARA 3 BERSAMA - GLOBAL SETTING AUTHORITATIVE
// - Khusus Embu GAME_1 + GAME_2 / NON POOL, status Juara 3 Bersama dibaca langsung
//   dari config_aturan_pertandingan_aktif (checkbox Pengaturan Pertandingan).
// - Jika aktif: ranking 3 dan 4 = Juara 3 Bersama / dua Perunggu.
// - Tidak memakai kelas_format_config / legacy untuk keputusan ini.
// - Tidak mengubah skor, ranking, drawing, tie-break, atau hasil pertandingan.
// V70 FIX PRIORITAS ATURAN EMBU JUARA 3 BERSAMA
// - Memperbaiki konflik konfigurasi legacy kelas_format_config yang dapat menimpa setting global.
// - Prioritas efektif: juara_3_override kelas (bila benar-benar diisi) > Pengaturan Pertandingan global.
// - Untuk Embu GAME_1 + GAME_2 / NON POOL, bila Juara 3 Bersama aktif:
//   peringkat 3 DAN peringkat 4 sama-sama menjadi Juara 3 Bersama / Perunggu.
// - Kedua Perunggu ikut podium authoritative, perolehan_medali, dan klasemen kontingen.
// - Tidak mengubah skor, ranking, drawing, tie-break, atau hasil pertandingan.
// V69 EMBU JUARA 3 BERSAMA -> KLASMEN MEDALI
// - Pada Embu GAME_1 + GAME_2 / NON POOL, bila aturan Juara 3 Bersama aktif,
//   peringkat 3 dan 4 sama-sama menjadi Perunggu.
// - Kedua Perunggu masuk podium authoritative, sinkron perolehan_medali, dan klasemen kontingen.
// - Bila Juara 3 Bersama nonaktif, perilaku tetap: hanya peringkat 3 mendapat Perunggu.
// V68 EMBU DUA-KALI FINAL RANKING + POOL FINAL-GATE
// - GAME_1 + GAME_2 pada hasil_drawing = sistem DUA KALI / NON POOL, prioritas di atas jejak Pool.
// - Podium DUA KALI dihitung dari akumulasi nilai resmi Game 1 + Game 2.
// - Tie-break mengikuti Input Penilaian V50: Total -> T aktif -> K Juri 1 -> T Juri 1.
// - Guard Pool V67 tetap berlaku hanya untuk kelas Pool yang benar-benar aktif.
// V67 EMBU POOL FINAL-GATE + INTERNAL PLACEHOLDER BLOCK
// - Embu sistem POOL TIDAK BOLEH menghasilkan Juara sebelum Drawing Final tersedia
//   dan seluruh peserta Final sudah memiliki nilai resmi/disahkan.
// - Hasil penyisihan Pool tidak pernah dianggap sebagai podium akhir.
// - Placeholder internal PASANGAN #..., ATLET #..., PESERTA #..., REGU #...
//   tidak boleh tampil sebagai nama Juara/MC.
// - Kelas Pool yang Final-nya belum selesai memblokir fallback medali lama agar
//   klasemen/MC tidak menampilkan juara prematur.
// - READ-ONLY terhadap skor, drawing, rundown dan hasil pertandingan.
// V66 KONTINGEN EMBEDDED-IN-NAME FALLBACK
// - Jika nama podium berbentuk NAMA ATLET (NAMA KONTINGEN) dan kolom kontingen kosong/'-',
//   bagian dalam kurung dipindahkan ke kolom KONTINGEN secara otomatis.
// - Nama atlet pada daftar juara dibersihkan kembali tanpa teks kontingen di belakang.
// - Fallback master atlet tetap dipertahankan; skor, bagan, rundown, dan hasil tidak diubah.
// V65 KLASEMEN MEDALI FOLLOW AUTHORITATIVE BAGAN
// - Klasemen pada Catatan menghitung medali langsung dari podium bagan lengkap untuk kelas PRESTASI.
// - perolehan_medali menjadi fallback bila suatu kelas belum punya podium bagan lengkap.
// - Tidak ada double count: per kelas hanya salah satu sumber dipakai.
// - Sinkronisasi V64 setelah Refresh/Trace tetap dipertahankan.
// V64 MEDAL SYNC FROM AUTHORITATIVE BAGAN AFTER TRACE
// - Setelah tombol Refresh / Trace Pemenang, podium lengkap PRESTASI dari bagan ditulis ke perolehan_medali.
// - GET biasa tetap read-only; tidak ada penulisan medali saat halaman hanya dibuka.
// - Single Elimination Randori: 1 Emas + 1 Perak + 2 Perunggu dari loser semifinal.
// - Skor, drawing, rundown, dan database pertandingan tidak diubah.
// V63 KONTINGEN FALLBACK BY ATHLETE NAME
// - Jika kontingen pada rundown/bagan kosong, Catatan mencari kontingen dari master atlet + kontingen berdasarkan nama atlet.
// - Berlaku untuk podium Randori yang dihitung langsung dari bagan.
// - Hasil, ranking, bagan, rundown, dan database tidak diubah.
// V62 RANDORI SINGLE ELIM BRONZE FOLLOW DRAWING
// - Catatan Pertandingan membaca struktur bagan resmi hasil_drawing untuk menentukan game semifinal Randori.
// - Pada Single Elimination: dua game tepat sebelum FINAL adalah SEMIFINAL.
// - Juara 3 Bersama = dua peserta yang kalah pada kedua game semifinal bagan tersebut.
// - Tidak bergantung pada teks SEMIFINAL di rundown_detail.
// - Double Elimination dan fungsi lain tetap mengikuti aturan existing.
// V61 SINGLE ELIMINATION BRONZE FROM SEMIFINAL LOSERS
// - Single Elimination / Sistem Gugur: Juara 3 Bersama = dua peserta yang kalah di semifinal.
// - Tidak lagi memakai perebutan Juara 3 untuk sistem gugur.
// - Double Elimination tetap mengikuti aturan existing.
// - Halaman Catatan tetap READ ONLY; penulis medali tetap proses_pemenang.php.
// V60 SAFE MEDAL: proses_pemenang.php adalah satu-satunya penulis medali; tidak ada fallback game terakhir=FINAL.
// V59 READONLY-REPORT + CLASS-STATUS: GET/download tidak menulis medali; Juara Umum hanya PRESTASI; MC tetap menampilkan PRESTASI/EKSIBISI/FESTIVAL.
// V58 RULE-INTEGRATION: laporan/MC membaca sistem efektif dari proses_pemenang.php; field legacy hanya fallback di resolver.
// catatan_pertandingan.php
// PATCH V10 PARTIAL MEDAL SYNC: Juara yang sudah pasti dari bagan langsung disimpan ke perolehan_medali; klasemen tidak perlu menunggu final kelas selesai.
// PATCH V8 MC DIRECT BAGAN FALLBACK: Daftar Juara MC membaca hasil resmi bagan jika tabel medali belum lengkap.
// PATCH V12 LAPORAN AKHIR WORD: Download Laporan Akhir langsung menjadi file .DOC editable di Microsoft Word.
// PATCH V7: Download Data dihapus; Cetak Laporan + Download Daftar Juara MC tetap dipertahankan.
// Mode ini hanya dapat diaktifkan oleh gateway PHP setelah PIN Official tervalidasi.
$catatanKlasemenOnlyV81 = defined('MK_CATATAN_KLASEMEN_OFFICIAL_V81') && MK_CATATAN_KLASEMEN_OFFICIAL_V81 === true;
if (!$catatanKlasemenOnlyV81 && session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/proses_pemenang.php';
require_once __DIR__ . '/klasifikasi_medali_v70.php';

// Validasi akses Admin/Panitia
if (!$catatanKlasemenOnlyV81 && (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true)) {
    header("Location: login_admin.php");
    exit;
}



// DOWNLOAD LAPORAN AKHIR V11
// --------------------------------------------------------------------------
// Menambahkan mode Download Laporan Akhir Pertandingan dengan cover bertema
// olahraga. Cover membaca identitas dari Manajemen Logo:
// - logo_kejuaraan
// - logo_penyelenggara
// - logo_laporan_akhir
// serta judul dari setting nama_kejuaraan.
$catatan_download_laporan_akhir = (string)($_GET['download_laporan_akhir'] ?? '') === '1';
$catatan_download_juara_mc = (string)($_GET['download_juara_mc'] ?? '') === '1';
$catatan_branding = [
    'nama_kejuaraan' => "PORPROV 2026
Cabor Shorinji Kempo",
    'lokasi_tanggal' => 'Salatiga, 22 - 24 Juli 2026',
    'logo_kejuaraan' => '',
    'logo_penyelenggara' => '',
    'logo_laporan_akhir' => '',
];

if (!function_exists('catatanGetSettingValue')) {
    function catatanGetSettingValue(PDO $pdo, string $key, string $default = ''): string {
        try {
            $st = $pdo->prepare("SELECT setting_value FROM pengaturan_sistem WHERE setting_key=? LIMIT 1");
            $st->execute([$key]);
            $v = $st->fetchColumn();
            return $v === false ? $default : trim((string)$v);
        } catch (Throwable $e) {
            return $default;
        }
    }
}
if (!function_exists('catatanGetLogoPath')) {
    function catatanGetLogoPath(PDO $pdo, string $key, string $default = ''): string {
        try {
            $st = $pdo->prepare("SELECT file_path FROM pengaturan_logo WHERE logo_key=? LIMIT 1");
            $st->execute([$key]);
            $v = $st->fetchColumn();
            return $v === false ? $default : trim((string)$v);
        } catch (Throwable $e) {
            return $default;
        }
    }
}
if (!function_exists('catatanAssetSrc')) {
    function catatanAssetSrc(string $path): string {
        $path = trim(str_replace('\\', '/', $path));
        if ($path === '') return '';
        if (stripos($path, 'data:') === 0 || preg_match('~^https?://~i', $path)) return $path;
        $abs = __DIR__ . '/' . ltrim($path, '/');
        if (!is_file($abs)) return $path;
        $ext = strtolower(pathinfo($abs, PATHINFO_EXTENSION));
        $mimeMap = ['png'=>'image/png','jpg'=>'image/jpeg','jpeg'=>'image/jpeg','gif'=>'image/gif','webp'=>'image/webp','svg'=>'image/svg+xml'];
        if (!isset($mimeMap[$ext])) return $path;
        $bin = @file_get_contents($abs);
        if ($bin === false || $bin === '') return $path;
        return 'data:' . $mimeMap[$ext] . ';base64,' . base64_encode($bin);
    }
}
$catatan_branding['nama_kejuaraan'] = catatanGetSettingValue($pdo, 'nama_kejuaraan', $catatan_branding['nama_kejuaraan']);
$catatan_branding['lokasi_tanggal'] = catatanGetSettingValue($pdo, 'lokasi_tanggal', $catatan_branding['lokasi_tanggal']);
$catatan_branding['logo_kejuaraan'] = catatanGetLogoPath($pdo, 'logo_kejuaraan', '');
$catatan_branding['logo_penyelenggara'] = catatanGetLogoPath($pdo, 'logo_penyelenggara', '');
$catatan_branding['logo_laporan_akhir'] = catatanGetLogoPath($pdo, 'logo_laporan_akhir', '');


// --------------------------------------------------------------------------
// V59 - KEBIJAKAN STATUS KELAS (READ ONLY)
// PRESTASI  : masuk klasemen Juara Umum + tetap tampil di MC.
// EKSIBISI  : tidak masuk Juara Umum, tetapi hasil/podium tetap tampil di MC.
// FESTIVAL  : tidak masuk Juara Umum, tetapi juara per pool tetap tampil di MC.
// --------------------------------------------------------------------------
if (!function_exists('catatanTableExistsReadOnly')) {
    function catatanTableExistsReadOnly(PDO $pdo, string $table): bool {
        try {
            $st = $pdo->prepare('SHOW TABLES LIKE ?');
            $st->execute([$table]);
            return (bool)$st->fetchColumn();
        } catch (Throwable $e) {
            return false;
        }
    }
}

if (!function_exists('catatanClassPolicy')) {
    function catatanClassPolicy(PDO $pdo, int $kelasId): array {
        static $cache = [];
        if ($kelasId <= 0) return ['status'=>'PRESTASI','hitung_juara_umum'=>0,'label'=>'PRESTASI'];
        if (isset($cache[$kelasId])) return $cache[$kelasId];

        $out = ['status'=>'PRESTASI','hitung_juara_umum'=>1,'label'=>'PRESTASI'];

        // Resolver aturan utama bila tersedia. Hanya SELECT/SHOW, tidak menulis data.
        try {
            if (function_exists('mkAturanPodiumKelas')) {
                $cfg = function_exists('mkLoadAturanAktif') ? mkLoadAturanAktif($pdo) : null;
                $pod = mkAturanPodiumKelas($pdo, $kelasId, $cfg);
                $status = strtoupper(trim((string)($pod['status_medali'] ?? 'MEDALI')));
                $hitung = !empty($pod['hitung_medali']) ? 1 : 0;
                if ($status === 'FESTIVAL') $out['status'] = 'FESTIVAL';
                elseif ($status === 'EKSIBISI') $out['status'] = 'EKSIBISI';
                else $out['status'] = $hitung ? 'PRESTASI' : 'EKSIBISI';
                $out['hitung_juara_umum'] = $hitung;
            }
        } catch (Throwable $e) {}

        // Pengaturan format kelas menjadi pengaman kedua dan lebih eksplisit.
        try {
            if (catatanTableExistsReadOnly($pdo, 'kelas_format_config')) {
                $st = $pdo->prepare("SELECT aktifkan_format_baru,status_kelas,hitung_juara_umum FROM kelas_format_config WHERE kelas_id=? LIMIT 1");
                $st->execute([$kelasId]);
                if ($row = $st->fetch(PDO::FETCH_ASSOC)) {
                    if ((int)($row['aktifkan_format_baru'] ?? 0) === 1) {
                        $status = strtoupper(trim((string)($row['status_kelas'] ?? 'PRESTASI')));
                        if (!in_array($status, ['PRESTASI','EKSIBISI','FESTIVAL'], true)) $status = 'PRESTASI';
                        $out['status'] = $status;
                        $out['hitung_juara_umum'] = ($status === 'PRESTASI' && (int)($row['hitung_juara_umum'] ?? 1) === 1) ? 1 : 0;
                    }
                }
            }
        } catch (Throwable $e) {}

        $out['label'] = $out['status'] === 'PRESTASI'
            ? 'PRESTASI'
            : ($out['status'] . ' · TIDAK MASUK JUARA UMUM');
        return $cache[$kelasId] = $out;
    }
}

// V71 - Resolver GLOBAL langsung dari tabel Pengaturan Pertandingan.
// Dipakai khusus Embu GAME_1 + GAME_2 agar checkbox global benar-benar authoritative.
if (!function_exists('catatanGlobalJuara3BersamaEmbuV71')) {
    function catatanGlobalJuara3BersamaEmbuV71(PDO $pdo): bool {
        // Sumber utama: JSON yang disimpan halaman pengaturan_pertandingan.php.
        try {
            $q = $pdo->query("SELECT config_json FROM config_aturan_pertandingan_aktif WHERE id=1 LIMIT 1");
            $json = $q ? $q->fetchColumn() : false;
            if ($json !== false && trim((string)$json) !== '') {
                $cfg = json_decode((string)$json, true);
                if (is_array($cfg)) {
                    return !empty($cfg['podium']['embu']['juara_3_bersama']);
                }
            }
        } catch (Throwable $e) {}

        // Fallback helper aktif bila tabel/JSON tidak tersedia.
        try {
            if (function_exists('mkLoadAturanAktif')) {
                $cfg = mkLoadAturanAktif($pdo);
                if (is_array($cfg)) return !empty($cfg['podium']['embu']['juara_3_bersama']);
            }
        } catch (Throwable $e) {}

        return false;
    }
}

// V70 - Resolver podium Embu khusus laporan/klasemen.
// UI Pengaturan Pertandingan menyatakan setting global adalah default, sedangkan
// kelas hanya boleh menggantinya melalui override kelas yang eksplisit.
// Karena itu kelas_format_config.juara_3_bersama legacy TIDAK boleh diam-diam
// membatalkan setting global untuk kelas PRESTASI yang tidak memiliki override.
if (!function_exists('catatanJuara3BersamaEmbuV70')) {
    function catatanJuara3BersamaEmbuV70(PDO $pdo, int $kelasId): bool {
        $global = false;

        try {
            $cfg = function_exists('mkLoadAturanAktif') ? mkLoadAturanAktif($pdo) : [];
            if (function_exists('mkNormalisasiConfigAturan')) {
                $cfg = mkNormalisasiConfigAturan(is_array($cfg) ? $cfg : []);
            }
            if (function_exists('mkDefaultJuara3Bersama')) {
                $global = (bool)mkDefaultJuara3Bersama(is_array($cfg) ? $cfg : [], 'embu');
            } else {
                $global = !empty($cfg['podium']['embu']['juara_3_bersama']);
            }
        } catch (Throwable $e) {
            $global = false;
        }

        // Override kelas yang benar-benar eksplisit tetap menjadi prioritas tertinggi.
        // NULL / string kosong berarti kelas mengikuti setting global.
        try {
            $st = $pdo->prepare("SELECT juara_3_override FROM master_kelas WHERE id=? LIMIT 1");
            $st->execute([$kelasId]);
            $override = $st->fetchColumn();
            if ($override !== false && $override !== null && $override !== '') {
                return ((int)$override === 1);
            }
        } catch (Throwable $e) {
            // Skema lama tanpa juara_3_override: langsung gunakan setting global.
        }

        return $global;
    }
}

if (!function_exists('catatanNormName')) {
    function catatanNormName(string $v): string {
        $v = trim((string)preg_replace('/\\s*\\([^()]+\\)\\s*$/u', '', trim($v)));
        $v = preg_replace('/\\s+/u', ' ', $v);
        return mb_strtolower((string)$v, 'UTF-8');
    }
}

// Ranking read-only untuk Embu non-Prestasi yang tampil satu peserta per rundown.
// Dipakai untuk Eksibisi dan Festival; tidak pernah menulis perolehan_medali.
if (!function_exists('catatanMcRankEmbuNonPrestasi')) {
    function catatanMcRankEmbuNonPrestasi(PDO $pdo, int $kelasId, string $statusKelas): ?array {
        $statusKelas = strtoupper(trim($statusKelas));
        if (!in_array($statusKelas, ['EKSIBISI','FESTIVAL'], true)) return null;

        $actual = static function(string $v): bool {
            $v = trim($v);
            if ($v === '' || $v === '-' || stripos($v, 'BYE') !== false) return false;
            return !preg_match('/^(?:Pemenang|Kalah|Loser|Winner)\\s+G-?\\s*\\d+$/i', $v);
        };

        try {
            $st = $pdo->prepare("SELECT id,urutan,keterangan_partai,atlet_merah,atlet_putih,kontingen_merah,kontingen_putih FROM rundown_detail WHERE master_kelas_id=? ORDER BY urutan,id");
            $st->execute([$kelasId]);
            $rdRows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            return null;
        }

        $participants = [];
        foreach ($rdRows as $r) {
            $red = trim((string)($r['atlet_merah'] ?? ''));
            $white = trim((string)($r['atlet_putih'] ?? ''));
            $ra = $actual($red); $wa = $actual($white);
            // Ranking langsung/Festival hanya aman dibaca bila satu rundown mewakili satu peserta.
            if ($ra === $wa) continue;
            $side = $ra ? 'merah' : 'putih';
            $participants[(int)$r['id']] = [
                'rundown_id'=>(int)$r['id'],
                'urutan'=>(int)($r['urutan'] ?? 0),
                'ket'=>(string)($r['keterangan_partai'] ?? ''),
                'nama'=>$ra ? $red : $white,
                'kontingen'=>trim((string)($ra ? ($r['kontingen_merah'] ?? '') : ($r['kontingen_putih'] ?? ''))),
                'side'=>$side,
                'pool'=>'',
            ];
        }
        if (!$participants) return null;

        // Festival: kaitkan nama atlet dengan pool drawing aktif/terakhir bila tabel tersedia.
        $poolByKey = [];
        $poolByName = [];
        if ($statusKelas === 'FESTIVAL' && catatanTableExistsReadOnly($pdo, 'festival_pool_peserta')) {
            try {
                $runId = '';
                if (catatanTableExistsReadOnly($pdo, 'festival_drawing_state')) {
                    $q=$pdo->prepare("SELECT run_id FROM festival_drawing_state WHERE kelas_id=? LIMIT 1");
                    $q->execute([$kelasId]); $runId=trim((string)$q->fetchColumn());
                }
                if ($runId === '') {
                    $q=$pdo->prepare("SELECT run_id FROM festival_pool_peserta WHERE kelas_id=? ORDER BY id DESC LIMIT 1");
                    $q->execute([$kelasId]); $runId=trim((string)$q->fetchColumn());
                }
                if ($runId !== '') {
                    $q=$pdo->prepare("SELECT f.pool_code,a.nama_lengkap,k.nama_kontingen FROM festival_pool_peserta f JOIN atlet a ON a.id=f.atlet_id LEFT JOIN kontingen k ON k.id=a.kontingen_id WHERE f.kelas_id=? AND f.run_id=? ORDER BY f.pool_no,f.slot_no,f.id");
                    $q->execute([$kelasId,$runId]);
                    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $x) {
                        $nm=catatanNormName((string)($x['nama_lengkap'] ?? ''));
                        $kn=mb_strtolower(trim((string)($x['nama_kontingen'] ?? '')), 'UTF-8');
                        $pool=trim((string)($x['pool_code'] ?? ''));
                        if ($nm !== '' && $pool !== '') {
                            $poolByKey[$nm.'|'.$kn]=$pool;
                            $poolByName[$nm][]=$pool;
                        }
                    }
                }
            } catch (Throwable $e) {}
        }

        // Ambil hasil resmi terbaru per rundown.
        $ids=array_keys($participants);
        $ph=implode(',',array_fill(0,count($ids),'?'));
        $scores=[];
        try {
            $args=array_merge([$kelasId],$ids);
            $q=$pdo->prepare("SELECT he.* FROM hasil_embu he JOIN (SELECT peserta_id,MAX(id) max_id FROM hasil_embu WHERE kelas_id=? AND peserta_id IN ($ph) GROUP BY peserta_id) z ON z.max_id=he.id");
            $q->execute($args);
            foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $he) $scores[(int)$he['peserta_id']]=$he;
        } catch (Throwable $e) {
            return null;
        }
        if (count($scores) < count($participants)) return null; // jangan menebak sebelum semua peserta punya hasil resmi.

        $groups=[];
        foreach ($participants as $rid=>$p) {
            if (!isset($scores[$rid])) return null;
            $he=$scores[$rid];
            $score=(float)($he['total_nilai'] ?? 0);
            $detail=$p['side']==='putih' ? ($he['detail_juri_putih'] ?? '') : ($he['detail_juri_merah'] ?? $he['detail_juri'] ?? '');
            $tech=function_exists('pmEmbuTech') ? (float)pmEmbuTech($detail,false) : 0.0;
            $j1=function_exists('pmEmbuTech') ? (float)pmEmbuTech($detail,true) : 0.0;
            $pool='';
            if ($statusKelas==='FESTIVAL') {
                $nm=catatanNormName((string)$p['nama']);
                $kn=mb_strtolower(trim((string)$p['kontingen']), 'UTF-8');
                $pool=$poolByKey[$nm.'|'.$kn] ?? '';
                if ($pool==='' && isset($poolByName[$nm])) {
                    $u=array_values(array_unique($poolByName[$nm]));
                    if (count($u)===1) $pool=$u[0];
                }
                if ($pool==='' && preg_match('/\\bPOOL\\s*[-:]?\\s*([A-Z0-9]+)\\b/i',(string)$p['ket'],$m)) $pool=strtoupper($m[1]);
                if ($pool==='') return null; // fail-safe: juara Festival harus jelas pool-nya.
            }
            $p['score']=$score; $p['tech']=$tech; $p['j1']=$j1; $p['pool']=$pool;
            $groups[$statusKelas==='FESTIVAL' ? $pool : 'EKSIBISI'][]=$p;
        }

        $out=[];
        foreach ($groups as $pool=>$list) {
            usort($list,static function($a,$b){
                foreach (['score','tech','j1'] as $k) {
                    $av=(float)($a[$k]??0); $bv=(float)($b[$k]??0);
                    if (abs($av-$bv)>0.00001) return $av>$bv ? -1 : 1;
                }
                return (int)($a['urutan']??0) <=> (int)($b['urutan']??0);
            });
            $limit=$statusKelas==='FESTIVAL' ? min(4,count($list)) : min(3,count($list));
            for($i=0;$i<$limit;$i++) {
                $rank=$i+1;
                if ($rank===1) { $jenis='Emas'; $label='Juara 1'; }
                elseif ($rank===2) { $jenis='Perak'; $label='Juara 2'; }
                else { $jenis='Perunggu'; $label=$statusKelas==='FESTIVAL' ? 'Juara 3 Bersama' : 'Juara 3'; }
                if ($statusKelas==='FESTIVAL') { $poolTampil=preg_replace('/^POOL[\s_-]*/i','',(string)$pool); $label='Pool '.($poolTampil!==''?$poolTampil:$pool).' · '.$label; }
                $out[]=['label'=>$label,'medali'=>$jenis,'nama'=>$list[$i]['nama'],'kontingen'=>$list[$i]['kontingen'],'confirmed'=>true];
            }
        }
        if (!$out) return null;
        return [
            'pemenang'=>$out,
            'lengkap'=>true,
            'catatan'=>$statusKelas==='FESTIVAL'
                ? 'Festival: juara ditampilkan per pool dan tidak dihitung dalam Juara Umum.'
                : 'Eksibisi: podium tetap ditampilkan untuk MC dan tidak dihitung dalam Juara Umum.',
        ];
    }
}

// AUTO MEDALI V4 + REFRESH / TRACE PEMENANG LANGSUNG DARI BAGAN FINAL
// --------------------------------------------------------------------------
// Tujuan:
// - Tetap mempertahankan sinkronisasi juara/medali existing.
// - Menambahkan tombol REFRESH / TRACE PEMENANG untuk membaca ulang hasil bagan.
// - Tidak mengubah skor, hasil pertandingan, rundown, drawing, atau status pertandingan.
// - Yang dapat diperbarui hanyalah data turunan juara/medali pada perolehan_medali.
// --------------------------------------------------------------------------
if (!$catatanKlasemenOnlyV81 && empty($_SESSION['catatan_trace_csrf'])) {
    try {
        $_SESSION['catatan_trace_csrf'] = bin2hex(random_bytes(24));
    } catch (\Throwable $e) {
        $_SESSION['catatan_trace_csrf'] = hash('sha256', session_id() . microtime(true));
    }
}
$catatan_trace_csrf = $catatanKlasemenOnlyV81 ? '' : (string)$_SESSION['catatan_trace_csrf'];

if (!function_exists('catatanTracePemenangDariBagan')) {
    function catatanTracePemenangDariBagan(PDO $pdo): array {
        $out = [
            'mode' => 'none',
            'source' => 'drawing_bagan/log_skor_bagan + hasil_embu official winner',
            'randori' => null,
            'embu' => null,
            'errors' => [],
            'ran_at' => date('Y-m-d H:i:s'),
        ];

        // Versi proses_pemenang terbaru: satu fungsi untuk seluruh kelas Prestasi.
        if (function_exists('sinkronSemuaMedaliPrestasi')) {
            try {
                $all = sinkronSemuaMedaliPrestasi($pdo);
                $out['mode'] = 'prestasi_all';
                if (is_array($all)) {
                    $out['randori'] = $all['randori'] ?? null;
                    $out['embu'] = $all['embu'] ?? null;
                    $out['raw'] = $all;
                }
                return $out;
            } catch (\Throwable $e) {
                $out['errors'][] = 'Sinkronisasi seluruh kelas: ' . $e->getMessage();
                // Lanjut ke fallback per jenis di bawah.
            }
        }

        $out['mode'] = 'fallback_per_jenis';

        // RANDORI Double Elimination.
        if (function_exists('sinkronSemuaMedaliRandoriDouble')) {
            try {
                $out['randori'] = sinkronSemuaMedaliRandoriDouble($pdo);
            } catch (\Throwable $e) {
                $out['errors'][] = 'Randori: ' . $e->getMessage();
            }
        }

        // EMBU: bila helper semua kelas belum tersedia, trace satu per satu.
        if (function_exists('sinkronMedaliEmbuPrestasi')) {
            $sum = ['checked'=>0, 'complete'=>0, 'synced'=>0, 'errors'=>[]];
            try {
                $st = $pdo->query("SELECT id FROM master_kelas WHERE LOWER(TRIM(jenis_lomba))='embu' ORDER BY id ASC");
                foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $idRaw) {
                    $kelasId = (int)$idRaw;
                    if ($kelasId <= 0) continue;
                    $sum['checked']++;
                    try {
                        $r = sinkronMedaliEmbuPrestasi($pdo, $kelasId);
                        if (!empty($r['complete'])) $sum['complete']++;
                        if (!empty($r['synced'])) $sum['synced']++;
                        if (!empty($r['reason']) && empty($r['complete'])) {
                            $sum['errors'][$kelasId] = (string)$r['reason'];
                        }
                    } catch (\Throwable $e) {
                        $sum['errors'][$kelasId] = $e->getMessage();
                    }
                }
            } catch (\Throwable $e) {
                $out['errors'][] = 'Embu: ' . $e->getMessage();
            }
            $out['embu'] = $sum;
        }

        return $out;
    }
}

// Aksi manual tombol REFRESH / TRACE PEMENANG.
if (!$catatanKlasemenOnlyV81 && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'refresh_trace_pemenang' && ($_GET['audit_randori']??'')!=='1') {
    $token = (string)($_POST['csrf'] ?? '');
    if ($token === '' || !hash_equals($catatan_trace_csrf, $token)) {
        $_SESSION['catatan_trace_flash'] = [
            'ok' => false,
            'message' => 'Refresh dibatalkan: token keamanan tidak valid.',
            'ran_at' => date('Y-m-d H:i:s'),
        ];
    } else {
        try {
            $manualResult = catatanTracePemenangDariBagan($pdo);
            $_SESSION['catatan_trace_flash'] = [
                'ok' => empty($manualResult['errors']),
                'message' => 'Trace pemenang selesai. Hasil podium authoritative dari bagan akan disinkronkan ke klasemen medali setelah redirect.',
                'result' => $manualResult,
                'ran_at' => $manualResult['ran_at'] ?? date('Y-m-d H:i:s'),
            ];
        } catch (\Throwable $e) {
            $_SESSION['catatan_trace_flash'] = [
                'ok' => false,
                'message' => 'Trace pemenang gagal: ' . $e->getMessage(),
                'ran_at' => date('Y-m-d H:i:s'),
            ];
        }
    }

    // PRG pattern: cegah POST terulang saat browser di-refresh.
    header('Location: ' . basename($_SERVER['PHP_SELF']) . '?trace_refreshed=1');
    exit;
}

$catatan_trace_flash = null;
if (!$catatanKlasemenOnlyV81 && !empty($_SESSION['catatan_trace_flash']) && is_array($_SESSION['catatan_trace_flash'])) {
    $catatan_trace_flash = $_SESSION['catatan_trace_flash'];
    unset($_SESSION['catatan_trace_flash']);
}

// V59: GET halaman, cetak, Download Laporan Akhir, dan Download MC harus READ ONLY.
// Sinkronisasi medali hanya boleh berjalan setelah aksi POST "Refresh / Trace Pemenang".
$medal_sync_result = null;
$medal_sync_error = '';
if ($catatan_trace_flash && !empty($catatan_trace_flash['result'])) {
    $medal_sync_result = $catatan_trace_flash['result']['raw'] ?? [
        'randori' => $catatan_trace_flash['result']['randori'] ?? null,
        'embu' => $catatan_trace_flash['result']['embu'] ?? null,
    ];
    if (!empty($catatan_trace_flash['result']['errors'])) {
        $medal_sync_error = implode(' | ', array_map('strval', (array)$catatan_trace_flash['result']['errors']));
    }
}



// 0B. Ambil daftar juara per kelas untuk tampilan MC.
if (!function_exists('ambilDaftarJuaraPerKelas')) {
    function ambilDaftarJuaraPerKelas(PDO $pdo): array {
        try {
            // READ ONLY: jangan CREATE/ALTER tabel saat halaman laporan hanya dibuka.
            if (!catatanTableExistsReadOnly($pdo, 'perolehan_medali')) return [];

            $cols = function_exists('pmTableColumns') ? pmTableColumns($pdo, 'perolehan_medali') : [];
            if (!$cols) {
                $stCols = $pdo->query("SHOW COLUMNS FROM perolehan_medali");
                foreach ($stCols->fetchAll(PDO::FETCH_ASSOC) as $c) {
                    $cols[strtolower((string)$c['Field'])] = $c;
                }
            }
            if (!isset($cols['jenis_medali'], $cols['kontingen_id'])) return [];

            $joins = ["LEFT JOIN kontingen k ON k.id = pm.kontingen_id"];
            $classExpr = isset($cols['kelas_id']) ? 'pm.kelas_id' : 'NULL';
            $nameParts = [];

            if (isset($cols['nama_atlet'])) $nameParts[] = "NULLIF(TRIM(pm.nama_atlet), '')";
            if (isset($cols['nama_peserta'])) $nameParts[] = "NULLIF(TRIM(pm.nama_peserta), '')";

            if (isset($cols['atlet_id'])) {
                $joins[] = "LEFT JOIN atlet a_pm ON a_pm.id = pm.atlet_id";
                $nameParts[] = "NULLIF(TRIM(a_pm.nama_lengkap), '')";
            }
            if (isset($cols['peserta_id'])) {
                // Pada skema kompatibilitas lama, peserta_id disimpan sebagai ID atlet.
                $joins[] = "LEFT JOIN atlet a_peserta ON a_peserta.id = pm.peserta_id";
                $nameParts[] = "NULLIF(TRIM(a_peserta.nama_lengkap), '')";
            }
            if (isset($cols['hasil_drawing_id'])) {
                $joins[] = "LEFT JOIN hasil_drawing hd_pm ON hd_pm.id = pm.hasil_drawing_id";
                $joins[] = "LEFT JOIN atlet a_hd ON a_hd.id = hd_pm.peserta_id";
                $nameParts[] = "NULLIF(TRIM(a_hd.nama_lengkap), '')";
                $classExpr = isset($cols['kelas_id']) ? 'COALESCE(pm.kelas_id, hd_pm.kelas_id)' : 'hd_pm.kelas_id';
            }

            $joins[] = "LEFT JOIN master_kelas mk ON mk.id = {$classExpr}";
            $namaExpr = $nameParts ? ('COALESCE(' . implode(', ', $nameParts) . ", '-')") : "'-'";
            $kontingenParts = ["NULLIF(TRIM(k.nama_kontingen), '')"];
            if (isset($cols['nama_kontingen'])) $kontingenParts[] = "NULLIF(TRIM(pm.nama_kontingen), '')";
            $kontingenExpr = 'COALESCE(' . implode(', ', $kontingenParts) . ", '-')";
            $idExpr = isset($cols['id']) ? 'pm.id' : '0';

            $sql = "SELECT {$classExpr} AS kelas_id,
                           mk.nama_kategori, mk.jenis_lomba,
                           pm.jenis_medali,
                           {$namaExpr} AS nama_pemenang,
                           {$kontingenExpr} AS nama_kontingen,
                           {$idExpr} AS medal_id
                    FROM perolehan_medali pm
                    " . implode("\n", $joins) . "
                    WHERE {$classExpr} IS NOT NULL
                      AND mk.id IS NOT NULL
                      AND pm.jenis_medali IN ('Emas','Perak','Perunggu')
                    ORDER BY
                        CASE WHEN LOWER(TRIM(mk.jenis_lomba))='randori' THEN 0 ELSE 1 END,
                        mk.nama_kategori ASC,
                        CASE pm.jenis_medali WHEN 'Emas' THEN 1 WHEN 'Perak' THEN 2 WHEN 'Perunggu' THEN 3 ELSE 9 END,
                        {$idExpr} ASC";
            return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            return [];
        }
    }
}

$baris_juara = ambilDaftarJuaraPerKelas($pdo);
$juara_per_kelas = [];
$catatan_mc_source_stats = ['db'=>0, 'bagan'=>0, 'kelas_bagan'=>0];

// Sumber 1: tabel perolehan_medali (tetap dipertahankan untuk kompatibilitas/klasemen).
foreach ($baris_juara as $j) {
    $kid = (int)($j['kelas_id'] ?? 0);
    if ($kid <= 0) continue;
    // Non-Prestasi tidak boleh mengambil fallback dari perolehan_medali karena tabel itu khusus Juara Umum.
    $policyMcDb = catatanClassPolicy($pdo, $kid);
    if (($policyMcDb['status'] ?? 'PRESTASI') !== 'PRESTASI') continue;
    if (!isset($juara_per_kelas[$kid])) {
        $juara_per_kelas[$kid] = [
            'kelas_id' => $kid,
            'nama_kategori' => (string)($j['nama_kategori'] ?? '-'),
            'jenis_lomba' => (string)($j['jenis_lomba'] ?? '-'),
            'pemenang' => [],
            'sumber' => 'perolehan_medali',
        ];
    }
    $jenis = (string)($j['jenis_medali'] ?? '');
    $label = $jenis === 'Emas' ? 'Juara 1' : ($jenis === 'Perak' ? 'Juara 2' : 'Juara 3');
    if ($jenis === 'Perunggu') {
        $jenisLombaMc = strtolower(trim((string)($j['jenis_lomba'] ?? '')));
        if ($jenisLombaMc === 'embu') {
            if (catatanJuara3BersamaEmbuV70($pdo, $kid)) $label = 'Juara 3 Bersama';
        } else {
            $podiumKelas = function_exists('mkAturanPodiumKelas') ? mkAturanPodiumKelas($pdo, $kid, mkLoadAturanAktif($pdo)) : ['juara_3_bersama'=>0];
            if (!empty($podiumKelas['juara_3_bersama'])) $label = 'Juara 3 Bersama';
        }
    }
    $juara_per_kelas[$kid]['pemenang'][] = [
        'label' => $label,
        'medali' => $jenis,
        'nama' => (string)($j['nama_pemenang'] ?? '-'),
        'kontingen' => (string)($j['nama_kontingen'] ?? '-'),
    ];
    $catatan_mc_source_stats['db']++;
}

// Sumber 2 (authoritative fallback): hitung langsung dari hasil resmi bagan.
// Ini mencegah daftar MC kosong ketika perolehan_medali gagal/terlambat terisi,
// padahal G-14/G-15 Randori atau final Embu sebenarnya sudah selesai.

// ==========================================================================
// V68 — EMBU DUA KALI / GAME 1 + GAME 2
// ==========================================================================
// Ranking dibuat dari penilaian_embu_disahkan, bukan ranking tampilan sementara.
// Sistem aktif ditentukan dari hasil_drawing:
// bila GAME_1 dan GAME_2 keduanya ada -> DUA KALI / NON POOL.
// ==========================================================================
if (!function_exists('catatanV68Norm')) {
    function catatanV68Norm(string $v): string {
        $v = trim((string)$v);
        $v = preg_replace('/\s+/u', ' ', $v) ?? $v;
        return function_exists('mb_strtolower') ? mb_strtolower($v, 'UTF-8') : strtolower($v);
    }
}
if (!function_exists('catatanV68DetailIsKtV2')) {
    function catatanV68DetailIsKtV2(array $dj): bool {
        return (int)($dj['kt_version'] ?? 0) >= 2
            || array_key_exists('k_total', $dj)
            || array_key_exists('t_teknik', $dj);
    }
}
if (!function_exists('catatanV68JudgeK')) {
    function catatanV68JudgeK(array $dj): float {
        if (catatanV68DetailIsKtV2($dj)) {
            if (array_key_exists('k_total', $dj)) return (float)$dj['k_total'];
            if (array_key_exists('komposisi', $dj)) return (float)$dj['komposisi'];
            return (float)($dj['subtotal'] ?? 0);
        }
        if (array_key_exists('subtotal', $dj)) return (float)$dj['subtotal'];
        return (float)($dj['komposisi'] ?? 0) + (float)($dj['teknik'] ?? 0);
    }
}
if (!function_exists('catatanV68JudgeT')) {
    function catatanV68JudgeT(array $dj): float {
        if (catatanV68DetailIsKtV2($dj)) {
            if (array_key_exists('t_teknik', $dj)) return (float)$dj['t_teknik'];
            return (float)($dj['teknik'] ?? 0);
        }
        return (float)($dj['komposisi'] ?? 0);
    }
}
// V73: validate display metadata without changing the existing tie-break.
function catatanV73DetailComplete(array $detail): bool {
    $positions=[];
    foreach ($detail as $idx=>$dj) {
        if (!is_array($dj)) continue;
        $pos=(int)($dj['juri']??$dj['posisi']??$dj['posisi_juri']??($idx+1));
        if ($pos<1 || isset($positions[$pos])) return false;
        $positions[$pos]=true;
        if (catatanV68DetailIsKtV2($dj)) {
            $k=$dj['k_total']??$dj['komposisi']??$dj['subtotal']??null;
            $t=$dj['t_teknik']??$dj['teknik']??null;
            if (!is_numeric($k)||!is_numeric($t)) return false;
        } else {
            if (!is_numeric($dj['komposisi']??null)) return false;
            if (array_key_exists('subtotal',$dj)) { if(!is_numeric($dj['subtotal'])) return false; }
            elseif (!is_numeric($dj['teknik']??null)) return false;
        }
    }
    return in_array(count($positions),[3,5],true) && isset($positions[1]);
}
function catatanV73ScoreFields(): array {
    return ['active_k'=>'K 3 Wasit','active_t'=>'T 3 Wasit','chief_k'=>'K Wasit 1','chief_t'=>'T Wasit 1','score'=>'Total Nilai'];
}
function catatanV73ScoreText(array $row,string $field): string {
    $v=$row['score_detail_v73'][$field]??null;
    if(!is_numeric($v)||!is_finite((float)$v))return '-';
    // V80: aggregate metrics are kept unchanged for ranking. Divide only at display.
    if(($row['poin_mode_v78']??'')==='dua_kali' && in_array($field,['active_k','active_t','chief_k','chief_t'],true)) {
        $v=(float)$v/2.0;
    }
    return number_format((float)$v,2,'.','');
}
function catatanV73AttachScore(array $row,array $rank): array {
    $metrics=[];
    foreach(catatanV73ScoreFields() as $field=>$label) {
        $metrics[$field]=($field==='score'||!empty($rank['metrics_available'])) && is_numeric($rank[$field]??null) ? (float)$rank[$field] : null;
    }
    $row['score_detail_v73']=$metrics;
    return $row;
}
function catatanV73HasScores(array $class): bool {
    foreach(($class['pemenang']??[]) as $p) if(isset($p['score_detail_v73'])) return true;
    return false;
}
if (!function_exists('catatanV68TieMetrics')) {
    function catatanV68TieMetrics($detailJson): array {
        $fallback=['active_k'=>0.0,'active_t'=>0.0,'chief_k'=>0.0,'chief_t'=>0.0,'metrics_available'=>false];
        if (empty($detailJson)) return $fallback;
        $detail=is_array($detailJson)?$detailJson:json_decode((string)$detailJson,true);
        if (!is_array($detail) || !$detail) return $fallback;

        $rows=[];
        foreach($detail as $idx=>$dj){
            if(!is_array($dj)) continue;
            $rows[]=[
                'idx'=>(int)$idx,
                'pos'=>(int)($dj['juri'] ?? $dj['posisi'] ?? $dj['posisi_juri'] ?? ($idx+1)),
                'k'=>catatanV68JudgeK($dj),
                't'=>catatanV68JudgeT($dj),
                'dianulir'=>!empty($dj['dianulir']),
            ];
        }
        if(!$rows) return $fallback;

        $active=array_values(array_filter($rows,static fn($r)=>empty($r['dianulir'])));
        if(count($rows)===5 && count($active)!==3){
            $sorted=$rows;
            usort($sorted,static function($a,$b){
                if(abs((float)$a['k']-(float)$b['k'])>0.000001)
                    return (float)$a['k'] < (float)$b['k'] ? -1 : 1;
                return (int)$a['idx'] <=> (int)$b['idx'];
            });
            $active=array_slice($sorted,1,3);
        }
        if(count($rows)===3) $active=$rows;

        $activeK=0.0;
        $activeT=0.0;
        foreach($active as $r) { $activeK+=(float)$r['k']; $activeT+=(float)$r['t']; }

        $chief=null;
        foreach($rows as $r){
            if((int)$r['pos']===1){$chief=$r;break;}
        }
        return [
            'active_k'=>$activeK,
            'active_t'=>$activeT,
            'chief_k'=>$chief?(float)$chief['k']:0.0,
            'chief_t'=>$chief?(float)$chief['t']:0.0,
            'metrics_available'=>in_array(count($rows),[3,5],true) && count($active)===3 && $chief!==null && catatanV73DetailComplete($detail),
        ];
    }
}
function catatanV72DrawingNormKategoriV58(string $s): string {
    $s = strtoupper(trim($s));
    $s = str_replace(
        ['≤','≥','–','—','−','_','/','\\','(',')','[',']','{','}',',','.',':',';'],
        [' <= ',' >= ','-','-','-',' ',' ',' ',' ',' ',' ',' ',' ',' ',' ',' '],
        $s
    );
    $s = preg_replace('/\s+/u', ' ', $s) ?? $s;
    return trim($s);
}

function catatanV72DrawingJenisEmbuV58(string $s): string {
    $n = catatanV72DrawingNormKategoriV58($s);
    if (strpos($n,'TANDOKU') !== false || strpos($n,'SOLO') !== false || strpos($n,'PERORANGAN') !== false) return 'TANDOKU';
    if (strpos($n,'BERPASANGAN') !== false || strpos($n,'PAIR') !== false) return 'BERPASANGAN';
    if (strpos($n,'BEREGU') !== false || strpos($n,'TEAM') !== false || strpos($n,'GROUP') !== false) return 'BEREGU';
    return '';
}

function catatanV72DrawingGenderV58(string $s): string {
    $n = catatanV72DrawingNormKategoriV58($s);
    if (strpos($n,'CAMPURAN') !== false || strpos($n,'MIX') !== false) return 'CAMPURAN';
    if (strpos($n,'PUTRI') !== false || strpos($n,'WOMEN') !== false || strpos($n,'FEMALE') !== false) return 'PUTRI';
    if (strpos($n,'PUTRA') !== false || strpos($n,'MEN') !== false || strpos($n,'MALE') !== false) return 'PUTRA';
    return '';
}

function catatanV72DrawingTingkatV58(string $s): string {
    $n = catatanV72DrawingNormKategoriV58($s);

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


function catatanV72DrawingRandoriSignatureV58(string $s): string {
    $n = catatanV72DrawingNormKategoriV58($s);

    if (strpos($n,'RANDORI') === false) return '';

    $gender = catatanV72DrawingGenderV58($n);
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

function catatanV72DrawingRandoriEkuivalenV58(string $a, string $b): bool {
    $sa = catatanV72DrawingRandoriSignatureV58($a);
    $sb = catatanV72DrawingRandoriSignatureV58($b);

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

function catatanV72DrawingPendaftaranKategoriEkuivalenV58(
    string $masterKategori,
    string $kelompokTanding,
    string $namaPendaftaran,
    string $jenisLomba
): bool {
    $master = catatanV72DrawingNormKategoriV58($masterKategori);
    $daftar = catatanV72DrawingNormKategoriV58($namaPendaftaran);

    if ($master === '' || $daftar === '') return false;
    if ($master === $daftar) return true;

    $jenis = strtoupper(trim($jenisLomba));

    if ($jenis === 'RANDORI') {
        return catatanV72DrawingRandoriEkuivalenV58($masterKategori, $namaPendaftaran);
    }

    return catatanV72DrawingKategoriEkuivalenV58(
        $masterKategori,
        $kelompokTanding,
        $namaPendaftaran,
        'Embu'
    );
}

function catatanV72DrawingKategoriEkuivalenV58(
    string $masterKategori,
    string $kelompokTanding,
    string $mappedKategori,
    string $jenisLomba
): bool {
    $master = catatanV72DrawingNormKategoriV58($masterKategori);
    $kelompok = catatanV72DrawingNormKategoriV58($kelompokTanding);
    $mapped = catatanV72DrawingNormKategoriV58($mappedKategori);

    if ($mapped === '') return false;

    if ($mapped === $master) return true;

    $jenis = strtoupper(trim($jenisLomba));

    if ($jenis === 'RANDORI') {
        // Randori harus ketat agar kelas berat tidak tercampur.
        return false;
    }

    // EMBU
    $typeMaster = catatanV72DrawingJenisEmbuV58($master . ' ' . $kelompok);
    $typeMapped = catatanV72DrawingJenisEmbuV58($mapped);

    if ($typeMaster !== '' && $typeMapped !== '' && $typeMaster !== $typeMapped) {
        return false;
    }

    $genderMaster = catatanV72DrawingGenderV58($master . ' ' . $kelompok);
    $genderMapped = catatanV72DrawingGenderV58($mapped);

    if ($genderMaster !== '' && $genderMapped !== '' && $genderMaster !== $genderMapped) {
        return false;
    }

    $tingkatMaster = catatanV72DrawingTingkatV58($master);
    $tingkatMapped = catatanV72DrawingTingkatV58($mapped);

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

function catatanV72DrawingLoadMappingRowsV58(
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
                catatanV72DrawingPendaftaranKategoriEkuivalenV58(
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
            catatanV72DrawingKategoriEkuivalenV58(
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


// V72: read-only podium source. Match locked drawing stage/slot -> rundown -> signed score.
function catatanV72Stage($v): string {
    $v=strtoupper(trim((string)$v));
    if (preg_match('/^(?:EMBU[_ -]+)?GAME[_ -]*([12])$/D',$v,$m)) return 'GAME_'.$m[1];
    return '';
}
function catatanV72Name($v): string {
    return catatanV68Norm(html_entity_decode((string)$v,ENT_QUOTES|ENT_HTML5,'UTF-8'));
}
function catatanV72Blank($v): bool {
    return in_array(catatanV72Name($v),['','-','–','—'],true);
}
function catatanV72PairKey($v): string {
    $a=preg_split('/\s*(?:&|\bdan\b)\s*/iu',catatanV72Name($v),-1,PREG_SPLIT_NO_EMPTY);
    sort($a,SORT_STRING); return implode('|',$a);
}
function catatanV72Roster(PDO $pdo,array $class): array {
    $kid=(int)$class['id']; $kat=(string)$class['nama_kategori'];
    $type=catatanV72DrawingJenisEmbuV58($kat.' '.($class['kelompok_tanding']??''));
    $raw=catatanV72DrawingLoadMappingRowsV58($pdo,$kid,$kat,(string)($class['kelompok_tanding']??''),'Embu',false);
    $out=[]; $groups=[];
    foreach($raw as $r){
        $cid=(int)($r['kontingen_id']??0); $cn=trim((string)($r['nama_kontingen']??''));
        $n=trim((string)($r['nama_lengkap']??'')); $aid=(int)($r['atlet_id']??0);
        if($aid<=0 || catatanV72Blank($n) || $cid<=0 || catatanV72Blank($cn)) continue;
        $groups[$cid][]=$r;
        if($type!=='BERPASANGAN' && $type!=='BEREGU') $out[$aid]=['name'=>$n,'kontingen'=>$cn,'type'=>'single'];
    }
    foreach($groups as $cid=>$g){
        if($type==='BEREGU'){
            $cn=trim((string)$g[0]['nama_kontingen']);
            $out[$cid]=['name'=>$cn,'kontingen'=>$cn,'type'=>'team'];
        } elseif($type==='BERPASANGAN'){
            for($i=0;$i+1<count($g);$i+=2){
                $a=$g[$i];$b=$g[$i+1];$id=(int)$a['mapping_id'];
                if($id<=0) continue;
                $out[$id]=['name'=>trim((string)$a['nama_lengkap']).' & '.trim((string)$b['nama_lengkap']),
                    'kontingen'=>trim((string)$a['nama_kontingen']),'type'=>'pair'];
            }
        }
    }
    return $out;
}
function catatanV72AuditRoster(PDO $pdo,array $class,array $draw): array {
    // Use the locked run's third-round snapshots only if both stage/slot maps agree
    // exactly with hasil_drawing. Older installations fall back to Drawing V58 resolver.
    try {
        $q=$pdo->prepare("SELECT a.drawing_key,a.hasil_json,a.hasil_hash FROM drawing_protocol_state s JOIN drawing_audit_log_v2 a ON a.kelas_id=s.kelas_id AND a.run_id=s.run_id WHERE s.kelas_id=? AND s.status='SAVED' AND a.round_no=3 AND a.drawing_key IN ('game1','game2')");
        $q->execute([(int)$class['id']]);$audit=$q->fetchAll(PDO::FETCH_ASSOC)?:[];
        if(count($audit)!==2)return [];
        $expected=[];foreach($draw as $d){$st=catatanV72Stage($d['babak']??'');if($st!=='')$expected[$st][(int)$d['nomor_undian']]=(int)$d['peserta_id'];}
        $type=catatanV72DrawingJenisEmbuV58((string)$class['nama_kategori'].' '.($class['kelompok_tanding']??''));
        $byStage=[];
        foreach($audit as $a){
            $key=$a['drawing_key']==='game1'?'GAME_1':'GAME_2';
            $json=(string)$a['hasil_json'];if(isset($byStage[$key])||!hash_equals((string)$a['hasil_hash'],hash('sha256',$json)))return [];
            $rows=json_decode($json,true);if(!is_array($rows)||count($rows)!==count($expected[$key]??[]))return [];
            $used=[];$roster=[];
            foreach($rows as $r){
                $id=(int)($r['id']??0);$no=(int)($r['nomor_undian']??0);
                if($id<=0||isset($used[$no])||isset($roster[$id])||($expected[$key][$no]??0)!==$id)return [];
                $n=trim((string)($r['nama']??''));$n2=trim((string)($r['nama_atlet_2']??''));$k=trim((string)($r['kontingen']??''));
                if(catatanV72Blank($n)||catatanV72Blank($k)||preg_match('/#\s*\d+$/',$n))return [];
                if($type==='BERPASANGAN'&&(catatanV72Blank($n2)||stripos($n2,'belum lengkap')!==false))return [];
                $roster[$id]=['name'=>$type==='BERPASANGAN'?$n.' & '.$n2:$n,'kontingen'=>$k,'type'=>$type==='BERPASANGAN'?'pair':($type==='BEREGU'?'team':'single')];
                $used[$no]=true;
            }
            $byStage[$key]=$roster;
        }
        if(!isset($byStage['GAME_1'],$byStage['GAME_2']))return [];
        foreach($byStage['GAME_1'] as $id=>$p){$p2=$byStage['GAME_2'][$id]??null;if(!$p2||catatanV72PairKey($p['name'])!==catatanV72PairKey($p2['name'])||catatanV72Name($p['kontingen'])!==catatanV72Name($p2['kontingen']))return [];}
        return $byStage['GAME_2'];
    }catch(Throwable $e){return [];}
}

function catatanV72Matches(array $p,array $d,array $r,string $side): bool {
    $raw=trim((string)($r['atlet_'.$side]??'')); $kont=trim((string)($r['kontingen_'.$side]??''));
    if(catatanV72Blank($raw)) return false;
    if(preg_match('/^(?:PASANGAN|PESERTA|ATLET|REGU|TEAM|KONTINGEN)\s*#\s*(\d+)$/i',$raw,$m)){
        // Generator jadwal memakai peserta_id (bukan ID baris rundown atau ID drawing).
        return (int)$m[1]===(int)$d['peserta_id'] && (catatanV72Blank($kont)||catatanV72Name($kont)===catatanV72Name($p['kontingen']));
    }
    if(preg_match('/^(.*?)\s*\(([^()]+)\)\s*$/u',$raw,$m) && catatanV72Name($m[2])===catatanV72Name($p['kontingen'])) $raw=trim($m[1]);
    if(!catatanV72Blank($kont) && catatanV72Name($kont)!==catatanV72Name($p['kontingen'])) return false;
    if($p['type']==='pair') return catatanV72PairKey($raw)===catatanV72PairKey($p['name']);
    return catatanV72Name($raw)===catatanV72Name($p['name']);
}
function catatanV72RankRows(array $draw,array $rd,array $signed,array $roster,bool $bronzeTogether): array {
    $fail=static fn($reason,$ranking=[])=>['is_dua_kali'=>true,'complete'=>false,'reason'=>$reason,'ranking'=>$ranking];
    $slots=[1=>[],2=>[]];$owners=[1=>[],2=>[]];
    foreach($draw as $d){
        $stage=catatanV72Stage($d['babak']??'');if($stage==='')continue;
        $g=(int)substr($stage,-1);$pid=(int)$d['peserta_id'];$no=(int)$d['nomor_undian'];
        if($pid<=0||$no<=0||isset($slots[$g][$no])||isset($owners[$g][$pid]))return $fail('slot drawing duplikat atau tidak valid');
        $slots[$g][$no]=$d;$owners[$g][$pid]=true;
    }
    if(!$slots[1]||!$slots[2]||array_diff_key($owners[1],$owners[2])||array_diff_key($owners[2],$owners[1]))return $fail('peserta drawing Game 1 dan Game 2 tidak sama');
    $rmap=[1=>[],2=>[]];
    foreach($rd as $r){
        $ket=trim((string)($r['keterangan_partai']??''));$stored=catatanV72Stage($r['stage_key_v106']??'');
        $text='';if(preg_match('/\bGAME[ _-]*([12])\b/i',$ket,$m))$text='GAME_'.$m[1];
        if($stored!==''&&$text!==''&&$stored!==$text)return $fail('babak rundown bertentangan: ID '.(int)$r['id']);
        $stage=$stored?:$text;if($stage==='')continue;
        if(!preg_match('/\bTAMPIL\s*(?:NO\.?\s*)?(\d+)\b/i',$ket,$m))return $fail('nomor tampil tidak terbaca: ID '.(int)$r['id']);
        $g=(int)substr($stage,-1);$no=(int)$m[1];
        if(isset($rmap[$g][$no])||!isset($slots[$g][$no]))return $fail('slot rundown tidak unik / tidak ada di drawing: Game '.$g.' No '.$no);
        $rmap[$g][$no]=$r;
    }
    $games=[1=>[],2=>[]];
    foreach($slots as $g=>$list){foreach($list as $no=>$d){
        $pid=(int)$d['peserta_id'];$r=$rmap[$g][$no]??null;$p=$roster[$pid]??null;
        $where='Game '.$g.' No '.$no.' (peserta '.$pid.')';
        if(!$r)return $fail('rundown belum tersedia: '.$where);
        if(!$p)return $fail('identitas drawing belum ditemukan: '.$where);
        $side='';
        foreach(['merah','putih'] as $s){$other=$s==='merah'?'putih':'merah';if(catatanV72Blank($r['atlet_'.$other]??'')&&catatanV72Matches($p,$d,$r,$s))$side=$s;}
        if($side==='')return $fail('identitas rundown berbeda dengan drawing: '.$where);
        $rid=(int)$r['id'];$s=$signed[$rid][$side]??null;
        if(!$s||!isset($s['total_nilai'])||$s['total_nilai']===''||!is_numeric($s['total_nilai']))return $fail('nilai sah belum ditemukan: '.$where.' / rundown '.$rid);
        $drawAt=strtotime((string)($d['created_at']??''));$scoreAt=strtotime((string)($s['disahkan_at']??''));
        if(!$drawAt||!$scoreAt||$scoreAt<$drawAt)return $fail('waktu pengesahan tidak sesuai siklus drawing: '.$where);
        $tie=catatanV68TieMetrics($s['detail_juri']??'');
        $detail=json_decode((string)($s['detail_juri']??''),true);
        $validDetail=is_array($detail)&&in_array(count(array_filter($detail,'is_array')),[3,5],true);
        $games[$g][$pid]=array_merge($p,$tie,['score'=>(float)$s['total_nilai'],'valid_detail'=>$validDetail,'urutan_tampil'=>$no,
            'denda_v79'=>$s['denda']??null]);
    }}
    $ranking=[];
    foreach($games[2] as $pid=>$b){$a=$games[1][$pid];$ranking[]=[
        'name'=>$b['name'],'kontingen'=>$b['kontingen'],'urutan_tampil'=>$b['urutan_tampil'],
        'game1'=>$a['score'],'game2'=>$b['score'],'score'=>$a['score']+$b['score'],
        'game_detail_v79'=>[1=>catatanV79GameDetail($a),2=>catatanV79GameDetail($b)],
        'active_k'=>$a['active_k']+$b['active_k'],
        'metrics_available'=>!empty($a['metrics_available'])&&!empty($b['metrics_available']),
        'active_t'=>$a['active_t']+$b['active_t'],'chief_k'=>$a['chief_k']+$b['chief_k'],'chief_t'=>$a['chief_t']+$b['chief_t'],
        'valid_detail'=>$a['valid_detail']&&$b['valid_detail']];}
    usort($ranking,static function($a,$b){foreach(['score','active_t','chief_k','chief_t'] as $k){if(abs($a[$k]-$b[$k])>0.0001)return $a[$k]>$b[$k]?-1:1;}return $a['urutan_tampil']<=>$b['urutan_tampil'];});
    // If bronze is shared, 3rd/4th have same medal, but preserve V71's tie gate for ranks 1-3;
    // also check fourth/fifth boundary when two bronze medals are enabled.
    $limit=$bronzeTogether?4:3;
    for($i=0;$i<min($limit,count($ranking)-1);$i++){
        $a=$ranking[$i];$b=$ranking[$i+1];if(abs($a['score']-$b['score'])>0.0001)continue;
        if(!$a['valid_detail']||!$b['valid_detail'])return $fail('nilai sama; rincian juri belum lengkap',$ranking);
        if(abs($a['active_t']-$b['active_t'])<=0.0001&&abs($a['chief_k']-$b['chief_k'])<=0.0001&&abs($a['chief_t']-$b['chief_t'])<=0.0001)return $fail('nilai imbang sampai seluruh tie-break; perlu keputusan Wasit Utama',$ranking);
    }
    return ['is_dua_kali'=>true,'complete'=>true,'reason'=>'game_1_game_2_selesai','ranking'=>$ranking];
}

if (!function_exists('catatanV68EmbuDuaKaliRanking')) {
    function catatanV68EmbuDuaKaliRanking(PDO $pdo, int $kelasId): ?array {
        if($kelasId<=0)return null;
        $fail=static fn($reason)=>['is_dua_kali'=>true,'complete'=>false,'reason'=>$reason,'ranking'=>[]];
        try {
            $q=$pdo->prepare("SELECT * FROM hasil_drawing WHERE kelas_id=? ORDER BY id");$q->execute([$kelasId]);
            $draw=$q->fetchAll(PDO::FETCH_ASSOC)?:[];
        } catch(Throwable $e){return null;}
        $stages=[];foreach($draw as $r){$stages[catatanV72Stage($r['babak']??'')]=true;}
        if(empty($stages['GAME_1'])||empty($stages['GAME_2']))return null;
        try {
            $q=$pdo->prepare("SELECT * FROM master_kelas WHERE id=?");$q->execute([$kelasId]);$class=$q->fetch(PDO::FETCH_ASSOC);
            if(!$class||strcasecmp(trim((string)($class['status_drawing']??'')),'Sudah Diundi')!==0)return $fail('drawing belum terkunci');
            $q=$pdo->prepare("SELECT * FROM rundown_detail WHERE master_kelas_id=? ORDER BY id");$q->execute([$kelasId]);$rd=$q->fetchAll(PDO::FETCH_ASSOC)?:[];
            // Same primary key as Input Penilaian: peserta_id = rundown_detail.id.
            // No filtering by current Court, since an official performance may have moved Court.
            $q=$pdo->prepare("SELECT ped.* FROM penilaian_embu_disahkan ped INNER JOIN rundown_detail rd ON rd.id=ped.peserta_id WHERE rd.master_kelas_id=? AND ped.kelas_id=? AND ped.court_id=rd.court ORDER BY ped.disahkan_at DESC,ped.id DESC");
            $q->execute([$kelasId,$kelasId]);$signed=[];
            foreach($q->fetchAll(PDO::FETCH_ASSOC)?:[] as $s){
                $side=strtolower(trim((string)($s['sudut']??'')));if($side==='aka')$side='merah';if($side==='shiro')$side='putih';
                if(!in_array($side,['merah','putih'],true))continue;
                $rid=(int)$s['peserta_id'];
                if(!isset($signed[$rid][$side]))$signed[$rid][$side]=$s;
            }
            $roster=catatanV72AuditRoster($pdo,$class,$draw);
            if(!$roster)$roster=catatanV72Roster($pdo,$class);
            return catatanV72RankRows($draw,$rd,$signed,$roster,catatanGlobalJuara3BersamaEmbuV71($pdo));
        } catch(Throwable $e){error_log('[Catatan V72] '.$e->getMessage());return $fail('sumber data nilai/drawing tidak dapat dibaca; cek error log server');}
    }
}

// V74: Final Embu ranking by official drawing slot + signed rundown score, never by legacy medal list.
function catatanV74Stage($v): string {
    $v=strtoupper(trim((string)$v));
    $v=preg_replace('/[\s-]+/u','_',$v);
    return in_array($v,['FINAL','FINAL_LANGSUNG'],true)?$v:'';
}
function catatanV74Key(string $name,string $team): string {
    $team=catatanV72Name($team);
    if(preg_match('/^(.*?)\s*\(([^()]+)\)\s*$/u',$name,$m)) {
        if(catatanV72Blank($team)) $team=catatanV72Name($m[2]);
        if($team===catatanV72Name($m[2])) $name=$m[1];
    }
    return catatanV72PairKey($name).'|'.$team;
}
function catatanV74HasDuplicate(array $rows): bool {
    $seen=[];
    foreach($rows as $r){
        $key=catatanV74Key((string)($r['nama']??''),(string)($r['kontingen']??''));
        // Same participant cannot occupy two podium places in one class.
        if(isset($seen[$key])) return true;
        $seen[$key]=true;
    }
    return false;
}
function catatanV74RankFinalRows(array $draw,array $rd,array $signed,array $roster,bool $bronze,string $stage): array {
    $fail=static fn($why)=>['complete'=>false,'reason'=>$why,'ranking'=>[]];
    $slots=[];$pids=[];$keys=[];
    foreach($draw as $d){
        if(catatanV74Stage($d['babak']??'')!==$stage) continue;
        $no=(int)$d['nomor_undian'];$pid=(int)$d['peserta_id'];
        if($no<=0||$pid<=0||isset($slots[$no])||isset($pids[$pid])) return $fail('slot/ID peserta Final duplikat atau tidak valid');
        $p=$roster[$pid]??null;
        if(!$p||catatanV72Blank($p['name'])||catatanV72Blank($p['kontingen']))return $fail('identitas peserta Drawing Final belum ditemukan: No. '.$no);
        $key=catatanV74Key($p['name'],$p['kontingen']);
        if(isset($keys[$key]))return $fail('identitas peserta Final muncul lebih dari sekali: '.$p['name']);
        $slots[$no]=$d;$pids[$pid]=true;$keys[$key]=true;
    }
    if(!$slots)return $fail('Drawing Final belum tersedia');
    $rmap=[];
    foreach($rd as $r){
        $ket=trim((string)($r['keterangan_partai']??''));
        $stored=strtoupper(trim((string)($r['stage_key_v106']??'')));
        if(!preg_match('/^(FINAL(?:[ _-]+LANGSUNG)?)\s*(?:[•\-–—]\s*)?TAMPIL\s*(?:NO\.?\s*)?(\d+)\s*$/iuD',$ket,$m)){
            if(in_array($stored,['EMBU_FINAL','FINAL','FINAL_LANGSUNG','EMBU_FINAL_LANGSUNG'],true)||preg_match('/^FINAL\b/i',$ket))return $fail('nomor tampil Final tidak terbaca: ID '.(int)$r['id']);
            continue;
        }
        $textStage=catatanV74Stage($m[1]);
        // Legacy schedule may label a direct final simply FINAL; only one final stage is permitted.
        if($textStage!==$stage && !($stage==='FINAL_LANGSUNG'&&$textStage==='FINAL'))return $fail('babak Final rundown berbeda dari Drawing');
        $no=(int)$m[2];
        if(!isset($slots[$no])||isset($rmap[$no]))return $fail('slot Final rundown ganda/tidak ada di Drawing: No. '.$no);
        $rmap[$no]=$r;
    }
    $rank=[];
    foreach($slots as $no=>$d){
        $pid=(int)$d['peserta_id'];$p=$roster[$pid];$r=$rmap[$no]??null;
        if(!$r)return $fail('rundown Final belum tersedia: No. '.$no);
        $side='';
        foreach(['merah','putih'] as $s){$other=$s==='merah'?'putih':'merah';if(catatanV72Blank($r['atlet_'.$other]??'')&&catatanV72Matches($p,$d,$r,$s))$side=$s;}
        if($side==='')return $fail('identitas Final berbeda dari Drawing: No. '.$no.' / ID '.(int)$r['id']);
        $rid=(int)$r['id'];$s=$signed[$rid][$side]??null;
        if(!$s||!is_numeric($s['total_nilai']??null))return $fail('nilai sah Final belum tersedia: No. '.$no.' / ID '.$rid);
        $drawAt=strtotime((string)($d['created_at']??''));$scoreAt=strtotime((string)($s['disahkan_at']??''));
        if(!$drawAt||!$scoreAt||$scoreAt<$drawAt)return $fail('nilai Final berasal dari siklus lama: No. '.$no);
        if(isset($signed[$rid][$side==='merah'?'putih':'merah'])) return $fail('nilai dua sudut pada slot Final satu peserta: ID '.$rid);
        $metrics=catatanV68TieMetrics($s['detail_juri']??'');
        $rank[]=array_merge($p,$metrics,['score'=>(float)$s['total_nilai'],'urutan_tampil'=>$no]);
    }
    usort($rank,static function($a,$b){foreach(['score','active_t','chief_k','chief_t'] as $k){if(abs($a[$k]-$b[$k])>0.0001)return $a[$k]>$b[$k]?-1:1;}return $a['urutan_tampil']<=>$b['urutan_tampil'];});
    $limit=$bronze?4:3;
    for($i=0;$i<min($limit,count($rank)-1);$i++){
        $a=$rank[$i];$b=$rank[$i+1];if(abs($a['score']-$b['score'])>0.0001)continue;
        if(empty($a['metrics_available'])||empty($b['metrics_available']))return $fail('nilai sama; rincian juri Final belum lengkap');
        if(abs($a['active_t']-$b['active_t'])<=0.0001&&abs($a['chief_k']-$b['chief_k'])<=0.0001&&abs($a['chief_t']-$b['chief_t'])<=0.0001)return $fail('nilai Final imbang sampai seluruh tie-break; perlu keputusan Wasit Utama');
    }
    return ['complete'=>true,'reason'=>'final_selesai','ranking'=>$rank];
}
// Prefer locked third-round roster, if present and exactly consistent with the drawing.
function catatanV74FinalRoster(PDO $pdo,array $class,array $draw,bool $pool): array {
    $key=$pool?'pool':'main';$expected=[];
    foreach($draw as $d){
        $stage=strtoupper(trim((string)$d['babak']));
        if($pool?!preg_match('/^POOL_[A-I]$/D',$stage):$stage!=='FINAL_LANGSUNG'&&$stage!=='FINAL')continue;
        $no=(int)$d['nomor_undian'];if(isset($expected[$stage][$no]))return [];
        $expected[$stage][$no]=(int)$d['peserta_id'];
    }
    try{
        $q=$pdo->prepare("SELECT a.hasil_json,a.hasil_hash FROM drawing_protocol_state s JOIN drawing_audit_log_v2 a ON a.kelas_id=s.kelas_id AND a.run_id=s.run_id WHERE s.kelas_id=? AND s.status='SAVED' AND a.round_no=3 AND a.drawing_key=?");
        $q->execute([(int)$class['id'],$key]);$a=$q->fetchAll(PDO::FETCH_ASSOC);
    }catch(Throwable $e){return catatanV72Roster($pdo,$class);}
    if(!$a)return catatanV72Roster($pdo,$class);
    if(count($a)!==1)return [];
    $json=(string)$a[0]['hasil_json'];if(!hash_equals((string)$a[0]['hasil_hash'],hash('sha256',$json)))return [];
    $payload=json_decode($json,true);if(!is_array($payload))return [];
    $groups=$pool?($payload['pools']??[]):[array_key_first($expected)=>$payload];
    if(!is_array($groups)||count($groups)!==count($expected))return [];
    $type=catatanV72DrawingJenisEmbuV58((string)$class['nama_kategori'].' '.($class['kelompok_tanding']??''));$out=[];
    foreach($groups as $stage=>$items){
        if(!isset($expected[$stage])||!is_array($items)||count($items)!==count($expected[$stage]))return [];
        $used=[];
        foreach($items as $item){
            $pid=(int)($item['id']??0);$no=(int)($item['nomor_undian']??0);
            if($pid<=0||isset($used[$no])||isset($out[$pid])||($expected[$stage][$no]??0)!==$pid)return [];
            $n=trim((string)($item['nama']??''));$n2=trim((string)($item['nama_atlet_2']??''));$k=trim((string)($item['kontingen']??''));
            if(catatanV72Blank($n)||catatanV72Blank($k)||preg_match('/#\s*\d+$/',$n))return [];
            if($type==='BERPASANGAN'&&(catatanV72Blank($n2)||stripos($n2,'belum lengkap')!==false))return [];
            $out[$pid]=['name'=>$type==='BERPASANGAN'?$n.' & '.$n2:$n,'kontingen'=>$k,'type'=>$type==='BERPASANGAN'?'pair':($type==='BEREGU'?'team':'single')];$used[$no]=true;
        }
    }
    return $out;
}
function catatanV74FinalRanking(PDO $pdo,int $kid): ?array {
    $fail=static fn($why)=>['complete'=>false,'reason'=>$why,'ranking'=>[]];
    try{
        $q=$pdo->prepare('SELECT * FROM hasil_drawing WHERE kelas_id=? ORDER BY id');$q->execute([$kid]);$draw=$q->fetchAll(PDO::FETCH_ASSOC);
    }catch(Throwable $e){return null;}
    $pool=false;$final=false;$direct=false;$games=[];$poolAt=0;
    foreach($draw as $d){
        $st=strtoupper(trim((string)$d['babak']));
        if(preg_match('/^POOL_[A-I]$/D',$st)){$pool=true;$poolAt=max($poolAt,strtotime((string)($d['created_at']??''))?:0);}
        if($st==='FINAL')$final=true;if($st==='FINAL_LANGSUNG')$direct=true;
        if(catatanV72Stage($st)!=='')$games[$st]=true;
    }
    if(isset($games['GAME_1'],$games['GAME_2']))return null; // V72/V73 unchanged.
    if(!$pool&&!$direct&&!$final)return null; // existing head-to-head paths unchanged.
    if($games||($final&&$direct)||($pool&&$direct))return $fail('struktur babak Final bertentangan');
    $stage=$direct?'FINAL_LANGSUNG':'FINAL';
    try{
        $q=$pdo->prepare('SELECT * FROM master_kelas WHERE id=?');$q->execute([$kid]);$class=$q->fetch(PDO::FETCH_ASSOC);
        if(!$class||strcasecmp(trim((string)($class['status_drawing']??'')),'Sudah Diundi')!==0)return $fail('Drawing belum terkunci');
        if($pool){
            if(!$final)return $fail('menunggu Drawing Final');
            $q=$pdo->prepare('SELECT status,current_round,final_count,locked_at,updated_at FROM embu_final_drawing_state WHERE kelas_id=?');$q->execute([$kid]);$state=$q->fetch(PDO::FETCH_ASSOC);
            if(!$state||strtoupper((string)$state['status'])!=='LOCKED'||(int)$state['current_round']<3)return $fail('Drawing Final belum terkunci');
            $lockedAt=strtotime((string)(($state['locked_at']??'')?:($state['updated_at']??'')));
            if(!$poolAt||!$lockedAt||$lockedAt<$poolAt)return $fail('status Final tidak sesuai siklus Pool terbaru');
            $n=0;foreach($draw as $d)if(catatanV74Stage($d['babak'])==='FINAL'){$n++;if((strtotime((string)($d['created_at']??''))?:0)<$poolAt)return $fail('Drawing Final berasal dari siklus Pool lama');}
            if((int)$state['final_count']!==$n)return $fail('jumlah slot Final berbeda dari Drawing terkunci');
        }
        $q=$pdo->prepare('SELECT * FROM rundown_detail WHERE master_kelas_id=? ORDER BY id');$q->execute([$kid]);$rd=$q->fetchAll(PDO::FETCH_ASSOC);
        $q=$pdo->prepare('SELECT ped.* FROM penilaian_embu_disahkan ped JOIN rundown_detail rd ON rd.id=ped.peserta_id WHERE rd.master_kelas_id=? AND ped.kelas_id=? AND ped.court_id=rd.court ORDER BY ped.disahkan_at DESC,ped.id DESC');$q->execute([$kid,$kid]);$signed=[];
        foreach($q->fetchAll(PDO::FETCH_ASSOC) as $s){$side=strtolower(trim((string)$s['sudut']));if($side==='aka')$side='merah';if($side==='shiro')$side='putih';if(!in_array($side,['merah','putih'],true))continue;$rid=(int)$s['peserta_id'];if(!isset($signed[$rid][$side]))$signed[$rid][$side]=$s;}
        $roster=catatanV74FinalRoster($pdo,$class,$draw,$pool);
        if(!$roster)return $fail('roster Drawing tidak dapat diverifikasi');
        $bronze=catatanGlobalJuara3BersamaEmbuV71($pdo);
        return array_merge(catatanV74RankFinalRows($draw,$rd,$signed,$roster,$bronze,$stage),['bronze'=>$bronze,'stage'=>$stage]);
    }catch(Throwable $e){error_log('[Catatan V74] '.$e->getMessage());return $fail('data Final tidak dapat diverifikasi; cek log server');}
}

// V75: reconstruct the locked single-elimination bracket, not a guessed final game.
// No score, drawing, assignment or medal writes.
function catatanV75Bracket(array $pools,string $mode,callable $outcome): array {
    $n=count($pools);if(!in_array($n,[1,2,4],true)||!in_array($mode,['crossover','juara_pool'],true))throw new RuntimeException('Struktur Pool tidak didukung.');
    $game=0;$matches=[];
    $play=static function($r,$b) use (&$game,&$matches,$outcome){
        $g=++$game;$m=['g'=>$g,'r'=>$r,'b'=>$b,'w'=>null,'l'=>null];
        if($r!==null&&$b!==null){
            if($r===0||$b===0){$m['w']=$r===0?$b:$r;$m['l']=0;}
            else{
                if($r===$b)throw new RuntimeException('Peserta ganda G-'.$g);
                $side=$outcome($g,$r,$b);
                if($side==='merah'||$side==='putih'){$m['w']=$side==='merah'?$r:$b;$m['l']=$side==='merah'?$b:$r;}
            }
        }
        $matches[$g]=$m;return $m;
    };
    $poolFinal=[];$poolSemi=[];
    foreach($pools as $label=>$ids){
        if(!$ids)throw new RuntimeException('Pool kosong.');$size=2;while($size<count($ids))$size*=2;
        $ids=array_pad(array_values($ids),$size,0);$half=intdiv($size,2);$round=[];$prev=[];
        for($i=0;$i<$half;$i++)$round[]=$play($ids[$i],$ids[$i+$half]);
        while(count($round)>1){$prev=$round;$round=[];for($i=0;$i<count($prev);$i+=2)$round[]=$play($prev[$i]['w'],$prev[$i+1]['w']);}
        $poolFinal[$label]=$round[0];$poolSemi[$label]=$prev;
    }
    $semis=[];$f=null;
    $a=$poolFinal['A'];
    if($n===1){$f=$a;$semis=$poolSemi['A'];}
    elseif($n===2){$b=$poolFinal['B'];if($mode==='juara_pool'){$semis=[$a,$b];$f=$play($a['w'],$b['w']);}
        else{$semis=[$play($a['w'],$b['l']),$play($b['w'],$a['l'])];$f=$play($semis[0]['w'],$semis[1]['w']);}}
    else{$b=$poolFinal['B'];$c=$poolFinal['C'];$d=$poolFinal['D'];
        if($mode==='juara_pool')$semis=[$play($a['w'],$d['w']),$play($b['w'],$c['w'])];
        else{$q=[$play($a['w'],$d['l']),$play($b['w'],$c['l']),$play($c['w'],$b['l']),$play($d['w'],$a['l'])];$semis=[$play($q[0]['w'],$q[1]['w']),$play($q[2]['w'],$q[3]['w'])];}
        $f=$play($semis[0]['w'],$semis[1]['w']);
    }
    return ['final'=>$f,'semis'=>$semis,'matches'=>$matches,'pool_count'=>$n,'mode'=>$mode];
}
function catatanV75RosterFromAudit(array $draw,array $audit): array {
    $raw=(string)$audit['hasil_json'];$v=json_decode($raw,true);$hash=(string)$audit['hasil_hash'];
    if(!is_array($v)||$hash===''||(!hash_equals($hash,hash('sha256',$raw))&&!hash_equals($hash,hash('sha256',(string)json_encode($v,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)))))throw new RuntimeException('Hash Drawing tidak valid.');
    $multi=($v['type']??'')==='randori_pool_v60';$items=$multi?($v['global_order']??[]):$v;
    if(!is_array($items)||count($items)!==count($draw)||count($items)<2||count($items)>32)throw new RuntimeException('Jumlah Drawing tidak cocok.');
    $order=[];$roster=[];$seen=[];
    foreach($draw as $d){$no=(int)$d['nomor_undian'];$id=(int)$d['peserta_id'];if($no<=0||$id<=0||isset($order[$no]))throw new RuntimeException('Slot Drawing duplikat.');$order[$no]=$id;}
    ksort($order);$ids=[];
    foreach(array_values($items) as $i=>$x){$id=(int)($x['id']??0);$no=(int)($x['nomor_undian']??0);$name=trim((string)($x['nama']??''));$team=trim((string)($x['kontingen']??''));$key=catatanV74Key($name,$team);
        if($no!==$i+1||($order[$no]??0)!==$id||isset($roster[$id])||isset($seen[$key])||catatanV72Blank($name)||catatanV72Blank($team)||preg_match('/^(?:BYE|PEMENANG|KALAH|ATLET\s*#)/i',$name))throw new RuntimeException('Identitas Drawing berbeda/duplikat pada nomor '.$no);
        $roster[$id]=['name'=>$name,'team'=>$team];$ids[]=$id;$seen[$key]=true;
    }
    $n=$multi?(int)($v['jumlah_pool']??0):1;$mode=$multi?strtolower((string)($v['pool_advance_mode']??'crossover')):'crossover';
    if(!in_array($n,[1,2,4],true)||($multi&&$n===1)||!in_array($mode,['crossover','juara_pool'],true))throw new RuntimeException('Mode Drawing tidak dikenal.');
    $pools=[];foreach($ids as $i=>$id)$pools[chr(65+$i%$n)][]=$id;
    if($multi){foreach($pools as $label=>$expected){$list=$v['pools']['POOL_'.$label]??null;if(!is_array($list)||array_map(static fn($r)=>(int)($r['id']??0),$list)!==$expected)throw new RuntimeException('Pembagian Pool berbeda dari Drawing global.');}}
    return ['roster'=>$roster,'pools'=>$pools,'mode'=>$mode];
}
function catatanV75Game(string $s): int{return preg_match('/\bG-?\s*(\d+)\b/i',$s,$m)?(int)$m[1]:0;}
function catatanV75SameAthlete(array $p,string $name,string $team): bool {
    if(preg_match('/^(.*?)\s*\(([^()]+)\)\s*$/u',$name,$m)){
        if(catatanV72Name($m[2])!==catatanV72Name($p['team']))return false;$name=$m[1];
    }
    return catatanV72Name($name)===catatanV72Name($p['name'])&&(catatanV72Blank($team)||catatanV72Name($team)===catatanV72Name($p['team']));
}
// V76: verify all Randori systems from actual locked drawing, never infer medals
// from hardcoded final numbers on multi-pool classes. No database writes here.
function catatanV76DoubleBracket(array $ids,callable $outcome,bool $bronzeTogether): array {
    if(count($ids)<2||count($ids)>8)throw new RuntimeException('Double Elimination Pro-8 hanya mendukung 2–8 peserta.');
    $s=array_pad(array_values($ids),8,0);$m=[];
    $play=static function(int $g,$r,$b)use(&$m,$outcome){
        $v=['g'=>$g,'r'=>$r,'b'=>$b,'w'=>null,'l'=>null,'side'=>''];
        if($r!==null&&$b!==null){
            if($r===0||$b===0){$v['w']=$r===0?$b:$r;$v['l']=0;$v['side']=$r===0?($b===0?'':'putih'):'merah';}
            else{if($r===$b)throw new RuntimeException('Peserta ganda G-'.$g);$side=$outcome($g,$r,$b);if(in_array($side,['merah','putih'],true)){$v['side']=$side;$v['w']=$side==='merah'?$r:$b;$v['l']=$side==='merah'?$b:$r;}elseif($side==='both_dq'){$v['w']=0;$v['l']=0;}}
        }return $m[$g]=$v;
    };
    $play(1,$s[0],$s[7]);$play(2,$s[3],$s[4]);$play(3,$s[2],$s[5]);$play(4,$s[1],$s[6]);
    $play(5,$m[1]['l'],$m[3]['l']);$play(6,$m[2]['l'],$m[4]['l']);$play(7,$m[1]['w'],$m[2]['w']);$play(8,$m[3]['w'],$m[4]['w']);
    $play(9,$m[7]['l'],$m[5]['w']);$play(10,$m[6]['w'],$m[8]['l']);$play(11,$m[7]['w'],$m[8]['w']);
    $play(12,$m[9]['w'],$m[10]['w']);$play(13,$m[12]['w'],$m[11]['l']);$play(14,$m[11]['w'],$m[13]['w']);
    $f=$m[14];$reset=false;
    // G15 is necessary only if the loser-bracket finalist (white) wins G14.
    if($f['side']==='putih'&&$f['w']>0&&$f['l']>0){$reset=true;$f=$play(15,$m[14]['w'],$m[14]['l']);}
    return ['final'=>$f,'semis'=>$bronzeTogether?[$m[13],$m[12]]:[$m[13]],'matches'=>$m,'pool_count'=>1,'mode'=>'double_elim','reset'=>$reset];
}
function catatanV76Winner(int $g,int $r,int $b,array $rd,array $official,array $dq,array $scores,array $roster,int $drawAt,string $mode,array &$disqualified,array &$evidence): string {
    $o=$official[$g]??null;$x=$dq[$g]??null;$ss=$scores[$g]??[];
    $os=strtolower(trim((string)($o['winner_sudut']??'')));$xs=strtolower(trim((string)($x['winner_sudut']??'')));
    $valid=static fn($s)=>in_array($s,['merah','putih'],true);
    $ev=['source'=>'BELUM ADA HASIL','score'=>'-','note'=>''];
    $evidence[$g]=$ev;
    if(count($ss)>1)throw new RuntimeException('Skor G-'.$g.' duplikat; perlu telaah.');
    $s=$ss[0]??null;$scoreSide='';
    if($s&&is_numeric($s['skor_merah'])&&is_numeric($s['skor_putih'])){
        $evidence[$g]['score']=$s['skor_merah'].' : '.$s['skor_putih'];
        if((float)$s['skor_merah']!==(float)$s['skor_putih'])$scoreSide=(float)$s['skor_merah']>(float)$s['skor_putih']?'merah':'putih';
    }
    if($o&&!$valid($os))throw new RuntimeException('Outcome resmi G-'.$g.' tidak valid.');
    if($x&&!$valid($xs))throw new RuntimeException('DQ G-'.$g.' tidak valid.');
    if($valid($os)&&$valid($xs)&&$os!==$xs)throw new RuntimeException('Outcome dan DQ bertentangan G-'.$g.'.');
    $inherited='';
    if($mode==='double_elim'&&!$x){
        if(isset($disqualified[$r])&&isset($disqualified[$b]))$inherited='both_dq';
        elseif(isset($disqualified[$r]))$inherited='putih';elseif(isset($disqualified[$b]))$inherited='merah';
    }
    if($inherited!==''&&(($os!==''&&$os!==$inherited)||($scoreSide!==''&&$scoreSide!==$inherited)))throw new RuntimeException('DQ turunan bertentangan dengan hasil G-'.$g.'.');
    // Single bracket renderer V89 reads official outcome then score, not DQ alone.
    // A standalone DQ differing from those is not safe to announce as Bagan result.
    if($mode==='single'&&$valid($xs)&&!$valid($os)&&$scoreSide!==$xs)throw new RuntimeException('DQ G-'.$g.' belum konsisten dengan hasil Single Elimination di Bagan.');
    $side=$valid($xs)?$xs:($inherited!==''?$inherited:($valid($os)?$os:$scoreSide));
    if($side==='')return '';
    // Require exact real participants for any recorded decision. For an inherited
    // DQ alone, the automatic bracket path is sufficient; verify rundown if present.
    $rows=$rd[$g]??[];
    if(count($rows)>1||(!$rows&&($o||$x||$scoreSide!=='')))throw new RuntimeException('Rundown G-'.$g.' tidak unik/tersedia.');
    $m=$rows[0]??null;
    if($m){
        if(!catatanV75SameAthlete($roster[$r],(string)$m['atlet_merah'],(string)$m['kontingen_merah'])||!catatanV75SameAthlete($roster[$b],(string)$m['atlet_putih'],(string)$m['kontingen_putih']))throw new RuntimeException('Identitas rundown G-'.$g.' berbeda dari Drawing: '.$roster[$r]['name'].' vs '.$roster[$b]['name'].'.');
    }
    foreach([[$o,'finalized_at'],[$x,'created_at']] as [$record,$stamp])if($record){
        if(!$m||(int)$record['rundown_id']!==(int)$m['id']||($drawAt&&(strtotime((string)($record[$stamp]??''))?:0)<$drawAt))throw new RuntimeException('Outcome/DQ G-'.$g.' bukan ID atau siklus Drawing aktif.');
    }
    if($x){$loser=$xs==='merah'?$b:$r;$dqSide=strtolower(trim((string)($x['sudut_dq']??'')));
        if(($dqSide!==''&&$dqSide!==($xs==='merah'?'putih':'merah'))||!catatanV75SameAthlete($roster[$loser],(string)($x['nama_atlet']??''),(string)($x['kontingen']??'')))throw new RuntimeException('Identitas atlet DQ G-'.$g.' tidak cocok.');
        $disqualified[$loser]=$g;
    }
    if($s&&!$o&&!$x&&$inherited===''){
        $stamp=(string)(($s['updated_at']??'')?:($s['created_at']??''));
        if($stamp!==''&&$drawAt&&(strtotime($stamp)?:0)<$drawAt)throw new RuntimeException('Skor G-'.$g.' berasal dari siklus Drawing lama.');
        if($stamp==='')$evidence[$g]['note']='Skor jembatan legacy tanpa timestamp; cocokkan bukti resmi.';
    }
    $evidence[$g]['source']=$x?'DQ':($inherited!==''?'DQ TURUNAN':($o?'OUTCOME RESMI'.(!empty($o['decision_reason'])?' / '.$o['decision_reason']:''):'LOG SKOR BAGAN'));
    if($o&&$scoreSide!==''&&$scoreSide!==$os)$evidence[$g]['note']='Keputusan resmi berbeda dari skor; keputusan resmi diprioritaskan.';
    return $side;
}
// V83: a partial result is NOT a complete podium. Never infer bronze from game number.
function catatanV83PartialBronze(array $br,array $roster,array $evidence,array $official,array $scores,array $disqualified,int $drawAt): array {
    $final=$br['final']??[];$semis=$br['semis']??[];
    if (!empty($final['w']) && !empty($final['l'])) return [];
    $out=[];$seen=[];
    foreach($semis as $s){
        $g=(int)($s['g']??0);$w=(int)($s['w']??0);$l=(int)($s['l']??0);
        if($g<=0||$w<=0||$l<=0||$w===$l)continue; // BYE / unresolved not medal evidence
        if(!isset($roster[$w],$roster[$l])||isset($disqualified[$l])||isset($seen[$l]))return [];
        if(in_array($l,[$final['r']??null,$final['b']??null],true))return [];
        $e=$evidence[$g]??[];
        if((int)($e['r']??0)!==(int)($s['r']??0)||(int)($e['b']??0)!==(int)($s['b']??0))return [];
        // V76 has already checked identity, outcome and drawing cycle. Require a
        // timestamped decision or timestamped score bridge for early publication.
        $source=(string)($e['source']??'');
        if(strpos($source,'OUTCOME RESMI')===0){
            $stamp=strtotime((string)($official[$g]['finalized_at']??''))?:0;
        }elseif($source==='LOG SKOR BAGAN'&&count($scores[$g]??[])===1){
            $row=$scores[$g][0];$stamp=strtotime((string)(($row['updated_at']??'')?:($row['created_at']??'')))?:0;
        }else continue; // no automatic publication of DQ/inherited DQ/legacy without evidence
        if($drawAt<=0||$stamp<$drawAt)continue;
        $seen[$l]=true;$out[]=['medali'=>'Perunggu','pid'=>$l,'g'=>$g]+$roster[$l];
    }
    return $out;
}
function catatanV76Randori(PDO $pdo,int $kid): array {
    $evidence=[];$br=[];$roster=[];$system='';$d=[];$disqualified=[];
    $fail=static function($why)use(&$evidence,&$br,&$roster,&$system,&$d){return ['complete'=>false,'reason'=>$why,'podium'=>[],'evidence'=>$evidence,'bracket'=>$br,'roster'=>$roster,'system'=>$system,'pool_count'=>count($d['pools']??[])];};
    try{
        $q=$pdo->prepare("SELECT hd.* FROM hasil_drawing hd JOIN master_kelas mk ON mk.id=hd.kelas_id WHERE hd.kelas_id=? AND LOWER(TRIM(mk.status_drawing))='sudah diundi' ORDER BY hd.nomor_undian,hd.id");$q->execute([$kid]);$draw=$q->fetchAll(PDO::FETCH_ASSOC);
        if(!$draw)return $fail('Drawing belum terkunci/tidak tersedia');
        $systems=array_values(array_unique(array_map(static fn($r)=>strtoupper(trim((string)$r['babak'])),$draw)));
        if(count($systems)!==1||!in_array($systems[0],['GUGUR','DOUBLE_ELIM'],true))return $fail('Babak Drawing tidak tunggal atau tidak didukung: '.implode(', ',$systems));
        $system=$systems[0];
        $q=$pdo->prepare("SELECT a.hasil_json,a.hasil_hash,a.sistem,a.created_at FROM drawing_audit_log_v2 a JOIN drawing_protocol_state s ON s.kelas_id=a.kelas_id AND s.run_id=a.run_id WHERE a.kelas_id=? AND a.drawing_key='main' AND a.round_no=3 AND UPPER(TRIM(s.status))='SAVED'");$q->execute([$kid]);$audit=$q->fetchAll(PDO::FETCH_ASSOC);
        if(count($audit)!==1)return $fail('Audit Drawing putaran ketiga tidak unik/tersedia');
        if(strtolower(trim((string)$audit[0]['sistem']))!==strtolower($system))return $fail('Sistem audit berbeda dari hasil_drawing');
        $d=catatanV75RosterFromAudit($draw,$audit[0]);$roster=$d['roster'];$rd=[];$official=[];$dq=[];$scores=[];
        $drawAt=strtotime((string)($audit[0]['created_at']??''))?:0;foreach($draw as $r)$drawAt=max($drawAt,strtotime((string)($r['created_at']??''))?:0);
        $q=$pdo->prepare('SELECT id,keterangan_partai,atlet_merah,atlet_putih,kontingen_merah,kontingen_putih FROM rundown_detail WHERE master_kelas_id=? ORDER BY id');$q->execute([$kid]);
        foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r){$g=catatanV75Game((string)$r['keterangan_partai']);if($g)$rd[$g][]=$r;}
        if(catatanTableExistsReadOnly($pdo,'randori_match_outcome')){
            $q=$pdo->prepare('SELECT rundown_id,match_id,winner_sudut,decision_reason,finalized_at FROM randori_match_outcome WHERE kelas_id=? AND is_final=1 ORDER BY id DESC');$q->execute([$kid]);
            foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r){$g=catatanV75Game((string)$r['match_id']);if($g&&!isset($official[$g]))$official[$g]=$r;}
        }
        if(catatanTableExistsReadOnly($pdo,'randori_disqualification')){
            $q=$pdo->prepare('SELECT rundown_id,match_id,sudut_dq,winner_sudut,nama_atlet,kontingen,created_at FROM randori_disqualification WHERE kelas_id=? ORDER BY id ASC');$q->execute([$kid]);
            foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r){$g=catatanV75Game((string)$r['match_id']);if($g&&!isset($dq[$g]))$dq[$g]=$r;}
        }
        $q=$pdo->prepare('SELECT * FROM log_skor_bagan WHERE kelas_id=?');$q->execute([$kid]);
        foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r){$g=catatanV75Game((string)$r['match_id']);if($g)$scores[$g][]=$r;}
        $multi=count($d['pools'])>1;$double=$system==='DOUBLE_ELIM';$mode=$multi?'multi':($double?'double_elim':'single');
        $resolve=static function(int $g,int $r,int $b)use($rd,$official,$dq,$scores,$roster,$drawAt,$mode,&$disqualified,&$evidence){
            $evidence[$g]=['r'=>$r,'b'=>$b,'source'=>'PEMERIKSAAN','score'=>'-','note'=>''];
            try{$side=catatanV76Winner($g,$r,$b,$rd,$official,$dq,$scores,$roster,$drawAt,$mode,$disqualified,$evidence);$evidence[$g]['r']=$r;$evidence[$g]['b']=$b;return $side;}catch(Throwable $e){$evidence[$g]['r']=$r;$evidence[$g]['b']=$b;$evidence[$g]['note']=$e->getMessage();$evidence[$g]['source']='KONFLIK';throw $e;}
        };
        // Drawing V89 uses the same crossover renderer for multi-pool even if the
        // saved system is DOUBLE_ELIM. Only single-pool double uses Pro-8.
        if($double&&!$multi){$bronze=function_exists('pmJuara3Bersama')?(bool)pmJuara3Bersama($pdo,$kid):true;$br=catatanV76DoubleBracket($d['pools']['A'],$resolve,$bronze);}
        else{$br=catatanV75Bracket($d['pools'],$double?'crossover':$d['mode'],$resolve);}
        $f=$br['final'];$semis=$br['semis'];
        if(!$f['w']||!$f['l']){
            $result=$fail('Final G-'.$f['g'].' belum menghasilkan dua peserta dan pemenang resmi');
            $result['partial_podium']=catatanV83PartialBronze($br,$roster,$evidence,$official,$scores,$disqualified,$drawAt);
            $result['bronze_expected']=count($semis);
            // A recorded Final with unresolved bracket dependency requires review,
            // not early publication. Normal queued Final has no decision yet.
            if(isset($official[$f['g']])||isset($dq[$f['g']])||count($scores[$f['g']]??[])>1||array_filter($scores[$f['g']]??[],static fn($s)=>is_numeric($s['skor_merah']??null)&&is_numeric($s['skor_putih']??null)&&(float)$s['skor_merah']!==(float)$s['skor_putih'])){
                $result['partial_podium']=[];
                $result['reason'].='; terdapat catatan hasil Final, periksa jalur Bagan.';
            }
            return $result;
        }
        $podium=[['medali'=>'Emas','pid'=>$f['w'],'g'=>$f['g']],['medali'=>'Perak','pid'=>$f['l'],'g'=>$f['g']]];
        foreach($semis as $s){if($s['w']===null||$s['l']===null)return $fail('Jalur perunggu G-'.$s['g'].' belum tuntas');if($s['l']>0)$podium[]=['medali'=>'Perunggu','pid'=>$s['l'],'g'=>$s['g']];}
        $seen=[];foreach($podium as &$p){$id=$p['pid'];if(isset($seen[$id])||!isset($roster[$id]))return $fail('Podium duplikat/tidak valid');if(isset($disqualified[$id]))return $fail('Atlet pada podium memiliki keputusan DQ; kelayakan medali perlu verifikasi panitia.');$seen[$id]=true;$p+=$roster[$id];}unset($p);
        $reason='Drawing terkunci · '.($multi?count($d['pools']).' Pool / '.$br['mode'].($double?' (renderer crossover Drawing V89)':''):($double?'Double Elimination':'Single Elimination')).' · Final G-'.$f['g'].' · Perunggu dari '.($semis?implode(', ',array_map(static fn($s)=>'G-'.$s['g'],$semis)):'tidak ada semifinal');
        return ['complete'=>true,'podium'=>$podium,'reason'=>$reason,'evidence'=>$evidence,'bracket'=>$br,'roster'=>$roster,'system'=>$system,'pool_count'=>count($d['pools'])];
    }catch(Throwable $e){error_log('[Catatan V76 Randori '.$kid.'] '.$e->getMessage());return $fail($e->getMessage());}
}

if (!function_exists('catatanAmbilJuaraLangsungDariBagan')) {
    function catatanAmbilJuaraLangsungDariBagan(PDO $pdo): array {
        $out = [];

        $isUsableName = static function($name): bool {
            $name = trim((string)$name);
            if ($name === '' || $name === '-' || stripos($name, 'BYE') !== false) return false;

            // V67: placeholder bracket maupun ID internal tidak pernah boleh
            // dianggap sebagai nama pemenang yang sah.
            if (preg_match('/^(?:Pemenang|Kalah|Loser|Winner)\s+G-?\s*\d+$/i', $name)) return false;
            if (preg_match('/^(?:PASANGAN|PESERTA|ATLET|REGU|TEAM)\s*#\s*\d+$/i', $name)) return false;

            return true;
        };
        $medalRow = static function(string $jenis, string $nama, string $kontingen, bool $randori): array {
            $label = $jenis === 'Emas' ? 'Juara 1' : ($jenis === 'Perak' ? 'Juara 2' : 'Juara 3');
            if ($jenis === 'Perunggu' && $randori) $label = 'Juara 3 Bersama';

            $nama = trim($nama);
            $kontingen = trim($kontingen);

            // V66: normalisasi tampilan podium legacy.
            // Bila kontingen masih menempel pada nama, pindahkan ke kolom kontingen.
            if (preg_match('/^(.*?)\s*\(([^()]+)\)\s*$/u', $nama, $m)) {
                $namaBersihV66 = trim((string)($m[1] ?? ''));
                $kontEmbeddedV66 = trim((string)($m[2] ?? ''));
                if (($kontingen === '' || $kontingen === '-') && $kontEmbeddedV66 !== '') {
                    $kontingen = $kontEmbeddedV66;
                }
                if ($namaBersihV66 !== '') {
                    $nama = $namaBersihV66;
                }
            }

            return [
                'label' => $label,
                'medali' => $jenis,
                'nama' => $nama !== '' ? $nama : '-',
                'kontingen' => ($kontingen !== '' && $kontingen !== '-') ? $kontingen : '-',
                'confirmed' => true,
            ];
        };

        try {
            $st = $pdo->query("SELECT id,nama_kategori,jenis_lomba,sistem_pertandingan FROM master_kelas ORDER BY CASE WHEN LOWER(TRIM(jenis_lomba))='randori' THEN 0 ELSE 1 END,nama_kategori ASC");
            $kelasRows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            return [];
        }

        // V63 — fallback kontingen dari master atlet.
        // Dipakai hanya bila kontingen pada rundown/bagan kosong.
        $kontingenByNamaV63 = [];
        try {
            $stKontV63 = $pdo->query("
                SELECT a.nama_lengkap, k.nama_kontingen
                FROM atlet a
                LEFT JOIN kontingen k ON k.id = a.kontingen_id
                WHERE TRIM(COALESCE(a.nama_lengkap,'')) <> ''
            ");
            foreach (($stKontV63->fetchAll(PDO::FETCH_ASSOC) ?: []) as $krV63) {
                $namaV63 = trim((string)($krV63['nama_lengkap'] ?? ''));
                $kontV63 = trim((string)($krV63['nama_kontingen'] ?? ''));
                if ($namaV63 === '' || $kontV63 === '') continue;
                $keyV63 = function_exists('mb_strtoupper')
                    ? mb_strtoupper(preg_replace('/\s+/u',' ',$namaV63), 'UTF-8')
                    : strtoupper(preg_replace('/\s+/',' ',$namaV63));
                if (!isset($kontingenByNamaV63[$keyV63])) {
                    $kontingenByNamaV63[$keyV63] = $kontV63;
                }
            }
        } catch (Throwable $e) {
            $kontingenByNamaV63 = [];
        }

        $resolveKontingenV63 = static function(string $nama, string $kontingen) use (&$kontingenByNamaV63): string {
            $kontingen = trim($kontingen);
            if ($kontingen !== '' && $kontingen !== '-') return $kontingen;

            $nama = trim($nama);
            if ($nama === '' || $nama === '-') return '';

            // V66: pada beberapa rundown lama, kontingen menempel di nama:
            // "NOVIKA NANDA PRASTIKA (UNIVERSITAS NEGERI YOGYAKARTA)".
            // Gunakan isi kurung sebagai kontingen sebelum fallback master atlet.
            if (preg_match('/^(.*?)\s*\(([^()]+)\)\s*$/u', $nama, $m)) {
                $embeddedKontingenV66 = trim((string)($m[2] ?? ''));
                if ($embeddedKontingenV66 !== '' && $embeddedKontingenV66 !== '-') {
                    return $embeddedKontingenV66;
                }
                $nama = trim((string)($m[1] ?? $nama));
            }

            $normNama = preg_replace('/\s+/u', ' ', $nama) ?? $nama;
            $key = function_exists('mb_strtoupper')
                ? mb_strtoupper($normNama, 'UTF-8')
                : strtoupper($normNama);

            return trim((string)($kontingenByNamaV63[$key] ?? ''));
        };

        foreach ($kelasRows as $mk) {
            $kid = (int)($mk['id'] ?? 0);
            $jenisLomba = strtolower(trim((string)($mk['jenis_lomba'] ?? '')));
            if ($kid <= 0 || !in_array($jenisLomba, ['randori','embu'], true)) continue;

            $rows = [];
            $complete = false;
            $sourceNote = '';

            // V74: route PRESTASI solo-performance Finals directly to signed scores.
            if ($jenisLomba==='embu' && (catatanClassPolicy($pdo,$kid)['status']??'PRESTASI')==='PRESTASI') {
                $finalV74=catatanV74FinalRanking($pdo,$kid);
                if ($finalV74!==null) {
                    $policyV74=catatanClassPolicy($pdo,$kid);
                    $rowsV74=[];
                    if (!empty($finalV74['complete'])) {
                        $bronzeV74=!empty($finalV74['bronze']);
                        foreach(array_slice($finalV74['ranking'],0,$bronzeV74?4:3) as $i=>$rank) {
                            $medal=$i===0?'Emas':($i===1?'Perak':'Perunggu');
                            $rowV74=$medalRow($medal,$rank['name'],$rank['kontingen'],false);
                            if($medal==='Perunggu'&&$bronzeV74)$rowV74['label']='Juara 3 Bersama';
                            $rowsV74[]=catatanV73AttachScore($rowV74,$rank);
                        }
                    }
                    $okV74=!empty($finalV74['complete'])&&!empty($rowsV74)&&!catatanV74HasDuplicate($rowsV74);
                    $out[$kid]=['kelas_id'=>$kid,'nama_kategori'=>(string)$mk['nama_kategori'],'jenis_lomba'=>'embu',
                        'pemenang'=>$okV74?$rowsV74:[],'sumber'=>'bagan_resmi','lengkap'=>$okV74,
                        'catatan'=>$okV74?('Hasil Final dari nilai sah · '.(!empty($finalV74['bronze'])?'Juara 3 Bersama aktif (peringkat 3 dan 4 jika tersedia).':'Juara 3 tunggal.')):('FINAL · PERLU VERIFIKASI: '.($finalV74['reason']??'podium duplikat')),
                        'status_kelas'=>$policyV74['status'],'hitung_juara_umum'=>$policyV74['hitung_juara_umum'],'status_label'=>$policyV74['label'],
                        'block_medal_fallback'=>!$okV74,'final_v74'=>true,'pending_v74'=>!$okV74];
                    continue;
                }
            }

            // =================================================================
            // V67 — EMBU POOL FINAL GATE
            // -----------------------------------------------------------------
            // Penyisihan POOL hanya menentukan peserta yang lolos ke Final.
            // Juara 1/2/3 baru sah setelah:
            //   1) Drawing/Rundown BABAK FINAL benar-benar tersedia; dan
            //   2) seluruh slot Final sudah memiliki nilai resmi/disahkan.
            //
            // Fail-safe ini sengaja berada di Catatan/MC agar helper legacy
            // tidak dapat salah menganggap hasil penyisihan sebagai podium akhir.
            // =================================================================
            if ($jenisLomba === 'embu') {
                $sysV67 = strtolower(trim((string)($mk['sistem_pertandingan'] ?? '')));

                // V68: sistem authoritative mengikuti Drawing.
                // GAME_1 + GAME_2 selalu berarti DUA KALI / NON POOL,
                // sehingga jejak kata POOL lama tidak boleh mengaktifkan Final Gate.
                $isDuaKaliEmbuV68 = false;
                try {
                    $qDuaV68 = $pdo->prepare("
                        SELECT
                            SUM(CASE WHEN UPPER(TRIM(COALESCE(babak,'')))='GAME_1' THEN 1 ELSE 0 END) AS g1,
                            SUM(CASE WHEN UPPER(TRIM(COALESCE(babak,'')))='GAME_2' THEN 1 ELSE 0 END) AS g2
                        FROM hasil_drawing
                        WHERE kelas_id=?
                    ");
                    $qDuaV68->execute([$kid]);
                    $dDuaV68 = $qDuaV68->fetch(PDO::FETCH_ASSOC) ?: [];
                    $isDuaKaliEmbuV68 = ((int)($dDuaV68['g1'] ?? 0) > 0 && (int)($dDuaV68['g2'] ?? 0) > 0);
                } catch (Throwable $e) {}

                if (!$isDuaKaliEmbuV68) {
                    $isDuaKaliEmbuV68 =
                        strpos($sysV67,'non pool') !== false
                        || strpos($sysV67,'2 kali') !== false
                        || strpos($sysV67,'dua kali') !== false
                        || strpos($sysV67,'2 x') !== false
                        || strpos($sysV67,'babak 1') !== false;
                }

                $isPoolEmbuV67 = !$isDuaKaliEmbuV68 && strpos($sysV67, 'pool') !== false;

                // Histori lama kadang tidak menyimpan kata POOL pada master_kelas.
                // hasil_drawing/rundown dipakai sebagai bukti tambahan,
                // tetapi HANYA bila Drawing tidak menyatakan DUA KALI.
                if (!$isDuaKaliEmbuV68 && !$isPoolEmbuV67) {
                    try {
                        $qPoolV67 = $pdo->prepare("
                            SELECT COUNT(*)
                            FROM hasil_drawing
                            WHERE kelas_id=?
                              AND UPPER(TRIM(COALESCE(babak,''))) LIKE '%POOL%'
                        ");
                        $qPoolV67->execute([$kid]);
                        $isPoolEmbuV67 = ((int)$qPoolV67->fetchColumn() > 0);
                    } catch (Throwable $e) {}
                }
                if (!$isDuaKaliEmbuV68 && !$isPoolEmbuV67) {
                    try {
                        $qPoolRunV67 = $pdo->prepare("
                            SELECT COUNT(*)
                            FROM rundown_detail
                            WHERE master_kelas_id=?
                              AND UPPER(TRIM(COALESCE(keterangan_partai,''))) REGEXP 'POOL[ _-]*[A-Z]'
                        ");
                        $qPoolRunV67->execute([$kid]);
                        $isPoolEmbuV67 = ((int)$qPoolRunV67->fetchColumn() > 0);
                    } catch (Throwable $e) {}
                }

                if ($isPoolEmbuV67) {
                    $finalIdsV67 = [];

                    // Final authoritative untuk Embu Pool harus berupa rundown FINAL.
                    // Hasil penyisihan POOL A/B/C dst. tidak dihitung di sini.
                    try {
                        $qFinalV67 = $pdo->prepare("
                            SELECT id, keterangan_partai
                            FROM rundown_detail
                            WHERE master_kelas_id=?
                              AND UPPER(TRIM(COALESCE(keterangan_partai,''))) LIKE '%FINAL%'
                            ORDER BY urutan,id
                        ");
                        $qFinalV67->execute([$kid]);
                        foreach (($qFinalV67->fetchAll(PDO::FETCH_ASSOC) ?: []) as $frV67) {
                            $ridV67 = (int)($frV67['id'] ?? 0);
                            if ($ridV67 > 0) $finalIdsV67[$ridV67] = true;
                        }
                    } catch (Throwable $e) {
                        $finalIdsV67 = [];
                    }

                    $finalIdsV67 = array_keys($finalIdsV67);
                    $finalCountV67 = count($finalIdsV67);
                    $officialCountV67 = 0;

                    if ($finalCountV67 > 0) {
                        $phV67 = implode(',', array_fill(0, $finalCountV67, '?'));

                        // Sumber utama: nilai resmi yang sudah DISAHKAN.
                        try {
                            $qApprovedV67 = $pdo->prepare("
                                SELECT COUNT(DISTINCT peserta_id)
                                FROM penilaian_embu_disahkan
                                WHERE kelas_id=?
                                  AND peserta_id IN ($phV67)
                            ");
                            $qApprovedV67->execute(array_merge([$kid], $finalIdsV67));
                            $officialCountV67 = (int)$qApprovedV67->fetchColumn();
                        } catch (Throwable $e) {
                            $officialCountV67 = 0;
                        }

                        // Fallback histori lama: hasil_embu final yang benar-benar punya nilai.
                        if ($officialCountV67 < $finalCountV67) {
                            try {
                                $qHistV67 = $pdo->prepare("
                                    SELECT COUNT(DISTINCT peserta_id)
                                    FROM hasil_embu
                                    WHERE kelas_id=?
                                      AND peserta_id IN ($phV67)
                                      AND COALESCE(total_nilai,0) > 0
                                ");
                                $qHistV67->execute(array_merge([$kid], $finalIdsV67));
                                $officialCountV67 = max($officialCountV67, (int)$qHistV67->fetchColumn());
                            } catch (Throwable $e) {}
                        }
                    }

                    $poolFinalReadyV67 =
                        $finalCountV67 > 0 &&
                        $officialCountV67 >= $finalCountV67;

                    if (!$poolFinalReadyV67) {
                        $policyPoolV67 = catatanClassPolicy($pdo, $kid);

                        if ($finalCountV67 <= 0) {
                            $notePoolV67 = 'Sistem Pool · Penyisihan belum menghasilkan Juara. Menunggu Drawing/Babak Final dibuat.';
                        } else {
                            $notePoolV67 = 'Sistem Pool · Drawing Final sudah tersedia, tetapi pertandingan Final belum seluruhnya selesai/disahkan ('
                                . $officialCountV67 . '/' . $finalCountV67 . ').';
                        }

                        // Tetap masukkan kelas ke hasil authoritative dengan podium KOSONG.
                        // Ini sengaja menimpa snapshot perolehan_medali lama agar MC/klasemen
                        // tidak menampilkan juara prematur.
                        $out[$kid] = [
                            'kelas_id'=>$kid,
                            'nama_kategori'=>(string)($mk['nama_kategori']??'-'),
                            'jenis_lomba'=>'embu',
                            'pemenang'=>[],
                            'sumber'=>'bagan_resmi',
                            'lengkap'=>false,
                            'catatan'=>$notePoolV67,
                            'status_kelas'=>$policyPoolV67['status'] ?? 'PRESTASI',
                            'hitung_juara_umum'=>(int)($policyPoolV67['hitung_juara_umum'] ?? 0),
                            'status_label'=>$policyPoolV67['label'] ?? 'PRESTASI',
                            'block_medal_fallback'=>true,
                            'pool_final_gate'=>true,
                            'final_slots'=>$finalCountV67,
                            'final_scored'=>$officialCountV67,
                        ];
                        continue;
                    }
                }
            }

            if ($jenisLomba === 'randori') {
                $v76=catatanV76Randori($pdo,$kid);$policyV76=catatanClassPolicy($pdo,$kid);$rowsV76=[];
                $sourceV83=!empty($v76['complete'])?$v76['podium']:($v76['partial_podium']??[]);
                $bronzesV76=!empty($v76['complete'])?count(array_filter($sourceV83,static fn($p)=>$p['medali']==='Perunggu')):(int)($v76['bronze_expected']??0);
                foreach($sourceV83 as $pV76){
                    $rV76=$medalRow($pV76['medali'],$pV76['name'],$pV76['team'],true);
                    if($pV76['medali']==='Perunggu'&&$bronzesV76===1)$rV76['label']='Juara 3';
                    $rV76['source_game']='G-'.$pV76['g'];$rowsV76[]=$rV76;
                }
                $okV76=!empty($v76['complete'])&&!catatanV74HasDuplicate($rowsV76);
                $partialV83=empty($v76['complete'])&&!empty($rowsV76)&&!catatanV74HasDuplicate($rowsV76);
                $out[$kid]=['kelas_id'=>$kid,'nama_kategori'=>(string)$mk['nama_kategori'],'jenis_lomba'=>'randori',
                    'pemenang'=>($okV76||$partialV83)?$rowsV76:[],'sumber'=>'bagan_resmi','lengkap'=>$okV76,
                    'catatan'=>$okV76?$v76['reason']:($partialV83?'HASIL PARSIAL · '.count($rowsV76).' perunggu terverifikasi; emas/perak menunggu Final G-'.(int)$v76['bracket']['final']['g'].'.':'PERLU VERIFIKASI: '.$v76['reason']),
                    'partial_randori_v83'=>$partialV83,
                    'status_kelas'=>$policyV76['status'],'hitung_juara_umum'=>$policyV76['hitung_juara_umum'],'status_label'=>$policyV76['label'],
                    'block_medal_fallback'=>true,'pending_v74'=>!$okV76&&!$partialV83,'audit_randori_v76'=>$v76];
                continue;
            } else {
                // V68 — DUA KALI / GAME 1 + GAME 2.
                // Jalur ini harus diproses SEBELUM helper Embu legacy.
                $duaKaliV68 = catatanV68EmbuDuaKaliRanking($pdo, $kid);
                $handledDuaKaliV68 = is_array($duaKaliV68) && !empty($duaKaliV68['is_dua_kali']);

                if ($handledDuaKaliV68) {
                    if (empty($duaKaliV68['complete'])) {
                        $policyV72 = catatanClassPolicy($pdo, $kid);
                        $out[$kid] = [
                            'kelas_id'=>$kid, 'nama_kategori'=>(string)$mk['nama_kategori'], 'jenis_lomba'=>'embu',
                            'pemenang'=>[], 'sumber'=>'bagan_resmi', 'lengkap'=>false,
                            'catatan'=>'GAME 1 + GAME 2 · '.(string)($duaKaliV68['reason']??'hasil belum lengkap'),
                            'status_kelas'=>$policyV72['status'], 'hitung_juara_umum'=>$policyV72['hitung_juara_umum'],
                            'status_label'=>$policyV72['label'], 'block_medal_fallback'=>true,
                            'dua_kali_pending_v72'=>true,
                        ];
                        continue;
                    }
                    if (!empty($duaKaliV68['complete'])) {
                        $rankV68 = (array)($duaKaliV68['ranking'] ?? []);
                        // V71: untuk Embu dua-kali, baca LANGSUNG checkbox global Pengaturan Pertandingan.
                        // Legacy/override kelas tidak boleh mematikan Juara 3 Bersama pada jalur ini.
                        $juara3BersamaEmbuV70 = catatanGlobalJuara3BersamaEmbuV71($pdo);

                        if (isset($rankV68[0])) {
                            $rows[] = $medalRow('Emas',(string)$rankV68[0]['name'],(string)($rankV68[0]['kontingen']??''),false);
                        }
                        if (isset($rankV68[1])) {
                            $rows[] = $medalRow('Perak',(string)$rankV68[1]['name'],(string)($rankV68[1]['kontingen']??''),false);
                        }
                        if (isset($rankV68[2])) {
                            $bronzeV70 = $medalRow('Perunggu',(string)$rankV68[2]['name'],(string)($rankV68[2]['kontingen']??''),false);
                            if ($juara3BersamaEmbuV70) $bronzeV70['label'] = 'Juara 3 Bersama';
                            $rows[] = $bronzeV70;
                        }

                        // V71: bila checkbox global Embu mengaktifkan Juara 3 Bersama,
                        // peringkat ke-4 juga mendapat Perunggu dan ikut klasemen medali.
                        if ($juara3BersamaEmbuV70 && isset($rankV68[3])) {
                            $bronzeBersamaV70 = $medalRow('Perunggu',(string)$rankV68[3]['name'],(string)($rankV68[3]['kontingen']??''),false);
                            $bronzeBersamaV70['label'] = 'Juara 3 Bersama';
                            $rows[] = $bronzeBersamaV70;
                        }

                        foreach ($rows as $iV73=>&$rowV73) {
                            if (isset($rankV68[$iV73])) {
                                $rowV73=catatanV73AttachScore($rowV73,$rankV68[$iV73]);
                                // V78: preserve aggregate ranking/tie-break; report the mean of both signed games.
                                $rowV73['poin_mode_v78']='dua_kali';
                                $rowV73['poin_akhir_v78']=catatanV78Mean($rankV68[$iV73]);
                                $rowV73['game_detail_v79']=$rankV68[$iV73]['game_detail_v79']??[];
                            }
                        }
                        unset($rowV73);
                        $complete = !empty($rows);
                        $sourceNote = $juara3BersamaEmbuV70
                            ? 'Hasil lengkap GAME 1 + GAME 2 (NON POOL) · Poin Akhir = (nilai Game 1 + Game 2) / 2 · Juara 3 Bersama aktif, peringkat 3 dan 4 mendapat Perunggu.'
                            : 'Hasil lengkap GAME 1 + GAME 2 (NON POOL) · Poin Akhir = (nilai Game 1 + Game 2) / 2.';
                    } else {
                        $sourceNote = 'GAME 1 + GAME 2 belum dapat ditetapkan sebagai podium: ' . str_replace('_',' ',(string)($duaKaliV68['reason'] ?? 'hasil belum lengkap'));
                    }
                }

                // EMBU NON-PRESTASI: tetap tampil untuk MC, tetapi tidak pernah ditulis sebagai medali Juara Umum.
                $policyNonPrestasi = catatanClassPolicy($pdo, $kid);
                if (!$handledDuaKaliV68 && ($policyNonPrestasi['status'] ?? 'PRESTASI') !== 'PRESTASI') {
                    $directNonPrestasi = catatanMcRankEmbuNonPrestasi($pdo, $kid, (string)$policyNonPrestasi['status']);
                    if (is_array($directNonPrestasi) && !empty($directNonPrestasi['pemenang'])) {
                        $rows = (array)$directNonPrestasi['pemenang'];
                        $complete = !empty($directNonPrestasi['lengkap']);
                        $sourceNote = (string)($directNonPrestasi['catatan'] ?? 'Hasil non-Prestasi untuk MC.');
                    }
                }

                // EMBU: gunakan helper outcome resmi. Bila final belum selesai, Juara 3
                // tetap ditampilkan segera jika perebutan Juara 3/G-13 sudah menentukan hasil.
                $calc = null;
                if (!$rows && !$handledDuaKaliV68) {
                    try { if (function_exists('hitungMedaliEmbuPrestasi')) $calc = hitungMedaliEmbuPrestasi($pdo,$kid); } catch (Throwable $e) {}
                }
                if (!$rows && !$handledDuaKaliV68 && is_array($calc) && !empty($calc['eligible']) && !empty($calc['complete'])) {
                    foreach ((array)($calc['medals'] ?? []) as $m) {
                        $jenis=trim((string)($m['jenis']??'')); $d=is_array($m['data']??null)?$m['data']:[];
                        $nama=trim((string)($d['name']??''));
                        if (in_array($jenis,['Emas','Perak','Perunggu'],true) && $isUsableName($nama)) $rows[]=$medalRow($jenis,$nama,(string)($d['kontingen']??''),false);
                    }
                    $complete = !empty($rows);
                    $sourceNote = 'Hasil bagan lengkap';
                } elseif (!$rows && !$handledDuaKaliV68 && function_exists('pmEmbuRows') && function_exists('pmEmbuOutcome')) {
                    try {
                        $embuRows=pmEmbuRows($pdo,$kid);
                        $game=[]; $semis=[]; $third=null; $final=null;
                        foreach ($embuRows as $r) {
                            $g=function_exists('pmGameId')?pmGameId((string)($r['keterangan_partai']??'')):0;
                            if ($g>0 && !isset($game[$g])) $game[$g]=$r;
                        }
                        $sysInfo = function_exists('pmEffectiveSystemV58')
                            ? pmEffectiveSystemV58($pdo,$kid)
                            : ['is_double'=>false];
                        $isDouble = !empty($sysInfo['is_double']);

                        if ($isDouble) {
                            if (isset($game[13])) {
                                $o=pmEmbuOutcome($game[13]);
                                if (!empty($o['valid']) && $isUsableName($o['l']??'')) $rows[]=$medalRow('Perunggu',(string)$o['l'],(string)($o['lk']??''),false);
                            }
                        } else {
                            foreach ($game as $g=>$r) {
                                $ket=strtoupper((string)($r['keterangan_partai']??''));
                                $o=pmEmbuOutcome($r);
                                // V61: pada Single Elimination, sumber Juara 3 hanya semifinal.
                                if ((strpos($ket,'SEMIFINAL')!==false||strpos($ket,'SEMI FINAL')!==false) && !empty($o['valid'])) {
                                    $semis[]=$o;
                                }
                            }

                            if (count($semis) >= 2) {
                                foreach (array_slice($semis,0,2) as $semi) {
                                    if ($isUsableName($semi['l']??'')) {
                                        $bronzeV61 = $medalRow('Perunggu',(string)$semi['l'],(string)($semi['lk']??''),false);
                                        $bronzeV61['label'] = 'Juara 3 Bersama';
                                        $rows[] = $bronzeV61;
                                    }
                                }
                            } elseif (count($semis)===1 && $isUsableName($semis[0]['l']??'')) {
                                // Partial/sementara: tampilkan satu Juara 3 Bersama yang sudah pasti.
                                $bronzeV61 = $medalRow('Perunggu',(string)$semis[0]['l'],(string)($semis[0]['lk']??''),false);
                                $bronzeV61['label'] = 'Juara 3 Bersama';
                                $rows[] = $bronzeV61;
                            }
                        }
                        if ($rows) $sourceNote='Juara 3 Bersama dari pemain yang kalah di semifinal; final masih berjalan';
                    } catch(Throwable $e) {}
                }
            }

            // Bersihkan duplikat dan urutkan Emas > Perak > Perunggu.
            if (!$rows) continue;
            $seen=[]; $clean=[];
            foreach ($rows as $r) {
                $key=($r['medali']??'').'|'.mb_strtolower((string)($r['nama']??''),'UTF-8').'|'.mb_strtolower((string)($r['kontingen']??''),'UTF-8');
                if (isset($seen[$key])) continue; $seen[$key]=true; $clean[]=$r;
            }
            usort($clean,static function($a,$b){$rank=['Emas'=>1,'Perak'=>2,'Perunggu'=>3];$ra=$rank[$a['medali']??'']??9;$rb=$rank[$b['medali']??'']??9;return $ra!==$rb?$ra<=>$rb:0;});

            // V74: do not silently drop a conflicting medal or guess the next winner.
            if ($jenisLomba==='embu' && (catatanClassPolicy($pdo,$kid)['status']??'PRESTASI')!=='FESTIVAL' && catatanV74HasDuplicate($clean)) {
                $policyConflict=catatanClassPolicy($pdo,$kid);
                $out[$kid]=['kelas_id'=>$kid,'nama_kategori'=>(string)$mk['nama_kategori'],'jenis_lomba'=>'embu','pemenang'=>[],
                    'sumber'=>'bagan_resmi','lengkap'=>false,'catatan'=>'PERLU VERIFIKASI: identitas peserta menempati lebih dari satu peringkat. Jangan gunakan podium lama.',
                    'status_kelas'=>$policyConflict['status'],'hitung_juara_umum'=>$policyConflict['hitung_juara_umum'],'status_label'=>$policyConflict['label'],
                    'block_medal_fallback'=>true,'pending_v74'=>true];
                continue;
            }
            $policyOut = catatanClassPolicy($pdo, $kid);
            $out[$kid]=[
                'kelas_id'=>$kid,
                'nama_kategori'=>(string)($mk['nama_kategori']??'-'),
                'jenis_lomba'=>(string)($mk['jenis_lomba']??'-'),
                'pemenang'=>$clean,
                'sumber'=>'bagan_resmi',
                'lengkap'=>$complete,
                'catatan'=>$sourceNote,
                'status_kelas'=>$policyOut['status'] ?? 'PRESTASI',
                'hitung_juara_umum'=>(int)($policyOut['hitung_juara_umum'] ?? 0),
                'status_label'=>$policyOut['label'] ?? 'PRESTASI',
            ];
        }
        return $out;
    }
}

$juara_langsung_bagan = catatanAmbilJuaraLangsungDariBagan($pdo);
// V75: no old medal list may impersonate a current Bagan result.
foreach($juara_per_kelas as $kidV75=>$legacyV75){
    if(isset($juara_langsung_bagan[$kidV75]))continue;
    $legacyV75['pemenang']=[];$legacyV75['lengkap']=false;$legacyV75['sumber']='bagan_resmi';
    $legacyV75['catatan']='PERLU VERIFIKASI: Bagan belum menghasilkan podium terverifikasi; medali lama tidak dipakai.';
    $legacyV75['block_medal_fallback']=true;$legacyV75['pending_v74']=true;
    $juara_langsung_bagan[$kidV75]=$legacyV75;
}

// V76 audit page: uses the exact same resolver as MC, no medal synchronization.
if(!$catatanKlasemenOnlyV81 && ($_GET['audit_randori']??'')==='1'){
    header('Content-Type: text/html; charset=UTF-8');header('Cache-Control: no-store');
    $h=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    $key=static function(array $list):array{$out=[];foreach($list as $p)$out[]=(string)($p['medali']??'').'|'.catatanV74Key((string)($p['nama']??''),(string)($p['kontingen']??''));sort($out);return $out;};
    $classes=[];$okCount=0;$diffCount=0;$pendingCount=0;
    foreach($juara_langsung_bagan as $id=>$c){if(strtolower(trim((string)($c['jenis_lomba']??'')))!=='randori')continue;
        $legacy=$juara_per_kelas[$id]['pemenang']??[];$now=$c['pemenang']??[];$ok=!empty($c['lengkap']);$diff=$ok&&$key($legacy)!==$key($now);
        $classes[]=[$id,$c,$legacy,$ok,$diff];if($ok)$okCount++;else $pendingCount++;if($diff)$diffCount++;
    }
    ?>
<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Audit Seluruh Randori V76</title><style>
body{font:14px system-ui,Arial;background:#0b1220;color:#e2e8f0;margin:20px}main{max-width:1400px;margin:auto}h1{font-size:24px}h2{font-size:16px;margin:0 0 10px}a{color:#7dd3fc}section{background:#111827;border:1px solid #334155;border-radius:10px;padding:15px;margin:14px 0;overflow:auto}table{width:100%;border-collapse:collapse}th,td{border-bottom:1px solid #334155;padding:8px;text-align:left;vertical-align:top}th{background:#1e293b}.ok{color:#86efac}.warn{color:#fcd34d}.bad{color:#fca5a5}.muted{color:#94a3b8}summary{cursor:pointer;padding:8px 0;color:#7dd3fc}.stat{display:flex;flex-wrap:wrap;gap:15px}.stat b{font-size:22px;display:block}.stat span{padding:12px;border:1px solid #334155;border-radius:8px;min-width:130px}@media print{body{background:white;color:black;margin:0}section{background:white;border:1px solid #999;break-inside:avoid}.ok,.warn,.bad,.muted,a,summary{color:black}th{background:#eee}th,td{border-color:#aaa}.no-print{display:none}}</style></head><body><main>
<h1>Audit seluruh kelas Randori — V76</h1><p>Drawing terkunci + identitas rundown + outcome resmi / DQ / log skor. Hanya membaca data. Tidak melakukan sinkronisasi medali, penilaian atau jadwal.</p><p class="no-print"><a href="catatan_pertandingan.php">Kembali ke Catatan Pertandingan</a> · <a href="?audit_randori=1">Muat ulang audit</a> · <a href="catatan_pertandingan.php?download_juara_mc=1">Download Daftar Juara MC</a></p>
<div class="stat"><span><b><?=count($classes)?></b>Kelas Randori</span><span class="ok"><b><?=$okCount?></b>Podium terverifikasi</span><span class="warn"><b><?=$diffCount?></b>Snapshot medali berbeda / kosong</span><span class="bad"><b><?=$pendingCount?></b>Belum siap diumumkan</span></div>
<p class="muted">Podium terverifikasi berarti lolos pemeriksaan sistem, bukan pengesahan baru. Skor legacy tanpa timestamp ditandai pada rincian. Snapshot medali berbeda bukan bukti hasil Bagan salah; periksa sebelum pengumuman.</p>
<?php if(!$classes):?><section class="bad">Tidak ada kelas Randori yang dapat diperiksa. Periksa koneksi, data master kelas, dan error log.</section><?php endif; ?>
<?php foreach($classes as [$id,$c,$legacy,$ok,$diff]):$v=$c['audit_randori_v76']??[];$roster=$v['roster']??[];$matches=$v['bracket']['matches']??[];$ev=$v['evidence']??[];$name=static function($pid)use($roster){return $pid===null?'Menunggu hasil':($pid===0?'BYE':($roster[$pid]['name']??('ID '.$pid)));};?>
<section><h2><?=$h($c['nama_kategori'])?> <small class="muted">ID <?= (int)$id ?> · <?=$h($v['system']??'-')?> · <?=$h($v['pool_count']??0)?> Pool</small></h2><p class="<?=$ok?'ok':'bad'?>"><b><?=$ok?'PODIUM TERVERIFIKASI':(!empty($c['partial_randori_v83'])?'PERUNGGU TERVERIFIKASI · PODIUM BELUM LENGKAP':'BELUM SIAP DIUMUMKAN')?></b> — <?=$h($c['catatan']??'')?></p><?php if($diff):?><p class="warn">PERBEDAAN: snapshot perolehan_medali lama berbeda atau belum tercatat. Tidak ada data yang ditulis ulang.</p><?php endif;?>
<table><thead><tr><th>Peringkat</th><th>Podium resmi (hasil audit)</th><th>Kontingen</th><th>Partai sumber</th></tr></thead><tbody><?php foreach($c['pemenang']??[] as $p):?><tr><td><?=$h($p['label'])?></td><td><?=$h($p['nama'])?></td><td><?=$h($p['kontingen'])?></td><td><?=$h($p['source_game']??'-')?></td></tr><?php endforeach;?><?php if(empty($c['pemenang'])):?><tr><td colspan="4">Belum ada podium terverifikasi.</td></tr><?php endif;?></tbody></table>
<details <?=$diff?'open':''?>><summary>Snapshot medali sebelumnya</summary><table><tr><th>Medali</th><th>Nama</th><th>Kontingen</th></tr><?php foreach($legacy as $p):?><tr><td><?=$h($p['medali']??'')?></td><td><?=$h($p['nama']??'')?></td><td><?=$h($p['kontingen']??'')?></td></tr><?php endforeach;?><?php if(!$legacy):?><tr><td colspan="3">Tidak tersedia.</td></tr><?php endif;?></table></details>
<details <?=!$ok?'open':''?>><summary>Rincian jalur dan keputusan per game (G-x global)</summary><table><tr><th>Game</th><th>Merah</th><th>Putih</th><th>Skor</th><th>Pemenang</th><th>Sumber / keterangan</th></tr><?php $games=array_unique(array_merge(array_keys($matches),array_keys($ev)));sort($games);foreach($games as $g):$m=$matches[$g]??[];$e=$ev[$g]??[];$r=$m['r']??$e['r']??null;$b=$m['b']??$e['b']??null;?><tr><td>G-<?=$h($g)?></td><td><?=$h($name($r))?></td><td><?=$h($name($b))?></td><td><?=$h($e['score']??'-')?></td><td><?=$h($name($m['w']??null))?></td><td><?=$h($e['source']??(($r===0||$b===0)?'BYE / otomatis':'MENUNGGU'))?><?php if(!empty($e['note'])):?><br><span class="warn"><?=$h($e['note'])?></span><?php endif;?></td></tr><?php endforeach;?><?php if(!$games):?><tr><td colspan="6">Rincian tidak tersedia; lihat alasan verifikasi di atas.</td></tr><?php endif;?></table></details></section><?php endforeach;?>
<p class="muted">Dibaca pada <?=$h(date('d-m-Y H:i:s'))?>. Halaman ini tidak mengubah data pertandingan.</p></main></body></html>
<?php exit; }

// --------------------------------------------------------------------------
// PRINT WATERMARK V11 - STATUS LAPORAN SEMENTARA
// --------------------------------------------------------------------------
// Laporan hanya dianggap FINAL bila seluruh kelas aktif Randori/Embu sudah
// memiliki hasil lengkap. Jika masih ada minimal satu kelas belum lengkap,
// saat CETAK LAPORAN akan muncul watermark besar "SEMENTARA".
$catatan_status_laporan = [
    'sementara' => true,
    'total_kelas' => 0,
    'kelas_selesai' => 0,
    'kelas_belum_selesai' => 0,
    'belum_selesai' => [],
];
try {
    $stStatusKelas = $pdo->query("SELECT id,nama_kategori,jenis_lomba FROM master_kelas WHERE COALESCE(status_aktif,1)=1 AND LOWER(TRIM(jenis_lomba)) IN ('randori','embu') ORDER BY jenis_lomba,nama_kategori");
    $kelasAktifCetak = $stStatusKelas->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $catatan_status_laporan['total_kelas'] = count($kelasAktifCetak);

    foreach ($kelasAktifCetak as $kCetak) {
        $kidCetak = (int)($kCetak['id'] ?? 0);
        $isLengkapCetak = $kidCetak > 0
            && isset($juara_langsung_bagan[$kidCetak])
            && !empty($juara_langsung_bagan[$kidCetak]['lengkap']);

        if ($isLengkapCetak) {
            $catatan_status_laporan['kelas_selesai']++;
        } else {
            $catatan_status_laporan['belum_selesai'][] = (string)($kCetak['nama_kategori'] ?? ('Kelas #' . $kidCetak));
        }
    }

    $catatan_status_laporan['kelas_belum_selesai'] = count($catatan_status_laporan['belum_selesai']);
    $catatan_status_laporan['sementara'] = $catatan_status_laporan['total_kelas'] > 0
        && $catatan_status_laporan['kelas_belum_selesai'] > 0;
} catch (Throwable $e) {
    // Fail-safe: bila status keseluruhan tidak dapat diverifikasi, cetakan tetap
    // diberi watermark SEMENTARA agar tidak salah dianggap laporan final.
    $catatan_status_laporan['sementara'] = true;
}

// V82 - Best Atlet read-only: route exits before legacy medal synchronization.
if (!$catatanKlasemenOnlyV81 && ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && ($_GET['best_atlet'] ?? '') === '1' && !$catatan_download_juara_mc && !$catatan_download_laporan_akhir && !isset($_GET['trace_refreshed'])) {
    define('MK_BEST_ATLET_V82', true);
    require __DIR__ . '/best_atlet_v82.php';
    ba82page($pdo, $kelasAktifCetak ?? [], $juara_langsung_bagan);
    exit;
}

foreach ($juara_langsung_bagan as $kid => $kelasJuaraBagan) {
    // Setiap peringkat yang SUDAH PASTI dari bagan mengalahkan snapshot tabel medali untuk tampilan MC, meski final belum selesai.
    $juara_per_kelas[(int)$kid] = $kelasJuaraBagan;
    $catatan_mc_source_stats['kelas_bagan']++;
    $catatan_mc_source_stats['bagan'] += count($kelasJuaraBagan['pemenang'] ?? []);
}

// --------------------------------------------------------------------------
// V64 SAFE MEDAL SYNC — HANYA SETELAH AKSI MANUAL REFRESH / TRACE
// --------------------------------------------------------------------------
// GET biasa tetap READ ONLY.
// Setelah POST Refresh/Trace melakukan redirect ?trace_refreshed=1, hasil podium
// authoritative dari BAGAN untuk kelas PRESTASI yang SUDAH LENGKAP disinkronkan
// ke perolehan_medali, sehingga Klasemen Medali membaca sumber yang sama.
$catatan_partial_medal_sync = ['classes'=>0,'rows'=>0,'errors'=>[]];

if (!function_exists('catatanSyncCompleteBaganToMedalV64')) {
    function catatanSyncCompleteBaganToMedalV64(PDO $pdo, array $kelasBagan): array {
        $result = ['classes'=>0,'rows'=>0,'errors'=>[]];
        if (!$kelasBagan) return $result;

        try {
            if (function_exists('pmEnsurePerolehanMedali') && !pmEnsurePerolehanMedali($pdo)) {
                throw new RuntimeException('Tabel perolehan_medali tidak kompatibel.');
            }

            $cols = function_exists('pmTableColumns') ? pmTableColumns($pdo, 'perolehan_medali') : [];
            if (!$cols) {
                $stCols = $pdo->query("SHOW COLUMNS FROM perolehan_medali");
                foreach ($stCols->fetchAll(PDO::FETCH_ASSOC) as $c) {
                    $cols[strtolower((string)($c['Field'] ?? ''))] = $c;
                }
            }

            if (!isset($cols['kelas_id'], $cols['kontingen_id'], $cols['jenis_medali'])) {
                throw new RuntimeException('Kolom wajib kelas_id/kontingen_id/jenis_medali belum tersedia.');
            }
        } catch (Throwable $e) {
            $result['errors']['global'] = $e->getMessage();
            return $result;
        }

        $resolveKontingen = static function(PDO $pdo, string $nama): int {
            $nama = trim($nama);
            if ($nama === '' || $nama === '-') return 0;

            if (function_exists('pmResolveKontingen')) {
                try {
                    $id = (int)pmResolveKontingen($pdo, $nama);
                    if ($id > 0) return $id;
                } catch (Throwable $e) {}
            }

            try {
                $st = $pdo->prepare("
                    SELECT id
                    FROM kontingen
                    WHERE LOWER(TRIM(nama_kontingen)) = LOWER(TRIM(?))
                    LIMIT 1
                ");
                $st->execute([$nama]);
                return (int)$st->fetchColumn();
            } catch (Throwable $e) {
                return 0;
            }
        };

        $resolveAtlet = static function(PDO $pdo, int $kelasId, string $nama, int $kontingenId): int {
            if ($kontingenId <= 0) return 0;

            if (function_exists('pmResolveRepresentativeAtlet')) {
                try {
                    $id = (int)pmResolveRepresentativeAtlet($pdo, $kelasId, $nama, $kontingenId);
                    if ($id > 0) return $id;
                } catch (Throwable $e) {}
            }

            $base = trim((string)preg_replace('/\s*\([^()]+\)\s*$/u', '', trim($nama)));

            try {
                $st = $pdo->prepare("
                    SELECT id
                    FROM atlet
                    WHERE kontingen_id=?
                      AND LOWER(TRIM(nama_lengkap))=LOWER(TRIM(?))
                    LIMIT 1
                ");
                $st->execute([$kontingenId, $base]);
                $id = (int)$st->fetchColumn();
                if ($id > 0) return $id;
            } catch (Throwable $e) {}

            try {
                $st = $pdo->prepare("
                    SELECT a.id
                    FROM hasil_drawing hd
                    JOIN atlet a ON a.id=hd.peserta_id
                    WHERE hd.kelas_id=?
                      AND a.kontingen_id=?
                    ORDER BY hd.nomor_undian, hd.id
                    LIMIT 1
                ");
                $st->execute([$kelasId, $kontingenId]);
                return (int)$st->fetchColumn();
            } catch (Throwable $e) {
                return 0;
            }
        };

        $resolveDrawing = static function(PDO $pdo, int $kelasId, int $atletId): int {
            if ($atletId <= 0) return 0;

            try {
                $st = $pdo->prepare("
                    SELECT id
                    FROM hasil_drawing
                    WHERE kelas_id=?
                      AND (peserta_id=? OR atlet_2_id=?)
                    ORDER BY id
                    LIMIT 1
                ");
                $st->execute([$kelasId, $atletId, $atletId]);
                return (int)$st->fetchColumn();
            } catch (Throwable $e) {
                try {
                    $st = $pdo->prepare("
                        SELECT id
                        FROM hasil_drawing
                        WHERE kelas_id=?
                          AND peserta_id=?
                        ORDER BY id
                        LIMIT 1
                    ");
                    $st->execute([$kelasId, $atletId]);
                    return (int)$st->fetchColumn();
                } catch (Throwable $e2) {
                    return 0;
                }
            }
        };

        foreach ($kelasBagan as $kidRaw => $kelas) {
            $kid = (int)$kidRaw;
            if ($kid <= 0) continue;

            // V64: hanya kelas PRESTASI yang ikut Juara Umum.
            $policy = catatanClassPolicy($pdo, $kid);
            if (($policy['status'] ?? '') !== 'PRESTASI' || empty($policy['hitung_juara_umum'])) continue;

            // V64: jangan menulis snapshot medali dari podium parsial.
            if (empty($kelas['lengkap'])) continue;

            $rows = is_array($kelas['pemenang'] ?? null) ? $kelas['pemenang'] : [];
            if (!$rows) continue;

            $prepared = [];
            $classError = '';

            foreach ($rows as $r) {
                $jenis = trim((string)($r['medali'] ?? ''));
                $nama  = trim((string)($r['nama'] ?? ''));
                $kont  = trim((string)($r['kontingen'] ?? ''));

                if (!in_array($jenis, ['Emas','Perak','Perunggu'], true)) continue;
                if ($nama === '' || $nama === '-') continue;

                $kontId = $resolveKontingen($pdo, $kont);
                if ($kontId <= 0 && preg_match('/\(([^()]+)\)\s*$/u', $nama, $m)) {
                    $kont = trim((string)$m[1]);
                    $kontId = $resolveKontingen($pdo, $kont);
                }

                if ($kontId <= 0) {
                    $classError = 'Kontingen tidak dapat dipetakan untuk '.$nama.' ['.$kont.']';
                    break;
                }

                $atletId = $resolveAtlet($pdo, $kid, $nama, $kontId);
                $drawingId = $resolveDrawing($pdo, $kid, $atletId);
                $peringkat = $jenis === 'Emas' ? 1 : ($jenis === 'Perak' ? 2 : 3);

                $values = [
                    'kelas_id' => $kid,
                    'kontingen_id' => $kontId,
                    'jenis_medali' => $jenis,
                ];

                if (isset($cols['nama_peserta'])) $values['nama_peserta'] = $nama;
                if (isset($cols['nama_atlet'])) $values['nama_atlet'] = $nama;
                if (isset($cols['nama_kontingen'])) $values['nama_kontingen'] = $kont;
                if (isset($cols['peringkat'])) $values['peringkat'] = $peringkat;
                if (isset($cols['jenis_lomba'])) $values['jenis_lomba'] = (string)($kelas['jenis_lomba'] ?? '');

                if (isset($cols['peserta_id']) && $atletId > 0) $values['peserta_id'] = $atletId;
                if (isset($cols['atlet_id']) && $atletId > 0) $values['atlet_id'] = $atletId;
                if (isset($cols['hasil_drawing_id']) && $drawingId > 0) $values['hasil_drawing_id'] = $drawingId;

                foreach (['peserta_id','atlet_id','hasil_drawing_id'] as $requiredMaybe) {
                    if (!isset($cols[$requiredMaybe])) continue;

                    $meta = $cols[$requiredMaybe];
                    $nullable = strtoupper((string)($meta['Null'] ?? 'YES')) === 'YES';
                    $hasDefault = array_key_exists('Default', $meta) && $meta['Default'] !== null;

                    if (!$nullable && !$hasDefault && !isset($values[$requiredMaybe])) {
                        $classError = 'ID peserta/drawing untuk '.$nama.' belum dapat dipetakan ke skema medali lama.';
                        break 2;
                    }
                }

                $prepared[] = $values;
            }

            if ($classError !== '') {
                $result['errors'][$kid] = $classError;
                continue;
            }
            if (!$prepared) continue;

            try {
                $pdo->beginTransaction();

                // Snapshot kelas complete ditulis ulang secara atomik.
                $pdo->prepare("DELETE FROM perolehan_medali WHERE kelas_id=?")->execute([$kid]);

                foreach ($prepared as $values) {
                    $fields = array_keys($values);
                    $sql = "INSERT INTO perolehan_medali (`"
                        . implode('`,`', $fields)
                        . "`) VALUES ("
                        . implode(',', array_fill(0, count($fields), '?'))
                        . ")";
                    $pdo->prepare($sql)->execute(array_values($values));
                    $result['rows']++;
                }

                $pdo->commit();
                $result['classes']++;
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $result['errors'][$kid] = $e->getMessage();
            }
        }

        return $result;
    }
}

// Sinkronisasi V64 HANYA setelah redirect hasil tombol Refresh / Trace Pemenang.
if (!$catatanKlasemenOnlyV81 && !$catatan_download_juara_mc && !$catatan_download_laporan_akhir && isset($_GET['trace_refreshed']) && (string)$_GET['trace_refreshed'] === '1') {
    $catatan_partial_medal_sync = catatanSyncCompleteBaganToMedalV64($pdo, $juara_langsung_bagan);
}

// Tempelkan status kelas ke semua kartu MC, termasuk fallback lama dari perolehan_medali.
foreach ($juara_per_kelas as $kidMc => &$kelasMc) {
    $policyMc = catatanClassPolicy($pdo, (int)$kidMc);
    $kelasMc['status_kelas'] = $policyMc['status'] ?? 'PRESTASI';
    $kelasMc['hitung_juara_umum'] = (int)($policyMc['hitung_juara_umum'] ?? 0);
    $kelasMc['status_label'] = $policyMc['label'] ?? 'PRESTASI';
}
unset($kelasMc);

// Urut Randori dulu lalu Embu, kemudian nama kelas.
uasort($juara_per_kelas, static function(array $a, array $b): int {
    $ja = strtolower(trim((string)($a['jenis_lomba'] ?? '')));
    $jb = strtolower(trim((string)($b['jenis_lomba'] ?? '')));
    $oa = $ja === 'randori' ? 0 : 1;
    $ob = $jb === 'randori' ? 0 : 1;
    if ($oa !== $ob) return $oa <=> $ob;
    return strcasecmp((string)($a['nama_kategori'] ?? ''), (string)($b['nama_kategori'] ?? ''));
});

// V79: presentation-only; all metrics originate from the existing verified game record.
function catatanV79Number($v): ?float {
    return is_numeric($v)&&is_finite((float)$v)?(float)$v:null;
}
function catatanV79GameDetail(array $game): array {
    $out=['score'=>catatanV79Number($game['score']??null),'denda'=>catatanV79Number($game['denda_v79']??null)];
    foreach(['active_k','active_t','chief_k','chief_t'] as $k){
        $out[$k]=!empty($game['metrics_available'])?catatanV79Number($game[$k]??null):null;
    }
    return $out;
}
function catatanV79HasGames(array $class): bool {
    if(!catatanV77IsEmbu($class))return false;
    foreach(($class['pemenang']??[]) as $p)if(($p['poin_mode_v78']??'')==='dua_kali')return true;
    return false;
}
function catatanV79GameText(array $p,int $game,string $field): string {
    $v=catatanV79Number($p['game_detail_v79'][$game][$field]??null);
    return $v===null?'-':number_format($v,2,'.','');
}
function catatanV79GameHtml(array $p,int $game,bool $web=false): string {
    $txt=static fn($k)=>htmlspecialchars(catatanV79GameText($p,$game,$k),ENT_QUOTES,'UTF-8');
    $style=$web?'font-size:11px;line-height:1.5;white-space:nowrap':'font-size:8pt;line-height:1.3;white-space:nowrap';
    return '<div style="'.$style.'"><div style="font-weight:bold">'.$txt('score').'</div>'
        .'<div>K3: '.$txt('active_k').'</div><div>T3: '.$txt('active_t').'</div>'
        .'<div>K1: '.$txt('chief_k').'</div><div>T1: '.$txt('chief_t').'</div>'
        .'<div>Denda: '.$txt('denda').'</div></div>';
}

// V77: report-only enrichment; no change to medal calculation or ranking.
function catatanV77IsEmbu(array $c): bool {return strtolower(trim((string)($c['jenis_lomba']??'')))==='embu';}
function catatanV77IsTeam(array $c): bool {return catatanV77IsEmbu($c)&&catatanV72DrawingJenisEmbuV58((string)($c['nama_kategori']??''))==='BEREGU';}
function catatanV78Mean(array $rank): ?float {
    $a=$rank['game1']??null; $b=$rank['game2']??null;
    if (!is_numeric($a)||!is_numeric($b)||!is_finite((float)$a)||!is_finite((float)$b)) return null;
    $mean=((float)$a+(float)$b)/2.0;
    return is_finite($mean)?$mean:null;
}
function catatanV77ScoreText(array $p): string {
    // An incomplete two-game score must never fall back to the summed score.
    $v=($p['poin_mode_v78']??'')==='dua_kali' ? ($p['poin_akhir_v78']??null) : ($p['score_detail_v73']['score']??$p['poin_akhir_v77']??null);
    return is_numeric($v)&&is_finite((float)$v)?number_format((float)$v,2,'.',''):'-';
}
function catatanV77Members(array $rows,string $team): array {
    if(catatanV72Blank($team))return [];
    $names=[];$teams=[];
    foreach($rows as $r){
        if(catatanV72Name($r['nama_kontingen']??'')!==catatanV72Name($team))continue;
        $id=(int)($r['atlet_id']??0);$cid=(int)($r['kontingen_id']??0);$n=trim((string)($r['nama_lengkap']??''));
        if($id<=0||$cid<=0||catatanV72Blank($n))continue;
        $teams[$cid]=true;$names[$id]=$n;
    }
    if(count($teams)!==1)return [];
    natcasesort($names);return array_values($names);
}
function catatanV77MembersHtml(array $c,array $p): string {
    if(!catatanV77IsTeam($c))return '';
    $esc=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    $members=$p['anggota_regu_v77']??[];
    if(!$members)return '<div style="font-size:9pt;font-weight:normal;text-transform:none;margin-top:5px">Anggota regu terdaftar: belum terverifikasi</div>';
    $s='<div style="font-size:9pt;font-weight:normal;text-transform:none;margin-top:5px"><b>Anggota regu terdaftar ('.count($members).'):</b>';
    foreach($members as $i=>$name)$s.='<div style="margin:2px 0">'.($i+1).'. '.$esc($name).'</div>';
    return $s.'</div>';
}
function catatanV77MatchSide(array $p,array $r,string $side): bool {
    $team=(string)($p['kontingen']??'');$name=(string)($p['nama']??'');
    $rn=(string)($r['atlet_'.$side]??'');$rk=(string)($r['kontingen_'.$side]??'');
    if(catatanV72Blank($name)||catatanV72Blank($team)||catatanV72Blank($rn))return false;
    // If team is embedded in the stored name, V74Key extracts it. Never guess from a bare name.
    if(catatanV72Blank($rk)&&catatanV72Name($rn)===catatanV72Name($team)&&catatanV72Name($name)===catatanV72Name($team))$rk=$team;
    return catatanV74Key($name,$team)===catatanV74Key($rn,$rk);
}
function catatanV77FallbackScore(array $p,array $c,array $rd,array $signed,array $draw): ?float {
    if(empty($c['lengkap'])||($c['sumber']??'')!=='bagan_resmi'||!$draw)return null;
    $stages=[];$drawAt=0;
    foreach($draw as $d){$t=strtotime((string)($d['created_at']??''));if(!$t)return null;$drawAt=max($drawAt,$t);$stages[strtoupper(trim((string)$d['babak']))]=true;}
    if(isset($stages['GAME_1'])||isset($stages['GAME_2']))return null; // no guessed accumulation
    $pool=false;foreach(array_keys($stages) as $s)if(preg_match('/^POOL_[A-I]$/D',$s))$pool=true;
    $double=isset($stages['DOUBLE_ELIM']);$single=isset($stages['GUGUR']);
    $candidates=[];$resetSeen=false;$bronze=($p["medali"]??"")==="Perunggu";
    foreach($rd as $r){
        $rid=(int)$r['id'];$ket=trim((string)$r['keterangan_partai']);$upper=strtoupper($ket);
        $isSolo=(catatanV72Blank($r['atlet_merah']??'') xor catatanV72Blank($r['atlet_putih']??''));
        $match=[];foreach(['merah','putih'] as $s)if(catatanV77MatchSide($p,$r,$s))$match[]=$s;
        if(count($match)!==1)continue;
        $side=$match[0];$other=$side==='merah'?'putih':'merah';$v=$signed[$rid][$side]??null;
        $g=preg_match('/\bG-?\s*(\d+)\b/i',$ket,$m)?(int)$m[1]:0;
        $medal=(string)($p['medali']??'');$bronze=$medal==='Perunggu';$priority=0;
        if($double){
            if($isSolo)continue;
            if($bronze&&$g===13)$priority=1;
            elseif(!$bronze&&in_array($g,[14,15],true)){$priority=$g===15?2:1;if($g===15&&!empty($signed[$rid]))$resetSeen=true;}
        }elseif($single){
            if($isSolo||strpos($upper,'POOL')!==false)continue;
            if($bronze&&preg_match('/\bSEMI\s*FINAL\b/i',$ket))$priority=1;
            elseif(!$bronze&&preg_match('/\bFINAL\b/i',$ket)&&!preg_match('/(?:SEMI|QUARTER|PEREMPAT|JUARA\s*3)/i',$ket))$priority=1;
        }elseif($isSolo){
            // Pool ranking: never use preliminary scores. Festival is separately ranked per pool.
            if($pool&&($c['status_kelas']??'')!=='FESTIVAL'&&!preg_match('/^FINAL(?:[ _-]+LANGSUNG)?\s*(?:[•–—-]\s*)?TAMPIL\b/iu',$ket))continue;
            if(($c['status_kelas']??'')==='FESTIVAL'&&preg_match('/^Pool\s+([^·]+)·/u',(string)$p['label'],$pm)){
                if(!preg_match('/\bPOOL[ _-]*([A-Z0-9]+)\b/i',$ket,$rm)||catatanV72Name($pm[1])!==catatanV72Name($rm[1]))continue;
            }
            $priority=1;
        }
        if(!$priority)continue;
        $ok=is_array($v)&&is_numeric($v['total_nilai']??null)&&strtotime((string)($v['disahkan_at']??'')) >= $drawAt;
        if($isSolo)$ok=$ok&&!isset($signed[$rid][$other]);
        else {$o=$signed[$rid][$other]??null;$ok=$ok&&is_array($o)&&is_numeric($o['total_nilai']??null)&&strtotime((string)($o['disahkan_at']??'')) >= $drawAt;}
        $candidates[$priority][]=($ok?(float)$v['total_nilai']:null);
    }
    if($resetSeen&&!isset($candidates[2]))return null;
    if(!$candidates)return null;
    $best=$candidates[max(array_keys($candidates))];
    // If reset is only a reserved empty slot, retain a uniquely signed G14.
    if($double&&!$bronze&&!$resetSeen&&isset($candidates[1]))$best=$candidates[1];
    return count($best)===1?$best[0]:null;
}
function catatanV77EnrichReports(PDO $pdo,array &$classes): void {
    foreach($classes as &$c){
        if(!catatanV77IsEmbu($c)||empty($c['pemenang']))continue;
        $kid=(int)($c['kelas_id']??0);if($kid<=0)continue;
        try{
            $q=$pdo->prepare('SELECT * FROM master_kelas WHERE id=?');$q->execute([$kid]);$mk=$q->fetch(PDO::FETCH_ASSOC);if(!$mk)continue;
            $roster=[];
            if(catatanV77IsTeam($c))$roster=catatanV72DrawingLoadMappingRowsV58($pdo,$kid,(string)$mk['nama_kategori'],(string)($mk['kelompok_tanding']??''),'Embu',false);
            $needScore=false;
            foreach($c['pemenang'] as &$p){
                if(catatanV77IsTeam($c))$p['anggota_regu_v77']=catatanV77Members($roster,(string)($p['kontingen']??''));
                if(catatanV77ScoreText($p)==='-')$needScore=true;
            }unset($p);
            if(!$needScore||strcasecmp(trim((string)($mk['status_drawing']??'')),'Sudah Diundi')!==0)continue;
            $q=$pdo->prepare('SELECT * FROM hasil_drawing WHERE kelas_id=?');$q->execute([$kid]);$draw=$q->fetchAll(PDO::FETCH_ASSOC);
            $q=$pdo->prepare('SELECT * FROM rundown_detail WHERE master_kelas_id=?');$q->execute([$kid]);$rd=$q->fetchAll(PDO::FETCH_ASSOC);
            $q=$pdo->prepare('SELECT ped.* FROM penilaian_embu_disahkan ped JOIN rundown_detail rd ON rd.id=ped.peserta_id AND rd.court=ped.court_id WHERE rd.master_kelas_id=? AND ped.kelas_id=? ORDER BY ped.disahkan_at DESC,ped.id DESC');$q->execute([$kid,$kid]);$signed=[];
            foreach($q->fetchAll(PDO::FETCH_ASSOC) as $s){$side=strtolower(trim((string)$s['sudut']));if($side==='aka')$side='merah';if($side==='shiro')$side='putih';if(in_array($side,['merah','putih'],true)&&!isset($signed[(int)$s['peserta_id']][$side]))$signed[(int)$s['peserta_id']][$side]=$s;}
            foreach($c['pemenang'] as &$p)if(catatanV77ScoreText($p)==='-')$p['poin_akhir_v77']=catatanV77FallbackScore($p,$c,$rd,$signed,$draw);unset($p);
        }catch(Throwable $e){unset($p);error_log('[Catatan V77 report] '.$e->getMessage());}
    }unset($c);
}

if (!$catatanKlasemenOnlyV81) catatanV77EnrichReports($pdo,$juara_per_kelas);

// 1. Ambil Data Rekap Pertandingan (Semua Kelas & Statusnya)
if (!$catatanKlasemenOnlyV81) {
try {
    $stmt_rekap = $pdo->query("
        SELECT mk.id as kelas_id, mk.nama_kategori, mk.jenis_lomba, mk.status_drawing,
               COUNT(hd.id) as total_partai
        FROM master_kelas mk
        LEFT JOIN hasil_drawing hd ON mk.id = hd.kelas_id
        GROUP BY mk.id
        ORDER BY mk.jenis_lomba DESC, mk.nama_kategori ASC
    ");
    $rekap_kelas = $stmt_rekap->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $rekap_kelas = [];
}
}

// 2. V65 — Klasemen Juara Umum mengikuti BAGAN authoritative.
// Untuk setiap kelas PRESTASI:
// - jika podium bagan lengkap tersedia -> gunakan bagan;
// - jika belum -> fallback ke perolehan_medali.
// Tidak ada double count karena sumber dipilih per kelas.
$klasemen_medali = [];
try {
    $mapKontingen=[];
    $kontingenIdByNameV65=[];
    $q=$pdo->query("SELECT id,nama_kontingen,logo_kontingen FROM kontingen ORDER BY nama_kontingen");
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $k) {
        $id=(int)$k['id'];
        $namaKontV65=trim((string)($k['nama_kontingen'] ?? ''));
        $mapKontingen[$id]=[
            'kontingen_id'=>$id,
            'nama_kontingen'=>$namaKontV65,
            'logo_kontingen'=>(string)($k['logo_kontingen'] ?? ''),
            'emas'=>0,'perak'=>0,'perunggu'=>0,
        ];
        if ($namaKontV65!=='') {
            $keyV65=function_exists('mb_strtoupper') ? mb_strtoupper(preg_replace('/\s+/u',' ',$namaKontV65),'UTF-8') : strtoupper(preg_replace('/\s+/',' ',$namaKontV65));
            $kontingenIdByNameV65[$keyV65]=$id;
        }
    }

    $kelasBaganDipakaiV65=[];

    // Sumber utama: podium lengkap dari BAGAN.
    foreach ($juara_langsung_bagan as $kidV65=>$kelasV65) {
        $kidV65=(int)$kidV65;
        if ($kidV65<=0) continue;

        // V67: kelas Embu Pool yang Final-nya belum selesai adalah authoritative PENDING.
        // Jangan pernah jatuh kembali ke snapshot perolehan_medali lama.
        if (!empty($kelasV65['block_medal_fallback'])) {
            $kelasBaganDipakaiV65[$kidV65]=true;
        }

        // V83: live standings may count verified partial Randori bronze, never legacy fallback.
        if (empty($kelasV65['lengkap']) && empty($kelasV65['partial_randori_v83'])) continue;

        $policyV65=catatanClassPolicy($pdo,$kidV65);
        if (($policyV65['status'] ?? '')!=='PRESTASI' || empty($policyV65['hitung_juara_umum'])) continue;

        $rowsV65=is_array($kelasV65['pemenang'] ?? null) ? $kelasV65['pemenang'] : [];
        if (!$rowsV65) continue;

        $kelasBaganDipakaiV65[$kidV65]=true;

        foreach ($rowsV65 as $rV65) {
            $jenisV65=trim((string)($rV65['medali'] ?? ''));
            $kontV65=trim((string)($rV65['kontingen'] ?? ''));
            if (!in_array($jenisV65,['Emas','Perak','Perunggu'],true) || $kontV65==='') continue;

            $keyV65=function_exists('mb_strtoupper') ? mb_strtoupper(preg_replace('/\s+/u',' ',$kontV65),'UTF-8') : strtoupper(preg_replace('/\s+/',' ',$kontV65));
            $cidV65=(int)($kontingenIdByNameV65[$keyV65] ?? 0);

            if ($cidV65<=0 && function_exists('pmResolveKontingen')) {
                try { $cidV65=(int)pmResolveKontingen($pdo,$kontV65); } catch (Throwable $e) { $cidV65=0; }
            }
            if ($cidV65<=0 || !isset($mapKontingen[$cidV65])) continue;

            if ($jenisV65==='Emas') $mapKontingen[$cidV65]['emas']++;
            elseif ($jenisV65==='Perak') $mapKontingen[$cidV65]['perak']++;
            elseif ($jenisV65==='Perunggu') $mapKontingen[$cidV65]['perunggu']++;
        }
    }

    // Fallback: perolehan_medali hanya untuk kelas yang BELUM diambil dari bagan.
    if (catatanTableExistsReadOnly($pdo,'perolehan_medali')) {
        $cols=function_exists('pmTableColumns') ? pmTableColumns($pdo,'perolehan_medali') : [];
        if (isset($cols['kelas_id'],$cols['kontingen_id'],$cols['jenis_medali'])) {
            $q=$pdo->query("SELECT kelas_id,kontingen_id,jenis_medali FROM perolehan_medali WHERE jenis_medali IN ('Emas','Perak','Perunggu')");
            foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $m) {
                $kid=(int)($m['kelas_id'] ?? 0); $cid=(int)($m['kontingen_id'] ?? 0);
                if ($kid<=0 || $cid<=0 || !isset($mapKontingen[$cid])) continue;
                if (!empty($kelasBaganDipakaiV65[$kid])) continue;

                $policy=catatanClassPolicy($pdo,$kid);
                if (empty($policy['hitung_juara_umum']) || ($policy['status'] ?? '') !== 'PRESTASI') continue;

                $jenis=(string)($m['jenis_medali'] ?? '');
                if ($jenis==='Emas') $mapKontingen[$cid]['emas']++;
                elseif ($jenis==='Perak') $mapKontingen[$cid]['perak']++;
                elseif ($jenis==='Perunggu') $mapKontingen[$cid]['perunggu']++;
            }
        }
    }

    $klasemen_medali=array_values($mapKontingen);
    usort($klasemen_medali,static function($a,$b){
        foreach (['emas','perak','perunggu'] as $k) {
            $c=(int)($b[$k]??0) <=> (int)($a[$k]??0);
            if ($c!==0) return $c;
        }
        return strcasecmp((string)($a['nama_kontingen']??''),(string)($b['nama_kontingen']??''));
    });
} catch (Throwable $e) {
    if ($catatanKlasemenOnlyV81) throw $e;
    $klasemen_medali=[];
}

// V70 tetap di-include untuk kompatibilitas modul lain, tetapi klasemen halaman ini
// sengaja dihitung ulang secara read-only agar EKSIBISI/FESTIVAL tidak pernah bocor ke Juara Umum.

// TOTAL KLASEMEN MEDALI V6: hanya agregat tampilan, tidak mengubah data medali.
$total_emas = 0;
$total_perak = 0;
$total_perunggu = 0;
foreach ($klasemen_medali as $km) {
    $total_emas += (int)($km['emas'] ?? 0);
    $total_perak += (int)($km['perak'] ?? 0);
    $total_perunggu += (int)($km['perunggu'] ?? 0);
}
$total_seluruh_medali = $total_emas + $total_perak + $total_perunggu;

// V81: return data agregat yang SAMA, sebelum HTML/unduhan Admin dirender.
if ($catatanKlasemenOnlyV81) {
    if (empty($catatan_status_laporan['total_kelas']) || empty($juara_langsung_bagan) || !$klasemen_medali) {
        throw new RuntimeException('Data klasemen atau master kelas belum terbaca.');
    }
    return [
        'rows'=>$klasemen_medali,
        'totals'=>['emas'=>$total_emas,'perak'=>$total_perak,'perunggu'=>$total_perunggu,'total'=>$total_seluruh_medali],
        'nama_kejuaraan'=>(string)$catatan_branding['nama_kejuaraan'],
        'sementara'=>!empty($catatan_status_laporan['sementara']),
        'kelas_selesai'=>(int)$catatan_status_laporan['kelas_selesai'],
        'total_kelas'=>(int)$catatan_status_laporan['total_kelas'],
    ];
}


// --------------------------------------------------------------------------
// V59 - DOWNLOAD DAFTAR JUARA MC (READ ONLY)
// --------------------------------------------------------------------------
if ($catatan_download_juara_mc) {
    $namaKejuaraanMc = trim((string)($catatan_branding['nama_kejuaraan'] ?? 'KEJUARAAN SHORINJI KEMPO'));
    $lokasiTanggalMc = trim((string)($catatan_branding['lokasi_tanggal'] ?? ''));
    $logoKejMc = catatanAssetSrc((string)($catatan_branding['logo_kejuaraan'] ?? ''));
    $logoPenyMc = catatanAssetSrc((string)($catatan_branding['logo_penyelenggara'] ?? ''));
    $namaFileMc = 'Daftar_Juara_MC_' . date('Ymd_His') . '.doc';
    if (!headers_sent()) {
        header('Content-Type: application/msword; charset=UTF-8');
        header('Content-Disposition: attachment; filename="'.$namaFileMc.'"');
        header('Pragma: no-cache'); header('Expires: 0');
    }
    echo "\xEF\xBB\xBF";
?>
<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><title>Daftar Juara MC</title>
<style>
@page{margin:1.5cm 1.6cm}body{font-family:Arial,Helvetica,sans-serif;color:#111;font-size:11pt}.kop{width:100%;border-collapse:collapse;margin-bottom:6px}.kop td{border:none;vertical-align:middle}.logo{width:78px;max-height:78px;object-fit:contain}.center{text-align:center}.main{font-size:16pt;font-weight:800;text-transform:uppercase}.line1{border-top:3px solid #111;margin-top:4px}.line2{border-top:1px solid #111;margin:2px 0 16px}.title{text-align:center;font-size:14pt;font-weight:800;text-decoration:underline;margin:10px 0 4px}.note{text-align:center;font-size:9.5pt;margin-bottom:16px;color:#444}.kelas{page-break-inside:avoid;margin:0 0 16px}.kh{background:#e5e7eb;border:1px solid #444;padding:7px 9px;font-weight:800;text-transform:uppercase}.badge{display:inline-block;margin-left:6px;padding:2px 6px;border:1px solid #777;font-size:8pt}.nonpoint{background:#fff7ed;color:#9a3412;border-color:#fdba74}table.hasil{width:100%;border-collapse:collapse}table.hasil th,table.hasil td{border:1px solid #555;padding:7px 8px}table.hasil th{background:#f3f4f6;text-align:left}.p{width:25%;font-weight:800}.n{width:40%;font-weight:700;text-transform:uppercase}.k{width:35%;text-transform:uppercase}.footer{margin-top:18px;font-size:9pt;color:#555}
</style></head><body>
<table class="kop"><tr><td style="width:16%;text-align:left"><?php if($logoKejMc!==''):?><img class="logo" src="<?=htmlspecialchars($logoKejMc,ENT_QUOTES,'UTF-8')?>"><?php endif;?></td><td class="center" style="width:68%"><div style="font-size:10pt;font-weight:bold">PANITIA PELAKSANA</div><div class="main"><?=htmlspecialchars($namaKejuaraanMc,ENT_QUOTES,'UTF-8')?></div><?php if($lokasiTanggalMc!==''):?><div style="font-size:9.5pt;margin-top:3px"><?=htmlspecialchars($lokasiTanggalMc,ENT_QUOTES,'UTF-8')?></div><?php endif;?></td><td style="width:16%;text-align:right"><?php if($logoPenyMc!==''):?><img class="logo" src="<?=htmlspecialchars($logoPenyMc,ENT_QUOTES,'UTF-8')?>"><?php endif;?></td></tr></table><div class="line1"></div><div class="line2"></div>
<div class="title">DAFTAR PEMENANG PER KELAS / MC</div><div class="note">PRESTASI, EKSIBISI, dan FESTIVAL tetap ditampilkan. EKSIBISI/FESTIVAL tidak dihitung dalam Juara Umum. Hanya podium lengkap yang siap diumumkan; kelas belum terverifikasi ditandai. Poin Akhir Embu = nilai sah Final atau rata-rata (G1 + G2) / 2 sesuai sistem; Rincian per game: K3/T3 = 3 wasit aktif, K1/T1 = wasit 1; untuk Non-Pool dua game, K/T gabungan ditampilkan sebagai rata-rata kedua game. K3 sebelum denda. Tanda - berarti nilai belum dapat diverifikasi.</div>
<?php if(empty($juara_per_kelas)):?><p style="text-align:center;font-style:italic">Belum ada data juara yang dapat ditampilkan.</p><?php else:$noMc=1;foreach($juara_per_kelas as $k):$stMc=(string)($k['status_kelas']??'PRESTASI');if(empty($k['lengkap'])){$k['pemenang']=[];$k['pending_v74']=true;$k['catatan']='BELUM SIAP DIUMUMKAN · '.($k['catatan']??'Hasil belum lengkap.');}?>
<div class="kelas"><div class="kh"><?=$noMc++?>. <?=htmlspecialchars((string)$k['nama_kategori'],ENT_QUOTES,'UTF-8')?> — <?=htmlspecialchars(strtoupper((string)$k['jenis_lomba']),ENT_QUOTES,'UTF-8')?> <span class="badge <?=$stMc==='PRESTASI'?'':'nonpoint'?>"><?=htmlspecialchars((string)($k['status_label']??$stMc),ENT_QUOTES,'UTF-8')?></span></div>
<table class="hasil"><thead><tr><th>Peringkat</th><th>Nama Atlet / Tim</th><th>Kontingen</th><?php if(catatanV79HasGames($k)):?><th style="width:13%">Nilai Game 1</th><th style="width:13%">Nilai Game 2</th><?php endif;?><?php if(catatanV77IsEmbu($k)):?><th style="width:<?=catatanV79HasGames($k)?12:15?>%;text-align:right">Poin Akhir</th><?php endif;?></tr></thead><tbody><?php if(empty($k['pemenang'])):?><tr><td colspan="<?=(catatanV77IsEmbu($k)?4:3)+(catatanV79HasGames($k)?2:0)?>" style="text-align:center;font-style:italic;color:#92400e"><?=htmlspecialchars(!empty($k['pending_v74'])?(string)$k['catatan']:(!empty($k['pool_final_gate'])?'Belum ada juara - menunggu Babak Final selesai.':'Belum ada pemenang yang dapat ditampilkan.'),ENT_QUOTES,'UTF-8')?></td></tr><?php else:foreach((array)($k['pemenang']??[]) as $pp):?><tr><td class="p" style="width:<?=catatanV79HasGames($k)?15:(catatanV77IsEmbu($k)?20:25)?>%"><?=htmlspecialchars((string)$pp['label'],ENT_QUOTES,'UTF-8')?></td><td class="n" style="width:<?=catatanV79HasGames($k)?27:(catatanV77IsEmbu($k)?35:40)?>%"><?=htmlspecialchars((string)$pp['nama'],ENT_QUOTES,'UTF-8')?><?=catatanV77MembersHtml($k,$pp)?></td><td class="k" style="width:<?=catatanV79HasGames($k)?20:(catatanV77IsEmbu($k)?30:35)?>%"><?=htmlspecialchars((string)$pp['kontingen'],ENT_QUOTES,'UTF-8')?></td><?php if(catatanV79HasGames($k)):foreach([1,2] as $gV79):?><td style="text-align:right"><?=catatanV79GameHtml($pp,$gV79)?></td><?php endforeach;endif;?><?php if(catatanV77IsEmbu($k)):?><td style="text-align:right;font-weight:bold"><?=htmlspecialchars(catatanV77ScoreText($pp))?></td><?php endif;?></tr><?php endforeach;endif;?></tbody></table></div>
<?php endforeach;endif;?><div class="footer">Dicetak otomatis dari MassKenshi pada <?=date('d-m-Y H:i')?>. Dokumen ini tidak mengubah skor, hasil pertandingan, atau data medali.</div></body></html>
<?php exit; }

// --------------------------------------------------------------------------
// MODE DOWNLOAD LAPORAN AKHIR V12 - WORD .DOC
// --------------------------------------------------------------------------
if ($catatan_download_laporan_akhir) {
    $coverTopLogos = [];
    foreach (['logo_kejuaraan', 'logo_penyelenggara', 'logo_laporan_akhir'] as $logoKey) {
        $src = catatanAssetSrc((string)($catatan_branding[$logoKey] ?? ''));
        if ($src !== '') $coverTopLogos[] = $src;
    }
    $coverHero = catatanAssetSrc((string)($catatan_branding['logo_laporan_akhir'] ?: $catatan_branding['logo_kejuaraan']));
    $namaKejuaraanCetak = trim((string)($catatan_branding['nama_kejuaraan'] ?? "PORPROV 2026
Cabor Shorinji Kempo"));
    $namaKejuaraanBaris = preg_split('/
|
|
/', $namaKejuaraanCetak) ?: [$namaKejuaraanCetak];
    $lokasiTanggalCetak = trim((string)($catatan_branding['lokasi_tanggal'] ?? ''));
    $judulCabang = 'CABANG OLAHRAGA SHORINJI KEMPO';
    $statusLaporanCetak = !empty($catatan_status_laporan['sementara']) ? 'SEMENTARA' : 'FINAL';
    $waktuCetak = date('d F Y H:i');

    // V12: langsung unduh sebagai dokumen Word .DOC yang tetap dapat diedit.
    $namaFileDasar = $namaKejuaraanCetak;
    if (function_exists('iconv')) {
        $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $namaFileDasar);
        if (is_string($ascii) && $ascii !== '') $namaFileDasar = $ascii;
    }
    $namaFileDasar = preg_replace('/[^A-Za-z0-9]+/', '_', $namaFileDasar);
    $namaFileDasar = trim((string)$namaFileDasar, '_');
    if ($namaFileDasar === '') $namaFileDasar = 'Kejuaraan';
    $namaFileDoc = 'Laporan_Akhir_Hasil_Pertandingan_' . $namaFileDasar . '.doc';

    if (!headers_sent()) {
        header('Content-Type: application/msword; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $namaFileDoc . '"');
        header('Content-Transfer-Encoding: binary');
        header('Cache-Control: private, max-age=0, must-revalidate');
        header('Pragma: public');
        header('Expires: 0');
    }
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Akhir Pertandingan</title>
    <meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
    <meta name="ProgId" content="Word.Document">
    <meta name="Generator" content="MassKenshi">
    <meta name="Originator" content="MassKenshi">
    <style>
        :root{--ink:#0f172a;--muted:#475569;--line:#cbd5e1;--soft:#e2e8f0;--red:#dc2626;--green:#16a34a;--blue:#2563eb;--amber:#d97706}
        *{box-sizing:border-box}body{margin:0;font-family:Arial,Helvetica,sans-serif;background:#eef2f7;color:var(--ink)}
        .toolbar{position:sticky;top:0;z-index:50;background:#0f172a;color:#fff;padding:12px 18px;display:flex;gap:10px;flex-wrap:wrap;align-items:center;justify-content:space-between}
        .toolbar .left{font-weight:800;letter-spacing:.04em;font-size:12px;text-transform:uppercase}.toolbar .right{display:flex;gap:10px;flex-wrap:wrap}
        .toolbar a{appearance:none;border:none;text-decoration:none;background:#2563eb;color:#fff;padding:10px 14px;border-radius:10px;font-size:12px;font-weight:700;cursor:pointer}.toolbar a.secondary{background:#334155}
        .wrap{max-width:980px;margin:20px auto;padding:0 14px}.page{background:#fff;min-height:1380px;box-shadow:0 10px 30px rgba(15,23,42,.12);position:relative;overflow:hidden;margin-bottom:18px}.page-content{padding:28px 34px}
        .corner-tl,.corner-br{position:absolute;pointer-events:none;opacity:.98}.corner-tl{left:-36px;top:-36px;width:285px;height:285px;background:linear-gradient(125deg,#0b5db7 0 24%,transparent 24% 28%,#f0b90b 28% 34%,transparent 34% 38%,#dc2626 38% 58%,transparent 58% 62%,#16a34a 62% 84%,transparent 84% 100%);border-bottom-right-radius:220px}.corner-br{right:-36px;bottom:-36px;width:265px;height:265px;background:linear-gradient(305deg,#0b5db7 0 24%,transparent 24% 28%,#f0b90b 28% 34%,transparent 34% 38%,#dc2626 38% 58%,transparent 58% 62%,#16a34a 62% 84%,transparent 84% 100%);border-top-left-radius:220px}
        .top-logos{display:flex;justify-content:center;gap:18px;align-items:center;flex-wrap:wrap;padding-top:18px}.top-logos img{max-height:78px;max-width:150px;object-fit:contain}
        .cover-title{margin-top:38px;text-align:center;position:relative;z-index:2}.cover-title .sup{font-size:70px;font-weight:900;letter-spacing:.04em;line-height:.95;margin:0 0 10px;text-transform:uppercase}.cover-title .sub{font-size:46px;font-weight:900;letter-spacing:.04em;line-height:1;margin:0 0 22px;text-transform:uppercase}.cover-title .event{font-size:28px;font-weight:900;line-height:1.3;margin:0;color:#111827;text-transform:uppercase;white-space:pre-line}.cover-title .sport{margin-top:16px;font-size:30px;font-weight:900;letter-spacing:.03em;text-transform:uppercase}.cover-title .schedule{margin-top:8px;font-size:22px;font-weight:800;color:#1f2937}.cover-status{display:inline-block;margin-top:18px;padding:8px 14px;border-radius:999px;font-size:12px;font-weight:800;letter-spacing:.08em;text-transform:uppercase;border:1px solid #cbd5e1;background:#f8fafc;color:#0f172a}.cover-status.temporary{background:#fff7ed;color:#b45309;border-color:#fdba74}
        .hero-sport{display:flex;align-items:center;justify-content:center;padding:34px 20px 12px;min-height:440px}.hero-sport img{max-width:430px;max-height:330px;object-fit:contain;filter:drop-shadow(0 12px 18px rgba(15,23,42,.18))}.hero-fallback{width:430px;height:330px;border-radius:32px;border:3px dashed #93c5fd;background:linear-gradient(180deg,#eff6ff,#f8fafc);display:flex;align-items:center;justify-content:center;padding:28px;text-align:center}.hero-fallback .big{font-size:48px;font-weight:900;line-height:1.05;letter-spacing:.03em;text-transform:uppercase;color:#0f172a}.hero-fallback .small{margin-top:16px;font-size:24px;font-weight:800;color:#2563eb;letter-spacing:.08em;text-transform:uppercase}
        .cover-bottom{text-align:center;padding:10px 20px 34px;color:#1e3a8a;font-size:22px;font-weight:900;text-transform:uppercase}.section{margin-bottom:18px}.section-title{font-size:18px;font-weight:900;letter-spacing:.06em;text-transform:uppercase;margin:0 0 12px;padding:10px 14px;background:#0f172a;color:#fff;border-radius:14px}
        .summary-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:10px;margin-bottom:18px}.summary-card{border:1px solid var(--line);border-radius:16px;padding:14px 16px;background:#f8fafc}.summary-card .label{font-size:11px;color:var(--muted);font-weight:700;text-transform:uppercase;letter-spacing:.08em}.summary-card .value{font-size:28px;font-weight:900;margin-top:6px;color:var(--ink)}.summary-card .note{font-size:11px;color:var(--muted);margin-top:5px}
        .meta-line{display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;margin-bottom:16px;font-size:11px;color:#475569}table{width:100%;border-collapse:collapse}th,td{border:1px solid var(--line);padding:8px 10px;font-size:12px;vertical-align:top}th{background:#e2e8f0;color:#0f172a;text-transform:uppercase;font-size:11px;letter-spacing:.04em}tbody tr:nth-child(even){background:#f8fafc}.medal-gold{font-weight:900;color:#b45309}.medal-silver{font-weight:900;color:#475569}.medal-bronze{font-weight:900;color:#92400e}.champion-card{border:1px solid var(--line);border-radius:16px;overflow:hidden;margin-bottom:12px}.champion-card .head{padding:10px 14px;background:#eff6ff;border-bottom:1px solid var(--line);display:flex;justify-content:space-between;gap:10px;align-items:center;flex-wrap:wrap}.champion-card .head .name{font-size:14px;font-weight:900;text-transform:uppercase}.champion-card .head .type{font-size:10px;font-weight:800;padding:4px 8px;border-radius:999px;background:#0f172a;color:#fff;text-transform:uppercase;letter-spacing:.08em}.inline-note{padding:10px 14px;background:#fffbeb;border-top:1px solid #fde68a;color:#92400e;font-size:11px;font-weight:700}.footer-note{margin-top:12px;font-size:11px;color:#64748b;text-align:right}
        @page{size:A4 portrait;margin:12mm} .page{mso-page-orientation:portrait;} p,td,th,div{mso-fareast-font-family:Arial;}@media print{body{background:#fff}.toolbar{display:none!important}.wrap{max-width:none;margin:0;padding:0}.page{margin:0;box-shadow:none;min-height:auto;page-break-after:always}.page:last-child{page-break-after:auto}}@media (max-width:900px){.summary-grid{grid-template-columns:repeat(2,1fr)}.cover-title .sup{font-size:46px}.cover-title .sub{font-size:32px}.cover-title .event{font-size:22px}.cover-title .sport{font-size:24px}.cover-title .schedule{font-size:18px}.cover-bottom{font-size:18px}}
    </style>
</head>
<body>
<div class="wrap">
<section class="page"><div class="corner-tl"></div><div class="corner-br"></div><div class="page-content" style="display:flex;flex-direction:column;min-height:1380px;justify-content:space-between;position:relative;z-index:1;"><div><?php if (!empty($coverTopLogos)): ?><div class="top-logos"><?php foreach ($coverTopLogos as $logoSrc): ?><img src="<?= htmlspecialchars($logoSrc) ?>" alt="Logo"><?php endforeach; ?></div><?php endif; ?><div class="cover-title"><div class="sup">Laporan Akhir</div><div class="sub">Hasil Pertandingan</div><div class="event"><?php foreach ($namaKejuaraanBaris as $barisJudul): ?><?= htmlspecialchars(trim((string)$barisJudul)) ?><br><?php endforeach; ?></div><div class="sport"><?= htmlspecialchars($judulCabang) ?></div><?php if ($lokasiTanggalCetak !== ''): ?><div class="schedule"><?= htmlspecialchars($lokasiTanggalCetak) ?></div><?php endif; ?><div class="cover-status <?= !empty($catatan_status_laporan['sementara']) ? 'temporary' : '' ?>">Status Laporan: <?= htmlspecialchars($statusLaporanCetak) ?></div></div></div><div class="hero-sport"><?php if ($coverHero !== ''): ?><img src="<?= htmlspecialchars($coverHero) ?>" alt="Logo Laporan Akhir"><?php else: ?><div class="hero-fallback"><div><div class="big">Shorinji<br>Kempo</div><div class="small">MassKenshi Report</div></div></div><?php endif; ?></div><div class="cover-bottom"><?= htmlspecialchars($lokasiTanggalCetak !== '' ? $lokasiTanggalCetak : 'Dokumen resmi hasil pertandingan') ?></div></div></section>
<section class="page"><div class="page-content"><div class="meta-line"><div><strong>Dokumen:</strong> Laporan Akhir Hasil Pertandingan</div><div><strong>Dibuat:</strong> <?= htmlspecialchars($waktuCetak) ?></div></div><div class="summary-grid"><div class="summary-card"><div class="label">Total Kontingen</div><div class="value"><?= (int)count($klasemen_medali) ?></div><div class="note">Kontingen yang tercatat pada klasemen medali.</div></div><div class="summary-card"><div class="label">Total Kelas</div><div class="value"><?= (int)($catatan_status_laporan['total_kelas'] ?? 0) ?></div><div class="note">Kelas aktif Randori dan Embu.</div></div><div class="summary-card"><div class="label">Kelas Selesai</div><div class="value"><?= (int)($catatan_status_laporan['kelas_selesai'] ?? 0) ?></div><div class="note">Kelas dengan hasil lengkap.</div></div><div class="summary-card"><div class="label">Status</div><div class="value" style="font-size:22px"><?= htmlspecialchars($statusLaporanCetak) ?></div><div class="note"><?php if (!empty($catatan_status_laporan['sementara'])): ?>Masih ada kelas belum lengkap.<?php else: ?>Seluruh kelas sudah lengkap.<?php endif; ?></div></div></div>
<div class="section"><h2 class="section-title">Klasemen Perolehan Medali Kontingen · PRESTASI / JUARA UMUM</h2><div style="font-size:11px;color:#64748b;margin:-5px 0 10px">Eksibisi dan Festival tidak dihitung dalam pemeringkatan Juara Umum.</div><table><thead><tr><th style="width:52px">No</th><th>Nama Kontingen / Dojo</th><th style="width:70px">Emas</th><th style="width:70px">Perak</th><th style="width:90px">Perunggu</th><th style="width:70px">Total</th></tr></thead><tbody><?php if (!empty($klasemen_medali)): ?><?php $no=1; foreach($klasemen_medali as $medali): $total=(int)$medali['emas']+(int)$medali['perak']+(int)$medali['perunggu']; ?><tr><td style="text-align:center;font-weight:800"><?= $no++; ?></td><td style="font-weight:700;text-transform:uppercase"><?= htmlspecialchars((string)$medali['nama_kontingen']) ?></td><td style="text-align:center" class="medal-gold"><?= (int)$medali['emas'] ?></td><td style="text-align:center" class="medal-silver"><?= (int)$medali['perak'] ?></td><td style="text-align:center" class="medal-bronze"><?= (int)$medali['perunggu'] ?></td><td style="text-align:center;font-weight:900"><?= $total ?></td></tr><?php endforeach; ?><?php else: ?><tr><td colspan="6" style="text-align:center;color:#64748b;font-style:italic">Belum ada data klasemen medali.</td></tr><?php endif; ?></tbody><?php if (!empty($klasemen_medali)): ?><tfoot><tr><th colspan="2" style="text-align:right">TOTAL MEDALI</th><th class="medal-gold"><?= (int)$total_emas ?></th><th class="medal-silver"><?= (int)$total_perak ?></th><th class="medal-bronze"><?= (int)$total_perunggu ?></th><th><?= (int)$total_seluruh_medali ?></th></tr></tfoot><?php endif; ?></table></div><?php if (!empty($catatan_status_laporan['sementara']) && !empty($catatan_status_laporan['belum_selesai'])): ?><div class="section"><h2 class="section-title">Catatan Kelas Belum Lengkap</h2><div style="padding:14px 16px;border:1px solid #fdba74;border-radius:16px;background:#fff7ed;color:#9a3412;font-size:12px;line-height:1.65">Laporan ini masih berstatus <b>SEMENTARA</b> karena kelas berikut belum memiliki hasil lengkap:<br><b><?= htmlspecialchars(implode(', ', array_slice($catatan_status_laporan['belum_selesai'],0,20))) ?></b></div></div><?php endif; ?><div class="footer-note">Halaman ringkasan laporan akhir pertandingan.</div></div></section>
<section class="page"><div class="page-content"><div class="section"><h2 class="section-title">Daftar Juara Per Kelas</h2><?php if (!empty($juara_per_kelas)): ?><?php foreach($juara_per_kelas as $kelasJuara): ?><div class="champion-card"><div class="head"><div class="name"><?= htmlspecialchars((string)$kelasJuara['nama_kategori']) ?></div><div style="display:flex;gap:6px;align-items:center;flex-wrap:wrap"><div class="type"><?= htmlspecialchars(strtoupper((string)$kelasJuara['jenis_lomba'])) ?></div><div class="type" style="background:<?= (($kelasJuara['status_kelas'] ?? 'PRESTASI') === 'PRESTASI') ? '#166534' : ((($kelasJuara['status_kelas'] ?? '') === 'FESTIVAL') ? '#6b21a8' : '#b45309') ?>"><?= htmlspecialchars((string)($kelasJuara['status_label'] ?? 'PRESTASI')) ?></div></div></div><?php if (!empty($kelasJuara['catatan'])): ?><div class="inline-note"><?= htmlspecialchars((string)$kelasJuara['catatan']) ?></div><?php endif; ?><table><thead><tr><th style="width:<?=catatanV79HasGames($kelasJuara)?'13%':'110px'?>">Peringkat</th><th>Nama Atlet / Tim</th><th style="width:<?=catatanV79HasGames($kelasJuara)?'17%':'170px'?>">Kontingen</th><?php if(catatanV79HasGames($kelasJuara)): ?><th style="width:12%">Nilai Game 1</th><th style="width:12%">Nilai Game 2</th><?php endif; ?><?php if(catatanV73HasScores($kelasJuara)): ?><th>Rincian Nilai (<?= !empty($kelasJuara['final_v74']) ? 'Final' : 'Rata-rata K/T (G1 + G2) / 2' ?>)</th><?php endif; ?><?php if(catatanV77IsEmbu($kelasJuara)): ?><th style="width:80px;text-align:right">Poin Akhir</th><?php endif; ?></tr></thead><tbody><?php foreach(($kelasJuara['pemenang'] ?? []) as $p): ?><tr><td style="font-weight:800"><?= htmlspecialchars((string)$p['label']) ?></td><td style="font-weight:700;text-transform:uppercase"><?= htmlspecialchars((string)$p['nama']) ?><?= catatanV77MembersHtml($kelasJuara,$p) ?></td><td style="text-transform:uppercase"><?= htmlspecialchars((string)$p['kontingen']) ?></td><?php if(catatanV79HasGames($kelasJuara)): foreach([1,2] as $gV79): ?><td style="text-align:right"><?=catatanV79GameHtml($p,$gV79)?></td><?php endforeach; endif; ?><?php if(catatanV73HasScores($kelasJuara)): ?><td><?php foreach(catatanV73ScoreFields() as $fieldV73=>$labelV73): if($fieldV73==='score')continue; ?><div><?= htmlspecialchars($labelV73) ?>: <b><?= htmlspecialchars(catatanV73ScoreText($p,$fieldV73)) ?></b></div><?php endforeach; ?></td><?php endif; ?><?php if(catatanV77IsEmbu($kelasJuara)): ?><td style="text-align:right;font-weight:900;white-space:nowrap"><?= htmlspecialchars(catatanV77ScoreText($p)) ?></td><?php endif; ?></tr><?php endforeach; ?><?php if (empty($kelasJuara['pemenang'])): ?><tr><td colspan="<?= 3+(catatanV73HasScores($kelasJuara)?1:0)+(catatanV77IsEmbu($kelasJuara)?1:0)+(catatanV79HasGames($kelasJuara)?2:0) ?>" style="text-align:center;color:#64748b;font-style:italic">Belum ada pemenang yang dapat ditampilkan.</td></tr><?php endif; ?></tbody></table></div><?php endforeach; ?><?php else: ?><div style="padding:18px;border:1px dashed #cbd5e1;border-radius:16px;color:#64748b;text-align:center;font-style:italic">Belum ada daftar juara yang dapat ditampilkan.</div><?php endif; ?></div><div class="footer-note">Daftar juara per kelas. Poin Akhir Embu mengikuti nilai sah babak penentu atau rata-rata (G1 + G2) / 2; tanda - berarti belum dapat diverifikasi. K3/T3 = 3 wasit aktif, K1/T1 = wasit 1; untuk Non-Pool dua game, K/T gabungan ditampilkan sebagai rata-rata kedua game. K3 sebelum denda. Anggota regu merupakan daftar terdaftar, bukan bukti presensi.</div></div></section>
<section class="page"><div class="page-content"><div class="section"><h2 class="section-title">Rekapitulasi Status Pertandingan Semua Kelas</h2><table><thead><tr><th style="width:52px">No</th><th>Nama Kategori Kelas</th><th style="width:120px">Jenis</th><th style="width:160px">Status Drawing</th><th style="width:110px">Jumlah Partai</th></tr></thead><tbody><?php if (!empty($rekap_kelas)): ?><?php $no=1; foreach($rekap_kelas as $rk): ?><tr><td style="text-align:center;font-weight:800"><?= $no++; ?></td><td style="font-weight:700;text-transform:uppercase"><?= htmlspecialchars((string)$rk['nama_kategori']) ?></td><td style="text-transform:uppercase"><?= htmlspecialchars((string)$rk['jenis_lomba']) ?></td><td style="text-align:center;font-weight:700"><?= htmlspecialchars((string)($rk['status_drawing'] ?? 'Belum Diundi')) ?></td><td style="text-align:center;font-weight:800"><?= (int)($rk['total_partai'] ?? 0) ?> Partai</td></tr><?php endforeach; ?><?php else: ?><tr><td colspan="5" style="text-align:center;color:#64748b;font-style:italic">Belum ada data rekap kelas.</td></tr><?php endif; ?></tbody></table></div><div class="footer-note">Dokumen dihasilkan otomatis oleh MassKenshi.</div></div></section>
</div>
</body>
</html>
<?php
    exit;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hasil & Rekap Pertandingan - Panitia Portal</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: { sans: ['Inter', 'sans-serif'] },
                    colors: { 
                        pagebg: '#0f172a', sidebarbg: '#1e293b', cardbg: '#1e293b', 
                        inputbg: '#0f172a', bordergray: '#334155', kempo_red: '#dc2626' 
                    }
                }
            }
        }
    </script>
    <style>
        .print-watermark-sementara { display: none; }
        @media print {
            body { background: white !important; color: black !important; }
            aside, header, button, .no-print { display: none !important; }
            main { padding: 0 !important; }
            .bg-cardbg, .bg-sidebarbg, .bg-inputbg { background: white !important; border-color: #cbd5e1 !important; color: black !important; box-shadow: none !important; }
            .text-white { color: black !important; }
            .text-gray-400, .text-gray-300 { color: #475569 !important; }
            table { border-collapse: collapse; width: 100%; }
            th, td { border: 1px solid #cbd5e1 !important; padding: 6px !important; }
            .print-watermark-sementara {
                display: flex !important;
                position: fixed !important;
                inset: 0 !important;
                align-items: center !important;
                justify-content: center !important;
                pointer-events: none !important;
                z-index: 999999 !important;
                overflow: hidden !important;
            }
            .print-watermark-sementara span {
                display: block !important;
                width: 90vw !important;
                text-align: center !important;
                white-space: nowrap !important;
                font-family: Arial, Helvetica, sans-serif !important;
                font-size: clamp(54pt, 13vw, 112pt) !important;
                line-height: 1 !important;
                font-weight: 900 !important;
                letter-spacing: 0.08em !important;
                color: rgba(185, 28, 28, 0.13) !important;
                border: 8px solid rgba(185, 28, 28, 0.10) !important;
                padding: 18px 34px !important;
                transform: rotate(-28deg) !important;
                transform-origin: center center !important;
                box-sizing: border-box !important;
            }
        }
    </style>
</head>
<body class="bg-pagebg font-sans text-gray-300 min-h-screen flex flex-col md:flex-row overflow-x-hidden">

    <?php if (!empty($catatan_status_laporan['sementara'])): ?>
    <div class="print-watermark-sementara" aria-hidden="true">
        <span>SEMENTARA</span>
    </div>
    <?php endif; ?>

    <!-- MOBILE HEADER NAVBAR -->
    <header class="md:hidden bg-cardbg border-b border-bordergray px-4 py-3 flex items-center justify-between sticky top-0 z-40">
        <div class="flex items-center gap-3">
            <button id="mobile-menu-btn" class="text-gray-300 hover:text-white focus:outline-none p-1.5 rounded-xl bg-pagebg border border-bordergray">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                </svg>
            </button>
            <span class="font-bold text-white text-sm tracking-wide">REKAP & MEDALI</span>
        </div>
        <div class="bg-red-950/40 text-red-400 border border-red-900/50 text-[10px] font-bold px-2.5 py-1 rounded-full">
            PANITIA
        </div>
    </header>

    <!-- SIDEBAR WRAPPER (Responsive Drawer) -->
    <div id="sidebar-container" class="fixed inset-y-0 left-0 z-50 transform -translate-x-full md:translate-x-0 transition-transform duration-300 ease-in-out md:static">
        <?php include 'sidebar.php'; ?>
    </div>

    <!-- BACKDROP OVERLAY -->
    <div id="sidebar-backdrop" class="fixed inset-0 bg-black/60 z-40 hidden md:hidden backdrop-blur-sm transition-opacity"></div>

    <main class="flex-1 p-4 sm:p-6 md:p-10 overflow-y-auto space-y-6 md:space-y-8 w-full max-w-full">
        <?php
        $syncErrors = [];
        if ($medal_sync_error !== '') $syncErrors[] = $medal_sync_error;
        if (!empty($catatan_partial_medal_sync['errors']) && is_array($catatan_partial_medal_sync['errors'])) {
            foreach ($catatan_partial_medal_sync['errors'] as $kid=>$reason) {
                $syncErrors[] = 'MEDALI PARTIAL kelas ' . $kid . ': ' . $reason;
            }
        }
        if (is_array($medal_sync_result)) {
            foreach (['randori','embu'] as $tipeSync) {
                $errs = $medal_sync_result[$tipeSync]['errors'] ?? [];
                if (is_array($errs)) {
                    foreach ($errs as $kid=>$reason) {
                        $syncErrors[] = strtoupper($tipeSync) . ' kelas ' . $kid . ': ' . $reason;
                    }
                }
            }
        }
        ?>
        <?php if (!empty($syncErrors)): ?>
        <div class="no-print rounded-xl border border-amber-800/70 bg-amber-950/25 px-4 py-3 text-[10px] sm:text-xs text-amber-200">
            <div class="font-black uppercase tracking-wide mb-1">⚠ Sinkronisasi medali membutuhkan perhatian</div>
            <div><?= htmlspecialchars(implode(' | ', array_slice($syncErrors, 0, 6))) ?></div>
        </div>
        <?php endif; ?>

        <?php if (is_array($catatan_trace_flash)): ?>
        <div class="no-print rounded-xl border <?= !empty($catatan_trace_flash['ok']) ? 'border-emerald-700/70 bg-emerald-950/25 text-emerald-200' : 'border-amber-700/70 bg-amber-950/25 text-amber-200' ?> px-4 py-3 text-[10px] sm:text-xs">
            <div class="font-black uppercase tracking-wide mb-1">
                <?= !empty($catatan_trace_flash['ok']) ? '✓ REFRESH / TRACE PEMENANG SELESAI' : '⚠ REFRESH / TRACE PEMENANG SELESAI DENGAN CATATAN' ?>
            </div>
            <div><?= htmlspecialchars((string)($catatan_trace_flash['message'] ?? 'Bagan final telah ditelusuri ulang dan data juara/medali diperbarui dari hasil resmi yang tersedia.')) ?></div>
            <div class="mt-1 opacity-70">Waktu trace: <?= htmlspecialchars((string)($catatan_trace_flash['ran_at'] ?? '-')) ?></div>
        </div>
        <?php endif; ?>

        <div class="flex flex-col lg:flex-row justify-between items-start lg:items-center border-b border-bordergray pb-4 gap-4">
            <div>
                <div class="flex flex-wrap items-center gap-2"><h1 class="text-xl sm:text-2xl font-extrabold text-white tracking-wide">Catatan & Rekap Pertandingan</h1><span class="text-[9px] font-black px-2 py-1 rounded-lg border border-emerald-700/60 bg-emerald-950/40 text-emerald-300">V74 PODIUM EMBU · NILAI SAH</span></div>
                <p class="text-xs text-gray-400 mt-1">Laporan rekapitulasi seluruh kelas pertandingan, klasemen medali kontingen, dan rekaman VAR.</p>
                <?php if (!empty($catatan_status_laporan['sementara'])): ?>
                <p class="no-print text-[10px] text-amber-300 mt-1 font-bold">
                    ⚠ Cetak laporan akan diberi watermark SEMENTARA karena <?= (int)$catatan_status_laporan['kelas_belum_selesai'] ?> dari <?= (int)$catatan_status_laporan['total_kelas'] ?> kelas belum memiliki hasil lengkap.
                </p>
                <?php else: ?>
                <p class="no-print text-[10px] text-emerald-300 mt-1 font-bold">✓ Semua kelas selesai. Cetak laporan berstatus FINAL tanpa watermark.</p>
                <?php endif; ?>
            </div>

            <div class="flex flex-wrap items-center gap-2 sm:gap-3 w-full lg:w-auto">
                <a href="catatan_pertandingan.php?best_atlet=1" class="no-print flex-1 sm:flex-none bg-amber-600 hover:bg-amber-500 active:scale-95 text-white text-xs font-bold py-2.5 px-4 rounded-xl transition shadow-lg flex items-center justify-center gap-2 whitespace-nowrap">🏆 Best Atlet</a>

                <form method="post" class="flex-1 sm:flex-none" onsubmit="return catatanStartTrace(this)">
                    <input type="hidden" name="action" value="refresh_trace_pemenang">
                    <input type="hidden" name="csrf" value="<?= htmlspecialchars($catatan_trace_csrf) ?>">
                    <button type="submit" data-trace-btn class="w-full bg-cyan-600 hover:bg-cyan-500 active:scale-95 text-white text-xs font-bold py-2.5 px-4 rounded-xl transition shadow-lg flex items-center justify-center gap-2 cursor-pointer whitespace-nowrap">
                        <span>🔄</span> Refresh / Trace Pemenang
                    </button>
                </form>

                <a href="<?= htmlspecialchars(basename($_SERVER['PHP_SELF'])) ?>?download_laporan_akhir=1" target="_blank" class="flex-1 sm:flex-none bg-emerald-600 hover:bg-emerald-700 active:scale-95 text-white text-xs font-bold py-2.5 px-4 rounded-xl transition shadow-lg flex items-center justify-center gap-2 cursor-pointer whitespace-nowrap">
                    <span>📝</span> Download Laporan Akhir (.DOC)
                </a>

                <button onclick="window.print()" class="flex-1 sm:flex-none bg-blue-600 hover:bg-blue-700 active:scale-95 text-white text-xs font-bold py-2.5 px-4 rounded-xl transition shadow-lg flex items-center justify-center gap-2 cursor-pointer">
                    <span>🖨️</span> Cetak Laporan
                </button>

            </div>
        </div>

        <!-- SEKSI 1: KLASEMEN PEROLEHAN MEDALI -->
        <div class="bg-cardbg border border-bordergray rounded-2xl p-4 sm:p-6 shadow-xl space-y-4">
            <h2 class="text-xs sm:text-sm font-black text-white uppercase tracking-wider flex items-center gap-2">
                <span>🥇</span> Klasemen Perolehan Medali Kontingen · PRESTASI / JUARA UMUM
            </h2>
            <p class="text-[10px] text-amber-300/90">Eksibisi dan Festival tidak dihitung dalam pemeringkatan Juara Umum.</p>
            <div class="overflow-x-auto w-full">
                <table class="w-full text-left text-xs sm:text-sm whitespace-nowrap">
                    <thead class="bg-[#121212] text-gray-400 uppercase text-[9px] sm:text-[10px]">
                        <tr>
                            <th class="p-3 w-12 text-center">No</th>
                            <th class="p-3 text-center w-16">Logo</th>
                            <th class="p-3">Nama Kontingen / Dojo</th>
                            <th class="p-3 text-center text-yellow-400 w-20">Emas</th>
                            <th class="p-3 text-center text-gray-300 w-20">Perak</th>
                            <th class="p-3 text-center text-amber-600 w-20">Perunggu</th>
                            <th class="p-3 text-center text-white w-20 font-bold">Total</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-bordergray/50">
                        <?php if (!empty($klasemen_medali)): ?>
                            <?php $no = 1; foreach ($klasemen_medali as $medali): 
                                $total = $medali['emas'] + $medali['perak'] + $medali['perunggu'];
                            ?>
                            <tr class="hover:bg-sidebarbg/50 transition">
                                <td class="p-3 text-center font-bold text-gray-500"><?= $no++; ?></td>
                                <td class="p-3 text-center">
                                    <?php if (!empty($medali['logo_kontingen']) && file_exists($medali['logo_kontingen'])): ?>
                                        <img src="<?= htmlspecialchars($medali['logo_kontingen']); ?>" alt="Logo" class="w-8 h-8 object-cover rounded-lg mx-auto border border-bordergray bg-inputbg shadow">
                                    <?php else: ?>
                                        <span class="text-[9px] text-gray-500 italic">-</span>
                                    <?php endif; ?>
                                </td>
                                <td class="p-3 font-semibold text-white uppercase"><?= htmlspecialchars($medali['nama_kontingen']); ?></td>
                                <td class="p-3 text-center font-black text-yellow-400 text-sm"><?= $medali['emas']; ?></td>
                                <td class="p-3 text-center font-black text-gray-300 text-sm"><?= $medali['perak']; ?></td>
                                <td class="p-3 text-center font-black text-amber-600 text-sm"><?= $medali['perunggu']; ?></td>
                                <td class="p-3 text-center font-black text-white text-sm"><?= $total; ?></td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="7" class="p-6 text-center text-gray-500 italic">Belum ada data perolehan medali yang tercatat.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                    <?php if (!empty($klasemen_medali)): ?>
                    <tfoot>
                        <tr class="bg-slate-950/80 border-t-2 border-slate-600">
                            <td colspan="3" class="p-3 text-right font-black text-white uppercase tracking-wider">TOTAL MEDALI</td>
                            <td class="p-3 text-center font-black text-yellow-400 text-base"><?= $total_emas; ?></td>
                            <td class="p-3 text-center font-black text-gray-300 text-base"><?= $total_perak; ?></td>
                            <td class="p-3 text-center font-black text-amber-600 text-base"><?= $total_perunggu; ?></td>
                            <td class="p-3 text-center font-black text-white text-base"><?= $total_seluruh_medali; ?></td>
                        </tr>
                    </tfoot>
                    <?php endif; ?>
                </table>
            </div>
        </div>


        <!-- SEKSI 2: DAFTAR JUARA PER KELAS / MC -->
        <div class="bg-cardbg border border-bordergray rounded-2xl p-4 sm:p-6 shadow-xl space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    <h2 class="text-xs sm:text-sm font-black text-white uppercase tracking-wider flex items-center gap-2">
                        <span>🏆</span> Daftar Juara Per Kelas / MC
                    </h2>
                    <p class="text-[10px] sm:text-xs text-gray-400 mt-1">Ringkasan pemenang untuk pengumuman MC. PRESTASI, EKSIBISI, dan FESTIVAL tetap ditampilkan; EKSIBISI/FESTIVAL tidak masuk Juara Umum.</p>
                    <?php if (!empty($juara_per_kelas)): ?>
                    <p class="text-[9px] sm:text-[10px] text-cyan-300/80 mt-1">Sumber tampilan MC: peringkat yang benar-benar sudah terverifikasi dibaca dari hasil authoritative; FINAL yang tidak jelas tidak pernah ditebak dari game terakhir.</p>
                    <?php endif; ?>
                </div>
                <a href="catatan_pertandingan.php?audit_randori=1" class="no-print inline-flex items-center justify-center gap-2 bg-cyan-800 hover:bg-cyan-700 text-white text-xs font-bold py-2.5 px-4 rounded-xl">Audit Semua Randori</a>
                <a href="download_juara_mc.php" class="no-print inline-flex items-center justify-center gap-2 bg-emerald-600 hover:bg-emerald-700 active:scale-95 text-white text-xs font-bold py-2.5 px-4 rounded-xl transition shadow-lg whitespace-nowrap">
                    <span>🎙️</span> Download Daftar Juara MC
                </a>
            </div>

            <?php if (!empty($juara_per_kelas)): ?>
                <div class="grid grid-cols-1 xl:grid-cols-2 gap-4">
                    <?php foreach ($juara_per_kelas as $kelasJuara): ?>
                        <div class="rounded-xl border border-bordergray overflow-hidden bg-pagebg/40">
                            <div class="px-4 py-3 bg-sidebarbg border-b border-bordergray flex flex-wrap items-center justify-between gap-2">
                                <div class="font-extrabold text-white text-xs sm:text-sm uppercase"><?= htmlspecialchars($kelasJuara['nama_kategori']); ?></div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="px-2 py-1 rounded-lg text-[9px] font-bold <?= strtolower($kelasJuara['jenis_lomba']) === 'randori' ? 'bg-blue-900/40 text-blue-300 border border-blue-700/50' : 'bg-purple-900/40 text-purple-300 border border-purple-700/50'; ?>">
                                        <?= htmlspecialchars(strtoupper($kelasJuara['jenis_lomba'])); ?>
                                    </span>
                                    <?php $statusKelasMc=(string)($kelasJuara['status_kelas'] ?? 'PRESTASI'); ?>
                                    <span class="px-2 py-1 rounded-lg text-[9px] font-black <?= $statusKelasMc === 'PRESTASI' ? 'bg-emerald-950/60 text-emerald-300 border border-emerald-700/60' : ($statusKelasMc === 'FESTIVAL' ? 'bg-purple-950/60 text-purple-300 border border-purple-700/60' : 'bg-amber-950/60 text-amber-300 border border-amber-700/60') ?>">
                                        <?= htmlspecialchars((string)($kelasJuara['status_label'] ?? $statusKelasMc)); ?>
                                    </span>
                                    <?php if (($kelasJuara['sumber'] ?? '') === 'bagan_resmi' && empty($kelasJuara['lengkap'])): ?>
                                        <span class="px-2 py-1 rounded-lg text-[9px] font-black bg-amber-950/60 text-amber-300 border border-amber-700/60"><?= !empty($kelasJuara['partial_randori_v83']) ? 'HASIL PARSIAL · PERUNGGU TERVERIFIKASI' : (!empty($kelasJuara['pending_v74']) ? 'PERLU VERIFIKASI' : (!empty($kelasJuara['dua_kali_pending_v72']) ? 'GAME 1 + GAME 2 · PERLU VERIFIKASI' : 'SEMENTARA · FINAL BELUM SELESAI')) ?></span>
                                    <?php elseif (($kelasJuara['sumber'] ?? '') === 'bagan_resmi'): ?>
                                        <span class="px-2 py-1 rounded-lg text-[9px] font-black bg-emerald-950/60 text-emerald-300 border border-emerald-700/60">HASIL LENGKAP</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <?php if (!empty($kelasJuara['catatan'])): ?>
                                <div class="px-4 py-2 text-[9px] sm:text-[10px] <?= empty($kelasJuara['lengkap']) ? 'text-amber-300 bg-amber-950/20' : 'text-emerald-300 bg-emerald-950/20' ?> border-b border-bordergray">
                                    <?= htmlspecialchars((string)$kelasJuara['catatan']) ?>
                                </div>
                            <?php endif; ?>
                            <?php $hasScoresV73=catatanV73HasScores($kelasJuara); $hasGamesV79=catatanV79HasGames($kelasJuara); ?>
                            <?php if($hasScoresV73): ?><div class="px-4 py-2 text-[10px] text-slate-400"><?= !empty($kelasJuara['final_v74']) ? 'Nilai Final saja · K3 sebelum denda' : 'Poin Akhir = (Game 1 + Game 2) / 2 · Rincian tiap game berasal dari nilai sah. Kolom K/T gabungan = (Game 1 + Game 2) / 2; K3 sebelum denda' ?>. Tanda - berarti rincian tidak tersedia.</div><?php endif; ?>
                            <div class="overflow-x-auto">
                                <table class="w-full text-xs <?= $hasGamesV79 ? 'min-w-[1120px]' : ($hasScoresV73 ? 'min-w-[860px]' : '') ?>">
                                    <thead class="text-gray-500 uppercase text-[9px] bg-[#121212]">
                                        <tr>
                                            <th class="p-2.5 text-left w-32">Peringkat</th>
                                            <th class="p-2.5 text-left">Nama Atlet / Tim</th>
                                            <th class="p-2.5 text-left">Kontingen</th>
                                            <?php if($hasGamesV79): ?><th class="p-2.5 text-center text-emerald-300 whitespace-nowrap">Nilai Game 1</th><th class="p-2.5 text-center text-emerald-300 whitespace-nowrap">Nilai Game 2</th><?php endif; ?>
                                            <?php if($hasScoresV73): foreach(catatanV73ScoreFields() as $fieldV73=>$labelV73): ?>
                                            <th class="p-2.5 text-center whitespace-nowrap <?= $fieldV73==='score'?'text-amber-300':'text-cyan-300' ?>"><?= htmlspecialchars($fieldV73==='score'?'Poin Akhir':$labelV73) ?></th>
                                            <?php endforeach; elseif(catatanV77IsEmbu($kelasJuara)): ?><th class="p-2.5 text-right text-amber-300">Poin Akhir</th><?php endif; ?>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-bordergray/50">
                                        <?php if (empty($kelasJuara['pemenang'])): ?>
                                            <tr>
                                                <td colspan="<?= ($hasScoresV73 ? 8 : (catatanV77IsEmbu($kelasJuara)?4:3))+($hasGamesV79?2:0) ?>" class="p-4 text-center text-amber-300 font-bold">
                                                    <?= !empty($kelasJuara['pool_final_gate'])
                                                        ? 'BELUM ADA JUARA · MENUNGGU BABAK FINAL SELESAI'
                                                        : 'Belum ada pemenang yang dapat ditampilkan.' ?>
                                                </td>
                                            </tr>
                                        <?php else: ?>
                                            <?php foreach ($kelasJuara['pemenang'] as $p): ?>
                                                <tr>
                                                    <td class="p-2.5 font-black <?= $p['medali'] === 'Emas' ? 'text-yellow-400' : ($p['medali'] === 'Perak' ? 'text-gray-300' : 'text-amber-500'); ?>">
                                                        <?= htmlspecialchars($p['label']); ?>
                                                    </td>
                                                    <td class="p-2.5 font-bold text-white uppercase"><?= htmlspecialchars($p['nama']); ?><?= catatanV77MembersHtml($kelasJuara,$p) ?></td>
                                                    <td class="p-2.5 text-gray-300 uppercase"><?= htmlspecialchars($p['kontingen']); ?></td>
                                                    <?php if($hasGamesV79): foreach([1,2] as $gV79): ?><td class="p-2.5 text-center tabular-nums text-emerald-200"><?=catatanV79GameHtml($p,$gV79,true)?></td><?php endforeach; endif; ?>
                                                    <?php if($hasScoresV73): foreach(catatanV73ScoreFields() as $fieldV73=>$labelV73): ?>
                                                    <td class="p-2.5 text-center whitespace-nowrap tabular-nums font-bold <?= $fieldV73==='score'?'text-amber-300':'text-cyan-300' ?>"><?= htmlspecialchars(($fieldV73==='score'?catatanV77ScoreText($p):catatanV73ScoreText($p,$fieldV73))) ?></td>
                                                    <?php endforeach; elseif(catatanV77IsEmbu($kelasJuara)): ?><td class="p-2.5 text-right font-bold text-amber-300"><?= htmlspecialchars(catatanV77ScoreText($p)) ?></td><?php endif; ?>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="p-6 rounded-xl border border-dashed border-bordergray text-center text-xs text-gray-500 italic">
                    Belum ada peringkat yang sudah pasti dari hasil bagan untuk ditampilkan sebagai daftar juara.
                </div>
            <?php endif; ?>
        </div>

                <!-- SEKSI 3: REKAPITULASI PERTANDINGAN SEMUA KELAS -->
        <div class="bg-cardbg border border-bordergray rounded-2xl p-4 sm:p-6 shadow-xl space-y-4">
            <h2 class="text-xs sm:text-sm font-black text-white uppercase tracking-wider flex items-center gap-2">
                <span>📋</span> Rekapitulasi Status Pertandingan Semua Kelas
            </h2>
            <div class="overflow-x-auto w-full">
                <table class="w-full text-left text-xs sm:text-sm whitespace-nowrap">
                    <thead class="bg-[#121212] text-gray-400 uppercase text-[9px] sm:text-[10px]">
                        <tr>
                            <th class="p-3 w-12 text-center">No</th>
                            <th class="p-3">Nama Kategori Kelas</th>
                            <th class="p-3 w-28">Jenis Lomba</th>
                            <th class="p-3 text-center w-32">Status Drawing</th>
                            <th class="p-3 text-center w-28">Jumlah Partai</th>
                            <th class="p-3 text-center w-32">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-bordergray/50">
                        <?php if (!empty($rekap_kelas)): ?>
                            <?php $no = 1; foreach ($rekap_kelas as $rk): ?>
                            <tr class="hover:bg-sidebarbg/50 transition">
                                <td class="p-3 text-center font-bold text-gray-500"><?= $no++; ?></td>
                                <td class="p-3 font-semibold text-white uppercase"><?= htmlspecialchars($rk['nama_kategori']); ?></td>
                                <td class="p-3">
                                    <span class="px-2 py-0.5 rounded-md text-[9px] sm:text-[10px] font-bold <?= (strtolower($rk['jenis_lomba']) == 'randori') ? 'bg-blue-900/40 text-blue-400 border border-blue-600/50' : 'bg-purple-900/40 text-purple-400 border border-purple-600/50'; ?>">
                                        <?= strtoupper($rk['jenis_lomba']); ?>
                                    </span>
                                </td>
                                <td class="p-3 text-center font-bold">
                                    <span class="px-2.5 py-1 rounded-xl text-[9px] sm:text-[10px] <?= ($rk['status_drawing'] == 'Sudah Diundi') ? 'bg-green-950 text-green-400 border border-green-800' : 'bg-amber-950 text-amber-400 border border-amber-800'; ?>">
                                        <?= $rk['status_drawing'] ?? 'Belum Diundi'; ?>
                                    </span>
                                </td>
                                <td class="p-3 text-center font-bold text-white"><?= $rk['total_partai']; ?> Partai</td>
                                <td class="p-3 text-center flex items-center justify-center gap-2">
    <!-- Tombol Lihat Bagan (Bawaan) -->
    <a href="drawing_bagan.php?kelas_id=<?= $rk['kelas_id']; ?>" class="bg-gray-800 hover:bg-gray-700 active:scale-95 text-gray-300 font-bold px-3 py-1.5 rounded-xl transition inline-block text-[10px] sm:text-[11px] uppercase tracking-wider">
        Lihat Bagan
    </a>
    
    <!-- Tombol Baru: Lihat VAR per Kelas -->
    <a href="galeri_var_kelas.php?kelas_id=<?= $rk['kelas_id']; ?>" class="bg-indigo-600 hover:bg-indigo-500 active:scale-95 text-white font-bold px-3 py-1.5 rounded-xl transition inline-block text-[10px] sm:text-[11px] uppercase tracking-wider shadow">
        📹 LIHAT VAR
    </a>
</td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="6" class="p-6 text-center text-gray-500 italic">Belum ada data master kelas.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

    </main>

    <script>
        function catatanStartTrace(form) {
            const btn = form ? form.querySelector('[data-trace-btn]') : null;
            if (btn) {
                btn.disabled = true;
                btn.classList.add('opacity-70', 'cursor-wait');
                btn.innerHTML = '<span>⏳</span> Menelusuri Bagan...';
            }
            return true;
        }

        // Script Mobile Drawer Toggle
        const menuBtn = document.getElementById('mobile-menu-btn');
        const sidebarContainer = document.getElementById('sidebar-container');
        const backdrop = document.getElementById('sidebar-backdrop');
        function toggleSidebar() {
            sidebarContainer.classList.toggle('-translate-x-full');
            backdrop.classList.toggle('hidden');
        }
        if(menuBtn) menuBtn.addEventListener('click', toggleSidebar);
        if(backdrop) backdrop.addEventListener('click', toggleSidebar);
    </script>
</body>
</html>