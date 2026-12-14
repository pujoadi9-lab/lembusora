<?php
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
session_start();
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/proses_pemenang.php';
require_once __DIR__ . '/klasifikasi_medali_v70.php';

// Validasi akses Admin/Panitia
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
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
if (empty($_SESSION['catatan_trace_csrf'])) {
    try {
        $_SESSION['catatan_trace_csrf'] = bin2hex(random_bytes(24));
    } catch (\Throwable $e) {
        $_SESSION['catatan_trace_csrf'] = hash('sha256', session_id() . microtime(true));
    }
}
$catatan_trace_csrf = (string)$_SESSION['catatan_trace_csrf'];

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
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'refresh_trace_pemenang') {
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
if (!empty($_SESSION['catatan_trace_flash']) && is_array($_SESSION['catatan_trace_flash'])) {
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
if (!function_exists('catatanV68TieMetrics')) {
    function catatanV68TieMetrics($detailJson): array {
        $fallback=['active_t'=>0.0,'chief_k'=>0.0,'chief_t'=>0.0];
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

        $activeT=0.0;
        foreach($active as $r) $activeT+=(float)$r['t'];

        $chief=null;
        foreach($rows as $r){
            if((int)$r['pos']===1){$chief=$r;break;}
        }
        return [
            'active_t'=>$activeT,
            'chief_k'=>$chief?(float)$chief['k']:0.0,
            'chief_t'=>$chief?(float)$chief['t']:0.0,
        ];
    }
}
if (!function_exists('catatanV68EmbuDuaKaliRanking')) {
    function catatanV68EmbuDuaKaliRanking(PDO $pdo, int $kelasId): ?array {
        if($kelasId<=0) return null;

        // Authoritative: Drawing sendiri menganggap GAME_1 + GAME_2 sebagai dua_kali.
        try{
            $q=$pdo->prepare("
                SELECT
                    SUM(CASE WHEN UPPER(TRIM(COALESCE(babak,'')))='GAME_1' THEN 1 ELSE 0 END) g1,
                    SUM(CASE WHEN UPPER(TRIM(COALESCE(babak,'')))='GAME_2' THEN 1 ELSE 0 END) g2
                FROM hasil_drawing
                WHERE kelas_id=?
            ");
            $q->execute([$kelasId]);
            $d=$q->fetch(PDO::FETCH_ASSOC)?:[];
            if((int)($d['g1']??0)<=0 || (int)($d['g2']??0)<=0) return null;
        }catch(Throwable $e){
            return null;
        }

        try{
            $q=$pdo->prepare("
                SELECT
                    rd.id, rd.urutan, rd.keterangan_partai,
                    rd.atlet_merah, rd.atlet_putih,
                    rd.kontingen_merah, rd.kontingen_putih,
                    COALESCE(rd.stage_key_v106,'') stage_key_v106,
                    ped.total_nilai, ped.detail_juri
                FROM rundown_detail rd
                LEFT JOIN penilaian_embu_disahkan ped
                  ON ped.id=(
                    SELECT p2.id
                    FROM penilaian_embu_disahkan p2
                    WHERE p2.peserta_id=rd.id
                      AND p2.kelas_id=?
                    ORDER BY
                      CASE WHEN LOWER(TRIM(COALESCE(p2.sudut,'')))='merah' THEN 0 ELSE 1 END,
                      p2.id DESC
                    LIMIT 1
                  )
                WHERE rd.master_kelas_id=?
                ORDER BY COALESCE(rd.hari,1),rd.urutan,rd.id
            ");
            $q->execute([$kelasId,$kelasId]);
            $rows=$q->fetchAll(PDO::FETCH_ASSOC)?:[];
        }catch(Throwable $e){
            // Histori sebelum stage_key_v106.
            try{
                $q=$pdo->prepare("
                    SELECT
                        rd.id, rd.urutan, rd.keterangan_partai,
                        rd.atlet_merah, rd.atlet_putih,
                        rd.kontingen_merah, rd.kontingen_putih,
                        '' stage_key_v106,
                        ped.total_nilai, ped.detail_juri
                    FROM rundown_detail rd
                    LEFT JOIN penilaian_embu_disahkan ped
                      ON ped.id=(
                        SELECT p2.id
                        FROM penilaian_embu_disahkan p2
                        WHERE p2.peserta_id=rd.id
                          AND p2.kelas_id=?
                        ORDER BY
                          CASE WHEN LOWER(TRIM(COALESCE(p2.sudut,'')))='merah' THEN 0 ELSE 1 END,
                          p2.id DESC
                        LIMIT 1
                      )
                    WHERE rd.master_kelas_id=?
                    ORDER BY rd.urutan,rd.id
                ");
                $q->execute([$kelasId,$kelasId]);
                $rows=$q->fetchAll(PDO::FETCH_ASSOC)?:[];
            }catch(Throwable $e2){
                return ['is_dua_kali'=>true,'complete'=>false,'reason'=>'rundown_tidak_terbaca','ranking'=>[]];
            }
        }

        $games=[1=>[],2=>[]];
        foreach($rows as $r){
            $blob=strtoupper(trim((string)($r['stage_key_v106']??'').' '.(string)($r['keterangan_partai']??'')));
            $game=0;
            if(preg_match('/\bGAME[_\s-]*1\b/',$blob)) $game=1;
            elseif(preg_match('/\bGAME[_\s-]*2\b/',$blob)) $game=2;
            if(!$game) continue;

            $nama=trim((string)($r['atlet_merah']??''));
            $kont=trim((string)($r['kontingen_merah']??''));
            if($nama==='' || $nama==='-' || stripos($nama,'BYE')!==false){
                $nama=trim((string)($r['atlet_putih']??''));
                $kont=trim((string)($r['kontingen_putih']??$kont));
            }

            if(preg_match('/^(.*?)\s*\(([^()]+)\)\s*$/u',$nama,$m)){
                $namaB=trim((string)$m[1]);
                $kontB=trim((string)$m[2]);
                if($namaB!=='') $nama=$namaB;
                if(($kont===''||$kont==='-')&&$kontB!=='') $kont=$kontB;
            }

            if($nama==='' || $nama==='-') continue;
            if(preg_match('/^(?:PASANGAN|PESERTA|ATLET|REGU|TEAM)\s*#\s*\d+$/i',$nama)) continue;

            $key=catatanV68Norm($nama).'|'.catatanV68Norm($kont);
            if(!array_key_exists('total_nilai',$r) || $r['total_nilai']===null || $r['total_nilai']===''){
                $games[$game][$key]=[
                    'missing'=>true,'name'=>$nama,'kontingen'=>$kont,'urutan'=>(int)($r['urutan']??0)
                ];
                continue;
            }

            $tie=catatanV68TieMetrics($r['detail_juri']??'');
            $games[$game][$key]=[
                'missing'=>false,
                'name'=>$nama,
                'kontingen'=>$kont,
                'urutan'=>(int)($r['urutan']??0),
                'score'=>(float)$r['total_nilai'],
                'active_t'=>(float)$tie['active_t'],
                'chief_k'=>(float)$tie['chief_k'],
                'chief_t'=>(float)$tie['chief_t'],
            ];
        }

        if(!$games[1] || !$games[2]){
            return ['is_dua_kali'=>true,'complete'=>false,'reason'=>'game_1_atau_game_2_tidak_terbaca','ranking'=>[]];
        }

        $ranking=[];
        foreach($games[2] as $key=>$g2){
            if(!isset($games[1][$key])){
                return ['is_dua_kali'=>true,'complete'=>false,'reason'=>'pasangan_game_1_game_2_tidak_cocok','ranking'=>[]];
            }
            $g1=$games[1][$key];
            if(!empty($g1['missing']) || !empty($g2['missing'])){
                return ['is_dua_kali'=>true,'complete'=>false,'reason'=>'masih_ada_nilai_belum_disahkan','ranking'=>[]];
            }
            $ranking[]=[
                'name'=>$g2['name'] ?: $g1['name'],
                'kontingen'=>$g2['kontingen'] ?: $g1['kontingen'],
                'urutan_tampil'=>(int)($g1['urutan']??0),
                'game1'=>(float)$g1['score'],
                'game2'=>(float)$g2['score'],
                'score'=>(float)$g1['score']+(float)$g2['score'],
                'active_t'=>(float)$g1['active_t']+(float)$g2['active_t'],
                'chief_k'=>(float)$g1['chief_k']+(float)$g2['chief_k'],
                'chief_t'=>(float)$g1['chief_t']+(float)$g2['chief_t'],
            ];
        }

        if(count($ranking)!==count($games[1]) || !$ranking){
            return ['is_dua_kali'=>true,'complete'=>false,'reason'=>'jumlah_peserta_game_1_game_2_tidak_sama','ranking'=>[]];
        }

        usort($ranking,static function($a,$b){
            $eps=0.0001;
            foreach(['score','active_t','chief_k','chief_t'] as $k){
                $av=(float)($a[$k]??0);$bv=(float)($b[$k]??0);
                if(abs($av-$bv)>$eps) return $av>$bv?-1:1;
            }
            return (int)($a['urutan_tampil']??0) <=> (int)($b['urutan_tampil']??0);
        });

        // Bila batas podium masih imbang sampai seluruh tie-break numerik,
        // jangan umumkan podium palsu; Wasit Utama harus memutuskan.
        $sameNumeric=static function($a,$b):bool{
            $eps=0.0001;
            foreach(['score','active_t','chief_k','chief_t'] as $k)
                if(abs((float)($a[$k]??0)-(float)($b[$k]??0))>$eps) return false;
            return true;
        };
        for($i=0;$i<min(3,count($ranking)-1);$i++){
            if($sameNumeric($ranking[$i],$ranking[$i+1])){
                return ['is_dua_kali'=>true,'complete'=>false,'reason'=>'imbang_perlu_keputusan_wasit_utama','ranking'=>$ranking];
            }
        }

        return ['is_dua_kali'=>true,'complete'=>true,'reason'=>'game_1_game_2_selesai','ranking'=>$ranking];
    }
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
                // V58: bedakan Single vs Double dari sistem efektif yang sudah dikunci.
                $sysInfo = function_exists('pmEffectiveSystemV58')
                    ? pmEffectiveSystemV58($pdo, $kid)
                    : ['is_double'=>false, 'source'=>'UNKNOWN'];
                $isDoubleRandori = !empty($sysInfo['is_double']);

                $pair = [];
                $rowByGame = [];
                try {
                    $stR = $pdo->prepare("SELECT id,keterangan_partai,atlet_merah,atlet_putih,kontingen_merah,kontingen_putih FROM rundown_detail WHERE master_kelas_id=? ORDER BY urutan,id");
                    $stR->execute([$kid]);
                    foreach ($stR->fetchAll(PDO::FETCH_ASSOC) as $r) {
                        $g = function_exists('pmGameId') ? pmGameId((string)($r['keterangan_partai'] ?? '')) : (preg_match('/\bG-?\s*(\d+)\b/i',(string)($r['keterangan_partai'] ?? ''),$mm)?(int)$mm[1]:0);
                        if ($g > 0 && !isset($pair[$g])) {
                            $namaMerahV63 = trim((string)($r['atlet_merah'] ?? ''));
                            $namaPutihV63 = trim((string)($r['atlet_putih'] ?? ''));
                            $kontMerahV63 = $resolveKontingenV63(
                                $namaMerahV63,
                                trim((string)($r['kontingen_merah'] ?? ''))
                            );
                            $kontPutihV63 = $resolveKontingenV63(
                                $namaPutihV63,
                                trim((string)($r['kontingen_putih'] ?? ''))
                            );

                            $pair[$g] = [
                                'r'=>$namaMerahV63,
                                'rk'=>$kontMerahV63,
                                'b'=>$namaPutihV63,
                                'bk'=>$kontPutihV63,
                            ];
                            $rowByGame[$g] = $r;
                        }
                    }
                } catch (Throwable $e) {}

                $scores = [];
                try {
                    $stS = $pdo->prepare("SELECT match_id,skor_merah,skor_putih FROM log_skor_bagan WHERE kelas_id=?");
                    $stS->execute([$kid]);
                    foreach ($stS->fetchAll(PDO::FETCH_ASSOC) as $r) {
                        $g = function_exists('pmGameId') ? pmGameId((string)($r['match_id'] ?? '')) : 0;
                        if ($g > 0) $scores[$g] = ['r'=>(float)($r['skor_merah'] ?? 0),'b'=>(float)($r['skor_putih'] ?? 0)];
                    }
                } catch (Throwable $e) {}

                $official = function_exists('pmRandoriOfficialOutcomeMap') ? pmRandoriOfficialOutcomeMap($pdo,$kid) : [];
                $dqMap = function_exists('pmRandoriDqMap') ? pmRandoriDqMap($pdo,$kid) : [];

                $randoriOutcome = static function(int $g) use (&$pair,&$scores,&$official,&$dqMap): array {
                    $p = $pair[$g] ?? null;
                    if (!$p) return ['valid'=>false];
                    $r=$p['r']; $b=$p['b'];
                    $isPlaceholder = static fn($v) => (bool)preg_match('/^(?:Pemenang|Kalah)\s+G-?\s*\d+$/i',trim((string)$v));
                    $isBye = static fn($v) => trim((string)$v)==='' || trim((string)$v)==='-' || stripos((string)$v,'BYE')!==false;
                    if ($isPlaceholder($r) || $isPlaceholder($b)) return ['valid'=>false];
                    if (!$isBye($r) && $isBye($b)) return ['valid'=>true,'w'=>$r,'wk'=>$p['rk'],'l'=>'BYE','lk'=>'','winner_side'=>'merah'];
                    if ($isBye($r) && !$isBye($b)) return ['valid'=>true,'w'=>$b,'wk'=>$p['bk'],'l'=>'BYE','lk'=>'','winner_side'=>'putih'];

                    $side = '';
                    if (isset($official[$g]['winner'])) $side = strtolower(trim((string)$official[$g]['winner']));
                    if (!in_array($side,['merah','putih'],true) && isset($dqMap[$g]['winner'])) {
                        $side = strtolower(trim((string)$dqMap[$g]['winner']));
                    }
                    if (!in_array($side,['merah','putih'],true)) {
                        $s=$scores[$g]??null;
                        if (!$s || (float)$s['r']===(float)$s['b']) return ['valid'=>false];
                        $side=((float)$s['r']>(float)$s['b'])?'merah':'putih';
                    }
                    return $side==='merah'
                        ? ['valid'=>true,'w'=>$r,'wk'=>$p['rk'],'l'=>$b,'lk'=>$p['bk'],'winner_side'=>'merah']
                        : ['valid'=>true,'w'=>$b,'wk'=>$p['bk'],'l'=>$r,'lk'=>$p['rk'],'winner_side'=>'putih'];
                };

                if ($isDoubleRandori) {
                    // DOUBLE ELIMINATION Pro-8: G12/G13 = Juara 3; G14/G15 = final/reset final.
                    $g12=$randoriOutcome(12); $g13=$randoriOutcome(13); $g14=$randoriOutcome(14); $g15=$randoriOutcome(15);

                    $juara3Bersama = function_exists('pmJuara3Bersama') ? pmJuara3Bersama($pdo,$kid) : true;
                    if (!empty($g13['valid']) && $isUsableName($g13['l'] ?? '')) {
                        $rows[]=$medalRow('Perunggu',(string)$g13['l'],(string)($g13['lk']??''),true);
                    }
                    if ($juara3Bersama && !empty($g12['valid']) && $isUsableName($g12['l'] ?? '')) {
                        $rows[]=$medalRow('Perunggu',(string)$g12['l'],(string)($g12['lk']??''),true);
                    }

                    $final=null;
                    if (!empty($g14['valid'])) {
                        if (($g14['winner_side'] ?? '') === 'merah') $final=$g14;
                        elseif (!empty($g15['valid'])) $final=$g15;
                    }
                    if ($final && $isUsableName($final['w'] ?? '') && $isUsableName($final['l'] ?? '')) {
                        array_unshift($rows,$medalRow('Perak',(string)$final['l'],(string)($final['lk']??''),true));
                        array_unshift($rows,$medalRow('Emas',(string)$final['w'],(string)($final['wk']??''),true));
                    }

                    $bronzeTarget = $juara3Bersama ? 2 : 1;
                    $bronzeCount = count(array_filter($rows,static fn($r)=>($r['medali']??'')==='Perunggu'));
                    $complete = ($final !== null && $bronzeCount >= $bronzeTarget);
                    $sourceNote = $complete
                        ? 'Hasil Double Elimination lengkap'
                        : ($bronzeCount > 0 ? 'Juara 3 sudah pasti; final masih berjalan' : 'Double Elimination belum menghasilkan peringkat pasti');
                } else {
                    // V62 — RANDORI SINGLE ELIMINATION MENGACU PADA BAGAN RESMI.
                    // Drawing memberi nomor G-x berurutan per ronde. Untuk bagan power-of-two:
                    // FINAL = G-(baganSize - 1)
                    // SEMIFINAL = dua game tepat sebelumnya:
                    // G-(baganSize - 3) dan G-(baganSize - 2)
                    //
                    // Contoh bagan 8 peserta:
                    // G1-G4 Round 1, G5-G6 Semifinal, G7 Final.
                    //
                    // Jumlah peserta/bagan dibaca dari hasil_drawing GUGUR, bukan label rundown.
                    $final = null;
                    $semis = [];
                    $semiGameIdsV62 = [];
                    $finalGameIdV62 = 0;
                    $baganSizeV62 = 0;
                    $drawingParticipantCountV62 = 0;

                    try {
                        $stBaganV62 = $pdo->prepare("
                            SELECT COUNT(*) 
                            FROM hasil_drawing
                            WHERE kelas_id=?
                              AND UPPER(TRIM(COALESCE(babak,'')))='GUGUR'
                        ");
                        $stBaganV62->execute([$kid]);
                        $drawingParticipantCountV62 = (int)$stBaganV62->fetchColumn();
                    } catch (Throwable $e) {
                        $drawingParticipantCountV62 = 0;
                    }

                    // Fallback aman bila histori lama tidak menyimpan babak='GUGUR':
                    // gunakan jumlah peserta nyata dari ronde pertama bagan/rundown.
                    if ($drawingParticipantCountV62 <= 0) {
                        $candidateNamesV62 = [];
                        foreach ($rowByGame as $gV62 => $rV62) {
                            foreach (['atlet_merah','atlet_putih'] as $fieldV62) {
                                $nmV62 = trim((string)($rV62[$fieldV62] ?? ''));
                                if ($nmV62 === '' || $nmV62 === '-' || stripos($nmV62,'BYE') !== false) continue;
                                if (preg_match('/^(?:Pemenang|Kalah)\s+G-?\s*\d+$/i',$nmV62)) continue;
                                $candidateNamesV62[catatanNormName($nmV62)] = true;
                            }
                        }
                        $drawingParticipantCountV62 = count($candidateNamesV62);
                    }

                    if ($drawingParticipantCountV62 >= 2) {
                        $baganSizeV62 = 1;
                        while ($baganSizeV62 < $drawingParticipantCountV62) $baganSizeV62 *= 2;

                        $finalGameIdV62 = $baganSizeV62 - 1;
                        if ($baganSizeV62 >= 4) {
                            $semiGameIdsV62 = [$baganSizeV62 - 3, $baganSizeV62 - 2];
                        }
                    }

                    // FINAL authoritative mengikuti nomor game hasil struktur bagan.
                    if ($finalGameIdV62 > 0 && isset($rowByGame[$finalGameIdV62])) {
                        $oFinalV62 = $randoriOutcome($finalGameIdV62);
                        if (!empty($oFinalV62['valid'])) $final = $oFinalV62;
                    }

                    // Dua semifinal authoritative dari BAGAN, bukan teks keterangan_partai.
                    foreach ($semiGameIdsV62 as $semiGameV62) {
                        if (!isset($rowByGame[$semiGameV62])) continue;
                        $oSemiV62 = $randoriOutcome((int)$semiGameV62);
                        if (!empty($oSemiV62['valid'])) {
                            $oSemiV62['_game_id'] = (int)$semiGameV62;
                            $semis[] = $oSemiV62;
                        }
                    }

                    // Fail-safe histori lama: FINAL boleh dicari dari label hanya bila struktur
                    // hasil_drawing tidak dapat dihitung. Semifinal TIDAK ditebak dari game terakhir.
                    if ($finalGameIdV62 <= 0) {
                        foreach ($rowByGame as $gV62=>$rV62) {
                            $ketV62 = strtoupper((string)($rV62['keterangan_partai'] ?? ''));
                            if (strpos($ketV62,'FINAL') !== false && strpos($ketV62,'SEMIFINAL') === false && strpos($ketV62,'SEMI FINAL') === false) {
                                $oV62 = $randoriOutcome((int)$gV62);
                                if (!empty($oV62['valid'])) {
                                    $final = $oV62;
                                    break;
                                }
                            }
                        }
                    }

                    if ($final && $isUsableName($final['w'] ?? '') && $isUsableName($final['l'] ?? '')) {
                        $rows[]=$medalRow('Emas',(string)$final['w'],(string)($final['wk']??''),true);
                        $rows[]=$medalRow('Perak',(string)$final['l'],(string)($final['lk']??''),true);
                    }

                    // JUARA 3 BERSAMA: loser dari masing-masing semifinal pada BAGAN.
                    foreach (array_slice($semis,0,2) as $semiV62) {
                        if ($isUsableName($semiV62['l'] ?? '')) {
                            $bronzeV62 = $medalRow(
                                'Perunggu',
                                (string)$semiV62['l'],
                                (string)($semiV62['lk'] ?? ''),
                                true
                            );
                            $bronzeV62['label'] = 'Juara 3 Bersama';
                            $bronzeV62['source_game'] = 'G-' . (int)($semiV62['_game_id'] ?? 0);
                            $rows[] = $bronzeV62;
                        }
                    }

                    $bronzeCount = count(array_filter(
                        $rows,
                        static fn($r)=>($r['medali']??'')==='Perunggu'
                    ));

                    // Untuk bagan >=4, podium lengkap bila FINAL selesai dan dua semifinal loser tersedia.
                    $bronzeTarget = $baganSizeV62 >= 4 ? 2 : 0;
                    $complete = ($final !== null && $bronzeCount >= $bronzeTarget);

                    if ($complete) {
                        $sourceNote = 'Hasil Single Elimination lengkap · Juara 3 Bersama diambil dari dua pemain kalah semifinal pada bagan';
                    } elseif ($bronzeCount > 0) {
                        $sourceNote = 'Juara 3 Bersama dibaca dari loser semifinal bagan; hasil kelas belum lengkap';
                    } elseif ($final) {
                        $sourceNote = 'Final selesai; loser semifinal pada bagan belum dapat diverifikasi';
                    } else {
                        $sourceNote = 'Bagan Single Elimination belum menghasilkan podium lengkap';
                    }
                }
            } else {
                // V68 — DUA KALI / GAME 1 + GAME 2.
                // Jalur ini harus diproses SEBELUM helper Embu legacy.
                $duaKaliV68 = catatanV68EmbuDuaKaliRanking($pdo, $kid);
                $handledDuaKaliV68 = is_array($duaKaliV68) && !empty($duaKaliV68['is_dua_kali']);

                if ($handledDuaKaliV68) {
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

                        $complete = !empty($rows);
                        $sourceNote = $juara3BersamaEmbuV70
                            ? 'Hasil lengkap GAME 1 + GAME 2 (NON POOL) · V71 GLOBAL JUARA 3 BERSAMA AKTIF · peringkat 3 dan 4 mendapat Perunggu.'
                            : 'Hasil lengkap GAME 1 + GAME 2 (NON POOL) · Peringkat akhir berdasarkan akumulasi dua game.';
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
if (isset($_GET['trace_refreshed']) && (string)$_GET['trace_refreshed'] === '1') {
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

// 1. Ambil Data Rekap Pertandingan (Semua Kelas & Statusnya)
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

        if (empty($kelasV65['lengkap'])) continue;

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
<div class="title">DAFTAR PEMENANG PER KELAS / MC</div><div class="note">PRESTASI, EKSIBISI, dan FESTIVAL tetap ditampilkan. EKSIBISI/FESTIVAL tidak dihitung dalam Juara Umum.</div>
<?php if(empty($juara_per_kelas)):?><p style="text-align:center;font-style:italic">Belum ada data juara yang dapat ditampilkan.</p><?php else:$noMc=1;foreach($juara_per_kelas as $k):$stMc=(string)($k['status_kelas']??'PRESTASI');?>
<div class="kelas"><div class="kh"><?=$noMc++?>. <?=htmlspecialchars((string)$k['nama_kategori'],ENT_QUOTES,'UTF-8')?> — <?=htmlspecialchars(strtoupper((string)$k['jenis_lomba']),ENT_QUOTES,'UTF-8')?> <span class="badge <?=$stMc==='PRESTASI'?'':'nonpoint'?>"><?=htmlspecialchars((string)($k['status_label']??$stMc),ENT_QUOTES,'UTF-8')?></span></div>
<table class="hasil"><thead><tr><th>Peringkat</th><th>Nama Atlet / Tim</th><th>Kontingen</th></tr></thead><tbody><?php if(empty($k['pemenang'])):?><tr><td colspan="3" style="text-align:center;font-style:italic;color:#92400e"><?=!empty($k['pool_final_gate'])?'Belum ada juara - menunggu Babak Final selesai.':'Belum ada pemenang yang dapat ditampilkan.'?></td></tr><?php else:foreach((array)($k['pemenang']??[]) as $pp):?><tr><td class="p"><?=htmlspecialchars((string)$pp['label'],ENT_QUOTES,'UTF-8')?></td><td class="n"><?=htmlspecialchars((string)$pp['nama'],ENT_QUOTES,'UTF-8')?></td><td class="k"><?=htmlspecialchars((string)$pp['kontingen'],ENT_QUOTES,'UTF-8')?></td></tr><?php endforeach;endif;?></tbody></table></div>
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
<section class="page"><div class="page-content"><div class="section"><h2 class="section-title">Daftar Juara Per Kelas</h2><?php if (!empty($juara_per_kelas)): ?><?php foreach($juara_per_kelas as $kelasJuara): ?><div class="champion-card"><div class="head"><div class="name"><?= htmlspecialchars((string)$kelasJuara['nama_kategori']) ?></div><div style="display:flex;gap:6px;align-items:center;flex-wrap:wrap"><div class="type"><?= htmlspecialchars(strtoupper((string)$kelasJuara['jenis_lomba'])) ?></div><div class="type" style="background:<?= (($kelasJuara['status_kelas'] ?? 'PRESTASI') === 'PRESTASI') ? '#166534' : ((($kelasJuara['status_kelas'] ?? '') === 'FESTIVAL') ? '#6b21a8' : '#b45309') ?>"><?= htmlspecialchars((string)($kelasJuara['status_label'] ?? 'PRESTASI')) ?></div></div></div><?php if (!empty($kelasJuara['catatan'])): ?><div class="inline-note"><?= htmlspecialchars((string)$kelasJuara['catatan']) ?></div><?php endif; ?><table><thead><tr><th style="width:130px">Peringkat</th><th>Nama Atlet / Tim</th><th style="width:220px">Kontingen</th></tr></thead><tbody><?php foreach(($kelasJuara['pemenang'] ?? []) as $p): ?><tr><td style="font-weight:800"><?= htmlspecialchars((string)$p['label']) ?></td><td style="font-weight:700;text-transform:uppercase"><?= htmlspecialchars((string)$p['nama']) ?></td><td style="text-transform:uppercase"><?= htmlspecialchars((string)$p['kontingen']) ?></td></tr><?php endforeach; ?><?php if (empty($kelasJuara['pemenang'])): ?><tr><td colspan="3" style="text-align:center;color:#64748b;font-style:italic">Belum ada pemenang yang dapat ditampilkan.</td></tr><?php endif; ?></tbody></table></div><?php endforeach; ?><?php else: ?><div style="padding:18px;border:1px dashed #cbd5e1;border-radius:16px;color:#64748b;text-align:center;font-style:italic">Belum ada daftar juara yang dapat ditampilkan.</div><?php endif; ?></div><div class="footer-note">Daftar juara per kelas untuk kebutuhan pengumuman dan dokumentasi.</div></div></section>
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
    <title>Catatan & Rekap Pertandingan - Panitia Portal</title>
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
                <div class="flex flex-wrap items-center gap-2"><h1 class="text-xl sm:text-2xl font-extrabold text-white tracking-wide">Catatan & Rekap Pertandingan</h1><span class="text-[9px] font-black px-2 py-1 rounded-lg border border-emerald-700/60 bg-emerald-950/40 text-emerald-300">V68 DUA-KALI + POOL GATE</span></div>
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
                                        <span class="px-2 py-1 rounded-lg text-[9px] font-black bg-amber-950/60 text-amber-300 border border-amber-700/60">SEMENTARA · FINAL BELUM SELESAI</span>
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
                            <div class="overflow-x-auto">
                                <table class="w-full text-xs">
                                    <thead class="text-gray-500 uppercase text-[9px] bg-[#121212]">
                                        <tr>
                                            <th class="p-2.5 text-left w-32">Peringkat</th>
                                            <th class="p-2.5 text-left">Nama Atlet / Tim</th>
                                            <th class="p-2.5 text-left">Kontingen</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-bordergray/50">
                                        <?php if (empty($kelasJuara['pemenang'])): ?>
                                            <tr>
                                                <td colspan="3" class="p-4 text-center text-amber-300 font-bold">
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
                                                    <td class="p-2.5 font-bold text-white uppercase"><?= htmlspecialchars($p['nama']); ?></td>
                                                    <td class="p-2.5 text-gray-300 uppercase"><?= htmlspecialchars($p['kontingen']); ?></td>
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